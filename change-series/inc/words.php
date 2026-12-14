<?php
/**
 * The words of the series in the language of the desk.
 *
 * The issue line of the desk reads in 36 languages. The box and the page of a
 * series read in the same 36, so a paper in French, German or Arabic shows the
 * words of its own language and not English.
 *
 * The setting is the desk language of change-editorial. The words of the desk
 * screen stay in the two languages of the desk tools.
 *
 * @package ChangeSeries
 */

declare( strict_types = 1 );

namespace ChangeSeries;

defined( 'ABSPATH' ) || exit;

/**
 * The words of the box and the page, in every language of the desk.
 *
 * The filter `change_series_words` gets the whole table. It adds a language the
 * table does not hold, or gives a paper its own word for one:
 *
 *     add_filter( 'change_series_words', function ( array $list ): array {
 *         $list['eo']['read'] = 'Legi la serion';
 *         return $list;
 *     } );
 *
 * A missing language, or a missing word, reads in English.
 *
 * @return array<string, array<string, string>>
 */
function words(): array {
	static $list = null;

	if ( is_array( $list ) ) {
		return $list;
	}

	$base = array(
		'af' => array(
			'part_of'   => 'Deel %1$d van %2$d in die reeks %3$s',
			'prev'      => 'Vorige deel',
			'next'      => 'Volgende deel',
			'parts_nav' => 'Die dele van die reeks',
			'parts'     => '%d dele',
			'part_one'  => '1 deel',
			'series'    => 'Reeks',
			'no_parts'  => 'Nog geen deel in hierdie reeks nie.',
			'no_series' => 'Nog geen reeks nie.',
			'read'      => 'Lees die reeks',
		),
		'ar' => array(
			'part_of'   => 'الجزء %1$d من %2$d في السلسلة %3$s',
			'prev'      => 'الجزء السابق',
			'next'      => 'الجزء التالي',
			'parts_nav' => 'أجزاء السلسلة',
			'parts'     => 'الأجزاء: %d',
			'part_one'  => 'جزء واحد',
			'series'    => 'سلسلة',
			'no_parts'  => 'لا جزء في هذه السلسلة بعد.',
			'no_series' => 'لا سلسلة بعد.',
			'read'      => 'اقرأ السلسلة',
		),
		'bg' => array(
			'part_of'   => 'Част %1$d от %2$d в поредицата %3$s',
			'prev'      => 'Предишна част',
			'next'      => 'Следваща част',
			'parts_nav' => 'Частите на поредицата',
			'parts'     => 'Части: %d',
			'part_one'  => '1 част',
			'series'    => 'Поредица',
			'no_parts'  => 'Тази поредица още няма части.',
			'no_series' => 'Още няма поредици.',
			'read'      => 'Прочетете поредицата',
		),
		'bn' => array(
			'part_of'   => '%3$s ধারাবাহিকের %2$d টির মধ্যে %1$d নম্বর অংশ',
			'prev'      => 'আগের অংশ',
			'next'      => 'পরের অংশ',
			'parts_nav' => 'ধারাবাহিকের অংশ',
			'parts'     => '%d টি অংশ',
			'part_one'  => '1 টি অংশ',
			'series'    => 'ধারাবাহিক',
			'no_parts'  => 'এই ধারাবাহিকে এখনো কোনো অংশ নেই।',
			'no_series' => 'এখনো কোনো ধারাবাহিক নেই।',
			'read'      => 'ধারাবাহিক পড়ুন',
		),
		'cs' => array(
			'part_of'   => 'Část %1$d z %2$d v sérii %3$s',
			'prev'      => 'Předchozí část',
			'next'      => 'Další část',
			'parts_nav' => 'Části série',
			'parts'     => 'Částí: %d',
			'part_one'  => '1 část',
			'series'    => 'Série',
			'no_parts'  => 'Tato série zatím nemá části.',
			'no_series' => 'Zatím žádná série.',
			'read'      => 'Číst sérii',
		),
		'da' => array(
			'part_of'   => 'Del %1$d af %2$d i serien %3$s',
			'prev'      => 'Forrige del',
			'next'      => 'Næste del',
			'parts_nav' => 'Seriens dele',
			'parts'     => '%d dele',
			'part_one'  => '1 del',
			'series'    => 'Serie',
			'no_parts'  => 'Serien har ingen dele endnu.',
			'no_series' => 'Ingen serier endnu.',
			'read'      => 'Læs serien',
		),
		'de' => array(
			'part_of'   => 'Teil %1$d von %2$d der Serie %3$s',
			'prev'      => 'Vorheriger Teil',
			'next'      => 'Nächster Teil',
			'parts_nav' => 'Die Teile der Serie',
			'parts'     => '%d Teile',
			'part_one'  => '1 Teil',
			'series'    => 'Serie',
			'no_parts'  => 'Noch kein Teil in dieser Serie.',
			'no_series' => 'Noch keine Serie.',
			'read'      => 'Die Serie lesen',
		),
		'el' => array(
			'part_of'   => 'Μέρος %1$d από %2$d στη σειρά %3$s',
			'prev'      => 'Προηγούμενο μέρος',
			'next'      => 'Επόμενο μέρος',
			'parts_nav' => 'Τα μέρη της σειράς',
			'parts'     => '%d μέρη',
			'part_one'  => '1 μέρος',
			'series'    => 'Σειρά',
			'no_parts'  => 'Δεν υπάρχουν ακόμη μέρη σε αυτή τη σειρά.',
			'no_series' => 'Δεν υπάρχουν ακόμη σειρές.',
			'read'      => 'Διαβάστε τη σειρά',
		),
		'en' => array(
			'part_of'   => 'Part %1$d of %2$d in the series %3$s',
			'prev'      => 'Previous part',
			'next'      => 'Next part',
			'parts_nav' => 'The parts of the series',
			'parts'     => '%d parts',
			'part_one'  => '1 part',
			'series'    => 'Series',
			'no_parts'  => 'No part in this series yet.',
			'no_series' => 'No series yet.',
			'read'      => 'Read the series',
		),
		'es' => array(
			'part_of'   => 'Parte %1$d de %2$d de la serie %3$s',
			'prev'      => 'Parte anterior',
			'next'      => 'Parte siguiente',
			'parts_nav' => 'Las partes de la serie',
			'parts'     => '%d partes',
			'part_one'  => '1 parte',
			'series'    => 'Serie',
			'no_parts'  => 'Todavía no hay partes en esta serie.',
			'no_series' => 'Todavía no hay series.',
			'read'      => 'Leer la serie',
		),
		'fa' => array(
			'part_of'   => 'بخش %1$d از %2$d در مجموعه %3$s',
			'prev'      => 'بخش پیشین',
			'next'      => 'بخش بعدی',
			'parts_nav' => 'بخش‌های مجموعه',
			'parts'     => 'بخش‌ها: %d',
			'part_one'  => 'یک بخش',
			'series'    => 'مجموعه',
			'no_parts'  => 'هنوز بخشی در این مجموعه نیست.',
			'no_series' => 'هنوز مجموعه‌ای نیست.',
			'read'      => 'خواندن مجموعه',
		),
		'fi' => array(
			'part_of'   => 'Osa %1$d / %2$d sarjassa %3$s',
			'prev'      => 'Edellinen osa',
			'next'      => 'Seuraava osa',
			'parts_nav' => 'Sarjan osat',
			'parts'     => '%d osaa',
			'part_one'  => '1 osa',
			'series'    => 'Sarja',
			'no_parts'  => 'Tässä sarjassa ei ole vielä osia.',
			'no_series' => 'Ei vielä sarjoja.',
			'read'      => 'Lue sarja',
		),
		'fr' => array(
			'part_of'   => 'Partie %1$d sur %2$d de la série %3$s',
			'prev'      => 'Partie précédente',
			'next'      => 'Partie suivante',
			'parts_nav' => 'Les parties de la série',
			'parts'     => '%d parties',
			'part_one'  => '1 partie',
			'series'    => 'Série',
			'no_parts'  => 'Pas encore de partie dans cette série.',
			'no_series' => 'Pas encore de série.',
			'read'      => 'Lire la série',
		),
		'he' => array(
			'part_of'   => 'חלק %1$d מתוך %2$d בסדרה %3$s',
			'prev'      => 'החלק הקודם',
			'next'      => 'החלק הבא',
			'parts_nav' => 'חלקי הסדרה',
			'parts'     => 'חלקים: %d',
			'part_one'  => 'חלק אחד',
			'series'    => 'סדרה',
			'no_parts'  => 'אין עדיין חלקים בסדרה הזו.',
			'no_series' => 'אין עדיין סדרות.',
			'read'      => 'קראו את הסדרה',
		),
		'hi' => array(
			'part_of'   => 'श्रृंखला %3$s में %2$d में से भाग %1$d',
			'prev'      => 'पिछला भाग',
			'next'      => 'अगला भाग',
			'parts_nav' => 'श्रृंखला के भाग',
			'parts'     => '%d भाग',
			'part_one'  => '1 भाग',
			'series'    => 'श्रृंखला',
			'no_parts'  => 'इस श्रृंखला में अभी कोई भाग नहीं है।',
			'no_series' => 'अभी कोई श्रृंखला नहीं है।',
			'read'      => 'श्रृंखला पढ़ें',
		),
		'hr' => array(
			'part_of'   => 'Dio %1$d od %2$d u seriji %3$s',
			'prev'      => 'Prethodni dio',
			'next'      => 'Sljedeći dio',
			'parts_nav' => 'Dijelovi serije',
			'parts'     => 'Dijelova: %d',
			'part_one'  => '1 dio',
			'series'    => 'Serija',
			'no_parts'  => 'Ova serija još nema dijelova.',
			'no_series' => 'Još nema serija.',
			'read'      => 'Čitaj seriju',
		),
		'hu' => array(
			'part_of'   => 'Rész %1$d / %2$d a sorozatban: %3$s',
			'prev'      => 'Előző rész',
			'next'      => 'Következő rész',
			'parts_nav' => 'A sorozat részei',
			'parts'     => '%d rész',
			'part_one'  => '1 rész',
			'series'    => 'Sorozat',
			'no_parts'  => 'Még nincs rész ebben a sorozatban.',
			'no_series' => 'Még nincs sorozat.',
			'read'      => 'A sorozat részei',
		),
		'id' => array(
			'part_of'   => 'Bagian %1$d dari %2$d seri %3$s',
			'prev'      => 'Bagian sebelumnya',
			'next'      => 'Bagian berikutnya',
			'parts_nav' => 'Bagian dari seri',
			'parts'     => '%d bagian',
			'part_one'  => '1 bagian',
			'series'    => 'Seri',
			'no_parts'  => 'Belum ada bagian di seri ini.',
			'no_series' => 'Belum ada seri.',
			'read'      => 'Baca seri',
		),
		'it' => array(
			'part_of'   => 'Parte %1$d di %2$d della serie %3$s',
			'prev'      => 'Parte precedente',
			'next'      => 'Parte successiva',
			'parts_nav' => 'Le parti della serie',
			'parts'     => '%d parti',
			'part_one'  => '1 parte',
			'series'    => 'Serie',
			'no_parts'  => 'Ancora nessuna parte in questa serie.',
			'no_series' => 'Ancora nessuna serie.',
			'read'      => 'Leggi la serie',
		),
		'ja' => array(
			'part_of'   => '「%3$s」連載 第%1$d回／全%2$d回',
			'prev'      => '前の回',
			'next'      => '次の回',
			'parts_nav' => '連載の各回',
			'parts'     => '全%d回',
			'part_one'  => '全1回',
			'series'    => '連載',
			'no_parts'  => 'この連載にはまだ回がありません。',
			'no_series' => '連載はまだありません。',
			'read'      => '連載を読む',
		),
		'ko' => array(
			'part_of'   => '%3$s 시리즈 %2$d편 중 %1$d편',
			'prev'      => '이전 편',
			'next'      => '다음 편',
			'parts_nav' => '시리즈의 편',
			'parts'     => '전체 %d편',
			'part_one'  => '전체 1편',
			'series'    => '시리즈',
			'no_parts'  => '이 시리즈에는 아직 편이 없습니다.',
			'no_series' => '아직 시리즈가 없습니다.',
			'read'      => '시리즈 읽기',
		),
		'ms' => array(
			'part_of'   => 'Bahagian %1$d daripada %2$d siri %3$s',
			'prev'      => 'Bahagian sebelumnya',
			'next'      => 'Bahagian seterusnya',
			'parts_nav' => 'Bahagian siri',
			'parts'     => '%d bahagian',
			'part_one'  => '1 bahagian',
			'series'    => 'Siri',
			'no_parts'  => 'Belum ada bahagian dalam siri ini.',
			'no_series' => 'Belum ada siri.',
			'read'      => 'Baca siri',
		),
		'nb' => array(
			'part_of'   => 'Del %1$d av %2$d i serien %3$s',
			'prev'      => 'Forrige del',
			'next'      => 'Neste del',
			'parts_nav' => 'Delene i serien',
			'parts'     => '%d deler',
			'part_one'  => '1 del',
			'series'    => 'Serie',
			'no_parts'  => 'Serien har ingen deler ennå.',
			'no_series' => 'Ingen serier ennå.',
			'read'      => 'Les serien',
		),
		'nl' => array(
			'part_of'   => 'Deel %1$d van %2$d van de reeks %3$s',
			'prev'      => 'Vorig deel',
			'next'      => 'Volgend deel',
			'parts_nav' => 'De delen van de reeks',
			'parts'     => '%d delen',
			'part_one'  => '1 deel',
			'series'    => 'Reeks',
			'no_parts'  => 'Nog geen deel in deze reeks.',
			'no_series' => 'Nog geen reeks.',
			'read'      => 'Lees de reeks',
		),
		'pl' => array(
			'part_of'   => 'Część %1$d z %2$d w serii %3$s',
			'prev'      => 'Poprzednia część',
			'next'      => 'Następna część',
			'parts_nav' => 'Części serii',
			'parts'     => 'Części: %d',
			'part_one'  => '1 część',
			'series'    => 'Seria',
			'no_parts'  => 'Ta seria nie ma jeszcze części.',
			'no_series' => 'Nie ma jeszcze serii.',
			'read'      => 'Czytaj serię',
		),
		'pt' => array(
			'part_of'   => 'Parte %1$d de %2$d da série %3$s',
			'prev'      => 'Parte anterior',
			'next'      => 'Parte seguinte',
			'parts_nav' => 'As partes da série',
			'parts'     => '%d partes',
			'part_one'  => '1 parte',
			'series'    => 'Série',
			'no_parts'  => 'Ainda não há partes nesta série.',
			'no_series' => 'Ainda não há séries.',
			'read'      => 'Ler a série',
		),
		'ro' => array(
			'part_of'   => 'Partea %1$d din %2$d din seria %3$s',
			'prev'      => 'Partea anterioară',
			'next'      => 'Partea următoare',
			'parts_nav' => 'Părțile seriei',
			'parts'     => '%d părți',
			'part_one'  => '1 parte',
			'series'    => 'Serie',
			'no_parts'  => 'Seria nu are încă părți.',
			'no_series' => 'Nu există serii încă.',
			'read'      => 'Citește seria',
		),
		'ru' => array(
			'part_of'   => 'Часть %1$d из %2$d в серии %3$s',
			'prev'      => 'Предыдущая часть',
			'next'      => 'Следующая часть',
			'parts_nav' => 'Части серии',
			'parts'     => 'Частей: %d',
			'part_one'  => '1 часть',
			'series'    => 'Серия',
			'no_parts'  => 'В этой серии пока нет частей.',
			'no_series' => 'Серий пока нет.',
			'read'      => 'Читать серию',
		),
		'sk' => array(
			'part_of'   => 'Časť %1$d z %2$d v sérii %3$s',
			'prev'      => 'Predchádzajúca časť',
			'next'      => 'Ďalšia časť',
			'parts_nav' => 'Časti série',
			'parts'     => 'Častí: %d',
			'part_one'  => '1 časť',
			'series'    => 'Séria',
			'no_parts'  => 'Táto séria zatiaľ nemá časti.',
			'no_series' => 'Zatiaľ žiadna séria.',
			'read'      => 'Čítať sériu',
		),
		'sr' => array(
			'part_of'   => 'Део %1$d од %2$d у серији %3$s',
			'prev'      => 'Претходни део',
			'next'      => 'Следећи део',
			'parts_nav' => 'Делови серије',
			'parts'     => 'Делова: %d',
			'part_one'  => '1 део',
			'series'    => 'Серија',
			'no_parts'  => 'Ова серија још нема делова.',
			'no_series' => 'Још нема серија.',
			'read'      => 'Читај серију',
		),
		'sv' => array(
			'part_of'   => 'Del %1$d av %2$d i serien %3$s',
			'prev'      => 'Föregående del',
			'next'      => 'Nästa del',
			'parts_nav' => 'Seriens delar',
			'parts'     => '%d delar',
			'part_one'  => '1 del',
			'series'    => 'Serie',
			'no_parts'  => 'Serien har inga delar än.',
			'no_series' => 'Inga serier än.',
			'read'      => 'Läs serien',
		),
		'th' => array(
			'part_of'   => 'ตอนที่ %1$d จาก %2$d ในชุด %3$s',
			'prev'      => 'ตอนก่อนหน้า',
			'next'      => 'ตอนถัดไป',
			'parts_nav' => 'ตอนต่าง ๆ ของชุด',
			'parts'     => '%d ตอน',
			'part_one'  => '1 ตอน',
			'series'    => 'ชุด',
			'no_parts'  => 'ชุดนี้ยังไม่มีตอน',
			'no_series' => 'ยังไม่มีชุด',
			'read'      => 'อ่านชุด',
		),
		'tr' => array(
			'part_of'   => 'Bölüm %1$d / %2$d — dizi: %3$s',
			'prev'      => 'Önceki bölüm',
			'next'      => 'Sonraki bölüm',
			'parts_nav' => 'Dizinin bölümleri',
			'parts'     => '%d bölüm',
			'part_one'  => '1 bölüm',
			'series'    => 'Dizi',
			'no_parts'  => 'Bu dizide henüz bölüm yok.',
			'no_series' => 'Henüz dizi yok.',
			'read'      => 'Diziyi oku',
		),
		'uk' => array(
			'part_of'   => 'Частина %1$d з %2$d у серії %3$s',
			'prev'      => 'Попередня частина',
			'next'      => 'Наступна частина',
			'parts_nav' => 'Частини серії',
			'parts'     => 'Частин: %d',
			'part_one'  => '1 частина',
			'series'    => 'Серія',
			'no_parts'  => 'У цій серії ще немає частин.',
			'no_series' => 'Серій ще немає.',
			'read'      => 'Читати серію',
		),
		'vi' => array(
			'part_of'   => 'Phần %1$d trên %2$d của loạt %3$s',
			'prev'      => 'Phần trước',
			'next'      => 'Phần sau',
			'parts_nav' => 'Các phần của loạt',
			'parts'     => '%d phần',
			'part_one'  => '1 phần',
			'series'    => 'Loạt bài',
			'no_parts'  => 'Loạt này chưa có phần nào.',
			'no_series' => 'Chưa có loạt bài nào.',
			'read'      => 'Đọc loạt bài',
		),
		'zh' => array(
			'part_of'   => '《%3$s》系列 第 %1$d 篇，共 %2$d 篇',
			'prev'      => '上一篇',
			'next'      => '下一篇',
			'parts_nav' => '系列各篇',
			'parts'     => '共 %d 篇',
			'part_one'  => '共 1 篇',
			'series'    => '系列',
			'no_parts'  => '这个系列还没有篇章。',
			'no_series' => '还没有系列。',
			'read'      => '阅读系列',
		),
	);

	/* The table stands before the filter runs, so a filter that asks for the
	   words gets the table and not a loop. */
	$list = $base;

	$asked  = apply_filters( 'change_series_words', $base );
	$result = array();

	foreach ( (array) $asked as $code => $one ) {
		$code = sanitize_key( (string) $code );

		if ( '' === $code || ! is_array( $one ) || ! isset( $one['series'] ) ) {
			continue;
		}

		$result[ $code ] = array_map( 'strval', $one );
	}

	if ( array() !== $result ) {
		$list = $result;
	}

	return $list;
}

