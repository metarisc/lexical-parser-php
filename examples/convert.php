<?php

/**
 * Exemple : convertit un JSON Lexical en document ODT.
 *
 * Usage : php examples/convert.php [input.json] [output.odt] [template.odt]
 *
 * Sans argument, convertit tests/fixtures/full.json avec le modèle tests/fixtures/template.odt.
 */

require __DIR__.'/../vendor/autoload.php';

use Metarisc\LexicalParser\Converter\Converter;

$input    = $argv[1] ?? __DIR__.'/../tests/fixtures/full.json';
$output   = $argv[2] ?? __DIR__.'/output.odt';
$template = $argv[3] ?? __DIR__.'/../tests/fixtures/template.odt';

$json = file_get_contents($input);
if (false === $json) {
    fwrite(\STDERR, "Fichier introuvable : {$input}\n");
    exit(1);
}

(new Converter())->convertToOdtFile($json, $output, $template);

echo "Document généré : {$output}\n";
