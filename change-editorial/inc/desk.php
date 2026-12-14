<?php
/**
 * The desk of the paper inside WordPress.
 *
 * The menu is "Cikkek · Articles", because that is what the desk calls a
 * story. Under it sit the screens of one issue: the review queue, the front
 * page plan, the sections, the pages of the paper, the team and the log.
 *
 * @package ChangePaper
 */

declare( strict_types = 1 );

namespace ChangeEditorial;

defined( 'ABSPATH' ) || exit;

/** The screen hooks of the desk, for the sheet of the desk. */
const DESK_SCREENS = 'change_desk_screens';

/**
 * The name of a story in the desk. WordPress calls it a post; this paper calls
 * it a story, so the screens of the desk say so too.
 */
function desk_labels(): void {
	$post = get_post_type_object( 'post' );

	if ( ! $post instanceof \WP_Post_Type ) {
		return;
	}

	$name = desk_t( 'Cikk', 'Article' );
	$many = desk_t( 'Cikkek', 'Articles' );

	$post->labels->name               = $many;
	$post->labels->menu_name          = $many;
	$post->labels->singular_name      = $name;
	$post->labels->add_new            = desk_t( 'Új cikk', 'New article' );
	$post->labels->add_new_item       = desk_t( 'Új cikk', 'Add an article' );
	$post->labels->edit_item          = desk_t( 'Cikk szerkesztése', 'Edit the article' );
	$post->labels->new_item           = desk_t( 'Új cikk', 'New article' );
	$post->labels->view_item          = desk_t( 'Cikk megtekintése', 'See the article' );
	$post->labels->search_items       = desk_t( 'Cikk keresése', 'Search articles' );
	$post->labels->not_found          = desk_t( 'Nincs cikk', 'No article yet' );
	$post->labels->not_found_in_trash = desk_t( 'Nincs cikk a kukában', 'No article in the bin' );
	$post->labels->all_items          = desk_t( 'Minden cikk', 'All articles' );
}
add_action( 'init', __NAMESPACE__ . '\desk_labels', 20 );

/**
 * The stories that wait for review inside the scope of a user.
 *
 * @param int $limit How many.
 *
 * @return array<int, \WP_Post>
 */
function review_queue( int $limit = 100 ): array {
	$user  = wp_get_current_user();
	$query = new \WP_Query(
		array(
			'post_type'      => 'post',
			'post_status'    => 'pending',
			'posts_per_page' => $limit,
			'no_found_rows'  => true,
			'orderby'        => 'modified',
			'order'          => 'ASC',
		)
	);

	$out = array();

	foreach ( $query->posts as $post ) {
		if ( $post instanceof \WP_Post && approval_scope( $post, $user ) ) {
			$out[] = $post;
		}
	}

	return $out;
}

/**
 * The stories an editor may see: their own, their writers' and their sections.
 *
 * @param \WP_User $user The user.
 *
 * @return array<int, int> Author ids to keep, or an empty array for "everyone".
 */
function scope_authors( \WP_User $user ): array {
	if ( is_chief( $user ) ) {
		return array();
	}

	if ( ! user_can( $user, 'change_approve' ) ) {
		return array( (int) $user->ID );
	}

	$ids   = writers_of( (int) $user->ID );
	$ids[] = (int) $user->ID;
	$ids   = array_values( array_unique( array_map( 'intval', $ids ) ) );

	return $ids;
}

/**
 * The menu of the desk, under the Articles menu.
 */
function desk_menu(): void {
	global $menu, $submenu;

	/* The story menu keeps its place, and it gets the name of the desk. */
	foreach ( $menu as $index => $item ) {
		if ( 'edit.php' === ( $item[2] ?? '' ) ) {
			$menu[ $index ][0] = desk_t( 'Cikkek', 'Articles' );
		}
	}

	if ( isset( $submenu['edit.php'] ) ) {
		foreach ( $submenu['edit.php'] as $index => $item ) {
			if ( 'edit.php' === ( $item[2] ?? '' ) ) {
				$submenu['edit.php'][ $index ][0] = desk_t( 'Mind', 'All' );
			}

			if ( 'post-new.php' === ( $item[2] ?? '' ) ) {
				$submenu['edit.php'][ $index ][0] = desk_t( 'Új cikk', 'Add a story' );
			}
		}
	}

	$queue = count( review_queue() );
	$title = desk_t( 'Jóváhagyásra vár', 'Waiting for review' );

	if ( $queue > 0 ) {
		$title .= ' <span class="update-plugins count-' . $queue . '"><span class="update-count">' . $queue . '</span></span>';
	}

	$hooks   = array();
	/* The queue belongs to the people who may approve a story. */
	$hooks[] = add_submenu_page( 'edit.php', desk_t( 'Jóváhagyásra vár', 'Waiting for review' ), $title, 'change_approve', 'paper-review', __NAMESPACE__ . '\screen_review' );
	$hooks[] = add_submenu_page( 'edit.php', desk_t( 'Címlap terv', 'Front page plan' ), desk_t( 'Címlap terv', 'Front page plan' ), 'change_plan', 'paper-plan', __NAMESPACE__ . '\screen_plan' );
	$hooks[] = add_submenu_page( 'edit.php', desk_t( 'Rovatok', 'Sections' ), desk_t( 'Rovatok', 'Sections' ), 'manage_categories', 'paper-sections', __NAMESPACE__ . '\screen_sections' );
	$hooks[] = add_submenu_page( 'edit.php', desk_t( 'A lap oldalai', 'Paper pages' ), desk_t( 'A lap oldalai', 'Paper pages' ), 'edit_pages', 'paper-pages', __NAMESPACE__ . '\screen_pages' );
	$hooks[] = add_submenu_page( 'edit.php', desk_t( 'Csapat', 'Team' ), desk_t( 'Csapat', 'Team' ), 'change_team', 'paper-team', __NAMESPACE__ . '\screen_team' );
	$hooks[] = add_submenu_page( 'edit.php', desk_t( 'Napló', 'Log' ), desk_t( 'Napló', 'Log' ), 'change_approve', 'paper-log', __NAMESPACE__ . '\screen_log' );

	if ( get_option( DESK_SCREENS, array() ) !== $hooks ) {
		update_option( DESK_SCREENS, $hooks, false );
	}
}
add_action( 'admin_menu', __NAMESPACE__ . '\desk_menu', 11 );

/**
 * The sheet of the desk, on the screens of the desk only.
 *
 * @param string $hook The screen.
 */
