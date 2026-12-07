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

    public function __construct(private string $defaultLanguage = self::DEFAULT_LANGUAGE)
    {
        self::assertLanguage($defaultLanguage);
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
        self::assertLanguage($language);
        $this->defaultLanguage = $language;
    }

    public function addText(string $language, string $key, string $text, ?string $domain = null): void
    {
        self::assertLanguage($language);
        self::assertKey($key);
        $domain = self::validateDomain($domain);
        $this->texts[$domain][$language][$key] = $text;
        unset($this->icu[$domain][$language][$key]);
    }

    public function getText(string $key, ?string $language = null, ?string $domain = null, array $parameters = []): string
    {
        self::assertKey($key);
        $language ??= $this->environmentLanguage();
        self::assertLanguage($language);
        $domain = self::validateDomain($domain);

        if (!isset($this->texts[$domain][$language][$key])) {
            $language = $this->defaultLanguage;
        }
        $text = $this->texts[$domain][$language][$key] ?? 'Text not found';

        if ($parameters === []) {
            return $text;
        }
        $replacements = [];
        foreach ($parameters as $name => $value) {
            if (!is_string($name) || !preg_match('/\A[A-Za-z][A-Za-z0-9_]*\z/D', $name) || !is_scalar($value)) {
                throw new TextManagerException('Translation parameters must have identifier keys and scalar values.');
            }
            $replacements['{' . $name . '}'] = (string) $value;
        }
        if (isset($this->icu[$domain][$language][$key])) {
            if (!class_exists(\MessageFormatter::class)) {
                throw new TextManagerException('Formatting ICU translation arguments requires ext-intl.');
            }
            try {
                $formatted = \MessageFormatter::formatMessage($language, $text, $parameters);
            } catch (\IntlException | \ValueError $error) {
                throw new TextManagerException(sprintf('Invalid ICU translation %s (%s, %s).', $key, $language, $domain), 0, $error);
            }
            if ($formatted === false) {
                throw new TextManagerException(sprintf('Invalid ICU translation %s (%s, %s).', $key, $language, $domain));
            }
            return $formatted;
        }
        return strtr($text, $replacements);
    }

    public function hasText(string $key, string $language, ?string $domain = null): bool
    {
        self::assertKey($key);
        self::assertLanguage($language);
        $domain = self::validateDomain($domain);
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
            throw new TextManagerException(sprintf('Expected lang.ext or domain.lang.ext: %s', $file));
        }
        $language ??= $info['language'];
        $domain ??= $info['domain'] ?? self::DEFAULT_DOMAIN;
        self::assertLanguage($language);
        $domain = self::validateDomain($domain);

        $data = $this->loader->read($file);
        foreach ($data as $key => $text) {
            self::assertKey($key);
            if (!is_string($text)) {
                throw new TextManagerException(sprintf('Value for %s must be a string.', $key));
            }
        }
        // Apply atomically after all translations have been checked.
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
        $directory = rtrim($projectDirectory, '/\\') . DIRECTORY_SEPARATOR . self::DEFAULT_DIRECTORY_NAME;
        $this->loadDirectory($directory, $domain, $fileType);
    }

    /** Discover catalog filenames in ascending order. Later entries replace earlier entries. */
    public function loadDirectory(string $directory, string $domain = '', string $fileType = 'all', bool $required = true): void
    {
        if (!$required && !file_exists($directory)) {
            return;
        }
        if (!is_dir($directory) || !is_readable($directory)) {
            throw new TextManagerException(sprintf('TextManager directory not found or unreadable: %s', $directory));
        }
        if ($domain !== '') {
            self::validateDomain($domain);
        }
        $allowed = ['json', 'xml', 'xlf', 'xliff', 'yaml', 'yml'];
        $fileType = strtolower($fileType);
        if ($fileType !== 'all' && !in_array($fileType, $allowed, true)) {
            throw new TextManagerException(sprintf('Unsupported catalog format: %s', $fileType));
        }

        $files = scandir($directory);
        if ($files === false) {
            throw new TextManagerException(sprintf('Unable to scan directory: %s', $directory));
        }
        $matched = 0;
        foreach ($files as $filename) {
            $info = self::parseFilename($filename);
            if ($info === null || ($domain !== '' && $info['domain'] !== $domain)) {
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
            $this->loadFile($path);
            ++$matched;
        }
        if ($required && $matched === 0) {
            throw new TextManagerException(sprintf('No matching catalogs found in %s', $directory));
        }
    }

    /** @return array<string, array<string, array<string, string>>> */
    public function all(): array
    {
        return $this->texts;
    }

    public function clearFileCache(): void
    {
        $this->loader->clearCache();
    }

    private function environmentLanguage(): string
    {
        foreach ([$_ENV['LC_ALL'] ?? null, getenv('LC_ALL') ?: null, $_ENV['LANG'] ?? null, getenv('LANG') ?: null] as $locale) {
            if (is_string($locale) && preg_match('/\A([a-z]{2})(?:[_\-.@]|\z)/i', $locale, $matches)) {
                return strtolower($matches[1]);
            }
        }
        return $this->defaultLanguage;
    }

    private static function assertLanguage(string $language): void
    {
        if (!preg_match('/\A[a-z]{2}\z/D', $language)) {
            throw new TextManagerException('Language must consist of exactly two lowercase ASCII letters.');
        }
    }

    private static function assertKey(string $key): void
    {
        if (!preg_match('/\A[A-Za-z][A-Za-z0-9_]*(?:\.[A-Za-z][A-Za-z0-9_]*)*\z/D', $key)) {
            throw new TextManagerException(sprintf('Invalid translation key: %s', $key));
        }
    }

    private static function validateDomain(?string $domain): string
    {
        $domain ??= self::DEFAULT_DOMAIN;
        if (!preg_match('/\A[A-Za-z][A-Za-z0-9_.-]{0,127}\z/D', $domain)) {
            throw new TextManagerException(sprintf('Invalid translation domain: %s', $domain));
        }
        return $domain;
    }

    /** @return array{domain: string, language: string, extension: string}|null */
    private static function parseFilename(string $filename): ?array
    {
        if (!preg_match('/\A(?:(?<domain>[A-Za-z][A-Za-z0-9_.-]*)\.)?(?<language>[a-z]{2})\.(?<ext>json|xml|xlf|xliff|ya?ml)\z/D', $filename, $m)) {
            return null;
        }
        return ['domain' => $m['domain'] !== '' ? $m['domain'] : self::DEFAULT_DOMAIN, 'language' => $m['language'], 'extension' => $m['ext']];
    }
}
