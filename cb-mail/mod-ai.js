/* Writing help from Claude (ai.php). Shows only when an administrator switched it on (boot.ai).
   Whatever comes back is put on the screen as plain text and only used when the person presses a button. */
(function () {
	'use strict';
	var X = window.CBMX; if (!X) return;
	var esc = X.esc, ic = X.ic, $ = X.$;
	X.P.wand = 'M7.5 5.6L10 7 8.6 4.5 10 2 7.5 3.4 5 2l1.4 2.5L5 7zm12 9.8L17 14l1.4 2.5L17 19l2.5-1.4L22 19l-1.4-2.5L22 14zM22 2l-2.50 1.400L17 2l1.40 2.500L17 7l2.50-1.400L22 7l-1.40-2.500zm-7.63 5.290a1 1 0 0 0-1.41 0L1.29 18.960a1 1 0 0 0 0 1.410l2.34 2.340c.39.39 1.02.39 1.41 0L16.70 11.050a1 1 0 0 0 0-1.410l-2.33-2.350zm-1.03 5.490l-2.12-2.12 2.44-2.44 2.12 2.12-2.44 2.440z';
	var on = function () { return !!(X.S.boot && X.S.boot.ai); };
	var LANGS = ['English', 'Hebrew', 'Yiddish', 'Russian', 'Spanish', 'French', 'Portuguese', 'German', 'Ukrainian', 'Persian'];
	var TASKS = [['improve', 'Improve the wording'], ['shorter', 'Make it shorter'], ['warmer', 'Make it warmer'], ['pro', 'Make it more professional'], ['fix', 'Fix spelling and grammar'], ['subject', 'Suggest a subject']];
	var NAME = { translate: 'Translation', free: 'Your change', summary: 'Summary', todo: 'Things to do', reply: 'Suggested reply', followup: 'Suggested follow-up' };
	TASKS.forEach(function (t) { NAME[t[0]] = t[1]; });
	function usd(n) { return n < 0.0001 ? 'less than $0.0001' : '$' + (n < 0.1 ? n.toFixed(4) : n.toFixed(2)); }
	function costLine(d) { return 'About ' + usd(d.cost) + ' (' + (d.usage['in'] + d.usage.out).toLocaleString() + ' tokens, ' + esc(d.model) + '). This month $' + d.month.toFixed(2) + ' of $' + d.limit.toFixed(2) + '.'; }

	function changed(cw) { X.withCW(cw, X.saveDraft); } // several windows can be open: always the one that asked

	/* ---------- email HTML ↔ text with a few marks ---------- */
	var BLOCK = /^(DIV|P|UL|OL|LI|H[1-6]|BLOCKQUOTE|SECTION|ARTICLE|HEADER|FOOTER|PRE)$/;
	/** Nodes → { t: text with marks, keep: what the marks stand for } */
	function toText(nodes) {
		var keep = { L: [], B: [] };
		function atom(n) { keep.B.push(n.outerHTML); return '\n[[B' + keep.B.length + ']]\n'; }
		function wrap(m, s) { var x = s.match(/^(\s*)([\s\S]*?)(\s*)$/); return x[2] && x[2].indexOf('\n') < 0 ? x[1] + m + x[2] + m + x[3] : s; }
		function kids(n) { return Array.prototype.map.call(n.childNodes, walk).join(''); }
		function walk(n) {
			if (n.nodeType === 3) return n.nodeValue.replace(/[\s\u00a0]+/g, ' ');
			if (n.nodeType !== 1) return '';
			var T = n.tagName;
			if (T === 'BR') return '\n';
			if (/^(IMG|TABLE|HR|VIDEO|SVG)$/i.test(T) || (n.classList && n.classList.contains('cbm-acks'))) return atom(n);
			if (T === 'A' && n.getAttribute('href')) {
				if (n.querySelector('img,table') || !n.textContent.trim()) return n.querySelector('img,table') ? atom(n) : '';
				var c = n.cloneNode(false); keep.L.push(c.outerHTML); var i = keep.L.length; return '[[L' + i + ']]' + n.textContent.replace(/\s+/g, ' ') + '[[/L' + i + ']]';
			}
			if (T === 'UL' || T === 'OL') {
				var k = 0; return '\n' + Array.prototype.map.call(n.children, function (li) { k++; return (T === 'OL' ? k + '. ' : '- ') + kids(li).trim().replace(/\n+/g, ' '); }).join('\n') + '\n';
			}
			var s = kids(n);
			if (T === 'B' || T === 'STRONG' || /^H[1-6]$/.test(T)) s = wrap('**', s); else if (T === 'I' || T === 'EM') s = wrap('*', s); else if (T === 'U') s = wrap('__', s);
			if (T === 'P') return '\n' + s + '\n\n';
			return BLOCK.test(T) ? '\n' + s.replace(/^\n|\n$/g, '') + '\n' : s;
		}
		var out = '';
		nodes.forEach(function (n) { var s = walk(n); if (s.charAt(0) === '\n' && (!out || out.slice(-1) === '\n')) s = s.slice(1); out += s; });
		return { t: out.replace(/[ \t]+\n/g, '\n').replace(/\n{3,}/g, '\n\n').trim(), keep: keep };
	}
	function inline(s, keep) {
		s = esc(s).replace(/\*\*(?=\S)(.+?)\*\*/g, '<b>$1</b>').replace(/__(?=\S)(.+?)__/g, '<u>$1</u>').replace(/(^|[^*\w])\*(?=\S)([^*\n]+?)\*(?![*\w])/g, '$1<i>$2</i>');
		if (keep) s = s.replace(/\[\[L(\d+)\]\]([\s\S]*?)\[\[\/L\1\]\]/g, function (m, i, txt) { var a = keep.L[i - 1]; return a ? a.replace(/<\/a>$/i, '') + txt + '</a>' : txt; });
		return s;
	}
	/** Text with marks → simple HTML. Everything is escaped first; only our own kept pieces go back in as HTML. */
	function toHtml(t, keep) {
		var rtl = (t.match(/[\u0590-\u08ff]/g) || []).length > (t.match(/[A-Za-z]/g) || []).length ? ' dir="rtl"' : '';
		var out = [], list = '';
		var end = function () { if (list) { out.push('</' + list + '>'); list = ''; } };
		t.split('\n').forEach(function (l) {
			var b = l.trim().match(/^\[\[B(\d+)\]\]$/), li = l.match(/^\s*(?:([-•*])|(\d+)[.)])\s+(.*)$/);
			if (b && keep) { end(); out.push(keep.B[b[1] - 1] || ''); return; }
			if (li) { var k = li[1] ? 'ul' : 'ol'; if (list !== k) { end(); out.push('<' + k + rtl + (li[2] && +li[2] > 1 ? ' start="' + (+li[2]) + '"' : '') + '>'); list = k; } out.push('<li>' + inline(li[3], keep) + '</li>'); return; }
			end(); out.push(l.trim() ? '<div' + rtl + '>' + inline(l, keep).replace(/\[\[B(\d+)\]\]/g, function (m, i) { return keep ? keep.B[i - 1] || '' : m; }) + '</div>' : '<div><br></div>');
		});
		end(); return out.join('');
	}

	/* ---------- what the person wrote: everything above the signature and quoted text ---------- */
	var SIG = '.cbm-sig', QUO = '.cbm-quote,.gmail_quote,blockquote,#divRplyFwdMsg,#appendonsend,.yahoo_quoted';
	function ownNodes(ed) {
		var out = [], ns = Array.prototype.slice.call(ed.childNodes);
		for (var i = 0; i < ns.length; i++) {
			var n = ns[i];
			if (n.nodeType === 1 && (n.matches(QUO) || n.querySelector(QUO))) break;
			if (n.nodeType === 1 && (n.matches(SIG) || n.querySelector(SIG))) break;
			out.push(n);
		}
		while (out.length && !out[out.length - 1].textContent.trim() && !(out[out.length - 1].querySelector && out[out.length - 1].querySelector('img,table'))) out.pop();
		return out;
	}
	/** The part to work on: the selection (when it is only the person's own text), else all they wrote. null = nothing usable. */
	function pick(cw) {
		var sel = getSelection(), own = ownNodes(cw.ed);
		if (sel.rangeCount && !sel.isCollapsed && cw.ed.contains(sel.getRangeAt(0).commonAncestorContainer)) {
			var r = sel.getRangeAt(0), bad = Array.prototype.some.call(cw.ed.querySelectorAll(SIG + ',' + QUO), function (n) { return r.intersectsNode(n) && n.textContent.trim(); });
			if (bad) return { err: 'Select only your own text, not the signature or quoted text.' };
			var block = Array.prototype.filter.call(cw.ed.querySelectorAll('table'), function (n) { return r.intersectsNode(n); });
			if (block.length && !block.every(function (n) { var q = document.createRange(); q.selectNode(n); return r.compareBoundaryPoints(Range.START_TO_START, q) <= 0 && r.compareBoundaryPoints(Range.END_TO_END, q) >= 0; })) return { err: 'Select the whole table or set of buttons, or only the text.' };
			var f = r.cloneContents(), x = toText(Array.prototype.slice.call(f.childNodes));
			if (x.t && x.t.indexOf('\n') < 0 && !block.length) return { x: x, range: r.cloneRange(), part: 1, html: toHtml(x.t, x.keep) };
			if (x.t) { // several lines: take whole lines
				var ln = own.filter(function (n) { return r.intersectsNode(n) && (n.textContent.trim() || n.nodeType === 1); }); if (!ln.length) return null;
				var all = toText(ln); return { x: all, nodes: ln, part: ln.length < own.length ? 1 : 0, html: toHtml(all.t, all.keep) };
			}
		}
		if (!own.length) return null;
		var a = toText(own); if (!a.t) return null;
		return { x: a, nodes: own, html: toHtml(a.t, a.keep) };
	}
	function put(cw, p, html) {
		var ed = cw.ed, before = ed.innerHTML, box = document.createElement('div'); box.innerHTML = html;
		if (p.range) {
			var kids = box.children.length === 1 && box.firstChild.tagName === 'DIV' ? box.firstChild : box, fr = document.createDocumentFragment();
			while (kids.firstChild) fr.appendChild(kids.firstChild);
			p.range.deleteContents(); p.range.insertNode(fr);
		} else {
			var at = p.nodes[0]; while (box.firstChild) ed.insertBefore(box.firstChild, at);
			p.nodes.forEach(function (n) { n.remove(); });
		}
		mark(cw, before);
		changed(cw);
	}

	/* ---------- "written with AI help" strip: stays until the text is edited or accepted; undo stays available ---------- */
	function mark(cw, before) {
		var old = $('.cbm-aibar', cw.el); if (old) old.remove();
		cw.opts.ai = 1;
		var b = document.createElement('div'); b.className = 'cbm-aibar'; b.setAttribute('role', 'status');
		b.innerHTML = ic('wand') + '<span>Written with AI help. Read it before you send it.</span>' + (before != null ? '<button type="button" data-u>Undo</button>' : '') + '<button type="button" data-k>Looks good</button>';
		cw.ed.parentNode.insertBefore(b, cw.ed);
		var edited = false;
		var ok = function () {
			if (edited) return; edited = true; cw.opts.ai = 0;
			if (before == null) { b.remove(); return; }
			b.classList.add('done'); $('span', b).textContent = 'You can still go back to your own version.'; $('[data-k]', b).textContent = 'Hide';
		};
		cw.ed.addEventListener('input', ok);
		b.addEventListener('mousedown', function (e) { e.preventDefault(); });
		b.addEventListener('click', function (e) {
			if (e.target.closest('[data-u]')) {
				if (edited && !confirm('Go back to your text from before the AI change? What you typed since then is lost.')) return;
				cw.ed.removeEventListener('input', ok); cw.ed.innerHTML = before; cw.opts.ai = 0; b.remove(); changed(cw); X.fire('aiUndo', cw); return;
			}
			if (e.target.closest('[data-k]')) { if (edited) b.remove(); else { ok(); if (b.isConnected) b.remove(); changed(cw); } }
		});
	}

	/* ---------- compose window ---------- */
	X.on('composeTools', function () { return on() ? '<i></i><button type="button" class="cbm-aibtn" data-ai title="Writing help" aria-label="Writing help" aria-haspopup="true">' + ic('wand') + '</button>' : undefined; });
	X.on('compose', function (cw, d) {
		if (!on()) return;
		if (cw.opts.ai) mark(cw, null);
		var b = $('[data-ai]', cw.el); if (b) b.addEventListener('click', function () { menu(cw, b); });
	});
	function popup(b, html, host) {
		var old = $('.cbm-aipop', host); if (old) { old.remove(); return null; }
		var p = document.createElement('div'); p.className = 'cbm-fill-pop cbm-aipop'; p.innerHTML = html; host.appendChild(p);
		var off = function (e) { if (p.contains(e.target) || b.contains(e.target)) return; close(); }, key = function (e) { if (e.key === 'Escape') { e.stopPropagation(); close(); b.focus(); } };
		var close = function () { p.remove(); document.removeEventListener('mousedown', off); document.removeEventListener('keydown', key, true); };
		p.close = close; setTimeout(function () { document.addEventListener('mousedown', off); document.addEventListener('keydown', key, true); }, 0);
		return p;
	}
	function menu(cw, b) {
		var p = pick(cw);
		var pop = popup(b, '<p class="t">Writing help' + (p && p.part ? ': selected text' : '') + '</p>' +
			TASKS.map(function (t) { return '<button type="button" data-t="' + t[0] + '"><b>' + t[1] + '</b></button>'; }).join('') +
			'<div class="cbm-ailn"><select aria-label="Language">' + LANGS.map(function (l) { return '<option>' + l + '</option>'; }).join('') + '</select><button type="button" class="cbm-btn2 sm" data-t="translate">Translate</button></div>' +
			'<div class="cbm-ailn"><input type="text" maxlength="500" placeholder="Or say what to change" aria-label="What to change"><button type="button" class="cbm-btn2 sm" data-t="free">Go</button></div>' +
			'<p>Sends your subject and ' + (p && p.part ? 'the selected text' : 'the text you wrote') + ' to Anthropic (Claude), with your writing preferences. Not the signature, quoted text or recipients.</p>', $('.cbm-tools', cw.el));
		if (!pop) return;
		var lang = null; try { lang = localStorage.getItem('cbm-ai-lang'); } catch (e) {} if (lang) $('select', pop).value = lang; if (!$('select', pop).value) $('select', pop).value = 'Hebrew';
		pop.addEventListener('mousedown', function (e) { if (!/^(INPUT|SELECT|OPTION)$/.test(e.target.tagName)) e.preventDefault(); e.stopPropagation(); });
		var go = function (t) {
			var ask = $('input', pop).value.trim(), lg = $('select', pop).value;
			if (t === 'free' && !ask) { $('input', pop).focus(); return; }
			if (t === 'translate') try { localStorage.setItem('cbm-ai-lang', lg); } catch (e) {}
			pop.close();
			if (!p) { X.toast('Write something first, then ask for help with it.'); return; }
			if (p.err) { X.toast(p.err); return; }
			run(cw, p, { task: t, ask: ask, lang: lg });
		};
		pop.addEventListener('click', function (e) { var t = e.target.closest('[data-t]'); if (t) go(t.dataset.t); });
		$('input', pop).addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); e.stopPropagation(); go('free'); } });
	}
	function run(cw, p, o) {
		var was = cw.ed.innerHTML, sub = o.task === 'subject';
		var d = X.dialog(NAME[o.task], '<h2>' + ic('wand') + esc(o.task === 'translate' ? 'Translate into ' + o.lang : NAME[o.task]) + '</h2><div class="cbm-aicmp' + (sub ? ' one' : '') + '">' +
			(sub ? '' : '<div><b>' + (p.part ? 'Your selected text' : 'Your text') + '</b><div class="b">' + p.html + '</div></div>') + '<div><b>' + (sub ? 'Pick one' : 'Suggestion') + '</b><div class="b r" aria-live="polite"></div></div></div>' +
			'<p class="small c"></p><div class="row"><button type="button" class="cbm-btn2" data-x>Cancel</button><button type="button" class="cbm-btn2" data-again disabled>Try again</button>' + (sub ? '' : '<button type="button" class="cbm-send" data-use disabled>Use this</button>') + '</div>', 'cbm-aidlg');
		var box = $('.r', d), use = $('[data-use]', d), again = $('[data-again]', d), html = '', n = 0;
		var ask = function () {
			var me = ++n; box.innerHTML = '<span class="cbm-aiwait">Claude is writing…</span>'; again.disabled = true; if (use) use.disabled = true;
			X.post('ai/write', { task: o.task, ask: o.ask, lang: o.lang, text: p.x.t, subject: cw.subj.value, part: p.part || 0 }).then(function (r) {
				if (me !== n || !d.isConnected) return;
				again.disabled = false; $('.c', d).innerHTML = costLine(r);
				if (sub) { box.innerHTML = r.subjects.length ? r.subjects.map(function (s) { return '<button type="button" class="cbm-aisub" data-sub="' + esc(s) + '">' + esc(s) + '</button>'; }).join('') : 'No suggestion came back. Try again.'; return; }
				html = toHtml(r.text, p.x.keep); box.innerHTML = html; use.disabled = false; use.focus();
			}).catch(function (e) { if (me !== n || !d.isConnected) return; again.disabled = false; box.innerHTML = '<span class="cbm-aierr">' + esc(e.message) + '</span>'; });
		};
		d.addEventListener('click', function (e) {
			var s = e.target.closest('[data-sub]');
			if (s) { cw.subj.value = s.dataset.sub; cw.subj.dispatchEvent(new Event('input')); d.close(); X.toast('Subject changed.'); return; }
			if (e.target.closest('.b a')) e.preventDefault();
			if (e.target.closest('[data-again]')) ask();
			if (e.target.closest('[data-use]')) {
				if (!cw.el.isConnected) { d.close(); return; }
				if (cw.ed.innerHTML !== was) { X.toast('The email changed in the meantime. Try again.'); d.close(); return; }
				d.close(); put(cw, p, html);
			}
		});
		ask();
	}

	/* ---------- conversations ---------- */
	X.on('threadTools', function () { return on() ? '<button type="button" class="cbm-icon" data-aith title="AI help: summary, reply, things to do" aria-label="AI help" aria-haspopup="true">' + ic('wand') + '</button>' : undefined; });
	X.on('thread', function (th, view) {
		var b = $('[data-aith]', X.app); if (!b || !on()) return;
		b.addEventListener('click', function () {
			var bar = b.closest('.cbm-bar');
			var pop = popup(b, '<p class="t">AI help</p>' + [['summary', 'Summarize the conversation'], ['reply', 'Suggest a reply'], ['todo', 'List things to do'], ['followup', 'Suggest a follow-up']].map(function (t) { return '<button type="button" data-t="' + t[0] + '"><b>' + t[1] + '</b></button>'; }).join('') +
				'<div class="cbm-ailn"><input type="text" maxlength="500" placeholder="What should the reply say? (optional)" aria-label="What should the reply say"><button type="button" class="cbm-btn2 sm" data-t="reply">Reply</button></div>' +
				'<p>Sends the text of this conversation, with the senders’ names and addresses, to Anthropic (Claude). Attachments are not sent. Nothing is emailed by itself.</p>', bar);
			if (!pop) return;
			var go = function (t) { var ask = t === 'reply' ? $('input', pop).value.trim() : ''; pop.close(); thRun(th, view, t, ask); };
			pop.addEventListener('click', function (e) { var t = e.target.closest('[data-t]'); if (t) go(t.dataset.t); });
			$('input', pop).addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); go('reply'); } });
		});
	});
	function plain(html) { // an email → its text, without the earlier emails quoted under it (they are in the conversation already)
		var d = document.createElement('div'); d.innerHTML = X.clean(html).replace(/<img\b[^>]*>/gi, '');
		var full = toText(Array.prototype.slice.call(d.childNodes));
		d.querySelectorAll('.gmail_quote,.cbm-quote,blockquote,#divRplyFwdMsg,#appendonsend,.yahoo_quoted').forEach(function (q) { q.remove(); });
		var x = toText(Array.prototype.slice.call(d.childNodes)), t = x.t || full.t, keep = x.t ? x.keep : full.keep;
		var tab = document.createElement('div');
		return t.replace(/\[\[\/?L\d+\]\]/g, '').replace(/\[\[B(\d+)\]\]/g, function (m, i) { tab.innerHTML = keep.B[i - 1] || ''; return tab.textContent.replace(/\s+/g, ' ').trim(); });
	}
	function thRun(th, view, task, ask) {
		var old = $('.cbm-aibox', view); if (old) old.remove();
		var b = document.createElement('section'); b.className = 'cbm-aibox'; b.setAttribute('aria-live', 'polite');
		b.innerHTML = '<h3>' + ic('wand') + NAME[task] + '<button type="button" class="cbm-icon" data-c title="Close" aria-label="Close">' + ic('close') + '</button></h3><div class="b"><span class="cbm-aiwait">Claude is reading the conversation…</span></div><p class="small c"></p><div class="a"></div>';
		var h1 = $('h1', view); view.insertBefore(b, h1 ? h1.nextSibling : view.firstChild); b.scrollIntoView({ block: 'nearest' });
		var body = $('.b', b), acts = $('.a', b), res = null;
		var go = function () {
			acts.innerHTML = '';
			var ms; try { ms = th.messages.map(function (m) { return { from: m.from, mine: m.sent ? 1 : 0, date: X.fmt(m.date, 1), text: plain(m.html) || m.snippet || '' }; }); } catch (e) { ms = []; }
			X.post('ai/thread', { task: task, ask: ask, subject: (th.messages[0] || {}).subject || '', messages: ms }).then(function (r) {
				if (!b.isConnected) return; res = r;
				body.innerHTML = toHtml(r.text) + (r.left_out ? '<p class="small">The conversation is very long, so its oldest part was left out.</p>' : '');
				var web = (task === 'reply' || task === 'followup') && /(https?:\/\/|www\.)\S/i.test(r.text);
				if (web) body.insertAdjacentHTML('beforeend', '<p class="cbm-aierr">This text has a web address in it. Check that it is the right one before you send it.</p>');
				$('.c', b).innerHTML = costLine(r);
				acts.innerHTML = (task === 'reply' ? '<button type="button" class="cbm-send sm" data-w>Open as a reply</button>' : task === 'followup' ? '<button type="button" class="cbm-btn2 sm" data-r>' + ic('alarm') + 'Remind me in ' + r.days + ' day' + (r.days === 1 ? '' : 's') + ' if no reply</button><button type="button" class="cbm-btn2 sm" data-w>Write it now</button>' : '') +
					'<button type="button" class="cbm-btn2 sm" data-cp>Copy</button><button type="button" class="cbm-btn2 sm" data-again>Try again</button>';
			}).catch(function (e) { if (!b.isConnected) return; body.innerHTML = '<span class="cbm-aierr">' + esc(e.message) + '</span>'; acts.innerHTML = '<button type="button" class="cbm-btn2 sm" data-again>Try again</button>'; });
		};
		b.addEventListener('click', function (e) {
			var t = e.target.closest('button'); if (!t) return;
			if ('c' in t.dataset) { b.remove(); return; }
			if ('again' in t.dataset) { body.innerHTML = '<span class="cbm-aiwait">Claude is reading the conversation…</span>'; go(); return; }
			if ('cp' in t.dataset) { navigator.clipboard.writeText(res.text).then(function () { X.toast('Copied.'); }, function () { X.toast('This browser did not allow copying.'); }); return; }
			if ('w' in t.dataset) {
				var had = X.CW; X.S.thread = th; X.replyTo(X.SET().reply === 'all' && task === 'reply' ? 'replyall' : 'reply');
				var cw = X.CW; if (!cw || cw === had) return;
				var tmp = document.createElement('div'); tmp.innerHTML = toHtml(res.text);
				var first = cw.ed.firstChild; while (tmp.firstChild) cw.ed.insertBefore(tmp.firstChild, first);
				mark(cw, null); changed(cw); return;
			}
			if ('r' in t.dataset) {
				t.disabled = true; var l = th.messages[th.messages.length - 1], mine = X.mineList(), who = X.people(l.sent ? l.to : l.from).filter(function (p) { return mine.indexOf(p.email.toLowerCase()) < 0; })[0];
				X.post('followup', { acct: th.acct, id: th.id, days: res.days, subject: th.messages[0].subject || '', to: who ? who.name || who.email : '' }).then(function () { X.toast('You will be reminded in ' + res.days + ' day' + (res.days === 1 ? '' : 's') + ' if there is no reply.'); }).catch(function (er) { t.disabled = false; X.toast(er.message); });
			}
		});
		go();
	}

	/* ---------- a person's own writing preferences ---------- */
	X.on('settings', function (sec, h) {
		if (sec !== 'sending' || !on()) return;
		return '<div class="cbm-setsec">Writing help</div>' +
			'<div class="cbm-setrow cbm-aiset"><div><b>How I like to write</b><small>Used only when you ask for writing help. For example: short sentences, start with “Hi” and the first name, sign off with “All the best”.</small></div><textarea data-s="ai_style" maxlength="2000" rows="3" aria-label="How I like to write">' + esc(h.st.ai_style || '') + '</textarea></div>' +
			'<div class="cbm-setrow cbm-aiset"><div><b>Emails I wrote (optional)</b><small>Paste one or two of your own emails so suggestions sound like you. They go to Anthropic with each request; leave out anything private.</small></div><textarea data-s="ai_examples" maxlength="8000" rows="4" aria-label="Emails I wrote">' + esc(h.st.ai_examples || '') + '</textarea></div>';
	});
	X.aiText = { toText: toText, toHtml: toHtml }; // for tests and other add-ons
})();
