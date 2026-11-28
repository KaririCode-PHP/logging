<?php

declare(strict_types=1);

namespace KaririCode\Logging\Exception;

/**
 * Base exception for all logging component errors.
 *
 * Logging exceptions are intentionally broad — the logging subsystem
 * MUST NOT crash the application. Handlers catch and suppress these
 * internally; they surface only when explicitly requested.
 *
 * @package KaririCode\Logging\Exception
 * @author  Walmir Silva <walmir.silva@kariricode.org>
 * @since   4.0.0
 */
class LoggingException extends \RuntimeException
{
}
