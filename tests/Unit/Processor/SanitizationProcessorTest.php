<?php

declare(strict_types=1);

namespace KaririCode\Logging\Tests\Unit\Processor;

use KaririCode\Logging\Enum\LogLevel;
use KaririCode\Logging\Processor\SanitizationProcessor;
use KaririCode\Logging\ValueObject\LogEntry;
use PHPUnit\Framework\TestCase;

final class SanitizationProcessorTest extends TestCase
{
    public function testRedactsDefaultSensitiveFields(): void
    {
        $processor = new SanitizationProcessor();
        $entry = new LogEntry(
            level: LogLevel::Info,
            message: 'test',
            context: [
                'user' => 'admin',
                'password' => 'secret123',
                'token' => 'abc-def',
                'api_key' => 'key-123',
            ],
        );

        $result = $processor->process($entry);
        $ctx = $result->getContext();

        self::assertSame('admin', $ctx['user']);
        self::assertSame('***', $ctx['password']);
        self::assertSame('***', $ctx['token']);
        self::assertSame('***', $ctx['api_key']);
    }

    public function testRedactsBrazilianFields(): void
    {
        $processor = new SanitizationProcessor();
        $entry = new LogEntry(
            level: LogLevel::Info,
            message: 'test',
            context: [
                'cpf' => '123.456.789-00',
                'cnpj' => '12.345.678/0001-99',
                'name' => 'João',
            ],
        );

        $result = $processor->process($entry);
        $ctx = $result->getContext();

        self::assertSame('***', $ctx['cpf']);
        self::assertSame('***', $ctx['cnpj']);
        self::assertSame('João', $ctx['name']);
    }

    public function testCaseInsensitiveFieldMatching(): void
    {
        $processor = new SanitizationProcessor();
        $entry = new LogEntry(
            level: LogLevel::Info,
            message: 'test',
            context: ['PASSWORD' => 'secret', 'Token' => 'abc'],
        );

        $result = $processor->process($entry);
        $ctx = $result->getContext();

        self::assertSame('***', $ctx['PASSWORD']);
        self::assertSame('***', $ctx['Token']);
    }

    public function testAdditionalFieldsExtendDefaults(): void
    {
        $processor = new SanitizationProcessor(additionalFields: ['email', 'phone']);
        $entry = new LogEntry(
            level: LogLevel::Info,
            message: 'test',
            context: [
                'email' => 'user@example.com',
                'phone' => '+55-11-9999',
                'password' => 'secret',
                'name' => 'Test',
            ],
        );

        $result = $processor->process($entry);
        $ctx = $result->getContext();

        self::assertSame('***', $ctx['email']);
        self::assertSame('***', $ctx['phone']);
        self::assertSame('***', $ctx['password']);
        self::assertSame('Test', $ctx['name']);
    }

    public function testRedactsNestedArrays(): void
    {
        $processor = new SanitizationProcessor();
        $entry = new LogEntry(
            level: LogLevel::Info,
            message: 'test',
            context: [
                'user' => [
                    'name' => 'Alice',
                    'password' => 'secret',
                    'auth' => ['token' => 'jwt-abc'],
                ],
            ],
        );

        $result = $processor->process($entry);
        $ctx = $result->getContext();

        self::assertSame('Alice', $ctx['user']['name']);
        self::assertSame('***', $ctx['user']['password']);
        self::assertSame('***', $ctx['user']['auth']['token']);
    }

    public function testCustomRedactionMarker(): void
    {
        $processor = new SanitizationProcessor(redactionMarker: '***REDACTED***');
        $entry = new LogEntry(
            level: LogLevel::Info,
            message: 'test',
            context: ['password' => 'secret'],
        );

        $result = $processor->process($entry);
        self::assertSame('***REDACTED***', $result->getContext()['password']);
    }

    public function testNoChangeWhenNoSensitiveFields(): void
    {
        $processor = new SanitizationProcessor();
        $entry = new LogEntry(
            level: LogLevel::Info,
            message: 'test',
            context: ['action' => 'login', 'ip' => '10.0.0.1'],
        );

        $result = $processor->process($entry);

        // Should return same instance when no changes needed
        self::assertSame($entry, $result);
    }

    public function testRedactsExtraData(): void
    {
        $processor = new SanitizationProcessor();
        $entry = new LogEntry(
            level: LogLevel::Info,
            message: 'test',
            extra: ['authorization' => 'Bearer xyz'],
        );

        $result = $processor->process($entry);
        self::assertSame('***', $result->getExtra()['authorization']);
    }

    public function testOriginalEntryUnmodified(): void
    {
        $processor = new SanitizationProcessor();
        $entry = new LogEntry(
            level: LogLevel::Info,
            message: 'test',
            context: ['password' => 'secret'],
        );
        $processor->process($entry);

        self::assertSame('secret', $entry->getContext()['password']);
    }
}
