<?php

declare(strict_types=1);

namespace KaririCode\Logging\Tests\Unit\Double;

/**
 * A stream wrapper ("chunked://") that behaves like a socket whose buffer
 * fills: each write takes at most `chunk` bytes, and the call after one
 * that took data takes none, so fwrite() returns a partial count; once
 * `stalled`, it takes nothing at all. With `space`, it takes no more bytes
 * than that, like a disk that fills. What it took is in `written`.
 */
final class ChunkedStream
{
    public static int $chunk = 3;

    public static bool $stalled = false;

    private static ?int $space = null;

    public static string $written = '';

    private static bool $full = false;

    /** @var resource|null set by PHP for every wrapper instance */
    public $context;

    public static function register(int $chunk, bool $stalled = false, ?int $space = null): void
    {
        if (!in_array('chunked', stream_get_wrappers(), true)) {
            stream_wrapper_register('chunked', self::class);
        }

        self::$chunk = $chunk;
        self::$stalled = $stalled;
        self::$space = $space;
        self::$written = '';
        self::$full = false;
    }

    /** Leaves room for `$space` more bytes, taken from the next write on. */
    public static function leave(int $space): void
    {
        self::$space = $space;
        self::$full = false;
    }

    public function stream_open(string $path, string $mode, int $options, ?string &$openedPath): bool
    {
        return true;
    }

    public function stream_write(string $data): int
    {
        if (self::$stalled || self::$full) {
            self::$full = false;

            return 0;
        }

        $accepted = substr($data, 0, min(self::$chunk, self::$space ?? self::$chunk));
        self::$space = self::$space === null ? null : self::$space - strlen($accepted);
        self::$written .= $accepted;
        self::$full = true;

        return strlen($accepted);
    }
}
