<?php

namespace Metarisc\LexicalParser\Nodes\Element;

use Metarisc\LexicalParser\Nodes\Styles\Style;
use Metarisc\LexicalParser\Renderer\RendererInterface;

/**
 * Citation (QuoteNode de @lexical/rich-text).
 */
class QuoteNode extends ElementNode
{
    private const TYPE = 'quote';

    public function __construct(array $data = [])
    {
        $this->style = new Style($data, self::TYPE);
    }

    public function accept(RendererInterface $visitor) : string
    {
        return $visitor->visitQuote($this);
    }

    public function getType() : string
    {
        return self::TYPE;
    }
}
