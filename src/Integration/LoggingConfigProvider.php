<?php

declare(strict_types=1);

namespace KaririCode\Logging\Integration;

use KaririCode\Contract\Configuration\ConfigProvider;

// ── Integration: LoggingConfigProvider ───────────────────────────────
// Declares the "logging" namespace and its defaults to a configurator.
// ─────────────────────────────────────────────────────────────────────

/**
 * Declares to a configuration builder (kariricode/configurator or any
 * consumer of the contract's ConfigProvider) that this package reads the
 * "logging" namespace, with defaults that log JSON to standard error on an
 * "app" channel, so an application that configures nothing still logs
 * somewhere containers collect. The application's files override the
 * defaults; ConfiguratorBridge reads the result.
 *
 * Preconditions: none.
 *
 * Thread-safety: stateless.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Logging\Integration\ConfiguratorBridge;
 * use KaririCode\Logging\Integration\LoggingConfigProvider;
 *
 * $provider = new LoggingConfigProvider();
 *
 * // an application that configures nothing still has an "app" channel on standard error
 * $registry = new ConfiguratorBridge()->registry($provider->defaults());
 *
 * assert($provider->namespace() === 'logging' && $registry->channels() === ['app']);
 * ```
 *
 * References: kariricode/contract Configuration\ConfigProvider; ADR-007.
 *
 * @see https://github.com/KaririCode-PHP/contract
 *
 * @api
 */
final readonly class LoggingConfigProvider implements ConfigProvider
{
    #[\Override]
    public function namespace(): string
    {
        return 'logging';
    }

    #[\Override]
    public function defaults(): array
    {
        return [
            'default' => 'app',
            'channels' => [
                'app' => [
                    'level' => 'debug',
                    'handlers' => [['type' => 'stderr', 'formatter' => 'json']],
                    'processors' => [],
                ],
            ],
        ];
    }

    #[\Override]
    public function schema(): array
    {
        return ['default' => 'string', 'channels' => 'array'];
    }
}
