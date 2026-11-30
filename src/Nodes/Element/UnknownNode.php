<?php

namespace Metarisc\LexicalParser\Nodes\Element;

use Metarisc\LexicalParser\Nodes\Styles\Style;
use Metarisc\LexicalParser\Renderer\RendererInterface;

/**
 * Node dont le type n'est pas pris en charge (nœud personnalisé, plugin, etc.).
 *
 * Il est rendu de façon transparente : seuls ses enfants sont rendus, ce qui évite
 * de perdre du contenu sans générer de XML invalide.
 */
class UnknownNode extends ElementNode
{
    private string $originalType;

    public function __construct(string $originalType, array $data = [])
    {
        $this->originalType = $originalType;
        $this->style        = new Style($data, $originalType);
    }

    public function accept(RendererInterface $visitor) : string
    {
        return $visitor->visitUnknown($this);
    }

    /**
     * Type tel qu'indiqué dans le JSON Lexical.
     */
    public function getType() : string
    {
        return $this->originalType;
    }
}
