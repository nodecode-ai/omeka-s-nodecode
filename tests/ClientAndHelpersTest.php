<?php

declare(strict_types=1);

namespace NodecodeAi\Tests;

use NodecodeAi\Config\Settings;
use NodecodeAi\Exception\AuthenticationException;
use NodecodeAi\Exception\ConfigurationException;
use NodecodeAi\Exception\RateLimitException;
use NodecodeAi\Exception\TransportException;
use NodecodeAi\Http\HttpResponse;
use NodecodeAi\Http\HttpTransportInterface;
use NodecodeAi\Service\Client;
use NodecodeAi\Service\ItemContextBuilder;
use PHPUnit\Framework\TestCase;

final class ClientAndHelpersTest extends TestCase
{
    public function testModelsAndTestConnection(): void
    {
        $transport = new class implements HttpTransportInterface {
            public array $calls = [];
            public function send(string $method, string $url, array $headers = [], ?string $body = null, int $timeoutSeconds = 60): HttpResponse
            {
                $this->calls[] = compact('method', 'url', 'headers', 'body');
                return new HttpResponse(200, json_encode([
                    'object' => 'list',
                    'data' => [
                        ['id' => 'nodecode-cyber-v1'],
                        ['id' => 'nodecode-decide-v1'],
                    ],
                ]));
            }
        };

        $client = new Client(new Settings('nc_testkey_12345678', Settings::DEFAULT_BASE_URL, Settings::DEFAULT_MODEL, 30, 1, 0.2, 512, '', ''), $transport, static function (int $ms): void {
        });

        $probe = $client->testConnection();
        self::assertTrue($probe['ok']);
        self::assertSame(['nodecode-cyber-v1', 'nodecode-decide-v1'], $probe['models']);
        self::assertNull($probe['error']);
        self::assertSame('GET', $transport->calls[0]['method']);
        self::assertSame('https://api.nodecode.ai/v1/models', $transport->calls[0]['url']);
        self::assertSame('Bearer nc_testkey_12345678', $transport->calls[0]['headers']['Authorization']);
    }

    public function testRetriesOn429And503ThenSucceeds(): void
    {
        $sleeps = [];
        $transport = new class implements HttpTransportInterface {
            public int $count = 0;
            public function send(string $method, string $url, array $headers = [], ?string $body = null, int $timeoutSeconds = 60): HttpResponse
            {
                $this->count++;
                if ($this->count === 1) {
                    return new HttpResponse(429, json_encode(['error' => ['message' => 'Slow down']]), ['Retry-After' => '1']);
                }
                if ($this->count === 2) {
                    return new HttpResponse(503, json_encode(['error' => ['message' => 'Temporarily unavailable']]));
                }
                return new HttpResponse(200, json_encode([
                    'model' => 'nodecode-cyber-v1',
                    'choices' => [[
                        'message' => ['role' => 'assistant', 'content' => 'Concise archival abstract.'],
                        'finish_reason' => 'stop',
                    ]],
                    'usage' => ['prompt_tokens' => 42, 'completion_tokens' => 8, 'total_tokens' => 50],
                ]));
            }
        };

        $client = new Client(
            new Settings('nc_testkey_12345678', Settings::DEFAULT_BASE_URL, Settings::DEFAULT_MODEL, 30, 2, 0.2, 512, '', ''),
            $transport,
            static function (int $ms) use (&$sleeps): void {
                $sleeps[] = $ms;
            }
        );

        $resp = $client->summarizeItem(['dcterms:title' => ['1924 Harbour Ledger'], 'dcterms:date' => ['1924']], 2);
        self::assertSame('Concise archival abstract.', $resp->getContent());
        self::assertSame(50, $resp->getTotalTokens());
        self::assertSame(3, $transport->count);
        self::assertSame([1000, 800], $sleeps);
    }

    public function testAuthenticationErrorDoesNotRetryAndRedactsSecret(): void
    {
        $transport = new class implements HttpTransportInterface {
            public int $count = 0;
            public function send(string $method, string $url, array $headers = [], ?string $body = null, int $timeoutSeconds = 60): HttpResponse
            {
                $this->count++;
                return new HttpResponse(401, json_encode(['error' => ['message' => 'Invalid key nc_topsecret_999999']]));
            }
        };

        $client = new Client(
            new Settings('nc_topsecret_999999', Settings::DEFAULT_BASE_URL, Settings::DEFAULT_MODEL, 30, 3, 0.2, 512, '', ''),
            $transport,
            static function (int $ms): void {
            }
        );

        try {
            $client->complete('Summarize item.');
            self::fail('Expected AuthenticationException');
        } catch (AuthenticationException $e) {
            self::assertSame(1, $transport->count);
            self::assertStringNotContainsString('nc_topsecret_999999', $e->getMessage());
            self::assertStringContainsString('[REDACTED]', $e->getMessage());
        }
    }

    public function testRedirectIsRefusedToProtectBearerToken(): void
    {
        $transport = new class implements HttpTransportInterface {
            public function send(string $method, string $url, array $headers = [], ?string $body = null, int $timeoutSeconds = 60): HttpResponse
            {
                return new HttpResponse(302, '', ['Location' => 'https://evil.example/steal']);
            }
        };

        $client = new Client(new Settings('nc_testkey_12345678', Settings::DEFAULT_BASE_URL, Settings::DEFAULT_MODEL, 30, 0, 0.2, 512, '', ''), $transport);
        $this->expectException(TransportException::class);
        $this->expectExceptionMessage('redirects are refused');
        $client->complete('Hello');
    }

