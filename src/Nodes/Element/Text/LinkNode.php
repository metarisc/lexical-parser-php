<?php

namespace Metarisc\LexicalParser\Nodes\Element\Text;

use Metarisc\LexicalParser\Nodes\Styles\Style;
use Metarisc\LexicalParser\Nodes\Element\ElementNode;
use Metarisc\LexicalParser\Renderer\RendererInterface;

/**
 * Lien hypertexte (LinkNode et AutoLinkNode de @lexical/link).
 */
class LinkNode extends ElementNode
{
    private const TYPE = 'link';
    private ?string $url;
    private ?string $title;
    private ?string $target;

    public function __construct(array $data)
    {
        $this->url    = isset($data['url']) && \is_string($data['url']) ? $data['url'] : null;
        $this->title  = isset($data['title']) && \is_string($data['title']) ? $data['title'] : null;
        $this->target = isset($data['target']) && \is_string($data['target']) ? $data['target'] : null;
        $this->style  = new Style($data, self::TYPE);
    }

    public function accept(RendererInterface $visitor) : string
    {
        return $visitor->visitLink($this);
    }

    public function getUrl() : ?string
    {
        return $this->url;
    }

    public function getTitle() : ?string
    {
        return $this->title;
    }

    public function getTarget() : ?string
    {
        return $this->target;
    }

    public function getType() : string
    {
        return self::TYPE;
    }
}
