/* 操作日志（管理员）：全部写操作与登录事件的审计流水，支持时间/操作人/模块/结果筛选与分页 */
(function () {
  const { createApp, ref, reactive, onMounted } = Vue;

  // 未登录或非管理员，前端先行拦截跳转。
  if (!App.user) {
    location.href = App.urls.login;
    return;
  }
  if (!App.user.is_administrator) {
    location.href = App.urls.ordering;
    return;
  }

  const RESULT_OPTIONS = [
    { value: '', label: '全部结果' },
    { value: '1', label: '成功' },
    { value: '0', label: '失败' },
  ];

  function formatDate(date) {
    const y = date.getFullYear();
    const m = String(date.getMonth() + 1).padStart(2, '0');
    const d = String(date.getDate()).padStart(2, '0');
    return y + '-' + m + '-' + d;
  }

  // 默认时间范围：最近 7 天（今天-6 ~ 今天）
  function defaultRange() {
    const end = new Date();
    const start = new Date();
    start.setDate(end.getDate() - 6);
    return [formatDate(start), formatDate(end)];
  }

  const app = createApp({
    setup() {
      const loading = ref(false);
      const list = ref([]);
      const total = ref(0);
      const page = ref(1);
      const pageSize = 20;
      const dateRange = ref(defaultRange());
      const filters = reactive({ keyword: '', module: '', result: '' });
      const moduleOptions = ref([]);
      // 手机卡片当前展开的记录 id（0 = 全部收起）
      const expandedId = ref(0);
      // 已加载的筛选签名：签名未变不重复请求（与 summary.js 一致）
      let loadedSignature = null;

      function buildQuery() {
        const params = new URLSearchParams();
        if (Array.isArray(dateRange.value) && dateRange.value.length === 2) {
          params.set('date_from', dateRange.value[0]);
          params.set('date_to', dateRange.value[1]);
        }
        const keyword = filters.keyword.trim();
        if (keyword) params.set('keyword', keyword);
        if (filters.module !== '') params.set('module', filters.module);
        if (filters.result !== '') params.set('result', filters.result);
        params.set('page', String(page.value));
        params.set('page_size', String(pageSize));
        return params.toString();
      }

      async function load() {
        if (loading.value) return;
        const signature = buildQuery();
        if (loadedSignature === signature) return;
        loading.value = true;
        try {
          const data = await App.http.get('/api/operation-logs?' + signature);
          list.value = data.items || [];
          total.value = Number(data.total) || 0;
          if (Array.isArray(data.module_options) && data.module_options.length > 0) {
            moduleOptions.value = data.module_options;
          }
          expandedId.value = 0;
          loadedSignature = signature;
        } catch (error) {
          ElementPlus.ElMessage.error(error.message);
        } finally {
          loading.value = false;
        }
      }

      function search() {
        page.value = 1;
        load();
      }

      function reset() {
        dateRange.value = defaultRange();
        filters.keyword = '';
        filters.module = '';
        filters.result = '';
        search();
      }

      function changePage(next) {
        page.value = next;
        load();
      }

      function isSuccess(row) {
        return Number(row.result) === 1;
      }

      // 参数摘要 JSON 格式化；后端可能返回对象或 JSON 字符串，均兼容
      function paramsText(row) {
        const raw = row.params;
        if (raw === null || raw === undefined || raw === '') return '';
        try {
          const value = typeof raw === 'string' ? JSON.parse(raw) : raw;
          if (value === null) return '';
          return JSON.stringify(value, null, 2);
        } catch (e) {
          return String(raw);
        }
      }

      function toggleCard(row) {
        expandedId.value = expandedId.value === row.id ? 0 : row.id;
      }

      onMounted(load);

      return {
        loading, list, total, page, pageSize, dateRange, filters, moduleOptions, expandedId,
        RESULT_OPTIONS, load, search, reset, changePage, isSuccess, paramsText, toggleCard,
      };
    },
    template: `
      <app-header active="logs"></app-header>
      <main class="app-main">
        <div class="page-heading">
          <div class="page-heading-copy">
            <h1 class="page-title">操作日志</h1>
            <p>全部写操作与登录事件的审计流水，可按时间、操作人、模块与结果筛选</p>
          </div>
        </div>

        <div class="page-card filter-card">
          <div class="toolbar-filters logs-filter">
            <el-date-picker v-model="dateRange" type="daterange" value-format="YYYY-MM-DD" :clearable="false" start-placeholder="开始日期" end-placeholder="结束日期" style="width: 240px" @change="search" />
            <el-select v-model="filters.module" style="width: 150px" @change="search">
              <el-option value="" label="全部模块" />
              <el-option v-for="o in moduleOptions" :key="o.value" :label="o.label" :value="o.value" />
            </el-select>
            <el-select v-model="filters.result" style="width: 120px" @change="search">
              <el-option v-for="o in RESULT_OPTIONS" :key="o.value" :label="o.label" :value="o.value" />
            </el-select>
            <el-input v-model="filters.keyword" placeholder="搜索姓名或用户名" clearable style="width: 200px" @keyup.enter="search" @clear="search">
              <template #prefix><el-icon><Search /></el-icon></template>
            </el-input>
            <el-button type="primary" @click="search">查询</el-button>
            <el-button @click="reset">重置</el-button>
          </div>
        </div>

        <div class="page-card table-card" v-loading="loading">
          <div class="table-card-head"><strong>审计流水</strong><span>共 {{ total }} 条</span></div>

          <el-table :data="list" class="desktop-table logs-table">
            <el-table-column type="expand">
              <template #default="scope">
                <div class="logs-expand">
                  <p v-if="!isSuccess(scope.row) && scope.row.message" class="logs-expand-message">失败消息：{{ scope.row.message }}（业务码 {{ scope.row.code }}）</p>
                  <template v-if="paramsText(scope.row)">
                    <div class="logs-expand-label">请求参数摘要</div>
                    <pre class="logs-params">{{ paramsText(scope.row) }}</pre>
                  </template>
                  <p v-else class="text-muted logs-expand-none">该操作无参数摘要</p>
                </div>
              </template>
            </el-table-column>
            <el-table-column prop="created_at" label="时间" width="170" />
            <el-table-column label="操作人" min-width="110">
              <template #default="scope">{{ scope.row.user_name || '—' }}</template>
            </el-table-column>
            <el-table-column prop="module_name" label="模块" width="100" />
            <el-table-column prop="action" label="动作" min-width="130" />
            <el-table-column label="目标" min-width="150" show-overflow-tooltip>
              <template #default="scope">{{ scope.row.target || '—' }}</template>
            </el-table-column>
            <el-table-column label="结果" min-width="150">
              <template #default="scope">
                <el-tag size="small" disable-transitions :type="isSuccess(scope.row) ? 'success' : 'danger'">{{ scope.row.result_name }}</el-tag>
                <div v-if="!isSuccess(scope.row) && scope.row.message" class="logs-result-message">{{ scope.row.message }}</div>
              </template>
            </el-table-column>
            <el-table-column prop="ip" label="IP" width="130" />
          </el-table>

          <div class="mobile-cards logs-mobile-cards">
            <article class="logs-card" v-for="row in list" :key="row.id" @click="toggleCard(row)">
              <header>
                <div><strong>{{ row.user_name || '—' }}</strong><span>{{ row.created_at }}</span></div>
                <el-tag size="small" disable-transitions :type="isSuccess(row) ? 'success' : 'danger'">{{ row.result_name }}</el-tag>
              </header>
              <div class="logs-card-meta">
                <span>{{ row.module_name }}</span>
                <span>{{ row.action }}</span>
                <span v-if="row.target">{{ row.target }}</span>
              </div>
              <p v-if="!isSuccess(row) && row.message" class="logs-card-message">{{ row.message }}</p>
              <div v-if="expandedId === row.id" class="logs-card-detail">
                <pre v-if="paramsText(row)" class="logs-params">{{ paramsText(row) }}</pre>
                <p v-else class="text-muted logs-expand-none">该操作无参数摘要</p>
                <small>IP：{{ row.ip || '—' }}</small>
              </div>
              <small v-else class="logs-card-hint">点按查看参数摘要</small>
            </article>
            <el-empty v-if="!loading && list.length === 0" description="筛选范围内暂无操作记录" />
          </div>

          <div class="pagination-bar">
            <el-pagination background layout="total, prev, pager, next" :total="total" :page-size="pageSize" :current-page="page" @current-change="changePage" />
          </div>
        </div>
      </main>
    `,
  });

  App.mount(app);
})();
