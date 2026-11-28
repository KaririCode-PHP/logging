<?php

declare(strict_types=1);

namespace KaririCode\Logging\Tests\Unit\Double;

/**
 * A stream wrapper ("chunked://") that behaves like a socket whose buffer
 * fills: each write takes at most `chunk` bytes, and the call after one
 * that took data takes none, so fwrite() returns a partial count; once
 * `stalled`, it takes nothing at all. What it took is in `written`.
 */
final class ChunkedStream
{
    public static int $chunk = 3;

    public static bool $stalled = false;

    public static string $written = '';

    private static bool $full = false;

    /** @var resource|null set by PHP for every wrapper instance */
    public $context;

    public static function register(int $chunk, bool $stalled = false): void
    {
        if (!in_array('chunked', stream_get_wrappers(), true)) {
            stream_wrapper_register('chunked', self::class);
        }

        self::$chunk = $chunk;
        self::$stalled = $stalled;
        self::$written = '';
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

        $accepted = substr($data, 0, self::$chunk);
        self::$written .= $accepted;
        self::$full = true;

        return strlen($accepted);
    }
}
