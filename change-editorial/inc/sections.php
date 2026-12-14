<?php
/**
 * A section is a category, and it has a page behind it.
 *
 * The page is the category address itself, so a section never needs a second
 * WordPress page. The fields below feed that page and the menu.
 *
 * @package ChangePaper
 */

declare( strict_types = 1 );

namespace ChangeEditorial;

defined( 'ABSPATH' ) || exit;

const META_SECTION_INTRO  = '_change_intro';
const META_SECTION_ORDER  = '_change_order';
const META_SECTION_MENU   = '_change_in_menu';
const META_SECTION_COLOUR = '_change_colour';
const META_SECTION_LEAD   = '_change_section_lead';
const META_SECTION_SZEMLE = '_change_in_szemle';

/**
 * The fields of a section.
 *
 * @param int $term_id Category.
 *
 * @return array{intro: string, order: int, in_menu: bool, in_szemle: bool, colour: string, lead: int}
 */
function section_meta( int $term_id ): array {
	$menu   = get_term_meta( $term_id, META_SECTION_MENU, true );
	$szemle = get_term_meta( $term_id, META_SECTION_SZEMLE, true );

	return array(
		'intro'     => (string) get_term_meta( $term_id, META_SECTION_INTRO, true ),
		'order'     => (int) get_term_meta( $term_id, META_SECTION_ORDER, true ),
		'in_menu'   => '' === (string) $menu ? true : '1' === (string) $menu,
		'in_szemle' => '' === (string) $szemle ? true : '1' === (string) $szemle,
		'colour'    => (string) get_term_meta( $term_id, META_SECTION_COLOUR, true ),
		'lead'      => (int) get_term_meta( $term_id, META_SECTION_LEAD, true ),
	);
}

/**
 * The intro text of a section, or an empty string.
 *
 * @param int $term_id Category.
 */
function section_intro( int $term_id ): string {
	return trim( (string) get_term_meta( $term_id, META_SECTION_INTRO, true ) );
}

/**
 * The fields on the "new section" screen.
 */
function section_add_fields(): void {
	wp_nonce_field( 'change_section_fields', 'change_section_nonce' );
	?>
	<h2><?php echo esc_html( desk_t( 'Rovat oldala', 'The section page' ) ); ?></h2>
	<div class="form-field">
		<label for="change_intro"><?php echo esc_html( desk_t( 'A rovat bevezetője', 'The intro of the section' ) ); ?></label>
		<textarea name="change_intro" id="change_intro" rows="4"></textarea>
		<p><?php echo esc_html( desk_t( 'Ez a néhány sor a rovat oldalának tetején jelenik meg.', 'These lines appear at the top of the section page.' ) ); ?></p>
	</div>
	<div class="form-field">
		<label for="change_lead"><?php echo esc_html( desk_t( 'Rovatvezető', 'Section lead' ) ); ?></label>
		<select name="change_lead" id="change_lead">
			<option value="0"><?php echo esc_html( desk_t( '— nincs —', '— none —' ) ); ?></option>
			<?php foreach ( approvers() as $one ) : ?>
				<option value="<?php echo esc_attr( (string) $one->ID ); ?>"><?php echo esc_html( $one->display_name ); ?></option>
			<?php endforeach; ?>
		</select>
	</div>
	<div class="form-field">
		<label for="change_order"><?php echo esc_html( desk_t( 'Sorrend', 'Order' ) ); ?></label>
		<input type="number" name="change_order" id="change_order" value="0" step="1">
	</div>
	<div class="form-field">
		<label for="change_colour"><?php echo esc_html( desk_t( 'Szín', 'Colour' ) ); ?></label>
		<input type="text" name="change_colour" id="change_colour" value="" placeholder="#1b1b1b">
	</div>
	<div class="form-field">
		<label><input type="checkbox" name="change_in_menu" value="1" checked>
			<?php echo esc_html( desk_t( 'Látszik a menüben', 'It shows in the menu' ) ); ?></label>
	</div>
	<div class="form-field">
		<label><input type="checkbox" name="change_in_szemle" value="1" checked>
			<?php echo esc_html( desk_t( 'Látszik a Szemle sávban', 'It shows in the Szemle rail' ) ); ?></label>
	</div>
	<?php
}
add_action( 'category_add_form_fields', __NAMESPACE__ . '\section_add_fields' );

/**
 * The fields on the "edit section" screen.
 *
 * @param \WP_Term $term The category.
 */
