<?php

namespace Metarisc\LexicalParser\Renderer;

use Metarisc\LexicalParser\Nodes\TabNode;
use Metarisc\LexicalParser\Nodes\RootNode;
use Metarisc\LexicalParser\Nodes\Styles\Style;
use Metarisc\LexicalParser\Nodes\LineBreakNode;
use Metarisc\LexicalParser\Nodes\NodeInterface;
use Metarisc\LexicalParser\Nodes\PageBreakNode;
use Metarisc\LexicalParser\Nodes\Element\CodeNode;
use Metarisc\LexicalParser\Nodes\Element\ImageNode;
use Metarisc\LexicalParser\Nodes\Element\QuoteNode;
use Metarisc\LexicalParser\Nodes\Styles\ListFormat;
use Metarisc\LexicalParser\Nodes\Styles\TextFormat;
use Metarisc\LexicalParser\Nodes\HorizontalRuleNode;
use Metarisc\LexicalParser\Nodes\Element\ElementNode;
use Metarisc\LexicalParser\Nodes\Element\HeadingNode;
use Metarisc\LexicalParser\Nodes\Element\UnknownNode;
use Metarisc\LexicalParser\Nodes\Element\List\ListNode;
use Metarisc\LexicalParser\Nodes\Element\ParagraphNode;
use Metarisc\LexicalParser\Nodes\Element\Text\LinkNode;
use Metarisc\LexicalParser\Nodes\Element\Text\TextNode;
use Metarisc\LexicalParser\Renderer\Odt\AutomaticStyles;
use Metarisc\LexicalParser\Nodes\Element\Table\TableNode;
use Metarisc\LexicalParser\Nodes\Element\List\ListItemNode;
use Metarisc\LexicalParser\Nodes\Element\Table\TableRowNode;
use Metarisc\LexicalParser\Nodes\Element\Table\TableCellNode;

/**
 * Visitor pour convertir les nodes Lexical en XML ODT.
 *
 * visitRoot() retourne un fragment composé de <office:automatic-styles> et <office:body>,
 * à placer dans le <office:document-content> d'un content.xml (voir OdtDocument).
 * Les images embarquées sont exposées par getMedia() et doivent être ajoutées au paquet ODT.
 */
final class OdtRenderer implements RendererInterface
{
    /** Largeur utile d'une page A4 avec des marges de 2cm */
    private const PAGE_WIDTH_CM = 17.0;

    private const PX_TO_CM  = 2.54 / 96;
    private const INDENT_CM = 1.27;

    /** Nombre de niveaux définis dans chaque style de liste (maximum ODF) */
    private const LIST_LEVELS = 10;

    /** Schémas d'URL autorisés pour les liens (les autres, ex: javascript:, macro:, sont supprimés) */
    private const ALLOWED_URL_SCHEMES = ['http', 'https', 'mailto', 'tel', 'sms', 'ftp', 'ftps'];

    private const IMAGE_EXTENSIONS = [
        'image/png' => 'png',
        'image/jpeg' => 'jpg',
        'image/jpg' => 'jpg',
        'image/gif' => 'gif',
        'image/bmp' => 'bmp',
        'image/webp' => 'webp',
        'image/tiff' => 'tif',
        'image/svg+xml' => 'svg',
    ];

    private const HEADING_FONT_SIZES = [1 => '18pt', 2 => '16pt', 3 => '14pt', 4 => '12pt', 5 => '11pt', 6 => '10pt'];

    private const CODE_FONT       = "'Courier New'";
    private const CODE_BACKGROUND = '#f0f2f5';
    private const HIGHLIGHT_COLOR = '#ffff00';
    private const HEADER_CELL_BG  = '#f2f3f5';

    private AutomaticStyles $styles;

    /** @var array<string, array{content: string, mimeType: string}> chemin dans le paquet => image */
    private array $media = [];

    private int $tableCounter  = 0;
    private int $imageCounter  = 0;
    private bool $inHeaderCell = false;

    /** @var list<ListFormat> Formats des listes en cours de rendu (listes imbriquées) */
    private array $listFormats = [];

    /** Valeur de départ à appliquer au prochain élément de liste */
    private ?int $pendingListStart = null;

    public function __construct()
    {
        $this->reset();
    }

    /**
     * Images à embarquer dans le paquet ODT (dossier Pictures/), indexées par leur chemin.
     *
     * @return array<string, array{content: string, mimeType: string}>
     */
    public function getMedia() : array
    {
        return $this->media;
    }

