<?php
/**
 * The words of the starter content: the sections and the standing pages in
 * the language of the desk.
 *
 * One key holds one section or one page, and the key carries the English word.
 * Under the key stand the words of every language of the desk, so an Arabic
 * desk starts with Arabic sections and a Russian desk with Russian ones. The
 * editor may set its own word for one section or one page on Desk settings,
 * for one language at a time. The custom word wins over the table.
 *
 * @package ChangeEditorial
 */

declare( strict_types = 1 );

namespace ChangeEditorial;

defined( 'ABSPATH' ) || exit;

/** The option that holds the custom words: kind => key => language => word. */
const STARTER_WORDS_OPTION = 'change_starter_words';

/**
 * The keys of the starter sections and pages, with the English word.
 *
 * @return array{section: array<string, string>, page: array<string, string>}
 */
function starter_keys(): array {
	return array(
		'section' => array(
			'politics' => 'Politics',
			'world'    => 'World',
			'economy'  => 'Economy',
			'culture'  => 'Culture',
			'opinion'  => 'Opinion',
			'science'  => 'Science',
			'sport'    => 'Sport',
		),
		'page'    => array(
			'masthead'       => 'Masthead',
			'newsroom'       => 'Newsroom',
			'code-of-ethics' => 'Code of ethics',
			'privacy'        => 'Privacy',
			'archive'        => 'Archive',
			'contact'        => 'Contact',
			'advertise'      => 'Advertise',
		),
	);
}

/**
 * The words of every section and page, in every language of the desk.
 *
 * @return array{section: array<string, array<string, string>>, page: array<string, array<string, string>>}
 */
