<?php
/**
 * Admin screen for managing city editions.
 *
 * @package ChangeNewspaper
 */

declare( strict_types = 1 );

namespace ChangeNewspaper\Admin;

defined( 'ABSPATH' ) || exit;

use ChangeNewspaper\Editions;
use ChangeNewspaper\Schema;

function language_options(): array {
    if ( function_exists( 'change_paper_languages' ) ) {
        $langs = change_paper_languages();
        if ( is_array( $langs ) && $langs ) {
            return $langs;
        }
    }
    return [
        'en' => 'English', 'ar' => 'Arabic', 'de' => 'German', 'es' => 'Spanish',
        'fr' => 'French', 'it' => 'Italian', 'ja' => 'Japanese', 'ko' => 'Korean',
        'nl' => 'Dutch', 'pl' => 'Polish', 'pt' => 'Portuguese', 'ru' => 'Russian',
        'sv' => 'Swedish', 'tr' => 'Turkish', 'zh' => 'Chinese', 'cs' => 'Czech',
        'da' => 'Danish', 'el' => 'Greek', 'fi' => 'Finnish', 'hu' => 'Hungarian',
        'no' => 'Norwegian',
    ];
}

function menu(): void {
    add_menu_page(
        'Newspaper',
        'Newspaper',
        'manage_options',
        'change-newspaper',
        __NAMESPACE__ . '\\render_list',
        'dashicons-admin-site-alt3',
        30
    );
    add_submenu_page(
        'change-newspaper',
        'Editions',
        'Editions',
        'manage_options',
        'change-newspaper',
        __NAMESPACE__ . '\\render_list'
    );
    add_submenu_page(
        'change-newspaper',
        'Add edition',
        'Add edition',
        'manage_options',
        'change-newspaper-edit',
        __NAMESPACE__ . '\\render_edit'
    );
}
add_action( 'admin_menu', __NAMESPACE__ . '\\menu' );
add_action( 'admin_init', function () {
    if ( current_user_can( 'manage_options' ) ) {
        \ChangeNewspaper\Editions\seed_default_editions();
    }
} );

function render_list(): void {
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_die( 'No permission.' );
    }
    $editions = Editions\all();
    echo '<div class="wrap"><h1>Editions</h1>';
    echo '<p><a class="button button-primary" href="' . esc_url( admin_url( 'admin.php?page=change-newspaper-edit' ) ) . '">Add new edition</a></p>';
    echo '<table class="widefat striped"><thead><tr><th>City</th><th>Slug</th><th>Country</th><th>Language</th><th>Local/World mix</th><th>Pinned</th><th>Actions</th></tr></thead><tbody>';
    foreach ( $editions as $e ) {
        $pinned = json_decode( (string) $e['pinned_ids'], true );
        $pinned_txt = is_array( $pinned ) ? implode( ', ', $pinned ) : '';
        $edit_url = admin_url( 'admin.php?page=change-newspaper-edit&id=' . (int) $e['id'] );
        $del_url = wp_nonce_url( admin_url( 'admin.php?page=change-newspaper&action=delete&id=' . (int) $e['id'] ), 'cn_delete_' . (int) $e['id'] );
        echo '<tr>';
        echo '<td>' . esc_html( $e['city'] ) . '</td>';
        echo '<td>' . esc_html( $e['slug'] ) . '</td>';
        echo '<td>' . esc_html( $e['country'] ) . '</td>';
        echo '<td>' . esc_html( $e['language_code'] ) . '</td>';
        echo '<td>' . (int) $e['mix_local'] . '% local</td>';
        echo '<td>' . esc_html( $pinned_txt ) . '</td>';
        echo '<td><a href="' . esc_url( $edit_url ) . '">Edit</a> | <a href="' . esc_url( $del_url ) . '" onclick="return confirm(\'Delete?\')">Delete</a></td>';
        echo '</tr>';
    }
    if ( ! $editions ) {
        echo '<tr><td colspan="7">No editions yet.</td></tr>';
    }
    echo '</tbody></table></div>';

    // handle delete
    if ( isset( $_GET['action'], $_GET['id'] ) && $_GET['action'] === 'delete' ) {
        $id = (int) $_GET['id'];
        if ( wp_verify_nonce( $_GET['_wpnonce'] ?? '', 'cn_delete_' . $id ) ) {
            global $wpdb;
            $wpdb->delete( Schema\table_editions(), [ 'id' => $id ] );
            echo '<div class="updated"><p>Deleted.</p></div>';
        }
    }
}

