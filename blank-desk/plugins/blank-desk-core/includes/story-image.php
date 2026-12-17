<?php
/**
 * Story Picture Rule: one named picture per story, bound once per story group
 * in MariaDB table {prefix}bd_story_images. Every language and desk variant in
 * the group loads the same attachment id and URL. No picture = no image box.
 *
 * Rule and plan: support/docs/story-picture-rule.md
 */
declare(strict_types=1);
defined('ABSPATH')||exit;

function bd_story_image_table(): string {
    global $wpdb;
    return $wpdb->prefix.'bd_story_images';
}

/** Create the table. Safe to call on every load: dbDelta only adds what is missing. */
function bd_story_image_install(): void {
    if ((string)get_option('bd_story_image_schema','')==='1') return;
    global $wpdb;
    require_once ABSPATH.'wp-admin/includes/upgrade.php';
    $charset=$wpdb->get_charset_collate();
    $table=bd_story_image_table();
    dbDelta("CREATE TABLE {$table} (
        story_group VARCHAR(191) NOT NULL,
        attachment_id BIGINT(20) UNSIGNED NOT NULL,
        image_name VARCHAR(191) NOT NULL DEFAULT '',
        updated_at DATETIME NOT NULL,
        updated_by BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
        PRIMARY KEY  (story_group),
        KEY attachment_id (attachment_id)
    ) {$charset};");
    update_option('bd_story_image_schema','1',false);
}
add_action('init','bd_story_image_install',6);

/** The story group that owns the picture binding. */
function bd_story_image_group(int $story_id): string {
    $group=(string)get_post_meta($story_id,'bd_story_group',true);
    if($group==='') $group='story-'.$story_id;
    return $group;
}

/** The MariaDB row for one story group, or null. */
function bd_story_image_row(string $group): ?array {
    if($group==='') return null;
    global $wpdb;
    $table=bd_story_image_table();
    $row=$wpdb->get_row($wpdb->prepare("SELECT story_group, attachment_id, image_name, updated_at, updated_by FROM {$table} WHERE story_group=%s",$group),ARRAY_A);
    return is_array($row)?$row:null;
}

function bd_story_image_valid_attachment(int $attachment_id): bool {
    return $attachment_id>0
        && get_post_type($attachment_id)==='attachment'
        && function_exists('wp_attachment_is_image')
        && wp_attachment_is_image($attachment_id);
}

/** Canonical attachment id for a story: the group binding first, then its own featured image. */
function bd_story_image_id(int $story_id): int {
    $row=bd_story_image_row(bd_story_image_group($story_id));
    if($row){
        $att=(int)($row['attachment_id']??0);
        if(bd_story_image_valid_attachment($att)) return $att;
    }
    $own=(int)get_post_thumbnail_id($story_id);
    return bd_story_image_valid_attachment($own)?$own:0;
}

/** Canonical short name for the story picture (attachment file slug by default). */
function bd_story_image_name(int $story_id): string {
    $row=bd_story_image_row(bd_story_image_group($story_id));
    if($row && (string)($row['image_name']??'')!=='') return (string)$row['image_name'];
    $att=bd_story_image_id($story_id);
    if($att<1) return '';
    $file=(string)get_post_meta($att,'_wp_attached_file',true);
    $base=pathinfo($file!==''?$file:get_the_title($att),PATHINFO_FILENAME);
    $slug=sanitize_title($base);
    return $slug!==''?$slug:'story-image-'.$att;
}

/** Canonical image URL for a story. Empty string when no picture is bound. */
function bd_story_image_url(int $story_id, string $size='large'): string {
    $att=bd_story_image_id($story_id);
    if($att<1) return '';
    $url=wp_get_attachment_image_url($att,$size);
    return is_string($url)?$url:'';
}

