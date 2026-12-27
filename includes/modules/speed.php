<?php
defined('ABSPATH') || exit;
// Keep the original animation intact. Set the staff site option to 'slider' to restore it.
function fast1904_list_mode(){
    return get_option('c1904_idle_mode','list')!=='slider';
}
add_action('wp_enqueue_scripts',function(){
    if(!function_exists('c1904_is_shell_site') || !c1904_is_shell_site()) return;
    $tab=preg_replace('/^c1904_(staff|app)_screen_/','',c1904_shell()['render']??'');
    if(!in_array($tab,['expenses','expense'],true)) wp_dequeue_style('c1904-exp-sides');
    if(!str_starts_with($tab,'hr_') && in_array($tab,['login','forgot','reset','reports','fin_today','fin_pnl','expenses','cafe','cafe_orders','cafe_sales','cafe_receipt','cafe_menu','cafe_screen','cafe_item'],true)) wp_dequeue_style('c1904-hr');
    if(in_array($tab,['login','forgot','reset','reports','fin_today','fin_pnl','expenses','expense','pay','daily','washers','cafe_receipt','cafe_sales','cafe_item','cafe_menu','cafe_screen'],true)){
        wp_dequeue_style('c1904-gk');
        wp_dequeue_style('c1904-co');
        wp_dequeue_script('c1904-co');
    }
    // People who only work on the car wash side never see an online order or a rider.
    if(c1904_is_staff_site() && is_user_logged_in() && !c1904_in_unit('cafe') && !c1904_is_overseer() && !str_starts_with($tab,'cafe')){
        wp_dequeue_style('c1904-gk');
        wp_dequeue_style('c1904-co');
        wp_dequeue_script('c1904-co');
    }
},999);
add_filter('template_include',function($file){
    if(!defined('C1904_DIR') || $file!==C1904_DIR.'templates/cafe-display.php' || !fast1904_list_mode())return $file;
    $src=file_get_contents(C1904_DIR.'assets/cafe-display.js');
    $a=strpos($src,'/* ---- Idle: menu slides');
    $b=strpos($src,'/* ---- Order and thank-you');
    if($a===false || $b===false || $b<=$a)return $file;
    $list=<<<'JS'
    function startSlides(){
        const root=$('[data-slide]');
        root.replaceChildren();
        const heading=document.createElement('h1');
        heading.textContent='1904 Café · Menu';
        root.append(heading);
        const grid=document.createElement('div');
        grid.className='menu-columns';
        root.append(grid);
        const cols=innerWidth>=innerHeight*1.25?3:2;
        grid.style.gridTemplateColumns='repeat('+cols+',minmax(0,1fr))';
        const stacks=Array.from({length:cols},()=>{const el=document.createElement('div');grid.append(el);return {el,n:0}});
        for(const g of menu){
            const available=g.items.filter(item=>!item.out);
            if(!available.length)continue;
            const stack=stacks.reduce((a,b)=>a.n<=b.n?a:b);
            stack.n+=available.length+2;
            const section=document.createElement('section');
            const title=document.createElement('h2');
            title.textContent=g.cat;section.append(title);
            for(const item of available){
                const row=document.createElement('div'),price=document.createElement('b');
                price.textContent=naira(item.price);
                row.append(document.createTextNode(item.name),price);section.append(row);
            }
            stack.el.append(section);
        }
        if(!menu.length)heading.textContent='Welcome to 1904 Café';
        fitMenu();
        if(document.fonts)document.fonts.ready.then(fitMenu);
    }
    function fitMenu(){
        const grid=document.querySelector('.menu-columns');
        if(!grid||!grid.clientHeight)return;
        let lo=5,hi=Math.min(innerHeight*.045,innerWidth*.032);
        for(let i=0;i<7;i++){
            const mid=(lo+hi)/2;
            grid.style.fontSize=mid+'px';
            if(grid.scrollHeight>grid.clientHeight||grid.scrollWidth>grid.clientWidth)hi=mid;else lo=mid;
        }
        grid.style.fontSize=lo+'px';
    }
    function stopSlides(){$('[data-slide]').replaceChildren()}
    let resizeTimer;
    addEventListener('resize',()=>{clearTimeout(resizeTimer);resizeTimer=setTimeout(()=>{if(shown==='idle')startSlides()},200)});
JS;
    $src=substr($src,0,$a).$list.substr($src,$b);
    $src=str_replace(['missingPhotos.clear();','setTimeout(tick, 1500)','state?display=1&code='],['','setTimeout(tick, document.hidden?10000:shown==="idle"?6000:2500)','state?display=1&board=1&code='],$src);
    $style='<style>.cd-idle{grid-template-rows:minmax(0,1fr) auto}.cd-idle .cd-slide{display:grid;grid-template-rows:auto minmax(0,1fr);height:100%;align-content:stretch;gap:1vh;padding:2vh 3vw 1vh;animation:none}.cd-slide h1{font-size:4.4vmin;color:var(--cream);text-align:center}.menu-columns{display:grid;gap:3vw;min-height:0;line-height:1.28}.menu-columns h2{font-size:1.12em;color:var(--sun);margin:.65em 0 .22em}.menu-columns section>div{display:flex;justify-content:space-between;gap:.6em;border-bottom:1px solid #ffffff1a;padding:.09em 0;overflow-wrap:anywhere}.menu-columns b{white-space:nowrap;font-variant-numeric:tabular-nums}</style>';
    ob_start(fn($html)=>preg_replace_callback('~<script src="[^"]*/assets/cafe-display\.js[^"]*"></script>~',fn()=>$style.'<script>'.$src.'</script>',$html,1));
    return $file;
},115);
// Reuse the display's local menu for up to 30s. Still read pairing and order state on every poll.
add_filter('rest_dispatch_request',function($result,$request,$route,$handler){
    if($result!==null || $route!=='/c1904/v1/cafe-screen/state' || !$request['display'] || !$request['board'] || !c1904_is_staff_site() || !fast1904_list_mode())return $result;
    $mv='list'.intdiv(time(),30);
    if($request['mv']!==$mv)return $result;
    $v=c1904_cafe_screen_get(c1904_cafe_clean_code((string)$request['code']));
    if(!$v)return $result;
    $state=$v['state']??'idle';
    $age=time()-(int)($v['at']??0);
    if(($state==='thanks' && $age>20)||($state==='order' && $age>600))$state='idle';
    return new WP_REST_Response(['known'=>true,'paired'=>!empty($v['paired']),'state'=>$state,'order'=>$state==='order'?($v['order']??null):null,'thanks'=>$state==='thanks'?($v['thanks']??null):null,'mv'=>$mv],200,['Cache-Control'=>'no-store']);
},20,4);
add_filter('rest_post_dispatch',function($res,$server,$r){
    if($r->get_route()!=='/c1904/v1/cafe-screen/state' || !$r['board'] || !$r['display'] || !c1904_is_staff_site() || !fast1904_list_mode()) return $res;
    $data=$res->get_data();
    if(isset($data['menu'])){
        $data['mv']='list'.intdiv(time(),30);
        unset($data['promos']);
        foreach($data['menu'] as &$g)foreach($g['items'] as &$item)unset($item['photo'],$item['desc']);
        $res->set_data($data);
    }
    return $res;
},90,3);

// The two hand-coded landing templates contain neither blocks nor widgets.
add_action('wp',function(){
    if(get_current_blog_id()!==1 || get_template()!=='1904' || is_admin() || is_user_logged_in() || is_preview() || is_customize_preview() || !in_array($_SERVER['REQUEST_URI']??'',['/','/cafe/'],true))return;
    remove_action('wp_head','print_emoji_detection_script',7);
    remove_action('wp_print_styles','print_emoji_styles');
    remove_action('wp_enqueue_scripts','wp_enqueue_emoji_styles');
    add_action('wp_enqueue_scripts',function(){
        foreach(['wp-block-library','wp-block-library-theme','classic-theme-styles','global-styles','wp-emoji-styles'] as $handle) wp_dequeue_style($handle);
        foreach(['t1904','gsap','gsap-scrolltrigger','lenis','t1904-motion','t1904-home','t1904-cafe'] as $handle)wp_script_add_data($handle,'strategy','defer');
    },1000);
});
