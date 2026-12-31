/* Preview: each person's own copy before sending, with what looks wrong; and one short warning line in the compose window. Server: preview.php, persona.php. */
(function () {
	'use strict';
	var X = window.CBMX; if (!X) return;
	var esc = X.esc, ic = X.ic, $ = X.$, KINDS = ['to', 'cc', 'bcc'], K = { to: 'To', cc: 'Cc', bcc: 'Bcc' }, box = null; // box = the open preview
	X.P.warn = X.P.warn || 'M1 21h22L12 2 1 21zm12-3h-2v-2h2v2zm0-4h-2v-4h2v4z';
	X.P.phone = X.P.phone || 'M17 1.01L7 1c-1.1 0-2 .9-2 2v18c0 1.1.9 2 2 2h10c1.1 0 2-.9 2-2V3c0-1.1-.9-1.99-2-1.99zM17 19H7V5h10v14z';

	function state(cw, light) { // the compose window as it is now. light: without pasted pictures (only the words are checked)
		var o = X.payload(cw); if (light) o.html = o.html.replace(/(["'])data:image\/[^"']*\1/g, '$1$1');
		return o;
	}
	function count(cw) { return KINDS.reduce(function (n, k) { return n + cw.f[k].list.filter(function (r) { return !r.bad; }).length; }, 0); }

	/* ---------- compose: the button and the line ---------- */
	X.on('compose', function (cw) {
		var test = $('[data-cw="test"]', cw.el), b = document.createElement('button');
		b.type = 'button'; b.className = 'cbm-btn2 sm cbm-pvbtn'; b.title = 'See exactly what each person will get'; b.innerHTML = ic('eye') + 'Preview';
		b.addEventListener('click', function () { open(cw); });
		if (test) test.parentNode.insertBefore(b, test);
		var ln = document.createElement('button'); ln.type = 'button'; ln.className = 'cbm-pvline'; ln.hidden = true;
		ln.addEventListener('click', function () { open(cw, true); });
		$('.cbm-cwf', cw.el).insertAdjacentElement('beforebegin', ln);
		var t, seq = 0, was = '';
		var look = function () {
			if (!cw.el.isConnected || cw.busy) return;
			var o = state(cw, true), key;
			if (count(cw) < 2) { ln.hidden = true; was = ''; return; }
			key = JSON.stringify(o); if (key === was) return; was = key;
			var me = ++seq;
			X.post('fill-check', o).then(function (d) {
				if (me !== seq) return;
				ln.hidden = !d.line; ln.classList.toggle('bad', d.block > 0);
				ln.innerHTML = ic('warn') + '<span>' + esc(d.line) + '</span><b>Look</b>';
			}).catch(function () { was = ''; });
		};
		var soon = function () { clearTimeout(t); t = setTimeout(look, 1200); };
		cw.pvLook = function () { was = ''; soon(); };
		cw.ed.addEventListener('input', soon); cw.subj.addEventListener('input', soon);
		cw.el.addEventListener('change', soon);
		KINDS.forEach(function (k) { new MutationObserver(soon).observe(cw.f[k].box, { childList: true }); });
		new MutationObserver(soon).observe(cw.ed, { childList: true });
		soon();
	});
	X.on('person', function () { if (X.CW && X.CW.pvLook) X.CW.pvLook(); });

	/* ---------- the preview ---------- */
	function open(cw, onlyBad, at) {
		X.withCW(cw, function () { KINDS.forEach(function (k) { var i = cw.f[k].input, v = i.value.trim(); if (v) { i.value = ''; X.people(v).forEach(function (p) { X.addAddr(k, p); }); } }); }); // an address still being typed
		var o;
		if (!count(cw)) { X.toast('Add at least one recipient first.'); cw.f.to.input.focus(); return; }
		if (box) return;
		var d = box = X.dialog('Preview', '<div class="pv-top"><h2>Preview</h2><span class="pv-nav" hidden><button type="button" class="cbm-icon" data-pv="-1" title="Previous person (left arrow)" aria-label="Previous person">' + ic('left') + '</button><b class="pv-n" aria-live="polite"></b><button type="button" class="cbm-icon" data-pv="1" title="Next person (right arrow)" aria-label="Next person">' + ic('right') + '</button></span><span class="sp"></span>' +
			'<span class="cbm-seg pv-w"><button type="button" data-pvw="d">Computer</button><button type="button" data-pvw="p">Phone</button></span><button type="button" class="cbm-icon" data-x title="Close" aria-label="Close">' + ic('close') + '</button></div>' +
			'<div class="pv-all"></div><div class="pv-in"><aside class="pv-side" hidden><input type="search" placeholder="Find a person" aria-label="Find a person"><label class="pv-only"><input type="checkbox"> <span></span></label><div class="pv-list" role="listbox" aria-label="People"></div></aside><section class="pv-main"><div class="cbm-empty">Loading…</div></section></div>' +
			'<div class="row pv-foot"><button type="button" class="cbm-btn2" data-pvfix hidden title="Change the name, title or greeting">' + ic('person') + 'Edit name</button><button type="button" class="cbm-btn2" data-pvtest hidden title="Sends this copy to yourself only">' + ic('send') + 'Send this as a test</button><span class="sp"></span><button type="button" class="cbm-send" data-x>Back to editing</button></div>', 'cbm-pvdlg');
		var p = { d: null, i: 0, q: '', only: false, got: {}, busy: 0 }, side = $('.pv-side', d), main = $('.pv-main', d), list = $('.pv-list', d), urls = [];
		var bad = function (x) { return x.issues.length || x.skip; };
		var shown = function () { var q = p.q.toLowerCase(); return p.d.list.map(function (x, i) { return i; }).filter(function (i) { var x = p.d.list[i]; return (!p.only || bad(x)) && (!q || (x.name + ' ' + x.email).toLowerCase().indexOf(q) > -1); }); };
		var close0 = d.close; d.close = function () { box = null; urls.forEach(function (u) { URL.revokeObjectURL(u); }); document.removeEventListener('keydown', keys); close0(); };
		var width = X.store('cbm-pvw') || 'd';
		var setW = function (w) { width = w; X.store('cbm-pvw', w); d.classList.toggle('phone', w === 'p'); d.querySelectorAll('[data-pvw]').forEach(function (b) { b.classList.toggle('on', b.dataset.pvw === w); b.setAttribute('aria-pressed', b.dataset.pvw === w); }); fit(); };
		var fit = function () { var f = $('.pv-body iframe', d); if (f) try { f.style.height = '40px'; f.style.height = Math.max(60, f.contentDocument.documentElement.scrollHeight + 8) + 'px'; } catch (e) {} };
		var issue = function (x) { return '<li class="' + (x.level === 'block' ? 'bad' : 'warn') + '">' + ic(x.level === 'block' ? 'error' : 'warn') + '<span>' + esc(x.text) + '</span></li>'; };

		var drawList = function () {
			var L = shown(), nb = p.d.list.filter(bad).length;
			$('.pv-only span', d).textContent = 'Only people with something to check (' + nb + ')';
			$('.pv-only', d).hidden = !nb;
			list.innerHTML = L.length ? L.map(function (i) {
				var x = p.d.list[i], lv = x.skip ? 'skip' : x.issues.some(function (s) { return s.level === 'block'; }) ? 'bad' : x.issues.length ? 'warn' : 'ok';
				return '<button type="button" role="option" data-pi="' + i + '" class="' + (i === p.i && !p.d.one ? 'on' : '') + '" aria-selected="' + (i === p.i) + '"><i class="' + lv + '" title="' + ({ ok: 'Nothing to check', warn: 'Something to check', bad: 'Needs fixing', skip: 'Will not be sent' })[lv] + '"></i><span>' + esc(x.name || x.email) + (x.name ? '<small>' + esc(x.email) + '</small>' : '') + '</span>' + (p.d.separate || x.kind === 'to' ? '' : '<em>' + K[x.kind] + '</em>') + '</button>';
			}).join('') : '<p>Nobody matched.</p>';
		};
		var nav = function () {
			var L = shown(), k = L.indexOf(p.i), n = p.d.list.length;
			$('.pv-nav', d).hidden = p.d.one || n < 2;
			$('.pv-n', d).textContent = L.length < n ? (k > -1 ? k + 1 : '–') + ' of ' + L.length + ' shown' : (p.i + 1) + ' of ' + n;
		};
		var names = function (L) { return L.map(function (x) { return x.name ? esc(x.name) + ' <small>&lt;' + esc(x.email) + '&gt;</small>' : esc(x.email); }).join(', '); };
		var atts = function () {
			if (!cw.files.length) return '';
			return '<div class="pv-atts"><h3>Attachments</h3><div>' + cw.files.map(function (f, i) { return '<button type="button" class="cbm-att" data-pa="' + i + '" title="Look at this file">' + (f._thumb ? '<img src="' + esc(f._thumb) + '" alt="">' : ic('attach')) + esc(f.name) + ' <small>' + X.size(f.size) + '</small></button>'; }).join('') + '</div></div>';
		};
		var draw = function (v) {
			var x = p.d.list[v.i], fr = X.people(v.from)[0] || { email: v.from };
			var hidden = !p.d.separate && !p.d.one && x.kind === 'bcc';
			main.innerHTML = (x.skip ? '<ul class="pv-iss"><li class="warn">' + ic('unsub') + '<span>' + esc(x.skip) + '</span></li></ul>' : '') + (!p.d.one && x.issues.length ? '<ul class="pv-iss">' + x.issues.map(issue).join('') + '</ul>' : '') +
				'<div class="pv-env"><h1>' + (v.subject ? esc(v.subject) : '<i>(no subject)</i>') + '</h1><dl><dt>From</dt><dd>' + names([fr]) + '</dd><dt>To</dt><dd>' + (v.line.to.length ? names(v.line.to) : 'undisclosed recipients') + '</dd>' + (v.line.cc.length ? '<dt>Cc</dt><dd>' + names(v.line.cc) + '</dd>' : '') +
				(v.line.bcc.length ? '<dt>Bcc</dt><dd>' + names(v.line.bcc) + ' <small class="nt">(only you see this line)</small></dd>' : '') + '</dl>' + (hidden ? '<p>' + esc(x.name || x.email) + ' is in Bcc: they see the To and Cc lines above, and nobody sees them.</p>' : '') + '</div>' +
				'<div class="pv-body"><iframe title="The email" sandbox="allow-same-origin allow-popups allow-popups-to-escape-sandbox"></iframe></div>' + atts() +
				(v.unsub ? '<p class="pv-un">' + ic('unsub') + '<span>Each person gets their own unsubscribe link. <a href="' + esc(v.unsub) + '" target="_blank" rel="noopener">See the page it opens</a> (a harmless test link).</span></p>' : '') +
				(v.fields.length || v.greeting ? '<details class="pv-f"' + (window.innerWidth > 782 ? ' open' : '') + '><summary>Filled in for ' + esc(p.d.one ? 'everyone' : x.name || x.email) + '</summary><dl>' + (v.greeting ? '<dt>Begins with</dt><dd>' + esc(v.greeting) + '</dd>' : '') + v.fields.map(function (f) { return '<dt>' + esc(f.label) + '</dt><dd>' + (f.value ? esc(f.value) : '<em>not known' + (f['else'] ? ', it says “' + esc(f['else']) + '”' : '') + '</em>') + '</dd>'; }).join('') + '</dl></details>' : '') +
				(v.own_greeting ? '<p class="pv-un">' + ic('person') + '<span>Their own greeting is “' + esc(v.own_greeting) + '”. Use the Greeting field in the email to have it filled in.</span></p>' : '');
			var f = $('.pv-body iframe', main);
			f.onload = function () { fit(); setTimeout(fit, 400); try { f.contentDocument.addEventListener('keydown', keys); f.contentDocument.addEventListener('keydown', function (e) { if (e.key === 'Escape') d.close(); }); } catch (e) {} };
			f.srcdoc = v.html.replace(/<head[^>]*>/i, '$&<base target="_blank">');
			main.scrollTop = 0;
			$('[data-pvfix]', d).hidden = p.d.one; $('[data-pvtest]', d).hidden = false;
		};
		var get = function (i) { return p.got[i] || (p.got[i] = X.api('preview/one?id=' + p.d.id + '&i=' + i).catch(function (e) { delete p.got[i]; throw e; })); };
		var go = function (i, tried) {
			p.i = i; nav();
			list.querySelectorAll('[data-pi]').forEach(function (b) { var on = +b.dataset.pi === i; b.classList.toggle('on', on); b.setAttribute('aria-selected', on); if (on) b.scrollIntoView({ block: 'nearest' }); });
			var id = p.d.id;
			get(i).then(function (v) {
				if (box !== d || p.i !== i || p.d.id !== id) return;
				draw(v);
				var L = shown(), nx = L[L.indexOf(i) + 1]; if (nx !== undefined) get(nx).catch(function () {}); // the next one is ready before it is asked for
			}).catch(function (e) { if (box !== d) return; if (!tried && /no longer up to date/.test(e.message)) load(p.d.list[i].email); else main.innerHTML = '<div class="cbm-empty">' + esc(e.message) + '</div>'; });
		};
		var step = function (n) { if (!p.d || p.d.one) return; var L = shown(); if (!L.length) return; var k = L.indexOf(p.i); go(L[k < 0 ? 0 : (k + n + L.length) % L.length]); };
		function keys(e) {
			if (box !== d || (e.key !== 'ArrowLeft' && e.key !== 'ArrowRight') || e.altKey || e.ctrlKey || e.metaKey) return;
			var top = document.querySelectorAll('.cbm-dlg'); if (top[top.length - 1] !== d) return;
			if (/^(INPUT|TEXTAREA|SELECT)$/.test((e.target || {}).tagName || '') && e.target.type !== 'checkbox') return;
			e.preventDefault(); step(e.key === 'ArrowRight' ? 1 : -1);
		}
		document.addEventListener('keydown', keys);
		var load = function (email) {
			o = state(cw); o.at = email || '';
			return X.post('preview', o).then(function (r) {
				if (box !== d) return;
				p.d = r; p.got = {}; p.got[r.i] = Promise.resolve(r.view);
				if (p.only && !r.list.some(bad)) { p.only = false; $('.pv-only input', d).checked = false; }
				$('.pv-all', d).innerHTML = (r.issues.length ? '<ul class="pv-iss">' + r.issues.map(issue).join('') + '</ul>' : '') + (r.one ? '<p>One shared email: everyone on it is listed and sees the same text.</p>' : !r.separate && r.list.length > 1 ? '<p>Everyone in To and Cc sees who else got it.</p>' : '');
				side.hidden = r.list.length < 2; d.classList.toggle('many', r.list.length > 1);
				drawList();
				var L = shown(); go(L.indexOf(r.i) > -1 || !L.length ? r.i : L[0]);
			}).catch(function (e) { if (box === d) main.innerHTML = '<div class="cbm-empty">' + esc(e.message) + '</div>'; });
		};
		p.only = !!onlyBad; $('.pv-only input', d).checked = p.only;
		setW(width); load(at);

		$('.pv-side [type=search]', d).addEventListener('input', function (e) { p.q = e.target.value.trim(); if (!p.d) return; drawList(); nav(); var L = shown(); if (L.length && L.indexOf(p.i) < 0 && !p.d.one) go(L[0]); });
		$('.pv-only input', d).addEventListener('change', function (e) { p.only = e.target.checked; if (!p.d) return; drawList(); nav(); var L = shown(); if (L.length && L.indexOf(p.i) < 0 && !p.d.one) go(L[0]); });
		d.addEventListener('click', function (e) {
			var b;
			if ((b = e.target.closest('[data-pv]'))) return step(+b.dataset.pv);
			if ((b = e.target.closest('[data-pvw]'))) return setW(b.dataset.pvw);
			if (!p.d) return;
			if ((b = e.target.closest('[data-pi]'))) { if (!p.d.one) go(+b.dataset.pi); return; }
			if ((b = e.target.closest('[data-pa]'))) return file(cw.files[+b.dataset.pa], cw, urls);
			if (e.target.closest('[data-pvfix]')) {
				var x = p.d.list[p.i], k = KINDS.filter(function (k) { return cw.f[k].list.some(function (r) { return r.email.toLowerCase() === x.email.toLowerCase(); }); })[0]; if (!k) return;
				X.withCW(cw, function () { X.personDlg(cw.f[k].list.filter(function (r) { return r.email.toLowerCase() === x.email.toLowerCase(); })[0], k, function () { load(x.email); }); });
				return;
			}
			if ((b = e.target.closest('[data-pvtest]')) && !b.disabled) {
				var y = p.d.list[p.i], fd = new FormData(), s = state(cw);
				Object.keys(s).forEach(function (k) { if (['to', 'cc', 'bcc', 'reply', 'save', 'tag'].indexOf(k) < 0) fd.append(k, s[k]); });
				fd.append('to', JSON.stringify([{ email: y.email, name: y.typed }]));
				if (p.d.one) fd.append('shared', '1');
				cw.files.forEach(function (f) { if (!f.srv) fd.append('files[]', f, f.name); });
				b.disabled = true;
				X.api('test', { method: 'POST', body: fd }).then(function (r) { X.toast('Test sent to ' + r.to + (r.as && !p.d.one ? ', filled in as ' + r.as : '') + '. Nobody else got it.'); }).catch(function (er) { X.toast('Test not sent: ' + er.message); }).then(function () { b.disabled = false; });
			}
		});
	}

	/* ---------- look at an attachment: pictures, PDF and text ---------- */
	function file(f, cw, urls) {
		var d = X.dialog(f.name, '<div class="pv-top"><h2>' + esc(f.name) + '</h2><span class="sp"></span><small>' + X.size(f.size) + '</small><button type="button" class="cbm-icon" data-x title="Close" aria-label="Close">' + ic('close') + '</button></div><div class="pv-file"><div class="cbm-empty">Loading…</div></div>', 'cbm-pvfile');
		var out = $('.pv-file', d), say = function (t, u) { out.innerHTML = '<div class="cbm-empty">' + ic('attach') + esc(t) + (u ? '<div class="cbm-empty-acts"><a class="cbm-btn2" href="' + esc(u) + '" download="' + esc(f.name) + '">Download</a></div>' : '') + '</div>'; };
		var blob = !f.srv ? Promise.resolve(f) : X.api('drafts/' + cw.draftId + '/file?att=' + encodeURIComponent(f.id)).then(function (r) { var b = atob(r.data), u = new Uint8Array(b.length); for (var i = 0; i < b.length; i++) u[i] = b.charCodeAt(i); return new Blob([u], { type: r.mime }); });
		blob.then(function (b) {
			if (!d.isConnected) return;
			var ext = (f.name.match(/\.([a-z0-9]+)$/i) || [])[1] || '', type = ({ png: 'image/png', jpg: 'image/jpeg', jpeg: 'image/jpeg', gif: 'image/gif', webp: 'image/webp', pdf: 'application/pdf', txt: 'text/plain', csv: 'text/plain', md: 'text/plain', ics: 'text/plain', log: 'text/plain' })[ext.toLowerCase()] || ''; // by name, never by what the file claims to be
			var u = URL.createObjectURL(new Blob([b], { type: type || 'application/octet-stream' })); urls.push(u);
			if (/^image/.test(type)) { out.innerHTML = '<img src="' + u + '" alt="' + esc(f.name) + '">'; $('img', out).onerror = function () { say('This picture can’t be shown.', u); }; }
			else if (type === 'application/pdf') {
				if (navigator.pdfViewerEnabled === false || window.innerWidth <= 782) out.innerHTML = '<div class="cbm-empty">' + ic('attach') + 'A PDF opens in its own tab here.<div class="cbm-empty-acts"><a class="cbm-btn2" href="' + u + '" target="_blank" rel="noopener">Open</a></div></div>';
				else out.innerHTML = '<iframe src="' + u + '" title="' + esc(f.name) + '"></iframe>';
			} else if (type) new Response(b.slice(0, 200000)).text().then(function (t) { out.innerHTML = '<pre></pre>'; $('pre', out).textContent = t + (b.size > 200000 ? '\n…' : ''); });
			else say('This kind of file can’t be shown here. It is attached as it is.', u);
		}).catch(function (e) { say(f.srv ? e.message : 'This file could not be read. Remove it and attach it again.'); });
	}
	X.preview = open;
})();