    public function visitRoot(RootNode $node) : string
    {
        // Le renderer peut être réutilisé : on repart d'un état vierge à chaque document
        $this->reset();

        $body = $this->renderBlocks($node->getChildren());
        if ('' === $body) {
            $body = '<text:p/>';
        }

        return $this->styles->toXml().'<office:body><office:text>'.$body.'</office:text></office:body>';
    }

    public function visitParagraph(ParagraphNode $node) : string
    {
        $content   = $this->renderInline($node->getChildren());
        $styleName = $this->paragraphStyle($node->getStyle());

        return $this->paragraph($content, $styleName);
    }

    public function visitHeading(HeadingNode $node) : string
    {
        // Extraire le niveau du heading (h1 -> 1, h2 -> 2, etc.)
        $level = (int) preg_replace('/\D/', '', $node->getTag() ?? 'h1');
        $level = max(1, min(6, $level));

        $content   = $this->renderInline($node->getChildren());
        $styleName = $this->paragraphStyle(
            $node->getStyle(),
            [
                'fo:margin-top' => '0.42cm',
                'fo:margin-bottom' => '0.21cm',
                'fo:keep-with-next' => 'always',
            ],
            [
                'fo:font-size' => self::HEADING_FONT_SIZES[$level],
                'fo:font-weight' => 'bold',
                'style:font-weight-asian' => 'bold',
                'style:font-weight-complex' => 'bold',
            ]
        );

        return '<text:h text:style-name="'.$styleName.'" text:outline-level="'.$level.'">'.$content.'</text:h>';
    }

    public function visitQuote(QuoteNode $node) : string
    {
        $content   = $this->renderInline($node->getChildren());
        $styleName = $this->paragraphStyle(
            $node->getStyle(),
            [
                'fo:padding-left' => '0.42cm',
                'fo:border-left' => '0.11cm solid #ced0d4',
                'fo:border-right' => 'none',
                'fo:border-top' => 'none',
                'fo:border-bottom' => 'none',
            ],
            ['fo:color' => '#65676b'],
            0.53
        );

        return $this->paragraph($content, $styleName);
    }

    public function visitCode(CodeNode $node) : string
    {
        $content   = $this->renderInline($node->getChildren());
        $styleName = $this->paragraphStyle(
            $node->getStyle(),
            [
                'fo:background-color' => self::CODE_BACKGROUND,
                'fo:padding' => '0.2cm',
                'fo:margin-top' => '0.2cm',
                'fo:margin-bottom' => '0.2cm',
            ],
            [
                'fo:font-family' => self::CODE_FONT,
                'style:font-family-generic' => 'modern',
                'style:font-pitch' => 'fixed',
                'fo:font-size' => '10pt',
            ]
        );

        return $this->paragraph($content, $styleName);
    }

    public function visitText(TextNode $node) : string
    {
        $content = $this->escapeText($node->getText() ?? '');
        if ('' === $content) {
            return '';
        }

        $style     = $node->getStyle();
        $styleName = null !== $style ? $this->textStyle($style) : null;

        if (null === $styleName) {
            return $content;
        }

        return '<text:span text:style-name="'.$styleName.'">'.$content.'</text:span>';
    }

    public function visitLink(LinkNode $node) : string
    {
        $content = $this->renderInline($node->getChildren());
        $url     = $this->sanitizeUrl($node->getUrl());

        // URL absente ou dangereuse : on conserve le texte sans le lien
        if (null === $url) {
            return $content;
        }

        $attributes = ['xlink:type' => 'simple', 'xlink:href' => $url];

        $title = $node->getTitle();
        if (null !== $title && '' !== $title) {
            $attributes['office:title'] = $title;
        }

        if ('_blank' === $node->getTarget()) {
            $attributes['office:target-frame-name'] = '_blank';
            $attributes['xlink:show']               = 'new';
        }

        return '<text:a'.AutomaticStyles::attributes($attributes).'>'.$content.'</text:a>';
    }

    public function visitList(ListNode $node) : string
    {
        $format    = $node->getStyle()->listFormat ?? ListFormat::BULLET;
        $styleName = $this->listStyle($format, false);

        $this->listFormats[]    = $format;
        $this->pendingListStart = ListFormat::NUMBERED === $format && 1 !== $node->getStart() ? $node->getStart() : null;

        $items = '';
        foreach ($this->flatten($node->getChildren()) as $child) {
            if ($child instanceof ListItemNode) {
                $items .= $child->accept($this);
            } else {
                // Contenu inattendu directement dans la liste : on l'enveloppe dans un élément
                $items .= '<text:list-item>'.$this->renderBlocks([$child]).'</text:list-item>';
            }
        }

        array_pop($this->listFormats);
        $this->pendingListStart = null;

        if ('' === $items) {
            return '';
        }

        return '<text:list text:style-name="'.$styleName.'">'.$items.'</text:list>';
    }