function starter_words_table(): array {
	static $table = null;

	if ( is_array( $table ) ) {
		return $table;
	}

	$table = array(
		'section' => array(
			'politics' => array(
				'af' => 'Politiek',
				'ar' => 'سياسة',
				'bg' => 'Политика',
				'bn' => 'রাজনীতি',
				'cs' => 'Politika',
				'da' => 'Politik',
				'de' => 'Politik',
				'el' => 'Πολιτική',
				'en' => 'Politics',
				'es' => 'Política',
				'fa' => 'سیاست',
				'fi' => 'Politiikka',
				'fr' => 'Politique',
				'he' => 'פוליטיקה',
				'hi' => 'राजनीति',
				'hr' => 'Politika',
				'hu' => 'Politika',
				'id' => 'Politik',
				'it' => 'Politica',
				'ja' => '政治',
				'ko' => '정치',
				'ms' => 'Politik',
				'nb' => 'Politikk',
				'nl' => 'Politiek',
				'pl' => 'Polityka',
				'pt' => 'Política',
				'ro' => 'Politică',
				'ru' => 'Политика',
				'sk' => 'Politika',
				'sr' => 'Политика',
				'sv' => 'Politik',
				'th' => 'การเมือง',
				'tr' => 'Siyaset',
				'uk' => 'Політика',
				'vi' => 'Chính trị',
				'zh' => '政治',
			),
			'world'    => array(
				'af' => 'Wêreld',
				'ar' => 'العالم',
				'bg' => 'Свят',
				'bn' => 'বিশ্ব',
				'cs' => 'Svět',
				'da' => 'Verden',
				'de' => 'Welt',
				'el' => 'Κόσμος',
				'en' => 'World',
				'es' => 'Mundo',
				'fa' => 'جهان',
				'fi' => 'Maailma',
				'fr' => 'Monde',
				'he' => 'עולם',
				'hi' => 'विश्व',
				'hr' => 'Svijet',
				'hu' => 'Világ',
				'id' => 'Dunia',
				'it' => 'Mondo',
				'ja' => '国際',
				'ko' => '국제',
				'ms' => 'Dunia',
				'nb' => 'Verden',
				'nl' => 'Wereld',
				'pl' => 'Świat',
				'pt' => 'Mundo',
				'ro' => 'Lume',
				'ru' => 'Мир',
				'sk' => 'Svet',
				'sr' => 'Свет',
				'sv' => 'Värld',
				'th' => 'ต่างประเทศ',
				'tr' => 'Dünya',
				'uk' => 'Світ',
				'vi' => 'Thế giới',
				'zh' => '国际',
			),
			'economy'  => array(
				'af' => 'Ekonomie',
				'ar' => 'اقتصاد',
				'bg' => 'Икономика',
				'bn' => 'অর্থনীতি',
				'cs' => 'Ekonomika',
				'da' => 'Økonomi',
				'de' => 'Wirtschaft',
				'el' => 'Οικονομία',
				'en' => 'Economy',
				'es' => 'Economía',
				'fa' => 'اقتصاد',
				'fi' => 'Talous',
				'fr' => 'Économie',
				'he' => 'כלכלה',
				'hi' => 'अर्थव्यवस्था',
				'hr' => 'Gospodarstvo',
				'hu' => 'Gazdaság',
				'id' => 'Ekonomi',
				'it' => 'Economia',
				'ja' => '経済',
				'ko' => '경제',
				'ms' => 'Ekonomi',
				'nb' => 'Økonomi',
				'nl' => 'Economie',
				'pl' => 'Gospodarka',
				'pt' => 'Economia',
				'ro' => 'Economie',
				'ru' => 'Экономика',
				'sk' => 'Ekonomika',
				'sr' => 'Привреда',
				'sv' => 'Ekonomi',
				'th' => 'เศรษฐกิจ',
				'tr' => 'Ekonomi',
				'uk' => 'Економіка',
				'vi' => 'Kinh tế',
				'zh' => '经济',
			),
			'culture'  => array(
				'af' => 'Kultuur',
				'ar' => 'ثقافة',
				'bg' => 'Култура',
				'bn' => 'সংস্কৃতি',
				'cs' => 'Kultura',
				'da' => 'Kultur',
				'de' => 'Kultur',
				'el' => 'Πολιτισμός',
				'en' => 'Culture',
				'es' => 'Cultura',
				'fa' => 'فرهنگ',
				'fi' => 'Kulttuuri',
				'fr' => 'Culture',
				'he' => 'תרבות',
				'hi' => 'संस्कृति',
				'hr' => 'Kultura',
				'hu' => 'Kultúra',
				'id' => 'Budaya',
				'it' => 'Cultura',
				'ja' => '文化',
				'ko' => '문화',
				'ms' => 'Budaya',
				'nb' => 'Kultur',
				'nl' => 'Cultuur',
				'pl' => 'Kultura',
				'pt' => 'Cultura',
				'ro' => 'Cultură',
				'ru' => 'Культура',
				'sk' => 'Kultúra',
				'sr' => 'Култура',
				'sv' => 'Kultur',
				'th' => 'วัฒนธรรม',
				'tr' => 'Kültür',
				'uk' => 'Культура',
				'vi' => 'Văn hóa',
				'zh' => '文化',
			),
			'opinion'  => array(
				'af' => 'Mening',
				'ar' => 'رأي',
				'bg' => 'Мнение',
				'bn' => 'মতামত',
				'cs' => 'Názory',
				'da' => 'Mening',
				'de' => 'Meinung',
				'el' => 'Γνώμη',
				'en' => 'Opinion',
				'es' => 'Opinión',
				'fa' => 'نظر',
				'fi' => 'Mielipide',
				'fr' => 'Opinion',
				'he' => 'דעה',
				'hi' => 'राय',
				'hr' => 'Mišljenje',
				'hu' => 'Vélemény',
				'id' => 'Opini',
				'it' => 'Opinione',
				'ja' => '意見',
				'ko' => '오피니언',
				'ms' => 'Pendapat',
				'nb' => 'Mening',
				'nl' => 'Opinie',
				'pl' => 'Opinie',
				'pt' => 'Opinião',
				'ro' => 'Opinie',
				'ru' => 'Мнение',
				'sk' => 'Názory',
				'sr' => 'Мишљење',
				'sv' => 'Åsikt',
				'th' => 'ความคิดเห็น',
				'tr' => 'Görüş',
				'uk' => 'Думка',
				'vi' => 'Ý kiến',
				'zh' => '观点',
			),
			'science'  => array(
				'af' => 'Wetenskap',
				'ar' => 'علوم',
				'bg' => 'Наука',
				'bn' => 'বিজ্ঞান',
				'cs' => 'Věda',
				'da' => 'Videnskab',
				'de' => 'Wissenschaft',
				'el' => 'Επιστήμη',
				'en' => 'Science',
				'es' => 'Ciencia',
				'fa' => 'علم',
				'fi' => 'Tiede',
				'fr' => 'Science',
				'he' => 'מדע',
				'hi' => 'विज्ञान',
				'hr' => 'Znanost',
				'hu' => 'Tudomány',
				'id' => 'Sains',
				'it' => 'Scienza',
				'ja' => '科学',
				'ko' => '과학',
				'ms' => 'Sains',
				'nb' => 'Vitenskap',
				'nl' => 'Wetenschap',
				'pl' => 'Nauka',
				'pt' => 'Ciência',
				'ro' => 'Știință',
				'ru' => 'Наука',
				'sk' => 'Veda',
				'sr' => 'Наука',
				'sv' => 'Vetenskap',
				'th' => 'วิทยาศาสตร์',
				'tr' => 'Bilim',
				'uk' => 'Наука',
				'vi' => 'Khoa học',
				'zh' => '科学',
			),
			'sport'    => array(
				'af' => 'Sport',
				'ar' => 'رياضة',
				'bg' => 'Спорт',
				'bn' => 'খেলা',
				'cs' => 'Sport',
				'da' => 'Sport',
				'de' => 'Sport',
				'el' => 'Αθλητικά',
				'en' => 'Sport',
				'es' => 'Deporte',
				'fa' => 'ورزش',
				'fi' => 'Urheilu',
				'fr' => 'Sport',
				'he' => 'ספורט',
				'hi' => 'खेल',
				'hr' => 'Sport',
				'hu' => 'Sport',
				'id' => 'Olahraga',
				'it' => 'Sport',
				'ja' => 'スポーツ',
				'ko' => '스포츠',
				'ms' => 'Sukan',
				'nb' => 'Sport',
				'nl' => 'Sport',
				'pl' => 'Sport',
				'pt' => 'Desporto',
				'ro' => 'Sport',
				'ru' => 'Спорт',
				'sk' => 'Šport',
				'sr' => 'Спорт',
				'sv' => 'Sport',
				'th' => 'กีฬา',
				'tr' => 'Spor',
				'uk' => 'Спорт',
				'vi' => 'Thể thao',
				'zh' => '体育',
			),
		),
		'page'    => array(
			'masthead'       => array(
				'af' => 'Uitgewerinligting',
				'ar' => 'بيانات النشر',
				'bg' => 'Импресум',
				'bn' => 'প্রকাশনা তথ্য',
				'cs' => 'Impresum',
				'da' => 'Kolofon',
				'de' => 'Impressum',
				'el' => 'Ταυτότητα',
				'en' => 'Masthead',
				'es' => 'Equipo editorial',
				'fa' => 'شناسنامه',
				'fi' => 'Julkaisutiedot',
				'fr' => 'Mentions légales',
				'he' => 'מידע מערכת',
				'hi' => 'प्रकाशन विवरण',
				'hr' => 'Impresum',
				'hu' => 'Impresszum',
				'id' => 'Info penerbitan',
				'it' => 'Colophon',
				'ja' => '奥付',
				'ko' => '발행 정보',
				'ms' => 'Maklumat penerbitan',
				'nb' => 'Kolofon',
				'nl' => 'Colofon',
				'pl' => 'Stopka redakcyjna',
				'pt' => 'Ficha técnica',
				'ro' => 'Colofon',
				'ru' => 'Выходные данные',
				'sk' => 'Impresum',
				'sr' => 'Импресум',
				'sv' => 'Redaktion',
				'th' => 'ข้อมูลสิ่งพิมพ์',
				'tr' => 'Künye',
				'uk' => 'Вихідні дані',
				'vi' => 'Thông tin tòa soạn',
				'zh' => '报头信息',
			),
			'newsroom'       => array(
				'af' => 'Redaksie',
				'ar' => 'التحرير',
				'bg' => 'Редакция',
				'bn' => 'সম্পাদনা',
				'cs' => 'Redakce',
				'da' => 'Redaktion',
				'de' => 'Redaktion',
				'el' => 'Σύνταξη',
				'en' => 'Newsroom',
				'es' => 'Redacción',
				'fa' => 'تحریریه',
				'fi' => 'Toimitus',
				'fr' => 'Rédaction',
				'he' => 'מערכת',
				'hi' => 'संपादन',
				'hr' => 'Redakcija',
				'hu' => 'Szerkesztőség',
				'id' => 'Redaksi',
				'it' => 'Redazione',
				'ja' => '編集部',
				'ko' => '편집국',
				'ms' => 'Sidang redaksi',
				'nb' => 'Redaksjon',
				'nl' => 'Redactie',
				'pl' => 'Redakcja',
				'pt' => 'Redação',
				'ro' => 'Redacție',
				'ru' => 'Редакция',
				'sk' => 'Redakcia',
				'sr' => 'Редакција',
				'sv' => 'Nyhetsredaktion',
				'th' => 'กองบรรณาธิการ',
				'tr' => 'Haber merkezi',
				'uk' => 'Редакція',
				'vi' => 'Tòa soạn',
				'zh' => '编辑部',
			),
			'code-of-ethics' => array(
				'af' => 'Etiek',
				'ar' => 'مدونة الأخلاق',
				'bg' => 'Етичен кодекс',
				'bn' => 'নীতিমালা',
				'cs' => 'Etický kodex',
				'da' => 'Etisk kodeks',
				'de' => 'Ethikkodex',
				'el' => 'Κώδικας δεοντολογίας',
				'en' => 'Code of ethics',
				'es' => 'Código ético',
				'fa' => 'منشور اخلاقی',
				'fi' => 'Eettiset ohjeet',
				'fr' => 'Charte éthique',
				'he' => 'קוד אתי',
				'hi' => 'आचार संहिता',
				'hr' => 'Etički kodeks',
				'hu' => 'Etikai kódex',
				'id' => 'Kode etik',
				'it' => 'Codice etico',
				'ja' => '倫理綱領',
				'ko' => '윤리 강령',
				'ms' => 'Etika',
				'nb' => 'Etisk kodeks',
				'nl' => 'Ethische code',
				'pl' => 'Kodeks etyczny',
				'pt' => 'Código de ética',
				'ro' => 'Cod etic',
				'ru' => 'Кодекс этики',
				'sk' => 'Etický kódex',
				'sr' => 'Етички кодекс',
				'sv' => 'Etisk kod',
				'th' => 'จรรยาบรรณ',
				'tr' => 'Etik kurallar',
				'uk' => 'Кодекс етики',
				'vi' => 'Quy tắc đạo đức',
				'zh' => '新闻伦理',
			),
			'privacy'        => array(
				'af' => 'Privaatheid',
				'ar' => 'الخصوصية',
				'bg' => 'Поверителност',
				'bn' => 'গোপনীয়তা',
				'cs' => 'Soukromí',
				'da' => 'Privatliv',
				'de' => 'Datenschutz',
				'el' => 'Απόρρητο',
				'en' => 'Privacy',
				'es' => 'Privacidad',
				'fa' => 'حریم خصوصی',
				'fi' => 'Tietosuoja',
				'fr' => 'Confidentialité',
				'he' => 'פרטיות',
				'hi' => 'गोपनीयता',
				'hr' => 'Privatnost',
				'hu' => 'Adatvédelem',
				'id' => 'Privasi',
				'it' => 'Privacy',
				'ja' => 'プライバシー',
				'ko' => '개인정보',
				'ms' => 'Privasi',
				'nb' => 'Personvern',
				'nl' => 'Privacy',
				'pl' => 'Prywatność',
				'pt' => 'Privacidade',
				'ro' => 'Confidențialitate',
				'ru' => 'Конфиденциальность',
				'sk' => 'Súkromie',
				'sr' => 'Приватност',
				'sv' => 'Integritet',
				'th' => 'ความเป็นส่วนตัว',
				'tr' => 'Gizlilik',
				'uk' => 'Конфіденційність',
				'vi' => 'Quyền riêng tư',
				'zh' => '隐私政策',
			),
			'archive'        => array(
				'af' => 'Argief',
				'ar' => 'الأرشيف',
				'bg' => 'Архив',
				'bn' => 'সংগ্রহশালা',
				'cs' => 'Archiv',
				'da' => 'Arkiv',
				'de' => 'Archiv',
				'el' => 'Αρχείο',
				'en' => 'Archive',
				'es' => 'Archivo',
				'fa' => 'آرشیو',
				'fi' => 'Arkisto',
				'fr' => 'Archives',
				'he' => 'ארכיון',
				'hi' => 'पुरालेख',
				'hr' => 'Arhiva',
				'hu' => 'Archívum',
				'id' => 'Arsip',
				'it' => 'Archivio',
				'ja' => 'アーカイブ',
				'ko' => '아카이브',
				'ms' => 'Arkib',
				'nb' => 'Arkiv',
				'nl' => 'Archief',
				'pl' => 'Archiwum',
				'pt' => 'Arquivo',
				'ro' => 'Arhivă',
				'ru' => 'Архив',
				'sk' => 'Archív',
				'sr' => 'Архива',
				'sv' => 'Arkiv',
				'th' => 'คลังข่าว',
				'tr' => 'Arşiv',
				'uk' => 'Архів',
				'vi' => 'Lưu trữ',
				'zh' => '存档',
			),
			'contact'        => array(
				'af' => 'Kontak',
				'ar' => 'اتصل بنا',
				'bg' => 'Контакт',
				'bn' => 'যোগাযোগ',
				'cs' => 'Kontakt',
				'da' => 'Kontakt',
				'de' => 'Kontakt',
				'el' => 'Επικοινωνία',
				'en' => 'Contact',
				'es' => 'Contacto',
				'fa' => 'تماس',
				'fi' => 'Yhteystiedot',
				'fr' => 'Contact',
				'he' => 'צור קשר',
				'hi' => 'संपर्क',
				'hr' => 'Kontakt',
				'hu' => 'Kapcsolat',
				'id' => 'Kontak',
				'it' => 'Contatti',
				'ja' => 'お問い合わせ',
				'ko' => '연락처',
				'ms' => 'Hubungi',
				'nb' => 'Kontakt',
				'nl' => 'Contact',
				'pl' => 'Kontakt',
				'pt' => 'Contacto',
				'ro' => 'Contact',
				'ru' => 'Контакты',
				'sk' => 'Kontakt',
				'sr' => 'Контакт',
				'sv' => 'Kontakt',
				'th' => 'ติดต่อ',
				'tr' => 'İletişim',
				'uk' => 'Контакти',
				'vi' => 'Liên hệ',
				'zh' => '联系我们',
			),
			'advertise'      => array(
				'af' => 'Adverteer',
				'ar' => 'الإعلان',
				'bg' => 'Реклама',
				'bn' => 'বিজ্ঞাপন',
				'cs' => 'Inzerce',
				'da' => 'Annoncer',
				'de' => 'Werbung',
				'el' => 'Διαφήμιση',
				'en' => 'Advertise',
				'es' => 'Publicidad',
				'fa' => 'تبلیغات',
				'fi' => 'Mainostaminen',
				'fr' => 'Publicité',
				'he' => 'פרסום',
				'hi' => 'विज्ञापन',
				'hr' => 'Oglašavanje',
				'hu' => 'Hirdetés',
				'id' => 'Iklan',
				'it' => 'Pubblicità',
				'ja' => '広告',
				'ko' => '광고',
				'ms' => 'Iklan',
				'nb' => 'Annonser',
				'nl' => 'Adverteren',
				'pl' => 'Reklama',
				'pt' => 'Publicidade',
				'ro' => 'Publicitate',
				'ru' => 'Реклама',
				'sk' => 'Inzercia',
				'sr' => 'Оглашавање',
				'sv' => 'Annonsera',
				'th' => 'โฆษณา',
				'tr' => 'Reklam',
				'uk' => 'Реклама',
				'vi' => 'Quảng cáo',
				'zh' => '广告',
			),
		),
	);

	return $table;
}

