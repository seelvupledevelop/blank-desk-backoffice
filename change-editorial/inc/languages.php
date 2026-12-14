<?php
/**
 * The words of the issue line in every language of the desk.
 *
 * A paper says its issue line in its own words: Volume I · No. 1 in English,
 * I. évfolyam · 1. szám in Hungarian, المجلد I · العدد 1 in Arabic. The desk
 * keeps one table of the words, so a theme only asks for the line and never
 * builds it. The number of the volume and the number of the issue are the two
 * settings of the desk settings screen.
 *
 * @package ChangeEditorial
 */

declare( strict_types = 1 );

namespace ChangeEditorial;

defined( 'ABSPATH' ) || exit;

/**
 * The languages of the desk: code => the name in its own words, and the line.
 *
 * %1$s is the volume (the year of the paper), %2$s is the number of the issue,
 * so every language puts the two numbers where its own grammar wants them.
 *
 * The filter `change_editorial_languages` gets the whole table. It adds a
 * language the table does not hold, or gives a paper its own word for one:
 *
 *     add_filter( 'change_editorial_languages', function ( array $list ): array {
 *         $list['eo'] = array( 'name' => 'Esperanto', 'line' => 'Volumo %1$s · N-ro %2$s' );
 *         $list['en'] = array( 'name' => 'English', 'line' => 'Vol. %1$s · Iss. %2$s' );
 *         return $list;
 *     } );
 *
 * An entry needs a name and a line with %1$s and %2$s. A bad entry is left out.
 *
 * @return array<string, array{name: string, line: string}>
 */
function paper_languages(): array {
	static $list = null;

	if ( is_array( $list ) ) {
		return $list;
	}

	$base = array(
		'af' => array( 'name' => 'Afrikaans', 'line' => 'Jaargang %1$s · Nr. %2$s' ),
		'ar' => array( 'name' => 'العربية', 'line' => 'المجلد %1$s · العدد %2$s' ),
		'bg' => array( 'name' => 'Български', 'line' => 'Година %1$s · Бр. %2$s' ),
		'bn' => array( 'name' => 'বাংলা', 'line' => 'খণ্ড %1$s · সংখ্যা %2$s' ),
		'cs' => array( 'name' => 'Čeština', 'line' => 'Ročník %1$s · Č. %2$s' ),
		'da' => array( 'name' => 'Dansk', 'line' => 'Årgang %1$s · Nr. %2$s' ),
		'de' => array( 'name' => 'Deutsch', 'line' => 'Jahrgang %1$s · Nr. %2$s' ),
		'el' => array( 'name' => 'Ελληνικά', 'line' => 'Τόμος %1$s · Αρ. %2$s' ),
		'en' => array( 'name' => 'English', 'line' => 'Volume %1$s · No. %2$s' ),
		'es' => array( 'name' => 'Español', 'line' => 'Volumen %1$s · N.º %2$s' ),
		'fa' => array( 'name' => 'فارسی', 'line' => 'دوره %1$s · شماره %2$s' ),
		'fi' => array( 'name' => 'Suomi', 'line' => 'Vuosikerta %1$s · Nro %2$s' ),
		'fr' => array( 'name' => 'Français', 'line' => 'Volume %1$s · N° %2$s' ),
		'he' => array( 'name' => 'עברית', 'line' => 'כרך %1$s · גיליון %2$s' ),
		'hi' => array( 'name' => 'हिन्दी', 'line' => 'खंड %1$s · अंक %2$s' ),
		'hr' => array( 'name' => 'Hrvatski', 'line' => 'Godište %1$s · Br. %2$s' ),
		'hu' => array( 'name' => 'Magyar', 'line' => '%1$s. évfolyam · %2$s. szám' ),
		'id' => array( 'name' => 'Bahasa Indonesia', 'line' => 'Jilid %1$s · No. %2$s' ),
		'it' => array( 'name' => 'Italiano', 'line' => 'Volume %1$s · N. %2$s' ),
		'ja' => array( 'name' => '日本語', 'line' => '第%1$s巻 · 第%2$s号' ),
		'ko' => array( 'name' => '한국어', 'line' => '제%1$s권 · 제%2$s호' ),
		'ms' => array( 'name' => 'Bahasa Melayu', 'line' => 'Jilid %1$s · Bil. %2$s' ),
		'nb' => array( 'name' => 'Norsk bokmål', 'line' => 'Årgang %1$s · Nr. %2$s' ),
		'nl' => array( 'name' => 'Nederlands', 'line' => 'Jaargang %1$s · Nr. %2$s' ),
		'pl' => array( 'name' => 'Polski', 'line' => 'Rocznik %1$s · Nr %2$s' ),
		'pt' => array( 'name' => 'Português', 'line' => 'Volume %1$s · N.º %2$s' ),
		'ro' => array( 'name' => 'Română', 'line' => 'Anul %1$s · Nr. %2$s' ),
		'ru' => array( 'name' => 'Русский', 'line' => 'Том %1$s · № %2$s' ),
		'sk' => array( 'name' => 'Slovenčina', 'line' => 'Ročník %1$s · Č. %2$s' ),
		'sr' => array( 'name' => 'Српски', 'line' => 'Година %1$s · Бр. %2$s' ),
		'sv' => array( 'name' => 'Svenska', 'line' => 'Årgång %1$s · Nr %2$s' ),
		'th' => array( 'name' => 'ไทย', 'line' => 'เล่มที่ %1$s · ฉบับที่ %2$s' ),
		'tr' => array( 'name' => 'Türkçe', 'line' => 'Cilt %1$s · Sayı %2$s' ),
		'uk' => array( 'name' => 'Українська', 'line' => 'Том %1$s · № %2$s' ),
		'vi' => array( 'name' => 'Tiếng Việt', 'line' => 'Tập %1$s · Số %2$s' ),
		'zh' => array( 'name' => '中文', 'line' => '第%1$s卷 · 第%2$s期' ),
	);

	/* The table stands before the filter runs, so a filter that asks for the
	   languages gets the table and not a loop. */
	$list = $base;

	$asked  = apply_filters( 'change_editorial_languages', $base );
	$result = array();

	foreach ( (array) $asked as $code => $one ) {
		$code = sanitize_key( (string) $code );
		$name = is_array( $one ) ? trim( (string) ( $one['name'] ?? '' ) ) : '';
		$line = is_array( $one ) ? (string) ( $one['line'] ?? '' ) : '';

		if ( '' === $code || '' === $name ) {
			continue;
		}

		if ( false === strpos( $line, '%1$s' ) || false === strpos( $line, '%2$s' ) ) {
			continue;
		}

		$result[ $code ] = array( 'name' => $name, 'line' => $line );
	}

	if ( array() !== $result ) {
		$list = $result;
	}

	return $list;
}

