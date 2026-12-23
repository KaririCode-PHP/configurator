<?php

declare(strict_types=1);

// KaririCode Devkit (kcode) installs the toolchain into .kcode/ and runs it
// with the configs committed at the root (ADR-009). Versions are exact,
// so every run uses the toolchain the gates were last verified with (§32).
return [
    // An application reads its settings on the requests it serves, and under
    // PHP-FPM builds them on each one: the lanes count the instructions of the
    // build of a configuration and of its typed reads, and `composer
    // perf-cachegrind` fails when one grows more than 1% (§13.4, E-078; ADR-013).
    'performance' => [
        'benchmarks' => [
            // The tracing JIT is still compiling the build in its first twenty passes.
            'configurator-build' => ['script' => 'tools/quality/lane-build.php', 'warmup' => 30],
            'configurator-read' => ['script' => 'tools/quality/lane-read.php'],
        ],
        'modes' => ['opcache', 'jit'],
        'tolerance' => 0.01,
        'instruction_baseline' => 'tools/quality/devkit-instructions.json',
    ],
    'quality_profile' => 'kariricode',
    'root_configs' => true,
    'tools' => [
        'phpunit' => '11.5.56',
        'phpstan' => '2.3.7',
        'phpstan/phpstan-strict-rules' => '2.1.2',
        'phpstan/phpstan-phpunit' => '2.1.4',
        'psalm' => '6.19.1',
        'php-cs-fixer' => '3.95.27',
        'infection/infection' => '0.35.5',
        'tomasvotruba/cognitive-complexity' => '1.2.0',
    ],
];
