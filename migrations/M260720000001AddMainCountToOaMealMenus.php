<?php

declare(strict_types=1);

use Yiisoft\Db\Migration\MigrationBuilder;
use Yiisoft\Db\Migration\RevertibleMigrationInterface;

final class M260720000001AddMainCountToOaMealMenus implements RevertibleMigrationInterface
{
    public function up(MigrationBuilder $b): void
    {
        $b->addColumn(
            '{{%oa_meal_menus}}',
            'main_count',
            "INT NOT NULL DEFAULT 1 COMMENT '主菜可选数量' AFTER `veg_count`",
        );
    }

    public function down(MigrationBuilder $b): void
    {
        $b->dropColumn('{{%oa_meal_menus}}', 'main_count');
    }
}
