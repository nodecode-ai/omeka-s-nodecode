<?php

declare(strict_types=1);

namespace NodecodeAi;

use Laminas\Mvc\Controller\AbstractController;
use Laminas\ServiceManager\ServiceLocatorInterface;
use Laminas\View\Renderer\PhpRenderer;
use NodecodeAi\Config\Settings;
use NodecodeAi\Form\ConfigForm;
use Omeka\Module\AbstractModule;

/**
 * Nodecode AI module for Omeka S 4.x.
 *
 * Provides Zero Data Retention AI metadata drafting, Dublin Core summarization,
 * WCAG alt-text generation, and classification backed by Nodecode's
 * OpenAI-compatible API (Cyber v1, Decide v1, or any custom endpoint).
 */
class Module extends AbstractModule
{
    public const SETTING_API_KEY = 'nodecode_ai_api_key';
    public const SETTING_BASE_URL = 'nodecode_ai_base_url';
    public const SETTING_MODEL = 'nodecode_ai_model';
    public const SETTING_TIMEOUT = 'nodecode_ai_timeout';
    public const SETTING_MAX_RETRIES = 'nodecode_ai_max_retries';
    public const SETTING_TEMPERATURE = 'nodecode_ai_temperature';
    public const SETTING_MAX_TOKENS = 'nodecode_ai_max_tokens';
    public const SETTING_SYSTEM_PROMPT = 'nodecode_ai_system_prompt';

    public const ALL_SETTINGS = [
        self::SETTING_API_KEY,
        self::SETTING_BASE_URL,
        self::SETTING_MODEL,
        self::SETTING_TIMEOUT,
        self::SETTING_MAX_RETRIES,
        self::SETTING_TEMPERATURE,
        self::SETTING_MAX_TOKENS,
        self::SETTING_SYSTEM_PROMPT,
    ];

    public function getConfig(): array
    {
        return include __DIR__ . '/config/module.config.php';
    }

    public function install(ServiceLocatorInterface $serviceLocator): void
    {
        $settings = $serviceLocator->get('Omeka\Settings');
        $defaults = Settings::defaults();

        foreach ($defaults as $key => $value) {
            if ($settings->get($key) === null) {
                $settings->set($key, $value);
            }
        }
    }

    public function uninstall(ServiceLocatorInterface $serviceLocator): void
    {
        $settings = $serviceLocator->get('Omeka\Settings');
        foreach (self::ALL_SETTINGS as $key) {
            $settings->delete($key);
        }
    }

    public function getConfigForm(PhpRenderer $renderer): string
    {
        $services = $this->getServiceLocator();
        $settings = $services->get('Omeka\Settings');
        $formManager = $services->get('FormElementManager');

        /** @var ConfigForm $form */
        $form = $formManager->get(ConfigForm::class);
        $resolved = Settings::fromOmekaSettings($settings);

        // Never echo stored secrets back into rendered HTML.
        $form->setData([
            self::SETTING_API_KEY => '',
            'nodecode_ai_clear_api_key' => '0',
            self::SETTING_BASE_URL => $resolved->getBaseUrl(),
            self::SETTING_MODEL => $resolved->getModel(),
            self::SETTING_TIMEOUT => (string) $resolved->getTimeout(),
            self::SETTING_MAX_RETRIES => (string) $resolved->getMaxRetries(),
            self::SETTING_TEMPERATURE => (string) $resolved->getTemperature(),
            self::SETTING_MAX_TOKENS => (string) $resolved->getMaxTokens(),
            self::SETTING_SYSTEM_PROMPT => $resolved->getSystemPrompt(),
        ]);

        $statusNotice = '';
        if ($resolved->hasEnvApiKey()) {
            $statusNotice = '<p class="explanation">' . $renderer->escapeHtml(
                'NODECODE_API_KEY environment variable is set. Stored database key is optional.'
            ) . '</p>';
        } elseif ($resolved->hasStoredApiKey()) {
            $statusNotice = '<p class="explanation">' . $renderer->escapeHtml(
                'An API key is stored in Omeka S settings. Leave the API Key field blank to keep it.'
            ) . '</p>';
        }

        return $statusNotice . $renderer->formCollection($form);
    }

    public function handleConfigForm(AbstractController $controller): bool
    {
        $services = $this->getServiceLocator();
        $settings = $services->get('Omeka\Settings');
        $formManager = $services->get('FormElementManager');

        /** @var ConfigForm $form */
        $form = $formManager->get(ConfigForm::class);
        $params = $controller->params()->fromPost();
        $form->setData($params);

        if (!$form->isValid()) {
            $controller->messenger()->addFormErrors($form);
            return false;
        }

        $data = $form->getData();
        $baseUrl = Settings::normalizeBaseUrl((string) ($data[self::SETTING_BASE_URL] ?? Settings::DEFAULT_BASE_URL));
        if (!Settings::isAllowedBaseUrl($baseUrl)) {
            $controller->messenger()->addError(
                'API Base URL must use HTTPS (plain HTTP is allowed only for localhost / loopback addresses).'
            );
            return false;
        }

        $clearKey = !empty($data['nodecode_ai_clear_api_key']);
        $submittedKey = trim((string) ($data[self::SETTING_API_KEY] ?? ''));
        if ($clearKey) {
            $settings->set(self::SETTING_API_KEY, '');
        } elseif ($submittedKey !== '') {
            $settings->set(self::SETTING_API_KEY, $submittedKey);
        }

        $settings->set(self::SETTING_BASE_URL, $baseUrl);
        $settings->set(self::SETTING_MODEL, trim((string) ($data[self::SETTING_MODEL] ?? Settings::DEFAULT_MODEL)));
        $settings->set(self::SETTING_TIMEOUT, (int) ($data[self::SETTING_TIMEOUT] ?? Settings::DEFAULT_TIMEOUT));
        $settings->set(self::SETTING_MAX_RETRIES, (int) ($data[self::SETTING_MAX_RETRIES] ?? Settings::DEFAULT_MAX_RETRIES));
        $settings->set(self::SETTING_TEMPERATURE, (float) ($data[self::SETTING_TEMPERATURE] ?? Settings::DEFAULT_TEMPERATURE));
        $settings->set(self::SETTING_MAX_TOKENS, (int) ($data[self::SETTING_MAX_TOKENS] ?? Settings::DEFAULT_MAX_TOKENS));
        $settings->set(self::SETTING_SYSTEM_PROMPT, trim((string) ($data[self::SETTING_SYSTEM_PROMPT] ?? Settings::DEFAULT_SYSTEM_PROMPT)));

        return true;
    }
}
