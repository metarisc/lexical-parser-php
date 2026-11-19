<?php

namespace Metarisc\LexicalParser\Nodes;

use Metarisc\LexicalParser\Renderer\RendererInterface;

/**
 * Tabulation (TabNode de Lexical).
 */
class TabNode implements NodeInterface
{
    private const TYPE = 'tab';

    public function accept(RendererInterface $visitor) : string
    {
        return $visitor->visitTab($this);
    }

    public function getType() : string
    {
        return self::TYPE;
    }
}
