<?php
/**
 * MCP API keys. Keys are shown once and stored only as a SHA-256 hash.
 * Each key has an owner user, a scope (read, write or admin) and a rate limit.
 */
declare(strict_types=1);
defined('ABSPATH')||exit;

function bd_mcp_keys_table(): string {
    global $wpdb;
    return $wpdb->prefix.BD_MCP_TABLE;
}

function bd_mcp_install(): void {
    global $wpdb;
    require_once ABSPATH.'wp-admin/includes/upgrade.php';
    $c=$wpdb->get_charset_collate();
    $t=bd_mcp_keys_table();
    dbDelta("CREATE TABLE $t (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 name VARCHAR(100) NOT NULL,
 key_hash CHAR(64) NOT NULL,
 user_id BIGINT UNSIGNED NOT NULL,
 scope VARCHAR(16) NOT NULL DEFAULT 'read',
 rate_limit INT UNSIGNED NOT NULL DEFAULT 120,
 enabled TINYINT(1) NOT NULL DEFAULT 1,
 created_at DATETIME NOT NULL,
 last_used_at DATETIME NULL,
 revoked_at DATETIME NULL,
 PRIMARY KEY (id),
 UNIQUE KEY key_hash (key_hash),
 KEY enabled (enabled)
) $c;");
    update_option('bd_mcp_db_version',BD_MCP_DB,false);
}

function bd_mcp_maybe_install(): void {
    if((string)get_option('bd_mcp_db_version','')!==BD_MCP_DB) bd_mcp_install();
}

function bd_mcp_scope_norm(string $scope): string {
    $scope=strtolower(trim($scope));
    return in_array($scope,['read','write','admin'],true)?$scope:'';
}

/** Create one key. Returns the raw key once; only its hash is stored. */
function bd_mcp_key_create(string $name,int $userId,string $scope='read',int $rateLimit=120): array|WP_Error {
    global $wpdb;
    $name=sanitize_text_field($name);
    if($name==='') $name='MCP client';
    $scope=bd_mcp_scope_norm($scope);
    if($scope==='') return new WP_Error('bd_mcp_bad_scope','scope must be read, write or admin');
    if($rateLimit<1||$rateLimit>6000) $rateLimit=120;
    if(!get_userdata($userId)) return new WP_Error('bd_mcp_bad_user','User not found');
    $raw='bdmcp_'.bin2hex(random_bytes(24));
    $ok=$wpdb->insert(bd_mcp_keys_table(),[
        'name'=>$name,
        'key_hash'=>hash('sha256',$raw),
        'user_id'=>$userId,
        'scope'=>$scope,
        'rate_limit'=>$rateLimit,
        'enabled'=>1,
        'created_at'=>current_time('mysql'),
    ]);
    if($ok===false) return new WP_Error('bd_mcp_key_store','Could not store the key');
    $id=(int)$wpdb->insert_id;
    bd_mcp_audit(0,'mcp:key:'.$id,'create','ok');
    return ['id'=>$id,'name'=>$name,'user_id'=>$userId,'scope'=>$scope,'rate_limit'=>$rateLimit,'key'=>$raw];
}

function bd_mcp_key_list(): array {
    global $wpdb;
    $rows=$wpdb->get_results('SELECT id,name,user_id,scope,rate_limit,enabled,created_at,last_used_at,revoked_at FROM '.bd_mcp_keys_table().' ORDER BY id DESC LIMIT 200',ARRAY_A);
    return is_array($rows)?$rows:[];
}

function bd_mcp_key_get(int $id): ?array {
    global $wpdb;
    $row=$wpdb->get_row($wpdb->prepare('SELECT * FROM '.bd_mcp_keys_table().' WHERE id=%d',$id),ARRAY_A);
    return is_array($row)?$row:null;
}

function bd_mcp_key_revoke(int $id): bool {
    global $wpdb;
    $ok=$wpdb->update(bd_mcp_keys_table(),['enabled'=>0,'revoked_at'=>current_time('mysql')],['id'=>$id]);
    if($ok!==false) bd_mcp_audit(0,'mcp:key:'.$id,'revoke','ok');
    return $ok!==false;
}

/** Find one live key by its raw value. */
function bd_mcp_key_find(string $raw): ?array {
    global $wpdb;
    $row=$wpdb->get_row($wpdb->prepare('SELECT * FROM '.bd_mcp_keys_table().' WHERE key_hash=%s AND enabled=1 AND revoked_at IS NULL',hash('sha256',$raw)),ARRAY_A);
    return is_array($row)?$row:null;
}

/** Per-key rate limit (requests per minute). Returns false when the key is over its limit. */
function bd_mcp_key_rate_ok(array $key): bool {
    $id=(int)($key['id']??0);
    $limit=max(1,(int)($key['rate_limit']??120));
    $slot='bd_mcp_rl_'.$id.'_'.(int)floor(time()/60);
    $n=(int)get_transient($slot);
    if($n>=$limit) return false;
    set_transient($slot,$n+1,120);
    return true;
}

function bd_mcp_key_touch(int $id): void {
    global $wpdb;
    $wpdb->update(bd_mcp_keys_table(),['last_used_at'=>current_time('mysql')],['id'=>$id]);
}

/** Read the bearer key from one request. Empty string when it is missing or not a bearer token. */
function bd_mcp_auth_token(WP_REST_Request $r): string {
    $h=(string)$r->get_header('authorization');
    if($h==='' && isset($_SERVER['HTTP_AUTHORIZATION'])) $h=(string)$_SERVER['HTTP_AUTHORIZATION'];
    if(stripos($h,'Bearer ')!==0) return '';
    return trim(substr($h,7));
}

/** Authenticate one MCP request. Sets the current user to the key owner on success. */
function bd_mcp_authenticate(WP_REST_Request $r): array|WP_Error {
    $raw=bd_mcp_auth_token($r);
    if($raw===''||!str_starts_with($raw,'bdmcp_')) return new WP_Error('bd_mcp_unauthorized','Missing or invalid API key',['status'=>401]);
    $key=bd_mcp_key_find($raw);
    if(!$key) return new WP_Error('bd_mcp_unauthorized','Invalid or revoked API key',['status'=>401]);
    $uid=(int)$key['user_id'];
    if(!get_userdata($uid)) return new WP_Error('bd_mcp_unauthorized','Key owner no longer exists',['status'=>401]);
    if(!bd_mcp_key_rate_ok($key)) return new WP_Error('bd_mcp_rate_limited','Rate limit reached for this key',['status'=>429]);
    bd_mcp_key_touch((int)$key['id']);
    wp_set_current_user($uid);
    return $key;
}
