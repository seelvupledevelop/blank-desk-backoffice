<?php
/**
 * Presentations screen under Blank Desk (or its own menu when core is absent).
 * It writes the same structured settings that the REST route serves to Hermes.
 */
declare(strict_types=1);
defined('ABSPATH')||exit;

add_action('admin_menu',function(): void {
    if(function_exists('bd_admin_page')){
        add_submenu_page('bd','Presentations','Presentations','edit_posts','bd-presentations','bd_pres_admin_page');
    } else {
        add_menu_page('Presentations','Presentations','edit_posts','bd-presentations','bd_pres_admin_page','dashicons-layout',34);
    }
},20);

add_action('admin_post_bd_pres_save',function(): void {
    if(!bd_pres_can_edit()) wp_die(esc_html('Not allowed.'));
    check_admin_referer('bd_pres_save');
    $edition=sanitize_key((string)($_POST['edition']??'global'));
    $language=sanitize_key((string)($_POST['language']??''));
    $ids=static function($raw): array {
        return array_values(array_filter(array_map('intval',array_map('trim',explode(',',(string)$raw)))));
    };
    $grids=json_decode(wp_unslash((string)($_POST['grids']??'[]')),true);
    $res=bd_pres_save($edition,$language,[
        'lead_ids'=>$ids($_POST['lead_ids']??''),
        'carousel'=>$ids($_POST['carousel']??''),
        'grids'=>is_array($grids)?$grids:[],
        'quote_style'=>(string)($_POST['quote_style']??'rule'),
        'drop_cap'=>(string)($_POST['drop_cap']??'first'),
        'image_placement'=>(string)($_POST['image_placement']??'above'),
        'animation'=>(string)($_POST['animation']??'none'),
    ],get_current_user_id());
    $msg=isset($res['error'])?'error':'saved';
    wp_safe_redirect(add_query_arg(['page'=>'bd-presentations','edition'=>$edition,'language'=>$language,'bd_msg'=>$msg],admin_url('admin.php')));
    exit;
});

function bd_pres_admin_page(): void {
    if(!bd_pres_can_edit()) wp_die(esc_html('Not allowed.'));
    $edition=sanitize_key((string)($_GET['edition']??'global'));
    $language=sanitize_key((string)($_GET['language']??''));
    if(bd_pres_target_error($edition,$language)!==null){ $edition='global'; $language=''; }
    $rec=bd_pres_get_full($edition,$language);
    $s=$rec['settings'];
    echo '<div class="wrap"><h1>'.esc_html('Presentations').'</h1>';
    echo '<p>'.esc_html('Front-page plan: leads, carousel order, grids, quote style, drop caps, image placement and animation presets. The plugin stores the choices; the theme renders them. Hermes and people save the same structured settings.').'</p>';
    if(isset($_GET['bd_msg'])) echo '<div class="notice '.((($_GET['bd_msg']??'')==='saved')?'notice-success':'notice-error').'"><p>'.esc_html((($_GET['bd_msg']??'')==='saved')?'Presentation saved.':'Presentation was not saved.').'</p></div>';
    echo '<p>'.esc_html('State: ').esc_html($rec['saved']?('saved '.$rec['updated_at'].' UTC'):'defaults (not saved yet)').'</p>';
    echo '<form method="get"><input type="hidden" name="page" value="bd-presentations">';
    echo '<label>'.esc_html('Desk').' <input type="text" name="edition" value="'.esc_attr($edition).'" placeholder="global"></label> ';
    echo '<label>'.esc_html('Language').' <input type="text" name="language" value="'.esc_attr($language).'" placeholder="en"></label> ';
    echo '<button class="button">'.esc_html('Load').'</button></form>';
    echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'">';
    echo '<input type="hidden" name="action" value="bd_pres_save"><input type="hidden" name="edition" value="'.esc_attr($edition).'"><input type="hidden" name="language" value="'.esc_attr($language).'">';
    wp_nonce_field('bd_pres_save');
    echo '<table class="form-table"><tbody>';
    echo '<tr><th scope="row"><label for="bd_pres_leads">'.esc_html('Lead story IDs').'</label></th><td><input id="bd_pres_leads" type="text" name="lead_ids" class="regular-text" value="'.esc_attr(implode(',',$s['lead_ids'])).'"><p class="description">'.esc_html('Comma-separated story IDs, in lead order.').'</p></td></tr>';
    echo '<tr><th scope="row"><label for="bd_pres_carousel">'.esc_html('Carousel order').'</label></th><td><input id="bd_pres_carousel" type="text" name="carousel" class="regular-text" value="'.esc_attr(implode(',',$s['carousel'])).'"><p class="description">'.esc_html('Comma-separated story IDs, in carousel order.').'</p></td></tr>';
    echo '<tr><th scope="row"><label for="bd_pres_grids">'.esc_html('Grids JSON').'</label></th><td><textarea id="bd_pres_grids" name="grids" rows="4" cols="70" class="large-text code">'.esc_textarea((string)wp_json_encode($s['grids'])).'</textarea><p class="description">'.esc_html('List of {"slot":"front_grid","story_ids":[1,2],"layout":"grid"} objects. Layouts: list, grid, hero, compact.').'</p></td></tr>';
    $select=static function(string $name,string $label,array $options,string $current): void {
        echo '<tr><th scope="row"><label for="bd_pres_'.$name.'">'.esc_html($label).'</label></th><td><select id="bd_pres_'.$name.'" name="'.$name.'">';
        foreach($options as $o) echo '<option value="'.esc_attr($o).'"'.selected($current,$o,false).'>'.esc_html($o).'</option>';
        echo '</select></td></tr>';
    };
    $select('quote_style','Quote style',BD_PRES_QUOTES,$s['quote_style']);
    $select('drop_cap','Drop cap',BD_PRES_DROPCAPS,$s['drop_cap']);
    $select('image_placement','Image placement',BD_PRES_IMAGES,$s['image_placement']);
    $select('animation','Animation preset',BD_PRES_ANIMATIONS,$s['animation']);
    echo '</tbody></table>';
    submit_button('Save presentation');
    echo '</form></div>';
}
