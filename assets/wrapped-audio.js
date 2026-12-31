/* 1904 Wrapped: soundtrack, sound effects and the beat clock that the animation follows.
   Every section is cut to whole bars at 118 BPM, so changing section never breaks the rhythm. Cue sheet: docs/wrapped/CUES.md */
window.WrapAudio = (() => {
const BEAT = 60 / 118, BAR = BEAT * 4, PRE = .1, POST = .6;
const SEC = { intro: [8, 2], wash: [16, 0], tense: [8, 0], drop: [8, 0], cafe: [16, 0], kitchen: [16, 0], finale: [16, 0], sting: [3, -1] }; // bars, bar the loop returns to
const SFX = {spray: [0, 2.0], splash: [2.12, 1.8], pour: [4.04, 1.9], clink: [6.06, 2.3], sizzle: [8.48, 2.0], steam: [10.6, 1.6], wipe: [12.32, 0.7], gleam: [13.14, 2.7], impact: [15.96, 2.2], thud: [18.28, 1.3], till: [19.7, 1.8], swash: [21.62, 0.32], tick: [22.06, 0.12], pop: [22.3, 0.16], reward: [22.58, 3.8], roll: [26.5, 2.034]};
let base = '', ctx, master, music, duckG, fxBus, on = false, cur = null, want = '', t0 = 0, held = false, run = 0, mark = 0;
const raw = {}, bufs = {};
const wall = () => performance.now() / 1000;
const live = () => ctx && cur;                                   // the audio clock leads once music plays
const now = () => live() ? ctx.currentTime : run + (held ? 0 : wall() - mark);
const get = n => raw[n] ||= fetch(base + n + '.mp3').then(r => { if (!r.ok) throw Error(r.status); return r.arrayBuffer(); }).catch(() => { delete raw[n]; return null; });
const buf = n => bufs[n] ||= get(n).then(a => a && new Promise((ok, no) => ctx.decodeAudioData(a.slice(0), ok, no))).catch(() => null).then(b => { if (!b) delete bufs[n]; return b; });
function open() {
	if (ctx) return;
	ctx = new (window.AudioContext || window.webkitAudioContext)({ latencyHint: 'interactive' });
	const lim = ctx.createDynamicsCompressor(); lim.threshold.value = -4; lim.knee.value = 3; lim.ratio.value = 12; lim.attack.value = .002; lim.release.value = .14;
	master = ctx.createGain(); master.gain.value = 0; music = ctx.createGain(); music.gain.value = .82; duckG = ctx.createGain(); fxBus = ctx.createGain(); fxBus.gain.value = .95;
	music.connect(duckG).connect(lim); fxBus.connect(lim); lim.connect(master).connect(ctx.destination);
}
const ramp = (p, v, s) => { const t = ctx.currentTime; p.cancelScheduledValues(t); p.setValueAtTime(p.value, t); p.linearRampToValueAtTime(v, t + s); };
const toBeat = (min = 0, unit = BEAT) => { const e = now() - t0; return Math.max(0, Math.ceil((e + min) / unit - 1e-6) * unit - e); };
/* Switches section `wait` seconds from now. Until a section has arrived the one before keeps playing. */
async function play(name, wait = 0) {
	const same = want === name; want = name; const due = now() + wait;
	if (!ctx) { if (!same) t0 = due; return; }
	if (cur?.name === name) return;
	const b = await buf(name); if (!b || want !== name) return;
	let at = Math.max(ctx.currentTime + .02, live() ? due : ctx.currentTime + .05);
	if (live() && ctx.currentTime > due) at = ctx.currentTime + toBeat(.02, BAR);
	const [bars, back] = SEC[name], extra = b.duration - (PRE + bars * BAR + POST), off = PRE + (extra > .03 ? .025 : 0); // some decoders keep the MP3 lead-in
	const src = ctx.createBufferSource(), g = ctx.createGain(); src.buffer = b;
	if (back >= 0) { src.loop = true; src.loopStart = off + back * BAR; src.loopEnd = off + bars * BAR; }
	g.gain.setValueAtTime(0, at); g.gain.linearRampToValueAtTime(1, at + .012); src.connect(g).connect(music); src.start(at, off);
	if (cur) { const o = cur; o.g.gain.cancelScheduledValues(at); o.g.gain.setValueAtTime(1, at); o.g.gain.linearRampToValueAtTime(0, at + .07); try { o.src.stop(at + .1); } catch {} }
	cur = { name, src, g }; t0 = at;
}
let voices = [];
/* One effect. `vol` 0 to 1; `dip` pulls the music down for a moment so the effect has room. */
async function hit(name, vol = 1, dip = 0) {
	if (!ctx || !on || held) return;
	const asked = ctx.currentTime, b = await buf('sfx'), s = SFX[name]; if (!b || !s || ctx.currentTime - asked > .25 || held) return;
	const src = ctx.createBufferSource(), g = ctx.createGain(); src.buffer = b; g.gain.value = vol; src.connect(g).connect(fxBus); src.start(0, s[0], s[1]);
	const v = { src, g }; voices.push(v); src.onended = () => { voices = voices.filter(x => x !== v); };
	if (dip) { const t = ctx.currentTime, p = duckG.gain; p.cancelScheduledValues(t); p.setValueAtTime(p.value, t); p.linearRampToValueAtTime(1 - dip, t + .03); p.linearRampToValueAtTime(1, t + .65); }
}
return {
	BEAT, BAR, SEC, toBeat, play, hit,
	init(b) { base = b; mark = wall(); }, fetch: n => get(n),
	get on() { return on; }, get section() { return cur?.name || want; }, get voices() { return voices.length; }, get state() { return ctx ? ctx.state : 'none'; }, get pos() { return now() - t0; },
	/* Ends every effect still ringing: a scene that was left must not be heard over the next one. */
	clear() { if (ctx) for (const v of voices) { ramp(v.g.gain, 0, .12); try { v.src.stop(ctx.currentTime + .15); } catch {} } voices = []; },
	async sound(v) { // true when sound is really coming out
		if (v) { const first = !ctx; open(); try { await ctx.resume(); } catch {} if (ctx.state !== 'running') { on = false; return false; } on = true; ramp(master.gain, 1, .25); if (first && want) await play(want, 0); return true; }
		on = false; if (ctx) ramp(master.gain, 0, .2); return false;
	},
	hold(v) { if (v === held) return; if (v) run = now(); else mark = wall(); held = v; if (ctx) v ? ctx.suspend() : ctx.resume(); if (!v && !live()) mark = wall(); },
	level() { return ctx; },
	tap(node) { if (ctx) master.connect(node); },
};
})();
