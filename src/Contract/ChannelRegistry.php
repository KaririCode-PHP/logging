<?php

declare(strict_types=1);

namespace KaririCode\Logging\Contract;

use Psr\Log\LoggerInterface;

// ── Contract: ChannelRegistry ────────────────────────────────────────
// Named PSR-3 loggers, one per channel.
// ─────────────────────────────────────────────────────────────────────

/**
 * Holds one PSR-3 logger per channel name, so a component asks for
 * "http" or "audit" without knowing how that channel is built.
 *
 * Preconditions: get() of a name that was never registered returns the
 * default logger when the registry has one, and throws
 * ConfigurationException otherwise.
 *
 * Thread-safety: the built-in registry is filled at boot and read after;
 * one instance per process or worker.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Logging\Contract\ChannelRegistry;
 * use KaririCode\Logging\Core\ChannelRegistry as BootedRegistry;
 * use KaririCode\Logging\Core\NullLogger;
 *
 * function auditRoleChange(ChannelRegistry $channels, int $user): void
 * {
 *     $channels->get('audit')->notice('Role changed', ['user' => $user]);
 * }
 *
 * $channels = new BootedRegistry();
 * $channels->register('audit', new NullLogger());
 * auditRoleChange($channels, 7);
 *
 * assert($channels->has('audit') && $channels->channels() === ['audit']);
 * ```
 *
 * References: ADR-001; PSR-3.
 *
 * @see https://www.php-fig.org/psr/psr-3/
 *
 * @api
 */
interface ChannelRegistry
{
    public function register(string $name, LoggerInterface $logger): void;

    public function get(string $name): LoggerInterface;

    public function has(string $name): bool;

    /** @return list<string> the registered names, in registration order */
    public function channels(): array;
}
