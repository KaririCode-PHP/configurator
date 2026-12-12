<?php

declare(strict_types=1);

/*
 * Shared fixture of the README's PHP examples. kcode docs:examples:run runs
 * every example in a fresh process after this file.
 */

$key = bin2hex(random_bytes(32)); // the encryption key: 32 bytes, hex-encoded
