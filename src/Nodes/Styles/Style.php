<?php

namespace Metarisc\LexicalParser\Nodes\Styles;

class Style
{
    public ?Alignment $alignment   = null;
    /** @var ?list<TextFormat> */
    public ?array $textFormats     = null;
    public ?ListFormat $listFormat = null;
    /** Couleur du texte au format ODF (#rrggbb), chaîne vide si absente */
    public string $color           = '';
    /** Couleur de fond au format ODF (#rrggbb ou transparent), chaîne vide si absente */
    public string $backgroundColor = '';
    /** Taille de police au format ODF (ex: "12pt"), chaîne vide si absente */
    public string $fontSize        = '';
    /** Famille de police, chaîne vide si absente */
    public string $fontFamily      = '';
    /** Niveau d'indentation Lexical (éléments de type bloc) */
    public int $indent             = 0;
    /** Sens d'écriture : "ltr", "rtl" ou null */
    public ?string $direction      = null;

    public function __construct(array $data = [], string $typeNode = '')
    {
        // Pour les paragraphes/headings, 'format' = alignment (left, center, right, justify)
        // Pour les text nodes, 'format' = bitwise flags (bold, italic, etc.)
        if (isset($data['format']) && (\is_string($data['format']) || \is_int($data['format']))) {
            if ('text' === $typeNode) {
                // Pour les TextNode, format est un nombre (bitwise flags)
                $this->textFormats = TextFormat::parseTextFormatFlags((int) $data['format']);
            } else {
                // Pour les autres nodes (paragraph, heading), format est une chaîne (alignment)
                $this->alignment = Alignment::fromString($data['format']);
            }
        }

        // Support explicite de textFormat (au cas où c'est utilisé)
        if (isset($data['textFormat']) && is_numeric($data['textFormat'])) {
            $this->textFormats = TextFormat::parseTextFormatFlags((int) $data['textFormat']);
        }

        if ('list' === $typeNode && isset($data['listType']) && \is_string($data['listType'])) {
            $this->listFormat = ListFormat::fromString($data['listType']);
        }

        if (isset($data['indent']) && is_numeric($data['indent'])) {
            $this->indent = max(0, (int) $data['indent']);
        }

        if (isset($data['direction']) && \in_array($data['direction'], ['ltr', 'rtl'], true)) {
            $this->direction = $data['direction'];
        }

        if (isset($data['backgroundColor']) && \is_string($data['backgroundColor'])) {
            $this->backgroundColor = Color::normalize($data['backgroundColor']) ?? '';
        }

        $rawStyles = null;
        if (isset($data['textStyle']) && \is_string($data['textStyle'])) {
            $rawStyles = $data['textStyle'];
        }
        if (isset($data['style']) && \is_string($data['style'])) {
            $rawStyles = $data['style'];
        }
        if (null !== $rawStyles && '' !== $rawStyles) {
            $this->applyCss($rawStyles);
        }
    }

    /**
     * Applique les déclarations CSS inline reconnues ("color: #000; font-size: 15px").
     */
    private function applyCss(string $css) : void
    {
        foreach (self::parseStyleProperty($css) as $key => $value) {
            switch ($key) {
                case 'color':
                    $this->color = Color::normalize($value) ?? $this->color;
                    break;
                case 'background-color':
                case 'background':
                    $this->backgroundColor = Color::normalize($value) ?? $this->backgroundColor;
                    break;
                case 'font-size':
                    $this->fontSize = self::normalizeFontSize($value) ?? $this->fontSize;
                    break;
                case 'font-family':
                    $family = trim(explode(',', $value)[0], " \t\"'");
                    if ('' !== $family) {
                        $this->fontFamily = $family;
                    }
                    break;
            }
        }
    }

    /**
     * Example: "color: #000000; background: #ffffff" -> ['color' => '#000000', 'background' => '#ffffff'].
     *
     * @return array<string, string>
     */
    private static function parseStyleProperty(string $value) : array
    {
        $parsed = [];
        foreach (explode(';', $value) as $declaration) {
            $parts = explode(':', $declaration, 2);
            if (2 === \count($parts)) {
                $parsed[mb_strtolower(trim($parts[0]))] = trim($parts[1]);
            }
        }

        return $parsed;
    }

    /**
     * Convertit une taille CSS (px, pt, em, rem) en points.
     */
    private static function normalizeFontSize(string $value) : ?string
    {
        if (!preg_match('/^(\d+(?:\.\d+)?)\s*(px|pt|em|rem)?$/i', trim($value), $m)) {
            return null;
        }

        $size = (float) $m[1];
        $pt   = match (mb_strtolower($m[2] ?? 'px')) {
            'pt' => $size,
            'em', 'rem' => $size * 12,
            default => $size * 0.75, // 1px = 0.75pt
        };

        if ($pt <= 0) {
            return null;
        }

        return rtrim(rtrim(number_format($pt, 2, '.', ''), '0'), '.').'pt';
    }
}
