<?php

declare(strict_types=1);

use Yiisoft\Db\Migration\MigrationBuilder;
use Yiisoft\Db\Migration\RevertibleMigrationInterface;

/** 创建菜单管理所需的供应商、餐次、菜单草稿与发布快照表。 */
final class M260716000001CreateMealMenuTables implements RevertibleMigrationInterface
{
    public function up(MigrationBuilder $b): void
    {
        $b->execute(<<<'SQL'
            CREATE TABLE {{%oa_meal_suppliers}} (
                `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                `name` VARCHAR(120) NOT NULL,
                `status` SMALLINT NOT NULL DEFAULT 1,
                `note` VARCHAR(500) NULL,
                `created_by` BIGINT UNSIGNED NULL,
                `updated_by` BIGINT UNSIGNED NULL,
                `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uq_meal_supplier_name` (`name`),
                KEY `idx_meal_supplier_status` (`status`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            SQL);

        $b->execute(<<<'SQL'
            CREATE TABLE {{%oa_meal_slots}} (
                `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                `meal_date` DATE NOT NULL,
                `meal_type` SMALLINT NOT NULL,
                `service_status` SMALLINT NOT NULL DEFAULT 1,
                `no_service_confirmed_by` BIGINT UNSIGNED NULL,
                `no_service_confirmed_at` DATETIME NULL,
                `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uq_meal_slot_date_type` (`meal_date`, `meal_type`),
                KEY `idx_meal_slot_date` (`meal_date`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            SQL);

        $b->execute(<<<'SQL'
            CREATE TABLE {{%oa_meal_menus}} (
                `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                `slot_id` BIGINT UNSIGNED NOT NULL,
                `supplier_id` BIGINT UNSIGNED NOT NULL,
                `rule_type` SMALLINT NOT NULL DEFAULT 1,
                `choose_count` SMALLINT NULL,
                `meat_count` SMALLINT NULL,
                `veg_count` SMALLINT NULL,
                `deadline_override_at` DATETIME NULL,
                `draft_revision` INT NOT NULL DEFAULT 1,
                `published_version_no` INT NULL,
                `created_by` BIGINT UNSIGNED NULL,
                `updated_by` BIGINT UNSIGNED NULL,
                `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uq_meal_menu_slot_supplier` (`slot_id`, `supplier_id`),
                KEY `idx_meal_menu_supplier` (`supplier_id`),
                CONSTRAINT `fk_meal_menu_slot` FOREIGN KEY (`slot_id`) REFERENCES {{%oa_meal_slots}} (`id`),
                CONSTRAINT `fk_meal_menu_supplier` FOREIGN KEY (`supplier_id`) REFERENCES {{%oa_meal_suppliers}} (`id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            SQL);

        $b->execute(<<<'SQL'
            CREATE TABLE {{%oa_meal_menu_items}} (
                `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                `menu_id` BIGINT UNSIGNED NOT NULL,
                `name` VARCHAR(160) NOT NULL,
                `category` SMALLINT NOT NULL,
                `note` VARCHAR(500) NULL,
                `image_url` VARCHAR(500) NULL,
                `sort_order` INT NOT NULL DEFAULT 0,
                `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                KEY `idx_meal_menu_item_menu_category` (`menu_id`, `category`, `sort_order`),
                CONSTRAINT `fk_meal_menu_item_menu` FOREIGN KEY (`menu_id`) REFERENCES {{%oa_meal_menus}} (`id`) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            SQL);

        $b->execute(<<<'SQL'
            CREATE TABLE {{%oa_meal_menu_publications}} (
                `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                `menu_id` BIGINT UNSIGNED NOT NULL,
                `version_no` INT NOT NULL,
                `publication_status` SMALLINT NOT NULL,
                `snapshot_json` JSON NOT NULL,
                `is_emergency` SMALLINT NOT NULL DEFAULT 0,
                `change_reason` VARCHAR(500) NULL,
                `published_by` BIGINT UNSIGNED NULL,
                `published_at` DATETIME NOT NULL,
                `ended_by` BIGINT UNSIGNED NULL,
                `ended_at` DATETIME NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uq_meal_menu_publication_version` (`menu_id`, `version_no`),
                KEY `idx_meal_menu_publication_status` (`publication_status`),
                CONSTRAINT `fk_meal_menu_publication_menu` FOREIGN KEY (`menu_id`) REFERENCES {{%oa_meal_menus}} (`id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            SQL);
    }

    public function down(MigrationBuilder $b): void
    {
        $b->execute('DROP TABLE IF EXISTS {{%oa_meal_menu_publications}}');
        $b->execute('DROP TABLE IF EXISTS {{%oa_meal_menu_items}}');
        $b->execute('DROP TABLE IF EXISTS {{%oa_meal_menus}}');
        $b->execute('DROP TABLE IF EXISTS {{%oa_meal_slots}}');
        $b->execute('DROP TABLE IF EXISTS {{%oa_meal_suppliers}}');
    }
}