/** All story posts in one story group (all languages and desks). */
function bd_story_image_group_posts(string $group): array {
    if($group==='') return [];
    $ids=get_posts([
        'post_type'=>'bd_story','post_status'=>'any','posts_per_page'=>200,'fields'=>'ids',
        'meta_query'=>[['key'=>'bd_story_group','value'=>$group]],
    ]);
    $out=[];
    foreach((array)$ids as $id){
        $id=(int)$id;
        if($id>0 && get_post_type($id)==='bd_story') $out[]=$id;
    }
    return array_values(array_unique($out));
}

/** Set the featured image on one story without firing the save hook again. */
function bd_story_image_sync_thumbnail(int $story_id, int $attachment_id): void {
    if($attachment_id<1) return;
    if((int)get_post_thumbnail_id($story_id)===$attachment_id) return;
    static $busy=false;
    if($busy) return;
    $busy=true;
    set_post_thumbnail($story_id,$attachment_id);
    $busy=false;
}

/**
 * Bind one picture to a story group. Writes the MariaDB binding row and sets
 * the same attachment as the featured image on every variant in the group.
 */
function bd_story_image_bind(int $story_id, int $attachment_id, int $uid=0, string $name=''): array {
    if(get_post_type($story_id)!=='bd_story') return ['error'=>'not_story'];
    if(!bd_story_image_valid_attachment($attachment_id)) return ['error'=>'bad_attachment'];
    global $wpdb;
    $group=bd_story_image_group($story_id);
    if($name===''){
        $file=(string)get_post_meta($attachment_id,'_wp_attached_file',true);
        $base=pathinfo($file!==''?$file:get_the_title($attachment_id),PATHINFO_FILENAME);
        $name=sanitize_title($base);
        if($name==='') $name='story-image-'.$attachment_id;
    }
    $name=sanitize_title($name);
    $now=current_time('mysql',true);
    $table=bd_story_image_table();
    $ok=$wpdb->query($wpdb->prepare(
        "INSERT INTO {$table} (story_group, attachment_id, image_name, updated_at, updated_by) VALUES (%s,%d,%s,%s,%d) ON DUPLICATE KEY UPDATE attachment_id=%d, image_name=%s, updated_at=%s, updated_by=%d",
        $group,$attachment_id,$name,$now,$uid,$attachment_id,$name,$now,$uid
    ));
    if($ok===false) return ['error'=>'db_write'];
    $posts=bd_story_image_group_posts($group);
    foreach($posts as $pid) bd_story_image_sync_thumbnail($pid,$attachment_id);
    if(function_exists('bd_audit')) bd_audit($uid,'story-image:'.$group,'bind','ok');
    return ['ok'=>true,'story_group'=>$group,'story_id'=>$story_id,'attachment_id'=>$attachment_id,'image_name'=>$name,'posts'=>$posts];
}

/** First picture set on a story becomes the group picture; later saves keep it. */
add_action('save_post_bd_story', function (int $post_id): void {
    if(wp_is_post_revision($post_id) || wp_is_post_autosave($post_id)) return;
    if(get_post_status($post_id)==='auto-draft') return;
    $group=bd_story_image_group($post_id);
    $row=bd_story_image_row($group);
    if($row && bd_story_image_valid_attachment((int)($row['attachment_id']??0))){
        bd_story_image_sync_thumbnail($post_id,(int)$row['attachment_id']);
        return;
    }
    $own=(int)get_post_thumbnail_id($post_id);
    if(!bd_story_image_valid_attachment($own)) return;
    global $wpdb;
    $table=bd_story_image_table();
    $file=(string)get_post_meta($own,'_wp_attached_file',true);
    $base=pathinfo($file!==''?$file:get_the_title($own),PATHINFO_FILENAME);
    $name=sanitize_title($base);
    if($name==='') $name='story-image-'.$own;
    $now=current_time('mysql',true);
    $wpdb->query($wpdb->prepare(
        "INSERT IGNORE INTO {$table} (story_group, attachment_id, image_name, updated_at, updated_by) VALUES (%s,%d,%s,%s,0)",
        $group,$own,$name,$now
    ));
    foreach(bd_story_image_group_posts($group) as $pid) bd_story_image_sync_thumbnail($pid,$own);
}, 20);
