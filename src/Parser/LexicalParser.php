<?php

namespace Metarisc\LexicalParser\Parser;

use Metarisc\LexicalParser\Nodes\TabNode;
use Metarisc\LexicalParser\Nodes\RootNode;
use Metarisc\LexicalParser\Nodes\LineBreakNode;
use Metarisc\LexicalParser\Nodes\NodeInterface;
use Metarisc\LexicalParser\Nodes\PageBreakNode;
use Metarisc\LexicalParser\Nodes\Element\CodeNode;
use Metarisc\LexicalParser\Nodes\Element\ImageNode;
use Metarisc\LexicalParser\Nodes\Element\QuoteNode;
use Metarisc\LexicalParser\Nodes\HorizontalRuleNode;
use Metarisc\LexicalParser\Nodes\Element\ElementNode;
use Metarisc\LexicalParser\Nodes\Element\HeadingNode;
use Metarisc\LexicalParser\Nodes\Element\UnknownNode;
use Metarisc\LexicalParser\Renderer\RendererInterface;
use Metarisc\LexicalParser\Nodes\Element\List\ListNode;
use Metarisc\LexicalParser\Nodes\Element\ParagraphNode;
use Metarisc\LexicalParser\Nodes\Element\Text\LinkNode;
use Metarisc\LexicalParser\Nodes\Element\Text\TextNode;
use Metarisc\LexicalParser\Nodes\Element\Table\TableNode;
use Metarisc\LexicalParser\Nodes\Element\List\ListItemNode;
use Metarisc\LexicalParser\Nodes\Element\Table\TableRowNode;
use Metarisc\LexicalParser\Nodes\Element\Table\TableCellNode;

/**
 * Parser pour convertir du JSON Lexical en arbre de Nodes PHP
 * et les parcourir avec un Visitor.
 */
final class LexicalParser implements ParserInterface
{
    /** Profondeur maximale de l'arbre, pour éviter un débordement de pile sur un JSON malveillant */
    private const MAX_DEPTH = 256;

    private ?RendererInterface $renderer = null;

    public function setRenderer(RendererInterface $renderer) : void
    {
        $this->renderer = $renderer;
    }

    /**
     * Parse un JSON et le parcourt avec le visitor.
     * Une fois parcouru, on retourne le résultat du rendu.
     *
     * @param string $json Le JSON Lexical
     *
     * @throws \LogicException           Si aucun renderer n'a été défini
     * @throws \InvalidArgumentException Si le JSON est invalide
     */
    public function parseAndRender(string $json) : string
    {
        if (null === $this->renderer) {
            throw new \LogicException('Aucun renderer défini : appelez setRenderer() avant parseAndRender().');
        }

        return $this->parse($json)->accept($this->renderer);
    }

    /**
     * Parse un JSON Lexical complet (éditeur sérialisé) et retourne le RootNode.
     *
     * Accepte aussi bien {"root": {...}} que {"editorState": {"root": {...}}}.
     *
     * @param string $json Le JSON Lexical complet
     *
     * @return RootNode Le node racine
     *
     * @throws \InvalidArgumentException Si le JSON est invalide
     */
    public function parse(string $json) : RootNode
    {
        try {
            $data = json_decode($json, true, self::MAX_DEPTH * 2 + 8, \JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new \InvalidArgumentException('JSON Lexical invalide : '.$e->getMessage(), 0, $e);
        }

        if (\is_array($data) && isset($data['editorState']) && \is_array($data['editorState'])) {
            $data = $data['editorState'];
        }

        if (!\is_array($data) || !isset($data['root']) || !\is_array($data['root'])) {
            throw new \InvalidArgumentException('Le JSON doit contenir un objet "root"');
        }

        $rootNode = $this->createFromArray($data['root'], 0);

        if (!$rootNode instanceof RootNode) {
            throw new \InvalidArgumentException('Le noeud racine doit être de type "root"');
        }

        return $rootNode;
    }

    /**
     * Crée un Node à partir d'un tableau de données JSON.
     *
     * @param array $data Les données du node provenant du JSON Lexical
     *
     * @return NodeInterface Le node créé
     *
     * @throws \InvalidArgumentException Si le node est mal formé
     */
    private function createFromArray(array $data, int $depth) : NodeInterface
    {
        if ($depth > self::MAX_DEPTH) {
            throw new \InvalidArgumentException('Arbre Lexical trop profond (> '.self::MAX_DEPTH.' niveaux)');
        }

        if (!isset($data['type']) || !\is_string($data['type'])) {
            throw new \InvalidArgumentException('Le champ "type" est obligatoire pour créer un node');
        }

        $type = $data['type'];

        // Créer le node approprié selon le type
        $node = match ($type) {
            'root' => new RootNode(),
            'paragraph' => new ParagraphNode($data),
            'heading' => new HeadingNode($data),
            'quote' => new QuoteNode($data),
            'code' => new CodeNode($data),
            // Les nœuds "code-highlight", "hashtag", "mention", "emoji"… sont des TextNode spécialisés
            'text', 'code-highlight' => new TextNode($data),
            'link', 'autolink' => new LinkNode($data),
            'list' => new ListNode($data),
            'listitem' => new ListItemNode($data),
            'table' => new TableNode($data),
            'tablerow' => new TableRowNode($data),
            'tablecell' => new TableCellNode($data),
            'image' => new ImageNode($data),
            'linebreak' => new LineBreakNode(),
            'tab' => new TabNode(),
            'horizontalrule' => new HorizontalRuleNode(),
            'page-break', 'pagebreak' => new PageBreakNode(),
            default => $this->createUnknown($type, $data),
        };

        // Traiter récursivement les enfants si présents
        if ($node instanceof ElementNode && isset($data['children']) && \is_array($data['children'])) {
            $children = [];
            foreach ($data['children'] as $childData) {
                if (\is_array($childData)) {
                    $children[] = $this->createFromArray($childData, $depth + 1);
                }
            }
            $node->setChildren($children);
        }

        return $node;
    }

    /**
     * Les nœuds inconnus porteurs de texte (hashtag, mention, keyword…) étendent TextNode
     * côté Lexical : on conserve leur texte. Les autres sont rendus de façon transparente.
     */
    private function createUnknown(string $type, array $data) : NodeInterface
    {
        if (isset($data['text']) && \is_string($data['text']) && !isset($data['children'])) {
            return new TextNode($data);
        }

        return new UnknownNode($type, $data);
    }
}
