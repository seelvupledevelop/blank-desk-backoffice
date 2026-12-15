<?php
/**
 * One series and its parts in any sidebar or footer of any theme.
 *
 * @package ChangeSeries
 */

declare( strict_types = 1 );

namespace ChangeSeries;

defined( 'ABSPATH' ) || exit;

/**
 * The series of the page: the series of the story, or the series of the page.
 */
function widget_slug(): string {
	if ( is_singular( 'post' ) ) {
		$post = get_queried_object();

		if ( $post instanceof \WP_Post ) {
			$fields = fields( $post );

			if ( ! empty( $fields['has'] ) ) {
				return (string) $fields['slug'];
			}
		}
	}

	if ( is_tax( TAX ) ) {
		$term = get_queried_object();

		if ( $term instanceof \WP_Term && TAX === $term->taxonomy ) {
			return (string) $term->slug;
		}
	}

	return '';
}

/**
 * The widget of one series.
 */
class Series_Widget extends \WP_Widget {

	/**
	 * Set the name of the widget.
	 */
	public function __construct() {
		parent::__construct(
			'change_series',
			desk_t( 'Sorozat', 'Series' ),
			array( 'description' => desk_t( 'Egy sorozat és a részei.', 'One series and its parts.' ) )
		);
	}

	/**
	 * The form in the widget screen.
	 *
	 * @param array<string, mixed> $instance The saved values.
	 */
	public function form( $instance ): void {
		$title  = isset( $instance['title'] ) ? (string) $instance['title'] : '';
		$series = isset( $instance['series'] ) ? (string) $instance['series'] : '';
		$limit  = isset( $instance['limit'] ) ? (int) $instance['limit'] : 10;
		$design = isset( $instance['design'] ) ? design_of( (string) $instance['design'] ) : 'plain';
		?>
		<p>
			<label for="<?php echo esc_attr( $this->get_field_id( 'title' ) ); ?>"><?php echo esc_html( desk_t( 'Cím', 'Title' ) ); ?></label>
			<input class="widefat" type="text" id="<?php echo esc_attr( $this->get_field_id( 'title' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'title' ) ); ?>" value="<?php echo esc_attr( $title ); ?>">
		</p>
		<p>
			<label for="<?php echo esc_attr( $this->get_field_id( 'series' ) ); ?>"><?php echo esc_html( desk_t( 'Sorozat', 'Series' ) ); ?></label>
			<select class="widefat" id="<?php echo esc_attr( $this->get_field_id( 'series' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'series' ) ); ?>">
				<option value=""><?php echo esc_html( desk_t( 'A sorozat, amelyikbe az oldal tartozik', 'The series of the page' ) ); ?></option>
				<?php foreach ( series_list( 0 ) as $row ) : ?>
					<option value="<?php echo esc_attr( (string) $row['slug'] ); ?>"<?php selected( $series, (string) $row['slug'] ); ?>><?php echo esc_html( (string) $row['name'] ); ?></option>
				<?php endforeach; ?>
			</select>
		</p>
		<p>
			<label for="<?php echo esc_attr( $this->get_field_id( 'limit' ) ); ?>"><?php echo esc_html( desk_t( 'Hány rész', 'How many parts' ) ); ?></label>
			<input class="tiny-text" type="number" min="1" max="50" id="<?php echo esc_attr( $this->get_field_id( 'limit' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'limit' ) ); ?>" value="<?php echo esc_attr( (string) $limit ); ?>">
		</p>
		<p>
			<label for="<?php echo esc_attr( $this->get_field_id( 'design' ) ); ?>"><?php echo esc_html( desk_t( 'Kinézet', 'Look' ) ); ?></label>
			<select class="widefat" id="<?php echo esc_attr( $this->get_field_id( 'design' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'design' ) ); ?>">
				<?php foreach ( designs() as $key => $name ) : ?>
					<option value="<?php echo esc_attr( (string) $key ); ?>"<?php selected( $design, (string) $key ); ?>><?php echo esc_html( (string) $name ); ?></option>
				<?php endforeach; ?>
			</select>
		</p>
		<?php
	}

	/**
	 * Save the values.
	 *
	 * @param array<string, mixed> $new The new values.
	 * @param array<string, mixed> $old The old values.
	 *
	 * @return array<string, mixed>
	 */
	public function update( $new, $old ): array {
		return array(
			'title'  => isset( $new['title'] ) ? sanitize_text_field( (string) $new['title'] ) : '',
			'series' => isset( $new['series'] ) ? sanitize_title( (string) $new['series'] ) : '',
			'limit'  => isset( $new['limit'] ) ? max( 1, min( 50, (int) $new['limit'] ) ) : 10,
			'design' => isset( $new['design'] ) ? design_of( sanitize_key( (string) $new['design'] ) ) : 'plain',
		);
	}

	/**
	 * The widget on the page.
	 *
	 * @param array<string, mixed> $args     The sidebar.
	 * @param array<string, mixed> $instance The saved values.
	 */
	public function widget( $args, $instance ): void {
		$slug = isset( $instance['series'] ) ? (string) $instance['series'] : '';

		if ( '' === $slug ) {
			$slug = widget_slug();
		}

		if ( '' === $slug ) {
			return;
		}

		$html = posts_html(
			array(
				'series' => $slug,
				'limit'  => isset( $instance['limit'] ) ? (int) $instance['limit'] : 10,
				'design' => isset( $instance['design'] ) ? (string) $instance['design'] : 'plain',
			)
		);

		if ( '' === $html ) {
			return;
		}

		$title = isset( $instance['title'] ) ? (string) $instance['title'] : '';

		echo (string) ( $args['before_widget'] ?? '' );

		if ( '' !== $title ) {
			echo (string) ( $args['before_title'] ?? '' ) . esc_html( $title ) . (string) ( $args['after_title'] ?? '' );
		}

		echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built and escaped in posts_html().

		echo (string) ( $args['after_widget'] ?? '' );
	}
}

/**
 * Register the widget.
 */
function register_series_widget(): void {
	\register_widget( __NAMESPACE__ . '\\Series_Widget' );
}
add_action( 'widgets_init', __NAMESPACE__ . '\\register_series_widget' );
