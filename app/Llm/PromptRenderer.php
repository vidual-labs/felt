<?php

declare(strict_types=1);

namespace App\Llm;

use RuntimeException;

/**
 * Renders prompt templates from resources/prompts/{name}.md.
 *
 * A template has a system part and a user part separated by a line "=== user ===".
 * Placeholders use {{ name }}; arrays are rendered as pretty JSON.
 */
final class PromptRenderer
{
    private const SEPARATOR = '=== user ===';

    /**
     * @param  array<string, mixed>  $variables
     * @return array{system: string, user: string}
     */
    public function render(string $template, array $variables): array
    {
        $path = resource_path('prompts/'.$template.'.md');
        if (! is_file($path)) {
            throw new RuntimeException("Prompt template [{$template}] not found.");
        }

        $raw = (string) file_get_contents($path);
        $parts = explode(self::SEPARATOR, $raw, 2);
        if (count($parts) !== 2) {
            throw new RuntimeException("Prompt template [{$template}] has no '".self::SEPARATOR."' separator.");
        }

        return [
            'system' => trim($this->substitute($parts[0], $variables)),
            'user' => trim($this->substitute($parts[1], $variables)),
        ];
    }

    /**
     * @param  array<string, mixed>  $variables
     */
    private function substitute(string $text, array $variables): string
    {
        return (string) preg_replace_callback('/\{\{\s*([a-z0-9_]+)\s*\}\}/i', function (array $m) use ($variables): string {
            if (! array_key_exists($m[1], $variables)) {
                throw new RuntimeException("Missing prompt variable [{$m[1]}].");
            }
            $value = $variables[$m[1]];
            if (is_array($value)) {
                return (string) json_encode($value, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            }
            if (is_bool($value)) {
                return $value ? 'yes' : 'no';
            }

            return is_scalar($value) || $value === null ? (string) $value : '';
        }, $text);
    }
}
