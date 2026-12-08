<?php

declare(strict_types=1);

namespace NodecodeAi\Tests;

use NodecodeAi\Config\Settings;
use NodecodeAi\Exception\ConfigurationException;
use NodecodeAi\Module;
use NodecodeAi\Security\Redactor;
use PHPUnit\Framework\TestCase;

final class SettingsAndRedactorTest extends TestCase
{
    public function testDefaultsAndNormalization(): void
    {
        $settings = new Settings('', 'https://api.nodecode.ai/v1/', 'nodecode-cyber-v1', 999, 99, 5.0, 999999, '', '');
        self::assertSame('https://api.nodecode.ai/v1', $settings->getBaseUrl());
        self::assertSame(300, $settings->getTimeout());
        self::assertSame(5, $settings->getMaxRetries());
        self::assertSame(2.0, $settings->getTemperature());
        self::assertSame(16384, $settings->getMaxTokens());
        self::assertFalse($settings->hasApiKey());
    }

    public function testRejectsInsecureRemoteHttpEndpoint(): void
    {
        $this->expectException(ConfigurationException::class);
        new Settings('nc_secret123456', 'http://api.example.com/v1', 'nodecode-cyber-v1', 30, 1, 0.2, 512, '', '');
    }

    public function testAllowsLoopbackHttpEndpointForLocalTesting(): void
    {
        $settings = new Settings('nc_local123456', 'http://127.0.0.1:8080/v1', 'nodecode-cyber-v1', 30, 1, 0.2, 512, '', '');
        self::assertSame('http://127.0.0.1:8080/v1', $settings->getBaseUrl());
        self::assertTrue(Settings::isAllowedBaseUrl('http://localhost:11434/v1'));
        self::assertTrue(Settings::isAllowedBaseUrl('http://[::1]:8000/v1'));
        self::assertFalse(Settings::isAllowedBaseUrl('ftp://api.nodecode.ai/v1'));
    }

    public function testEnvApiKeyFallbackAndPriority(): void
    {
        $fromEnv = new Settings('', Settings::DEFAULT_BASE_URL, Settings::DEFAULT_MODEL, 60, 2, 0.2, 512, '', 'nc_env_token_9876');
        self::assertSame('nc_env_token_9876', $fromEnv->getApiKey());
        self::assertTrue($fromEnv->hasEnvApiKey());
        self::assertFalse($fromEnv->hasStoredApiKey());

        $fromStored = new Settings('nc_stored_token_1234', Settings::DEFAULT_BASE_URL, Settings::DEFAULT_MODEL, 60, 2, 0.2, 512, '', 'nc_env_token_9876');
        self::assertSame('nc_stored_token_1234', $fromStored->getApiKey());
        self::assertTrue($fromStored->hasStoredApiKey());
    }

    public function testFromOmekaSettingsReplacesInvalidStoredUrl(): void
    {
        $store = new class {
            public array $data = [
                Module::SETTING_BASE_URL => 'http://insecure.example.org/v1',
                Module::SETTING_MODEL => 'nodecode-decide-v1',
            ];
            public function get(string $k, $default = null)
            {
                return $this->data[$k] ?? $default;
            }
        };

        $settings = Settings::fromOmekaSettings($store, '');
        self::assertSame(Settings::DEFAULT_BASE_URL, $settings->getBaseUrl());
        self::assertSame('nodecode-decide-v1', $settings->getModel());
    }

    public function testRedactorStripsKeysAndBearerTokens(): void
    {
        $raw = 'Authorization: Bearer nc_live_supersecret12345 failed for key sk-abcdefghijklmno and custom-token-xyz';
        $redacted = Redactor::redact($raw, 'custom-token-xyz');

        self::assertStringNotContainsString('nc_live_supersecret12345', $redacted);
        self::assertStringNotContainsString('sk-abcdefghijklmno', $redacted);
        self::assertStringNotContainsString('custom-token-xyz', $redacted);
        self::assertStringContainsString('Bearer [REDACTED]', $redacted);
    }
}
