# 点餐汇总及导出 — 技术设计

## 架构与边界

纯增量模块,不改既有模块行为、不改表结构:

新增文件:

- `src/MealSummary/SummaryFilter.php` — 筛选值对象:`dateFrom`、`dateTo`(默认今天,Asia/Shanghai)、`?mealType`、`?branch`、`keyword`;静态 `fromQuery()` 构造并校验(日期格式、from<=to、跨度<=62 天、mealType∈{1,2,3})。
- `src/MealSummary/SummaryRepository.php` — 聚合查询(手写参数化 SQL,沿用 `OrderRepository` 风格)。
- `src/MealSummary/SummaryService.php` — 口径编排;4 个视图方法 + `export()` 返回 `{filename, headers, rows}`。
- `src/Web/MealSummary/DishesAction.php` / `DetailAction.php` / `UsersAction.php` / `MissingAction.php` — JSON 端点。
- `src/Web/MealSummary/ExportAction.php` — CSV 端点,`view` 参数分派到 Service 同名查询(与页面单一口径)。
- `src/Web/Page/SummaryPageAction.php` — 页面壳(`renderer->render('点餐汇总', 'summary')`)。
- `public/static/app/summary.js` — 前端页面。

增量修改(各一小段):

- `config/common/routes.php` — `/summary` 页面路由 + `/api/meal-summary/*` 5 条(全挂 `AdminMiddleware`)。
- `src/Web/Page/PageRenderer.php:54` — urls 增加 `'summary' => generate('page.summary')`。
- `public/static/app/common.js` — 管理端侧栏「点餐记录」后加「点餐汇总」按钮;手机「更多管理」抽屉加入口;页面 meta 表加 `summary` 标题。
- `public/static/app/app.css` — summary 页增量样式(优先复用现有筛选卡/表格卡类名与 token)。

**为何明细视图不复用 `/api/meal-orders`**:汇总明细要求固定 ACTIVE 口径、按日期+餐次分组、导出需全量(现有接口分页);统一走 SummaryService 保证「页面显示=导出内容」单一口径,避免与分页列表逻辑纠缠。

## API 契约(全部 GET + AdminMiddleware,JSON envelope)

共用查询参数:`date_from`、`date_to`(YYYY-MM-DD,缺省=今天)、`meal_type`(1/2/3,空=全部)、`branch`(int,空=全部)、`keyword`(姓名/用户名模糊)。

| 端点 | data 结构 |
|---|---|
| `GET /api/meal-summary/dishes` | `{groups: [{meal_date, meal_type, meal_type_name, supplier_id, supplier_name, total_orders, total_items, dishes: [{name, category, category_name, count}]}]}` |
| `GET /api/meal-summary/detail` | `{groups: [{meal_date, meal_type, meal_type_name, orders: [{user_id, user_name, branch, supplier_name, items: [name...], updated_at}]}]}` |
| `GET /api/meal-summary/users` | `{items: [{user_id, user_name, branch, breakfast_count, lunch_count, dinner_count, total_count}]}` |
| `GET /api/meal-summary/missing` | `{groups: [{meal_date, meal_type, meal_type_name, users: [{user_id, user_name, branch, reason}]}]}` |
| `GET /api/meal-summary/export?view=dishes\|detail\|users\|missing` | `text/csv` 流(见 CSV 规格) |

错误:参数非法/未知 view 抛业务校验异常 → `ApiExceptionMiddleware` 统一 JSON;未登录 401、非管理员 403 由中间件保证。

## 核心 SQL 口径(表名一律 `{{%oa_...}}`)

### dishes(两条查询)

```sql
-- 菜品份数
SELECT o.meal_date, o.meal_type, o.supplier_id, sp.name AS supplier_name,
       i.name, i.category, i.category_name, COUNT(*) AS cnt, MIN(i.sort_order) AS sort_hint
FROM {{%oa_meal_orders}} o
JOIN {{%oa_meal_order_items}} i ON i.order_id = o.id
JOIN {{%oa_users}} u ON u.id = o.user_id
LEFT JOIN {{%oa_meal_suppliers}} sp ON sp.id = o.supplier_id
WHERE o.status = 1 AND o.meal_date BETWEEN :from AND :to
  [AND o.meal_type = :mt] [AND u.branch = :b] [AND COALESCE(NULLIF(u.real_name,''),u.username) LIKE :kw]
GROUP BY o.meal_date, o.meal_type, o.supplier_id, sp.name, i.name, i.category, i.category_name
ORDER BY o.meal_date, o.meal_type, sp.name, i.category, sort_hint
-- 每组人数(同 WHERE,对 o 计数):
SELECT o.meal_date, o.meal_type, o.supplier_id, COUNT(*) AS order_cnt FROM ... GROUP BY 1,2,3
```

PHP 端按 (date, mealType, supplierId) 归组装配;`total_items` = 组内 cnt 之和。

### detail(订单行 + 批量 items,避免 N+1)

```sql
SELECT o.id, o.meal_date, o.meal_type, o.user_id,
       COALESCE(NULLIF(u.real_name,''),u.username) AS user_name, u.branch,
       sp.name AS supplier_name, o.updated_at
FROM {{%oa_meal_orders}} o
JOIN {{%oa_users}} u ON u.id = o.user_id
LEFT JOIN {{%oa_meal_suppliers}} sp ON sp.id = o.supplier_id
WHERE o.status = 1 AND o.meal_date BETWEEN :from AND :to [+筛选]
ORDER BY o.meal_date, o.meal_type, u.branch, user_name
```

然后 `WHERE order_id IN (...)` 一次取全部 items,PHP 按 order_id 归组。

