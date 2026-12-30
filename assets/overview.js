/* Keeps the clock and the sun on the day line on Lagos time, whatever the device is set to. */
(function () {
	'use strict';
	/* Modules add their pills and the tax banner at the very top. Here the greeting leads and they follow it. */
	document.addEventListener('DOMContentLoaded', function () {
		var main = document.querySelector('.ui--staff .ui-main'), hello = main && main.querySelector(':scope > .ui-hello');
		if (!hello) { return; }
		var site = hello.querySelector('.ui-hello__site'), tools = document.createElement('div');
		tools.className = 'ov-tools';
		hello.appendChild(tools);
		[main.querySelector(':scope > .quick26'), document.getElementById('viewas19'), document.querySelector('.wa-open'), site].forEach(function (el) { if (el) { tools.appendChild(el); } });
		var tax = main.querySelector(':scope > [href*="finance=tax"]'), two = main.querySelector(':scope > .ov-two');
		main.insertBefore(hello, main.firstChild);
		if (tax && two) { main.appendChild(tax); }
	});
	var clocks = document.querySelectorAll('[data-ov-clock]'), lines = document.querySelectorAll('[data-dayline]');
	if (!clocks.length && !lines.length) { return; }
	var offset = (window.C1904OV && +window.C1904OV.offset) || 0;
	function tick() {
		var d = new Date(Date.now() + offset * 60000), h = d.getUTCHours(), m = d.getUTCMinutes();
		var text = (h < 10 ? '0' : '') + h + ':' + (m < 10 ? '0' : '') + m;
		clocks.forEach(function (c) { if (c.textContent !== text) { c.textContent = text; } });
		lines.forEach(function (l) {
			var a = +l.dataset.from, b = +l.dataset.to, now = l.querySelector('[data-now]');
			now.style.left = Math.max(0, Math.min(100, (h + m / 60 - a) / (b - a) * 100)) + '%';
		});
	}
	tick();
	setInterval(tick, 10000);
}());
