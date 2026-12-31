<?php

declare(strict_types=1);

namespace KaririCode\Logging\Tests\Unit\Double;

use KaririCode\Logging\Enum\LogLevel;
use KaririCode\Logging\Exception\LogCode;
use Random\Engine\Mt19937;
use Random\Randomizer;

/**
 * Contexts for the property tests: arrays and objects nested in each other,
 * that share values, hold PHP references and refer back to themselves, with
 * every kind of value a formatter writes. A seed always gives one context.
 */
final class RandomContext
{
    /** Names that are redacted, that collide in logfmt and that a formatter has to clean, among ordinary ones. */
    private const array KEYS = ['id', 'name', 'user id', 'user_id', 'password', 'api_key', 'level', 'a.b', 'items', 'order', 'ação', ''];

    private readonly Randomizer $random;

    /** @var list<object> the objects made so far, for a value that shares one or refers back to it */
    private array $objects = [];

    private function __construct(int $seed, private readonly int $maxDepth)
    {
        $this->random = new Randomizer(new Mt19937($seed));
    }

    /** @return array<array-key, mixed> */
    public static function of(int $seed, int $maxDepth): array
    {
        $context = new self($seed, $maxDepth);
        $fields = $context->fields(1);

        return $context->random->getInt(0, 2) === 0 ? $fields + ['exception' => self::exception()] : $fields;
    }

    /** @return array<array-key, mixed> some of its elements are PHP references */
    private function fields(int $depth): array
    {
        $fields = [];
        $list = $this->random->getInt(0, 1) === 1;

        for ($i = $this->random->getInt(0, 5); $i > 0; --$i) {
            $value = $this->value($depth);
            $key = $list ? $i : self::KEYS[$this->random->getInt(0, count(self::KEYS) - 1)];

            if ($this->random->getInt(0, 3) === 0) {
                $fields[$key] = &$value;
            } else {
                $fields[$key] = $value;
            }

            unset($value);
        }

        return $fields;
    }

    private function value(int $depth): mixed
    {
        if ($depth >= $this->maxDepth || $this->random->getInt(0, 99) < 35) {
            return $this->leaf();
        }

        return match ($this->random->getInt(0, 6)) {
            0, 1, 2 => $this->fields($depth + 1),
            3 => $this->customer($depth + 1),
            4 => $this->objects === [] ? null : $this->objects[$this->random->getInt(0, count($this->objects) - 1)],
            default => $this->record($depth + 1),
        };
    }

    private function customer(int $depth): Customer
    {
        $customer = new Customer(name: 'Ana', taxId: '123.456.789-09', card: '4111');
        $this->objects[] = $customer;
        $customer->referrer = $depth < $this->maxDepth && $this->random->getInt(0, 1) === 1 ? $this->customer($depth + 1) : null;

        return $customer;
    }

    private function record(int $depth): object
    {
        $record = new \stdClass();
        // Known before it is filled, so that it can hold itself.
        $this->objects[] = $record;
        $record->fields = $this->fields($depth + 1);
        $record->apiKey = 'k';
        $record->value = $this->value($depth);

        return $record;
    }

    private function leaf(): mixed
    {
        return match ($this->random->getInt(0, 12)) {
            0 => null,
            1 => true,
            2 => $this->random->getInt(-9, 9),
            3 => [1.5, \INF, -\INF, \NAN][$this->random->getInt(0, 3)],
            4 => str_repeat('é', $this->random->getInt(0, 40)),
            5 => str_repeat('x', $this->random->getInt(9_990, 10_020)),
            6 => "bad \xB1 utf8\nnext \u{202E} line",
            7 => new \DateTime('2026-12-31T10:00:00-03:00'),
            8 => new \DateTimeImmutable('2026-12-31T10:00:00Z'),
            9 => LogLevel::Info,
            10 => LogCode::UnknownLevel,
            11 => new \SplFileInfo('/var/log/app.log'),
            default => 'text',
        };
    }

    private static function exception(): \Throwable
    {
        return new \RuntimeException('Card declined', 7, new \LogicException('cause', 3));
    }
}
