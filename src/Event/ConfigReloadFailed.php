<?php

declare(strict_types=1);

namespace KaririCode\Configurator\Event;

use KaririCode\Configurator\Exception\ParseErrorException;

/**
 * Reports, through PSR-14, that ReloadableConfiguration could not rebuild
 * itself after a watched file changed; the configuration it serves stays
 * the last one that built, and the same files are not rebuilt again until
 * they change.
 *
 * Preconditions: `$changedFiles` lists the watched files that changed
 * (every watched file after forceReload()); `$exception` is what the
 * builder threw, a ParseErrorException for a broken file.
 *
 * Thread-safety: immutable; safe to share between fibers and requests.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     $listeners->listen(ConfigReloadFailed::class, static function (ConfigReloadFailed $event): void {
 *         error_log('configuration not reloaded: ' . $event->exception->getMessage());
 *     });
 *
 * ```php
 * $event = new \KaririCode\Configurator\Event\ConfigReloadFailed(['/app/config/app.php'], new RuntimeException('read failed'));
 * assert($event->changedFiles === ['/app/config/app.php']);
 * ```
 *
 * References: ADR-006, ADR-012; PSR-14. ARFA 1.3 P5: observable
 * failures.
 *
 * @since 4.2.0
 *
 * @api
 */
final readonly class ConfigReloadFailed
{
    /**
     * @param list<string> $changedFiles Files that triggered the reload
     */
    public function __construct(
        public array $changedFiles,
        public \Throwable $exception,
    ) {}
}
