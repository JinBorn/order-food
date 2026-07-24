# 数据库指南（Database Guidelines）

> 本项目**接管旧点餐系统数据库**（推测原为 Yii2）。新系统直接读写既有表。

## 技术栈

- `yiisoft/db` 2.0 + `yiisoft/db-mysql` 2.0（查询构建器，非 ActiveRecord）+ `yiisoft/db-migration` 2.0。
- PSR-16 缓存用 `yiisoft/cache` 的 `ArrayCache` 包 `SchemaCache`。
- 连接定义：`config/common/di/db.php`，凭据从环境变量读（`DB_HOST/DB_PORT/DB_NAME/DB_USER/DB_PASSWORD`）。
  - **关键**：连接工厂**不得在 build 时抛异常**（缺变量用空默认值）。Connection 惰性连库，真正查询才连，misconfig 以 PDO 错误在查询期暴露。否则不依赖 DB 的页面（登录页壳）会 500。

## 查询模式（yiisoft/db 2.0 API）

```php
$db->createQuery()->from('{{%oa_users}}')->where(['id' => $id])->one();   // 单行 array|null
$db->createQuery()->from('{{%oa_users}}')->where([...])->exists();        // 已返回 bool，勿再 (bool) 强转
$db->createCommand()->insertReturningPks('{{%oa_users}}', $attrs);        // 插入返回主键数组
$db->createCommand()->update('{{%oa_users}}', $attrs, ['id' => $id])->execute();
```

- 表名用 `{{%table}}` 占位（支持前缀）。
- **筛选 0 值的坑**：`andFilterWhere` 会剔除空值，但 `isEmpty` 判定只含 `''`/`[]`/`null`/纯空白，**不含 `0`**。所以 `status=0`（禁用）能正确筛选；用可空整数在上层区分"不筛选(null)"与"筛 0 值"。

## 迁移

- 迁移目录 `migrations/`，配置在 `config/console/params.php`（`newMigrationPath` + `sourcePaths`）。
- 迁移类实现 `RevertibleMigrationInterface`，`up(MigrationBuilder $b)` / `down(MigrationBuilder $b)`。
- 执行（在 VM 内）：`php yii migrate:up --force-yes`（非交互标志是 `--force-yes`，不是 `--interactive=0`）。
- **只新增迁移，不改旧迁移**（CLAUDE.md 禁改）。接管的既有表只做 `addColumn` 等增量变更，不重建。

## 接管旧库 + 全新安装双兼容（重要模式）

本项目既要接管旧库（表已存在）、又要支持全新安装（空库）。做法：

- **建表迁移用更早的时间戳前缀**排在增量迁移之前（`ksort` 按类名排序）。例：`M260715000000CreateOaUsersTable` 建原始结构（不含 is_admin），`M260715000001AddIsAdmin...` 再加列。全新安装顺序执行后结构 = 接管的旧库结构。
- **建表迁移必须幂等**：`up()` 里先 `if ($b->getDb()->getTableSchema('{{%t}}', true) !== null) return;`，接管场景表已存在则跳过建表，避免 CREATE TABLE 撞表失败、避免碰真实数据。
- **DDL 要逐字复刻旧表**：字符集、collation、列注释、索引的 `USING BTREE`、`ROW_FORMAT=DYNAMIC` 都要写全，否则全新库与旧库结构不一致。用 `$b->execute(<<<SQL ... SQL)` 原生 SQL 精确控制（ColumnBuilder 难表达 timestamp 双默认值/collation/行格式）。
- **验证全新安装**：在临时空库上跑全部迁移，`SHOW CREATE TABLE` 与真实库 `diff`（去掉 `AUTO_INCREMENT=` 再比），要求 0 差异。`DB_NAME=<临时库> php yii migrate:up --force-yes` 可覆盖库名，测完 DROP。

## oa_users 领域事实（关键，代码里查不到）

- 主键 `id`，唯一键 `username`。约 191 行（接管时）。
- `password`：**MD5**（varchar(32)）。规则 **`md5(auth_key . password)`**，`auth_key` 是每用户盐（旧数据里为 5 位短串，新建用户用 32 位十六进制）。登录校验 `hash_equals($row['password'], md5($authKey . $plain))`。创建/重置/改密码都必须带对应用户的 `auth_key`。内部系统，保持 MD5 不升级。
- `auth_key`：**登录盐，必用**（不是可丢弃的遗留字段）。创建用户时生成新盐（`AuthService::generateAuthKey()`）。
- `branch`（smallint）= 部门**也是**权限依据：`1=技术 2=行政人事财务 3=市场 4=美术 5=客服 6=运营 8=直播`。
- `status`（smallint）：**`0=禁用，1=启用`**。旧表**列默认值是 0**，故创建用户必须显式写 `status=1`，否则新账号无法登录。
- `is_admin`（smallint，本系统新增，迁移添加，默认 0）：按用户单独授予管理权限。
- **管理员判定**：`branch === 1 || is_admin === 1`。
- `access_token`：Yii2 遗留字段，新系统不使用（保留列，插入时写空串）。`auth_key` **不是**遗留字段，是登录盐（见上）。
- 时间列 `created_at`/`updated_at` 为 MySQL timestamp，更新时 Repository 显式写 `updated_at`。

## 菜单领域数据库约定

菜单管理新增记录统一使用 `insertReturningPks()` 获取自增主键：

```php
$pks = $db->createCommand()->insertReturningPks('oa_meal_slots', $attributes);
$id = (int) ($pks['id'] ?? 0);
```

> **Warning**：MySQL 下 `queryScalar()` 查无记录时可能返回 `0`。判断是否存在时必须同时检查 `false`、`null` 和正整数，不能只写 `!== null`，否则会把槽位 ID 0 写入菜单外键。

菜单发布使用不可变快照：草稿表可变，发布表保存完整 JSON 快照，后续订单引用发布快照 ID，不直接引用可变草稿。

### Common Mistake: 将空标量当成有效 ID

**错误**：

```php
$existing = $db->createCommand($sql)->queryScalar();
if ($existing !== null) {
    return (int) $existing;
}
```

**正确**：

```php
$existing = $db->createCommand($sql)->queryScalar();
if ($existing !== false && $existing !== null && (int) $existing > 0) {
    return (int) $existing;
}
$pks = $db->createCommand()->insertReturningPks($table, $attributes);
return (int) ($pks['id'] ?? 0);
```

**测试要求**：覆盖空查询、已有槽位、重复供应商名，并断言新增菜单的 `slot_id` 是有效正整数。
