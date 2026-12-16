<?php
/**
 * Breaking Popup front end: current desk/language view, scope checks, the
 * bottom-right card, asset enqueue and preview markup.
 */
declare(strict_types=1);
defined('ABSPATH')||exit;

use EclecticEdition\BlankDesk\BreakingPopup\Model;

/** Current desk view from the theme helper or the core query vars. */
function bd_popup_current_view(): array {
    $view = [];
    if (function_exists('ec_current_view')) {
        $raw = ec_current_view();
        if (is_array($raw) && (!empty($raw['edition']) || !empty($raw['desk']))) {
            $desk = (string)($raw['edition'] ?? $raw['desk'] ?? '');
            if (function_exists('ec_slug_to_code')) {
                $mapped = ec_slug_to_code($desk);
                if (is_string($mapped) && $mapped !== '') $desk = $mapped;
            }
            $view = [
                'desk' => sanitize_key($desk),
                'language' => sanitize_key((string)($raw['lang'] ?? $raw['language'] ?? '')),
                'mode' => (string)($raw['mode'] ?? ''),
                'post_id' => (int)($raw['post_id'] ?? 0),
            ];
        }
    }
    if ($view === []) {
        if (function_exists('is_singular') && is_singular()) {
            $postId = (int)get_queried_object_id();
            if ($postId < 1) $postId = (int)get_the_ID();
            if ($postId > 0) {
                $desk = sanitize_key((string)get_post_meta($postId, 'bd_edition', true));
                $lang = sanitize_key((string)get_post_meta($postId, 'bd_language', true));
                if ($desk !== '') {
                    $view = [
                        'desk' => $desk,
                        'language' => $lang,
                        'mode' => 'article',
                        'post_id' => $postId,
                    ];
                }
            }
        }
        if ($view === [] && function_exists('get_query_var')) {
            $desk = sanitize_key((string)get_query_var('bd_edition'));
            if ($desk !== '') {
                $view = [
                    'desk' => $desk,
                    'language' => sanitize_key((string)get_query_var('bd_language')),
                    'mode' => 'landing',
                    'post_id' => 0,
                ];
            }
        }
    }
    $view = [
        'desk' => sanitize_key((string)($view['desk'] ?? '')),
        'language' => sanitize_key((string)($view['language'] ?? '')),
        'mode' => (string)($view['mode'] ?? ''),
        'post_id' => (int)($view['post_id'] ?? 0),
    ];
    $filtered = apply_filters('bd_popup_current_view', $view);
    if (!is_array($filtered)) return $view;
    return [
        'desk' => sanitize_key((string)($filtered['desk'] ?? '')),
        'language' => sanitize_key((string)($filtered['language'] ?? '')),
        'mode' => (string)($filtered['mode'] ?? ''),
        'post_id' => (int)($filtered['post_id'] ?? 0),
    ];
}

/** Standard page context where a reader popup may render. */
function bd_popup_allowed_context(): bool {
    $allowed = true;
    if (is_admin()) $allowed = false;
    if (defined('REST_REQUEST') && REST_REQUEST) $allowed = false;
    if (defined('WP_CLI') && WP_CLI) $allowed = false;
    if (function_exists('is_feed') && is_feed()) $allowed = false;
    if (function_exists('is_preview') && is_preview()) $allowed = false;
    if (function_exists('is_404') && is_404()) $allowed = false;
    if (function_exists('is_customize_preview') && is_customize_preview()) $allowed = false;
    if (function_exists('wp_is_json_request') && wp_is_json_request()) $allowed = false;
    return (bool)apply_filters('bd_popup_allowed_context', $allowed);
}

