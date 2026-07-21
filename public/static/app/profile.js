/* 个人中心页：展示个人信息 + 修改密码（校验旧密码）。 */
(function () {
  const { createApp, ref, reactive } = Vue;

  if (!App.user) {
    location.href = App.urls.login;
    return;
  }

  const app = createApp({
    setup() {
      const user = ref(App.user);
      const formRef = ref(null);
      const saving = ref(false);
      const form = reactive({ old_password: '', new_password: '', confirm_password: '' });

      const rules = {
        old_password: [{ required: true, message: '请输入原密码', trigger: 'blur' }],
        new_password: [
          { required: true, message: '请输入新密码', trigger: 'blur' },
          { min: 6, message: '密码至少 6 位', trigger: 'blur' },
        ],
        confirm_password: [
          { required: true, message: '请再次输入新密码', trigger: 'blur' },
          {
            validator: (rule, value, cb) => {
              if (value !== form.new_password) cb(new Error('两次输入的新密码不一致'));
              else cb();
            },
            trigger: 'blur',
          },
        ],
      };

      async function submit() {
        if (!formRef.value) return;
        try {
          await formRef.value.validate();
        } catch (e) {
          return;
        }
        saving.value = true;
        try {
          await App.http.patch('/api/profile/password', {
            old_password: form.old_password,
            new_password: form.new_password,
          });
          ElementPlus.ElMessage.success('密码修改成功，请重新登录');
          setTimeout(() => App.logout(), 1000);
        } catch (e) {
          ElementPlus.ElMessage.error(e.message);
        } finally {
          saving.value = false;
        }
      }

      const initial = (user.value.real_name || user.value.username || '我').slice(0, 1);
      return { user, formRef, form, rules, saving, submit, branchName: App.branchName, initial };
    },
    template: `
      <app-header active="profile"></app-header>
      <div class="app-main">
        <div class="page-heading">
          <div class="page-heading-copy"><h1 class="page-title">个人中心</h1><p>查看个人资料与维护账号安全</p></div>
        </div>
        <div class="profile-grid">
          <section class="page-card profile-summary">
            <div class="profile-identity">
              <div class="profile-avatar">{{ initial }}</div>
              <div><h2>{{ user.real_name || user.username }}</h2><p>@{{ user.username }}</p></div>
            </div>
            <div class="profile-info-list">
              <div class="profile-info-row"><span>所属部门</span><strong>{{ user.branch_name || branchName(user.branch) }}</strong></div>
              <div class="profile-info-row"><span>账号角色</span><el-tag v-if="user.is_administrator" type="warning">管理员</el-tag><el-tag v-else type="info">普通员工</el-tag></div>
              <div class="profile-info-row"><span>账号状态</span><el-tag type="success">正常使用</el-tag></div>
            </div>
          </section>
          <section class="page-card security-card">
            <div class="security-head">
              <div class="security-icon"><el-icon><Lock /></el-icon></div>
              <div><h3>修改登录密码</h3><p>建议使用至少 6 位且不易猜测的密码</p></div>
            </div>
            <el-form class="security-form" ref="formRef" :model="form" :rules="rules" label-width="92px">
              <el-form-item label="当前密码" prop="old_password">
                <el-input v-model="form.old_password" type="password" show-password placeholder="请输入当前密码" autocomplete="current-password" />
              </el-form-item>
              <el-form-item label="新密码" prop="new_password">
                <el-input v-model="form.new_password" type="password" show-password placeholder="至少 6 位" autocomplete="new-password" />
              </el-form-item>
              <el-form-item label="确认密码" prop="confirm_password">
                <el-input v-model="form.confirm_password" type="password" show-password placeholder="再次输入新密码" autocomplete="new-password" />
              </el-form-item>
              <el-form-item>
                <el-button type="primary" :loading="saving" @click="submit">保存新密码</el-button>
              </el-form-item>
            </el-form>
          </section>
        </div>
      </div>
    `,
  });

  App.mount(app);
})();
