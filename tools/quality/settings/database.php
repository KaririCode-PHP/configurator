<?php

declare(strict_types=1);

return [
    'database' => [
        'driver' => '${DATABASE_DRIVER:pgsql}',
        'host' => '${DATABASE_HOST:localhost}',
        'port' => '${DATABASE_PORT:int:5432}',
        'name' => '${DATABASE_NAME:shop}',
        'user' => '${DATABASE_USER:shop}',
        'password' => '${DATABASE_PASSWORD:}',
        'charset' => '${DATABASE_CHARSET:utf8}',
        'persistent' => '${DATABASE_PERSISTENT:bool:false}',
    ],
];
