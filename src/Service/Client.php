<?php

declare(strict_types=1);

namespace NodecodeAi\Service;

use NodecodeAi\Config\Settings;
use NodecodeAi\Exception\AuthenticationException;
use NodecodeAi\Exception\ConfigurationException;
use NodecodeAi\Exception\NodecodeException;
use NodecodeAi\Exception\RateLimitException;
use NodecodeAi\Exception\TransportException;
use NodecodeAi\Http\CurlTransport;
use NodecodeAi\Http\HttpTransportInterface;
use NodecodeAi\Model\ChatResponse;
use NodecodeAi\Security\Redactor;

/**
 * OpenAI-compatible client for Nodecode APIs (Cyber v1, Decide v1, or custom endpoints).
 *
 * Strictly Zero Data Retention: never logs prompt bodies or responses, never sends
 * telemetry, refuses HTTP redirects to prevent Bearer token leaks, and redacts API keys
 * from every thrown error.
 */
final class Client
{
    private Settings $settings;
    private HttpTransportInterface $transport;
    /** @var callable(int): void */
    private $sleeper;

    /**
     * @param callable(int): void|null $sleeper
     */
    public function __construct(
        Settings $settings,
        ?HttpTransportInterface $transport = null,
        ?callable $sleeper = null
    ) {
        $this->settings = $settings;
        $this->transport = $transport ?? new CurlTransport();
        $this->sleeper = $sleeper ?? static function (int $milliseconds): void {
            usleep($milliseconds * 1000);
        };
    }

    public function getSettings(): Settings
    {
        return $this->settings;
    }

    public function isConfigured(): bool
    {
        return $this->settings->hasApiKey();
    }

    /**
     * Fetch the models list exposed at GET /models.
     *
     * @return list<array<string, mixed>>
     */
    public function models(): array
    {
        $payload = $this->requestJson('GET', '/models', null, false);
        $data = $payload['data'] ?? [];
        if (!is_array($data)) {
            return [];
        }

        $result = [];
        foreach ($data as $item) {
            if (is_array($item)) {
                $result[] = $item;
            }
        }

        return $result;
    }

    /**
     * Run a non-destructive read-only connectivity check against GET /models.
     *
     * @return array{ok: bool, models: list<string>, latencyMs: int, error: ?string}
     */
    public function testConnection(): array
    {
        $started = microtime(true);
        try {
            $items = $this->models();
            $ids = [];
            foreach ($items as $entry) {
                if (isset($entry['id']) && is_string($entry['id']) && $entry['id'] !== '') {
                    $ids[] = $entry['id'];
                }
            }
            return [
                'ok' => true,
                'models' => $ids,
                'latencyMs' => (int) round((microtime(true) - $started) * 1000),
                'error' => null,
            ];
        } catch (\Throwable $e) {
            return [
                'ok' => false,
                'models' => [],
                'latencyMs' => (int) round((microtime(true) - $started) * 1000),
                'error' => Redactor::redact($e->getMessage(), $this->settings->getApiKey()),
            ];
        }
    }

    /**
     * Execute an OpenAI-compatible POST /chat/completions request.
     *
     * @param list<array{role: string, content: string}> $messages
     * @param array<string, mixed> $options
     */
    public function chat(array $messages, array $options = []): ChatResponse
    {
        if ($messages === []) {
            throw new ConfigurationException('Chat request requires at least one message.');
        }

        $model = isset($options['model']) && is_string($options['model']) && trim($options['model']) !== ''
            ? trim($options['model'])
            : $this->settings->getModel();

        $body = [
            'model' => $model,
            'messages' => array_values($messages),
            'temperature' => isset($options['temperature']) ? (float) $options['temperature'] : $this->settings->getTemperature(),
            'max_tokens' => isset($options['max_tokens']) ? (int) $options['max_tokens'] : $this->settings->getMaxTokens(),
        ];

        if (isset($options['response_format']) && is_array($options['response_format'])) {
            $body['response_format'] = $options['response_format'];
        }

        $payload = $this->requestJson('POST', '/chat/completions', $body, true);
        return ChatResponse::fromApiPayload($payload, $model);
    }

    /**
     * Convenience wrapper for a single user prompt with optional system instructions.
     *
     * @param array<string, mixed> $options
     */
    public function complete(string $prompt, ?string $systemPrompt = null, array $options = []): ChatResponse
    {
        $trimmed = trim($prompt);
        if ($trimmed === '') {
            throw new ConfigurationException('Prompt cannot be empty.');
        }

        $sys = $systemPrompt !== null ? trim($systemPrompt) : $this->settings->getSystemPrompt();
        $messages = [];
        if ($sys !== '') {
            $messages[] = ['role' => 'system', 'content' => $sys];
        }
        $messages[] = ['role' => 'user', 'content' => $trimmed];

        return $this->chat($messages, $options);
    }

