<?php

declare(strict_types=1);

namespace App\Web\Page;

use Psr\Http\Message\ResponseInterface;

/**
 * 登录页：GET /login
 */
final readonly class LoginPageAction
{
    public function __construct(
        private PageRenderer $renderer,
    ) {}

    public function __invoke(): ResponseInterface
    {
        return $this->renderer->render('登录', 'login');
    }
}
