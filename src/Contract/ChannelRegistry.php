<?php

declare(strict_types=1);

namespace KaririCode\Logging\Contract;

use Psr\Log\LoggerInterface;

/**
 * Channel registry — manages named logger instances.
 *
 * Channels isolate log streams by domain concern (e.g., 'http', 'security',
 * 'performance', 'database'). Each channel has its own handler stack,
 * processors, and minimum level.
 *
 * ## Usage
 *
 * ```php
 * $registry->register('security', $securityLogger);
 * $registry->get('security')->warning('Failed login', ['ip' => $ip]);
 * ```
 *
 * @package KaririCode\Logging\Contract
 * @author  Walmir Silva <walmir.silva@kariricode.org>
 * @since   4.0.0
 */
interface ChannelRegistry
{
    public function register(string $name, LoggerInterface $logger): void;

    public function get(string $name): LoggerInterface;

    public function has(string $name): bool;

    /** @return list<string> */
    public function channels(): array;
}
