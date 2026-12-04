/* TST MCP website: theme switch, mobile menu, reveal on scroll, form checks, copy buttons. */
(function () {
	'use strict';
	var root = document.documentElement;

	// ---- Light / dark colour shift ----
	var toggle = document.getElementById('theme-toggle');
	if (toggle) {
		toggle.addEventListener('click', function () {
			var dark = root.getAttribute('data-theme') !== 'dark';
			root.classList.add('theme-anim');
			if (dark) { root.setAttribute('data-theme', 'dark'); } else { root.removeAttribute('data-theme'); }
			try { localStorage.setItem('tst-theme', dark ? 'dark' : 'light'); } catch (e) {}
			window.setTimeout(function () { root.classList.remove('theme-anim'); }, 450);
		});
	}

	// ---- Sticky nav background ----
	var nav = document.getElementById('nav');
	function onScroll() { if (nav) { nav.classList.toggle('is-scrolled', window.scrollY > 8); } }
	window.addEventListener('scroll', onScroll, { passive: true });
	onScroll();

	// ---- Mobile menu ----
	var burger = document.getElementById('nav-burger');
	var links = document.getElementById('nav-links');
	function closeMenu() {
		if (!burger || !links) { return; }
		burger.setAttribute('aria-expanded', 'false');
		burger.setAttribute('aria-label', 'Open menu');
		links.classList.remove('is-open');
	}
	if (burger && links) {
		burger.addEventListener('click', function () {
			var open = burger.getAttribute('aria-expanded') !== 'true';
			burger.setAttribute('aria-expanded', open ? 'true' : 'false');
			burger.setAttribute('aria-label', open ? 'Close menu' : 'Open menu');
			links.classList.toggle('is-open', open);
		});
		links.addEventListener('click', function (ev) { if (ev.target.closest('a')) { closeMenu(); } });
		document.addEventListener('keydown', function (ev) { if (ev.key === 'Escape') { closeMenu(); } });
	}

	// ---- Reveal on scroll ----
	var reveal = document.querySelectorAll('.reveal');
	if ('IntersectionObserver' in window) {
		var io = new IntersectionObserver(function (entries) {
			entries.forEach(function (en) { if (en.isIntersecting) { en.target.classList.add('is-in'); io.unobserve(en.target); } });
		}, { rootMargin: '0px 0px -8% 0px' });
		reveal.forEach(function (el) { io.observe(el); });
	} else {
		reveal.forEach(function (el) { el.classList.add('is-in'); });
	}

	// ---- Copy buttons ----
	document.addEventListener('click', function (ev) {
		var btn = ev.target.closest('[data-copy]');
		if (!btn) { return; }
		var text = btn.getAttribute('data-copy');
		var done = function () { var old = btn.textContent; btn.textContent = 'Copied'; setTimeout(function () { btn.textContent = old; }, 1400); };
		if (navigator.clipboard && window.isSecureContext) {
			navigator.clipboard.writeText(text).then(done, function () {});
		} else {
			var ta = document.createElement('textarea'); ta.value = text; document.body.appendChild(ta); ta.select();
			try { document.execCommand('copy'); done(); } catch (e) {}
			document.body.removeChild(ta);
		}
	});

	// ---- File drop zone ----
	document.querySelectorAll('.drop').forEach(function (drop) {
		var input = drop.querySelector('input[type=file]');
		var label = drop.querySelector('.drop__file');
		if (!input) { return; }
		['dragenter', 'dragover'].forEach(function (t) { drop.addEventListener(t, function () { drop.classList.add('is-over'); }); });
		['dragleave', 'drop'].forEach(function (t) { drop.addEventListener(t, function () { drop.classList.remove('is-over'); }); });
		input.addEventListener('change', function () {
			if (label) { label.textContent = input.files && input.files[0] ? input.files[0].name : ''; }
		});
	});

	// ---- Client-side form validation (the server checks everything again) ----
	function fieldOf(input) { return input.closest('.field'); }
	function setError(input, msg) {
		var field = fieldOf(input);
		if (!field) { return; }
		var box = field.querySelector('.field__error');
		if (!box) { box = document.createElement('div'); box.className = 'field__error'; field.appendChild(box); }
		box.textContent = msg || '';
		field.classList.toggle('has-error', !!msg);
		if (msg) { input.setAttribute('aria-invalid', 'true'); } else { input.removeAttribute('aria-invalid'); }
	}
	function check(input) {
		var v = (input.value || '').trim();
		var label = input.getAttribute('data-label') || 'This field';
		if (input.type === 'file') {
			if (input.required && !(input.files && input.files.length)) { return 'Please choose a file.'; }
			var max = parseInt(input.getAttribute('data-max') || '0', 10);
			if (max && input.files && input.files[0] && input.files[0].size > max) { return 'The file is too large (max ' + Math.round(max / 1048576) + ' MB).'; }
			return '';
		}
		if (input.type === 'radio') {
			var form = input.form; var any = form && form.querySelector('input[name="' + input.name + '"]:checked');
			return input.required && !any ? 'Please choose a plan.' : '';
		}
		if (input.type === 'checkbox') { return input.required && !input.checked ? 'Please tick this box to continue.' : ''; }
		if (input.required && !v) { return label + ' is required.'; }
		if (v && input.type === 'email' && !/^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(v)) { return 'Please enter a valid email address.'; }
		var min = parseInt(input.getAttribute('minlength') || '0', 10);
		if (v && min && v.length < min) { return label + ' must be at least ' + min + ' characters.'; }
		if (v && input.pattern && !(new RegExp('^(?:' + input.pattern + ')$')).test(v)) { return input.getAttribute('data-pattern-msg') || 'Please check this value.'; }
		return '';
	}
	document.querySelectorAll('form[data-validate]').forEach(function (form) {
		form.setAttribute('novalidate', 'novalidate');
		var inputs = form.querySelectorAll('input:not([type=hidden]):not([name=website_url]), select, textarea');
		inputs.forEach(function (input) {
			input.addEventListener('blur', function () { if (input.type !== 'radio') { setError(input, check(input)); } });
			input.addEventListener('input', function () { if (fieldOf(input) && fieldOf(input).classList.contains('has-error')) { setError(input, check(input)); } });
			input.addEventListener('change', function () { setError(input, check(input)); });
		});
		form.addEventListener('submit', function (ev) {
			var first = null;
			inputs.forEach(function (input) {
				var msg = check(input);
				setError(input, msg);
				if (msg && !first) { first = input; }
			});
			if (first) {
				ev.preventDefault();
				first.focus();
				return;
			}
			var btn = form.querySelector('button[type=submit]');
			if (btn) { btn.setAttribute('disabled', 'disabled'); btn.setAttribute('data-label', btn.textContent); btn.textContent = 'Sending…'; }
		});
	});

	// Re-enable submit buttons when the page comes back from the bfcache.
	window.addEventListener('pageshow', function () {
		document.querySelectorAll('button[type=submit][disabled]').forEach(function (b) {
			b.removeAttribute('disabled'); if (b.getAttribute('data-label')) { b.textContent = b.getAttribute('data-label'); }
		});
	});
})();
