<?php

declare(strict_types=1);

namespace NodecodeAi\Form;

use Laminas\Form\Element;
use Laminas\Form\Form;
use Laminas\InputFilter\InputFilterProviderInterface;
use NodecodeAi\Config\Settings;
use NodecodeAi\Module;

/**
 * Omeka S module configuration form for Nodecode AI.
 */
class ConfigForm extends Form implements InputFilterProviderInterface
{
    public function init(): void
    {
        $this->add([
            'name' => Module::SETTING_API_KEY,
            'type' => Element\Password::class,
            'options' => [
                'label' => 'Nodecode API Key', // @translate
                'info' => 'Leave blank to keep the existing key or rely on the NODECODE_API_KEY environment variable.', // @translate
            ],
            'attributes' => [
                'id' => Module::SETTING_API_KEY,
                'autocomplete' => 'new-password',
                'placeholder' => 'nc_...',
            ],
        ]);

        $this->add([
            'name' => 'nodecode_ai_clear_api_key',
            'type' => Element\Checkbox::class,
            'options' => [
                'label' => 'Clear stored API key', // @translate
                'info' => 'Check this box and save to remove the API key stored in the database.', // @translate
            ],
            'attributes' => [
                'id' => 'nodecode_ai_clear_api_key',
            ],
        ]);

        $this->add([
            'name' => Module::SETTING_BASE_URL,
            'type' => Element\Url::class,
            'options' => [
                'label' => 'API Base URL', // @translate
                'info' => 'OpenAI-compatible endpoint. Default: https://api.nodecode.ai/v1 (HTTPS required for remote hosts).', // @translate
            ],
            'attributes' => [
                'id' => Module::SETTING_BASE_URL,
                'required' => true,
                'value' => Settings::DEFAULT_BASE_URL,
            ],
        ]);

        $this->add([
            'name' => Module::SETTING_MODEL,
            'type' => Element\Text::class,
            'options' => [
                'label' => 'Default Model', // @translate
                'info' => 'Model ID to call (e.g. nodecode-cyber-v1 or nodecode-decide-v1).', // @translate
            ],
            'attributes' => [
                'id' => Module::SETTING_MODEL,
                'required' => true,
                'value' => Settings::DEFAULT_MODEL,
            ],
        ]);

        $this->add([
            'name' => Module::SETTING_TIMEOUT,
            'type' => Element\Number::class,
            'options' => [
                'label' => 'HTTP Timeout (seconds)', // @translate
                'info' => 'Allowed range: 5 to 300 seconds.', // @translate
            ],
            'attributes' => [
                'id' => Module::SETTING_TIMEOUT,
                'min' => 5,
                'max' => 300,
                'step' => 1,
                'value' => Settings::DEFAULT_TIMEOUT,
            ],
        ]);

        $this->add([
            'name' => Module::SETTING_MAX_RETRIES,
            'type' => Element\Number::class,
            'options' => [
                'label' => 'Max Retries (429 / 5xx)', // @translate
                'info' => 'Automatic backoff retries on rate limits or transient server errors (0 to 5).', // @translate
            ],
            'attributes' => [
                'id' => Module::SETTING_MAX_RETRIES,
                'min' => 0,
                'max' => 5,
                'step' => 1,
                'value' => Settings::DEFAULT_MAX_RETRIES,
            ],
        ]);

        $this->add([
            'name' => Module::SETTING_TEMPERATURE,
            'type' => Element\Number::class,
            'options' => [
                'label' => 'Temperature', // @translate
                'info' => 'Sampling temperature between 0.0 (deterministic) and 2.0.', // @translate
            ],
            'attributes' => [
                'id' => Module::SETTING_TEMPERATURE,
                'min' => 0,
                'max' => 2,
                'step' => '0.1',
                'value' => Settings::DEFAULT_TEMPERATURE,
            ],
        ]);

        $this->add([
            'name' => Module::SETTING_MAX_TOKENS,
            'type' => Element\Number::class,
            'options' => [
                'label' => 'Max Output Tokens', // @translate
                'info' => 'Upper bound on completion length (16 to 16384).', // @translate
            ],
            'attributes' => [
                'id' => Module::SETTING_MAX_TOKENS,
                'min' => 16,
                'max' => 16384,
                'step' => 1,
                'value' => Settings::DEFAULT_MAX_TOKENS,
            ],
        ]);

        $this->add([
            'name' => Module::SETTING_SYSTEM_PROMPT,
            'type' => Element\Textarea::class,
            'options' => [
                'label' => 'Default System Prompt', // @translate
                'info' => 'Base instruction prepended to archival drafting tasks.', // @translate
            ],
            'attributes' => [
                'id' => Module::SETTING_SYSTEM_PROMPT,
                'rows' => 4,
            ],
        ]);
    }

    public function getInputFilterSpecification(): array
    {
        return [
            Module::SETTING_API_KEY => [
                'required' => false,
                'filters' => [
                    ['name' => 'StringTrim'],
                ],
            ],
            'nodecode_ai_clear_api_key' => [
                'required' => false,
            ],
            Module::SETTING_BASE_URL => [
                'required' => true,
                'filters' => [
                    ['name' => 'StringTrim'],
                ],
            ],
            Module::SETTING_MODEL => [
                'required' => true,
                'filters' => [
                    ['name' => 'StringTrim'],
                ],
            ],
            Module::SETTING_TIMEOUT => [
                'required' => true,
                'validators' => [
                    ['name' => 'Between', 'options' => ['min' => 5, 'max' => 300]],
                ],
            ],
            Module::SETTING_MAX_RETRIES => [
                'required' => true,
                'validators' => [
                    ['name' => 'Between', 'options' => ['min' => 0, 'max' => 5]],
                ],
            ],
            Module::SETTING_TEMPERATURE => [
                'required' => true,
                'validators' => [
                    ['name' => 'Between', 'options' => ['min' => 0, 'max' => 2]],
                ],
            ],
            Module::SETTING_MAX_TOKENS => [
                'required' => true,
                'validators' => [
                    ['name' => 'Between', 'options' => ['min' => 16, 'max' => 16384]],
                ],
            ],
            Module::SETTING_SYSTEM_PROMPT => [
                'required' => false,
                'filters' => [
                    ['name' => 'StringTrim'],
                ],
            ],
        ];
    }
}