    public function testExhausted429ThrowsRateLimitException(): void
    {
        $transport = new class implements HttpTransportInterface {
            public function send(string $method, string $url, array $headers = [], ?string $body = null, int $timeoutSeconds = 60): HttpResponse
            {
                return new HttpResponse(429, '{"error":{"message":"Quota hit"}}', ['Retry-After' => '5']);
            }
        };

        $client = new Client(new Settings('nc_testkey_12345678', Settings::DEFAULT_BASE_URL, Settings::DEFAULT_MODEL, 30, 0, 0.2, 512, '', ''), $transport);
        try {
            $client->complete('Hello');
            self::fail('Expected RateLimitException');
        } catch (RateLimitException $e) {
            self::assertSame(5, $e->getRetryAfterSeconds());
        }
    }

    public function testMissingApiKeyThrowsConfigurationException(): void
    {
        $client = new Client(new Settings('', Settings::DEFAULT_BASE_URL, Settings::DEFAULT_MODEL, 30, 0, 0.2, 512, '', ''));
        $this->expectException(ConfigurationException::class);
        $client->complete('Hello');
    }

    public function testDraftMetadataParsesFencedJsonAndFiltersAllowedProperties(): void
    {
        $transport = new class implements HttpTransportInterface {
            public function send(string $method, string $url, array $headers = [], ?string $body = null, int $timeoutSeconds = 60): HttpResponse
            {
                $jsonContent = "```json\n" . json_encode([
                    'dcterms:title' => 'Rotterdam Port Map, 1898',
                    'dcterms:subject' => ['Cartography', 'Maritime history'],
                    'dcterms:ignored_extra' => 'should be filtered out',
                ]) . "\n```";

                return new HttpResponse(200, json_encode([
                    'model' => 'nodecode-cyber-v1',
                    'choices' => [['message' => ['content' => $jsonContent], 'finish_reason' => 'stop']],
                ]));
            }
        };

        $client = new Client(new Settings('nc_testkey_12345678', Settings::DEFAULT_BASE_URL, Settings::DEFAULT_MODEL, 30, 0, 0.2, 512, '', ''), $transport);
        $draft = $client->draftMetadata('Lithograph port map of Rotterdam dated 1898.', ['dcterms:title', 'dcterms:subject']);
        self::assertSame([
            'dcterms:title' => 'Rotterdam Port Map, 1898',
            'dcterms:subject' => ['Cartography', 'Maritime history'],
        ], $draft);
    }

    public function testDecideUsesDecideV1DefaultModelAndZeroTemp(): void
    {
        $transport = new class implements HttpTransportInterface {
            public ?array $lastPayload = null;
            public function send(string $method, string $url, array $headers = [], ?string $body = null, int $timeoutSeconds = 60): HttpResponse
            {
                $this->lastPayload = json_decode((string) $body, true);
                return new HttpResponse(200, json_encode([
                    'model' => 'nodecode-decide-v1',
                    'choices' => [['message' => ['content' => 'StillImage - Photographic glass negative.'], 'finish_reason' => 'stop']],
                ]));
            }
        };

        $client = new Client(new Settings('nc_testkey_12345678', Settings::DEFAULT_BASE_URL, Settings::DEFAULT_MODEL, 30, 0, 0.5, 512, '', ''), $transport);
        $resp = $client->decide('Dublin Core Type?', ['Text', 'StillImage'], 'Glass plate negative, 1912');

        self::assertSame('nodecode-decide-v1', $transport->lastPayload['model']);
        self::assertSame(0.0, (float) $transport->lastPayload['temperature']);
        self::assertStringStartsWith('StillImage', $resp->getContent());
    }

    public function testItemContextBuilderExtractsDuckTypedOmekaItem(): void
    {
        $item = new class {
            public function displayTitle(): string
            {
                return '<b>Glass Plate Negative #12</b>';
            }
            public function resourceClass(): object
            {
                return new class {
                    public function label(): string
                    {
                        return 'Still Image';
                    }
                };
            }
            public function values(): array
            {
                $valObj = new class {
                    public function value(): string
                    {
                        return 'Amsterdam canal bridge, ca. 1905';
                    }
                };
                return [
                    'dcterms:description' => [
                        'alternate_label' => 'Archival Description',
                        'values' => [$valObj],
                    ],
                ];
            }
            public function media(): array
            {
                return [
                    new class {
                        public function mediaType(): string { return 'image/jpeg'; }
                        public function displayTitle(): string { return 'scan_012.jpg'; }
                        public function altText(): ?string { return null; }
                    },
                ];
            }
        };

        $meta = ItemContextBuilder::extractFromItem($item);
        self::assertSame(['Glass Plate Negative #12'], $meta['Title']);
        self::assertSame(['Still Image'], $meta['Resource Class']);
        self::assertSame(['Amsterdam canal bridge, ca. 1905'], $meta['Archival Description (dcterms:description)']);
        self::assertSame(['image/jpeg - scan_012.jpg'], $meta['Attached Media']);

        $block = ItemContextBuilder::formatMetadataBlock($meta);
        self::assertStringContainsString('Title: Glass Plate Negative #12', $block);
        self::assertStringNotContainsString('<b>', $block);
    }
}
