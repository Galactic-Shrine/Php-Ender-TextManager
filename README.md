# Ender TextManager

Composer name: `ender/text-manager`. Namespace:
`GalacticShrine\Ender\TextManager\`. Requires PHP 8.4+ and no Symfony/Twig.

```php
$texts = new \GalacticShrine\Ender\TextManager\TextManager('en');
$texts->addText('en', 'User.Greeting', 'Hello {name}!');
echo $texts->getText('User.Greeting', 'en', null, ['name' => 'James']);
```

Packages ship files in `PROJECT/Translate/` with names such as
`Checkout.en.json`. Ender package catalogues use PascalCase for this *domain* prefix. Different
domains do not collide. `loadFiles($projectDirectory, $domain = '',
$fileType = 'json')` accepts one extension or `all` for JSON, XML, XLIFF and YAML.
`loadFiles()` still prefers the legacy `PROJECT/TextManager/` directory when
present. Its `Translate/` import keeps the established runtime domains for
`Message`, `Exception`, `Console`, `News` and `LocaleName`.
`loadDirectory($directory)` discovers all supported formats in an explicit
directory, keeps the exact domain spelling, and supports optional
`domainAliases` for compatibility.
`loadFile($filePath, $languageOverride = null, $domainOverride = null)` loads a
single file. A missing translation falls back to the configured default language
in the same domain. `getText()` returns `Text not found` when both fail.
`Translate()` returns the requested key in that case.

Language tags such as `en`, `ar-DZ`, `zh-Hans` and `zh-Hant` can include a
script, region and variants. Legacy underscore separators are normalized.
Each key segment starts with
an ASCII letter and can then contain ASCII letters, digits and underscores.
Dots separate segments, for example `User.Greeting`.

JSON files contain a flat map, for example `{"User.Greeting":"Hi!"}`.
XML files use `<translations><text key="User.Greeting">Hi!</text></translations>`.
XLIFF 1.2 (`.xlf` or `.xliff`) and 2.0 are supported with `ext-dom` installed.
XML parsing forbids DTD declarations and external network access.

Legacy `Ender\TextManager\TextManager` and its exception remain available as
deprecated aliases for migrating old source code.
# YAML translation catalogs

Use the optional PECL `ext-yaml` extension with PHP 8.4 or 8.5. JSON, XML and
XLIFF catalogs keep their existing behavior and do not require `ext-yaml`.
`loadFile()` accepts `.yaml` and `.yml`. Either extension in `loadFiles()`
selects both YAML spellings. The existing `all` selector includes them.

YAML accepts one UTF-8 mapping with string leaves. Nested mappings produce
dotted keys, so `home: {title: "Welcome"}` is read as `home.title`. Existing
dotted keys also work. Quote values that YAML could interpret as numbers or
booleans. Translation strings, including ICU patterns, are kept as data.

Install `ext-yaml` for your PHP runtime from the PECL distribution (or via your
OS package manager), then check `php --ri yaml`. Use `ext-intl` for typed ICU
arguments such as `{count, plural, one {# item} other {# items}}`. Read the raw
pattern by omitting parameters. Simple `{name}` interpolation is available
without `ext-intl`.

Set `yaml.decode_php=0`, `yaml.decode_timestamp=0` and `yaml.decode_binary=0`.
Catalogs accept a single UTF-8 mapping with string leaves, up to 1 MiB,
10,000 entries and 32 mapping levels. Custom tags, tag directives, sequences,
non-string leaves and alias references are rejected. The ext-yaml callback
API has no alias events and would ordinarily overwrite repeated PHP map keys.
The loader prevents alias resolution and preserves distinct keys until it
can validate their decoded forms. LibYAML resolves plain scalar types
using YAML 1.1 rules.

[Galactic-Shrine YAML authoring conventions](../Php-Ender-Documentation/I18N.md)
