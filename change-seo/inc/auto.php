<?php
/**
 * The automatic part: when a story goes live, its search fields are written by
 * the plugin. An editor who typed a value keeps it. An imported story, a story
 * from the bulk screen and a story from the REST interface get the same
 * treatment, because the fill runs on the WordPress save hooks.
 *
 * @package ChangeSeo
 */

declare( strict_types = 1 );

namespace ChangeSeo;

defined( 'ABSPATH' ) || exit;

/** Post meta: when the plugin filled the fields of the story. */
const META_AUTO = '_change_seo_auto';

/** The most characters of a search title. */
const MAX_TITLE = 60;

/** The most characters of a search description. */
const MAX_DESC = 160;

/** The fewest characters of a search description the desk aims at. */
const MIN_DESC = 70;

/**
 * Is the automatic fill on?
 */
function auto_on(): bool {
	return 1 === (int) setting( 'auto' );
}

/**
 * Cut a text at a word, under a length.
 *
 * @param string $text  The text.
 * @param int    $max   The most characters.
 * @param bool   $dots  Put a mark at the end of a cut text.
 */
function clip( string $text, int $max, bool $dots = true ): string {
	$text = trim( (string) preg_replace( '/\s+/u', ' ', $text ) );

	if ( mb_strlen( $text ) <= $max ) {
		return $text;
	}

	$cut = mb_substr( $text, 0, $max );
	$pos = mb_strrpos( $cut, ' ' );

	if ( false !== $pos && $pos > (int) ( $max * 0.6 ) ) {
		$cut = mb_substr( $cut, 0, $pos );
	}

	$cut = rtrim( $cut, " \t\n\r,;:.-–—·/&|!?" );

	return true === $dots ? $cut . '…' : $cut;
}

/**
 * The short words that never make a focus keyword.
 *
 * @return array<int, string>
 */
function stopwords(): array {
	static $words = null;

	if ( is_array( $words ) ) {
		return $words;
	}

	$words = array(
		'a', 'az', 'egy', 'és', 'hogy', 'de', 'nem', 'is', 'meg', 'már', 'csak',
		'mint', 'el', 'ki', 'be', 'fel', 'le', 'át', 'rá', 'van', 'volt',
		'lesz', 'lehet', 'kell', 'ez', 'ezt', 'azt', 'ezek', 'ezeket', 'mi', 'mit',
		'miért', 'hogyan', 'hol', 'mikor', 'kik', 'vagy', 'sem', 'mind',
		'nagyon', 'most', 'itt', 'ott', 'majd', 'úgy', 'így', 'pedig', 'mert',
		'ha', 'akkor', 'amikor', 'ami', 'aki', 'amely', 'után', 'előtt', 'között',
		'alatt', 'felett', 'szerint', 'miatt', 'óta', 'felé', 'körül',
		'the', 'a', 'an', 'and', 'or', 'but', 'of', 'in', 'on', 'at', 'to', 'for',
		'from', 'with', 'by', 'as', 'is', 'are', 'was', 'were', 'be', 'been',
		'being', 'it', 'its', 'this', 'that', 'these', 'those', 'he', 'she',
		'they', 'we', 'you', 'i', 'not', 'no', 'do', 'does', 'did', 'will',
		'would', 'can', 'could', 'should', 'may', 'might', 'has', 'have', 'had',
		'how', 'why', 'what', 'when', 'where', 'who', 'which', 'than', 'then',
		'so', 'if', 'into', 'over', 'under', 'after', 'before', 'about', 'up',
		'down', 'out', 'new', 'says', 'say', 'said', 'his', 'her', 'their', 'our',
		'your', 'my', 'amid', 'ahead', 'amid', 'per', 'via', 'amid',
	);

	$words = array_values( array_unique( $words ) );

	return $words;
}

/**
 * A focus keyword that is in the title, so the checklist can pass.
 *
 * The plugin takes a tag of the story, then a category name, then the first
 * words of the title. Every answer is a piece of the title.
 *
 * @param int    $post_id Story.
 * @param string $title   The title of the story.
 */
