<?php
/**
 * Admin screen: Grid Elements. A visual 4 x 6 grid (A1..F4), add/edit/remove
 * elements by form, a live grid preview, saved versions with restore, layout
 * JSON, the worksheet and the look/ad rules. No build step.
 *
 * @package BlankDesk\Grid
 */

declare( strict_types = 1 );

namespace BlankDesk\Grid;

defined( 'ABSPATH' ) || exit;

add_action( 'admin_menu', __NAMESPACE__ . '\\bdg_admin_menu', 20 );

/**
 * True when the Blank Desk parent menu is registered by another plugin.
 */
function bdg_admin_has_bd_menu(): bool {
	global $menu;
	if ( is_array( $menu ) ) {
		foreach ( $menu as $item ) {
			if ( is_array( $item ) && isset( $item[2] ) && 'bd' === $item[2] ) {
				return true;
			}
		}
	}

	return false;
}

/**
 * The menu item. It sits under Blank Desk when the core menu is present,
 * else it is a top-level menu so the screen is still reachable.
 */
function bdg_admin_menu(): void {
	$title = __( 'Grid Elements', 'blank-desk-grid' );
	if ( bdg_admin_has_bd_menu() ) {
		add_submenu_page(
			'bd',
			$title,
			$title,
			'edit_posts',
			'bdg-grid',
			__NAMESPACE__ . '\\bdg_admin_page'
		);
		return;
	}
	add_menu_page(
		$title,
		$title,
		'edit_posts',
		'bdg-grid',
		__NAMESPACE__ . '\\bdg_admin_page',
		'dashicons-layout',
		26
	);
}

/**
 * Read a settings array from POST.
 *
 * @return array<string, mixed>
 */
function bdg_admin_post_settings(): array {
	$raw = isset( $_POST['settings'] ) && is_array( $_POST['settings'] ) ? wp_unslash( $_POST['settings'] ) : array();
	$out = array();
	foreach ( $raw as $k => $v ) {
		if ( is_scalar( $v ) ) {
			$out[ sanitize_key( (string) $k ) ] = is_string( $v ) ? trim( $v ) : $v;
		}
	}
	if ( isset( $out['ids'] ) ) {
		$out['ids'] = array_values( array_filter( array_map( 'absint', explode( ',', str_replace( ' ', ',', (string) $out['ids'] ) ) ) ) );
	}
	foreach ( array( 'autoplay', 'loop', 'numbered', 'latest_only', 'kicker', 'show_image', 'show_excerpt', 'show_time' ) as $box ) {
		if ( isset( $raw[ $box ] ) ) {
			$out[ $box ] = true;
		} elseif ( ! isset( $raw[ $box ] ) && isset( $_POST['bdg_type'] ) && in_array( $box, array( 'autoplay', 'loop', 'numbered', 'latest_only' ), true ) ) {
			$out[ $box ] = false;
		}
	}

	return $out;
}

/**
 * Handle a POST from the screen. Returns a message or ''.
 */
