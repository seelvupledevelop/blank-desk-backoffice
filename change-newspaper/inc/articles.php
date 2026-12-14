<?php
/**
 * Article storage and retrieval.
 *
 * Articles are stored as plain text with embedded code (shortcodes or HTML)
 * in a dedicated table, so reads stay fast at 1000+ articles per month and
 * the data can be exported or migrated as plain text.
 *
 * @package ChangeNewspaper
 */

declare( strict_types = 1 );

namespace ChangeNewspaper\Articles;

defined( 'ABSPATH' ) || exit;

use ChangeNewspaper\Schema;

function create_url_path( string $city_slug, string $lang, string $article_slug, bool $premium = false, bool $sub_flag = false ): string {
    $base = 'Edition-' . ucfirst( $city_slug );
    $lang = strtoupper( $lang );
    $name = $article_slug;
    if ( $premium ) {
        $name .= '-Premium';
    }
    if ( $sub_flag ) {
        $name .= '-sub';
    }
    return '/' . $base . '/' . $lang . '/' . $name;
}

function save( array $data ): int {
    global $wpdb;
    $table = \ChangeNewspaper\Schema\table_articles();
    $now = current_time( 'mysql' );
    $edition_id = (int) ( $data['edition_id'] ?? 0 );
    $lang = sanitize_text_field( (string) ( $data['language_code'] ?? 'en' ) );
    $title = sanitize_text_field( (string) ( $data['title'] ?? '' ) );
    $slug = sanitize_title( (string) ( $data['slug'] ?? $title ) );
    $content = (string) ( $data['content'] ?? '' ); // plain text + embedded code, kept as-is
    $excerpt = sanitize_textarea_field( (string) ( $data['excerpt'] ?? '' ) );
    $author = sanitize_text_field( (string) ( $data['author'] ?? '' ) );
    $status = sanitize_key( (string) ( $data['status'] ?? 'draft' ) );
    $published = $data['published_at'] ?? null;
    $meta = wp_json_encode( $data['meta'] ?? [] );

    $edition = \ChangeNewspaper\Editions\get( $edition_id );
    $city_slug = $edition ? $edition['slug'] : 'city';
    $premium = ! empty( $data['premium'] );
    $sub_flag = ! empty( $data['sub_flag'] );
    $url_path = (string) ( $data['url_path'] ?? create_url_path( $city_slug, $lang, $slug, $premium, $sub_flag ) );

    $row = [
        'edition_id'    => $edition_id,
        'language_code' => $lang,
        'title'         => $title,
        'slug'          => $slug,
        'content'       => $content,
        'excerpt'       => $excerpt,
        'author'        => $author,
        'status'        => $status,
        'published_at'  => $published,
        'updated_at'    => $now,
        'meta'          => $meta,
        'url_path'      => $url_path,
    ];

    if ( ! empty( $data['id'] ) ) {
        $wpdb->update( $table, $row, [ 'id' => (int) $data['id'] ] );
        return (int) $data['id'];
    }
    $row['created_at'] = $now; // not in schema; ignore if missing column
    unset( $row['created_at'] );
    $wpdb->insert( $table, $row );
    return (int) $wpdb->insert_id;
}

function get( int $id ): ?array {
    global $wpdb;
    $table = \ChangeNewspaper\Schema\table_articles();
    $row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $id ), ARRAY_A );
    return decode_row( $row );
}

function get_by_url( string $url_path ): ?array {
    global $wpdb;
    $table = \ChangeNewspaper\Schema\table_articles();
    $row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE url_path = %s LIMIT 1", $url_path ), ARRAY_A );
    return decode_row( $row );
}

function list_for_edition( int $edition_id, string $lang = '', int $limit = 30, int $offset = 0 ): array {
    global $wpdb;
    $table = \ChangeNewspaper\Schema\table_articles();
    $where = 'WHERE edition_id = %d';
    $args = [ $edition_id ];
    if ( $lang !== '' ) {
        $where .= ' AND language_code = %s';
        $args[] = $lang;
    }
    $args[] = $limit;
    $args[] = $offset;
    $sql = "SELECT * FROM {$table} {$where} ORDER BY published_at DESC, id DESC LIMIT %d OFFSET %d";
    $rows = $wpdb->get_results( $wpdb->prepare( $sql, $args ), ARRAY_A );
    $out = [];
    foreach ( (array) $rows as $r ) {
        $out[] = decode_row( $r );
    }
    return $out;
}

function count_for_edition( int $edition_id, string $lang = '' ): int {
    global $wpdb;
    $table = \ChangeNewspaper\Schema\table_articles();
    if ( $lang === '' ) {
        return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE edition_id = %d", $edition_id ) );
    }
    return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE edition_id = %d AND language_code = %s", $edition_id, $lang ) );
}

function decode_row( $row ): ?array {
    if ( ! is_array( $row ) ) {
        return null;
    }
    $row['pinned'] = false;
    $row['meta'] = json_decode( (string) ( $row['meta'] ?? '[]' ), true );
    if ( ! is_array( $row['meta'] ) ) {
        $row['meta'] = [];
    }
    return $row;
}

function english_mirror_url( string $url_path ): string {
    // Replace the language segment with EN.
    return preg_replace( '#/(EN|[A-Z]{2})/#', '/EN/', $url_path, 1 ) ?? $url_path;
}
