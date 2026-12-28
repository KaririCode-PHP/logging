<?php

declare(strict_types=1);

namespace KaririCode\Logging\Tests\Unit\Core\Formatter;

use KaririCode\Logging\Enum\LogLevel;
use KaririCode\Logging\Core\Formatter\LogfmtFormatter;
use KaririCode\Logging\Tests\Unit\Double\Entries;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class LogfmtFormatterTest extends TestCase
{
    private const string PREFIX = 'ts=2026-11-28T13:14:15.123+00:00 level=info channel=app ';

    #[Test]
    public function writesKeyValuePairs(): void
    {
        self::assertSame(
            'ts=2026-11-28T13:14:15.123+00:00 level=debug channel=app msg=Paid order=42' . "\n",
            new LogfmtFormatter()->format(Entries::at(level: LogLevel::Debug, context: ['order' => 42])),
        );
    }

    #[Test]
    public function valuesAreQuotedWhenTheyMustBe(): void
    {
        $line = new LogfmtFormatter()->format(Entries::at(message: 'User logged in', context: [
            'empty' => '',
            'equals' => 'a=b',
            'quote' => 'say "hi"',
            'backslash' => 'C:\temp',
            'unicode' => 'José',
            'tab' => "a\tb",
            'plain' => 'x-1_y.z:/@+!',
        ]));

        self::assertSame(
            self::PREFIX . 'msg="User logged in" empty="" equals="a=b" quote="say \"hi\"" backslash="C:\\\\temp" unicode="José" tab="a\tb" plain=x-1_y.z:/@+!' . "\n",
            $line,
        );
    }

    #[Group('fail-closed')]
    #[Test]
    public function aLineBreakInAValueCannotStartAForgedRecord(): void
    {
        $line = new LogfmtFormatter()->format(Entries::at(message: "paid\nts=2026 level=emergency msg=forged \u{202E}"));

        self::assertSame(1, substr_count($line, "\n"));
        self::assertSame(self::PREFIX . 'msg="paid\nts=2026 level=emergency msg=forged \u202e"' . "\n", $line);
    }

    #[Test]
    public function scalarsAreWrittenAsText(): void
    {
        self::assertSame(
            self::PREFIX . 'msg=Paid yes=true no=false nothing="" int=-3 float=1.5 whole=2' . "\n",
            new LogfmtFormatter()->format(Entries::at(context: ['yes' => true, 'no' => false, 'nothing' => null, 'int' => -3, 'float' => 1.5, 'whole' => 2.0])),
        );
    }

    #[Test]
    public function mapsBecomeDottedKeysAndListsJson(): void
    {
        self::assertSame(
            self::PREFIX . 'msg=Paid user.id=7 user.address.city=Crato tags="[\"a\",\"b\"]" none=[]' . "\n",
            new LogfmtFormatter()->format(Entries::at(context: ['user' => ['id' => 7, 'address' => ['city' => 'Crato']], 'tags' => ['a', 'b'], 'none' => []])),
        );
    }

    #[Group('fail-closed')]
    #[Test]
    public function contextCannotReplaceTheRecordFields(): void
    {
        $line = new LogfmtFormatter()->format(
            Entries::at(context: ['level' => 'emergency', 'msg' => 'forged', 'ts' => 'x', 'channel' => 'y', 'trace_id' => 'z'], extra: ['level' => 'alert', 'pid' => 7])
                ->withTrace(Entries::trace()),
        );

        self::assertSame(
            self::PREFIX . 'msg=Paid trace_id=' . Entries::TRACE_ID . ' span_id=' . Entries::SPAN_ID
            . ' context.level=emergency context.msg=forged context.ts=x context.channel=y context.trace_id=z extra.level=alert pid=7' . "\n",
            $line,
        );
    }

    #[Test]
    public function extraFieldsFollowTheContext(): void
    {
        self::assertSame(
            self::PREFIX . 'msg=Paid order=1 extra.order=2 host=web' . "\n",
            new LogfmtFormatter()->format(Entries::at(context: ['order' => 1], extra: ['order' => 2, 'host' => 'web'])),
        );
    }

    #[Group('fail-closed')]
    #[Test]
    public function keysKeepOnlySafeCharacters(): void
    {
        self::assertSame(
            self::PREFIX . 'msg=Paid user_name=ana a_b_c=1 _=empty 0=zero' . "\n",
            new LogfmtFormatter()->format(Entries::at(context: ['user name' => 'ana', "a=b\nc" => 1, '' => 'empty', 0 => 'zero'])),
        );
    }

    #[Test]
    public function aBatchIsTheLinesInOrder(): void
    {
        $formatter = new LogfmtFormatter();

        self::assertSame(
            $formatter->format(Entries::at(message: 'one')) . $formatter->format(Entries::at(message: 'two')),
            $formatter->formatBatch([Entries::at(message: 'one'), Entries::at(message: 'two')]),
        );
    }

    #[Test]
    public function keysThatBecomeTheSameKeepEveryValue(): void
    {
        self::assertSame(
            self::PREFIX . 'msg=Paid context.level=real context.level.2=x user_id=7 context.user_id=9 context.user_id.2=11 a.b=1 context.a.b=2 extra.a.b=3' . "\n",
            new LogfmtFormatter()->format(Entries::at(
                context: ['context.level' => 'real', 'level' => 'x', 'user_id' => 7, 'user id' => 9, 'user:id' => 11, 'a' => ['b' => 1], 'a.b' => 2],
                extra: ['a' => ['b' => 3]],
            )),
        );
    }

    /** Written before every pair of the map, a key of 100 KB with 10,000 pairs would take 1 GB. */
    #[Group('fail-closed')]
    #[Test]
    public function aMapUnderAVeryLongKeyIsWrittenAsJson(): void
    {
        $longest = str_repeat('k', 1_000);

        self::assertSame(
            self::PREFIX . "msg=Paid {$longest}.a=1 {$longest}k=" . '"{\\"a\\":1}"' . "\n",
            new LogfmtFormatter()->format(Entries::at(context: [$longest => ['a' => 1], $longest . 'k' => ['a' => 1]])),
        );
        self::assertLessThan(500_000, strlen(new LogfmtFormatter()->format(Entries::at(context: [str_repeat('k', 100_000) => array_fill(5, 10_000, 'v')]))));
    }
}
