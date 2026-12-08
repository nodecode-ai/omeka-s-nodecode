<?php

declare(strict_types=1);

namespace NodecodeAi\View\Helper;

use Laminas\View\Helper\AbstractHelper;
use NodecodeAi\Model\ChatResponse;
use NodecodeAi\Service\Client;
use NodecodeAi\Service\ItemContextBuilder;

/**
 * Omeka S view helper exposing read-only Nodecode AI helpers via $this->nodecodeAi().
 */
class NodecodeAiHelper extends AbstractHelper
{
    private Client $client;

    public function __construct(Client $client)
    {
        $this->client = $client;
    }

    public function __invoke(): self
    {
        return $this;
    }

    public function isConfigured(): bool
    {
        return $this->client->isConfigured();
    }

    public function client(): Client
    {
        return $this->client;
    }

    /**
     * @param object $item Omeka\Api\Representation\ItemRepresentation
     * @param array<string, mixed> $options
     */
    public function summarizeItem(object $item, int $maxSentences = 3, array $options = []): ChatResponse
    {
        $metadata = ItemContextBuilder::extractFromItem($item);
        return $this->client->summarizeItem($metadata, $maxSentences, $options);
    }

    /**
     * @param array<string, mixed> $options
     */
    public function generateAltText(
        string $title,
        ?string $description = null,
        ?string $mediaContext = null,
        array $options = []
    ): ChatResponse {
        return $this->client->generateAltText($title, $description, $mediaContext, $options);
    }
}
