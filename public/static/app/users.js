/* 用户管理页：列表（筛选/分页）+ 创建/编辑/禁用/重置密码/设管理员。桌面表格 + 手机卡片。 */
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

  const app = createApp({
    setup() {
      const loading = ref(false);
      const list = ref([]);
      const total = ref(0);
      const filters = reactive({ keyword: '', branch: null, status: null, page: 1, pageSize: 20 });
      const branchOptions = App.branchOptions();
      const statusOptions = [
        { value: 1, label: '启用' },
        { value: 0, label: '禁用' },
      ];

      // 创建/编辑对话框
      const dialogVisible = ref(false);
      const dialogMode = ref('create'); // create | edit
      const formRef = ref(null);
      const form = reactive({ id: 0, username: '', real_name: '', branch: 1, password: '' });
      const saving = ref(false);

      const rules = {
        username: [{ required: true, message: '请输入用户名', trigger: 'blur' }],
        real_name: [{ required: true, message: '请输入姓名', trigger: 'blur' }],
        branch: [{ required: true, message: '请选择部门', trigger: 'change' }],
        password: [{ required: true, message: '请输入初始密码', trigger: 'blur' }],
      };

      async function load() {
        loading.value = true;
        try {
          const params = new URLSearchParams();
          params.set('page', filters.page);
          params.set('pageSize', filters.pageSize);
          if (filters.keyword) params.set('keyword', filters.keyword);
          if (filters.branch !== null) params.set('branch', filters.branch);
          if (filters.status !== null) params.set('status', filters.status);
          const data = await App.http.get('/api/users?' + params.toString());
          list.value = data.items;
          total.value = data.total;
        } catch (e) {
          ElementPlus.ElMessage.error(e.message);
        } finally {
          loading.value = false;
        }
      }

      function search() {
        filters.page = 1;
        load();
      }

      function resetFilters() {
        filters.keyword = '';
        filters.branch = null;
        filters.status = null;
        search();
      }

      function openCreate() {
        dialogMode.value = 'create';
        Object.assign(form, { id: 0, username: '', real_name: '', branch: 1, password: '' });
        dialogVisible.value = true;
      }

      function openEdit(row) {
        dialogMode.value = 'edit';
        Object.assign(form, { id: row.id, username: row.username, real_name: row.real_name, branch: row.branch, password: '' });
        dialogVisible.value = true;
      }

      async function save() {
        if (!formRef.value) return;
        try {
          await formRef.value.validate();
        } catch (e) {
          return;
        }
        saving.value = true;
        try {
          if (dialogMode.value === 'create') {
            await App.http.post('/api/users', {
              username: form.username,
              real_name: form.real_name,
              branch: form.branch,
              password: form.password,
            });
            ElementPlus.ElMessage.success('创建成功');
          } else {
            await App.http.put('/api/users/' + form.id, {
              real_name: form.real_name,
              branch: form.branch,
            });
            ElementPlus.ElMessage.success('保存成功');
          }
          dialogVisible.value = false;
          load();
        } catch (e) {
          ElementPlus.ElMessage.error(e.message);
        } finally {
          saving.value = false;
        }
      }

      async function toggleStatus(row) {
        const next = row.status === 1 ? 0 : 1;
        const word = next === 1 ? '启用' : '禁用';
        try {
          await ElementPlus.ElMessageBox.confirm(`确定要${word}用户「${row.username}」吗？`, '提示', { type: 'warning' });
        } catch (e) {
          return;
        }
        try {
          await App.http.patch('/api/users/' + row.id + '/status', { status: next });
          ElementPlus.ElMessage.success(word + '成功');
          load();
        } catch (e) {
          ElementPlus.ElMessage.error(e.message);
        }
      }

      async function toggleAdmin(row) {
        const next = row.is_admin === 1 ? 0 : 1;
        const word = next === 1 ? '设为管理员' : '取消管理员';
        try {
          await ElementPlus.ElMessageBox.confirm(`确定要将用户「${row.username}」${word}吗？`, '提示', { type: 'warning' });
        } catch (e) {
          return;
        }
        try {
          await App.http.patch('/api/users/' + row.id + '/admin', { is_admin: next });
          ElementPlus.ElMessage.success('操作成功');
          load();
        } catch (e) {
          ElementPlus.ElMessage.error(e.message);
        }
      }

      async function resetPassword(row) {
        let value;
        try {
          const r = await ElementPlus.ElMessageBox.prompt(
            `为用户「${row.username}」设置新密码（至少 6 位）`,
            '重置密码',
            { inputType: 'password', inputPattern: /.{6,}/, inputErrorMessage: '密码至少 6 位' }
          );
          value = r.value;
        } catch (e) {
          return;
        }
        try {
          await App.http.patch('/api/users/' + row.id + '/password', { password: value });
          ElementPlus.ElMessage.success('密码已重置');
        } catch (e) {
          ElementPlus.ElMessage.error(e.message);
        }
      }

      onMounted(load);

      return {
        loading, list, total, filters, branchOptions, statusOptions,
        dialogVisible, dialogMode, formRef, form, rules, saving,
        branchName: App.branchName, statusName: App.statusName,
        load, search, resetFilters, openCreate, openEdit, save,
        toggleStatus, toggleAdmin, resetPassword,
      };
    },
    template: `
      <app-header active="users"></app-header>
      <div class="app-main">
        <div class="page-heading">
          <div class="page-heading-copy">
            <h1 class="page-title">用户管理</h1>
            <p>管理员工账号、部门、启用状态和管理员权限</p>
          </div>
          <el-button type="primary" @click="openCreate"><el-icon><Plus /></el-icon>新建用户</el-button>
        </div>

        <div class="page-card filter-card">
          <div class="toolbar-filters">
            <el-input v-model="filters.keyword" placeholder="搜索用户名或姓名" clearable style="width: 220px" @keyup.enter="search" @clear="search">
              <template #prefix><el-icon><Search /></el-icon></template>
            </el-input>
            <el-select v-model="filters.branch" placeholder="全部部门" clearable style="width: 150px" @change="search">
              <el-option v-for="o in branchOptions" :key="o.value" :label="o.label" :value="o.value" />
            </el-select>
            <el-select v-model="filters.status" placeholder="全部状态" clearable style="width: 130px" @change="search">
              <el-option v-for="o in statusOptions" :key="o.value" :label="o.label" :value="o.value" />
            </el-select>
            <el-button type="primary" @click="search">查询</el-button>
            <el-button @click="resetFilters">重置</el-button>
          </div>
        </div>

        <div class="page-card table-card">
          <div class="table-card-head"><strong>员工账号</strong><span>共 {{ total }} 人</span></div>

          <!-- 桌面端表格 -->
          <el-table :data="list" v-loading="loading" class="desktop-table" style="width: 100%">
            <el-table-column prop="id" label="ID" width="70" />
            <el-table-column prop="username" label="用户名" min-width="120" />
            <el-table-column prop="real_name" label="姓名" min-width="100" />
            <el-table-column label="部门" min-width="120">
              <template #default="{ row }">{{ row.branch_name }}</template>
            </el-table-column>
            <el-table-column label="状态" width="90">
              <template #default="{ row }">
                <el-tag :type="row.status === 1 ? 'success' : 'info'">{{ row.status_name }}</el-tag>
              </template>
            </el-table-column>
            <el-table-column label="管理员" width="90">
              <template #default="{ row }">
                <el-tag v-if="row.is_administrator" :type="row.is_admin === 1 ? 'warning' : ''" effect="plain">
                  {{ row.is_admin === 1 ? '管理员' : '部门授权' }}
                </el-tag>
                <span v-else class="text-muted">—</span>
              </template>
            </el-table-column>
            <el-table-column label="操作" width="380" fixed="right">
              <template #default="{ row }">
                <el-button size="small" @click="openEdit(row)">编辑</el-button>
                <el-button size="small" :type="row.status === 1 ? 'warning' : 'success'" @click="toggleStatus(row)">
                  {{ row.status === 1 ? '禁用' : '启用' }}
                </el-button>
                <el-button size="small" @click="resetPassword(row)">重置密码</el-button>
                <el-button size="small" type="primary" plain @click="toggleAdmin(row)">
                  {{ row.is_admin === 1 ? '取消管理员' : '设管理员' }}
                </el-button>
              </template>
            </el-table-column>
          </el-table>

          <!-- 手机端卡片 -->
          <div class="user-cards" v-loading="loading">
            <div class="user-card" v-for="row in list" :key="row.id">
              <div class="card-title">
                <div><strong>{{ row.real_name }}</strong><div class="text-muted">@{{ row.username }}</div></div>
                <el-tag size="small" :type="row.status === 1 ? 'success' : 'info'">{{ row.status_name }}</el-tag>
              </div>
              <div class="row"><span class="label">部门</span><span>{{ row.branch_name }}</span></div>
              <div class="row">
                <span class="label">权限</span>
                <span>{{ row.is_administrator ? (row.is_admin === 1 ? '管理员' : '部门授权') : '普通员工' }}</span>
              </div>
              <div class="card-actions">
                <el-button size="small" @click="openEdit(row)">编辑</el-button>
                <el-button size="small" :type="row.status === 1 ? 'warning' : 'success'" @click="toggleStatus(row)">
                  {{ row.status === 1 ? '禁用' : '启用' }}
                </el-button>
                <el-button size="small" @click="resetPassword(row)">重置密码</el-button>
                <el-button size="small" type="primary" plain @click="toggleAdmin(row)">
                  {{ row.is_admin === 1 ? '取消管理员' : '设管理员' }}
                </el-button>
              </div>
            </div>
            <el-empty v-if="!loading && list.length === 0" description="暂无数据" />
          </div>

          <div class="pagination-bar">
            <el-pagination
              background
              layout="total, prev, pager, next"
              :total="total"
              :page-size="filters.pageSize"
              :current-page="filters.page"
              @current-change="(p) => { filters.page = p; load(); }"
            />
          </div>
        </div>
      </div>

      <el-dialog v-model="dialogVisible" :title="dialogMode === 'create' ? '新建用户' : '编辑用户'" width="480px" align-center>
        <el-form ref="formRef" :model="form" :rules="rules" label-width="88px">
          <el-form-item label="用户名" prop="username">
            <el-input v-model="form.username" :disabled="dialogMode === 'edit'" placeholder="登录用户名" />
          </el-form-item>
          <el-form-item label="姓名" prop="real_name">
            <el-input v-model="form.real_name" placeholder="真实姓名" />
          </el-form-item>
          <el-form-item label="部门" prop="branch">
            <el-select v-model="form.branch" placeholder="请选择部门" style="width: 100%">
              <el-option v-for="o in branchOptions" :key="o.value" :label="o.label" :value="o.value" />
            </el-select>
          </el-form-item>
          <el-form-item v-if="dialogMode === 'create'" label="初始密码" prop="password">
            <el-input v-model="form.password" type="password" placeholder="至少 6 位" show-password />
          </el-form-item>
        </el-form>
        <template #footer>
          <el-button @click="dialogVisible = false">取消</el-button>
          <el-button type="primary" :loading="saving" @click="save">保存</el-button>
        </template>
      </el-dialog>
    `,
  });

  App.mount(app);
})();
