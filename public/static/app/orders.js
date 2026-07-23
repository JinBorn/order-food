/* 全员点餐记录：支持分页筛选，查看修订历史 */
(function () {
  const { createApp, ref, reactive, onMounted } = Vue;
  if (!App.user) { location.href = App.urls.login; return; }

  const MEALS = { 1: '早餐', 2: '午餐', 3: '晚餐' };
  const STATUSES = {
    1: '已点餐', 2: '用户取消', 3: '菜单更新待确认', 4: '管理员取消', 5: '菜单已撤回',
  };
  const STATUS_TYPES = { 1: 'success', 2: 'info', 3: 'warning', 4: 'danger', 5: 'warning' };

  const app = createApp({
    setup() {
      const loading = ref(false);
      const list = ref([]);
      const total = ref(0);
      const supplierOptions = ref([]);
      const revisions = ref([]);
      const revisionLoading = ref(false);
      const drawerVisible = ref(false);
      const currentOrder = ref(null);
      const dateRange = ref([]);
      // 默认为当前用户姓名关键字，看所有人的记录时重置即可清空
      const keywordDefault = App.user ? (App.user.real_name || App.user.username) : '';
      const filter = reactive({ page: 1, pageSize: 50, keyword: keywordDefault, branch: null, mealType: null, supplierId: null, status: null });

      function query() {
        const params = new URLSearchParams();
        Object.entries(filter).forEach(([key, value]) => { if (value !== null && value !== '') params.set(key, value); });
        if (dateRange.value?.length === 2) { params.set('from', dateRange.value[0]); params.set('to', dateRange.value[1]); }
        return params.toString();
      }

      async function load(reset = false) {
        if (reset) filter.page = 1;
        loading.value = true;
        try {
          const data = await App.http.get(`/api/meal-orders?${query()}`);
          list.value = data.items;
          total.value = data.total;
          supplierOptions.value = data.supplier_options || supplierOptions.value;
        } catch (error) {
          ElementPlus.ElMessage.error(error.message);
        } finally {
          loading.value = false;
        }
      }

      function reset() {
        Object.assign(filter, { page: 1, keyword: '', branch: null, mealType: null, supplierId: null, status: null });
        dateRange.value = [];
        load();
      }

      async function openRevisions(row) {
        currentOrder.value = row;
        drawerVisible.value = true;
        revisionLoading.value = true;
        try {
          const data = await App.http.get(`/api/meal-orders/${row.id}/revisions`);
          revisions.value = data.items;
        } catch (error) {
          ElementPlus.ElMessage.error(error.message);
        } finally {
          revisionLoading.value = false;
        }
      }

      function itemNames(items) { return items.map((item) => item.name).join('、'); }
      function statusType(status) { return STATUS_TYPES[status] || 'info'; }
      function selectedFromRevision(revision) { return revision.snapshot?.selected_items || []; }
      function goOrdering() { location.href = App.urls.ordering; }

      onMounted(() => load());
      return {
        loading, list, total, supplierOptions, revisions, revisionLoading, drawerVisible, currentOrder, dateRange, filter,
        MEALS, STATUSES, STATUS_TYPES, load, reset, openRevisions, itemNames, statusType, selectedFromRevision, goOrdering,
        branchOptions: App.branchOptions(), branchName: App.branchName,
      };
    },
    template: `
      <app-header active="orders"></app-header>
      <main class="app-main orders-workspace">
        <div class="page-heading orders-heading"><div><h1 class="page-title">大家的点餐记录</h1><p>查看大家的点餐情况，便于协调用餐</p></div><el-button type="primary" @click="goOrdering"><el-icon><Dish /></el-icon>去点餐</el-button></div>

        <div class="page-card filter-card">
          <div class="toolbar-filters">
            <el-input v-model="filter.keyword" placeholder="搜索姓名或用户名" clearable style="width: 220px" @keyup.enter="load(true)" @clear="load(true)">
              <template #prefix><el-icon><Search /></el-icon></template>
            </el-input>
            <el-select v-model="filter.branch" placeholder="全部部门" clearable style="width: 150px" @change="load(true)"><el-option v-for="item in branchOptions" :key="item.value" :label="item.label" :value="item.value" /></el-select>
            <el-date-picker v-model="dateRange" type="daterange" value-format="YYYY-MM-DD" start-placeholder="开始日期" end-placeholder="结束日期" style="width: 240px" />
            <el-select v-model="filter.mealType" placeholder="全部餐次" clearable style="width: 110px" @change="load(true)"><el-option v-for="(name, value) in MEALS" :key="value" :label="name" :value="Number(value)" /></el-select>
            <el-select v-model="filter.supplierId" placeholder="全部供应商" clearable style="width: 150px" @change="load(true)"><el-option v-for="item in supplierOptions" :key="item.id" :label="item.name" :value="item.id" /></el-select>
            <el-select v-model="filter.status" placeholder="全部状态" clearable style="width: 130px" @change="load(true)"><el-option v-for="(name, value) in STATUSES" :key="value" :label="name" :value="Number(value)" /></el-select>
            <el-button type="primary" @click="load(true)">查询</el-button><el-button @click="reset">重置</el-button>
          </div>
        </div>

        <div class="page-card table-card" v-loading="loading">
          <div class="table-card-head"><strong>点餐记录</strong><span>共 {{ total }} 条</span></div>
          <el-table :data="list" class="desktop-table">
            <el-table-column prop="user_name" label="人员" min-width="110" />
            <el-table-column label="分部" min-width="110"><template #default="scope">{{ branchName(scope.row.branch) }}</template></el-table-column>
            <el-table-column prop="meal_date" label="日期" width="112" />
            <el-table-column prop="meal_type_name" label="餐次" width="76" />
            <el-table-column prop="supplier_name" label="供应商" min-width="120" />
            <el-table-column label="已选菜品" min-width="220" show-overflow-tooltip><template #default="scope">{{ itemNames(scope.row.items) || '-' }}</template></el-table-column>
            <el-table-column label="状态" min-width="150"><template #default="scope"><el-tag disable-transitions :type="statusType(scope.row.status)">{{ scope.row.status_name }}</el-tag></template></el-table-column>
            <el-table-column prop="updated_at" label="更新时间" width="160" />
            <el-table-column label="操作" width="96" fixed="right"><template #default="scope"><el-button size="small" type="primary" plain @click="openRevisions(scope.row)">历史</el-button></template></el-table-column>
          </el-table>

          <div class="mobile-cards order-mobile-cards">
            <article class="order-record-card" v-for="row in list" :key="row.id" @click="openRevisions(row)">
              <header><div><strong>{{ row.user_name }}</strong><span>{{ branchName(row.branch) }}</span></div><el-tag size="small" disable-transitions :type="statusType(row.status)">{{ row.status_name }}</el-tag></header>
              <div class="order-record-meta"><span>{{ row.meal_date }}</span><span>{{ row.meal_type_name }}</span><span>{{ row.supplier_name }}</span></div>
              <p>{{ itemNames(row.items) || '暂无产品明细' }}</p><small>更新于 {{ row.updated_at }}</small>
            </article>
          </div>

          <div class="pagination-bar"><el-pagination v-model:current-page="filter.page" :page-size="filter.pageSize" :total="total" layout="total, prev, pager, next" @current-change="load" /></div>
        </div>
      </main>

      <el-drawer v-model="drawerVisible" title="订单修订历史" size="min(520px, 92vw)" class="order-history-drawer">
        <div v-if="currentOrder" class="history-order-summary"><strong>{{ currentOrder.user_name }} — {{ currentOrder.meal_date }} {{ currentOrder.meal_type_name }}</strong><span>{{ currentOrder.supplier_name }}</span></div>
        <div v-loading="revisionLoading" class="revision-list">
          <article v-for="revision in revisions" :key="revision.revision_no">
            <div class="revision-dot"></div><div class="revision-card"><header><strong>#{{ revision.revision_no }} {{ revision.action_name }}</strong><el-tag size="small" disable-transitions :type="statusType(revision.status)">{{ revision.status_name }}</el-tag></header><p>{{ itemNames(selectedFromRevision(revision)) || '无产品选择' }}</p><small>{{ revision.created_at }}<template v-if="revision.snapshot.reason"> · {{ revision.snapshot.reason }}</template></small></div>
          </article>
        </div>
      </el-drawer>
    `,
  });

  App.mount(app);
})();
