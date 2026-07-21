<?php

declare(strict_types=1);

namespace App\Web\Page;

use Psr\Http\Message\ResponseInterface;

/**
 * 用户管理页：GET /users（前端根据 window.__APP__.user 判断权限并跳转）
 */
final readonly class UsersPageAction
{
    public function __construct(
        private PageRenderer $renderer,
    ) {}

    public function __invoke(): ResponseInterface
    {
        return $this->renderer->render('用户管理', 'users');
    }
}
