<?php
/**
 * Article template for /Edition-<City>/<LANG>/<article>.
 *
 * @package ChangeNewspaper
 */

defined( 'ABSPATH' ) || exit;

global $change_newspaper_current_article, $change_newspaper_current_edition, $change_newspaper_current_lang;

$article = is_array( $change_newspaper_current_article ) ? $change_newspaper_current_article : [];
$edition = is_array( $change_newspaper_current_edition ) ? $change_newspaper_current_edition : [];
$lang = $change_newspaper_current_lang ?? 'EN';

$title = (string) ( $article['title'] ?? '' );
$content = (string) ( $article['content'] ?? '' );
$excerpt = (string) ( $article['excerpt'] ?? '' );
$author = (string) ( $article['author'] ?? '' );
$city = (string) ( $edition['city'] ?? '' );
$slug = (string) ( $edition['slug'] ?? '' );
$published = (string) ( $article['published_at'] ?? '' );

?><!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo( 'charset' ); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?php echo esc_html( $title ); ?></title>
<?php wp_head(); ?>
</head>
<body <?php body_class(); ?>>
<main class="change-newspaper-article">
    <article>
        <p class="crumb"><?php echo esc_html( $city ); ?> &middot; <?php echo esc_html( $lang ); ?></p>
        <h1><?php echo esc_html( $title ); ?></h1>
        <?php if ( $excerpt !== '' ) : ?>
            <p class="stand"><?php echo esc_html( $excerpt ); ?></p>
        <?php endif; ?>
        <p class="meta">
            <?php if ( $author !== '' ) : ?>
                <span><?php echo esc_html( $author ); ?></span>
            <?php endif; ?>
            <?php if ( $published !== '' ) : ?>
                <span><?php echo esc_html( $published ); ?></span>
            <?php endif; ?>
        </p>
        <div class="content">
            <?php echo do_shortcode( wp_kses_post( $content ) ); ?>
        </div>
    </article>
</main>
<?php wp_footer(); ?>
</body>
</html>