    public function visitListItem(ListItemNode $node) : string
    {
        $attributes = [];

        if (null !== $this->pendingListStart) {
            $attributes['text:start-value'] = (string) $this->pendingListStart;
            $this->pendingListStart         = null;
        }

        // Les éléments cochés d'une check list utilisent un style de puce différent (☑)
        $format = end($this->listFormats);
        if (ListFormat::CHECK === $format && true === $node->isChecked()) {
            $attributes['text:style-override'] = $this->listStyle(ListFormat::CHECK, true);
        }

        // Le texte de l'élément est regroupé dans un seul paragraphe, les listes imbriquées suivent
        $content = $this->renderBlocks($node->getChildren());

        return '<text:list-item'.AutomaticStyles::attributes($attributes).'>'.$content.'</text:list-item>';
    }

    public function visitImage(ImageNode $node) : string
    {
        $src           = $node->getSrc() ?? '';
        $alt           = $node->getAltText() ?? '';
        $href          = null;
        $intrinsicSize = null;

        if (0 === strncasecmp($src, 'data:', 5)) {
            $embedded = $this->embedDataUri($src);
            if (null !== $embedded) {
                [$href, $intrinsicSize] = $embedded;
            }
        } elseif (preg_match('#^https?://#i', $src)) {
            // Image distante : laissée en lien (non téléchargée, pour éviter les requêtes sortantes)
            $href = $src;
        }

        // Image inutilisable (chemin local, format inconnu…) : on conserve le texte alternatif
        if (null === $href) {
            return $this->escapeText($alt);
        }

        [$width, $height] = $this->imageSize($node, $intrinsicSize);

        $frameStyle = $this->styles->add('graphic', [
            'graphic-properties' => [
                'style:vertical-pos' => 'top',
                'style:vertical-rel' => 'baseline',
                'fo:border' => 'none',
            ],
        ], 'fr');

        $frame = '<draw:frame'.AutomaticStyles::attributes([
            'draw:style-name' => $frameStyle,
            'draw:name' => 'Image'.++$this->imageCounter,
            'text:anchor-type' => 'as-char',
            'svg:width' => $width,
            'svg:height' => $height,
            'draw:z-index' => '0',
        ]).'>';
        $frame .= '<draw:image'.AutomaticStyles::attributes([
            'xlink:href' => $href,
            'xlink:type' => 'simple',
            'xlink:show' => 'embed',
            'xlink:actuate' => 'onLoad',
        ]).'/>';
        if ('' !== $alt) {
            $frame .= '<svg:title>'.AutomaticStyles::escape($alt).'</svg:title>';
        }
        $frame .= '</draw:frame>';

        return $frame;
    }

    public function visitTable(TableNode $node) : string
    {
        $rows = array_values(array_filter(
            $this->flatten($node->getChildren()),
            static fn (NodeInterface $child) : bool => $child instanceof TableRowNode
        ));

        if ([] === $rows) {
            return '';
        }

        [$layout, $columnCount] = $this->computeTableLayout($rows);

        $name                                  = 'Table'.++$this->tableCounter;
        [$columnsXml, $tableWidth, $fullWidth] = $this->renderTableColumns($node, $columnCount);

        $tableStyle = $this->styles->add('table', [
            'table-properties' => [
                'style:width' => self::cm($tableWidth),
                'table:align' => $fullWidth ? 'margins' : 'left',
            ],
        ], 'Tbl');

        $headerRows = '';
        $bodyRows   = '';
        $inHeader   = true;

        foreach ($rows as $index => $row) {
            $rowXml = '<table:table-row>';
            foreach ($layout[$index] as $cell) {
                if ($cell instanceof TableCellNode) {
                    $rowXml .= $cell->accept($this);
                } elseif ('covered' === $cell) {
                    $rowXml .= '<table:covered-table-cell/>';
                } else {
                    // Ligne incomplète : on complète avec des cellules vides
                    $rowXml .= '<table:table-cell table:style-name="'.$this->tableCellStyle('').'" office:value-type="string"><text:p/></table:table-cell>';
                }
            }
            $rowXml .= '</table:table-row>';

            // Les premières lignes entièrement en en-tête sont répétées sur chaque page
            $inHeader = $inHeader && $this->isHeaderRow($row);
            if ($inHeader) {
                $headerRows .= $rowXml;
            } else {
                $bodyRows .= $rowXml;
            }
        }

        if ('' !== $headerRows) {
            $headerRows = '<table:table-header-rows>'.$headerRows.'</table:table-header-rows>';
        }

        return '<table:table table:name="'.$name.'" table:style-name="'.$tableStyle.'">'.$columnsXml.$headerRows.$bodyRows.'</table:table>';
    }

