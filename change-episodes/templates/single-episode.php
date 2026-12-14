<?php
/**
 * The episode page, for a theme that has no template of its own. It uses the
 * theme's header and footer, so the page keeps the look of the site.
 *
 * @package ChangeEpisodes
 */

declare( strict_types = 1 );

defined( 'ABSPATH' ) || exit;

get_header();
?>
<main id="change-episode" class="change-episode-single">
	<?php
	while ( have_posts() ) {
		the_post();

		$episode = get_post();

		if ( $episode instanceof WP_Post && function_exists( 'ChangeEpisodes\\player_html' ) ) {
			echo \ChangeEpisodes\player_html( $episode, true ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built and escaped in the plugin.
		}
		?>
		<div class="change-episode-single__text">
			<?php the_content(); ?>
		</div>
		<?php
	}
	?>
</main>
<?php
get_footer();
