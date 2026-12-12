<?php

declare(strict_types=1);

namespace KaririCode\Logging\Exception;

use KaririCode\Exception\CodeBlock;
use KaririCode\Exception\ErrorCode;

// ── Exception: LogCode ───────────────────────────────────────────────
// The error codes of the package: block 2900–2999, prefix LOG.
// ─────────────────────────────────────────────────────────────────────

/**
 * The error codes of kariricode/logging: block 2900–2999 of the ecosystem
 * registry under the prefix LOG, so a line that starts with `[LOG_2901]`
 * names this package and one failure. Backed enum — ARFA 1.3 E-003
 * justification: the ErrorCode contract of kariricode/exception reads the
 * integer as `getCode()`.
 *
 * Error code ranges:
 *   2900-2909  Log levels (InvalidLevelException)
 *   2910-2919  Channels (ConfigurationException)
 *   2920-2929  Logger definitions of ConfiguratorBridge (ConfigurationException)
 *   2930-2939  Trace context (InvalidTraceContextException)
 *   2940-2949  Delivery failures handed to the failure callback (DeliveryException)
 *   2950-2989  reserved
 *   2990-2999  Settings (ConfigurationException)
 *
 * Neither the published 1.x line nor the 4.0 tarball threw coded
 * exceptions; the block was claimed before the first coded release
 * (ADR-004).
 *
 * Preconditions: a code is stable API (registry rule 4): a case is never
 * renumbered and a retired value is never reused.
 *
 * Thread-safety: an enum; immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     try {
 *         $logger->log('verbose', 'Starting');
 *     } catch (LoggingException $e) {
 *         $known = $e->errorCode === LogCode::UnknownLevel; // getCode() is 2901
 *     }
 *
 * References: ADR-004; Spec V4.3.3 §8.4; kariricode/exception CODE-BLOCKS.md.
 *
 * @see https://github.com/KaririCode-PHP/exception/blob/main/CODE-BLOCKS.md
 *
 * @api
 */
enum LogCode: int implements ErrorCode
{
    case UnknownLevel = 2901;
    case UnknownSeverity = 2902;
    case UnsupportedLevelType = 2903;
    case UnknownChannel = 2910;
    case InvalidChannelName = 2911;
    case DuplicateChannel = 2912;
    case UnknownHandlerType = 2920;
    case UnknownFormatter = 2921;
    case UnknownProcessor = 2922;
    case InvalidDefinition = 2923;
    case InvalidTraceId = 2930;
    case InvalidSpanId = 2931;
    case EntryNotWritten = 2940;
    case HandlerFailed = 2941;
    case ProcessorFailed = 2942;
    case SamplerFailed = 2943;
    case InvalidSetting = 2990;

    #[\Override]
    public static function prefix(): string
    {
        return 'LOG';
    }

    #[\Override]
    public static function block(): CodeBlock
    {
        return new CodeBlock(2900, 2999);
    }
}
