<?php

declare(strict_types=1);

namespace NodecodeAi\Config;

use NodecodeAi\Exception\ConfigurationException;
use NodecodeAi\Module;

/**
 * Immutable configuration value object for the Nodecode AI Omeka S module.
 */
final class Settings
{
    public const DEFAULT_BASE_URL = 'https://api.nodecode.ai/v1';
    public const DEFAULT_MODEL = 'nodecode-cyber-v1';
    public const DEFAULT_DECIDE_MODEL = 'nodecode-decide-v1';
    public const DEFAULT_TIMEOUT = 60;
    public const DEFAULT_MAX_RETRIES = 2;
    public const DEFAULT_TEMPERATURE = 0.2;
    public const DEFAULT_MAX_TOKENS = 1024;
    public const DEFAULT_SYSTEM_PROMPT = 'You are an archival metadata and digital collections assistant for Omeka S. Write accurate, concise, factual output grounded strictly in the provided record metadata. Do not fabricate dates, creators, identifiers, or provenance.';

    private string $storedApiKey;
    private string $envApiKey;
    private string $baseUrl;
    private string $model;
    private int $timeout;
    private int $maxRetries;
    private float $temperature;
    private int $maxTokens;
    private string $systemPrompt;

    public function __construct(
        string $storedApiKey = '',
        string $baseUrl = self::DEFAULT_BASE_URL,
        string $model = self::DEFAULT_MODEL,
        int $timeout = self::DEFAULT_TIMEOUT,
        int $maxRetries = self::DEFAULT_MAX_RETRIES,
        float $temperature = self::DEFAULT_TEMPERATURE,
        int $maxTokens = self::DEFAULT_MAX_TOKENS,
        string $systemPrompt = self::DEFAULT_SYSTEM_PROMPT,
        ?string $envApiKey = null
    ) {
        $normalizedUrl = self::normalizeBaseUrl($baseUrl);
        if (!self::isAllowedBaseUrl($normalizedUrl)) {
            throw new ConfigurationException(
                'API Base URL must use HTTPS (plain HTTP is allowed only for localhost / loopback hosts).'
            );
        }

        $this->storedApiKey = trim($storedApiKey);
        if ($envApiKey === null) {
            $envVal = getenv('NODECODE_API_KEY');
            $this->envApiKey = is_string($envVal) ? trim($envVal) : '';
        } else {
            $this->envApiKey = trim($envApiKey);
        }

        $this->baseUrl = $normalizedUrl;
        $this->model = trim($model) !== '' ? trim($model) : self::DEFAULT_MODEL;
        $this->timeout = max(5, min(300, $timeout));
        $this->maxRetries = max(0, min(5, $maxRetries));
        $this->temperature = max(0.0, min(2.0, $temperature));
        $this->maxTokens = max(16, min(16384, $maxTokens));
        $this->systemPrompt = trim($systemPrompt) !== '' ? trim($systemPrompt) : self::DEFAULT_SYSTEM_PROMPT;
    }

    /**
     * Default Omeka\Settings values seeded on install.
     *
     * @return array<string, mixed>
     */
    public static function defaults(): array
    {
        return [
            Module::SETTING_API_KEY => '',
            Module::SETTING_BASE_URL => self::DEFAULT_BASE_URL,
            Module::SETTING_MODEL => self::DEFAULT_MODEL,
            Module::SETTING_TIMEOUT => self::DEFAULT_TIMEOUT,
            Module::SETTING_MAX_RETRIES => self::DEFAULT_MAX_RETRIES,
            Module::SETTING_TEMPERATURE => self::DEFAULT_TEMPERATURE,
            Module::SETTING_MAX_TOKENS => self::DEFAULT_MAX_TOKENS,
            Module::SETTING_SYSTEM_PROMPT => self::DEFAULT_SYSTEM_PROMPT,
        ];
    }

    /**
     * Build Settings from an Omeka\Settings service (duck-typed get($name, $default)).
     *
     * @param object $omekaSettings
     */
    public static function fromOmekaSettings(object $omekaSettings, ?string $envApiKey = null): self
    {
        $baseUrl = (string) $omekaSettings->get(Module::SETTING_BASE_URL, self::DEFAULT_BASE_URL);
        if (!self::isAllowedBaseUrl(self::normalizeBaseUrl($baseUrl))) {
            $baseUrl = self::DEFAULT_BASE_URL;
        }

        return new self(
            (string) $omekaSettings->get(Module::SETTING_API_KEY, ''),
            $baseUrl,
            (string) $omekaSettings->get(Module::SETTING_MODEL, self::DEFAULT_MODEL),
            (int) $omekaSettings->get(Module::SETTING_TIMEOUT, self::DEFAULT_TIMEOUT),
            (int) $omekaSettings->get(Module::SETTING_MAX_RETRIES, self::DEFAULT_MAX_RETRIES),
            (float) $omekaSettings->get(Module::SETTING_TEMPERATURE, self::DEFAULT_TEMPERATURE),
            (int) $omekaSettings->get(Module::SETTING_MAX_TOKENS, self::DEFAULT_MAX_TOKENS),
            (string) $omekaSettings->get(Module::SETTING_SYSTEM_PROMPT, self::DEFAULT_SYSTEM_PROMPT),
            $envApiKey
        );
    }

    public static function normalizeBaseUrl(string $url): string
    {
        $trimmed = trim($url);
        if ($trimmed === '') {
            return self::DEFAULT_BASE_URL;
        }

        return rtrim($trimmed, '/');
    }

    public static function isAllowedBaseUrl(string $url): bool
    {
        $parts = parse_url($url);
        if (!is_array($parts)) {
            return false;
        }

        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = strtolower((string) ($parts['host'] ?? ''));
        if ($host === '') {
            return false;
        }

        if ($scheme === 'https') {
            return true;
        }

        if ($scheme === 'http') {
            return in_array($host, ['localhost', '127.0.0.1', '::1', '[::1]'], true);
        }

        return false;
    }

    /**
     * Effective API key: stored setting takes priority if explicitly provided,
     * falling back to NODECODE_API_KEY environment variable.
     */
    public function getApiKey(): string
    {
        if ($this->storedApiKey !== '') {
            return $this->storedApiKey;
        }

        return $this->envApiKey;
    }

    public function hasApiKey(): bool
    {
        return $this->getApiKey() !== '';
    }

    public function hasStoredApiKey(): bool
    {
        return $this->storedApiKey !== '';
    }

    public function hasEnvApiKey(): bool
    {
        return $this->envApiKey !== '';
    }

    public function getBaseUrl(): string
    {
        return $this->baseUrl;
    }

    public function getModel(): string
    {
        return $this->model;
    }

    public function getTimeout(): int
    {
        return $this->timeout;
    }

    public function getMaxRetries(): int
    {
        return $this->maxRetries;
    }

    public function getTemperature(): float
    {
        return $this->temperature;
    }

    public function getMaxTokens(): int
    {
        return $this->maxTokens;
    }

    public function getSystemPrompt(): string
    {
        return $this->systemPrompt;
    }
}
