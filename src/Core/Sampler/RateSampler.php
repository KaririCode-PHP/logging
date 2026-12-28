<?php

declare(strict_types=1);

namespace KaririCode\Logging\Core\Sampler;

use KaririCode\Logging\Contract\Sampler;
use KaririCode\Logging\Enum\LogLevel;
use KaririCode\Logging\Exception\ConfigurationException;
use KaririCode\Logging\ValueObject\LogEntry;
use Random\Randomizer;
use Throwable;

// ── Sampler: RateSampler ─────────────────────────────────────────────
// Keeps a fixed share of the entries of each level.
// ─────────────────────────────────────────────────────────────────────

/**
 * Keeps a fixed share of routine entries, chosen at random: `levelRates`
 * maps PSR-3 level names to a rate from 0.0 (drop all) to 1.0 (keep all),
 * and levels it does not name use `defaultRate`. Errors and above, and
 * entries with a Throwable under `exception`, are always kept;
 * ExceptionProcessor replaces that Throwable before the sampler runs.
 *
 * Preconditions: keys of `levelRates` are PSR-3 level names (otherwise
 * InvalidLevelException); every rate is from 0.0 to 1.0 (otherwise
 * ConfigurationException). Tests pass a seeded Randomizer.
 *
 * Thread-safety: immutable; the randomizer's engine advances.
 *
 * Side effects: draws from the randomizer.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Logging\Core\Sampler\RateSampler;
 * use KaririCode\Logging\Enum\LogLevel;
 * use KaririCode\Logging\ValueObject\LogEntry;
 *
 * $sampler = new RateSampler(levelRates: ['debug' => 0.0]);
 *
 * assert(!$sampler->shouldSample(LogEntry::now(LogLevel::Debug, 'Cache hit', 'app')));
 * assert($sampler->shouldSample(LogEntry::now(LogLevel::Error, 'Cache down', 'app')));
 * ```
 *
 * References: ADR-001; PHP manual, Random\Randomizer::nextFloat().
 *
 * @see https://www.php.net/manual/en/random-randomizer.nextfloat.php
 *
 * @api
 */
final readonly class RateSampler implements Sampler
{
    /** @var array<string, float> rate per PSR-3 level name */
    private array $rates;

    /** @param array<array-key, float> $levelRates rate per PSR-3 level name */
    public function __construct(
        array $levelRates = [],
        private float $defaultRate = 1.0,
        private Randomizer $randomizer = new Randomizer(),
    ) {
        $rates = [];

        foreach ($levelRates as $level => $rate) {
            $rates[LogLevel::fromPsr3String((string) $level)->toPsr3String()] = self::rate($rate);
        }

        self::rate($defaultRate);
        $this->rates = $rates;
    }

    #[\Override]
    public function shouldSample(LogEntry $entry): bool
    {
        if ($entry->level->isError() || ($entry->context['exception'] ?? null) instanceof Throwable) {
            return true;
        }

        $rate = $this->rates[$entry->level->toPsr3String()] ?? $this->defaultRate;

        return $rate >= 1.0 || ($rate > 0.0 && $this->randomizer->nextFloat() < $rate);
    }

    private static function rate(float $rate): float
    {
        if (!($rate >= 0.0 && $rate <= 1.0)) {
            throw ConfigurationException::sampleRateOutOfRange();
        }

        return $rate;
    }
}
