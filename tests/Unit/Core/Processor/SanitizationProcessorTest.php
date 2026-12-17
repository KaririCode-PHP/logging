<?php

declare(strict_types=1);

namespace KaririCode\Logging\Tests\Unit\Core\Processor;

use KaririCode\Logging\Core\Processor\SanitizationProcessor;
use KaririCode\Logging\Tests\Unit\Double\Entries;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class SanitizationProcessorTest extends TestCase
{
    /** @return iterable<string, array{string}> */
    public static function sensitiveKeys(): iterable
    {
        foreach ([
            'password', 'Password', 'user_password', 'passwd', 'pwd', 'passphrase', 'secret', 'client_secret', 'token',
            'access_token', 'refresh_token', 'csrf-token', 'api_key', 'X-Api-Key', 'apiKey', 'authorization',
            'Proxy-Authorization', 'cookie', 'Set-Cookie', 'session_id', 'private_key', 'credential', 'credentials',
            'credit_card', 'card_number', 'cvv', 'ssn', 'cpf', 'customer_cpf', 'cnpj', 'auth', 'pin', 'RG',
        ] as $key) {
            yield $key => [$key];
        }
    }

    #[DataProvider('sensitiveKeys')]
    #[Test]
    public function redactsSensitiveKeys(string $key): void
    {
        $entry = new SanitizationProcessor()->process(Entries::at(context: [$key => 'value', 'user' => 'ana']));

        self::assertSame([$key => '***', 'user' => 'ana'], $entry->context);
    }

    /** @return iterable<string, array{string}> */
    public static function ordinaryKeys(): iterable
    {
        foreach (['user', 'token_count', 'tokenizer', 'org', 'pinned', 'author', 'password_hint', 'cardinality', 'session'] as $key) {
            yield $key => [$key];
        }
    }

    #[DataProvider('ordinaryKeys')]
    #[Test]
    public function leavesOrdinaryKeys(string $key): void
    {
        $entry = Entries::at(context: [$key => 'value']);

        self::assertSame($entry, new SanitizationProcessor()->process($entry));
    }

    #[Test]
    public function redactsAtAnyDepthAndInExtraFields(): void
    {
        $entry = new SanitizationProcessor()->process(Entries::at(
            context: ['request' => ['headers' => ['Authorization' => 'Bearer x', 'Accept' => 'json'], 'body' => ['card_number' => '4111']]],
            extra: ['db' => ['dsn' => 'mysql://', 'password' => 'p']],
        ));

        self::assertSame(['request' => ['headers' => ['Authorization' => '***', 'Accept' => 'json'], 'body' => ['card_number' => '***']]], $entry->context);
        self::assertSame(['db' => ['dsn' => 'mysql://', 'password' => '***']], $entry->extra);
    }

    #[Test]
    public function aWholeArrayUnderASensitiveKeyIsRedacted(): void
    {
        $entry = new SanitizationProcessor()->process(Entries::at(context: ['credentials' => ['user' => 'a', 'pass' => 'b']]));

        self::assertSame(['credentials' => '***'], $entry->context);
    }

    #[Test]
    public function additionalFieldsAndTheMarkerAreConfigurable(): void
    {
        $processor = new SanitizationProcessor(additionalFields: ['IBAN', 'birth-date', '--'], redactionMarker: '[redacted]');
        $entry = $processor->process(Entries::at(context: ['iban' => 'x', 'customer_birth_date' => 'y', 'password' => 'z', 'name' => 'n', '-' => 'kept']));

        self::assertSame(['iban' => '[redacted]', 'customer_birth_date' => '[redacted]', 'password' => '[redacted]', 'name' => 'n', '-' => 'kept'], $entry->context);
    }

    #[Test]
    public function onlyTheChangedPartIsReplaced(): void
    {
        $entry = Entries::at(context: ['user' => 'ana'], extra: ['token' => 't'])->withTrace(Entries::trace());
        $processed = new SanitizationProcessor()->process($entry);

        self::assertSame(['user' => 'ana'], $processed->context);
        self::assertSame(['token' => '***'], $processed->extra);
        self::assertSame($entry->trace, $processed->trace);
        self::assertSame($entry->timestamp, $processed->timestamp);
    }

    #[Test]
    public function nestingDeeperThanThirtyTwoIsReplacedWhole(): void
    {
        $deep = ['leaf' => 'value'];

        for ($i = 0; $i < 32; ++$i) {
            $deep = ['level' => $deep];
        }

        $context = new SanitizationProcessor()->process(Entries::at(context: ['root' => $deep]))->context;

        for ($i = 0; $i < 32; ++$i) {
            self::assertIsArray($context);
            $context = $context[$i === 0 ? 'root' : 'level'];
        }

        self::assertSame(['level' => '***'], $context);
    }

    #[Test]
    public function nestingOfThirtyTwoIsStillInspected(): void
    {
        $deep = ['leaf' => 'value'];

        for ($i = 0; $i < 30; ++$i) {
            $deep = ['level' => $deep];
        }

        $entry = Entries::at(context: ['root' => $deep]);

        self::assertSame($entry, new SanitizationProcessor()->process($entry));
    }


    #[Test]
    public function extraFieldsHaveTheSameDepthLimit(): void
    {
        $deep = ['leaf' => 'value'];

        for ($i = 0; $i < 32; ++$i) {
            $deep = ['level' => $deep];
        }

        $extra = new SanitizationProcessor()->process(Entries::at(extra: ['root' => $deep]))->extra;

        for ($i = 0; $i < 32; ++$i) {
            self::assertIsArray($extra);
            $extra = $extra[$i === 0 ? 'root' : 'level'];
        }

        self::assertSame(['level' => '***'], $extra);
    }
}
