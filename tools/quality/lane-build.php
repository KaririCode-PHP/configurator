<?php

declare(strict_types=1);

/*
 * The workload of the lane configurator-build, for kcode perf:cachegrind
 * (Specification 4.8.1 §13.4, E-078): under PHP-FPM each request boots the
 * application, so building its configuration is on the request path. Devkit
 * passes the number of passes in $argv[1] and counts the instructions of one
 * steady pass. A pass makes ten builds of what an application of kcli has:
 * the 31 settings of settings/, six files with a variable, a default and a
 * type for each value, five of them set in the environment, and a schema. It
 * reads values of every type, and a run whose total differs from the expected
 * one fails (ADR-013).
 */

use KaririCode\Configurator\ConfigurationBuilder;
use KaririCode\Configurator\Core\Environment\InMemoryEnvironmentResolver;
use KaririCode\Configurator\Core\Processor\TypeCastProcessor;

require dirname(__DIR__, 2) . '/vendor/autoload.php';

// The cycle collector runs when its root buffer fills, at sizes unrelated to the
// configuration, and would move a count from one run to the next (§13.4).
gc_disable();

const LANE_BUILDS = 10;

$passes = (int) ($argv[1] ?? 1);
$environment = new InMemoryEnvironmentResolver([
    'CACHE_TTL' => 'int:300',
    'DATABASE_HOST' => 'db.internal',
    'DATABASE_PASSWORD' => 'a secret',
    'DATABASE_PERSISTENT' => 'bool:true',
    'MAIL_HOST' => 'mail.internal',
]);

$total = 0;
for ($build = 0; $build < $passes * LANE_BUILDS; ++$build) {
    $config = ConfigurationBuilder::create()
        ->withEnvironment('production')
        ->withEnvInterpolation($environment)
        ->withValueProcessor(new TypeCastProcessor())
        ->withSchema(['app.name' => 'string', 'cache.ttl' => 'int', 'cache.timeout' => 'float', 'database.host' => 'string', 'database.port' => 'int', 'database.persistent' => 'bool', 'queue.vhost' => 'string'])
        ->withDirectory(__DIR__ . '/settings')
        ->build();

    $total += count($config->all());
    $total += strlen($config->getString('app.name') . $config->getString('database.host') . $config->getString('mail.from'));
    $total += $config->getInt('cache.ttl') + $config->getInt('queue.retries');
    $total += (int) (10 * $config->getFloat('cache.timeout'));
    $total += $config->getBool('database.persistent') ? 1 : 0;
}

$perBuild = 6 + strlen('shop' . 'db.internal' . 'shop@example.com') + 300 + 3 + 15 + 1;
if ($total !== $passes * LANE_BUILDS * $perBuild) {
    fwrite(STDERR, sprintf("The lane read %d where %d was expected.\n", $total, $passes * LANE_BUILDS * $perBuild));
    exit(1);
}
