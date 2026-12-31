/* What happened after a click: the block on a tracked email, lines in Activity, a section in Reports. Server: outcomes.php. */
(function () {
	'use strict';
	var X = window.CBMX; if (!X) return;
	var S = X.S, ic = X.ic, esc = X.esc;
	function words(t, n, types) { var w = types[t] || types.custom; return n + ' ' + (n === 1 ? w[2] : w[1]); }
	function st(x) { return x.status === 'confirmed' ? '' : ' <span class="cbm-chip ' + (x.status === 'pending' ? 'warn' : 'gray') + '">' + esc(x.status) + '</span>'; }
	function icon(t) { return t === 'donation' || t === 'purchase' ? 'heart' : 'check'; }
	X.P.heart = X.P.heart || 'M12 21.35l-1.45-1.32C5.4 15.36 2 12.28 2 8.5 2 5.42 4.42 3 7.5 3c1.74 0 3.41.81 4.5 2.09C13.09 3.81 14.76 3 16.5 3 19.58 3 22 5.42 22 8.5c0 3.78-3.4 6.86-8.55 11.54z';

	X.on('message', function (m, view) {
		if (!(S.boot || {}).outcomes) return;
		X.api('outcomes?batch=' + m.id).then(function (d) {
			var after = view.querySelector('.cbm-track'); if (!document.contains(view) || (!d.items.length && !d.on)) return;
			var ok = Object.keys(d.totals), T = d.totals, box = document.createElement('div'); box.className = 'cbm-oc';
			var R = m.recipients, opened = m.group ? 0 : R.filter(function (r) { return +r.opens; }).length, maybe = m.group ? 0 : R.filter(function (r) { return !+r.opens && +r.uopens; }).length, clicked = m.group ? +m.group.clicks || 0 : R.filter(function (r) { return +r.clicks; }).length;
			var sent = R.filter(function (r) { return r.status !== 'failed'; }).length;
			var cell = function (b, t, c) { return '<span class="' + (c || '') + '"><b>' + b + '</b>' + esc(t) + '</span>'; };
			var h = '<h3>After the click</h3><div class="cbm-ocs">' + cell(sent, 'sent') + (m.group ? '' : cell(opened, 'with a detected open') + (maybe ? cell(maybe, 'with a possible open') : '')) + cell(clicked, m.group ? 'link clicks' : 'clicked a link') +
				ok.filter(function (t) { return T[t].n; }).map(function (t) { return cell(T[t].n, words(t, T[t].n, d.types).replace(/^\S+ /, ''), 'ok') + (T[t].sum ? cell(esc(T[t].sum), t === 'donation' ? 'in confirmed donations' : 'in total', 'ok') : ''); }).join('') + '</div>';
			var lk = ok.filter(function (t) { return T[t].likely; }).map(function (t) { return T[t].likely + ' more ' + words(t, T[t].likely, d.types).replace(/^\S+ (confirmed )?/, '') + (T[t].lsum ? ' (' + esc(T[t].lsum) + ')' : ''); });
			if (lk.length) h += '<p class="cbm-ocm">Likely, not counted above: ' + lk.join(', ') + '. The same address clicked a link in this email within ' + (d.days === 1 ? '24 hours' : d.days + ' days') + ' before, but did not come straight from it.</p>';
			if (!d.items.length) h += '<p class="cbm-ocm">Nothing confirmed yet. A donation, registration or other step within ' + (d.days === 1 ? '24 hours' : d.days + ' days') + ' after a click shows up here.</p>';
			var per = {}, order = []; d.items.forEach(function (x) { var k = x.msg + '|' + x.email; if (!per[k]) { per[k] = []; order.push(k); } per[k].push(x); });
			var one = function (k) {
				var a = per[k].slice().sort(function (p, q) { return p.at < q.at ? -1 : 1; }), f = a[0], steps = [];
				if (f.sent) steps.push([f.sent, 'send', 'Email sent']);
				if (f.open) steps.push([f.open, 'eye', 'First detected open']);
				a.forEach(function (x) {
					if (x.click && !steps.some(function (s) { return s[0] === x.click; })) steps.push([x.click, 'link', 'Link clicked' + (x.link ? ': ' + esc(x.link.replace(/^https?:\/\/(www\.)?/i, '').slice(0, 60)) : '')]);
					steps.push([x.at, icon(x.type), '<b>' + esc(x.label) + (x.amount ? ' · ' + esc(x.amount) : '') + '</b>' + (x.direct ? '' : ' <span class="cbm-chip warn" title="' + (x.auto ? 'The click may have been made by a security scanner' : 'Matched by email address and time') + '">likely</span>') + st(x) + (x.other ? ' <small>by ' + esc(x.other) + '</small>' : '') + ' <small>' + esc(x.source) + '</small>', x.direct && x.status === 'confirmed' ? 'ok' : '']);
				});
				steps.sort(function (p, q) { return p[0] < q[0] ? -1 : p[0] > q[0] ? 1 : 0; });
				return '<li><b class="w">' + (f.email ? X.pl(esc(f.who || f.email), f.email) : esc(f.who || 'Someone')) + '</b><ol>' + steps.map(function (s) { return '<li class="' + (s[3] || '') + '">' + ic(s[1]) + '<span>' + s[2] + '</span><time>' + esc(X.fmt(s[0], 1)) + '</time></li>'; }).join('') + '</ol></li>';
			};
			if (order.length) h += '<ul class="cbm-ocp">' + order.slice(0, 5).map(one).join('') + '</ul>' + (order.length > 5 ? '<button type="button" class="cbm-btn2 sm" data-ocall>Show all ' + order.length + ' people</button>' : '');
			box.innerHTML = h;
			var old = view.querySelector('.cbm-oc'); if (old) old.remove();
			if (after) after.insertAdjacentElement('afterend', box); else view.appendChild(box);
			var b = box.querySelector('[data-ocall]'); if (b) b.addEventListener('click', function () { box.querySelector('.cbm-ocp').innerHTML = order.map(one).join(''); b.remove(); });
		}).catch(function () {});
	});

	X.on('actRow', function (x, b, subj) {
		if (x.type !== 'outcome') return;
		return [x.status === 'confirmed' ? icon(x.label === 'Donated' || x.amount ? 'donation' : '') : 'clock', x.status === 'confirmed' ? (x.direct ? 'o' : 'd') : 'w', b + ': ' + esc(x.label) + (x.amount ? ' <b>' + esc(x.amount) + '</b>' : '') + ' after ' + subj + (x.direct ? '' : ' <span class="cbm-chip warn" title="Matched by email address and time">likely</span>') + st(x)];
	});

	X.on('reports', function (d, main) {
		if (!(S.boot || {}).outcomes) return;
		X.api('outcomes/report?days=' + (S.rdays || 30)).then(function (r) {
			var note = main.querySelector('.cbm-repnote'), k = Object.keys(r.totals); if (!note || main.querySelector('.cbm-ocr')) return;
			var line = function (T) { return Object.keys(T).filter(function (t) { return T[t].n; }).map(function (t) { return words(t, T[t].n, r.types) + (T[t].sum ? ' · ' + T[t].sum : ''); }).join(', ') || Object.keys(T).map(function (t) { return T[t].likely + ' likely'; }).join(', '); };
			var w = document.createElement('div'); w.className = 'cbm-ocr';
			w.innerHTML = '<h2>After the click <small>donations, registrations and other confirmed steps</small></h2>' + (k.length ?
				'<div class="cbm-ocs">' + k.map(function (t) { var o = r.totals[t]; return '<span class="' + (o.n ? 'ok' : '') + '"><b>' + o.n + '</b>' + esc(words(t, o.n, r.types).replace(/^\S+ /, '')) + (o.sum ? '<em>' + esc(o.sum) + '</em>' : '') + (o.likely ? '<small>+ ' + o.likely + ' likely</small>' : '') + '</span>'; }).join('') + '</div>' +
				r.emails.map(function (e) { return '<button type="button" class="cbm-ocrow" data-open="' + e.id + '"><span><b>' + esc(e.subject || '(no subject)') + '</b><small>' + esc(X.fmt(e.date)) + ' · ' + e.n + ' sent · ' + e.opened + ' opened · ' + (e.maybe ? e.maybe + ' possible · ' : '') + e.clicked + ' clicked</small></span><em>' + esc(line(e.totals)) + '</em></button>'; }).join('') :
				'<div class="cbm-empty">Nothing confirmed in this period.</div>');
			note.insertAdjacentElement('beforebegin', w);
		}).catch(function () {});
	});
})();
