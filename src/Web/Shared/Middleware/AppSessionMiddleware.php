<?php

declare(strict_types=1);

namespace App\Web\Shared\Middleware;

use App\User\AuthService;
use App\User\SessionLifetime;
use DateInterval;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Throwable;
use Yiisoft\Cookies\Cookie;
use Yiisoft\Session\SessionInterface;

use function is_numeric;
use function time;

/**
 * 应用会话中间件：完整接管 session cookie 的下发（替代 yiisoft/session 的 SessionMiddleware）。
 *
 * 在原版"从请求恢复 SID / SID 变化时发 cookie"的基础上，实现登录保持策略：
 *  - 勾选记住我（session 里有 remember 标记）：**每次响应**都重发 cookie，
 *    MaxAge=30 天，实现"每次访问刷新失效时间"的滑动续期；服务端 gc_maxlifetime 已设 30 天。
 *  - 未勾选：仅 SID 变化时发会话 cookie（关浏览器失效）；服务端以 last_activity
 *    时间戳实现 2 小时滑动窗口，超时销毁会话。
 *
 * 必须整体替换原版中间件：若两者并存，同名 Set-Cookie 会互相覆盖（后写的生效），
 * 登录当次响应（SID 变化）会被原版的会话 cookie 覆盖掉 30 天有效期。
 */
final readonly class AppSessionMiddleware implements MiddlewareInterface
{
    private const LAST_ACTIVITY_KEY = 'auth_last_activity';

    public function __construct(
        private SessionInterface $session,
    ) {}

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $requestSessionId = $this->getSessionIdFromRequest($request);
        if ($requestSessionId !== null && $this->session->getId() === null) {
            $this->session->setId($requestSessionId);
        }

        // 服务端滑动窗口：未记住我的会话超过 2 小时无活动即销毁（记住我由 30 天 gc_maxlifetime 兜底）。
        if ($requestSessionId !== null && $this->isIdleExpired()) {
            $this->session->clear();
            $this->session->destroy();

            // 销毁后立即创建并轮换一个全新的匿名会话。不能继续复用请求中的旧 SID，
            // 否则超时会话可能在 CSRF 等后续中间件再次打开 Session 时被固定到原 ID。
            $this->session->open();
            $this->session->regenerateId();
        }

        try {
            $response = $handler->handle($request);
        } catch (Throwable $e) {
            $this->session->discard();
            throw $e;
        }

        return $this->commitSession($request, $response);
    }

    private function commitSession(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $remember = false;
        $hasUser = false;
        if ($this->session->isActive()) {
            // close 之前读取标记（close 后再 get 会重新 open 会话）。
            $remember = (bool) $this->session->get(SessionLifetime::REMEMBER_FLAG_KEY, false);
            $hasUser = $this->session->has(AuthService::SESSION_KEY);
            $this->session->set(self::LAST_ACTIVITY_KEY, time());
            $this->session->close();
        }

        $currentSessionId = $this->session->getId();
        if ($currentSessionId === null) {
            return $response;
        }

        $sidChanged = $this->getSessionIdFromRequest($request) !== $currentSessionId;

        // 发 cookie 的时机：SID 变化（登录/登出/新会话），或"记住我"会话的每次访问（滑动续期）。
        if (!$sidChanged && !($remember && $hasUser)) {
            return $response;
        }

        $cookie = $this->buildCookie($request, $currentSessionId);

        if ($remember && $hasUser) {
            // 记住我：30 天滑动有效期。
            $cookie = $cookie->withMaxAge(new DateInterval('PT' . SessionLifetime::REMEMBER_SECONDS . 'S'));
        }
        // 否则不带 MaxAge => 会话 cookie，关浏览器失效。

        return $cookie->addToResponse($response);
    }

    private function buildCookie(ServerRequestInterface $request, string $sessionId): Cookie
    {
        /** @var array{path?: string, domain?: string, secure?: bool, httponly?: bool, samesite?: string} $params */
        $params = $this->session->getCookieParameters();

        $domain = $params['domain'] ?? '';
        if ($domain === '') {
            $domain = $request->getUri()->getHost();
        }

        return (new Cookie($this->session->getName(), $sessionId))
            ->withPath($params['path'] ?? '/')
            ->withDomain($domain)
            ->withHttpOnly($params['httponly'] ?? true)
            ->withSecure($params['secure'] ?? false)
            ->withSameSite($params['samesite'] ?? Cookie::SAME_SITE_LAX);
    }

    /**
     * 未勾选记住我的会话，超过 2 小时无活动则判定过期。
     */
    private function isIdleExpired(): bool
    {
        if ((bool) $this->session->get(SessionLifetime::REMEMBER_FLAG_KEY, false)) {
            return false;
        }

        $last = $this->session->get(self::LAST_ACTIVITY_KEY);
        if (!is_numeric($last)) {
            return false;
        }

        return (time() - (int) $last) > SessionLifetime::DEFAULT_SECONDS;
    }

    private function getSessionIdFromRequest(ServerRequestInterface $request): ?string
    {
        /** @psalm-var array<string, string> $cookies */
        $cookies = $request->getCookieParams();

        return $cookies[$this->session->getName()] ?? null;
    }
}
