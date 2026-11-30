<?php

namespace Metarisc\LexicalParser\Tests\Converter;

use PhpZip\ZipFile;
use Metarisc\LexicalParser\Tests\OdtTestCase;
use Metarisc\LexicalParser\Converter\Converter;
use Metarisc\LexicalParser\Document\OdtDocument;

final class ConverterTest extends OdtTestCase
{
    public function testConvertReturnsXmlFragment() : void
    {
        $fragment = (new Converter())->convert($this->fixture(), ['output_format' => 'odt']);

        $x = self::xpath($fragment);
        self::assertSame(1, self::countNodes($x, '/fragment/office:automatic-styles'));
        self::assertSame(1, self::countNodes($x, '/fragment/office:body/office:text'));
    }

    public function testConvertDefaultsToOdt() : void
    {
        self::assertStringContainsString('<office:body>', (new Converter())->convert($this->fixture()));
    }

    public function testUnsupportedFormatThrows() : void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Unsupported output format: pdf');

        (new Converter())->convert($this->fixture(), ['output_format' => 'pdf']);
    }

    public function testBlankDocument() : void
    {
        $zip = $this->open((new Converter())->convertToOdt($this->fixture()));

        // "mimetype" en première position, non compressé
        self::assertSame('mimetype', $zip->getListFiles()[0]);
        self::assertSame(OdtDocument::MIMETYPE, $zip->getEntryContents('mimetype'));
        self::assertSame(0, $zip->getEntry('mimetype')->getCompressionMethod());

        foreach (['content.xml', 'styles.xml', 'meta.xml', 'META-INF/manifest.xml'] as $entry) {
            self::assertTrue($zip->hasEntry($entry), $entry);
            self::assertXmlIsWellFormed($zip->getEntryContents($entry));
        }

        $this->assertImageIsEmbedded($zip);
    }

    public function testTemplateDocument() : void
    {
        $template = self::FIXTURES.'/template.odt';
        $zip      = $this->open((new Converter())->convertToOdt($this->fixture(), $template));
        $original = new ZipFile();
        $original->openFile($template);

        self::assertSame('mimetype', $zip->getListFiles()[0]);
        // Styles et mise en page du modèle conservés
        self::assertSame($original->getEntryContents('styles.xml'), $zip->getEntryContents('styles.xml'));
        // Miniature du modèle supprimée (elle ne correspond plus au contenu)
        self::assertFalse($zip->hasEntry('Thumbnails/thumbnail.png'));
        self::assertStringNotContainsString('Thumbnails/thumbnail.png', $zip->getEntryContents('META-INF/manifest.xml'));

        $content = new \DOMDocument();
        $content->loadXML($zip->getEntryContents('content.xml'));
        $x = new \DOMXPath($content);
        foreach (OdtDocument::NAMESPACES as $prefix => $uri) {
            $x->registerNamespace($prefix, $uri);
        }

        // Déclarations du modèle conservées, en premier dans le body
        self::assertSame('text:sequence-decls', $x->evaluate('name(/office:document-content/office:body/office:text/*[1])'));
        // Polices du modèle conservées, styles automatiques avant le body
        self::assertSame(1, self::countNodes($x, '/office:document-content/office:font-face-decls'));
        self::assertSame('office:body', $x->evaluate('name(/office:document-content/office:automatic-styles/following-sibling::*[1])'));
        self::assertSame(1, self::countNodes($x, '/office:document-content/office:automatic-styles'));
        self::assertSame('Rapport de test', self::value($x, '//text:h[1]'));

        $this->assertImageIsEmbedded($zip);
        $original->close();
    }

    public function testConvertToOdtFile() : void
    {
        $output = tempnam(sys_get_temp_dir(), 'odt');
        self::assertNotFalse($output);

        try {
            (new Converter())->convertToOdtFile($this->fixture(), $output, self::FIXTURES.'/template.odt');
            $this->open((string) file_get_contents($output));
        } finally {
            @unlink($output);
        }
    }

    public function testMissingTemplateThrows() : void
    {
        $this->expectException(\InvalidArgumentException::class);

        (new Converter())->convertToOdt($this->fixture(), '/nope/template.odt');
    }

    public function testInvalidTemplateThrows() : void
    {
        $this->expectException(\InvalidArgumentException::class);

        (new Converter())->convertToOdt($this->fixture(), self::FIXTURES.'/full.json');
    }

    private function fixture() : string
    {
        return (string) file_get_contents(self::FIXTURES.'/full.json');
    }

    private function open(string $odt) : ZipFile
    {
        $zip = new ZipFile();
        $zip->openFromString($odt);

        return $zip;
    }

    private function assertImageIsEmbedded(ZipFile $zip) : void
    {
        $pictures = array_values(array_filter($zip->getListFiles(), static fn (string $f) : bool => str_starts_with($f, 'Pictures/')));
        self::assertCount(1, $pictures);
        self::assertStringStartsWith("\x89PNG", $zip->getEntryContents($pictures[0]));

        $manifest = $zip->getEntryContents('META-INF/manifest.xml');
        self::assertStringContainsString('manifest:full-path="'.$pictures[0].'"', $manifest);
        self::assertStringContainsString('manifest:media-type="image/png"', $manifest);
        self::assertStringContainsString('xlink:href="'.$pictures[0].'"', $zip->getEntryContents('content.xml'));
    }

    private static function assertXmlIsWellFormed(string $xml) : void
    {
        $dom = new \DOMDocument();
        self::assertTrue(@$dom->loadXML($xml));
    }
}
