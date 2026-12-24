<?php

namespace App\Support;

/*
 * Rule for names which are used as file/folder names (downloads, RADAR uploads):
 * dataset names, dataset definition names, datafile names, database titles.
 *
 * Forbidden: / : " * ? < > | \ & and control characters (Unicode Cc: U+0000-U+001F, U+007F-U+009F).
 * The same rule is used in the JavaScript of the bulk upload (database-upload.blade.php).
 */
class SafeName
{
	const FORBIDDEN_CHARS = '/:"*?<>|\\&';
	const CONTROL_REGEX = '/[\x{0000}-\x{001F}\x{007F}-\x{009F}]/u';
	// placeholders of the bulk upload patterns, kept by cleanPattern()
	const PATTERN_PLACEHOLDERS = '/(<ID>|<NUM>|<ANY>)/';

	/*
	 * Remove forbidden and control characters and trim spaces at the beginning and end.
	 */
	public static function clean($text): string
	{
		return trim(self::removeChars($text));
	}

	/*
	 * Like clean(), but keeps the placeholders <ID>, <NUM>, <ANY> of bulk upload patterns.
	 */
	public static function cleanPattern($pattern): string
	{
		$parts = preg_split(self::PATTERN_PLACEHOLDERS, (string) $pattern, -1, PREG_SPLIT_DELIM_CAPTURE);
		$result = '';
		foreach ($parts as $part)
			$result .= preg_match(self::PATTERN_PLACEHOLDERS, $part) ? $part : self::removeChars($part);
		return trim($result);
	}

	/*
	 * Human readable list of the characters which clean() would remove, e.g. '/ : control characters',
	 * or null if nothing would be removed.
	 */
	public static function removed($text, bool $isPattern = false): ?string
	{
		$text = (string) $text;
		if ($isPattern)
			$text = preg_replace(self::PATTERN_PLACEHOLDERS, '', $text);
		$found = [];
		foreach (str_split(self::FORBIDDEN_CHARS) as $c)
			if (str_contains($text, $c))
				$found[] = $c;
		if (preg_match(self::CONTROL_REGEX, $text))
			$found[] = 'control characters';
		return empty($found) ? null : implode(' ', $found);
	}

	/*
	 * Warning text for forms, or null if the text is fine.
	 */
	public static function warning($text, bool $isPattern = false): ?string
	{
		$removed = self::removed($text, $isPattern);
		if ($removed === null)
			return null;
		$cleaned = $isPattern ? self::cleanPattern($text) : self::clean($text);
		return "The following characters are not allowed and will be removed: $removed. Result: \"$cleaned\"";
	}

	private static function removeChars($text): string
	{
		$text = (string) $text;
		$withoutControl = preg_replace(self::CONTROL_REGEX, '', $text);
		if ($withoutControl !== null) // null for invalid UTF-8: then remove ASCII control characters only
			$text = $withoutControl;
		else
			$text = preg_replace('/[\x00-\x1F\x7F]/', '', $text);
		return str_replace(str_split(self::FORBIDDEN_CHARS), '', $text);
	}
}
