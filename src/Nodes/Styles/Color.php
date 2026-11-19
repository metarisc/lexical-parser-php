<?php

namespace Metarisc\LexicalParser\Nodes\Styles;

/**
 * Normalise les couleurs CSS (telles qu'écrites par Lexical) vers le format
 * accepté par ODF : "#rrggbb" ou "transparent".
 */
final class Color
{
    private const NAMED = [
        'black' => '#000000',
        'white' => '#ffffff',
        'red' => '#ff0000',
        'green' => '#008000',
        'blue' => '#0000ff',
        'yellow' => '#ffff00',
        'orange' => '#ffa500',
        'purple' => '#800080',
        'gray' => '#808080',
        'grey' => '#808080',
        'silver' => '#c0c0c0',
        'maroon' => '#800000',
        'navy' => '#000080',
        'teal' => '#008080',
        'olive' => '#808000',
        'lime' => '#00ff00',
        'aqua' => '#00ffff',
        'cyan' => '#00ffff',
        'fuchsia' => '#ff00ff',
        'magenta' => '#ff00ff',
    ];

    /**
     * Retourne la couleur au format ODF, ou null si la valeur n'est pas reconnue.
     *
     * Formats acceptés : #rgb, #rgba, #rrggbb, #rrggbbaa, rgb(), rgba(),
     * syntaxe moderne "rgb(r g b / a)", "transparent" et quelques couleurs nommées.
     */
    public static function normalize(string $value) : ?string
    {
        $value = mb_strtolower(trim($value));

        if ('' === $value) {
            return null;
        }

        if ('transparent' === $value) {
            return 'transparent';
        }

        if (isset(self::NAMED[$value])) {
            return self::NAMED[$value];
        }

        if (preg_match('/^#([0-9a-f]{3,4})$/', $value, $m)) {
            $hex = $m[1];
            if (4 === mb_strlen($hex) && '0' === $hex[3]) {
                return 'transparent';
            }

            return '#'.$hex[0].$hex[0].$hex[1].$hex[1].$hex[2].$hex[2];
        }

        if (preg_match('/^#([0-9a-f]{6})([0-9a-f]{2})?$/', $value, $m)) {
            if (isset($m[2]) && '00' === $m[2]) {
                return 'transparent';
            }

            return '#'.$m[1];
        }

        if (preg_match('/^rgba?\(\s*([^)]*)\)$/', $value, $m)) {
            // Accepte "r, g, b[, a]" et "r g b[ / a]"
            $parts = preg_split('/\s*[,\/]\s*|\s+/', trim($m[1]));
            if (false === $parts || \count($parts) < 3 || \count($parts) > 4) {
                return null;
            }

            if (4 === \count($parts) && 0.0 === self::parseAlpha($parts[3])) {
                return 'transparent';
            }

            $hex = '#';
            for ($i = 0; $i < 3; ++$i) {
                $channel = self::parseChannel($parts[$i]);
                if (null === $channel) {
                    return null;
                }
                $hex .= \sprintf('%02x', $channel);
            }

            return $hex;
        }

        return null;
    }

    private static function parseChannel(string $value) : ?int
    {
        if (preg_match('/^(\d+(?:\.\d+)?)%$/', $value, $m)) {
            return (int) round(min(100.0, (float) $m[1]) * 2.55);
        }

        if (preg_match('/^\d+(?:\.\d+)?$/', $value)) {
            return (int) round(min(255.0, (float) $value));
        }

        return null;
    }

    private static function parseAlpha(string $value) : float
    {
        if (str_ends_with($value, '%')) {
            return (float) rtrim($value, '%') / 100;
        }

        return (float) $value;
    }
}
