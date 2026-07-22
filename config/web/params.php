<?php

declare(strict_types=1);

use App\User\SessionLifetime;

// Session 文件必须存到项目自有目录：Ubuntu 的 phpsessionclean 定时任务（每 30 分钟）
// 只认 php.ini 的 gc_maxlifetime（默认 1440 秒）清理系统默认目录 /var/lib/php/sessions，
// 应用运行时设置的 30 天对它无效——「记住我」的服务端会话最快 24 分钟就会被删掉。
// 自定义 save_path 不在该任务扫描范围内，改由 PHP 自身 GC 按下方 gc_maxlifetime 清理。
$sessionSavePath = dirname(__DIR__, 2) . '/runtime/sessions';
if (!is_dir($sessionSavePath)) {
    @mkdir($sessionSavePath, 0770, true);
}

return [
    // Session 配置：
    // - gc_maxlifetime 设为记住我上限（30 天），保证服务端 session 文件不早于 cookie 被 GC 回收。
    //   实际"多久失效"由 cookie MaxAge + 滑动续期中间件按 remember 标记动态控制（见 AppSessionMiddleware）。
    // - cookie_lifetime 基线设 0（会话 cookie)；登录/续期时按需覆盖为 30 天。
    // - 发行版把 gc_probability 设为 0（靠 cron 清理），自定义目录下需重新开启 PHP 自身 GC。
    'yiisoft/session' => [
        'session' => [
            'options' => [
                'cookie_secure' => 0,
                'cookie_lifetime' => 0,
                'gc_maxlifetime' => SessionLifetime::REMEMBER_SECONDS,
                'save_path' => $sessionSavePath,
                'gc_probability' => 1,
                'gc_divisor' => 100,
                // 拒绝未知会话 ID：浏览器带着已失效的旧 SID 访问时立即轮换并下发新
                // cookie，避免旧 cookie 长期漂移引发 CSRF 不匹配等问题（也更安全）。
                'use_strict_mode' => 1,
            ],
            'handler' => null,
        ],
    ],
];
