<?php

declare(strict_types=1);

return [
    'logging' => [
        'level' => '${LOGGING_LEVEL:info}',
        'channel' => '${LOGGING_CHANNEL:stderr}',
        'format' => '${LOGGING_FORMAT:json}',
        'path' => '${LOGGING_PATH:/var/log/shop.log}',
        'days' => '${LOGGING_DAYS:int:7}',
        'trace' => '${LOGGING_TRACE:bool:true}',
    ],
];