function bdg_admin_post(): string {
	if ( empty( $_POST['bdg_action'] ) ) {
		return '';
	}
	$action = sanitize_key( (string) wp_unslash( $_POST['bdg_action'] ) );
	if ( 'create' === $action ) {
		check_admin_referer( 'bdg_create' );
		$res = bdg_create_grid(
			(string) wp_unslash( $_POST['grid_key'] ?? '' ),
			(string) wp_unslash( $_POST['grid_title'] ?? '' ),
			(string) wp_unslash( $_POST['grid_surface'] ?? 'page' ),
			0,
			get_current_user_id()
		);

		return empty( $res['ok'] ) ? 'Error: ' . (string) ( $res['error'] ?? 'bad_request' ) : 'Grid created.';
	}
	if ( 'save_json' === $action ) {
		$key = bdg_clean_key( (string) wp_unslash( $_POST['grid_key'] ?? '' ) );
		check_admin_referer( 'bdg_save_' . $key );
		$layout = json_decode( (string) wp_unslash( $_POST['layout'] ?? '' ), true );
		if ( ! is_array( $layout ) ) {
			return 'Error: the layout is not valid JSON.';
		}
		$res = bdg_save_grid( $key, $layout, get_current_user_id(), (string) wp_unslash( $_POST['note'] ?? '' ) );
		if ( empty( $res['ok'] ) ) {
			return 'Error: ' . implode( '; ', (array) ( $res['errors'] ?? array( $res['error'] ?? 'bad_request' ) ) );
		}

		return 'Saved version ' . (int) $res['version'] . '.';
	}
	if ( ! in_array( $action, array( 'add_element', 'update_element', 'remove_element', 'restore_version', 'save_settings' ), true ) ) {
		return '';
	}
	$key = bdg_clean_key( (string) wp_unslash( $_POST['grid_key'] ?? '' ) );
	check_admin_referer( 'bdg_edit_' . $key );
	if ( 'save_settings' === $action ) {
		$style = sanitize_key( (string) wp_unslash( $_POST['bdg_theme_style'] ?? 'default' ) );
		if ( ! in_array( $style, array( 'default', 'sharp', 'soft', 'contrast' ), true ) ) {
			$style = 'default';
		}
		update_option( 'bdg_theme_style', $style, false );
		update_option( 'bdg_ad_no_lead', isset( $_POST['bdg_ad_no_lead'] ) ? 1 : 0, false );
		update_option( 'bdg_ad_exclude_paths', sanitize_text_field( (string) wp_unslash( $_POST['bdg_ad_exclude_paths'] ?? '' ) ), false );
		$webhook_user = absint( wp_unslash( $_POST['bdg_webhook_user'] ?? 0 ) );
		update_option( 'bdg_webhook_user', $webhook_user, false );

		return 'Settings saved.';
	}
	$grid = bdg_get_grid( $key );
	if ( null === $grid ) {
		return 'Error: grid not found.';
	}
	if ( 'restore_version' === $action ) {
		$res = bdg_restore_version( $key, absint( wp_unslash( $_POST['version'] ?? 0 ) ), get_current_user_id() );
		if ( empty( $res['ok'] ) ) {
			return 'Error: ' . (string) ( $res['error'] ?? 'restore_failed' );
		}

		return 'Restored version ' . (int) $res['restored_version'] . ' as version ' . (int) $res['version'] . '.';
	}
	$elements = $grid['layout']['elements'];
	$note     = (string) wp_unslash( $_POST['note'] ?? '' );
	if ( 'remove_element' === $action ) {
		$err = bdg_apply_op( $elements, array( 'op' => 'remove', 'id' => sanitize_key( (string) wp_unslash( $_POST['id'] ?? '' ) ) ) );
		if ( null !== $err ) {
			return 'Error: ' . $err;
		}
	} elseif ( 'add_element' === $action ) {
		$type = sanitize_key( (string) wp_unslash( $_POST['bdg_type'] ?? '' ) );
		$op   = array(
			'op'      => 'add_' . $type,
			'kind'    => $type,
			'cell'    => (string) wp_unslash( $_POST['cell'] ?? '' ),
			'span'    => array( 'cols' => absint( $_POST['cols'] ?? 1 ), 'rows' => absint( $_POST['rows'] ?? 1 ) ),
			'title'   => (string) wp_unslash( $_POST['title'] ?? '' ),
			'replace' => ! empty( $_POST['replace'] ),
		);
		$s    = bdg_admin_post_settings();
		if ( in_array( $type, array( 'story', 'carousel', 'list', 'ad', 'heading', 'html', 'widget' ), true ) ) {
			if ( 'story' === $type ) {
				$op['op']       = 'pin';
				$op['post_id']  = absint( $s['post_id'] ?? 0 );
				$op['source']   = sanitize_key( (string) ( $s['source'] ?? 'ids' ) );
				$op['section']  = (string) ( $s['section'] ?? '' );
				$op['size']     = (string) ( $s['size'] ?? 'medium' );
				$op['kicker']   = ! isset( $_POST['settings']['kicker'] ) ? false : true;
				$op['show_image']   = isset( $_POST['settings']['show_image'] );
				$op['show_excerpt'] = isset( $_POST['settings']['show_excerpt'] );
				$op['show_time']    = isset( $_POST['settings']['show_time'] );
			} elseif ( 'carousel' === $type || 'list' === $type ) {
				foreach ( array( 'ids', 'source', 'section', 'count' ) as $f ) {
					$op[ $f ] = $s[ $f ] ?? '';
				}
				if ( 'carousel' === $type ) {
					$op['autoplay']    = ! empty( $s['autoplay'] );
					$op['loop']        = ! empty( $s['loop'] );
					$op['slide_width'] = absint( $s['slide_width'] ?? 0 );
				} else {
					$op['numbered']    = ! empty( $s['numbered'] );
					$op['latest_only'] = ! empty( $s['latest_only'] );
				}
			} else {
				$op['op']       = 'widget';
				$op['kind']     = $type;
				$op['settings'] = $s;
			}
		} else {
			return 'Error: unknown element type.';
		}
		$err = bdg_apply_op( $elements, $op );
		if ( null !== $err ) {
			return 'Error: ' . $err;
		}
	} elseif ( 'update_element' === $action ) {
		$id  = sanitize_key( (string) wp_unslash( $_POST['id'] ?? '' ) );
		$el  = null;
		foreach ( $elements as $one ) {
			if ( $one['id'] === $id ) {
				$el = $one;
				break;
			}
		}
		if ( null === $el ) {
			return 'Error: element not found.';
		}
		$s = bdg_admin_post_settings();
		if ( 'story' === $el['type'] ) {
			$s['kicker']       = isset( $_POST['settings']['kicker'] );
			$s['show_image']   = isset( $_POST['settings']['show_image'] );
			$s['show_excerpt'] = isset( $_POST['settings']['show_excerpt'] );
			$s['show_time']    = isset( $_POST['settings']['show_time'] );
			if ( 'section' !== ( $s['source'] ?? '' ) ) {
				$s['source'] = 'ids';
			}
			if ( isset( $_POST['settings']['kicker'] ) ) {
				$s['kicker'] = true;
			}
		}
		if ( 'carousel' === $el['type'] ) {
			$s['autoplay'] = ! empty( $s['autoplay'] );
			$s['loop']     = ! empty( $s['loop'] );
		}
		if ( 'list' === $el['type'] ) {
			$s['numbered']    = ! empty( $s['numbered'] );
			$s['latest_only'] = ! empty( $s['latest_only'] );
		}
		$raw = array(
			'id'       => $id,
			'type'     => $el['type'],
			'cell'     => (string) wp_unslash( $_POST['cell'] ?? $el['cell'] ),
			'span'     => array( 'cols' => absint( $_POST['cols'] ?? $el['span']['cols'] ), 'rows' => absint( $_POST['rows'] ?? $el['span']['rows'] ) ),
			'title'    => (string) wp_unslash( $_POST['title'] ?? $el['title'] ),
			'settings' => $s,
		);
		foreach ( $elements as $i => $one ) {
			if ( $one['id'] === $id ) {
				$elements[ $i ] = $raw;
				break;
			}
		}
	}
	$saved = bdg_save_grid( $key, array( 'elements' => $elements ), get_current_user_id(), $note );
	if ( empty( $saved['ok'] ) ) {
		return 'Error: ' . implode( '; ', (array) ( $saved['errors'] ?? array( $saved['error'] ?? 'bad_request' ) ) );
	}

	return 'Saved version ' . (int) $saved['version'] . '.';
}

