<?php

declare(strict_types=1);

namespace GalacticShrine\Ender\TextManager\Loader;

use GalacticShrine\Ender\TextManager\Exception\TextManagerException;
use stdClass;

/** Reads a single data-only catalog through ext-yaml and LibYAML. */
final class YamlCatalogLoader
{
    private const MAX_BYTES = 1048576;
    private const MAX_ENTRIES = 10000;
    private const MAX_DEPTH = 32;

    /** @return array<string,string> */
    public static function parse(string $content, string $file): array
    {
        if (!function_exists('yaml_parse')) {
            throw new TextManagerException('YAML translation catalogs require ext-yaml.');
        }
        foreach (['yaml.decode_php', 'yaml.decode_timestamp', 'yaml.decode_binary'] as $setting) {
            if ((bool) ini_get($setting)) {
                throw new TextManagerException(sprintf('%s must be disabled when loading YAML translations: %s', $setting, $file));
            }
        }
        if (strlen($content) > self::MAX_BYTES || !preg_match('//u', $content) || str_contains($content, "\0")) {
            throw new TextManagerException(sprintf('Expected a UTF-8 YAML catalog of at most 1 MiB: %s', $file));
        }
        if (preg_match('/(?:\A|[\r\n\x{0085}\x{2028}\x{2029}])\x{FEFF}?%TAG(?:[ \t]|\z)/u', $content)) {
            throw new TextManagerException(sprintf('Custom YAML tag directives are unsupported: %s', $file));
        }

        do {
            $marker = 'ender' . bin2hex(random_bytes(16));
        } while (str_contains($content, $marker));

        // The PECL API exposes no alias events. Redirect alias references to
        // nonexistent anchors before decoding, and restore literal stars in scalars.
        $source = str_replace('*', '*' . $marker, $content);
        $strings = [];
        $entries = 0;
        $callbacks = [
            YAML_STR_TAG => static function (mixed $scalar) use (&$strings, $marker, $file): string {
                if (!is_string($scalar)) {
                    throw new TextManagerException(sprintf('Expected a YAML string scalar: %s', $file));
                }
                if (count($strings) === self::MAX_ENTRIES * 2) {
                    throw new TextManagerException(sprintf('Too many strings in YAML catalog: %s', $file));
                }
                // Every key needs a distinct PHP string until we can check the decoded keys.
                $token = $marker . ':' . count($strings);
                $strings[$token] = str_replace('*' . $marker, '*', $scalar);
                return $token;
            },
            YAML_MAP_TAG => static function (mixed $map) use (&$entries, $file): stdClass {
                if (!is_array($map) || ($map !== [] && array_is_list($map))) {
                    throw new TextManagerException(sprintf('Expected a YAML translation mapping: %s', $file));
                }
                $entries += count($map);
                if ($entries > self::MAX_ENTRIES) {
                    throw new TextManagerException(sprintf('Too many entries in YAML catalog: %s', $file));
                }
                return (object) ['entries' => $map];
            },
            'tag:yaml.org,2002:merge' => static function () use ($file): never {
                throw new TextManagerException(sprintf('YAML merge tags are unsupported in translation catalogs: %s', $file));
            },
        ];

        $count = 0;
        set_error_handler(static function (int $severity, string $message) use ($file, $marker): never {
            if (str_contains($message, 'alias') && str_contains($message, $marker)) {
                throw new TextManagerException(sprintf('YAML aliases are unsupported in translation catalogs: %s', $file));
            }
            throw new TextManagerException(sprintf('Invalid YAML translations in %s: %s', $file, str_replace($marker, '', $message)));
        }, E_WARNING | E_NOTICE);
        try {
            $documents = yaml_parse($source, -1, $count, $callbacks);
        } finally {
            restore_error_handler();
        }
        if ($count !== 1 || !is_array($documents) || !(($documents[0] ?? null) instanceof stdClass)) {
            throw new TextManagerException(sprintf('Expected exactly one YAML translation mapping (custom tags are unsupported): %s', $file));
        }

        $translations = [];
        self::flatten($documents[0], $strings, $file, $translations);
        return $translations;
    }

    /**
     *  @param array<string,string> $strings
     *  @param array<string,string> $translations
     */
    private static function flatten(stdClass $node, array $strings, string $file, array &$translations, string $prefix = '', int $depth = 1): void
    {
        if ($depth > self::MAX_DEPTH) {
            throw new TextManagerException(sprintf('YAML translation nesting exceeds %d levels: %s', self::MAX_DEPTH, $file));
        }
        $keys = [];
        foreach ($node->entries as $encodedKey => $value) {
            $key = $strings[$encodedKey] ?? '';
            if ($key === '') {
                throw new TextManagerException(sprintf('YAML translation keys must be nonempty strings: %s', $file));
            }
            if (!preg_match('/\A[A-Za-z][A-Za-z0-9_]*(?:\.[A-Za-z][A-Za-z0-9_]*)*\z/D', $key)) {
                throw new TextManagerException(sprintf('Invalid YAML translation key %s in %s', $key, $file));
            }
            $path = $prefix . $key;
            if (isset($keys[$key])) {
                throw new TextManagerException(sprintf('Duplicate YAML translation key %s in %s', $path, $file));
            }
            $keys[$key] = true;
            if ($value instanceof stdClass) {
                self::flatten($value, $strings, $file, $translations, $path . '.', $depth + 1);
                continue;
            }
            if (!is_string($value) || !array_key_exists($value, $strings)) {
                throw new TextManagerException(sprintf('YAML translation %s must be a string or mapping of strings (custom tags are unsupported): %s', $path, $file));
            }
            if (isset($translations[$path])) {
                throw new TextManagerException(sprintf('Colliding YAML translation key %s in %s', $path, $file));
            }
            $translations[$path] = $strings[$value];
        }
    }
}