    /**
     * Fast structured classification / decision helper (defaults to nodecode-decide-v1).
     *
     * @param list<string> $choices
     * @param array<string, mixed> $options
     */
    public function decide(string $question, array $choices, ?string $context = null, array $options = []): ChatResponse
    {
        $cleanChoices = array_values(array_filter(array_map('trim', $choices), static fn (string $c): bool => $c !== ''));
        if ($cleanChoices === []) {
            throw new ConfigurationException('Decide requires at least one non-empty choice.');
        }

        $prompt = "Question: " . trim($question) . "\nAllowed choices: " . implode(', ', $cleanChoices);
        if ($context !== null && trim($context) !== '') {
            $prompt .= "\nContext:\n" . trim($context);
        }
        $prompt .= "\nReply with the single best matching choice and one short sentence explaining why.";

        if (!isset($options['model'])) {
            $options['model'] = Settings::DEFAULT_DECIDE_MODEL;
        }
        if (!isset($options['temperature'])) {
            $options['temperature'] = 0.0;
        }

        return $this->complete(
            $prompt,
            'You are a deterministic archival classification assistant. Pick strictly from the allowed choices.',
            $options
        );
    }

    /**
     * Draft a concise Dublin Core / archival summary from an Omeka S item's metadata.
     *
     * @param array<string, string|list<string>> $metadata
     * @param array<string, mixed> $options
     */
    public function summarizeItem(array $metadata, int $maxSentences = 3, array $options = []): ChatResponse
    {
        $block = ItemContextBuilder::formatMetadataBlock($metadata);
        if ($block === '') {
            throw new ConfigurationException('Item metadata is empty; nothing to summarize.');
        }

        $sentences = max(1, min(10, $maxSentences));
        $prompt = sprintf(
            "Write a clear, factual archival abstract of at most %d sentence(s) for an Omeka S catalog record based strictly on the metadata below. Do not invent facts, dates, or attributions.\n\nRecord metadata:\n%s",
            $sentences,
            $block
        );

        return $this->complete($prompt, null, $options);
    }

    /**
     * Generate concise WCAG-compliant alt text for archival media items.
     *
     * @param array<string, mixed> $options
     */
    public function generateAltText(
        string $title,
        ?string $description = null,
        ?string $mediaContext = null,
        array $options = []
    ): ChatResponse {
        $parts = ['Item title: ' . trim($title)];
        if ($description !== null && trim($description) !== '') {
            $parts[] = 'Description: ' . trim($description);
        }
        if ($mediaContext !== null && trim($mediaContext) !== '') {
            $parts[] = 'Media context: ' . trim($mediaContext);
        }

        $prompt = "Draft concise, screen-reader-friendly WCAG alt text (under 140 characters, plain text, no surrounding quotes, do not start with 'Image of') for this Omeka S media object:\n\n"
            . implode("\n", $parts);

        return $this->complete($prompt, null, $options);
    }

    /**
     * Draft structured Dublin Core metadata property suggestions for curator review.
     *
     * @param list<string> $properties
     * @param array<string, mixed> $options
     * @return array<string, string|list<string>>
     */
    public function draftMetadata(
        string $sourceText,
        array $properties = ['dcterms:title', 'dcterms:description', 'dcterms:subject', 'dcterms:type'],
        array $options = []
    ): array {
        $trimmed = trim($sourceText);
        if ($trimmed === '') {
            throw new ConfigurationException('Source text cannot be empty.');
        }

        $cleanProps = array_values(array_filter(array_map('trim', $properties), static fn (string $p): bool => $p !== ''));
        if ($cleanProps === []) {
            $cleanProps = ['dcterms:title', 'dcterms:description', 'dcterms:subject'];
        }

        $prompt = sprintf(
            "Extract Omeka S Dublin Core metadata suggestions from the archival text below. Return ONLY a valid JSON object whose keys are a subset of [%s] and whose values are concise strings or arrays of short strings. Omit any property not supported by the source text.\n\nSource text:\n%s",
            implode(', ', $cleanProps),
            $trimmed
        );

        $response = $this->complete(
            $prompt,
            'Return strict JSON only with no markdown fences and no invented facts.',
            $options
        );

        $raw = trim($response->getContent());
        // Strip optional fenced ```json ... ``` blocks if a model includes them.
        if (preg_match('/```(?:json)?\s*(\{.*\})\s*```/s', $raw, $m) === 1) {
            $raw = $m[1];
        }

        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            throw new NodecodeException('Model response did not contain a valid JSON metadata object.');
        }

