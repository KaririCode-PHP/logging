<?php

declare(strict_types=1);

namespace KaririCode\Logging\Tests\Integration;

use KaririCode\Configurator\ConfigurationBuilder;
use KaririCode\Configurator\Exception\SchemaViolationsException;
use KaririCode\Logging\Enum\LogLevel;
use KaririCode\Logging\Exception\ConfigurationException;
use KaririCode\Logging\Exception\LogCode;
use KaririCode\Logging\Integration\ConfiguratorBridge;
use KaririCode\Logging\Integration\LoggingConfigProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The real entry: kariricode/configurator resolves the namespace that
 * LoggingConfigProvider declares, and ConfiguratorBridge builds it. Maps merge
 * key by key and lists are replaced whole (Configurator RecursiveMerge).
 */
final class ConfiguratorEntryTest extends TestCase
{
    #[Test]
    public function changingTheDefaultChannelKeepsTheInheritedOne(): void
    {
        $logging = self::resolve(['default' => 'audit', 'channels' => ['audit' => ['handlers' => [['type' => 'null']]]]]);
        $registry = new ConfiguratorBridge()->registry($logging);

        self::assertSame(['app', 'audit'], array_keys(self::map($logging['channels'] ?? null)));
        self::assertTrue($registry->has('app'));
        self::assertSame($registry->get('audit'), $registry->get('unlisted'));
    }

    #[Test]
    public function aHandlerListIsReplacedWhole(): void
    {
        $handlers = [['type' => 'null'], ['type' => 'stdout', 'formatter' => 'line']];
        $app = self::channel(self::resolve(['channels' => ['app' => ['handlers' => $handlers]]]));

        self::assertSame($handlers, $app['handlers'] ?? null);
        self::assertCount(2, new ConfiguratorBridge()->channel('app', $app)->handlers);
    }

    #[Test]
    public function aChannelMapIsMergedKeyByKey(): void
    {
        $app = self::channel(self::resolve(['channels' => ['app' => ['level' => 'warning']]]));
        $channel = new ConfiguratorBridge()->channel('app', $app);

        self::assertSame(['level' => 'warning', 'handlers' => [['type' => 'stderr', 'formatter' => 'json']], 'processors' => []], $app);
        self::assertSame(LogLevel::Warning, $channel->minimumLevel);
        self::assertCount(1, $channel->handlers);
    }

    #[Test]
    public function anAbsentSettingTakesTheProviderDefault(): void
    {
        $logging = self::resolve([]);

        self::assertSame(new LoggingConfigProvider()->defaults(), $logging);
        $registry = new ConfiguratorBridge()->registry($logging);

        self::assertTrue($registry->has('app'));
        self::assertCount(1, $registry->channels());
    }

    #[Test]
    public function aNullDefaultPassesTheSchemaAndLeavesNoDefaultChannel(): void
    {
        $logging = self::resolve(['default' => null]);
        $registry = new ConfiguratorBridge()->registry($logging);

        self::assertArrayHasKey('default', $logging);
        self::assertNull($logging['default']);
        self::assertTrue($registry->has('app'));
        $this->expectException(ConfigurationException::class);
        $this->expectExceptionCode(LogCode::UnknownChannel->value);
        $registry->get('unlisted');
    }

    #[Group('fail-closed')]
    #[Test]
    public function aWrongTypeIsRefusedByTheSchemaAtTheTopAndByTheBridgeInsideAChannel(): void
    {
        try {
            self::resolve(['default' => 5]);
            self::fail('The schema accepted an integer default channel.');
        } catch (SchemaViolationsException $violations) {
            self::assertStringContainsString("'logging.default'", $violations->getMessage());
        }

        $this->expectException(ConfigurationException::class);
        new ConfiguratorBridge()->registry(self::resolve(['channels' => ['app' => ['handlers' => 'stderr']]]));
    }

    /**
     * @param array<string, mixed> $logging
     *
     * @return array<array-key, mixed>
     */
    private static function resolve(array $logging): array
    {
        $overrides = $logging === [] ? [] : ['logging' => $logging];

        return self::map(ConfigurationBuilder::create()->withProvider(new LoggingConfigProvider())->withOverrides($overrides)->build()->get('logging'));
    }

    /**
     * @param array<array-key, mixed> $logging
     *
     * @return array<array-key, mixed>
     */
    private static function channel(array $logging): array
    {
        return self::map(self::map($logging['channels'] ?? null)['app'] ?? null);
    }

    /** @return array<array-key, mixed> */
    private static function map(mixed $value): array
    {
        self::assertIsArray($value);

        return $value;
    }
}
