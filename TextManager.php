<?php
/** 
 * This file is part of the Ender package.
 *
 * (c) Galactic-Shrine <http://www.galactic-shrine.com>
 * and Galactic-Shrine Community <http://www.galactic-shrine.com/Projet/Ender/Contributor>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Ender\TextManager;

use Ender\TextManager\Exception\TextManagerException;

/**
 * A class for managing text exceptions in multiple languages.
 *
 * @author James Ramon <Kizuna@galactic-shrine.com>
 */
class TextManager {

	/**
	 * An associative array of texts, where the outer key is the language code and the inner key is the text key.
	 *
	 * @var array<string, array<string, string>>
	 */
	private $texts = [];

	/**
	 * A cache for the loaded texts.
	 *
	 * @var array<string, array<string, string>>
	 */
	private $cache = [];

	/**
	 * The default language code.
	 *
	 * @var string
	 */
	protected const DEFAULT_LANGUAGE = "en";

	/**
	 * The name of the directory where text files are stored.
	 *
	 * @var string
	 */
	public const DEFAULT_DIRECTORY_NAME = "TextManager";

	/**
	 * A regular expression pattern for validating text keys.
	 *
	 * @var string
	 */
	private const VALID_KEY_PATTERN = '/^[A-Z][A-Za-z-]+([._][A-Z][A-Za-z-]+){0,5}$/';

