<?php

namespace Metarisc\LexicalParser\Nodes\Element;

use Metarisc\LexicalParser\Nodes\Styles\Style;
use Metarisc\LexicalParser\Renderer\RendererInterface;

/**
 * Bloc de code (CodeNode de @lexical/code).
 */
class CodeNode extends ElementNode
{
    private const TYPE = 'code';
    private ?string $language;

    public function __construct(array $data = [])
    {
        $this->language = isset($data['language']) && \is_string($data['language']) ? $data['language'] : null;
        $this->style    = new Style($data, self::TYPE);
    }

    public function accept(RendererInterface $visitor) : string
    {
        return $visitor->visitCode($this);
    }

    public function getLanguage() : ?string
    {
        return $this->language;
    }

    public function getType() : string
    {
        return self::TYPE;
    }
}
