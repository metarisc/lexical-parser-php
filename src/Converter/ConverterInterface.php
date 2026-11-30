<?php

namespace Metarisc\LexicalParser\Converter;

interface ConverterInterface
{
    /**
     * @param array{output_format?: string} $config
     */
    public function convert(string $json_ast, array $config = []) : string;
}
