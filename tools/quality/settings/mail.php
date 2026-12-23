<?php

declare(strict_types=1);

return [
    'mail' => [
        'host' => '${MAIL_HOST:localhost}',
        'port' => '${MAIL_PORT:int:1025}',
        'user' => '${MAIL_USER:}',
        'password' => '${MAIL_PASSWORD:}',
        'from' => '${MAIL_FROM:shop@example.com}',
        'secure' => '${MAIL_SECURE:bool:false}',
    ],
];