    /**
     * Rendu d'une ligne isolée. Dans un tableau, les lignes sont rendues par visitTable()
     * qui gère les cellules fusionnées.
     */
    public function visitTableRow(TableRowNode $node) : string
    {
        $cells = '';
        foreach ($this->flatten($node->getChildren()) as $child) {
            if ($child instanceof TableCellNode) {
                $cells .= $child->accept($this);
            }
        }

        return '<table:table-row>'.$cells.'</table:table-row>';
    }

    public function visitTableCell(TableCellNode $node) : string
    {
        $wasHeader          = $this->inHeaderCell;
        $this->inHeaderCell = $node->isHeader();
        $content            = $this->renderBlocks($node->getChildren());
        $this->inHeaderCell = $wasHeader;

        // Une cellule ODT doit contenir au moins un paragraphe
        if ('' === $content) {
            $content = '<text:p/>';
        }

        $attributes = [
            'table:style-name' => $this->tableCellStyle($node->getStyle()->backgroundColor ?: ($node->isHeader() ? self::HEADER_CELL_BG : '')),
            'office:value-type' => 'string',
        ];

        $colSpan = $node->getColSpan() ?? 1;
        if ($colSpan > 1) {
            $attributes['table:number-columns-spanned'] = (string) $colSpan;
        }

        $rowSpan = $node->getRowSpan() ?? 1;
        if ($rowSpan > 1) {
            $attributes['table:number-rows-spanned'] = (string) $rowSpan;
        }

        return '<table:table-cell'.AutomaticStyles::attributes($attributes).'>'.$content.'</table:table-cell>';
    }

    public function visitLineBreak(LineBreakNode $node) : string
    {
        return '<text:line-break/>';
    }

    public function visitTab(TabNode $node) : string
    {
        return '<text:tab/>';
    }

    public function visitHorizontalRule(HorizontalRuleNode $node) : string
    {
        $styleName = $this->styles->add('paragraph', [
            'paragraph-properties' => [
                'fo:border-bottom' => '0.5pt solid #b2b2b2',
                'fo:padding-bottom' => '0.05cm',
                'fo:margin-bottom' => '0.2cm',
            ],
        ], 'P');

        return '<text:p text:style-name="'.$styleName.'"/>';
    }

    public function visitPageBreak(PageBreakNode $node) : string
    {
        // En ODT, un page-break doit être dans un paragraphe avec un style qui définit fo:break-before="page"
        $styleName = $this->styles->add('paragraph', [
            'paragraph-properties' => ['fo:break-before' => 'page'],
        ], 'P');

        return '<text:p text:style-name="'.$styleName.'"/>';
    }

    public function visitUnknown(UnknownNode $node) : string
    {
        return $this->renderBlocks($node->getChildren());
    }

    private function reset() : void
    {
        $this->styles           = new AutomaticStyles();
        $this->media            = [];
        $this->tableCounter     = 0;
        $this->imageCounter     = 0;
        $this->inHeaderCell     = false;
        $this->listFormats      = [];
        $this->pendingListStart = null;
    }

    // ---------------------------------------------------------------------
    // Parcours de l'arbre
    // ---------------------------------------------------------------------

    /**
     * Rend une suite de nodes en contexte « bloc » (racine, élément de liste, cellule…).
     * Les nodes inline consécutifs (texte, lien, image…) sont regroupés dans un paragraphe,
     * car ODF interdit du texte directement hors d'un <text:p>.
     *
     * @param array<NodeInterface> $nodes
     */
    private function renderBlocks(array $nodes) : string
    {
        $xml    = '';
        $inline = [];

        foreach ($this->flatten($nodes) as $node) {
            if ($this->isInline($node)) {
                $inline[] = $node;
                continue;
            }

            if ([] !== $inline) {
                $xml .= $this->paragraph($this->renderInline($inline), $this->paragraphStyle(null));
                $inline = [];
            }

            $xml .= $node->accept($this);
        }

        if ([] !== $inline) {
            $xml .= $this->paragraph($this->renderInline($inline), $this->paragraphStyle(null));
        }

        return $xml;
    }

