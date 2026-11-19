<?php

namespace Metarisc\LexicalParser\Nodes\Element;

use Metarisc\LexicalParser\Nodes\Styles\Style;
use Metarisc\LexicalParser\Renderer\RendererInterface;

class ImageNode extends ElementNode
{
    private const TYPE = 'image';
    private ?string $src;
    private ?string $altText;
    /** Largeur en pixels (null si "inherit" ou absente) */
    private ?int $width;
    /** Hauteur en pixels (null si "inherit" ou absente) */
    private ?int $height;
    /** Largeur maximale en pixels */
    private ?int $maxWidth;

    public function __construct(array $data)
    {
        $this->src      = isset($data['src']) && \is_string($data['src']) ? $data['src'] : null;
        $this->altText  = isset($data['altText']) && \is_string($data['altText']) ? $data['altText'] : null;
        $this->width    = self::toPixels($data['width'] ?? null);
        $this->height   = self::toPixels($data['height'] ?? null);
        $this->maxWidth = self::toPixels($data['maxWidth'] ?? null);
        $this->style    = new Style($data, self::TYPE);
    }

    /**
     * Lexical peut sérialiser la taille en nombre, en chaîne ("500", "500px") ou "inherit".
     */
    private static function toPixels(mixed $value) : ?int
    {
        if (\is_string($value)) {
            $value = preg_replace('/px$/i', '', trim($value));
        }

        if (!is_numeric($value) || (float) $value <= 0) {
            return null;
        }

        return (int) round((float) $value);
    }

    public function accept(RendererInterface $visitor) : string
    {
        return $visitor->visitImage($this);
    }

    public function getSrc() : ?string
    {
        return $this->src;
    }

    public function getAltText() : ?string
    {
        return $this->altText;
    }

    public function getWidth() : ?int
    {
        return $this->width;
    }

    public function getHeight() : ?int
    {
        return $this->height;
    }

    public function getMaxWidth() : ?int
    {
        return $this->maxWidth;
    }

    public function getType() : string
    {
        return self::TYPE;
    }
}
