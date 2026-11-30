<?php

namespace Metarisc\LexicalParser\Document;

use PhpZip\ZipFile;
use PhpZip\Constants\ZipCompressionMethod;

/**
 * Paquet ODT (archive zip) : assemble le content.xml, les images et le manifest.
 *
 * Le document peut partir d'un modèle .odt existant (styles, en-têtes, pieds de page,
 * mise en page…) ou d'un document vierge.
 */
final class OdtDocument
{
    public const MIMETYPE = 'application/vnd.oasis.opendocument.text';

    /** Namespaces utilisés par le XML généré par OdtRenderer */
    public const NAMESPACES = [
        'office' => 'urn:oasis:names:tc:opendocument:xmlns:office:1.0',
        'style' => 'urn:oasis:names:tc:opendocument:xmlns:style:1.0',
        'text' => 'urn:oasis:names:tc:opendocument:xmlns:text:1.0',
        'table' => 'urn:oasis:names:tc:opendocument:xmlns:table:1.0',
        'draw' => 'urn:oasis:names:tc:opendocument:xmlns:drawing:1.0',
        'fo' => 'urn:oasis:names:tc:opendocument:xmlns:xsl-fo-compatible:1.0',
        'xlink' => 'http://www.w3.org/1999/xlink',
        'svg' => 'urn:oasis:names:tc:opendocument:xmlns:svg-compatible:1.0',
        'dc' => 'http://purl.org/dc/elements/1.1/',
        'meta' => 'urn:oasis:names:tc:opendocument:xmlns:meta:1.0',
    ];

    private const MANIFEST_NS = 'urn:oasis:names:tc:opendocument:xmlns:manifest:1.0';
    private const THUMBNAIL   = 'Thumbnails/thumbnail.png';

    private ZipFile $zip;

    private function __construct(ZipFile $zip)
    {
        $this->zip = $zip;
    }

    /**
     * Ouvre un modèle .odt. Son contenu (body) sera remplacé, ses styles et sa mise en page conservés.
     *
     * @throws \InvalidArgumentException Si le fichier est introuvable ou n'est pas un ODT valide
     */
    public static function fromTemplate(string $path) : self
    {
        if (!is_file($path) || !is_readable($path)) {
            throw new \InvalidArgumentException('Modèle ODT introuvable : '.$path);
        }

        $zip = new ZipFile();
        try {
            // Chargé en mémoire pour ne pas garder le fichier modèle ouvert
            $zip->openFromString((string) file_get_contents($path));
        } catch (\Throwable $e) {
            throw new \InvalidArgumentException('Le modèle n\'est pas une archive ODT valide : '.$path, 0, $e);
        }

        if (!$zip->hasEntry('content.xml') || !$zip->hasEntry('META-INF/manifest.xml')) {
            throw new \InvalidArgumentException('Le modèle ne contient pas de content.xml / META-INF/manifest.xml : '.$path);
        }

        return new self($zip);
    }

    /**
     * Crée un document vierge (A4, marges de 2cm, police Liberation Serif 12pt).
     */
    public static function blank() : self
    {
        $zip = new ZipFile();
        // Le fichier "mimetype" doit être la première entrée, non compressée (ODF 1.2, partie 3, §3.3)
        $zip->addFromString('mimetype', self::MIMETYPE, ZipCompressionMethod::STORED);
        $zip->addFromString('META-INF/manifest.xml', self::blankManifest());
        $zip->addFromString('meta.xml', self::blankMeta());
        $zip->addFromString('styles.xml', self::blankStyles());
        $zip->addFromString('content.xml', self::blankContent());

        return new self($zip);
    }