function desk_assets( string $hook ): void {
	$screens = (array) get_option( DESK_SCREENS, array() );
	$screen  = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
	$ids     = array( 'edit-post', 'post', 'edit-podcast', 'podcast', 'edit-change_ad', 'change_ad' );

	if ( ! in_array( $hook, $screens, true ) && ( ! $screen instanceof \WP_Screen || ! in_array( $screen->id, $ids, true ) ) ) {
		return;
	}

	wp_enqueue_style(
		'change-desk',
		asset( 'css/backoffice.css' ),
		array(),
		(string) wp_get_theme()->get( 'Version' )
	);
}
add_action( 'admin_enqueue_scripts', __NAMESPACE__ . '\desk_assets' );

/**
 * The desk sees its own stories. A section editor sees the stories of their
 * writers by default, and everything with a switch.
 *
 * @param \WP_Query $query The query.
 */
function scope_query( \WP_Query $query ): void {
	if ( ! is_admin() || ! $query->is_main_query() || 'post' !== ( $query->get( 'post_type' ) ?: 'post' ) ) {
		return;
	}

	$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

	if ( ! $screen instanceof \WP_Screen || 'edit-post' !== $screen->id ) {
		return;
	}

	$user = wp_get_current_user();
	$all  = isset( $_GET['scope'] ) && 'all' === sanitize_key( (string) $_GET['scope'] );

	/* The desk of an editor: their own writers, and the stories of their own
	 * sections. A filter for one person narrows that; it never widens it. */
	$authors = array();
	$terms   = array();

	if ( ! ( $all && user_can( $user, 'change_approve' ) ) ) {
		$authors = scope_authors( $user );

		if ( ! is_chief( $user ) && user_can( $user, 'change_approve' ) ) {
			$terms = section_term_ids( $user );
		}
	}

	$only_author = isset( $_GET['change_author'] ) ? (int) $_GET['change_author'] : 0;
	$only_editor = isset( $_GET['change_editor'] ) ? (int) $_GET['change_editor'] : 0;

	if ( $only_author > 0 || $only_editor > 0 ) {
		$only = $only_editor > 0 ? writers_of( $only_editor ) : array( $only_author );

		if ( $only_author > 0 && $only_editor > 0 ) {
			$only = array_values( array_intersect( $only, array( $only_author ) ) );
		}

		if ( ! is_chief( $user ) || $all ) {
			$authors = array() === $authors ? $only : array_values( array_intersect( $authors, $only ) );
		} else {
			$authors = $only;
		}

		$terms = array();

		/* A person outside the scope of the desk: no row at all. A post
		 * without a writer (the demo stories) must not answer it either. */
		if ( array() === $authors ) {
			$authors = array( -1 );
		}
	}

	if ( array() !== $authors ) {
		$query->set( 'change_scope_authors', $authors );
	}

	if ( array() !== $terms ) {
		$query->set( 'change_scope_terms', $terms );
	}

	$stage = isset( $_GET['change_stage'] ) ? sanitize_key( (string) $_GET['change_stage'] ) : '';

	if ( '' !== $stage ) {
		$map = array(
			'draft'     => 'draft',
			'review'    => 'pending',
			'published' => 'publish',
			'scheduled' => 'future',
		);

		if ( isset( $map[ $stage ] ) ) {
			$query->set( 'post_status', $map[ $stage ] );
		} elseif ( in_array( $stage, array( 'approved', 'returned', 'editing' ), true ) ) {
			$query->set( 'post_status', 'draft' );
			$query->set(
				'meta_query',
				array(
					array(
						'key'   => META_STAGE,
						'value' => $stage,
					),
				)
			);
		}
	}

	$section = isset( $_GET['change_section'] ) ? (int) $_GET['change_section'] : 0;

	if ( $section > 0 ) {
		$query->set( 'cat', $section );
	}
}
add_action( 'pre_get_posts', __NAMESPACE__ . '\scope_query' );

/**
 * The sections of an editor, as term ids.
 *
 * @param \WP_User $user The user.
 *
 * @return array<int, int>
 */
function section_term_ids( \WP_User $user ): array {
	$ids = array();

	foreach ( user_sections( (int) $user->ID ) as $slug ) {
		$term = get_category_by_slug( (string) $slug );

		if ( $term instanceof \WP_Term ) {
			$ids[] = (int) $term->term_id;
		}
	}

	return array_values( array_unique( $ids ) );
}

/**
 * The scope of the desk on the story list: the writers of the editor, or the
 * sections of the editor.
 *
 * @param string    $where The condition WordPress built.
 * @param \WP_Query $query The query.
 *
 * @return string
 */
function scope_where( $where, $query ): string {
	if ( ! $query instanceof \WP_Query ) {
		return (string) $where;
	}

	$authors = (array) $query->get( 'change_scope_authors', array() );
	$terms   = (array) $query->get( 'change_scope_terms', array() );

	if ( array() === $authors && array() === $terms ) {
		return (string) $where;
	}

	global $wpdb;

	$parts = array();

	if ( array() !== $authors ) {
		$ids     = implode( ',', array_map( 'intval', $authors ) );
		$parts[] = $wpdb->posts . '.post_author IN (' . $ids . ')';
	}

	if ( array() !== $terms ) {
		$ids     = implode( ',', array_map( 'intval', $terms ) );
		$parts[] = $wpdb->posts . '.ID IN ( SELECT tr.object_id FROM ' . $wpdb->term_relationships . ' tr'
			. ' INNER JOIN ' . $wpdb->term_taxonomy . ' tt ON tt.term_taxonomy_id = tr.term_taxonomy_id'
			. " WHERE tt.taxonomy = 'category' AND tt.term_id IN (" . $ids . ') )';
	}

	return $where . ' AND ( ' . implode( ' OR ', $parts ) . ' )';
}
add_filter( 'posts_where', __NAMESPACE__ . '\scope_where', 10, 2 );

/**
 * The table in which the counter of the paper keeps its hits.
 *
 * The desk does not count a view by itself. It reads the numbers of the
 * plugin that counts the readers, and shows a dash when it is not on the site.
 */
function views_table(): string {
	global $wpdb;

	return $wpdb->prefix . 'statistics_pages';
}

/**
 * Does the paper have a counter?
 *
 * The answer is asked once for the whole screen, not once for every row.
 */
function views_ready(): bool {
	static $ready = null;

	if ( null !== $ready ) {
		return $ready;
	}

	global $wpdb;

	$table = views_table();

	$ready = defined( 'WP_STATISTICS_VERSION' )
		&& $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) );

	return $ready;
}

/**
 * The views of the stories of one screen: the last day and the whole life.
 *
 * One query answers for the whole list, so the desk pays for the numbers once
 * and not once for every story.
 *
 * @param array<int, int> $post_ids The stories on the screen.
 *
 * @return array<int, array{day: int, all: int}>
 */
