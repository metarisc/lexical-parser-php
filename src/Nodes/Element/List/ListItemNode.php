<?php

namespace Metarisc\LexicalParser\Nodes\Element\List;

use Metarisc\LexicalParser\Nodes\Styles\Style;
use Metarisc\LexicalParser\Nodes\Element\ElementNode;
use Metarisc\LexicalParser\Renderer\RendererInterface;

class ListItemNode extends ElementNode
{
    public const TYPE = 'list-item';
    /** État de la case pour les listes de type "check" (null hors check list) */
    public ?bool $isChecked;
    private ?int $value;

    public function __construct(array $data)
    {
        $this->isChecked = isset($data['checked']) ? (bool) $data['checked'] : null;
        $this->value     = isset($data['value']) && is_numeric($data['value']) ? (int) $data['value'] : null;
        $this->style     = new Style($data, self::TYPE);
    }

    public function accept(RendererInterface $visitor) : string
    {
        return $visitor->visitListItem($this);
    }

    public function getType() : string
    {
        return self::TYPE;
    }

    public function isChecked() : ?bool
    {
        return $this->isChecked;
    }

    public function getValue() : ?int
    {
        return $this->value;
    }
}
