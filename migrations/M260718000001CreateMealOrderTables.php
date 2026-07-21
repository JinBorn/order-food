<?php

declare(strict_types=1);

use Yiisoft\Db\Migration\MigrationBuilder;
use Yiisoft\Db\Migration\RevertibleMigrationInterface;

/** 创建员工点餐主记录、当前菜品投影与不可变修订历史表。 */
final class M260718000001CreateMealOrderTables implements RevertibleMigrationInterface
{
    public function up(MigrationBuilder $b): void
    {
        if ($b->getDb()->getTableSchema('{{%oa_meal_orders}}', true) === null) {
            $b->execute(<<<'SQL'
                CREATE TABLE {{%oa_meal_orders}} (
                    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                    `user_id` INT NOT NULL,
                    `meal_date` DATE NOT NULL,
                    `meal_type` SMALLINT NOT NULL,
                    `publication_id` BIGINT UNSIGNED NULL,
                    `supplier_id` BIGINT UNSIGNED NULL,
                    `status` SMALLINT NOT NULL,
                    `revision_no` INT NOT NULL DEFAULT 1,
                    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                    PRIMARY KEY (`id`),
                    UNIQUE KEY `uq_meal_order_user_date_type` (`user_id`, `meal_date`, `meal_type`),
                    KEY `idx_meal_order_date_type_status` (`meal_date`, `meal_type`, `status`),
                    KEY `idx_meal_order_supplier` (`supplier_id`),
                    KEY `idx_meal_order_publication_status` (`publication_id`, `status`),
                    KEY `idx_meal_order_updated` (`updated_at`),
                    CONSTRAINT `fk_meal_order_user` FOREIGN KEY (`user_id`) REFERENCES {{%oa_users}} (`id`),
                    CONSTRAINT `fk_meal_order_publication` FOREIGN KEY (`publication_id`) REFERENCES {{%oa_meal_menu_publications}} (`id`),
                    CONSTRAINT `fk_meal_order_supplier` FOREIGN KEY (`supplier_id`) REFERENCES {{%oa_meal_suppliers}} (`id`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
                SQL);
        }

        if ($b->getDb()->getTableSchema('{{%oa_meal_order_items}}', true) === null) {
            $b->execute(<<<'SQL'
                CREATE TABLE {{%oa_meal_order_items}} (
                    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                    `order_id` BIGINT UNSIGNED NOT NULL,
                    `publication_item_id` BIGINT UNSIGNED NOT NULL,
                    `name` VARCHAR(160) NOT NULL,
                    `category` SMALLINT NOT NULL,
                    `category_name` VARCHAR(40) NOT NULL,
                    `sort_order` INT NOT NULL DEFAULT 0,
                    PRIMARY KEY (`id`),
                    UNIQUE KEY `uq_meal_order_item_order_publication_item` (`order_id`, `publication_item_id`),
                    KEY `idx_meal_order_item_order_category` (`order_id`, `category`, `sort_order`),
                    CONSTRAINT `fk_meal_order_item_order` FOREIGN KEY (`order_id`) REFERENCES {{%oa_meal_orders}} (`id`) ON DELETE CASCADE
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
                SQL);
        }

        if ($b->getDb()->getTableSchema('{{%oa_meal_order_revisions}}', true) === null) {
            $b->execute(<<<'SQL'
                CREATE TABLE {{%oa_meal_order_revisions}} (
                    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                    `order_id` BIGINT UNSIGNED NOT NULL,
                    `revision_no` INT NOT NULL,
                    `action` SMALLINT NOT NULL,
                    `status` SMALLINT NOT NULL,
                    `publication_id` BIGINT UNSIGNED NULL,
                    `snapshot_json` JSON NOT NULL,
                    `actor_user_id` INT NULL,
                    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    PRIMARY KEY (`id`),
                    UNIQUE KEY `uq_meal_order_revision_no` (`order_id`, `revision_no`),
                    KEY `idx_meal_order_revision_created` (`order_id`, `created_at`),
                    CONSTRAINT `fk_meal_order_revision_order` FOREIGN KEY (`order_id`) REFERENCES {{%oa_meal_orders}} (`id`) ON DELETE CASCADE,
                    CONSTRAINT `fk_meal_order_revision_publication` FOREIGN KEY (`publication_id`) REFERENCES {{%oa_meal_menu_publications}} (`id`),
                    CONSTRAINT `fk_meal_order_revision_actor` FOREIGN KEY (`actor_user_id`) REFERENCES {{%oa_users}} (`id`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
                SQL);
        }
    }

    public function down(MigrationBuilder $b): void
    {
        $b->execute('DROP TABLE IF EXISTS {{%oa_meal_order_revisions}}');
        $b->execute('DROP TABLE IF EXISTS {{%oa_meal_order_items}}');
        $b->execute('DROP TABLE IF EXISTS {{%oa_meal_orders}}');
    }
}
