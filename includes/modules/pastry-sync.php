<?php
/**
 * Pastry stock follows the batches straight away.
 *
 * Why: the chef records a batch on the kitchen screen, but the counter kept showing the pastry as sold out. The stock
 * sync (chowdeck.php, c1904_ps_sync) already works out made minus sold; it just was not running often enough. This module
 *  - re-runs that sync (at most every 20 seconds) whenever any page on the cafe site is served,
 *  - gives the counter a small live feed (?c1904_ps=1, checked every 20s only while a pastry is at 20% or less or
 *    sold out in the last 30 minutes, otherwise every 3 minutes) so tiles show "N left" and flip between sold out and on sale
 *    without anyone reloading, and pops a short note when a new batch lands or a pastry sells out.
 * Staff only, blog 3 (the cafe site). Does nothing when pastry stock is switched off.
 *
 * @package 1904-core
 */

defined( 'ABSPATH' ) || exit;

add_action(
	'shutdown',
	function () {
		if ( 3 !== get_current_blog_id() || ! function_exists( 'c1904_ps_on' ) || ! c1904_ps_on() || wp_doing_cron() ) {
			return;
		}
		if ( get_transient( 'c1904_ps_throttle' ) ) {
			return;
		}
		set_transient( 'c1904_ps_throttle', 1, 20 );
		try {
			c1904_ps_sync();
		} catch ( \Throwable $e ) {
			error_log( '1904 pastry sync failed' );
		}
	},
	60
);

/** item id => [left, made, out] for every tracked pastry. Reads today's batches and orders once, not once per pastry. */
function c1904_psf_state() {
	$out = array();
	if ( ! function_exists( 'c1904_ps_items' ) ) {
		return $out;
	}
	$day  = c1904_ps_day();
	$made = c1904_ps_made( $day );
	$sold = c1904_ps_sold( $day );
	foreach ( c1904_ps_items() as $id ) {
		$it = c1904_cafe_item( (int) $id );
		if ( $it ) {
			$m                = (int) ( $made[ (int) $id ] ?? 0 );
			$out[ (int) $id ] = array( 'left' => max( 0, $m - (int) ( $sold[ (int) $id ] ?? 0 ) ), 'made' => $m, 'out' => (int) $it->sold_out ? 1 : 0 );
		}
	}
	return $out;
}

/** Counter staff, kitchen staff and super admins may read the pastry feed. */
function c1904_psf_allowed() {
	if ( function_exists( 'cafe1904_waiter_access' ) && cafe1904_waiter_access() ) {
		return true;
	}
	if ( is_super_admin() ) {
		return true;
	}
	return function_exists( 'cafe1904_service_role' ) && in_array( cafe1904_service_role(), array( 'c1904_chef', 'c1904_linechef', 'c1904_assistant', 'c1904_kitchen' ), true );
}

add_action(
	'init',
	function () {
		if ( empty( $_GET['c1904_ps'] ) || 3 !== get_current_blog_id() || ! is_user_logged_in() || ! c1904_psf_allowed() ) {
			return;
		}
		nocache_headers();
		// Every counter shares one answer for 10 seconds, and the stock sync keeps its 20-second throttle.
		$cached = get_transient( 'c1904_psf_feed' );
		if ( is_array( $cached ) ) {
			wp_send_json( $cached );
		}
		$on = function_exists( 'c1904_ps_on' ) && c1904_ps_on();
		if ( $on && ! get_transient( 'c1904_ps_throttle' ) ) {
			set_transient( 'c1904_ps_throttle', 1, 20 );
			c1904_ps_sync();
		}
		$feed = array( 'on' => $on, 'items' => c1904_psf_state() );
		set_transient( 'c1904_psf_feed', $feed, 10 );
		wp_send_json( $feed );
	},
	8
);

