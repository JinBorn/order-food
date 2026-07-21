<?php

declare(strict_types=1);

namespace App\Shared\Http;

use HttpSoft\Message\Stream;
use Psr\Http\Message\StreamInterface;

/**
 * 从字符串构造 PSR-7 消息体。
 *
 * HttpSoft 的 Stream 构造参数是流资源/路径而非内容，这里封装"写入内容并复位"的常见操作，
 * 避免各处重复 new Stream('php://temp') + write + rewind。
 */
final class Body
{
    public static function create(string $content): StreamInterface
    {
        $stream = new Stream('php://temp', 'wb+');
        $stream->write($content);
        $stream->rewind();

        return $stream;
    }
}
