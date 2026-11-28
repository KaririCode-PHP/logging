<?php

declare(strict_types=1);

namespace KaririCode\Logging\Tests\Unit\Double;

/** A temporary directory per test, removed with everything in it. */
final class Temporary
{
    public static function directory(): string
    {
        $directory = sys_get_temp_dir() . '/kariricode-logging-' . bin2hex(random_bytes(6));
        mkdir($directory, 0o700, true);

        return $directory;
    }

    public static function remove(string $path): void
    {
        if (is_dir($path) && !is_link($path)) {
            foreach (array_diff((array) scandir($path), ['.', '..']) as $name) {
                self::remove($path . '/' . (string) $name);
            }

            rmdir($path);
        } elseif (file_exists($path) || is_link($path)) {
            unlink($path);
        }
    }

    /** @return list<string> the entries of a directory, sorted */
    public static function listing(string $directory): array
    {
        $names = array_values(array_diff((array) scandir($directory), ['.', '..']));
        $names = array_map(static fn(mixed $name): string => (string) $name, $names);
        sort($names);

        return $names;
    }
}
