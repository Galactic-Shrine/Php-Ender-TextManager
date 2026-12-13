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
            throw TextManagerException::ForPublicMessage('ender.translation.yaml_extension_missing', 'YAML translation catalogues require the PHP YAML extension.', 'YAML translation catalogs require ext-yaml.');
        }
        foreach (['yaml.decode_php', 'yaml.decode_timestamp', 'yaml.decode_binary'] as $setting) {
            if ((bool) ini_get($setting)) {
                throw TextManagerException::ForPublicMessage('ender.translation.yaml_setting_unsafe', 'A PHP YAML decoder setting is unsafe.', sprintf('%s must be disabled when loading YAML translations: %s', $setting, $file));
            }
        }
        if (strlen($content) > self::MAX_BYTES || !preg_match('//u', $content) || str_contains($content, "\0")) {
            throw TextManagerException::ForPublicMessage('ender.translation.yaml_document_invalid', 'The YAML document has an unsupported encoding or size.', sprintf('Expected a UTF-8 YAML catalog of at most 1 MiB: %s', $file));
        }
        if (preg_match('/(?:\A|[\r\n\x{0085}\x{2028}\x{2029}])\x{FEFF}?%TAG(?:[ \t]|\z)/u', $content)) {
            throw TextManagerException::ForPublicMessage('ender.translation.yaml_custom_tags', 'Custom YAML tag directives are forbidden.', sprintf('Custom YAML tag directives are unsupported: %s', $file));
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
                    throw TextManagerException::ForPublicMessage('ender.translation.yaml_not_string', 'A YAML value must be text.', sprintf('Expected a YAML string scalar: %s', $file));
                }
                if (count($strings) === self::MAX_ENTRIES * 2) {
                    throw TextManagerException::ForPublicMessage('ender.translation.yaml_string_limit', 'The YAML catalogue contains too many strings.', sprintf('Too many strings in YAML catalog: %s', $file));
                }
                // Every key needs a distinct PHP string until we can check the decoded keys.
                $token = $marker . ':' . count($strings);
                $strings[$token] = str_replace('*' . $marker, '*', $scalar);
                return $token;
            },
            YAML_MAP_TAG => static function (mixed $map) use (&$entries, $file): stdClass {
                if (!is_array($map) || ($map !== [] && array_is_list($map))) {
                    throw TextManagerException::ForPublicMessage('ender.translation.yaml_mapping_expected', 'A YAML translation mapping is required.', sprintf('Expected a YAML translation mapping: %s', $file));
                }
                $entries += count($map);
                if ($entries > self::MAX_ENTRIES) {
                    throw TextManagerException::ForPublicMessage('ender.translation.yaml_entry_limit', 'The YAML catalogue contains too many entries.', sprintf('Too many entries in YAML catalog: %s', $file));
                }
                return (object) ['entries' => $map];
            },
            'tag:yaml.org,2002:merge' => static function () use ($file): never {
                throw TextManagerException::ForPublicMessage('ender.translation.yaml_merge_forbidden', 'YAML merges are forbidden in translation catalogues.', sprintf('YAML merge tags are unsupported in translation catalogs: %s', $file));
            },
        ];

        $count = 0;
        set_error_handler(static function (int $severity, string $message) use ($file, $marker): never {
            if (str_contains($message, 'alias') && str_contains($message, $marker)) {
                throw TextManagerException::ForPublicMessage('ender.translation.yaml_alias_forbidden', 'YAML aliases are forbidden in translation catalogues.', sprintf('YAML aliases are unsupported in translation catalogs: %s', $file));
            }
            throw TextManagerException::ForPublicMessage('ender.translation.yaml_parse_failed', 'The YAML translation catalogue is invalid.', sprintf('Invalid YAML translations in %s: %s', $file, str_replace($marker, '', $message)));
        }, E_WARNING | E_NOTICE);
        try {
            $documents = yaml_parse($source, -1, $count, $callbacks);
        } finally {
            restore_error_handler();
        }
        if ($count !== 1 || !is_array($documents) || !(($documents[0] ?? null) instanceof stdClass)) {
            throw TextManagerException::ForPublicMessage('ender.translation.yaml_single_mapping', 'The catalogue must contain a single YAML mapping.', sprintf('Expected exactly one YAML translation mapping (custom tags are unsupported): %s', $file));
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
            throw TextManagerException::ForPublicMessage('ender.translation.yaml_depth_limit', 'The YAML catalogue exceeds {limit} levels.', sprintf('YAML translation nesting exceeds %d levels: %s', self::MAX_DEPTH, $file), parameters: ['limit' => self::MAX_DEPTH]);
        }
        $keys = [];
        foreach ($node->entries as $encodedKey => $value) {
            $key = $strings[$encodedKey] ?? '';
            if ($key === '') {
                throw TextManagerException::ForPublicMessage('ender.translation.yaml_key_missing', 'A YAML key must be nonempty text.', sprintf('YAML translation keys must be nonempty strings: %s', $file));
            }
            if (!preg_match('/\A[A-Za-z][A-Za-z0-9_]*(?:\.[A-Za-z][A-Za-z0-9_]*)*\z/D', $key)) {
                throw TextManagerException::ForPublicMessage('ender.translation.yaml_key_invalid', 'A YAML translation key is invalid.', sprintf('Invalid YAML translation key %s in %s', $key, $file));
            }
            $path = $prefix . $key;
            if (isset($keys[$key])) {
                throw TextManagerException::ForPublicMessage('ender.translation.yaml_key_duplicate', 'The YAML catalogue contains a duplicate translation key.', sprintf('Duplicate YAML translation key %s in %s', $path, $file));
            }
            $keys[$key] = true;
            if ($value instanceof stdClass) {
                self::flatten($value, $strings, $file, $translations, $path . '.', $depth + 1);
                continue;
            }
            if (!is_string($value) || !array_key_exists($value, $strings)) {
                throw TextManagerException::ForPublicMessage('ender.translation.yaml_value_invalid', 'A YAML translation must be text or a mapping of strings.', sprintf('YAML translation %s must be a string or mapping of strings (custom tags are unsupported): %s', $path, $file));
            }
            if (isset($translations[$path])) {
                throw TextManagerException::ForPublicMessage('ender.translation.yaml_key_collision', 'YAML translation keys collide after flattening.', sprintf('Colliding YAML translation key %s in %s', $path, $file));
            }
            $translations[$path] = $strings[$value];
        }
    }
}