function render_edit(): void {
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_die( 'No permission.' );
    }
    $id = isset( $_GET['id'] ) ? (int) $_GET['id'] : 0;
    $edition = $id ? Editions\get( $id ) : null;

    if ( $_SERVER['REQUEST_METHOD'] === 'POST' && isset( $_POST['cn_save'] ) ) {
        check_admin_referer( 'cn_edit_edition' );
        $pinned_raw = (string) ( $_POST['pinned_ids'] ?? '' );
        $pinned = [];
        foreach ( preg_split( '/[\s,]+/', $pinned_raw ) as $v ) {
            $v = trim( $v );
            if ( $v !== '' && is_numeric( $v ) ) {
                $pinned[] = (int) $v;
            }
        }
        $settings_raw = (string) ( $_POST['settings'] ?? '' );
        $settings = [];
        if ( $settings_raw !== '' ) {
            $dec = json_decode( $settings_raw, true );
            if ( is_array( $dec ) ) {
                $settings = $dec;
            }
        }
        $data = [
            'id'            => $id ?: null,
            'slug'          => sanitize_title( (string) ( $_POST['slug'] ?? '' ) ),
            'city'          => sanitize_text_field( (string) ( $_POST['city'] ?? '' ) ),
            'country'       => sanitize_text_field( (string) ( $_POST['country'] ?? '' ) ),
            'language_code' => sanitize_text_field( (string) ( $_POST['language_code'] ?? 'en' ) ),
            'mix_local'     => (int) ( $_POST['mix_local'] ?? 50 ),
            'pinned_ids'    => $pinned,
            'settings'      => $settings,
        ];
        $new_id = Editions\save( $data );
        echo '<div class="updated"><p>Saved (id ' . (int) $new_id . ').</p></div>';
        $id = $new_id;
        $edition = Editions\get( $id );
    }

    $slug = $edition['slug'] ?? '';
    $city = $edition['city'] ?? '';
    $country = $edition['country'] ?? '';
    $lang = $edition['language_code'] ?? 'en';
    $mix = isset( $edition['mix_local'] ) ? (int) $edition['mix_local'] : 50;
    $pinned_arr = [];
    if ( $edition ) {
        $dec = json_decode( (string) $edition['pinned_ids'], true );
        if ( is_array( $dec ) ) {
            $pinned_arr = $dec;
        }
    }
    $pinned_txt = implode( "\n", $pinned_arr );
    $settings_txt = '';
    if ( $edition ) {
        $dec = json_decode( (string) $edition['settings'], true );
        if ( is_array( $dec ) ) {
            $settings_txt = wp_json_encode( $dec, JSON_PRETTY_PRINT );
        } else {
            $settings_txt = (string) $edition['settings'];
        }
    }

    echo '<div class="wrap"><h1>' . ( $id ? 'Edit edition' : 'Add edition' ) . '</h1>';
    echo '<form method="post">';
    wp_nonce_field( 'cn_edit_edition' );
    echo '<table class="form-table"><tbody>';
    echo '<tr><th><label for="slug">Slug</label></th><td><input name="slug" id="slug" type="text" value="' . esc_attr( $slug ) . '" class="regular-text" required></td></tr>';
    echo '<tr><th><label for="city">City</label></th><td><input name="city" id="city" type="text" value="' . esc_attr( $city ) . '" class="regular-text" required></td></tr>';
    echo '<tr><th><label for="country">Country</label></th><td><input name="country" id="country" type="text" value="' . esc_attr( $country ) . '" class="regular-text"></td></tr>';
    echo '<tr><th><label for="language_code">Language</label></th><td><select name="language_code" id="language_code">';
    foreach ( language_options() as $code => $name ) {
        echo '<option value="' . esc_attr( $code ) . '"' . selected( $lang, $code, false ) . '>' . esc_html( $name ) . ' (' . esc_html( $code ) . ')</option>';
    }
    echo '</select></td></tr>';
    echo '<tr><th><label for="mix_local">Local / world mix (%)</label></th><td><input name="mix_local" id="mix_local" type="number" min="0" max="100" value="' . (int) $mix . '"> % local (rest is world)</td></tr>';
    echo '<tr><th><label for="pinned_ids">Pinned article IDs</label></th><td><textarea name="pinned_ids" id="pinned_ids" rows="5" cols="40">' . esc_textarea( $pinned_txt ) . '</textarea><p class="description">One article ID per line. Pinned major articles show first.</p></td></tr>';
    echo '<tr><th><label for="settings">Settings (JSON)</label></th><td><textarea name="settings" id="settings" rows="8" cols="60">' . esc_textarea( $settings_txt ) . '</textarea></td></tr>';
    echo '</tbody></table>';
    echo '<p class="submit"><button type="submit" name="cn_save" class="button button-primary">Save edition</button></p>';
    echo '</form></div>';
}
