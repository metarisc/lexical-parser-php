<?php

namespace Metarisc\LexicalParser\Parser;

use Metarisc\LexicalParser\Nodes\RootNode;
use Metarisc\LexicalParser\Renderer\RendererInterface;

interface ParserInterface
{
    /**
     * Construit l'arbre de nodes à partir du JSON Lexical.
     */
    public function parse(string $json) : RootNode;

    public function parseAndRender(string $json) : string;

    public function setRenderer(RendererInterface $renderer) : void;
}