/**
 * Settings inputs for the add and edit element forms.
 *
 * @param string               $type     Element type.
 * @param array<string, mixed> $settings Current settings.
 */
function bdg_admin_settings_fields( string $type, array $settings, bool $for_update = false ): void {
	$v = static function ( string $k, $d = '' ) use ( $settings ) {
		$val = $settings[ $k ] ?? $d;
		return is_array( $val ) ? implode( ',', $val ) : (string) $val;
	};
	$checked = static function ( string $k, bool $d = true ) use ( $settings ): string {
		return ( array_key_exists( $k, $settings ) ? (bool) $settings[ $k ] : $d ) ? ' checked' : '';
	};
	$show_story = in_array( $type, array( 'story' ), true );
	$show_car   = in_array( $type, array( 'carousel' ), true );
	$show_list  = in_array( $type, array( 'list' ), true );
	$show_ad    = in_array( $type, array( 'ad' ), true );
	$show_head  = in_array( $type, array( 'heading' ), true );
	$show_html  = in_array( $type, array( 'html' ), true );
	$show_wid   = in_array( $type, array( 'widget' ), true );

	if ( $show_story ) {
		echo '<p><label>Post ID <input type="number" name="settings[post_id]" value="' . esc_attr( $v( 'post_id', '0' ) ) . '" min="0"></label> ';
		echo 'or <label>Section slug <input type="text" name="settings[section]" value="' . esc_attr( $v( 'section' ) ) . '"></label> ';
		echo '<label>Source <select name="settings[source]"><option value="ids"' . selected( 'ids', $v( 'source', 'ids' ), false ) . '>pinned post</option><option value="section"' . selected( 'section', $v( 'source', 'ids' ), false ) . '>latest in section</option></select></label></p>';
		echo '<p><label>Size <select name="settings[size]">';
		foreach ( array( 'small', 'medium', 'large' ) as $sz ) {
			echo '<option value="' . esc_attr( $sz ) . '"' . selected( $sz, $v( 'size', 'medium' ), false ) . '>' . esc_html( $sz ) . '</option>';
		}
		echo '</select></label> <label><input type="checkbox" name="settings[kicker]" value="1"' . $checked( 'kicker' ) . '> Kicker</label> ';
		echo '<label><input type="checkbox" name="settings[show_image]" value="1"' . $checked( 'show_image' ) . '> Image</label> ';
		echo '<label><input type="checkbox" name="settings[show_excerpt]" value="1"' . $checked( 'show_excerpt' ) . '> Excerpt</label> ';
		echo '<label><input type="checkbox" name="settings[show_time]" value="1"' . $checked( 'show_time' ) . '> Date</label></p>';
	} elseif ( $show_car || $show_list ) {
		echo '<p><label>Post IDs (comma) <input type="text" name="settings[ids]" value="' . esc_attr( $v( 'ids' ) ) . '"></label> ';
		echo '<label>Source <select name="settings[source]">';
		foreach ( array( 'latest', 'ids', 'section' ) as $src ) {
			echo '<option value="' . esc_attr( $src ) . '"' . selected( $src, $v( 'source', 'latest' ), false ) . '>' . esc_html( $src ) . '</option>';
		}
		echo '</select></label> <label>Section slug <input type="text" name="settings[section]" value="' . esc_attr( $v( 'section' ) ) . '"></label> ';
		echo '<label>Count <input type="number" name="settings[count]" value="' . esc_attr( $v( 'count', '5' ) ) . '" min="1" max="10"></label></p>';
		if ( $show_car ) {
			echo '<p><label><input type="checkbox" name="settings[autoplay]" value="1"' . $checked( 'autoplay', false ) . '> Autoplay</label> ';
			echo '<label><input type="checkbox" name="settings[loop]" value="1"' . $checked( 'loop' ) . '> Loop</label> ';
			echo '<label>Slide width % <input type="number" name="settings[slide_width]" value="' . esc_attr( $v( 'slide_width', '0' ) ) . '" min="0" max="100"></label> (0 = CSS default)</p>';
		}
		if ( $show_list ) {
			echo '<p><label><input type="checkbox" name="settings[numbered]" value="1"' . $checked( 'numbered' ) . '> Numbered</label> ';
			echo '<label><input type="checkbox" name="settings[latest_only]" value="1"' . $checked( 'latest_only', false ) . '> Latest only (ignore IDs)</label></p>';
		}
	} elseif ( $show_ad ) {
		echo '<p><label>Slot <input type="text" name="settings[slot]" value="' . esc_attr( $v( 'slot' ) ) . '" placeholder="front_grid_a1"></label> Empty = front_grid_ + cell name.</p>';
	} elseif ( $show_head ) {
		echo '<p><label>Text <input type="text" name="settings[text]" value="' . esc_attr( $v( 'text' ) ) . '"></label> <label>URL <input type="text" name="settings[url]" value="' . esc_attr( $v( 'url' ) ) . '"></label></p>';
	} elseif ( $show_html ) {
		echo '<p><label>HTML <textarea name="settings[html]" rows="3" cols="60">' . esc_textarea( $v( 'html' ) ) . '</textarea></label></p>';
	} elseif ( $show_wid ) {
		echo '<p><label>Widget name <input type="text" name="settings[name]" value="' . esc_attr( $v( 'name' ) ) . '"></label> fires bdg_widget_&lt;name&gt;.</p>';
	}
}

