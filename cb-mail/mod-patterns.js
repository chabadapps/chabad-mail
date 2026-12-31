/* Email patterns: a tab in the person popup. Server: patterns.php */
(function () {
	'use strict';
	var X = window.CBMX; if (!X) return;
	var esc = X.esc, ago = X.ago, DN = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'], PER = [[30, 'Last 30 days'], [90, 'Last 90 days'], [182, 'Last 6 months'], [365, 'Last year'], [0, 'All time']];
	var TR = { good: ['ok', 'Good'], fair: ['', 'Fair'], limited: ['warn', 'Limited'], unknown: ['gray', 'Not known yet'] }, days = X.store('cbm-patdays');
	if (typeof days !== 'number') days = 365;
	function hr(h) { return h % 12 === 0 ? (h ? '12 PM' : '12 AM') : h % 12 + (h < 12 ? ' AM' : ' PM'); }
	function pc(x) { return Math.round(x * 100) + '%'; }
	function part(h) { return h >= 5 && h < 12 ? 'mornings' : h >= 12 && h < 17 ? 'afternoons' : h >= 17 && h < 22 ? 'evenings' : 'nights'; }
	function when(w) { // "Sundays, mostly mornings"; only what stands out
		var d = w.days.map(function (v, i) { return [v, i]; }).sort(function (x, y) { return y[0] - x[0]; }), P = { mornings: 0, afternoons: 0, evenings: 0, nights: 0 }; w.hours.forEach(function (v, i) { P[part(i)] += v; });
		var k = Object.keys(P).sort(function (a, b) { return P[b] - P[a]; })[0], dy = d[0][0] / w.n >= 0.25 && d[0][0] > d[1][0] ? DN[d[0][1]] : '', pt = P[k] / w.n >= 0.4 ? k : '';
		return dy && pt ? dy + 's, mostly ' + pt : dy ? dy + 's' : pt ? pt.charAt(0).toUpperCase() + pt.slice(1) : 'No clear pattern';
	}
	function bars(a, lab, tick) { var m = Math.max.apply(null, a) || 1; return '<div class="pt-b">' + a.map(function (v, i) { return '<span title="' + esc(lab(i)) + ': ' + v + '"><i style="height:' + (v ? Math.max(4, Math.round(v * 44 / m)) : 0) + 'px"></i><em>' + tick(i) + '</em></span>'; }).join('') + '</div>'; }
	function draw(el, P) {
		el.innerHTML = '<div class="cbm-empty">Loading…</div>';
		X.api('patterns?email=' + encodeURIComponent(P.email) + '&days=' + days).then(function (d) {
			if (!document.contains(el) || !el.querySelector('.cbm-empty')) return;
			var s = d.stats, R = d.rel, lp = P.gmail && P.gmail.last_from && (!d.last_personal || P.gmail.last_from > d.last_personal) ? P.gmail.last_from : d.last_personal, L = d.latest;
			var tile = function (v, l, t) { return '<div class="pp-tile"><b>' + v + '</b><span>' + l + '</span>' + (t ? '<small>' + t + '</small>' : '') + '</div>'; }, few = '<i class="few">Not enough data</i>';
			var time = function (o, l, w) { return tile(o.sec == null ? few : esc(ago(o.sec)), l, o.n ? (o.sec == null ? 'only ' + o.n + ' seen' : 'median of ' + o.n + ' ' + w) : 'none seen in this period'); }, rate = function (o, l) { return tile(o.p == null ? few : pc(o.p), l, o.n ? o.x + ' of ' + o.n + ' emails' : 'no emails to count'); };
			var h = '<div class="pt-top"><p class="pp-note">Compared only with their own history. Automated activity is left out.</p><select data-ptd aria-label="Period">' + PER.map(function (p) { return '<option value="' + p[0] + '"' + (p[0] === d.days ? ' selected' : '') + '>' + p[1] + '</option>'; }).join('') + '</select></div>';
			if (!d.total) { el.innerHTML = h + '<div class="cbm-empty">No tracked emails to this person yet.</div>'; return; }
			h += '<div class="pp-tiles">' + time(s.open_time, 'Typical time to first detected open', 'opens') + time(s.reply_time, 'Typical time to reply', 'replies') + tile(d.when.ok ? '<i class="wn">' + esc(when(d.when)) + '</i>' : few, 'Most active', d.when.n + ' separate time' + (d.when.n === 1 ? '' : 's') + ' seen') + rate(s.open, 'Emails with a detected open') + rate(s.click, 'Emails with a link click') + rate(s.reply, 'Emails answered') + '</div>';
			if (L) {
				var tx = L.off ? 'Tracking was off for this email.' : L.reply != null ? 'Replied after ' + esc(ago(L.reply)) + '.' : L.act != null ? 'First activity after ' + esc(ago(L.act)) + '.' : L.maybe ? 'Only uncertain activity so far.' : 'No detected activity after ' + esc(ago(L.age)) + (L.late ? ', longer than usual for them' + (L.usual != null ? ' (usually ' + esc(ago(L.usual)) + ')' : '') : '') + '. It does not mean the email wasn’t read.';
				h += '<h3 class="pp-h">Latest email</h3><button type="button" class="pp-em pt-l" data-pgo="m' + L.id + '"><span class="s">' + esc(L.subject || '(no subject)') + '<small>' + tx + '</small></span><time>' + esc(X.fmt(L.at)) + '</time></button>';
			}
			var c = d.compare; h += '<h3 class="pp-h">Change over time</h3><p class="pt-c">' + (c.ok ? (c.dir === 'same' ? 'About the same as before' : c.dir === 'lower' ? 'Less email activity than before' : 'More email activity than before') + ': activity on ' + pc(c.now) + ' of ' + c.now_n + ' emails in the last ' + c.days + ' days, ' + pc(c.before) + ' of ' + c.before_n + ' emails earlier.' : 'Not enough emails yet to compare the last ' + c.days + ' days with earlier.') + '</p>';
			if (d.months.some(function (m) { return m.n; })) { var mx = Math.max.apply(null, d.months.map(function (m) { return m.n; })); h += '<div class="pt-m" role="img" aria-label="Emails per month, and how many had activity">' + d.months.map(function (m) { var p = m.m.split('-'), n = new Date(+p[0], +p[1] - 1, 1).toLocaleDateString([], { month: 'short' }), H = Math.round(m.n * 66 / mx); return '<span title="' + n + ' ' + p[0] + ': ' + m.n + ' emails, ' + m.act + ' with activity, ' + m.reply + ' answered"><u style="height:' + H + 'px"><i style="height:' + (m.n ? Math.round(m.act * H / m.n) : 0) + 'px"></i></u><em>' + n + '</em></span>'; }).join('') + '</div><p class="pp-note pt-k"><i class="k1"></i>with activity <i class="k2"></i>no detected activity</p>'; }
			var pg = function (o, l) { return '<tr><td>' + l + '</td><td>' + o.emails + '</td>' + [o.open, o.click, o.reply].map(function (x) { return '<td>' + (x.p == null ? '–' : pc(x.p)) + '</td>'; }).join('') + '</tr>'; };
			h += '<h3 class="pp-h">Personal emails and announcements</h3><table class="pt-t"><thead><tr><th></th><th>Emails</th><th>Opens</th><th>Clicks</th><th>Replies</th></tr></thead><tbody>' + pg(d.personal, 'Personal') + pg(d.list, 'Announcements') + '</tbody></table>' + (d.personal.emails < 5 || d.list.emails < 5 ? '<p class="pp-note">A percentage shows after 5 emails of that kind.</p>' : '');
			if (d.when.ok) h += '<h3 class="pp-h">When they are active</h3>' + bars(d.when.days, function (i) { return DN[i]; }, function (i) { return DN[i].slice(0, 3); }) + bars(d.when.hours, hr, function (i) { return i % 6 ? '' : hr(i); });
			var on = !!+X.SET().pat_insights;
			h += '<h3 class="pp-h">Observations <label class="cbm-tg" title="Show observations"><input type="checkbox" data-pti' + (on ? ' checked' : '') + ' aria-label="Show observations"><span></span></label></h3>' + (on ? (d.insights.length ? '<ul class="pt-i">' + d.insights.map(function (x) { return '<li>' + esc(x) + '</li>'; }).join('') + '</ul>' : '<p class="pp-note">Nothing stands out.</p>') : '');
			var dl = function (l, v) { return '<dt>' + l + '</dt><dd>' + v + '</dd>'; }, dd = function (x) { return x ? esc(X.fmt(x, 1)) + ' <small>(' + esc(X.agoTxt(x)) + ')</small>' : 'None yet'; };
			h += '<h3 class="pp-h">How reliable tracking is for them</h3><dl class="pp-dl">' +
				dl('Mail apps seen', R.clients.length ? R.clients.map(function (x) { return esc(x.name) + ' <small>' + x.n + '×, last ' + esc(X.fmt(x.last)) + '</small>'; }).join('<br>') : 'None could be told') + dl('Mail provider', !R.provider ? 'Not known yet' : R.provider === 'Other' ? 'Another company or their own server' : esc(R.provider)) +
				dl('Open tracking', X.chip(TR[R.open][0], '', TR[R.open][1]) + '<small class="b">' + esc(R.why) + '</small>') + dl('Link tracking', R.links ? 'Available' : 'Off on their emails') +
				dl('Reply tracking', R.replies ? 'Available' + (R.since ? ' <small>for emails since ' + esc(X.fmt(R.since)) + '</small>' : '') : 'Needs a connected Gmail account') + dl('Emails with reliable activity', R.obs + ' of ' + d.total) +
				dl('Last detected activity', dd(R.last_detected)) + dl('Last confirmed interaction', dd(R.last_confirmed)) + dl('Last personal correspondence', dd(lp)) + '</dl>' +
				'<p class="pp-note">These numbers are only about email. They say nothing about someone’s interest or connection with Chabad.</p>';
			el.innerHTML = h;
		}).catch(function (e) { if (document.contains(el)) el.innerHTML = '<div class="cbm-empty">' + esc(e.message) + '</div>'; });
		el.onchange = function (e) {
			if (e.target.matches('[data-ptd]')) { days = +e.target.value; X.store('cbm-patdays', days); draw(el, P); }
			if (e.target.matches('[data-pti]')) { var v = e.target.checked ? 1 : 0; X.post('settings', { pat_insights: v }).then(function () { X.S.boot.settings.pat_insights = v; var t = el.scrollTop; draw(el, P); setTimeout(function () { el.scrollTop = t; }, 400); }).catch(function (er) { X.toast(er.message); }); }
		};
	}
	X.on('personTabs', function (P, L) { L.push({ k: 'pat', label: 'Patterns', draw: draw }); });
})();
