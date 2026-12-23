<?php

namespace EasyAudit\Tests\Core\Scan\Util;

use EasyAudit\Core\Scan\Util\Content;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ContentTest extends TestCase
{
    public function testGetLineNumberFindsOnFirstLine(): void
    {
        $content = "first line\nsecond line\nthird line";
        $this->assertEquals(1, Content::getLineNumber($content, 'first'));
    }

    public function testGetLineNumberFindsOnMiddleLine(): void
    {
        $content = "first line\nsecond line\nthird line";
        $this->assertEquals(2, Content::getLineNumber($content, 'second'));
    }

    public function testGetLineNumberFindsOnLastLine(): void
    {
        $content = "first line\nsecond line\nthird line";
        $this->assertEquals(3, Content::getLineNumber($content, 'third'));
    }

    public function testGetLineNumberReturnsZeroWhenNotFound(): void
    {
        $content = "first line\nsecond line\nthird line";
        $this->assertEquals(0, Content::getLineNumber($content, 'missing'));
    }

    public function testGetLineNumberWithEmptyContent(): void
    {
        $this->assertEquals(0, Content::getLineNumber('', 'anything'));
    }

    public function testGetLineNumberWithAfterLineSkipsEarlierMatches(): void
    {
        $content = "use MyClass;\nother line\n__construct(MyClass \$myClass)\n{\n\$this->myClass = \$myClass;";
        // Without afterLine, finds 'MyClass' on line 1 (use statement)
        $this->assertEquals(1, Content::getLineNumber($content, 'MyClass'));
        // With afterLine=2, skips line 1 and 2, finds 'MyClass' on line 3 (constructor)
        $this->assertEquals(3, Content::getLineNumber($content, 'MyClass', 2));
    }

    public function testGetLineNumberWithAfterLineReturnsZeroWhenNoLaterMatch(): void
    {
        $content = "first line\nsecond line\nthird line";
        $this->assertEquals(0, Content::getLineNumber($content, 'first', 1));
    }

    public function testGetLineNumberWithAfterLineZeroBehavesLikeDefault(): void
    {
        $content = "first line\nsecond line";
        $this->assertEquals(1, Content::getLineNumber($content, 'first', 0));
    }

    public function testExtractContentSingleLine(): void
    {
        $content = "line 1\nline 2\nline 3\nline 4\nline 5";
        $result = Content::extractContent($content, 3, 3);
        $this->assertEquals('line 3', $result);
    }

    public function testExtractContentRange(): void
    {
        $content = "line 1\nline 2\nline 3\nline 4\nline 5";
        $result = Content::extractContent($content, 2, 4);
        $this->assertEquals("line 2\nline 3\nline 4", $result);
    }

    public function testExtractContentFromBeginning(): void
    {
        $content = "line 1\nline 2\nline 3";
        $result = Content::extractContent($content, 1, 2);
        $this->assertEquals("line 1\nline 2", $result);
    }

    public function testExtractContentToEnd(): void
    {
        $content = "line 1\nline 2\nline 3";
        $result = Content::extractContent($content, 2, 3);
        $this->assertEquals("line 2\nline 3", $result);
    }

    public function testRemoveCommentsKeepsLineCount(): void
    {
        $content = "<?php\n/**\n * Docblock\n */\n\$a = 1; // trailing\n/* inline */ \$b = 2;\n# hash\n\$c = 3;\n";

        $cleaned = Content::removeComments($content);

        $this->assertSame(substr_count($content, "\n"), substr_count($cleaned, "\n"));
        $this->assertStringNotContainsString('Docblock', $cleaned);
        $this->assertStringNotContainsString('trailing', $cleaned);
        $this->assertSame(8, Content::getLineNumber($cleaned, '$c = 3'));
    }

    public function testGetLineNumberPrefersTheWholeName(): void
    {
        $content = "private \$modeEnabler;\nuse Foo\\BarInterface;\nuse Foo\\Bar;\nfunction a(\$mode)";
        $this->assertSame(4, Content::getLineNumber($content, '$mode'));
        $this->assertSame(3, Content::getLineNumber($content, 'Foo\\Bar'));
        $this->assertSame(2, Content::getLineNumber($content, 'Foo\\Ba'), 'Falls back on a partial match');
    }

    public function testGetLineNumberFindsSearchStringSpanningLines(): void
    {
        $content = "first\n\$x = \$y ?: Om::getInstance()\n    ->get(X::class);\nlast";
        $this->assertEquals(2, Content::getLineNumber($content, "Om::getInstance()\n    ->get(X::class)"));
        $this->assertEquals(4, Content::getLineNumber($content, 'last', 3));
        $this->assertEquals(0, Content::getLineNumber($content, 'first', 1));
    }

    /**
     * The comment markers inside a string, a heredoc or the HTML of a template are not comments.
     */
    #[DataProvider('commentMarkersInCode')]
    public function testRemoveCommentsKeepsMarkersThatAreNotComments(string $content, string $expected): void
    {
        $this->assertSame($expected, Content::removeComments($content));
    }

    public static function commentMarkersInCode(): array
    {
        return [
            'url in a string' => ["<?php\n\$a = 'https://x.y'; \$b = 1; // gone\n", "<?php\n\$a = 'https://x.y'; \$b = 1; \n"],
            'hash in a string' => ["<?php\n\$a = '#fff'; \$b = 1; # gone\n", "<?php\n\$a = '#fff'; \$b = 1; \n"],
            'block markers in strings' => ["<?php\n\$a = 'app/*'; \$b = 'x*/y'; /* gone */\n", "<?php\n\$a = 'app/*'; \$b = 'x*/y'; \n"],
            'heredoc' => ["<?php\n\$q = <<<SQL\nSELECT '#1' // kept\nSQL;\n", "<?php\n\$q = <<<SQL\nSELECT '#1' // kept\nSQL;\n"],
            'attribute' => ["<?php\n#[Foo('a')]\nclass A {}\n", "<?php\n#[Foo('a')]\nclass A {}\n"],
            'template' => ["<a href=\"#top\">//</a>\n<?php /* gone */ echo 1; ?>\n", "<a href=\"#top\">//</a>\n<?php  echo 1; ?>\n"],
            'fragment without opening tag' => ["\$url = 'https://x.y', // gone\n\$b", "\$url = 'https://x.y', \n\$b"],
            'unterminated comment' => ["<?php\n\$a = 1; /* gone\ngone", "<?php\n\$a = 1; \n"],
            'empty' => ['', ''],
        ];
    }
}
