/* Response buttons (acks.php): build them in the compose window, and see the answers on the tracked email page.
   The block in the email carries its own definition in a class name, so drafts, templates and schedules keep it. */
(function () {
	'use strict';
	var X = window.CBMX; if (!X) return;
	var esc = X.esc, ic = X.ic, $ = X.$;
	X.P.acks = 'M5 5h14c1.1 0 2 .9 2 2v2c0 1.1-.9 2-2 2H5c-1.1 0-2-.9-2-2V7c0-1.1.9-2 2-2zm0 2v2h14V7H5zm0 6h9v2H5v2h7v2H5c-1.1 0-2-.9-2-2v-2c0-1.1.9-2 2-2zm16.6 1.6L23 16l-6 6-3.5-3.5 1.4-1.4 2.1 2.1 4.6-4.6z';
	var READY = ['Received, thank you', 'Yes', 'No', 'Maybe', 'Count me in', 'I’m interested', 'I’ll respond later', 'Please remind me', 'Please contact me', 'Please send more information', 'I’ll be there', 'Unfortunately, I can’t make it'];
	var SETS = [
		['Invitation', { q: 'Can you join us?', b: ['Count me in', 'Maybe', 'Can’t make it'], a: 1 }],
		['Donor follow-up', { q: '', b: ['I’m interested', 'Send me more information', 'Let’s speak next week'], t: 1 }],
		['General', { q: '', b: ['Received, thank you', 'I’ll respond later', 'Please follow up with me'] }],
		['Yes or no', { q: '', b: ['Yes', 'No', 'Maybe'] }]
	];
	var BASIC = { q: '', b: [], m: 0, d: '', c: 1, a: 0, t: 0, f: 0, v: 0, n: 1 };
	var civi = function () { return X.S.boot && X.S.boot.crm === 'civi'; };

	function enc(d) { return btoa(unescape(encodeURIComponent(JSON.stringify(d)))).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, ''); }
	function dec(s) { try { return JSON.parse(decodeURIComponent(escape(atob(s.replace(/-/g, '+').replace(/_/g, '/'))))); } catch (e) { return null; } }
	function read(el) { var m = el.className.match(/(?:^|\s)cbmj-([\w-]+)/); return m ? dec(m[1]) : null; }
	/** The block as it stands in the editor. The email gets its own copy from the server, with links. */
	function html(d) {
		var f = 'font-family:Arial,Helvetica,sans-serif;';
		return '<table class="cbm-acks cbmj-' + enc(d) + '" contenteditable="false" role="presentation" cellpadding="0" cellspacing="0" border="0" style="border-collapse:separate;margin:14px 0">' +
			(d.q ? '<tr><td style="padding:0 0 10px;' + f + 'font-size:15px;font-weight:bold">' + esc(d.q) + '</td></tr>' : '') +
			d.b.map(function (l) { return '<tr><td align="center" bgcolor="#1f6f78" style="background-color:#1f6f78;border-radius:8px;padding:11px 24px;' + f + 'font-size:15px;line-height:20px;font-weight:bold;color:#ffffff">' + esc(l) + '</td></tr><tr><td height="8" style="height:8px;font-size:0;line-height:0"></td></tr>'; }).join('') + '</table>';
	}
	/** One block per email, never inside quoted text, always one unit. */
	function tidy(cw) {
		var all = Array.prototype.filter.call(cw.ed.querySelectorAll('table[class*="cbmj-"]'), function (t) { return !t.closest('.cbm-quote,.gmail_quote,blockquote'); });
		all.forEach(function (t, i) { if (i) { t.remove(); return; } if (t.getAttribute('contenteditable') !== 'false') t.setAttribute('contenteditable', 'false'); });
		if (all.length > 1) X.toast('An email can have one set of response buttons. The second set was removed.');
		return all[0] || null;
	}

	/* ---------- compose window ---------- */
	X.on('composeTools', function () { return '<button type="button" data-acks title="Response buttons: people answer with one press" aria-label="Response buttons">' + ic('acks') + '</button>'; });
	X.on('compose', function (cw) {
		var b = $('[data-acks]', cw.el), last = null;
		tidy(cw);
		new MutationObserver(function () { tidy(cw); }).observe(cw.ed, { childList: true, subtree: true });
		var keep = function () { var s = getSelection(); if (s.rangeCount && cw.ed.contains(s.getRangeAt(0).startContainer)) last = s.getRangeAt(0).cloneRange(); };
		cw.ed.addEventListener('keyup', keep); cw.ed.addEventListener('mouseup', keep);
		if (b) b.addEventListener('click', function () { keep(); var t = tidy(cw); build(cw, t, last); });
		cw.ed.addEventListener('click', function (e) { var t = e.target.closest('table[class*="cbmj-"]'); if (t && !t.closest('.cbm-quote,.gmail_quote,blockquote')) { e.preventDefault(); build(cw, t, last); } });
	});
	function insert(cw, d, old, range) {
		var box = document.createElement('div'); box.innerHTML = html(d); var t = box.firstChild;
		if (old && old.isConnected) old.replaceWith(t);
		else {
			var at = null, ed = cw.ed, stop = ed.querySelector('.cbm-sig,.cbm-quote,.gmail_quote'); while (stop && stop.parentNode !== ed) stop = stop.parentNode;
			if (range && ed.contains(range.startContainer) && range.startContainer !== ed) { at = range.startContainer; while (at.parentNode !== ed) at = at.parentNode; if (stop && (at === stop || (stop.compareDocumentPosition(at) & 4))) at = null; }
			if (at && !at.textContent.trim() && at.nodeType === 1 && !at.querySelector('img,table')) { at.replaceWith(t); at = null; }
			else if (at) at.after(t); else ed.insertBefore(t, stop);
			var n = t.nextSibling; if (!n || n === stop) { var p = document.createElement('div'); p.innerHTML = '<br>'; t.after(p); }
		}
		cw.ed.dispatchEvent(new Event('input', { bubbles: true })); X.withCW(cw, X.saveDraft);
	}

	/* ---------- builder ---------- */
	function build(cw, old, range) {
		var d = Object.assign({}, BASIC, old ? read(old) || {} : {}); d.b = (d.b || []).slice();
		var isR = READY.concat(SETS.reduce(function (a, s) { return a.concat(s[1].b); }, []));
		var w = X.dialog('Response buttons', '<h2>' + ic('acks') + 'Response buttons</h2><p>People press a button in the email, then confirm on a short page. Only a confirmed answer counts; a press or a mail scanner does not.</p>' +
			'<div class="cbm-ackset" role="group" aria-label="Ready sets">' + SETS.map(function (s, i) { return '<button type="button" class="cbm-chip gray" data-set="' + i + '">' + esc(s[0]) + '</button>'; }).join('') + '</div>' +
			'<label class="f">Question above the buttons (optional)<input type="text" data-k="q" maxlength="160"></label>' +
			'<b class="h">Buttons</b><div class="cbm-acklist"></div>' +
			'<div class="cbm-ackadd"><select aria-label="Add a ready button"><option value="">Add a button…</option>' + READY.map(function (r) { return '<option>' + esc(r) + '</option>'; }).join('') + '</select><input type="text" maxlength="60" placeholder="or your own words" aria-label="Your own button"><button type="button" class="cbm-btn2 sm" data-add>Add</button></div>' +
			'<b class="h">On the answer page</b><div class="cbm-ackopt">' +
			chk('m', 'Allow more than one answer') + chk('c', 'Ask for a comment') + chk('a', 'Ask how many people') + chk('t', 'Ask for the best time to call') + '</div>' +
			'<b class="h">After someone answers</b><div class="cbm-ackopt">' + chk('n', 'Notify me') + (civi() ? chk('v', 'Record it in CiviCRM as an activity') : '') + '</div>' +
			'<div class="cbm-ackrow"><label>Answer until <input type="datetime-local" data-k="d"></label><label>Remind me about people with no answer after <select data-k="f"><option value="0">never</option>' + [1, 2, 3, 5, 7, 14].map(function (n) { return '<option value="' + n + '">' + n + ' day' + (n > 1 ? 's' : '') + '</option>'; }).join('') + '</select></label></div>' +
			'<p class="small">An answer is only a message to you. It never authorizes a payment or changes anyone’s details.</p>' +
			'<p class="cbm-ackerr" role="alert"></p><div class="row">' + (old ? '<button type="button" class="cbm-btn2 cbm-ackdel" data-del>Remove from email</button>' : '') + '<button type="button" class="cbm-btn2" data-x>Cancel</button><button type="button" class="cbm-send" data-ok>' + (old ? 'Save' : 'Add to email') + '</button></div>', 'cbm-ackdlg');
		function chk(k, l) { return '<label><input type="checkbox" data-k="' + k + '"> ' + l + '</label>'; }
		var list = $('.cbm-acklist', w), err = $('.cbm-ackerr', w);
		function fields() { w.querySelectorAll('[data-k]').forEach(function (i) { if (i.type === 'checkbox') i.checked = !!d[i.dataset.k]; else i.value = d[i.dataset.k] || (i.dataset.k === 'f' ? '0' : ''); }); }
		function draw(foc) {
			list.innerHTML = d.b.map(function (l, i) {
				return '<div class="r"><input type="text" maxlength="60" value="' + esc(l) + '" data-i="' + i + '" aria-label="Button ' + (i + 1) + '"><button type="button" class="cbm-icon" data-mv="-1" data-n="' + i + '" title="Move up" aria-label="Move up"' + (i ? '' : ' disabled') + '>↑</button><button type="button" class="cbm-icon" data-mv="1" data-n="' + i + '" title="Move down" aria-label="Move down"' + (i < d.b.length - 1 ? '' : ' disabled') + '>↓</button><button type="button" class="cbm-icon" data-rm="' + i + '" title="Remove" aria-label="Remove">' + ic('close') + '</button></div>';
			}).join('') || '<p class="small">No buttons yet. Pick a ready set above or add your own.</p>';
			err.textContent = '';
			if (foc) { var f = $(foc, list); if (f) f.focus(); }
		}
		function add(v) { v = v.replace(/[{}]/g, '').trim(); if (!v) return; if (d.b.length >= 10) { err.textContent = 'Ten buttons is the most.'; return; } if (d.b.indexOf(v) < 0) d.b.push(v); draw(); }
		w.addEventListener('input', function (e) { if (e.target.dataset.i) d.b[+e.target.dataset.i] = e.target.value; });
		w.addEventListener('change', function (e) {
			var k = e.target.dataset.k; if (k) { d[k] = e.target.type === 'checkbox' ? (e.target.checked ? 1 : 0) : k === 'f' ? +e.target.value : e.target.value; return; }
			if (e.target.matches('.cbm-ackadd select') && e.target.value) { add(e.target.value); e.target.value = ''; }
		});
		w.addEventListener('keydown', function (e) { if (e.key === 'Enter' && e.target.matches('.cbm-ackadd input')) { e.preventDefault(); add(e.target.value); e.target.value = ''; } });
		w.addEventListener('click', function (e) {
			var t = e.target.closest('button'); if (!t) return; var x = t.dataset;
			if (x.set) {
				var own = d.b.filter(function (l) { return isR.indexOf(l) < 0; }); if (own.length && !confirm('Replace the buttons you made?')) return;
				Object.assign(d, { m: 0, a: 0, t: 0 }, SETS[+x.set][1]); d.b = d.b.slice(); fields(); draw(); return;
			}
			if ('add' in x) { var i = $('.cbm-ackadd input', w); add(i.value); i.value = ''; i.focus(); return; }
			if (x.mv) { var a = +x.n, b = a + (+x.mv), v = d.b[a]; d.b[a] = d.b[b]; d.b[b] = v; draw('[data-i="' + b + '"]'); return; }
			if (x.rm) { d.b.splice(+x.rm, 1); draw(); return; }
			if ('del' in x) { old.remove(); w.close(); cw.ed.dispatchEvent(new Event('input', { bubbles: true })); X.withCW(cw, X.saveDraft); return; }
			if ('ok' in x) {
				var left = $('.cbm-ackadd input', w).value.trim(); if (left) add(left);
				d.b = d.b.map(function (l) { return l.replace(/[{}]/g, '').trim(); }).filter(function (l, i, a) { return l && a.indexOf(l) === i; });
				d.q = String(d.q || '').replace(/[{}]/g, '').trim();
				if (!d.b.length) { draw(); err.textContent = 'Add at least one button.'; return; }
				if (d.d && new Date(d.d) < new Date()) { draw(); err.textContent = 'The answer date is in the past.'; return; }
				w.close(); insert(cw, d, old, range);
			}
		});
		fields(); draw();
	}

	/* ---------- tracked email page ---------- */
	X.on('message', function (m, view) {
		if (!/<table\b[^>]*cbmj-/.test(m.html || '')) return;
		var box = document.createElement('section'); box.className = 'cbm-ackbox'; box.innerHTML = '<h3>' + ic('acks') + 'Responses</h3><p class="small">Loading…</p>';
		var tr = $('.cbm-track', view); if (tr) tr.after(box); else view.insertBefore(box, $('iframe', view));
		X.api('acks/' + m.id).then(function (r) { if (box.isConnected) show(m, box, r); }).catch(function (e) { box.lastChild.textContent = e.message; });
	});
	function show(m, box, r) {
		var cur = r.rows.filter(function (x) { return x.current; }), old = r.rows.filter(function (x) { return !x.current; }), max = Math.max.apply(null, r.totals.concat(1));
		var name = function (x) { return '<b>' + esc(x.name || x.email) + '</b>' + (x.name && x.email ? '<small>' + esc(x.email) + '</small>' : ''); };
		var more = function (x) { return [x.att ? x.att + (x.att === 1 ? ' person' : ' people') : '', x.call ? 'Call: ' + esc(x.call) : '', x.comment ? '“' + esc(x.comment) + '”' : ''].filter(Boolean).join('<br>'); };
		var tag = function (x) { return (x.unv ? '<span class="cbm-chip warn" title="They typed their own name and email on the page. Nobody checked it.">Not verified</span>' : '') + (x.staff ? '<span class="cbm-chip gray" title="Confirmed by someone signed in to Chabad Mail">Entered by your office</span>' : '') + (x.changed ? '<span class="cbm-chip gray">Changed</span>' : ''); };
		box.innerHTML = '<h3>' + ic('acks') + 'Responses<small>' + (r.n - r.missing.length) + ' of ' + r.n + ' confirmed' + (r.due ? ' · ' + (r.closed ? 'closed ' : 'open until ') + esc(X.fmt(r.due, 1)) : '') + '</small>' + (r.rows.length || r.missing.length ? '<button type="button" class="cbm-btn2 sm" data-csv>Export</button>' : '') + '</h3>' +
			'<div class="tot">' + r.def.b.map(function (l, i) { return '<div><span>' + esc(l) + '</span><i><u style="width:' + Math.round(r.totals[i] / max * 100) + '%"></u></i><b>' + r.totals[i] + (r.att[i] ? '<small> (' + r.att[i] + (r.att[i] === 1 ? ' person' : ' people') + ')</small>' : '') + '</b></div>'; }).join('') + '</div>' +
			(cur.length ? '<ul class="who">' + cur.map(function (x) {
				var prev = old.filter(function (o) { return o.key === x.key; });
				return '<li><div class="n">' + name(x) + '</div><div class="c"><span class="cbm-chip ok">' + esc(x.choice) + '</span>' + tag(x) + (more(x) ? '<div class="m">' + more(x) + '</div>' : '') + (prev.length ? '<div class="m">Earlier: ' + prev.map(function (o) { return esc(o.choice) + ' (' + esc(X.fmt(o.at, 1)) + ')'; }).join(', ') + '</div>' : '') + '</div><time>' + esc(X.fmt(x.at, 1)) + '</time></li>';
			}).join('') + '</ul>' : '<p class="small">No confirmed answers yet. Opening the page is not counted as an answer.</p>') +
			(r.missing.length ? '<details' + (r.missing.length < 6 ? ' open' : '') + '><summary>No answer yet (' + r.missing.length + ')</summary><p class="miss">' + r.missing.map(function (x) { return '<span title="' + esc(x.email) + '">' + esc(x.name || x.email) + '</span>'; }).join('') + '</p><button type="button" class="cbm-btn2 sm" data-mail>' + ic('send') + 'Email them</button></details>' : '');
		box.addEventListener('click', function (e) {
			if (e.target.closest('[data-mail]')) X.compose({ from: m.from, to: r.missing.map(function (x) { return { email: x.email, name: x.name || '' }; }), separate: true, subject: /^re:/i.test(m.subject) ? m.subject : 'Re: ' + m.subject });
			if (e.target.closest('[data-csv]')) csv(m, r);
		});
		if (!window.CBMSessions && !document.querySelector('script[src*="mod-sessions"]')) line(m, r.rows.slice().sort(function (a, b) { return a.id - b.id; }));
	}
	/** Confirmed answers in the plain timeline (the grouped timeline draws its own). */
	function line(m, rows) {
		var tl = $('.cbm-view .cbm-tl'); if (!tl) return;
		rows.forEach(function (x) { var li = document.createElement('li'); li.className = 'cbm-ackli'; li.innerHTML = '<b>' + esc(x.name || x.email) + '</b> ' + (x.changed ? 'changed their answer to' : 'answered') + ' <span class="cbm-chip ok">' + esc(x.choice) + '</span> ' + (x.unv ? '<span class="cbm-chip warn">Not verified</span> ' : '') + '<span>' + esc(X.fmt(x.at, 1)) + '</span>'; tl.insertBefore(li, tl.firstChild); });
	}
	function csv(m, r) {
		var q = function (v) { v = String(v == null ? '' : v); if (/^[=+\-@\t\r]/.test(v)) v = "'" + v; return '"' + v.replace(/"/g, '""') + '"'; }; // a spreadsheet must not run it as a formula
		var out = [['Name', 'Email', 'Answer', 'Time', 'Current', 'People', 'Best time to call', 'Comment', 'Verified']].concat(r.rows.map(function (x) { return [x.name, x.email, x.choice, X.fmt(x.at, 1), x.current ? 'yes' : 'no', x.att || '', x.call, x.comment, x.unv ? 'no' : 'yes']; }), r.missing.map(function (x) { return [x.name, x.email, 'No answer yet', '', '', '', '', '', '']; }));
		var a = document.createElement('a'); a.href = URL.createObjectURL(new Blob(['\ufeff' + out.map(function (l) { return l.map(q).join(','); }).join('\r\n')], { type: 'text/csv' })); a.download = 'responses-' + m.id + '.csv'; document.body.appendChild(a); a.click(); a.remove(); setTimeout(function () { URL.revokeObjectURL(a.href); }, 5000);
	}
	X.acks = { read: read, html: html };
})();
