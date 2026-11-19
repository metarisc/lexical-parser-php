# Lexical to ODT Converter

Un convertisseur PHP qui transforme du contenu au format [Lexical](https://lexical.dev/) (JSON AST) en documents OpenDocument Text (ODT).

## Description

Ce projet permet de convertir des structures de données JSON générées par l'éditeur Lexical en documents ODT professionnels. Il parse l'arbre syntaxique abstrait (AST) de Lexical et génère le XML ODT correspondant en respectant les spécifications OpenDocument Format (ODF). Le XML produit est validé par le schéma RelaxNG officiel ODF 1.3.

### Fonctionnalités

- **Paragraphes** avec alignement (gauche, centre, droite, justifié, start/end), indentation, sens d'écriture (RTL) et couleur de fond
- **Titres** (headings) de niveau 1 à 6
- **Formatage de texte** : gras, italique, souligné, barré, code, exposant, indice, surlignage
- **Styles inline** : couleur de texte, couleur de fond, taille et famille de police (`rgb()`, `#rgb`, `#rrggbb`, couleurs nommées)
- **Espaces, tabulations et retours à la ligne** préservés
- **Liens hypertextes** (`link` et `autolink`), avec ouverture dans une nouvelle fenêtre ; les schémas dangereux (`javascript:`, macros LibreOffice…) sont supprimés
- **Listes** à puces, numérotées (avec numéro de départ) et cases à cocher, imbriquées sur 10 niveaux
- **Tableaux** avec cellules fusionnées (lignes et colonnes), largeurs de colonnes, lignes d'en-tête répétées sur chaque page et couleur de fond des cellules
- **Images** : les images `data:` sont embarquées dans le document (dossier `Pictures/`), les images distantes restent en lien ; taille conservée et limitée à la largeur de page
- **Citations**, **blocs de code**, **lignes horizontales**
- **Sauts de ligne** et **sauts de page**
- **Nœuds inconnus** (plugins, nœuds personnalisés) : leur contenu est conservé

## Installation

```bash
composer require metarisc-odt/lexical-parser
```

PHP 8.2 minimum, avec les extensions `dom`, `libxml` et `mbstring`.

## Utilisation

### Générer un document ODT complet

```php
use Metarisc\LexicalParser\Converter\Converter;

$json      = $editor->getEditorState()->toJSON(); // JSON Lexical : {"root": {...}}
$converter = new Converter();

// Document vierge (A4, marges de 2cm)
$converter->convertToOdtFile($json, 'document.odt');

// À partir d'un modèle : ses styles, en-têtes, pieds de page et sa mise en page sont conservés,
// son contenu est remplacé
$converter->convertToOdtFile($json, 'document.odt', 'modele.odt');

// Ou récupérer le contenu binaire (pour une réponse HTTP, par exemple)
$odt = $converter->convertToOdt($json, 'modele.odt');
```

### Obtenir uniquement le fragment XML

```php
$xml = (new Converter())->convert($json, ['output_format' => 'odt']);
// "<office:automatic-styles>…</office:automatic-styles><office:body>…</office:body>"
```

Ce fragment est à placer dans le `<office:document-content>` d'un `content.xml`. Les images embarquées n'y figurent pas : utilisez `convertToOdt()` pour les inclure.

### Utilisation avancée

```php
use Metarisc\LexicalParser\Parser\LexicalParser;
use Metarisc\LexicalParser\Renderer\OdtRenderer;
use Metarisc\LexicalParser\Document\OdtDocument;

$root     = (new LexicalParser())->parse($json); // Arbre de nodes PHP typés
$renderer = new OdtRenderer();
$fragment = $root->accept($renderer);

OdtDocument::fromTemplate('modele.odt')
    ->setContent($fragment, $renderer->getMedia())
    ->save('document.odt');
```

Un exemple exécutable est disponible dans [examples/convert.php](examples/convert.php) :

```bash
php examples/convert.php tests/fixtures/full.json sortie.odt tests/fixtures/template.odt
```

## Composants

#### 1. **Converter** (`src/Converter/`)
- Point d'entrée principal de l'application
- Orchestre le parsing, le rendu et l'assemblage du document

#### 2. **Parser** (`src/Parser/`)
- **LexicalParser** : Parse le JSON Lexical et construit un arbre de nodes PHP typés
- Accepte `{"root": …}` et `{"editorState": {"root": …}}`
- Les types inconnus deviennent des `UnknownNode` (rendus de façon transparente) ou des `TextNode` s'ils portent du texte (`hashtag`, `mention`…)

#### 3. **Nodes** (`src/Nodes/`)
Représentation objet de l'AST Lexical :
- `RootNode` : Nœud racine du document
- `ParagraphNode`, `HeadingNode`, `QuoteNode`, `CodeNode` : Blocs de texte
- `TextNode`, `LinkNode` : Texte avec formatage et liens
- `ListNode` / `ListItemNode` : Listes et éléments de liste
- `TableNode` / `TableRowNode` / `TableCellNode` : Tableaux
- `ImageNode` : Images
- `LineBreakNode`, `TabNode`, `PageBreakNode`, `HorizontalRuleNode`
- `UnknownNode` : Nœud non pris en charge (seuls ses enfants sont rendus)

#### 4. **Renderer** (`src/Renderer/`)
- **OdtRenderer** : Implémente le pattern Visitor
- Traverse l'arbre de nodes et génère le XML ODT correspondant
- Regroupe le contenu inline dans des paragraphes (ODF interdit du texte hors `<text:p>`)
- Gère la création et la déduplication des styles automatiques ODT (`Odt/AutomaticStyles`)

#### 5. **Document** (`src/Document/`)
- **OdtDocument** : Assemble le paquet ODT (zip) à partir d'un modèle ou d'un document vierge
- Remplace le contenu, embarque les images et met à jour le manifest

## Structure du code

```
src/
├── Converter/
│   ├── Converter.php            # Convertisseur principal
│   └── ConverterInterface.php
├── Document/
│   └── OdtDocument.php          # Paquet ODT (zip, manifest, images)
├── Parser/
│   ├── LexicalParser.php        # Parser JSON → Nodes
│   └── ParserInterface.php
├── Renderer/
│   ├── OdtRenderer.php          # Visitor Nodes → XML ODT
│   ├── RendererInterface.php
│   └── Odt/
│       └── AutomaticStyles.php  # Registre des styles automatiques
└── Nodes/
    ├── NodeInterface.php        # Interface commune
    ├── RootNode.php
    ├── LineBreakNode.php
    ├── PageBreakNode.php
    ├── TabNode.php
    ├── HorizontalRuleNode.php
    ├── Element/                 # Nœuds de type élément
    │   ├── ElementNode.php
    │   ├── ParagraphNode.php
    │   ├── HeadingNode.php
    │   ├── QuoteNode.php
    │   ├── CodeNode.php
    │   ├── ImageNode.php
    │   ├── UnknownNode.php
    │   ├── Text/
    │   │   ├── TextNode.php
    │   │   └── LinkNode.php
    │   ├── List/
    │   │   ├── ListNode.php
    │   │   └── ListItemNode.php
    │   └── Table/
    │       ├── TableNode.php
    │       ├── TableRowNode.php
    │       └── TableCellNode.php
    └── Styles/                  # Classes de gestion des styles
        ├── Style.php
        ├── Color.php
        ├── Alignment.php
        ├── ListFormat.php
        └── TextFormat.php
```

## Développement

```bash
composer test      # Tests PHPUnit
composer analyze   # Analyse statique (Psalm)
composer fix-cs    # Formatage du code
```

Les fixtures de test se trouvent dans `tests/fixtures/` (`full.json` couvre l'ensemble des types de nœuds pris en charge).
