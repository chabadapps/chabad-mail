/* Settings → Sender health (administrators), its short form under Reports, and the kinds of email people can leave. Server: health.php, placement.php, postmaster.php, sup.php, unsub.php */
(function () {
	'use strict';
	var X = window.CBMX; if (!X) return;
	var esc = X.esc, ic = X.ic, $ = X.$, D = null, dlg = null, days = 30, PL = null, SUP = null, timer = null;
	X.P.pulse2 = 'M12 21.35l-1.45-1.32C5.4 15.36 2 12.28 2 8.5 2 5.42 4.42 3 7.5 3c1.74 0 3.41.81 4.5 2.09C13.09 3.81 14.76 3 16.5 3 19.58 3 22 5.42 22 8.5c0 3.78-3.4 6.86-8.55 11.54L12 21.35z';
	var W = { healthy: ['ok', 'Healthy'], attention: ['warn', 'Needs attention'], nodata: ['gray', 'Insufficient data'], config: ['bad', 'Configuration issue'] };
	function admin() { return !!(X.S.boot && X.S.boot.admin); }
	function chip(s) { return '<span class="cbm-chip ' + W[s][0] + '">' + W[s][1] + '</span>'; }
	function btn(a, t, more) { return '<button type="button" class="cbm-btn2 sm" data-h="' + a + '"' + (more || '') + '>' + t + '</button>'; }
	function at(s) { return s ? X.fmt(typeof s === 'number' ? new Date(s * 1000).toISOString() : s, 1) : ''; }

	X.on('settings', function (sec, h) {
		if (sec !== 'sending' || !admin()) return;
		return h.row('Sender health', 'Is your email signed and trusted, does tracking work, and where do test copies land', '<button type="button" class="cbm-btn2 sm" data-health>' + ic('pulse2') + 'Open</button>') +
			h.row('Kinds of email', 'Let people on your mailing lists leave only some kinds, such as fundraising', '<button type="button" class="cbm-btn2 sm" data-kinds>Edit</button>');
	});
	X.on('settingsOpen', function (d) { d.addEventListener('click', function (e) { if (e.target.closest('[data-health]')) { d.remove(); open(); } if (e.target.closest('[data-kinds]')) { d.remove(); kinds(); } }); });

	/* ---------- under Reports ---------- */
	X.on('reports', function (d, main) {
		var el = $('.cbm-rep', main); if (!el) return;
		if (!el || !admin()) return;
		var b = document.createElement('div'); b.className = 'cbm-hrep'; el.appendChild(b);
		X.api('health').then(function (d) {
			var n = d.actions.length;
			b.innerHTML = '<h2>Sender health</h2><div class="cbm-hcards">' + d.cards.filter(function (c) { return ['auth', 'sent', 'bounce', 'spam', 'track'].indexOf(c.id) > -1; }).map(card).join('') + '</div>' +
				(n ? '<ul class="cbm-hacts">' + d.actions.slice(0, 3).map(action).join('') + '</ul>' : '') + btn('open', n > 3 ? 'See all ' + n + ' recommendations' : 'Open sender health');
			b.addEventListener('click', function (e) { var c = e.target.closest('[data-go],[data-h]'); if (c) open(c.dataset.go); });
		}).catch(function () { b.remove(); });
	});
	function card(c) { return '<button type="button" class="cbm-tile ' + c.state + '" data-go="' + c.id + '"><span>' + esc(c.title) + '</span><b>' + esc(c.big) + '</b><small>' + esc(c.text) + '</small>' + chip(c.state) + '</button>'; }
	function action(a) { return '<li>' + chip(a.state) + '<div><b>' + esc(a.title) + '</b><small>' + esc(a.text) + '</small></div>' + (a.go ? btn('go', 'Show', ' data-go="' + a.go + '"') : '') + '</li>'; }

	/* ---------- the dialog ---------- */
	function open(go) {
		if (dlg) dlg.close();
		PL = SUP = null; D = null;
		dlg = X.dialog('Sender health', '<button type="button" class="cbm-icon cbm-setx" data-x title="Close" aria-label="Close">' + ic('close') + '</button><h2>' + ic('pulse2') + 'Sender health</h2><div class="cbm-hl"><p class="cbm-ckwait">Loading…</p></div>', 'cbm-hldlg');
		dlg.addEventListener('click', click); dlg.addEventListener('change', change); dlg.addEventListener('submit', submit);
		load(go);
	}
	function load(go) {
		var box = dlg;
		return X.api('health?days=' + days).then(function (d) { if (dlg !== box) return; D = d; draw(go); }).catch(function (e) { $('.cbm-hl', box).innerHTML = '<p>' + esc(e.message) + '</p>'; });
	}
	function sec(id, title, html, state) { return '<details class="cbm-hsec" data-sec="' + id + '"><summary><b>' + title + '</b>' + (state ? chip(state) : '') + '</summary><div class="in">' + html + '</div></details>'; }
	function rows(l) {
		return '<ul class="cbm-hrows">' + l.map(function (r) {
			return '<li><i class="d ' + r.state + '" title="' + W[r.state][1] + '"></i><div><b>' + esc(r.title) + '</b>' + (r.text ? '<small>' + esc(r.text) + '</small>' : '') + (r.dns ? dns(r.dns) : '') + '</div></li>';
		}).join('') + '</ul>';
	}
	function dns(d) { return '<div class="cbm-hdns"><span>' + (d.was ? 'Change the ' : 'Add this ') + esc(d.type) + ' record at your domain company' + (d.was ? ' to' : '') + ':</span><dl><dt>Name</dt><dd>' + esc(d.host) + '</dd><dt>Value</dt><dd><code>' + esc(d.value) + '</code>' + btn('copy', 'Copy', ' data-v="' + esc(d.value) + '"') + '</dd></dl></div>'; }

	function draw(go) {
		var openS = {}; dlg.querySelectorAll('details[open][data-sec]').forEach(function (x) { openS[x.dataset.sec] = 1; });
		var c = {}; D.cards.forEach(function (x) { c[x.id] = x; });
		var top = $('.cbm-hl', dlg), y = dlg.firstChild.scrollTop;
		top.innerHTML = '<div class="cbm-hbar"><span class="cbm-seg">' + [30, 90].map(function (n) { return '<button type="button" data-days="' + n + '" class="' + (n === days ? 'on' : '') + '">' + n + ' days</button>'; }).join('') + '</span><span class="sp"></span>' + btn('all', D.at ? 'Check now' : 'Run the first check') + '</div>' +
			'<div class="cbm-hcards">' + D.cards.map(card).join('') + '</div>' +
			'<h3>What to do</h3>' + (D.actions.length ? '<ul class="cbm-hacts">' + D.actions.map(action).join('') + '</ul>' : '<p>' + (D.at ? 'Nothing needs your attention.' : 'Run the first check to see how your addresses are set up.') + '</p>') +
			'<h3>Details</h3>' +
			sec('auth', 'From addresses', D.addr.map(address).join('') || '<p>There are no From addresses yet.</p>', c.auth.state) +
			sec('pm', 'Google Postmaster Tools', postmaster(), c.pm.state) +
			sec('prov', 'Sending services compared', providers(), c.prov.state) +
			sec('sup', 'Addresses that should not get email', '<div class="cbm-hsup">Loading…</div>') +
			sec('place', 'Inbox test', '<div class="cbm-hplace">Loading…</div>', c.place.state) +
			sec('track', 'Tracking addresses', tracking(), c.track.state) +
			'<div class="cbm-setrow"><div><b>Tell me when something breaks</b><small>One email to the administrator when something that worked stops working. It waits during the Shabbat, Yom Tov and quiet times in Settings.</small></div><label class="cbm-tg"><input type="checkbox" data-mail' + (D.mail ? ' checked' : '') + '><span></span></label></div>' +
			'<p class="small">Everything is looked at once a day.' + (D.at ? ' Last look: ' + esc(at(D.at)) + '.' : '') + ' These are facts from records, reports and test copies. Nobody can promise where an email will land.</p><div class="row"><button type="button" class="cbm-send" data-x>Done</button></div>';
		Object.keys(openS).forEach(show); if (go) show({ sent: 'prov', bounce: 'sup', spam: 'sup', unsub: 'prov' }[go] || go, true); else dlg.firstChild.scrollTop = y;
	}
	function show(id, scroll) {
		var s = $('[data-sec="' + id + '"]', dlg); if (!s) return; s.open = true; fill(id);
		if (scroll === true) s.scrollIntoView({ block: 'start', behavior: 'smooth' });
	}
	function fill(id) { if (id === 'sup') supDraw(); if (id === 'place') placeDraw(); }

	function address(a) {
		return '<div class="cbm-hadr"><div class="h"><div><b>' + esc(a.email) + '</b><small>Sends through ' + esc(a.route) + '</small></div>' + chip(a.state) + '</div>' + (a.rows.length ? rows(a.rows) : '<p>Not looked at yet.</p>') +
			'<div class="b">' + btn('run', 'Look again', ' data-e="' + esc(a.email) + '"') + (a.kind === 'gmail' ? '' : btn('test', 'Send a test copy', ' data-e="' + esc(a.email) + '" title="A real email to another mailbox of yours, to see if it is signed and verified"')) + '<small>' + (a.proof ? 'Proven with a real copy on ' + esc(at(a.proof.at)) : a.at && a.kind !== 'gmail' ? 'Not proven with a real copy yet' : '') + '</small></div></div>';
	}
	function tracking() {
		return D.bases.map(function (b) { return '<div class="cbm-hadr"><div class="h"><div><b>' + esc(b.host) + '</b><small>For ' + esc(b['for'].join(', ')) + '</small></div>' + chip(b.state) + '</div>' + (b.rows.length ? rows(b.rows) : '<p>Not looked at yet.</p>') + '<div class="b">' + btn('run', 'Look again', ' data-b="' + esc(b.base) + '"') + '</div></div>'; }).join('') +
			(D.hook ? rows([{ state: D.hook[0], title: D.hook[1], text: D.hook[2] + (D.hook[3] ? ' Last report: ' + at(D.hook[3]) + '.' : '') }]) : '') + (D.jobs.length ? rows(D.jobs.map(function (j) { return { state: j[0], title: j[1], text: j[2] }; })) : '');
	}
	function pct(n, d) { return d ? (Math.round(1000 * n / d) / 10) + '%' : '–'; }
	function providers() {
		var s = D.stats; if (!s.by.length) return '<p>Nothing was sent in this time.</p>';
		return '<div class="cbm-hscroll"><table class="cbm-htab"><thead><tr><th>Service</th><th>Sent</th><th>Delivered</th><th>Bounced</th><th>Delayed</th><th>Complaints</th><th>Unsubscribed</th><th>Not sent</th></tr></thead><tbody>' + s.by.map(function (p) {
			var pl = p.places || {}, all = 0, ks = Object.keys(pl); ks.forEach(function (k) { all += pl[k]; });
			return '<tr><td>' + esc(p.name) + (all ? '<small>Inbox tests: ' + (all - (pl.spam || 0) - (pl.notfound || 0)) + ' of ' + all + ' not in spam</small>' : '') + '</td><td>' + p.sent + '</td><td>' + (p.reports ? pct(p.ok + p.spam, p.sent) : '<small>not reported</small>') + '</td><td>' + p.hard + (p.sent > 49 ? ' <small>' + pct(p.hard, p.sent) + '</small>' : '') + '</td><td>' + p.soft + '</td><td>' + (p.reports ? p.spam : '<small>not reported</small>') + '</td><td>' + p.unsub + '</td><td>' + p.failed + '</td></tr>';
		}).join('') + '</tbody></table></div><p class="small">Your own numbers from the last ' + s.days + ' days. ' + (s.by.some(function (p) { return p.sent < 50; }) ? 'With fewer than 50 emails there is not enough to compare. ' : '') + 'Different services also send to different people, so a lower number does not prove that a service is worse.</p>';
	}

	/* ---------- Google Postmaster Tools ---------- */
	function postmaster() {
		var p = D.pm;
		if (!p.on) return '<p>Free numbers from Google about your domain: spam reports, authentication and whether you meet Google’s rules for senders. Google shows them only when enough of your email goes to Gmail users.</p>' + (p.key ? '<ol><li>Add your domain at <a href="https://postmaster.google.com/" target="_blank" rel="noopener">postmaster.google.com</a>.</li><li>In your Google Cloud project, switch on “Gmail Postmaster Tools API”.</li><li>Connect with the same Google account. Only reading these numbers is asked for.</li></ol><p><a class="cbm-btn2 sm" href="' + esc(p.connect || '#') + '">Connect</a></p>' : '<p>It needs your Google sign-in key first (Settings page of Chabad Mail, Google).</p>');
		return (p.domains.length ? p.domains.map(function (d) {
			var sp = (d.days || []).filter(function (x) { return x.spam !== undefined; });
			return '<div class="cbm-hadr"><div class="h"><div><b>' + esc(d.domain) + '</b><small>' + esc(d.text) + '</small></div>' + chip(d.status) + '</div>' + (d.rules.length ? '<div class="cbm-hrules">' + d.rules.map(function (r) { return '<span class="cbm-chip ' + (r[1] || 'gray') + '">' + esc(r[0]) + (r[1] === 'bad' ? ': needs work' : r[1] ? '' : ': unknown') + '</span>'; }).join('') + '</div>' : '') +
				(sp.length ? '<details class="cbm-tab"><summary>Spam reports by day</summary><table class="cbm-htab"><thead><tr><th>Day</th><th>Spam reports</th><th>DMARC passed</th></tr></thead><tbody>' + sp.slice().reverse().map(function (x) { return '<tr><td>' + esc(x.d) + '</td><td>' + (Math.round(x.spam * 10000) / 100) + '%</td><td>' + (x.dmarc === undefined ? '–' : pct(x.dmarc, 1)) + '</td></tr>'; }).join('') + '</tbody></table></details>' : '') + '</div>';
		}).join('') : '<p>Connected. The first numbers come within a day.</p>') + '<p class="small">Google’s current service no longer gives a “reputation” grade for a domain, so none is shown here.</p><div class="b">' + btn('pm', 'Read again') + btn('pmoff', 'Disconnect') + '</div>';
	}

	/* ---------- suppressed addresses ---------- */
	function supDraw(q, off) {
		var b = $('.cbm-hsup', dlg); if (!b) return;
		if (SUP && q === undefined && off === undefined) { b.innerHTML = supHtml(); return; }
		q = q === undefined ? (SUP ? SUP.q : '') : q;
		X.api('suppressed?q=' + encodeURIComponent(q) + '&off=' + (off || 0)).then(function (d) { SUP = { q: q, off: off || 0, items: off ? SUP.items.concat(d.items) : d.items, total: d.total, more: d.more }; b.innerHTML = supHtml(); if (q) { var i = $('input[type=search]', b); i.focus(); i.setSelectionRange(q.length, q.length); } }).catch(function (e) { b.textContent = e.message; });
	}
	function supHtml() {
		var rep = D.stats.repeat;
		return (rep.length ? '<h4>Keeps bouncing</h4><ul class="cbm-hlist">' + rep.map(function (r) { return '<li><span>' + esc(r.email) + '<small>Delayed ' + r.n + ' times, never delivered</small></span>' + btn('supadd', 'Stop sending', ' data-e="' + esc(r.email) + '"') + '</li>'; }).join('') + '</ul>' : '') +
			'<p>Chabad Mail does not send to these. Addresses are added by themselves after a final bounce or a spam complaint.</p><form data-f="sup"><input type="search" data-supq placeholder="Search" aria-label="Search" value="' + esc(SUP.q) + '"><input type="email" name="email" placeholder="Add an address" aria-label="Add an address"><button type="submit" class="cbm-btn2 sm">Add</button></form>' +
			(SUP.items.length ? '<ul class="cbm-hlist">' + SUP.items.map(function (r) { return '<li><span>' + esc(r.email) + '<small>' + esc({ 'hard bounce': 'Address does not exist', 'spam complaint': 'Marked an email as spam', 'added by hand': 'Added by hand' }[r.why || r.reason] || r.why || r.reason || '') + (r.at ? ', ' + esc(at(r.at)) : '') + (r.note ? ': ' + esc(r.note) : '') + '</small></span>' + btn('supdel', 'Allow again', ' data-e="' + esc(r.email) + '" data-r="' + esc(r.kind) + '"') + '</li>'; }).join('') + '</ul>' + (SUP.more ? btn('supmore', 'Show more') : '') : '<p>' + (SUP.q ? 'Nothing found.' : 'The list is empty.') + '</p>');
	}

	/* ---------- inbox test ---------- */
	function placeDraw(d) {
		var b = $('.cbm-hplace', dlg); if (!b) return;
		if (!d && !PL) { X.api('placement').then(function (x) { PL = x; placeDraw(x); }).catch(function (e) { b.textContent = e.message; }); return; }
		if (d) PL = d;
		b.innerHTML = '<p>Sends a real copy to mailboxes of your own and looks where it arrived. To test an email you are writing, open it and press ' + ic('check') + ' (Check before sending), then “Inbox test”.</p>' + seeds(false) + '<h4>Past tests</h4>' + history(PL.rows) + '<p class="small">A result is about that copy in that mailbox. Gmail sorts email for each person differently, so other people may see it elsewhere.</p>';
	}
	function seeds(pick) {
		var L = PL.seeds;
		return '<h4>Your test mailboxes</h4>' + (L.length ? '<ul class="cbm-hlist">' + L.map(function (s) {
			var how = s.kind === 'gmail' ? 'Connected account' : s.kind === 'imap' ? 'Looked at by itself' : s.ok ? 'You look yourself' : 'Type the code that was sent there';
			return '<li><label><input type="checkbox" data-seed="' + s.id + '"' + (s.on && s.ok ? ' checked' : '') + (s.ok ? '' : ' disabled') + '><span>' + esc(s.email) + '<small>' + esc(s.provider) + '. ' + how + '</small></span></label>' + (s.ok ? '' : '<form data-f="code" data-id="' + s.id + '"><input name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="6" placeholder="Code" aria-label="Code"><button type="submit" class="cbm-btn2 sm">Confirm</button></form>') + (s.kind === 'gmail' ? '' : '<button type="button" class="cbm-icon" data-h="seeddel" data-id="' + s.id + '" title="Remove" aria-label="Remove">' + ic('close') + '</button>') + '</li>';
		}).join('') + '</ul>' : '<p>None yet.</p>') +
			'<details class="cbm-tab"><summary>Add a mailbox</summary><form data-f="seed" class="cbm-hform"><label>Email address<input type="email" name="email" required></label><label>App password (Yahoo, iCloud, AOL or your own mail server)<input type="password" name="pass" autocomplete="off"></label><label>Incoming mail server, if it is not one of these<input name="host" placeholder="imap.example.org" autocapitalize="off"></label>' +
			'<p class="small">With an app password the result comes by itself; the password is stored encrypted and only used to look for test copies. Leave it empty for Outlook.com and others: a code is sent there, and after each test you say where the copy was.</p><label class="ck"><input type="checkbox" name="mine" required><span>This is my own mailbox</span></label><button type="submit" class="cbm-btn2 sm">Add</button><span class="msg" role="status"></span></form></details>';
	}
	function result(r) {
		var bad = r.place === 'spam' || r.place === 'notfound', a = r.auth;
		return '<li><span>' + esc(r.email) + '<small>' + esc([r.provider, r.variant, r.note].filter(Boolean).join('. ')) + (a ? '. SPF ' + esc(a.spf || '?') + ', DKIM ' + esc(a.dkim || '?') + ', DMARC ' + esc(a.dmarc || '?') : '') + '</small></span>' +
			(r.word ? '<span class="cbm-chip ' + (bad ? 'bad' : r.place === 'unknown' ? 'gray' : 'ok') + '">' + esc(r.word) + '</span>' : r.status === 'failed' ? '<span class="cbm-chip bad">Not sent</span>' : r.status === 'waiting' ? '<span class="cbm-chip gray">Looking…</span>' : '') +
			(r.status === 'hand' ? '<select data-mark="' + r.id + '" aria-label="Where is it?"><option value="">Where is it?</option>' + ['inbox', 'primary', 'promotions', 'spam', 'other', 'notfound'].map(function (k) { return '<option value="' + k + '">' + esc(PL.places[k]) + '</option>'; }).join('') + '</select>' : '') + '</li>';
	}
	function history(L) {
		var runs = [], by = {}; L.forEach(function (r) { if (!by[r.run]) { by[r.run] = []; runs.push(r.run); } by[r.run].push(r); });
		return runs.length ? runs.slice(0, 15).map(function (k, i) { var g = by[k], f = g[0]; return '<details class="cbm-hrun"' + (i ? '' : ' open') + '><summary><b>' + esc(f.subject || '(no subject)') + '</b><small>' + esc(at(f.at)) + ', from ' + esc(f.from) + ' through ' + esc(f.route) + '</small></summary><ul class="cbm-hlist">' + g.map(result).join('') + '</ul></details>'; }).join('') : '<p>No tests yet.</p>';
	}
	/** From the compose window: s = what is written there. */
	function place(s) {
		clearTimeout(timer);
		var d = X.dialog('Inbox test', '<button type="button" class="cbm-icon cbm-setx" data-x title="Close" aria-label="Close">' + ic('close') + '</button><h2>Inbox test</h2><div class="cbm-hl"><p class="cbm-ckwait">Loading…</p></div>', 'cbm-hldlg'), b = $('.cbm-hl', d);
		if (dlg) dlg.close(); dlg = d;
		d.addEventListener('click', click); d.addEventListener('submit', submit); d.addEventListener('change', change);
		var form = d._form = function () {
			b.innerHTML = '<p>Sends this email, exactly the way it would really go out, to your own mailboxes and shows where it landed.</p>' + seeds(true) + '<h4>Compare versions</h4><ul class="cbm-hlist">' + Object.keys(PL.variants).map(function (k, i) { return '<li><label><input type="checkbox" data-var="' + k + '"' + (i ? '' : ' checked') + '><span>' + esc(PL.variants[k]) + '</span></label></li>'; }).join('') + '</ul>' +
				'<p class="small">Names are filled in with your default greeting, and tracked links in the test open your home page.' + (JSON.parse(s.files || '[]').length ? ' Attachments are included once the draft is saved.' : '') + ' One version of each is enough; many copies of the same email look odd to filters.</p><div class="row"><span class="msg" role="status"></span><button type="button" class="cbm-send" data-start>Send test copies</button></div>';
		};
		X.api('placement?run=none').then(function (x) { PL = x; form(); }).catch(function (e) { b.innerHTML = '<p>' + esc(e.message) + '</p>'; });
		d.addEventListener('click', function (e) {
			var g = e.target.closest('[data-start]'); if (!g) return;
			var pick = function (a) { return Array.prototype.filter.call(d.querySelectorAll('[data-' + a + ']'), function (x) { return x.checked; }).map(function (x) { return x.dataset[a]; }); };
			g.disabled = true; $('.row .msg', d).textContent = 'Sending…';
			X.post('placement/start', Object.assign({}, s, { seeds: JSON.stringify(pick('seed')), variants: JSON.stringify(pick('var')) })).then(function (r) { follow(d, b, r, 0); }).catch(function (er) { g.disabled = false; $('.row .msg', d).textContent = er.message; });
		});
	}
	function follow(d, b, r, n) {
		if (!d.isConnected) return;
		var run = r.run, wait = r.rows.some(function (x) { return x.status === 'waiting'; });
		b.innerHTML = '<ul class="cbm-hlist">' + r.rows.map(result).join('') + '</ul>' + (wait ? '<p class="small">' + (n > 11 ? 'It takes longer than usual. The search goes on by itself for an hour; see Settings → Sender health → Inbox test.' : 'Looking in your mailboxes. This usually takes under a minute.') + '</p>' : '') + '<p class="small">A result is about that copy in that mailbox. Gmail sorts email for each person differently.</p><div class="row"><button type="button" class="cbm-send" data-x>Done</button></div>';
		if (wait && n < 12) timer = setTimeout(function () { if (d.isConnected) X.post('placement/check', { run: run }).then(function (x) { follow(d, b, { run: run, rows: x.rows }, n + 1); }).catch(function () { follow(d, b, r, n + 1); }); }, n < 3 ? 4000 : 10000);
	}

	/* ---------- actions ---------- */
	function busy(b, t) { b.disabled = true; b.textContent = t; }
	function click(e) {
		var c = e.target.closest('[data-go]'), b = e.target.closest('[data-h]'), n = e.target.closest('[data-days]'), box = dlg;
		var bad = function (er) { X.toast(er.message); if (b) { b.disabled = false; b.textContent = b.dataset.t || 'Try again'; } };
		if (n) { days = +n.dataset.days; load(); return; }
		if (c) { show({ sent: 'prov', bounce: 'sup', spam: 'sup', unsub: 'prov' }[c.dataset.go] || c.dataset.go, true); return; }
		var s = e.target.closest('summary'); if (s && s.parentNode.dataset.sec && !s.parentNode.open) fill(s.parentNode.dataset.sec);
		if (!b) return;
		var h = b.dataset.h; b.dataset.t = b.textContent;
		if (h === 'copy') { (navigator.clipboard ? navigator.clipboard.writeText(b.dataset.v) : Promise.reject()).then(function () { X.toast('Copied.'); }, function () { X.toast('Select the text and copy it.'); }); }
		else if (h === 'run') { busy(b, 'Looking…'); X.post('health/run', { email: b.dataset.e || '', base: b.dataset.b || '' }).then(function () { return load(); }).catch(bad); }
		else if (h === 'all') { // one after the other, so nothing waits long
			var q = D.addr.map(function (a) { return { email: a.email }; }).concat(D.bases.map(function (x) { return { base: x.base }; })), i = 0; busy(b, 'Checking…');
			(function next() { if (dlg !== box || !box.isConnected) return; if (i >= q.length) { load(); return; } b.textContent = 'Checking ' + (i + 1) + ' of ' + q.length + '…'; X.post('health/run', q[i++]).then(next, next); })();
		}
		else if (h === 'test') {
			busy(b, 'Sending…');
			X.post('health/test', { email: b.dataset.e }).then(function (r) {
				var k = 0, em = b.dataset.e; if (r.rows[0].status === 'failed') throw new Error(r.rows[0].note);
				b.textContent = 'Waiting for it…';
				(function look() {
					setTimeout(function () {
						if (!box.isConnected) return;
						X.post('placement/check', { run: r.run }).then(function (x) {
							if (x.rows[0].status === 'waiting' && ++k < 12) return look();
							if (x.rows[0].status === 'waiting') X.toast('It has not arrived yet. Look again in some minutes.');
							return X.post('health/run', { email: em }).then(function () { return load(); });
						}).catch(bad);
					}, k ? 6000 : 3000);
				})();
			}).catch(bad);
		}
		else if (h === 'pm') { busy(b, 'Reading…'); X.post('postmaster', {}).then(function () { return load(); }).catch(bad); }
		else if (h === 'pmoff') { if (confirm('Disconnect Google Postmaster Tools? The numbers shown here are deleted; nothing changes at Google.')) X.post('postmaster', { 'do': 'off' }).then(function () { return load(); }).catch(bad); }
		else if (h === 'supmore') supDraw(SUP.q, SUP.items.length);
		else if (h === 'supadd') { busy(b, 'Adding…'); X.post('suppressed', { email: b.dataset.e, note: 'Kept bouncing' }).then(function () { SUP = null; return load(); }).catch(bad); }
		else if (h === 'supdel') {
			if (!confirm(b.dataset.r === 'complaint' ? b.dataset.e + ' reported your email as spam. Only allow it again if they asked you to. Continue?' : 'Allow email to ' + b.dataset.e + ' again? If it bounces once more, it comes back to this list.')) return;
			X.post('suppressed', { email: b.dataset.e, 'do': 'remove' }).then(function () { SUP = null; return load(); }).catch(bad);
		}
		else if (h === 'seeddel') { if (confirm('Remove this test mailbox?')) seed({ 'do': 'remove', id: b.dataset.id }).catch(bad); }
	}
	function seed(p) { return X.post('placement/seed', p).then(function (r) { PL.seeds = r.seeds; if (dlg._form) dlg._form(); else placeDraw(); }); }
	var sT;
	function change(e) {
		var t = e.target;
		if (t.dataset.mail !== undefined) X.post('health/mail', { on: t.checked ? 1 : 0 }).then(function () { X.toast('Saved.'); }).catch(function (er) { t.checked = !t.checked; X.toast(er.message); });
		if (t.dataset.seed && !dlg._form) X.post('placement/seed', { 'do': 'on', id: t.dataset.seed, on: t.checked ? 1 : 0 }).then(function (r) { PL.seeds = r.seeds; }).catch(function (er) { t.checked = !t.checked; X.toast(er.message); });
		else if (t.dataset.seed) X.post('placement/seed', { 'do': 'on', id: t.dataset.seed, on: t.checked ? 1 : 0 }).catch(function () {}); // remembered for the next test
		if (t.dataset.mark && t.value) X.post('placement/mark', { id: t.dataset.mark, place: t.value }).then(function () { X.toast('Saved.'); var p = t.closest('li'); t.outerHTML = '<span class="cbm-chip ' + (t.value === 'spam' || t.value === 'notfound' ? 'bad' : 'ok') + '">' + esc(PL.places[t.value]) + '</span>'; if (p && D) load(); }).catch(function (er) { X.toast(er.message); });
		if (t.dataset.supq !== undefined) { clearTimeout(sT); supDraw(t.value.trim(), 0); }
	}
	function submit(e) {
		var f = e.target, k = f.dataset.f; if (!k) return; e.preventDefault();
		if (k === 'sup') { var m = f.elements.email.value.trim(); if (!m) { supDraw($('[data-supq]', f).value.trim(), 0); return; } X.post('suppressed', { email: m }).then(function () { SUP = null; X.toast('Added.'); return load(); }).catch(function (er) { X.toast(er.message); }); }
		if (k === 'code') seed({ 'do': 'code', id: f.dataset.id, code: f.elements.code.value }).then(function () { X.toast('Confirmed.'); }).catch(function (er) { X.toast(er.message); });
		if (k === 'seed') {
			var s = $('.msg', f), b = $('button', f); b.disabled = true; s.textContent = f.elements.pass.value ? 'Signing in…' : 'Sending a code…';
			seed({ 'do': 'add', email: f.elements.email.value, pass: f.elements.pass.value, host: f.elements.host.value.trim(), mine: f.elements.mine.checked ? 1 : 0 }).catch(function (er) { b.disabled = false; s.textContent = er.message; });
		}
	}

	/* ---------- kinds of email ---------- */
	function kinds() {
		var d = X.dialog('Kinds of email', '<button type="button" class="cbm-icon cbm-setx" data-x title="Close" aria-label="Close">' + ic('close') + '</button><h2>Kinds of email</h2><div class="cbm-hl"><p class="cbm-ckwait">Loading…</p></div>', 'cbm-hldlg'), b = $('.cbm-hl', d), K = null;
		var row = function (x) { return '<li data-id="' + esc(x.id || '') + '"><input type="text" maxlength="60" value="' + esc(x.label) + '" aria-label="Name"><small>' + (K.left[x.id] ? K.left[x.id] + ' left' : '') + '</small><button type="button" class="cbm-icon" data-del title="Remove" aria-label="Remove">' + ic('close') + '</button></li>'; };
		var draw = function () {
			b.innerHTML = '<p>When this is on, a mailing-list email can be marked with a kind (gear button in the message). The unsubscribe page then also lets people leave only that kind. “Unsubscribe from everything” always stays the first button.</p><div class="cbm-setrow"><div><b>Let people choose kinds</b></div><label class="cbm-tg"><input type="checkbox" data-on' + (K.on ? ' checked' : '') + '><span></span></label></div>' +
				'<ul class="cbm-hlist cbm-hkinds">' + K.items.map(row).join('') + '</ul><button type="button" class="cbm-btn2 sm" data-new>Add a kind</button><div class="row"><span class="msg" role="status"></span><button type="button" class="cbm-send" data-save>Save</button></div>';
		};
		X.api('cats').then(function (r) { K = r; draw(); }).catch(function (e) { b.innerHTML = '<p>' + esc(e.message) + '</p>'; });
		d.addEventListener('click', function (e) {
			if (e.target.closest('[data-new]')) { $('.cbm-hkinds', d).insertAdjacentHTML('beforeend', row({ id: '', label: '' })); $('.cbm-hkinds li:last-child input', d).focus(); }
			var x = e.target.closest('[data-del]'); if (x) x.closest('li').remove();
			if (e.target.closest('[data-save]')) X.post('cats', { on: $('[data-on]', d).checked ? 1 : 0, items: Array.prototype.map.call(d.querySelectorAll('.cbm-hkinds li'), function (l) { return { id: l.dataset.id, label: $('input', l).value }; }) }).then(function (r) { X.S.boot.cats = r.on ? r.items : []; X.toast('Saved.'); d.close(); }).catch(function (er) { $('.msg', d).textContent = er.message; });
		});
	}

	window.CBMHealth = { open: open, place: place };
})();
