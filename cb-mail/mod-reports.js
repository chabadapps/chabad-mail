/* Reports: filters and the separate measures. Server: reports.php */
(function () {
	'use strict';
	var X = window.CBMX; if (!X) return;
	var S = X.S, esc = X.esc, F = {}, open = false, REL = { good: 'Good', fair: 'Fair', limited: 'Limited', unknown: 'Not known' };
	var pct = function (a, b) { return b ? Math.round(a * 100 / b) + '%' : '–'; };
	function apply() { S.rfq = Object.keys(F).filter(function (k) { return F[k]; }).map(function (k) { return '&' + k + '=' + encodeURIComponent(F[k]); }).join(''); X.loadList(true); }
	X.on('reportsTop', function (d) {
		var o = d.opts, n = Object.keys(F).filter(function (k) { return F[k]; }).length;
		var sel = function (k, l, any, L) { return '<label>' + l + ' <select name="' + k + '"><option value="">' + any + '</option>' + L.map(function (x) { x = Array.isArray(x) ? x : [x, x]; return '<option value="' + esc(x[0]) + '"' + (F[k] === x[0] ? ' selected' : '') + '>' + esc(x[1]) + '</option>'; }).join('') + '</select></label>'; };
		return '<details class="rx-f"' + (open ? ' open' : '') + '><summary>Filters' + (n ? ' (' + n + ' on)' : '') + '</summary><form class="cbm-afil rx">' +
			'<label>From <input type="date" name="from" value="' + esc(F.from || '') + '"></label><label>To <input type="date" name="to" value="' + esc(F.to || '') + '"></label>' +
			(o.accts.length > 1 ? sel('acct', 'Sent from', 'Any address', o.accts) : '') + sel('type', 'Kind', 'All emails', [['personal', 'Personal'], ['list', 'Announcements']]) + (o.groups.length ? sel('group', 'Group', 'Everyone', o.groups) : '') +
			sel('prov', 'Mail provider', 'Any', o.provs) + sel('client', 'Mail app seen', 'Any', o.clients) + sel('rel', 'Open tracking', 'Any reliability', Object.keys(REL).map(function (k) { return [k, REL[k]]; })) +
			(n ? '<button type="button" class="cbm-btn2 sm" data-rxc>Clear</button>' : '') + '</form></details>';
	});
	function table(h, rows) { return '<div class="rx-w"><table class="pt-t"><thead><tr>' + h.map(function (x) { return '<th>' + x + '</th>'; }).join('') + '</tr></thead><tbody>' + rows.map(function (r) { return '<tr>' + r.map(function (c) { return '<td>' + c + '</td>'; }).join('') + '</tr>'; }).join('') + '</tbody></table></div>'; }
	X.on('reports', function (d, main) {
		var el = main.querySelector('.cbm-rep'); if (!el) return;
		var T = d.totals, E = T.ev, p = d.prev, top = el.querySelector('[data-rx="top"]'), end = el.querySelector('[data-rx="end"]'); if (!top) return;
		var rate = function (r) { return [String(r.reached), pct(r.opened, r.open_base), pct(r.clicked, r.click_base), d.reply_on || r.replied ? pct(r.replied, r.reached) : '–']; };
		var li = function (n, l, t) { return '<div' + (t ? ' title="' + esc(t) + '"' : '') + '><dt>' + l + '</dt><dd>' + n + '</dd></div>'; };
		var h = '<h2>Delivery <small>copies, one for each person</small></h2><dl class="ss-m rx-d">' + li(T.submitted, 'Handed to the sending service') + li(T.accepted, 'Accepted by the sending service', 'Accepted is not the same as delivered') +
			li(T.delivered || T.delayed || T.bounced ? T.delivered : '<small>no delivery reports</small>', 'Confirmed delivered', 'Only counted when the receiving mail server’s report came back. Gmail gives no such reports') +
			li(T.delayed, 'Delayed, still trying') + li(T.bounced, 'Bounced') + li(T.rejected, 'Rejected') + li(T.failed, 'Not sent') + (T.unsure ? li(T.unsure, 'Not confirmed', 'Nobody can say whether these went out') : '') + (T.waiting ? li(T.waiting, 'Sending now', 'Not counted yet') : '') + '</dl>';
		var R = [['Likely human opens', T.human, E.human], ['Opens through an image proxy (Gmail, Yahoo)', T.proxy, E.proxy], ['Apple privacy protection, opening time unknown', T.prefetch, E.prefetch], ['Possible opens', T.possible, E.possible], ['Link clicks, likely a person', T.clicked, E.clicks], ['Only uncertain link requests', T.uclicked, E.uclicks], ['Automated requests (scanners, filters)', T.auto, E.auto],
			['Replied', d.reply_on || T.replied ? T.replied : null, null], ['Confirmed answers (response buttons)', T.acks, null], ['Confirmed results (registrations, donations and so on)', T.outcomes, E.outcomes], ['Any likely or confirmed interaction', T.any, null]];
		h += '<h2>What was detected <small>' + T.reached + (T.reached === 1 ? ' copy' : ' copies') + ' that did not come back</small></h2>' + table(['', 'People', 'Share', 'Events'], R.map(function (r) { return [r[0], r[1] == null ? '<small>needs a connected Gmail</small>' : String(r[1]), r[1] == null ? '–' : pct(r[1], T.reached), r[2] == null ? '–' : String(r[2])]; })) +
			'<p class="cbm-rxnote">These rows overlap: the same person can open, click and reply, so they do not add up. “People” counts each copy once; “Events” counts every request. Everybody else is unknown, not “unopened”.' + (T.open_base < T.reached ? ' Open tracking was off for ' + (T.reached - T.open_base) + '.' : '') + '</p>';
		if (T.replied) h += '<p class="rx-p">' + (T.median != null ? 'Typical time to reply: <b>' + esc(X.ago(T.median)) + '</b> (median of ' + T.median_n + ' replies).' : 'A typical reply time shows after 3 replies.') + '</p>';
		if (p.reached >= 5 && T.reached >= 5) { var ch = function (l, a, b) { var x = Math.round(a * 100) - Math.round(b * 100); return l + ' <b>' + Math.round(a * 100) + '%</b> <small>(' + (x ? (x > 0 ? 'up ' : 'down ') + Math.abs(x) + ' points' : 'no change') + ')</small>'; }; h += '<p class="rx-p">Compared with the ' + (d.days === 1 ? '24 hours' : d.days + ' days') + ' before: ' + [p.open_base && T.open_base ? ch('detected opens', T.opened / T.open_base, p.opened / p.open_base) : '', p.click_base && T.click_base ? ch('clicks', T.clicked / T.click_base, p.clicked / p.click_base) : '', d.reply_on ? ch('replies', T.replied / T.reached, p.replied / p.reached) : ''].filter(Boolean).join(', ') + '.</p>'; }
		top.innerHTML = h;
		h = ''; var H = ['', 'People', 'Opens', 'Clicks', 'Replies'];
		if (d.kinds.personal.n || d.kinds.list.n) h += '<h2>Personal emails and announcements</h2>' + table(H, [['Personal'].concat(rate(d.kinds.personal)), ['Announcements'].concat(rate(d.kinds.list))]);
		if (d.accts.length > 1) h += '<h2>By sending address</h2>' + table(H, d.accts.map(function (a) { return [esc(a.name)].concat(rate(a)); }));
		if (d.groups.length) h += '<h2>By group <small>someone in two groups counts in both</small></h2>' + table(H, d.groups.map(function (a) { return [esc(a.name)].concat(rate(a)); }));
		var sj = d.emails.filter(function (m) { return m.open_base >= 5; }).sort(function (a, b) { return b.opened / b.open_base - a.opened / a.open_base; });
		if (sj.length > 1) h += '<h2>Subjects compared <small>emails to at least 5 people, most detected opens first</small></h2>' + table(H, sj.slice(0, 10).map(function (m) { return ['<a href="#m' + m.id + '">' + esc(m.subject || '(no subject)') + '</a>'].concat(rate(m)); }));
		if (d.links.length) h += '<h2>Most used links</h2>' + table(['', 'People', 'Clicks'], d.links.map(function (l) { return ['<span title="' + esc(l.url) + '">' + esc(l.label) + '</span>', String(l.people), String(l.clicks)]; }));
		var W = { failed: ['bad', 'Not sent'], unsure: ['warn', 'Not confirmed'], bounced: ['bad', 'Bounced'], rejected: ['bad', 'Rejected'], delayed: ['warn', 'Delayed'], spam: ['bad', 'Marked as spam'] };
		if (d.failures.length) h += '<h2>Delivery problems</h2>' + table(['', 'What', 'Email'], d.failures.map(function (f) { return [X.pl('<b>' + esc(f.who) + '</b>', f.email) + (f.why ? '<small class="b">' + esc(f.why.replace(/^Unconfirmed: /, '')) + '</small>' : ''), X.chip(W[f.what][0], '', W[f.what][1]), '<a href="#m' + f.id + '">' + esc(f.subject || '(no subject)') + '</a>']; }));
		if (h) end.innerHTML = h;
	});
	X.app.addEventListener('change', function (e) { var f = e.target.closest('.rx-f form'); if (!f) return; e.stopPropagation(); F[e.target.name] = e.target.value; apply(); }, true);
	X.app.addEventListener('submit', function (e) { if (e.target.classList.contains('rx')) e.preventDefault(); });
	X.app.addEventListener('toggle', function (e) { if (e.target.classList && e.target.classList.contains('rx-f')) open = e.target.open; }, true);
	X.app.addEventListener('click', function (e) {
		if (e.target.closest('[data-rxc]')) { F = {}; apply(); return; }
		if (e.target.closest('[data-rdays]')) { F.from = F.to = ''; S.rfq = (S.rfq || '').replace(/&(from|to)=[^&]*/g, ''); }
	}, true);
})();
