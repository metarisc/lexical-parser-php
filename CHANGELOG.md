# Changelog

## [Non publié]

### Ajouté
- `Converter::convertToOdt()` et `Converter::convertToOdtFile()` : génèrent un document ODT complet, à partir d'un modèle ou d'un document vierge.
- `Document\OdtDocument` : assemblage du paquet ODT (content.xml, images, manifest).
- `LexicalParser::parse()` : retourne l'arbre de nodes sans le rendre ; accepte aussi `{"editorState": {...}}`.
- Formats de texte code, indice, exposant et surlignage (flags Lexical 16, 32, 64, 128).
- Styles inline `font-size` et `font-family`, normalisation des couleurs CSS (`rgb()`, `rgba()`, `#rgb`, couleurs nommées).
- Nodes `quote`, `code` (et `code-highlight`), `tab`, `horizontalrule`, `autolink`.
- Nodes inconnus rendus de façon transparente (`UnknownNode`) au lieu d'être remplacés par un paragraphe vide.
- Titres h5 et h6, indentation et sens d'écriture (RTL) des paragraphes, alignements `start` / `end` et format d'alignement numérique (anciennes versions de Lexical).
- Listes : 10 niveaux d'imbrication, numéro de départ (`start`), puce ☑ pour les éléments cochés.
- Tableaux : largeurs de colonnes (`colWidths`), lignes d'en-tête répétées (`table:table-header-rows`), en-têtes en gras sur fond gris.
- Images `data:` embarquées dans le document (`Pictures/`), taille limitée à la largeur de page.
- Tests PHPUnit et exemple `examples/convert.php`.

### Corrigé
- Un nœud de type inconnu dans un paragraphe produisait un `<text:p>` imbriqué dans un `<text:p>` (XML ODT invalide) et son contenu était perdu.
- Les éléments de liste créaient un paragraphe par fragment de texte et perdaient le formatage (gras, liens…) ; un lien dans un élément de liste produisait un XML invalide.
- Images : attribut `text:anchor` invalide (remplacé par `text:anchor-type`), dimensions sans unité, image non embarquée dans le paquet.
- Images : `width: "inherit"` (valeur par défaut de Lexical) provoquait une erreur de type.
- Tableaux : nom `Table1` identique pour tous les tableaux, styles `Table1.*` non définis, cellules recouvertes (`table:covered-table-cell`) manquantes pour les fusions, nombre de colonnes ne tenant pas compte des `colSpan`.
- Titres limités au niveau 4 ; les titres sans alignement n'avaient pas de mise en forme.
- Les espaces multiples, tabulations et retours à la ligne dans le texte étaient fusionnés.
- Les caractères de contrôle dans le texte rendaient le document illisible.
- Les couleurs au format `rgb()` étaient écrites telles quelles (invalides en ODF).
- `ListItemNode::$isChecked` était typé `?string` alors que Lexical fournit un booléen.
- Un `TextNode` contenant une clé `children` provoquait une erreur fatale.

### Sécurité
- Les liens dont le schéma n'est pas autorisé (`javascript:`, `vnd.sun.star.script:`, `file:`…) sont supprimés, le texte est conservé.
- Les images dont la source n'est ni `data:` ni `http(s)` (ex: `file:///etc/passwd`) sont remplacées par leur texte alternatif.
- Profondeur de l'arbre JSON limitée à 256 niveaux.

### Changements incompatibles
- La classe `Metarisc\LexicalParser\Odt` est supprimée (elle étendait `ZipFile` sans l'initialiser) ; utilisez `Document\OdtDocument`.
- `OdtRenderer::getAutomaticStyles()` est supprimée.
- `RendererInterface` comporte de nouvelles méthodes : `visitQuote`, `visitCode`, `visitTab`, `visitHorizontalRule`, `visitUnknown`.
- `ParserInterface` comporte une nouvelle méthode `parse()`.
- `ListItemNode::isChecked()` retourne `?bool` au lieu de `?string`.
- Les noms des styles automatiques générés changent (`P1`, `T1`, `Cell1`… au lieu de `PA0`, `TE0`, `TC0`).
- PHP 8.2 minimum est désormais déclaré dans `composer.json`.
