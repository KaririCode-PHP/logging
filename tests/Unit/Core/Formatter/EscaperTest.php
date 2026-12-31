<?php

declare(strict_types=1);

namespace KaririCode\Logging\Tests\Unit\Core\Formatter;

use KaririCode\Logging\Core\Formatter\Escaper;
use KaririCode\Logging\Core\Formatter\StackFrame;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class EscaperTest extends TestCase
{
    #[Test]
    public function printableTextIsKept(): void
    {
        self::assertSame('José paid 10 € — 日本 "ok" \\ {x}', Escaper::text('José paid 10 € — 日本 "ok" \\ {x}'));
        self::assertSame('', Escaper::text(''));
    }

    /** @return iterable<string, array{string, string}> */
    public static function unsafeCharacters(): iterable
    {
        yield 'line feed' => ["a\nb", 'a\nb'];
        yield 'carriage return' => ["a\rb", 'a\rb'];
        yield 'tab' => ["a\tb", 'a\tb'];
        yield 'NUL' => ["a\x00b", 'a\u0000b'];
        yield 'escape (ANSI colours)' => ["\x1b[31mred", '\u001b[31mred'];
        yield 'DEL' => ["a\x7fb", 'a\u007fb'];
        yield 'C1 next line' => ["a\u{85}b", 'a\u0085b'];
        yield 'line separator' => ["a\u{2028}b", 'a\u2028b'];
        yield 'paragraph separator' => ["a\u{2029}b", 'a\u2029b'];
        yield 'right-to-left override' => ["a\u{202E}b", 'a\u202eb'];
        yield 'left-to-right isolate' => ["a\u{2066}b", 'a\u2066b'];
        yield 'pop directional isolate' => ["a\u{2069}b", 'a\u2069b'];
        yield 'left-to-right mark' => ["a\u{200E}b", 'a\u200eb'];
        yield 'right-to-left mark' => ["a\u{200F}b", 'a\u200fb'];
        yield 'Arabic letter mark' => ["a\u{061C}b", 'a\u061cb'];
    }

    #[DataProvider('unsafeCharacters')]
    #[Group('fail-closed')]
    #[Test]
    public function unsafeCharactersAreWrittenAsEscapes(string $text, string $escaped): void
    {
        self::assertSame($escaped, Escaper::text($text));
    }

    #[Test]
    public function charactersNextToTheUnsafeRangesAreKept(): void
    {
        self::assertSame("a\u{A0}b\u{2027}c\u{202F}d\u{2065}e\u{206A}f\u{200D}g ~", Escaper::text("a\u{A0}b\u{2027}c\u{202F}d\u{2065}e\u{206A}f\u{200D}g ~"));
    }

    #[Test]
    public function invalidUtf8BecomesTheReplacementCharacter(): void
    {
        self::assertSame("a\u{FFFD}b", Escaper::text("a\xC3b"));
        self::assertSame("a\u{FFFD}\\nb", Escaper::text("a\xFF\nb"));
    }

    /** The body of a request can be long, and each copy of its text takes as much memory again. */
    #[Test]
    #[Group('fail-closed')]
    public function aLongTextIsNotCopiedToCheckIt(): void
    {
        $text = str_repeat('José & ', 500_000);
        memory_reset_peak_usage();
        $before = memory_get_usage();

        self::assertSame($text, Escaper::text($text));
        self::assertLessThan(intdiv(strlen($text), 2), memory_get_peak_usage() - $before);
    }

    #[Test]
    public function entitiesInTheTextSurvive(): void
    {
        self::assertSame('&amp; &lt;b&gt; "q" \'s\'', Escaper::text('&amp; &lt;b&gt; "q" \'s\''));
    }

    #[Test]
    public function stackFramesNameTheirPlaceAndCall(): void
    {
        self::assertSame('/app/Pay.php:42 App\Pay->charge', StackFrame::describe(['file' => '/app/Pay.php', 'line' => 42, 'class' => 'App\Pay', 'type' => '->', 'function' => 'charge']));
        self::assertSame('/app/run.php:7 main', StackFrame::describe(['file' => '/app/run.php', 'line' => 7, 'function' => 'main']));
        self::assertSame('[internal] App\Pay::create', StackFrame::describe(['class' => 'App\Pay', 'type' => '::', 'function' => 'create']));
        self::assertSame('/app/x.php:? f', StackFrame::describe(['file' => '/app/x.php', 'line' => '7', 'function' => 'f', 'args' => ['secret']]));
        self::assertSame('[internal] ', StackFrame::describe(['file' => 7, 'function' => ['not', 'a', 'name']]));
    }
}
