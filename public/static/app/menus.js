/* 菜单管理：周视图、草稿、批量菜名、复制与发布。 */
(function () {
  const { createApp, ref, reactive, computed, onMounted } = Vue;
  if (!App.user) { location.href = App.urls.login; return; }
  if (!App.user.is_administrator) { location.href = App.urls.ordering; return; }

  const MEALS = { 1: '早餐', 2: '午餐', 3: '晚餐' };
  const RULES = [
    { value: 1, label: '单选 1 个' },
    { value: 2, label: '任选 X 个' },
    { value: 3, label: 'X 荤 X 素' },
    { value: 4, label: '主菜 N 选 1 + X 荤 X 素' },
  ];
  const pad = (number) => String(number).padStart(2, '0');
  const formatDate = (date) => `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`;
  const today = formatDate(new Date());

  function monday(date) {
    const result = new Date(date);
    const day = result.getDay() || 7;
    result.setDate(result.getDate() - day + 1);
    result.setHours(0, 0, 0, 0);
    return result;
  }

  function addDays(date, days) {
    const result = new Date(date);
    result.setDate(result.getDate() + days);
    return result;
  }

  function lines(text) {
    return text.split(/\r?\n/).map((value) => value.trim()).filter(Boolean);
  }

  const app = createApp({
    setup() {
      const loading = ref(false);
      const saving = ref(false);
      const week = ref({ days: [] });
      const suppliers = ref([]);
      const weekStart = ref(formatDate(monday(addDays(new Date(), 7))));
      const proxyDialogVisible = ref(false);
      const proxyLoading = ref(false);
      const proxyUsers = ref([]);
      const proxyForm = reactive({ user_id: null, date: '', meal_type: 2, supplier_id: null, publication_id: null });
      const proxyPublications = ref([]);
      const dialogVisible = ref(false);
      const copyDialogVisible = ref(false);
      const copySaving = ref(false);
      const copySource = ref(null);
      const copyTargetDate = ref('');
      const form = reactive({
        id: 0,
        date: '',
        meal_type: 2,
        supplier_id: null,
        rule_type: 1,
        choose_count: 1,
        meat_count: 1,
        veg_count: 1,
        main_count: 1,
        deadline_override: '',
        draft_revision: null,
        plain: '',
        main: '',
        meat: '',
        vegetable: '',
      });

      const weekLabel = computed(() => (
        week.value.days.length
          ? `${week.value.days[0].date} 至 ${week.value.days[week.value.days.length - 1].date}`
          : weekStart.value
      ));
      const enabledSuppliers = computed(() => suppliers.value.filter((supplier) => supplier.status === 1));
      const quickWeekIndex = computed(() => {
        for (let index = 0; index <= 2; index += 1) {
          if (weekStart.value === formatDate(monday(addDays(new Date(), index * 7)))) return index;
        }
        return -1;
      });

      function weekday(date) {
        const names = ['周日', '周一', '周二', '周三', '周四', '周五', '周六'];
        return names[new Date(`${date}T00:00:00`).getDay()];
      }

      function monthDay(date) {
        const parts = date.split('-');
        return `${parts[1]}月${parts[2]}日`;
      }

      function isPastDate(date) {
        return date < today;
      }

      function disabledPastDate(date) {
        return formatDate(date) < today;
      }

      function isExplicitNoService(meal) {
        return Number(meal.slot && meal.slot.service_status) === 2;
      }

      function daySummary(day) {
        const menus = day.meals.flatMap((meal) => meal.menus || []);
        const published = day.meals.filter((meal) => meal.status === 'published').length;
        const drafts = day.meals.filter((meal) => meal.status === 'draft').length;
        if (menus.length === 0) return '未录入菜单，默认不供餐';
        if (published > 0) return `${published} 个餐次已发布${drafts ? ` · ${drafts} 个草稿` : ''}`;
        if (drafts > 0) return `${drafts} 个餐次正在录入`;
        return '部分餐次不供餐';
      }

      async function load() {
        loading.value = true;
        try {
          const [weekData, supplierData] = await Promise.all([
            App.http.get(`/api/meal-menus/week?start=${weekStart.value}`),
            App.http.get('/api/meal-suppliers'),
          ]);
          week.value = weekData;
          suppliers.value = supplierData.items;
        } catch (error) {
          ElementPlus.ElMessage.error(error.message);
        } finally {
          loading.value = false;
        }
      }

      function quick(index) {
        weekStart.value = formatDate(monday(addDays(new Date(), index * 7)));
        load();
      }

      function selectWeekDate(value) {
        if (!value) return;
        weekStart.value = formatDate(monday(new Date(`${value}T00:00:00`)));
        load();
      }

      function statusType(status) {
        return ({ published: 'success', draft: 'warning', no_service: 'info' })[status] || '';
      }

      function statusName(status) {
        return ({ published: '已发布', draft: '草稿', no_service: '不供餐' })[status] || status;
      }

      function openEditor(day, meal, menu) {
        if (isPastDate(day.date)) {
          ElementPlus.ElMessage.warning('过去日期不能录入或修改菜单');
          return;
        }
        const itemText = (category) => (
          menu ? menu.items.filter((item) => Number(item.category) === category).map((item) => item.name).join('\n') : ''
        );
        Object.assign(form, {
          id: menu ? menu.id : 0,
          date: day.date,
          meal_type: Number(meal.meal_type || meal.type || 1),
          supplier_id: menu ? menu.supplier_id : (enabledSuppliers.value[0]?.id || null),
          rule_type: menu ? menu.rule_type : 1,
          choose_count: menu?.choose_count || 1,
          meat_count: menu?.meat_count || 1,
          veg_count: menu?.veg_count || 1,
          main_count: menu?.main_count || 1,
          deadline_override: menu?.deadline_override_at || '',
          draft_revision: menu?.draft_revision || null,
          plain: itemText(1),
          main: itemText(2),
          meat: itemText(3),
          vegetable: itemText(4),
        });
        dialogVisible.value = true;
      }

      function buildItems() {
        const groups = form.rule_type <= 2
          ? [['plain', 1]]
          : form.rule_type === 3
            ? [['meat', 3], ['vegetable', 4]]
            : [['main', 2], ['meat', 3], ['vegetable', 4]];
        const result = [];
        groups.forEach(([key, category]) => {
          lines(form[key]).forEach((name, index) => result.push({ name, category, sort_order: index }));
        });
        return result;
      }

      async function save(close = true) {
        if (!form.supplier_id) {
          ElementPlus.ElMessage.warning('请选择供应商');
          return null;
        }
        saving.value = true;
        try {
          const result = await App.http.put('/api/meal-menus', {
            date: form.date,
            meal_type: form.meal_type,
            supplier_id: form.supplier_id,
            rule_type: form.rule_type,
            choose_count: form.choose_count,
            meat_count: form.meat_count,
            veg_count: form.veg_count,
            main_count: form.main_count,
            deadline_override: form.deadline_override,
            draft_revision: form.draft_revision,
            items: buildItems(),
          });
          ElementPlus.ElMessage.success('草稿已保存');
          if (close) dialogVisible.value = false;
          await load();
          return result.menu;
        } catch (error) {
          ElementPlus.ElMessage.error(error.message);
          return null;
        } finally {
          saving.value = false;
        }
      }

      async function saveAndPublish() {
        const menu = await save(false);
        if (menu) {
          await publish(menu.id);
          dialogVisible.value = false;
        }
      }

      async function publish(id) {
        try {
          await App.http.post(`/api/meal-menus/${id}/publish`, {});
          ElementPlus.ElMessage.success('发布成功');
          load();
        } catch (error) {
          ElementPlus.ElMessage.error(error.message);
        }
      }

      async function publishDay(date) {
        if (isPastDate(date)) return;
        try {
          const result = await App.http.post(`/api/meal-days/${date}/publish`, {});
          ElementPlus.ElMessage.success(`成功发布 ${result.success.length} 个菜单`);
          if (result.failed.length) ElementPlus.ElMessage.warning(result.failed.map((item) => item.message).join('；'));
          load();
        } catch (error) {
          ElementPlus.ElMessage.error(error.message);
        }
      }

      async function serving(day, meal) {
        if (isPastDate(day.date)) return;
        try {
          await App.http.post(`/api/meal-days/${day.date}/${meal.meal_type}/serving`, {});
          load();
        } catch (error) {
          ElementPlus.ElMessage.error(error.message);
        }
      }

      async function openProxyOrder() {
        proxyForm.user_id = null;
        proxyForm.date = today;
        proxyForm.meal_type = 2;
        proxyForm.supplier_id = null;
        proxyForm.publication_id = null;
        proxyPublications.value = [];
        try {
          const res = await App.http.get('/api/users');
          proxyUsers.value = res.items.filter(u => u.status === 1); // only active users
        } catch (e) {
          ElementPlus.ElMessage.error(e.message);
        }
        proxyDialogVisible.value = true;
      }

      async function loadProxyPublications() {
        if (!proxyForm.date || !proxyForm.meal_type) return;
        try {
          const res = await App.http.get(`/api/meal-menus/published?from=${proxyForm.date}&to=${proxyForm.date}&mealType=${proxyForm.meal_type}`);
          proxyPublications.value = res || [];
        } catch (e) {
          ElementPlus.ElMessage.error(e.message);
        }
      }

      async function goProxyOrder() {
        if (!proxyForm.user_id || !proxyForm.publication_id) {
          ElementPlus.ElMessage.warning('请选择员工和供应商菜单');
          return;
        }
        proxyLoading.value = true;
        try {
          await App.http.put(`/api/meal-orders/${proxyForm.date}/${proxyForm.meal_type}`, {
            publication_id: proxyForm.publication_id,
            selected_item_ids: [],
            expected_revision: 0,
            target_user_id: proxyForm.user_id,
          });
          ElementPlus.ElMessage.success('已为该员工创建空点餐记录，请让员工自行选菜或联系管理员协助');
          proxyDialogVisible.value = false;
          load();
        } catch (e) {
          ElementPlus.ElMessage.error(e.message);
        } finally {
          proxyLoading.value = false;
        }
      }

      async function deleteMenu(menu) {
        try {
          await ElementPlus.ElMessageBox.confirm(
            `确定要删除「${menu.supplier_name}」的菜单吗？此操作不可恢复。`,
            '确认删除',
            { confirmButtonText: '删除', cancelButtonText: '取消', type: 'warning' },
          );
          await App.http.delete(`/api/meal-menus/${menu.id}`);
          ElementPlus.ElMessage.success('已删除');
          load();
        } catch (error) {
          if (error && error.message) ElementPlus.ElMessage.error(error.message);
        }
      }

      async function withdraw(menu) {
        try {
          await ElementPlus.ElMessageBox.confirm('撤回后员工将看不到该菜单，确定继续？', '撤回菜单');
          await App.http.post(`/api/meal-menus/${menu.id}/withdraw`, {});
          ElementPlus.ElMessage.success('已撤回');
          load();
        } catch (error) {
          if (error && error.message) ElementPlus.ElMessage.error(error.message);
        }
      }

      async function emergencyPublish(menu) {
        try {
          const { value: reason } = await ElementPlus.ElMessageBox.prompt(
            '请输入紧急发布原因：',
            '紧急发布',
            { confirmButtonText: '确认发布', cancelButtonText: '取消', inputType: 'textarea' },
          );
          if (!reason || !reason.trim()) return;
          await App.http.post(`/api/meal-menus/${menu.id}/emergency-publish`, { reason: reason.trim() });
          ElementPlus.ElMessage.success('已紧急发布');
          load();
        } catch (error) {
          if (error && error.message) ElementPlus.ElMessage.error(error.message);
        }
      }

      async function emergencyCancel(menu) {
        try {
          const { value: reason } = await ElementPlus.ElMessageBox.prompt(
            '请输入紧急取消原因：',
            '紧急取消',
            { confirmButtonText: '确认取消', cancelButtonText: '取消', inputType: 'textarea' },
          );
          if (!reason || !reason.trim()) return;
          await App.http.post(`/api/meal-menus/${menu.id}/emergency-cancel`, { reason: reason.trim() });
          ElementPlus.ElMessage.success('已紧急取消');
          load();
        } catch (error) {
          if (error && error.message) ElementPlus.ElMessage.error(error.message);
        }
      }

      function openCopy(day, meal, menu) {
        if (isPastDate(day.date)) {
          ElementPlus.ElMessage.warning('过去日期的菜单不能执行复制');
          return;
        }
        copySource.value = { day, meal, menu };
        copyTargetDate.value = '';
        copyDialogVisible.value = true;
      }

      async function confirmCopy() {
        if (!copySource.value || !copyTargetDate.value) {
          ElementPlus.ElMessage.warning('请选择目标日期');
          return;
        }
        copySaving.value = true;
        try {
          await App.http.post('/api/meal-menus/copy', {
            source_menu_id: copySource.value.menu.id,
            target_date: copyTargetDate.value,
          });
          ElementPlus.ElMessage.success('已复制为草稿');
          copyDialogVisible.value = false;
          load();
        } catch (error) {
          ElementPlus.ElMessage.error(error.message);
        } finally {
          copySaving.value = false;
        }
      }

      async function copyPreviousWeek() {
        try {
          await ElementPlus.ElMessageBox.confirm('将上一周菜单复制到当前周并生成草稿？', '复制上周');
          const target = weekStart.value;
          const source = formatDate(addDays(new Date(`${target}T00:00:00`), -7));
          const result = await App.http.post('/api/meal-menus/copy-week', { source_start: source, target_start: target });
          ElementPlus.ElMessage.success(`已复制 ${result.copied} 个菜单`);
          if (result.skipped.length) ElementPlus.ElMessage.warning(`跳过 ${result.skipped.length} 个不可复制菜单`);
          load();
        } catch (error) {
          if (error && error.message) ElementPlus.ElMessage.error(error.message);
        }
      }

      onMounted(load);

      return {
        loading,
        week,
        enabledSuppliers,
        weekStart,
        weekLabel,
        quickWeekIndex,
        dialogVisible,
        copyDialogVisible,
        copySaving,
        copySource,
        copyTargetDate,
        saving,
        form,
        MEALS,
        RULES,
        proxyDialogVisible,
        proxyLoading,
        proxyUsers,
        proxyForm,
        proxyPublications,
        quick,
        selectWeekDate,
        weekday,
        monthDay,
        daySummary,
        isPastDate,
        disabledPastDate,
        isExplicitNoService,
        statusType,
        statusName,
        openEditor,
        save,
        saveAndPublish,
        publish,
        publishDay,
        serving,
        deleteMenu,
        withdraw,
        emergencyPublish,
        emergencyCancel,
        openCopy,
        confirmCopy,
        copyPreviousWeek,
        openProxyOrder,
        loadProxyPublications,
        goProxyOrder,
      };
    },
    template: `
      <app-header active="menus"></app-header>
      <div class="app-main menu-workspace">
        <div class="page-card menu-page">
          <div class="page-toolbar menu-toolbar">
            <div class="page-heading-copy">
              <h2 class="page-title">本周供餐计划</h2>
              <div class="text-muted">菜单工作台 · {{ weekLabel }}</div>
            </div>
            <div class="toolbar-actions menu-toolbar-actions">
              <div class="menu-week-switch" aria-label="快捷周选择">
                <el-button :type="quickWeekIndex === 0 ? 'primary' : ''" :plain="quickWeekIndex !== 0" @click="quick(0)">本周</el-button>
                <el-button :type="quickWeekIndex === 1 ? 'primary' : ''" :plain="quickWeekIndex !== 1" @click="quick(1)">下周</el-button>
                <el-button :type="quickWeekIndex === 2 ? 'primary' : ''" :plain="quickWeekIndex !== 2" @click="quick(2)">下下周</el-button>
              </div>
              <el-date-picker
                class="menu-week-picker"
                v-model="weekStart"
                type="date"
                value-format="YYYY-MM-DD"
                format="YYYY-MM-DD"
                placeholder="选择所在周"
                @change="selectWeekDate"
              />
              <el-button class="menu-copy-week" plain @click="copyPreviousWeek"><el-icon><CopyDocument /></el-icon>复制上一周</el-button>
              <el-button type="primary" @click="openProxyOrder"><el-icon><UserFilled /></el-icon>代点餐</el-button>
            </div>
          </div>

          <div class="menu-days" v-loading="loading">
            <section class="menu-day" :class="{ 'menu-day-expired': isPastDate(day.date) }" v-for="day in week.days" :key="day.date">
              <div class="menu-day-head">
                <div>
                  <strong>{{ weekday(day.date) }} · {{ monthDay(day.date) }}</strong>
                  <div class="day-caption">{{ daySummary(day) }}</div>
                </div>
                <el-tag v-if="isPastDate(day.date)" type="info" effect="plain">已过期</el-tag>
                <el-button v-else class="publish-day-button" size="small" type="primary" plain @click="publishDay(day.date)">发布当天</el-button>
              </div>

              <div class="meal-card" :class="'meal-' + meal.status" v-for="meal in day.meals" :key="meal.meal_type">
                <div class="meal-head">
                  <strong>{{ MEALS[meal.meal_type] }}</strong>
                  <el-tag size="small" :type="statusType(meal.status)">{{ statusName(meal.status) }}</el-tag>
                </div>

                <template v-if="isExplicitNoService(meal)">
                  <div class="meal-empty-note">本餐次已明确设置为不供餐</div>
                  <el-button v-if="!isPastDate(day.date)" class="restore-service-button" size="small" plain @click="serving(day, meal)">恢复供餐</el-button>
                </template>
                <template v-else>
                  <div class="supplier-menu" v-for="menu in meal.menus" :key="menu.id">
                    <div class="supplier-menu-copy">
                      <strong>{{ menu.supplier_name }}</strong>
                      <div class="text-muted">{{ menu.rule_description }} · {{ menu.items.length }} 个菜</div>
                    </div>
                    <div v-if="!isPastDate(day.date)" class="menu-inline-actions">
                      <el-button size="small" type="primary" plain @click="openEditor(day, meal, menu)">编辑</el-button>
                      <el-button size="small" plain @click="openCopy(day, meal, menu)">复制</el-button>
                      <el-button v-if="menu.live_status !== 1" size="small" type="success" plain @click="publish(menu.id)">发布</el-button>
                      <el-button v-if="menu.live_status !== 1" size="small" type="danger" plain @click="deleteMenu(menu)">删除</el-button>
                      <template v-if="menu.live_status === 1">
                        <el-button size="small" type="warning" plain @click="withdraw(menu)">撤回</el-button>
                        <el-button size="small" type="danger" plain @click="emergencyPublish(menu)">紧急更新</el-button>
                        <el-button size="small" type="danger" plain @click="emergencyCancel(menu)">紧急取消</el-button>
                      </template>
                    </div>
                  </div>

                  <div v-if="!meal.menus || meal.menus.length === 0" class="meal-empty-note">
                    未录入菜单，默认不供餐
                  </div>
                  <div v-if="!isPastDate(day.date)" class="meal-actions">
                    <el-button class="record-menu-button" size="small" type="primary" plain @click="openEditor(day, meal, null)"><el-icon><Plus /></el-icon>录入菜单</el-button>
                  </div>
                  <div v-else-if="!meal.menus || meal.menus.length === 0" class="meal-expired-note">日期已过期，不再支持录入</div>
                </template>
              </div>
            </section>
          </div>
        </div>
      </div>

      <el-dialog v-model="dialogVisible" :title="form.date + ' ' + MEALS[form.meal_type] + ' 菜单'" width="720px" align-center class="menu-editor-dialog">
        <el-form label-width="92px">
          <el-form-item label="供应商" required>
            <el-select v-model="form.supplier_id" filterable style="width: 100%">
              <el-option v-for="supplier in enabledSuppliers" :key="supplier.id" :value="supplier.id" :label="supplier.name" />
            </el-select>
          </el-form-item>
          <el-form-item label="选餐规则">
            <el-select v-model="form.rule_type" style="width: 100%">
              <el-option v-for="rule in RULES" :key="rule.value" :value="rule.value" :label="rule.label" />
            </el-select>
          </el-form-item>
          <el-form-item v-if="form.rule_type === 2" label="任选数量">
            <el-input-number v-model="form.choose_count" :min="1" controls-position="right" />
          </el-form-item>
          <el-form-item v-if="form.rule_type === 4" label="主菜数量">
            <el-input-number v-model="form.main_count" :min="1" controls-position="right" />
          </el-form-item>
          <el-form-item v-if="form.rule_type >= 3" label="组合数量">
            <div class="combo-counts">
              <label><span>荤菜数量</span><el-input-number v-model="form.meat_count" :min="1" controls-position="right" /></label>
              <label><span>素菜数量</span><el-input-number v-model="form.veg_count" :min="1" controls-position="right" /></label>
            </div>
          </el-form-item>
          <el-form-item label="截止覆盖">
            <el-date-picker v-model="form.deadline_override" type="datetime" value-format="YYYY-MM-DD HH:mm:ss" placeholder="留空使用前一天 16:00" style="width: 100%" />
          </el-form-item>
          <el-form-item v-if="form.rule_type <= 2" label="普通菜">
            <el-input v-model="form.plain" type="textarea" :rows="7" placeholder="每行一个菜名，可直接粘贴" />
          </el-form-item>
          <el-form-item v-if="form.rule_type === 4" label="主菜">
            <el-input v-model="form.main" type="textarea" :rows="3" placeholder="每行一个主菜" />
          </el-form-item>
          <el-form-item v-if="form.rule_type >= 3" label="荤菜">
            <el-input v-model="form.meat" type="textarea" :rows="5" placeholder="每行一个荤菜" />
          </el-form-item>
          <el-form-item v-if="form.rule_type >= 3" label="素菜">
            <el-input v-model="form.vegetable" type="textarea" :rows="5" placeholder="每行一个素菜" />
          </el-form-item>
        </el-form>
        <template #footer>
          <el-button @click="dialogVisible = false">取消</el-button>
          <el-button :loading="saving" @click="save(true)">保存草稿</el-button>
          <el-button type="primary" :loading="saving" @click="saveAndPublish">保存并发布</el-button>
        </template>
      </el-dialog>

      <el-dialog v-model="copyDialogVisible" title="复制餐次菜单" width="380px" align-center class="copy-menu-dialog">
        <div v-if="copySource" class="copy-menu-summary">
          <span>来源</span>
          <strong>{{ copySource.day.date }} · {{ MEALS[copySource.meal.meal_type] }} · {{ copySource.menu.supplier_name }}</strong>
        </div>
        <el-form label-position="top">
          <el-form-item label="目标日期" required>
            <el-date-picker
              v-model="copyTargetDate"
              type="date"
              value-format="YYYY-MM-DD"
              format="YYYY-MM-DD"
              placeholder="选择目标日期"
              :disabled-date="disabledPastDate"
              style="width: 100%"
            />
          </el-form-item>
        </el-form>
        <template #footer>
          <el-button @click="copyDialogVisible = false">取消</el-button>
          <el-button type="primary" :loading="copySaving" @click="confirmCopy">确认复制</el-button>
        </template>
      </el-dialog>
	      <el-dialog v-model="proxyDialogVisible" title="代点餐" width="480px" align-center class="proxy-order-dialog">
	        <el-form label-width="80px">
	          <el-form-item label="选择员工" required>
	            <el-select v-model="proxyForm.user_id" filterable placeholder="搜索员工" style="width:100%">
	              <el-option v-for="u in proxyUsers" :key="u.id" :value="u.id" :label="(u.real_name || u.username)" />
	            </el-select>
	          </el-form-item>
	          <el-form-item label="日期" required>
	            <el-date-picker v-model="proxyForm.date" type="date" value-format="YYYY-MM-DD" :disabled-date="disabledPastDate" style="width:100%" @change="loadProxyPublications" />
	          </el-form-item>
	          <el-form-item label="餐次" required>
	            <el-select v-model="proxyForm.meal_type" style="width:100%" @change="loadProxyPublications">
	              <el-option :value="1" label="早餐" />
	              <el-option :value="2" label="午餐" />
	              <el-option :value="3" label="晚餐" />
	            </el-select>
	          </el-form-item>
	          <el-form-item label="供应商菜单" required>
	            <el-select v-model="proxyForm.publication_id" filterable placeholder="选择已发布的供应商菜单" style="width:100%">
	              <el-option v-for="p in proxyPublications" :key="p.publication_id" :value="p.publication_id" :label="p.supplier.name + ' — ' + p.rule.description" />
	            </el-select>
	          </el-form-item>
	        </el-form>
	        <template #footer>
	          <el-button @click="proxyDialogVisible = false">取消</el-button>
	          <el-button type="primary" :loading="proxyLoading" @click="goProxyOrder">创建点餐记录</el-button>
	        </template>
	      </el-dialog>
    `,
  });

  App.mount(app);
})();
