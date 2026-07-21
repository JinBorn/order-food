<?php

declare(strict_types=1);

namespace App\Web\Shared;

use App\Shared\Exception\AuthException;
use App\User\User;
use Psr\Http\Message\ServerRequestInterface;

/**
 * 当前登录用户在请求属性中的封装。
 *
 * 认证中间件校验通过后将 {@see User} 写入请求属性，各 Action 通过 {@see fromRequest} 读取，
 * 避免重复查库与到处做类型转换。
 */
final class CurrentUser
{
    public const ATTRIBUTE = 'currentUser';

    public static function fromRequest(ServerRequestInterface $request): User
    {
        $user = $request->getAttribute(self::ATTRIBUTE);
        if (!$user instanceof User) {
            // 正常流程下中间件必已设置；走到这里说明路由未挂认证中间件，属配置错误。
            throw new AuthException();
        }

        return $user;
    }
}
