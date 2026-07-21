/* 供应商管理：名称、启用状态、可选备注。 */
(function () {
  const { createApp, ref, reactive, onMounted } = Vue;
  if (!App.user) { location.href = App.urls.login; return; }
  if (!App.user.is_administrator) { location.href = App.urls.ordering; return; }

  const app = createApp({
    setup() {
      const loading = ref(false);
      const items = ref([]);
      const dialogVisible = ref(false);
      const saving = ref(false);
      const form = reactive({ id: 0, name: '', note: '' });

      async function load() {
        loading.value = true;
        try { items.value = (await App.http.get('/api/meal-suppliers')).items; }
        catch (e) { ElementPlus.ElMessage.error(e.message); }
        finally { loading.value = false; }
      }
      function open(row) {
        Object.assign(form, row ? { id: row.id, name: row.name, note: row.note || '' } : { id: 0, name: '', note: '' });
        dialogVisible.value = true;
      }
      async function save() {
        if (!form.name.trim()) { ElementPlus.ElMessage.warning('请输入供应商名称'); return; }
        saving.value = true;
        try {
          await App.http.post('/api/meal-suppliers', { id: form.id, name: form.name, note: form.note });
          ElementPlus.ElMessage.success('保存成功'); dialogVisible.value = false; load();
        } catch (e) { ElementPlus.ElMessage.error(e.message); }
        finally { saving.value = false; }
      }
      async function toggle(row) {
        const status = row.status === 1 ? 0 : 1;
        try {
          await ElementPlus.ElMessageBox.confirm(`确定${status ? '启用' : '停用'}供应商「${row.name}」吗？`, '提示');
          await App.http.patch(`/api/meal-suppliers/${row.id}/status`, { status });
          ElementPlus.ElMessage.success('操作成功'); load();
        } catch (e) { if (e && e.message) ElementPlus.ElMessage.error(e.message); }
      }
      onMounted(load);
      return { loading, items, dialogVisible, saving, form, load, open, save, toggle };
    },
    template: `
      <app-header active="suppliers"></app-header>
      <div class="app-main">
        <div class="page-heading">
          <div class="page-heading-copy"><h1 class="page-title">供应商管理</h1><p>维护供餐单位的名称、状态和内部备注</p></div>
          <el-button type="primary" @click="open(null)"><el-icon><Plus /></el-icon>新增供应商</el-button>
        </div>
        <div class="page-card table-card">
          <div class="table-card-head"><strong>供应商资料库</strong><span>共 {{ items.length }} 家</span></div>
          <el-table :data="items" v-loading="loading" class="desktop-table" style="width: 100%">
            <el-table-column prop="name" label="供应商名称" min-width="220" />
            <el-table-column prop="note" label="内部备注" min-width="280"><template #default="{row}">{{ row.note || '—' }}</template></el-table-column>
            <el-table-column label="状态" width="110"><template #default="{row}"><el-tag :type="row.status === 1 ? 'success' : 'info'">{{ row.status === 1 ? '启用' : '停用' }}</el-tag></template></el-table-column>
            <el-table-column label="操作" width="190" fixed="right"><template #default="{row}"><el-button size="small" @click="open(row)">编辑</el-button><el-button size="small" :type="row.status === 1 ? 'warning' : 'success'" plain @click="toggle(row)">{{ row.status === 1 ? '停用' : '启用' }}</el-button></template></el-table-column>
          </el-table>
          <div class="user-cards" v-loading="loading">
            <div class="user-card" v-for="row in items" :key="row.id">
              <div class="card-title"><strong>{{row.name}}</strong><el-tag size="small" :type="row.status === 1 ? 'success' : 'info'">{{row.status === 1 ? '启用' : '停用'}}</el-tag></div>
              <div class="text-muted">{{row.note || '暂无内部备注'}}</div>
              <div class="card-actions"><el-button size="small" @click="open(row)">编辑资料</el-button><el-button size="small" :type="row.status === 1 ? 'warning' : 'success'" plain @click="toggle(row)">{{row.status === 1 ? '停用' : '启用'}}</el-button></div>
            </div>
            <el-empty v-if="!loading && items.length === 0" description="还没有供应商，点击右上角新增" />
          </div>
        </div>
      </div>
      <el-dialog v-model="dialogVisible" :title="form.id ? '编辑供应商' : '新增供应商'" width="480px" align-center>
        <el-form label-width="84px"><el-form-item label="名称" required><el-input v-model="form.name" maxlength="120" placeholder="例如：大米先生" /></el-form-item><el-form-item label="内部备注"><el-input v-model="form.note" type="textarea" :rows="4" maxlength="500" show-word-limit placeholder="可填写联系人、供餐特点等信息" /></el-form-item></el-form>
        <template #footer><el-button @click="dialogVisible=false">取消</el-button><el-button type="primary" :loading="saving" @click="save">保存供应商</el-button></template>
      </el-dialog>`,
  });
  App.mount(app);
})();
