<?php

namespace Metarisc\LexicalParser\Nodes\Styles;

enum Alignment : string
{
    case CENTER  = 'center';
    case LEFT    = 'left';
    case RIGHT   = 'right';
    case JUSTIFY = 'justify';
    case START   = 'start';
    case END     = 'end';

    /**
     * Les anciennes versions de Lexical sérialisent l'alignement sous forme d'entier
     * (1 = left, 2 = center, 3 = right, 4 = justify, 5 = start, 6 = end).
     */
    public static function fromString(string|int $value) : ?self
    {
        return match (mb_strtolower((string) $value)) {
            'center', '2' => self::CENTER,
            'left', '1' => self::LEFT,
            'right', '3' => self::RIGHT,
            'justify', '4' => self::JUSTIFY,
            'start', '5' => self::START,
            'end', '6' => self::END,
            default => null,
        };
    }
}