function views_of( array $post_ids ): array {
	$post_ids = array_values( array_unique( array_filter( array_map( 'intval', $post_ids ) ) ) );

	if ( array() === $post_ids || ! views_ready() ) {
		return array();
	}

	global $wpdb;

	$table = views_table();
	$in    = implode( ',', $post_ids );

	/* Every id in the list is an integer, so the list is safe in the query. */
	$rows = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT id, SUM(count) AS total, SUM(CASE WHEN date = %s THEN count ELSE 0 END) AS day
			 FROM {$table}
			 WHERE type = 'post' AND id IN ({$in})
			 GROUP BY id",
			current_time( 'Y-m-d' )
		),
		ARRAY_A
	);

	$out = array_fill_keys( $post_ids, array( 'day' => 0, 'all' => 0 ) );

	foreach ( (array) $rows as $row ) {
		$id = (int) $row['id'];

		if ( isset( $out[ $id ] ) ) {
			$out[ $id ] = array(
				'day' => (int) $row['day'],
				'all' => (int) $row['total'],
			);
		}
	}

	return $out;
}

/**
 * The views of the stories of the screen that is open.
 *
 * @return array<int, array{day: int, all: int}>
 */
function views_on_screen(): array {
	static $map = null;

	if ( null !== $map ) {
		return $map;
	}

	$ids = array();

	if ( isset( $GLOBALS['wp_query'] ) && $GLOBALS['wp_query'] instanceof \WP_Query ) {
		foreach ( $GLOBALS['wp_query']->posts as $row ) {
			if ( $row instanceof \WP_Post ) {
				$ids[] = (int) $row->ID;
			}
		}
	}

	$map = views_of( $ids );

	return $map;
}

/**
 * The columns of the story list.
 *
 * @param array<string, string> $columns Columns.
 *
 * @return array<string, string>
 */
function story_columns( array $columns ): array {
	/* The order of the desk: title, section, author, editor, stage, date,
	 * views, photo, lead. The checks of the desk come last. */
	$out = array();

	if ( isset( $columns['cb'] ) ) {
		$out['cb'] = $columns['cb'];
	}

	$out['title']          = desk_t( 'Cím', 'Title' );
	$out['change_section'] = desk_t( 'Rovat', 'Section' );
	$out['author']         = desk_t( 'Szerző', 'Author' );
	$out['change_editor']  = desk_t( 'Szerkesztő', 'Editor' );
	$out['change_stage']   = desk_t( 'Állapot', 'Stage' );
	$out['date']           = desk_t( 'Dátum', 'Date' );
	$out['change_views']   = desk_t( 'Megtekintés', 'Views' );
	$out['change_photo']   = desk_t( 'Fotó', 'Photo' );
	$out['change_lead']    = desk_t( 'Bevezető', 'Lead' );
	$out['change_checks']  = desk_t( 'Ellenőrzés', 'Checks' );

	return $out;
}
add_filter( 'manage_post_posts_columns', __NAMESPACE__ . '\story_columns' );

/**
 * The cells of the story list.
 *
 * @param string $column  Column.
 * @param int    $post_id Story.
 */
function story_cell( string $column, int $post_id ): void {
	$post = get_post( $post_id );

	if ( ! $post instanceof \WP_Post ) {
		return;
	}

	switch ( $column ) {
		case 'change_section':
			$term = first_topic( $post );
			echo $term instanceof \WP_Term
				? '<a href="' . esc_url( (string) get_category_link( $term ) ) . '">' . esc_html( $term->name ) . '</a>'
				: '<span class="change-muted">—</span>';
			break;

		case 'change_editor':
			$editor = editor_of( (int) $post->post_author );
			$who    = $editor > 0 ? get_userdata( $editor ) : null;
			echo $who instanceof \WP_User ? esc_html( $who->display_name ) : '<span class="change-muted">—</span>';
			break;

		case 'change_stage':
			$stage = stage( $post );
			echo '<span class="change-stage change-stage--' . esc_attr( $stage ) . '">' . esc_html( stage_label( $stage ) ) . '</span>';
			break;

		case 'change_views':
			/* Read-only. A story that nobody read today shows a zero, and a
			 * paper without a counter shows a dash. */
			if ( ! views_ready() ) {
				echo '<span class="change-muted" title="'
					. esc_attr( desk_t( 'Nincs számláló a lapon.', 'No counter on the paper yet.' ) )
					. '">—</span>';
				break;
			}

			$seen = views_on_screen();
			$hits = $seen[ $post_id ] ?? array( 'day' => 0, 'all' => 0 );

			echo '<span class="change-views" style="white-space:nowrap">'
				. '<span class="change-muted">' . esc_html( desk_t( 'ma', 'today' ) ) . '</span> <b>'
				. esc_html( number_format_i18n( $hits['day'] ) ) . '</b><br>'
				. '<span class="change-muted">' . esc_html( desk_t( 'összesen', 'total' ) ) . '</span> '
				. esc_html( number_format_i18n( $hits['all'] ) ) . '</span>';
			break;

		case 'change_photo':
			/* The same picture the page prints, so a demo photo with a short
			 * address is not a broken mark in the desk. */
			$image = image_of( $post );
			$thumb = (string) $image['url'];

			if ( '' === $thumb && has_post_thumbnail( $post ) ) {
				$thumb = (string) get_the_post_thumbnail_url( $post, 'thumbnail' );
			}

			echo '' !== $thumb
				? '<img src="' . esc_url( $thumb ) . '" alt="" width="48" height="32" style="object-fit:cover;border-radius:3px">'
				: '<span class="change-bad">✕</span>';
			break;

		case 'change_lead':
			$lead = trim( wp_strip_all_tags( (string) $post->post_excerpt ) );

			echo '' !== $lead
				? esc_html( wp_trim_words( $lead, 8 ) )
				: '<span class="change-warn">!</span>';
			break;

		case 'change_checks':
			$hard = 0;
			$soft = 0;

			foreach ( checks( $post ) as $check ) {
				if ( $check['ok'] ) {
					continue;
				}

				if ( $check['hard'] ) {
					$hard++;
				} else {
					$soft++;
				}
			}

			/* Red stops publication, amber only asks for a better story. */
			if ( 0 === $hard && 0 === $soft ) {
				echo '<span class="change-ok">✓</span>';
			} else {
				$class = $hard > 0 ? 'change-bad' : 'change-warn';
				echo '<span class="' . esc_attr( $class ) . '">' . esc_html( (string) ( $hard + $soft ) ) . '</span>';
			}
			break;
	}
}
add_action( 'manage_post_posts_custom_column', __NAMESPACE__ . '\story_cell', 10, 2 );

/**
 * The filters of the story list.
 *
 * @param string $type The post type on the screen.
 */