/** Scope check and newest eligible approved popup for the current view. */
function bd_popup_front_record(?array $view = null): ?array {
    if ($view === null) {
        if (!bd_popup_allowed_context()) return null;
        $view = bd_popup_current_view();
    } else {
        $view = apply_filters('bd_popup_current_view', $view);
        if (!is_array($view)) return null;
    }
    $desk = sanitize_key((string)($view['desk'] ?? $view['edition'] ?? ''));
    $language = sanitize_key((string)($view['language'] ?? $view['lang'] ?? ''));
    $mode = strtolower(trim((string)($view['mode'] ?? '')));
    $postId = (int)($view['post_id'] ?? 0);
    if ($desk === '' || $desk === 'global' || $language === '') return null;
    if (in_array($mode, ['chooser', 'global', 'world', 'admin', 'search', '404'], true)) return null;

    if ($postId > 0) {
        $post = get_post($postId);
        if (!$post) return null;
        $postDesk = sanitize_key((string)get_post_meta($postId, 'bd_edition', true));
        $postLang = sanitize_key((string)get_post_meta($postId, 'bd_language', true));
        if ($postDesk !== '' && $postDesk !== $desk) return null;
        if ($postLang !== '' && $postLang !== $language) return null;
    }

    $rows = bd_popup_list(['desk' => $desk, 'language' => $language, 'state' => 'approved', 'limit' => 25]);
    $nowUtc = gmdate('Y-m-d H:i:s');
    $nowClock = current_time('H:i');
    foreach ($rows as $row) {
        $storyId = (int)$row['story_id'];
        if ($storyId < 1) continue;
        if ($postId > 0 && $storyId === $postId) continue;
        $story = get_post($storyId);
        if (!$story || $story->post_status !== 'publish') continue;
        if (in_array($story->post_type, ['revision', 'attachment', 'nav_menu_item'], true)) continue;
        if (!empty($row['expires_at']) && (string)$row['expires_at'] <= $nowUtc) continue;
        $settings = bd_popup_settings($desk);
        if (empty($settings['enabled'])) continue;
        if (!Model::meetsMinimumTier((string)$row['tier'], (string)$settings['min_tier'])) continue;
        if (Model::inQuietHours($nowClock, (string)$settings['quiet_start'], (string)$settings['quiet_end'])) continue;
        $leadRaw = (string)get_post_meta($storyId, 'bd_lead', true);
        if ($leadRaw === '') $leadRaw = (string)$story->post_excerpt;
        if ($leadRaw === '') $leadRaw = (string)$story->post_content;
        $record = $row;
        $record['headline'] = (string)$story->post_title;
        $record['lead'] = Model::trimLead($leadRaw, 160);
        $record['url'] = bd_popup_story_url($storyId);
        $record['desk_name'] = bd_popup_desk_label($desk);
        $record['eyebrow'] = sprintf(__('New from %s desk', 'blank-desk-breaking-popup'), $record['desk_name']);
        $record = apply_filters('bd_popup_front_record', $record, $view);
        return is_array($record) ? $record : null;
    }
    return null;
}

/** True when the current page should show a popup card. */
function bd_popup_should_show(?array $view = null): bool {
    return bd_popup_front_record($view) !== null;
}

/** Reader card inner content, shared by the front end and preview. */
function bd_popup_card_inner(array $record, bool $withClose = true, string $titleId = 'bd-bp-title'): string {
    $headline = (string)($record['headline'] ?? $record['title'] ?? '');
    $lead = (string)($record['lead'] ?? '');
    $eyebrow = (string)($record['eyebrow'] ?? sprintf(__('New from %s desk', 'blank-desk-breaking-popup'), (string)($record['desk_name'] ?? $record['desk_label'] ?? $record['desk'] ?? '')));
    $url = (string)($record['url'] ?? bd_popup_story_url((int)($record['story_id'] ?? 0)));
    $h = '<p class="bd-bp__live" aria-live="polite" data-bd-bp-live></p>';
    if ($withClose) {
        $h .= '<button type="button" class="bd-bp__close" data-bd-bp-close aria-label="' . esc_attr__('Close this popup', 'blank-desk-breaking-popup') . '">&#215;</button>';
    }
    $h .= '<p class="bd-bp__eyebrow">' . esc_html($eyebrow) . '</p>';
    $h .= '<h2 id="' . esc_attr($titleId) . '">' . esc_html($headline) . '</h2>';
    if ($lead !== '') $h .= '<p class="bd-bp__lead">' . esc_html($lead) . '</p>';
    $h .= '<div class="bd-bp__actions">';
    $h .= '<a class="bd-bp__btn" data-bd-bp-link href="' . esc_url($url) . '">' . esc_html__('Read story', 'blank-desk-breaking-popup') . '</a>';
    if ($withClose) {
        $h .= '<button type="button" class="bd-bp__link" data-bd-bp-close>' . esc_html__('Close', 'blank-desk-breaking-popup') . '</button>';
    }
    $h .= '</div>';
    return $h;
}

