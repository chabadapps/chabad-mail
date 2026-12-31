/* Templates: categories, search, starters, edit, and a template made from an email that was sent. Server: extras.php, starters.php. */
(function () {
	'use strict';
	var X = window.CBMX; if (!X) return;
	var S = X.S, esc = X.esc, ic = X.ic, $ = X.$, cats = null, starters = [];
	X.P.tplnew = X.P.tplnew || 'M19 13h-6v6h-2v-6H5v-2h6V5h2v6h6v2z';

	function load() { return X.api('templates').then(function (d) { S.tpls = d.items; cats = d.cats; starters = d.starters || []; return d; }); }
	function catSel(cur) { return Object.keys(cats || {}).map(function (k) { return '<option value="' + k + '"' + (k === cur ? ' selected' : '') + '>' + esc(cats[k]) + '</option>'; }).join(''); }
	function txt(html) { var d = new DOMParser().parseFromString(String(html || '').replace(/<\/(div|p)>|<br\s*\/?>/gi, ' $&'), 'text/html'); return (d.body.textContent || '').replace(/\s+/g, ' ').trim(); }

	/* the list, opened from the compose window */
	function open() {
		var cw = X.CW; if (!cw) return;
		var f = { q: '', cat: X.store('cbm-tplcat') || '' }, ideas = null;
		var d = X.dialog('Templates', '<button type="button" class="cbm-icon cbm-setx" data-x title="Close" aria-label="Close">' + ic('close') + '</button><h2>' + ic('tpl') + 'Templates</h2>' +
			'<div class="cbm-tplbar"><input type="search" placeholder="Search templates" aria-label="Search templates"><select aria-label="Category"></select></div>' +
			'<div class="cbm-tpllist"><p>Loading…</p></div>' +
			'<div class="row"><button type="button" class="cbm-btn2" data-tnew>' + ic('tplnew') + 'Save this email as a template</button></div>', 'cbm-tpldlg');
		var list = $('.cbm-tpllist', d), sel = $('select', d);
		var row = function (t) {
			return '<div class="cbm-tplrow2"><button type="button" class="use" data-tuse="' + esc(t.id) + '"><b>' + esc(t.name) + '</b><span>' + esc(t.subject || '(no subject)') + '</span><small>' + esc(txt(t.html).slice(0, 140)) + '</small></button>' +
				'<button type="button" class="cbm-icon" data-tedit="' + esc(t.id) + '" title="' + (t.starter ? 'Change it and keep your own copy' : 'Edit, rename or move') + '" aria-label="Edit ' + esc(t.name) + '">' + ic('edit') + '</button>' +
				(t.starter ? '' : '<button type="button" class="cbm-icon" data-tdel="' + esc(t.id) + '" title="Delete" aria-label="Delete ' + esc(t.name) + '">' + ic('trash') + '</button>') + '</div>';
		};
		var group = function (L) { // a heading per category, in the usual order
			if (f.cat) return L.map(row).join('');
			return Object.keys(cats).map(function (k) { var g = L.filter(function (t) { return t.cat === k; }); return g.length ? '<h3>' + esc(cats[k]) + '</h3>' + g.map(row).join('') : ''; }).join('');
		};
		var draw = function () {
			if (f.cat && !cats[f.cat]) f.cat = '';
			var q = f.q.toLowerCase(), hit = function (t) { return (!f.cat || t.cat === f.cat) && (!q || (t.name + ' ' + t.subject + ' ' + txt(t.html)).toLowerCase().indexOf(q) > -1); };
			var count = {}; (S.tpls || []).forEach(function (t) { count[t.cat] = (count[t.cat] || 0) + 1; });
			sel.innerHTML = '<option value="">All categories</option>' + Object.keys(cats).map(function (k) { return '<option value="' + k + '"' + (k === f.cat ? ' selected' : '') + '>' + esc(cats[k]) + (count[k] ? ' (' + count[k] + ')' : '') + '</option>'; }).join('');
			var mine = (S.tpls || []).filter(hit), st = starters.filter(hit), show = ideas === null ? !!(q || f.cat || !(S.tpls || []).length) : ideas;
			list.innerHTML = (mine.length ? group(mine) : '<p class="none">' + ((S.tpls || []).length ? 'None of your templates match.' : 'No templates of your own yet. Write an email you send often, then save it here, or begin with one of these.') + '</p>') +
				(st.length ? '<button type="button" class="cbm-ideas" data-tideas aria-expanded="' + show + '">' + ic(show ? 'down' : 'right') + 'Ideas to start from <small>' + st.length + '</small></button>' + (show ? '<div>' + group(st) + '</div>' : '') : '');
			var p = $('[data-tideas] svg', list); if (p && show) p.innerHTML = '<path d="M16.59 8.59L12 13.17 7.41 8.59 6 10l6 6 6-6z"/>';
		};
		var find = function (id) { return (S.tpls || []).concat(starters).filter(function (t) { return t.id === id; })[0]; };
		if (cats) draw();
		load().then(function () { if (d.isConnected) draw(); }).catch(function (e) { if (!cats) list.innerHTML = '<p>' + esc(e.message) + '</p>'; });
		$('input', d).addEventListener('input', function (e) { f.q = e.target.value.trim(); if (cats) draw(); });
		sel.addEventListener('change', function () { f.cat = sel.value; X.store('cbm-tplcat', f.cat || null); draw(); });
		if (window.innerWidth > 782) $('input', d).focus();
		d.addEventListener('click', function (e) {
			var x, t;
			if (e.target.closest('[data-tideas]')) { ideas = $('[data-tideas]', d).getAttribute('aria-expanded') !== 'true'; draw(); return; }
			if ((x = e.target.closest('[data-tuse]'))) { t = find(x.dataset.tuse); d.close(); if (t) X.withCW(cw, function () { X.useTpl(t); }); return; }
			if ((x = e.target.closest('[data-tedit]'))) { t = find(x.dataset.tedit); if (t) edit(t.starter ? { name: t.name, cat: t.cat, subject: t.subject, html: t.html } : t, draw); return; }
			if ((x = e.target.closest('[data-tdel]'))) {
				t = find(x.dataset.tdel);
				if (t && confirm('Delete the template “' + t.name + '”?')) X.post('templates/' + t.id + '/delete').then(function (r) {
					S.tpls = r.items; draw();
					X.toast('“' + t.name + '” was deleted.', 'Undo', function () { X.post('templates', { id: t.id, name: t.name, cat: t.cat, subject: t.subject, html: t.html }).then(function (r) { S.tpls = r.items; if (d.isConnected) draw(); }).catch(function (er) { X.toast(er.message); }); });
				}).catch(function (er) { X.toast(er.message); });
				return;
			}
			if (e.target.closest('[data-tnew]') && cats) {
				var c = document.createElement('div'); c.innerHTML = cw.ed.innerHTML;
				c.querySelectorAll('.cbm-sig, .cbm-quote').forEach(function (n) { n.remove(); });
				while (c.lastElementChild && !c.lastElementChild.textContent.trim() && !c.lastElementChild.querySelector('img')) c.lastElementChild.remove();
				edit({ name: cw.subj.value.trim(), cat: f.cat || 'general', subject: cw.subj.value.trim(), html: c.innerHTML }, draw);
			}
		});
	}

	/* write or change one template. t.id = an existing one */
	function edit(t, after, notes) {
		if (!cats) { load().then(function () { edit(t, after, notes); }).catch(function (e) { X.toast(e.message); }); return; }
		var F = [['{greeting}', 'Greeting'], ['{first_name}', 'First name'], ['{title} {last_name}', 'Title and last name'], ['{full_name}', 'Full name'], ['{spouse_name}', 'Spouse’s name'], ['{family_name}', 'Family name'], ['{hebrew_name}', 'Hebrew name'], ['{organization}', 'Organization'], ['{birthday}', 'Upcoming birthday'], ['{donation_date}', 'Previous donation date'], ['{donation_amount}', 'Previous donation amount']];
		var d = X.dialog(t.id ? 'Edit template' : 'New template', '<h2>' + (t.id ? 'Edit template' : 'New template') + '</h2>' +
			(notes && notes.length ? '<ul class="cbm-tplnotes">' + notes.map(function (n) { return '<li>' + esc(n) + '</li>'; }).join('') + '</ul>' : '') +
			'<div class="cbm-pform"><label>Name<input name="name" maxlength="80" value="' + esc(t.name || '') + '"></label><label>Category<select name="cat">' + catSel(t.cat || 'general') + '</select></label>' +
			'<label class="w">Subject<input name="subject" maxlength="250" value="' + esc(t.subject || '') + '"></label></div>' +
			'<div class="cbm-tpled"><div class="cbm-ed" contenteditable="true" role="textbox" aria-multiline="true" aria-label="Text of the template"></div></div>' +
			'<div class="cbm-tplfill"><select aria-label="Insert a field"><option value="">Insert a field…</option>' + F.map(function (x) { return '<option value="' + x[0] + '">' + x[1] + '</option>'; }).join('') + '</select><small>Your signature is added by itself when you use the template.</small></div>' +
			'<div class="row"><button type="button" class="cbm-btn2" data-x>Cancel</button><button type="button" class="cbm-send" data-s>Save</button></div>', 'cbm-tpledit');
		var ed = $('.cbm-ed', d), rng = null, nm = $('[name=name]', d); ed.innerHTML = t.html || '';
		var keep = function () { var s = getSelection(); if (s.rangeCount && ed.contains(s.anchorNode)) rng = s.getRangeAt(0).cloneRange(); };
		ed.addEventListener('keyup', keep); ed.addEventListener('mouseup', keep); ed.addEventListener('blur', keep);
		$('.cbm-tplfill select', d).addEventListener('change', function (e) {
			var v = e.target.value; e.target.value = ''; if (!v) return;
			ed.focus(); var s = getSelection(), r = rng;
			if (!r) { r = document.createRange(); r.selectNodeContents(ed); r.collapse(false); } // never clicked into the text: at the end
			s.removeAllRanges(); s.addRange(r);
			document.execCommand('insertText', false, v); keep();
		});
		if (!nm.value) nm.focus();
		d.addEventListener('click', function (e) {
			if (!e.target.closest('[data-s]')) return;
			var v = function (n) { return $('[name=' + n + ']', d).value.trim(); }, name = v('name');
			if (!name) { X.toast('Give the template a name.'); nm.focus(); return; }
			if (!ed.textContent.trim() && !ed.querySelector('img')) { X.toast('The template is empty.'); return; }
			var same = (S.tpls || []).filter(function (x) { return x.id !== t.id && x.name.toLowerCase() === name.toLowerCase(); })[0];
			if (same && !confirm('Replace your template “' + same.name + '”?')) return;
			var old = same && t.id ? t.id : 0;
			X.post('templates', { id: same ? same.id : t.id || '', name: name, cat: v('cat'), subject: v('subject'), html: ed.innerHTML }).then(function (r) { return old ? X.post('templates/' + old + '/delete') : r; }).then(function (r) {
				S.tpls = r.items; d.close(); X.toast('Saved as the template “' + name + '”.'); if (after) after();
			}).catch(function (er) { X.toast(er.message); });
		});
	}

	/* "Make a template" on an email that was sent */
	function from(body) {
		X.toast('Getting the text…');
		Promise.all([X.post('templates/from', body), cats ? 0 : load()]).then(function (r) { var t = $('.cbm-toast'); if (t) t.remove(); edit(r[0], null, r[0].notes); }).catch(function (e) { X.toast(e.message); });
	}
	function lastSent(th) { return th.messages.filter(function (m) { return m.sent; }).pop(); }
	X.on('templates', open);
	X.on('messageActions', function () { return '<button type="button" class="cbm-btn2" data-mktpl="m" title="Use the text of this email again">' + ic('tpl') + 'Make a template</button>'; });
	X.on('threadActions', function (th) { return lastSent(th) ? '<button type="button" class="cbm-btn2" data-mktpl="t" title="Use the text of the last email you sent here again">' + ic('tpl') + 'Make a template</button>' : ''; });
	X.app.addEventListener('click', function (e) {
		var b = e.target.closest('[data-mktpl]'); if (!b) return;
		if (b.dataset.mktpl === 'm') { if (S.msg) from({ batch: S.msg.id }); return; }
		var th = S.thread, m = th && lastSent(th); if (m) from({ thread: th.id, subject: m.subject, html: m.html, to: X.people(m.to).concat(X.people(m.cc)).slice(0, 3) });
	});
})();
