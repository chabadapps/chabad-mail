/* Chabad Mail — Gmail extras: selecting many conversations, labels, search panel, attachments page, shortcuts, split view, recent people. Server: gx.php */
(function () {
	'use strict';
	var X = window.CBMX; if (!X) return;
	var S = X.S, P = X.P, $ = X.$, ic = X.ic, esc = X.esc, app = X.app, post = X.post, api = X.api, toast = X.toast, store = X.store;
	P.tag = P.tag || 'M17.63 5.84C17.27 5.33 16.67 5 16 5L5 5.01C3.9 5.01 3 5.9 3 7v10c0 1.1.9 1.99 2 1.99L16 19c.67 0 1.27-.33 1.63-.84L22 12l-4.37-6.16zM16 17H5V7h11l3.55 5L16 17z';
	P.tune = P.tune || 'M3 17v2h6v-2H3zM3 5v2h10V5H3zm10 16v-2h8v-2h-8v-2h-2v6h2zM7 9v2H3v2h4v2h2V9H7zm14 4v-2H11v2h10zm-6-4h2V7h4V5h-4V3h-2v6z';
	P.plus = P.plus || 'M19 13h-6v6h-2v-6H5v-2h6V5h2v6h6v2z';
	var MAIN = function () { return $('#cbm-main'); };
	var phone = function () { return window.innerWidth <= 782; };
	var TRK = /^(sent|opened|clicked|unopened|failed)$/;
	function keyOf(t) { return t.acct + '/' + t.id; }
	function n1(n) { return n === 1 ? 'Conversation' : n + ' conversations'; }

	/* ---------- selecting ---------- */
	var sel = {}, anchor = null, cur = null, selBox = '';
	function keys() { return Object.keys(sel); }
	function canSel() { return X.isG(S.box) && (!S.view || !!$('#cbm-read')); }
	function rows() { return Array.prototype.slice.call(MAIN().querySelectorAll('.cbm-row')); }
	function rk(r) { return r.dataset.t || 'm' + r.dataset.id; }
	function gkeys() { return canSel() ? (S.gitems || []).map(keyOf) : []; }
	function item(key) { return (S.gitems || []).filter(function (t) { return keyOf(t) === key; })[0] || X.gItem(key); }
	function paint() {
		var main = MAIN(), bar = $('.cbm-bar', main); if (!bar) return;
		var k = keys(), all = gkeys(), on = k.length > 0 && canSel(), open = S.view === 't' && S.thread ? keyOf(S.thread) : S.view ? 'm' + S.view : '';
		main.classList.toggle('seling', on);
		rows().forEach(function (r) {
			var key = rk(r), s = !!sel[key]; r.classList.toggle('sel', s); r.classList.toggle('kcur', key === cur); r.classList.toggle('open', !!$('#cbm-read') && key === open);
			var c = $('.cbm-ck', r); if (c) c.setAttribute('aria-checked', s ? 'true' : 'false');
		});
		var sb = $('.cbm-selbar', main);
		if (canSel() && all.length && !$('.cbm-ckall', bar)) bar.insertAdjacentHTML('afterbegin', '<button type="button" class="cbm-icon cbm-ckall" data-bk="all" title="Select all on this page" aria-label="Select all on this page"><i class="cbm-box"></i></button>');
		if (!on) { if (sb) sb.remove(); return; }
		var its = k.map(item).filter(Boolean), un = its.some(function (t) { return t.unread; }), st = its.some(function (t) { return !t.starred; });
		var b = function (a, icon, title) { return '<button type="button" class="cbm-icon" data-bk="' + a + '" title="' + title + '" aria-label="' + title + '">' + ic(icon) + '</button>'; };
		var h = '<button type="button" class="cbm-icon cbm-ckall" data-bk="all" title="' + (k.length === all.length ? 'Select none' : 'Select all on this page') + '" aria-label="Select all or none"><i class="cbm-box ' + (k.length === all.length ? 'on' : 'some') + '">' + ic('check') + '</i></button><b class="n" aria-live="polite">' + k.length + '<span> selected</span></b>' +
			(S.box === 'gsent' ? '' : b('archive', 'archive', 'Archive (e)')) + b('trash', 'trash', 'Delete (#)') + (un ? b('read', 'drafts', 'Mark as read (Shift+I)') : b('unread', 'unread', 'Mark as unread (Shift+U)')) + b('snooze', 'snooze', 'Snooze (b)') +
			(st ? b('star', 'star', 'Star (s)') : b('unstar', 'starb', 'Remove star (s)')) + b('label', 'tag', 'Labels (l)') + '<span class="sp"></span>' + b('none', 'close', 'Clear selection (Esc)');
		if (!sb) { sb = document.createElement('div'); sb.className = 'cbm-selbar'; sb.setAttribute('role', 'toolbar'); sb.setAttribute('aria-label', 'Selected conversations'); main.insertBefore(sb, bar); }
		if (sb.dataset.h !== h) { sb.dataset.h = h; sb.innerHTML = h; }
	}
	function clearSel() { sel = {}; anchor = null; paint(); }
	function toggle(key, range) {
		var all = gkeys(), a = all.indexOf(anchor), b = all.indexOf(key);
		if (range && a > -1 && b > -1) all.slice(Math.min(a, b), Math.max(a, b) + 1).forEach(function (k) { sel[k] = 1; });
		else if (!sel[key]) sel[key] = 1; else delete sel[key];
		anchor = key; paint();
	}
	X.on('list', function () {
		var id = [S.box, S.q, S.acct, S.gpt.length, S.page].join('|');
		if (id !== selBox) { sel = {}; anchor = null; cur = null; selBox = id; }
		var have = {}; gkeys().forEach(function (k) { have[k] = 1; }); keys().forEach(function (k) { if (!have[k]) delete sel[k]; });
		paint();
		if (X.hasG() && canSel()) needLabels();
	});
	X.on('gread', function (key) { rows().forEach(function (r) { if (rk(r) === key) r.classList.remove('unread'); }); });
	X.on('thread', paint); X.on('message', paint);

	/* ---------- doing something with one or many conversations ---------- */
	function copies(k) {
		var t = item(k), p = k.split('/'); if (!t) return [{ acct: p[0], id: p[1], ms: {} }];
		return [t].concat((t.dups || []).map(function (d) { return { acct: d.acct, id: d.id, ms: d.ms, subject: t.subject, from: t.from, snippet: t.snippet }; }));
	}
	/** What the server gets. f = only messages that had (or, with !, did not have) this mark: i inbox, u unread, s starred. */
	function pack(ks, f) {
		var out = [];
		ks.forEach(function (k) { copies(k).forEach(function (c) {
			var ms = Object.keys(c.ms || {}), all = ms.length;
			if (f && all) ms = ms.filter(function (m) { var has = c.ms[m].indexOf(f.slice(-1)) > -1; return f.charAt(0) === '!' ? !has : has; });
			if (all && !ms.length) return;
			out.push({ acct: c.acct, id: c.id, mids: ms, subject: c.subject || '', from: c.from || '', snippet: c.snippet || '' });
		}); });
		return out;
	}
	var SAY = { archive: 'archived.', inbox: 'moved to Inbox.', read: 'marked as read.', unread: 'marked as unread.', star: 'starred.', unstar: 'no longer starred.', trash: 'moved to Trash.', untrash: 'moved out of Trash.' };
	function act(a, ks, more) {
		if (!ks.length) return;
		more = more || {};
		if (a === 'snooze' && !more.until) { X.snoozeMenu('', '', {}, null, function (d) { act('snooze', ks, { until: d.toISOString(), when: d }); }); return; }
		var items = pack(ks), undo = [], add = function (x, its, m) { if (its.length) undo.push(Object.assign({ action: x, items: its, undo: 1 }, m || {})); };
		if (a === 'archive') add('inbox', pack(ks, 'i'));
		if (a === 'trash') { add('untrash', items); add('inbox', pack(ks, 'i')); }
		if (a === 'snooze') add('unsnooze', pack(ks, 'i'));
		if (a === 'read') add('unread', pack(ks, 'u'));
		if (a === 'unread') add('read', pack(ks, '!u'));
		if (a === 'star') add('unstar', pack(ks, '!s'));
		if (a === 'unstar') add('star', pack(ks, 's'));
		if (a === 'label') {
			(more.add || []).forEach(function (n) { add('label', pack(ks.filter(function (k) { return kNames(k).indexOf(n) < 0; })), { remove: [n] }); });
			(more.remove || []).forEach(function (n) { add('label', pack(ks.filter(function (k) { return kNames(k).indexOf(n) > -1; })), { add: [n] }); });
		}
		// show it right away, from the kept list
		var d = S.gcache[X.gKey()], gone = a === 'trash' || ((a === 'archive' || a === 'snooze') && S.box === 'inbox' && !S.q);
		ks.forEach(function (k) {
			var t = item(k); delete S.tcache[k]; if (!t) return;
			if (d && d.unread && t.unread && (gone || a === 'read')) d.unread[t.acct] = Math.max(0, (d.unread[t.acct] || 0) - 1);
			if (d && d.unread && !t.unread && a === 'unread') d.unread[t.acct] = (+d.unread[t.acct] || 0) + 1;
			var mark = function (c, on) { copies(k).forEach(function (x) { Object.keys(x.ms || {}).forEach(function (m) { x.ms[m] = x.ms[m].replace(c, '') + (on ? c : ''); }); }); };
			if (a === 'read' || a === 'unread') { t.unread = a === 'unread'; mark('u', t.unread); }
			if (a === 'star' || a === 'unstar') { t.starred = a === 'star'; mark('s', t.starred); }
			if (gone) { X.gDrop(k, a === 'trash'); delete sel[k]; }
		});
		var openKey = S.view === 't' && S.thread ? keyOf(S.thread) : '', moved = null;
		if (gone && openKey && ks.indexOf(openKey) > -1) { var i = S.nav.indexOf('t/' + openKey); moved = S.nav.filter(function (h, j) { return j >= i && ks.indexOf(h.slice(2)) < 0; })[0] || ''; S.view = null; }
		if (canSel() && d) X.gRender(d);
		if (moved !== null) location.hash = moved;
		return post('g/bulk', { action: a, items: items, until: more.until, add: more.add, remove: more.remove }).then(function (r) {
			S.gunread = +r.unread || 0; S.snoozeCount = r.count; if (r.labels) setLabels(r.labels); X.renderBoxes();
			var gk = X.gKey(), kd = S.gcache[gk]; S.gcache = {}; if (kd) S.gcache[gk] = kd; // the other kept lists are out of date now
			if (r.failed && r.failed.length) toast(r.failed.length + ' of ' + (r.done + r.failed.length) + ' could not be changed. ' + (r.error || ''));
			else toast(a === 'snooze' ? n1(ks.length) + ' snoozed until ' + more.when.toLocaleString([], { weekday: 'short', hour: 'numeric', minute: '2-digit' }) + '.' : a === 'label' ? 'Labels updated.' : n1(ks.length) + ' ' + SAY[a], undo.length ? 'Undo' : '', function () {
				undo.reduce(function (p, u) { return p.then(function () { return post('g/bulk', u); }); }, Promise.resolve()).then(function (r2) { if (r2 && r2.labels) setLabels(r2.labels); S.gcache = {}; again(ks); toast('Undone.'); }).catch(function (e) { S.gcache = {}; again(ks); toast(e.message); });
			});
			again(a === 'label' ? ks : []);
		}).catch(function (e) { S.gcache = {}; toast(e.message); again(ks); });
	}
	function again(ks) {
		ks.forEach(function (k) { delete S.tcache[k]; });
		if (S.view === 't' && S.thread && ks.indexOf(keyOf(S.thread)) > -1) X.openThread(S.thread.acct, S.thread.id, true);
		if (canSel()) X.loadList(true);
	}
	X.on('gact', act);
	/** What a shortcut works on: the ticked rows, else the row under the cursor. */
	function target() { var k = keys(); return k.length ? k : cur && canSel() && item(cur) ? [cur] : []; }

	app.addEventListener('click', function (e) {
		var t;
		if ((t = e.target.closest('.cbm-ck'))) { e.stopPropagation(); e.preventDefault(); toggle(rk(t.closest('.cbm-row')), e.shiftKey); return; }
		if ((t = e.target.closest('[data-bk]'))) {
			e.stopPropagation(); var a = t.dataset.bk;
			if (a === 'all') { var all = gkeys(); if (keys().length === all.length) sel = {}; else all.forEach(function (k) { sel[k] = 1; }); paint(); }
			else if (a === 'none') clearSel(); else if (a === 'label') labelDlg(keys()); else act(a, keys());
			return;
		}
		if (Date.now() - lpAt < 700 && e.target.closest('.cbm-row')) { e.stopPropagation(); e.preventDefault(); return; } // the tap that ends a long press
		if (phone() && keys().length && canSel() && (t = e.target.closest('.cbm-row.g'))) { e.stopPropagation(); e.preventDefault(); toggle(rk(t)); return; }
		if ((t = e.target.closest('[data-lb]'))) { e.stopPropagation(); lbClick(t); }
	}, true);
	app.addEventListener('mousedown', function (e) { if (e.shiftKey && e.target.closest('.cbm-ck')) e.preventDefault(); });
	// phones: hold a row to select it, then tap others
	var lpT = 0, lpAt = 0, lpXY = [0, 0];
	app.addEventListener('touchstart', function (e) {
		var r = e.target.closest && e.target.closest('.cbm-row.g'); clearTimeout(lpT); lpT = 0;
		if (!r || !canSel() || e.touches.length !== 1 || e.target.closest('button')) return;
		lpXY = [e.touches[0].clientX, e.touches[0].clientY];
		lpT = setTimeout(function () { lpT = 0; if (r.classList.contains('sw')) return; lpAt = Date.now(); toggle(rk(r)); try { navigator.vibrate(15); } catch (x) {} }, 480);
	}, { passive: true });
	app.addEventListener('touchmove', function (e) { if (lpT && Math.abs(e.touches[0].clientX - lpXY[0]) + Math.abs(e.touches[0].clientY - lpXY[1]) > 10) { clearTimeout(lpT); lpT = 0; } }, { passive: true });
	['touchend', 'touchcancel'].forEach(function (n) { app.addEventListener(n, function () { clearTimeout(lpT); lpT = 0; if (lpAt && Date.now() - lpAt < 5000) { lpAt = Date.now(); setTimeout(function () { lpAt = 0; }, 400); } }, { passive: true }); });
	app.addEventListener('contextmenu', function (e) { if ((lpT || lpAt) && e.target.closest('.cbm-row')) e.preventDefault(); });

	/* ---------- labels ---------- */
	var LB = store('cbm-labels') || [], lbAt = 0, lbP = null, COLORS = ['', '#4a86e8', '#16a766', '#fb4c2f', '#ffad47', '#a479e2', '#f691b3', '#666666'];
	function setLabels(l) { LB = l || []; lbAt = Date.now(); store('cbm-labels', LB); X.renderBoxes(); }
	function getLabels(fresh) {
		if (lbP) return lbP;
		lbP = api('g/labels' + (fresh ? '?fresh=1' : '')).then(function (r) { lbP = null; var was = JSON.stringify(LB); setLabels(r.labels); if (was !== JSON.stringify(LB)) rechip(); return LB; }, function (e) { lbP = null; throw e; });
		return lbP;
	}
	function known(id, acct) { return LB.some(function (l) { return l.id === id && l.acct === acct; }); }
	/** Never at start-up: only when a row has a label we don't know, or the Labels list is open and old. */
	function needLabels() {
		var unknown = (S.gitems || []).some(function (t) { return (t.labels || []).some(function (id) { return !known(id, t.acct); }); });
		if ((unknown && Date.now() - lbAt > 60000) || (store('cbm-lbopen') && Date.now() - lbAt > 600000)) { lbAt = Date.now(); setTimeout(function () { getLabels(unknown).catch(function () {}); }, 600); }
	}
	function names() {
		var o = {};
		LB.forEach(function (l) { var k = l.name.toLowerCase(), x = o[k] = o[k] || { name: l.name, bg: '', fg: '', unread: 0 }; if (!x.bg && l.bg) { x.bg = l.bg; x.fg = l.fg; } x.unread += +l.unread || 0; });
		return Object.keys(o).sort().map(function (k) { return o[k]; });
	}
	function labelsOf(t) { return ((t && t.labels) || []).map(function (id) { return LB.filter(function (l) { return l.id === id && l.acct === t.acct; })[0]; }).filter(Boolean); }
	function kNames(k) { return labelsOf(item(k) || (S.thread && keyOf(S.thread) === k ? S.thread : null)).map(function (l) { return l.name; }); }
	function chip(l) { return '<span class="cbm-chip cbm-lb"' + (l.bg ? ' style="background:' + esc(l.bg) + ';color:' + esc(l.fg || '#fff') + '"' : '') + ' title="' + esc(l.name) + '">' + esc(l.name.split('/').pop()) + '</span>'; }
	X.on('gchips', function (t) {
		var l = labelsOf(t).filter(function (x) { return S.box !== 'l:' + x.name; }); if (!l.length) return '';
		return '<span class="cbm-lbs">' + l.slice(0, 2).map(chip).join('') + (l.length > 2 ? '<span class="cbm-chip" title="' + esc(l.slice(2).map(function (x) { return x.name; }).join(', ')) + '">+' + (l.length - 2) + '</span>' : '') + '</span>';
	});
	function rechip() { var d = S.gcache[X.gKey()]; if (canSel() && d && S.gbox === S.box) X.gRender(d); if (S.view === 't' && S.thread) headChips(S.thread); }
	X.on('gboxes', function () {
		var open = !!store('cbm-lbopen'), on = /^l:/.test(S.box), h = '<button type="button" class="cbm-nav cbm-lbhead' + (on && !open ? ' on' : '') + '" data-lb="open" aria-expanded="' + open + '" title="Your Gmail labels">' + ic('tag') + '<span>Labels</span><i class="tw' + (open ? ' o' : '') + '">' + ic('right') + '</i></button>';
		if (open) h += '<div class="cbm-lblist">' + names().map(function (l) { return '<button type="button" class="cbm-nav cbm-lbn' + (S.box === 'l:' + l.name ? ' on' : '') + '" data-box="l:' + esc(l.name) + '" title="' + esc(l.name) + '"><i class="dot"' + (l.bg ? ' style="background:' + esc(l.bg) + '"' : '') + '></i><span>' + esc(l.name) + '</span><b>' + (l.unread || '') + '</b></button>'; }).join('') +
			'<button type="button" class="cbm-nav cbm-lbn new" data-lb="new">' + ic('plus') + '<span>New label</span></button></div>';
		return h;
	});
	function lbClick(t) {
		if (t.dataset.lb === 'open') { var o = !store('cbm-lbopen'); store('cbm-lbopen', o ? 1 : null); X.renderBoxes(); if (o && Date.now() - lbAt > 60000) getLabels(true).catch(function (e) { toast(e.message); }); }
		if (t.dataset.lb === 'new') { X.drawer(false); newLabel(); }
		if (t.dataset.lb === 'thread' && S.thread) labelDlg([keyOf(S.thread)]);
	}
	function newLabel() {
		var g = S.boot.gmail, d = X.dialog('New label', '<h2>' + ic('tag') + 'New label</h2><form class="cbm-gxform"><label>Name<input type="text" name="n" maxlength="200" autocomplete="off"></label>' +
			(g.length > 1 ? '<label>Account<select name="a"><option value="">All accounts</option>' + g.map(function (e) { return '<option>' + esc(e) + '</option>'; }).join('') + '</select></label>' : '') +
			'<div class="f">Color<div class="cbm-lbcol" role="radiogroup" aria-label="Color">' + COLORS.map(function (c, i) { var n = c ? 'Color ' + i : 'No color'; return '<label title="' + n + '"><input type="radio" name="col" value="' + c + '"' + (i ? '' : ' checked') + ' aria-label="' + n + '"><i' + (c ? ' style="background:' + c + '"' : ' class="no"') + '></i></label>'; }).join('') + '</div></div>' +
			'<div class="row"><button type="button" class="cbm-btn2" data-x>Cancel</button><button type="submit" class="cbm-send">Create</button></div></form>');
		var f = $('form', d), E = f.elements; E.n.focus();
		f.addEventListener('submit', function (e) {
			e.preventDefault(); var n = E.n.value.trim(), b = $('.cbm-send', f); if (!n) { E.n.focus(); return; }
			b.disabled = true;
			post('g/labels', { name: n, acct: E.a ? E.a.value : '', color: E.col.value }).then(function (r) { d.close(); store('cbm-lbopen', 1); setLabels(r.labels); toast('Label “' + n + '” is ready.'); }).catch(function (x) { b.disabled = false; toast(x.message); });
		});
	}
	/** Tick labels for these conversations. A dash = some of them have it. */
	function labelDlg(ks) {
		if (!ks.length) return;
		var st = {}, extra = [];
		var d = X.dialog('Labels', '<h2>' + ic('tag') + (ks.length > 1 ? 'Labels for ' + ks.length + ' conversations' : 'Labels') + '</h2><div class="cbm-gxform"><input type="text" class="q" placeholder="Find a label, or type a new one" aria-label="Find a label, or type a new one" maxlength="200" autocomplete="off"></div><div class="cbm-lbpick"></div><div class="row"><button type="button" class="cbm-btn2" data-x>Cancel</button><button type="button" class="cbm-send" data-ok>Apply</button></div>', 'cbm-lbdlg');
		var q = $('.q', d), box = $('.cbm-lbpick', d);
		var had = function (n) { var c = ks.filter(function (k) { return kNames(k).indexOf(n) > -1; }).length; return c === 0 ? 0 : c === ks.length ? 1 : 2; };
		var val = function (n) { return n in st ? st[n] : had(n); };
		var draw = function () {
			var f = q.value.trim().toLowerCase(), all = names().concat(extra.map(function (n) { return { name: n, bg: '' }; })), l = all.filter(function (x) { return x.name.toLowerCase().indexOf(f) > -1; });
			box.innerHTML = l.map(function (x) { var v = val(x.name); return '<button type="button" role="checkbox" aria-checked="' + (v === 2 ? 'mixed' : v ? 'true' : 'false') + '" data-n="' + esc(x.name) + '"><i class="cbm-box ' + (v === 2 ? 'some' : v ? 'on' : '') + '">' + ic('check') + '</i><i class="dot"' + (x.bg ? ' style="background:' + esc(x.bg) + '"' : '') + '></i>' + esc(x.name) + '</button>'; }).join('') +
				(f && !all.some(function (x) { return x.name.toLowerCase() === f; }) ? '<button type="button" data-new>' + ic('plus') + 'Create “' + esc(q.value.trim()) + '”</button>' : '') || '<p>' + (lbP ? 'Loading…' : 'No labels yet. Type a name to make one.') + '</p>';
		};
		q.focus(); q.addEventListener('input', draw);
		if (!LB.length || Date.now() - lbAt > 600000) getLabels(!LB.length).then(draw, draw);
		draw();
		var make = function () { var n = q.value.trim(); if (!n) return; extra.push(n); st[n] = 1; q.value = ''; draw(); q.focus(); };
		var ok = function () {
			var add = [], rm = []; Object.keys(st).forEach(function (n) { var h = had(n); if (st[n] === 1 && h !== 1) add.push(n); if (st[n] === 0 && h !== 0) rm.push(n); });
			d.close(); if (add.length || rm.length) act('label', ks, { add: add, remove: rm });
		};
		d.addEventListener('click', function (e) {
			var b = e.target.closest('[data-n]');
			if (b) { var n = b.dataset.n; st[n] = val(n) === 1 ? 0 : 1; draw(); box.querySelectorAll('[data-n]').forEach(function (x) { if (x.dataset.n === n) x.focus(); }); return; }
			if (e.target.closest('[data-new]')) make(); if (e.target.closest('[data-ok]')) ok();
		});
		q.addEventListener('keydown', function (e) { if (e.key !== 'Enter') return; e.preventDefault(); if ($('[data-new]', box)) make(); else if (q.value.trim() && $('[data-n]', box)) { $('[data-n]', box).click(); q.value = ''; draw(); q.focus(); } else ok(); });
	}
	X.on('threadTools', function () { return '<button type="button" class="cbm-icon" data-lb="thread" title="Labels (l)" aria-label="Labels">' + ic('tag') + '</button>'; });
	function headChips(th) { var h1 = $('.cbm-view h1'); if (!h1) return; var o = $('.cbm-lbs', h1); if (o) o.remove(); var l = labelsOf(th); if (l.length) h1.insertAdjacentHTML('beforeend', '<span class="cbm-lbs">' + l.map(chip).join('') + '</span>'); }
	X.on('thread', function (th) { headChips(th); if ((th.labels || []).some(function (id) { return !known(id, th.acct); }) && Date.now() - lbAt > 60000) getLabels(true).catch(function () {}); });

	/* ---------- search: recent people under the empty box, and a panel with all the choices ---------- */
	var RP = store('cbm-recent') || [], rpAt = 0;
	function recent() { if (Date.now() - rpAt < 120000) return Promise.resolve(RP); rpAt = Date.now(); return api('recent-people').then(function (r) { RP = r.people || []; store('cbm-recent', RP); return RP; }, function () { rpAt = 0; return RP; }); }
	var pop = null, popKind = '';
	function popClose() { if (pop) pop.remove(); pop = null; popKind = ''; }
	function popOpen(kind, html) {
		popClose(); popKind = kind;
		var r = $('.cbm-search').getBoundingClientRect(), a = app.getBoundingClientRect();
		pop = document.createElement('div'); pop.className = 'cbm-qpop ' + kind; pop.innerHTML = html;
		pop.style.left = (phone() ? 8 : r.left - a.left) + 'px'; pop.style.top = (r.bottom - a.top + 6) + 'px'; pop.style.width = (phone() ? a.width - 16 : Math.max(r.width, 520)) + 'px';
		app.appendChild(pop); return pop;
	}
	function quick() {
		var inp = $('#cbm-q'); if (inp.value.trim() || popKind === 'adv') return;
		var draw = function () {
			popOpen('quick', (RP.length ? '<h3>Recently contacted</h3>' + RP.slice(0, 6).map(function (p) { return '<button type="button" data-rp="' + esc(p.email) + '"><span class="cbm-av">' + esc((p.name || p.email).charAt(0).toUpperCase()) + '</span><span class="w">' + esc(p.name || p.email) + (p.name ? '<small>' + esc(p.email) + '</small>' : '') + '</span></button>'; }).join('') : '') +
				'<div class="acts"><button type="button" class="cbm-btn2 sm" data-qa="adv">' + ic('tune') + 'More search choices</button>' + (X.hasG() ? '<button type="button" class="cbm-btn2 sm" data-qa="files">' + ic('attach') + 'Attachments</button>' : '') + '</div>');
			pop.addEventListener('mousedown', function (e) { e.preventDefault(); });
			pop.addEventListener('click', function (e) {
				var b = e.target.closest('[data-rp]'); if (b) { popClose(); run(b.dataset.rp); return; }
				b = e.target.closest('[data-qa]'); if (!b) return;
				if (b.dataset.qa === 'adv') adv(); else { popClose(); inp.blur(); files(); }
			});
		};
		draw(); var was = JSON.stringify(RP);
		recent().then(function () { if (popKind === 'quick' && document.activeElement === inp && !inp.value && was !== JSON.stringify(RP)) draw(); });
	}
	function goBox() { S.page = 1; S.gpt = []; if (location.hash) location.hash = ''; else X.loadList(); }
	function run(q, box, acct) {
		var inp = $('#cbm-q'); inp.value = q; S.q = q; if (acct !== undefined) S.acct = acct;
		if (box) S.box = box; else if (!X.isG(S.box) && !TRK.test(S.box)) S.box = X.hasG() ? 'inbox' : 'sent';
		inp.blur(); goBox();
	}
	/** The words already in the search box, back into the panel's fields. */
	function parse(q) {
		var o = {}; o.w = String(q || '').replace(/(^|\s)(from|to|subject|has|after|before|label|in|is):("[^"]*"|\([^)]*\)|\S+)/gi, function (m, s, k, v) { k = k.toLowerCase(); if (o[k]) return m; o[k] = v.replace(/^["(]|[")]$/g, ''); return ''; }).trim();
		return o;
	}
	function iso(v, add) { var m = String(v || '').match(/^(\d{4})[\/-](\d{1,2})[\/-](\d{1,2})$/); if (!m) return ''; var d = new Date(+m[1], +m[2] - 1, +m[3] + (add || 0)); return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0'); }
	function slug(s) { return s.replace(/[\s\/]+/g, '-').toLowerCase(); }
	function adv() {
		var o = parse($('#cbm-q').value), G = X.hasG(), trk = !G || TRK.test(S.box);
		var acc = (G ? S.boot.gmail : []).concat(S.boot.from.map(X.emailOf)).filter(function (e, i, a) { return a.indexOf(e) === i; });
		var op = function (v, l, c) { return '<option value="' + esc(v) + '"' + (v === c ? ' selected' : '') + '>' + esc(l) + '</option>'; };
		var where = trk ? 'trk' : { inbox: 'inbox', sent: 'sent', trash: 'trash' }[o.in] || (o.is === 'starred' ? 'star' : 'all'), aNow = trk && acc.indexOf(o.from) > -1 ? o.from : S.acct;
		var lopts = function () { return names().map(function (l) { return op(slug(l.name), l.name, o.label); }).join(''); };
		var inp = function (l, n, v, t) { return '<label>' + l + '<input type="' + (t || 'text') + '" name="' + n + '" value="' + esc(v || '') + '" autocomplete="off"></label>'; };
		var p = popOpen('adv', '<form class="cbm-gxform"><div class="g2">' + inp('From', 'from', trk && aNow === o.from ? '' : o.from) + inp('To', 'to', o.to) + '</div>' + inp('Subject', 'subject', o.subject) + inp('Has the words', 'w', o.w) +
			'<div class="g2">' + inp('Sent on or after', 'd1', iso(o.after), 'date') + inp('Sent on or before', 'd2', iso(o.before, -1), 'date') + '</div>' +
			'<div class="g2"><label>Look in<select name="where">' + (G ? op('all', 'All mail', where) + op('inbox', 'Inbox', where) + op('sent', 'Sent', where) + op('star', 'Starred', where) + op('trash', 'Trash', where) : '') + op('trk', 'Tracked emails', where) + '</select></label>' +
			'<label>Account<select name="acct">' + op('', 'All accounts', aNow) + acc.map(function (e) { return op(e, e, aNow); }).join('') + '</select></label></div>' +
			(G ? '<label class="lb">Label<select name="label"><option value="">Any</option>' + lopts() + '</select></label>' : '') +
			'<label class="ck"><input type="checkbox" name="att"' + (o.has === 'attachment' ? ' checked' : '') + '>Has an attachment</label>' +
			'<div class="row"><button type="button" class="cbm-btn2" data-clear>Clear</button><button type="submit" class="cbm-send">Search</button></div></form>');
		var f = $('form', p), E = f.elements;
		if (G && !LB.length) getLabels().then(function () { if (E.label.options.length < 2) E.label.insertAdjacentHTML('beforeend', lopts()); }).catch(function () {});
		var sync = function () { // an address that is not a connected Gmail account can only be searched in the tracked emails
			if (!G) return; if (E.acct.value && S.boot.gmail.indexOf(E.acct.value) < 0) E.where.value = 'trk';
			$('.lb', f).hidden = E.where.value === 'trk';
		};
		sync(); f.addEventListener('change', sync); if (!phone()) E.from.focus();
		$('[data-clear]', f).addEventListener('click', function () { popClose(); run('', '', ''); });
		f.addEventListener('submit', function (e) {
			e.preventDefault();
			var q = [], v = function (n) { return E[n].value.trim().replace(/["()]/g, ''); }, w = function (k, x) { if (x) q.push(k + ':' + (/\s/.test(x) ? '(' + x + ')' : x)); }, tr = E.where.value === 'trk', a = E.acct.value;
			w('from', tr && a ? a : v('from')); w('to', v('to')); w('subject', v('subject'));
			if (E.att.checked) q.push('has:attachment');
			if (E.d1.value) q.push('after:' + E.d1.value.replace(/-/g, '/')); if (E.d2.value) q.push('before:' + iso(E.d2.value, 1).replace(/-/g, '/'));
			if (!tr && E.label.value) q.push('label:' + E.label.value);
			var x = { inbox: 'in:inbox', sent: 'in:sent', star: 'is:starred', trash: 'in:trash' }[E.where.value]; if (x) q.push(x);
			if (E.w.value.trim()) q.push(E.w.value.trim());
			popClose(); run(q.join(' '), tr ? 'sent' : 'inbox', tr ? undefined : a);
		});
	}
	X.on('ready', function () {
		var s = $('.cbm-search'), inp = $('#cbm-q'); if (!s) return;
		s.insertAdjacentHTML('beforeend', '<button type="button" class="cbm-icon cbm-tune" title="More search choices" aria-label="More search choices">' + ic('tune') + '</button>');
		$('.cbm-tune', s).addEventListener('click', function (e) { e.preventDefault(); e.stopPropagation(); if (popKind === 'adv') popClose(); else adv(); });
		inp.addEventListener('focus', quick); inp.addEventListener('click', function () { if (!pop) quick(); });
		inp.addEventListener('input', function () { if (inp.value.trim()) { if (popKind === 'quick') popClose(); } else quick(); });
		inp.addEventListener('blur', function () { setTimeout(function () { if (popKind === 'quick' && document.activeElement !== inp) popClose(); }, 150); });
		inp.addEventListener('keydown', function (e) { if (e.key === 'Enter') { popClose(); inp.blur(); } if (e.key === 'Escape') { popClose(); inp.blur(); } });
		document.addEventListener('mousedown', function (e) { if (pop && !pop.contains(e.target) && !e.target.closest('.cbm-search')) popClose(); });
		document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && pop) popClose(); });
		var rt, rw = window.innerWidth; window.addEventListener('resize', function () { clearTimeout(rt); rt = setTimeout(function () { if (pop && window.innerWidth !== rw) popClose(); rw = window.innerWidth; if (X.split() !== !!$('#cbm-read')) X.route(); }, 200); });
	});

	/* ---------- To field: recent people while it is empty ---------- */
	X.on('addrFocus', function (k, f, show) {
		var ok = function () { return X.CW && X.CW.f[k] === f && document.activeElement === f.input && !f.input.value && !X.allAddr().length; };
		var hide = function () { var c = X.CW; if (c && c.ac && c.ac.recent) { c.ac.el.remove(); c.ac = null; } };
		if (!f.gxr) {
			f.gxr = 1; f.input.addEventListener('input', hide);
			f.input.parentNode.addEventListener('keydown', function (e) { var c = X.CW; if (c && c.ac && c.ac.recent && c.ac.i < 0 && (e.key === 'Enter' || e.key === 'Tab')) { hide(); if (e.key === 'Enter') { e.preventDefault(); e.stopPropagation(); } } }, true);
		}
		var draw = function () {
			if (!ok() || !RP.length || (X.CW.ac && !X.CW.ac.recent)) return;
			show(k, RP.map(function (p) { return { email: p.email, name: p.name }; }));
			var c = X.CW.ac; if (!c) return; c.recent = 1; c.i = -1; // nothing is chosen until you move to it
			var o = c.el.querySelector('.on'); if (o) o.classList.remove('on'); c.el.insertAdjacentHTML('afterbegin', '<h3>Recently contacted</h3>');
		};
		draw(); var was = JSON.stringify(RP); recent().then(function () { if (was !== JSON.stringify(RP)) draw(); });
	});

	/* ---------- attachments page (not a folder in the menu: opened from the search box) ---------- */
	var FT = [['', 'All'], ['image', 'Pictures'], ['pdf', 'PDF'], ['doc', 'Documents'], ['sheet', 'Spreadsheets'], ['other', 'Other']], F = { type: '', items: [], next: null, key: '', err: '' }, fSeq = 0, TH = {}, thQ = [], thN = 0, io = null;
	function files() { S.box = 'gfiles'; S.q = ''; $('#cbm-q').value = ''; goBox(); }
	function fid(x) { return x.msg + '|' + x.name + '|' + x.size; }
	function furl(x, p) { return 'g/' + p + '?acct=' + encodeURIComponent(x.acct) + '&msg=' + encodeURIComponent(x.msg) + '&id=' + encodeURIComponent(x.id); }
	function fload(more) {
		var key = F.type + '|' + S.acct + '|' + S.q, seq = ++fSeq;
		if (key !== F.key) F = { type: F.type, items: [], next: null, key: key, err: '' };
		fdraw(!F.items.length, more);
		return api('g/files?type=' + F.type + '&acct=' + encodeURIComponent(S.acct) + '&q=' + encodeURIComponent(S.q) + (more && F.next ? '&pt=' + encodeURIComponent(JSON.stringify(F.next)) : '')).then(function (d) {
			if (seq !== fSeq) return;
			var have = {}, last = d.items[d.items.length - 1];
			if (more) { F.items.forEach(function (x) { have[fid(x)] = 1; }); F.items = F.items.concat(d.items.filter(function (x) { return !have[fid(x)]; })); F.next = d.next; }
			else if (last && F.items.length > d.items.length && F.items.some(function (x) { return fid(x) === fid(last); })) { d.items.forEach(function (x) { have[fid(x)] = 1; }); F.items = d.items.concat(F.items.filter(function (x) { return !have[fid(x)] && x.date <= last.date; })); } // back from a conversation: keep the older pages
			else { F.items = d.items; F.next = d.next; }
			F.err = (d.errors || []).join(' ');
			if (S.box === 'gfiles' && !S.view) fdraw();
		}).catch(function (e) { if (seq !== fSeq || S.box !== 'gfiles' || S.view) return; if (F.items.length) { fdraw(); toast(e.message); } else $('.cbm-scroll', MAIN()).innerHTML = '<div class="cbm-empty">' + esc(e.message) + '</div>'; });
	}
	function fdraw(loading, busy) {
		var main = MAIN(), sc = $('.cbm-files', main) && $('.cbm-scroll', main), top = sc ? sc.scrollTop : S.listTop || 0; S.listTop = 0;
		S.nav = F.items.map(function (x) { return 't/' + x.acct + '/' + x.thread; }).filter(function (h, i, a) { return a.indexOf(h) === i; });
		main.innerHTML = '<div class="cbm-bar"><button type="button" class="cbm-icon" data-act="refresh" title="Refresh">' + ic('refresh') + '</button><b class="cbm-qres">Attachments</b>' +
			(S.boot.gmail.length > 1 ? '<select class="cbm-fsel" aria-label="Account"><option value="">All accounts</option>' + S.boot.gmail.map(function (e) { return '<option' + (e === S.acct ? ' selected' : '') + '>' + esc(e) + '</option>'; }).join('') + '</select>' : '') + (S.q ? '<span class="cbm-qres">Results for “' + esc(S.q) + '”</span>' : '') + '</div>' +
			'<div class="cbm-tfilter" role="group" aria-label="Kind of file">' + FT.map(function (t) { return '<button type="button" data-ft="' + t[0] + '"' + (F.type === t[0] ? ' class="on" aria-pressed="true"' : '') + '><span>' + t[1] + '</span></button>'; }).join('') + '</div>' +
			'<div class="cbm-scroll">' + (F.err ? '<div class="cbm-warn">' + esc(F.err) + '</div>' : '') + '<div class="cbm-files">' + F.items.map(function (x, i) {
				return '<div class="cbm-fc" data-fi="' + i + '"><button type="button" class="pic ' + x.type + '" title="Open the conversation: ' + esc(x.subject || '(no subject)') + '"' + (x.type === 'image' ? ' data-pic' : '') + '><em>' + esc((x.name.split('.').pop() || '').slice(0, 5).toUpperCase()) + '</em></button><div class="i"><b title="' + esc(x.name) + '">' + esc(x.name) + '</b><small>' + esc((x.sent ? 'You' : X.nameOf(x.from)) + ' · ' + X.fmt(x.date)) + '</small><small>' + X.size(x.size) + '</small></div><button type="button" class="cbm-icon" data-fd title="Download" aria-label="Download ' + esc(x.name) + '">' + ic('dl') + '</button></div>';
			}).join('') + '</div>' + (loading ? '<div class="cbm-empty">Loading…</div>' : !F.items.length ? '<div class="cbm-empty">' + ic('attach') + 'No files here.</div>' : '') +
			(F.next && !loading ? '<div class="cbm-older"><button type="button" class="cbm-btn2 sm" data-fm' + (busy ? ' disabled' : '') + '>' + (busy ? 'Loading…' : 'Show more') + '</button></div>' : '') + '</div>';
		if (top) $('.cbm-scroll', main).scrollTop = top;
		if (io) io.disconnect(); thQ = [];
		var go = function (el) { var x = F.items[+el.closest('.cbm-fc').dataset.fi]; if (x) thumb(x, el); }, els = main.querySelectorAll('[data-pic]');
		if (!window.IntersectionObserver) { els.forEach(go); return; }
		io = new IntersectionObserver(function (l) { l.forEach(function (o) { if (o.isIntersecting) { io.unobserve(o.target); go(o.target); } }); }, { root: $('.cbm-scroll', main), rootMargin: '200px' });
		els.forEach(function (el) { io.observe(el); });
	}
	function thumb(x, el) { // three at a time, only what is on the screen, kept while the app is open
		var k = fid(x), put = function (u) { if (u && el.isConnected) { el.style.backgroundImage = 'url(' + u + ')'; el.classList.add('has'); } };
		if (k in TH) { put(TH[k]); return; }
		if (x.size > 12e6) return;
		thQ.push(function () { return el.isConnected ? api(furl(x, 'thumb')).then(function (d) { TH[k] = d.data ? 'data:' + d.mime + ';base64,' + d.data : ''; put(TH[k]); }).catch(function () {}) : Promise.resolve(); });
		pump();
	}
	function pump() { while (thN < 3 && thQ.length) { thN++; thQ.shift()().then(function () { thN--; pump(); }); } }
	function getFile(x) {
		toast('Downloading ' + x.name + '…');
		api(furl(x, 'attachment')).then(function (d) {
			var b = atob(d.data), u = new Uint8Array(b.length); for (var i = 0; i < b.length; i++) u[i] = b.charCodeAt(i);
			var url = URL.createObjectURL(new Blob([u], { type: x.mime || 'application/octet-stream' })), l = document.createElement('a'); l.href = url; l.download = x.name; document.body.appendChild(l); l.click(); l.remove(); setTimeout(function () { URL.revokeObjectURL(url); }, 4000);
			var t = $('.cbm-toast'); if (t) t.remove();
		}).catch(function (e) { toast(e.message); });
	}
	X.box({ id: 'gfiles', label: 'Attachments', icon: 'attach', show: function () { return false; }, load: function (quiet) { if (!X.hasG()) { S.box = 'sent'; return X.loadList(); } return quiet && F.items.length ? Promise.resolve() : fload(); } });
	app.addEventListener('click', function (e) {
		if (S.box !== 'gfiles' || S.view) return;
		var t = e.target.closest('[data-ft]'), c = e.target.closest('.cbm-fc'), x = c && F.items[+c.dataset.fi];
		if (t) { F.type = t.dataset.ft; fload(); return; }
		if (e.target.closest('[data-fm]')) { fload(true); return; }
		if (x && e.target.closest('[data-fd]')) { getFile(x); return; }
		if (x) open(x.acct + '/' + x.thread);
	});
	app.addEventListener('change', function (e) { if (e.target.classList.contains('cbm-fsel')) { S.acct = e.target.value; fload(); } });

	/* ---------- keyboard ---------- */
	var KEYS = [
		['Anywhere', [['c', 'New message'], ['/', 'Search'], ['g then i', 'Inbox'], ['g then s', 'Starred'], ['g then b', 'Snoozed'], ['g then t', 'Sent'], ['g then d', 'Drafts'], ['g then k', 'Tracked'], ['g then a', 'Activity'], ['g then f', 'Attachments'], ['?', 'This list']]],
		['In a list', [['j / k', 'Next / previous'], ['Enter or o', 'Open'], ['x', 'Select'], ['Shift + click', 'Select everything in between'], ['* then a', 'Select all on this page'], ['* then n', 'Select none'], ['Esc', 'Clear selection']]],
		['Selected or open conversation', [['e', 'Archive'], ['#', 'Delete'], ['s', 'Star, or remove the star'], ['Shift + I', 'Mark as read'], ['Shift + U', 'Mark as unread'], ['b', 'Snooze'], ['l', 'Labels']]],
		['In a conversation', [['r', 'Reply'], ['a', 'Reply all'], ['f', 'Forward'], ['j / k', 'Older / newer'], ['u', 'Back to the list']]]
	];
	function help() {
		if ($('.cbm-keys')) return;
		X.dialog('Keyboard shortcuts', '<h2>Keyboard shortcuts</h2><div class="cols">' + KEYS.map(function (s) { return '<section><h3>' + s[0] + '</h3><dl>' + s[1].map(function (k) { return '<dt>' + k[0].split(/( then | \/ | or | \+ )/).map(function (p, i) { return i % 2 ? '<i>' + p.trim() + '</i>' : '<kbd>' + esc(p) + '</kbd>'; }).join('') + '</dt><dd>' + k[1] + '</dd>'; }).join('') + '</dl></section>'; }).join('') + '</div><p class="small">You can switch these off in Settings, under Reading.</p><div class="row"><button type="button" class="cbm-send" data-x>Close</button></div>', 'cbm-keys');
	}
	function box(b) {
		if ((X.isG(b) || b === 'snoozed' || b === 'gfiles') && !X.hasG()) return;
		if (b === 'gfiles') { files(); return; }
		S.box = b; S.q = ''; $('#cbm-q').value = ''; if (b === 'activity') { S.acts = null; S.anew = {}; } store('cbm-box', b); goBox();
	}
	function move(d) {
		var l = rows().filter(function (r) { return r.dataset.t || r.dataset.id; }), i = l.map(rk).indexOf(cur); if (!l.length) return null;
		i = i < 0 ? (d > 0 ? 0 : l.length - 1) : Math.max(0, Math.min(l.length - 1, i + d));
		cur = rk(l[i]); paint(); l[i].scrollIntoView({ block: 'nearest' }); l[i].focus({ preventScroll: true });
		return cur;
	}
	function open(k) { if (!k) return; var sc = $('.cbm-scroll', MAIN()); S.listTop = sc ? sc.scrollTop : 0; location.hash = /\//.test(k) ? 't/' + k : k; }
	var pre = '', preT;
	X.on('key', function (e) {
		var el = e.target || {}, tag = String(el.tagName || '').toLowerCase(), k = e.key, set = X.SET();
		if (!S.boot || (set.keys !== undefined && !+set.keys) || e.ctrlKey || e.metaKey || e.altKey || e.isComposing || e.defaultPrevented) return;
		if (/^(input|textarea|select)$/.test(tag) || el.isContentEditable || $('.cbm-dlg') || app.classList.contains('drawer')) return;
		if (k === 'Shift') return;
		var was = pre; pre = ''; clearTimeout(preT);
		var done = function () { e.preventDefault(); };
		if (was === 'g') { var b = { i: 'inbox', s: 'starred', b: 'snoozed', t: 'gsent', d: 'drafts', k: 'sent', a: 'activity', f: 'gfiles' }[k]; if (b) { done(); box(b); return; } }
		if (was === '*') { if (k === 'a') { done(); gkeys().forEach(function (x) { sel[x] = 1; }); paint(); return; } if (k === 'n') { done(); clearSel(); return; } }
		if (k === 'c') { done(); X.compose(); return; }
		if (k === '/') { done(); $('#cbm-q').focus(); return; }
		if (k === '?') { done(); help(); return; }
		if (X.CW && X.CW.el && !X.CW.el.classList.contains('min') && X.CW.el.style.display !== 'none') return; // a message is being written: only the keys above
		if (k === 'g' || k === '*') { pre = k; preT = setTimeout(function () { pre = ''; }, 1500); return; }
		var inT = S.view === 't' && S.thread, sp = !!$('#cbm-read'), ks = keys();
		if (k === 'j' || k === 'k') {
			var d = k === 'j' ? 1 : -1; done();
			if (sp) { if (S.view) cur = inT ? keyOf(S.thread) : 'm' + S.view; open(move(d)); }
			else if (S.view) X.navGo(d); else move(d);
			return;
		}
		if (k === 'u' && S.view) { done(); location.hash = ''; return; }
		if (k === 'Escape' && ks.length) { clearSel(); return; }
		if (k === 'o' && !S.view && cur) { done(); open(cur); return; }
		if (k === 'x' && canSel()) { var xk = sp && inT ? keyOf(S.thread) : cur; if (xk && item(xk)) { done(); toggle(xk); } return; }
		var one = inT && !ks.length, T = ks.length ? ks : inT ? [keyOf(S.thread)] : S.view ? [] : target();
		if (T.length) {
			if (k === 'e') { done(); if (!one) act('archive', T); else if (S.thread.inbox) X.threadAction('archive'); return; }
			if (k === '#') { done(); if (one) X.threadAction('trash'); else act('trash', T); return; }
			if (k === 's') { done(); if (one) X.threadAction(S.thread.starred ? 'unstar' : 'star'); else act(T.some(function (x) { var t = item(x); return t && !t.starred; }) ? 'star' : 'unstar', T); return; }
			if (k === 'I') { done(); act('read', T); return; }
			if (k === 'U') { done(); if (one) X.threadAction('unread'); else act('unread', T); return; }
			if (k === 'b') { done(); if (one) X.threadAction('snooze'); else act('snooze', T); return; }
			if (k === 'l') { done(); labelDlg(T); return; }
		}
		if (inT) {
			if (k === 'r') { done(); X.replyTo(set.reply === 'all' ? 'replyall' : 'reply'); }
			if (k === 'a') { done(); X.replyTo('replyall'); }
			if (k === 'f') { done(); X.replyTo('forward'); }
		}
	});

	/* ---------- settings ---------- */
	X.on('settings', function (sec, h) {
		if (sec !== 'reading') return '';
		var st = h.st, sw = function (k, d) { return '<select data-s="' + k + '">' + [['read', 'Read / unread'], ['snooze', 'Snooze'], ['archive', 'Archive'], ['trash', 'Delete'], ['star', 'Star'], ['none', 'Nothing']].map(function (o) { return h.opt(o[0], o[1], st[k] || d); }).join('') + '</select>'; };
		return h.row('Split view', 'On a wide screen: the list on the left, the email on the right', h.chk('split', +st.split)) +
			h.row('Keyboard shortcuts', 'Press ? to see them all. <button type="button" class="cbm-linkb" data-keys>Show the list</button>', h.chk('keys', st.keys === undefined || +st.keys)) +
			(X.hasG() ? h.row('Swipe right', 'On a phone, on a conversation in the list', sw('swipe_r', 'read')) + h.row('Swipe left', '', sw('swipe_l', 'snooze')) : '');
	});
	X.on('settingsOpen', function (d) {
		d.addEventListener('change', function (e) { if (e.target.dataset.s === 'split') setTimeout(function () { if (X.split() !== !!$('#cbm-read')) X.route(); }, 0); });
		d.addEventListener('click', function (e) { if (e.target.closest('[data-keys]')) help(); });
	});
})();
