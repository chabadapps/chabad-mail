/* Notification choices for one email (compose options and the tracked email), and the digest rows in Settings. Server: notify.php, digest.php. */
(function () {
	'use strict';
	var X = window.CBMX; if (!X) return;
	var S = X.S, ic = X.ic, esc = X.esc;
	var OFTEN = [['', 'Right away'], ['hour', 'Once an hour'], ['day', 'Once a day'], ['week', 'Once a week']];
	X.P.belloff = 'M20 18.7 7.8 6.1 5.3 3.5 4 4.8l2.8 2.8A7 7 0 0 0 6 11v5l-2 2v1h13.7l2 2 1.3-1.3zM12 22a2 2 0 0 0 2-2h-4a2 2 0 0 0 2 2zm6-7.3V11c0-3.1-1.6-5.6-4.5-6.3V4a1.5 1.5 0 0 0-3 0v.7l-1.3.4z';
	function on() { return !!(S.boot && S.boot.outcomes); }
	/** One short line: what this email will do. */
	function say(n) {
		n = n || {};
		if (n.mode === 'none') return 'None for this email';
		if (n.mode !== 'custom') return 'As usual';
		var a = [];
		if (n.imp) a.push('important');
		if (n.first) a.push('first open'); if (n.reply) a.push('replies'); else if ((n.from || []).length) a.push('replies from ' + n.from.length);
		if ((n.link || []).length) a.push('a link'); if (n.don) a.push('donations'); if (n.reg) a.push('registrations'); if (n.resp) a.push('answers');
		if (n.fail) a.push('not delivered'); if (n.noreply) a.push('no reply'); if (n.people || n.regs || n.dons || n.sum) a.push('totals');
		return a.length ? a[0].charAt(0).toUpperCase() + a[0].slice(1) + (a.length > 1 ? ', ' + a.slice(1, 3).join(', ') : '') + (a.length > 3 ? '…' : '') : 'Nothing chosen yet';
	}
	function preset(n) { return n > 10 ? { mode: 'custom', don: 1, reg: 1, resp: 1, fail: 1, often: 'day' } : { mode: 'custom', first: 1, reply: 1, fail: 1 }; }
	/** o: { value, people: [{email, name}], links: [url], replies: bool, answers: bool, devices: n or undefined, told: [], save: fn(value) → promise or nothing } */
	function dlg(o) {
		var v = Object.assign({}, o.value || {}), had = v.mode === 'custom', told = o.told || [];
		var ck = function (k, t, s, off) { return '<label class="c"><input type="checkbox" data-n="' + k + '"' + (v[k] ? ' checked' : '') + (off ? ' disabled' : '') + '><span>' + t + (s ? '<small>' + s + '</small>' : '') + '</span></label>'; };
		var num = function (k, a, b, ph) { var done = v[k] && told.indexOf(k + ':' + v[k]) > -1; return '<label class="n">' + a + ' <input type="number" inputmode="numeric" min="1" data-n="' + k + '" value="' + (v[k] || '') + '" placeholder="' + ph + '"> ' + b + (done ? ' <span class="cbm-chip ok">reached</span>' : '') + '</label>'; };
		var many = function (k, list, lab) { var have = (v[k] || []).map(function (x) { return x.toLowerCase(); }); return '<div class="cbm-ntl">' + list.map(function (x) { return '<label class="c"><input type="checkbox" data-l="' + k + '" value="' + esc(x[0]) + '"' + (have.indexOf(x[0].toLowerCase()) > -1 ? ' checked' : '') + '><span>' + esc(x[1]) + '</span></label>'; }).join('') + '</div>'; };
		var body = function () {
			var ppl = (o.people || []).slice(0, 200), links = o.links || [], h = '';
			(v.from || []).forEach(function (e) { if (!ppl.some(function (p) { return p.email.toLowerCase() === e; })) ppl.push({ email: e }); });
			h += ck('imp', 'Important email', 'Tell every device that has notifications on, even one with opens and clicks turned off.');
			h += '<p class="h">Tell me about</p>' + ck('first', 'The first open or click', 'By a person, not by an automatic check. If Gmail loaded the pictures it says “Possible open”.') + ck('reply', 'Any reply', o.replies ? '' : 'Replies are seen only for a connected Gmail address.', !o.replies);
			if (o.replies && ppl.length > 1) h += '<details' + ((v.from || []).length ? ' open' : '') + '><summary>Only when certain people reply</summary>' + many('from', ppl.map(function (p) { return [p.email, p.name || p.email]; })) + '</details>';
			if (links.length) h += '<details' + ((v.link || []).length ? ' open' : '') + '><summary>When a certain link is clicked</summary>' + many('link', links.map(function (u) { return [u, u.replace(/^https?:\/\/(www\.)?/i, '').replace(/\/$/, '')]; })) + '</details>';
			if (o.answers || v.resp) h += ck('resp', 'Answers with a response button', '');
			if (on() || v.don || v.reg) h += ck('don', 'Each confirmed donation', '') + ck('reg', 'Each registration or other confirmed step', 'Only when the person came from this email.');
			h += ck('fail', 'An email that could not be delivered', '');
			h += '<label class="c"><input type="checkbox" data-nr' + (v.noreply ? ' checked' : '') + (o.replies ? '' : ' disabled') + '><span>No reply from anybody after <input type="number" min="1" max="60" data-n="noreply" value="' + (v.noreply || 3) + '" aria-label="Days"' + (o.replies ? '' : ' disabled') + '> days</span></label>';
			h += '<p class="h">Tell me once when</p>' + num('people', '', 'people opened, clicked or answered', '10');
			if (on() || v.regs || v.dons || v.sum) h += num('regs', '', 'people registered', '25') + num('dons', '', 'donations were confirmed', '10') + num('sum', 'Donations reach', 'in total', '1000');
			h += '<p class="h">How often</p><label class="n"><select data-n="often">' + OFTEN.map(function (x) { return '<option value="' + x[0] + '"' + ((v.often || '') === x[0] ? ' selected' : '') + '>' + x[1] + '</option>'; }).join('') + '</select></label><p class="small">Several things at once come together in one notification.</p>';
			return h;
		};
		var d = X.dialog('Notifications for this email', '<h2>' + ic('bell') + 'Notifications for this email</h2><div class="cbm-ntm" role="radiogroup" aria-label="Notifications">' +
			[['', 'As usual', 'Opens and clicks, the way each device is set.'], ['custom', 'Choose', 'Only what you tick here.'], ['none', 'None', 'No notifications about this email.']].map(function (m) { return '<label class="c"><input type="radio" name="cbm-ntm" value="' + m[0] + '"' + ((v.mode || '') === m[0] ? ' checked' : '') + '><span>' + m[1] + '<small>' + m[2] + '</small></span></label>'; }).join('') +
			'</div><div class="cbm-ntb"></div><div class="cbm-ntd"' + ((S.boot.settings || {}).digest ? '' : ' hidden') + '><label class="c"><input type="checkbox" data-dig' + (v.digest === 0 ? '' : ' checked') + '><span>Include in my ' + ((S.boot.settings || {}).digest === 'weekly' ? 'weekly' : 'daily') + ' digest</span></label></div>' +
			(o.devices === 0 ? '<p class="small cbm-ntw">No device has notifications on yet. Turn them on in Settings → Notifications.</p>' : '') +
			'<div class="row"><button type="button" class="cbm-btn2" data-x>Cancel</button><button type="button" class="cbm-send" data-ok>Save</button></div>', 'cbm-ntdlg');
		var box = d.querySelector('.cbm-ntb');
		var draw = function () { box.innerHTML = v.mode === 'custom' ? body() : ''; };
		var read = function () { // from the screen into v
			var r = { mode: v.mode || '' };
			if (r.mode === 'custom') {
				d.querySelectorAll('[data-n]').forEach(function (i) { var k = i.dataset.n; if (i.type === 'checkbox') { if (i.checked) r[k] = 1; } else if (k === 'noreply') { var c = d.querySelector('[data-nr]'); if (c && c.checked && +i.value > 0) r[k] = +i.value; } else if (i.type === 'number') { if (+i.value > 0) r[k] = Math.round(+i.value); } else if (i.value) r[k] = i.value; });
				d.querySelectorAll('[data-l]:checked').forEach(function (i) { (r[i.dataset.l] = r[i.dataset.l] || []).push(i.value); });
			}
			if (!d.querySelector('[data-dig]').checked) r.digest = 0;
			return r;
		};
		draw();
		d.addEventListener('change', function (e) {
			if (e.target.name === 'cbm-ntm') { v.mode = e.target.value; if (v.mode === 'custom' && !had) { had = true; Object.assign(v, preset((o.people || []).length)); if (!o.replies) delete v.reply; } draw(); }
			else if (e.target.dataset.n === 'imp' && e.target.checked) ['first', 'reply', 'fail'].forEach(function (k) { var c = d.querySelector('[data-n="' + k + '"]'); if (c && !c.disabled) c.checked = true; });
			if (e.target.name !== 'cbm-ntm' && v.mode === 'custom') v = Object.assign(read(), { mode: 'custom' });
		});
		d.querySelector('[data-ok]').addEventListener('click', function () {
			var b = this, r = read(), p = o.save(r);
			if (!p || !p.then) { d.close(); return; }
			b.disabled = true; p.then(function () { d.close(); X.toast('Saved.'); }, function (e) { b.disabled = false; X.toast(e.message); });
		});
	}
	X.dialogNotify = dlg;

	/* ---------- while writing ---------- */
	X.on('composeMore', function (cw) {
		return '<p class="t">Notifications</p><button type="button" class="cbm-ntrow" data-ntc><span>' + ic((cw.opts.notify || {}).mode === 'none' ? 'belloff' : 'bell') + esc(say(cw.opts.notify)) + '</span><small>Change</small></button>';
	});
	document.addEventListener('click', function (e) {
		var b = e.target.closest && e.target.closest('[data-ntc]'); if (!b) return;
		var cw = X.CW, pop = b.closest('.cbm-more-pop'); if (pop) pop.remove(); if (!cw) return;
		var links = [], ppl = []; cw.ed.querySelectorAll('a[href^="http"]').forEach(function (a) { var u = a.getAttribute('href'); if (links.indexOf(u) < 0) links.push(u); });
		['to', 'cc', 'bcc'].forEach(function (k) { cw.f[k].list.forEach(function (r) { ppl.push(r); }); });
		dlg({ value: cw.opts.notify, people: ppl, links: links, replies: X.isGmailFrom(cw.sel.value), answers: !!cw.ed.querySelector('.cbm-acks'), devices: (S.boot || {}).pushn, save: function (v) {
			cw.opts.notify = v; var now = X.CW; X.CW = cw; X.saveDraft(); X.CW = now; X.toast('Notifications for this email: ' + say(v).toLowerCase() + '.');
		} });
	});

	/* ---------- on a sent email ---------- */
	X.on('messageActions', function () { return '<button type="button" class="cbm-btn2" data-ntm>' + ic('bell') + '<span>Notifications</span></button>'; });
	X.on('message', function (m, view) {
		var b = view.querySelector('[data-ntm]'); if (!b) return;
		b.addEventListener('click', function () {
			b.disabled = true;
			X.api('notify?batch=' + m.id).then(function (d) {
				b.disabled = false;
				dlg({ value: d.notify, told: d.told, people: m.recipients, links: d.links, replies: d.replies, answers: /cbm-acks/.test(m.html), devices: d.devices, save: function (v) { return X.post('notify', { batch: m.id, notify: v }); } });
			}).catch(function (e) { b.disabled = false; X.toast(e.message); });
		});
	});

	/* ---------- Settings → Notifications: the digest ---------- */
	X.on('settings', function (sec, h) {
		if (sec !== 'notifications') return;
		var s = h.st, off = s.digest ? '' : ' hidden', days = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday'];
		return h.row('Tracking digest', 'One short summary of replies, donations, registrations, problems and opens. Nothing is sent when nothing happened.', '<select data-s="digest">' + h.opt('', 'Off', s.digest || '') + h.opt('daily', 'Every day', s.digest || '') + h.opt('weekly', 'Every week', s.digest || '') + '</select>') +
			'<div class="cbm-digset"' + off + '>' + h.row('Digest time', 'If it falls on Shabbat, Yom Tov or your quiet hours, it comes right after.', '<span class="cbm-times"><select data-s="digest_day" aria-label="Day"' + (s.digest === 'weekly' ? '' : ' hidden') + '>' + days.map(function (d, i) { return h.opt(i, d, +s.digest_day || 0); }).join('') + '</select><input type="time" data-s="digest_time" step="900" value="' + esc(s.digest_time || '18:00') + '" aria-label="Digest time"></span>') +
			h.row('As a notification', 'On your devices with notifications on', h.chk('digest_push', +s.digest_push)) +
			h.row('By email', 'To ' + esc(s.digest_to || 'your own address'), h.chk('digest_email', +s.digest_email)) +
			h.row('Instead of single notifications', 'No separate notifications for opens and clicks. Emails with their own choices still notify you.', h.chk('digest_only', +s.digest_only)) + '</div>';
	});
	X.on('settingsOpen', function (d) {
		var s = d.querySelector('[data-s="digest"]'); if (!s) return;
		s.addEventListener('change', function () { d.querySelector('.cbm-digset').hidden = !s.value; d.querySelector('[data-s="digest_day"]').hidden = s.value !== 'weekly'; });
	});
})();
