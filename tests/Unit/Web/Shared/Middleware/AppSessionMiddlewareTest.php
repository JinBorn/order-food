<?php

declare(strict_types=1);

namespace App\Tests\Unit\Web\Shared\Middleware;

use App\User\AuthService;
use App\User\SessionLifetime;
use App\Web\Shared\Middleware\AppSessionMiddleware;
use HttpSoft\Message\Response;
use HttpSoft\Message\ServerRequest;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Yiisoft\Session\SessionInterface;

use function time;

final class AppSessionMiddlewareTest extends TestCase
{
    public function testIdleExpiredSessionIsDestroyedAndGetsNewId(): void
    {
        $session = new FakeSession([
            AuthService::SESSION_KEY => 10,
            'auth_remember' => false,
            'auth_last_activity' => time() - SessionLifetime::DEFAULT_SECONDS - 1,
        ]);
        $middleware = new AppSessionMiddleware($session);

        $response = $middleware->process($this->request('old-session'), new EmptyHandler());
        $cookie = $response->getHeaderLine('Set-Cookie');

        self::assertTrue($session->destroyed);
        self::assertSame(1, $session->regenerationCount);
        self::assertStringContainsString('PHPSESSID=regenerated-session', $cookie);
        self::assertStringNotContainsString('old-session', $cookie);
        self::assertStringNotContainsString('Max-Age=', $cookie);
    }

    public function testRememberedSessionRefreshesPersistentCookie(): void
    {
        $session = new FakeSession([
            AuthService::SESSION_KEY => 10,
            'auth_remember' => true,
            'auth_last_activity' => time(),
        ]);
        $middleware = new AppSessionMiddleware($session);

        $response = $middleware->process($this->request('remembered-session'), new EmptyHandler());
        $cookie = $response->getHeaderLine('Set-Cookie');

        self::assertStringContainsString('PHPSESSID=remembered-session', $cookie);
        self::assertStringContainsString('Max-Age=', $cookie);
    }

    public function testActiveBrowserSessionDoesNotRewriteCookieWhenIdIsUnchanged(): void
    {
        $session = new FakeSession([
            AuthService::SESSION_KEY => 10,
            'auth_remember' => false,
            'auth_last_activity' => time(),
        ]);
        $middleware = new AppSessionMiddleware($session);

        $response = $middleware->process($this->request('browser-session'), new EmptyHandler());

        self::assertSame([], $response->getHeader('Set-Cookie'));
    }

    private function request(string $sessionId): ServerRequestInterface
    {
        return new ServerRequest(
            cookieParams: ['PHPSESSID' => $sessionId],
            uri: 'http://oa-v2.me/profile',
        );
    }
}

final class EmptyHandler implements RequestHandlerInterface
{
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        return new Response();
    }
}

final class FakeSession implements SessionInterface
{
    public bool $destroyed = false;
    public int $regenerationCount = 0;

    private bool $active = false;
    private ?string $id = null;

    /** @param array<string, mixed> $data */
    public function __construct(
        private array $data,
    ) {}

    public function get(string $key, $default = null): mixed
    {
        if ($this->id === null) {
            return $default;
        }

        $this->open();

        return $this->data[$key] ?? $default;
    }

    public function set(string $key, $value): void
    {
        $this->open();
        $this->data[$key] = $value;
    }

    public function close(): void
    {
        $this->active = false;
    }

    public function open(): void
    {
        $this->active = true;
        $this->id ??= 'fresh-session';
    }

    public function isActive(): bool
    {
        return $this->active;
    }

    public function getId(): ?string
    {
        return $this->id;
    }

    public function setId(string $sessionId): void
    {
        $this->id = $sessionId;
    }

    public function regenerateId(): void
    {
        if ($this->active) {
            ++$this->regenerationCount;
            $this->id = 'regenerated-session';
        }
    }

    public function discard(): void
    {
        $this->active = false;
    }

    public function getName(): string
    {
        return 'PHPSESSID';
    }

    /** @return array<string, mixed> */
    public function all(): array
    {
        return $this->data;
    }

    public function remove(string $key): void
    {
        unset($this->data[$key]);
    }

    public function has(string $key): bool
    {
        if ($this->id === null) {
            return false;
        }

        $this->open();

        return isset($this->data[$key]);
    }

    public function pull(string $key, $default = null): mixed
    {
        $value = $this->get($key, $default);
        $this->remove($key);

        return $value;
    }

    public function clear(): void
    {
        $this->data = [];
    }

    public function destroy(): void
    {
        $this->destroyed = true;
        $this->active = false;
        $this->id = null;
        $this->data = [];
    }

    /**
     * @return array{lifetime: int, path: string, domain: string, secure: bool, httponly: bool, samesite: string}
     */
    public function getCookieParameters(): array
    {
        return [
            'lifetime' => 0,
            'path' => '/',
            'domain' => '',
            'secure' => false,
            'httponly' => true,
            'samesite' => 'Lax',
        ];
    }
}
