<?php

namespace Metarisc\LexicalParser\Tests\Renderer;

use Metarisc\LexicalParser\Tests\OdtTestCase;

final class OdtRendererTest extends OdtTestCase
{
    private const PNG_40x20 = 'iVBORw0KGgoAAAANSUhEUgAAACgAAAAUCAIAAABwJOjsAAAAJElEQVR4nGOQqzgxIIhh1OJRi0ctHrV41OJRi0ctHrV45FgMANKERf3299BBAAAAAElFTkSuQmCC';

    public function testEmptyDocumentHasOneParagraph() : void
    {
        $x = $this->render([]);

        self::assertSame(1, self::countNodes($x, '/fragment/office:body/office:text/text:p'));
        self::assertSame(1, self::countNodes($x, '/fragment/office:automatic-styles'));
    }

    public function testParagraphTextIsEscaped() : void
    {
        $x = $this->render([self::paragraph([self::text('a < b & "c"')])]);

        self::assertSame('a < b & "c"', self::value($x, '//text:p'));
    }

    public function testControlCharactersAreRemoved() : void
    {
        $x = $this->render([self::paragraph([self::text("a\x01b\x0Bc")])]);

        self::assertSame('abc', self::value($x, '//text:p'));
    }

    public function testTextFormatsCreateDeduplicatedStyles() : void
    {
        $x = $this->render([
            self::paragraph([self::text('un', 1), self::text(' et '), self::text('deux', 1)]),
        ]);

        $spans = $x->query('//text:span');
        self::assertNotFalse($spans);
        self::assertSame(2, $spans->length);

        $style = self::value($x, '//text:span[1]/@text:style-name');
        self::assertSame($style, self::value($x, '//text:span[2]/@text:style-name'));
        self::assertSame('bold', self::styleProperty($x, $style, 'fo:font-weight'));
        self::assertSame(1, self::countNodes($x, '//style:style[@style:family="text"]'));
    }

    public function testCodeSubscriptSuperscriptHighlight() : void
    {
        $x = $this->render([self::paragraph([
            self::text('code', 16),
            self::text('sub', 32),
            self::text('sup', 64),
            self::text('mark', 128),
        ])]);

        $style = static fn (string $text) : string => self::value($x, '//text:span[.="'.$text.'"]/@text:style-name');

        self::assertSame("'Courier New'", self::styleProperty($x, $style('code'), 'fo:font-family'));
        self::assertSame('sub 58%', self::styleProperty($x, $style('sub'), 'style:text-position'));
        self::assertSame('super 58%', self::styleProperty($x, $style('sup'), 'style:text-position'));
        self::assertSame('#ffff00', self::styleProperty($x, $style('mark'), 'fo:background-color'));
    }

    public function testInlineCssStyles() : void
    {
        $x = $this->render([self::paragraph([self::text('rouge', 0, 'color: rgb(255, 0, 0); font-size: 16px')])]);

        $style = self::value($x, '//text:span/@text:style-name');
        self::assertSame('#ff0000', self::styleProperty($x, $style, 'fo:color'));
        self::assertSame('12pt', self::styleProperty($x, $style, 'fo:font-size'));
    }

    public function testWhitespaceIsPreserved() : void
    {
        $x = $this->render([self::paragraph([self::text(" début  milieu\tfin\nligne")])]);

        // Espace initial => <text:s/> ; "  " => un espace littéral suivi d'un <text:s/>
        self::assertSame(2, self::countNodes($x, '//text:p/text:s[not(@text:c)]'));
        self::assertSame('text:s', $x->evaluate('name(//text:p/node()[1])'));
        self::assertSame(' ', $x->evaluate('substring(//text:p/text()[contains(., "début")], 6)'));
        self::assertSame(1, self::countNodes($x, '//text:p/text:tab'));
        self::assertSame(1, self::countNodes($x, '//text:p/text:line-break'));

        $x = $this->render([self::paragraph([self::text('a     b')])]);
        self::assertSame('4', self::value($x, '//text:s/@text:c'));
    }

