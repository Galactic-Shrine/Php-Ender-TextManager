<?php

declare(strict_types=1);

namespace GalacticShrine\Ender\TextManager;

use GalacticShrine\Ender\TextManager\Exception\TextManagerException;
use GalacticShrine\Ender\TextManager\Loader\TranslationFileLoader;

/**
 * A dependency-free text catalog. Text keys and locale names follow the
 * constraints from the original Ender TextManager README.
 */
class TextManager implements \GalacticShrine\Translation\Contracts\TranslatorInterface
{
    public const DEFAULT_DIRECTORY_NAME = 'TextManager';
    public const DEFAULT_DOMAIN = 'messages';
    protected const DEFAULT_LANGUAGE = 'en';

    /** @var array<string, array<string, array<string, string>>> domain -> locale -> key -> text */
    private array $texts = [];
    /** @var array<string, array<string, array<string, true>>> YAML entries with typed ICU arguments */
    private array $icu = [];
    private readonly TranslationFileLoader $loader;
    /** @var ?\Closure(?string): self */
    private ?\Closure $deferredCatalogues = null;
    /** @var array<string, true> */
    private array $loadedLocales = [];

    public function __construct(private string $defaultLanguage = self::DEFAULT_LANGUAGE)
    {
        $this->defaultLanguage = self::requireLanguage($defaultLanguage);
        $this->loader = new TranslationFileLoader();
    }

    /** Implements the neutral translation contract for Ender and Odyssey. */
    public function Translate(string $Key, array $Parameters = [], ?string $Locale = null, string $Domain = 'messages'): string
    {
        if ($Locale !== null && $this->hasText($Key, $Locale, $Domain)) {
            return $this->getText($Key, $Locale, $Domain, $Parameters);
        }
        if ($this->hasText($Key, $this->defaultLanguage, $Domain)) {
            return $this->getText($Key, $this->defaultLanguage, $Domain, $Parameters);
        }
        return $Key;
    }

    public function setDefaultLanguage(string $language): void
    {
        $this->defaultLanguage = self::requireLanguage($language);
    }

    /**
     * Overlays package defaults on demand. A null locale asks the loader for the complete collection.
     * @param \Closure(?string):self $load
     */
    public function deferCatalogues(\Closure $load): void
    {
        $this->loadDeferred(null);
        $this->deferredCatalogues = $load;
        $this->loadedLocales = [];
    }

    private function loadDeferred(?string $language): void
    {
        if ($this->deferredCatalogues === null || ($language !== null && isset($this->loadedLocales[$language]))) {
            return;
        }

        $catalogues = ($this->deferredCatalogues)($language);
        $this->overlay($catalogues, $this->loadedLocales);
        if ($language === null) {
            $this->deferredCatalogues = null;
            $this->loadedLocales = [];
        } else {
            $this->loadedLocales[$language] = true;
        }
    }

    public function addText(string $language, string $key, string $text, ?string $domain = null): void
    {
        $language = self::requireLanguage($language);
        self::assertKey($key);
        $domain = self::validateDomain($domain);
        $this->loadDeferred($language);
        $this->texts[$domain][$language][$key] = $text;
        unset($this->icu[$domain][$language][$key]);
    }

    public function getText(string $key, ?string $language = null, ?string $domain = null, array $parameters = []): string
    {
        self::assertKey($key);
        $language ??= $this->environmentLanguage();
        $language = self::requireLanguage($language);
        $domain = self::validateDomain($domain);

        $this->loadDeferred($language);
        if (!isset($this->texts[$domain][$language][$key])) {
            $language = $this->defaultLanguage;
            $this->loadDeferred($language);
        }
        $text = $this->texts[$domain][$language][$key] ?? 'Text not found';

        if ($parameters === []) {
            return $text;
        }
        $replacements = [];
        foreach ($parameters as $name => $value) {
            if (!is_string($name) || !preg_match('/\A[A-Za-z][A-Za-z0-9_]*\z/D', $name) || !is_scalar($value)) {
                throw TextManagerException::ForPublicMessage('ender.translation.parameters_invalid', 'A translation parameter is invalid.', 'Translation parameters must have identifier keys and scalar values.');
            }
            $replacements['{' . $name . '}'] = (string) $value;
        }
        if (isset($this->icu[$domain][$language][$key])) {
            if (!class_exists(\MessageFormatter::class)) {
                throw TextManagerException::ForPublicMessage('ender.translation.icu_extension_missing', 'Formatting ICU translations requires the PHP Intl extension.', 'Formatting ICU translation arguments requires ext-intl.');
            }
            try {
                $formatted = \MessageFormatter::formatMessage($language, $text, $parameters);
            } catch (\IntlException | \ValueError $error) {
                throw TextManagerException::ForPublicMessage('ender.translation.icu_invalid', 'The ICU translation is invalid.', sprintf('Invalid ICU translation %s (%s, %s).', $key, $language, $domain), 0, $error);
            }
            if ($formatted === false) {
                throw TextManagerException::ForPublicMessage('ender.translation.icu_invalid', 'The ICU translation is invalid.', sprintf('Invalid ICU translation %s (%s, %s).', $key, $language, $domain));
            }
            return $formatted;
        }
        return strtr($text, $replacements);
    }

