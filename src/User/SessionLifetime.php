<?php

declare(strict_types=1);

namespace App\User;

/**
 * 登录保持（记住我）有效期常量。
 *
 * - 勾选记住我：cookie 与服务端 session 存活 30 天，每次访问滑动续期。
 * - 不勾选：cookie 为会话 cookie（关浏览器失效），服务端存活 2 小时并滑动续期。
 */
final class SessionLifetime
{
    /** 记住我有效期：30 天（秒）。同时用作 gc_maxlifetime 上限。 */
    public const REMEMBER_SECONDS = 30 * 24 * 60 * 60;

    /** 未勾选记住我时的服务端滑动窗口：2 小时（秒）。 */
    public const DEFAULT_SECONDS = 2 * 60 * 60;

    /** session 中记录"是否记住我"的键。 */
    public const REMEMBER_FLAG_KEY = 'auth_remember';
}
