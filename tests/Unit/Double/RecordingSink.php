<?php

declare(strict_types=1);

namespace KaririCode\Logging\Tests\Unit\Double;

use KaririCode\Logging\Contract\Sink;

/** A sink that records each write and answers it with `result`; it counts flushes and closes. */
final class RecordingSink implements Sink
{
    /** @var list<string> */
    public private(set) array $writes = [];

    public private(set) int $flushes = 0;

    public private(set) int $closes = 0;

    public function __construct(
        private readonly bool $result = true,
    ) {}

    #[\Override]
    public function write(string $data): bool
    {
        $this->writes[] = $data;

        return $this->result;
    }

    #[\Override]
    public function flush(): void
    {
        ++$this->flushes;
    }

    #[\Override]
    public function close(): void
    {
        ++$this->closes;
    }
}