    /**
     * Rend une suite de nodes en contexte « inline » (contenu d'un paragraphe).
     * Un node de type bloc rencontré ici (ce qu'ODF n'autorise pas) est aplati.
     *
     * @param array<NodeInterface> $nodes
     */
    private function renderInline(array $nodes) : string
    {
        $xml = '';

        foreach ($nodes as $node) {
            if ($this->isInline($node)) {
                $xml .= $node->accept($this);
            } elseif ($node instanceof ElementNode) {
                $xml .= $this->renderInline($node->getChildren());
            }
            // Les autres nodes de type bloc sans contenu (saut de page, ligne horizontale) sont ignorés
        }

        return $xml;
    }

    /**
     * Remplace récursivement les nodes inconnus par leurs enfants.
     *
     * @param array<NodeInterface> $nodes
     *
     * @return list<NodeInterface>
     */
    private function flatten(array $nodes) : array
    {
        $result = [];
        foreach ($nodes as $node) {
            if ($node instanceof UnknownNode) {
                array_push($result, ...$this->flatten($node->getChildren()));
            } else {
                $result[] = $node;
            }
        }

        return $result;
    }

    private function isInline(NodeInterface $node) : bool
    {
        return $node instanceof TextNode
            || $node instanceof LinkNode
            || $node instanceof LineBreakNode
            || $node instanceof TabNode
            || $node instanceof ImageNode;
    }

    private function paragraph(string $content, ?string $styleName) : string
    {
        $style = null !== $styleName ? ' text:style-name="'.$styleName.'"' : '';

        if ('' === $content) {
            return '<text:p'.$style.'/>';
        }

        return '<text:p'.$style.'>'.$content.'</text:p>';
    }

    // ---------------------------------------------------------------------
    // Texte
    // ---------------------------------------------------------------------

    /**
     * Échappe le texte pour XML et préserve les espaces, tabulations et retours à la ligne,
     * qu'ODF fusionnerait sinon (règles de traitement des espaces, ODF 1.2 §6.1.2).
     */
    private function escapeText(string $text) : string
    {
        $tokens = preg_split('/(\r\n|\r|\n|\t| +)/', $text, -1, \PREG_SPLIT_DELIM_CAPTURE | \PREG_SPLIT_NO_EMPTY);
        if (false === $tokens) {
            return AutomaticStyles::escape($text);
        }

        $xml        = '';
        $afterBreak = true; // début de texte : un espace serait supprimé par ODF

        foreach ($tokens as $token) {
            if ("\t" === $token) {
                $xml .= '<text:tab/>';
                $afterBreak = true;
            } elseif ("\n" === $token || "\r" === $token || "\r\n" === $token) {
                $xml .= '<text:line-break/>';
                $afterBreak = true;
            } elseif (' ' === $token[0]) {
                $count = mb_strlen($token);
                if ($afterBreak) {
                    $xml .= self::spaces($count);
                } else {
                    $xml .= ' '.($count > 1 ? self::spaces($count - 1) : '');
                }
                $afterBreak = false;
            } else {
                $xml .= AutomaticStyles::escape($token);
                $afterBreak = false;
            }
        }

        return $xml;
    }

    private static function spaces(int $count) : string
    {
        return 1 === $count ? '<text:s/>' : '<text:s text:c="'.$count.'"/>';
    }

    /**
     * Génère (ou réutilise) un style automatique de texte. Retourne null si aucun formatage.
     */
    private function textStyle(Style $style) : ?string
    {
        $properties = [];
        $background = '';

        foreach ($style->textFormats ?? [] as $format) {
            switch ($format) {
                case TextFormat::BOLD:
                    $properties['fo:font-weight']            = 'bold';
                    $properties['style:font-weight-asian']   = 'bold';
                    $properties['style:font-weight-complex'] = 'bold';
                    break;
                case TextFormat::ITALIC:
                    $properties['fo:font-style']            = 'italic';
                    $properties['style:font-style-asian']   = 'italic';
                    $properties['style:font-style-complex'] = 'italic';
                    break;
                case TextFormat::UNDERLINE:
                    $properties['style:text-underline-style'] = 'solid';
                    $properties['style:text-underline-width'] = 'auto';
                    $properties['style:text-underline-color'] = 'font-color';
                    break;
                case TextFormat::STRIKETHROUGH:
                    $properties['style:text-line-through-style'] = 'solid';
                    $properties['style:text-line-through-type']  = 'single';
                    break;
                case TextFormat::CODE:
                    $properties['fo:font-family']            = self::CODE_FONT;
                    $properties['style:font-family-generic'] = 'modern';
                    $properties['style:font-pitch']          = 'fixed';
                    $background                              = self::CODE_BACKGROUND;
                    break;
                case TextFormat::SUBSCRIPT:
                    $properties['style:text-position'] = 'sub 58%';
                    break;
                case TextFormat::SUPERSCRIPT:
                    $properties['style:text-position'] = 'super 58%';
                    break;
                case TextFormat::HIGHLIGHT:
                    $background = self::HIGHLIGHT_COLOR;
                    break;
            }
        }

        if ('' !== $style->color) {
            $properties['fo:color'] = $style->color;
        }

        if ('' !== $style->backgroundColor) {
            $background = $style->backgroundColor;
        }
        if ('' !== $background) {
            $properties['fo:background-color'] = $background;
        }

        if ('' !== $style->fontSize) {
            $properties['fo:font-size'] = $style->fontSize;
        }

        if ('' !== $style->fontFamily) {
            $properties['fo:font-family'] = str_contains($style->fontFamily, ' ') ? "'".$style->fontFamily."'" : $style->fontFamily;
        }

        if ([] === $properties) {
            return null;
        }

        return $this->styles->add('text', ['text-properties' => $properties], 'T');
    }

