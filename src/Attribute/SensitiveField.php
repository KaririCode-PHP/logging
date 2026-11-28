<?php

declare(strict_types=1);

namespace KaririCode\Logging\Attribute;

/**
 * Marks a property or parameter as containing sensitive data.
 *
 * Fields marked with this attribute are automatically redacted by the
 * SanitizationProcessor when included in log context. The redaction
 * strategy (mask, hash, omit) is configurable per-field.
 *
 * ## Usage on Properties
 *
 * ```php
 * class UserData
 * {
 *     #[SensitiveField]
 *     public string $email;
 *
 *     #[SensitiveField(replacement: '***')]
 *     public string $password;
 *
 *     #[SensitiveField(strategy: 'hash')]
 *     public string $cpf;
 *
 *     public string $name; // Not sensitive — logged as-is
 * }
 * ```
 *
 * ## Usage on Method Parameters
 *
 * ```php
 * class AuthService
 * {
 *     #[Logged]
 *     public function login(
 *         string $username,
 *         #[SensitiveField] string $password,
 *     ): AuthResult { }
 * }
 * // Logged as: login(username: "walmir", password: "***REDACTED***")
 * ```
 *
 * ## Redaction Strategies
 *
 * | Strategy | Output                  | Use Case                     |
 * |----------|-------------------------|------------------------------|
 * | mask     | `***REDACTED***`        | Default — no trace of value  |
 * | partial  | `wal***@example.com`    | Debugging with partial data  |
 * | hash     | `sha256:a1b2c3...`      | Correlatable but not readable|
 * | omit     | *(field removed)*       | Zero data retention          |
 *
 * @package KaririCode\Logging\Attribute
 * @author  Walmir Silva <walmir.silva@kariricode.org>
 * @since   4.0.0
 */
#[\Attribute(\Attribute::TARGET_PROPERTY | \Attribute::TARGET_PARAMETER)]
final readonly class SensitiveField
{
    public function __construct(
        public string $strategy = 'mask',
        public string $replacement = '***REDACTED***',
    ) {
    }
}
