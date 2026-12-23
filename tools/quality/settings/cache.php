<?php

declare(strict_types=1);

return [
    'cache' => [
        'host' => '${CACHE_HOST:localhost}',
        'port' => '${CACHE_PORT:int:6379}',
        'prefix' => '${CACHE_PREFIX:shop}',
        'ttl' => '${CACHE_TTL:int:3600}',
        'timeout' => '${CACHE_TIMEOUT:float:1.5}',
    ],
];
