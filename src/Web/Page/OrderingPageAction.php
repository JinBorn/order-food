<?php

declare(strict_types=1);

namespace App\Web\Page;

use Psr\Http\Message\ResponseInterface;

final readonly class OrderingPageAction
{
    public function __construct(private PageRenderer $renderer) {}

    public function __invoke(): ResponseInterface
    {
        return $this->renderer->render('员工点餐', 'ordering');
    }
}
