<?php

declare(strict_types=1);

return [
    'queue' => [
        'host' => '${QUEUE_HOST:localhost}',
        'port' => '${QUEUE_PORT:int:5672}',
        'vhost' => '${QUEUE_VHOST:/}',
        'prefetch' => '${QUEUE_PREFETCH:int:10}',
        'retries' => '${QUEUE_RETRIES:int:3}',
    ],
];