    public function hasText(string $key, string $language, ?string $domain = null): bool
    {
        self::assertKey($key);
        $language = self::requireLanguage($language);
        $domain = self::validateDomain($domain);
        $this->loadDeferred($language);
        return array_key_exists($key, $this->texts[$domain][$language] ?? []);
    }

    /**
     * Load one catalog named lang.ext or domain.lang.ext. Explicit overrides
     * are useful when a package stores files under a non-default directory.
     */
    public function loadFile(string $file, ?string $language = null, ?string $domain = null): void
    {
        $info = self::parseFilename(basename($file));
        if ($info === null && $language === null) {
            throw TextManagerException::ForPublicMessage('ender.translation.filename_invalid', 'The translation catalogue name is invalid.', sprintf('Expected lang.ext or domain.lang.ext: %s', $file));
        }
        $language ??= $info['language'];
        $domain ??= $info['domain'] ?? self::DEFAULT_DOMAIN;
        $language = self::requireLanguage($language);
        $domain = self::validateDomain($domain);

        $data = $this->loader->read($file);
        foreach ($data as $key => $text) {
            self::assertKey($key);
            if (!is_string($text)) {
                throw TextManagerException::ForPublicMessage('ender.translation.value_invalid', 'A translation value must be text.', sprintf('Value for %s must be a string.', $key));
            }
        }
        // Apply atomically after all translations have been checked.
        $this->loadDeferred($language);
        $this->texts[$domain][$language] = array_replace($this->texts[$domain][$language] ?? [], $data);
        $isYaml = in_array(strtolower(pathinfo($file, PATHINFO_EXTENSION)), ['yaml', 'yml'], true);
        foreach ($data as $key => $text) {
            unset($this->icu[$domain][$language][$key]);
            if ($isYaml && preg_match('/\{\s*[A-Za-z][A-Za-z0-9_]*\s*,/', $text)) {
                $this->icu[$domain][$language][$key] = true;
            }
        }
    }

    /**
     * Load catalog files from $projectDirectory/TextManager.
     * Empty $domain loads all domains; $fileType='all' loads all supported extensions.
     */
    public function loadFiles(string $projectDirectory, string $domain = '', string $fileType = 'json'): void
    {
        $root = rtrim($projectDirectory, '/\\') . DIRECTORY_SEPARATOR;
        $directory = $root . self::DEFAULT_DIRECTORY_NAME;
        if (file_exists($directory) || !is_dir($root . 'Translate')) {
            $this->loadDirectory($directory, $domain, $fileType);
            return;
        }
        $this->loadDirectory($root . 'Translate', $domain, $fileType, domainAliases: [
            'message' => self::DEFAULT_DOMAIN,
            'Message' => self::DEFAULT_DOMAIN,
            'Console' => 'console',
            'Exception' => 'exception',
            'LocaleName' => 'locale-name',
            'News' => 'news',
        ]);
    }

    /** Discover catalog filenames in ascending order. Later entries replace earlier entries. */
    public function loadDirectory(string $directory, string $domain = '', string $fileType = 'all', bool $required = true, ?string $targetDomain = null, array $domainAliases = []): void
    {
        if (!$required && !file_exists($directory)) {
            return;
        }
        if (!is_dir($directory) || !is_readable($directory)) {
            throw TextManagerException::ForPublicMessage('ender.translation.directory_unreadable', 'The translation directory is missing or unreadable.', sprintf('TextManager directory not found or unreadable: %s', $directory));
        }
        if ($domain !== '') {
            self::validateDomain($domain);
        }
        $allowed = ['json', 'xml', 'xlf', 'xliff', 'yaml', 'yml'];
        $fileType = strtolower($fileType);
        if ($fileType !== 'all' && !in_array($fileType, $allowed, true)) {
            throw TextManagerException::ForPublicMessage('ender.translation.catalogue_format_unsupported', 'This catalogue format is unsupported.', sprintf('Unsupported catalog format: %s', $fileType));
        }

        $files = scandir($directory);
        if ($files === false) {
            throw TextManagerException::ForPublicMessage('ender.translation.directory_scan_failed', 'The translation directory could not be scanned.', sprintf('Unable to scan directory: %s', $directory));
        }
        $matched = 0;
        foreach ($files as $filename) {
            $info = self::parseFilename($filename);
            if ($info === null) {
                continue;
            }
            $catalogDomain = $domainAliases[$info['domain']] ?? $info['domain'];
            if ($domain !== '' && $catalogDomain !== $domain) {
                continue;
            }
            $matchingType = in_array($fileType, ['yaml', 'yml'], true)
                ? in_array($info['extension'], ['yaml', 'yml'], true)
                : $info['extension'] === $fileType;
            if ($fileType !== 'all' && !$matchingType) {
                continue;
            }
            $path = $directory . DIRECTORY_SEPARATOR . $filename;
            if (!is_file($path)) {
                continue;
            }
            $this->loadFile($path, domain: $targetDomain ?? $catalogDomain);
            ++$matched;
        }
        if ($required && $matched === 0) {
            throw TextManagerException::ForPublicMessage('ender.translation.catalogue_missing', 'No matching translation catalogue was found.', sprintf('No matching catalogs found in %s', $directory));
        }
    }

