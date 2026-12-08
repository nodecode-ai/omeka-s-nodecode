<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/vendor/autoload.php';

// Minimal Omeka\Module\AbstractModule stub when running unit tests outside full Omeka S core.
if (!class_exists('Omeka\\Module\\AbstractModule')) {
    require_once __DIR__ . '/Stubs/AbstractModule.php';
}
