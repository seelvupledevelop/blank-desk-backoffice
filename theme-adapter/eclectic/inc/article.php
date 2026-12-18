<?php
/**
 * One story, in the paper's own page.
 *
 * The design stays: this file reads the paper's designed page, keeps its strip,
 * masthead, nav and footer byte for byte, and puts a new <main> between them —
 * the story on the left, a rail on the right, more stories below. Nothing of
 * the paper is redesigned here.
 *
 * @package ChangePaper
 */

declare( strict_types = 1 );

namespace ChangePaper;

defined( 'ABSPATH' ) || exit;

/** How many stories one "more" batch carries. */
const MORE_BATCH = 6;

/**
 * The date as the paper prints it.
 *
 * @param \WP_Post $post  Story.
 * @param string   $paper Paper slug.
 * @param string   $field Which date of the story.
 */
function article_date( \WP_Post $post, string $paper, string $field = 'post_date' ): string {
	$date = (string) ( $post->$field ?? $post->post_date );
	$day  = (string) mysql2date( 'j', $date );

	if ( is_english( $paper ) ) {
		return (string) mysql2date( 'j F Y', $date );
	}

	$months = array(
		1  => 'január',
		2  => 'február',
		3  => 'március',
		4  => 'április',
		5  => 'május',
		6  => 'június',
		7  => 'július',
		8  => 'augusztus',
		9  => 'szeptember',
		10 => 'október',
		11 => 'november',
		12 => 'december',
	);

	$month = $months[ (int) mysql2date( 'n', $date ) ] ?? '';

	return trim( mysql2date( 'Y.', $date ) . ' ' . $month . ' ' . $day . '.' );
}

/**
 * The words the article page prints.
 *
 * @param string $paper  Paper slug.
 * @param bool   $arabic Arabic view.
 * @return array<string, string>
 */
function article_words( string $paper, bool $arabic ): array {
	if ( $arabic ) {
		return array(
			'crumb'     => 'المسار',
			'here'      => 'مقال',
			'min'       => 'دقيقة قراءة',
			'wide'      => 'عرض واسع',
			'wideOff'   => 'عرض عادي',
			'moreTitle' => 'مقالات أخرى',
			'more'      => 'المزيد',
			'loading'   => 'جار التحميل…',
			'end'       => 'لا توجد مقالات أخرى.',
			'most'      => 'الأكثر قراءة',
			'reads'     => 'قراءة',
			'recent'    => 'قرأت مؤخرًا',
			'podcast'   => 'صوت الجريدة',
			'podLink'   => 'كل الحلقات',
			'noteLabel' => 'ملاحظة المحرر',
			'noteTitle' => 'التقليد والمسؤولية',
			'noteText'  => 'الجريدة تحتفظ بالقاعدة نفسها: الخبر يكتبه الواقع، والرأي يكتبه الاسم.',
			'noteLink'  => 'قراءة الملاحظة',
			'szemle'    => 'مراجعة',
			'empty'     => 'هذا المقال لم يكتمل بعد.',
			'items'     => 'مقال',
			'oneItem'   => 'مقال',
			'authorMore' => 'مقالات أخرى',
			'updated'   => 'محدّث',
			'sectionEmpty' => 'لا توجد مقالات في هذا القسم بعد.',
		);
	}

	if ( 'eclectic' === $paper ) {
		return array(
			'crumb'     => 'Breadcrumb',
			'here'      => 'Story',
			'min'       => 'min read',
			'wide'      => 'Wide view',
			'wideOff'   => 'Normal view',
			'moreTitle' => 'More stories',
			'more'      => 'More stories',
			'loading'   => 'Loading…',
			'end'       => 'No more stories.',
			'most'      => 'Most read',
			'reads'     => 'reads',
			'recent'    => 'Recently read',
			'podcast'   => 'The paper’s voice',
			'podLink'   => 'All episodes',
			'noteLabel' => 'Editor’s note',
			'noteTitle' => 'Tradition and responsibility',
			'noteText'  => 'For twenty-eight years the paper keeps the same rule: the facts write the news, the name writes the opinion. We live on our readers’ letters, and we do not hide it.',
			'noteLink'  => 'Read the note',
			'szemle'    => 'Review',
			'empty'     => 'This story is not written yet.',
			'items'     => 'stories',
			'oneItem'   => 'story',
			'authorMore' => 'more stories',
			'updated'   => 'Updated',
			'sectionEmpty' => 'No stories in this section yet.',
		);
	}

	if ( 'letterofpalms' === $paper ) {
		return array(
			'crumb'     => 'Breadcrumb',
			'here'      => 'Story',
			'min'       => 'min read',
			'wide'      => 'Wide view',
			'wideOff'   => 'Normal view',
			'moreTitle' => 'More stories',
			'more'      => 'More stories',
			'loading'   => 'Loading…',
			'end'       => 'No more stories.',
			'most'      => 'Most read',
			'reads'     => 'reads',
			'recent'    => 'Recently read',
			'podcast'   => 'The Palm Brief',
			'podLink'   => 'All episodes',
			'noteLabel' => 'Editor’s note',
			'noteTitle' => 'Water, counted tree by tree',
			'noteText'  => 'Every nursery we list reports its own water use. We print the number we were given, and who gave it.',
			'noteLink'  => 'Read the note',
			'szemle'    => 'Review',
			'empty'     => 'This story is not written yet.',
			'items'     => 'stories',
			'oneItem'   => 'story',
			'authorMore' => 'more stories',
			'updated'   => 'updated',
			'sectionEmpty' => 'No stories in this section yet.',
		);
	}

	return array(
		'crumb'     => 'Útvonal',
		'here'      => 'Cikk',
		'min'       => 'perc olvasás',
		'wide'      => 'Széles nézet',
		'wideOff'   => 'Normál nézet',
		'moreTitle' => 'További cikkek',
		'more'      => 'Több cikk',
		'loading'   => 'Betöltés…',
		'end'       => 'Nincs több cikk.',
		'most'      => 'Most olvasott',
		'reads'     => 'olvasás',
		'recent'    => 'Legutóbb olvasott',
		'podcast'   => 'A lap hangja',
		'podLink'   => 'Minden epizód',
		'noteLabel' => 'Szerkesztői jegyzet',
		'noteTitle' => 'Hagyomány és felelősség',
		'noteText'  => 'A lap huszonnyolc éve ugyanazt a szabályt tartja: a hírt a tény írja, a véleményt a név. Olvasóink leveleiből élünk, és ezt nem rejtjük el.',
		'noteLink'  => 'A jegyzet olvasása',
		'szemle'    => 'Szemle',
		'empty'     => 'Ez az írás még nem készült el.',
		'items'     => 'cikk',
		'oneItem'   => 'cikk',
		'authorMore' => 'további cikkei',
		'updated'   => 'Frissítve',
		'sectionEmpty' => 'Ebben a rovatban még nincs írás.',
	);
}

