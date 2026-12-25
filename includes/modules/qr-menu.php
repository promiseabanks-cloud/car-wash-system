<?php
if (!defined('ABSPATH')) { exit; }

function c1904_qr_guest_name($value) {
    $words = preg_split('/\s+/u', trim(is_string($value) ? $value : ''), 2);
    $first = $words[0] ?? '';
    return preg_match("/^[\\p{L}][\\p{L}\\p{M}'’\-]{0,27}$/u", $first) ? $first : '';
}

add_action('rest_api_init', function () {
    register_rest_route('c1904-qr/v1', '/basket', [
        'methods' => 'POST',
        'permission_callback' => function ($request) {
            return ($request->get_header('origin') === 'https://1904solutions.com' || ($request->get_header('origin') === 'https://admin.1904solutions.com' && cafe1904_service_role()==='c1904_waiter')) && $request->is_json_content_type();
        },
        'callback' => function ($request) {
            $data = $request->get_json_params();
            $name = c1904_qr_guest_name($data['first'] ?? null);
            $cart = $data['cart'] ?? null;
            if (!$name || !is_array($cart) || !$cart || count($cart) > 15) {
                return new WP_Error('invalid_basket', 'Enter your first name and choose up to 15 different items.', ['status' => 400]);
            }
            foreach ($cart as $id => $quantity) {
                if (!ctype_digit((string) $id) || $id < 1 || !is_int($quantity) || $quantity < 1 || $quantity > 10) {
                    return new WP_Error('invalid_quantity', 'Choose between 1 and 10 of each item.', ['status' => 400]);
                }
            }
            $take=$data['takeout']??[];
            if(!is_array($take))return new WP_Error('bad_take','Check takeaway quantities.',['status'=>400]);
            foreach($take as $id=>$q)if(!isset($cart[$id]) || !is_int($q) || $q<0 || $q>$cart[$id])return new WP_Error('bad_take','Check takeaway quantities.',['status'=>400]);
            $limit = 'c1904_qr_rate_' . hash_hmac('sha256', $_SERVER['REMOTE_ADDR'] ?? '', wp_salt());
            $attempts = (int) get_site_transient($limit);
            if ($attempts >= 50) {
                return new WP_Error('basket_limit', 'Please wait a few minutes or ask at the counter.', ['status' => 429]);
            }
            set_site_transient($limit, $attempts + 1, 5 * MINUTE_IN_SECONDS);
            $priced = c1904_co_cart(wp_json_encode($cart));
            if(!is_wp_error($priced)&&t14_on())$priced['total']=t14_calc($priced['lines']);
            if (is_wp_error($priced)) {
                return new WP_Error('menu_changed', $priced->get_error_message(), ['status' => 409]);
            }
            global $wpdb;
            $code = '';
            for ($attempt = 0; $attempt < 8; $attempt++) {
                $pool = '23456789ABCDEFGHJKLMNPQRSTUVWXYZ';
                $candidate = '';
                for ($position = 0; $position < 5; $position++) {
                    $char = $pool[random_int(0, strlen($pool) - 1)];
                    $candidate .= $char;
                    $pool = str_replace($char, '', $pool);
                }
                $lock = '1904_menu_' . $candidate;
                if (!$wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s,0)', $lock))) continue;
                try {
                    if (get_site_transient('c1904_qr_' . $candidate) !== false) continue;
                    $payload = ['takeout'=>$take,'first' => $name, 'cart' => $cart, 'total' => $priced['total']];
                    if(cafe1904_service_role()==='c1904_waiter') $payload['waiter_id']='staff_'.get_current_user_id();
                    if (set_site_transient('c1904_qr_' . $candidate, $payload, 30 * MINUTE_IN_SECONDS)) {
                        $code = $candidate;
                        break;
                    }
                } finally {
                    $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock));
                }
            }
            if (!$code) {
                return new WP_Error('basket_save', 'Could not save your basket. Please try again.', ['status' => 503]);
            }
            $response = new WP_REST_Response(['code' => $code, 'total' => $priced['total']], 201);
            $response->header('Cache-Control', 'private, no-store');
            return $response;
        },
    ]);
    register_rest_route('c1904-qr/v1', '/lookup', [
        'methods' => 'POST',
        'permission_callback' => fn() => c1904_is_staff_site() && current_user_can('c1904_staff') && c1904_in_unit('cafe'),
        'callback' => function ($request) {
            $code = strtoupper(trim((string) $request->get_param('code')));
            $basket = preg_match('/^(?:[2-9A-HJ-NP-Z]{5}|[0-9A-F]{10})$/D', $code) ? get_site_transient('c1904_qr_' . $code) : false;
            if (!$basket) {
                return new WP_Error('basket_missing', 'Check the code. Baskets expire after 30 minutes.', ['status' => 404]);
            }
            $priced = c1904_co_cart(wp_json_encode($basket['cart']));
            if(!is_wp_error($priced)&&t14_on())$priced['total']=t14_calc($priced['lines']);
            if (is_wp_error($priced)) {
                return new WP_Error('menu_changed', $priced->get_error_message(), ['status' => 409]);
            }
            $basket['price_changed'] = $basket['total'] !== $priced['total'];
            $response = new WP_REST_Response($basket);
            $response->header('Cache-Control', 'private, no-store');
            return $response;
        },
    ]);
});

