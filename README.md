# Nodecode AI for Omeka S

Zero Data Retention AI assistant for [Omeka S](https://omeka.org/s/) 4.x digital libraries, museums, and archives, powered by [Nodecode](https://nodecode.ai/)'s OpenAI-compatible API ([Cyber v1](https://nodecode.ai/cyber) and Decide v1).

Built and maintained by [Foresight Labs](https://nodecode.ai/) (based in the EU). Zero external PHP vendor dependencies required at runtime.

## Features

- **Archival Metadata Summarization** - Draft concise Dublin Core abstracts directly from existing Omeka S item metadata (`dcterms:*`, resource class, and attached media).
- **Structured Dublin Core Suggestions** - Extract JSON property suggestions (`dcterms:title`, `dcterms:description`, `dcterms:subject`, `dcterms:type`) from transcriptions or archival notes for human curator review before saving.
- **WCAG Accessibility Alt-Text** - Generate concise, screen-reader-friendly alt text for collection media.
- **Deterministic Classification (`decide`)** - Classify records against controlled vocabulary choices using `nodecode-decide-v1`.
- **Admin Curator Workbench & Connection Check** - CSRF-protected Omeka S admin screen (`/admin/nodecode-ai`) restricted to Global Administrators and Supervisors, with a live `/v1/models` health check.
- **Reusable PHP Service & View Helper** - Inject `NodecodeAi\Service\Client` via Laminas ServiceManager or call `$this->nodecodeAi()` in custom Omeka S modules and templates.
- **Strict Zero Data Retention & Security** - Designed for [Zero Data Retention](https://nodecode.ai/zero-data-retention): never logs prompt bodies or responses, sends zero telemetry, refuses HTTP redirects to prevent Bearer token leaks, enforces HTTPS on remote endpoints, redacts API keys from all error messages, and supports `NODECODE_API_KEY` environment variables so keys never need to touch the database.

## Requirements

- Omeka S `^4.0.0`
- PHP `>=8.1` with `ext-curl` and `ext-json`
- A Nodecode API key (see the [Cyber v1 documentation](https://nodecode.ai/docs/cyber)) or any OpenAI-compatible endpoint

## Installation

1. Download the latest `NodecodeAi-*.zip` package from the [GitHub Releases](https://github.com/nodecode-ai/omeka-s-nodecode/releases) page.
2. Extract the archive into your Omeka S `modules/` directory so the path is `modules/NodecodeAi/Module.php`.
3. In the Omeka S Admin panel, open **Modules** and click **Install** next to **Nodecode AI**.
4. Click **Configure** to set your API key (or set the `NODECODE_API_KEY` environment variable on the web server) and choose your default model (`nodecode-cyber-v1` or `nodecode-decide-v1`).

## Configuration

| Setting | Default | Notes |
|---|---|---|
| API Key | *(env fallback)* | Stored masked in Omeka S settings or read from `NODECODE_API_KEY` |
| API Base URL | `https://api.nodecode.ai/v1` | HTTPS required for remote hosts; plain HTTP allowed only for `localhost` / `127.0.0.1` / `::1` |
| Default Model | `nodecode-cyber-v1` | Any model exposed by `/v1/models` |
| HTTP Timeout | `60` | Range `5` to `300` seconds |
| Max Retries | `2` | Automatic exponential backoff on HTTP `429` and `5xx` |
| Temperature | `0.2` | Range `0.0` to `2.0` |
| Max Output Tokens | `1024` | Range `16` to `16384` |

## Developer Usage

### From a Controller or Job via Laminas ServiceManager

```php
<?php

/** @var \NodecodeAi\Service\Client $nodecode */
$nodecode = $services->get(\NodecodeAi\Service\Client::class);

// Read-only connectivity check
$probe = $nodecode->testConnection();

// Summarize an Omeka S item's metadata
$metadata = \NodecodeAi\Service\ItemContextBuilder::extractFromItem($item);
$summary = $nodecode->summarizeItem($metadata, 3);
echo $summary->getContent();

// Draft structured Dublin Core metadata suggestions
$suggestions = $nodecode->draftMetadata(
    $transcriptionText,
    ['dcterms:title', 'dcterms:description', 'dcterms:subject', 'dcterms:type']
);

// Classify against controlled terms using Decide v1
$decision = $nodecode->decide(
    'Which Dublin Core Type best fits this record?',
    ['Text', 'StillImage', 'Sound', 'MovingImage', 'PhysicalObject'],
    $summary->getContent()
);
```

### From a View Template

```php
<?php if ($this->nodecodeAi()->isConfigured()): ?>
    <?php $alt = $this->nodecodeAi()->generateAltText($item->displayTitle()); ?>
    <p><?= $this->escapeHtml($alt->getContent()); ?></p>
<?php endif; ?>
```

## Development & Testing

```bash
composer install
composer test
```

Build a release archive following Omeka's addon packaging specification:

```bash
git archive --output=NodecodeAi-1.0.0.zip --prefix=NodecodeAi/ v1.0.0
```

## Links

- Website: [nodecode.ai](https://nodecode.ai/)
- Cyber v1 overview: [nodecode.ai/cyber](https://nodecode.ai/cyber)
- API documentation: [nodecode.ai/docs/cyber](https://nodecode.ai/docs/cyber)
- Zero Data Retention architecture: [nodecode.ai/zero-data-retention](https://nodecode.ai/zero-data-retention)
- Issue tracker: [GitHub Issues](https://github.com/nodecode-ai/omeka-s-nodecode/issues)

## License

Licensed under the [GNU General Public License v3.0](https://github.com/nodecode-ai/omeka-s-nodecode/blob/main/LICENSE) (GPL-3.0-or-later), matching Omeka S.
