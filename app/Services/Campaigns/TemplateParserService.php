<?php

namespace App\Services\Campaigns;

class TemplateParserService
{
    /**
     * Parse template by resolving Spintax first, then resolving variables with fallback support.
     *
     * Example:
     *   Template: "{Hi|Hello|Hey} {{first_name | there}}, I saw {{company | your company}}."
     *   Variables: ['first_name' => 'John', 'company' => null]
     *   Result: "Hello John, I saw your company."
     */
    public function parse(string $template, array $variables = [], bool $escapeHtml = false): string
    {
        // 1. Mask variable brackets {{ and }} so Spintax parser does not touch them
        $masked = str_replace(
            ['{{', '}}'],
            ['___VAR_OPEN___', '___VAR_CLOSE___'],
            $template
        );

        // 2. Resolve Spintax (including nested)
        $spintaxResolved = $this->parseSpintax($masked);

        // 3. Unmask variable brackets
        $unmasked = str_replace(
            ['___VAR_OPEN___', '___VAR_CLOSE___'],
            ['{{', '}}'],
            $spintaxResolved
        );

        // 4. Resolve variables with fallbacks
        return $this->parseVariables($unmasked, $variables, $escapeHtml);
    }

    /**
     * Resolve Spintax patterns: {Option 1|Option 2|Option 3}
     * Resolves innermost brackets first to naturally support nested spintax:
     * e.g. {Quick|{Fast|Speedy}}
     */
    public function parseSpintax(string $text): string
    {
        while (preg_match('/\{([^{}]+)\}/', $text)) {
            $text = preg_replace_callback('/\{([^{}]+)\}/', function ($matches) {
                $options = explode('|', $matches[1]);
                return $options[array_rand($options)];
            }, $text);
        }

        return $text;
    }

    /**
     * Resolve {{ variable | fallback }} syntax.
     */
    public function parseVariables(string $text, array $variables = [], bool $escapeHtml = false): string
    {
        // Normalize variables array keys to lowercase
        $normalizedVars = [];
        foreach ($variables as $key => $val) {
            $normalizedVars[strtolower(trim($key))] = $val !== null ? (string) $val : '';
        }

        // Match {{ variable | fallback }} or {{ variable }}
        return preg_replace_callback('/\{\{\s*([a-zA-Z0-9_\-\.]+)(?:\s*\|\s*([^}]+))?\s*\}\}/', function ($matches) use ($normalizedVars, $escapeHtml) {
            $varName = strtolower(trim($matches[1]));
            $fallback = isset($matches[2]) ? trim($matches[2]) : '';

            if (isset($normalizedVars[$varName]) && trim($normalizedVars[$varName]) !== '') {
                $value = $normalizedVars[$varName];
                return $escapeHtml ? htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') : $value;
            }

            return $escapeHtml ? htmlspecialchars($fallback, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') : $fallback;
        }, $text);
    }
}
