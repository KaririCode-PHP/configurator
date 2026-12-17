<?php

declare(strict_types=1);

/*
 * The workload of the lane configurator-read, for kcode perf:cachegrind
 * (Specification 4.8.1 §13.4, E-078): an application reads its settings
 * on the requests it serves, so the typed reads of a built configuration
 * are on the request path; loading the files is not, since it runs once at
 * boot. Devkit passes the number of passes in $argv[1] and counts the
 * instructions of one steady pass. A pass makes 1,000 reads, a quarter
 * each through getString(), getInt(), getBool() and get(), at dot paths
 * two to four segments deep in a sealed configuration; it reads every
 * value (E-094), and a run whose total differs from the expected one fails
 * (ADR-013).
 */

use KaririCode\Configurator\ConfigurationBuilder;

require dirname(__DIR__, 2) . '/vendor/autoload.php';

// The cycle collector runs when its root buffer fills, at sizes unrelated to the
// configuration, and would move a count from one run to the next (§13.4).
gc_disable();

const LANE_READS = 1_000;

$passes = (int) ($argv[1] ?? 1);

$config = ConfigurationBuilder::create()
    ->withOverrides([
        'app' => ['name' => 'lane', 'debug' => 'false'],
        'database' => ['connections' => ['mysql' => ['host' => 'db.internal', 'port' => 3306, 'options' => ['persistent' => true]]]],
        'cache' => ['ttl' => 300, 'prefix' => 'lane:'],
    ])
    ->build();

$total = 0;
for ($pass = 0; $pass < $passes; ++$pass) {
    for ($read = 0; $read < LANE_READS; $read += 4) {
        $total += strlen($config->getString('database.connections.mysql.host'));
        $total += $config->getInt('cache.ttl');
        $total += $config->getBool('database.connections.mysql.options.persistent') ? 1 : 0;
        $total += $config->get('app.name') === 'lane' ? 1 : 0;
    }
}

$perPass = (LANE_READS / 4) * (strlen('db.internal') + 300 + 1 + 1);
if ($total !== $passes * $perPass) {
    fwrite(STDERR, sprintf("The lane read %d where %d was expected.\n", $total, $passes * $perPass));
    exit(1);
}