/**
 * The language of the desk.
 *
 * The setting wins. Empty, a paper with a known English name is English, and
 * any other site follows the language of its own settings. A language the
 * table does not hold falls back to English.
 */
function paper_language(): string {
	$set  = sanitize_key( (string) get_option( 'change_editorial_language', '' ) );
	$list = paper_languages();

	if ( '' !== $set && isset( $list[ $set ] ) ) {
		return $set;
	}

	if ( '' === $set && in_array( paper(), array( 'eclectic', 'letterofpalms' ), true ) ) {
		return 'en';
	}

	if ( '' === $set ) {
		$locale = strtolower( substr( (string) get_locale(), 0, 2 ) );

		if ( isset( $list[ $locale ] ) ) {
			return $locale;
		}
	}

	return 'en';
}

/**
 * The name of a language, in its own words.
 *
 * @param string $code Language code. Empty, the language of the desk.
 */
function paper_language_name( string $code = '' ): string {
	$list = paper_languages();
	$code = '' !== $code ? sanitize_key( $code ) : paper_language();

	return (string) ( $list[ $code ]['name'] ?? $list['en']['name'] );
}

/**
 * The issue line in the words of one language: Volume I · No. 1.
 *
 * @param string $code Language code. Empty, the language of the desk.
 * @param string $volume Volume number. Empty, the setting of the desk.
 * @param string $issue Issue number. Empty, the setting of the desk.
 */
function paper_issue_line( string $code = '', string $volume = '', string $issue = '' ): string {
	$list   = paper_languages();
	$code   = '' !== $code && isset( $list[ $code ] ) ? $code : paper_language();
	$volume = '' !== $volume ? $volume : desk_volume();
	$issue  = '' !== $issue ? $issue : desk_issue();

	return sprintf( $list[ $code ]['line'], $volume, $issue );
}