        $filtered = [];
        foreach ($cleanProps as $prop) {
            if (!array_key_exists($prop, $decoded)) {
                continue;
            }
            $val = $decoded[$prop];
            if (is_string($val) && trim($val) !== '') {
                $filtered[$prop] = trim($val);
            } elseif (is_array($val)) {
                $items = array_values(array_filter(
                    array_map(static fn ($v): string => is_scalar($v) ? trim((string) $v) : '', $val),
                    static fn (string $v): bool => $v !== ''
                ));
                if ($items !== []) {
                    $filtered[$prop] = $items;
                }
            }
        }

        return $filtered;
    }

    /**
     * @param array<string, mixed>|null $payload
     * @return array<string, mixed>
     */
    private function requestJson(string $method, string $path, ?array $payload, bool $requireAuth): array
    {
        $apiKey = $this->settings->getApiKey();
        if ($requireAuth && $apiKey === '') {
            throw new ConfigurationException(
                'Nodecode API key is not configured. Set it in Module Configuration or the NODECODE_API_KEY environment variable.'
            );
        }

        $url = $this->settings->getBaseUrl() . '/' . ltrim($path, '/');
        $headers = [
            'Accept' => 'application/json',
        ];
        if ($apiKey !== '') {
            $headers['Authorization'] = 'Bearer ' . $apiKey;
        }

        $body = null;
        if ($payload !== null) {
            $encoded = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            if (!is_string($encoded)) {
                throw new ConfigurationException('Failed to encode request payload as JSON.');
            }
            $headers['Content-Type'] = 'application/json';
            $body = $encoded;
        }

        $maxAttempts = 1 + $this->settings->getMaxRetries();
        $attempt = 0;

        while (true) {
            $attempt++;
            try {
                $response = $this->transport->send($method, $url, $headers, $body, $this->settings->getTimeout());
            } catch (TransportException $e) {
                $redactedMsg = Redactor::redact($e->getMessage(), $apiKey);
                if ($attempt < $maxAttempts) {
                    ($this->sleeper)(250 * (2 ** ($attempt - 1)));
                    continue;
                }
                throw new TransportException($redactedMsg, $e->getCode(), $e);
            }

            $status = $response->getStatusCode();
            if ($status >= 300 && $status < 400) {
                throw new TransportException(sprintf(
                    'Nodecode API endpoint returned HTTP %d redirect; redirects are refused to protect API credentials.',
                    $status
                ), $status);
            }

            if ($status === 401 || $status === 403) {
                $detail = self::extractErrorMessage($response->getBody(), $apiKey);
                throw new AuthenticationException(
                    sprintf('Authentication failed (HTTP %d): %s', $status, $detail),
                    $status
                );
            }

            if ($status === 429) {
                $retryAfter = self::parseRetryAfter($response->getHeader('retry-after'));
                if ($attempt < $maxAttempts) {
                    $delayMs = $retryAfter !== null ? min(10000, $retryAfter * 1000) : (400 * (2 ** ($attempt - 1)));
                    ($this->sleeper)($delayMs);
                    continue;
                }
                $detail = self::extractErrorMessage($response->getBody(), $apiKey);
                throw new RateLimitException(
                    sprintf('Rate limit exceeded (HTTP 429): %s', $detail),
                    $retryAfter,
                    429
                );
            }

            if ($status >= 500) {
                if ($attempt < $maxAttempts) {
                    ($this->sleeper)(400 * (2 ** ($attempt - 1)));
                    continue;
                }
                $detail = self::extractErrorMessage($response->getBody(), $apiKey);
                throw new TransportException(
                    sprintf('Upstream API error (HTTP %d): %s', $status, $detail),
                    $status
                );
            }

            if ($status < 200 || $status >= 300) {
                $detail = self::extractErrorMessage($response->getBody(), $apiKey);
                throw new NodecodeException(
                    sprintf('Nodecode API request failed (HTTP %d): %s', $status, $detail),
                    $status
                );
            }

            $decoded = json_decode($response->getBody(), true);
            if (!is_array($decoded)) {
                throw new TransportException('Nodecode API returned invalid JSON payload.', $status);
            }

            return $decoded;
        }
    }

    private static function extractErrorMessage(string $rawBody, string $apiKey): string
    {
        $decoded = json_decode($rawBody, true);
        if (is_array($decoded)) {
            $msg = $decoded['error']['message'] ?? $decoded['error'] ?? $decoded['message'] ?? null;
            if (is_string($msg) && trim($msg) !== '') {
                return Redactor::redact(trim($msg), $apiKey);
            }
        }

        $trimmed = trim(substr($rawBody, 0, 240));
        return $trimmed !== '' ? Redactor::redact($trimmed, $apiKey) : 'Empty response body';
    }

    private static function parseRetryAfter(?string $header): ?int
    {
        if ($header === null || trim($header) === '') {
            return null;
        }
        if (ctype_digit(trim($header))) {
            return max(1, (int) trim($header));
        }
        return null;
    }
}