/**
 * The podcast rows of one paper: title, line under it, length, file.
 *
 * @param string $paper Paper slug.
 * @return array<int, array{title: string, meta: string, time: string, file: string}>
 */
function episodes( string $paper ): array {
	if ( 'eclectic' === $paper ) {
		return array(
			array(
				'title' => '10 December — the day’s five stories',
				'meta'  => '3 min · Réka Kovács',
				'time'  => '03:12',
				'file'  => 'episode-demo.mp3',
			),
			array(
				'title' => 'Who pays for the local news?',
				'meta'  => '42 min · Anna Székely',
				'time'  => '42:06',
				'file'  => 'napi-adas.mp3',
			),
		);
	}

	if ( 'letterofpalms' === $paper ) {
		return array(
			array(
				'title' => 'The Palm Brief — 9 December',
				'meta'  => '4 min · Aisha Rahman',
				'time'  => '04:05',
				'file'  => 'episode-demo.mp3',
			),
			array(
				'title' => 'Who pays for the shade?',
				'meta'  => '38 min · Omar Haddad',
				'time'  => '38:12',
				'file'  => 'napi-adas.mp3',
			),
		);
	}

	return array(
		array(
			'title' => 'December 8. — a nap öt híre',
			'meta'  => '3 perc · Kovács Réka',
			'time'  => '03:12',
			'file'  => 'episode-demo.mp3',
		),
		array(
			'title' => 'Ki fizet a helyi hírért?',
			'meta'  => '42 perc · Székely Anna',
			'time'  => '42:06',
			'file'  => 'napi-adas.mp3',
		),
	);
}

/**
 * The stories of one paper, newest first, without the current one and without
 * the empty ones.
 *
 * @param string $paper   Paper slug.
 * @param int    $exclude Story id to leave out.
 * @param int    $limit   How many to keep.
 * @param string $term    Topic slug, to keep one section only.
 * @return array<int, \WP_Post>
 */
function related( string $paper, int $exclude, int $limit = 200, string $term = '' ): array {
	$posts = stories( $paper );

	usort(
		$posts,
		static function ( \WP_Post $a, \WP_Post $b ): int {
			return strcmp( $b->post_date, $a->post_date );
		}
	);

	/* A section shows the stories of its sub-sections too. */
	$ids = '' === $term ? array() : section_ids( $term );

	$out = array();
	foreach ( $posts as $post ) {
		if ( $post->ID === $exclude ) {
			continue;
		}
		if ( '' === title_of( $post ) ) {
			continue;
		}
		if ( '' !== $term && array() !== $ids ) {
			$found = false;

			foreach ( get_the_category( $post->ID ) as $cat ) {
				if ( in_array( (int) $cat->term_id, $ids, true ) ) {
					$found = true;
					break;
				}
			}

			if ( ! $found ) {
				continue;
			}
		} elseif ( '' !== $term && ! has_term( $term, 'category', $post ) ) {
			continue;
		}
		$out[] = $post;
		if ( count( $out ) >= $limit ) {
			break;
		}
	}

	return $out;
}

