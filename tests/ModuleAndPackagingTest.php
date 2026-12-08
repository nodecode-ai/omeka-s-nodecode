<?php

declare(strict_types=1);

namespace NodecodeAi\Tests;

use Laminas\ServiceManager\ServiceManager;
use NodecodeAi\Config\Settings;
use NodecodeAi\Controller\Admin\IndexController;
use NodecodeAi\Form\ConfigForm;
use NodecodeAi\Form\WorkbenchForm;
use NodecodeAi\Module;
use NodecodeAi\Service\Client;
use NodecodeAi\View\Helper\NodecodeAiHelper;
use PHPUnit\Framework\TestCase;

final class ModuleAndPackagingTest extends TestCase
{
    public function testModuleIniMatchesOmekaAddonRegistryRequirements(): void
    {
        $iniPath = dirname(__DIR__) . '/config/module.ini';
        self::assertFileExists($iniPath);

        $parsed = parse_ini_file($iniPath, true);
        self::assertIsArray($parsed);
        self::assertArrayHasKey('info', $parsed);

        $info = $parsed['info'];
        self::assertSame('Nodecode AI', $info['name'] ?? null);
        self::assertSame('1.0.0', $info['version'] ?? null);
        self::assertSame('^4.0.0', $info['omeka_version_constraint'] ?? null);
        self::assertSame('Foresight Labs', $info['author'] ?? null);
        self::assertSame('https://nodecode.ai/', $info['author_link'] ?? null);
        self::assertSame('https://nodecode.ai/docs/cyber', $info['module_link'] ?? null);
        self::assertSame('GPLv3', $info['license'] ?? null);
        self::assertNotEmpty($info['configurable'] ?? null);

        self::assertFileExists(dirname(__DIR__) . '/README.md');
        self::assertFileExists(dirname(__DIR__) . '/LICENSE');
    }

    public function testModuleConfigAndInstallUninstallLifecycle(): void
    {
        $module = new Module();
        $config = $module->getConfig();

        self::assertArrayHasKey('service_manager', $config);
        self::assertArrayHasKey('controllers', $config);
        self::assertArrayHasKey('view_helpers', $config);
        self::assertArrayHasKey('router', $config);
        self::assertArrayHasKey('navigation', $config);

        $adminRoute = $config['router']['routes']['admin']['child_routes']['nodecode-ai']['options'];
        self::assertSame('NodecodeAi\\Controller\\Admin', $adminRoute['defaults']['__NAMESPACE__']);
        self::assertSame(IndexController::class, $adminRoute['defaults']['controller']);

        $fakeSettings = new class {
            public array $store = [];
            public function get(string $k, $default = null)
            {
                return $this->store[$k] ?? $default;
            }
            public function set(string $k, $v): void
            {
                $this->store[$k] = $v;
            }
            public function delete(string $k): void
            {
                unset($this->store[$k]);
            }
        };

        $sm = new ServiceManager([
            'services' => [
                'Omeka\\Settings' => $fakeSettings,
            ],
            'factories' => $config['service_manager']['factories'],
        ]);

        $module->install($sm);
        self::assertSame(Settings::DEFAULT_BASE_URL, $fakeSettings->get(Module::SETTING_BASE_URL));
        self::assertSame(Settings::DEFAULT_MODEL, $fakeSettings->get(Module::SETTING_MODEL));

        $client = $sm->get(Client::class);
        self::assertInstanceOf(Client::class, $client);

        $helper = new NodecodeAiHelper($client);
        self::assertSame($client, $helper()->client());

        $module->uninstall($sm);
        self::assertSame([], $fakeSettings->store);
    }

    public function testConfigFormAndWorkbenchFormValidation(): void
    {
        $configForm = new ConfigForm();
        $configForm->init();
        $configForm->setData([
            Module::SETTING_API_KEY => '',
            'nodecode_ai_clear_api_key' => '0',
            Module::SETTING_BASE_URL => 'https://api.nodecode.ai/v1',
            Module::SETTING_MODEL => 'nodecode-cyber-v1',
            Module::SETTING_TIMEOUT => '60',
            Module::SETTING_MAX_RETRIES => '2',
            Module::SETTING_TEMPERATURE => '0.2',
            Module::SETTING_MAX_TOKENS => '1024',
            Module::SETTING_SYSTEM_PROMPT => 'Be factual.',
        ]);
        self::assertTrue($configForm->isValid());

        $configForm->setData([
            Module::SETTING_BASE_URL => 'https://api.nodecode.ai/v1',
            Module::SETTING_MODEL => 'nodecode-cyber-v1',
            Module::SETTING_TIMEOUT => '9999',
            Module::SETTING_MAX_RETRIES => '2',
            Module::SETTING_TEMPERATURE => '0.2',
            Module::SETTING_MAX_TOKENS => '1024',
        ]);
        self::assertFalse($configForm->isValid());

        $wbForm = new WorkbenchForm();
        $wbForm->init();
        self::assertTrue($wbForm->has('nodecode_workbench_csrf'));
        self::assertTrue($wbForm->has('task'));
        self::assertTrue($wbForm->has('item_id'));
        self::assertTrue($wbForm->has('source_text'));
    }

