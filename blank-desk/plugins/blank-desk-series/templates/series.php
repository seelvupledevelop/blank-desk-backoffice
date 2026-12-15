<?php
/**
 * The page of one series: its picture, its name, its words and the parts in
 * reading order. The page stands alone, so it shows on any theme.
 *
 * @package ChangeSeries
 */

declare( strict_types = 1 );

namespace ChangeSeries;

defined( 'ABSPATH' ) || exit;

$change_series_term = get_queried_object();

if ( ! $change_series_term instanceof \WP_Term ) {
	wp_safe_redirect( home_url( '/' ) );
	exit;
}

$change_series_meta = term_fields( (int) $change_series_term->term_id );
$change_series_rows = parts( (int) $change_series_term->term_id );
$change_series_issue = function_exists( 'change_paper_issue_text' ) ? (string) change_paper_issue_text() : '';

assets();
?>
<!doctype html>
<html lang="<?php echo esc_attr( desk_lang() ); ?>" dir="<?php echo esc_attr( desk_dir() ); ?>">
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<?php wp_head(); ?>
</head>
<body <?php body_class( 'change-series-page-body' ); ?>>
<main class="change-series-page">
	<p class="change-series-page__back">
		<a href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php echo 'rtl' === desk_dir() ? '&rarr;' : '&larr;'; ?> <?php echo esc_html( get_bloginfo( 'name' ) ); ?></a>
	</p>

	<header class="change-series-page__head">
		<?php if ( '' !== $change_series_meta['cover'] ) : ?>
			<img class="change-series-page__cover" src="<?php echo esc_url( $change_series_meta['cover'] ); ?>" alt="" loading="lazy" decoding="async">
		<?php endif; ?>

		<p class="change-series-page__kicker"><?php echo esc_html( phrase( 'series' ) ); ?></p>
		<h1 class="change-series-page__title"><?php echo esc_html( single_term_title( '', false ) ); ?></h1>

		<?php if ( '' !== (string) $change_series_term->description ) : ?>
			<p class="change-series-page__lead"><?php echo esc_html( (string) $change_series_term->description ); ?></p>
		<?php endif; ?>

		<p class="change-series-page__count">
			<?php echo esc_html( parts_text( count( $change_series_rows ) ) ); ?>
		</p>
	</header>

	<?php if ( array() === $change_series_rows ) : ?>
		<p class="change-series-page__empty"><?php echo esc_html( phrase( 'no_parts' ) ); ?></p>
	<?php else : ?>
		<ol class="change-series-page__list">
			<?php foreach ( $change_series_rows as $change_series_row ) : ?>
				<li class="change-series-page__item">
					<span class="change-series-page__num"><?php echo esc_html( (string) $change_series_row['part'] ); ?></span>
					<span class="change-series-page__body">
						<a class="change-series-page__name" href="<?php echo esc_url( (string) $change_series_row['url'] ); ?>"><?php echo esc_html( (string) $change_series_row['title'] ); ?></a>
						<span class="change-series-page__date"><?php echo esc_html( date_text( (int) $change_series_row['id'] ) ); ?></span>
					</span>
				</li>
			<?php endforeach; ?>
		</ol>
	<?php endif; ?>

	<footer class="change-series-page__foot">
		<p>
			<?php echo esc_html( get_bloginfo( 'name' ) ); ?>
			<?php if ( '' !== $change_series_issue ) : ?>
				· <?php echo esc_html( $change_series_issue ); ?>
			<?php endif; ?>
		</p>
	</footer>
</main>
<?php wp_footer(); ?>
</body>
</html>
