<?php

declare(strict_types=1);

namespace Arab\Tests\Plan;

use Arab\Plan\Markdown;
use PHPUnit\Framework\TestCase;

final class MarkdownTest extends TestCase
{
    public function testHeadingsParagraphsAndInline(): void
    {
        self::assertSame(
            "<h1>План</h1>\n<p>Первая строка вторая <strong>жирно</strong> и <code>**код**</code></p>",
            Markdown::render("# План\n\nПервая строка\nвторая **жирно** и `**код**`\n"),
        );
    }

    public function testHtmlIsEscapedEverywhere(): void
    {
        $html = Markdown::render("<script>x</script>\n\n- <b>\n\n| <i> |\n|---|\n| `<a>` |\n\n```\n<s>\n```");

        self::assertStringNotContainsString('<script>', $html);
        self::assertStringNotContainsString('<b>', $html);
        self::assertStringNotContainsString('<i>', $html);
        self::assertStringNotContainsString('<a>', $html);
        self::assertStringNotContainsString('<s>', $html);
        self::assertStringContainsString('&lt;script&gt;', $html);
    }

    public function testListsWithContinuationLines(): void
    {
        self::assertSame(
            '<ul><li>раз продолжение</li><li>два</li></ul>' . "\n" . '<ol><li>один</li><li>два</li></ol>',
            Markdown::render("- раз\n  продолжение\n- два\n\n1. один\n2. два"),
        );
    }

    public function testTableWithHeader(): void
    {
        self::assertSame(
            '<div class="table-wrap"><table><thead><tr><th>A</th><th>B</th></tr></thead><tbody><tr><td>1</td><td><strong>2</strong></td></tr></tbody></table></div>',
            Markdown::render("| A | B |\n|---|---|\n| 1 | **2** |"),
        );
    }

    public function testCodeBlockKeepsLines(): void
    {
        self::assertSame("<pre><code>a = 1\nb = 2</code></pre>", Markdown::render("```\na = 1\nb = 2\n```"));
    }

    public function testEveryPlanFileRenders(): void
    {
        foreach (glob(dirname(__DIR__, 2) . '/plan/*.md') ?: [] as $file) {
            $html = Markdown::render((string) file_get_contents($file));
            self::assertStringStartsWith('<h1>', $html, basename($file));
        }
    }
}