    /**
     * Génère (ou réutilise) un style automatique de paragraphe à partir du style Lexical
     * et de propriétés supplémentaires. Retourne null si aucune propriété.
     *
     * @param array<string, string> $paragraphProperties
     * @param array<string, string> $textProperties
     * @param float                 $baseMarginCm        Marge gauche ajoutée à l'indentation
     */
    private function paragraphStyle(?Style $style, array $paragraphProperties = [], array $textProperties = [], float $baseMarginCm = 0.0) : ?string
    {
        $marginCm = $baseMarginCm;

        if (null !== $style) {
            if (null !== $style->alignment) {
                $paragraphProperties['fo:text-align'] = $style->alignment->value;
            }
            if ('' !== $style->backgroundColor) {
                $paragraphProperties['fo:background-color'] = $style->backgroundColor;
            }
            if ('rtl' === $style->direction) {
                $paragraphProperties['style:writing-mode'] = 'rl-tb';
            }
            $marginCm += $style->indent * self::INDENT_CM;
        }

        if ($marginCm > 0) {
            $paragraphProperties['fo:margin-left'] = self::cm($marginCm);
        }

        if ($this->inHeaderCell && !isset($textProperties['fo:font-weight'])) {
            $textProperties['fo:font-weight'] = 'bold';
        }

        if ([] === $paragraphProperties && [] === $textProperties) {
            return null;
        }

        return $this->styles->add('paragraph', [
            'paragraph-properties' => $paragraphProperties,
            'text-properties' => $textProperties,
        ], 'P');
    }

    /**
     * Supprime les URL dont le schéma n'est pas autorisé (javascript:, vnd.sun.star.script:, file:…),
     * qui pourraient exécuter du code ou accéder à des fichiers locaux à l'ouverture du lien.
     */
    private function sanitizeUrl(?string $url) : ?string
    {
        if (null === $url) {
            return null;
        }

        $url = trim($url);
        if ('' === $url) {
            return null;
        }

        // Les caractères de contrôle et espaces sont ignorés par certains lecteurs ("java\tscript:")
        $probe = (string) preg_replace('/[\x00-\x20]+/', '', $url);
        if (preg_match('/^([a-z][a-z0-9+.\-]*):/i', $probe, $m)) {
            return \in_array(mb_strtolower($m[1]), self::ALLOWED_URL_SCHEMES, true) ? $url : null;
        }

        // URL relative ou ancre
        return $url;
    }

    // ---------------------------------------------------------------------
    // Listes
    // ---------------------------------------------------------------------

    private function listStyle(ListFormat $format, bool $checked) : string
    {
        $key = 'list:'.$format->value.($checked ? ':checked' : '');

        return $this->styles->addCustom($key, 'L', static function (string $name) use ($format, $checked) : string {
            $bullets = ['•', '◦', '▪'];
            $numbers = ['1', 'a', 'i'];

            $xml = '<text:list-style style:name="'.$name.'">';
            for ($level = 1; $level <= self::LIST_LEVELS; ++$level) {
                $indent     = 0.635 * ($level + 1);
                $properties = '<style:list-level-properties text:list-level-position-and-space-mode="label-alignment">'
                    .'<style:list-level-label-alignment text:label-followed-by="listtab" text:list-tab-stop-position="'.self::cm($indent).'" fo:text-indent="-0.635cm" fo:margin-left="'.self::cm($indent).'"/>'
                    .'</style:list-level-properties>';

                if (ListFormat::NUMBERED === $format) {
                    $xml .= '<text:list-level-style-number text:level="'.$level.'" style:num-suffix="." style:num-format="'.$numbers[($level - 1) % 3].'">'
                        .$properties
                        .'</text:list-level-style-number>';
                } else {
                    $char = match (true) {
                        ListFormat::CHECK === $format && $checked => '☑',
                        ListFormat::CHECK === $format => '☐',
                        default => $bullets[($level - 1) % 3],
                    };
                    $xml .= '<text:list-level-style-bullet text:level="'.$level.'" text:bullet-char="'.$char.'">'
                        .$properties
                        .'</text:list-level-style-bullet>';
                }
            }

            return $xml.'</text:list-style>';
        });
    }

