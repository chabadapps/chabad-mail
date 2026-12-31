/* "Choose people": find recipients by filters, look the list over, add them to To with Send separately on (audience.php). It never sends. */
(function () {
	'use strict';
	var X = window.CBMX; if (!X) return;
	var S = X.S, esc = X.esc, api = X.api, post = X.post, ic = X.ic, $ = X.$, toast = X.toast;
	var DAYS = [[7, 'in the last week'], [30, 'in the last month'], [90, 'in the last 90 days'], [365, 'in the last year'], [0, 'ever']];
	var K = {
		emailed: ['Got an email from you', DAYS, 90], replied: ['Replied to you', DAYS, 30], personal: ['Had personal correspondence with you', [[30, 'in the last month'], [90, 'in the last 90 days'], [180, 'in the last 6 months'], [365, 'in the last year']], 90],
		group: ['Is in a group'], got: ['Got a particular email'], clicked: ['Clicked a link in an email'], noopen: ['No detected open on an email'], birthday: ['Has a birthday', [[7, 'in the next week'], [30, 'in the next month'], [60, 'in the next 2 months']], 30], donated: ['Donated', DAYS, 0]
	};
	function sel(cls, list, v, label) { return '<select class="' + cls + '" aria-label="' + label + '">' + list.map(function (o) { return '<option value="' + esc(o[0]) + '"' + (String(o[0]) === String(v) ? ' selected' : '') + '>' + esc(o[1]) + '</option>'; }).join('') + '</select>'; }
	function open(cw) {
		var O = null, rules = [], res = null, off = {}, seq = 0, tmr, q = '';
		var d = X.dialog('Choose people', '<button type="button" class="cbm-icon cbm-setx" data-x title="Close" aria-label="Close">' + ic('close') + '</button><h2>Choose people</h2><p>People who fit every line. You see the list before anything is added.</p>' +
			'<div class="au-rules"><div class="cbm-empty">Loading…</div></div><button type="button" class="cbm-btn2 sm au-more" data-aadd hidden>+ Add a filter</button>' +
			'<div class="au-res" aria-live="polite"></div>' +
			'<div class="row au-foot"><button type="button" class="cbm-btn2" data-agroup disabled>Save as a group</button><span class="sp"></span><button type="button" class="cbm-btn2" data-x>Cancel</button><button type="button" class="cbm-send" data-ago disabled>Add to To</button></div>', 'au-dlg');
		function kinds() { return Object.keys(K).filter(function (k) { return (k !== 'donated' || O.has.donated) && (k !== 'replied' || O.has.replied) && (k !== 'group' || O.groups.length) && (['got', 'clicked', 'noopen'].indexOf(k) < 0 || mails(k).length); }); }
		function mails(k) { return O.emails.filter(function (m) { return k === 'got' || (k === 'noopen' ? m.opens : m.links.length); }); }
		function set(r, k) { r.k = k; r.days = K[k][2]; r.not = 0; r.url = ''; if (k === 'group') r.group = O.groups[0].v; if (['got', 'clicked', 'noopen'].indexOf(k) > -1) r.batch = mails(k)[0].id; return r; }
		function line(r, i) {
			var h = sel('au-not', r.k === 'noopen' ? [[0, 'Only']] : [[0, 'Only'], [1, 'Not']], r.not, 'Only or not') + sel('au-k', kinds().map(function (k) { return [k, K[k][0]]; }), r.k, 'Filter');
			if (K[r.k][1]) h += sel('au-days', K[r.k][1], r.days, 'When');
			if (r.k === 'group') h += sel('au-group', O.groups.map(function (g) { return [g.v, g.label]; }), r.group, 'Group');
			if (r.batch && ['got', 'clicked', 'noopen'].indexOf(r.k) > -1) h += sel('au-batch', mails(r.k).map(function (m) { return [m.id, (m.subject || '(no subject)') + ' (' + X.fmt(m.at) + ', ' + m.n + (m.n === 1 ? ' person)' : ' people)')]; }), r.batch, 'Email');
			if (r.k === 'clicked') h += sel('au-url', [['', 'Any link']].concat((O.emails.filter(function (m) { return m.id === +r.batch; })[0] || { links: [] }).links.map(function (u) { return [u, u.replace(/^https?:\/\/(www\.)?/, '').slice(0, 70)]; })), r.url, 'Link');
			var note = r.k === 'noopen' ? 'They may still have read it: some email apps hide opens. Only emails with open tracking on are listed.' : r.k === 'personal' ? 'Counts personal emails you sent' + (O.gmail ? ', also from Gmail,' : ' from Chabad Mail') + ' and replies Chabad Mail saw.' : r.k === 'replied' ? 'Replies to emails you sent from Chabad Mail, seen in your connected Gmail.' : '';
			return '<div class="au-r" data-i="' + i + '"><div>' + h + '</div><button type="button" class="cbm-icon" data-adel title="Remove this filter" aria-label="Remove this filter">' + ic('close') + '</button>' + (note ? '<small>' + note + '</small>' : '') + '</div>';
		}
		function drawRules() { $('.au-rules', d).innerHTML = rules.map(line).join(''); $('.au-more', d).hidden = rules.length > 7; }
		function on() { return res ? res.people.filter(function (p) { return !off[p.email]; }) : []; }
		function foot() {
			var n = on().length, b = $('[data-ago]', d), room = O ? O.max - (cw && cw.el.isConnected ? (X.withCW(cw, X.allAddr) || []).length : 0) : 300;
			b.disabled = !n || n > room; b.textContent = n ? 'Add ' + n + (cw ? ' to To' : ' to a new email') : 'Add to To'; $('[data-agroup]', d).disabled = !n;
			var w = $('.au-n', d); if (w) w.innerHTML = '<b>' + n + (n === 1 ? ' person' : ' people') + ' chosen</b>' + (n !== res.found ? ' of ' + res.found : '') + (n > room ? '<span class="cbm-chip warn">Up to ' + O.max + ' on one email. Take some out, or save them as a group.</span>' : '');
		}
		function drawPeople() {
			var L = res.people.filter(function (p) { return !q || (p.name + ' ' + p.email).toLowerCase().indexOf(q) > -1; });
			$('.au-list', d).innerHTML = L.map(function (p) { return '<label><input type="checkbox" data-e="' + esc(p.email) + '"' + (off[p.email] ? '' : ' checked') + '><span>' + esc(p.name || p.email) + (p.name ? '<small>' + esc(p.email) + '</small>' : '') + '</span></label>'; }).join('') || '<p class="small">Nobody here.</p>';
		}
		function drawRes() {
			$('.au-res', d).innerHTML = '<div class="au-top"><span class="au-n"></span>' + (res.people.length > 8 ? '<input type="search" placeholder="Find in this list" aria-label="Find in this list">' : '') + (res.people.length ? '<button type="button" data-aall>All</button><button type="button" data-anone>None</button>' : '') + '</div>' +
				(res.people.length ? '<div class="au-list"></div>' : '<p class="small">Nobody fits all of these.</p>') + (res.found > res.people.length ? '<p class="small">The first ' + res.people.length + ' are shown. Add a filter to narrow it down.</p>' : '') +
				res.left_out.map(function (x) { return '<details class="au-out"><summary>' + x.n + ' left out: ' + esc(x.why) + '</summary><p>' + esc(x.names.join(', ')) + (x.n > x.names.length ? ' and ' + (x.n - x.names.length) + ' more' : '') + '</p></details>'; }).join('');
			if (res.people.length) drawPeople(); foot();
		}
		function find() {
			clearTimeout(tmr); var n = ++seq; res = null; foot0();
			if (!rules.length) { $('.au-res', d).innerHTML = ''; return; }
			tmr = setTimeout(function () {
				$('.au-res', d).innerHTML = '<p class="small">Looking…</p>';
				post('audience', { rules: rules, from: cw && cw.sel ? cw.sel.value : S.boot.default_from || '' }).then(function (r) { if (n !== seq || !d.isConnected) return; res = r; q = ''; drawRes(); })
					.catch(function (e) { if (n === seq && d.isConnected) $('.au-res', d).innerHTML = '<p class="au-err">' + esc(e.message) + '</p>'; });
			}, 250);
		}
		function foot0() { $('[data-ago]', d).disabled = $('[data-agroup]', d).disabled = true; }
		api('audience/options').then(function (o) { if (!d.isConnected) return; O = o; var k = kinds(); rules = [set({}, k.indexOf('group') > -1 ? 'group' : k[0])]; drawRules(); find(); }).catch(function (e) { $('.au-rules', d).innerHTML = '<p class="au-err">' + esc(e.message) + '</p>'; });
		d.addEventListener('change', function (e) {
			var t = e.target, box = t.closest('.au-r');
			if (t.dataset.e) { if (t.checked) delete off[t.dataset.e]; else off[t.dataset.e] = 1; foot(); return; }
			if (!box) return; var r = rules[+box.dataset.i], c = t.className;
			if (c === 'au-k') { set(r, t.value); drawRules(); } else if (c === 'au-batch') { r.batch = +t.value; r.url = ''; drawRules(); } else r[c.slice(3)] = c === 'au-not' || c === 'au-days' ? +t.value : t.value;
			find();
		});
		d.addEventListener('input', function (e) { if (e.target.type === 'search') { q = e.target.value.trim().toLowerCase(); drawPeople(); } });
		d.addEventListener('click', function (e) {
			var b = e.target.closest('button'); if (!b || b.disabled) return;
			if (b.dataset.aadd !== undefined) { var used = rules.map(function (r) { return r.k; }); rules.push(set({}, kinds().filter(function (k) { return used.indexOf(k) < 0; })[0] || 'emailed')); drawRules(); find(); }
			else if (b.dataset.adel !== undefined) { rules.splice(+b.closest('.au-r').dataset.i, 1); drawRules(); find(); }
			else if (b.dataset.aall !== undefined || b.dataset.anone !== undefined) { res.people.forEach(function (p) { if (q && (p.name + ' ' + p.email).toLowerCase().indexOf(q) < 0) return; if (b.dataset.aall !== undefined) delete off[p.email]; else off[p.email] = 1; }); drawPeople(); foot(); }
			else if (b.dataset.agroup !== undefined) {
				var name = prompt('Name for this group of ' + on().length); if (!name || !name.trim()) return; b.disabled = true;
				post('audience/group', { name: name.trim(), people: on() }).then(function (r) { b.disabled = false; S.boot.tags = r.tags; toast('Saved ' + r.n + ' people as “' + name.trim() + '”. Type the name in To to use it again.'); }).catch(function (er) { b.disabled = false; toast(er.message); });
			} else if (b.dataset.ago !== undefined) {
				var L = on(); d.close();
				if (!cw || !cw.el.isConnected) { X.compose({ to: L, separate: L.length > 1 ? true : undefined }); toast('Added ' + L.length + (L.length === 1 ? ' person.' : ' people. Each gets their own email.')); return; }
				X.withCW(cw, function () {
					L.forEach(function (p) { X.addAddr('to', { email: p.email, name: p.name }, 'many'); }); X.drawAddr('to');
					var many = X.allAddr().length > 1, c = $('.cbm-sep input', cw.el);
					if (many) { $('.cbm-sep', cw.el).hidden = false; if (!c.checked) { c.checked = true; c.dispatchEvent(new Event('change')); } }
					X.saveDraft(); toast('Added ' + L.length + (L.length === 1 ? ' person.' : ' people.') + (many ? ' Send separately is on, so nobody sees the others.' : ''));
				});
			}
		});
	}
	X.chooseAudience = open;
	X.on('compose', function (cw) {
		var c = $('.cbm-ccb', cw.el), b = document.createElement('button'); b.type = 'button'; b.className = 'au-btn'; b.title = 'Choose people by group, email, reply or date'; b.innerHTML = ic('people') + '<span>Choose people</span>'; b.setAttribute('aria-label', 'Choose people');
		b.addEventListener('click', function () { open(cw); }); c.insertBefore(b, c.firstChild);
	});
	X.app.addEventListener('click', function (e) { if (e.target.closest('[data-choose]')) open(null); });
})();
