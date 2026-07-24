# 运行环境与验证指南（Environment & Verification）

> 本项目最关键、最不显然的知识：**编辑在 Windows，运行在 Vagrant 虚拟机**。

## 拓扑

- **代码编辑**：Windows，路径 `E:\code\43w-oa-v2`。
- **实际运行**：VirtualBox + Vagrant 中的 Ubuntu 24.04 虚拟机。PHP 8.3、MySQL 8.0、nginx、php-fpm 均在 VM 内。
- **目录同步**：Vagrantfile 将宿主 `E:\code` 挂载到 VM 的 `/www`（owner www-data）。因此 Windows 上的改动**实时同步**到 VM 的 `/www/43w-oa-v2`，无需部署。
- **站点**：nginx vhost `oa-v2.me` → root `/www/43w-oa-v2/public`，php8.3-fpm（unix socket）。宿主 hosts：`192.168.56.10 oa-v2.me`。
- **数据库**：MySQL 在 VM 内。`.env` 里 `DB_HOST=192.168.56.10`（VM 的 host-only 网卡）。**从 Windows 直连 VM 的 MySQL 不稳定**（时通时断）；一切数据库/迁移/验证操作都应在 VM 内执行。

## 在 VM 内执行命令（Windows PowerShell）

```powershell
Set-Location D:\ubuntu24.04         # Vagrantfile 所在目录
vagrant ssh --% -c "cd /www/43w-oa-v2 && <命令>"
```

- 必须用 `--%`（PowerShell 停止解析符），否则 `,`、`(*)`、引号会被 PowerShell 破坏。
- VM 内是 root：`composer` 会拒绝运行，直接用 `php vendor/bin/<tool>`（codecept/psalm）。
- 传脚本文件给 bash 前先去 BOM：`sed -i '1s/^\xEF\xBB\xBF//' <file>`（Write 工具会写入 UTF-8 BOM，破坏 bash 首行）。
- 站点自测：VM 内无法解析自身域名，用 `curl -H "Host: oa-v2.me" http://127.0.0.1/...`。

## 迁移

```powershell
vagrant ssh --% -c "cd /www/43w-oa-v2 && php yii migrate:up --force-yes"
```

- 本项目 db-migration 2.0：非交互用 `--force-yes`（**不是** `--interactive=0`）。
- 迁移目录 `migrations/`，配置在 `config/console/params.php` 的 `yiisoft/db-migration.newMigrationPath` / `sourcePaths`。

## 验证要点

- PHP 环境有 pdo_mysql（VM 内）。Windows 端 PHP 默认未启用 pdo_mysql，如需临时用：`php -d extension_dir="C:\app\php8.3\ext" -d extension=pdo_mysql ...`，但**不应改用户全局 php.ini**。
- 测试套件：`Functional,Unit,Console` 不需要外部服务；`Web`/acceptance 需要 `./yii serve` 在 8080，默认会因连不上而报错，属环境性失败，非回归。
- 提交前必跑：`vendor/bin/php-cs-fixer fix --config=.php-cs-fixer.php --diff`（见 CLAUDE.md）。cs-fixer 会重写 `tests/Support/_generated/*`（codeception 自动生成），可忽略。
