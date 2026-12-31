/* Compose: check before sending (with a review by Claude if that is on), read receipts, kinds of email. Server: deliver.php, unsub.php */
(function () {
	'use strict';
	var X = window.CBMX; if (!X) return;
	var esc = X.esc, ic = X.ic, $ = X.$;
	X.P.check = 'M12 1 3 5v6c0 5.55 3.84 10.74 9 12 5.16-1.26 9-6.45 9-12V5l-9-4zm7 10c0 4.52-2.98 8.69-7 9.93-4.02-1.24-7-5.41-7-9.93V6.3l7-3.11 7 3.11V11zm-11.59.59L6 13l4 4 8-8-1.41-1.42L10 14.17z';

	/* ---------- what is written, without signature and quoted text ---------- */
	function own(ed) { // [range over the written part, its html]
		var stop = null, r = document.createRange();
		Array.prototype.some.call(ed.querySelectorAll('.cbm-sig,.cbm-quote,.gmail_quote,blockquote'), function (n) { while (n.parentNode !== ed) n = n.parentNode; stop = n; return true; });
		r.setStart(ed, 0); if (stop) r.setEndBefore(stop); else r.setEnd(ed, ed.childNodes.length);
		var d = document.createElement('div'); d.appendChild(r.cloneContents());
		return [r, d.innerHTML];
	}
	function state(cw) {
		var sep = $('.cbm-sep', cw.el), o = { from: cw.sel.value, subject: cw.subj.value.trim(), html: cw.ed.innerHTML, opts: JSON.stringify(cw.opts || {}), reply: cw.reply ? JSON.stringify(cw.reply) : '' };
		['to', 'cc', 'bcc'].forEach(function (k) { o[k] = JSON.stringify(cw.f[k].list.map(function (r) { return { email: r.email, name: r.name }; })); });
		if (!sep.hidden && $('input', sep).checked) o.separate = '1';
		o.files = JSON.stringify(cw.files.map(function (f) { return { name: f.name, size: f.size, type: f.type || '' }; }));
		if (cw.draftId) { o.draft_id = String(cw.draftId); o.keep_atts = JSON.stringify(cw.files.filter(function (f) { return f.srv; }).map(function (f) { return f.id; })); }
		return o;
	}
	function changed(cw) { cw.ed.dispatchEvent(new Event('input', { bubbles: true })); X.CW = cw; X.saveDraft(); }

	/* ---------- the check ---------- */
	var W = { fix: ['bad', 'Fix'], warn: ['warn', 'Warning'], note: ['gray', 'Note'], pass: ['ok', 'Pass'] };
	X.on('composeTools', function () { return '<i></i><button type="button" data-ckopen title="Check before sending" aria-label="Check before sending">' + ic('check') + '</button>'; });
	document.addEventListener('click', function (e) { if (e.target.closest && e.target.closest('[data-ckopen]') && X.CW) check(X.CW); });

	function check(cw) {
		var old = document.querySelector('.cbm-ckdlg'); if (old) old.close();
		['to', 'cc', 'bcc'].forEach(function (k) { var i = cw.f[k].input; if (i.value.trim()) i.dispatchEvent(new Event('blur')); });
		var d = X.dialog('Check before sending', '<button type="button" class="cbm-icon cbm-setx" data-x title="Close" aria-label="Close">' + ic('close') + '</button><h2>' + ic('check') + 'Check before sending</h2><div class="cbm-ckb" aria-live="polite"></div>', 'cbm-ckdlg'), rows = [];
		var box = $('.cbm-ckb', d);
		var run = function () {
			box.innerHTML = '<p class="cbm-ckwait">Looking at the message, the people and the links…</p>';
			X.post('check', state(cw)).then(function (r) { if (d.isConnected) draw(r); }).catch(function (e) { box.innerHTML = '<p>' + esc(e.message) + '</p>'; });
		};
		var line = function (r, i) {
			return '<li class="' + r.state + '"><span class="cbm-chip ' + W[r.state][0] + '">' + W[r.state][1] + '</span><div><b>' + esc(r.title) + '</b>' + (r.text ? '<small>' + esc(r.text) + '</small>' : '') +
				(r.list.length ? '<ul>' + r.list.map(function (x) { return '<li>' + esc(x) + '</li>'; }).join('') + (r.more ? '<li>and ' + r.more + ' more</li>' : '') + '</ul>' : '') + '</div>' +
				(r.fix ? '<button type="button" class="cbm-btn2 sm" data-fix="' + i + '">' + esc(r.fix.label) + '</button>' : '') + '</li>';
		};
		var draw = function (r) {
			rows = r.rows; var n = { fix: 0, warn: 0, note: 0, pass: 0 }, a = '', b = '';
			rows.forEach(function (x, i) { n[x.state]++; if (x.state === 'pass') b += line(x, i); else a += line(x, i); });
			box.innerHTML = '<p class="cbm-cksum">' + (n.fix ? '<b>' + n.fix + (n.fix === 1 ? ' thing' : ' things') + ' to fix</b>' + (n.warn ? ' and ' + n.warn + (n.warn === 1 ? ' warning' : ' warnings') : '') : n.warn ? '<b>' + n.warn + (n.warn === 1 ? ' warning' : ' warnings') + '</b>, nothing that has to be fixed' : '<b>Nothing to fix.</b>') + '</p>' +
				(a ? '<ul class="cbm-ckl">' + a + '</ul>' : '') + '<details' + (a ? '' : ' open') + '><summary>' + n.pass + (n.pass === 1 ? ' check' : ' checks') + ' passed</summary><ul class="cbm-ckl">' + b + '</ul></details>' +
				'<div class="cbm-ckai"></div><p class="small">This check finds mistakes. It can’t promise where an email will land.</p><div class="row">' +
				(X.S.boot.admin && window.CBMHealth ? '<button type="button" class="cbm-btn2 sm" data-place>Inbox test…</button>' : '') + (r.ai ? '<button type="button" class="cbm-btn2 sm" data-ckai>Ask Claude about the wording</button>' : '') + '<span class="sp"></span><button type="button" class="cbm-btn2 sm" data-again>Check again</button><button type="button" class="cbm-send" data-x>Done</button></div>';
		};
		d.addEventListener('click', function (e) {
			var f = e.target.closest('[data-fix]'), t = e.target;
			if (f) { fix(cw, rows[+f.dataset.fix].fix, d, run); return; }
			if (t.closest('[data-again]')) run();
			if (t.closest('[data-place]')) { d.close(); window.CBMHealth.place(state(cw)); }
			if (t.closest('[data-ckai]')) review(cw, $('.cbm-ckai', d), t.closest('[data-ckai]'), run);
		});
		run();
	}
	function fix(cw, f, d, run) {
		X.CW = cw; var sep = $('.cbm-sep', cw.el);
		var drop = function (emails, once) { // once: keep the first of each address
			var bad = emails.map(function (x) { return String(x).toLowerCase(); });
			['bcc', 'cc', 'to'].forEach(function (k) { // take the extra copy off Bcc first, then Cc
				for (var i = cw.f[k].list.length - 1; i >= 0; i--) { var j = bad.indexOf(String(cw.f[k].list[i].email).toLowerCase()); if (j < 0) continue; cw.f[k].list.splice(i, 1); if (once) bad.splice(j, 1); }
				X.drawAddr(k);
			});
		};
		if (f.do === 'goto') {
			d.close(); var el = f.at === 'from' ? cw.sel : f.at === 'subject' ? cw.subj : f.at === 'to' ? cw.f.to.input : cw.ed; el.focus(); if (el.scrollIntoView) el.scrollIntoView({ block: 'nearest' }); return;
		}
		if (f.do === 'health') { d.close(); if (window.CBMHealth) window.CBMHealth.open('auth'); return; }
		if (f.do === 'prefix') { cw.subj.value = cw.subj.value.replace(/^(\s*(re|fwd?|aw|tr)\s*(\[\d+\])?\s*:\s*)+/i, ''); cw.subj.dispatchEvent(new Event('input', { bubbles: true })); }
		else if (f.do === 'dedupe') drop(f.emails, true);
		else if (f.do === 'remove') drop(f.emails);
		else if (f.do === 'separate') { sep.hidden = false; $('input', sep).checked = true; $('input', sep).dispatchEvent(new Event('change', { bubbles: true })); }
		else if (f.do === 'unsub') { cw.opts.mailtype = 'list'; if (X.allAddr().length > 1) { sep.hidden = false; $('input', sep).checked = true; $('input', sep).dispatchEvent(new Event('change', { bubbles: true })); } X.toast('This is a mailing-list email now. The unsubscribe link is added at the end by itself.'); }
		else if (f.do === 'https') cw.ed.querySelectorAll('a[href]').forEach(function (a) { var h = a.getAttribute('href'); if (f.urls.indexOf(h) > -1) { if (a.textContent.trim() === h) a.textContent = 'https' + h.slice(4); a.setAttribute('href', 'https' + h.slice(4)); } });
		changed(cw); run();
	}

	/* ---------- review by Claude: nothing changes unless you take it ---------- */
	function review(cw, box, btn, run) {
		btn.disabled = true; box.innerHTML = '<p class="cbm-ckwait">Claude is reading it…</p>';
		var s = state(cw), was = own(cw.ed)[1]; s.html = was + (/\{unsubscribe\}/.test(cw.ed.innerHTML) && !/\{unsubscribe\}/.test(was) ? '<a href="{unsubscribe}">Unsubscribe</a>' : '');
		X.post('check/ai', s).then(function (r) {
			btn.disabled = false;
			box.innerHTML = '<h3>Claude’s suggestions</h3>' + (r.findings.length ? '<ul class="cbm-ckl">' + r.findings.map(function (f) { return '<li class="note"><div><b>' + esc(f.title) + '</b><small>' + esc(f.text) + '</small></div></li>'; }).join('') + '</ul>' : '<p>Nothing to change. It reads well.</p>') +
				(r.html || r.subject ? '<div class="cbm-ckdraft"><b>Suggested version</b>' + (r.subject ? '<p>Subject: ' + esc(r.subject) + '</p>' : '') + (r.html ? '<iframe title="Suggested version" sandbox></iframe>' : '') + '</div>' + (r.note ? '<p class="small">' + esc(r.note) + '</p>' : '') + '<div class="row"><button type="button" class="cbm-btn2 sm" data-no>Keep mine</button><button type="button" class="cbm-btn2 sm" data-yes>Use this version</button></div>' : (r.note ? '<p class="small">' + esc(r.note) + '</p>' : ''));
			var f = $('iframe', box); if (f) f.srcdoc = '<!doctype html><base target="_blank"><body style="font:14px Arial,sans-serif;margin:12px;color:#222;background:#fff">' + r.html + '</body>';
			box.onclick = function (e) {
				if (e.target.closest('[data-no]')) box.innerHTML = '';
				if (!e.target.closest('[data-yes]')) return;
				if (own(cw.ed)[1] !== was) { X.toast('You changed the message since. Ask again.'); return; }
				var b4 = [cw.ed.innerHTML, cw.subj.value];
				if (r.html) { var o = own(cw.ed)[0], t = document.createElement('template'); t.innerHTML = r.html; o.deleteContents(); o.insertNode(t.content); }
				if (r.subject) { cw.subj.value = r.subject; cw.subj.dispatchEvent(new Event('input', { bubbles: true })); }
				changed(cw); run();
				X.toast('Changed.', 'Undo', function () { cw.ed.innerHTML = b4[0]; cw.subj.value = b4[1]; cw.subj.dispatchEvent(new Event('input', { bubbles: true })); changed(cw); }, 12000);
			};
		}).catch(function (e) { btn.disabled = false; box.innerHTML = '<p>' + esc(e.message) + '</p>'; });
	}

	/* ---------- choices for one email (gear menu) ---------- */
	function sup(cw) { return (X.S.boot.receipt || {})[X.emailOf(cw.sel.value)] || null; }
	function list(cw) { return cw.opts.mailtype === 'list' || (cw.opts.mailtype !== 'personal' && /\{unsubscribe\}/.test(cw.ed.innerHTML)); }
	X.on('composeMore', function (cw) {
		var s = sup(cw), h = '', c = X.S.boot.cats || [];
		if (s && s[0] && !list(cw)) h += '<p class="t">Read receipt</p><label class="c"><input type="checkbox" data-opt="receipt"' + (+cw.opts.receipt ? ' checked' : '') + '><span>Ask for a read receipt<small>' + esc(s[1]) + '</small></span></label>';
		if (c.length) h += '<p class="t">What is it about?</p><div class="cbm-catsel"><select data-cat aria-label="What is it about?"><option value="">Not chosen</option>' + c.map(function (x) { return '<option value="' + esc(x.id) + '"' + (cw.opts.category === x.id ? ' selected' : '') + '>' + esc(x.label) + '</option>'; }).join('') + '</select><small>For mailing-list emails. People who left this kind are skipped.</small></div>';
		return h;
	});
	document.addEventListener('change', function (e) { if (e.target.dataset && e.target.dataset.cat !== undefined && X.CW) { X.CW.opts.category = e.target.value; X.saveDraft(); } });
	X.on('compose', function (cw) { cw.sel.addEventListener('change', function () { var s = sup(cw); if (s && !s[0]) delete cw.opts.receipt; }); });

	/* ---------- a receipt that came back ---------- */
	X.on('message', function (m, el) {
		var r = (m && m.events || []).filter(function (e) { return e.type === 'receipt'; }); if (!r.length || !el) return;
		var who = {}; m.recipients.forEach(function (x) { who[x.id] = x.name || x.email; });
		var b = document.createElement('div'); b.className = 'cbm-rcpt';
		b.innerHTML = ic('check') + '<span><b>Read receipt received</b> ' + r.map(function (e) { return (who[e.msg_id] && m.recipients.length > 1 ? 'from ' + esc(who[e.msg_id]) + ', ' : '') + esc(X.fmt(e.at, 1)); }).join('; ') + '<small>Their mail app sent a receipt. It shows the message was displayed or marked as read there, not that it was read carefully.</small></span>';
		var h = $('h1', el); if (h) h.insertAdjacentElement('afterend', b);
	});
})();
