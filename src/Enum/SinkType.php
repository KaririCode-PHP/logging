<?php

declare(strict_types=1);

namespace KaririCode\Logging\Enum;

/**
 * I/O transport types for log sinks (ARFA 1.3 P4).
 *
 * PHP-only enum — no backing external table. Identifies the transport
 * mechanism independently of the destination address.
 *
 * @package KaririCode\Logging\Enum
 * @author  Walmir Silva <walmir.silva@kariricode.org>
 * @since   4.0.0
 */
enum SinkType
{
    case Stream;
    case Socket;
    case Stdout;
    case Stderr;
    case Null;
}
