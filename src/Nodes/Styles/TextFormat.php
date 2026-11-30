<?php

namespace Metarisc\LexicalParser\Nodes\Styles;

enum TextFormat : string
{
    case BOLD          = 'bold';
    case ITALIC        = 'italic';
    case STRIKETHROUGH = 'strikethrough';
    case UNDERLINE     = 'underline';
    case CODE          = 'code';
    case SUBSCRIPT     = 'subscript';
    case SUPERSCRIPT   = 'superscript';
    case HIGHLIGHT     = 'highlight';

    /**
     * Bits utilisés par Lexical pour chaque format (TEXT_TYPE_TO_FORMAT dans lexical/LexicalConstants).
     */
    private const FLAGS = [
        1 => self::BOLD,
        2 => self::ITALIC,
        4 => self::STRIKETHROUGH,
        8 => self::UNDERLINE,
        16 => self::CODE,
        32 => self::SUBSCRIPT,
        64 => self::SUPERSCRIPT,
        128 => self::HIGHLIGHT,
    ];

    /**
     * Décode les flags binaires du format texte Lexical.
     *
     * Exemple : 9 = 1 + 8 = Bold + Underline
     *
     * @param int $flags Le nombre représentant les formats combinés
     *
     * @return list<TextFormat> Tableau des formats de texte actifs
     */
    public static function parseTextFormatFlags(int $flags) : array
    {
        $formats = [];

        foreach (self::FLAGS as $bit => $format) {
            if ($flags & $bit) {
                $formats[] = $format;
            }
        }

        return $formats;
    }
}
