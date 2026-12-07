<?php

declare(strict_types=1);

namespace GalacticShrine\Ender\TextManager\Loader;

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMXPath;
use GalacticShrine\Ender\TextManager\Exception\TextManagerException;
use JsonException;

/** Reads translation catalog formats without a Symfony or Twig dependency. */
final class TranslationFileLoader
{
    /** @var array<string, array{digest: string, data: array<string, string>}> */
    private array $cache = [];

    /** @return array<string, string> */
    public function read(string $file): array
    {
        if (!is_file($file) || !is_readable($file)) {
            throw new TextManagerException(sprintf('Translation file not found or not readable: %s', $file));
        }

        $content = @file_get_contents($file);
        if ($content === false) {
            throw new TextManagerException(sprintf('Unable to read translation file: %s', $file));
        }

        $digest = hash('sha256', $content);
        if (isset($this->cache[$file]) && $this->cache[$file]['digest'] === $digest) {
            return $this->cache[$file]['data'];
        }

        $extension = strtolower(pathinfo($file, PATHINFO_EXTENSION));
        $data = match ($extension) {
            'json' => $this->parseJson($content, $file),
            'yaml', 'yml' => YamlCatalogLoader::parse($content, $file),
            'xml' => $this->parseXml($content, $file),
            'xlf', 'xliff' => $this->parseXliff($content, $file),
            default => throw new TextManagerException(sprintf('Unsupported translation format: %s', $extension)),
        };

        foreach ($data as $key => $text) {
            if (!is_string($key) || !is_string($text)) {
                throw new TextManagerException(sprintf('Translation entries must map string keys to string values: %s', $file));
            }
        }
        $this->cache[$file] = ['digest' => $digest, 'data' => $data];

        return $data;
    }

    public function clearCache(): void
    {
        $this->cache = [];
    }

    /** @return array<string, string> */
    private function parseJson(string $content, string $file): array
    {
        try {
            $data = json_decode($content, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new TextManagerException(sprintf('Invalid JSON translation file: %s', $file), 0, $exception);
        }

        if (!is_array($data) || array_is_list($data) && $data !== []) {
            throw new TextManagerException(sprintf('Expected a JSON object of translations: %s', $file));
        }

        return $data;
    }

    /** @return array<string, string> */
    private function parseXml(string $content, string $file): array
    {
        $document = $this->loadDocument($content, $file);
        $root = $document->documentElement;
        if ($root === null || !in_array($root->localName, ['translations', 'texts', 'catalog'], true)) {
            throw new TextManagerException(sprintf('Expected <translations>, <texts> or <catalog> root: %s', $file));
        }

        $result = [];
        foreach ($root->childNodes as $child) {
            if (!$child instanceof DOMElement) {
                continue;
            }
            $key = $child->getAttribute('key');
            if ($key === '') {
                $key = $child->getAttribute('name');
            }
            if ($key === '' && !in_array($child->localName, ['item', 'entry', 'text'], true)) {
                $key = $child->localName;
            }
            if ($key === '') {
                throw new TextManagerException(sprintf('Missing translation key in %s', $file));
            }
            if (array_key_exists($key, $result)) {
                throw new TextManagerException(sprintf('Duplicate translation key %s in %s', $key, $file));
            }
            foreach ($child->childNodes as $nested) {
                if ($nested instanceof DOMElement) {
                    throw new TextManagerException(sprintf('Nested XML translation entry is not supported: %s', $file));
                }
            }
            $result[$key] = $child->textContent;
        }

        return $result;
    }

    /** @return array<string, string> */
    private function parseXliff(string $content, string $file): array
    {
        $document = $this->loadDocument($content, $file);
        $root = $document->documentElement;
        if ($root === null || $root->localName !== 'xliff') {
            throw new TextManagerException(sprintf('Expected XLIFF document: %s', $file));
        }

        $xpath = new DOMXPath($document);
        $result = [];
        // local-name() supports both XLIFF 1.2 (trans-unit) and 2.x (unit).
        $units = $xpath->query('//*[local-name()="trans-unit" or local-name()="unit"]');
        if ($units === false) {
            throw new TextManagerException(sprintf('Unable to read XLIFF units: %s', $file));
        }
        foreach ($units as $unit) {
            if (!$unit instanceof DOMElement) {
                continue;
            }
            $key = $unit->getAttribute('id');
            $source = $xpath->query('.//*[local-name()="source"]', $unit)?->item(0);
            $target = $xpath->query('.//*[local-name()="target"]', $unit)?->item(0);
            if ($key === '') {
                $key = $source?->textContent ?? '';
            }
            if ($key === '' || ($source === null && $target === null)) {
                throw new TextManagerException(sprintf('Invalid XLIFF unit in %s', $file));
            }
            if (array_key_exists($key, $result)) {
                throw new TextManagerException(sprintf('Duplicate XLIFF key %s in %s', $key, $file));
            }
            $result[$key] = ($target ?? $source)->textContent;
        }

        return $result;
    }

    private function loadDocument(string $content, string $file): DOMDocument
    {
        if (!class_exists(DOMDocument::class)) {
            throw new TextManagerException('XML/XLIFF support requires the ext-dom PHP extension.');
        }

        $previous = libxml_use_internal_errors(true);
        try {
            $document = new DOMDocument('1.0', 'UTF-8');
            // No entity substitution; external network resolution is forbidden.
            if (!$document->loadXML($content, LIBXML_NONET | LIBXML_NOBLANKS) || $document->doctype !== null) {
                throw new TextManagerException(sprintf('Malformed or unsafe XML in %s', $file));
            }
            return $document;
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    }
}
