<?php
/**
 * Story Importance admin: edit-screen meta box and one overview screen.
 * Uses the Blank Desk admin shell when it is active and plain WordPress
 * markup on any other theme or setup.
 */
declare(strict_types=1);
defined('ABSPATH')||exit;

use EclecticEdition\BlankDesk\StoryImportance\Model;

add_action('add_meta_boxes','bd_importance_add_meta_box');
add_action('save_post','bd_importance_save_meta_box',10,3);
add_action('admin_menu','bd_importance_admin_menu',21);
add_action('admin_enqueue_scripts','bd_importance_admin_assets');
add_action('admin_notices','bd_importance_admin_error_notice');

/** Post types that show the importance box. Filterable. */
function bd_importance_post_types(): array {
    $types=apply_filters('bd_importance_post_types',['post','bd_story']);
    return is_array($types)?array_values(array_map('strval',$types)):['post','bd_story'];
}

function bd_importance_add_meta_box(): void {
    foreach(bd_importance_post_types() as $type){
        add_meta_box('bd-story-importance','Story Importance','bd_importance_meta_box',$type,'side','high');
    }
}

function bd_importance_meta_box(WP_Post $post): void {
    $rec=bd_importance_get((int)$post->ID);
    $reasons=implode("\n",$rec['reasons']);
    $evidence=implode("\n",$rec['evidence']);
    $scope=$rec['scope'];
    if($scope===''){
        $edition=strtolower((string)get_post_meta((int)$post->ID,'bd_edition',true));
        $scope=$edition==='global'?'world':'local';
    }
    $category=$rec['category'];
    if($category===''){
        $raw=(string)get_post_meta((int)$post->ID,'bd_primary_section',true);
        $category=Model::normalizeCategory($raw) ?: 'publicLife';
    }
    wp_nonce_field('bd_importance_save','bd_importance_nonce');
    echo '<div class="bd-imp-box">';
    echo '<p><label for="bd-imp-tier"><strong>Importance tier</strong></label><br>';
    echo '<select id="bd-imp-tier" name="bd_importance_tier">';
    foreach(Model::tiers() as $key=>$label){
        echo '<option value="'.esc_attr($key).'"'.selected($rec['tier'],$key,false).'>'.esc_html($label).'</option>';
    }
    echo '</select></p>';
    echo '<p><label for="bd-imp-scope"><strong>Scope</strong></label><br>';
    echo '<select id="bd-imp-scope" name="bd_importance_scope">';
    foreach(Model::scopes() as $key){
        echo '<option value="'.esc_attr($key).'"'.selected($scope,$key,false).'>'.esc_html(ucfirst($key)).'</option>';
    }
    echo '</select></p>';
    echo '<p><label for="bd-imp-category"><strong>Category</strong></label><br>';
    echo '<select id="bd-imp-category" name="bd_importance_category">';
    foreach(Model::categories() as $key=>$label){
        echo '<option value="'.esc_attr($key).'"'.selected($category,$key,false).'>'.esc_html($label).'</option>';
    }
    echo '</select></p>';
    echo '<p><label for="bd-imp-category-score"><strong>Category score (0-100)</strong></label><br>';
    echo '<input id="bd-imp-category-score" type="number" min="0" max="100" step="1" name="bd_importance_category_score" value="'.esc_attr((string)$rec['category_score']).'"></p>';
    echo '<p><label for="bd-imp-score"><strong>Overall score (0-100)</strong></label><br>';
    echo '<input id="bd-imp-score" type="number" min="0" max="100" step="1" name="bd_importance_score" value="'.esc_attr((string)$rec['overall_score']).'"></p>';
    echo '<p class="description">Source: '.esc_html((string)$rec['source']).' · Scored revision: '.esc_html((string)$rec['scored_revision']).' · Probability weight: '.esc_html((string)$rec['probability_weight']).'</p>';
    echo '<p><label for="bd-imp-reasons"><strong>Reasons</strong> (one per line)</label><br>';
    echo '<textarea id="bd-imp-reasons" name="bd_importance_reasons" rows="3" class="widefat">'.esc_textarea($reasons).'</textarea></p>';
    echo '<p><label for="bd-imp-evidence"><strong>Evidence</strong> (links or notes, one per line)</label><br>';
    echo '<textarea id="bd-imp-evidence" name="bd_importance_evidence" rows="2" class="widefat">'.esc_textarea($evidence).'</textarea></p>';
    echo '<p><label><input type="checkbox" name="bd_importance_popup_allowed" value="1"'.checked($rec['popup_allowed'],true,false).'> Allow news popup</label></p>';
    echo '<p><label for="bd-imp-popup-priority"><strong>Popup priority (0-100)</strong></label><br>';
    echo '<input id="bd-imp-popup-priority" type="number" min="0" max="100" step="1" name="bd_importance_popup_priority" value="'.esc_attr((string)$rec['popup_priority']).'"></p>';
    echo '<p><label for="bd-imp-expires"><strong>Popup expiry</strong> (UTC)</label><br>';
    echo '<input id="bd-imp-expires" type="text" name="bd_importance_popup_expires_at" class="widefat" placeholder="YYYY-MM-DD HH:MM:SS" value="'.esc_attr((string)$rec['popup_expires_at']).'"></p>';
    echo '<p><label for="bd-imp-homepage"><strong>Homepage weight (0-100)</strong></label><br>';
    echo '<input id="bd-imp-homepage" type="number" min="0" max="100" step="1" name="bd_importance_homepage_weight" value="'.esc_attr((string)$rec['homepage_weight']).'"></p>';
    echo '<p><label><input type="checkbox" name="bd_importance_reset" value="1"> Reset to automatic (remove saved importance)</label></p>';
    echo '<p class="description">Version '.esc_html((string)$rec['importance_version']).($rec['updated_at']!==''?' · '.esc_html((string)$rec['updated_at']).' UTC':'').'</p>';
    echo '</div>';
}