/**
 * The most opened stories of one paper.
 *
 * @param string $paper   Paper slug.
 * @param int    $exclude Story id to leave out.
 * @param int    $limit   How many to keep.
 * @return array<int, \WP_Post>
 */
function most_read( string $paper, int $exclude, int $limit = 5 ): array {
	$posts = related( $paper, $exclude, 200 );

	usort(
		$posts,
		static function ( \WP_Post $a, \WP_Post $b ): int {
			$reads_a = change_story_reads( $a );
			$reads_b = change_story_reads( $b );

			if ( $reads_a !== $reads_b ) {
				return $reads_b <=> $reads_a;
			}

			return strcmp( $b->post_date, $a->post_date );
		}
	);

	return array_slice( $posts, 0, $limit );
}

/**
 * The head and the foot of a designed page, with its urls pointed at the site.
 *
 * @param string $page  Designed page.
 * @param string $paper Paper slug.
 * @return array{0: string, 1: string}
 */
function chrome( string $page, string $paper ): array {
	$open = strpos( $page, '<main' );
	$end  = strpos( $page, '</main>' );

	if ( false === $open || false === $end ) {
		return array( rewrite_urls( $page, $paper ), '' );
	}

	return array(
		rewrite_urls( substr( $page, 0, $open ), $paper ),
		rewrite_urls( substr( $page, $end + strlen( '</main>' ) ), $paper ),
	);
}

/**
 * A stylesheet url, from a path in the design folder or a full url.
 *
 * @param string $path Path or url.
 */
function css_url( string $path ): string {
	if ( preg_match( '#^https?://#', $path ) ) {
		return $path;
	}

	return asset( $path );
}

/**
 * The head of the article page: the paper's title, its type, one extra sheet.
 *
 * @param string $head  Head of the designed page.
 * @param string $paper Paper slug.
 * @param string $title Title of the page.
 */
function head_for( string $head, string $paper, string $title ): string {
	$title = trim( $title );
	$name  = paper_name( $paper );

	$head = (string) preg_replace_callback(
		'#<title>.*?</title>#s',
		static function () use ( $title, $name ): string {
			$line = '' === $title ? $name : $title . ' — ' . $name;

			return '<title>' . esc_html( $line ) . '</title>';
		},
		$head,
		1
	);

	$sheets = array();
	foreach ( array( 'css/base.css', paper_css( $paper ), 'css/post.css' ) as $path ) {
		if ( '' === $path ) {
			continue;
		}
		$url = css_url( $path );
		if ( false !== strpos( $head, basename( (string) wp_parse_url( $url, PHP_URL_PATH ) ) ) ) {
			continue;
		}
		$sheets[] = '<link rel="stylesheet" href="' . esc_url( $url ) . '">';
	}

	if ( array() !== $sheets && false !== strpos( $head, '</head>' ) ) {
		$head = str_replace( '</head>', implode( '', $sheets ) . '</head>', $head );
	}

	return $head;
}

/**
 * One block of the rail.
 *
 * @param string $title Heading.
 * @param string $inner Markup.
 */
function side_block( string $title, string $inner ): string {
	return '<section class="st-block"><h2 class="side__label">' . esc_html( $title ) . '</h2>' . $inner . '</section>';
}

/**
 * The section a story belongs to, or nothing. The paper's own name is already
 * in the breadcrumb, so it is not printed here a second time.
 *
 * @param \WP_Post $post Story.
 */
function kicker( \WP_Post $post ): string {
	$terms = get_the_category( $post->ID );

	if ( is_array( $terms ) ) {
		foreach ( $terms as $term ) {
			if ( 'uncategorized' !== $term->slug ) {
				return (string) $term->name;
			}
		}
	}

	return '';
}

/**
 * A short list of stories, the way the front page rail prints them.
 *
 * @param array<int, \WP_Post> $posts Stories.
 * @param string               $tail  Word under each title.
 */
function side_list( array $posts, string $tail ): string {
	if ( array() === $posts ) {
		return '<p class="side__empty">—</p>';
	}

	$items = array();
	foreach ( $posts as $post ) {
		$reads = change_story_reads( $post );
		$items[] = '<li><h3><a href="' . esc_url( (string) get_permalink( $post ) ) . '">' . esc_html( title_of( $post ) ) . '</a></h3>'
			. '<span class="when">' . esc_html( $reads . ' ' . $tail ) . '</span></li>';
	}

	return '<ul class="brief-list">' . implode( '', $items ) . '</ul>';
}