    /**
     * Remplace le contenu du document par le fragment produit par OdtRenderer
     * (<office:automatic-styles> + <office:body>) et embarque les images.
     *
     * @param string                                                  $fragment XML retourné par OdtRenderer::visitRoot()
     * @param array<string, array{content: string, mimeType: string}> $media    Images retournées par OdtRenderer::getMedia()
     *
     * @throws \RuntimeException Si le XML est invalide
     */
    public function setContent(string $fragment, array $media = []) : self
    {
        $content = $this->loadXml('content.xml');
        $root    = $content->documentElement;
        if (null === $root) {
            throw new \RuntimeException('content.xml vide');
        }

        foreach (self::NAMESPACES as $prefix => $uri) {
            if (null === $root->lookupNamespaceURI($prefix)) {
                $root->setAttributeNS('http://www.w3.org/2000/xmlns/', 'xmlns:'.$prefix, $uri);
            }
        }

        $fragmentRoot = self::parseFragment($fragment);
        $office       = self::NAMESPACES['office'];

        // Body : on conserve les déclarations du modèle (text:sequence-decls…), on remplace le reste
        $officeText = $this->findOrCreateBody($content, $root);
        foreach (iterator_to_array($officeText->childNodes) as $child) {
            if (!$child instanceof \DOMElement || !str_ends_with($child->localName ?? '', '-decls')) {
                $officeText->removeChild($child);
            }
        }

        $newText = $fragmentRoot->getElementsByTagNameNS($office, 'text')->item(0);
        if (null !== $newText) {
            foreach (iterator_to_array($newText->childNodes) as $child) {
                $officeText->appendChild($content->importNode($child, true));
            }
        }

        // Styles automatiques : ceux du modèle ne servaient qu'à son body, désormais remplacé
        $newStyles = $fragmentRoot->getElementsByTagNameNS($office, 'automatic-styles')->item(0);
        foreach (iterator_to_array($root->getElementsByTagNameNS($office, 'automatic-styles')) as $old) {
            $old->parentNode?->removeChild($old);
        }
        if (null !== $newStyles) {
            $body = $root->getElementsByTagNameNS($office, 'body')->item(0);
            $root->insertBefore($content->importNode($newStyles, true), $body);
        }

        $this->zip->addFromString('content.xml', (string) $content->saveXML());

        $this->addMedia($media);

        return $this;
    }

    public function save(string $path) : void
    {
        $this->zip->saveAsFile($path);
    }

    /**
     * Contenu binaire du fichier .odt.
     */
    public function toString() : string
    {
        return $this->zip->outputAsString();
    }

    /**
     * @param array<string, array{content: string, mimeType: string}> $media
     */
    private function addMedia(array $media) : void
    {
        $manifest = $this->loadXml('META-INF/manifest.xml');
        $root     = $manifest->documentElement;
        if (null === $root) {
            throw new \RuntimeException('META-INF/manifest.xml vide');
        }

        $entries = [];
        foreach (iterator_to_array($root->getElementsByTagNameNS(self::MANIFEST_NS, 'file-entry')) as $entry) {
            $path = $entry->getAttributeNS(self::MANIFEST_NS, 'full-path');
            // La miniature du modèle ne correspond plus au contenu : on la retire
            if (self::THUMBNAIL === $path) {
                $root->removeChild($entry);
                continue;
            }
            $entries[$path] = true;
        }
        if ($this->zip->hasEntry(self::THUMBNAIL)) {
            $this->zip->deleteFromName(self::THUMBNAIL);
        }

        foreach ($media as $path => $file) {
            // Les images sont déjà compressées
            $this->zip->addFromString($path, $file['content'], ZipCompressionMethod::STORED);

            if (!isset($entries[$path])) {
                $entry = $manifest->createElementNS(self::MANIFEST_NS, 'manifest:file-entry');
                $entry->setAttributeNS(self::MANIFEST_NS, 'manifest:full-path', $path);
                $entry->setAttributeNS(self::MANIFEST_NS, 'manifest:media-type', $file['mimeType']);
                $root->appendChild($entry);
            }
        }

        $this->zip->addFromString('META-INF/manifest.xml', (string) $manifest->saveXML());
    }

    private function findOrCreateBody(\DOMDocument $content, \DOMElement $root) : \DOMElement
    {
        $office = self::NAMESPACES['office'];

        $body = $root->getElementsByTagNameNS($office, 'body')->item(0);
        if (!$body instanceof \DOMElement) {
            $body = $content->createElementNS($office, 'office:body');
            $root->appendChild($body);
        }

        $text = $body->getElementsByTagNameNS($office, 'text')->item(0);
        if (!$text instanceof \DOMElement) {
            $text = $content->createElementNS($office, 'office:text');
            $body->appendChild($text);
        }

        return $text;
    }

    private function loadXml(string $entry) : \DOMDocument
    {
        $dom = new \DOMDocument('1.0', 'UTF-8');
        self::load($dom, $this->zip->getEntryContents($entry), $entry);

        return $dom;
    }

