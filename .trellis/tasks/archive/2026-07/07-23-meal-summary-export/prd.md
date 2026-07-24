# 点餐汇总及导出

## Goal

为管理员新增「点餐汇总」页面:以 4 个视图聚合展示全员点餐数据(供应商报数、发餐明细、按人统计、未点名单),每个视图支持按当前筛选导出 CSV,替代行政人工统计。

## Background

- 代码库当前无任何汇总/导出实现:无相关路由、Service、前端页面(`config/common/routes.php`);composer 无电子表格库(`composer.json`)。
- 设计稿 `docs/mockups/system-c-admin-list.svg`、`docs/mockups/system-ui-design-d.svg` 的管理端侧边导航均已含「点餐汇总」占位入口(位于点餐记录附近),但无页面级设计细节。
- 2026-07-23 访谈确认 5 个场景,其中「人均次数统计」与「按用户统计已点餐数(带筛选)」合并为同一「按人统计」视图,最终形成 4 视图。

## Requirements

### R1 页面与导航(仅管理员)

- 新增 `/summary` 页面(路由名 `page.summary`),复用现有页面壳;全部汇总 API 挂 `AdminMiddleware`。
- 管理端侧边栏在「点餐记录」之后新增「点餐汇总」入口;手机端管理员「更多管理」抽屉新增同名入口;非管理员不可见入口。
- 单页 4 个 Tab:供应商报数 / 发餐明细 / 按人统计 / 未点名单。
- 顶部共用筛选:日期范围(默认今天)、餐次(全部/早/午/晚)、部门(branch)、姓名关键字;各 Tab 使用其所需子集。
- 页面兼容 PC 与移动端,遵循现有响应式规范(390px 无页面级横向溢出)。

### R2 供应商报数视图

- 按「日期+餐次+供应商」分组,组内按菜名(菜品快照名)聚合份数,并显示组内合计份数与点餐人数。
- 仅统计状态=已点餐(ACTIVE)的订单。

### R3 发餐明细视图

- 按「日期+餐次」分组,一行=一人一餐:姓名、部门、供应商、所选菜品列表、更新时间。
- 仅统计 ACTIVE;支持全部共用筛选。

### R4 按人统计视图

- 日期范围内每个启用用户一行:姓名、部门、早/午/晚各餐次有效点餐次数、合计;0 次的启用用户也显示。
- 仅统计 ACTIVE;支持日期范围、餐次(选定餐次时仅该餐次计数)、部门、姓名筛选。

### R5 未点名单视图

- 判定口径(访谈确认):分母=全部启用用户(`oa_users.status=1`,含管理员);前提=该日期+餐次存在有效发布菜单(`publication_status=1`)且未停餐(`service_status=1`);未点=该用户无 ACTIVE 状态订单。
- 无有效菜单或停餐的餐次不产生任何未点行。
- 名单行标注原因:从未创建订单→「未点餐」;存在非 ACTIVE 订单→显示其状态名(如「菜单已更新,待重新确认」),便于催办。
- 支持日期范围、餐次、部门、姓名筛选。

### R6 CSV 导出

- 4 个视图各有「导出 CSV」按钮,按当前筛选导出全量结果。
- CSV 规格:UTF-8 带 BOM(Excel 双击打开中文不乱码);首行中文表头;文件名 ASCII 格式 `meal-summary-{view}-{from}_{to}.csv`。
- 导出与页面显示复用同一 Service 查询方法,保证所见即所得。
- 本次不做 xlsx;若后续需要多 sheet 报表另立任务升级。

## Acceptance Criteria

- [x] AC1(权限):未登录访问汇总 API 返回 401 JSON,非管理员返回 403 JSON;管理员侧栏与手机「更多」抽屉可见「点餐汇总」,非管理员两处均不可见。(e2e A8 + curl 冒烟 + 截图;员工壳结构上无此入口)
- [x] AC2(报数):构造某日两个供应商、多人点餐且含 1 笔已取消订单,份数仅计 ACTIVE,各组菜品份数、合计份数、人数正确。(e2e A1a-A1c)
- [x] AC3(明细):同一筛选下明细行数=ACTIVE 订单数,每行菜品与该订单 `oa_meal_order_items` 一致。(e2e A2a-A2b)
- [x] AC4(按人):0 次启用用户出现在列表;取消订单后该用户合计减 1;餐次筛选后仅统计该餐次。(e2e A3a-A3c、A6)
- [x] AC5(未点):仅「有有效发布菜单且未停餐」的餐次产生名单;禁用用户不出现;待重新确认用户出现且标注状态原因。(e2e A4a-A5)
- [x] AC6(导出):4 个视图导出的 CSV 以 Excel 打开中文正常,内容与页面当前筛选一致(含 BOM 字节验证)。(e2e A9a-A9i)
- [x] AC7(响应式):页面在 2560/1440/768/390 视口无非预期横向溢出,移动端可正常浏览与操作。(四视口截图 overflow=0,含未点 Tab)
- [x] AC8(不回归):`vendor/bin/php-cs-fixer fix --config=.php-cs-fixer.php --diff` 通过;`node --check` 通过(summary.js、common.js);既有页面与接口行为不变。(cs-fixer 0 修复、psalm 无错误、check 代理核验纯增量)

## Out of Scope

- xlsx 多 sheet 导出(后续任务)。
- 员工端汇总视图、分视图权限拆分。
- 既有点餐、点餐记录页面与接口的行为变更。
- 「应点人群」排除特定部门/人员的配置能力。

## Technical Notes

数据事实(实现依据):

- 订单主表 `oa_meal_orders`(user_id, meal_date, meal_type, supplier_id, status, revision_no),唯一键 user+date+mealType,已有索引 `idx_meal_order_date_type_status`(`migrations/M260718000001CreateMealOrderTables.php:15`);实际表名带 `v2_` 前缀,SQL 一律用 `{{%oa_...}}` 模板写法。
- 菜品快照在 `oa_meal_order_items`(name/category/category_name/sort_order),按名称聚合(同文件 `:41`)。
- 餐次 1早/2午/3晚(`src/MealOrder/MealOrder.php:27`);有效统计仅 `STATUS_ACTIVE=1`(`MealOrder.php:25`,spec meal-order-guidelines §3)。
- 用户:status 1启用/0禁用;branch 部门(1技术 2行政人事财务 3市场 4美术 5客服 6运营 8直播);管理员=`branch===1 || is_admin===1`(`src/User/User.php:34`)。
- 有效发布=`oa_meal_menu_publications.publication_status=1`;停餐=`oa_meal_slots.service_status=2`(`src/MealMenu/MenuRepository.php:278`、`src/MealOrder/PublishedMenuReader.php:60`)。
- 筛选实现参照 `src/MealOrder/OrderFilter` 与 `OrderRepository::where()`(`src/MealOrder/OrderRepository.php:264`)。

架构约束:

- 分层 Action→Service→Repository(手写参数化 SQL);统一 JSON envelope;新模块 `src/MealSummary` + `src/Web/MealSummary`。
- CSV 响应不走 ApiResponse:直接 `Response` + `text/csv` + `Content-Disposition` + `Body::create()`(参照 `src/Web/Page/PageRenderer.php:99`)。
- 页面壳:`PageRenderer::render()` 的 urls 需新增 `summary` 键(`src/Web/Page/PageRenderer.php:54`);前端新增 `public/static/app/summary.js`,导航改 `public/static/app/common.js`。
- 无数据库结构变更(无新迁移)。
- 运行、迁移与验证均在 Vagrant VM 内执行(spec environment-and-verification)。

详细技术设计见 `design.md`,执行清单见 `implement.md`。