/**
 * The language of the desk, as the words of the series read it.
 *
 * The setting of change-editorial wins. Without it, English or Hungarian, as
 * the desk tools read. A language the table does not hold reads in English.
 */
function desk_lang(): string {
	$code = function_exists( 'change_paper_language' ) ? sanitize_key( (string) change_paper_language() ) : '';

	if ( '' === $code ) {
		$code = is_english() ? 'en' : 'hu';
	}

	$list = words();

	return isset( $list[ $code ] ) ? $code : 'en';
}

/**
 * The direction of the language of the desk: rtl for Arabic, Persian and
 * Hebrew, ltr for the others.
 */
function desk_dir(): string {
	return in_array( desk_lang(), array( 'ar', 'fa', 'he' ), true ) ? 'rtl' : 'ltr';
}

/**
 * One word of the box or the page, in the language of the desk.
 *
 * @param string $key  The key of the word.
 * @param mixed  ...$args The values of the word, when it holds %1$s and more.
 */
function phrase( string $key, ...$args ): string {
	$list = words();
	$code = desk_lang();
	$line = (string) ( $list[ $code ][ $key ] ?? ( $list['en'][ $key ] ?? '' ) );

	return array() === $args ? $line : vsprintf( $line, $args );
}

/**
 * How many parts: "3 parts", or "1 part".
 *
 * @param int $count How many parts.
 */
function parts_text( int $count ): string {
	return 1 === $count ? phrase( 'part_one' ) : sprintf( phrase( 'parts' ), $count );
}

/**
 * The words of the box and the page in the language of the desk, as attributes
 * of the element: lang="de" dir="ltr".
 */
function lang_attrs(): string {
	return ' lang="' . esc_attr( desk_lang() ) . '" dir="' . esc_attr( desk_dir() ) . '"';
}
