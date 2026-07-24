# 点餐汇总及导出 — 执行清单

前置:实现/检查子代理派发时,提示词首行必须是 `Active task: .trellis/tasks/07-23-meal-summary-export`;上下文按 implement.jsonl → prd.md → design.md → implement.md 顺序加载。实现阶段不执行 git commit(提交在 Phase 3.4 由主会话完成)。

## 一、后端(先于前端)

- [x] 1. `src/MealSummary/SummaryFilter.php`:`fromQuery()` 校验日期格式、from<=to、跨度<=62 天、mealType∈{1,2,3}、branch int、keyword trim;缺省日期=今天(Asia/Shanghai)。
- [x] 2. `src/MealSummary/SummaryRepository.php`:`dishRows()`+`dishGroupTotals()`、`detailOrders()`+`itemsByOrderIds()`、`userCounts()`、`missingRows()`(SQL 见 design.md;一律 `{{%oa_...}}` 前缀模板)。
- [x] 3. `src/MealSummary/SummaryService.php`:`dishes()/detail()/users()/missing()` 组装分组结构;`export(string $view, SummaryFilter $f): array{filename, headers, rows}`;部门中文名映射复用/新增于 `User.php` 侧常量。
- [x] 4. `src/Web/MealSummary/` 四个 JSON Action + `ExportAction`(CSV:BOM + fputcsv + Content-Disposition,参照 design.md「CSV 规格」)。
- [x] 5. `config/common/routes.php`:`/api/meal-summary/{dishes,detail,users,missing,export}` 5 条 GET,全挂 `AdminMiddleware`;页面路由 `GET /summary` → `SummaryPageAction`(`page.summary`)。
- [x] 6. `src/Web/Page/SummaryPageAction.php`;`PageRenderer.php` urls 增加 `summary` 键。

## 二、前端

- [x] 7. `public/static/app/common.js`:meta 表加 `summary: {title:'点餐汇总', eyebrow:...}`;管理端侧栏「点餐记录」后加按钮(icon 建议 Histogram/DataAnalysis);手机「更多管理」抽屉加入口。仅管理员壳可见(侧栏本身已是 admin-only,抽屉入口同现有模式)。
- [x] 8. `public/static/app/summary.js`:筛选卡(日期范围/餐次/部门/姓名 + 查询/重置)+ 4 Tab 惰性加载 + 分组/表格渲染 + 各 Tab 导出按钮(location.href 拼 query)。
- [x] 9. `public/static/app/app.css`:summary 增量样式,优先复用既有筛选卡、表格卡、分组卡类与设计 token;补移动端断点规则。

## 三、验证(全部在 Vagrant VM 内跑服务端命令)

VM 命令模板(PowerShell):`Set-Location D:\ubuntu24.04; vagrant ssh --% -c "cd /www/43w-oa-v2 && <cmd>"`

- [x] 10. 代码规范:`vendor/bin/php-cs-fixer fix --config=.php-cs-fixer.php --diff`(VM 内 `php vendor/bin/php-cs-fixer ...`)。
- [x] 11. 静态检查:`php vendor/bin/psalm --no-cache`(关注新增文件无新增错误)。
- [x] 12. `node --check public/static/app/summary.js` 与 `common.js`(Windows 侧)。
- [x] 13. API 冒烟(VM 内 `curl -H "Host: oa-v2.me" http://127.0.0.1/...`):未登录 401;非管理员账号 403;管理员 4 端点返回 200 且结构符合 design.md;export 响应头 `text/csv` 且响应体前 3 字节为 EF BB BF。
- [x] 14. 口径 e2e(参照 memory/spec 的造数流程,临时账号+真实 API 造数):两个供应商、≥3 人点餐、1 笔用户取消、1 笔待重新确认 → 逐一核对 AC2–AC5 的数字与名单;完毕按归属清理数据。
- [x] 15. UI 验证:无头 Chrome 截图 2560/1440/768/390(390 用 iframe 驱动页模拟,勿用 --window-size);检查无横向溢出、Tab/筛选/导出可用(AC7)。
- [x] 16. CSV 内容核对:导出文件行数与页面一致,Excel(或字节检查)确认 BOM 中文正常(AC6)。

## 四、收尾(Phase 3)

- [x] 17. 3.3 更新 spec:新增 `.trellis/spec/backend/meal-summary-guidelines.md`(端点契约、4 视图口径、CSV 规格、62 天上限),backend index 登记。
- [x] 18. 清理本任务的临时驱动页/临时账号(注意:`public/tmp-measure.html` 属于 07-21 任务,勿动勿删)。
- [x] 19. 3.4 提交(单 commit,含前后端与 spec)。

## 风险与回滚点

- 既有文件仅 4 处增量(routes / PageRenderer / common.js / app.css),异常回滚=revert 单 commit;无迁移。
- `missing` SQL 最复杂:第 14 步先以已知样例数据核对(含停餐、无菜单日、禁用用户三个反例)再联前端。
- 手写 SQL 忘写 `{{%...}}` 前缀会打到旧系统同名表(库内有无前缀旧表)——检查阶段逐条核对。
- `users` 视图 `SUM(bool)` 的 NULL 坑已在 design.md 标注 COALESCE。
