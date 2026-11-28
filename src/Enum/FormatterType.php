<?php

declare(strict_types=1);

namespace KaririCode\Logging\Enum;

/**
 * Log output format types.
 *
 * PHP-only enum — no backing external table. Used in configuration to
 * select formatter implementations.
 *
 * @package KaririCode\Logging\Enum
 * @author  Walmir Silva <walmir.silva@kariricode.org>
 * @since   4.0.0
 */
enum FormatterType
{
    /** Structured JSON — default for production, ELK/Loki/Datadog. */
    case Json;

    /** Human-readable line format — development and local debugging. */
    case Line;

    /** key=value logfmt — 12-factor apps, Heroku, Grafana Loki. */
    case Logfmt;
}
