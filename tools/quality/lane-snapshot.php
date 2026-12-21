<?php
declare(strict_types=1);
use KaririCode\Configurator\Configuration;

$root = $argv[1] ?? dirname(__DIR__, 2);
$scenario = $argv[2] ?? 'plain';
if (!in_array($scenario, ['plain', 'records'], true)) {
    fwrite(STDERR, "Expected plain or records.\n");
    exit(1);
}
require $root . '/vendor/autoload.php';

$records = $scenario === 'records';
$input = [];
for ($i = 0; $i < 1024; ++$i) {
    $input['key' . $i] = ['int' => $i, 'record' => $records ? (object) ['name' => 'demo'] : ['name' => 'demo']];
}
for ($i = 0; $i < 20; ++$i) {
    new Configuration()->merge($input)->seal();
}
$sum = 0;
$seal = 0;
for ($i = 0; $i < 500; ++$i) {
    $cfg = new Configuration()->merge($input);
    $start = hrtime(true);
    $cfg->seal();
    $seal += hrtime(true) - $start;
    $sum += $cfg->getInt('key1023.int');
}
if ($sum !== 511500) {
    exit(2);
}
$cfg = new Configuration()->merge($input);
$mem = memory_get_usage();
memory_reset_peak_usage();
$cfg->seal();
$extra = memory_get_usage() - $mem;
$peak = memory_get_peak_usage() - $mem;
$sum = 0;
$start = hrtime(true);
for ($i = 0; $i < 250000; ++$i) {
    $sum += $cfg->getInt('key1023.int');
    $sum += $cfg->get('key1.int') === 1 ? 1 : 0;
    $sum += $cfg->getInt('key1023.int');
    $sum += $cfg->getInt('key1023.int');
}
$reads = hrtime(true) - $start;
if ($sum !== 767500000) {
    exit(3);
}
$start = hrtime(true);
for ($i = 0; $i < 10000; ++$i) {
    $branch = $cfg->getArray('key1023');
    if ($branch['int'] !== 1023) {
        exit(4);
    }
}
$subtree = (hrtime(true) - $start) / 10000;
$start = hrtime(true);
for ($i = 0; $i < 10000; ++$i) {
    $record = $cfg->get('key1023.record');
    if ($records ? (!$record instanceof \stdClass || $record->name !== 'demo') : $record !== ['name' => 'demo']) {
        exit(5);
    }
}
$recordRead = (hrtime(true) - $start) / 10000;
$start = hrtime(true);
for ($i = 0; $i < 100; ++$i) {
    if (count($cfg->all()) !== 1024) {
        exit(6);
    }
}
$allRead = (hrtime(true) - $start) / 100;
echo json_encode(['seal_ns' => $seal / 500, 'mixed_read_ns' => $reads / 1000000, 'retained_bytes' => $extra, 'peak_bytes' => $peak, 'subtree_read_ns' => $subtree, 'record_read_ns' => $recordRead, 'all_read_ns' => $allRead], JSON_THROW_ON_ERROR), PHP_EOL;