function story_filters( string $type ): void {
	if ( 'post' !== $type ) {
		return;
	}

	$user    = wp_get_current_user();
	$stage   = isset( $_GET['change_stage'] ) ? sanitize_key( (string) $_GET['change_stage'] ) : '';
	$section = isset( $_GET['change_section'] ) ? (int) $_GET['change_section'] : 0;
	$stages  = array( 'draft', 'editing', 'review', 'approved', 'returned', 'scheduled', 'published' );

	echo '<select name="change_stage" aria-label="' . esc_attr( desk_t( 'Állapot', 'Stage' ) ) . '"><option value="">' . esc_html( desk_t( 'Minden állapot', 'Every stage' ) ) . '</option>';

	foreach ( $stages as $one ) {
		echo '<option value="' . esc_attr( $one ) . '"' . selected( $stage, $one, false ) . '>'
			. esc_html( stage_label( $one ) ) . '</option>';
	}

	echo '</select>';

	echo '<select name="change_section"><option value="0">' . esc_html( desk_t( 'Minden rovat', 'Every section' ) ) . '</option>';

	foreach ( get_categories( array( 'hide_empty' => false ) ) as $term ) {
		if ( 'uncategorized' === $term->slug ) {
			continue;
		}

		echo '<option value="' . esc_attr( (string) $term->term_id ) . '"' . selected( $section, (int) $term->term_id, false ) . '>'
			. esc_html( $term->name ) . '</option>';
	}

	echo '</select>';

	/* The writer of the story. An editor picks one of their own people. */
	$author = isset( $_GET['change_author'] ) ? (int) $_GET['change_author'] : 0;
	$people = scope_authors( $user );

	echo '<select name="change_author"><option value="0">' . esc_html( desk_t( 'Minden szerző', 'Every author' ) ) . '</option>';

	foreach ( get_users( array( 'capability__in' => array( 'edit_posts' ), 'orderby' => 'display_name' ) ) as $one ) {
		if ( ! $one instanceof \WP_User || ( array() !== $people && ! in_array( (int) $one->ID, $people, true ) && ! is_chief( $user ) ) ) {
			continue;
		}

		echo '<option value="' . esc_attr( (string) $one->ID ) . '"' . selected( $author, (int) $one->ID, false ) . '>'
			. esc_html( $one->display_name ) . '</option>';
	}

	echo '</select>';

	/* The editor of the writer. */
	$editor = isset( $_GET['change_editor'] ) ? (int) $_GET['change_editor'] : 0;

	echo '<select name="change_editor"><option value="0">' . esc_html( desk_t( 'Minden szerkesztő', 'Every editor' ) ) . '</option>';

	foreach ( approvers() as $one ) {
		if ( ! $one instanceof \WP_User ) {
			continue;
		}

		echo '<option value="' . esc_attr( (string) $one->ID ) . '"' . selected( $editor, (int) $one->ID, false ) . '>'
			. esc_html( $one->display_name ) . '</option>';
	}

	echo '</select>';

	if ( isset( $_GET['scope'] ) && 'all' === sanitize_key( (string) $_GET['scope'] ) ) {
		echo '<input type="hidden" name="scope" value="all">';
	}

	$queue = count( review_queue() );

	if ( $queue > 0 ) {
		echo '<a class="button" href="' . esc_url( admin_url( 'edit.php?page=paper-review' ) ) . '">'
			. esc_html( desk_t( 'Jóváhagyásra vár: ', 'Waiting for review: ' ) . $queue ) . '</a>';
	}

	if ( user_can( $user, 'change_approve' ) && isset( $_GET['scope'] ) && 'all' === sanitize_key( (string) $_GET['scope'] ) ) {
		echo '<a class="button button-link" href="' . esc_url( admin_url( 'edit.php' ) ) . '">'
			. esc_html( desk_t( 'Csak a saját csapatom', 'Only my team' ) ) . '</a>';
	} elseif ( user_can( $user, 'change_approve' ) && ! is_chief( $user ) ) {
		echo '<a class="button button-link" href="' . esc_url( admin_url( 'edit.php?scope=all' ) ) . '">'
			. esc_html( desk_t( 'Mindenki cikke', 'Every story' ) ) . '</a>';
	}
}
add_action( 'restrict_manage_posts', __NAMESPACE__ . '\story_filters' );

/**
 * The quick actions of a story row.
 *
 * @param array<string, string> $actions Links.
 * @param \WP_Post              $post    Story.
 *
 * @return array<string, string>
 */
function story_actions( array $actions, \WP_Post $post ): array {
	if ( 'post' !== $post->post_type ) {
		return $actions;
	}

	$user  = wp_get_current_user();
	$stage = stage( $post );
	$back  = rawurlencode( admin_url( 'edit.php' ) );

	if ( can_approve( (int) $post->ID, $user ) && 'published' !== $stage ) {
		$actions['change_approve'] = '<a href="' . esc_url( action_url( 'approve', array( 'post' => $post->ID, 'back' => $back ) ) ) . '">'
			. esc_html( desk_t( 'Jóváhagy', 'Approve' ) ) . '</a>';
		$actions['change_return']  = '<a href="' . esc_url( admin_url( 'edit.php?page=paper-review&return=' . $post->ID ) ) . '">'
			. esc_html( desk_t( 'Visszaküld', 'Return' ) ) . '</a>';
	}

	if ( (int) $post->post_author === (int) $user->ID && in_array( $stage, array( 'draft', 'returned', 'editing' ), true ) ) {
		$actions['change_submit'] = '<a href="' . esc_url( action_url( 'submit', array( 'post' => $post->ID, 'back' => $back ) ) ) . '">'
			. esc_html( desk_t( 'Jóváhagyásra', 'Send for review' ) ) . '</a>';
	}

	if ( can_approve( (int) $post->ID, $user ) ) {
		$pinned = '1' === (string) get_post_meta( $post->ID, LEAD_META, true );
		$do     = $pinned ? 'unpin' : 'pin';

		$actions['change_pin'] = '<a href="' . esc_url( action_url( $do, array( 'post' => $post->ID, 'back' => $back ) ) ) . '">'
			. esc_html( $pinned ? desk_t( 'Kiemelés levétele', 'Unpin' ) : desk_t( 'Kiemelés', 'Pin to the front' ) ) . '</a>';
	}

	return $actions;
}
add_filter( 'post_row_actions', __NAMESPACE__ . '\story_actions', 10, 2 );

/**
 * The review screen: the queue, and the form to send a story back.
 */
