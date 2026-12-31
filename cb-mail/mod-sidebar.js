/* About the person: in the panel while reading, and a line in the compose window that opens (sidebar.php). Loads after the email itself. */
(function () {
	'use strict';
	var X = window.CBMX; if (!X) return;
	var S = X.S, esc = X.esc, api = X.api, post = X.post, ic = X.ic, $ = X.$, toast = X.toast;
	var C = {}, SCORE = 'Email activity score: opens, clicks and how recently. It only counts email activity. It is not a measure of someone’s connection with Chabad.';
	/** Local data first, then the Gmail part mixed in. cb is called once or twice; from the cache for 5 minutes. */
	function get(email, cb) {
		var c = C[email];
		if (c && Date.now() - c.at < 300000) { cb(c.d); if (!c.wait) return; c.cbs.push(cb); return; }
		c = C[email] = { at: Date.now(), d: null, wait: true, cbs: [cb] };
		var tell = function () { var l = c.cbs; if (!c.wait) c.cbs = []; l.forEach(function (f) { try { f(c.d); } catch (e) {} }); };
		api('sidebar?email=' + encodeURIComponent(email)).then(function (d) {
			c.d = d; c.wait = d.gmail; d.loading = d.gmail; tell();
			if (d.gmail) return api('sidebar?part=gmail&email=' + encodeURIComponent(email)).catch(function () { return { failed: true, recent: [] }; }).then(function (g) {
				['sent', 'reply'].forEach(function (k) { if (g[k] && (!d[k] || g[k].at > d[k].at)) d[k] = g[k]; });
				var seen = {}; d.recent = d.recent.concat(g.recent || []).sort(function (a, b) { return a.at < b.at ? 1 : -1; }).filter(function (x) { var k = (x.subject || '').toLowerCase().replace(/^((re|fwd?):\s*)+/, ''); if (seen[k]) return false; seen[k] = 1; return true; }).slice(0, 4);
				d.loading = false; d.failed = g.failed; c.wait = false; tell();
			});
		}).catch(function () { delete C[email]; });
	}
	function day(s) { return new Date(s + 'T12:00').toLocaleDateString([], { month: 'short', day: 'numeric' }); }
	function go(x) { return x.go ? '<button type="button" class="cbm-pplink" data-sgo="' + esc(x.go) + '">' + esc(x.subject || '(no subject)') + ' <small>' + esc(X.fmt(x.at)) + '</small></button>' : '<span class="ln">' + esc(x.subject || '') + ' <small>' + esc(X.fmt(x.at)) + '</small></span>'; }
	function none(d, t) { return '<span class="sd-no">' + (d.loading ? 'Looking in Gmail…' : d.failed ? 'Gmail did not answer just now' : t) + '</span>'; }
	function when(x) { return new Date(x).toLocaleDateString([], { weekday: 'short', month: 'short', day: 'numeric' }); }
	function html(d, st) {
		var L = [], sec = function (t, h) { L.push('<div><dt>' + t + '</dt><dd>' + h + '</dd></div>'); };
		if (d.dates.length) sec('Coming up', d.dates.map(function (x) { return '<span class="ln">' + esc(x.label) + ' <small>' + esc(day(x.date)) + (x.days === 0 ? ', today' : x.days === 1 ? ', tomorrow' : ', in ' + x.days + ' days') + '</small></span>'; }).join(''));
		sec('Follow-ups', d.fus.map(function (x) { return '<span class="ln fu" data-fid="' + x.fid + '"><span>' + esc({ noreply: 'If no reply', regardless: 'Follow up', thank: 'Thank them', date: 'Contact them' }[x.type]) + (x.note ? ': ' + esc(x.note) : x.subject ? ': ' + esc(x.subject) : '') + ' <small' + (x.state === 'due' ? ' class="due"' : '') + '>' + (x.state === 'due' ? 'due ' : '') + esc(when(x.due)) + '</small></span><button type="button" data-fa="done" title="Mark as done">Done</button></span>'; }).join('') +
			'<button type="button" class="sd-add" data-fuperson="' + esc(d.email) + '" data-name="' + esc(st.name || '') + '">' + ic('alarm') + 'Remind me</button>');
		sec('Last personal email you sent', d.sent ? go(d.sent) : none(d, 'None found'));
		sec('Last reply from them', d.reply ? go(d.reply) : none(d, d.gmail ? 'None found' : 'Seen only in a connected Gmail account'));
		if (d.recent.length) sec('Recent', d.recent.map(go).join(''));
		sec('Notes', d.notes.map(function (n) {
			if (st.edit === n.key) return '<span class="sd-ed"><textarea rows="3" data-nkey="' + esc(n.key) + '" aria-label="Note">' + esc(n.note) + '</textarea><button type="button" class="cbm-btn2 sm" data-nsave>Save</button><button type="button" class="cbm-btn2 sm" data-ndel>Delete</button></span>';
			return '<button type="button" class="sd-n" data-nedit="' + esc(n.key) + '" title="Change this note">' + esc(n.note).replace(/\n/g, '<br>') + ' <small>' + esc([n.by, n.at ? X.fmt(n.at) : ''].filter(Boolean).join(', ')) + '</small></button>';
		}).join('') + (st.edit === '+' ? '<span class="sd-ed"><textarea rows="3" data-nkey="" placeholder="Only your team sees notes" aria-label="New note"></textarea><button type="button" class="cbm-btn2 sm" data-nsave>Save</button></span>' : '<button type="button" class="sd-add" data-nedit="+">' + ic('edit') + 'Add a note</button>'));
		if (st.facts) L.push(st.facts);
		return '<dl>' + L.join('') + '</dl>' + (d.score ? '<p class="sd-score" title="' + SCORE + '">Email activity score <b class="cbm-chip pp-sc lv-' + esc(d.score.level) + '">' + d.score.score + '</b></p>' : '');
	}
	function mount(box, email, st) {
		var draw = function () { var c = C[email]; if (box.isConnected && c && c.d) { S.fuSide = (S.fuSide || []).filter(function (x) { return x.email !== email; }).concat(c.d.fus); box.innerHTML = html(c.d, st); if (st.edit) { var t = $('textarea', box); if (t) t.focus(); } } };
		box._draw = draw; box._email = email; box._st = st;
		get(email, function (d) { if (!st.edit) draw(); if (st.on) st.on(d); });
	}
	X.app.addEventListener('click', function (e) {
		var b = e.target.closest('[data-sgo]');
		if (b) { var m = b.dataset.sgo.match(/^t\/([^\/]+)\/(.+)$/); location.hash = m ? 't/' + encodeURIComponent(m[1]) + '/' + m[2] : b.dataset.sgo; if (b.closest('.cbm-cw')) X.CW.el.classList.add('min'); return; }
		var box = e.target.closest('.cbm-side'), a; if (!box || !box._draw) return;
		if ((a = e.target.closest('[data-nedit]'))) { box._st.edit = a.dataset.nedit; box._draw(); return; }
		var del = e.target.closest('[data-ndel]'), sv = e.target.closest('[data-nsave]'); if (!del && !sv) return;
		var t = $('textarea', box), txt = t.value.trim(); if (!del && !txt) { toast('Write a note first.'); return; }
		if (del && !confirm('Delete this note?')) return;
		(del || sv).disabled = true;
		(t.dataset.nkey ? post('sidebar/note', { email: box._email, key: t.dataset.nkey, note: del ? '' : txt }) : post('person-note', { email: box._email, note: txt })).then(function () {
			box._st.edit = ''; delete C[box._email]; if (S.pfull) delete S.pfull[box._email]; toast(del ? 'Note deleted.' : 'Note saved.'); again(box._email);
		}).catch(function (er) { (del || sv).disabled = false; toast(er.message); });
	});
	function again(email) { X.app.querySelectorAll('.cbm-side').forEach(function (b) { if (b._draw && (!email || b._email === email)) get(b._email, b._draw); }); }
	X.on('followups', function () { C = {}; again(); });
	X.on('sent', function () { C = {}; });

	/* while reading */
	X.on('panel', function (email, el) {
		var box = $('.cbm-side', el), run = function () { if (el.open && box && !box._draw) mount(box, email, { name: ($('summary b', el) || {}).textContent }); };
		run(); el.addEventListener('toggle', run);
	});

	/* while writing: one line for one to three people; opened or closed is remembered (always closed at first on a phone) */
	function facts(p) {
		var c = p.civi, L = [], add = function (t, h) { L.push('<div><dt>' + t + '</dt><dd>' + h + '</dd></div>'); }; if (!c) return '';
		if (c.phone) add('Phone', esc(c.phone));
		if (c.hebrew) add('Hebrew name', esc(c.hebrew));
		if (c.gifts && c.gifts.n && c.gifts.last) add('Last gift', '$' + Number(c.gifts.last.amount).toLocaleString() + ' <small>' + esc(day(c.gifts.last.date)) + ', ' + esc(c.gifts.last.date.slice(0, 4)) + '</small>');
		if ((c.events || []).length) add('Events', c.events.slice(0, 2).map(function (x) { return '<span class="ln">' + esc(x.title) + '</span>'; }).join(''));
		if ((c.tags || []).concat(c.groups || []).length) add('Groups', esc((c.tags || []).concat(c.groups || []).slice(0, 6).join(', ')));
		return L.join('');
	}
	function line(d) {
		var a = [], due = d.fus.filter(function (x) { return x.state === 'due'; }).length;
		if (d.dates[0] && d.dates[0].days < 15) a.push(d.dates[0].label + (d.dates[0].days ? ' ' + day(d.dates[0].date) : ' today'));
		if (due) a.push(due + ' follow-up' + (due > 1 ? 's' : '') + ' due'); else if (d.fus.length) a.push(d.fus.length + ' follow-up' + (d.fus.length > 1 ? 's' : ''));
		if (d.sent) a.push('last personal email ' + X.fmt(d.sent.at)); if (d.reply) a.push('last reply ' + X.fmt(d.reply.at));
		if (d.notes.length) a.push(d.notes.length + ' note' + (d.notes.length > 1 ? 's' : ''));
		return a.join(' · ') || (d.loading ? 'Looking in Gmail…' : 'Nothing noted yet');
	}
	function strip(cw) {
		var L = X.withCW(cw, X.allAddr) || []; L = L.filter(function (r) { return !r.bad && X.mineList().indexOf(r.email.toLowerCase()) < 0; });
		var el = $('.sd-strip', cw.el), key = L.map(function (r) { return r.email + (r.name || ''); }).join(), row = $('.cbm-savef', cw.el);
		if (!L.length || L.length > 3) { if (el) el.remove(); return; }
		if (el && el.dataset.key === key) return;
		if (!el) {
			el = document.createElement('div'); el.className = 'sd-strip'; row.parentNode.insertBefore(el, row.nextSibling);
			el._open = window.innerWidth > 782 && X.store('cbm_side') === '1'; el._i = 0;
			el.addEventListener('click', function (e) {
				var t = e.target.closest('[data-stab]'); if (t) { el._i = +t.dataset.stab; el._full(); return; }
				if (e.target.closest('.sd-h')) { el._open = !el._open; if (window.innerWidth > 782) X.store('cbm_side', el._open ? '1' : ''); el._full(); }
			});
		}
		el.dataset.key = key; if (el._i >= L.length) el._i = 0;
		el._full = function () {
			var r = L[el._i], email = r.email.toLowerCase(), st = { name: r.name };
			el.innerHTML = '<button type="button" class="sd-h" aria-expanded="' + !!el._open + '">' + ic('person') + '<b>About ' + esc(L.length > 1 && !el._open ? L.length + ' people' : r.name || r.email) + '</b><span class="sum"></span>' + ic('right') + '</button>' +
				(el._open ? (L.length > 1 ? '<div class="sd-tabs">' + L.map(function (x, i) { return '<button type="button" data-stab="' + i + '"' + (i === el._i ? ' class="on"' : '') + '>' + esc(x.name || x.email) + '</button>'; }).join('') + '</div>' : '') + '<div class="cbm-side"><span class="sd-no">Loading…</span></div>' : '');
			if (el._open) {
				mount($('.cbm-side', el), email, st);
				X.personInfo(email).then(function (p) { st.facts = facts(p); var b = $('.cbm-side', el); if (b && b._email === email && !st.edit) b._draw(); }).catch(function () {});
			} else if (L.length === 1) get(email, function (d) { var s = $('.sum', el); if (s) s.textContent = line(d); });
		};
		el._full();
	}
	X.on('recipients', function (cw) { clearTimeout(cw.sdT); cw.sdT = setTimeout(function () { if (cw.el.isConnected) strip(cw); }, 350); });
	X.on('compose', function (cw) { cw.sdT = setTimeout(function () { if (cw.el.isConnected) strip(cw); }, 350); });
})();