### users(从启用用户出发,0 次也有行)

```sql
SELECT u.id, COALESCE(NULLIF(u.real_name,''),u.username) AS user_name, u.branch,
       COALESCE(SUM(o.meal_type = 1), 0) AS breakfast_count,
       COALESCE(SUM(o.meal_type = 2), 0) AS lunch_count,
       COALESCE(SUM(o.meal_type = 3), 0) AS dinner_count,
       COUNT(o.id) AS total_count
FROM {{%oa_users}} u
LEFT JOIN {{%oa_meal_orders}} o
  ON o.user_id = u.id AND o.status = 1 AND o.meal_date BETWEEN :from AND :to [AND o.meal_type = :mt]
WHERE u.status = 1 [AND u.branch = :b] [AND COALESCE(NULLIF(u.real_name,''),u.username) LIKE :kw]
GROUP BY u.id, user_name, u.branch
ORDER BY u.branch, user_name
```

注意:LEFT JOIN 无匹配时 `SUM(bool)` 为 NULL,必须 `COALESCE(...,0)`;`COUNT(o.id)` 天然为 0。

### missing(有效餐次 × 启用用户 − ACTIVE 订单)

```sql
SELECT vs.meal_date, vs.meal_type, u.id AS user_id,
       COALESCE(NULLIF(u.real_name,''),u.username) AS user_name, u.branch,
       o.status AS order_status
FROM (
    SELECT s.meal_date, s.meal_type
    FROM {{%oa_meal_slots}} s
    WHERE s.meal_date BETWEEN :from AND :to AND s.service_status = 1
      AND EXISTS (
          SELECT 1 FROM {{%oa_meal_menus}} m
          JOIN {{%oa_meal_menu_publications}} p ON p.menu_id = m.id AND p.publication_status = 1
          WHERE m.slot_id = s.id
      )
      [AND s.meal_type = :mt]
) vs
CROSS JOIN {{%oa_users}} u
LEFT JOIN {{%oa_meal_orders}} o
  ON o.user_id = u.id AND o.meal_date = vs.meal_date AND o.meal_type = vs.meal_type
WHERE u.status = 1 AND (o.id IS NULL OR o.status <> 1) [AND u.branch = :b] [AND ... LIKE :kw]
ORDER BY vs.meal_date, vs.meal_type, u.branch, user_name
```

`reason`:`order_status IS NULL` → `未点餐`;否则 `MealOrder::statusName((int)$order_status)`。
规模上限:62 天 × 3 餐次 × 用户数,过滤后行数很小,无性能压力(orders 唯一键 `user_id, meal_date, meal_type` 支撑 LEFT JOIN)。

## CSV 规格

- 生成:`fopen('php://temp')` + `fputcsv` 逐行写入 → rewind 读出,前缀 `\xEF\xBB\xBF`(BOM)→ `Body::create()`。
- 响应头:`Content-Type: text/csv; charset=UTF-8`;`Content-Disposition: attachment; filename="meal-summary-{view}-{from}_{to}.csv"`(纯 ASCII 文件名)。
- 列定义(与页面同源数据):
  - dishes:`日期,餐次,供应商,菜名,类别,份数`;每组末尾追加合计行(菜名列=「合计」,份数=组合计,类别列空)。
  - detail:`日期,餐次,姓名,部门,供应商,菜品,更新时间`(菜品用「、」连接)。
  - users:`姓名,部门,早餐次数,午餐次数,晚餐次数,合计`。
  - missing:`日期,餐次,姓名,部门,原因`。
- 部门列输出中文名(1技术 2行政人事财务 3市场 4美术 5客服 6运营 8直播),映射常量放后端(`User.php` 已有依据)并随 JSON 返回 `branch`,前端沿用现有部门显示方式(实现时对齐 users.js/orders.js 的既有映射,勿重复定义)。

## 前端设计(summary.js)

- 结构参照 `orders.js`:createApp + common.js 壳;顶部筛选卡(复用最近统一的筛选卡片类名与交互:查询/重置按钮)、`el-tabs` 4 个 Tab。
- 状态:`filters`(dateRange 默认 [今天,今天]、mealType=''、branch=''、keyword='')、`activeTab`、每 Tab 独立 data + loading;切换 Tab 或点击查询时按「筛选签名」惰性加载,签名未变不重复请求。
- 渲染:
  - 报数:每组一张小卡(标题=日期 餐次 供应商 · 合计 N 份 / M 人),内嵌菜名/类别/份数表。
  - 明细:按组分块表格,菜品列以顿号文本或 el-tag 展示(el-table 内 el-tag 需 `disable-transitions`,规避已知截图/过渡坑)。
  - 按人:单个 el-table,支持前端列排序。
  - 未点:按组列表,原因列 el-tag(未点餐=danger、待重确认=warning)。
- 导出:每 Tab 工具区「导出 CSV」按钮,`location.href = urls + '?view=...&' + 当前筛选 query`(同源 GET 自带会话,浏览器直接下载)。
- 移动端:按 frontend 规范,≤ 移动断点时表格转卡片式堆叠;分组卡天然窄屏友好;390px 无页面级横向溢出。
- 空态:各 Tab 无数据时 el-empty(如「该范围内没有有效餐次」)。

## 兼容 / 回滚 / 运维

- 无迁移、无既有接口变更;既有文件仅 4 处增量小改。回滚=revert 单 commit。
- 时区:后端「今天」取 Asia/Shanghai(项目统一时区);`meal_date` 为 DATE 直接字符串比较。
- 导出端点在 `/api` 组内,异常时由 ApiExceptionMiddleware 返回 JSON(先完成查询再输出 CSV,无半截文件风险)。
