<?php
defined('ABSPATH') || exit;
function cafe1904_printer_profiles() {
    return get_site_option('cafe1904_printers_v1', array('default'=>array('name'=>'Platform default','width'=>'72')));
}
function cafe1904_printer_choices() {
    return array('72'=>'80 mm roll · 72 mm printable (XP-80)', '48'=>'58 mm roll · 48 mm printable', '63.5'=>'76 mm roll · 63.5 mm printable', '80'=>'80 mm printable', 'auto'=>'Auto · fit selected paper (up to 72 mm)');
}
add_action('wp_enqueue_scripts', function(){
    if (wp_script_is('c1904-cafe','enqueued')) {
        wp_add_inline_script('c1904-cafe','window.Cafe1904Paper='.wp_json_encode(array('profiles'=>cafe1904_printer_profiles(),'choices'=>cafe1904_printer_choices()),JSON_HEX_TAG|JSON_HEX_AMP).';','before');
    }
},9999);
add_action('network_admin_menu', function(){
    add_submenu_page('settings.php','Receipt printers','Receipt printers','manage_network_options','1904-printers','cafe1904_printer_admin');
});
function cafe1904_printer_admin() {
    if (!current_user_can('manage_network_options')) wp_die('Access denied');
    $profiles=cafe1904_printer_profiles();
    $choices=cafe1904_printer_choices();
    echo '<div class="wrap"><h1>Receipt printers</h1>';
    if (isset($_POST['save_paper'])) {
        check_admin_referer('1904_paper');
        $next=array();
        foreach (array_merge($profiles,array('new'=>array())) as $id=>$row) {
            $name='default'===$id?'Platform default':sanitize_text_field(wp_unslash($_POST['outlet'][$id]??''));
            if ('new'===$id && ''===$name) continue;
            if ('default'!==$id && isset($_POST['drop'][$id])) continue;
            $width=(string)($_POST['paper'][$id]??'');
            if (''===$name || !isset($choices[$width]) || in_array($name,array_column($next,'name'),true)) wp_die('Use unique outlet names and a listed width.');
            $next['new'===$id?wp_generate_uuid4():$id]=compact('name','width');
        }
        update_site_option('cafe1904_printers_v1',$next);
        $profiles=cafe1904_printer_profiles();
        if ($profiles!==$next) wp_die('Could not verify saved settings.');
        echo '<div class="notice notice-success"><p>Saved. Reload the receipt on each counter to see changes.</p></div>';
    }
    echo '<p>New counters use the platform default. Add an outlet below, then select it once under Printer settings on each receipt screen. Removing an outlet returns its counters to the default. Local paper overrides take priority.</p><form method="post">';
    wp_nonce_field('1904_paper');
    echo '<table class="widefat striped"><thead><tr><th>Outlet</th><th>Receipt layout</th><th>Remove</th></tr></thead><tbody>';
    foreach (array_merge($profiles,array('new'=>array('name'=>'','width'=>'72'))) as $id=>$r) {
        $key=esc_attr($id);
        echo '<tr><td>'.('default'===$id?'Platform default':'<input aria-label="Outlet name" placeholder="Add outlet" name="outlet['.$key.']" value="'.esc_attr($r['name']).'">').'</td><td><select aria-label="Paper width" name="paper['.$key.']">';
        foreach($choices as $v=>$label) echo '<option value="'.esc_attr($v).'" '.selected($r['width'],$v,false).'>'.esc_html($label).'</option>';
        echo '</select></td><td>';
        if (!in_array($id,array('default','new'),true)) echo '<label><input type="checkbox" name="drop['.$key.']"> Remove</label>';
        echo '</td></tr>';
    }
    echo '</tbody></table>';
    submit_button('Save printer settings','primary','save_paper');
    echo '</form></div>';
}
