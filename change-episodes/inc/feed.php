<?php
/**
 * The podcast feed: /feed/podcast/. Apple Podcasts, Spotify and every other
 * directory reads this address.
 *
 * @package ChangeEpisodes
 */

declare( strict_types = 1 );

namespace ChangeEpisodes;

defined( 'ABSPATH' ) || exit;

/**
 * Register the feed.
 */
function add_podcast_feed(): void {
	add_feed( 'podcast', __NAMESPACE__ . '\\render_feed' );
}
add_action( 'init', __NAMESPACE__ . '\\add_podcast_feed', 21 );

/**
 * The address of the feed.
 */
function feed_url(): string {
	return home_url( '/feed/podcast/' );
}

/**
 * Print the feed.
 */
function render_feed(): void {
	$name  = (string) get_bloginfo( 'name' );
	$items = episodes( 20 );

	header( 'Content-Type: application/rss+xml; charset=UTF-8', true );

	echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
	?>
<rss version="2.0" xmlns:itunes="http://www.itunes.com/dtds/podcast-1.0.dtd" xmlns:content="http://purl.org/rss/1.0/modules/content/">
	<channel>
		<title><?php echo esc_html( $name ); ?></title>
		<link><?php echo esc_url( home_url( '/' ) ); ?></link>
		<language><?php echo esc_html( str_replace( '_', '-', (string) get_bloginfo( 'language' ) ) ); ?></language>
		<description><?php echo esc_html( (string) get_bloginfo( 'description' ) ); ?></description>
		<itunes:author><?php echo esc_html( $name ); ?></itunes:author>
		<itunes:summary><?php echo esc_html( (string) get_bloginfo( 'description' ) ); ?></itunes:summary>
		<?php foreach ( $items as $episode ) : ?>
		<item>
			<title><?php echo esc_html( (string) $episode['title'] ); ?></title>
			<link><?php echo esc_url( (string) $episode['url'] ); ?></link>
			<guid isPermaLink="false"><?php echo esc_html( (string) $episode['url'] ); ?></guid>
			<description><![CDATA[<?php echo (string) $episode['lead']; ?>]]></description>
			<?php if ( '' !== (string) $episode['time'] ) : ?>
			<itunes:duration><?php echo esc_html( (string) $episode['time'] ); ?></itunes:duration>
			<?php endif; ?>
			<?php if ( '' !== (string) $episode['cover'] ) : ?>
			<itunes:image href="<?php echo esc_url( (string) $episode['cover'] ); ?>"/>
			<?php endif; ?>
			<?php if ( '' !== (string) $episode['audio'] ) : ?>
			<enclosure url="<?php echo esc_url( (string) $episode['audio'] ); ?>" length="0" type="audio/mpeg"/>
			<?php endif; ?>
		</item>
		<?php endforeach; ?>
	</channel>
</rss>
	<?php
}

/**
 * Write the feed address into the rewrite table once.
 */
function activate(): void {
	add_podcast_feed();
	flush_rewrite_rules();
}
register_activation_hook( CHANGE_EPISODES_DIR . '/change-episodes.php', __NAMESPACE__ . '\\activate' );
