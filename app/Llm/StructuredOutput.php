<?php

declare(strict_types=1);

namespace App\Llm;

use App\Enums\DataClassification;
use App\Llm\Exceptions\StructuredOutputFailed;
use App\Support\JsonSchemaValidator;
use Closure;

/**
 * Prompt template + JSON schema + validation + retries on top of the router.
 */
final class StructuredOutput
{
    public function __construct(
        private readonly LlmRouter $router,
        private readonly PromptRenderer $prompts,
        private readonly JsonSchemaValidator $validator,
        private readonly int $retries = 2,
    ) {}

    /**
     * @param  array<string, mixed>  $variables  template variables (also passed as context to the fake model)
     * @param  (Closure(array<string, mixed>): list<string>)|null  $check  extra rules the schema cannot express;
     *                                                                     returned messages are fed back like schema errors
     */
    public function generate(
        string $template,
        array $variables,
        DataClassification $classification,
        bool $webSearch = false,
        ?string $schema = null,
        ?Closure $check = null,
    ): StructuredResult {
        $schemaArray = $this->validator->schema('llm/'.($schema ?? $template));
        $rendered = $this->prompts->render($template, $variables);

        $request = new LlmRequest(
            purpose: $template,
            system: $rendered['system'],
            prompt: $rendered['user'],
            classification: $classification,
            schema: $schemaArray,
            webSearch: $webSearch,
            context: $variables,
        );

        $errors = [];
        $attempts = 0;
        $current = $request;

        while ($attempts <= $this->retries) {
            $attempts++;
            $response = $this->router->complete($current);
            $data = self::extractJson($response->text);

            if ($data === null) {
                $errors = ['The answer was not a JSON object.'];
            } else {
                $errors = $this->validator->validate($data, $schemaArray);
                if ($errors === [] && $check !== null) {
                    $errors = $check($data);
                }
                if ($errors === []) {
                    return new StructuredResult($data, $response, $attempts);
                }
            }

            $current = $request->withPrompt($request->prompt."\n\n".
                "Your previous answer was rejected because it did not match the required JSON schema and rules:\n- ".
                implode("\n- ", $errors).
                "\n\nAnswer again with only one JSON object that matches the schema exactly.");
        }

        throw StructuredOutputFailed::after($attempts, $template, $errors);
    }

    /**
     * Extract the first JSON object from a model answer (tolerates code fences and leading prose).
     *
     * @return array<string, mixed>|null
     */
    public static function extractJson(string $text): ?array
    {
        $text = trim($text);
        if (preg_match('/```(?:json)?\s*(\{.*\})\s*```/s', $text, $m) === 1) {
            $text = $m[1];
        }

        $start = strpos($text, '{');
        $end = strrpos($text, '}');
        if ($start === false || $end === false || $end < $start) {
            return null;
        }

        $decoded = json_decode(substr($text, $start, $end - $start + 1), true);

        return is_array($decoded) && ! array_is_list($decoded) ? $decoded : null;
    }
}