    public function testGetConfigFormNeverLeaksStoredApiKeyAndHandleConfigFormPreservesOrClearsKey(): void
    {
        $fakeSettings = new class {
            public array $store = [
                Module::SETTING_API_KEY => 'nc_stored_secret_do_not_render',
                Module::SETTING_BASE_URL => 'https://api.nodecode.ai/v1',
                Module::SETTING_MODEL => 'nodecode-cyber-v1',
                Module::SETTING_TIMEOUT => 60,
                Module::SETTING_MAX_RETRIES => 2,
                Module::SETTING_TEMPERATURE => 0.2,
                Module::SETTING_MAX_TOKENS => 1024,
                Module::SETTING_SYSTEM_PROMPT => 'Be factual.',
            ];
            public function get(string $k, $default = null)
            {
                return $this->store[$k] ?? $default;
            }
            public function set(string $k, $v): void
            {
                $this->store[$k] = $v;
            }
            public function delete(string $k): void
            {
                unset($this->store[$k]);
            }
        };

        $formManager = new class {
            public function get(string $name)
            {
                $form = new $name();
                $form->init();
                return $form;
            }
        };

        $sm = new ServiceManager([
            'services' => [
                'Omeka\\Settings' => $fakeSettings,
                'FormElementManager' => $formManager,
            ],
        ]);

        $module = new Module();
        $module->setServiceLocator($sm);

        // Render via stubbed PhpRenderer subclass capturing formCollection output
        $renderer = new class extends \Laminas\View\Renderer\PhpRenderer {
            public function escapeHtml(string $s): string
            {
                return htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
            }
            public function formCollection($form): string
            {
                $out = '';
                foreach ($form->getElements() as $el) {
                    $out .= $el->getName() . '=' . (string) $el->getValue() . ';';
                }
                return $out;
            }
        };

        $html = $module->getConfigForm($renderer);
        self::assertStringNotContainsString('nc_stored_secret_do_not_render', $html);
        self::assertStringContainsString('nodecode_ai_api_key=;', $html);
        self::assertStringContainsString('An API key is stored in Omeka S settings', $html);

        // Build stub controller for handleConfigForm
        $makeController = static function (array $postData): object {
            return new class($postData) extends \Laminas\Mvc\Controller\AbstractController {
                public array $errors = [];
                private array $post;
                public function __construct(array $post)
                {
                    $this->post = $post;
                }
                public function onDispatch(\Laminas\Mvc\MvcEvent $e)
                {
                    return null;
                }
                public function params(): object
                {
                    $p = $this->post;
                    return new class($p) {
                        private array $d;
                        public function __construct(array $d) { $this->d = $d; }
                        public function fromPost(): array { return $this->d; }
                    };
                }
                public function messenger(): object
                {
                    $ctrl = $this;
                    return new class($ctrl) {
                        private object $c;
                        public function __construct(object $c) { $this->c = $c; }
                        public function addError(string $m): void { $this->c->errors[] = $m; }
                        public function addFormErrors($form): void { $this->c->errors[] = 'form_errors'; }
                    };
                }
            };
        };

        // 1. Blank API key preserves existing key
        $c1 = $makeController([
            Module::SETTING_API_KEY => '',
            'nodecode_ai_clear_api_key' => '0',
            Module::SETTING_BASE_URL => 'https://api.nodecode.ai/v1/',
            Module::SETTING_MODEL => 'nodecode-decide-v1',
            Module::SETTING_TIMEOUT => '45',
            Module::SETTING_MAX_RETRIES => '3',
            Module::SETTING_TEMPERATURE => '0.1',
            Module::SETTING_MAX_TOKENS => '2048',
            Module::SETTING_SYSTEM_PROMPT => 'Updated prompt',
        ]);
        self::assertTrue($module->handleConfigForm($c1));
        self::assertSame('nc_stored_secret_do_not_render', $fakeSettings->get(Module::SETTING_API_KEY));
        self::assertSame('https://api.nodecode.ai/v1', $fakeSettings->get(Module::SETTING_BASE_URL));
        self::assertSame('nodecode-decide-v1', $fakeSettings->get(Module::SETTING_MODEL));

        // 2. Rejects insecure remote http:// URL
        $c2 = $makeController([
            Module::SETTING_API_KEY => '',
            'nodecode_ai_clear_api_key' => '0',
            Module::SETTING_BASE_URL => 'http://remote.insecure.example/v1',
            Module::SETTING_MODEL => 'nodecode-cyber-v1',
            Module::SETTING_TIMEOUT => '45',
            Module::SETTING_MAX_RETRIES => '2',
            Module::SETTING_TEMPERATURE => '0.2',
            Module::SETTING_MAX_TOKENS => '1024',
            Module::SETTING_SYSTEM_PROMPT => 'Prompt',
        ]);
        self::assertFalse($module->handleConfigForm($c2));
        self::assertNotEmpty($c2->errors);

        // 3. Explicit clear checkbox removes stored key
        $c3 = $makeController([
            Module::SETTING_API_KEY => '',
            'nodecode_ai_clear_api_key' => '1',
            Module::SETTING_BASE_URL => 'https://api.nodecode.ai/v1',
            Module::SETTING_MODEL => 'nodecode-cyber-v1',
            Module::SETTING_TIMEOUT => '45',
            Module::SETTING_MAX_RETRIES => '2',
            Module::SETTING_TEMPERATURE => '0.2',
            Module::SETTING_MAX_TOKENS => '1024',
            Module::SETTING_SYSTEM_PROMPT => 'Prompt',
        ]);
        self::assertTrue($module->handleConfigForm($c3));
        self::assertSame('', $fakeSettings->get(Module::SETTING_API_KEY));
    }
}
