<?php

declare(strict_types=1);

namespace KaririCode\Logging\Tests\Unit\Double;

/** An object that builds its text at each reading, as an HTTP message with its body does. */
final readonly class Text implements \Stringable
{
    public function __construct(private int $bytes) {}

    #[\Override]
    public function __toString(): string
    {
        return str_repeat('x', $this->bytes);
    }
}
