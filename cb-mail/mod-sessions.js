/* Activity sessions on a tracked email, and the tracking status of sent Gmail conversations. Server: sessions.php */
(function () {
	'use strict';
	var X = window.CBMX; if (!X) return;
	var S = X.S, esc = X.esc, ic = X.ic, $ = X.$, dt = X.dt, ago = X.ago, chip = X.chip;
	var NOTE = 'Inferred from picture and link requests that came close together. It does not show how long someone read, or that they read at all.';
	var FILT = [['main', 'Meaningful'], ['all', 'All'], ['opens', 'Opens'], ['clicks', 'Clicks'], ['replies', 'Replies'], ['out', 'Confirmed'], ['auto', 'Automated'], ['unsure', 'Uncertain']];
	var DL = { receipt: ['', 'check', 'Read receipt received'], delivered: ['', 'check', 'Delivered to their mail server'], bounce: ['bad', 'error', 'Bounced'], delayed: ['warn', 'clock', 'Delivery delayed, retrying'], reject: ['bad', 'error', 'Rejected'], spam: ['bad', 'error', 'Marked as spam'], unsubscribe: ['warn', 'unsub', 'Unsubscribed'], resubscribe: ['', 'check', 'Resubscribed'] };
	var NT = { vacation: 'Automatic answer (out of office)', confirm: 'Automatic answer', list: 'Mailing list message', forward: 'Forwarded message came in', bounce: 'Returned mail' };
	var pn = function (n, w) { return n + ' ' + w + (n === 1 ? '' : 's'); };
	var sum = function (o) { return Object.keys(o || {}).reduce(function (a, k) { return a + o[k]; }, 0); };
	var med = function (a) { a = a.filter(function (x) { return x != null; }).sort(function (x, y) { return x - y; }); var n = a.length, h = n >> 1; return n ? (n % 2 ? a[h] : (a[h - 1] + a[h]) / 2) : null; };
	function t1(iso) { return dt(iso).toLocaleString([], { weekday: 'long', month: 'short', day: 'numeric', hour: 'numeric', minute: '2-digit' }); }
	function t2(iso) { return dt(iso).toLocaleTimeString([], { hour: 'numeric', minute: '2-digit', second: '2-digit' }); }

	function show(x, f) {
		var s = x.k === 'session';
		if (f === 'main') return !(s && x['class'] === 'auto') && !(x.k === 'delivery' && x.label === 'delivered');
		if (f === 'opens') return s && x['class'] !== 'auto' && sum(x.opens) > 0;
		if (f === 'clicks') return s && x['class'] !== 'auto' && sum(x.clicks) > 0;
		if (f === 'replies') return x.k === 'reply' || x.k === 'notice';
		if (f === 'out') return x.k === 'outcome' || x.k === 'response';
		if (f === 'auto') return s && x['class'] === 'auto';
		if (f === 'unsure') return s && (x['class'] === 'possible' || x['class'] === 'prefetch' || x.checking > 0);
		return true;
	}
	function item(x, i, many, open) {
		var who = many && x.who ? X.pl('<b>' + esc(x.who) + '</b>', x.email) + ' ' : '', head = '', sub = [], ico = 'eye', cls = '', tag = '', more = '';
		if (x.k === 'session') {
			var c = x['class'], o = sum(x.opens), k = sum(x.clicks), real = c === 'human' || c === 'proxy';
			ico = k ? 'link' : 'eye'; cls = real ? (k ? 'c' : 'o') : c === 'auto' ? 'a' : 'w';
			head = c === 'auto' ? 'Automated requests' : real ? (x.first ? 'First detected interaction' : 'More activity') : c === 'prefetch' ? 'Pictures loaded by Apple Mail' : 'Uncertain activity';
			if (x.checking) tag = chip('gray', '', 'Checking…', 'Just came in. In a moment it is clear whether this was a person or a scanner');
			else tag = c === 'auto' ? chip('gray', '', 'Automated', 'A scanner or mail filter, not a person') : c === 'possible' ? chip('warn', '', 'Possible', 'Could be the person or something automatic') : c === 'prefetch' ? chip('gray', '', 'Opening time unknown', 'Apple privacy protection loads pictures by itself') : c === 'proxy' ? chip('ok', '', 'Through an image proxy', 'Gmail or Yahoo loaded the pictures. The email was probably displayed; it does not prove that someone read it') : chip('ok', '', 'Likely a person', NOTE);
			if (o) sub.push(pn(o, 'open event'));
			if (k) sub.push((x.links.length ? 'Link: ' + x.links.map(function (l) { return '<b>' + esc(l) + '</b>'; }).join(', ') : 'A link') + (k > 1 ? ' <small>' + k + ' requests</small>' : ''));
			(x.rel || []).forEach(function (r) { sub.push(ic('check') + '<b>' + esc(r) + '</b> <small>confirmed</small>'); });
			more = '<button type="button" class="ss-x" data-ssx="' + i + '" aria-expanded="' + !!open + '">' + (open ? 'Hide events' : 'Show ' + (x.ev.length === 1 ? 'the event' : pn(x.ev.length, 'event'))) + '</button>';
			if (open) more += '<ul class="ss-ev">' + x.ev.map(function (e) { var w = X.clsText(e); return '<li><time>' + esc(t2(e.at)) + '</time><span>' + (e.type === 'click' ? 'Link requested: ' + esc(e.label || e.url) : 'Pictures loaded') + (e.client ? ' <small>' + esc(e.client) + '</small>' : '') + ' ' + chip(w[0], '', w[1], w[2]) + (e.reason ? '<small class="r">' + esc(e.reason) + '</small>' : '') + '</span></li>'; }).join('') + '</ul>';
		} else if (x.k === 'reply') {
			ico = 'reply'; cls = 'g'; head = 'Replied'; tag = chip('ok', '', 'Confirmed', 'Interaction confirmed by reply'); sub.push(esc(ago(x.sec)) + ' after sending' + (x.from && x.from !== x.email ? ', from ' + esc(x.from) : ''));
			if (x.thread && x.acct) more = '<a class="ss-x" href="#t/' + encodeURIComponent(x.acct) + '/' + esc(x.thread) + '">Open the conversation</a>';
		} else if (x.k === 'response') {
			ico = 'check'; cls = 'g'; head = (x.changed ? 'Changed the answer to' : 'Answered') + ' “' + esc(x.label) + '”'; tag = chip('ok', '', 'Confirmed', 'They pressed a response button and confirmed it') + (x.old ? chip('gray', '', 'Changed later') : '');
		} else if (x.k === 'outcome') {
			ico = 'check'; cls = 'g'; head = esc(x.label) + (x.amount ? ' ' + esc(x.amount) : ''); tag = chip('ok', '', 'Confirmed') + (x.direct ? '' : chip('gray', '', 'Possibly related', 'It happened after this email, but nothing proves that the email was the reason'));
		} else if (x.k === 'notice') { ico = x.label === 'bounce' ? 'error' : 'mail'; cls = x.label === 'bounce' ? 'x' : ''; head = NT[x.label] || 'Message came in'; if (x.label !== 'bounce') tag = chip('gray', '', 'Not counted as a reply'); }
		else { var d = DL[x.label] || ['', 'pulse', x.label]; ico = d[1]; cls = d[0] === 'bad' ? 'x' : d[0] === 'warn' ? 'w' : ''; head = esc(d[2]); if (x.note) sub.push('<small>' + esc(x.note) + '</small>'); }
		return '<li class="' + cls + '"><span class="ai">' + ic(ico) + '</span><div><time>' + esc(t1(x.at)) + (x.end && dt(x.end) - dt(x.at) > 60000 ? ' to ' + esc(dt(x.end).toLocaleTimeString([], { hour: 'numeric', minute: '2-digit' })) : '') + '</time>' +
			'<div class="h">' + who + '<span>' + head + '</span> ' + tag + '</div>' + (sub.length ? '<ul class="d">' + sub.map(function (y) { return '<li>' + y + '</li>'; }).join('') + '</ul>' : '') + more + '</div></li>';
	}
	/** The separate measures. They overlap on purpose. */
	function measures(d, P) {
		var one = P.length === 1, p = P[0], row = function (l, v, t) { return '<div' + (t ? ' title="' + esc(t) + '"' : '') + '><dt>' + l + '</dt><dd>' + v + '</dd></div>'; }, T = function (k) { return P.reduce(function (a, x) { return a + (x[k] || 0); }, 0); }, N = function (k) { return P.filter(function (x) { return x[k] > 0; }).length; };
		var v = function (k) { return one ? String(p[k] || 0) : N(k) + ' <small>' + (N(k) === 1 ? 'person' : 'people') + ', ' + T(k) + ' in total</small>'; }, off = '<small>tracking off</small>', h = '';
		var ov = function (x) { return x.replies ? 'Confirmed by reply' : x.outcomes ? 'Confirmed by what they did' : x.acks ? 'Confirmed by their answer' : x.clicks ? 'Likely, by link' : x.human || x.proxy ? 'Likely, by open' : x.uclicks || x.possible || x.prefetch ? 'Uncertain' : 'Nothing detected'; };
		h += row('Picture requests', d.open_on ? v('images') : off, 'Every time the pictures were loaded, without scanners');
		h += row('Likely human opens', d.open_on ? v('human') : off);
		h += row('Opens through an image proxy', d.open_on ? v('proxy') : off, 'Gmail and Yahoo load pictures through their own servers when the email is displayed. Not proof that someone read it');
		if (T('prefetch')) h += row('Loaded by Apple privacy protection', v('prefetch'), 'Actual opening time unknown');
		if (T('possible')) h += row('Possible opens', v('possible'));
		h += row('Different links used', d.click_on ? v('links') : off, 'Links that were most likely pressed by a person') + row('Link requests', d.click_on ? v('clicks') + (T('uclicks') ? ' <small>+' + T('uclicks') + ' uncertain</small>' : '') : off);
		h += row('Replies', d.reply_on || T('replies') ? v('replies') : '<small>needs a connected Gmail</small>'); if (T('acks')) h += row('Confirmed answers', v('acks')); if (T('outcomes')) h += row('Confirmed results', v('outcomes'));
		if (T('auto')) h += row('Automated requests', v('auto'), 'Scanners and mail filters. Never counted as a person');
		var C = P.filter(function (x) { return x.replies || x.outcomes || x.acks; }).length, L = P.filter(function (x) { return !(x.replies || x.outcomes || x.acks) && (x.clicks || x.human || x.proxy); }).length;
		h += '<div class="ov"><dt>Overall interaction</dt><dd>' + (one ? esc(ov(p)) : C + ' confirmed, ' + L + ' likely, ' + (P.length - C - L) + ' uncertain or nothing detected') + '</dd></div>';
		return '<dl class="ss-m">' + h + '</dl>' + (one ? '' : '<p class="ss-n">These numbers overlap: one person can open, click and reply.</p>');
	}
	function stats(P) {
		var one = P.length === 1, p = P[0], L = [], add = function (l, v) { if (v != null && v !== '') L.push('<div><b>' + v + '</b><span>' + l + '</span></div>'); };
		var M = function (k) { return med(P.map(function (x) { return x[k]; })); }, u = function (s) { return one ? s.charAt(0).toUpperCase() + s.slice(1) : 'Median ' + s; };
		if (one && p.open_at) add('First detected open', esc(X.fmt(p.open_at, 1)));
		if (M('act_sec') != null) add(u('time to first interaction'), esc(ago(M('act_sec'))));
		if (M('reply_sec') != null) add(u('time to reply'), esc(ago(M('reply_sec'))));
		var ses = P.reduce(function (a, x) { return a + (x.sessions || 0); }, 0); if (ses) add('Activity ' + (ses === 1 ? 'session' : 'sessions') + ' (inferred)', ses);
		if (one && p.days > 1) add('Different days with activity', p.days);
		var last = P.map(function (x) { return x.last; }).filter(Boolean).sort().pop(); if (last) add('Most recent activity', esc(X.fmt(last, 1)));
		return L.length ? '<div class="ss-st">' + L.join('') + '</div>' : '';
	}
	/** Draw the story of one email into el. */
	function story(el, id) {
		var d = null, st = { f: 'main', msg: 0, open: {}, max: 40, old: null, m: false }, seq = 0;
		var draw = function () {
			var all = d.people.length > 1, own = function (p) { return !p.shared; }, P = d.people.filter(function (p) { return own(p) && (!st.msg || p.msg === st.msg); }); // one shared email: only the whole can be measured
			if (st.old === null) st.old = !all;
			var L = d.items.map(function (x, i) { return [x, i]; }).filter(function (y) { return (!st.msg || y[0].msg === st.msg) && show(y[0], st.f); }); if (!st.old) L.reverse();
			var sent = '<li><span class="ai">' + ic('send') + '</span><div><time>' + esc(t1(d.sent)) + '</time><div class="h"><span>Email sent</span></div></div></li>', cut = L.slice(0, st.max), many = all && !st.msg, end = L.length <= st.max;
			var off = !d.open_on || !d.click_on ? '<p class="ss-n">' + chip('gray', 'eye', !d.open_on && !d.click_on ? 'Open and link tracking off' : !d.open_on ? 'Open tracking off' : 'Link tracking off') + ' Only what was tracked is shown.</p>' : '';
			el.innerHTML = '<h3>' + ic('pulse') + 'Activity <span>Requests that came close together are shown as one session. <button type="button" class="ss-x" data-ssm aria-expanded="' + st.m + '">' + (st.m ? 'Hide' : 'Show') + ' all measures</button></span></h3><div class="ss-in">' + off +
				(P.length ? stats(P) + (st.m ? measures(d, P) : '') : '') +
				'<div class="ss-bar"><div class="ss-f" role="group" aria-label="Show">' + FILT.map(function (f) { var n = d.items.filter(function (x) { return (!st.msg || x.msg === st.msg) && show(x, f[0]); }).length; return f[0] !== 'main' && f[0] !== 'all' && !n ? '' : '<button type="button" data-ssf="' + f[0] + '"' + (st.f === f[0] ? ' class="on" aria-pressed="true"' : '') + '>' + f[1] + '</button>'; }).join('') + '</div>' +
				(all && !d.shared ? '<select data-ssp aria-label="Person"><option value="0">Everyone</option>' + d.people.map(function (p) { return '<option value="' + p.msg + '"' + (st.msg === p.msg ? ' selected' : '') + '>' + esc(p.who || p.email) + '</option>'; }).join('') + '</select>' : '') +
				'<select data-ssw aria-label="Group requests that are less than this apart"><option value="15">15 min apart</option><option value="30">30 min apart</option><option value="60">1 hour apart</option></select>' +
				'<button type="button" class="cbm-btn2 sm" data-sso>' + (st.old ? 'Oldest first' : 'Newest first') + '</button></div>' +
				'<ul class="ss-tl">' + (st.old ? sent : '') + cut.map(function (y) { return item(y[0], y[1], many, st.open[y[1]]); }).join('') + (!L.length ? '<li class="none"><span></span><div>' + (st.f === 'main' ? 'No activity detected yet. That does not mean it wasn’t read.' : 'Nothing of this kind.') + '</div></li>' : '') + (!st.old && end ? sent : '') + '</ul>' +
				(end ? '' : '<button type="button" class="cbm-btn2 sm" data-ssmore>Show more (' + (L.length - st.max) + ')</button>') + '<p class="ss-n">' + NOTE + (d.cut ? ' Only the newest requests of this email are included.' : '') + '</p></div>';
			$('[data-ssw]', el).value = String(d.win);
		};
		var load = function (win) { var q = ++seq; return X.api('sessions?id=' + id + (win ? '&win=' + win : '')).then(function (r) { if (q !== seq || !document.contains(el)) return; d = r; st.open = {}; draw(); }); };
		el.classList.add('cbm-sess'); el.innerHTML = '<div class="ss-in ss-n">Loading activity…</div>';
		el.addEventListener('click', function (e) {
			var t; if (!d) return;
			if ((t = e.target.closest('[data-ssx]'))) { st.open[t.dataset.ssx] = !st.open[t.dataset.ssx]; draw(); }
			else if ((t = e.target.closest('[data-ssf]'))) { st.f = t.dataset.ssf; st.max = 40; draw(); }
			else if (e.target.closest('[data-ssm]')) { st.m = !st.m; draw(); }
			else if (e.target.closest('[data-sso]')) { st.old = !st.old; draw(); }
			else if (e.target.closest('[data-ssmore]')) { st.max += 100; draw(); }
		});
		el.addEventListener('change', function (e) {
			if (e.target.matches('[data-ssp]')) { st.msg = +e.target.value; st.old = st.msg ? true : null; st.max = 40; draw(); }
			if (e.target.matches('[data-ssw]')) load(+e.target.value).catch(function (er) { X.toast(er.message); });
		});
		return load(0).catch(function (er) { if (document.contains(el)) el.innerHTML = '<div class="ss-in ss-n">' + esc(er.message) + '</div>'; });
	}
	X.story = story;

	X.on('message', function (m, view) {
		var el = view && view.querySelector('[data-sess]'); if (!el) return;
		if (+X.SET().sess_win === 0) { el.remove(); return; }
		story(el, m.id);
	});
	X.on('settings', function (sec, h) {
		if (sec !== 'reading') return;
		var c = h.st.sess_win === undefined ? 30 : h.st.sess_win;
		return h.row('Group tracking activity', 'Opens and clicks that come close together are shown as one session on a tracked email. Every single event stays available.', '<select data-s="sess_win">' + h.opt(0, 'Off', c) + h.opt(15, 'Less than 15 minutes apart', c) + h.opt(30, 'Less than 30 minutes apart', c) + h.opt(60, 'Less than 1 hour apart', c) + '</select>');
	});

	/* ---------- Sent folder: the status chip and its popup ---------- */
	function history(L, at) {
		var d = X.dialog('Tracking history', '', 'cbm-trkdlg'), box = d.firstChild, cur = at || L[0].id;
		var draw = function () {
			box.innerHTML = '<div class="tk-h"><h2>' + ic('eye') + 'Tracking history</h2><button type="button" class="cbm-icon" data-x aria-label="Close" title="Close">' + ic('close') + '</button></div>' +
				(L.length > 1 ? '<div class="tk-l">' + L.map(function (k) { return '<button type="button" class="cbm-btn2 sm' + (k.id === cur ? ' on' : '') + '" data-tk="' + k.id + '">Sent ' + esc(X.fmt(k.at, 1)) + '</button>'; }).join('') + '</div>' : '') +
				'<div class="cbm-track"><div data-sess="1"></div></div><div class="row"><a class="cbm-btn2" href="#m' + cur + '">Open the tracked email</a><button type="button" class="cbm-btn2" data-x>Close</button></div>';
			story($('[data-sess]', box), cur);
		};
		d.addEventListener('click', function (e) { var t = e.target.closest('[data-tk]'); if (t) { cur = +t.dataset.tk; draw(); return; } if (e.target.closest('a[href^="#"], [data-pe]')) d.close(); });
		draw();
	}
	X.app.addEventListener('click', function (e) { // before the row opens the conversation
		var b = e.target.closest && e.target.closest('[data-trk]'); if (!b) return;
		e.preventDefault(); e.stopPropagation();
		var row = b.closest('[data-t]'), id = +b.dataset.trk, one = [{ id: id, at: '' }];
		var it = row && (S.gitems || []).filter(function (t) { return t.acct + '/' + t.id === row.dataset.t; })[0];
		if (it && it.trk && it.trk.more) { X.api('track-thread?acct=' + encodeURIComponent(it.acct) + '&id=' + encodeURIComponent(it.id)).then(function (r) { history(r.items.length ? r.items : one, id); }).catch(function (er) { X.toast(er.message); }); return; }
		history(TH && !row && TH.items.length ? TH.items : one, id);
	}, true);
	X.app.addEventListener('keydown', function (e) { if (e.key === 'Enter' && e.target.closest && e.target.closest('[data-trk]')) e.stopPropagation(); }, true);

	/* inside a conversation: the same chip on each message that was tracked */
	var TH = null;
	function marks() {
		if (!TH || !S.thread || TH.key !== S.thread.acct + '/' + S.thread.id) return;
		TH.items.forEach(function (k) {
			var best = -1, gap = 6e5; // the message sent at (about) the same moment
			S.thread.messages.forEach(function (m, i) { var g = Math.abs(dt(m.date) - dt(k.at)); if (m.sent && g < gap) { gap = g; best = i; } });
			var el = best < 0 ? null : $('.cbm-gm[data-i="' + best + '"]'); if (!el || el.querySelector('[data-trk]')) return;
			var t = el.querySelector('time') || el.querySelector('.d'), h = X.trackIcon({ trk: k });
			if (t) t.insertAdjacentHTML('beforebegin', h); else el.insertAdjacentHTML('afterbegin', h);
		});
	}
	X.on('thread', function () {
		var th = S.thread; if (!th || !(th.messages || []).some(function (m) { return m.sent; })) return;
		var key = th.acct + '/' + th.id; if (TH && TH.key === key) marks();
		X.api('track-thread?acct=' + encodeURIComponent(th.acct) + '&id=' + encodeURIComponent(th.id)).then(function (r) { TH = { key: key, items: r.items }; marks(); }).catch(function () {});
	});
	X.on('gcard', marks);
})();
