<?php

namespace Metarisc\LexicalParser\Renderer\Odt;

/**
 * Registre des styles automatiques ODT (<office:automatic-styles>).
 *
 * En ODF, toute mise en forme directe (gras, couleur, alignement…) passe par un style
 * automatique. Ce registre déduplique les styles : deux demandes avec des propriétés
 * identiques renvoient le même nom de style.
 */
final class AutomaticStyles
{
    /** @var array<string, string> signature => nom du style */
    private array $names = [];

    /** @var array<string, string> nom du style => XML */
    private array $xml = [];

    /** @var array<string, int> préfixe => compteur */
    private array $counters = [];

    /**
     * Enregistre un style (style:style) et retourne son nom.
     *
     * @param string                               $family     Famille ODF (paragraph, text, table, table-column, table-cell, graphic)
     * @param array<string, array<string, string>> $properties Groupes de propriétés, dans l'ordre imposé par le schéma ODF.
     *                                                         Ex: ['paragraph-properties' => ['fo:text-align' => 'center']]
     * @param string                               $prefix     Préfixe du nom généré
     */
    public function add(string $family, array $properties, string $prefix) : string
    {
        $properties = array_filter($properties, static fn (array $props) : bool => [] !== $props);
        foreach ($properties as &$props) {
            ksort($props);
        }
        unset($props);

        $signature = $family.'|'.serialize($properties);
        if (isset($this->names[$signature])) {
            return $this->names[$signature];
        }

        $name = $this->nextName($prefix);

        $xml = '<style:style style:name="'.self::escape($name).'" style:family="'.self::escape($family).'">';
        foreach ($properties as $element => $props) {
            $xml .= '<style:'.$element.self::attributes($props).'/>';
        }
        $xml .= '</style:style>';

        $this->names[$signature] = $name;
        $this->xml[$name]        = $xml;

        return $name;
    }

    /**
     * Enregistre un style dont le XML est fourni par l'appelant (ex: text:list-style),
     * identifié par une clé stable. Le callback reçoit le nom attribué au style.
     *
     * @param callable(string):string $builder
     */
    public function addCustom(string $key, string $prefix, callable $builder) : string
    {
        $signature = 'custom|'.$key;
        if (isset($this->names[$signature])) {
            return $this->names[$signature];
        }

        $name                    = $this->nextName($prefix);
        $this->names[$signature] = $name;
        $this->xml[$name]        = $builder($name);

        return $name;
    }

    public function toXml() : string
    {
        if ([] === $this->xml) {
            return '<office:automatic-styles/>';
        }

        return '<office:automatic-styles>'.implode('', $this->xml).'</office:automatic-styles>';
    }

    /**
     * Échappe une valeur pour XML et retire les caractères de contrôle interdits en XML 1.0,
     * qui rendraient le document illisible.
     */
    public static function escape(string $value) : string
    {
        $value = (string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $value);

        return htmlspecialchars($value, \ENT_XML1 | \ENT_QUOTES | \ENT_SUBSTITUTE, 'UTF-8');
    }

    /**
     * @param array<string, string> $attributes
     */
    public static function attributes(array $attributes) : string
    {
        $xml = '';
        foreach ($attributes as $name => $value) {
            $xml .= ' '.$name.'="'.self::escape($value).'"';
        }

        return $xml;
    }

    private function nextName(string $prefix) : string
    {
        $this->counters[$prefix] = ($this->counters[$prefix] ?? 0) + 1;

        return $prefix.$this->counters[$prefix];
    }
}