    public function testLinks() : void
    {
        $link = static fn (string $url, array $extra = []) : array => ['type' => 'link', 'url' => $url, 'children' => [self::text('lien')]] + $extra;

        $x = $this->render([self::paragraph([
            $link('https://example.com', ['target' => '_blank', 'title' => 'Titre']),
            $link('javascript:alert(1)'),
            $link(" JaVa\tScRiPt:alert(1)"),
            $link('vnd.sun.star.script:Standard.Module1.Main?language=Basic&location=application'),
            $link('mailto:test@example.com'),
            $link('#ancre'),
        ])]);

        $hrefs = [];
        foreach ($x->query('//text:a') ?: [] as $a) {
            \assert($a instanceof \DOMElement);
            $hrefs[] = $a->getAttributeNS('http://www.w3.org/1999/xlink', 'href');
        }

        self::assertSame(['https://example.com', 'mailto:test@example.com', '#ancre'], $hrefs);
        self::assertSame('_blank', self::value($x, '//text:a[1]/@office:target-frame-name'));
        self::assertSame('Titre', self::value($x, '//text:a[1]/@office:title'));
        // Le texte des liens supprimés est conservé
        self::assertSame(str_repeat('lien', 6), self::value($x, '//text:p'));
    }

    public function testHeadingLevels() : void
    {
        $x = $this->render([
            ['type' => 'heading', 'tag' => 'h6', 'children' => [self::text('six')]],
            ['type' => 'heading', 'tag' => 'h2', 'format' => 'center', 'children' => [self::text('deux')]],
        ]);

        self::assertSame('6', self::value($x, '//text:h[1]/@text:outline-level'));
        self::assertSame('2', self::value($x, '//text:h[2]/@text:outline-level'));

        $style = self::value($x, '//text:h[2]/@text:style-name');
        self::assertSame('center', self::styleProperty($x, $style, 'fo:text-align'));
        self::assertSame('16pt', self::value($x, '//style:style[@style:name="'.$style.'"]/style:text-properties/@fo:font-size'));
    }

    public function testParagraphAlignmentIndentAndDirection() : void
    {
        $x = $this->render([self::paragraph([self::text('x')], ['format' => 'justify', 'indent' => 2, 'direction' => 'rtl'])]);

        $style = self::value($x, '//text:p/@text:style-name');
        self::assertSame('justify', self::styleProperty($x, $style, 'fo:text-align'));
        self::assertSame('2.54cm', self::styleProperty($x, $style, 'fo:margin-left'));
        self::assertSame('rl-tb', self::styleProperty($x, $style, 'style:writing-mode'));
    }

    public function testListItemKeepsFormattingInSingleParagraph() : void
    {
        $x = $this->render([[
            'type' => 'list',
            'listType' => 'bullet',
            'children' => [[
                'type' => 'listitem',
                'children' => [
                    self::text('Bonjour '),
                    self::text('monde', 1),
                    ['type' => 'link', 'url' => 'https://example.com', 'children' => [self::text('!')]],
                ],
            ]],
        ]]);

        self::assertSame(1, self::countNodes($x, '//text:list-item/text:p'));
        self::assertSame(1, self::countNodes($x, '//text:list-item/text:p/text:span'));
        self::assertSame(1, self::countNodes($x, '//text:list-item/text:p/text:a'));
        self::assertSame('Bonjour monde!', self::value($x, '//text:list-item/text:p'));
    }

