<?php

declare(strict_types=1);

namespace KaririCode\Logging\Tests\Unit\Core\Processor;

use KaririCode\Logging\Core\Formatter\JsonFormatter;
use KaririCode\Logging\Core\Processor\SanitizationProcessor;
use KaririCode\Logging\Enum\LogLevel;
use KaririCode\Logging\Tests\Unit\Double\Customer;
use KaririCode\Logging\Tests\Unit\Double\Entries;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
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
    #[Group('fail-closed')]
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
    #[Group('fail-closed')]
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
    #[Group('fail-closed')]
    public function aWholeArrayUnderASensitiveKeyIsRedacted(): void
    {
        $entry = new SanitizationProcessor()->process(Entries::at(context: ['credentials' => ['user' => 'a', 'pass' => 'b']]));

        self::assertSame(['credentials' => '***'], $entry->context);
    }

    #[Test]
    #[Group('fail-closed')]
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
    #[Group('fail-closed')]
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
    #[Group('fail-closed')]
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

    #[Test]
    #[Group('fail-closed')]
    public function anAdditionalNameAppliesInsideObjectsAtEveryDepth(): void
    {
        $account = new \stdClass();
        $account->iban = 'DE89';
        $account->bank = 'KB';
        $account->history = [['IBAN' => 'DE88', 'year' => 2025], (object) ['old_iban' => 'DE87', 'password' => 'p']];

        $entry = new SanitizationProcessor(['iban'], '[redacted]')->process(Entries::at(context: ['accounts' => [$account]], extra: ['owner' => $account]));

        $written = [
            '__class' => 'stdClass',
            'iban' => '[redacted]',
            'bank' => 'KB',
            'history' => [['IBAN' => '[redacted]', 'year' => 2025], ['__class' => 'stdClass', 'old_iban' => '[redacted]', 'password' => '[redacted]']],
        ];
        self::assertSame(['accounts' => [$written]], $entry->context);
        self::assertSame(['owner' => $written], $entry->extra);
        self::assertSame('DE89', $account->iban, 'the object of the caller is not changed');
    }

    #[Test]
    #[Group('fail-closed')]
    public function anObjectWrittenAsDataKeepsItsMarkedPropertiesHidden(): void
    {
        $customer = new Customer(name: 'Ana', taxId: '123.456.789-09', card: '4111');

        $entry = new SanitizationProcessor(['name'])->process(Entries::at(context: ['customer' => $customer]));

        self::assertSame(
            ['customer' => ['__class' => Customer::class, 'referrer' => null, 'name' => '***', 'taxId' => '***', 'card' => '[card]']],
            $entry->context,
        );
    }

    #[Test]
    public function anObjectWithNothingToRedactStaysAnObject(): void
    {
        $entry = Entries::at(context: ['customer' => new Customer(name: 'Ana', taxId: 'x', card: 'y'), 'list' => [(object) ['ratio' => \NAN]]]);

        self::assertSame($entry->context, new SanitizationProcessor(['iban'])->process($entry)->context);
    }

    #[Test]
    public function objectsWrittenByTheirValueAreNotOpened(): void
    {
        $context = [
            'at' => new \DateTimeImmutable('2026-11-28'),
            'level' => LogLevel::Info,
            'error' => new \RuntimeException('x'),
            'call' => static fn(): int => 1,
            'text' => new class implements \Stringable {
                public string $name = 'n';

                public function __toString(): string
                {
                    return 'text';
                }
            },
        ];
        $entry = Entries::at(context: $context);

        self::assertSame($entry, new SanitizationProcessor(['name', 'message'])->process($entry));
    }

    #[Test]
    #[Group('fail-closed')]
    public function aCycleBetweenObjectsCannotCarryAnAdditionalNameOut(): void
    {
        $first = new \stdClass();
        $second = new \stdClass();
        $first->second = $second;
        $first->iban = 'DE89';
        $second->first = $first;

        $entry = new SanitizationProcessor(['iban'])->process(Entries::at(context: ['first' => $first, 'again' => $first]));

        $written = ['__class' => 'stdClass', 'second' => ['__class' => 'stdClass', 'first' => '[circular stdClass]'], 'iban' => '***'];
        self::assertSame(['first' => $written, 'again' => $written], $entry->context);
    }

    #[Test]
    #[Group('fail-closed')]
    public function aPropertyThatCannotBeReadIsRedactedAndTheRestIsStillInspected(): void
    {
        $broken = new class {
            public string $iban = 'DE89';

            public string $balance {
                get => throw new \RuntimeException('the ledger is closed');
            }
        };

        $entry = new SanitizationProcessor(['iban'])->process(Entries::at(context: ['account' => $broken, 'form' => ['password' => 'p']]));

        self::assertSame(['account' => ['__class' => $broken::class, 'iban' => '***', 'balance' => '***'], 'form' => ['password' => '***']], $entry->context);
    }

    #[Test]
    #[Group('fail-closed')]
    public function objectsNestedDeeperThanThirtyTwoAreReplacedWhole(): void
    {
        $deep = (object) ['iban' => 'DE89'];

        for ($i = 0; $i < 40; ++$i) {
            $deep = (object) ['level' => $deep];
        }

        $written = new SanitizationProcessor(['iban'])->process(Entries::at(context: ['root' => $deep]))->context;

        self::assertStringNotContainsString('DE89', serialize($written));
        self::assertSame(32, substr_count(serialize($written), '__class'));
    }

    #[Test]
    public function objectsThatShareManyOthersAreReadOnce(): void
    {
        $reads = 0;
        $node = new class ($reads) {
            private int $reads;

            public mixed $next = null;

            public int $value {
                get => ++$this->reads;
            }

            public function __construct(int &$reads)
            {
                $this->reads = &$reads;
            }
        };

        for ($i = 0; $i < 25; ++$i) {
            $node = (object) ['left' => $node, 'right' => $node];
        }

        new SanitizationProcessor(['iban'])->process(Entries::at(context: ['graph' => $node]));

        self::assertSame(1, $reads);
    }

    /** @return iterable<string, array{int, list<string>}> */
    public static function childrenOfOneOrder(): iterable
    {
        foreach ([4, 50, 1_000] as $children) {
            yield "{$children} children" => [$children, []];
            yield "{$children} children, looking inside objects" => [$children, ['iban']];
        }
    }

    /** @param list<string> $names */
    #[DataProvider('childrenOfOneOrder')]
    #[Test]
    #[Group('fail-closed')]
    public function arraysThatReferToTheirParentCannotExhaustTheMemory(int $children, array $names): void
    {
        $order = ['id' => 1, 'items' => []];

        for ($i = 0; $i < $children; ++$i) {
            $order['items'][] = ['sku' => $i, 'password' => 'hunter2', 'order' => &$order, 'seller' => (object) ['order' => &$order]];
        }

        $entry = new SanitizationProcessor($names)->process(Entries::at(context: ['order' => $order]));

        // Ten thousand items, and a marker for each later element of the arrays still open: at most every second of 32 levels lists the children.
        self::assertLessThan(10_000 + 16 * $children, count($entry->context, \COUNT_RECURSIVE));
        self::assertStringNotContainsString('hunter2', new JsonFormatter()->format($entry));
        self::assertStringContainsString('hunter2', serialize($order), 'the array of the caller is not changed');
    }

    #[Test]
    #[Group('fail-closed')]
    public function anArrayFoundBelowItselfIsNamed(): void
    {
        $order = ['id' => 1];
        $item = ['sku' => 'a', 'order' => &$order];
        $order['item'] = &$item;

        $context = new SanitizationProcessor()->process(Entries::at(context: ['order' => &$order, 'again' => &$item]))->context;

        self::assertSame(
            [
                'order' => ['id' => 1, 'item' => ['sku' => 'a', 'order' => '[circular array]']],
                'again' => ['sku' => 'a', 'order' => '[circular array]'],
            ],
            $context,
        );
    }

    #[Test]
    public function anArrayReferredToTwiceWithoutACycleIsKept(): void
    {
        $address = ['city' => 'Recife'];
        $context = ['home' => &$address, 'work' => ['address' => &$address]];
        $entry = Entries::at(context: $context);

        self::assertSame($entry, new SanitizationProcessor(['iban'])->process($entry));
    }

    #[Test]
    public function findingAnObjectWithNothingToRedactAgainCostsNoItems(): void
    {
        $shop = (object) ['name' => 'web', 'days' => range(1, 100)];
        $orders = array_fill(0, 6_000, $shop);

        $entry = new SanitizationProcessor(['iban'])->process(Entries::at(context: ['orders' => $orders, 'last' => ['iban' => 'DE89', 'id' => 7]]));

        self::assertSame(['orders' => $orders, 'last' => ['iban' => '***', 'id' => 7]], $entry->context);
    }

    #[Test]
    public function anObjectFoundAgainCountsWithItsRedactedData(): void
    {
        $account = (object) ['iban' => 'DE89'];
        $data = ['__class' => 'stdClass', 'iban' => '***'];

        foreach ([9_995 => $data, 9_996 => '***'] as $length => $again) {
            $list = range(1, $length);
            $entry = new SanitizationProcessor(['iban'])->process(Entries::at(context: ['first' => $account, 'list' => $list, 'again' => $account]));

            self::assertSame(['first' => $data, 'list' => $list, 'again' => $again], $entry->context);
        }
    }

    #[Test]
    #[Group('fail-closed')]
    public function pastTenThousandItemsNestedValuesAreReplacedUnread(): void
    {
        $list = range(1, 9_997);
        $fields = ['list' => $list, 'last' => ['pin' => 1], 'cut' => ['a' => 1], 'object' => (object) ['a' => 1], 'plain' => 3, 'password' => 'p'];

        $entry = new SanitizationProcessor(['iban'])->process(Entries::at(context: $fields, extra: ['host' => ['name' => 'web', 'token' => 't']]));

        self::assertSame(
            ['list' => $list, 'last' => ['pin' => '***'], 'cut' => '***', 'object' => '***', 'plain' => 3, 'password' => '***'],
            $entry->context,
        );
        self::assertSame(['host' => ['name' => 'web', 'token' => '***']], $entry->extra, 'the extra fields have their own items');
    }

    /** A client chooses how long the lists of a body are, and a copy of all of them could take the memory of the process. */
    #[Test]
    #[Group('fail-closed')]
    public function anArrayPastTenThousandItemsIsCutAndTheFieldsAfterItStay(): void
    {
        $entry = new SanitizationProcessor()->process(Entries::at(context: ['list' => range(1, 12_000), 'id' => 7, 'password' => 'p']));

        self::assertSame(['list' => range(1, 10_003), 'id' => 7, 'password' => '***'], $entry->context);
    }

    /** A sampler and a formatter find the exception of an entry whatever a client sent beside it, and no secret in it. */
    #[Test]
    #[Group('fail-closed')]
    public function theExceptionOfAnEntryHasItemsOfItsOwn(): void
    {
        $structure = ['class' => 'x', 'message' => 'y', 'trace' => ['#0 f'], 'token' => 't', 'previous' => ['iban' => 'DE89', 'trace' => []]];
        $redacted = ['class' => 'x', 'message' => 'y', 'trace' => ['#0 f'], 'token' => '***', 'previous' => ['iban' => '***', 'trace' => []]];
        $form = array_combine(array_map(static fn(int $i): string => "k{$i}", range(1, 10_004)), range(1, 10_004));
        $first = array_slice(array: $form, offset: 0, length: 10_003);
        $processor = new SanitizationProcessor(['iban']);

        foreach ([9_997, 9_998, 9_999] as $length) {
            $list = range(1, $length);
            self::assertSame(['list' => $list, 'exception' => $redacted], $processor->process(Entries::at(context: ['list' => $list, 'exception' => $structure]))->context, "{$length} items");
        }

        self::assertSame($first + ['exception' => $redacted], $processor->process(Entries::at(context: $form + ['exception' => $structure]))->context);

        $exception = new \RuntimeException('Card declined');
        self::assertSame($first + ['exception' => $exception], $processor->process(Entries::at(context: $form + ['exception' => $exception]))->context);
        self::assertSame($first, $processor->process(Entries::at(context: $form))->context);
    }

    /** The fields that were not read may hold a name of the application, so the object cannot go on as it is. */
    #[Test]
    #[Group('fail-closed')]
    public function anObjectPastTenThousandFieldsIsReplacedByTheFirstOnes(): void
    {
        $fields = array_combine(array_map(static fn(int $i): string => "k{$i}", range(1, 10_000)), range(1, 10_000));
        $kept = (object) $fields;
        $first = $fields + ['name' => 'Ana', 'age' => 7, 'city' => 'Recife'];
        $cut = (object) ($first + ['iban' => 'DE89']);

        $entry = new SanitizationProcessor(['iban'])->process(Entries::at(context: ['kept' => $kept], extra: ['cut' => $cut]));

        self::assertSame(['kept' => $kept], $entry->context, 'ten thousand fields are read');
        self::assertSame(['cut' => ['__class' => 'stdClass'] + $first], $entry->extra);
    }

    /** @return iterable<string, array{int}> */
    public static function lengthsAroundTheLimit(): iterable
    {
        foreach ([9_998, 10_000, 10_002] as $length) {
            yield "{$length} items" => [$length];
        }
    }

    #[DataProvider('lengthsAroundTheLimit')]
    #[Test]
    public function theRecordIsTheOneThatTheFormatterWritesOfTheWholeContext(int $length): void
    {
        $fields = array_combine(array_map(static fn(int $i): string => "k{$i}", range(1, $length)), range(1, $length));

        // The class is no item, and the exception is written also where the limit falls on it.
        $form = ['__class' => 'stdClass'] + $fields + ['exception' => new \RuntimeException('Card declined'), 'id' => 7, 'ip' => '203.0.113.9'];

        foreach ([['list' => range(1, $length), 'id' => 7], ['object' => (object) $fields, 'id' => 7], $fields, $form] as $context) {
            $entry = Entries::at(context: $context);

            self::assertSame(new JsonFormatter()->format($entry), new JsonFormatter()->format(new SanitizationProcessor(['iban'])->process($entry)));
        }
    }

    /** Each level holds the one below twice, so the data written for the last one is found again on 2^25 paths. */
    #[Test]
    #[Group('fail-closed')]
    public function dataWrittenAgainCountsAgain(): void
    {
        $node = (object) ['iban' => 'DE89'];

        for ($i = 0; $i < 25; ++$i) {
            $node = (object) ['left' => $node, 'right' => $node];
        }

        $context = new SanitizationProcessor(['iban'])->process(Entries::at(context: ['graph' => $node]))->context;

        // "__class" is not an item, and each object has one.
        self::assertLessThan(20_100, count($context, \COUNT_RECURSIVE));
        self::assertStringNotContainsString('DE89', serialize($context));
    }

    /** `foreach ($user as &$field)` leaves such elements behind: a write into the copy would reach the variable of the caller. */
    #[Test]
    #[Group('fail-closed')]
    public function redactionNeverWritesThroughTheReferencesOfTheCaller(): void
    {
        $caller = self::variables();
        $account = new \stdClass();
        $account->bank = ['iban' => &$caller['iban'], 'name' => 'KB'];

        $entry = new SanitizationProcessor(['iban'])->process(Entries::at(
            context: ['password' => &$caller['password'], 'form' => &$caller['form'], 'request' => ['headers' => ['cookie' => &$caller['password']]], 'account' => $account],
            extra: ['secret' => &$caller['password']],
        ));

        self::assertSame(
            [
                'password' => '***',
                'form' => ['token' => '***', 'name' => 'ana'],
                'request' => ['headers' => ['cookie' => '***']],
                'account' => ['__class' => 'stdClass', 'bank' => ['iban' => '***', 'name' => 'KB']],
            ],
            $entry->context,
        );
        self::assertSame(['secret' => '***'], $entry->extra);
        self::assertSame(self::variables(), $caller);
    }

    /** @return array<string, mixed> */
    private static function variables(): array
    {
        return ['password' => 'hunter2', 'form' => ['token' => 't', 'name' => 'ana'], 'iban' => 'DE89'];
    }
}
