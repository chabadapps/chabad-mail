/* Follow-up reminders: the "Remind me" window, the Follow-ups folder, the button in the compose window (followups.php). */
(function () {
	'use strict';
	var X = window.CBMX; if (!X) return;
	var S = X.S, esc = X.esc, api = X.api, post = X.post, ic = X.ic, $ = X.$, toast = X.toast;
	var TYPES = [['noreply', 'If they haven’t replied'], ['regardless', 'Either way, to follow up'], ['thank', 'To thank them'], ['date', 'To contact them']];
	var SHORT = { noreply: 'If no reply', regardless: 'Follow up', thank: 'Thank them', date: 'Contact them' };
	function when(t) { return new Date(t).toLocaleString([], { weekday: 'short', month: 'short', day: 'numeric', hour: 'numeric', minute: '2-digit' }); }
	function pad(n) { return String(n).padStart(2, '0'); }
	function local(d) { d = new Date(d); return d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate()) + 'T' + pad(d.getHours()) + ':' + pad(d.getMinutes()); }
	function after(t) { var h = X.heldAt('followup', t); if (!h) return new Date(t); var d = new Date(h[1] * 1000); if (d.getHours() >= 18) { d.setDate(d.getDate() + 1); d.setHours(9, 0, 0, 0); } else if (d.getHours() < 9) d.setHours(9, 0, 0, 0); return d; } // what the server will do too
	function ok(r) { if (r && r.n !== undefined) S.fuDue = r.n; X.loadFus(); X.fire('followups', r); if (S.box === 'followups' && !S.view) load(true); }

	/** o: { acct, id } a conversation, { batch } a tracked email, { email, name } a person; fid + type, note, due = change one. o.pick(choice) = only choose (compose). o.snooze = only a new time. */
	function remind(o) {
		var cur = o.fid ? o : o.pick ? null : (S.fus || {})[o.id ? X.fuKey(o.acct, o.id) : 'b/' + o.batch], pick = o.pick, person = !o.batch && !o.id && !pick;
		var type = (cur && cur.type) || o.type || (person ? 'date' : 'noreply'), who = o.name || o.email || 'them';
		var opts = [[1, 'Tomorrow'], [2, 'In 2 days'], [3, 'In 3 days'], [7, 'In a week'], [30, 'In a month']];
		var title = o.snooze ? 'Snooze until' : 'Remind me';
		var types = person ? TYPES.filter(function (t) { return t[0] !== 'regardless'; }) : TYPES;
		var d = X.dialog(title, '<h2>' + ic('alarm') + title + '</h2>' + (o.snooze ? '' :
			(cur && cur.due && !pick ? '<p>Set for <b>' + esc(when(cur.due)) + '</b>.</p>' : o.batch || o.id || pick ? '' : '<p>About <b>' + esc(who) + '</b></p>') +
			'<div class="fu-types" role="radiogroup" aria-label="What for">' + types.map(function (t) { return '<label><input type="radio" name="fu-type" value="' + t[0] + '"' + (t[0] === type ? ' checked' : '') + '><span>' + t[1] + '</span></label>'; }).join('') + '</div>' +
			'<input type="text" class="fu-note" maxlength="500" placeholder="Note to yourself (optional)" aria-label="Note to yourself" value="' + esc((cur && cur.note) || o.note || '') + '">') +
			'<div class="cbm-sopts fu-when">' + opts.map(function (x) { var t = after(Date.now() + x[0] * 864e5); return '<button type="button" data-days="' + x[0] + '"><span>' + (pick ? (x[0] === 1 ? '1 day after it’s sent' : x[1].replace(/^In (a )?/, function (a, b) { return b ? '1 ' : ''; }) + ' after it’s sent') : x[1]) + '</span><small>' + (pick ? '' : esc(when(t))) + '</small></button>'; }).join('') + '</div>' +
			'<label class="cbm-spick">Pick date &amp; time<input type="datetime-local" step="300" min="' + local(Date.now() + 6e5) + '"' + (cur && cur.due && !o.snooze && new Date(cur.due) > new Date() ? ' value="' + local(cur.due) + '"' : '') + '></label>' +
			'<div class="row">' + (cur && !o.snooze ? '<button type="button" class="cbm-btn2" data-del>Remove</button>' : '') + '<button type="button" class="cbm-btn2" data-x>Close</button><button type="button" class="cbm-send" data-at>' + (o.snooze ? 'Snooze' : 'Save') + '</button></div>' +
			'<p class="small fu-help"></p>', 'cbm-sheet fu-dlg');
		var help = function () {
			var t = ($('input[name=fu-type]:checked', d) || {}).value, h = '';
			if (!o.snooze && t === 'noreply') h = S.fuReplies === false ? 'Replies can only be seen in a connected Gmail account. Without one, the reminder comes at its time; mark it done if they already answered.' : 'If they answer first, the reminder goes away by itself.' + (o.id ? ' Otherwise the conversation comes back to the top of your Inbox.' : '');
			$('.fu-help', d).textContent = (h ? h + ' ' : '') + 'It stays under Follow-ups until you mark it done. Never on Shabbat' + (+X.SET().jcal_followup ? ' or Yom Tov' : '') + '. ' + X.tzNote();
		};
		d.addEventListener('change', help); help();
		var save = function (days, at) {
			var t = ($('input[name=fu-type]:checked', d) || {}).value || type, note = ($('.fu-note', d) || { value: '' }).value.trim();
			if (pick) { d.close(); pick({ type: t, days: days || 0, at: at ? Math.round(at / 1000) : 0, note: note }); return; }
			var p = o.snooze ? post('followup/act', { fid: o.fid, action: 'snooze', days: days || 0, due: at ? at.toISOString() : 0 })
				: post('followup', { fid: cur ? cur.fid || 0 : 0, type: t, note: note, days: days || 0, due: at ? at.toISOString() : 0, acct: o.acct || '', id: o.id || '', batch: o.batch || 0, email: o.email || '', name: o.name || '', subject: o.subject || '' });
			d.close();
			p.then(function (r) { ok(r); toast((o.snooze ? 'Snoozed until ' : t === 'noreply' ? 'If there’s no reply, I’ll remind you ' : 'I’ll remind you ') + when(r.due || r.item.due) + '.'); }).catch(function (e) { toast(e.message); });
		};
		d.addEventListener('click', function (e) {
			var b = e.target.closest('[data-days]'); if (b) { save(+b.dataset.days); return; }
			if (e.target.closest('[data-del]')) { d.close(); if (pick) { pick(null); return; } post('followup/act', { fid: cur.fid, action: 'delete' }).then(function (r) { ok(r); toast('Reminder removed.'); }).catch(function (er) { toast(er.message); }); return; }
			if (e.target.closest('[data-at]')) {
				var i = $('input[type=datetime-local]', d), v = i.value && new Date(i.value); if (!v || isNaN(v)) { toast('Pick a time first.'); i.focus(); return; }
				if (v < new Date()) { toast('Please pick a time in the future.'); return; }
				save(0, v);
			}
		});
	}
	X.remind = remind;

	/* ---------- the folder ---------- */
	function whoHtml(x) {
		if (x.left) return x.left.length === 1 ? X.pl(esc(x.left[0].name || x.left[0].email), x.left[0].email) : esc(x.of + ' people');
		return x.email ? X.pl(esc(x.to), x.email) : esc(x.to || 'Conversation');
	}
	function rowHtml(x) {
		var L = { noreply: x.checking ? 'Checking for a reply' : x.state === 'due' ? 'No reply seen yet' : 'If they haven’t replied', regardless: 'Follow up', thank: 'Thank them', date: 'Contact them' }[x.type];
		if (x.type === 'noreply' && x.left && x.state !== 'done') L = x.left.length + ' of ' + x.of + ' haven’t replied' + (x.state === 'due' ? '' : ' so far');
		if (x.status === 'replied') L = 'They replied';
		var due = x.state === 'done' ? '<span class="cbm-chip ok">' + ic('check') + (x.status === 'replied' ? 'Replied ' : 'Done ') + esc(X.fmt(x.done)) + '</span>' : '<span class="cbm-chip ' + (x.state === 'due' ? 'warn' : 'gray') + '" title="' + esc(X.fmtZ(x.due)) + '">' + ic('alarm') + esc(when(x.due)) + '</span>';
		var b = function (a, l, t) { return '<button type="button" class="cbm-btn2 sm" data-fa="' + a + '"' + (t ? ' title="' + t + '"' : '') + '>' + l + '</button>'; }, act = '';
		if (x.state === 'done') act = b('undo', 'Not done');
		else act = b('done', 'Done', 'Mark as done') + b('snooze', 'Snooze') + (x.email || x.left ? b('mail', 'Email', 'Write to them') : '') + b('edit', 'Edit');
		return '<div class="fu-row ' + x.state + '" data-fid="' + x.fid + '"><div class="w"><b>' + whoHtml(x) + '</b><span class="l">' + esc(L) + '</span>' +
			(x.subject ? (x.id || x.batch ? '<button type="button" class="s" data-fa="open" title="Open">' + esc(x.subject) + '</button>' : '<span class="s">' + esc(x.subject) + '</span>') : (x.id || x.batch ? '<button type="button" class="s" data-fa="open">Open the email</button>' : '')) +
			(x.note ? '<span class="n">' + esc(x.note) + '</span>' : '') + '</div>' + due + '<div class="a">' + act + '</div></div>';
	}
	function load(quiet) {
		var main = $('#cbm-main');
		if (!quiet) main.innerHTML = '<div class="cbm-bar"></div><div class="cbm-scroll"><div class="cbm-empty">Loading…</div></div>';
		return api('followups?view=all').then(function (d) {
			if (S.box !== 'followups' || S.view) return;
			S.fuDue = d.due; S.fuReplies = d.replies; S.fuItems = d.items; X.renderBoxes();
			var q = (S.q || '').toLowerCase(), L = d.items.filter(function (x) { return !q || [x.to, x.email, x.subject, x.note].join(' ').toLowerCase().indexOf(q) > -1; });
			var sc = $('.cbm-scroll', main), top = sc ? sc.scrollTop : 0, sec = function (st, t) { var l = L.filter(function (x) { return x.state === st; }); return l.length ? '<div class="cbm-aday">' + t + ' (' + l.length + ')</div>' + l.map(rowHtml).join('') : ''; };
			var h = sec('due', 'Due') + sec('upcoming', 'Upcoming') + sec('done', 'Done in the last 90 days');
			main.innerHTML = '<div class="cbm-bar"><button type="button" class="cbm-icon" data-act="refresh" title="Refresh">' + ic('refresh') + '</button><span>Your follow-up reminders</span><span class="sp"></span></div><div class="cbm-scroll">' +
				(h || '<div class="cbm-empty">' + ic('alarm') + (q ? 'Nothing matched your search.' : 'No follow-ups. Use “Remind me” in a conversation, on a person or while writing an email.') + '</div>') + '</div>';
			$('.cbm-scroll', main).scrollTop = top;
		}).catch(function (e) { if (!quiet) $('.cbm-scroll', main).innerHTML = '<div class="cbm-empty">' + esc(e.message) + '</div>'; });
	}
	X.box({ id: 'followups', label: 'Follow-ups', icon: 'alarm', title: 'People and emails you want to come back to', count: function () { return S.fuDue || ''; }, load: load });
	function openIt(x) { location.hash = x.id ? 't/' + encodeURIComponent(x.acct) + '/' + x.id : 'm' + x.batch; }
	function act(x, a) {
		if (a === 'open') { openIt(x); return; }
		if (a === 'edit') { remind(x); return; }
		if (a === 'snooze') { remind(Object.assign({}, x, { snooze: 1 })); return; }
		if (a === 'mail') { var to = x.left ? x.left : [{ email: x.email, name: x.name }]; X.compose({ to: to, subject: '', separate: to.length > 1 ? true : undefined }); return; }
		post('followup/act', { fid: x.fid, action: a }).then(function (r) { ok(r); if (a === 'done') toast('Marked as done.', 'Undo', function () { act(x, 'undo'); }); }).catch(function (e) { toast(e.message); });
	}
	X.app.addEventListener('click', function (e) {
		var b = e.target.closest('[data-fa]');
		if (b) { var id = +b.closest('[data-fid]').dataset.fid, x = (S.fuItems || []).concat(S.fuSide || []).filter(function (i) { return i.fid === id; })[0]; if (x) act(x, b.dataset.fa); return; }
		if ((b = e.target.closest('[data-fuperson]'))) { remind({ email: b.dataset.fuperson, name: b.dataset.name || '' }); return; }
		if ((b = e.target.closest('[data-fubatch]')) && S.msg) remind({ batch: S.msg.id, subject: S.msg.subject, email: S.msg.recipients.length === 1 ? S.msg.recipients[0].email : '', name: S.msg.recipients.length === 1 ? S.msg.recipients[0].name : '' });
	});
	X.fuAct = act;

	/* ---------- buttons ---------- */
	X.on('messageActions', function (m) { // Gmail emails already have the button
		if (m.gthread && X.isGmailFrom(m.from)) return '';
		return '<button type="button" class="cbm-btn2" data-fubatch data-fu="b/' + m.id + '">' + ic('alarm') + '<span>Remind me</span></button>';
	});
	X.on('person', function (p, d) {
		var at = $('[data-pmail]', d); if (!at || $('[data-fuperson]', d)) return;
		at.insertAdjacentHTML('afterend', '<button type="button" class="cbm-btn2 sm" data-fuperson="' + esc(p.email) + '" data-name="' + esc((p.civi && p.civi.name) || p.name || '') + '" title="Remind me about this person">' + ic('alarm') + '<span>Remind me</span></button>');
	});

	/* ---------- compose: a row in the options menu, kept in cw.opts.followup, made when the email is sent ---------- */
	function words(f) { return SHORT[f.type] + ', ' + (f.at ? when(f.at * 1000) : f.days + (f.days === 1 ? ' day' : ' days') + ' after it’s sent') + (f.note ? ': ' + f.note : ''); }
	X.on('composeMore', function (cw) { var f = cw.opts.followup; return '<p class="t">Follow up</p><button type="button" class="fu-more" data-fuedit>' + ic('alarm') + '<span>Remind me…<small>' + (f ? esc(words(f)) : 'If they don’t reply, or on a date you choose.') + '</small></span></button>'; });
	X.on('compose', function (cw) {
		var bar = $('.cbm-cwf', cw.el), line = document.createElement('div'); line.className = 'fu-line'; bar.parentNode.insertBefore(line, bar);
		var draw = function () {
			var f = cw.opts.followup; line.hidden = !f;
			line.innerHTML = f ? ic('alarm') + '<button type="button" data-fuedit title="Change">Remind me: ' + esc(words(f)) + '</button><button type="button" class="x" data-fuoff aria-label="Remove the reminder" title="Remove">×</button>' : '';
		};
		var set = function (f) { if (f) cw.opts.followup = f; else delete cw.opts.followup; draw(); X.withCW(cw, X.saveDraft); };
		cw.el.addEventListener('click', function (e) {
			if (e.target.closest('[data-fuedit]')) { var p = $('.cbm-more-pop', cw.el); if (p) p.remove(); remind(Object.assign({}, cw.opts.followup || {}, { fid: cw.opts.followup ? 1 : 0, pick: set })); }
			if (e.target.closest('[data-fuoff]')) set(null);
		});
		draw();
	});
	X.on('ready', function (b) { S.fuDue = b.fu_due || 0; X.renderBoxes(); });
	setInterval(function () { if (document.visibilityState === 'visible' && S.boot) X.loadFus(); }, 600000);
})();