    public function testNestedAndNumberedLists() : void
    {
        $item = static fn (string $text) : array => ['type' => 'listitem', 'children' => [self::text($text)]];

        $x = $this->render([[
            'type' => 'list',
            'listType' => 'number',
            'start' => 3,
            'children' => [
                $item('trois'),
                ['type' => 'listitem', 'children' => [[
                    'type' => 'list',
                    'listType' => 'bullet',
                    'children' => [$item('puce')],
                ]]],
            ],
        ]]);

        self::assertSame('3', self::value($x, '/fragment/office:body/office:text/text:list/text:list-item[1]/@text:start-value'));
        self::assertSame(1, self::countNodes($x, '//text:list-item/text:list/text:list-item/text:p'));

        $outer = self::value($x, '/fragment/office:body/office:text/text:list/@text:style-name');
        $inner = self::value($x, '//text:list-item/text:list/@text:style-name');
        self::assertNotSame($outer, $inner);
        self::assertSame(10, self::countNodes($x, '//text:list-style[@style:name="'.$outer.'"]/text:list-level-style-number'));
        self::assertSame(10, self::countNodes($x, '//text:list-style[@style:name="'.$inner.'"]/text:list-level-style-bullet'));
    }

    public function testCheckList() : void
    {
        $x = $this->render([[
            'type' => 'list',
            'listType' => 'check',
            'children' => [
                ['type' => 'listitem', 'checked' => true, 'children' => [self::text('fait')]],
                ['type' => 'listitem', 'checked' => false, 'children' => [self::text('à faire')]],
            ],
        ]]);

        $override = self::value($x, '//text:list-item[1]/@text:style-override');
        self::assertNotSame('', $override);
        self::assertSame('☑', self::value($x, '//text:list-style[@style:name="'.$override.'"]/text:list-level-style-bullet[1]/@text:bullet-char'));
        self::assertSame('', self::value($x, '//text:list-item[2]/@text:style-override'));

        $list = self::value($x, '//text:list/@text:style-name');
        self::assertSame('☐', self::value($x, '//text:list-style[@style:name="'.$list.'"]/text:list-level-style-bullet[1]/@text:bullet-char'));
    }

    public function testTableWithMergedCells() : void
    {
        $cell = static fn (string $text, array $extra = []) : array => ['type' => 'tablecell', 'children' => [self::paragraph([self::text($text)])]] + $extra;

        // | A | B | C |
        // | A+B   | C |   (C fusionnée sur 2 lignes)
        // | x | y |   |
        $x = $this->render([[
            'type' => 'table',
            'children' => [
                ['type' => 'tablerow', 'children' => [$cell('A', ['headerState' => 1]), $cell('B', ['headerState' => 1]), $cell('C', ['headerState' => 1])]],
                ['type' => 'tablerow', 'children' => [$cell('AB', ['colSpan' => 2]), $cell('C2', ['rowSpan' => 2])]],
                ['type' => 'tablerow', 'children' => [$cell('x'), $cell('y', ['backgroundColor' => '#d0f0d0'])]],
            ],
        ]]);

        self::assertSame('3', self::value($x, '//table:table-column/@table:number-columns-repeated'));
        self::assertSame(1, self::countNodes($x, '//table:table-header-rows/table:table-row'));
        self::assertSame(3, self::countNodes($x, '//table:table-row'));

        // Chaque ligne couvre exactement 3 colonnes
        foreach ($x->query('//table:table-row') ?: [] as $row) {
            self::assertSame(3.0, $x->evaluate('count(*)', $row));
        }

        self::assertSame('2', self::value($x, '//table:table-cell[.="AB"]/@table:number-columns-spanned'));
        self::assertSame('2', self::value($x, '//table:table-cell[.="C2"]/@table:number-rows-spanned'));
        self::assertSame(2, self::countNodes($x, '//table:covered-table-cell'));
        self::assertSame('table:covered-table-cell', $x->evaluate('name(//table:table-cell[.="AB"]/following-sibling::*[1])'));

        $green = self::value($x, '//table:table-cell[.="y"]/@table:style-name');
        self::assertSame('#d0f0d0', self::styleProperty($x, $green, 'fo:background-color'));

        // Cellules d'en-tête : texte en gras
        $headerParagraph = self::value($x, '//table:table-cell[.="A"]/text:p/@text:style-name');
        self::assertSame('bold', self::value($x, '//style:style[@style:name="'.$headerParagraph.'"]/style:text-properties/@fo:font-weight'));

        // Tous les styles référencés sont définis
        foreach (['table:table/@table:style-name', 'table:table-column/@table:style-name', 'table:table-cell/@table:style-name'] as $attribute) {
            foreach ($x->query('//'.$attribute) ?: [] as $name) {
                self::assertSame(1, self::countNodes($x, '//style:style[@style:name="'.$name->nodeValue.'"]'), 'Style manquant : '.$name->nodeValue);
            }
        }
    }

