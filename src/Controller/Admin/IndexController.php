<?php

declare(strict_types=1);

namespace NodecodeAi\Controller\Admin;

use Laminas\Form\Element\Csrf;
use Laminas\Form\Form;
use Laminas\Mvc\Controller\AbstractActionController;
use Laminas\View\Model\ViewModel;
use NodecodeAi\Form\WorkbenchForm;
use NodecodeAi\Security\Redactor;
use NodecodeAi\Service\Client;
use NodecodeAi\Service\ItemContextBuilder;
use Psr\Container\ContainerInterface;

/**
 * Admin controller for /admin/nodecode-ai (connection check and Curator AI Workbench).
 * Restricted to Global Administrator and Supervisor roles by Omeka S ACL.
 */
class IndexController extends AbstractActionController
{
    private Client $client;
    private ContainerInterface $formManager;

    public function __construct(Client $client, ContainerInterface $formManager)
    {
        $this->client = $client;
        $this->formManager = $formManager;
    }

    public function indexAction(): ViewModel
    {
        /** @var WorkbenchForm $form */
        $form = $this->formManager->get(WorkbenchForm::class);
        $testForm = $this->buildTestForm();

        $resultText = null;
        $resultMeta = null;
        $errorMessage = null;
        $loadedItemTitle = null;

        if ($this->getRequest()->isPost()) {
            $post = $this->params()->fromPost();
            $form->setData($post);
            if ($form->isValid()) {
                $data = $form->getData();
                $task = (string) ($data['task'] ?? WorkbenchForm::TASK_SUMMARIZE);
                $itemIdRaw = trim((string) ($data['item_id'] ?? ''));
                $sourceText = trim((string) ($data['source_text'] ?? ''));
                $modelOverride = trim((string) ($data['model_override'] ?? ''));
                $options = $modelOverride !== '' ? ['model' => $modelOverride] : [];

                try {
                    $itemMetadata = [];
                    if ($itemIdRaw !== '') {
                        $item = $this->api()->read('items', (int) $itemIdRaw)->getContent();
                        $itemMetadata = ItemContextBuilder::extractFromItem($item);
                        if (method_exists($item, 'displayTitle')) {
                            $loadedItemTitle = (string) $item->displayTitle();
                        }
                    }

                    if ($task === WorkbenchForm::TASK_SUMMARIZE) {
                        if ($sourceText !== '') {
                            $itemMetadata['Curator Notes'] = [$sourceText];
                        }
                        $resp = $this->client->summarizeItem($itemMetadata, 3, $options);
                        $resultText = $resp->getContent();
                        $resultMeta = [
                            'model' => $resp->getModel(),
                            'tokens' => $resp->getTotalTokens(),
                        ];
                    } elseif ($task === WorkbenchForm::TASK_DRAFT_METADATA) {
                        $combined = trim(ItemContextBuilder::formatMetadataBlock($itemMetadata) . "\n" . $sourceText);
                        $draft = $this->client->draftMetadata($combined, ['dcterms:title', 'dcterms:description', 'dcterms:subject', 'dcterms:type'], $options);
                        $resultText = (string) json_encode($draft, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
                        $resultMeta = [
                            'model' => $modelOverride !== '' ? $modelOverride : $this->client->getSettings()->getModel(),
                            'tokens' => null,
                        ];
                    } elseif ($task === WorkbenchForm::TASK_ALT_TEXT) {
                        $title = $loadedItemTitle ?? ($sourceText !== '' ? substr($sourceText, 0, 120) : 'Archival object');
                        $desc = ItemContextBuilder::formatMetadataBlock($itemMetadata);
                        $resp = $this->client->generateAltText($title, $desc !== '' ? $desc : null, $sourceText !== '' ? $sourceText : null, $options);
                        $resultText = $resp->getContent();
                        $resultMeta = [
                            'model' => $resp->getModel(),
                            'tokens' => $resp->getTotalTokens(),
                        ];
                    } else {
                        $combined = $itemMetadata !== []
                            ? "Omeka S Record:\n" . ItemContextBuilder::formatMetadataBlock($itemMetadata) . "\n\nInstruction:\n" . $sourceText
                            : $sourceText;
                        $resp = $this->client->complete($combined, null, $options);
                        $resultText = $resp->getContent();
                        $resultMeta = [
                            'model' => $resp->getModel(),
                            'tokens' => $resp->getTotalTokens(),
                        ];
                    }
                } catch (\Throwable $e) {
                    $errorMessage = Redactor::redact($e->getMessage(), $this->client->getSettings()->getApiKey());
                }
            } else {
                $errorMessage = 'Please check the workbench form fields and try again.';
            }
        }

        $view = new ViewModel([
            'form' => $form,
            'testForm' => $testForm,
            'settings' => $this->client->getSettings(),
            'isConfigured' => $this->client->isConfigured(),
            'resultText' => $resultText,
            'resultMeta' => $resultMeta,
            'errorMessage' => $errorMessage,
            'loadedItemTitle' => $loadedItemTitle,
        ]);
        $view->setTemplate('nodecode-ai/admin/index/index');
        return $view;
    }

    public function testConnectionAction()
    {
        if (!$this->getRequest()->isPost()) {
            return $this->redirect()->toRoute('admin/nodecode-ai');
        }

        $testForm = $this->buildTestForm();
        $testForm->setData($this->params()->fromPost());
        if (!$testForm->isValid()) {
            $this->messenger()->addError('Invalid CSRF token. Please retry the connection test.');
            return $this->redirect()->toRoute('admin/nodecode-ai');
        }

        $probe = $this->client->testConnection();
        if ($probe['ok']) {
            $modelList = $probe['models'] !== [] ? implode(', ', $probe['models']) : 'none reported';
            $this->messenger()->addSuccess(sprintf(
                'Connected to Nodecode API in %d ms. Available models: %s',
                $probe['latencyMs'],
                $modelList
            ));
        } else {
            $this->messenger()->addError(sprintf(
                'Nodecode API connection test failed: %s',
                (string) ($probe['error'] ?? 'Unknown error')
            ));
        }

        return $this->redirect()->toRoute('admin/nodecode-ai');
    }

    private function buildTestForm(): Form
    {
        $form = new Form('nodecode_test_connection');
        $form->add([
            'name' => 'nodecode_test_csrf',
            'type' => Csrf::class,
        ]);
        return $form;
    }
}
