<?php
/**
 * Migration helpers: export and import of editions and articles as plain JSON,
 * plus schema version checks. Designed so the data can move to another system.
 *
 * @package ChangeNewspaper
 */

declare( strict_types = 1 );

namespace ChangeNewspaper\Migration;

defined( 'ABSPATH' ) || exit;

use ChangeNewspaper\Schema;
use ChangeNewspaper\Editions;
use ChangeNewspaper\Articles;

function export_all(): array {
    $editions = \ChangeNewspaper\Editions\all();
    $out = [];
    foreach ( $editions as $e ) {
        $arts = \ChangeNewspaper\Articles\list_for_edition( (int) $e['id'], '', 100000, 0 );
        $out[] = [
            'edition'  => $e,
            'articles' => $arts,
        ];
    }
    return [
        'schema_version' => \ChangeNewspaper\Schema\current_version(),
        'exported_at'    => current_time( 'mysql' ),
        'editions'       => $out,
    ];
}

function export_json(): string {
    return wp_json_encode( export_all(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE );
}

function import_all( array $payload ): array {
    $result = [ 'editions' => 0, 'articles' => 0 ];
    $editions = $payload['editions'] ?? [];
    foreach ( $editions as $block ) {
        $e = $block['edition'] ?? [];
        $id = \ChangeNewspaper\Editions\save( $e );
        $result['editions']++;
        foreach ( (array) ( $block['articles'] ?? [] ) as $a ) {
            $a['edition_id'] = $id;
            \ChangeNewspaper\Articles\save( $a );
            $result['articles']++;
        }
    }
    return $result;
}

function maybe_upgrade(): void {
    if ( \ChangeNewspaper\Schema\needs_upgrade() ) {
        \ChangeNewspaper\Schema\install_or_upgrade();
    }
}
add_action( 'admin_init', __NAMESPACE__ . '\\maybe_upgrade' );
