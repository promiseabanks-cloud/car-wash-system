<?php
if (!defined('ABSPATH')) { exit; }

function cafe1904_waiter_access() {
    return function_exists('c1904_is_staff_site') && c1904_is_staff_site()
        && current_user_can('c1904_staff') && c1904_in_unit('cafe');
}

function cafe1904_waiters() {
    $profiles = get_option('cafe1904_waiter_profiles', []);
    natcasesort($profiles);
    return $profiles;
}

function cafe1904_picker(){
    $list=cafe1904_waiters();
    foreach(get_users(['role'=>'c1904_waiter']) as $u) $list['staff_'.$u->ID]=$u->display_name;
    natcasesort($list);
    return $list;
}

function cafe1904_waiter_record($redirect, $key, $actor, $profile) {
    parse_str((string) wp_parse_url($redirect, PHP_URL_QUERY), $params);
    if (($params['tab'] ?? '') !== 'cafe_receipt' || empty($params['new']) || empty($params['id'])) return $redirect;
    $order = c1904_cafe_get_order((int)$params['id']);
    if ($order && $order->order_key === $key && (int)$order->cashier_id === $actor && $order->status === 'OK') {
        add_option('cafe1904_waiter_order_' . (int)$order->id, $profile, '', false);
    }
    return $redirect;
}

add_action('init', function () {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !cafe1904_waiter_access()) return;
    if (($_POST['c1904_staff_action'] ?? '') !== 'cafe_sale' || empty($_POST['waiter_id'])) return;
    if (!wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['_c1904'] ?? '')), 'c1904s_cafe_sale')) return;
    $id = sanitize_key($_POST['waiter_id']);
    $profiles = cafe1904_picker();
    $key = (string) ($_POST['order_key'] ?? '');
    if (!isset($profiles[$id]) || !preg_match('/^[a-zA-Z0-9]{1,40}$/D', $key)) {
        c1904_redirect_with(c1904_staff_link('cafe'), 'Please select an active waiter and review the order again.', true);
        exit;
    }
    $actor = get_current_user_id();
    $profile = ['id'=>$id,'name'=>$profiles[$id]];
    add_filter('wp_redirect', fn($url) => cafe1904_waiter_record($url, $key, $actor, $profile), 1);
}, 9);

function cafe1904_checkout_waiter() {
    $html = '<label class="ui-field" style="display:block;margin:12px 0"><span>Waiter <small>Optional</small></span><select name="waiter_id" autocomplete="off" style="width:100%;padding:12px;border-radius:12px;font:inherit;color:inherit;background:inherit"><option value="">Counter service</option>';
    foreach (cafe1904_picker() as $id=>$name) {
        $html .= '<option value="'.esc_attr($id).'">'.esc_html($name).'</option>';
    }
    return $html . '</select></label>';
}

function cafe1904_update_staff_page($html, $teamPanel=null) {
    $html = str_replace('name="price" required min="1" step="50"', 'name="price" required min="1" step="1"', $html);
    $html = str_replace('name="price" min="1" step="50"', 'name="price" min="1" step="1"', $html);
    if (str_contains($html, 'id="cafe-form"')) {
        $html = str_replace('<div class="cafe-pay">', cafe1904_checkout_waiter().'<div class="cafe-pay">', $html);
        $html = str_replace('</body>', '<script>
        const waiterForm=document.getElementById("cafe-form");
        const waiterSelect=waiterForm.querySelector("select[name=waiter_id]");
        const reviewButton=waiterForm.querySelector("[data-cafe-open]");
        if(waiterSelect && reviewButton){
            new MutationObserver(()=>{if(reviewButton.disabled) waiterSelect.value="";}).observe(reviewButton,{attributes:true,attributeFilter:["disabled"]});
            window.addEventListener("pageshow",event=>{if(event.persisted)waiterSelect.value="";});
        }
        </script></body>', $html);
    }
    if (str_contains($html, '<dt>Cashier</dt>')) {
        preg_match_all('/<b>CF-(\d+) · /u', $html, $numbers);
        $keys = array_map(fn($id)=>'cafe1904_waiter_order_'.(int)$id, $numbers[1]);
        if ($keys && function_exists('wp_prime_option_caches')) wp_prime_option_caches($keys);
        $html = preg_replace_callback('~<details class="ui-wash [^"]*">.*?</details>~s', function($match) {
            if (!preg_match('/<b>CF-(\d+) · /u', $match[0], $ids)) return $match[0];
            $profile = get_option('cafe1904_waiter_order_'.(int)$ids[1]);
            if (!$profile) return $match[0];
            return str_replace('<dt>Cashier</dt>', '<dt>Waiter</dt><dd>'.esc_html($profile['name']).'</dd><dt>Cashier</dt>', $match[0]);
        }, $html);
    }
    return $html;
}

add_action('template_redirect', function () {
    if (cafe1904_waiter_access() && str_starts_with((string)($_GET['tab'] ?? ''), 'cafe')) {
        ob_start(fn($html) => cafe1904_update_staff_page($html));
    }
}, -100);

function cafe1904_receipt_names($html,$id){
    $profile=get_option('cafe1904_waiter_order_'.$id);
    if(empty($profile['name']) || !str_contains($html,'Receipt <b>'.c1904_cafe_receipt_no((object)['id'=>$id]).'</b>')) return $html;
    $name=$profile['name'];
    $html=str_replace('<span>Served by ','<span>Served by '.esc_html($name).'</span><span>Cashier ',$html);
    return str_replace('Served%20by%20','Served%20by%20'.rawurlencode($name).'%0ACashier%20',$html);
}
add_action('template_redirect',function(){
    if(cafe1904_waiter_access() && ($_GET['tab']??'')==='cafe_receipt'){
        $id=absint($_GET['id']??0);
        ob_start(fn($html)=>cafe1904_receipt_names($html,$id));
    }
    if(get_current_blog_id()===1 && untrailingslashit(wp_parse_url($_SERVER['REQUEST_URI']??'',PHP_URL_PATH))==='/cafe'){
        ob_start(fn($html)=>str_replace('href="https://app.1904solutions.com/?tab=cafe" data-magnetic><span>Order ahead</span>','href="https://1904solutions.com/cafe/menu/" data-magnetic><span>View menu</span>',$html));
    }
},-110);
add_filter('wp_mail',function($mail){
    if(!cafe1904_waiter_access() || !preg_match('/Your 1904 Cafe receipt CF-([0-9]+)/',$mail['subject'],$m)) return $mail;
    $p=get_option('cafe1904_waiter_order_'.(int)$m[1]);
    if(!empty($p['name'])) $mail['message']=preg_replace_callback('~(<tr[^>]*>\s*<td[^>]*>Served by</td>\s*<td[^>]*>)(.*?)(</td>\s*</tr>)~is',fn($r)=>$r[1].esc_html($p['name']).$r[3].str_replace('Served by','Cashier',$r[0]),$mail['message']);
    return $mail;
});
