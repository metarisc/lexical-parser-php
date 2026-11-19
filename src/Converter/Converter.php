<?php

namespace Metarisc\LexicalParser\Converter;

use Metarisc\LexicalParser\Document\OdtDocument;
use Metarisc\LexicalParser\Parser\LexicalParser;
use Metarisc\LexicalParser\Renderer\OdtRenderer;
use Metarisc\LexicalParser\Parser\ParserInterface;

class Converter implements ConverterInterface
{
    private ParserInterface $parser;

    public function __construct(?ParserInterface $parser = null)
    {
        $this->parser = $parser ?? new LexicalParser();
    }

    /**
     * Convertit le JSON Lexical en fragment XML (<office:automatic-styles> + <office:body>)
     * à insérer dans un content.xml.
     *
     * Les images embarquées (data:) ne sont pas incluses dans ce fragment :
     * utilisez convertToOdt() / convertToOdtFile() pour obtenir un document complet.
     *
     * @param array{output_format?: string} $config
     *
     * @throws \InvalidArgumentException Si le format de sortie n'est pas supporté ou le JSON invalide
     */
    public function convert(string $json_ast, array $config = []) : string
    {
        $format = $config['output_format'] ?? 'odt';

        $renderer = match ($format) {
            'odt' => new OdtRenderer(),
            default => throw new \InvalidArgumentException('Unsupported output format: '.$format),
        };

        return $this->parser->parse($json_ast)->accept($renderer);
    }

    /**
     * Convertit le JSON Lexical en document ODT complet et retourne son contenu binaire.
     *
     * @param ?string $templatePath Modèle .odt (styles, en-têtes, mise en page) ; document vierge si null
     *
     * @throws \InvalidArgumentException Si le JSON ou le modèle est invalide
     */
    public function convertToOdt(string $json_ast, ?string $templatePath = null) : string
    {
        return $this->buildDocument($json_ast, $templatePath)->toString();
    }

    /**
     * Convertit le JSON Lexical en document ODT complet et l'enregistre dans $outputPath.
     *
     * @param ?string $templatePath Modèle .odt (styles, en-têtes, mise en page) ; document vierge si null
     *
     * @throws \InvalidArgumentException Si le JSON ou le modèle est invalide
     */
    public function convertToOdtFile(string $json_ast, string $outputPath, ?string $templatePath = null) : void
    {
        $this->buildDocument($json_ast, $templatePath)->save($outputPath);
    }

    private function buildDocument(string $json_ast, ?string $templatePath) : OdtDocument
    {
        $renderer = new OdtRenderer();
        $fragment = $this->parser->parse($json_ast)->accept($renderer);

        $document = null !== $templatePath ? OdtDocument::fromTemplate($templatePath) : OdtDocument::blank();

        return $document->setContent($fragment, $renderer->getMedia());
    }
}