function screen_review(): void {
	if ( ! current_user_can( 'edit_posts' ) ) {
		wp_die( esc_html( desk_t( 'Nincs jogod ehhez az oldalhoz.', 'You are not allowed to see this page.' ) ) );
	}

	$return = isset( $_GET['return'] ) ? (int) $_GET['return'] : 0;

	if ( $return > 0 ) {
		$post = get_post( $return );

		if ( $post instanceof \WP_Post && can_approve( $return ) ) {
			$back = admin_url( 'edit.php?page=paper-review' );
			?>
			<div class="wrap">
				<h1><?php echo esc_html( desk_t( 'Visszaküldés az írónak', 'Send the story back' ) ); ?></h1>
				<p><b><?php echo esc_html( get_the_title( $post ) ); ?></b></p>
				<form method="get" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="change_review">
					<input type="hidden" name="do" value="return">
					<input type="hidden" name="post" value="<?php echo esc_attr( (string) $post->ID ); ?>">
					<input type="hidden" name="back" value="<?php echo esc_attr( $back ); ?>">
					<?php wp_nonce_field( 'change_review' ); ?>
					<p>
						<label for="note"><b><?php echo esc_html( desk_t( 'Mit kell javítani?', 'What must change?' ) ); ?></b></label><br>
						<textarea name="note" id="note" rows="5" class="large-text" required></textarea>
					</p>
					<p>
						<button class="button button-primary" type="submit"><?php echo esc_html( desk_t( 'Visszaküld', 'Return' ) ); ?></button>
						<a class="button" href="<?php echo esc_url( admin_url( 'edit.php?page=paper-review' ) ); ?>"><?php echo esc_html( desk_t( 'Mégsem', 'Cancel' ) ); ?></a>
					</p>
				</form>
			</div>
			<?php
			return;
		}
	}

	$queue = review_queue();
	?>
	<div class="wrap change-desk">
		<h1><?php echo esc_html( desk_t( 'Jóváhagyásra vár', 'Waiting for review' ) ); ?></h1>
		<p class="description"><?php echo esc_html( desk_t( 'Csak azok a cikkek, amelyeket te hagyhatsz jóvá.', 'Only the stories you may approve.' ) ); ?></p>
		<?php if ( array() === $queue ) : ?>
			<p><?php echo esc_html( desk_t( 'Nincs jóváhagyásra váró cikk.', 'No story waits for review.' ) ); ?></p>
		<?php else : ?>
			<table class="widefat striped change-table" id="change-queue-table">
				<thead>
					<tr>
						<th><?php echo esc_html( desk_t( 'Cím', 'Title' ) ); ?></th>
						<th><?php echo esc_html( desk_t( 'Író', 'Writer' ) ); ?></th>
						<th><?php echo esc_html( desk_t( 'Rovat', 'Section' ) ); ?></th>
						<th><?php echo esc_html( desk_t( 'Ellenőrzés', 'Checks' ) ); ?></th>
						<th><?php echo esc_html( desk_t( 'Műveletek', 'Actions' ) ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $queue as $post ) : ?>
						<tr>
							<td data-label="<?php echo esc_attr( desk_t( 'Cím', 'Title' ) ); ?>">
								<a href="<?php echo esc_url( (string) get_edit_post_link( $post->ID ) ); ?>"><b><?php echo esc_html( get_the_title( $post ) ); ?></b></a>
								<?php if ( '' !== (string) $post->post_excerpt ) : ?>
									<br><span class="change-muted"><?php echo esc_html( wp_trim_words( (string) $post->post_excerpt, 16 ) ); ?></span>
								<?php endif; ?>
							</td>
							<td data-label="<?php echo esc_attr( desk_t( 'Író', 'Writer' ) ); ?>"><?php echo esc_html( (string) get_the_author_meta( 'display_name', (int) $post->post_author ) ); ?></td>
							<td data-label="<?php echo esc_attr( desk_t( 'Rovat', 'Section' ) ); ?>">
								<?php
								$term = first_topic( $post );
								echo $term instanceof \WP_Term ? esc_html( $term->name ) : '<span class="change-bad">—</span>';
								?>
							</td>
							<td data-label="<?php echo esc_attr( desk_t( 'Ellenőrzés', 'Checks' ) ); ?>">
								<?php
								foreach ( checks( $post ) as $check ) {
									$mark  = $check['ok'] ? '✓' : ( $check['hard'] ? '✕' : '!' );
									$class = $check['ok'] ? 'change-ok' : ( $check['hard'] ? 'change-bad' : 'change-warn' );
									echo '<span class="' . esc_attr( $class ) . '" title="' . esc_attr( $check['label'] ) . '">' . esc_html( $mark ) . '</span>';
								}
								?>
							</td>
							<td data-label="<?php echo esc_attr( desk_t( 'Műveletek', 'Actions' ) ); ?>" class="change-queue__actions">
								<a class="button button-primary" href="<?php echo esc_url( action_url( 'approve', array( 'post' => $post->ID, 'back' => rawurlencode( admin_url( 'edit.php?page=paper-review' ) ) ) ) ); ?>">
									<?php echo esc_html( desk_t( 'Jóváhagy', 'Approve' ) ); ?>
								</a>
								<a class="button" href="<?php echo esc_url( admin_url( 'edit.php?page=paper-review&return=' . $post->ID ) ); ?>">
									<?php echo esc_html( desk_t( 'Visszaküld', 'Return' ) ); ?>
								</a>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		<?php endif; ?>
	</div>
	<?php
}

/**
 * The front page plan of the day.
 */
