<?php

declare(strict_types=1);

namespace NodecodeAi\Form;

use Laminas\Form\Element;
use Laminas\Form\Form;
use Laminas\InputFilter\InputFilterProviderInterface;

/**
 * CSRF-protected admin Curator AI Workbench form.
 */
class WorkbenchForm extends Form implements InputFilterProviderInterface
{
    public const TASK_SUMMARIZE = 'summarize';
    public const TASK_DRAFT_METADATA = 'draft_metadata';
    public const TASK_ALT_TEXT = 'alt_text';
    public const TASK_CUSTOM = 'custom';

    public function init(): void
    {
        $this->add([
            'name' => 'nodecode_workbench_csrf',
            'type' => Element\Csrf::class,
            'options' => [
                'csrf_options' => [
                    'timeout' => 3600,
                ],
            ],
        ]);

        $this->add([
            'name' => 'task',
            'type' => Element\Select::class,
            'options' => [
                'label' => 'Task', // @translate
                'value_options' => [
                    self::TASK_SUMMARIZE => 'Summarize Item / Record for Dublin Core',
                    self::TASK_DRAFT_METADATA => 'Draft Dublin Core Metadata Suggestions (JSON)',
                    self::TASK_ALT_TEXT => 'Generate WCAG Accessibility Alt-Text',
                    self::TASK_CUSTOM => 'Custom Prompt',
                ],
            ],
            'attributes' => [
                'id' => 'nodecode-task',
            ],
        ]);

        $this->add([
            'name' => 'item_id',
            'type' => Element\Number::class,
            'options' => [
                'label' => 'Omeka S Item ID (optional)', // @translate
                'info' => 'Load an existing Omeka S item directly into the workbench without modifying the stored record.', // @translate
            ],
            'attributes' => [
                'id' => 'nodecode-item-id',
                'min' => 1,
                'step' => 1,
                'placeholder' => 'e.g. 42',
            ],
        ]);

        $this->add([
            'name' => 'source_text',
            'type' => Element\Textarea::class,
            'options' => [
                'label' => 'Source Text or Additional Instructions', // @translate
                'info' => 'Paste archival text, transcription, or curator notes. Never logged or retained.', // @translate
            ],
            'attributes' => [
                'id' => 'nodecode-source-text',
                'rows' => 6,
            ],
        ]);

        $this->add([
            'name' => 'model_override',
            'type' => Element\Text::class,
            'options' => [
                'label' => 'Model Override (optional)', // @translate
                'info' => 'Leave blank to use the configured default model.', // @translate
            ],
            'attributes' => [
                'id' => 'nodecode-model-override',
                'placeholder' => 'nodecode-cyber-v1',
            ],
        ]);
    }

    public function getInputFilterSpecification(): array
    {
        return [
            'task' => [
                'required' => true,
            ],
            'item_id' => [
                'required' => false,
                'filters' => [
                    ['name' => 'StringTrim'],
                ],
                'validators' => [
                    ['name' => 'Digits'],
                ],
            ],
            'source_text' => [
                'required' => false,
                'filters' => [
                    ['name' => 'StringTrim'],
                ],
            ],
            'model_override' => [
                'required' => false,
                'filters' => [
                    ['name' => 'StringTrim'],
                ],
            ],
        ];
    }
}
