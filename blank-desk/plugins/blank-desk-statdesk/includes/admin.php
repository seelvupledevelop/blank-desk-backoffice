<?php
/**
 * Statistics screen (StatDesk). One page:
 *   - edition dropdown (All editions, or one edition)
 *   - totals, most used edition, most used language
 *   - country table (world map data), per-day table, hour-by-day heatmap table
 *   - most read articles
 * Numbers come from bd_geo_stats, bd_heat_stats and the core bd_stats table.
 */
declare(strict_types=1);
defined('ABSPATH')||exit;

add_action('admin_menu',function(){
    // UI phase 1: Statistics is a submenu of Blank Desk. The slug and capability do not change.
    add_submenu_page('bd','Statistics','Statistics','manage_options','bd-statdesk','bd_statdesk_admin_page');
},20);

function bd_statdesk_admin_page(): void {
    if(!current_user_can('manage_options')){ wp_die('Not allowed.'); }
    $desk=isset($_GET['desk'])&&is_string($_GET['desk'])?sanitize_key($_GET['desk']):'';
    $eds=get_option('bd_editions',[]); if(!is_array($eds)) $eds=[];
    $trim=isset($_GET['trim'])&&is_string($_GET['trim'])?(int)$_GET['trim']:7;
    $to=current_time('Y-m-d');
    $from=gmdate('Y-m-d',strtotime($to.' 00:00:00 UTC')-max(1,$trim)*86400+86400);
    $t=bd_statdesk_totals($from,$to,$desk);
    $top=bd_statdesk_top_stories($from,$to,10);
    bd_ui_page_open();
    bd_ui_header('Global Statistics — StatDesk','Counts only with statistics consent. Country is a two-letter code from a server-side lookup. No IP, no user agent, no cookie id.');
    echo '<div class="bd-ui-toolbar"><form method="get"><input type="hidden" name="page" value="bd-statdesk">';
    echo '<label for="bd-statdesk-desk">Edition</label> <select id="bd-statdesk-desk" name="desk">';
    echo '<option value="">All editions</option>';
    foreach($eds as $e){
        $code=(string)($e['code']??''); if($code==='') continue;
        $label=(string)($e['segment']??$code);
        echo '<option value="'.esc_attr($code).'"'.selected($desk,$code,false).'>'.esc_html($label).'</option>';
    }
    echo '</select> <label for="bd-statdesk-trim">Window</label> <select id="bd-statdesk-trim" name="trim">';
    foreach([7=>'7 days',30=>'30 days',90=>'90 days'] as $n=>$lab){
        echo '<option value="'.$n.'"'.selected($trim,$n,false).'>'.$lab.'</option>';
    }
    echo '</select> <button type="submit" class="button">Show</button></form><span class="description">'.esc_html('Global selector: '.bd_ui_pref_edition().' / '.bd_ui_pref_language()).'</span></div>';
    echo '<div class="bd-ui-stat-grid"><div class="bd-ui-stat-card"><span class="bd-ui-stat-label">Total views</span><span class="bd-ui-stat-value">'.(int)$t['total'].'</span></div><div class="bd-ui-stat-card"><span class="bd-ui-stat-label">Window</span><span class="bd-ui-stat-value" style="font-size:15px">'.esc_html($from.' → '.$to).'</span></div><div class="bd-ui-stat-card"><span class="bd-ui-stat-label">Countries</span><span class="bd-ui-stat-value">'.count($t['countries']).'</span></div><div class="bd-ui-stat-card"><span class="bd-ui-stat-label">Top articles</span><span class="bd-ui-stat-value">'.count($top).'</span></div></div>';

    echo '<h2>Most used edition</h2>';
    bd_ui_table_open('bd-ui-table-compact');
    echo '<tbody>';
    if($t['desks']){ foreach($t['desks'] as $k=>$v) echo '<tr><td>'.esc_html($k===''?'(none)':(string)$k).'</td><td>'.(int)$v.'</td></tr>'; }
    else echo '<tr><td>No data yet.</td></tr>';
    echo '</tbody>';
    bd_ui_table_close();

    echo '<h2>Most used language</h2>';
    bd_ui_table_open('bd-ui-table-compact');
    echo '<tbody>';
    if($t['languages']){ foreach($t['languages'] as $k=>$v) echo '<tr><td>'.esc_html($k===''?'(none)':(string)$k).'</td><td>'.(int)$v.'</td></tr>'; }
    else echo '<tr><td>No data yet.</td></tr>';
    echo '</tbody>';
    bd_ui_table_close();

    echo '<h2>Visitors by country</h2>';
    bd_ui_table_open('bd-ui-table-compact');
    echo '<thead><tr><th>Country</th><th>Views</th></tr></thead><tbody>';
    if($t['countries']){ foreach($t['countries'] as $k=>$v) echo '<tr><td>'.esc_html((string)$k).'</td><td>'.(int)$v.'</td></tr>'; }
    else echo '<tr><td colspan="2">No data yet.</td></tr>';
    echo '</tbody>';
    bd_ui_table_close();

    echo '<h2>Visits per day</h2>';
    bd_ui_table_open('bd-ui-table-compact');
    echo '<thead><tr><th>Day</th><th>Views</th></tr></thead><tbody>';
    if($t['days']){ foreach($t['days'] as $r) echo '<tr><td>'.esc_html((string)$r['day']).'</td><td>'.(int)$r['views'].'</td></tr>'; }
    else echo '<tr><td colspan="2">No data yet.</td></tr>';
    echo '</tbody>';
    bd_ui_table_close();

    echo '<h2>Heatmap by hour and day</h2>';
    bd_ui_table_open();
    echo '<thead><tr><th>Day</th>';
    for($h=0;$h<24;$h++) echo '<th style="text-align:center;font-size:10px">'.esc_html(str_pad((string)$h,2,'0',STR_PAD_LEFT)).'</th>';
    echo '</tr></thead><tbody>';
    $grid=[];
    foreach($t['heat'] as $r) $grid[(string)$r['day']][(int)$r['hour']]=(int)$r['views'];
    $max=0; foreach($grid as $hours) foreach($hours as $v) if($v>$max) $max=$v;
    if($grid){
        foreach($grid as $day=>$hours){
            echo '<tr><td>'.esc_html((string)$day).'</td>';
            for($h=0;$h<24;$h++){
                $v=$hours[$h]??0;
                $alpha=$max>0?round($v/$max,2):0;
                echo '<td style="text-align:center;background:rgba(31,119,180,'.$alpha.');color:'.($alpha>0.6?'#fff':'#000').'">'.($v>0?(int)$v:'').'</td>';
            }
            echo '</tr>';
        }
    } else echo '<tr><td colspan="25">No data yet.</td></tr>';
    echo '</tbody>';
    bd_ui_table_close();

    echo '<h2>Most read articles</h2>';
    bd_ui_table_open();
    echo '<thead><tr><th>Article</th><th>Views</th></tr></thead><tbody>';
    if($top){ foreach($top as $r) echo '<tr><td>'.esc_html((string)$r['title']).'</td><td>'.(int)$r['views'].'</td></tr>'; }
    else echo '<tr><td colspan="2">No data yet.</td></tr>';
    echo '</tbody>';
    bd_ui_table_close();
    echo '<p>Data is kept 90 days. World map data is the country table above: one value per two-letter country code.</p>';
    bd_ui_page_close();
}