function keyword_for( int $post_id, string $title ): string {
	foreach ( array( 'post_tag', 'category' ) as $taxonomy ) {
		if ( ! taxonomy_exists( $taxonomy ) ) {
			continue;
		}

		$terms = get_the_terms( $post_id, $taxonomy );

		if ( ! is_array( $terms ) ) {
			continue;
		}

		foreach ( $terms as $term ) {
			$name = trim( wp_strip_all_tags( (string) $term->name ) );

			if ( '' === $name || mb_strlen( $name ) > 40 ) {
				continue;
			}

			if ( false !== mb_stripos( $title, $name ) ) {
				return $name;
			}
		}
	}

	$words = (array) preg_split( '/[^\p{L}\p{N}]+/u', $title, -1, PREG_SPLIT_NO_EMPTY );
	$words = array_values( array_filter( array_map( 'strval', $words ), 'strlen' ) );
	$stops = stopwords();

	foreach ( array( 3, 2, 1 ) as $count ) {
		$last = count( $words ) - $count;

		for ( $i = 0; $i <= $last; $i++ ) {
			$slice = array_slice( $words, $i, $count );
			$good  = true;

			foreach ( $slice as $word ) {
				if ( mb_strlen( $word ) < 3 || in_array( mb_strtolower( $word ), $stops, true ) ) {
					$good = false;
					break;
				}
			}

			if ( ! $good ) {
				continue;
			}

			$phrase = implode( ' ', $slice );

			if ( false !== mb_stripos( $title, $phrase ) ) {
				return $phrase;
			}
		}
	}

	return '';
}

/**
 * The search description of a story, built from the story itself.
 *
 * @param \WP_Post $post Story.
 */
function description_candidate( \WP_Post $post ): string {
	$title = trim( wp_strip_all_tags( (string) $post->post_title ) );
	$lead  = trim( wp_strip_all_tags( (string) $post->post_excerpt ) );
	$body  = plain_text( strip_shortcodes( (string) $post->post_content ) );

	if ( '' === $lead ) {
		$lead = first_text( strip_shortcodes( (string) $post->post_content ) );
	}

	$base = $lead;

	if ( mb_strlen( $base ) < MIN_DESC && '' !== $body ) {
		$base = (string) wp_trim_words( $body, 30, '…' );
	}

	if ( '' === $base ) {
		$base = trim( (string) setting( 'default_desc' ) );
	}

	if ( '' === $base ) {
		$base = trim( (string) get_bloginfo( 'description' ) );
	}

	if ( '' === $base ) {
		$base = $title;
	}

	/* A short text takes the title in front, so the description says what it is. */
	if ( mb_strlen( $base ) < MIN_DESC && '' !== $title && 0 !== mb_stripos( $base, $title ) ) {
		$base = $title . '. ' . $base;
	}

	return clip( $base, MAX_DESC );
}

/**
 * Write the empty search fields of one story.
 *
 * @param int  $post_id Story.
 * @param bool $force   Run even when the automatic switch is off.
 * @return bool Did the plugin write a value?
 */
function fill( int $post_id, bool $force = false ): bool {
	if ( ! $force && ! auto_on() ) {
		return false;
	}

	$post = get_post( $post_id );

	if ( ! $post instanceof \WP_Post ) {
		return false;
	}

	if ( ! in_array( $post->post_type, types(), true ) ) {
		return false;
	}

	if ( ! in_array( (string) $post->post_status, array( 'publish', 'future' ), true ) ) {
		return false;
	}

	$wrote = false;
	$title = trim( wp_strip_all_tags( (string) $post->post_title ) );

	/* The search title: the pattern, or a short title when the pattern is long. */
	if ( '' !== $title && '' === trim( (string) get_post_meta( $post_id, META_TITLE, true ) ) ) {
		$full  = pattern( $title );
		$value = mb_strlen( $full ) <= MAX_TITLE ? $full : clip( $title, MAX_TITLE, false );

		if ( '' !== $value ) {
			update_post_meta( $post_id, META_TITLE, $value );
			$wrote = true;
		}
	}

	/* The search description. */
	if ( '' === trim( (string) get_post_meta( $post_id, META_DESC, true ) ) ) {
		$value = clip( description_candidate( $post ), MAX_DESC );

		if ( '' !== $value ) {
			update_post_meta( $post_id, META_DESC, $value );
			$wrote = true;
		}
	}

	/* The focus keyword. */
	if ( 1 === (int) setting( 'auto_keyword' ) && '' !== $title
		&& '' === trim( (string) get_post_meta( $post_id, META_KEYWORD, true ) ) ) {
		$value = keyword_for( $post_id, $title );

		if ( '' !== $value ) {
			update_post_meta( $post_id, META_KEYWORD, $value );
			$wrote = true;
		}
	}

	/* The schema type. */
	if ( '' === trim( (string) get_post_meta( $post_id, META_SCHEMA, true ) ) ) {
		$type = 'page' === $post->post_type ? 'WebPage' : 'NewsArticle';

		if ( 'podcast' === $post->post_type ) {
			$type = 'Article';
		}

		update_post_meta( $post_id, META_SCHEMA, $type );
		$wrote = true;
	}

	/* The picture of the share card, when the story has its own. */
	if ( '' === trim( (string) get_post_meta( $post_id, META_OG_IMAGE, true ) ) ) {
		$own = '' !== trim( (string) get_post_meta( $post_id, '_change_image', true ) )
			|| (int) get_post_thumbnail_id( $post_id ) > 0;
		$url = $own ? image_for( $post_id ) : '';

		if ( '' !== $url ) {
			update_post_meta( $post_id, META_OG_IMAGE, $url );
			$wrote = true;
		}
	}

	/* The alt text of the picture, when only the picture is there. */
	if ( '' !== $title && '' === image_alt( $post_id ) ) {
		$own = '' !== trim( (string) get_post_meta( $post_id, '_change_image', true ) )
			|| (int) get_post_thumbnail_id( $post_id ) > 0;

		if ( $own ) {
			update_post_meta( $post_id, '_change_image_alt', $title );
			$wrote = true;
		}
	}

	if ( $wrote ) {
		update_post_meta( $post_id, META_AUTO, (string) time() );
	}

	return $wrote;
}

