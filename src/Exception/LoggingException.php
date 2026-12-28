<?php

declare(strict_types=1);

namespace KaririCode\Logging\Exception;

use KaririCode\Contract\Exception\ExceptionInterface;
use KaririCode\Exception\ErrorCode;

// ── Exception: LoggingException ──────────────────────────────────────
// Marker of every exception the package builds.
// ─────────────────────────────────────────────────────────────────────

/**
 * The marker every exception of kariricode/logging implements, so one
 * `catch` covers the package; each concrete exception also belongs to one
 * family of kariricode/contract and carries a LogCode case in
 * `$errorCode`.
 *
 * Families: an unknown level and a malformed trace context are Validation
 * (the caller passed a value the API does not accept); unknown channels,
 * handler types, formatters, processors and settings out of range are
 * Configuration (the deployment is wrong). Delivery failures are Runtime
 * and are never thrown at the caller: a channel logger hands them to its
 * failure callback (ADR-002).
 *
 * Preconditions: implemented only by the final exceptions of this
 * namespace.
 *
 * Thread-safety: an interface; no state.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Logging\Core\ChannelLogger;
 * use KaririCode\Logging\Exception\LogCode;
 * use KaririCode\Logging\Exception\LoggingException;
 *
 * try {
 *     new ChannelLogger('two words');
 * } catch (LoggingException $refused) {
 *     assert($refused->errorCode === LogCode::InvalidChannelName);
 * }
 * assert(isset($refused));
 * ```
 *
 * References: ADR-002, ADR-004; Spec V4.3.3 §8.4. ARFA 1.3 P5: one catch
 * point, coded failures.
 *
 * @see https://github.com/KaririCode-PHP/exception/blob/main/README.md
 *
 * @api
 */
interface LoggingException extends ExceptionInterface
{
    /** The LogCode case of the failure; `getCode()` is its integer. */
    public ErrorCode $errorCode { get; }
}
