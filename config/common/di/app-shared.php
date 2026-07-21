<?php

declare(strict_types=1);

use App\Environment;
use App\Shared\Http\ApiExceptionMiddleware;

return [
    ApiExceptionMiddleware::class => [
        '__construct()' => [
            'debug' => Environment::appDebug(),
        ],
    ],
];