function section_edit_fields( \WP_Term $term ): void {
	$meta = section_meta( (int) $term->term_id );

	wp_nonce_field( 'change_section_fields', 'change_section_nonce' );
	?>
	<tr class="form-field">
		<th scope="row" colspan="2"><h2 style="margin:0"><?php echo esc_html( desk_t( 'Rovat oldala', 'The section page' ) ); ?></h2></th>
	</tr>
	<tr class="form-field">
		<th scope="row"><label for="change_intro"><?php echo esc_html( desk_t( 'A rovat bevezetője', 'The intro of the section' ) ); ?></label></th>
		<td>
			<textarea name="change_intro" id="change_intro" rows="5" class="large-text"><?php echo esc_textarea( $meta['intro'] ); ?></textarea>
			<p class="description"><?php echo esc_html( desk_t( 'Ez a néhány sor a rovat oldalának tetején jelenik meg.', 'These lines appear at the top of the section page.' ) ); ?></p>
		</td>
	</tr>
	<tr class="form-field">
		<th scope="row"><label for="change_order"><?php echo esc_html( desk_t( 'Sorrend', 'Order' ) ); ?></label></th>
		<td><input type="number" name="change_order" id="change_order" value="<?php echo esc_attr( (string) $meta['order'] ); ?>" step="1"></td>
	</tr>
	<tr class="form-field">
		<th scope="row"><label for="change_lead"><?php echo esc_html( desk_t( 'Rovatvezető', 'Section lead' ) ); ?></label></th>
		<td>
			<select name="change_lead" id="change_lead">
				<option value="0"><?php echo esc_html( desk_t( '— nincs —', '— none —' ) ); ?></option>
				<?php foreach ( approvers() as $one ) : ?>
					<option value="<?php echo esc_attr( (string) $one->ID ); ?>" <?php selected( $meta['lead'], (int) $one->ID ); ?>>
						<?php echo esc_html( $one->display_name ); ?>
					</option>
				<?php endforeach; ?>
			</select>
		</td>
	</tr>
	<tr class="form-field">
		<th scope="row"><label for="change_colour"><?php echo esc_html( desk_t( 'Szín', 'Colour' ) ); ?></label></th>
		<td>
			<input type="text" name="change_colour" id="change_colour" value="<?php echo esc_attr( $meta['colour'] ); ?>" placeholder="#1b1b1b">
			<p class="description"><?php echo esc_html( desk_t( 'Ez a szín jelöli a rovatot a rovat oldalán.', 'This colour marks the section on its page.' ) ); ?></p>
		</td>
	</tr>
	<tr class="form-field">
		<th scope="row"><?php echo esc_html( desk_t( 'Helyek', 'Places' ) ); ?></th>
		<td>
			<label><input type="checkbox" name="change_in_menu" value="1" <?php checked( $meta['in_menu'] ); ?>>
				<?php echo esc_html( desk_t( 'Látszik a menüben', 'It shows in the menu' ) ); ?></label>
			<br>
			<label><input type="checkbox" name="change_in_szemle" value="1" <?php checked( $meta['in_szemle'] ); ?>>
				<?php echo esc_html( desk_t( 'Látszik a Szemle sávban', 'It shows in the Szemle rail' ) ); ?></label>
		</td>
	</tr>
	<?php
}
add_action( 'category_edit_form_fields', __NAMESPACE__ . '\section_edit_fields' );

/**
 * Save the fields of a section.
 *
 * @param int $term_id The category.
 */
function save_section_fields( int $term_id ): void {
	if ( ! current_user_can( 'manage_categories' ) ) {
		return;
	}

	if ( ! isset( $_POST['change_section_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( (string) $_POST['change_section_nonce'] ) ), 'change_section_fields' ) ) {
		return;
	}

	$intro  = isset( $_POST['change_intro'] ) ? sanitize_textarea_field( (string) wp_unslash( $_POST['change_intro'] ) ) : '';
	$colour = isset( $_POST['change_colour'] ) ? trim( sanitize_text_field( (string) wp_unslash( $_POST['change_colour'] ) ) ) : '';

	if ( '' !== $colour && 0 !== strpos( $colour, '#' ) ) {
		$colour = '#' . $colour;
	}

	if ( '' !== $colour && 1 !== preg_match( '/^#([0-9a-f]{3}|[0-9a-f]{6})$/i', $colour ) ) {
		$colour = '';
	}
	$order = isset( $_POST['change_order'] ) ? (int) $_POST['change_order'] : 0;
	$menu  = isset( $_POST['change_in_menu'] ) ? '1' : '0';
	$lead  = isset( $_POST['change_lead'] ) ? (int) $_POST['change_lead'] : 0;

	update_term_meta( $term_id, META_SECTION_INTRO, $intro );
	update_term_meta( $term_id, META_SECTION_ORDER, $order );
	update_term_meta( $term_id, META_SECTION_MENU, $menu );
	update_term_meta( $term_id, META_SECTION_SZEMLE, isset( $_POST['change_in_szemle'] ) ? '1' : '0' );
	update_term_meta( $term_id, META_SECTION_COLOUR, $colour );
	update_term_meta( $term_id, META_SECTION_LEAD, $lead );
}
add_action( 'created_category', __NAMESPACE__ . '\save_section_fields' );
add_action( 'edited_category', __NAMESPACE__ . '\save_section_fields' );

/**
 * The intro of a section and its lead, as a line for the section page.
 *
 * @param \WP_Term $term The section.
 */
function section_head_line( \WP_Term $term ): string {
	$meta = section_meta( (int) $term->term_id );

	if ( '' === $meta['intro'] && 0 === $meta['lead'] ) {
		return '';
	}

	$style = '' !== $meta['colour'] ? ' style="border-left:4px solid ' . esc_attr( $meta['colour'] ) . ';padding-left:12px"' : '';

	$html = '<div class="sec-intro"' . $style . '>';

	if ( '' !== $meta['intro'] ) {
		$html .= '<p>' . esc_html( $meta['intro'] ) . '</p>';
	}

	if ( $meta['lead'] > 0 ) {
		$lead = get_userdata( $meta['lead'] );

		if ( $lead instanceof \WP_User ) {
			$html .= '<p class="sec-intro__lead">' . esc_html( desk_t( 'Rovatvezető: ', 'Section lead: ' ) . $lead->display_name ) . '</p>';
		}
	}

	return $html . '</div>';
}

/**
 * Does the Szemle rail take the stories of this section?
 *
 * @param \WP_Post $post Story.
 */
function section_in_szemle( \WP_Post $post ): bool {
	$term = first_topic( $post );

	if ( ! $term instanceof \WP_Term ) {
		return true;
	}

	return section_meta( (int) $term->term_id )['in_szemle'];
}

/**
 * A section that has no place in the menu.
 *
 * @param string $slug Section slug.
 */
function section_hidden( string $slug ): bool {
	$term = get_category_by_slug( $slug );

	if ( ! $term instanceof \WP_Term ) {
		return false;
	}

	return ! section_meta( (int) $term->term_id )['in_menu'];
}