add_action(
	'wp_footer',
	function () {
		if ( ! function_exists( 'cafe1904_waiter_access' ) || ! cafe1904_waiter_access() || ( c1904_shell()['render'] ?? '' ) !== 'c1904_staff_screen_cafe' || ! c1904_ps_on() ) {
			return;
		}
		?>
<script>
(()=>{
 const form=document.querySelector('form[data-cafe]');if(!form)return;
 let state=<?php echo wp_json_encode( c1904_psf_state(), JSON_HEX_TAG | JSON_HEX_AMP ); ?>;
 const css=document.createElement('style');
 css.textContent='.cafe-tile__left{display:block;font-size:12px;font-weight:600;opacity:.8;margin-top:2px}.cafe-tile__left.is-low{color:#b45309;opacity:1}#ps-toasts{position:fixed;left:50%;bottom:90px;transform:translateX(-50%);display:flex;flex-direction:column;gap:8px;align-items:center;z-index:50;pointer-events:none}#ps-toasts div{background:#15382f;color:#fff;padding:10px 16px;border-radius:24px;font-size:14px;box-shadow:0 4px 18px #0004;transition:opacity .4s}#ps-toasts div.is-out{background:#7a271a}';
 document.head.appendChild(css);
 function paint(){
  for(const [id,s] of Object.entries(state)){
   const t=form.querySelector('[data-cafe-item="'+id+'"]');if(!t)continue;
   let l=t.querySelector('.cafe-tile__left');
   if(!l){l=document.createElement('em');l.className='cafe-tile__left';t.appendChild(l)}
   l.textContent=s.left>0?s.left+' left':'';
   l.classList.toggle('is-low',s.left>0&&s.left<=3);
  }
 }
 // Put a tile on sale or take it off sale in place, so nobody has to reload the counter.
 function flip(t,out){
  if(!!out===t.disabled)return false;
  t.disabled=!!out;t.classList.toggle('is-out',!!out);
  const tag=t.querySelector('.cafe-tile__tag'),qty=t.querySelector('[data-qty]');
  if(out){if(qty)qty.remove();if(!tag){const e=document.createElement('em');e.className='cafe-tile__tag';e.textContent='Sold out';t.insertBefore(e,t.querySelector('.cafe-tile__left'))}}
  else{if(tag)tag.remove();if(!qty){const e=document.createElement('em');e.className='cafe-tile__qty';e.hidden=true;e.setAttribute('data-qty','');t.insertBefore(e,t.querySelector('.cafe-tile__left'))}}
  return true;
 }
 function toast(text,out){
  let box=document.getElementById('ps-toasts');
  if(!box){box=document.createElement('div');box.id='ps-toasts';box.setAttribute('role','status');document.body.appendChild(box)}
  const d=document.createElement('div');d.textContent=text;if(out)d.className='is-out';box.appendChild(d);
  setTimeout(()=>{d.style.opacity='0';setTimeout(()=>d.remove(),450)},8000);
 }
 async function tick(){
  if(document.hidden)return;
  try{
   const r=await fetch(location.pathname+'?c1904_ps=1',{credentials:'same-origin',cache:'no-store'});
   if(!r.ok)return;const j=await r.json();if(!j||!j.on)return;
   const before=state;state=j.items||{};
   for(const [id,s] of Object.entries(state)){
    const t=form.querySelector('[data-cafe-item="'+id+'"]');if(!t)continue;
    const name=t.getAttribute('data-name')||'Pastry',old=before[id];
    const changed=flip(t,s.out);
    if(old&&s.left>old.left)toast('New batch added: '+name+' · '+s.left+' left');
    else if(changed&&!s.out)toast(name+' is back on sale');
    else if(changed&&s.out)toast(name+' is sold out',true);
   }
   paint();
  }catch(e){}
 }
 // Check often only when it matters: a pastry is down to 20% of what was made today, or sold out in the last 30 minutes
 // (a new batch is likely). Otherwise every 3 minutes, so a batch for a long-gone pastry still shows within 3 minutes.
 const outSince={};
 function watching(){
  const now=Date.now();
  return Object.entries(state).some(([id,s])=>{
   if(!s.out){delete outSince[id];return s.made>0&&s.left<=Math.max(1,Math.ceil(s.made*0.2))}
   if(!outSince[id])outSince[id]=s.made>0?now:now-1800000;
   return now-outSince[id]<1800000;
  });
 }
 let timer=0;
 function plan(){clearTimeout(timer);timer=setTimeout(async()=>{await tick();plan()},watching()?20000:180000)}
 paint();plan();document.addEventListener('visibilitychange',()=>{if(!document.hidden)tick().then(plan)});
})();
</script>
		<?php
	},
	97
);

/**
 * Kitchen screen: a blinking "Pastry low" alert beside the order bell. Tapping it lists which pastries need another batch.
 * The kitchen page is printed by kitchen.php and ends with exit, so this adds its part to the page output rather than
 * editing that file. Kitchen screens only (not the barista), today's page only (no ?day=, no live-poll requests).
 */
