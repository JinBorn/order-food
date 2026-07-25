/**
 * 公共前端能力：HTTP、鉴权跳转、常量，以及响应式应用壳层。
 */
window.App = (function () {
  const boot = window.__APP__ || {};

  const BRANCH = {
    1: '技术',
    2: '行政人事财务',
    3: '市场',
    4: '美术',
    5: '客服',
    6: '运营',
    8: '直播',
  };

  const STATUS = {
    0: '禁用',
    1: '启用',
  };

  const PAGE_META = {
    users: { title: '用户管理', eyebrow: '组织与账号' },
    menus: { title: '菜单管理', eyebrow: '供餐计划' },
    suppliers: { title: '供应商管理', eyebrow: '供餐资源' },
    profile: { title: '个人中心', eyebrow: '账号与安全' },
    ordering: { title: '员工点餐', eyebrow: '本周与未来供餐' },
    orders: { title: '点餐记录', eyebrow: '全员点餐查询' },
    summary: { title: '点餐汇总', eyebrow: '统计与导出' },
    logs: { title: '操作日志', eyebrow: '审计与追溯' },
  };

  function branchOptions() {
    return Object.keys(BRANCH).map((key) => ({ value: Number(key), label: BRANCH[key] }));
  }

  async function request(method, url, body) {
    const options = {
      method,
      headers: {
        'Content-Type': 'application/json',
        'X-CSRF-Token': boot.csrfToken || '',
        'X-Requested-With': 'XMLHttpRequest',
      },
      credentials: 'same-origin',
    };
    if (body !== undefined) options.body = JSON.stringify(body);

    let response;
    try {
      response = await fetch(url, options);
    } catch (e) {
      throw new Error('网络异常，请稍后重试');
    }

    let payload = {};
    try {
      payload = await response.json();
    } catch (e) {
      throw new Error('服务器响应异常');
    }

    if (response.status === 401) {
      if (location.pathname !== boot.urls.login) location.href = boot.urls.login;
      throw new Error(payload.message || '请先登录');
    }

    if (payload.code !== 200) {
      const error = new Error(payload.message || '操作失败');
      error.payload = payload;
      throw error;
    }

    return payload.data;
  }

  const http = {
    get: (url) => request('GET', url),
    post: (url, body) => request('POST', url, body),
    put: (url, body) => request('PUT', url, body),
    patch: (url, body) => request('PATCH', url, body),
    delete: (url, body) => request('DELETE', url, body),
  };

  async function logout() {
    try {
      await http.post('/api/auth/logout');
    } catch (e) {
      // 无论会话是否仍有效，都返回登录页。
    }
    location.href = boot.urls.login;
  }

  const appHeader = {
    props: {
      active: { type: String, default: '' },
      title: { type: String, default: '' },
    },
    setup(props) {
      const { ref, computed } = Vue;
      const moreVisible = ref(false);
      const isAdmin = computed(() => Boolean(boot.user && boot.user.is_administrator));
      const savedSidebarState = localStorage.getItem('oa-sidebar-collapsed');
      const sidebarCollapsed = ref(savedSidebarState === null ? window.innerWidth < 1200 : savedSidebarState === '1');
      const meta = computed(() => PAGE_META[props.active] || { title: props.title || '点餐系统', eyebrow: '43Wan' });
      const displayName = computed(() => (boot.user && (boot.user.real_name || boot.user.username)) || '访客');
      const initials = computed(() => displayName.value.slice(0, 1));

      function go(url) {
        if (url) location.href = url;
      }

      function handleUserCommand(command) {
        if (command === 'profile') go(boot.urls.profile);
        if (command === 'logout') logout();
      }

      function openMore() {
        moreVisible.value = true;
      }

      function toggleSidebar() {
        sidebarCollapsed.value = !sidebarCollapsed.value;
        localStorage.setItem('oa-sidebar-collapsed', sidebarCollapsed.value ? '1' : '0');
      }

      return {
        user: boot.user,
        urls: boot.urls,
        isAdmin,
        sidebarCollapsed,
        meta,
        displayName,
        initials,
        moreVisible,
        go,
        logout,
        handleUserCommand,
        openMore,
        toggleSidebar,
      };
    },
    template: `
      <div class="app-shell" :class="[isAdmin ? 'app-shell-admin' : 'app-shell-employee', { 'is-sidebar-collapsed': isAdmin && sidebarCollapsed }]">
        <aside v-if="isAdmin" class="admin-sidebar" aria-label="管理导航">
          <button class="sidebar-brand" type="button" @click="go(urls.menus)" aria-label="返回菜单管理">
            <img :src="sidebarCollapsed ? '/logo-compact.png' : '/logo.png'" alt="43Wan.com" />
            <span>点餐管理平台</span>
          </button>
          <nav class="sidebar-nav">
            <button type="button" title="菜单管理" :class="{ active: active === 'menus' }" @click="go(urls.menus)">
              <el-icon><Calendar /></el-icon><span>菜单管理</span>
            </button>
            <button type="button" title="员工点餐" :class="{ active: active === 'ordering' }" @click="go(urls.ordering)">
              <el-icon><Dish /></el-icon><span>员工点餐</span>
            </button>
            <button type="button" title="点餐记录" :class="{ active: active === 'orders' }" @click="go(urls.orders)">
              <el-icon><Tickets /></el-icon><span>点餐记录</span>
            </button>
            <button type="button" title="点餐汇总" :class="{ active: active === 'summary' }" @click="go(urls.summary)">
              <el-icon><Histogram /></el-icon><span>点餐汇总</span>
            </button>
            <button type="button" title="操作日志" :class="{ active: active === 'logs' }" @click="go(urls.logs)">
              <el-icon><Clock /></el-icon><span>操作日志</span>
            </button>
            <button type="button" title="用户管理" :class="{ active: active === 'users' }" @click="go(urls.users)">
              <el-icon><UserFilled /></el-icon><span>用户管理</span>
            </button>
            <button type="button" title="供应商管理" :class="{ active: active === 'suppliers' }" @click="go(urls.suppliers)">
              <el-icon><Shop /></el-icon><span>供应商管理</span>
            </button>
          </nav>
          <div class="sidebar-foot">
            <button type="button" title="账号设置" :class="{ active: active === 'profile' }" @click="go(urls.profile)">
              <el-icon><Setting /></el-icon><span>账号设置</span>
            </button>
            <button class="sidebar-collapse" type="button" :title="sidebarCollapsed ? '展开侧栏' : '收起侧栏'" @click="toggleSidebar">
              <el-icon><component :is="sidebarCollapsed ? 'Expand' : 'Fold'" /></el-icon><span>{{ sidebarCollapsed ? '展开侧栏' : '收起侧栏' }}</span>
            </button>
            <div class="sidebar-tip">让每一餐都更省心</div>
          </div>
        </aside>

        <header class="app-topbar">
          <button class="mobile-brand" type="button" @click="go(isAdmin ? urls.menus : urls.ordering)">
            <img src="/logo-compact.png" alt="43" />
            <span>点餐系统</span>
          </button>
          <div class="topbar-title">
            <span>{{ meta.eyebrow }}</span>
            <strong>{{ title || meta.title }}</strong>
          </div>
          <nav v-if="!isAdmin" class="employee-nav" aria-label="员工导航">
            <button type="button" :class="{ active: active === 'ordering' }" @click="go(urls.ordering)">员工点餐</button>
            <button type="button" :class="{ active: active === 'orders' }" @click="go(urls.orders)">点餐记录</button>
            <button type="button" :class="{ active: active === 'profile' }" @click="go(urls.profile)">个人中心</button>
          </nav>
          <div class="topbar-actions">
            <div class="welcome-copy"><span>你好，</span><strong>{{ displayName }}</strong></div>
            <el-dropdown trigger="click" @command="handleUserCommand">
              <button class="user-trigger" type="button" aria-label="打开个人菜单">
                <span class="user-avatar">{{ initials }}</span>
                <span class="user-name">{{ displayName }}</span>
                <el-icon><ArrowDown /></el-icon>
              </button>
              <template #dropdown>
                <el-dropdown-menu>
                  <el-dropdown-item command="profile"><el-icon><User /></el-icon>个人中心</el-dropdown-item>
                  <el-dropdown-item divided command="logout"><el-icon><SwitchButton /></el-icon>退出登录</el-dropdown-item>
                </el-dropdown-menu>
              </template>
            </el-dropdown>
          </div>
        </header>

        <nav class="mobile-tabbar" aria-label="手机导航">
          <button type="button" :class="{ active: active === 'ordering' }" @click="go(urls.ordering)">
            <el-icon><Dish /></el-icon><span>点餐</span>
          </button>
          <button type="button" :class="{ active: active === 'orders' }" @click="go(urls.orders)">
            <el-icon><Tickets /></el-icon><span>记录</span>
          </button>
          <button v-if="isAdmin" type="button" :class="{ active: active === 'menus' }" @click="go(urls.menus)">
            <el-icon><Calendar /></el-icon><span>菜单</span>
          </button>
          <button v-if="isAdmin" type="button" :class="{ active: active === 'users' }" @click="go(urls.users)">
            <el-icon><UserFilled /></el-icon><span>用户</span>
          </button>
          <button v-if="isAdmin" type="button" :class="{ active: active === 'suppliers' || active === 'summary' || active === 'logs' }" @click="openMore">
            <el-icon><MoreFilled /></el-icon><span>更多</span>
          </button>
          <button type="button" :class="{ active: active === 'profile' }" @click="go(urls.profile)">
            <el-icon><User /></el-icon><span>我的</span>
          </button>
        </nav>

        <el-drawer v-model="moreVisible" title="更多管理" direction="btt" size="270px" class="mobile-more-drawer" append-to-body>
          <div class="mobile-more-grid">
            <button type="button" @click="go(urls.summary)"><el-icon><Histogram /></el-icon><span>点餐汇总</span></button>
            <button type="button" @click="go(urls.logs)"><el-icon><Clock /></el-icon><span>操作日志</span></button>
            <button type="button" @click="go(urls.suppliers)"><el-icon><Shop /></el-icon><span>供应商管理</span></button>
            <button type="button" @click="go(urls.profile)"><el-icon><Setting /></el-icon><span>账号设置</span></button>
            <button type="button" @click="logout"><el-icon><SwitchButton /></el-icon><span>退出登录</span></button>
          </div>
        </el-drawer>
      </div>
    `,
  };

  function mount(app) {
    app.use(ElementPlus, { locale: ElementPlusLocaleZhCn });
    if (window.ElementPlusIconsVue) {
      for (const [name, component] of Object.entries(window.ElementPlusIconsVue)) {
        app.component(name, component);
      }
    }
    app.component('AppHeader', appHeader);
    app.mount('#app');
    return app;
  }

  return {
    boot,
    user: boot.user || null,
    urls: boot.urls || {},
    BRANCH,
    STATUS,
    branchOptions,
    branchName: (branch) => BRANCH[branch] || '未知',
    statusName: (status) => STATUS[status] || '未知',
    http,
    mount,
    logout,
  };
})();
