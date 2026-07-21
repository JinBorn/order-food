<?php

declare(strict_types=1);

namespace App\User;

use App\Shared\Exception\AuthException;
use App\Shared\Exception\BusinessException;
use Yiisoft\Session\SessionInterface;

use function md5;

/**
 * 认证与授权服务。
 *
 * 负责登录校验、登录态（Session）读写、当前用户解析与权限判断。
 * 密码规则沿用旧系统：md5(auth_key . password)，auth_key 为每用户盐。
 */
final readonly class AuthService
{
    /** session 中记录登录用户 ID 的键（AppSessionMiddleware 也用它判断登录态）。 */
    public const SESSION_KEY = 'auth_user_id';

    public function __construct(
        private UserRepository $users,
        private SessionInterface $session,
    ) {}

    /**
     * 登录：校验用户名/密码/状态，成功后写入会话。
     *
     * @param bool $remember 勾选"记住我"则延长有效期至 30 天，否则为会话级。
     *
     * @throws BusinessException 用户名或密码错误、账号被禁用
     */
    public function login(string $username, string $password, bool $remember = false): User
    {
        $user = $this->users->findByUsername($username);

        // 统一提示，避免暴露"用户名是否存在"。
        if ($user === null || !$this->verifyPassword($password, $user->authKey, $user->password)) {
            throw new BusinessException('用户名或密码错误');
        }

        if (!$user->isEnabled()) {
            throw new BusinessException('账号已被禁用，请联系管理员');
        }

        $this->session->regenerateId();
        $this->session->set(self::SESSION_KEY, $user->id);
        $this->session->set(SessionLifetime::REMEMBER_FLAG_KEY, $remember);

        return $user;
    }

    /**
     * 当前会话是否勾选了"记住我"。
     */
    public function isRemembered(): bool
    {
        return (bool) $this->session->get(SessionLifetime::REMEMBER_FLAG_KEY, false);
    }

    public function logout(): void
    {
        $this->session->remove(self::SESSION_KEY);
        $this->session->remove(SessionLifetime::REMEMBER_FLAG_KEY);
        $this->session->regenerateId();
    }

    /**
     * 读取当前登录用户；未登录或账号已失效/被禁用返回 null。
     *
     * 每次都回库校验，保证"禁用即时生效"。
     */
    public function currentUser(): ?User
    {
        $id = $this->session->get(self::SESSION_KEY);
        if (!is_numeric($id)) {
            return null;
        }

        $user = $this->users->findById((int) $id);
        if ($user === null || !$user->isEnabled()) {
            return null;
        }

        return $user;
    }

    /**
     * 要求已登录，返回当前用户，否则抛认证异常。
     *
     * @throws AuthException
     */
    public function requireUser(): User
    {
        $user = $this->currentUser();
        if ($user === null) {
            throw new AuthException();
        }

        return $user;
    }

    /**
     * 校验明文密码：md5(auth_key . password) 与存储哈希比对。
     */
    public function verifyPassword(string $plain, string $authKey, string $hash): bool
    {
        // hash_equals 防时序侧信道。
        return hash_equals($hash, $this->hashPassword($plain, $authKey));
    }

    /**
     * 生成密码哈希：md5(auth_key . password)，沿用旧系统规则。
     */
    public function hashPassword(string $plain, string $authKey): string
    {
        return md5($authKey . $plain);
    }

    /**
     * 生成新的 auth_key 盐（32 位十六进制，与旧表列宽一致）。
     */
    public function generateAuthKey(): string
    {
        return bin2hex(random_bytes(16));
    }
}
