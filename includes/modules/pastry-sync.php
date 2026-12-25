<?php
/**
 * Pastry stock follows the batches straight away.
 *
 * Why: the chef records a batch on the kitchen screen, but the counter kept showing the pastry as sold out. The stock
 * sync (chowdeck.php, c1904_ps_sync) already works out made minus sold; it just was not running often enough. This module
 *  - re-runs that sync (at most every 20 seconds) whenever any page on the cafe site is served,
 *  - gives the counter a small live feed (?c1904_ps=1, read only when the counter is used: page load, coming back to
 *    the screen, tapping a pastry; no timer) so tiles show "N left" and flip between sold out and on sale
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
 // No timer, so an idle counter puts no load on the server. The counter checks stock only when something happens:
 // the page loads (after every sale), the cashier comes back to the screen, or taps a pastry (at most every 20 seconds).
 let last=Date.now();
 function soon(){if(Date.now()-last<20000)return;last=Date.now();tick()}
 paint();
 document.addEventListener('visibilitychange',()=>{if(!document.hidden)soon()});
 window.addEventListener('focus',soon);
 form.addEventListener('click',e=>{const t=e.target.closest&&e.target.closest('[data-cafe-item]');if(t&&state[t.getAttribute('data-cafe-item')])soon()},true);
})();
</script>
		<?php
	},
	97
);

/**
 * Kitchen screen: a blinking "Pastry low" alert beside the order bell. Tapping it lists which pastries need another batch.
 * The kitchen page is printed by kitchen.php and ends with exit, so this adds its part to the page output rather than
 * editing that file. Kitchen screens only (not the barista), today's page only. Stock updates ride on the kitchen's own
 * live order check (?k_live=1), so the alert adds no requests of its own.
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
		$kitchen = in_array( $role, array( 'c1904_chef', 'c1904_linechef', 'c1904_assistant', 'c1904_kitchen' ), true );
		if ( $kitchen && isset( $_GET['k_live'] ) ) {
			// The kitchen already asks for new orders every few seconds. Pastry stock rides along only when that answer
			// carries fresh kitchen data (a new or changed order, or the once-a-minute sync), so it costs no extra request.
			ob_start(
				function ( $out ) {
					$j = json_decode( $out, true );
					if ( ! is_array( $j ) || empty( $j['data'] ) ) {
						return $out;
					}
					try {
						$j['ps'] = (object) c1904_psf_state();
					} catch ( \Throwable $e ) {
						return $out;
					}
					return wp_json_encode( $j );
				}
			);
			return;
		}
		if ( ! $kitchen || array_diff( array_keys( $_GET ), array( 'kitchen' ) ) || 'GET' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
			return;
		}
		$state = c1904_psf_state();
		$names = function_exists( 'k1904_pastries' ) ? k1904_pastries() : array();
		$part  = <<<'LOW26'
<style>
#low26{display:none;align-items:center;gap:8px;padding:6px 12px 6px 10px;min-height:39px;border-radius:24px;background:#ffffff18;color:#fff;font-size:14px;font-weight:650;box-shadow:inset 0 0 0 1px #ff744e80}
#low26.on{display:inline-flex}
#low26 i{width:10px;height:10px;border-radius:50%;background:var(--signal,#ff744e);box-shadow:0 0 0 0 #ff744e99;animation:low26 1.6s ease-out infinite}
#low26 b{background:var(--signal,#ff744e);color:#fff;border-radius:12px;padding:1px 8px;font-size:13px}
@keyframes low26{0%{box-shadow:0 0 0 0 #ff744ea0}70%{box-shadow:0 0 0 9px #ff744e00}100%{box-shadow:0 0 0 0 #ff744e00}}
#lowlist26{margin:12px auto;max-width:760px;padding:18px;background:#fff;border-radius:18px;border:1px solid var(--edge19,#dfe3dc);border-top:5px solid var(--signal,#ff744e)}
#lowlist26 .pair{margin-bottom:4px}#lowlist26 h3{margin:0;font-size:20px;letter-spacing:-.3px}#lowlist26 .pair button{background:#e5eee9;border-radius:13px;min-height:38px;padding:7px 14px}
#lowlist26 .lowsub{margin:0 0 6px;color:#54665f;font-size:14px}
.low26row{display:grid;grid-template-columns:44px minmax(0,1fr) auto;align-items:center;gap:6px 14px;padding:12px 0;border-bottom:1px solid #ebeae1}
.low26row:last-child{border-bottom:0}.low26row .image19{width:44px;height:44px;border-radius:11px;background:#eef1ec;overflow:hidden;display:block}.low26row .image19 img{width:100%;height:100%;object-fit:cover}
.low26row strong{font-size:17px}.low26row span.n{font-weight:700;font-variant-numeric:tabular-nums;white-space:nowrap}
.low26bar{grid-column:2/4;height:6px;border-radius:6px;background:#eef1ec;overflow:hidden}.low26bar i{display:block;height:100%;border-radius:6px;background:var(--signal,#ff744e)}
.low26row.out span.n{background:#ffe3da;color:#a42b0c;border-radius:12px;padding:3px 10px;font-size:13px}
#lowgo26{margin-top:14px;width:100%;background:var(--accent,#ffcb57);color:var(--ink,#152f28);border-radius:14px;min-height:48px;font-weight:700}
body #tiles .tile{white-space:nowrap;justify-content:flex-start;align-items:baseline;gap:12px}#tiles .tile b{font-weight:800;line-height:1}
@media(max-width:820px){body #tiles.tiles{grid-template-columns:repeat(2,minmax(0,1fr));gap:8px}#tiles .tile{font-size:14px;padding:12px 14px}#tiles .tile b{font-size:24px}}
@media(prefers-reduced-motion:reduce){#low26 i{animation:none}}@media print{#low26,#lowlist26{display:none!important}}
</style>
<section id="lowlist26" hidden aria-labelledby="lowhead26"><div class="pair"><h3 id="lowhead26">Pastries running low</h3><button type="button" id="lowclose26">Close</button></div><p class="lowsub">20% or less of today's batches left. Recording a new batch clears the alert.</p><div id="lowrows26"></div><button type="button" id="lowgo26">Record a batch</button></section>
<script>
(()=>{
 const bell=document.getElementById('bell26');if(!bell)return;
 let state=__STATE__;
 const names=__NAMES__;
 const pill=document.createElement('button');pill.type='button';pill.id='low26';pill.setAttribute('aria-controls','lowlist26');pill.setAttribute('aria-expanded','false');bell.before(pill);
 const box=document.getElementById('lowlist26'),rows=document.getElementById('lowrows26');
 const anchor=document.getElementById('alerts26');if(anchor)anchor.before(box);
 const pic=id=>{if(typeof photo19==='function')return photo19(id);const s=document.createElement('span');s.className='image19';return s};
 let known=new Set(),ready=false;
 function low(){return Object.entries(state).filter(([,s])=>s.made>0&&(s.out||s.left<=Math.max(1,Math.ceil(s.made*0.2)))).map(([id,s])=>({id,name:names[id]||('Item '+id),...s})).sort((a,b)=>a.left/a.made-b.left/b.made)}
 function draw(){
  const list=low();
  pill.classList.toggle('on',list.length>0);
  pill.replaceChildren(document.createElement('i'),document.createTextNode('Pastry low'),Object.assign(document.createElement('b'),{textContent:String(list.length)}));
  pill.setAttribute('aria-label',list.length+(list.length===1?' pastry':' pastries')+' running low. Show which.');
  rows.replaceChildren();
  for(const p of list){
   const r=document.createElement('div');r.className='low26row'+(p.left>0?'':' out');
   const n=document.createElement('strong');n.textContent=p.name;
   const c=document.createElement('span');c.className='n';c.textContent=p.left>0?p.left+' of '+p.made+' left':'Sold out';
   const bar=document.createElement('div');bar.className='low26bar';const f=document.createElement('i');f.style.width=Math.max(4,Math.round(100*p.left/p.made))+'%';bar.append(f);
   r.append(pic(p.id),n,c);if(p.left>0)r.append(bar);rows.append(r);
  }
  if(!list.length){box.hidden=true;pill.setAttribute('aria-expanded','false')}
  const fresh=list.filter(p=>!known.has(p.id));
  if(fresh.length&&ready){
   const h=document.getElementById('history');
   for(const p of fresh)if(h)h.prepend(Object.assign(document.createElement('p'),{textContent:'Low stock · '+p.name+' · '+(p.left>0?p.left+' left':'sold out')}));
   try{if(typeof audio!=='undefined'&&audio&&typeof chime==='function')chime()}catch(e){}
  }
  known=new Set(list.map(p=>p.id));ready=true;
 }
 pill.onclick=()=>{box.hidden=!box.hidden;pill.setAttribute('aria-expanded',String(!box.hidden));if(!box.hidden)box.scrollIntoView({behavior:'smooth',block:'start'})};
 document.getElementById('lowclose26').onclick=()=>{box.hidden=true;pill.setAttribute('aria-expanded','false')};
 document.getElementById('lowgo26').onclick=()=>{box.hidden=true;try{view='pastries';render();window.scrollTo(0,0)}catch(e){location.href='/'}};
 // No timer of its own: read the stock that rides along with the kitchen's own order check.
 const own=window.fetch.bind(window);
 window.fetch=async(...a)=>{const r=await own(...a);try{if(String(a[0]).indexOf('k_live=')>=0)r.clone().json().then(j=>{if(j&&j.ps){state=j.ps;draw()}}).catch(()=>{})}catch(e){}return r};
 draw();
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