/**
 * The podcast block of the rail.
 *
 * @param array<string, string> $words Words.
 */
function podcast_block( array $words ): string {
	$rows   = array();
	$script = '';
	$desk   = podcast_episodes( 2 );

	if ( array() !== $desk ) {
		$rows   = array( podcast_rows( $desk ) );
		$script = '<script src="' . esc_url( asset( 'js/player.js' ) ) . '" defer></script>';
	}

	foreach ( array() !== $desk ? array() : episodes( paper() ) as $episode ) {
		$rows[] = '<div class="pod-cast__row">'
			. '<span class="pod-cast__play" aria-hidden="true"><i></i></span>'
			. '<span class="pod-cast__text"><b>' . esc_html( $episode['title'] ) . '</b>'
			. '<em>' . esc_html( $episode['meta'] ) . '</em></span>'
			. '<span class="pod-cast__time">' . esc_html( $episode['time'] ) . '</span>'
			. '<audio class="pod-audio" controls preload="none" src="' . esc_url( asset( 'assets/audio/' . $episode['file'] ) ) . '"></audio>'
			. '</div>';
	}

	return '<section class="st-block"><div class="pod-cast">'
		. '<div class="pod-cast__head"><h2>' . esc_html( $words['podcast'] ) . '</h2>'
		. '<a href="' . esc_url( home_url( '/' ) ) . '">' . esc_html( $words['podLink'] ) . '</a></div>'
		. '<div class="pod-cast__rows">' . implode( '', $rows ) . '</div>'
		. '</div></section>'
		. $script;
}

/**
 * The rail beside the story.
 *
 * @param \WP_Post              $post  Story.
 * @param string                $paper Paper slug.
 * @param array<string, string> $words Words.
 */
function side( \WP_Post $post, string $paper, array $words ): string {
	$note = '<div class="note"><div class="note__label">' . esc_html( $words['noteLabel'] ) . '</div>'
		. '<h3>' . esc_html( $words['noteTitle'] ) . '</h3>'
		. '<p>' . esc_html( $words['noteText'] ) . '</p>'
		. '<a href="' . esc_url( home_url( '/' ) ) . '">' . esc_html( $words['noteLink'] ) . '</a></div>';

	$most = most_read( $paper, $post->ID, 5 );

	return '<aside class="side side--post">'
		. rail_block( $paper, $words['szemle'], (int) $post->ID )
		. ( array() === $most ? '' : side_block( $words['most'], side_list( $most, $words['reads'] ) ) )
		. side_block( $words['recent'], '<ul class="brief-list" data-recent hidden></ul>' )
		. podcast_block( $words )
		. $note
		. '</aside>';
}

/**
 * The tool row under the lead image: reading time and the wide button.
 *
 * @param \WP_Post              $post  Story.
 * @param array<string, string> $words Words.
 */
function tools( \WP_Post $post, array $words ): string {
	$icon = '<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">'
		. '<path d="M9 4H4v5M15 4h5v5M20 15v5h-5M4 15v5h5" fill="none" stroke="currentColor" '
		. 'stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/></svg>';

	return '<div class="post__tools">'
		. '<span class="post__tools-min">' . esc_html( minutes( $post ) . ' ' . $words['min'] ) . '</span>'
		. '<button class="widebtn" type="button" data-wide="1" aria-pressed="false"'
		. ' data-label-on="' . esc_attr( $words['wideOff'] ) . '"'
		. ' data-label-off="' . esc_attr( $words['wide'] ) . '"'
		. ' aria-label="' . esc_attr( $words['wide'] ) . '">'
		. $icon . '<span class="widebtn__txt">' . esc_html( $words['wide'] ) . '</span></button>'
		. '</div>';
}

/**
 * One row of the "more stories" list, in the paper's list markup.
 *
 * @param array<int, \WP_Post>  $posts Stories.
 * @param array<string, string> $words Words.
 */
function more_rows( array $posts, array $words ): string {
	$rows = array();
	foreach ( $posts as $post ) {
		$title = title_of( $post );
		if ( '' === $title ) {
			continue;
		}
		$rows[] = '<li><span class="date">' . esc_html( mysql2date( 'm. d.', $post->post_date ) ) . '</span>'
			. '<h3><a href="' . esc_url( (string) get_permalink( $post ) ) . '">' . esc_html( $title ) . '</a></h3>'
			. '<span class="rubric">' . rubric_html( $post ) . '</span></li>';
	}

	return implode( '', $rows );
}

/**
 * The "more stories" block under the article. Its list carries the data the
 * script needs to bring the next batch by itself.
 *
 * @param \WP_Post              $post  Story.
 * @param string                $paper Paper slug.
 * @param array<string, string> $words Words.
 */
