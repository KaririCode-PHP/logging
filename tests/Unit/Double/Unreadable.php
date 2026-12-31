<?php

declare(strict_types=1);

namespace KaririCode\Logging\Tests\Unit\Double;

/** A value of the application whose text cannot be read: it throws `failure`. */
final readonly class Unreadable implements \Stringable
{
    public function __construct(private \Throwable $failure) {}

    #[\Override]
    public function __toString(): string
    {
        throw $this->failure;
    }
}