add_action(
	'template_redirect',
	function () {
		if ( 3 !== get_current_blog_id() || ! function_exists( 'c1904_ps_on' ) || ! c1904_ps_on() || ! function_exists( 'cafe1904_service_role' ) ) {
			return;
		}
		$role = cafe1904_service_role();
		if ( ! $role && is_super_admin() && isset( $_GET['kitchen'] ) ) {
			$role = 'c1904_chef';
		}
		if ( ! in_array( $role, array( 'c1904_chef', 'c1904_linechef', 'c1904_assistant', 'c1904_kitchen' ), true ) || array_diff( array_keys( $_GET ), array( 'kitchen' ) ) || 'GET' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
			return;
		}
		$state = c1904_psf_state();
		$names = function_exists( 'k1904_pastries' ) ? k1904_pastries() : array();
		$part  = <<<'LOW26'
<style>
#low26{display:none;align-items:center;gap:6px;border:0;border-radius:20px;padding:7px 12px;background:#b42318;color:#fff;font:600 13px system-ui,sans-serif;cursor:pointer;animation:low26 1.1s ease-in-out infinite}
#low26.on{display:inline-flex}@keyframes low26{50%{opacity:.35}}
#lowlist26{margin:12px auto;max-width:760px;background:#fff;border:2px solid #b42318;border-radius:14px;padding:14px 16px}
#lowlist26 h3{margin:0 0 8px;color:#b42318}#lowlist26 p{display:flex;justify-content:space-between;gap:10px;margin:0;padding:9px 0;border-bottom:1px solid #eee}#lowlist26 p:last-of-type{border:0}
#lowlist26 em{font-style:normal;font-weight:700;color:#b42318}
@media (prefers-reduced-motion:reduce){#low26{animation:none}}@media print{#low26,#lowlist26{display:none!important}}
</style>
<section id="lowlist26" hidden aria-labelledby="lowhead26"><div class="pair"><h3 id="lowhead26">Pastries running low</h3><button type="button" id="lowclose26">Close</button></div><div id="lowrows26"></div><small>Low means 20% or less of what was baked today is left. Record a new batch to clear it.</small></section>
<script>
(()=>{
 const bell=document.getElementById('bell26');if(!bell)return;
 let state=__STATE__;
 const names=__NAMES__;
 const pill=document.createElement('button');pill.type='button';pill.id='low26';pill.setAttribute('aria-controls','lowlist26');bell.before(pill);
 const box=document.getElementById('lowlist26'),rows=document.getElementById('lowrows26');
 const anchor=document.getElementById('alerts26');if(anchor)anchor.before(box);
 let known=new Set();
 function low(){return Object.entries(state).filter(([,s])=>s.made>0&&(s.out||s.left<=Math.max(1,Math.ceil(s.made*0.2)))).map(([id,s])=>({id,name:names[id]||('Item '+id),...s}))}
 function draw(){
  const list=low();
  pill.classList.toggle('on',list.length>0);
  pill.textContent='⚠ Pastry low ('+list.length+')';
  pill.setAttribute('aria-label',list.length+' pastries running low. Show which.');
  rows.replaceChildren();
  for(const p of list){const r=document.createElement('p'),a=document.createElement('span'),b=document.createElement('em');a.textContent=p.name;b.textContent=p.left>0?p.left+' left of '+p.made:'Sold out';r.append(a,b);rows.append(r)}
  if(!list.length)box.hidden=true;
  const fresh=list.filter(p=>!known.has(p.id));
  if(fresh.length&&known.size+fresh.length>0&&draw.ready){
   const h=document.getElementById('history');
   for(const p of fresh)if(h)h.prepend(Object.assign(document.createElement('p'),{textContent:'Low stock · '+p.name+' · '+(p.left>0?p.left+' left':'sold out')}));
   try{if(typeof audio!=='undefined'&&audio&&typeof chime==='function')chime()}catch(e){}
  }
  known=new Set(list.map(p=>p.id));draw.ready=true;
 }
 pill.onclick=()=>{box.hidden=!box.hidden;if(!box.hidden)box.scrollIntoView({behavior:'smooth',block:'start'})};
 document.getElementById('lowclose26').onclick=()=>{box.hidden=true};
 async function tick(){
  try{const r=await fetch('/?c1904_ps=1',{credentials:'same-origin',cache:'no-store'});if(!r.ok)return;const j=await r.json();if(j&&j.on){state=j.items||{};draw()}}catch(e){}
 }
 draw();setInterval(()=>{if(!document.hidden)tick()},60000);document.addEventListener('visibilitychange',()=>{if(!document.hidden)tick()});
})();
</script>
LOW26;
		$part = str_replace( array( '__STATE__', '__NAMES__' ), array( wp_json_encode( (object) $state, JSON_HEX_TAG | JSON_HEX_AMP ), wp_json_encode( (object) $names, JSON_HEX_TAG | JSON_HEX_AMP ) ), $part );
		// Output handlers may not start buffers of their own, so the part is ready before the page is printed.
		ob_start(
			function ( $html ) use ( $part ) {
				if ( false === strpos( $html, 'id="bell26"' ) || 1 !== substr_count( $html, '</body></html>' ) ) {
					return $html;
				}
				return str_replace( '</body></html>', $part . '</body></html>', $html );
			}
		);
	},
	-211
);