/**
 * The screen.
 */
function bdg_admin_page(): void {
	if ( ! current_user_can( 'edit_posts' ) ) {
		wp_die( esc_html__( 'You do not have permission to open this page.', 'blank-desk-grid' ) );
	}
	$message = bdg_admin_post();
	$key     = bdg_clean_key( (string) ( $_GET['key'] ?? '' ) );
	$grid    = '' !== $key ? bdg_get_grid( $key ) : null;
	echo '<div class="wrap"><h1>' . esc_html__( 'Grid Elements', 'blank-desk-grid' ) . '</h1>';
	if ( '' !== $message ) {
		echo '<div class="notice notice-info"><p>' . esc_html( $message ) . '</p></div>';
	}

	if ( null !== $grid ) {
		$elements  = $grid['layout']['elements'];
		$cells     = bdg_worksheet_cells( $elements );
		$worksheet = bdg_worksheet( $grid['grid_key'] );
		$json      = wp_json_encode( $grid['layout'], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES );
		$revs      = bdg_grid_revisions( $grid['id'], 20 );
		$action_url = admin_url( 'admin.php?page=bdg-grid&key=' . rawurlencode( $grid['grid_key'] ) );
		echo '<h2>' . esc_html( '' !== $grid['title'] ? $grid['title'] : $grid['grid_key'] ) . ' <code>' . esc_html( $grid['grid_key'] ) . '</code></h2>';
		echo '<p>' . esc_html( sprintf( __( 'Surface: %1$s. Version: %2$d. Shortcode: [bd_grid key="%3$s"]', 'blank-desk-grid' ), $grid['surface'], $grid['version'], $grid['grid_key'] ) ) . '</p>';

		// Small preview of the real front-end render.
		echo '<h2>' . esc_html__( 'Preview', 'blank-desk-grid' ) . '</h2>';
		echo '<link rel="stylesheet" href="' . esc_url( BDG_URL . 'assets/grid.css?ver=' . BDG_VERSION ) . '">';
		echo '<script src="' . esc_url( BDG_URL . 'assets/grid.js?ver=' . BDG_VERSION ) . '" defer></script>';
		echo '<div style="max-width:960px;background:#fff;color:#111;padding:16px;border:1px solid #ccd0d4">' . bdg_render_grid( $grid['grid_key'] ) . '</div>';

		// Visual grid map.
		echo '<h2>' . esc_html__( 'Grid map (columns 1-4, rows A-F)', 'blank-desk-grid' ) . '</h2>';
		echo '<p>' . esc_html__( 'Drag an element to another cell to move it (a taken cell replaces the element there). Use the edit link for span and settings.', 'blank-desk-grid' ) . '</p>';
		echo '<table style="border-collapse:collapse;table-layout:fixed;width:100%;max-width:900px"><thead><tr><th style="width:36px"></th>';
		for ( $c = 1; $c <= 4; $c++ ) {
			echo '<th>' . esc_html( (string) $c ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		foreach ( bdg_rows() as $letter ) {
			echo '<tr><th>' . esc_html( $letter ) . '</th>';
			for ( $c = 1; $c <= 4; $c++ ) {
				$cell = $letter . $c;
				$el   = $cells[ $cell ] ?? null;
				if ( null === $el ) {
					echo '<td class="bdg-drop" data-free="' . esc_attr( $cell ) . '" style="border:1px dashed #a7aaad;height:46px;font-size:11px;color:#646970;vertical-align:top;padding:4px">' . esc_html( $cell ) . ' free</td>';
					continue;
				}
				$lead = false;
				foreach ( $elements as $one ) {
					if ( $one['id'] === $el['id'] && $one['cell'] === $cell ) {
						$lead = $one;
						break;
					}
				}
				if ( null === $lead ) {
					echo '<td style="border:1px solid #c3c4c7;background:#f6f7f7"></td>';
					continue;
				}
				echo '<td class="bdg-drag bdg-drop" draggable="true" data-el="' . esc_attr( $lead['id'] ) . '" data-cell="' . esc_attr( $cell ) . '" data-free="' . esc_attr( $cell ) . '" data-occ="' . esc_attr( $lead['id'] ) . '" title="Drag to another cell" style="border:1px solid #2271b1;background:#f0f6fc;vertical-align:top;padding:4px;font-size:11px;cursor:grab"><strong>' . esc_html( $cell ) . '</strong> ' . esc_html( $lead['type'] ) . '<br><code>' . esc_html( $lead['id'] ) . '</code><br><a href="#el-' . esc_attr( $lead['id'] ) . '">edit</a></td>';
			}
			echo '</tr>';
		}
		echo '</tbody></table>';
		echo '<script>(function(){var rest=' . wp_json_encode( esc_url_raw( rest_url( 'blank-desk/v1/grids/' . $grid['grid_key'] . '/apply' ) ) ) . ';var nonce=' . wp_json_encode( wp_create_nonce( 'wp_rest' ) ) . ';var dragId="";document.querySelectorAll(".bdg-drag").forEach(function(td){td.addEventListener("dragstart",function(e){dragId=td.dataset.el;e.dataTransfer.setData("text/plain",dragId);e.dataTransfer.effectAllowed="move";});});document.querySelectorAll(".bdg-drop").forEach(function(td){td.addEventListener("dragover",function(e){if(dragId){e.preventDefault();td.style.background="#e5f5fa";}});td.addEventListener("dragleave",function(){td.style.background="";});td.addEventListener("drop",function(e){e.preventDefault();td.style.background="";var id=dragId||e.dataTransfer.getData("text/plain");var cell=td.dataset.free;if(!id||!cell)return;var ops=[];var occ=td.dataset.occ||"";if(occ&&occ!==id){ops.push({op:"remove",id:occ});}ops.push({op:"move",id:id,cell:cell});td.textContent="Moving...";fetch(rest,{method:"POST",credentials:"same-origin",headers:{"Content-Type":"application/json","X-WP-Nonce":nonce},body:JSON.stringify({operations:ops,note:"admin move "+id+" to "+cell})}).then(function(r){return r.json().then(function(j){return {ok:r.ok,j:j};});}).then(function(res){if(res.ok&&res.j.ok){location.reload();}else{alert("Move failed: "+((res.j&&(res.j.message||res.j.errors))||"unknown"));td.textContent=cell+" free";}}).catch(function(err){alert("Move failed: "+err);td.textContent=cell+" free";});});});})();</script>';

		// Add element.
		echo '<h2>' . esc_html__( 'Add element', 'blank-desk-grid' ) . '</h2>';
		echo '<form method="post" action="' . esc_url( $action_url ) . '" style="max-width:900px">';
		wp_nonce_field( 'bdg_edit_' . $grid['grid_key'] );
		echo '<input type="hidden" name="bdg_action" value="add_element"><input type="hidden" name="grid_key" value="' . esc_attr( $grid['grid_key'] ) . '">';
		echo '<p><label>Type <select name="bdg_type" id="bdg-add-type">';
		foreach ( bdg_type_specs() as $t => $spec ) {
			echo '<option value="' . esc_attr( $t ) . '">' . esc_html( (string) $spec['label'] . ' (' . $t . ')' ) . '</option>';
		}
		echo '</select></label> ';
		echo '<label>Cell <select name="cell">';
		foreach ( bdg_cell_names() as $cn ) {
			echo '<option value="' . esc_attr( $cn ) . '">' . esc_html( $cn ) . '</option>';
		}
		echo '</select></label> ';
		echo '<label>Cols <input type="number" name="cols" value="1" min="1" max="4" style="width:55px"></label> ';
		echo '<label>Rows <input type="number" name="rows" value="1" min="1" max="6" style="width:55px"></label> ';
		echo '<label>Title <input type="text" name="title" value=""></label> ';
		echo '<label><input type="checkbox" name="replace" value="1"> Replace elements in the cells</label></p>';
		echo '<p style="font-size:12px;color:#646970">Story: type story with Post ID, or Source = latest in section with a Section slug. Carousel/list: Source section + Section slug. Ad: leave Slot empty to use front_grid_ + cell.</p>';
		echo '<div style="border:1px solid #dcdcde;padding:8px;background:#fff">';
		foreach ( bdg_types() as $t ) {
			echo '<div class="bdg-type-fields" data-type="' . esc_attr( $t ) . '" style="display:none">';
			bdg_admin_settings_fields( $t, array(), false );
			echo '</div>';
		}
		echo '</div>';
		echo '<script>document.querySelectorAll(".bdg-type-fields").forEach(function(d){d.style.display=d.dataset.type===document.getElementById("bdg-add-type").value?"block":"none";});document.getElementById("bdg-add-type").addEventListener("change",function(){document.querySelectorAll(".bdg-type-fields").forEach(function(d){d.style.display=d.dataset.type===this.value?"block":"none";},this);});</script>';
		echo '<p><label>Note <input type="text" name="note" class="regular-text"></label></p>';
		submit_button( __( 'Add element', 'blank-desk-grid' ) );
		echo '</form>';

		// Element list with edit and remove.
		echo '<h2>' . esc_html__( 'Elements', 'blank-desk-grid' ) . '</h2>';
		if ( empty( $elements ) ) {
			echo '<p>' . esc_html__( 'No elements yet. Add one above.', 'blank-desk-grid' ) . '</p>';
		}
		foreach ( $elements as $el ) {
			echo '<form method="post" action="' . esc_url( $action_url ) . '" id="el-' . esc_attr( $el['id'] ) . '" style="border:1px solid #dcdcde;padding:8px;margin:8px 0;background:#fff">';
			wp_nonce_field( 'bdg_edit_' . $grid['grid_key'] );
			echo '<input type="hidden" name="bdg_action" value="update_element"><input type="hidden" name="grid_key" value="' . esc_attr( $grid['grid_key'] ) . '"><input type="hidden" name="id" value="' . esc_attr( $el['id'] ) . '">';
			echo '<h3 style="margin:0 0 6px">' . esc_html( $el['id'] ) . ' — ' . esc_html( $el['type'] ) . '</h3>';
			echo '<p><label>Cell <select name="cell">';
			foreach ( bdg_cell_names() as $cn ) {
				echo '<option value="' . esc_attr( $cn ) . '"' . selected( $cn, $el['cell'], false ) . '>' . esc_html( $cn ) . '</option>';
			}
			echo '</select></label> <label>Cols <input type="number" name="cols" value="' . (int) $el['span']['cols'] . '" min="1" max="4" style="width:55px"></label> <label>Rows <input type="number" name="rows" value="' . (int) $el['span']['rows'] . '" min="1" max="6" style="width:55px"></label> <label>Title <input type="text" name="title" value="' . esc_attr( (string) $el['title'] ) . '"></label></p>';
			bdg_admin_settings_fields( $el['type'], (array) $el['settings'], true );
			echo '<p><label>Note <input type="text" name="note" class="regular-text"></label></p>';
			submit_button( __( 'Save element', 'blank-desk-grid' ), 'secondary', 'submit', false );
			echo ' <button type="submit" class="button" name="bdg_action" value="remove_element" onclick="return confirm(\'Remove ' . esc_attr( $el['id'] ) . '?\')">' . esc_html__( 'Remove', 'blank-desk-grid' ) . '</button>';
			echo '</form>';
		}

		// Versions.
		if ( ! empty( $revs ) ) {
			echo '<h2>' . esc_html__( 'Saved versions', 'blank-desk-grid' ) . '</h2><table class="widefat striped" style="max-width:900px"><thead><tr><th>Version</th><th>When (UTC)</th><th>Note</th><th>Action</th></tr></thead><tbody>';
			foreach ( $revs as $rev ) {
				echo '<tr><td>v' . (int) $rev['version'] . '</td><td>' . esc_html( (string) $rev['created_at'] ) . '</td><td>' . esc_html( (string) $rev['note'] ) . '</td><td>';
				echo '<form method="post" action="' . esc_url( $action_url ) . '" style="margin:0">';
				wp_nonce_field( 'bdg_edit_' . $grid['grid_key'] );
				echo '<input type="hidden" name="bdg_action" value="restore_version"><input type="hidden" name="grid_key" value="' . esc_attr( $grid['grid_key'] ) . '"><input type="hidden" name="version" value="' . (int) $rev['version'] . '">';
				echo '<button type="submit" class="button button-small">' . esc_html__( 'Restore this version', 'blank-desk-grid' ) . '</button></form></td></tr>';
			}
			echo '</tbody></table>';
		}

		// Look and ad rules.
		echo '<h2>' . esc_html__( 'Look and ad rules', 'blank-desk-grid' ) . '</h2><form method="post" action="' . esc_url( $action_url ) . '" style="max-width:900px">';
		wp_nonce_field( 'bdg_edit_' . $grid['grid_key'] );
		echo '<input type="hidden" name="bdg_action" value="save_settings"><input type="hidden" name="grid_key" value="' . esc_attr( $grid['grid_key'] ) . '">';
		echo '<p><label>Style <select name="bdg_theme_style">';
		foreach ( array( 'default' => 'Default', 'sharp' => 'Sharp (newspaper)', 'soft' => 'Soft (cards)', 'contrast' => 'Contrast (bold frames)' ) as $sv => $sl ) {
			echo '<option value="' . esc_attr( $sv ) . '"' . selected( $sv, bdg_style(), false ) . '>' . esc_html( $sl ) . '</option>';
		}
		echo '</select></label></p>';
		echo '<p><label><input type="checkbox" name="bdg_ad_no_lead" value="1"' . ( get_option( 'bdg_ad_no_lead', 0 ) ? ' checked' : '' ) . '> Block ads in the lead cells (A1-A4)</label></p>';
		echo '<p><label>Excluded paths for ads <input type="text" name="bdg_ad_exclude_paths" class="regular-text" value="' . esc_attr( (string) get_option( 'bdg_ad_exclude_paths', '/account/,/checkout/' ) ) . '"></label></p>';
		echo '<p><label>Webhook actor user ID <input type="number" name="bdg_webhook_user" value="' . (int) get_option( 'bdg_webhook_user', 0 ) . '" min="0"></label> 0 = first administrator</p>';
		submit_button( __( 'Save settings', 'blank-desk-grid' ) );
		echo '</form>';

		// Advanced JSON.
		echo '<h2>' . esc_html__( 'Layout JSON (advanced)', 'blank-desk-grid' ) . '</h2><form method="post" action="' . esc_url( $action_url ) . '">';
		wp_nonce_field( 'bdg_save_' . $grid['grid_key'] );
		echo '<input type="hidden" name="bdg_action" value="save_json"><input type="hidden" name="grid_key" value="' . esc_attr( $grid['grid_key'] ) . '">';
		echo '<p><label>' . esc_html__( 'Note', 'blank-desk-grid' ) . ' <input type="text" name="note" class="regular-text" maxlength="255"></label></p>';
		echo '<textarea name="layout" rows="14" style="width:100%;font-family:monospace">' . esc_textarea( (string) $json ) . '</textarea>';
		submit_button( __( 'Save layout', 'blank-desk-grid' ) );
		echo '</form>';

		echo '<h2>' . esc_html__( 'Worksheet (what Hermes AI reads)', 'blank-desk-grid' ) . '</h2>';
		echo '<textarea readonly rows="14" style="width:100%;font-family:monospace">' . esc_textarea( (string) wp_json_encode( $worksheet, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) ) . '</textarea>';
		echo '<p><a href="' . esc_url( admin_url( 'admin.php?page=bdg-grid' ) ) . '">&larr; ' . esc_html__( 'All grids', 'blank-desk-grid' ) . '</a></p>';
		echo '</div>';

		return;
	}

	$grids = bdg_list_grids();
	echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Key', 'blank-desk-grid' ) . '</th><th>' . esc_html__( 'Title', 'blank-desk-grid' ) . '</th><th>' . esc_html__( 'Surface', 'blank-desk-grid' ) . '</th><th>' . esc_html__( 'Version', 'blank-desk-grid' ) . '</th><th>' . esc_html__( 'Updated', 'blank-desk-grid' ) . '</th></tr></thead><tbody>';
	if ( empty( $grids ) ) {
		echo '<tr><td colspan="5">' . esc_html__( 'No grids yet.', 'blank-desk-grid' ) . '</td></tr>';
	}
	foreach ( $grids as $row ) {
		$url = admin_url( 'admin.php?page=bdg-grid&key=' . rawurlencode( (string) $row['grid_key'] ) );
		echo '<tr><td><a href="' . esc_url( $url ) . '"><code>' . esc_html( (string) $row['grid_key'] ) . '</code></a></td><td>' . esc_html( (string) $row['title'] ) . '</td><td>' . esc_html( (string) $row['surface'] ) . '</td><td>' . (int) $row['version'] . '</td><td>' . esc_html( (string) $row['updated_at'] ) . '</td></tr>';
	}
	echo '</tbody></table>';

	echo '<h2>' . esc_html__( 'New grid', 'blank-desk-grid' ) . '</h2><form method="post">';
	wp_nonce_field( 'bdg_create' );
	echo '<input type="hidden" name="bdg_action" value="create">';
	echo '<p><label>' . esc_html__( 'Key', 'blank-desk-grid' ) . ' <input type="text" name="grid_key" class="regular-text" required pattern="[a-z0-9_-]{1,64}"></label></p>';
	echo '<p><label>' . esc_html__( 'Title', 'blank-desk-grid' ) . ' <input type="text" name="grid_title" class="regular-text"></label></p>';
	echo '<p><label>' . esc_html__( 'Surface', 'blank-desk-grid' ) . ' <select name="grid_surface"><option value="front">front</option><option value="page">page</option><option value="section">section</option><option value="archive">archive</option></select></label></p>';
	submit_button( __( 'Create grid', 'blank-desk-grid' ) );
	echo '</form></div>';
}