/**
 * The custom words of the desk: kind => key => language => word.
 *
 * @return array<string, array<string, array<string, string>>>
 */
function starter_custom_words(): array {
	$saved = get_option( STARTER_WORDS_OPTION, array() );
	$out   = array( 'section' => array(), 'page' => array() );

	if ( ! is_array( $saved ) ) {
		return $out;
	}

	foreach ( $out as $kind => $unused ) {
		$rows = isset( $saved[ $kind ] ) && is_array( $saved[ $kind ] ) ? $saved[ $kind ] : array();

		foreach ( $rows as $key => $words ) {
			if ( ! is_array( $words ) ) {
				continue;
			}

			foreach ( $words as $code => $word ) {
				$word = trim( (string) $word );

				if ( '' !== $word ) {
					$out[ $kind ][ sanitize_key( (string) $key ) ][ sanitize_key( (string) $code ) ] = $word;
				}
			}
		}
	}

	return $out;
}

/**
 * The word of one section or page, in one language.
 *
 * The custom word of the desk wins. Then the table of the language, then the
 * English word, so a language the table does not hold still gets a name.
 *
 * @param string $kind     section or page.
 * @param string $key      Key of the section or the page.
 * @param string $language Language code. Empty, the language of the desk.
 */
function starter_word( string $kind, string $key, string $language = '' ): string {
	$list = paper_languages();
	$code = '' !== $language && isset( $list[ sanitize_key( $language ) ] ) ? sanitize_key( $language ) : paper_language();
	$keys = starter_keys();

	if ( ! isset( $keys[ $kind ][ $key ] ) ) {
		return $key;
	}

	$custom = starter_custom_words();

	if ( isset( $custom[ $kind ][ $key ][ $code ] ) ) {
		return (string) $custom[ $kind ][ $key ][ $code ];
	}

	$table = starter_words_table();

	return (string) ( $table[ $kind ][ $key ][ $code ] ?? $keys[ $kind ][ $key ] );
}

