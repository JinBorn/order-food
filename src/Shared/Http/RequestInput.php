<?php

declare(strict_types=1);

namespace App\Shared\Http;

use App\Shared\Exception\ValidationException;
use Psr\Http\Message\ServerRequestInterface;

use function array_key_exists;
use function in_array;
use function is_array;
use function is_bool;
use function json_decode;
use function trim;

/**
 * 请求输入读取助手。
 *
 * 统一从 PSR-7 请求中取 JSON body 与 query 参数，屏蔽解析细节，供各 Action 使用。
 * Action 只负责取值 + 基本校验，业务规则交给 Service（见 CLAUDE.md 分层约定）。
 */
final class RequestInput
{
    /** @var array<string, mixed> */
    private array $body;

    /** @var array<string, mixed> */
    private array $query;

    public function __construct(ServerRequestInterface $request)
    {
        $parsed = $request->getParsedBody();
        if (is_array($parsed)) {
            /** @var array<string, mixed> $parsed */
            $this->body = $parsed;
        } else {
            $raw = (string) $request->getBody();
            $decoded = $raw === '' ? [] : json_decode($raw, true);
            /** @var array<string, mixed> $body */
            $body = is_array($decoded) ? $decoded : [];
            $this->body = $body;
        }

        /** @var array<string, mixed> $query */
        $query = $request->getQueryParams();
        $this->query = $query;
    }

    public function string(string $key, string $default = ''): string
    {
        $value = $this->body[$key] ?? $default;

        return is_scalar($value) ? trim((string) $value) : $default;
    }

    /**
     * 取必填字符串，缺失或空白时抛出参数异常。
     */
    public function requiredString(string $key, string $label): string
    {
        $value = $this->string($key);
        if ($value === '') {
            throw new ValidationException("{$label}不能为空", [$key => "{$label}不能为空"]);
        }

        return $value;
    }

    public function int(string $key, int $default = 0): int
    {
        $value = $this->body[$key] ?? $default;

        return is_numeric($value) ? (int) $value : $default;
    }

    /**
     * 取布尔值：支持 JSON true/false、数字 1/0、字符串 "1"/"true"/"on"/"yes"。
     */
    public function bool(string $key, bool $default = false): bool
    {
        if (!array_key_exists($key, $this->body)) {
            return $default;
        }

        $value = $this->body[$key];
        if (is_bool($value)) {
            return $value;
        }

        return in_array($value, [true, 1, '1', 'true', 'on', 'yes'], true);
    }

    /** @return array<int|string, mixed> */
    public function array(string $key): array
    {
        $value = $this->body[$key] ?? [];

        return is_array($value) ? $value : [];
    }

    public function mixed(string $key): mixed
    {
        return $this->body[$key] ?? null;
    }

    public function queryString(string $key, string $default = ''): string
    {
        $value = $this->query[$key] ?? $default;

        return is_scalar($value) ? trim((string) $value) : $default;
    }

    public function queryInt(string $key, int $default = 0): int
    {
        $value = $this->query[$key] ?? $default;

        return is_numeric($value) ? (int) $value : $default;
    }

    /**
     * 取可空整数 query 参数：未提供或非数字返回 null（用于"不筛选"语义）。
     */
    public function queryIntOrNull(string $key): ?int
    {
        $value = $this->query[$key] ?? null;

        return is_numeric($value) ? (int) $value : null;
    }
}
