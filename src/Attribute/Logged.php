<?php

declare(strict_types=1);

namespace KaririCode\Logging\Attribute;

use KaririCode\Logging\Enum\LogLevel;

/**
 * Method-level auto-logging attribute.
 *
 * When applied to a method, instructs the logging interceptor (if wired
 * via AOP or middleware) to automatically log entry, exit, and exception
 * events for the decorated method.
 *
 * ## Usage
 *
 * ```php
 * class PaymentService
 * {
 *     #[Logged(level: LogLevel::Info, channel: 'payments')]
 *     public function processPayment(string $orderId, float $amount): PaymentResult
 *     {
 *         // Entry: "PaymentService::processPayment started" + args
 *         // Exit:  "PaymentService::processPayment completed" + duration
 *         // Error: "PaymentService::processPayment failed" + exception
 *     }
 * }
 * ```
 *
 * ## Logged Data
 *
 * - **Entry**: method name, parameter names and values (excluding #[SensitiveField])
 * - **Exit**: method name, return type, execution duration (ms)
 * - **Exception**: method name, exception class, message, stack trace
 *
 * @package KaririCode\Logging\Attribute
 * @author  Walmir Silva <walmir.silva@kariricode.org>
 * @since   4.0.0
 */
#[\Attribute(\Attribute::TARGET_METHOD)]
final readonly class Logged
{
    public function __construct(
        public LogLevel $level = LogLevel::Info,
        public string $channel = 'default',
        public bool $logArguments = true,
        public bool $logReturnValue = false,
        public bool $logDuration = true,
    ) {
    }
}
