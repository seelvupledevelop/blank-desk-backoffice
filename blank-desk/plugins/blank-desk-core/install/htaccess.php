<?php
/**
 * Write the Apache rewrite block WordPress needs for pretty permalinks and the
 * pretty REST URL (/wp-json/...). Needed when ABSPATH is a bind mount and
 * WP-CLI cannot write .htaccess itself. Idempotent.
 * Ships in blank-desk-core.zip so the installer needs no repo path.
 * Run: wp eval-file wp-content/plugins/blank-desk-core/install/htaccess.php --allow-root
 */
$file=ABSPATH.'.htaccess';
$rules="# BEGIN WordPress\n<IfModule mod_rewrite.c>\nRewriteEngine On\nRewriteRule .* - [E=HTTP_AUTHORIZATION:%{HTTP:Authorization}]\nRewriteRule ^index\\.php$ - [L]\nRewriteCond %{REQUEST_FILENAME} !-f\nRewriteCond %{REQUEST_FILENAME} !-d\nRewriteRule . /index.php [L]\n</IfModule>\n# END WordPress\n";
$current=file_exists($file)?(string)file_get_contents($file):'';
if(!str_contains($current,'RewriteRule . /index.php')) $current=$rules;
elseif(!str_contains($current,'HTTP_AUTHORIZATION')) $current=str_replace('RewriteEngine On',"RewriteEngine On\nRewriteRule .* - [E=HTTP_AUTHORIZATION:%{HTTP:Authorization}]",$current);
$old=file_exists($file)?(string)@file_get_contents($file):'';
if($current!==$old){
    $ok=@file_put_contents($file,$current);
    echo $ok?"HTACCESS_WRITTEN\n":"HTACCESS_FAILED (not writable: $file)\n";
} else {
    echo "HTACCESS_OK\n";
}
