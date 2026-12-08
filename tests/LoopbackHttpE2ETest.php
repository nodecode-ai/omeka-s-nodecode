<?php

declare(strict_types=1);

namespace NodecodeAi\Tests;

use NodecodeAi\Config\Settings;
use NodecodeAi\Http\CurlTransport;
use NodecodeAi\Service\Client;
use PHPUnit\Framework\TestCase;

/**
 * End-to-end test using the real CurlTransport against a local PHP built-in HTTP server.
 */
final class LoopbackHttpE2ETest extends TestCase
{
    /** @var resource|null */
    private $serverProc = null;
    private string $serverUrl = '';
    private string $routerFile = '';

    protected function setUp(): void
    {
        $sock = @stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
        if ($sock === false) {
            self::markTestSkipped('Could not bind local loopback port.');
        }
        $name = stream_socket_get_name($sock, false);
        fclose($sock);
        [, $port] = explode(':', (string) $name);

        $this->routerFile = sys_get_temp_dir() . '/nodecode_omeka_e2e_' . uniqid('', true) . '.php';
        $routerCode = <<<'PHP'
<?php
$uri = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$auth = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
header('Content-Type: application/json');

if ($uri === '/v1/models') {
    echo json_encode(['object' => 'list', 'data' => [['id' => 'nodecode-cyber-v1'], ['id' => 'nodecode-decide-v1']]]);
    exit;
}

if ($uri === '/v1/chat/completions') {
    if ($auth !== 'Bearer nc_e2e_secret_token') {
        http_response_code(401);
        echo json_encode(['error' => ['message' => 'Unauthorized']]);
        exit;
    }
    $body = json_decode(file_get_contents('php://input'), true);
    echo json_encode([
        'id' => 'chatcmpl-e2e',
        'model' => $body['model'] ?? 'nodecode-cyber-v1',
        'choices' => [[
            'index' => 0,
            'message' => ['role' => 'assistant', 'content' => 'Archival alt text for harbor blueprint.'],
            'finish_reason' => 'stop',
        ]],
        'usage' => ['prompt_tokens' => 25, 'completion_tokens' => 7, 'total_tokens' => 32],
    ]);
    exit;
}

http_response_code(404);
echo json_encode(['error' => ['message' => 'Not found']]);
PHP;
        file_put_contents($this->routerFile, $routerCode);

        $cmd = sprintf('%s -S 127.0.0.1:%d %s', escapeshellarg(PHP_BINARY), (int) $port, escapeshellarg($this->routerFile));
        $descriptors = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
        $this->serverProc = proc_open($cmd, $descriptors, $pipes);
        $this->serverUrl = sprintf('http://127.0.0.1:%d/v1', (int) $port);

        // Wait until port accepts connections (up to 3s)
        $ready = false;
        for ($i = 0; $i < 30; $i++) {
            $fp = @fsockopen('127.0.0.1', (int) $port, $e, $es, 0.1);
            if ($fp !== false) {
                fclose($fp);
                $ready = true;
                break;
            }
            usleep(100000);
        }
        if (!$ready) {
            self::fail('Local PHP loopback test server failed to start.');
        }
    }

    protected function tearDown(): void
    {
        if (is_resource($this->serverProc)) {
            proc_terminate($this->serverProc);
            proc_close($this->serverProc);
            $this->serverProc = null;
        }
        if ($this->routerFile !== '' && is_file($this->routerFile)) {
            @unlink($this->routerFile);
        }
    }

    public function testLiveCurlModelsAndGenerateAltText(): void
    {
        $settings = new Settings('nc_e2e_secret_token', $this->serverUrl, 'nodecode-cyber-v1', 15, 1, 0.2, 256, '', '');
        $client = new Client($settings, new CurlTransport());

        $probe = $client->testConnection();
        self::assertTrue($probe['ok']);
        self::assertSame(['nodecode-cyber-v1', 'nodecode-decide-v1'], $probe['models']);

        $alt = $client->generateAltText('Harbor Blueprint 1910', 'Ink on linen engineering drawing');
        self::assertSame('Archival alt text for harbor blueprint.', $alt->getContent());
        self::assertSame(32, $alt->getTotalTokens());
    }
}
