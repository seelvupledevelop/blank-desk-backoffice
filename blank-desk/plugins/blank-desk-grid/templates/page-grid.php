<?php
/**
 * Grid page template: the page title and the page content (the grid block or
 * the [bd_grid] shortcode) in a wide main column. Uses the active theme header
 * and footer, so theme styles still apply.
 *
 * @package BlankDesk\Grid
 */

defined( 'ABSPATH' ) || exit;

get_header();
?>
<main id="primary" class="site-main bdg-page">
	<?php
	while ( have_posts() ) {
		the_post();
		?>
		<article <?php post_class( 'bdg-page__article' ); ?>>
			<header class="bdg-page__head">
				<?php the_title( '<h1 class="bdg-page__title">', '</h1>' ); ?>
			</header>
			<div class="bdg-page__content">
				<?php the_content(); ?>
			</div>
		</article>
		<?php
	}
	?>
</main>
<?php
get_footer();
