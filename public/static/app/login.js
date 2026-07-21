/* 登录页：用户名密码登录，成功后进入员工点餐 */
(function () {
  const { createApp, ref, reactive } = Vue;

  // 已登录则直接进入点餐首页
  if (App.user) {
    location.href = App.urls.orders;
    return;
  }

  const app = createApp({
    setup() {
      const formRef = ref(null);
      const loading = ref(false);
      const form = reactive({ username: '', password: '', remember: false });
      const rules = {
        username: [{ required: true, message: '请输入用户名', trigger: 'blur' }],
        password: [{ required: true, message: '请输入密码', trigger: 'blur' }],
      };

      async function submit() {
        if (!formRef.value) return;
        try {
          await formRef.value.validate();
        } catch (e) {
          return;
        }
        loading.value = true;
        try {
          await App.http.post('/api/auth/login', {
            username: form.username,
            password: form.password,
            remember: form.remember,
          });
          ElementPlus.ElMessage.success('登录成功');
          location.href = App.urls.orders;
        } catch (e) {
          ElementPlus.ElMessage.error(e.message);
        } finally {
          loading.value = false;
        }
      }

      return { formRef, loading, form, rules, submit };
    },
    template: `
      <div class="login-wrap">
        <div class="login-panel">
          <section class="login-visual">
            <img class="login-visual-logo" src="/logo.png" alt="43Wan.com" />
            <div>
              <h1>今天吃什么，轻松安排！</h1>
              <p>统一管理每周菜单、供应商与员工账号，让公司供餐安排更清楚、更省心！</p>
            </div>
          </section>
          <main class="login-card">
            <img class="login-mobile-logo" src="/logo.png" alt="43Wan.com" />
            <h2 class="login-title">欢迎回来</h2>
            <p class="login-sub">登录 43Wan 点餐系统继续操作</p>
            <el-form ref="formRef" :model="form" :rules="rules" size="large" @keyup.enter="submit">
              <el-form-item prop="username">
                <el-input v-model="form.username" placeholder="请输入用户名" clearable autocomplete="username">
                  <template #prefix><el-icon><User /></el-icon></template>
                </el-input>
              </el-form-item>
              <el-form-item prop="password">
                <el-input v-model="form.password" type="password" placeholder="请输入密码" show-password autocomplete="current-password">
                  <template #prefix><el-icon><Lock /></el-icon></template>
                </el-input>
              </el-form-item>
              <el-form-item>
                <el-checkbox v-model="form.remember">30 天内保持登录</el-checkbox>
              </el-form-item>
              <el-form-item>
                <el-button class="login-submit" type="primary" :loading="loading" @click="submit">登录系统</el-button>
              </el-form-item>
            </el-form>
            <p class="login-footnote">内部系统 · 请使用公司账号登录</p>
          </main>
        </div>
      </div>
    `,
  });

  App.mount(app);
})();