/**
 * The sections of a new desk: slug => name, in the language of the desk.
 *
 * The slug of a section stays the English key, so the address of a section
 * does not move when the language changes.
 *
 * @param string $language Language code. Empty, the language of the desk.
 *
 * @return array<string, string>
 */
function starter_sections( string $language = '' ): array {
	$out = array();

	foreach ( array_keys( starter_keys()['section'] ) as $key ) {
		$out[ $key ] = starter_word( 'section', $key, $language );
	}

	return $out;
}

/**
 * The standing pages of a new desk: slug => title, in the language of the desk.
 *
 * @param string $language Language code. Empty, the language of the desk.
 *
 * @return array<string, string>
 */
function starter_pages( string $language = '' ): array {
	$out = array();

	foreach ( array_keys( starter_keys()['page'] ) as $key ) {
		$out[ $key ] = starter_word( 'page', $key, $language );
	}

	return $out;
}

/**
 * Save the custom words of one language from the desk settings screen.
 */
function words_save(): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html( desk_t( 'Nincs jogod ehhez.', 'You may not do this.' ) ) );
	}

	check_admin_referer( 'change_starter_words' );

	$list = paper_languages();
	$code = sanitize_key( (string) ( $_POST['change_words_language'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked above.

	if ( ! isset( $list[ $code ] ) ) {
		$code = paper_language();
	}

	$posted = isset( $_POST['change_starter_words'] ) && is_array( $_POST['change_starter_words'] )
		? wp_unslash( $_POST['change_starter_words'] ) // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each word is cleaned below.
		: array();

	$saved = starter_custom_words();
	$keys  = starter_keys();

	foreach ( array( 'section', 'page' ) as $kind ) {
		foreach ( array_keys( $keys[ $kind ] ) as $key ) {
			$raw  = isset( $posted[ $kind ][ $key ] ) ? (string) $posted[ $kind ][ $key ] : '';
			$word = trim( sanitize_text_field( $raw ) );

			if ( '' === $word ) {
				unset( $saved[ $kind ][ $key ][ $code ] );
				continue;
			}

			$saved[ $kind ][ $key ][ $code ] = $word;
		}
	}

	update_option( STARTER_WORDS_OPTION, $saved, false );

	wp_safe_redirect(
		add_query_arg(
			array(
				'change_words_lang' => $code,
				'change_desk_saved' => 'words',
			),
			admin_url( 'edit.php?page=paper-desk' )
		)
	);
	exit;
}
add_action( 'admin_post_change_starter_words', __NAMESPACE__ . '\\words_save' );

/**
 * The sections of the first desks of the paper, in Hungarian.
 *
 * An older desk keeps its own sections. The starter step does not add its set
 * to a desk that already has one of these.
 *
 * @return array<int, string>
 */
function starter_legacy_slugs(): array {
	return array(
		'belfold',
		'kulfold',
		'gazdasag',
		'kultura',
		'velemeny',
		'tudomany',
		'impresszum',
		'szerkesztoseg',
		'etikai-kodex',
		'adatvedelem',
		'archivum',
		'kapcsolat',
		'hirdetes',
	);
}