add_action('wp_footer', function () {
    if (!function_exists('c1904_is_staff_site') || !c1904_is_staff_site() ||
        !current_user_can('c1904_staff') || (c1904_shell()['render']??'')!=='c1904_staff_screen_cafe' || !c1904_in_unit('cafe')) {
        return;
    }
    ?>
    <script>
    window.addEventListener('load', () => {
      const counter = document.querySelector('form[data-cafe]');
      const cartField = counter?.querySelector('[data-cafe-cart]');
      const nameField = counter?.querySelector('input[name="customer_name"]');
      const firstName = counter?.querySelector('input[placeholder="Ask what name to use"]');
      if (!cartField || !nameField || !firstName || counter.querySelector('[data-qr-load]')) return;
      const button = document.createElement('button');
      button.type = 'button';
      button.className = 'ui-btn';
      button.dataset.qrLoad = '';
      button.textContent = 'Load QR basket';
      const status = document.createElement('p');
      status.setAttribute('role', 'status');
      firstName.closest('label').before(button, status);
      new MutationObserver(() => {
        if (!nameField.value) status.textContent = '';
      }).observe(nameField, {attributes:true, attributeFilter:['value']});
      button.addEventListener('click', async () => {
        const basketHasItems = () => Object.keys(JSON.parse(cartField.value || '{}')).length > 0;
        if (basketHasItems()) {
          status.textContent = 'Finish or clear the current basket before loading another.';
          return;
        }
        const code = prompt('Enter the basket code from the customer’s phone');
        if (!code) return;
        button.disabled = true;
        try {
          const response = await fetch(<?php echo wp_json_encode(rest_url('c1904-qr/v1/lookup')); ?>, {
            method: 'POST', credentials: 'same-origin',
            headers: {'Content-Type':'application/json','X-WP-Nonce':<?php echo wp_json_encode(wp_create_nonce('wp_rest')); ?>},
            body: JSON.stringify({code})
          });
          const basket = await response.json();
          if (!response.ok) throw new Error(basket.message || 'Could not load basket.');
          if (basketHasItems() || nameField.value || firstName.value) throw new Error('Finish or clear the current customer before loading another.');
          const tiles = new Map([...counter.querySelectorAll('[data-cafe-item]')].map(tile => [tile.dataset.cafeItem, tile]));
          const entries = Object.entries(basket.cart);
          if (entries.some(([id]) => !tiles.has(id) || tiles.get(id).disabled)) throw new Error('Reload Counter so it has the latest menu.');
          if (basket.price_changed && !confirm('The menu price changed. Load this basket at current counter prices?')) return;
          const serverSelect=counter.querySelector('select[name="waiter_id"]');
          if(basket.waiter_id && ![...(serverSelect?.options||[])].some(opt=>opt.value===basket.waiter_id)) throw new Error('Waiter unavailable. Refresh Counter and try again.');
          entries.forEach(([id, quantity]) => {
            for (let step = 0; step < quantity; step++) tiles.get(id).click();
          });
          counter.dispatchEvent(new CustomEvent('cafe-dining',{detail:basket.takeout||{}}));
          if(serverSelect) serverSelect.value=basket.waiter_id||'';
          firstName.value = basket.first;
          firstName.dispatchEvent(new Event('input', {bubbles: true}));
          status.textContent = 'QR basket loaded for ' + basket.first + '. Review it before taking payment.';
        } catch (error) {
          status.textContent = error.message;
        } finally {
          button.disabled = false;
        }
      });
    });
    </script>
    <?php
}, 100);

