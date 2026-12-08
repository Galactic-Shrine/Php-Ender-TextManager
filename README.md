# Ender TextManager

Composer name: `ender/text-manager`. Namespace:
`GalacticShrine\Ender\TextManager\`. Requires PHP 8.4+ and no Symfony/Twig.

```php
$texts = new \GalacticShrine\Ender\TextManager\TextManager('en');
$texts->addText('en', 'User.Greeting', 'Hello {name}!');
echo $texts->getText('User.Greeting', 'en', null, ['name' => 'James']);
```

Files live in `PROJECT/TextManager/` with either `en.json` or
`checkout.en.json` naming. The `checkout` prefix is a *domain*. Different
domains do not collide. `loadFiles($projectDirectory, $domain = '',
$fileType = 'json')` accepts one extension or `all` for JSON/XML/XLF/XLIFF.
`loadFile($filePath, $languageOverride = null, $domainOverride = null)` loads a
single file. Domain-specific missing translations fall back to **English within
that domain**, then to the existing `Text not found` sentinel.

Language codes must be exactly two ASCII lowercase letters. Keys must begin
with uppercase A-Z and contain only letters and internal dots, for example
`User.Greeting`. The old extended `zh_hans`/`zh_hant` codes are not accepted by
this compatibility-first, two-letter implementation. Regional language tags
are a proposed future versioned feature.

JSON files contain a flat map, for example `{"User.Greeting":"Hi!"}`.
XML files use `<translations><text key="User.Greeting">Hi!</text></translations>`.
XLIFF 1.2 (`.xlf` or `.xliff`) and 2.0 are supported with `ext-dom` installed.
XML parsing forbids DTD declarations and external network access.

Legacy `Ender\TextManager\TextManager` and its exception remain available as
deprecated aliases for migrating old source code.