function more_block( \WP_Post $post, string $paper, array $words ): string {
	$batch = related( $paper, $post->ID, MORE_BATCH );
	$rows  = more_rows( $batch, $words );

	if ( '' === $rows ) {
		return '';
	}

	$data = ' data-ajax="' . esc_url( admin_url( 'admin-ajax.php' ) ) . '"'
		. ' data-paper="' . esc_attr( $paper ) . '"'
		. ' data-exclude="' . esc_attr( (string) $post->ID ) . '"'
		. ' data-offset="' . esc_attr( (string) count( $batch ) ) . '"'
		. ' data-more="' . esc_attr( $words['more'] ) . '"'
		. ' data-loading="' . esc_attr( $words['loading'] ) . '"'
		. ' data-end="' . esc_attr( $words['end'] ) . '"';

	return '<section class="post-more">'
		. '<h2 class="post-more__head">' . esc_html( $words['moreTitle'] ) . '</h2>'
		. '<ul class="rows post-more__list"' . $data . '>' . $rows . '</ul>'
		. '<p class="post-more__end"><button type="button" class="post-more__btn">' . esc_html( $words['more'] ) . '</button></p>'
		. '</section>';
}

/** Latin-script equivalents for localized writer names. */
function writer_latin_aliases() {
    return array(
        'Ελένη Παπαδάκη' => 'Eleni Papadakis',
        'Ιωάννα Ράλλη' => 'Ioanna Rallis',
        'Νίκος Βλάχος' => 'Nikos Vlahos',
        'Ірина Волкова' => 'Irina Volkova',
        'Дарья Соколова' => 'Daria Sokolova',
        'Дарія Соколова' => 'Daria Sokolova',
        'Ирина Волкова' => 'Irina Volkova',
        'Олег Марченко' => 'Oleg Marchenko',
        'איתן מור' => 'Eitan Mor',
        'נועה בן-עמי' => 'Noa Ben-Ami',
        'שירה קלדרון' => 'Shira Kalderon',
        'رضا کریمی' => 'Reza Karimi',
        'سارا احمدی' => 'Sara Ahmadi',
        'سلمى عزيز' => 'Salma Aziz',
        'عمر ناصر' => 'Omar Nasser',
        'ليلى حداد' => 'Layla Haddad',
        'مریم فراهانی' => 'Maryam Farahani',
        'パク・ジウ' => 'Ji-woo Park',
        'メイリン' => 'Mei Lin',
        '佐藤春人' => 'Haruto Sato',
        '佐藤晴人' => 'Haruto Sato',
        '朴智宇' => 'Ji-woo Park',
        '梅琳' => 'Mei Lin',
        '메이린' => 'Mei Lin',
        '박지우' => 'Ji-woo Park',
        '사토 하루토' => 'Haruto Sato',
    );
}

/** Character map for Greek, Cyrillic, Hebrew, Arabic and Persian names. */
function writer_latin_chars() {
    return array(
        /* Greek */
        'α' => 'a', 'β' => 'v', 'γ' => 'g', 'δ' => 'd', 'ε' => 'e', 'ζ' => 'z', 'η' => 'i',
        'θ' => 'th', 'ι' => 'i', 'κ' => 'k', 'λ' => 'l', 'μ' => 'm', 'ν' => 'n', 'ξ' => 'x',
        'ο' => 'o', 'π' => 'p', 'ρ' => 'r', 'σ' => 's', 'ς' => 's', 'τ' => 't', 'υ' => 'y',
        'φ' => 'f', 'χ' => 'ch', 'ψ' => 'ps', 'ω' => 'o', 'ά' => 'a', 'έ' => 'e', 'ή' => 'i',
        'ί' => 'i', 'ό' => 'o', 'ύ' => 'y', 'ώ' => 'o', 'ϊ' => 'i', 'ϋ' => 'y', 'ΐ' => 'i', 'ΰ' => 'y',
        /* Cyrillic */
        'а' => 'a', 'б' => 'b', 'в' => 'v', 'г' => 'g', 'д' => 'd', 'е' => 'e', 'ё' => 'yo',
        'ж' => 'zh', 'з' => 'z', 'и' => 'i', 'й' => 'y', 'к' => 'k', 'л' => 'l', 'м' => 'm',
        'н' => 'n', 'о' => 'o', 'п' => 'p', 'р' => 'r', 'с' => 's', 'т' => 't', 'у' => 'u',
        'ф' => 'f', 'х' => 'kh', 'ц' => 'ts', 'ч' => 'ch', 'ш' => 'sh', 'щ' => 'shch', 'ъ' => '',
        'ы' => 'y', 'ь' => '', 'э' => 'e', 'ю' => 'yu', 'я' => 'ya', 'і' => 'i', 'ї' => 'yi',
        'є' => 'ye', 'ґ' => 'g', 'ў' => 'u',
        /* Hebrew */
        'א' => 'a', 'ב' => 'b', 'ג' => 'g', 'ד' => 'd', 'ה' => 'h', 'ו' => 'v', 'ז' => 'z',
        'ח' => 'ch', 'ט' => 't', 'י' => 'y', 'כ' => 'k', 'ך' => 'k', 'ל' => 'l', 'מ' => 'm',
        'ם' => 'm', 'נ' => 'n', 'ן' => 'n', 'ס' => 's', 'ע' => 'a', 'פ' => 'p', 'ף' => 'f',
        'צ' => 'ts', 'ץ' => 'ts', 'ק' => 'k', 'ר' => 'r', 'ש' => 'sh', 'ת' => 't',
        /* Arabic and Persian */
        'ا' => 'a', 'أ' => 'a', 'إ' => 'a', 'آ' => 'a', 'ٱ' => 'a', 'ب' => 'b', 'پ' => 'p',
        'ت' => 't', 'ث' => 'th', 'ج' => 'j', 'چ' => 'ch', 'ح' => 'h', 'خ' => 'kh', 'د' => 'd',
        'ذ' => 'dh', 'ر' => 'r', 'ز' => 'z', 'ژ' => 'zh', 'س' => 's', 'ش' => 'sh', 'ص' => 's',
        'ض' => 'd', 'ط' => 't', 'ظ' => 'z', 'ع' => 'a', 'غ' => 'gh', 'ف' => 'f', 'ق' => 'q',
        'ک' => 'k', 'ك' => 'k', 'گ' => 'g', 'ل' => 'l', 'م' => 'm', 'ن' => 'n', 'و' => 'w',
        'ه' => 'h', 'ة' => 'h', 'ی' => 'y', 'ي' => 'y', 'ى' => 'a', 'ئ' => 'y', 'ء' => '',
        'ؤ' => 'w', 'ۀ' => 'h', 'ہ' => 'h', 'ٹ' => 't', 'ڈ' => 'd', 'ڑ' => 'r', 'ں' => 'n',
        'ے' => 'y',
    );
}

