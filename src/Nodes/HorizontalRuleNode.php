<?php

namespace Metarisc\LexicalParser\Nodes;

use Metarisc\LexicalParser\Renderer\RendererInterface;

/**
 * Ligne horizontale (HorizontalRuleNode de @lexical/react).
 */
class HorizontalRuleNode implements NodeInterface
{
    private const TYPE = 'horizontalrule';

    public function accept(RendererInterface $visitor) : string
    {
        return $visitor->visitHorizontalRule($this);
    }

    public function getType() : string
    {
        return self::TYPE;
    }
}
