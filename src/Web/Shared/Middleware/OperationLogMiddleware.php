<?php

declare(strict_types=1);

namespace App\Web\Shared\Middleware;

use App\OperationLog\LogRecorder;
use App\OperationLog\OperationLog;
use App\Shared\Exception\AppException;
use App\User\AuthService;
use App\User\User;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Throwable;
use Yiisoft\Http\Status;
use Yiisoft\Router\CurrentRoute;

use function explode;
use function implode;
use function in_array;
use function is_array;
use function is_scalar;
use function is_string;
use function json_decode;
use function json_encode;
use function mb_strlen;
use function mb_substr;
use function strtolower;
use function strtoupper;
use function trim;

/**
 * 操作日志中间件：统一记录全部写操作与认证事件（审计流水，动作级颗粒度）。
 *
 * 挂在 /api 组、ApiExceptionMiddleware 内侧：
 *  - 仅记录写方法（非 GET/HEAD/OPTIONS），日志查询接口为 GET 天然不产生记录；
 *    例外：数据导出类 GET 路由（{@see OperationLog::LOGGED_GET_ROUTES}）属数据外流行为，
 *    同样记录，参数摘要取 query 筛选条件；
 *  - 成功从 Response 记录；AppException 记业务码与消息后**原样重抛**（由外层转统一 JSON）；
 *    其他异常记 500 后**原样重抛**——吞异常会破坏统一 JSON 契约，属事故级错误；
 *  - 操作人经 AuthService 从会话解析（组级中间件不依赖路由级 attribute）：
 *    handle 前取 preUser（登出场景关键，handle 后会话已清）；
 *    登录成功场景 handle 后补取；登录失败 user_id 为空、username 取 body 尝试名；
 *  - 参数摘要与 RequestInput 同款读 body（PSR-7 __toString 幂等，不破坏 Action 二次解析），
 *    敏感键脱敏为 ***、超长截断；
 *  - 日志写入失败绝不影响业务请求（LogRecorder 内部兜底）。
 */