function screen_plan(): void {
	if ( ! current_user_can( 'change_plan' ) ) {
		wp_die( esc_html( desk_t( 'Nincs jogod ehhez az oldalhoz.', 'You are not allowed to see this page.' ) ) );
	}

	$plan = front_plan();
	$list = new \WP_Query(
		array(
			'post_type'      => 'post',
			'post_status'    => array( 'publish', 'future', 'draft', 'pending' ),
			'posts_per_page' => 40,
			'no_found_rows'  => true,
		)
	);
	?>
	<div class="wrap change-desk">
		<h1><?php echo esc_html( desk_t( 'Címlap terv', 'Front page plan' ) ); ?></h1>
		<p class="description"><?php echo esc_html( desk_t( 'A fő cikk és a kis képek a címlapon. A terv addig él, amíg meg nem változtatod.', 'The main story and the small pictures on the front page. The plan holds until you change it.' ) ); ?></p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="change_plan">
			<?php wp_nonce_field( 'change_plan' ); ?>
			<table class="widefat change-table" id="change-plan-table">
				<thead>
					<tr>
						<th><?php echo esc_html( desk_t( 'Cikk', 'Story' ) ); ?></th>
						<th><?php echo esc_html( desk_t( 'Állapot', 'Stage' ) ); ?></th>
						<th><?php echo esc_html( desk_t( 'Fő cikk', 'Main' ) ); ?></th>
						<th><?php echo esc_html( desk_t( 'Kis kép', 'Thumbnail' ) ); ?></th>
						<th><?php echo esc_html( desk_t( 'Szemle', 'Review rail' ) ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $list->posts as $post ) : ?>
						<?php if ( ! $post instanceof \WP_Post ) : ?>
							<?php continue; ?>
						<?php endif; ?>
						<tr>
							<td data-label="<?php echo esc_attr( desk_t( 'Cikk', 'Story' ) ); ?>"><a href="<?php echo esc_url( (string) get_edit_post_link( $post->ID ) ); ?>"><?php echo esc_html( get_the_title( $post ) ); ?></a></td>
							<td data-label="<?php echo esc_attr( desk_t( 'Állapot', 'Stage' ) ); ?>"><span class="change-stage change-stage--<?php echo esc_attr( stage( $post ) ); ?>"><?php echo esc_html( stage_label( stage( $post ) ) ); ?></span></td>
							<td data-label="<?php echo esc_attr( desk_t( 'Fő cikk', 'Main' ) ); ?>"><input type="radio" name="main" value="<?php echo esc_attr( (string) $post->ID ); ?>" <?php checked( $plan['main'], (int) $post->ID ); ?>></td>
							<td data-label="<?php echo esc_attr( desk_t( 'Kis kép', 'Thumbnail' ) ); ?>"><input type="checkbox" name="thumbs[]" value="<?php echo esc_attr( (string) $post->ID ); ?>" <?php checked( in_array( (int) $post->ID, $plan['thumbs'], true ) ); ?>></td>
							<td data-label="<?php echo esc_attr( desk_t( 'Szemle', 'Review rail' ) ); ?>"><input type="checkbox" name="szemle[]" value="<?php echo esc_attr( (string) $post->ID ); ?>" <?php checked( in_array( (int) $post->ID, $plan['szemle'], true ) ); ?>></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
			<p>
				<button class="button button-primary" type="submit" name="change_plan_do" value="save"><?php echo esc_html( desk_t( 'Terv mentése', 'Save the plan' ) ); ?></button>
				<button class="button" type="submit" name="change_plan_do" value="publish" onclick="return confirm('<?php echo esc_js( desk_t( 'A tervben szereplő cikkek megjelennek most. Biztos?', 'The planned stories go on the page now. Sure?' ) ); ?>')">
					<?php echo esc_html( desk_t( 'A mai szám megjelenik', 'Publish the issue' ) ); ?>
				</button>
			</p>
		</form>
	</div>
	<?php
}

/**
 * The sections screen.
 */
function screen_sections(): void {
	if ( ! current_user_can( 'manage_categories' ) ) {
		wp_die( esc_html( desk_t( 'Nincs jogod ehhez az oldalhoz.', 'You are not allowed to see this page.' ) ) );
	}

	$terms = get_categories( array( 'hide_empty' => false, 'orderby' => 'name' ) );
	?>
	<div class="wrap change-desk">
		<h1><?php echo esc_html( desk_t( 'Rovatok', 'Sections' ) ); ?></h1>
		<p class="description">
			<?php echo esc_html( desk_t( 'A rovat oldala a saját címén él, a cikkei alatta jelennek meg. A bevezetőt és a rovatvezetőt a rovat szerkesztésénél állítod be.', 'A section page lives on its own address, and its stories print under it. Set the intro and the section lead on the section screen.' ) ); ?>
		</p>
		<table class="widefat striped change-table">
			<thead>
				<tr>
					<th><?php echo esc_html( desk_t( 'Név', 'Name' ) ); ?></th>
					<th><?php echo esc_html( desk_t( 'Cím', 'Address' ) ); ?></th>
					<th><?php echo esc_html( desk_t( 'Bevezető', 'Intro' ) ); ?></th>
					<th><?php echo esc_html( desk_t( 'Sorrend', 'Order' ) ); ?></th>
					<th><?php echo esc_html( desk_t( 'Menü', 'Menu' ) ); ?></th>
					<th><?php echo esc_html( desk_t( 'Cikkek', 'Stories' ) ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $terms as $term ) : ?>
					<?php
					$meta = section_meta( (int) $term->term_id );
					$edit = admin_url( 'term.php?taxonomy=category&tag_ID=' . $term->term_id );
					?>
					<tr>
						<td><a href="<?php echo esc_url( $edit ); ?>"><b><?php echo esc_html( $term->name ); ?></b></a></td>
						<td><a href="<?php echo esc_url( (string) get_category_link( $term ) ); ?>" target="_blank" rel="noopener">/<?php echo esc_html( $term->slug ); ?>/</a></td>
						<td><?php echo '' !== $meta['intro'] ? '<span class="change-ok">✓</span>' : '<span class="change-warn">!</span>'; ?></td>
						<td><?php echo esc_html( (string) $meta['order'] ); ?></td>
						<td><?php echo $meta['in_menu'] ? '<span class="change-ok">✓</span>' : '<span class="change-muted">—</span>'; ?></td>
						<td><?php echo esc_html( (string) $term->count ); ?></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		<p><a class="button" href="<?php echo esc_url( admin_url( 'edit-tags.php?taxonomy=category' ) ); ?>"><?php echo esc_html( desk_t( 'Rovat szerkesztése', 'Edit a section' ) ); ?></a></p>
	</div>
	<?php
}

/**
 * The editorial pages of the paper.
 */