    // ---------------------------------------------------------------------
    // Tableaux
    // ---------------------------------------------------------------------

    /**
     * Place les cellules dans une grille en tenant compte des fusions (colSpan / rowSpan).
     * Comme en HTML, Lexical n'inclut pas les cellules recouvertes ; ODF exige en revanche
     * un <table:covered-table-cell/> à chaque position recouverte.
     *
     * @param list<TableRowNode> $rows
     *
     * @return array{0: list<list<TableCellNode|'covered'|'empty'>>, 1: int}
     */
    private function computeTableLayout(array $rows) : array
    {
        $rowCount = \count($rows);
        /** @var array<int, array<int, true>> $occupied */
        $occupied    = [];
        $layout      = [];
        $columnCount = 1;

        foreach ($rows as $r => $row) {
            $items  = [];
            $column = 0;

            foreach ($this->flatten($row->getChildren()) as $cell) {
                if (!$cell instanceof TableCellNode) {
                    continue;
                }

                while (isset($occupied[$r][$column])) {
                    $items[] = 'covered';
                    ++$column;
                }

                $colSpan = $cell->getColSpan() ?? 1;
                $rowSpan = min($cell->getRowSpan() ?? 1, $rowCount - $r);

                for ($dr = 0; $dr < $rowSpan; ++$dr) {
                    for ($dc = 0; $dc < $colSpan; ++$dc) {
                        if (0 !== $dr || 0 !== $dc) {
                            $occupied[$r + $dr][$column + $dc] = true;
                        }
                    }
                }

                $items[] = $cell;
                ++$column;
            }

            // Positions recouvertes en fin de ligne
            while (isset($occupied[$r][$column])) {
                $items[] = 'covered';
                ++$column;
            }

            $layout[$r]  = $items;
            $columnCount = max($columnCount, \count($items), ...array_map(static fn (int $c) : int => $c + 1, array_keys($occupied[$r] ?? [])));
        }

        // Toutes les lignes doivent avoir le même nombre de colonnes
        foreach ($layout as $r => &$items) {
            for ($column = \count($items); $column < $columnCount; ++$column) {
                $items[] = isset($occupied[$r][$column]) ? 'covered' : 'empty';
            }
        }
        unset($items);

        return [$layout, $columnCount];
    }

    /**
     * Génère les <table:table-column> avec les largeurs Lexical (colWidths) si disponibles,
     * sinon des colonnes de largeur égale sur toute la largeur de la page.
     *
     * @return array{0: string, 1: float, 2: bool} XML des colonnes, largeur du tableau en cm, tableau pleine largeur
     */
    private function renderTableColumns(TableNode $node, int $columnCount) : array
    {
        $widthsPx = $node->getColWidths();

        if (\count($widthsPx) === $columnCount) {
            $widths = array_map(static fn (int $px) : float => $px * self::PX_TO_CM, $widthsPx);
            $total  = array_sum($widths);
            if ($total > self::PAGE_WIDTH_CM) {
                $widths = array_map(static fn (float $w) : float => $w * self::PAGE_WIDTH_CM / $total, $widths);
                $total  = self::PAGE_WIDTH_CM;
            }
            $fullWidth = $total >= self::PAGE_WIDTH_CM;
        } else {
            $widths    = array_fill(0, $columnCount, self::PAGE_WIDTH_CM / $columnCount);
            $total     = self::PAGE_WIDTH_CM;
            $fullWidth = true;
        }

        // Regroupe les colonnes consécutives de même largeur
        $xml      = '';
        $previous = null;
        $repeat   = 0;
        foreach ($widths as $width) {
            $style = $this->styles->add('table-column', [
                'table-column-properties' => ['style:column-width' => self::cm($width)],
            ], 'Col');
            if ($style === $previous) {
                ++$repeat;
                continue;
            }
            if (null !== $previous) {
                $xml .= self::tableColumn($previous, $repeat);
            }
            $previous = $style;
            $repeat   = 1;
        }
        if (null !== $previous) {
            $xml .= self::tableColumn($previous, $repeat);
        }

        return [$xml, $total, $fullWidth];
    }

