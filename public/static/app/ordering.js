/* 员工点餐：三周稀疏视图，单个日期餐次独立提交。 */
(function () {
  const { createApp, ref, reactive, computed, onMounted } = Vue;
  if (!App.user) { location.href = App.urls.login; return; }

  const MEALS = { 1: '早餐', 2: '午餐', 3: '晚餐' };
  const WEEK_LABELS = ['本周', '下周', '下下周'];
  const STATUS_TYPES = { 1: 'success', 2: 'info', 3: 'warning', 4: 'danger', 5: 'warning' };

  const app = createApp({
    setup() {
      const loading = ref(false);
      const saving = ref(false);
      const overview = ref({ weeks: [] });
      const activeWeek = ref(0);
      const selectedMeal = ref(null);
      const draft = reactive({ publicationId: null, selectedItemIds: [] });

      const currentWeek = computed(() => overview.value.weeks[activeWeek.value] || { days: [] });
      const currentPublication = computed(() => {
        if (!selectedMeal.value || !draft.publicationId) return null;
        return selectedMeal.value.publications.find((item) => item.publication_id === draft.publicationId) || null;
      });
      const quota = computed(() => quotaState(currentPublication.value, draft.selectedItemIds));
      const canSave = computed(() => Boolean(currentPublication.value && currentPublication.value.is_open && quota.value.valid));

      function weekday(date) {
        return ['周日', '周一', '周二', '周三', '周四', '周五', '周六'][new Date(`${date}T00:00:00`).getDay()];
      }

      function monthDay(date) {
        const [, month, day] = date.split('-');
        return `${Number(month)}月${Number(day)}日`;
      }

      function deadlineText(value) {
        if (!value) return '截止时间未知';
        return `截止 ${value.replace('T', ' ').slice(5, 16)}`;
      }

      function mealStatus(meal) {
        if (meal.order) return meal.order.status_name;
        if (meal.publications.some((item) => item.is_open)) return '可点餐';
        return '已截止';
      }

      function mealStatusType(meal) {
        if (meal.order) return STATUS_TYPES[meal.order.status] || 'info';
        return meal.publications.some((item) => item.is_open) ? 'success' : 'info';
      }

      function supplierName(meal) {
        if (meal.order && meal.order.menu_snapshot && meal.order.menu_snapshot.supplier) {
          return meal.order.menu_snapshot.supplier.name;
        }
        if (meal.publications.length === 1) return meal.publications[0].supplier.name;
        return meal.publications.length > 1 ? `${meal.publications.length} 家供应商可选` : '菜单已失效';
      }

      async function load(keepSelection = false) {
        loading.value = true;
        const selectedKey = keepSelection && selectedMeal.value ? `${selectedMeal.value.date}:${selectedMeal.value.meal_type}` : '';
        try {
          overview.value = await App.http.get('/api/meal-ordering/overview');
          if (selectedKey) {
            const meals = overview.value.weeks.flatMap((week) => week.days.flatMap((day) => day.meals));
            const next = meals.find((meal) => `${meal.date}:${meal.meal_type}` === selectedKey);
            if (next) openMeal(next);
          }
        } catch (error) {
          ElementPlus.ElMessage.error(error.message);
        } finally {
          loading.value = false;
        }
      }

      function switchWeek(index) {
        if (activeWeek.value === index) return;
        // 切周后原编辑面板对应的餐次已不在视图内，保留会误导继续提交，一并清空。
        activeWeek.value = index;
        selectedMeal.value = null;
        draft.publicationId = null;
        draft.selectedItemIds = [];
      }

      function openMeal(meal) {
        selectedMeal.value = meal;
        const orderPublicationId = meal.order && meal.order.publication_id;
        const matching = meal.publications.find((item) => item.publication_id === orderPublicationId);
        const automatic = meal.publications.length === 1 ? meal.publications[0] : null;
        draft.publicationId = matching ? matching.publication_id : (automatic ? automatic.publication_id : null);
        draft.selectedItemIds = matching && meal.order ? meal.order.items.map((item) => item.item_id) : [];
        requestAnimationFrame(() => document.querySelector('.ordering-editor')?.scrollIntoView({ behavior: 'smooth', block: 'start' }));
      }

      function selectPublication(publicationId) {
        if (draft.publicationId === publicationId) return;
        draft.publicationId = publicationId;
        draft.selectedItemIds = [];
      }

      function toggleItem(item) {
        if (!currentPublication.value || !currentPublication.value.is_open) return;
        const index = draft.selectedItemIds.indexOf(item.item_id);
        if (index >= 0) draft.selectedItemIds.splice(index, 1);
        else draft.selectedItemIds.push(item.item_id);
      }

      function isSelected(itemId) {
        return draft.selectedItemIds.includes(itemId);
      }

      function quotaState(publication, selectedIds) {
        if (!publication) return { valid: false, text: '请先选择供应商' };
        const selected = publication.items.filter((item) => selectedIds.includes(item.item_id));
        const count = (category) => selected.filter((item) => item.category === category).length;
        const rule = publication.rule;
        if (rule.type === 1) return { valid: count(1) === 1 && selected.length === 1, text: `普通菜 ${count(1)}/1` };
        if (rule.type === 2) return { valid: count(1) === rule.choose_count && selected.length === rule.choose_count, text: `普通菜 ${count(1)}/${rule.choose_count}` };
        const parts = [];
        const mainCount = Number(rule.main_count || 1);
        if (rule.type === 4) parts.push(`主菜 ${count(2)}/${mainCount}`);
        parts.push(`荤菜 ${count(3)}/${rule.meat_count}`, `素菜 ${count(4)}/${rule.veg_count}`);
        const required = Number(rule.meat_count) + Number(rule.veg_count) + (rule.type === 4 ? mainCount : 0);
        return {
          valid: count(3) === rule.meat_count && count(4) === rule.veg_count && (rule.type !== 4 || count(2) === mainCount) && selected.length === required,
          text: parts.join(' · '),
        };
      }

      function categoryGroups(publication) {
        if (!publication) return [];
        const groups = [];
        publication.items.forEach((item) => {
          let group = groups.find((value) => value.category === item.category);
          if (!group) {
            group = { category: item.category, name: item.category_name, items: [] };
            groups.push(group);
          }
          group.items.push(item);
        });
        return groups;
      }

      async function save() {
        if (!selectedMeal.value || !canSave.value) return;
        saving.value = true;
        try {
          await App.http.put(`/api/meal-orders/${selectedMeal.value.date}/${selectedMeal.value.meal_type}`, {
            publication_id: draft.publicationId,
            selected_item_ids: draft.selectedItemIds,
            expected_revision: selectedMeal.value.order ? selectedMeal.value.order.revision_no : 0,
          });
          ElementPlus.ElMessage.success('本餐点餐已保存');
          await load(true);
        } catch (error) {
          ElementPlus.ElMessage.error(error.message);
        } finally {
          saving.value = false;
        }
      }

      async function cancelOrder() {
        if (!selectedMeal.value?.order) return;
        try {
          await ElementPlus.ElMessageBox.confirm('取消后本餐将不计入点餐，截止前仍可重新点餐。', '取消点餐');
          await App.http.post(`/api/meal-orders/${selectedMeal.value.order.id}/cancel`, {
            expected_revision: selectedMeal.value.order.revision_no,
          });
          ElementPlus.ElMessage.success('本餐点餐已取消');
          await load(true);
        } catch (error) {
          if (error && error.message) ElementPlus.ElMessage.error(error.message);
        }
      }

      onMounted(load);

      return {
        loading, saving, overview, activeWeek, currentWeek, selectedMeal, draft, currentPublication, quota, canSave,
        MEALS, WEEK_LABELS, weekday, monthDay, deadlineText, mealStatus, mealStatusType, supplierName,
        openMeal, selectPublication, toggleItem, isSelected, categoryGroups, save, cancelOrder, switchWeek,
      };
    },
    template: `
      <app-header active="ordering"></app-header>
      <main class="app-main ordering-workspace">
        <div class="ordering-week-tabs">
          <button v-for="(week, index) in overview.weeks" :key="week.start" type="button" :class="{ active: activeWeek === index }" @click="switchWeek(index)">
            <strong>{{ WEEK_LABELS[index] }}</strong><span>{{ week.start.slice(5) }} - {{ week.end.slice(5) }}</span>
          </button>
        </div>

        <section class="ordering-board" v-loading="loading">
          <div v-if="!loading && currentWeek.days.length === 0" class="ordering-empty"><el-empty description="本周暂无已发布供餐" /></div>
          <article class="ordering-day-card" v-for="day in currentWeek.days" :key="day.date">
            <header><div><strong>{{ weekday(day.date) }}</strong><span>{{ monthDay(day.date) }}</span></div><span>{{ day.meals.length }} 个餐次</span></header>
            <button class="ordering-meal-row" type="button" v-for="meal in day.meals" :key="meal.meal_type" :class="{ selected: selectedMeal && selectedMeal.date === meal.date && selectedMeal.meal_type === meal.meal_type }" @click="openMeal(meal)">
              <div class="meal-row-main"><strong>{{ MEALS[meal.meal_type] }}</strong><span>{{ supplierName(meal) }}</span></div>
              <div class="meal-row-state"><el-tag size="small" disable-transitions :type="mealStatusType(meal)">{{ mealStatus(meal) }}</el-tag><el-icon><ArrowRight /></el-icon></div>
            </button>
          </article>
        </section>

        <section v-if="selectedMeal" class="page-card ordering-editor">
          <div class="ordering-editor-head">
            <div><span>{{ selectedMeal.date }} · {{ MEALS[selectedMeal.meal_type] }}</span><h2>选择供应商与菜品</h2></div>
            <el-tag v-if="selectedMeal.order" disable-transitions :type="mealStatusType(selectedMeal)">{{ selectedMeal.order.status_name }}</el-tag>
          </div>

          <div v-if="selectedMeal.publications.length" class="supplier-choice">
            <button v-for="publication in selectedMeal.publications" :key="publication.publication_id" type="button" :class="{ active: draft.publicationId === publication.publication_id }" @click="selectPublication(publication.publication_id)">
              <strong>{{ publication.supplier.name }}</strong><span>{{ publication.rule.description }}</span><small>{{ deadlineText(publication.deadline_at) }}<b v-if="!publication.is_open"> · 已截止</b></small>
            </button>
          </div>
          <el-alert v-else type="warning" :closable="false" title="当前菜单已撤回或取消，保留原订单状态供查看。" />

          <template v-if="currentPublication">
            <div class="quota-line" :class="{ complete: quota.valid }"><span>{{ currentPublication.rule.description }}</span><strong>{{ quota.text }}</strong></div>
            <div class="dish-groups">
              <section v-for="group in categoryGroups(currentPublication)" :key="group.category">
                <h3>{{ group.name }}</h3>
                <div class="dish-grid">
                  <button v-for="item in group.items" :key="item.item_id" type="button" :class="{ selected: isSelected(item.item_id) }" :disabled="!currentPublication.is_open" @click="toggleItem(item)">
                    <span class="dish-check"><el-icon v-if="isSelected(item.item_id)"><Check /></el-icon></span><strong>{{ item.name }}</strong><small v-if="item.note">{{ item.note }}</small>
                  </button>
                </div>
              </section>
            </div>
          </template>

          <div class="ordering-actions">
            <el-button v-if="selectedMeal.order && selectedMeal.order.can_cancel" type="danger" plain @click="cancelOrder">取消本餐</el-button>
            <div class="spacer"></div>
            <span v-if="currentPublication">{{ deadlineText(currentPublication.deadline_at) }}</span>
            <el-button type="primary" :disabled="!canSave" :loading="saving" @click="save">{{ selectedMeal.order ? '保存修改' : '确认本餐' }}</el-button>
          </div>
        </section>
      </main>

      <div v-if="selectedMeal && currentPublication" class="ordering-mobile-confirm">
        <div><span>{{ selectedMeal.date.slice(5) }} {{ MEALS[selectedMeal.meal_type] }}</span><strong>{{ quota.text }}</strong></div>
        <el-button type="primary" :disabled="!canSave" :loading="saving" @click="save">确认</el-button>
      </div>
    `,
  });

  App.mount(app);
})();
