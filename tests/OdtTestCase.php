<?php

namespace Metarisc\LexicalParser\Tests;

use PHPUnit\Framework\TestCase;
use Metarisc\LexicalParser\Document\OdtDocument;
use Metarisc\LexicalParser\Parser\LexicalParser;
use Metarisc\LexicalParser\Renderer\OdtRenderer;

abstract class OdtTestCase extends TestCase
{
    protected const FIXTURES = __DIR__.'/fixtures';

    protected OdtRenderer $renderer;

    protected function setUp() : void
    {
        $this->renderer = new OdtRenderer();
    }

    /**
     * Rend une liste de nodes Lexical (enfants de la racine) et retourne un XPath sur le résultat.
     * Échoue si le XML produit n'est pas bien formé.
     *
     * @param list<array<string, mixed>> $children
     */
    protected function render(array $children) : \DOMXPath
    {
        $json = json_encode(['root' => ['type' => 'root', 'children' => $children]], \JSON_THROW_ON_ERROR);

        return $this->renderJson($json);
    }

    protected function renderJson(string $json) : \DOMXPath
    {
        $fragment = (new LexicalParser())->parse($json)->accept($this->renderer);

        return self::xpath($fragment);
    }

    protected static function xpath(string $fragment) : \DOMXPath
    {
        $declarations = '';
        foreach (OdtDocument::NAMESPACES as $prefix => $uri) {
            $declarations .= ' xmlns:'.$prefix.'="'.$uri.'"';
        }

        $dom      = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $loaded   = $dom->loadXML('<fragment'.$declarations.'>'.$fragment.'</fragment>');
        $errors   = libxml_get_errors();
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        self::assertTrue($loaded && [] === $errors, "XML invalide :\n".$fragment);

        $xpath = new \DOMXPath($dom);
        foreach (OdtDocument::NAMESPACES as $prefix => $uri) {
            $xpath->registerNamespace($prefix, $uri);
        }

        return $xpath;
    }

    protected static function countNodes(\DOMXPath $xpath, string $query) : int
    {
        $result = $xpath->query($query);
        self::assertNotFalse($result, 'Requête XPath invalide : '.$query);

        return $result->length;
    }

    protected static function value(\DOMXPath $xpath, string $query) : string
    {
        return (string) $xpath->evaluate('string('.$query.')');
    }

    /**
     * Propriété d'un style automatique, ex: prop($x, 'T1', 'fo:font-weight').
     */
    protected static function styleProperty(\DOMXPath $xpath, string $styleName, string $property) : string
    {
        return self::value($xpath, '//style:style[@style:name="'.$styleName.'"]/*/@'.$property);
    }

    /**
     * @param array<string, mixed> $extra
     *
     * @return array<string, mixed>
     */
    protected static function text(string $text, int $format = 0, string $style = '', array $extra = []) : array
    {
        return ['type' => 'text', 'text' => $text, 'format' => $format, 'style' => $style] + $extra;
    }

    /**
     * @param list<array<string, mixed>> $children
     * @param array<string, mixed>       $extra
     *
     * @return array<string, mixed>
     */
    protected static function paragraph(array $children, array $extra = []) : array
    {
        return ['type' => 'paragraph', 'children' => $children] + $extra;
    }
}