    private static function tableColumn(string $style, int $repeat) : string
    {
        $repeated = $repeat > 1 ? ' table:number-columns-repeated="'.$repeat.'"' : '';

        return '<table:table-column table:style-name="'.$style.'"'.$repeated.'/>';
    }

    private function tableCellStyle(string $backgroundColor) : string
    {
        $properties = [
            'fo:padding' => '0.097cm',
            'fo:border' => '0.5pt solid #000000',
        ];

        if ('' !== $backgroundColor) {
            $properties['fo:background-color'] = $backgroundColor;
        }

        return $this->styles->add('table-cell', ['table-cell-properties' => $properties], 'Cell');
    }

    private function isHeaderRow(TableRowNode $row) : bool
    {
        $hasCell = false;
        foreach ($this->flatten($row->getChildren()) as $cell) {
            if ($cell instanceof TableCellNode) {
                if (!$cell->isRowHeader()) {
                    return false;
                }
                $hasCell = true;
            }
        }

        return $hasCell;
    }

    // ---------------------------------------------------------------------
    // Images
    // ---------------------------------------------------------------------

    /**
     * Décode une image "data:" et l'enregistre dans les médias à embarquer.
     *
     * @return array{0: string, 1: ?array{0: int, 1: int}}|null Chemin dans le paquet et dimensions intrinsèques
     */
    private function embedDataUri(string $src) : ?array
    {
        $comma = mb_strpos($src, ',');
        if (false === $comma) {
            return null;
        }

        $meta     = explode(';', mb_strtolower(mb_substr($src, 5, $comma - 5)));
        $mimeType = trim($meta[0]);
        $ext      = self::IMAGE_EXTENSIONS[$mimeType] ?? null;
        if (null === $ext) {
            return null;
        }

        $payload = mb_substr($src, $comma + 1);
        $content = \in_array('base64', $meta, true)
            ? base64_decode((string) preg_replace('/\s+/', '', $payload), true)
            : rawurldecode($payload);

        if (false === $content || '' === $content) {
            return null;
        }

        // Nom basé sur le contenu : une image répétée n'est stockée qu'une fois
        $path               = 'Pictures/'.sha1($content).'.'.$ext;
        $this->media[$path] = ['content' => $content, 'mimeType' => 'image/jpg' === $mimeType ? 'image/jpeg' : $mimeType];

        $size = 'svg' !== $ext ? @getimagesizefromstring($content) : false;
        $size = false !== $size && $size[0] > 0 && $size[1] > 0 ? [$size[0], $size[1]] : null;

        return [$path, $size];
    }

    /**
     * Calcule la taille de l'image en cm, en conservant les proportions et en la limitant
     * à la largeur de la page (ou au maxWidth Lexical).
     *
     * @param ?array{0: int, 1: int} $intrinsicSize
     *
     * @return array{0: string, 1: string}
     */
    private function imageSize(ImageNode $node, ?array $intrinsicSize) : array
    {
        $width  = $node->getWidth();
        $height = $node->getHeight();

        if (null !== $intrinsicSize) {
            [$iw, $ih] = $intrinsicSize;
            if (null === $width && null === $height) {
                $width  = $iw;
                $height = $ih;
            } elseif (null === $height) {
                $height = (int) round($width * $ih / $iw);
            } elseif (null === $width) {
                $width = (int) round($height * $iw / $ih);
            }
        }

        // Dimensions inconnues (image distante sans taille) : format 4/3 par défaut
        $width ??= null !== $height ? (int) round($height * 4 / 3) : 400;
        $height ??= (int) round($width * 3 / 4);

        $maxWidthCm = self::PAGE_WIDTH_CM;
        $maxWidth   = $node->getMaxWidth();
        if (null !== $maxWidth) {
            $maxWidthCm = min($maxWidthCm, $maxWidth * self::PX_TO_CM);
        }

        $widthCm  = $width * self::PX_TO_CM;
        $heightCm = $height * self::PX_TO_CM;
        if ($widthCm > $maxWidthCm) {
            $heightCm *= $maxWidthCm / $widthCm;
            $widthCm = $maxWidthCm;
        }

        return [self::cm($widthCm), self::cm($heightCm)];
    }

    private static function cm(float $value) : string
    {
        return rtrim(rtrim(number_format($value, 3, '.', ''), '0'), '.').'cm';
    }
}