/** Convert a writer name to Latin script so its monogram is always A-Z. */
function writer_latin_name($name) {
    $name = trim(html_entity_decode((string) $name, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    if ($name === '') { return ''; }
    $name = preg_replace('/\p{Mn}+/u', '', $name);
    $name = preg_replace('/\s+/u', ' ', (string) $name);
    $aliases = writer_latin_aliases();
    if (isset($aliases[$name])) { return $aliases[$name]; }
    $map = writer_latin_chars();
    $lower = function_exists('mb_strtolower') ? mb_strtolower($name, 'UTF-8') : strtolower($name);
    $chars = preg_split('//u', $lower, -1, PREG_SPLIT_NO_EMPTY);
    if (!is_array($chars)) { return ''; }
    $out = '';
    foreach ($chars as $ch) {
        if (isset($map[$ch])) { $out .= $map[$ch]; continue; }
        if (preg_match('/[a-z0-9]/i', $ch)) { $out .= $ch; continue; }
        if ($ch === '-' || $ch === '.' || $ch === "'") { $out .= $ch; continue; }
        if (preg_match('/[\s・·]/u', $ch)) { $out .= ' '; continue; }
        if (function_exists('iconv')) {
            $fold = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $ch);
            if (is_string($fold)) { $out .= preg_replace('/[^a-z0-9\-]/i', '', $fold); }
        }
    }
    $out = preg_replace('/\s+/u', ' ', $out);
    return trim((string) $out);
}

/** First Latin letter of a writer-name word. */
function monogram_first($word) {
    $word = trim((string) $word, " \t\n\r\0\x0B.,;:!?\"'“”‘’()[]{}");
    if ($word === '') { return ''; }
    $char = function_exists('mb_substr') ? mb_substr($word, 0, 1, 'UTF-8') : substr($word, 0, 1);
    if (function_exists('iconv')) {
        $fold = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $char);
        if (is_string($fold) && $fold !== '') { $char = $fold; }
    }
    $char = preg_replace('/[^A-Z]/', '', strtoupper($char));
    return substr((string) $char, 0, 1);
}

