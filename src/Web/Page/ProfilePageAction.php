<?php

declare(strict_types=1);

namespace App\Web\Page;

use Psr\Http\Message\ResponseInterface;

/**
 * 个人中心页：GET /profile
 */
final readonly class ProfilePageAction
{
    public function __construct(
        private PageRenderer $renderer,
    ) {}

    public function __invoke(): ResponseInterface
    {
        return $this->renderer->render('个人中心', 'profile');
    }
}
