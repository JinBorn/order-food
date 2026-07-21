<?php

declare(strict_types=1);

namespace App\Shared\Http;

use HttpSoft\Message\Response;
use Psr\Http\Message\ResponseInterface;
use Yiisoft\Http\Header;
use Yiisoft\Http\Status;

use function json_encode;

use const JSON_UNESCAPED_SLASHES;
use const JSON_UNESCAPED_UNICODE;

/**
 * 统一 JSON 响应构造器。
 *
 * 全站响应体固定为 {code, message, data}：
 *  - code：业务状态码（成功 200，失败见 {@see \App\Shared\Exception} 各异常）。
 *  - message：面向用户的中文提示。
 *  - data：负载对象，无数据时为对象/空对象。
 */
final class ApiResponse
{
    /**
     * @param array<string, mixed>|list<mixed>|null $data
     */
    public static function success(
        ?array $data = null,
        string $message = '成功',
        int $code = Status::OK,
    ): ResponseInterface {
        return self::make($code, $message, $data, Status::OK);
    }

    /**
     * @param array<string, mixed>|list<mixed>|null $data
     */
    public static function error(
        int $code,
        string $message,
        ?array $data = null,
        ?int $httpStatus = null,
    ): ResponseInterface {
        return self::make($code, $message, $data, $httpStatus ?? self::resolveHttpStatus($code));
    }

    /**
     * @param array<string, mixed>|list<mixed>|null $data
     */
    private static function make(int $code, string $message, ?array $data, int $httpStatus): ResponseInterface
    {
        $payload = json_encode(
            [
                'code' => $code,
                'message' => $message,
                'data' => $data ?? new \stdClass(),
            ],
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,
        );

        $response = new Response($httpStatus);

        return $response
            ->withHeader(Header::CONTENT_TYPE, 'application/json; charset=utf-8')
            ->withBody(Body::create($payload === false ? '{}' : $payload));
    }

    /**
     * 业务码到 HTTP 状态码的兜底映射，保证响应语义正确、便于前端与网关处理。
     */
    private static function resolveHttpStatus(int $code): int
    {
        return match (true) {
            $code === Status::UNAUTHORIZED,
            $code === Status::FORBIDDEN,
            $code === Status::NOT_FOUND,
            $code === Status::BAD_REQUEST => $code,
            $code >= 500 => Status::INTERNAL_SERVER_ERROR,
            default => Status::OK,
        };
    }
}
