<?php
/**
 * The episodes in any sidebar or footer of any theme.
 *
 * @package ChangeEpisodes
 */

declare( strict_types = 1 );

namespace ChangeEpisodes;

defined( 'ABSPATH' ) || exit;

/**
 * The widget of the episodes.
 */
class Episodes_Widget extends \WP_Widget {

	/**
	 * Set the name of the widget.
	 */
	public function __construct() {
		parent::__construct(
			'change_episodes',
			desk_t( 'Epizódok', 'Podcast episodes' ),
			array( 'description' => desk_t( 'A legújabb epizódok listája.', 'The newest episodes of the paper.' ) )
		);
	}

	/**
	 * The form in the widget screen.
	 *
	 * @param array<string, mixed> $instance The saved values.
	 */
	public function form( $instance ): void {
		$title = isset( $instance['title'] ) ? (string) $instance['title'] : desk_t( 'Műsor', 'Podcast episodes' );
		$limit = isset( $instance['limit'] ) ? (int) $instance['limit'] : 3;
		?>
		<p>
			<label for="<?php echo esc_attr( $this->get_field_id( 'title' ) ); ?>"><?php echo esc_html( desk_t( 'Cím', 'Title' ) ); ?></label>
			<input class="widefat" type="text" id="<?php echo esc_attr( $this->get_field_id( 'title' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'title' ) ); ?>" value="<?php echo esc_attr( $title ); ?>">
		</p>
		<p>
			<label for="<?php echo esc_attr( $this->get_field_id( 'limit' ) ); ?>"><?php echo esc_html( desk_t( 'Hány epizód', 'How many episodes' ) ); ?></label>
			<input class="tiny-text" type="number" min="1" max="20" id="<?php echo esc_attr( $this->get_field_id( 'limit' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'limit' ) ); ?>" value="<?php echo esc_attr( (string) $limit ); ?>">
		</p>
		<?php
	}

	/**
	 * Save the values.
	 *
	 * @param array<string, mixed> $new     The new values.
	 * @param array<string, mixed> $old     The old values.
	 *
	 * @return array<string, mixed>
	 */
	public function update( $new, $old ): array {
		return array(
			'title' => isset( $new['title'] ) ? sanitize_text_field( (string) $new['title'] ) : '',
			'limit' => isset( $new['limit'] ) ? max( 1, min( 20, (int) $new['limit'] ) ) : 3,
		);
	}

	/**
	 * The widget on the page.
	 *
	 * @param array<string, mixed> $args     The sidebar.
	 * @param array<string, mixed> $instance The saved values.
	 */
	public function widget( $args, $instance ): void {
		$html = list_html(
			isset( $instance['limit'] ) ? (int) $instance['limit'] : 3,
			'',
			isset( $instance['title'] ) ? (string) $instance['title'] : ''
		);

		if ( '' === $html ) {
			return;
		}

		echo (string) ( $args['before_widget'] ?? '' ) . $html . (string) ( $args['after_widget'] ?? '' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built and escaped in list_html().
	}
}

/**
 * Register the widget.
 */
function register_episodes_widget(): void {
	\register_widget( __NAMESPACE__ . '\\Episodes_Widget' );
}
add_action( 'widgets_init', __NAMESPACE__ . '\\register_episodes_widget' );
