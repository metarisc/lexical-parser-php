<?php

namespace Metarisc\LexicalParser\Nodes\Element\Table;

use Metarisc\LexicalParser\Nodes\Styles\Style;
use Metarisc\LexicalParser\Nodes\Element\ElementNode;
use Metarisc\LexicalParser\Renderer\RendererInterface;

class TableNode extends ElementNode
{
    private const TYPE = 'table';
    /** @var list<int> Largeurs des colonnes en pixels (Lexical >= 0.17) */
    private array $colWidths = [];

    public function __construct(array $data = [])
    {
        if (isset($data['colWidths']) && \is_array($data['colWidths'])) {
            foreach ($data['colWidths'] as $width) {
                if (!is_numeric($width) || (float) $width <= 0) {
                    // Une largeur invalide rend l'ensemble inutilisable
                    $this->colWidths = [];
                    break;
                }
                $this->colWidths[] = (int) round((float) $width);
            }
        }
        $this->style = new Style($data, self::TYPE);
    }

    public function accept(RendererInterface $visitor) : string
    {
        return $visitor->visitTable($this);
    }

    public function getType() : string
    {
        return self::TYPE;
    }

    /**
     * @return list<int>
     */
    public function getColWidths() : array
    {
        return $this->colWidths;
    }
}