function screen_pages(): void {
	if ( ! current_user_can( 'edit_pages' ) ) {
		wp_die( esc_html( desk_t( 'Nincs jogod ehhez az oldalhoz.', 'You are not allowed to see this page.' ) ) );
	}

	$missing = 0;

	foreach ( paper_pages() as $slug => $page ) {
		if ( ! page_exists( $slug ) ) {
			$missing++;
		}
	}
	?>
	<div class="wrap change-desk">
		<h1><?php echo esc_html( desk_t( 'A lap oldalai', 'Paper pages' ) ); ?></h1>
		<p class="description"><?php echo esc_html( desk_t( 'Az impresszum, az etika, az adatvédelem és a többi állandó oldal. Mindegyik a lap saját sablonját kapja.', 'The imprint, the ethics, the privacy and the other standing pages. Each one gets the paper\'s own template.' ) ); ?></p>
		<table class="widefat striped change-table">
			<thead>
				<tr>
					<th><?php echo esc_html( desk_t( 'Oldal', 'Page' ) ); ?></th>
					<th><?php echo esc_html( desk_t( 'Cím', 'Address' ) ); ?></th>
					<th><?php echo esc_html( desk_t( 'Állapot', 'State' ) ); ?></th>
					<th><?php echo esc_html( desk_t( 'Sablon', 'Template' ) ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( paper_pages() as $slug => $page ) : ?>
					<?php
					$found = get_page_by_path( $slug );
					$id    = $found instanceof \WP_Post ? (int) $found->ID : 0;
					?>
					<tr>
						<td>
							<?php if ( $id > 0 ) : ?>
								<a href="<?php echo esc_url( (string) get_edit_post_link( $id ) ); ?>"><b><?php echo esc_html( $page['title'] ); ?></b></a>
							<?php else : ?>
								<b><?php echo esc_html( $page['title'] ); ?></b>
							<?php endif; ?>
						</td>
						<td>/<?php echo esc_html( $slug ); ?>/</td>
						<td><?php echo $id > 0 ? '<span class="change-ok">✓</span>' : '<span class="change-bad">✕</span>'; ?></td>
						<td><?php echo $id > 0 ? esc_html( (string) get_post_meta( $id, '_wp_page_template', true ) ) : '—'; ?></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="change_pages">
			<?php wp_nonce_field( 'change_pages' ); ?>
			<p>
				<button class="button button-primary" type="submit"><?php echo esc_html( desk_t( 'A hiányzó oldalak létrehozása', 'Make the missing pages' ) ); ?></button>
				<span class="description"><?php echo esc_html( desk_t( 'Hiányzó oldal: ', 'Missing pages: ' ) . $missing ); ?></span>
			</p>
		</form>
	</div>
	<?php
}

/**
 * The team screen: who writes, who approves, who is the editor of whom.
 */
function screen_team(): void {
	if ( ! current_user_can( 'change_team' ) ) {
		wp_die( esc_html( desk_t( 'Nincs jogod ehhez az oldalhoz.', 'You are not allowed to see this page.' ) ) );
	}

	$users     = desk_users();
	$approvers = approvers();
	?>
	<div class="wrap change-desk">
		<h1><?php echo esc_html( desk_t( 'Csapat', 'Team' ) ); ?></h1>
		<p class="description"><?php echo esc_html( desk_t( 'Az író cikkét az a szerkesztő hagyja jóvá, akit itt beállítasz. Új embert a Felhasználók menüben vehetsz fel.', 'The editor set here approves the stories of the writer. Add a new person in the Users menu.' ) ); ?></p>
		<?php if ( array() === $users ) : ?>
			<p><?php echo esc_html( desk_t( 'Még nincs más munkatárs a lapnál. Az adminisztrátor minden cikket jóváhagy.', 'No other person works at the paper yet. The administrator approves every story.' ) ); ?></p>
		<?php endif; ?>
		<?php foreach ( $users as $user ) : ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="change-team-row">
				<input type="hidden" name="action" value="change_team">
				<input type="hidden" name="user" value="<?php echo esc_attr( (string) $user->ID ); ?>">
				<?php wp_nonce_field( 'change_team' ); ?>
				<table class="widefat change-table">
					<tbody>
						<tr>
							<td class="change-team__who" style="width:22%">
								<b><?php echo esc_html( $user->display_name ); ?></b><br>
								<span class="change-muted"><?php echo esc_html( $user->user_login ); ?></span>
							</td>
							<td class="change-team__role" style="width:18%"><?php echo esc_html( role_label( $user ) ); ?></td>
							<td style="width:28%">
								<label><?php echo esc_html( desk_t( 'Szerkesztője', 'Their editor' ) ); ?><br>
									<select name="editor">
										<option value="0"><?php echo esc_html( desk_t( '— nincs —', '— none —' ) ); ?></option>
										<?php foreach ( $approvers as $one ) : ?>
											<option value="<?php echo esc_attr( (string) $one->ID ); ?>" <?php selected( editor_of( (int) $user->ID ), (int) $one->ID ); ?>>
												<?php echo esc_html( $one->display_name ); ?>
											</option>
										<?php endforeach; ?>
									</select>
								</label>
							</td>
							<td style="width:22%">
								<label><?php echo esc_html( desk_t( 'Rovatai (vesszővel)', 'Sections (with commas)' ) ); ?><br>
									<input type="text" name="sections" value="<?php echo esc_attr( implode( ', ', user_sections( (int) $user->ID ) ) ); ?>" class="regular-text">
								</label>
							</td>
							<td>
								<button class="button" type="submit"><?php echo esc_html( desk_t( 'Mentés', 'Save' ) ); ?></button>
							</td>
						</tr>
					</tbody>
				</table>
			</form>
		<?php endforeach; ?>
	</div>
	<?php
}

/**
 * The log screen.
 */
function screen_log(): void {
	if ( ! current_user_can( 'change_approve' ) ) {
		wp_die( esc_html( desk_t( 'Nincs jogod ehhez az oldalhoz.', 'You are not allowed to see this page.' ) ) );
	}

	$log = get_option( LOG_OPTION, array() );
	$log = is_array( $log ) ? $log : array();
	?>
	<div class="wrap change-desk">
		<h1><?php echo esc_html( desk_t( 'Napló', 'Log' ) ); ?></h1>
		<p class="description"><?php echo esc_html( desk_t( 'Az utolsó 200 esemény: jóváhagyás, visszaküldés, megjelenés.', 'The last 200 events: approval, return, publishing.' ) ); ?></p>
		<table class="widefat striped change-table" id="change-log-table">
			<thead>
				<tr>
					<th><?php echo esc_html( desk_t( 'Mikor', 'When' ) ); ?></th>
					<th><?php echo esc_html( desk_t( 'Ki', 'Who' ) ); ?></th>
					<th><?php echo esc_html( desk_t( 'Mit', 'What' ) ); ?></th>
					<th><?php echo esc_html( desk_t( 'Cikk', 'Story' ) ); ?></th>
					<th><?php echo esc_html( desk_t( 'Megjegyzés', 'Note' ) ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php if ( array() === $log ) : ?>
					<tr><td colspan="5"><?php echo esc_html( desk_t( 'Még nincs esemény.', 'No event yet.' ) ); ?></td></tr>
				<?php endif; ?>
				<?php foreach ( $log as $line ) : ?>
					<tr>
						<td data-label="<?php echo esc_attr( desk_t( 'Mikor', 'When' ) ); ?>"><?php echo esc_html( wp_date( 'Y-m-d H:i', (int) ( $line['time'] ?? 0 ) ) ); ?></td>
						<td data-label="<?php echo esc_attr( desk_t( 'Ki', 'Who' ) ); ?>"><?php echo esc_html( (string) ( $line['user'] ?? '' ) ); ?></td>
						<td data-label="<?php echo esc_attr( desk_t( 'Mit', 'What' ) ); ?>"><?php echo esc_html( (string) ( $line['action'] ?? '' ) ); ?></td>
						<td data-label="<?php echo esc_attr( desk_t( 'Cikk', 'Story' ) ); ?>">
							<?php
							$id = (int) ( $line['post'] ?? 0 );
							echo $id > 0
								? '<a href="' . esc_url( (string) get_edit_post_link( $id ) ) . '">' . esc_html( (string) ( $line['title'] ?? '' ) ) . '</a>'
								: esc_html( (string) ( $line['title'] ?? '' ) );
							?>
						</td>
						<td data-label="<?php echo esc_attr( desk_t( 'Megjegyzés', 'Note' ) ); ?>"><?php echo esc_html( (string) ( $line['note'] ?? '' ) ); ?></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	</div>
	<?php
}

/**
 * Save the plan, and show the issue when the desk asks for it.
 */
function save_plan(): void {
	check_admin_referer( 'change_plan' );

	if ( ! current_user_can( 'change_plan' ) ) {
		wp_die( esc_html( desk_t( 'Nincs jogod ehhez.', 'You are not allowed to do this.' ) ) );
	}

	$main   = isset( $_POST['main'] ) ? (int) $_POST['main'] : 0;
	$thumbs = array();
	$szemle = array();

	foreach ( array( 'thumbs' => 'thumbs', 'szemle' => 'szemle' ) as $form => $key ) {
		if ( isset( $_POST[ $form ] ) && is_array( $_POST[ $form ] ) ) {
			foreach ( array_slice( (array) $_POST[ $form ], 0, 'thumbs' === $form ? 4 : 6 ) as $one ) {
				${$key}[] = (int) $one;
			}
		}
	}

	update_option(
		PLAN_OPTION,
		array(
			'main'   => $main,
			'thumbs' => array_values( array_filter( $thumbs ) ),
			'szemle' => array_values( array_filter( $szemle ) ),
		),
		false
	);

	if ( isset( $_POST['change_plan_do'] ) && 'publish' === sanitize_key( (string) $_POST['change_plan_do'] ) ) {
		$ids = array_merge( array( $main ), $thumbs, $szemle );

		foreach ( array_unique( array_filter( $ids ) ) as $id ) {
			if ( ! can_approve( (int) $id ) ) {
				continue;
			}

			$post = get_post( (int) $id );

			if ( ! $post instanceof \WP_Post || 'publish' === $post->post_status ) {
				continue;
			}

			$reasons = blocked_reasons( $post );

			if ( array() !== $reasons ) {
				continue;
			}

			wp_update_post(
				array(
					'ID'          => (int) $id,
					'post_status' => 'publish',
					'post_date'   => current_time( 'mysql' ),
				)
			);

			update_post_meta( (int) $id, META_STAGE, 'approved' );
			log_add( 'issue', (int) $id );
		}
	}

	log_add( 'plan', $main );

	$back = admin_url( 'edit.php?page=paper-plan' );
	wp_safe_redirect( add_query_arg( 'change_notice_saved', rawurlencode( desk_t( 'Mentve.', 'Saved.' ) ), $back ) );
	exit;
}
add_action( 'admin_post_change_plan', __NAMESPACE__ . '\save_plan' );

/**
 * The front page plan of the desk.
 *
 * @return array{main: int, thumbs: array<int, int>, szemle: array<int, int>}
 */
function front_plan(): array {
	$plan = get_option( PLAN_OPTION, array() );

	return array(
		'main'   => (int) ( $plan['main'] ?? 0 ),
		'thumbs' => array_map( 'intval', (array) ( $plan['thumbs'] ?? array() ) ),
		'szemle' => array_map( 'intval', (array) ( $plan['szemle'] ?? array() ) ),
	);
}

/**
 * The front page plan as stories, ready for a theme to print.
 *
 * Only a published story comes back. A draft, a story in the trash, or an
 * address that no longer exists stays out of the plan, so the front page
 * never shows a story the desk did not publish. The order of the desk holds.
 *
 * @return array{main: \WP_Post|null, thumbs: array<int, \WP_Post>, szemle: array<int, \WP_Post>}
 */
function front_plan_posts(): array {
	$plan = front_plan();

	$pick = static function ( array $ids ): array {
		$out = array();

		foreach ( $ids as $id ) {
			$post = (int) $id > 0 ? get_post( (int) $id ) : null;

			if ( $post instanceof \WP_Post && 'publish' === $post->post_status ) {
				$out[] = $post;
			}
		}

		return $out;
	};

	$main = $plan['main'] > 0 ? get_post( $plan['main'] ) : null;

	return array(
		'main'   => $main instanceof \WP_Post && 'publish' === $main->post_status ? $main : null,
		'thumbs' => $pick( $plan['thumbs'] ),
		'szemle' => $pick( $plan['szemle'] ),
	);
}

/**
 * Make the missing editorial pages.
 */
function create_pages_action(): void {
	check_admin_referer( 'change_pages' );

	if ( ! current_user_can( 'edit_pages' ) ) {
		wp_die( esc_html( desk_t( 'Nincs jogod ehhez.', 'You are not allowed to do this.' ) ) );
	}

	$made = create_missing_pages();

	$back = admin_url( 'edit.php?page=paper-pages' );
	wp_safe_redirect(
		add_query_arg(
			'change_notice_saved',
			rawurlencode( desk_t( 'Létrehozott oldalak: ', 'Pages made: ' ) . $made ),
			$back
		)
	);
	exit;
}
add_action( 'admin_post_change_pages', __NAMESPACE__ . '\create_pages_action' );

/**
 * Save the team row of one user.
 */
function save_team(): void {
	check_admin_referer( 'change_team' );

	if ( ! current_user_can( 'change_team' ) ) {
		wp_die( esc_html( desk_t( 'Nincs jogod ehhez.', 'You are not allowed to do this.' ) ) );
	}

	$id = isset( $_POST['user'] ) ? (int) $_POST['user'] : 0;

	if ( $id > 0 ) {
		$editor = isset( $_POST['editor'] ) ? (int) $_POST['editor'] : 0;
		update_user_meta( $id, META_EDITOR, $editor );

		$sections = array();

		if ( isset( $_POST['sections'] ) ) {
			foreach ( explode( ',', (string) wp_unslash( $_POST['sections'] ) ) as $slug ) {
				$slug = sanitize_title( trim( $slug ) );

				if ( '' !== $slug ) {
					$sections[] = $slug;
				}
			}
		}

		update_user_meta( $id, META_SECTIONS, array_values( array_unique( $sections ) ) );
		log_add( 'team', 0, (string) $id );
	}

	wp_safe_redirect( add_query_arg( 'change_notice_saved', rawurlencode( desk_t( 'Mentve.', 'Saved.' ) ), admin_url( 'edit.php?page=paper-team' ) ) );
	exit;
}
add_action( 'admin_post_change_team', __NAMESPACE__ . '\save_team' );
