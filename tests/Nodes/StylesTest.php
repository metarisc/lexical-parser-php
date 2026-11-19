<?php

namespace Metarisc\LexicalParser\Tests\Nodes;

use PHPUnit\Framework\TestCase;
use Metarisc\LexicalParser\Nodes\Styles\Color;
use Metarisc\LexicalParser\Nodes\Styles\Style;
use PHPUnit\Framework\Attributes\DataProvider;
use Metarisc\LexicalParser\Nodes\Styles\Alignment;
use Metarisc\LexicalParser\Nodes\Element\ImageNode;
use Metarisc\LexicalParser\Nodes\Styles\TextFormat;
use Metarisc\LexicalParser\Nodes\Element\List\ListItemNode;

final class StylesTest extends TestCase
{
    /**
     * @return iterable<array{string, ?string}>
     */
    public static function colors() : iterable
    {
        yield ['#FF0000', '#ff0000'];
        yield ['#f00', '#ff0000'];
        yield ['#ff000080', '#ff0000'];
        yield ['#ff000000', 'transparent'];
        yield ['rgb(255, 0, 0)', '#ff0000'];
        yield ['rgba(0,128,255,0.5)', '#0080ff'];
        yield ['rgba(0, 0, 0, 0)', 'transparent'];
        yield ['rgb(0 128 255 / 50%)', '#0080ff'];
        yield ['rgb(100%, 0%, 0%)', '#ff0000'];
        yield ['Red', '#ff0000'];
        yield ['transparent', 'transparent'];
        yield ['', null];
        yield ['inherit', null];
        yield ['#zzzzzz', null];
        yield ['rgb(1, 2)', null];
        yield ['"><script>', null];
    }

    #[DataProvider('colors')]
    public function testColorNormalization(string $input, ?string $expected) : void
    {
        self::assertSame($expected, Color::normalize($input));
    }

    public function testTextFormatFlags() : void
    {
        self::assertSame([TextFormat::BOLD, TextFormat::UNDERLINE], TextFormat::parseTextFormatFlags(9));
        self::assertSame([TextFormat::CODE, TextFormat::SUBSCRIPT, TextFormat::SUPERSCRIPT, TextFormat::HIGHLIGHT], TextFormat::parseTextFormatFlags(16 + 32 + 64 + 128));
        self::assertSame([], TextFormat::parseTextFormatFlags(0));
    }

    public function testAlignmentAcceptsLegacyIntegers() : void
    {
        self::assertSame(Alignment::CENTER, Alignment::fromString(2));
        self::assertSame(Alignment::JUSTIFY, Alignment::fromString('justify'));
        self::assertSame(Alignment::END, Alignment::fromString('end'));
        self::assertNull(Alignment::fromString(''));
    }

    public function testStyleParsesCss() : void
    {
        $style = new Style(['format' => 3, 'style' => 'color: rgb(255, 0, 0); background-color: #FF0; font-size: 20px; font-family: "Times New Roman", serif'], 'text');

        self::assertSame([TextFormat::BOLD, TextFormat::ITALIC], $style->textFormats);
        self::assertSame('#ff0000', $style->color);
        self::assertSame('#ffff00', $style->backgroundColor);
        self::assertSame('15pt', $style->fontSize);
        self::assertSame('Times New Roman', $style->fontFamily);
    }

    public function testStyleIgnoresInvalidColors() : void
    {
        $style = new Style(['style' => 'color: url(javascript:alert(1))', 'backgroundColor' => 'nope'], 'text');

        self::assertSame('', $style->color);
        self::assertSame('', $style->backgroundColor);
    }

    public function testStyleBlockProperties() : void
    {
        $style = new Style(['format' => 'center', 'indent' => 2, 'direction' => 'rtl'], 'paragraph');

        self::assertSame(Alignment::CENTER, $style->alignment);
        self::assertSame(2, $style->indent);
        self::assertSame('rtl', $style->direction);
    }

    public function testImageNodeAcceptsInheritAndStringSizes() : void
    {
        $image = new ImageNode(['src' => 'x', 'width' => 'inherit', 'height' => '120px', 'maxWidth' => 500]);

        self::assertNull($image->getWidth());
        self::assertSame(120, $image->getHeight());
        self::assertSame(500, $image->getMaxWidth());
    }

    public function testListItemCheckedIsBoolean() : void
    {
        self::assertTrue((new ListItemNode(['checked' => true]))->isChecked());
        self::assertFalse((new ListItemNode(['checked' => false]))->isChecked());
        self::assertNull((new ListItemNode([]))->isChecked());
    }
}
