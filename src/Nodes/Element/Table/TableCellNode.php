<?php

namespace Metarisc\LexicalParser\Nodes\Element\Table;

use Metarisc\LexicalParser\Nodes\Styles\Style;
use Metarisc\LexicalParser\Nodes\Element\ElementNode;
use Metarisc\LexicalParser\Renderer\RendererInterface;

class TableCellNode extends ElementNode
{
    /** Valeurs de headerState dans Lexical (TableCellHeaderStates) */
    public const HEADER_ROW    = 1;
    public const HEADER_COLUMN = 2;

    private const TYPE       = 'table-cell';
    private ?int $colSpan    = null;
    private ?int $rowSpan    = null;
    private int $headerState = 0;

    public function __construct(array $data = [])
    {
        $this->colSpan     = isset($data['colSpan']) && is_numeric($data['colSpan']) ? max(1, (int) $data['colSpan']) : null;
        $this->rowSpan     = isset($data['rowSpan']) && is_numeric($data['rowSpan']) ? max(1, (int) $data['rowSpan']) : null;
        $this->headerState = isset($data['headerState']) && is_numeric($data['headerState']) ? (int) $data['headerState'] : 0;
        $this->style       = new Style($data, self::TYPE);
    }

    public function accept(RendererInterface $visitor) : string
    {
        return $visitor->visitTableCell($this);
    }

    public function getType() : string
    {
        return self::TYPE;
    }

    public function getColSpan() : ?int
    {
        return $this->colSpan;
    }

    public function getRowSpan() : ?int
    {
        return $this->rowSpan;
    }

    public function getHeaderState() : int
    {
        return $this->headerState;
    }

    public function isHeader() : bool
    {
        return $this->headerState > 0;
    }

    public function isRowHeader() : bool
    {
        return ($this->headerState & self::HEADER_ROW) !== 0;
    }
}
