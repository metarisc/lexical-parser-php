<?php

namespace Metarisc\LexicalParser\Nodes\Element\List;

use Metarisc\LexicalParser\Nodes\Styles\Style;
use Metarisc\LexicalParser\Nodes\Element\ElementNode;
use Metarisc\LexicalParser\Renderer\RendererInterface;

class ListNode extends ElementNode
{
    private const TYPE = 'list';
    private ?string $listType;
    private int $start;

    public function __construct(array $data)
    {
        $this->listType = isset($data['listType']) && \is_string($data['listType']) ? $data['listType'] : null;
        $this->start    = isset($data['start']) && is_numeric($data['start']) ? (int) $data['start'] : 1;
        $this->style    = new Style($data, self::TYPE);
    }

    public function accept(RendererInterface $visitor) : string
    {
        return $visitor->visitList($this);
    }

    public function getListType() : ?string
    {
        return $this->listType;
    }

    /**
     * Premier numéro d'une liste numérotée.
     */
    public function getStart() : int
    {
        return $this->start;
    }

    public function getType() : string
    {
        return self::TYPE;
    }
}