    /** @return array<string, array<string, array<string, string>>> */
    public function all(): array
    {
        $this->loadDeferred(null);
        return $this->texts;
    }

    /** Overlays another catalogue in place, retaining its typed ICU entries. */
    public function merge(self $source): void
    {
        $this->loadDeferred(null);
        $source->loadDeferred(null);
        $this->overlay($source);
    }

    /** @param array<string,true> $alreadyLoaded */
    private function overlay(self $source, array $alreadyLoaded = []): void
    {
        foreach ($source->texts as $domain => $locales) {
            foreach ($locales as $language => $entries) {
                if (isset($alreadyLoaded[$language])) {
                    continue;
                }
                foreach ($entries as $key => $text) {
                    $this->texts[$domain][$language][$key] = $text;
                    if (isset($source->icu[$domain][$language][$key])) {
                        $this->icu[$domain][$language][$key] = true;
                    } else {
                        unset($this->icu[$domain][$language][$key]);
                    }
                }
            }
        }
    }

    public function clearFileCache(): void
    {
        $this->loader->clearCache();
    }

    private function environmentLanguage(): string
    {
        foreach ([$_ENV['LC_ALL'] ?? null, getenv('LC_ALL') ?: null, $_ENV['LANG'] ?? null, getenv('LANG') ?: null] as $locale) {
            if (is_string($locale) && preg_match('/\A(zh[-_](?:hans|hant))(?=[_.@-]|\z)/i', $locale, $matches)) {
                return self::requireLanguage($matches[1]);
            }
            if (is_string($locale) && preg_match('/\A([a-z]{2})(?:[_\-.@]|\z)/i', $locale, $matches)) {
                return strtolower($matches[1]);
            }
        }
        return $this->defaultLanguage;
    }

    /** Canonicalizes a catalogue language, including the legacy underscore separator. */
    public static function normalizeLanguage(string $language): ?string
    {
        $language = str_replace('_', '-', $language);
        if (!preg_match('/\A([a-z]{2,8})(?:-([a-z]{4}))?(?:-([a-z]{2}|[0-9]{3}))?((?:-(?:[a-z0-9]{5,8}|[0-9][a-z0-9]{3}))*)\z/iD', $language, $parts)) {
            return null;
        }
        return strtolower($parts[1])
            . ($parts[2] === '' ? '' : '-' . ucfirst(strtolower($parts[2])))
            . ($parts[3] === '' ? '' : '-' . strtoupper($parts[3]))
            . strtolower($parts[4]);
    }

    private static function requireLanguage(string $language): string
    {
        return self::normalizeLanguage($language)
            ?? throw TextManagerException::ForPublicMessage('ender.translation.locale_invalid', 'The language code is invalid.', 'Expected a catalogue language tag with optional script, region and variants.');
    }

    private static function assertKey(string $key): void
    {
        if (!preg_match('/\A[A-Za-z][A-Za-z0-9_]*(?:\.[A-Za-z][A-Za-z0-9_]*)*\z/D', $key)) {
            throw TextManagerException::ForPublicMessage('ender.translation.key_invalid', 'A translation key is invalid.', sprintf('Invalid translation key: %s', $key));
        }
    }

    private static function validateDomain(?string $domain): string
    {
        $domain ??= self::DEFAULT_DOMAIN;
        if (!preg_match('/\A[A-Za-z][A-Za-z0-9_.-]{0,127}\z/D', $domain)) {
            throw TextManagerException::ForPublicMessage('ender.translation.domain_invalid', 'The translation domain is invalid.', sprintf('Invalid translation domain: %s', $domain));
        }
        return $domain;
    }

    /** @return array{domain: string, language: string, extension: string}|null */
    private static function parseFilename(string $filename): ?array
    {
        if (!preg_match('/\A(?:(?<domain>[A-Za-z][A-Za-z0-9_.-]*)\.)?(?<language>[A-Za-z0-9_-]+)\.(?<ext>json|xml|xlf|xliff|ya?ml)\z/D', $filename, $m)) {
            return null;
        }
        $language = self::normalizeLanguage($m['language']);
        return $language === null ? null : [
            'domain' => $m['domain'] !== '' ? $m['domain'] : self::DEFAULT_DOMAIN,
            'language' => $language,
            'extension' => $m['ext'],
        ];
    }
}