/**
 * The fill, on every save: a new story, an import, a bulk edit, the REST
 * interface. A value an editor typed stays.
 *
 * @param int      $post_id Story.
 * @param \WP_Post $post    Story.
 */
function on_save( int $post_id, \WP_Post $post ): void {
	unset( $post );

	if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
		return;
	}

	if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
		return;
	}

	fill( $post_id );
}
add_action( 'save_post', __NAMESPACE__ . '\\on_save', 99, 2 );

/**
 * A scheduled story that goes live moves without a save, so it is filled here.
 *
 * @param string   $new_status The new status.
 * @param string   $old_status The old status.
 * @param \WP_Post $post       Story.
 */
function on_transition( string $new_status, string $old_status, \WP_Post $post ): void {
	unset( $old_status );

	if ( ! in_array( $new_status, array( 'publish', 'future' ), true ) ) {
		return;
	}

	fill( (int) $post->ID );
}
add_action( 'transition_post_status', __NAMESPACE__ . '\\on_transition', 20, 3 );

/**
 * The stories and pages that carry a gap the fill can close.
 *
 * @return array<int, int>
 */
function gaps(): array {
	$ids = get_posts(
		array(
			'post_type'        => types(),
			'post_status'      => array( 'publish', 'future' ),
			'posts_per_page'   => -1,
			'fields'           => 'ids',
			'suppress_filters' => false,
			'meta_query'       => array(
				'relation' => 'OR',
				array(
					'key'     => META_DESC,
					'compare' => 'NOT EXISTS',
				),
				array(
					'key'     => META_DESC,
					'value'   => '',
					'compare' => '=',
				),
				array(
					'key'     => META_TITLE,
					'compare' => 'NOT EXISTS',
				),
				array(
					'key'     => META_TITLE,
					'value'   => '',
					'compare' => '=',
				),
			),
		)
	);

	return array_map( 'intval', (array) $ids );
}

/**
 * The button of the audit screen: fill every empty field of the site.
 */
function fill_all_handler(): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html( desk_t( 'Nincs jogod ehhez.', 'You are not allowed to do this.' ) ) );
	}

	check_admin_referer( 'change_seo_fill_all' );

	$ids   = gaps();
	$count = 0;

	foreach ( $ids as $id ) {
		if ( fill( (int) $id, true ) ) {
			$count++;
		}
	}

	update_option(
		'change_seo_last_fill',
		array(
			'time'  => time(),
			'count' => $count,
			'user'  => (int) get_current_user_id(),
		),
		false
	);

	wp_safe_redirect(
		add_query_arg(
			array(
				'page'   => 'paper-seo-audit',
				'filled' => $count,
			),
			admin_url( 'edit.php' )
		)
	);
	exit;
}
add_action( 'admin_post_change_seo_fill_all', __NAMESPACE__ . '\\fill_all_handler' );
