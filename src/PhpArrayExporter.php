<?php

namespace TranslationsClient;

/**
 * Renders a translation array as the body of a PHP lang file.
 *
 * The output is source code, so every key and every value has to be a valid PHP
 * literal. Getting this wrong is expensive: a mis-quoted key produces a file that
 * cannot be parsed at all, and a mis-escaped value silently ships a wrong string
 * to every page that renders it.
 */
class PhpArrayExporter
{
    /**
     * Export the array as short-array PHP source, indented from the given depth.
     */
    public function export(array $data, int $depth = 0): string
    {
        $indent = str_repeat('    ', $depth);
        $innerIndent = str_repeat('    ', $depth + 1);
        $lines = ['['];

        foreach ($data as $key => $value) {
            $exportedKey = is_int($key) ? (string) $key : $this->exportString((string) $key);

            $exportedValue = is_array($value)
                ? $this->export($value, $depth + 1)
                : $this->exportValue($value);

            $lines[] = "{$innerIndent}{$exportedKey} => {$exportedValue},";
        }

        $lines[] = "{$indent}]";

        return implode("\n", $lines);
    }

    /**
     * Quote a string for a single-quoted PHP literal.
     *
     * Only the backslash and the single quote are special inside single quotes.
     * addslashes() also escapes the double quote, which is not special there — the
     * backslash it adds is not consumed by the parser and survives into the
     * translation, so `class="btn"` would reach the page as `class=\"btn\"`.
     */
    private function exportString(string $value): string
    {
        return "'".strtr($value, ['\\' => '\\\\', "'" => "\\'"])."'";
    }

    /**
     * Keep non-string scalars as themselves rather than stringifying them, so a
     * boolean stays a boolean instead of turning into '1' or ''.
     */
    private function exportValue(mixed $value): string
    {
        if ($value === null || is_bool($value) || is_int($value) || is_float($value)) {
            return var_export($value, true);
        }

        return $this->exportString((string) $value);
    }
}
