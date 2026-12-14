<?php
/**
 * Edition management.
 *
 * @package ChangeNewspaper
 */

declare( strict_types = 1 );

namespace ChangeNewspaper\Editions;

defined( 'ABSPATH' ) || exit;

use ChangeNewspaper\Schema;

function all(): array {
    global $wpdb;
    $table = \ChangeNewspaper\Schema\table_editions();
    $rows = $wpdb->get_results( "SELECT * FROM {$table} ORDER BY city ASC", ARRAY_A );
    return is_array( $rows ) ? $rows : [];
}

function get( int $id ): ?array {
    global $wpdb;
    $table = \ChangeNewspaper\Schema\table_editions();
    $row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $id ), ARRAY_A );
    return is_array( $row ) ? $row : null;
}

function get_by_slug( string $slug ): ?array {
    global $wpdb;
    $table = \ChangeNewspaper\Schema\table_editions();
    $row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE slug = %s", $slug ), ARRAY_A );
    return is_array( $row ) ? $row : null;
}

function save( array $data ): int {
    global $wpdb;
    $table = \ChangeNewspaper\Schema\table_editions();
    $now = current_time( 'mysql' );
    $row = [
        'slug'          => sanitize_title( (string) ( $data['slug'] ?? '' ) ),
        'city'          => sanitize_text_field( (string) ( $data['city'] ?? '' ) ),
        'country'       => sanitize_text_field( (string) ( $data['country'] ?? '' ) ),
        'language_code' => sanitize_text_field( (string) ( $data['language_code'] ?? 'en' ) ),
        'mix_local'     => (int) ( $data['mix_local'] ?? 50 ),
        'pinned_ids'    => wp_json_encode( $data['pinned_ids'] ?? [] ),
        'settings'      => wp_json_encode( $data['settings'] ?? [] ),
        'updated_at'    => $now,
    ];

    if ( ! empty( $data['id'] ) ) {
        $wpdb->update( $table, $row, [ 'id' => (int) $data['id'] ] );
        return (int) $data['id'];
    }
    $row['created_at'] = $now;
    $wpdb->insert( $table, $row );
    return (int) $wpdb->insert_id;
}

function seed_default_editions(): void {
    $existing = [];
    foreach ( all() as $e ) {
        $existing[ $e['slug'] ] = true;
    }
    // only seed when nothing exists OR to fill missing ones
    if ( count( $existing ) >= 36 ) {
        return;
    }
    $cities = [
        [ 'slug' => 'sydney', 'city' => 'Sydney', 'country' => 'Australia', 'language_code' => 'en' ],
        [ 'slug' => 'melbourne', 'city' => 'Melbourne', 'country' => 'Australia', 'language_code' => 'en' ],
        [ 'slug' => 'london', 'city' => 'London', 'country' => 'United Kingdom', 'language_code' => 'en' ],
        [ 'slug' => 'manchester', 'city' => 'Manchester', 'country' => 'United Kingdom', 'language_code' => 'en' ],
        [ 'slug' => 'newyork', 'city' => 'New York', 'country' => 'United States', 'language_code' => 'en' ],
        [ 'slug' => 'losangeles', 'city' => 'Los Angeles', 'country' => 'United States', 'language_code' => 'en' ],
        [ 'slug' => 'chicago', 'city' => 'Chicago', 'country' => 'United States', 'language_code' => 'en' ],
        [ 'slug' => 'toronto', 'city' => 'Toronto', 'country' => 'Canada', 'language_code' => 'en' ],
        [ 'slug' => 'paris', 'city' => 'Paris', 'country' => 'France', 'language_code' => 'fr' ],
        [ 'slug' => 'marseille', 'city' => 'Marseille', 'country' => 'France', 'language_code' => 'fr' ],
        [ 'slug' => 'berlin', 'city' => 'Berlin', 'country' => 'Germany', 'language_code' => 'de' ],
        [ 'slug' => 'munich', 'city' => 'Munich', 'country' => 'Germany', 'language_code' => 'de' ],
        [ 'slug' => 'madrid', 'city' => 'Madrid', 'country' => 'Spain', 'language_code' => 'es' ],
        [ 'slug' => 'barcelona', 'city' => 'Barcelona', 'country' => 'Spain', 'language_code' => 'es' ],
        [ 'slug' => 'rome', 'city' => 'Rome', 'country' => 'Italy', 'language_code' => 'it' ],
        [ 'slug' => 'milan', 'city' => 'Milan', 'country' => 'Italy', 'language_code' => 'it' ],
        [ 'slug' => 'lisbon', 'city' => 'Lisbon', 'country' => 'Portugal', 'language_code' => 'pt' ],
        [ 'slug' => 'amsterdam', 'city' => 'Amsterdam', 'country' => 'Netherlands', 'language_code' => 'nl' ],
        [ 'slug' => 'brussels', 'city' => 'Brussels', 'country' => 'Belgium', 'language_code' => 'fr' ],
        [ 'slug' => 'vienna', 'city' => 'Vienna', 'country' => 'Austria', 'language_code' => 'de' ],
        [ 'slug' => 'zurich', 'city' => 'Zurich', 'country' => 'Switzerland', 'language_code' => 'de' ],
        [ 'slug' => 'stockholm', 'city' => 'Stockholm', 'country' => 'Sweden', 'language_code' => 'sv' ],
        [ 'slug' => 'oslo', 'city' => 'Oslo', 'country' => 'Norway', 'language_code' => 'no' ],
        [ 'slug' => 'copenhagen', 'city' => 'Copenhagen', 'country' => 'Denmark', 'language_code' => 'da' ],
        [ 'slug' => 'helsinki', 'city' => 'Helsinki', 'country' => 'Finland', 'language_code' => 'fi' ],
        [ 'slug' => 'warsaw', 'city' => 'Warsaw', 'country' => 'Poland', 'language_code' => 'pl' ],
        [ 'slug' => 'prague', 'city' => 'Prague', 'country' => 'Czech Republic', 'language_code' => 'cs' ],
        [ 'slug' => 'budapest', 'city' => 'Budapest', 'country' => 'Hungary', 'language_code' => 'hu' ],
        [ 'slug' => 'athens', 'city' => 'Athens', 'country' => 'Greece', 'language_code' => 'el' ],
        [ 'slug' => 'istanbul', 'city' => 'Istanbul', 'country' => 'Turkey', 'language_code' => 'tr' ],
        [ 'slug' => 'moscow', 'city' => 'Moscow', 'country' => 'Russia', 'language_code' => 'ru' ],
        [ 'slug' => 'tokyo', 'city' => 'Tokyo', 'country' => 'Japan', 'language_code' => 'ja' ],
        [ 'slug' => 'seoul', 'city' => 'Seoul', 'country' => 'South Korea', 'language_code' => 'ko' ],
        [ 'slug' => 'beijing', 'city' => 'Beijing', 'country' => 'China', 'language_code' => 'zh' ],
        [ 'slug' => 'dubai', 'city' => 'Dubai', 'country' => 'United Arab Emirates', 'language_code' => 'ar' ],
        [ 'slug' => 'singapore', 'city' => 'Singapore', 'country' => 'Singapore', 'language_code' => 'en' ],
    ];
    foreach ( $cities as $c ) {
        if ( isset( $existing[ $c['slug'] ] ) ) {
            continue;
        }
        save( $c );
    }
}