add_action('template_redirect', function () {
    $staff_menu=cafe1904_service_role()==='c1904_waiter' && ($_GET['tab']??'')==='waiter_menu';
    if (!$staff_menu && (strtolower($_SERVER['HTTP_HOST'] ?? '') !== '1904solutions.com' ||
        untrailingslashit(wp_parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) ?? '') !== '/cafe/menu')) {
        return;
    }
    if (!function_exists('c1904_cafe_menu') || !function_exists('c1904_co_cart')) {
        wp_die('The menu is temporarily unavailable.', '1904 Café', ['response' => 503]);
    }
    nocache_headers();
    status_header(200);
    header('Content-Type: text/html; charset=UTF-8');
    $groups = c1904_cafe_menu();
    $feature = null;
    foreach ($groups as $group) {
        foreach ($group['items'] as $dish) {
            if ($dish->photo_url && !$dish->sold_out && (int)$dish->price > 0) {
                $feature ??= $dish;
                if (stripos($dish->name, 'pancake') !== false) { $feature = $dish; break 2; }
            }
        }
    }
    ?>
<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Menu | 1904 Café</title>
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Bricolage+Grotesque:opsz,wght@12..96,600;12..96,800&amp;family=DM+Sans:opsz,wght@9..40,400;9..40,600;9..40,700&amp;display=swap">
<style>
:root{--paper:#f5f3ee;--ink:#14181f;--green:#2f5d50;--deep:#244a40;--gold:#e9b872;--line:#e3e0d8;--muted:#5a6170;--head:"Bricolage Grotesque",system-ui,sans-serif}
*{box-sizing:border-box}
[hidden],#notice:empty{display:none!important}
body{margin:0;background:var(--paper);color:var(--ink);font:16px/1.45 "DM Sans",system-ui,sans-serif;-webkit-font-smoothing:antialiased}
button,input{font:inherit;color:inherit}
button,nav a{touch-action:manipulation;cursor:pointer;border:none;border-radius:99px;font-weight:700;text-decoration:none;transition:background .2s,transform .2s}
button{background:var(--green);color:white;min-height:44px;padding:11px 18px}
button:active{transform:scale(.96)}
button:disabled{cursor:default;opacity:.65}
:focus-visible{outline:3px solid #1f4fd8;outline-offset:3px}
h1,h2,h3,.brand strong,.tools b{font:800 30px/1.06 var(--head);margin:0;letter-spacing:-.04em;font-variation-settings:"opsz" 96}
.brand,header,.tools,nav>div,main{width:min(1140px,calc(100% - 36px));margin:auto}
.brand,.tools,.actions,.brand a,.brand span,.dialog-actions,#items li{display:flex;align-items:center;justify-content:space-between;gap:10px}
.brand{padding:16px 0}.brand a{color:inherit;text-decoration:none}.brand strong{font-size:26px}.brand span{font-size:14px;color:var(--deep);font-weight:600;gap:6px}
svg{width:20px;height:20px;flex:none;vertical-align:middle}
header{position:relative;isolation:isolate;border-radius:28px;overflow:hidden;background:#16100c;color:#f3ebdd}
header{padding:clamp(23px,5vw,60px)}
header img,header:after{position:absolute;inset:0 0 0 auto;width:67%;height:100%;object-fit:cover;z-index:-2}
header:after{content:"";width:100%;background:linear-gradient(90deg,#16100c 32%,#16100c80 56%,transparent 88%);z-index:-1}
header p{display:flex;align-items:center;gap:9px;font-size:11px;text-transform:uppercase;letter-spacing:.15em;color:var(--gold);font-weight:700;margin:0}
header p:before{content:"";height:2px;width:24px;background:currentColor}
h1{font-size:clamp(35px,5.5vw,76px);line-height:.96;max-width:7em;margin:.32em 0 .42em}
#featured{background:var(--gold);color:#16100c;font-size:15px}
.tools{margin:30px auto 12px}.tools b{font-size:clamp(32px,4vw,48px)}.tools label{position:relative;width:min(62%,360px)}.tools svg{position:absolute;left:14px;top:13px;color:var(--muted)}
input{padding:12px 16px;background:#fff;border:1px solid var(--line);border-radius:14px;width:100%;display:block}
#search{padding:0 12px 0 41px;height:46px;border-radius:40px}
nav{position:sticky;top:0;background:var(--paper);z-index:2}
nav>div{display:flex;gap:8px;overflow:auto;scrollbar-width:none;padding:10px 0 13px}
nav a{white-space:nowrap;color:#41473f;padding:10px 17px;font-size:14px;border:1px solid #dad8cf}
nav a.active{background:var(--green);border-color:var(--green);color:white}
main{padding-bottom:120px}section{margin:22px 0 40px}section h2{margin-bottom:16px;font-size:clamp(25px,3vw,36px)}
.grid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:20px}
.card{cursor:pointer;background:white;border-radius:22px;overflow:hidden;display:flex;flex-direction:column;box-shadow:0 4px 20px #16100c07}
.card img,.placeholder{width:100%;height:auto;aspect-ratio:1.22;object-fit:cover}
.placeholder{background:#244a40 url(/wp-content/themes/1904/assets/img/logo-1904-white.png) center/36% auto no-repeat}
.detail{display:flex;flex-direction:column;padding:16px;flex:1}
h3{font-size:21px;letter-spacing:-.025em;line-height:1.12}
.detail p{font-size:14px;line-height:1.35;color:var(--muted);margin:7px 0 0}
.actions{margin-top:auto;padding-top:14px;gap:4px;flex-wrap:wrap;color:var(--green);font-weight:700}
.actions button{min-width:44px;padding:0 11px;font-size:22px;background:#e7f0ea;color:var(--deep)}
.actions button.chosen{background:var(--green);color:white;font-size:15px}
.actions button:disabled{font-size:13px;background:var(--paper)}
#basket,#notice{position:fixed;bottom:calc(16px + env(safe-area-inset-bottom));left:0;right:0;margin:auto;width:min(92%,440px);z-index:4;box-shadow:0 8px 30px #16100c30}
#basket{min-height:58px;background:var(--deep);font-size:17px}
#notice{bottom:88px;width:fit-content;max-width:90%;border-radius:20px;background:white;padding:8px 15px;font-size:14px}
dialog{background:#fffdf9;color:var(--ink);border:0;border-radius:26px;padding:26px;width:min(92%,460px);max-height:88dvh}
dialog::backdrop{background:#16100c88;backdrop-filter:blur(5px)}
dialog h2{margin-bottom:18px}dialog input{margin-top:6px}.secondary{background:#ebece7;color:var(--deep)}
.dialog-actions{flex-wrap:wrap}.dialog-actions button{flex:auto}
#items{list-style:none;padding:0}#items li{padding:12px 0;border-top:1px solid var(--line);font-weight:600;font-size:15px}
#items small{display:block;color:var(--green);margin-top:3px;font-size:14px}
.step{display:flex;gap:7px;align-items:center}.step button{width:38px;min-height:38px;padding:0;font-size:20px}
#total{font-weight:700;font-size:20px}#code{font:800 44px var(--head);text-align:center;letter-spacing:.1em;background:var(--deep);color:#f3ebdd;border-radius:18px;padding:15px;margin:16px 0}
#name-error,#basket-error{color:#9e311c}
@media(hover:hover){.card:hover{box-shadow:0 6px 26px #16100c19}.actions button:hover,nav a:hover{background:var(--deep);color:#fff}}
@media(max-width:900px){.grid{grid-template-columns:repeat(3,minmax(0,1fr))}}
@media(max-width:650px){
.brand{padding:13px 0}.brand img{width:42px;height:42px}.brand strong{font-size:23px}
header{border-radius:22px;padding:24px 19px}header img{width:78%;right:-12%}
header:after{background:linear-gradient(90deg,#16100c 22%,#16100ccc 43%,transparent 88%)}
h1{max-width:5.2em;font-size:clamp(31px,9vw,44px)}#featured{font-size:14px;padding:10px 14px}
.tools{margin:22px auto 5px}.grid{grid-template-columns:repeat(2,minmax(0,1fr));gap:12px}
section{margin:14px 0 30px}.detail{padding:12px}.card{border-radius:18px}h3{font-size:17px}.detail p{font-size:13px}
.actions{font-size:15px;padding-top:10px}.brand span{font-size:13px}.actions button{min-width:42px;min-height:42px}
dialog{padding:21px}.dialog-actions button{font-size:15px;padding:12px}
}
@media(prefers-reduced-motion:no-preference){dialog[open],.card.chosen{animation:appear .25s ease-out}@keyframes appear{from{opacity:0;transform:translateY(8px)}}}
</style></head><body>
<?php if($staff_menu): ?><div style="background:#15382f;padding:14px 5%;display:flex;justify-content:space-between"><a href="/" style="color:white">← My orders</a><a style="color:#ffca66" href="/?tab=waiter_menu">New customer</a></div>
<script>addEventListener('pageshow',e=>{if(e.persisted)location.reload()});</script><?php endif; ?>
<div class="brand"><a href="<?= $staff_menu?'/':'/cafe/' ?>" aria-label="1904 Café home"><img width="48" height="48" src="/wp-content/themes/1904/assets/img/logo-1904-badge.png" alt="1904"><strong>Café</strong></a><span><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M20 10c0 6-8 12-8 12S4 16 4 10a8 8 0 1 1 16 0Z"/><circle cx="12" cy="10" r="3"/></svg>Ifako-Ijaiye</span></div>
<?php if ($feature) : ?>
<header><img src="<?php echo esc_url($feature->photo_url); ?>" alt="" fetchpriority="high"><div><p>From our kitchen</p><h1><?php echo esc_html($feature->name); ?></h1><button id="featured" data-id="<?php echo (int)$feature->id; ?>">Add · ₦<?php echo number_format($feature->price); ?> &nbsp;＋</button></div></header>
<?php endif; ?>
<div class="tools"><b>Menu</b><label><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="10" cy="10" r="7"/><path d="m15 15 6 6"/></svg><input type="search" id="search" aria-label="Search menu" placeholder="Search menu"></label></div>
<nav aria-label="Menu categories"><div><a href="#all" class="active">All</a><?php foreach ($groups as $group) : ?><a href="#category-<?php echo (int) $group['cat']->id; ?>"><?php echo esc_html($group['cat']->name); ?></a><?php endforeach; ?></div></nav>
<main id="all"><p id="empty" hidden>No matches. Try another dish or drink.</p>
<?php foreach ($groups as $group) : ?>
<section id="category-<?php echo (int) $group['cat']->id; ?>"><h2><?php echo esc_html($group['cat']->name); ?></h2><div class="grid">
<?php foreach ($group['items'] as $item) :
    $price = (int) $item->price;
    if ($price < 1) continue;
    ?>
<article class="card"><?php if ($item->photo_url) : ?><img src="<?php echo esc_url($item->photo_url); ?>" alt="" loading="lazy" width="480" height="360"><?php else : ?><div class="placeholder"></div><?php endif; ?>
<div class="detail"><h3><?php echo esc_html($item->name); ?></h3><?php if ($item->description) : ?><p><?php echo esc_html($item->description); ?></p><?php endif; ?>
<div class="actions"><strong>₦<?php echo number_format($price); ?></strong><button type="button" data-item="<?php echo (int) $item->id; ?>" data-price="<?php echo $price; ?>" data-name="<?php echo esc_attr($item->name); ?>" <?php disabled((bool) $item->sold_out); ?>><?php echo $item->sold_out ? 'Sold out' : 'Add'; ?></button></div></div></article>
<?php endforeach; ?></div></section><?php endforeach; ?>
</main><button id="basket" hidden>Review basket</button><span id="notice" role="status"></span>
<dialog id="guest" aria-labelledby="guest-title"><form id="name-form"><h2 id="guest-title">Who’s ordering?</h2><label>First name<input id="first" required maxlength="28" autocomplete="given-name" autocapitalize="words"></label><p id="name-error" role="alert"></p><div class="dialog-actions"><button>Add to basket</button><button type="button" class="secondary" data-close>Cancel</button></div></form></dialog>
<dialog id="review" aria-labelledby="review-title"><?php if($staff_menu): ?><a style="display:block;color:#28564a;padding:10px" href="/?tab=waiter_menu">Start next customer →</a><?php endif; ?><h2 id="review-title">Your basket</h2><p id="guest-label"></p><ul id="items"></ul><p id="total"></p><p id="basket-error" role="alert"></p><div id="confirmation" hidden><p>Show this code at the counter within 30 minutes. Staff will confirm your order and take payment.</p><div id="code"></div></div><div class="dialog-actions"><button id="get-code">Get my code</button><button class="secondary" data-close>Back to menu</button></div></dialog>
<script>
const byId = id => document.getElementById(id);
const basket = new Map(),takeout=new Map();
const money = value => '₦' + new Intl.NumberFormat('en-NG').format(value);
let first = '', pending, result;
const buttons = [...document.querySelectorAll('[data-item]')];
const menu = new Map(buttons.map(button => [button.dataset.item, button.dataset]));
const counts = () => [...basket.values()].reduce((sum, count) => sum + count, 0);
<?=tx16_js()?>
const taxes14=()=>tx16rates.some(Boolean)?[...basket].reduce((b,[id,q])=>b+([12,64].includes(+id)||/^bottled\s+water\b/i.test(menu.get(id).name)?0:q*Number(menu.get(id).price)),0):0;
const total = () => tx16(taxes14()).add+[...basket].reduce((sum, [id, count]) => sum + count * Number(menu.get(id).price), 0);
let toast;
const tabs = [...document.querySelectorAll('nav a')];
const sections = [...document.querySelectorAll('main section')];
let category = '#all';
function filterMenu() {
  const query = byId('search').value.trim().toLowerCase();
  sections.forEach(section => {
    const cards = [...section.querySelectorAll('.card')];
    cards.forEach(card => {card.hidden = !card.querySelector('.detail').textContent.toLowerCase().includes(query) && !card.querySelector('h3').textContent.toLowerCase().includes(query);});
    section.hidden = (category !== '#all' && category !== '#' + section.id) || cards.every(card => card.hidden);
  });
  byId('empty').hidden = sections.some(section => !section.hidden);
  tabs.forEach(tab => tab.classList.toggle('active', tab.hash === category));
}
tabs.forEach(tab => tab.onclick = event => {
  event.preventDefault();
  category = tab.hash;
  byId('search').value = '';
  filterMenu();
  window.scrollTo(0,document.querySelector('.tools').getBoundingClientRect().top + scrollY - 10);
});
byId('search').oninput = () => { category = '#all'; filterMenu(); };
filterMenu();
buttons.forEach(button => {
  button.closest('.card').onclick = event => {
    if (!event.target.closest('button')) button.click();
  };
});
byId('featured')?.addEventListener('click', event => buttons.find(b => b.dataset.item === event.currentTarget.dataset.id)?.click());
function render() {
  buttons.forEach(button => {
    if (button.disabled) return;
    const qty = basket.get(button.dataset.item);
    button.classList.toggle('chosen', !!qty);
    button.textContent = qty ? qty + ' ＋' : '+';
    button.setAttribute('aria-label', 'Add ' + button.dataset.name);
  });
  const count = counts();
  byId('basket').hidden = !count;
  byId('basket').textContent = count + (count === 1 ? ' item' : ' items') + ' · ' + money(total()) + ' · Review';
  byId('guest-label').textContent = 'For ' + first;
  byId('review-title').textContent = result ? 'Your code, ' + first : 'Your basket';
  byId('guest-label').hidden = !!result;
  byId('get-code').hidden = !!result;
  byId('items').replaceChildren();
  basket.forEach((quantity, id) => {
    const row = document.createElement('li');
    const item = document.createElement('span');
    item.textContent = menu.get(id).name;
    const price = document.createElement('small');
    price.textContent = money(quantity * Number(menu.get(id).price));
    item.append(price);
    const dine=document.createElement('select');
    dine.style.cssText='display:block;font:inherit;max-width:100%;padding:8px 4px;color:#15382f;background:#f6f4ee;border:1px solid #ccc;border-radius:9px;margin-top:6px';
    dine.setAttribute('aria-label','Dining choice for '+menu.get(id).name);
    for(let n=0;n<=quantity;n++)dine.add(new Option(n===0?'Eat in':n===quantity?'Take out':(quantity-n)+' in · '+n+' out',n));
    dine.value=String(takeout.get(id)||0);
    dine.disabled=byId('get-code').dataset.busy==='1';
    dine.onchange=()=>{takeout.set(id,Number(dine.value));result=null;render()};
    item.append(dine);
    const step = document.createElement('span');
    step.className = 'step';
    for (const delta of [-1,1]) {
      const control = document.createElement('button');
      control.textContent = delta < 0 ? '−' : '+';
      control.className = 'secondary';
      control.setAttribute('aria-label', (delta < 0 ? 'Remove one ' : 'Add one ') + menu.get(id).name);
      control.disabled = byId('get-code').dataset.busy === '1' || (quantity === 10 && delta === 1);
      control.onclick = () => {
        if (quantity + delta) basket.set(id, quantity + delta);
        else basket.delete(id);
        if(!basket.has(id))takeout.delete(id);
        else if(takeout.get(id)===quantity || takeout.get(id)>quantity+delta)takeout.set(id,quantity+delta);
        result = null;
        render();
        if (!basket.size) byId('review').close();
      };
      step.append(control);
      if (delta < 0) step.append(String(quantity));
    }
    row.append(item,step);
    byId('items').append(row);
  });
  let tx=byId('tax14');if(!tx){tx=document.createElement('small');tx.id='tax14';byId('total').before(tx)}let b14=taxes14();tx.textContent=b14?tx16(b14).text:'';
  byId('total').textContent = 'Total ' + money(result ? result.total : total());
  byId('confirmation').hidden = !result;
  byId('code').textContent = result?.code || '';
  byId('get-code').disabled = !count || !!result || byId('get-code').dataset.busy === '1';
}
function add(id) {
  if ((basket.get(id) || 0) >= 10 || (!basket.has(id) && basket.size >= 15)) {
    byId('notice').textContent = 'Basket limit reached. Please ask at the counter.';
    return;
  }
  if(basket.has(id)&&takeout.get(id)===basket.get(id))takeout.set(id,basket.get(id)+1);
  basket.set(id, (basket.get(id) || 0) + 1);
  result = null;
  byId('notice').textContent = menu.get(id).name + ' added.';
  clearTimeout(toast);
  toast = setTimeout(() => byId('notice').textContent = '', 1400);
  render();
}
buttons.forEach(button => button.addEventListener('click', () => {
  if (byId('get-code').dataset.busy === '1') return;
  if (first) add(button.dataset.item);
  else { pending = button.dataset.item; byId('guest').showModal(); }
}));
byId('name-form').addEventListener('submit', event => {
  event.preventDefault();
  const name = byId('first').value.trim().split(/\s+/)[0];
  if (!/^[\p{L}][\p{L}\p{M}'’\-]{0,27}$/u.test(name)) {
    byId('name-error').textContent = 'Enter a first name using letters, apostrophes or hyphens.';
    return;
  }
  first = name;
  byId('guest').close();
  add(pending);
});
document.querySelectorAll('[data-close]').forEach(button => button.onclick = () => button.closest('dialog').close());
byId('basket').onclick = () => { render(); byId('review').showModal(); };
byId('get-code').onclick = async () => {
  byId('get-code').dataset.busy = '1';
  byId('basket-error').textContent = '';
  render();
  try {
    const response = await fetch(<?php echo wp_json_encode(rest_url('c1904-qr/v1/basket')); ?>, {
      method: 'POST', headers: {'Content-Type': 'application/json'<?php if($staff_menu) echo ",'X-WP-Nonce':".wp_json_encode(wp_create_nonce('wp_rest')); ?>},
      body: JSON.stringify({first, takeout:Object.fromEntries(takeout), cart: Object.fromEntries(basket)})
    });
    const data = await response.json();
    if (!response.ok) throw new Error(data.message || 'Could not save your basket.');
    result = data;
  } catch (error) {
    byId('basket-error').textContent = error.message;
  } finally {
    delete byId('get-code').dataset.busy;
    render();
  }
};
</script><?php do_action( 'c1904_page_end' ); ?></body></html>
    <?php
    exit;
}, -190);

