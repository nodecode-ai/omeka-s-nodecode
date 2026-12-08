<?php

declare(strict_types=1);

namespace NodecodeAi\Service;

/**
 * Extracts normalized plain-text metadata from an Omeka S ItemRepresentation
 * (or associative array) for archival AI drafting without retaining secrets or raw HTML.
 */
final class ItemContextBuilder
{
    private const MAX_VALUE_CHARS = 1200;
    private const MAX_TOTAL_CHARS = 12000;

    /**
     * Extract clean property => values[] map from an Omeka S item representation.
     *
     * @param object $item Omeka\Api\Representation\ItemRepresentation (duck-typed for Omeka S 4.x portability)
     * @return array<string, list<string>>
     */
    public static function extractFromItem(object $item): array
    {
        $metadata = [];

        if (method_exists($item, 'displayTitle')) {
            $title = trim(strip_tags((string) $item->displayTitle()));
            if ($title !== '') {
                $metadata['Title'] = [$title];
            }
        }

        if (method_exists($item, 'resourceClass')) {
            $rc = $item->resourceClass();
            if (is_object($rc) && method_exists($rc, 'label')) {
                $label = trim((string) $rc->label());
                if ($label !== '') {
                    $metadata['Resource Class'] = [$label];
                }
            }
        }

        if (method_exists($item, 'values')) {
            $allValues = $item->values();
            if (is_array($allValues)) {
                foreach ($allValues as $term => $info) {
                    $values = is_array($info) && isset($info['values']) && is_array($info['values'])
                        ? $info['values']
                        : [];
                    $cleanValues = [];
                    foreach ($values as $val) {
                        $str = self::stringifyValue($val);
                        if ($str !== '') {
                            $cleanValues[] = $str;
                        }
                    }
                    if ($cleanValues !== []) {
                        $label = (is_array($info) && isset($info['alternate_label']) && is_string($info['alternate_label']) && trim($info['alternate_label']) !== '')
                            ? trim($info['alternate_label']) . ' (' . $term . ')'
                            : (string) $term;
                        $metadata[$label] = $cleanValues;
                    }
                }
            }
        }

        if (method_exists($item, 'media')) {
            $mediaList = $item->media();
            if (is_array($mediaList) && $mediaList !== []) {
                $mediaNotes = [];
                foreach ($mediaList as $media) {
                    if (!is_object($media)) {
                        continue;
                    }
                    $parts = [];
                    if (method_exists($media, 'mediaType') && $media->mediaType()) {
                        $parts[] = (string) $media->mediaType();
                    }
                    if (method_exists($media, 'displayTitle') && $media->displayTitle()) {
                        $parts[] = trim(strip_tags((string) $media->displayTitle()));
                    }
                    if (method_exists($media, 'altText') && $media->altText()) {
                        $parts[] = 'existing alt: ' . trim((string) $media->altText());
                    }
                    if ($parts !== []) {
                        $mediaNotes[] = implode(' - ', $parts);
                    }
                }
                if ($mediaNotes !== []) {
                    $metadata['Attached Media'] = $mediaNotes;
                }
            }
        }

        return $metadata;
    }

    /**
     * Format a property map into a bounded plain-text prompt block.
     *
     * @param array<string, string|list<string>> $metadata
     */
    public static function formatMetadataBlock(array $metadata): string
    {
        $lines = [];
        $totalLen = 0;

        foreach ($metadata as $label => $rawVals) {
            $vals = is_array($rawVals) ? $rawVals : [(string) $rawVals];
            foreach ($vals as $v) {
                $clean = trim((string) preg_replace('/\s+/', ' ', strip_tags((string) $v)));
                if ($clean === '') {
                    continue;
                }
                if (strlen($clean) > self::MAX_VALUE_CHARS) {
                    $clean = substr($clean, 0, self::MAX_VALUE_CHARS - 3) . '...';
                }
                $line = sprintf('%s: %s', trim((string) $label), $clean);
                if ($totalLen + strlen($line) + 1 > self::MAX_TOTAL_CHARS) {
                    break 2;
                }
                $lines[] = $line;
                $totalLen += strlen($line) + 1;
            }
        }

        return implode("\n", $lines);
    }

    /**
     * @param mixed $val
     */
    private static function stringifyValue($val): string
    {
        if (is_string($val) || is_int($val) || is_float($val)) {
            $raw = (string) $val;
        } elseif (is_object($val)) {
            if (method_exists($val, 'value') && $val->value() !== null && $val->value() !== '') {
                $raw = (string) $val->value();
            } elseif (method_exists($val, 'uri') && $val->uri() !== null && $val->uri() !== '') {
                $raw = (string) $val->uri();
            } elseif (method_exists($val, '__toString')) {
                $raw = (string) $val;
            } else {
                return '';
            }
        } else {
            return '';
        }

        $clean = trim((string) preg_replace('/\s+/', ' ', strip_tags($raw)));
        if (strlen($clean) > self::MAX_VALUE_CHARS) {
            return substr($clean, 0, self::MAX_VALUE_CHARS - 3) . '...';
        }
        return $clean;
    }
}
