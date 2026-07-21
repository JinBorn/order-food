<?php

declare(strict_types=1);

use Yiisoft\Cache\ArrayCache;
use Yiisoft\Db\Cache\SchemaCache;
use Yiisoft\Db\Connection\ConnectionInterface;
use Yiisoft\Db\Mysql\Connection;
use Yiisoft\Db\Mysql\Driver;
use Yiisoft\Db\Mysql\Dsn;

/**
 * 数据库连接配置。
 *
 * 凭据一律从环境变量读取（本地开发写在 .env，生产由服务器/容器注入），禁止硬编码。
 * 可选：DB_HOST（默认 127.0.0.1）、DB_PORT（默认 3306）、DB_NAME、DB_USER、DB_PASSWORD。
 *
 * 说明：此处不对缺失变量抛异常——Connection 是惰性的，仅在真正查询时才连库。
 * 这样不依赖数据库的页面（如登录页壳）即使未配置也能渲染；配置缺失会在实际查询时
 * 以 PDO 连接错误暴露，由 ApiExceptionMiddleware 统一捕获记录。
 */
return [
    ConnectionInterface::class => static function (): ConnectionInterface {
        $env = static function (string $key, string $default = ''): string {
            $value = getenv($key, true);
            if ($value === false) {
                $value = getenv($key);
            }
            if ($value === false) {
                $value = isset($_ENV[$key]) ? (string) $_ENV[$key] : null;
            }

            return $value === null || $value === '' ? $default : $value;
        };

        $dsn = new Dsn(
            host: $env('DB_HOST', '127.0.0.1'),
            databaseName: $env('DB_NAME'),
            port: $env('DB_PORT', '3306'),
            options: ['charset' => 'utf8mb4'],
        );

        $driver = new Driver((string) $dsn, $env('DB_USER'), $env('DB_PASSWORD'));
        $driver->charset('utf8mb4');

        $connection = new Connection($driver, new SchemaCache(new ArrayCache()));
        $connection->setTablePrefix($env('DB_TABLE_PREFIX'));

        return $connection;
    },
];
