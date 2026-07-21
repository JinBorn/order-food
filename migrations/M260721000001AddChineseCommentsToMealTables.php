<?php

declare(strict_types=1);

use Yiisoft\Db\Migration\MigrationBuilder;
use Yiisoft\Db\Migration\RevertibleMigrationInterface;

/**
 * 为点餐相关表补充中文字段注释（含表注释）。
 *
 * 建表迁移当时未写 COMMENT，本迁移按「仅新增迁移」原则统一补齐：
 *  - 餐饮 8 张表全部字段 + 表注释；
 *  - oa_users 旧表仅补缺注释的 3 个字段（password/auth_key/access_token），其余沿用旧库注释。
 * MODIFY 会完整重写列定义，各列类型/默认值均与原建表迁移一致，仅追加 COMMENT。
 */
final class M260721000001AddChineseCommentsToMealTables implements RevertibleMigrationInterface
{
    /**
     * 表 => [comment => 表注释|null, columns => [列名 => [列定义, 中文注释]]]。
     *
     * @var array<string, array{comment: string|null, columns: array<string, array{0: string, 1: string}>}>
     */
    private const TABLES = [
        '{{%oa_users}}' => [
            'comment' => null,
            'columns' => [
                'password' => ['varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL', '密码散列：md5(auth_key . 明文密码)'],
                'auth_key' => ['varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL', '每用户密码盐（32 位十六进制）'],
                'access_token' => ["varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL DEFAULT ''", '旧系统接口令牌（本系统未使用）'],
            ],
        ],
        '{{%oa_meal_suppliers}}' => [
            'comment' => '供餐供应商',
            'columns' => [
                'id' => ['BIGINT UNSIGNED NOT NULL AUTO_INCREMENT', '主键'],
                'name' => ['VARCHAR(120) NOT NULL', '供应商名称'],
                'status' => ['SMALLINT NOT NULL DEFAULT 1', '状态：0=停用，1=启用'],
                'note' => ['VARCHAR(500) NULL', '备注'],
                'created_by' => ['BIGINT UNSIGNED NULL', '创建人用户ID'],
                'updated_by' => ['BIGINT UNSIGNED NULL', '最后修改人用户ID'],
                'created_at' => ['TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP', '创建时间'],
                'updated_at' => ['TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP', '更新时间'],
            ],
        ],
        '{{%oa_meal_slots}}' => [
            'comment' => '供餐餐次（日期 + 餐次唯一）',
            'columns' => [
                'id' => ['BIGINT UNSIGNED NOT NULL AUTO_INCREMENT', '主键'],
                'meal_date' => ['DATE NOT NULL', '供餐日期'],
                'meal_type' => ['SMALLINT NOT NULL', '餐次：1=早餐，2=午餐，3=晚餐'],
                'service_status' => ['SMALLINT NOT NULL DEFAULT 1', '供餐状态：1=正常供餐，2=明确不供餐'],
                'no_service_confirmed_by' => ['BIGINT UNSIGNED NULL', '确认不供餐的管理员用户ID'],
                'no_service_confirmed_at' => ['DATETIME NULL', '确认不供餐时间'],
                'created_at' => ['TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP', '创建时间'],
                'updated_at' => ['TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP', '更新时间'],
            ],
        ],
        '{{%oa_meal_menus}}' => [
            'comment' => '供应商菜单草稿（每餐次每供应商一份）',
            'columns' => [
                'id' => ['BIGINT UNSIGNED NOT NULL AUTO_INCREMENT', '主键'],
                'slot_id' => ['BIGINT UNSIGNED NOT NULL', '所属餐次ID（oa_meal_slots.id）'],
                'supplier_id' => ['BIGINT UNSIGNED NOT NULL', '供应商ID（oa_meal_suppliers.id）'],
                'rule_type' => ['SMALLINT NOT NULL DEFAULT 1', '选餐规则：1=单选1个普通菜，2=任选N个普通菜，3=N荤M素，4=主菜+N荤M素'],
                'choose_count' => ['SMALLINT NULL', '规则2：可选普通菜数量'],
                'meat_count' => ['SMALLINT NULL', '规则3/4：荤菜数量'],
                'veg_count' => ['SMALLINT NULL', '规则3/4：素菜数量'],
                'deadline_override_at' => ['DATETIME NULL', '点餐截止时间覆盖值（留空按默认前一天 16:00）'],
                'draft_revision' => ['INT NOT NULL DEFAULT 1', '草稿修订号（乐观锁）'],
                'published_version_no' => ['INT NULL', '当前生效发布版本号（NULL=未发布或已撤回）'],
                'created_by' => ['BIGINT UNSIGNED NULL', '创建人用户ID'],
                'updated_by' => ['BIGINT UNSIGNED NULL', '最后修改人用户ID'],
                'created_at' => ['TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP', '创建时间'],
                'updated_at' => ['TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP', '更新时间'],
            ],
        ],
        '{{%oa_meal_menu_items}}' => [
            'comment' => '菜单菜品明细（草稿态）',
            'columns' => [
                'id' => ['BIGINT UNSIGNED NOT NULL AUTO_INCREMENT', '主键'],
                'menu_id' => ['BIGINT UNSIGNED NOT NULL', '所属菜单ID（oa_meal_menus.id）'],
                'name' => ['VARCHAR(160) NOT NULL', '菜品名称'],
                'category' => ['SMALLINT NOT NULL', '菜品类别：1=普通菜，2=主菜，3=荤菜，4=素菜'],
                'note' => ['VARCHAR(500) NULL', '菜品说明'],
                'image_url' => ['VARCHAR(500) NULL', '菜品图片地址'],
                'sort_order' => ['INT NOT NULL DEFAULT 0', '排序号（同类别内升序）'],
                'created_at' => ['TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP', '创建时间'],
                'updated_at' => ['TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP', '更新时间'],
            ],
        ],
        '{{%oa_meal_menu_publications}}' => [
            'comment' => '菜单发布版本快照（只增不改）',
            'columns' => [
                'id' => ['BIGINT UNSIGNED NOT NULL AUTO_INCREMENT', '主键'],
                'menu_id' => ['BIGINT UNSIGNED NOT NULL', '所属菜单ID（oa_meal_menus.id）'],
                'version_no' => ['INT NOT NULL', '发布版本号（同一菜单内递增）'],
                'publication_status' => ['SMALLINT NOT NULL', '发布状态：1=生效中，其他=已结束（撤回/被新版本替代/取消）'],
                'snapshot_json' => ['JSON NOT NULL', '发布时菜单完整快照（供应商、规则、菜品、截止时间）'],
                'is_emergency' => ['SMALLINT NOT NULL DEFAULT 0', '是否紧急操作：0=否，1=是'],
                'change_reason' => ['VARCHAR(500) NULL', '变更原因（紧急操作时填写）'],
                'published_by' => ['BIGINT UNSIGNED NULL', '发布人用户ID'],
                'published_at' => ['DATETIME NOT NULL', '发布时间'],
                'ended_by' => ['BIGINT UNSIGNED NULL', '结束操作人用户ID'],
                'ended_at' => ['DATETIME NULL', '结束时间（撤回/替代/取消）'],
            ],
        ],
        '{{%oa_meal_orders}}' => [
            'comment' => '员工点餐主记录（每人每餐唯一）',
            'columns' => [
                'id' => ['BIGINT UNSIGNED NOT NULL AUTO_INCREMENT', '主键'],
                'user_id' => ['INT NOT NULL', '点餐用户ID（oa_users.id）'],
                'meal_date' => ['DATE NOT NULL', '用餐日期'],
                'meal_type' => ['SMALLINT NOT NULL', '餐次：1=早餐，2=午餐，3=晚餐'],
                'publication_id' => ['BIGINT UNSIGNED NULL', '下单时的菜单发布版本ID（oa_meal_menu_publications.id）'],
                'supplier_id' => ['BIGINT UNSIGNED NULL', '供应商ID（oa_meal_suppliers.id）'],
                'status' => ['SMALLINT NOT NULL', '订单状态：1=已点餐，2=用户取消，3=菜单更新待确认，4=供餐取消，5=待管理员处理'],
                'revision_no' => ['INT NOT NULL DEFAULT 1', '当前修订号（乐观锁）'],
                'created_at' => ['TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP', '创建时间'],
                'updated_at' => ['TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP', '更新时间'],
            ],
        ],
        '{{%oa_meal_order_items}}' => [
            'comment' => '订单已选菜品投影（随最新修订同步）',
            'columns' => [
                'id' => ['BIGINT UNSIGNED NOT NULL AUTO_INCREMENT', '主键'],
                'order_id' => ['BIGINT UNSIGNED NOT NULL', '所属订单ID（oa_meal_orders.id）'],
                'publication_item_id' => ['BIGINT UNSIGNED NOT NULL', '发布快照中的菜品ID'],
                'name' => ['VARCHAR(160) NOT NULL', '菜品名称（下单时快照）'],
                'category' => ['SMALLINT NOT NULL', '菜品类别：1=普通菜，2=主菜，3=荤菜，4=素菜'],
                'category_name' => ['VARCHAR(40) NOT NULL', '类别名称（下单时快照）'],
                'sort_order' => ['INT NOT NULL DEFAULT 0', '排序号'],
            ],
        ],
        '{{%oa_meal_order_revisions}}' => [
            'comment' => '订单修订历史（只增不改，支持追溯）',
            'columns' => [
                'id' => ['BIGINT UNSIGNED NOT NULL AUTO_INCREMENT', '主键'],
                'order_id' => ['BIGINT UNSIGNED NOT NULL', '所属订单ID（oa_meal_orders.id）'],
                'revision_no' => ['INT NOT NULL', '修订号（同一订单内递增）'],
                'action' => ['SMALLINT NOT NULL', '动作：1=首次提交，2=修改点餐，3=用户取消，4=取消后重新点餐，5=菜单更新后重新确认，6=菜单版本失效，7=供餐取消，8=截止后菜单变更'],
                'status' => ['SMALLINT NOT NULL', '修订后的订单状态（同 oa_meal_orders.status）'],
                'publication_id' => ['BIGINT UNSIGNED NULL', '当时的菜单发布版本ID（oa_meal_menu_publications.id）'],
                'snapshot_json' => ['JSON NOT NULL', '修订完整快照（菜单、所选菜品、原因）'],
                'actor_user_id' => ['INT NULL', '操作人用户ID（oa_users.id）'],
                'created_at' => ['TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP', '创建时间'],
            ],
        ],
    ];

    public function up(MigrationBuilder $b): void
    {
        foreach (self::TABLES as $table => $spec) {
            $b->execute(self::buildAlter($table, $spec, true));
        }
    }

    public function down(MigrationBuilder $b): void
    {
        // 回滚即清空本迁移添加的注释，列定义保持不变。
        foreach (self::TABLES as $table => $spec) {
            $b->execute(self::buildAlter($table, $spec, false));
        }
    }

    /**
     * @param array{comment: string|null, columns: array<string, array{0: string, 1: string}>} $spec
     */
    private static function buildAlter(string $table, array $spec, bool $withComment): string
    {
        $parts = [];
        foreach ($spec['columns'] as $column => [$definition, $comment]) {
            $parts[] = sprintf("MODIFY COLUMN `%s` %s COMMENT '%s'", $column, $definition, $withComment ? $comment : '');
        }
        if ($spec['comment'] !== null) {
            $parts[] = sprintf("COMMENT='%s'", $withComment ? $spec['comment'] : '');
        }

        return sprintf('ALTER TABLE %s %s', $table, implode(', ', $parts));
    }
}