	/**
	 * An array of valid language codes.
	 *
	 * @var array<int, string>
	 */
	protected const VALID_LANGUAGES = [
		'aa',/* Afar */ 'ab',/* Abkhazian */ 'ae',/* Avestan */ 'af',/* Afrikaans */ 'ak',/* Akan */ 'am',/* Amharic */ 'an',/* Aragonese */ 'ar',/* Arabic */ 
		'as',/* Assamese */ 'av',/* Avaric */ 'ay',/* Aymara */ 'az',/* Azerbaijani */ 'ba',/* Bashkir */ 'be',/* Belarusian */ 'bg',/* Bulgarian */ 'bm',/* Bambara */
		'bn',/* Bengali */ 'bo',/* Tibetan */ 'br',/* Breton */ 'bs',/* Bosnian */ 'ca',/* Catalan; Valencian */ 'ce',/* Chechen */ 'co',/* Corsican */ 'cr',/* Cree */ 
		'cs',/* Czech */ 'cu',/* Church Slavic; Old Slavonic; Church Slavonic; Old Bulgarian; Old Church Slavonic */ 'cy',/* Welsh */ 'da',/* Danish */ 'de',/* German */ 
		'dv',/* Divehi; Dhivehi; Maldivian */ 'dz',/* Dzongkha */ 'ee',/* Ewe */ 'el',/* Greek, Modern (1453-) */ 'en',/* English */  'eo',/* Esperanto */ 
		'es',/* Spanish; Castilian */ 'et',/* Estonian */ 'eu',/* Basque */ 'fa',/* Persian */ 'fi',/* Finnish */ 'fj',/* Fijian */ 'fo',/* Faroese */ 'fr',/* French */ 
		'fy',/* Western Frisian */ 'ga',/* Irish */ 'gd',/* Gaelic; Scottish Gaelic */ 'gl',/* Galician */ 'gn',/* Guarani */ 'gu',/* Gujarati */ 'gv',/* Manx */ 
		'ha',/* Hausa */ 'he',/* Hebrew */ 'hi',/* Hindi */ 'hr',/* Croatian */ 'ht',/* Haitian; Haitian Creole */ 'hu',/* Hungarian */ 'hy',/* Armenian */ 
		'hz',/* Herero */ 'ia',/* Interlingua (International Auxiliary Language Association) */ 'id',/* Indonesian */ 'ie',/* Interlingue; Occidental */ 'ig',/* Igbo */ 
		'ii',/* Sichuan Yi; Nuosu */ 'io',/* Ido */ 'is',/* Icelandic */ 'it',/* Italian */ 'iu',/* Inuktitut */ 'ja',/* Japanese */ 'jv',/* Javanese */ 
		'ka',/* Georgian */ 'kg',/* Kongo */ 'ki',/* Kikuyu; Gikuyu */ 'kj',/* Kuanyama; Kwanyama */ 'kk',/* Kazakh */ 'kl',/* Kalaallisut; Greenlandic */ 
		'km',/* Central Khmer */ 'kn',/* Kannada */ 'ko',/* Korean */ 'kr',/* Kanuri */ 'ks',/* Kashmiri */ 'ku',/* Kurdish */ 'kv',/* Komi */ 'kw',/* Cornish */ 
		'ky',/* Kirghiz; Kyrgyz */ 'la',/* Latin */ 'lb',/* Luxembourgish; Letzeburgesch */ 'lg',/* Ganda */ 'li',/* Limburgan; Limburger; Limburgish */ 
		'ln',/* Lingala */ 'lo',/* Lao */ 'lt',/* Lithuanian */ 'lu',/* Luba-Katanga */ 'lv',/* Latvian */ 'mg',/* Malagasy */ 'mh',/* Marshallese */ 'mi',/* Maori */ 
		'mk',/* Macedonian */ 'ml',/* Malayalam */ 'mn',/* Mongolian */ 'mr',/* Marathi */ 'ms',/* Malay (macrolanguage) */ 'mt',/* Maltese */ 'my',/* Burmese */ 
		'na',/* Nauru */ 'nb',/* Bokmål, Norwegian; Norwegian Bokmål */ 'nd',/* North Ndebele */ 'ne',/* Nepali (macrolanguage) */ 'ng',/* Ndonga */ 
		'nl',/* Dutch; Flemish */ 'nn',/* Norwegian Nynorsk; Nynorsk, Norwegian */ 'no',/* Norwegian */ 'nr',/* South Ndebele */ 'nv',/* Navajo; Navaho */ 
		'ny',/* Chichewa; Chewa; Nyanja */ 'oc',/* Occitan (post 1500); Provençal */ 'oj',/* Ojibwa */ 'om',/* Oromo */ 'or',/* Oriya (macrolanguage) */ 
		'os',/* Ossetian; Ossetic */ 'pa',/* Panjabi; Punjabi */ 'pi',/* Pali */ 'pl',/* Polish */ 'ps',/* Pushto; Pashto */ 'pt',/* Portuguese */ 'qu',/* Quechua */ 
		'rm',/* Romansh */ 'rn',/* Rundi */ 'ro',/* Romanian; Moldavian; Moldovan */ 'ru',/* Russian */ 'rw',/* Kinyarwanda */ 'sa',/* Sanskrit */ 'sc',/* Sardinian */ 
		'sd',/* Sindhi */ 'se',/* Northern Sami */ 'sg',/* Sango */ 'si',/* Sinhala; Sinhalese */ 'sk',/* Slovak */ 'sl',/* Slovenian */ 'sm',/* Samoan */ 
		'sn',/* Shona */ 'so',/* Somali */ 'sq',/* Albanian */ 'sr',/* Serbian */ 'ss',/* Swati */ 'st',/* Southern Sotho */ 'su',/* Sundanese */ 'sv',/* Swedish */ 
		'sw',/* Swahili (macrolanguage) */ 'ta',/* Tamil */ 'te',/* Telugu */ 'tg',/* Tajik */ 'th',/* Thai */ 'ti',/* Tigrinya */ 'tk',/* Turkmen */ 'tl',/* Tagalog */ 
		'tn',/* Tswana */ 'to',/* Tonga (Tonga Islands) */ 'tr',/* Turkish */ 'ts',/* Tsonga */ 'tt',/* Tatar */ 'tw',/* Twi */ 'ty',/* Tahitian */ 
		'ug',/* Uighur; Uyghur */ 'uk',/* Ukrainian */ 'ur',/* Urdu */ 'uz',/* Uzbek */ 've',/* Venda */ 'vi',/* Vietnamese */ 'vo',/* Volapük */ 'wa',/* Walloon */ 
		'wo',/* Wolof */ 'xh',/* Xhosa */ 'yi',/* Yiddish */ 'yo',/* Yoruba */ 'za',/* Zhuang; Chuang */ 'zh',/* Chinese */ 'zh_hans',/* Chinese (Simplified) */ 
		'zh_hant',/* Chinese (Traditional) */ 'zu' /* Zulu */
	];

	/**
	 * Check if the given language code and key are valid.
	 *
	 * @param string $language The language code to check.
	 * @param string $key The key to check.
	 * @throws TextManagerException If the language code or key is invalid.
	 */
	private function checker(string $language, string $key): void {
		
		// Check if the given language code is valid
		if (!in_array(needle: $language, haystack: self::VALID_LANGUAGES)) {

			throw new TextManagerException(message: "Invalid language code");
		}

		// Check if the given key matches the required pattern
		if (!preg_match(pattern: self::VALID_KEY_PATTERN, subject: $key)) {

			throw new TextManagerException(message: "Key must start with an uppercase letter, followed by any number of lowercase letters, dots and numbers");
		}
	}