final readonly class OperationLogMiddleware implements MiddlewareInterface
{
    /** 不记录的只读方法。 */
    private const SKIP_METHODS = ['GET', 'HEAD', 'OPTIONS'];

    /** 参数摘要单个字符串值长度上限（超出截断）。 */
    private const VALUE_MAX_LENGTH = 200;

    /** 参数摘要整体 JSON 长度上限（超出整体丢弃为 {"_truncated":true}）。 */
    private const PARAMS_MAX_LENGTH = 2000;

    public function __construct(
        private AuthService $auth,
        private CurrentRoute $currentRoute,
        private LogRecorder $recorder,
    ) {}

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $method = strtoupper($request->getMethod());
        $isReadonly = in_array($method, self::SKIP_METHODS, true);
        // 只读请求默认放行；数据导出类 GET 白名单除外（组级中间件在路由匹配后执行，路由名可用）。
        if ($isReadonly && !in_array($this->currentRoute->getName(), OperationLog::LOGGED_GET_ROUTES, true)) {
            return $handler->handle($request);
        }

        // handle 前解析操作人：登出后会话已清、必须先取；解析异常按未登录处理，不影响业务。
        $preUser = $this->resolveUser();
        // 白名单 GET 无 body，摘要取 query（导出的筛选条件正是审计关注点）。
        $params = $isReadonly ? $this->extractQueryParams($request) : $this->extractParams($request);

        try {
            $response = $handler->handle($request);
        } catch (AppException $e) {
            $this->record($request, $method, $params, $preUser, OperationLog::RESULT_FAILURE, $e->businessCode(), $e->getMessage());

            throw $e;
        } catch (Throwable $e) {
            $this->record($request, $method, $params, $preUser, OperationLog::RESULT_FAILURE, Status::INTERNAL_SERVER_ERROR, '服务器内部错误');

            throw $e;
        }

        // 登录成功场景 handle 前尚未登录，handle 后从会话补取登录用户。
        $user = $preUser ?? $this->resolveUser();
        $this->record($request, $method, $params, $user, OperationLog::RESULT_SUCCESS, $response->getStatusCode(), '');

        return $response;
    }

    /**
     * 组装并写入一条日志行（组装为纯标量操作，落库失败由 LogRecorder 兜底）。
     *
     * @param array<array-key, mixed>|null $params 脱敏后的参数摘要
     */
    private function record(
        ServerRequestInterface $request,
        string $method,
        ?array $params,
        ?User $user,
        int $result,
        int $code,
        string $message,
    ): void {
        // 组级中间件在路由匹配后执行，路由名可用；未匹配名兜底「方法 + 路径」。
        $routeName = $this->currentRoute->getName() ?? ($method . ' ' . $request->getUri()->getPath());

        // 登录失败等匿名场景：username 记 body 里的登录尝试名（不在敏感键内，摘要中保留原值）。
        $username = $user?->username ?? '';
        if ($username === '' && $params !== null) {
            $attempt = $params['username'] ?? null;
            if (is_scalar($attempt)) {
                $username = trim((string) $attempt);
            }
        }

        $this->recorder->record([
            'user_id' => $user?->id,
            'username' => mb_substr($username, 0, 255),
            'real_name' => mb_substr($user?->realName ?? '', 0, 255),
            'module' => OperationLog::moduleForRoute($routeName),
            'route' => mb_substr($routeName, 0, 80),
            'action' => mb_substr(OperationLog::actionName($routeName), 0, 60),
            'method' => mb_substr($method, 0, 8),
            'target' => mb_substr($this->target(), 0, 160),
            'params' => $this->encodeParams($params),
            'result' => $result,
            'code' => $code,
            'message' => mb_substr($message, 0, 255),
            'ip' => mb_substr($this->clientIp($request), 0, 45),
        ]);
    }

    /**
     * 当前登录用户；未登录或解析异常（如会话/数据库故障）一律按 null。
     */
    private function resolveUser(): ?User
    {
        try {
            return $this->auth->currentUser();
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * 目标摘要：路由参数按 key=value 逗号拼接（如 date=2026-07-24, mealType=2）。
     */
    private function target(): string
    {
        $pairs = [];
        foreach ($this->currentRoute->getArguments() as $name => $value) {
            $pairs[] = $name . '=' . $value;
        }

        return implode(', ', $pairs);
    }

    /**
     * 读取请求 body 摘要（与 RequestInput 同款：优先 parsed body，否则原始流 json_decode）。
     *
     * 任何读取/解析异常一律按无参数处理，绝不影响业务请求。
     *
     * @return array<array-key, mixed>|null
     */
    private function extractParams(ServerRequestInterface $request): ?array
    {
        try {
            $parsed = $request->getParsedBody();
            if (is_array($parsed)) {
                return $this->sanitize($parsed);
            }
            $raw = (string) $request->getBody();
            if ($raw === '') {
                return null;
            }
            $decoded = json_decode($raw, true);
            if (!is_array($decoded)) {
                return null;
            }

            return $this->sanitize($decoded);
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * 读取 query 参数摘要（导出类 GET 白名单路由使用），复用同一套脱敏与截断。
     *
     * @return array<array-key, mixed>|null
     */
    private function extractQueryParams(ServerRequestInterface $request): ?array
    {
        try {
            $query = $request->getQueryParams();

            return $query === [] ? null : $this->sanitize($query);
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * 递归脱敏与截断：敏感键值替换为 ***，超长字符串值截断到上限。
     *
     * @param array<array-key, mixed> $data
     *
     * @return array<array-key, mixed>
     */
    private function sanitize(array $data): array
    {
        $clean = [];
        foreach ($data as $key => $value) {
            if (is_string($key) && in_array(strtolower($key), OperationLog::SENSITIVE_KEYS, true)) {
                $clean[$key] = '***';
            } elseif (is_array($value)) {
                $clean[$key] = $this->sanitize($value);
            } elseif (is_string($value) && mb_strlen($value) > self::VALUE_MAX_LENGTH) {
                $clean[$key] = mb_substr($value, 0, self::VALUE_MAX_LENGTH);
            } else {
                $clean[$key] = $value;
            }
        }

        return $clean;
    }

    /**
     * 参数摘要序列化：空摘要存 NULL；整体超长丢弃为 {"_truncated":true}。
     *
     * @param array<array-key, mixed>|null $params
     */
    private function encodeParams(?array $params): ?string
    {
        if ($params === null || $params === []) {
            return null;
        }
        $json = json_encode($params, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($json === false) {
            return null;
        }
        if (mb_strlen($json) > self::PARAMS_MAX_LENGTH) {
            return '{"_truncated":true}';
        }

        return $json;
    }

    /**
     * 客户端 IP：REMOTE_ADDR 为准；存在 X-Forwarded-For 时取第一段。
     */
    private function clientIp(ServerRequestInterface $request): string
    {
        $remote = $request->getServerParams()['REMOTE_ADDR'] ?? '';
        $ip = is_string($remote) ? $remote : '';

        $forwarded = $request->getHeaderLine('X-Forwarded-For');
        if ($forwarded !== '') {
            $ip = trim(explode(',', $forwarded)[0]);
        }

        return $ip;
    }
}
