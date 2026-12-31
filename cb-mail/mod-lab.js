/* Settings → Reading: when tracking is final, how long network details stay, and the Tracking tests dialog (administrators; lab.php) */
(function () {
	'use strict';
	var X = window.CBMX; if (!X) return;
	var esc = X.esc, ic = X.ic, D = null, tab = 'tests', dlg = null, busy = false, pre = null;
	X.P.lab = 'M19.8 18.4 14 10.67V6.5l1.35-1.69c.26-.33.03-.81-.39-.81H9.04c-.42 0-.65.48-.39.81L10 6.5v4.17L4.2 18.4c-.49.66-.02 1.6.8 1.6h14c.82 0 1.29-.94.8-1.6z';
	function admin() { return !!(X.S.boot && X.S.boot.admin); }

	X.on('settings', function (sec, h) {
		if (sec !== 'reading' || !admin()) return;
		var st = h.st;
		return h.row('Check opens and clicks for', 'New activity shows right away. After this time it is judged once more, counted for good, and your phone is notified.', '<select data-s="track_verify">' + [[30, '30 seconds'], [60, '1 minute'], [90, '1½ minutes'], [120, '2 minutes']].map(function (o) { return h.opt(o[0], o[1], st.track_verify); }).join('') + '</select>') +
			h.row('Keep network details', 'Internet addresses and approximate places of opens and clicks. The results themselves always stay.', '<select data-s="track_keep">' + [[0, 'Always'], [24, '2 years'], [12, '1 year'], [6, '6 months'], [3, '3 months'], [1, '1 month']].map(function (o) { return h.opt(o[0], o[1], st.track_keep); }).join('') + '</select>') +
			h.row('Tracking tests', 'See how accurate tracking is with your own accounts, and use new rules on old activity', '<button type="button" class="cbm-btn2 sm" data-lab>' + ic('lab') + 'Open</button>');
	});
	X.on('settingsOpen', function (d) {
		d.addEventListener('click', function (e) { if (e.target.closest('[data-lab]')) { d.remove(); open(); } });
		var k = d.querySelector('[data-s="track_keep"]'); if (!k) return;
		var was = k.value;
		k.addEventListener('change', function (e) { // older details are deleted for good
			if (+k.value && !confirm('Internet addresses and places older than ' + k.options[k.selectedIndex].text + ' will be deleted and can’t be brought back. Continue?')) { k.value = was; e.stopPropagation(); } else was = k.value;
		});
	});

	function open() {
		D = null; pre = null; tab = 'tests';
		dlg = X.dialog('Tracking tests', '<button type="button" class="cbm-icon cbm-setx" data-x title="Close" aria-label="Close">' + ic('close') + '</button><h2>' + ic('lab') + 'Tracking tests</h2><div class="cbm-seg" role="tablist">' +
			[['tests', 'Tests'], ['results', 'Results'], ['rules', 'Rules']].map(function (t) { return '<button type="button" role="tab" data-tab="' + t[0] + '">' + t[1] + '</button>'; }).join('') + '</div><div class="cbm-lab"><p class="small">Loading…</p></div>', 'cbm-setdlg cbm-labdlg');
		dlg.addEventListener('click', click);
		dlg.addEventListener('change', function (e) { var b = e.target.closest('[data-act]'); if (b) record(b); });
		dlg.addEventListener('keydown', function (e) { if (e.key !== 'Enter' || e.target.tagName !== 'INPUT') return; var b = e.target.closest('.cbm-labf'); b = b && b.querySelector('[data-go]'); if (b) { e.preventDefault(); b.click(); } });
		load();
	}
	function load() { X.api('lab').then(set).catch(function (e) { body('<p>' + esc(e.message) + '</p>'); }); }
	function set(d) { D = d; draw(); }
	function body(h) { var b = dlg && dlg.querySelector('.cbm-lab'); if (b) b.innerHTML = h; }
	function draw() {
		if (!dlg || !D) return;
		dlg.querySelectorAll('[data-tab]').forEach(function (b) { var on = b.dataset.tab === tab; b.classList.toggle('on', on); b.setAttribute('aria-selected', on); });
		body(tab === 'tests' ? tests() : tab === 'results' ? results() : rules());
	}
	function call(path, data, btn) {
		if (busy) return Promise.reject(new Error('Please wait a moment.'));
		busy = true; if (btn) btn.disabled = true;
		return X.post(path, data).then(function (r) { busy = false; return r; }, function (e) { busy = false; if (btn) btn.disabled = false; throw e; });
	}
	function say(e) { X.toast(e.message); }

	/* ---- tests ---- */
	var SEEN = { human: 'likely', unsure: 'not sure', none: 'nothing seen' };
	function tests() {
		var ok = D.addresses.filter(function (a) { return a.ok; }), wait = D.addresses.filter(function (a) { return !a.ok; });
		var h = '<p class="small">Send a test to your own account, open it, click or leave it alone, then write down what you really did. Tests never count in your lists, reports, scores or notifications.</p>';
		h += '<div class="cbm-setsec">Test accounts</div><div class="cbm-labacc">' + ok.map(function (a) { return '<span class="cbm-chip ok">' + esc(a.email) + '<button type="button" data-rm="' + esc(a.email) + '" title="Remove" aria-label="Remove ' + esc(a.email) + '">×</button></span>'; }).join('') + '</div>';
		wait.forEach(function (a) { h += '<div class="cbm-labf" data-e="' + esc(a.email) + '"><span>Code sent to <b>' + esc(a.email) + '</b></span><input type="text" inputmode="numeric" maxlength="7" placeholder="6-digit code" aria-label="Code"><button type="button" class="cbm-btn2 sm" data-go="confirm">Confirm</button><button type="button" class="cbm-btn2 sm" data-rm="' + esc(a.email) + '">Cancel</button></div>'; });
		h += '<div class="cbm-labf"><input type="email" id="cbm-labnew" placeholder="Add an account, like you@gmail.com" aria-label="Test account"><button type="button" class="cbm-btn2 sm" data-go="add">Send code</button><label class="small"><input type="checkbox" id="cbm-labagree"> This is my own account, or its owner agreed</label></div>';
		if (ok.length) {
			h += '<div class="cbm-setsec">New test</div><div class="cbm-labf"><select id="cbm-labenv" aria-label="Where it will be read">' + Object.keys(D.envs).map(function (k) { return '<option value="' + k + '">' + esc(D.envs[k]) + '</option>'; }).join('') + '</select><select id="cbm-labto" aria-label="Send to">' + ok.map(function (a) { return '<option>' + esc(a.email) + '</option>'; }).join('') + '</select>' +
				(X.S.boot.from.length > 1 ? '<select id="cbm-labfrom" aria-label="Send from">' + X.S.boot.from.map(function (f) { return '<option value="' + esc(X.emailOf(f)) + '">from ' + esc(X.emailOf(f)) + '</option>'; }).join('') + '</select>' : '') + '<button type="button" class="cbm-btn2 sm" data-go="send">' + ic('send') + 'Send test</button></div>';
		}
		if (!D.tests.length) return h;
		h += '<div class="cbm-setsec">Sent tests</div>';
		return h + D.tests.slice(0, 60).map(function (t) {
			return '<div class="cbm-labt" data-id="' + t.id + '"><div class="t"><b>' + esc(D.envs[t.env] || t.env) + '</b><small>' + esc(t.email) + ' · ' + esc(X.fmt(t.at, 1)) + '</small></div>' +
				'<label>What you did<select data-act><option value="">Not written down yet</option>' + Object.keys(D.actions).map(function (k) { return '<option value="' + k + '"' + (t.action === k ? ' selected' : '') + '>' + esc(D.actions[k]) + '</option>'; }).join('') + '</select></label>' +
				'<div class="s">' + (t.wait ? '<span class="cbm-chip gray">Still checking</span>' : '') + '<span>Open: <b>' + SEEN[t.seen.open] + '</b></span><span>Click: <b>' + SEEN[t.seen.click] + '</b></span>' + (t.reply ? '<span>Reply: <b>seen</b></span>' : '') + '<button type="button" class="cbm-icon" data-del title="Delete this test" aria-label="Delete this test">' + ic('trash') + '</button></div>' +
				(t.events.length ? '<details><summary>' + t.events.length + (t.events.length === 1 ? ' request' : ' requests') + '</summary><ul>' + t.events.map(function (e) { return '<li><b>' + esc(e.label) + '</b> ' + (e.type === 'click' ? '(link)' : '(pictures)') + ' ' + esc(X.fmt(e.at, 1)) + (e.final ? '' : ', first impression') + '<small>' + esc(e.reason) + '</small></li>'; }).join('') + '</ul></details>' : '') + '</div>';
		}).join('');
	}
	function record(sel) { call('lab/record', { id: +sel.closest('[data-id]').dataset.id, action: sel.value }).then(set).catch(function (e) { say(e); draw(); }); }

	/* ---- results ---- */
	function pc(v) { return v === null || v === undefined ? '–' : v + '%'; }
	function table(s) {
		var L = [['tpr', 'Seen when it happened', 'true positive rate'], ['fnr', 'Missed', 'false negative rate'], ['fpr', 'Reported when it didn’t happen', 'false positive rate'], ['unsure', 'Not sure', 'uncertain'], ['acc', 'Right', 'accuracy']];
		return '<table class="cbm-labtab"><thead><tr><th></th><th>Opens</th><th>Clicks</th></tr></thead><tbody>' + L.map(function (l) { return '<tr><td>' + l[1] + ' <small>' + l[2] + '</small></td><td>' + pc(s.open[l[0]]) + '</td><td>' + pc(s.click[l[0]]) + '</td></tr>'; }).join('') +
			'<tr><td>Notification matched what happened</td><td colspan="2">' + pc(s.notify) + '</td></tr><tr><td>Requests judged “not sure”</td><td colspan="2">' + pc(s.ev_unsure) + (s.events ? ' of ' + s.events : '') + '</td></tr></tbody></table>';
	}
	function few(n) { return n < 20 ? '<span class="cbm-chip warn">Only ' + n + (n === 1 ? ' test' : ' tests') + ': a first impression</span>' : '<span class="cbm-chip gray">' + n + ' tests</span>'; }
	function results() {
		if (!D.stats.length) return '<div class="cbm-labno">' + ic('lab') + '<p>No results yet. Send a test and write down what you did.</p></div>';
		return '<p class="small">“Not sure” is neither right nor wrong: with Gmail and Apple Mail it is often the only honest answer. The percentages describe your tests, not every email you send.</p>' + D.stats.map(function (s) {
			return '<section><h3>Rules ' + esc(s.engine) + (s.now ? ' (in use)' : ' (earlier)') + ' ' + few(s.all.n) + '</h3>' + table(s.all) + '<details><summary>By mail app</summary>' + Object.keys(s.envs).map(function (k) { return '<h4>' + esc(D.envs[k] || k) + ' ' + few(s.envs[k].n) + '</h4>' + table(s.envs[k]); }).join('') + '</details></section>';
		}).join('');
	}

	/* ---- rules ---- */
	var CL = [['human', 'Likely a person'], ['confirmed', 'Confirmed'], ['proxy', 'Gmail or Yahoo image proxy'], ['prefetch', 'Apple privacy protection'], ['possible', 'Possible'], ['likelyauto', 'Likely automated'], ['auto', 'Automated']];
	function sums(m, type) { var a = {}, b = {}; Object.keys(m || {}).forEach(function (k) { var p = k.split('|'); if (p[0] !== type) return; a[p[1]] = (a[p[1]] || 0) + m[k]; b[p[2]] = (b[p[2]] || 0) + m[k]; }); return [a, b]; }
	function num(n) { return (+n || 0).toLocaleString(); }
	function impact(s) {
		if (!s.events) return '<p>There is no older activity to judge.</p>';
		var h = '<p><b>' + num(s.changed) + '</b> of ' + num(s.events) + ' requests ' + (s.w || 'would change') + '.</p>', p = s.people || {};
		['open', 'click'].forEach(function (t) {
			var x = sums(s.move, t), L = CL.filter(function (c) { return x[0][c[0]] || x[1][c[0]]; }); if (!L.length) return;
			h += '<table class="cbm-labtab"><thead><tr><th>' + (t === 'open' ? 'Picture loads' : 'Link requests') + '</th><th>Before</th><th>After</th></tr></thead><tbody>' + L.map(function (c) { return '<tr><td>' + c[1] + '</td><td>' + num(x[0][c[0]]) + '</td><td>' + num(x[1][c[0]]) + '</td></tr>'; }).join('') + '</tbody></table>';
		});
		return h + '<p>Emails with a likely open: <b>' + num(p.opened0) + '</b> before, <b>' + num(p.opened1) + '</b> after.' + (p.clickopen ? ' ' + num(p.clickopen) + ' had counted as opened only because of a click; they stay counted as clicked.' : '') + ' Emails with a likely click: <b>' + num(p.clicked0) + '</b> before, <b>' + num(p.clicked1) + '</b> after.</p>';
	}
	function rules() {
		var run = D.runs[0], going = run && (run.state === 'running' || run.state === 'undoing');
		var h = '<p>Rules in use: <b>' + esc(D.engine) + '</b></p><p class="small">Activity from before these rules keeps its earlier result until you decide otherwise here. ' + (D.old ? num(D.old) + ' requests were judged by earlier rules.' : 'All activity was judged by these rules.') + ' With the new rules Gmail opens are shown as image proxy opens, not as likely opens, and a click no longer counts as an open.</p>';
		if (going) h += '<p>' + (run.state === 'running' ? 'The last run stopped before it was finished.' : 'Going back stopped before it was finished.') + '</p><div class="cbm-setlinks">' + (run.state === 'running' ? '<button type="button" class="cbm-btn2 sm" data-go="resume">Continue</button>' : '') + '<button type="button" class="cbm-btn2 sm" data-go="undo">Bring the earlier results back</button></div>';
		else if (pre) h += '<div class="cbm-setsec">What would change</div>' + impact(pre) + '<p class="small">Reports, people’s numbers and engagement scores follow. Nobody is notified. You can bring the earlier results back.</p><div class="cbm-setlinks">' + (pre.events ? '<button type="button" class="cbm-send" data-go="run">Use the new rules</button>' : '') + '<button type="button" class="cbm-btn2 sm" data-go="nopre">Not now</button></div>';
		else h += '<div class="cbm-setlinks"><button type="button" class="cbm-btn2 sm" data-go="preview">See what would change</button></div>';
		h += '<div class="cbm-labprog small" role="status"></div>';
		if (D.runs.length) h += '<div class="cbm-setsec">Earlier runs</div>' + D.runs.map(function (r) {
			var s = r.sum || {}; s.w = 'changed';
			return '<details class="cbm-labrun"><summary>' + esc(X.fmt(new Date(r.at * 1000).toISOString(), 1)) + ' · rules ' + esc(r.engine) + (r.state === 'undone' ? ' · brought back' : r.state === 'done' ? '' : ' · not finished') + '</summary>' + impact(s) + (+r.undo && r.state === 'done' ? '<button type="button" class="cbm-btn2 sm" data-go="undo">Bring the earlier results back</button>' : '') + '</details>';
		}).join('');
		return h;
	}
	function prog(t) { var p = dlg && dlg.querySelector('.cbm-labprog'); if (p) p.textContent = t; }
	/** Small steps until done; closing the dialog stops after the current step (it can go on later). */
	function steps(data, on) {
		var d = dlg; busy = true;
		return new Promise(function (ok, no) {
			(function next(x) {
				if (dlg !== d || !d.isConnected) { busy = false; return; }
				X.post('lab/rules', x).then(function (r) { on(r); if (r.done) { busy = false; ok(r); } else { x.after = r.after; if (r.run) x.run = r.run; next(x); } }).catch(function (e) { busy = false; no(e); });
			})(data);
		});
	}
	function add(t, s) { t.events += s.events; t.changed += s.changed; ['move', 'people'].forEach(function (g) { Object.keys(s[g]).forEach(function (k) { t[g][k] = (t[g][k] || 0) + s[g][k]; }); }); }
	function zero() { return { events: 0, changed: 0, move: {}, people: {} }; }
	function done(msg) { return function () { X.toast(msg); pre = null; load(); X.refreshAll && X.refreshAll(); }; }

	function click(e) {
		var b = e.target.closest('button'); if (!b || !D) return;
		if (b.dataset.tab) { tab = b.dataset.tab; draw(); return; }
		if (busy) return;
		if (b.dataset.rm) { call('lab/address', { do: 'remove', email: b.dataset.rm }, b).then(set).catch(say); return; }
		if ('del' in b.dataset) { if (confirm('Delete this test and its results?')) call('lab/delete', { id: +b.closest('[data-id]').dataset.id }, b).then(set).catch(say); return; }
		var $ = function (s) { return dlg.querySelector(s); }, n = 0, t;
		switch (b.dataset.go) {
			case 'add': call('lab/address', { do: 'add', email: $('#cbm-labnew').value.trim(), agree: $('#cbm-labagree').checked ? 1 : 0 }, b).then(set).catch(say); break;
			case 'confirm': call('lab/address', { do: 'confirm', email: b.closest('[data-e]').dataset.e, code: b.closest('[data-e]').querySelector('input').value }, b).then(set).catch(say); break;
			case 'send': call('lab/send', { env: $('#cbm-labenv').value, email: $('#cbm-labto').value, from: $('#cbm-labfrom') ? $('#cbm-labfrom').value : '' }, b).then(function (d) { set(d); X.toast('Test sent.'); }).catch(say); break;
			case 'nopre': pre = null; draw(); break;
			case 'preview': b.disabled = true; t = zero(); steps({ do: 'preview', after: 0 }, function (s) { add(t, s); prog('Looking… ' + num(t.events) + ' requests so far. Nothing is changed.'); }).then(function () { pre = t; draw(); }).catch(function (er) { say(er); draw(); }); break;
			case 'run': case 'resume': b.disabled = true; steps({ do: 'run', run: b.dataset.go === 'resume' ? D.runs[0].id : 0 }, function (s) { n += s.events; prog('Working… ' + num(n) + ' requests done. Please keep this window open.'); }).then(done('Done. The numbers are up to date.')).catch(function (er) { say(er); load(); }); break;
			case 'undo': if (!confirm('Bring back the results from before the last run?')) return; b.disabled = true; steps({ do: 'undo', run: D.runs[0].id }, function (s) { n += s.n; prog('Bringing back… ' + num(n)); }).then(done('The earlier results are back.')).catch(function (er) { say(er); load(); }); break;
		}
	}
})();