/** Save the meta box values on story edit. */
function bd_importance_save_meta_box(int $post_id, $post, bool $update): void {
    if(!isset($_POST['bd_importance_nonce'])) return;
    $nonce=sanitize_text_field(wp_unslash((string)$_POST['bd_importance_nonce']));
    if(!wp_verify_nonce($nonce,'bd_importance_save')) return;
    if(defined('DOING_AUTOSAVE')&&DOING_AUTOSAVE) return;
    if(wp_is_post_revision($post_id)) return;
    if(!($post instanceof WP_Post)) return;
    if(!in_array($post->post_type,bd_importance_post_types(),true)) return;
    if(!current_user_can('edit_post',$post_id)) return;

    $uid=get_current_user_id();
    if(!empty($_POST['bd_importance_reset'])){
        bd_importance_clear($post_id,$uid,'admin');
        return;
    }
    $input=[
        'scope'=>sanitize_text_field(wp_unslash((string)($_POST['bd_importance_scope']??''))),
        'category'=>sanitize_text_field(wp_unslash((string)($_POST['bd_importance_category']??''))),
        'category_score'=>sanitize_text_field(wp_unslash((string)($_POST['bd_importance_category_score']??'0'))),
        'tier'=>sanitize_text_field(wp_unslash((string)($_POST['bd_importance_tier']??''))),
        'score'=>sanitize_text_field(wp_unslash((string)($_POST['bd_importance_score']??'0'))),
        'reasons'=>wp_unslash((string)($_POST['bd_importance_reasons']??'')),
        'evidence'=>wp_unslash((string)($_POST['bd_importance_evidence']??'')),
        'popup_allowed'=>!empty($_POST['bd_importance_popup_allowed']),
        'popup_priority'=>sanitize_text_field(wp_unslash((string)($_POST['bd_importance_popup_priority']??'0'))),
        'popup_expires_at'=>sanitize_text_field(wp_unslash((string)($_POST['bd_importance_popup_expires_at']??''))),
        'homepage_weight'=>sanitize_text_field(wp_unslash((string)($_POST['bd_importance_homepage_weight']??'0'))),
    ];
    $out=bd_importance_set($post_id,$input,$uid,'admin');
    if(is_wp_error($out)){
        set_transient('bd_importance_error_'.$uid,$out->get_error_message(),60);
    }
}

/** Show a save error once for the current user. */
function bd_importance_admin_error_notice(): void {
    if(!is_user_logged_in()) return;
    $key='bd_importance_error_'.get_current_user_id();
    $msg=get_transient($key);
    if(!is_string($msg)||$msg==='') return;
    delete_transient($key);
    echo '<div class="notice notice-error"><p>'.esc_html($msg).'</p></div>';
}

