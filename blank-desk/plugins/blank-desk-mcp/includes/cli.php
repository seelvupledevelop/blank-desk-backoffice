<?php
/**
 * WP-CLI: wp bd-mcp status | tools | key create|list|revoke | call <tool>
 * One terminal command controls every MCP tool, every Blank Desk plugin and publish.
 */
declare(strict_types=1);
defined('ABSPATH')||exit;

if(!defined('WP_CLI')||!WP_CLI) return;

function bd_mcp_cli_user(string $ref): int {
    if($ref!==''){
        if(ctype_digit($ref)) return (int)$ref;
        $u=get_user_by('login',$ref);
        return $u?(int)$u->ID:0;
    }
    $admins=get_users(['role'=>'administrator','number'=>1,'fields'=>'ID']);
    return (int)($admins[0]??0);
}

WP_CLI::add_command('bd-mcp',function($args,$assoc){
    $sub=(string)($args[0]??'status');

    if($sub==='status'){
        $rows=bd_mcp_key_list(); $active=0;
        foreach($rows as $row){ if((int)$row['enabled']===1&&empty($row['revoked_at'])) $active++; }
        WP_CLI::line((string)wp_json_encode([
            'version'=>BD_MCP_VERSION,
            'endpoint'=>rest_url('blank-desk/v1/mcp'),
            'keys_active'=>$active,
            'tools'=>count(bd_mcp_tools()),
        ],JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES));
        return;
    }

    if($sub==='tools'){
        foreach(bd_mcp_tools() as $t){
            WP_CLI::line($t['name'].'  '.$t['kind'].'  '.$t['required_scope'].'  '.$t['description']);
        }
        return;
    }

    if($sub==='key'){
        $action=(string)($args[1]??'list');
        if($action==='create'){
            $name=(string)($assoc['name']??'cli');
            $scope=bd_mcp_scope_norm((string)($assoc['scope']??'read'));
            if($scope==='') WP_CLI::error('use --scope=read|write|admin');
            $uid=bd_mcp_cli_user((string)($assoc['user']??''));
            if($uid<1) WP_CLI::error('no user found, pass --user=<login>');
            $rate=(int)($assoc['rate']??120);
            $out=bd_mcp_key_create($name,$uid,$scope,$rate);
            if(is_wp_error($out)) WP_CLI::error($out->get_error_message());
            WP_CLI::line('KEY '.$out['id'].' '.$out['key']);
            WP_CLI::line('name='.$out['name'].' user='.$out['user_id'].' scope='.$out['scope'].' rate='.$out['rate_limit']);
            return;
        }
        if($action==='list'){
            foreach(bd_mcp_key_list() as $row){
                $live=((int)$row['enabled']===1&&empty($row['revoked_at']))?'active':'revoked';
                WP_CLI::line(implode(' ',['id='.$row['id'],'name='.$row['name'],'user='.$row['user_id'],'scope='.$row['scope'],'rate='.$row['rate_limit'],'state='.$live,'last_used='.($row['last_used_at']??'')]));
            }
            return;
        }
        if($action==='revoke'){
            $id=(int)($args[2]??0);
            if($id<1) WP_CLI::error('revoke needs a key id: wp bd-mcp key revoke <id>');
            bd_mcp_key_revoke($id);
            WP_CLI::success('revoked key '.$id);
            return;
        }
        WP_CLI::error('use key create|list|revoke');
    }

    if($sub==='call'){
        $tool=(string)($args[1]??'');
        if($tool==='') WP_CLI::error('call needs a tool name: wp bd-mcp call <tool> --params=\'{}\'');
        $raw=(string)($assoc['params']??'{}');
        $params=json_decode($raw,true);
        if(!is_array($params)) WP_CLI::error('--params must be a JSON object');
        $uid=bd_mcp_cli_user((string)($assoc['user']??''));
        if($uid<1) WP_CLI::error('no user found, pass --user=<login>');
        wp_set_current_user($uid);
        $out=bd_mcp_call_tool($tool,$params,$uid,'admin','cli');
        if(is_wp_error($out)){
            WP_CLI::line((string)wp_json_encode(['error'=>$out->get_error_code(),'message'=>$out->get_error_message()],JSON_PRETTY_PRINT));
            WP_CLI::halt(1);
        }
        WP_CLI::line((string)wp_json_encode($out,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE));
        return;
    }

    WP_CLI::error('use status|tools|key|call');
});