    public function testTablesHaveUniqueNamesAndColumnWidths() : void
    {
        $table = [
            'type' => 'table',
            'colWidths' => [96, 192],
            'children' => [['type' => 'tablerow', 'children' => [
                ['type' => 'tablecell', 'children' => []],
                ['type' => 'tablecell', 'children' => []],
            ]]],
        ];

        $x = $this->render([$table, $table]);

        self::assertSame('Table1', self::value($x, '(//table:table)[1]/@table:name'));
        self::assertSame('Table2', self::value($x, '(//table:table)[2]/@table:name'));

        $first = self::value($x, '(//table:table-column)[1]/@table:style-name');
        self::assertSame('2.54cm', self::styleProperty($x, $first, 'style:column-width'));
        $second = self::value($x, '(//table:table-column)[2]/@table:style-name');
        self::assertSame('5.08cm', self::styleProperty($x, $second, 'style:column-width'));

        // Cellule vide => paragraphe vide obligatoire
        self::assertSame(4, self::countNodes($x, '//table:table-cell/text:p'));
    }

    public function testEmbeddedImage() : void
    {
        $x = $this->render([self::paragraph([[
            'type' => 'image',
            'src' => 'data:image/png;base64,'.self::PNG_40x20,
            'altText' => 'Rectangle',
            'width' => 'inherit',
            'height' => 'inherit',
        ]])]);

        $media = $this->renderer->getMedia();
        self::assertCount(1, $media);
        $path = array_key_first($media);
        self::assertMatchesRegularExpression('#^Pictures/[0-9a-f]{40}\.png$#', $path);
        self::assertSame('image/png', $media[$path]['mimeType']);

        self::assertSame($path, self::value($x, '//text:p/draw:frame/draw:image/@xlink:href'));
        self::assertSame('as-char', self::value($x, '//draw:frame/@text:anchor-type'));
        // 40x20 px à 96 dpi
        self::assertSame('1.058cm', self::value($x, '//draw:frame/@svg:width'));
        self::assertSame('0.529cm', self::value($x, '//draw:frame/@svg:height'));
        self::assertSame('Rectangle', self::value($x, '//draw:frame/svg:title'));
    }

    public function testImageIsScaledToPageWidth() : void
    {
        $x = $this->render([self::paragraph([[
            'type' => 'image',
            'src' => 'data:image/png;base64,'.self::PNG_40x20,
            'width' => 2000,
        ]])]);

        self::assertSame('17cm', self::value($x, '//draw:frame/@svg:width'));
        self::assertSame('8.5cm', self::value($x, '//draw:frame/@svg:height'));
    }

    public function testImageAtRootIsWrappedInParagraph() : void
    {
        $x = $this->render([['type' => 'image', 'src' => 'https://example.com/a.png', 'width' => 96, 'height' => 96]]);

        self::assertSame('https://example.com/a.png', self::value($x, '/fragment/office:body/office:text/text:p/draw:frame/draw:image/@xlink:href'));
        self::assertSame('2.54cm', self::value($x, '//draw:frame/@svg:width'));
        self::assertSame([], $this->renderer->getMedia());
    }