/** Turn a writer name into a one- or two-letter Latin monogram. */
function writer_monogram($name) {
    $raw = trim(html_entity_decode((string) $name, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    if ($raw === '') { return ''; }
    if (preg_match('/^[A-Z]{2,3}$/', $raw)) { return $raw; }
    $latin = writer_latin_name($raw);
    if ($latin === '') { return 'W'; }
    $parts = preg_split('/[\s\x{00A0}]+/u', $latin, -1, PREG_SPLIT_NO_EMPTY);
    if (!$parts) { return 'W'; }
    $first = monogram_first($parts[0]);
    if (count($parts) === 1) {
        return $first !== '' ? $first : 'W';
    }
    $mono = $first . monogram_first($parts[count($parts) - 1]);
    $mono = preg_replace('/[^A-Z]/', '', $mono);
    return ($mono !== '' ? $mono : 'W');
}

/** Monogram badge plus hidden full name for accessible writer attribution. */
function writer_mono_html($name) {
    $name = trim((string) $name);
    if ($name === '') { return ''; }
    $mono = writer_monogram($name);
    return '<span class="writer-mono" title="' . esc_attr($name) . '" aria-hidden="true">' . esc_html($mono) . '</span><span class="screen-reader-text">' . esc_html($name) . '</span>';
}

/**
 * The other stories of the same author, under the story.
 *
 * @param \WP_Post              $post     Story.
 * @param string                $paper    Paper slug.
 * @param array<string, string> $words    Words.
 * @param array<int, int>       $skip     Stories already printed under the story.
 */
function author_more( \WP_Post $post, string $paper, array $words, array $skip = array() ): string {
	$author = (int) $post->post_author;

	if ( $author < 1 ) {
		return '';
	}

	$skip[] = (int) $post->ID;
	$posts  = array();

	foreach ( related( $paper, (int) $post->ID, 60 ) as $other ) {
		if ( in_array( (int) $other->ID, $skip, true ) ) {
			continue;
		}

		if ( (int) $other->post_author !== $author ) {
			continue;
		}

		$posts[] = $other;

		if ( count( $posts ) >= 4 ) {
			break;
		}
	}

	if ( array() === $posts ) {
		return '';
	}

	$name = trim( (string) get_the_author_meta( 'display_name', $author ) );
	$name = '' === $name ? paper_name( $paper ) : $name;
	$mono = writer_mono_html( $name );

	return '<section class="post-more post-more--author">'
		. '<h2 class="post-more__head">' . $mono . ' ' . esc_html( $words['authorMore'] ) . '</h2>'
		. '<ul class="rows post-more__list">' . more_rows( $posts, $words ) . '</ul>'
		. '</section>';
}

/**
 * The new <main>: the story on the left, the rail on the right, more below.
 *
 * @param \WP_Post              $post  Story.
 * @param string                $paper Paper slug.
 * @param array<string, string> $words Words.
 */
function article_main( \WP_Post $post, string $paper, array $words ): string {
	$title    = title_of( $post );
	$home     = home_url( '/' );
	$name     = paper_name( $paper );
	$date     = article_date( $post, $paper );
	$body     = trim( (string) $post->post_content );
	$excerpt  = trim( wp_strip_all_tags( (string) $post->post_excerpt ) );
	$html     = '<main class="st-main"><div class="wrap"><div class="post-front">';

	$html .= '<article class="post" data-here="1"'
		. ' data-url="' . esc_url( (string) get_permalink( $post ) ) . '"'
		. ' data-title="' . esc_attr( $title ) . '"'
		. ' data-date="' . esc_attr( $date ) . '">';

	$topic = first_topic( $post );

	$html .= '<nav class="post__crumb" aria-label="' . esc_attr( $words['crumb'] ) . '">'
		. '<a href="' . esc_url( $home ) . '">' . esc_html( $name ) . '</a><span>/</span>'
		. ( null === $topic
			? '<span>' . esc_html( $words['here'] ) . '</span>'
			: '<a href="' . esc_url( (string) get_category_link( $topic ) ) . '">' . esc_html( (string) $topic->name ) . '</a>' )
		. '</nav>';

	$section = kicker( $post );

	$html .= '<header class="post__head">';
	if ( '' !== $section ) {
		$html .= '<div class="post__kicker">' . esc_html( $section ) . '</div>';
	}

	if ( '' === $title ) {
		$html .= '<p class="post__empty">' . esc_html( $words['empty'] ) . '</p>';
	} else {
		$html .= '<h1 class="post__title">' . esc_html( $title ) . '</h1>';
	}

	if ( '' !== $excerpt ) {
		$html .= '<p class="post__stand">' . esc_html( $excerpt ) . '</p>';
	}

	$html .= '<div class="post__by"><span>' . esc_html( $date ) . '</span>'
		. '<span class="dot">·</span><span>' . esc_html( $name ) . '</span>';

	if ( mysql2date( 'Y-m-d', $post->post_modified ) !== mysql2date( 'Y-m-d', $post->post_date ) ) {
		$html .= '<span class="dot">·</span><span>' . esc_html( $words['updated'] . ': ' . article_date( $post, $paper, 'post_modified' ) ) . '</span>';
	}

	$html .= '</div>';
	$html .= '</header>';

	$html .= figure( $post );
	$html .= tools( $post, $words );
	$html .= share_row( $post, $paper );

	if ( '' !== $body ) {
		$raw = (string) apply_filters( 'the_content', $post->post_content );

		/* The account page of the readers plugin carries forms: the paper keeps
		 * its look, but a form is not a story text and kses would strip it. */
		$text = has_shortcode( (string) $post->post_content, 'change_readers_account' )
			? $raw
			: wp_kses_post( ad_in_article( $raw ) );

		/* The paywall: the opening of the story stays, the rest waits for a
		 * subscriber. The box under it takes the reader to the subscription. */
		if ( \ChangeReaders\paywall_locked( $post ) ) {
			$html .= '<div class="post__body post__body--wall">' . \ChangeReaders\paywall_cut( $text, \ChangeReaders\paywall_settings()['free'] ) . '</div>';
			$html .= \ChangeReaders\paywall_box( $post );
		} else {
			$html .= '<div class="post__body">' . $text . '</div>';
		}
	}

	$html .= '</article>';
	$html .= side( $post, $paper, $words );
	$html .= '</div>';
	$html .= more_block( $post, $paper, $words );

	$shown = array_map(
		static function ( \WP_Post $one ): int {
			return (int) $one->ID;
		},
		related( $paper, (int) $post->ID, MORE_BATCH )
	);

	$html .= author_more( $post, $paper, $words, $shown );
	$html .= '</div></main>';

	return $html;
}

/**
 * One story or one page, in the paper's own page.
 *
 * @param int $post_id Story id.
 */
function render_article( int $post_id ): void {
	$post = get_post( $post_id );

	if ( ! $post instanceof \WP_Post ) {
		wp_die( esc_html__( 'Story not found.', 'change-paper' ), '', array( 'response' => 404 ) );
	}

	if ( 'publish' !== $post->post_status && ! current_user_can( 'read_post', $post->ID ) ) {
		wp_die( esc_html__( 'Story not found.', 'change-paper' ), '', array( 'response' => 404 ) );
	}

	$paper  = paper();
	$arabic = 0 === strpos( strtolower( (string) get_post_meta( $post->ID, '_change_language', true ) ), 'ar' );
	$words  = article_words( $paper, $arabic );

	$page  = shell( $paper, 'post.html' );
	$parts = chrome( '' === $page ? shell( 'eklektika', 'index.html' ) : $page, $paper );

	if ( '' === $parts[0] ) {
		wp_die( esc_html__( 'The theme has no design for this paper.', 'change-paper' ), '', array( 'response' => 500 ) );
	}

	$scripts = '<script src="' . esc_url( asset( 'js/post.js' ) ) . '" defer></script>'
		. '<script src="' . esc_url( asset( 'js/more.js' ) ) . '" defer></script>';
	$head    = extra_assets( wire_nav( strip_live( head_for( $parts[0], $paper, title_of( $post ) ), $paper ) ) );
	$head    = str_replace( '</head>', share_tags( $post ) . '</head>', $head );
	$foot    = str_replace( '</body>', $scripts . '</body>', wire_links( $parts[1] ) );

	$body = article_main( $post, $paper, $words );

	echo extra_assets( $head . $body ) . $foot; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- designed page, every value escaped above.
}

/**
 * The next batch of stories, for the list under an article.
 */
function ajax_more(): void {
	$paper   = isset( $_GET['paper'] ) ? sanitize_key( wp_unslash( (string) $_GET['paper'] ) ) : '';
	$exclude = isset( $_GET['exclude'] ) ? absint( wp_unslash( (string) $_GET['exclude'] ) ) : 0;
	$offset  = isset( $_GET['offset'] ) ? absint( wp_unslash( (string) $_GET['offset'] ) ) : 0;
	$term    = isset( $_GET['term'] ) ? sanitize_key( wp_unslash( (string) $_GET['term'] ) ) : '';

	$papers = papers();
	if ( '' === $paper || ! isset( $papers[ $paper ] ) ) {
		$paper = paper();
	}

	$words = article_words( $paper, false );
	$all   = related( $paper, $exclude, 500, $term );

	/* The lead story and the cards of a section are already on the page. */
	$skip = isset( $_GET['skip'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['skip'] ) ) : '';
	$skip = array_filter( array_map( 'absint', explode( ',', $skip ) ) );

	if ( array() !== $skip ) {
		$all = array_values(
			array_filter(
				$all,
				static fn ( \WP_Post $one ): bool => ! in_array( (int) $one->ID, $skip, true )
			)
		);
	}

	$slice = array_slice( $all, $offset, MORE_BATCH );
	$rows  = more_rows( $slice, $words );

	wp_send_json(
		array(
			'html'  => $rows,
			'count' => count( $slice ),
			'done'  => array() === $slice || ( $offset + count( $slice ) ) >= count( $all ),
		)
	);
}

add_action( 'wp_ajax_change_more', __NAMESPACE__ . '\\ajax_more' );
add_action( 'wp_ajax_nopriv_change_more', __NAMESPACE__ . '\\ajax_more' );