    private static function parseFragment(string $fragment) : \DOMElement
    {
        $dom = new \DOMDocument('1.0', 'UTF-8');
        self::load($dom, '<fragment'.self::namespaceDeclarations().'>'.$fragment.'</fragment>', 'fragment');

        $root = $dom->documentElement;
        if (null === $root) {
            throw new \RuntimeException('Fragment XML vide');
        }

        return $root;
    }

    private static function load(\DOMDocument $dom, string $xml, string $label) : void
    {
        $previous = libxml_use_internal_errors(true);
        libxml_clear_errors();

        try {
            $loaded = $dom->loadXML($xml, \LIBXML_NONET | \LIBXML_PARSEHUGE);
            $errors = libxml_get_errors();
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }

        if (!$loaded || [] !== $errors) {
            $messages = array_map(static fn (\LibXMLError $e) : string => trim($e->message).' (ligne '.$e->line.')', $errors);
            throw new \RuntimeException('XML invalide dans '.$label.' : '.implode(' ; ', $messages ?: ['erreur inconnue']));
        }
    }

    private static function blankManifest() : string
    {
        return '<?xml version="1.0" encoding="UTF-8"?>'
            .'<manifest:manifest xmlns:manifest="'.self::MANIFEST_NS.'" manifest:version="1.3">'
            .'<manifest:file-entry manifest:full-path="/" manifest:version="1.3" manifest:media-type="'.self::MIMETYPE.'"/>'
            .'<manifest:file-entry manifest:full-path="content.xml" manifest:media-type="text/xml"/>'
            .'<manifest:file-entry manifest:full-path="styles.xml" manifest:media-type="text/xml"/>'
            .'<manifest:file-entry manifest:full-path="meta.xml" manifest:media-type="text/xml"/>'
            .'</manifest:manifest>';
    }

    private static function blankMeta() : string
    {
        return '<?xml version="1.0" encoding="UTF-8"?>'
            .'<office:document-meta'.self::namespaceDeclarations().' office:version="1.3">'
            .'<office:meta><meta:generator>metarisc-odt/lexical-parser</meta:generator>'
            .'<meta:creation-date>'.gmdate('Y-m-d\TH:i:s').'</meta:creation-date></office:meta>'
            .'</office:document-meta>';
    }

    private static function blankStyles() : string
    {
        return '<?xml version="1.0" encoding="UTF-8"?>'
            .'<office:document-styles'.self::namespaceDeclarations().' office:version="1.3">'
            .'<office:font-face-decls>'
            .'<style:font-face style:name="Liberation Serif" svg:font-family="\'Liberation Serif\'" style:font-family-generic="roman" style:font-pitch="variable"/>'
            .'</office:font-face-decls>'
            .'<office:styles>'
            .'<style:default-style style:family="paragraph">'
            .'<style:paragraph-properties fo:orphans="2" fo:widows="2"/>'
            .'<style:text-properties style:font-name="Liberation Serif" fo:font-size="12pt" fo:language="fr" fo:country="FR"/>'
            .'</style:default-style>'
            .'<style:style style:name="Standard" style:family="paragraph" style:class="text"/>'
            .'</office:styles>'
            .'<office:automatic-styles>'
            .'<style:page-layout style:name="pm1">'
            .'<style:page-layout-properties fo:page-width="21cm" fo:page-height="29.7cm" style:print-orientation="portrait" fo:margin-top="2cm" fo:margin-bottom="2cm" fo:margin-left="2cm" fo:margin-right="2cm"/>'
            .'</style:page-layout>'
            .'</office:automatic-styles>'
            .'<office:master-styles><style:master-page style:name="Standard" style:page-layout-name="pm1"/></office:master-styles>'
            .'</office:document-styles>';
    }

    private static function blankContent() : string
    {
        return '<?xml version="1.0" encoding="UTF-8"?>'
            .'<office:document-content'.self::namespaceDeclarations().' office:version="1.3">'
            .'<office:automatic-styles/><office:body><office:text/></office:body>'
            .'</office:document-content>';
    }

    private static function namespaceDeclarations() : string
    {
        $declarations = '';
        foreach (self::NAMESPACES as $prefix => $uri) {
            $declarations .= ' xmlns:'.$prefix.'="'.$uri.'"';
        }

        return $declarations;
    }
}
