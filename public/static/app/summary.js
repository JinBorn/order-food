/* 点餐汇总（管理员）：供应商报数 / 发餐明细 / 按人统计 / 未点名单，支持按筛选导出 CSV */
(function () {
  const { createApp, ref, reactive, computed, onMounted } = Vue;

  // 未登录或非管理员，前端先行拦截跳转。
  if (!App.user) {
    location.href = App.urls.login;
    return;
  }
  if (!App.user.is_administrator) {
    location.href = App.urls.ordering;
    return;
  }

  const MEALS = { 1: '早餐', 2: '午餐', 3: '晚餐' };

  const ENDPOINTS = {
    dishes: '/api/meal-summary/dishes',
    detail: '/api/meal-summary/detail',
    users: '/api/meal-summary/users',
    missing: '/api/meal-summary/missing',
  };

  function formatDate(date) {
    const y = date.getFullYear();
    const m = String(date.getMonth() + 1).padStart(2, '0');
    const d = String(date.getDate()).padStart(2, '0');
    return y + '-' + m + '-' + d;
  }

  const app = createApp({
    setup() {
      const today = formatDate(new Date());
      const activeTab = ref('dishes');
      const dateRange = ref([today, today]);
      const filters = reactive({ mealType: null, branch: null, keyword: '' });

      // 各 Tab 独立数据与 loading；signature 记录已加载的筛选签名，签名未变不重复请求。
      const states = reactive({
        dishes: { loading: false, signature: null, groups: [] },
        detail: { loading: false, signature: null, groups: [] },
        users: { loading: false, signature: null, items: [] },
        missing: { loading: false, signature: null, groups: [] },
      });

      const detailCount = computed(() => states.detail.groups.reduce((sum, g) => sum + g.orders.length, 0));
      const missingCount = computed(() => states.missing.groups.reduce((sum, g) => sum + g.users.length, 0));

      function buildQuery() {
        const params = new URLSearchParams();
        if (Array.isArray(dateRange.value) && dateRange.value.length === 2) {
          params.set('date_from', dateRange.value[0]);
          params.set('date_to', dateRange.value[1]);
        }
        if (filters.mealType !== null && filters.mealType !== '') params.set('meal_type', filters.mealType);
        if (filters.branch !== null && filters.branch !== '') params.set('branch', filters.branch);
        const keyword = filters.keyword.trim();
        if (keyword) params.set('keyword', keyword);
        return params.toString();
      }

      async function loadTab(name) {
        const state = states[name];
        if (!state || state.loading) return;
        const signature = buildQuery();
        if (state.signature === signature) return;
        state.loading = true;
        try {
          const data = await App.http.get(ENDPOINTS[name] + '?' + signature);
          if (name === 'users') {
            // 计数列转数字，保证 el-table sortable 按数值排序。
            state.items = (data.items || []).map((row) => ({
              ...row,
              breakfast_count: Number(row.breakfast_count) || 0,
              lunch_count: Number(row.lunch_count) || 0,
              dinner_count: Number(row.dinner_count) || 0,
              total_count: Number(row.total_count) || 0,
            }));
          } else {
            state.groups = data.groups || [];
          }
          state.signature = signature;
        } catch (error) {
          ElementPlus.ElMessage.error(error.message);
        } finally {
          state.loading = false;
        }
      }

      function search() {
        loadTab(activeTab.value);
      }

      function reset() {
        dateRange.value = [today, today];
        filters.mealType = null;
        filters.branch = null;
        filters.keyword = '';
        search();
      }

      function exportCsv(view) {
        const query = buildQuery();
        location.href = '/api/meal-summary/export?view=' + view + (query ? '&' + query : '');
      }

      function itemNames(items) {
        return (items || []).join('、') || '—';
      }

      function showEmpty(name) {
        const state = states[name];
        if (state.loading || state.signature === null) return false;
        return name === 'users' ? state.items.length === 0 : state.groups.length === 0;
      }

      onMounted(() => loadTab('dishes'));

      return {
        MEALS, activeTab, dateRange, filters, states, detailCount, missingCount,
        loadTab, search, reset, exportCsv, itemNames, showEmpty,
        branchOptions: App.branchOptions(), branchName: App.branchName,
      };
    },
    template: `
      <app-header active="summary"></app-header>
      <main class="app-main">
        <div class="page-heading">
          <div class="page-heading-copy">
            <h1 class="page-title">点餐汇总</h1>
            <p>按供应商报数、发餐明细、人员统计与未点名单四个视角汇总，可按当前筛选导出 CSV</p>
          </div>
        </div>

        <div class="page-card filter-card">
          <div class="toolbar-filters summary-filter">
            <el-date-picker v-model="dateRange" type="daterange" value-format="YYYY-MM-DD" :clearable="false" start-placeholder="开始日期" end-placeholder="结束日期" style="width: 240px" @change="search" />
            <el-select v-model="filters.mealType" placeholder="全部餐次" clearable style="width: 110px" @change="search"><el-option v-for="(name, value) in MEALS" :key="value" :label="name" :value="Number(value)" /></el-select>
            <el-select v-model="filters.branch" placeholder="全部部门" clearable style="width: 150px" @change="search"><el-option v-for="o in branchOptions" :key="o.value" :label="o.label" :value="o.value" /></el-select>
            <el-input v-model="filters.keyword" placeholder="搜索姓名或用户名" clearable style="width: 200px" @keyup.enter="search" @clear="search">
              <template #prefix><el-icon><Search /></el-icon></template>
            </el-input>
            <el-button type="primary" @click="search">查询</el-button>
            <el-button @click="reset">重置</el-button>
          </div>
        </div>

        <div class="page-card table-card summary-card">
          <el-tabs v-model="activeTab" class="summary-tabs" @tab-change="loadTab">

            <el-tab-pane label="供应商报数" name="dishes">
              <div class="summary-pane" v-loading="states.dishes.loading">
                <div class="table-card-head summary-tab-head">
                  <strong>供应商报数</strong>
                  <div class="summary-head-actions">
                    <span>共 {{ states.dishes.groups.length }} 组</span>
                    <el-button size="small" type="primary" plain @click="exportCsv('dishes')"><el-icon><Download /></el-icon>导出 CSV</el-button>
                  </div>
                </div>
                <div class="summary-dish-grid">
                  <section class="summary-dish-card" v-for="g in states.dishes.groups" :key="g.meal_date + '-' + g.meal_type + '-' + g.supplier_id">
                    <header>
                      <div><strong>{{ g.meal_date }} {{ g.meal_type_name }}</strong><span>{{ g.supplier_name || '未知供应商' }}</span></div>
                      <span class="summary-dish-total">合计 {{ g.total_items }} 份 / {{ g.total_orders }} 人</span>
                    </header>
                    <el-table :data="g.dishes" size="small">
                      <el-table-column prop="name" label="菜名" min-width="130" />
                      <el-table-column label="类别" width="88"><template #default="scope">{{ scope.row.category_name || '—' }}</template></el-table-column>
                      <el-table-column prop="count" label="份数" width="64" align="right" />
                    </el-table>
                  </section>
                </div>
                <el-empty v-if="showEmpty('dishes')" description="筛选范围内暂无有效点餐" />
              </div>
            </el-tab-pane>

            <el-tab-pane label="发餐明细" name="detail">
              <div class="summary-pane" v-loading="states.detail.loading">
                <div class="table-card-head summary-tab-head">
                  <strong>发餐明细</strong>
                  <div class="summary-head-actions">
                    <span>共 {{ detailCount }} 人次</span>
                    <el-button size="small" type="primary" plain @click="exportCsv('detail')"><el-icon><Download /></el-icon>导出 CSV</el-button>
                  </div>
                </div>
                <section class="summary-group" v-for="g in states.detail.groups" :key="g.meal_date + '-' + g.meal_type">
                  <div class="summary-group-head"><strong>{{ g.meal_date }} {{ g.meal_type_name }}</strong><span>{{ g.orders.length }} 人</span></div>
                  <el-table :data="g.orders" class="desktop-table" size="small">
                    <el-table-column prop="user_name" label="姓名" min-width="100" />
                    <el-table-column label="部门" min-width="110"><template #default="scope">{{ branchName(scope.row.branch) }}</template></el-table-column>
                    <el-table-column label="供应商" min-width="120"><template #default="scope">{{ scope.row.supplier_name || '—' }}</template></el-table-column>
                    <el-table-column label="菜品" min-width="240" show-overflow-tooltip><template #default="scope">{{ itemNames(scope.row.items) }}</template></el-table-column>
                    <el-table-column prop="updated_at" label="更新时间" width="160" />
                  </el-table>
                  <div class="mobile-cards">
                    <article class="summary-order-card" v-for="o in g.orders" :key="o.user_id">
                      <header><strong>{{ o.user_name }}</strong><span>{{ branchName(o.branch) }}</span></header>
                      <p>{{ itemNames(o.items) }}</p>
                      <small>{{ o.supplier_name || '—' }} · 更新于 {{ o.updated_at }}</small>
                    </article>
                  </div>
                </section>
                <el-empty v-if="showEmpty('detail')" description="筛选范围内暂无有效点餐" />
              </div>
            </el-tab-pane>

            <el-tab-pane label="按人统计" name="users">
              <div class="summary-pane" v-loading="states.users.loading">
                <div class="table-card-head summary-tab-head">
                  <strong>按人统计</strong>
                  <div class="summary-head-actions">
                    <span>共 {{ states.users.items.length }} 人</span>
                    <el-button size="small" type="primary" plain @click="exportCsv('users')"><el-icon><Download /></el-icon>导出 CSV</el-button>
                  </div>
                </div>
                <el-table :data="states.users.items" class="desktop-table">
                  <el-table-column prop="user_name" label="姓名" sortable min-width="110" />
                  <el-table-column prop="branch" label="部门" sortable min-width="120"><template #default="scope">{{ branchName(scope.row.branch) }}</template></el-table-column>
                  <el-table-column prop="breakfast_count" label="早餐" sortable width="90" align="center" />
                  <el-table-column prop="lunch_count" label="午餐" sortable width="90" align="center" />
                  <el-table-column prop="dinner_count" label="晚餐" sortable width="90" align="center" />
                  <el-table-column prop="total_count" label="合计" sortable width="92" align="center" />
                </el-table>
                <div class="mobile-cards">
                  <div class="user-card" v-for="row in states.users.items" :key="row.user_id">
                    <div class="card-title">
                      <div><strong>{{ row.user_name }}</strong><div class="text-muted">{{ branchName(row.branch) }}</div></div>
                      <el-tag size="small" disable-transitions :type="row.total_count > 0 ? 'success' : 'info'">合计 {{ row.total_count }} 次</el-tag>
                    </div>
                    <div class="row"><span class="label">早餐</span><span>{{ row.breakfast_count }} 次</span></div>
                    <div class="row"><span class="label">午餐</span><span>{{ row.lunch_count }} 次</span></div>
                    <div class="row"><span class="label">晚餐</span><span>{{ row.dinner_count }} 次</span></div>
                  </div>
                </div>
                <el-empty v-if="showEmpty('users')" description="没有符合条件的启用用户" />
              </div>
            </el-tab-pane>

            <el-tab-pane label="未点名单" name="missing">
              <div class="summary-pane" v-loading="states.missing.loading">
                <div class="table-card-head summary-tab-head">
                  <strong>未点名单</strong>
                  <div class="summary-head-actions">
                    <span>共 {{ missingCount }} 人次</span>
                    <el-button size="small" type="primary" plain @click="exportCsv('missing')"><el-icon><Download /></el-icon>导出 CSV</el-button>
                  </div>
                </div>
                <section class="summary-group" v-for="g in states.missing.groups" :key="g.meal_date + '-' + g.meal_type">
                  <div class="summary-group-head"><strong>{{ g.meal_date }} {{ g.meal_type_name }}</strong><span>{{ g.users.length }} 人未点</span></div>
                  <div class="summary-missing-grid">
                    <div class="summary-missing-row" v-for="u in g.users" :key="u.user_id">
                      <strong>{{ u.user_name }}</strong>
                      <span>{{ branchName(u.branch) }}</span>
                      <el-tag size="small" disable-transitions :type="u.reason === '未点餐' ? 'danger' : 'warning'">{{ u.reason }}</el-tag>
                    </div>
                  </div>
                </section>
                <el-empty v-if="showEmpty('missing')" description="该范围内没有需要催办的未点记录" />
              </div>
            </el-tab-pane>

          </el-tabs>
        </div>
      </main>
    `,
  });

  App.mount(app);
})();