/** Markup for the floating card. Empty when no popup should show. */
function bd_popup_notice_html(?array $record = null): string {
    if ($record === null) $record = bd_popup_front_record();
    if (!$record) return '';
    $settings = bd_popup_settings((string)($record['desk'] ?? ''));
    $h = '<aside id="bd-bp-popup" class="bd-bp" role="region" aria-labelledby="bd-bp-title" data-bd-bp'
        . ' data-popup-id="' . esc_attr((string)(int)($record['id'] ?? 0)) . '"'
        . ' data-story-id="' . esc_attr((string)(int)($record['story_id'] ?? 0)) . '"'
        . ' data-desk="' . esc_attr((string)($record['desk'] ?? '')) . '"'
        . ' data-language="' . esc_attr((string)($record['language'] ?? '')) . '"'
        . ' data-version="' . esc_attr(BD_POPUP_VERSION) . '"'
        . ' data-cooldown-minutes="' . esc_attr((string)(int)($settings['cooldown_minutes'] ?? 0)) . '"'
        . ' data-max-session="' . esc_attr((string)(int)($settings['max_per_session'] ?? 3)) . '"'
        . ' data-event-url="' . esc_attr(rest_url('blank-desk/v1/breaking-popup/event')) . '"'
        . ' hidden>';
    $h .= bd_popup_card_inner($record, true, 'bd-bp-title');
    $h .= '</aside>';
    return $h;
}

/** Enqueue the card styles and script only when the card will render. */
function bd_popup_enqueue_assets(): void {
    if (!bd_popup_should_show()) return;
    wp_enqueue_style('bd-bp-popup', BD_POPUP_URL . 'assets/popup.css', [], BD_POPUP_VERSION);
    wp_enqueue_script('bd-bp-popup', BD_POPUP_URL . 'assets/popup.js', [], BD_POPUP_VERSION, true);
}
add_action('wp_enqueue_scripts', 'bd_popup_enqueue_assets', 30);

function bd_popup_print_notice(): void {
    $html = bd_popup_notice_html();
    if ($html !== '') echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in bd_popup_notice_html().
}
add_action('wp_footer', 'bd_popup_print_notice', 16);

/** Preview data and HTML for one story, without creating a queue row. */
function bd_popup_preview_payload(int $story_id, array $args = []): array|WP_Error {
    if ($story_id < 1 || !get_post($story_id)) {
        return new WP_Error('bd_popup_no_story', 'Story not found', ['status' => 404]);
    }
    $story = get_post($story_id);
    if (!$story) return new WP_Error('bd_popup_no_story', 'Story not found', ['status' => 404]);
    $desk = isset($args['desk']) && trim((string)$args['desk']) !== ''
        ? sanitize_key((string)$args['desk'])
        : sanitize_key((string)get_post_meta($story_id, 'bd_edition', true));
    if ($desk === '') $desk = 'global';
    $language = isset($args['language']) && trim((string)$args['language']) !== ''
        ? sanitize_key((string)$args['language'])
        : sanitize_key((string)get_post_meta($story_id, 'bd_language', true));
    if ($language === '') $language = 'en';
    $tier = bd_popup_importance_tier($story_id);
    if ($tier === '' && isset($args['tier']) && Model::validTier((string)$args['tier'])) $tier = (string)$args['tier'];
    if ($tier === '') $tier = 'breaking';
    $leadRaw = (string)get_post_meta($story_id, 'bd_lead', true);
    if ($leadRaw === '') $leadRaw = (string)$story->post_excerpt;
    if ($leadRaw === '') $leadRaw = (string)$story->post_content;
    $deskName = bd_popup_desk_label($desk);
    $record = [
        'id' => 0,
        'story_id' => $story_id,
        'title' => (string)$story->post_title,
        'headline' => (string)$story->post_title,
        'lead' => Model::trimLead($leadRaw, 160),
        'url' => bd_popup_story_url($story_id),
        'desk' => $desk,
        'desk_label' => $deskName,
        'desk_name' => $deskName,
        'language' => $language,
        'tier' => $tier,
        'state' => 'preview',
        'eyebrow' => sprintf(__('New from %s desk', 'blank-desk-breaking-popup'), $deskName),
    ];
    $html = '<aside class="bd-bp bd-bp--preview" role="region" aria-labelledby="bd-bp-preview-title">'
        . bd_popup_card_inner($record, false, 'bd-bp-preview-title')
        . '</aside>';
    return [
        'ok' => true,
        'story_id' => $story_id,
        'title' => $record['headline'],
        'headline' => $record['headline'],
        'lead' => $record['lead'],
        'url' => $record['url'],
        'desk' => $desk,
        'desk_name' => $deskName,
        'language' => $language,
        'tier' => $tier,
        'preview' => true,
        'html' => $html,
    ];
}