	/**
	 * Load a file and return its contents as an associative array.
	 *
	 * @param string $file The path to the file.
	 * @return array<string, string> The loaded texts.
	 * @throws TextManagerException If the file cannot be read or if it contains invalid data.
	 */
	private function loadFileContents(string $file): array {

		if (isset($this->cache[$file])) {

			return $this->cache[$file];
		}

		$extension = pathinfo(path: $file, flags: PATHINFO_EXTENSION);

		switch ($extension) {

			case 'json':

				$data = json_decode(json: file_get_contents(filename: $file), associative: true);

				if (!is_array(value: $data)) {

					throw new TextManagerException(message: sprintf("Invalid JSON data in file: %s", $file));
				}
				break;
			case 'xml':

				$data = simplexml_load_string(data: file_get_contents(filename: $file));

				if ($data === false) {

					throw new TextManagerException(message: sprintf("Invalid XML data in file: %s", $file));
				}

				$data = json_decode(json: json_encode(value: $data), associative: true); // Convert SimpleXMLElement to array
				break;
			case 'xliff':

				$xml = simplexml_load_string(data: file_get_contents(filename: $file));

				if ($xml === false) {

					throw new TextManagerException(message: sprintf("Invalid XML data in file: %s", $file));
				}

				$data = [];
				foreach ($xml->file->body->transUnit as $transUnit) {

					$key  = (string) $transUnit->source;
					$text = (string) $transUnit->target;

					if (!is_string(value: $key) || !preg_match(pattern: self::VALID_KEY_PATTERN, subject: $key)) {

						throw new TextManagerException(message: sprintf("Key '%s' is invalid", $key));
					}

					$data[$key] = (string) $text;
				}
				break;
			default:

				throw new TextManagerException(message: sprintf("Unsupported file extension: %s", $extension));
		}

		$this->cache[$file] = $data;
		return $data;
	}

	/**
	 * Add a text to the manager.
	 *
	 * @param string $language The language code for the text (must be two lowercase letters).
	 * @param string $key The key for the text (must start with an uppercase letter, followed by any number of lowercase letters, dots and numbers).
	 * @param string $text The text itself.
	 * @throws TextManagerException If the language or key is invalid.
	 */
	public function addText(string $language, string $key, string $text): void {

		$this->checker(language: $language, key: $key);

		$this->texts[$language][$key] = $text;
	}

	/**
	 * Get a text by its key and the current language.
	 *
	 * @param string $key The key for the text (must start with an uppercase letter, followed by any number of lowercase letters, dots and numbers).
	 * @param string $language The language code for the text (must be two lowercase letters).
	 * @return string The text, or "Text not found" if no matching text is found.
	 * @throws TextManagerException If the key or language is invalid.
	 */
	public function getText(string $key, string $language = null): string {

		if (is_null(value: $language)) {

			$language = isset($_ENV['LC_ALL']) ? $_ENV['LC_ALL'] : (isset($_ENV['LANG']) ? $_ENV['LANG'] : self::DEFAULT_LANGUAGE);
    	$language = strtolower(string: substr(string: $language, offset: 0, length: 2)); // Extract the language code from the string
		}

		$this->checker(language: $language, key: $key);
		
		return $this->texts[$language][$key] ?? "Text not found";
	}

	/**
	 * Load texts from a file in the project's TextManager directory.
	 *
	 * @param string $projectDirectory The path to the project directory.
	 * @param string $domain An optional domain or filename (without extension) to load. If not specified, all files in the TextManager directory will be loaded.
	 * @param string $fileType The file type to load ('json' or 'xml'). Defaults to 'json'.
	 * @throws TextManagerException If the file cannot be read or if it contains invalid data.
	 */
	public function loadFiles(string $projectDirectory, string $domain = '', string $fileType = 'json'): void {

		(string) $fullDirectoryPath = $projectDirectory . DIRECTORY_SEPARATOR . self::DEFAULT_DIRECTORY_NAME;

		if (!is_dir(filename: $fullDirectoryPath)) {

			throw new TextManagerException(message: sprintf("%s directory not found: %s", self::DEFAULT_DIRECTORY_NAME, $fullDirectoryPath));
		}

		$fullPathFiles = glob(pattern: $fullDirectoryPath . DIRECTORY_SEPARATOR . ($domain ? "$domain." : '') . '*.' . $fileType, flags: GLOB_BRACE);

		if (empty($fullPathFiles)) {

			throw new TextManagerException(message: sprintf("No matching files found in %s directory", self::DEFAULT_DIRECTORY_NAME));
		}

		foreach ($fullPathFiles as $file) {

			$pathInfo = pathinfo(path: $file);
			$language = $pathInfo['extension'];

			if (!in_array(needle: $language, haystack: self::VALID_LANGUAGES)) {

				continue; // Skip files with invalid language codes
			}

			$data = $this->loadFileContents(file: $file);

			foreach ($data as $key => $text) {

				if (!is_string(value: $key) || !preg_match(pattern: self::VALID_KEY_PATTERN, subject: $key)) {

					throw new TextManagerException(message: "Key must start with an uppercase letter, followed by any number of lowercase letters, dots and numbers");
				}

				if (!is_string(value: $text)) {

					throw new TextManagerException(message: sprintf("Text for key '%s' in language '%s' must be a string.", $key, $language));
				}

				$this->addText(language: $language, key: $key, text: $text);
			}
		}
	}
}