/** Register the overview screen, under Blank Desk when it is active. */
function bd_importance_admin_menu(): void {
    $title='Story Importance'; $cap='edit_posts'; $slug='bd-story-importance';
    if(function_exists('bd_admin_page')){
        add_submenu_page('bd',$title,$title,$cap,$slug,'bd_importance_admin_page');
    } else {
        add_menu_page($title,$title,$cap,$slug,'bd_importance_admin_page','dashicons-star-filled',59);
    }
}

function bd_importance_admin_assets(string $hook): void {
    if(!str_contains($hook,'bd-story-importance')&&!in_array($hook,['post.php','post-new.php'],true)) return;
    wp_enqueue_style('bd-importance-admin',defined('BD_IMPORTANCE_URL')?BD_IMPORTANCE_URL.'assets/admin.css':'',[],defined('BD_IMPORTANCE_VERSION')?BD_IMPORTANCE_VERSION:'1.0.0');
}

/** Overview screen: recent importance records. */
function bd_importance_admin_page(): void {
    if(!current_user_can('edit_posts')){
        wp_die(esc_html__('Not allowed.'),'',['response'=>403]);
    }
    $tier=isset($_GET['tier'])&&is_string($_GET['tier'])?sanitize_key(wp_unslash($_GET['tier'])):'';
    if($tier!==''&&!Model::validTier($tier)) $tier='';
    $args=['limit'=>50];
    if($tier!=='') $args['tier']=$tier;
    $rows=bd_importance_list($args);
    $shell=function_exists('bd_ui_page_open');
    if($shell){
        bd_ui_page_open();
        bd_ui_header('Story Importance','Score, tier, popup flag and homepage weight per story. Edit them in the Story Importance box on each story.');
    } else {
        echo '<div class="wrap"><h1>'.esc_html__('Story Importance').'</h1>';
        echo '<p>'.esc_html__('Score, tier, popup flag and homepage weight per story. Edit them in the Story Importance box on each story.').'</p>';
    }
    echo '<form method="get" class="bd-imp-filter"><input type="hidden" name="page" value="bd-story-importance">';
    echo '<label for="bd-imp-filter-tier">Tier</label> <select id="bd-imp-filter-tier" name="tier">';
    echo '<option value="">All tiers</option>';
    foreach(Model::tiers() as $key=>$label){
        echo '<option value="'.esc_attr($key).'"'.selected($tier,$key,false).'>'.esc_html($label).'</option>';
    }
    echo '</select> <button type="submit" class="button">Filter</button></form>';
    if($rows===[]){
        echo '<p>'.esc_html__('No stories have importance records yet.').'</p>';
    } else {
        if($shell) bd_ui_table_open('bd-ui-table-compact');
        else echo '<table class="widefat striped bd-ui-table bd-ui-table-compact">';
        echo '<thead><tr><th>Story</th><th>Tier</th><th>Score</th><th>Popup</th><th>Homepage weight</th><th>Version</th><th>Updated (UTC)</th></tr></thead><tbody>';
        foreach($rows as $row){
            $edit=admin_url('post.php?post='.(int)$row['story_id'].'&action=edit');
            echo '<tr>';
            echo '<td><a href="'.esc_url($edit).'">'.esc_html((string)$row['title']!==''?(string)$row['title']:'#'.(int)$row['story_id']).'</a>';
            echo '<br><span class="description">'.esc_html((string)$row['desk']).' · '.esc_html((string)$row['language']).' · '.esc_html((string)$row['status']).'</span></td>';
            echo '<td>'.esc_html((string)(Model::tiers()[$row['tier']]??$row['tier'])).'</td>';
            echo '<td>'.(int)$row['score'].'</td>';
            echo '<td>'.(!empty($row['popup_allowed'])?'Yes':'No').'</td>';
            echo '<td>'.(int)$row['homepage_weight'].'</td>';
            echo '<td>'.esc_html((string)$row['importance_version']).'</td>';
            echo '<td>'.esc_html((string)$row['updated_at']).'</td>';
            echo '</tr>';
        }
        echo '</tbody>';
        if($shell) bd_ui_table_close(); else echo '</table>';
    }
    if($shell) bd_ui_page_close(); else echo '</div>';
}