    public function testUnsupportedImageSourceKeepsAltText() : void
    {
        $x = $this->render([self::paragraph([['type' => 'image', 'src' => 'file:///etc/passwd', 'altText' => 'texte alternatif']])]);

        self::assertSame(0, self::countNodes($x, '//draw:frame'));
        self::assertSame('texte alternatif', self::value($x, '//text:p'));
    }

    public function testUnknownNodesAreRenderedTransparently() : void
    {
        $x = $this->render([
            ['type' => 'collapsible-container', 'children' => [
                self::paragraph([
                    self::text('avant '),
                    ['type' => 'mark', 'ids' => ['a'], 'children' => [self::text('marqué ', 2)]],
                    ['type' => 'hashtag', 'text' => '#tag'],
                ]),
            ]],
            ['type' => 'custom-inline', 'children' => [self::text('orphelin')]],
        ]);

        self::assertSame(0, self::countNodes($x, '//text:p//text:p'), 'Aucun paragraphe imbriqué');
        self::assertSame('avant marqué #tag', self::value($x, '(//text:p)[1]'));
        self::assertSame('orphelin', self::value($x, '(//text:p)[2]'));
    }

    public function testQuoteCodeHorizontalRuleAndPageBreak() : void
    {
        $x = $this->render([
            ['type' => 'quote', 'children' => [self::text('citation')]],
            ['type' => 'code', 'children' => [
                ['type' => 'code-highlight', 'text' => 'a = 1;'],
                ['type' => 'linebreak'],
                ['type' => 'code-highlight', 'text' => 'b = 2;'],
            ]],
            ['type' => 'horizontalrule'],
            ['type' => 'page-break'],
        ]);

        $quote = self::value($x, '(//text:p)[1]/@text:style-name');
        self::assertSame('0.11cm solid #ced0d4', self::styleProperty($x, $quote, 'fo:border-left'));

        $code = self::value($x, '(//text:p)[2]/@text:style-name');
        self::assertSame("'Courier New'", self::value($x, '//style:style[@style:name="'.$code.'"]/style:text-properties/@fo:font-family'));
        self::assertSame(1, self::countNodes($x, '(//text:p)[2]/text:line-break'));

        $hr = self::value($x, '(//text:p)[3]/@text:style-name');
        self::assertSame('0.5pt solid #b2b2b2', self::styleProperty($x, $hr, 'fo:border-bottom'));

        $pageBreak = self::value($x, '(//text:p)[4]/@text:style-name');
        self::assertSame('page', self::styleProperty($x, $pageBreak, 'fo:break-before'));
    }

    public function testRendererCanBeReused() : void
    {
        $this->render([self::paragraph([self::text('a', 1)])]);
        $x = $this->render([self::paragraph([self::text('b', 2)])]);

        self::assertSame(1, self::countNodes($x, '//style:style[@style:family="text"]'));
    }

    public function testFullFixtureProducesValidStructure() : void
    {
        $x = $this->renderJson((string) file_get_contents(self::FIXTURES.'/full.json'));

        // ODF interdit l'imbrication de paragraphes et les blocs dans un paragraphe
        self::assertSame(0, self::countNodes($x, '//text:p//text:p | //text:p//text:h | //text:p//text:list | //text:p//table:table'));
        // Le texte ne doit jamais être directement dans une liste ou un élément de liste
        self::assertSame(0, self::countNodes($x, '//text:list-item/text() | //text:list-item/text:span | //text:list-item/text:a'));

        // Tous les styles référencés sont définis
        foreach ($x->query('//@text:style-name | //@table:style-name | //@draw:style-name | //@text:style-override') ?: [] as $attribute) {
            $name = $attribute->nodeValue;
            self::assertSame(1, self::countNodes($x, '//style:style[@style:name="'.$name.'"] | //text:list-style[@style:name="'.$name.'"]'), 'Style manquant : '.$name);
        }

        self::assertCount(1, $this->renderer->getMedia());
        self::assertStringContainsString('#hashtag', self::value($x, '/fragment'));
    }
}
