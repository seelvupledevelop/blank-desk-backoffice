<?php
/**
 * Plain global calls. A theme calls only these names.
 *
 * @package ChangeNewspaper
 */

declare( strict_types = 1 );

defined( 'ABSPATH' ) || exit;

if ( ! function_exists( 'change_newspaper_editions' ) ) {
    function change_newspaper_editions(): array {
        return \ChangeNewspaper\Editions\all();
    }
}

if ( ! function_exists( 'change_newspaper_edition' ) ) {
    function change_newspaper_edition( $id_or_slug ): ?array {
        if ( is_numeric( $id_or_slug ) ) {
            return \ChangeNewspaper\Editions\get( (int) $id_or_slug );
        }
        return \ChangeNewspaper\Editions\get_by_slug( (string) $id_or_slug );
    }
}

if ( ! function_exists( 'change_newspaper_articles' ) ) {
    function change_newspaper_articles( int $edition_id, string $lang = '', int $limit = 30, int $offset = 0 ): array {
        return \ChangeNewspaper\Articles\list_for_edition( $edition_id, $lang, $limit, $offset );
    }
}

if ( ! function_exists( 'change_newspaper_article' ) ) {
    function change_newspaper_article( $id_or_url ): ?array {
        if ( is_numeric( $id_or_url ) ) {
            return \ChangeNewspaper\Articles\get( (int) $id_or_url );
        }
        return \ChangeNewspaper\Articles\get_by_url( (string) $id_or_url );
    }
}

if ( ! function_exists( 'change_newspaper_article_count' ) ) {
    function change_newspaper_article_count( int $edition_id, string $lang = '' ): int {
        return \ChangeNewspaper\Articles\count_for_edition( $edition_id, $lang );
    }
}

if ( ! function_exists( 'change_newspaper_export_json' ) ) {
    function change_newspaper_export_json(): string {
        return \ChangeNewspaper\Migration\export_json();
    }
}

if ( ! function_exists( 'change_newspaper_import_json' ) ) {
    function change_newspaper_import_json( string $json ): array {
        $data = json_decode( $json, true );
        if ( ! is_array( $data ) ) {
            return [ 'editions' => 0, 'articles' => 0 ];
        }
        return \ChangeNewspaper\Migration\import_all( $data );
    }
}

if ( ! function_exists( 'change_newspaper_url' ) ) {
    function change_newspaper_url( string $city_slug, string $lang, string $article_slug, bool $premium = false, bool $sub_flag = false ): string {
        return \ChangeNewspaper\Articles\create_url_path( $city_slug, $lang, $article_slug, $premium, $sub_flag );
    }
}

if ( ! function_exists( 'change_newspaper_english_mirror' ) ) {
    function change_newspaper_english_mirror( string $url_path ): string {
        return \ChangeNewspaper\Articles\english_mirror_url( $url_path );
    }
}
