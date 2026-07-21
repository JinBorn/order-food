<?php

declare(strict_types=1);

use App\User\SessionLifetime;

return [
    // Session 配置：
    // - gc_maxlifetime 设为记住我上限（30 天），保证服务端 session 文件不早于 cookie 被 GC 回收。
    //   实际"多久失效"由 cookie MaxAge + 滑动续期中间件按 remember 标记动态控制（见 SlidingSessionMiddleware）。
    // - cookie_lifetime 基线设 0（会话 cookie）；登录/续期时按需覆盖为 30 天。
    'yiisoft/session' => [
        'session' => [
            'options' => [
                'cookie_secure' => 0,
                'cookie_lifetime' => 0,
                'gc_maxlifetime' => SessionLifetime::REMEMBER_SECONDS,
            ],
            'handler' => null,
        ],
    ],
];
