<?php
/**
 * Grid page template: the page title and the page content (the grid block or
 * the [bd_grid] shortcode) in a wide main column. Uses the active theme header
 * and footer, so theme styles still apply.
 *
 * Block themes have no header.php or footer.php, so print the full document
 * and render the theme header and footer block template parts. Classic themes
 * use get_header() / get_footer().
 *
 * @package BlankDesk\Grid
 */

defined( 'ABSPATH' ) || exit;

\BlankDesk\Grid\bdg_enqueue();

$bdg_block_theme = function_exists( 'wp_is_block_theme' ) && wp_is_block_theme();

if ( $bdg_block_theme ) {
	?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<?php wp_head(); ?>
</head>
<body <?php body_class(); ?>>
	<?php wp_body_open(); ?>
	<?php block_template_part( 'header' ); ?>
	<?php
} else {
	get_header();
}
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
if ( $bdg_block_theme ) {
	block_template_part( 'footer' );
	wp_footer();
	?>
</body>
</html>
	<?php
} else {
	get_footer();
}
