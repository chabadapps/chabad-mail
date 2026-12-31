/* Settings → Sending → Automatic Shabbat and Yom Tov times (jcal.php works everything out; this only shows and saves). */
(function () {
	'use strict';
	var X = window.CBMX; if (!X) return;
	var S = X.S, esc = X.esc, api = X.api, $ = X.$;
	function refreshHolds() { return api('holds').then(function (r) { S.boot.hold = r.hold; return r; }); }
	function on(st) { return [['send', 'scheduled emails'], ['notify', 'notifications'], ['followup', 'reminders']].filter(function (k) { return +st['jcal_' + k[0]]; }).map(function (k) { return k[1]; }); }
	function summary(el) {
		if (!el) return;
		var st = X.SET(), L = on(st), has = st.jcal_lat !== '' && st.jcal_lat != null;
		if (!has || !L.length) { el.textContent = 'Off. Works out the times from the Jewish calendar and the sunset where you are.'; return; }
		el.textContent = 'On for ' + L.join(', ') + ' (' + (st.jcal_place || 'your place') + ').';
		refreshHolds().then(function (r) { if (r.next[0]) el.textContent += ' Next: ' + r.next[0].from + ' to ' + r.next[0].until + '.'; }).catch(function () {});
	}
	X.on('settingsOpen', function (d) {
		summary($('[data-jcalsum]', d));
		d.addEventListener('click', function (e) { if (e.target.closest('[data-jcal]')) dlg(function () { summary($('[data-jcalsum]', d)); }); });
		var t; d.addEventListener('change', function (e) { if (/^(shab|quiet)_/.test(e.target.dataset.s || '')) { clearTimeout(t); t = setTimeout(function () { refreshHolds().catch(function () {}); }, 1200); } });
	});
	function dlg(done) {
		var st = X.SET(), places = [], v = function (k) { return st['jcal_' + k] == null ? '' : st['jcal_' + k]; };
		var row = function (label, help, ctl) { return '<div class="cbm-setrow"><div><b>' + label + '</b>' + (help ? '<small>' + help + '</small>' : '') + '</div>' + ctl + '</div>'; };
		var chk = function (k) { return '<label class="cbm-tg"><input type="checkbox" data-j="' + k + '"' + (+v(k) ? ' checked' : '') + ' aria-label="' + k + '"><span></span></label>'; };
		var num = function (k, max) { return '<span class="jc-min"><input type="number" inputmode="numeric" min="0" max="' + max + '" data-j="' + k + '" value="' + esc(v(k)) + '"> min</span>'; };
		var d = X.dialog('Automatic Shabbat and Yom Tov times', '<button type="button" class="cbm-icon cbm-setx" data-x title="Close" aria-label="Close">' + X.ic('close') + '</button><h2>Automatic Shabbat and Yom Tov times</h2>' +
			'<p>From candle lighting until dark, by the Jewish calendar and the sunset at your place. When Yom Tov and Shabbat follow each other, it is one stretch.</p>' +
			row('Place', 'Type a city, or enter coordinates below', '<input type="text" list="jc-places" data-j="place" autocomplete="off" placeholder="City" value="' + esc(v('place')) + '"><datalist id="jc-places"></datalist>') +
			'<details class="jc-geo"' + (v('lat') !== '' && !v('place') ? ' open' : '') + '><summary>Another place: coordinates and time zone</summary>' +
			row('Latitude, longitude', 'North and east are plus, south and west are minus', '<span class="jc-min"><input type="text" inputmode="decimal" data-j="lat" aria-label="Latitude" value="' + esc(v('lat')) + '"><input type="text" inputmode="decimal" data-j="lon" aria-label="Longitude" value="' + esc(v('lon')) + '"></span>') +
			row('Time zone', 'Such as America/New_York. Empty: the app’s own time zone.', '<input type="text" data-j="tz" value="' + esc(v('tz')) + '" placeholder="' + esc((S.boot.hold || {}).tz || '') + '">') + '</details>' +
			'<div class="cbm-setsec">Wait until it is over for</div>' +
			row('Scheduled emails', 'Send later can’t be set for these times, and nothing goes out then', chk('send')) +
			row('Notifications', 'What came in arrives together afterwards', chk('notify')) +
			row('Follow-up reminders', 'They come back the next morning', chk('followup')) +
			'<div class="cbm-setsec">Times</div>' +
			row('Candle lighting', 'Minutes before sunset', num('candle', 90)) + row('Ends', 'Minutes after sunset', num('end', 120)) +
			row('Also wait until it is fully dark', 'Until the sun is 8.5 degrees below the horizon. In summer and far north this is later.', chk('dark')) +
			row('Never ends before', 'A time on the clock (optional)', '<span class="cbm-times"><input type="time" data-j="late" value="' + esc(v('late')) + '" aria-label="Never ends before"></span>') +
			row('Start earlier by', 'Extra time before candle lighting', num('before', 240)) + row('End later by', 'Extra time afterwards', num('after', 720)) +
			row('One day of Yom Tov', 'As in Israel', chk('il')) +
			'<div class="jc-next" aria-live="polite"></div>' +
			'<p class="small">These times are computed. They can be a few minutes different from your local calendar, so compare them with the Chabad times for your place and add minutes where needed. The hours you set by hand still count when they are on.</p>' +
			'<div class="row"><button type="button" class="cbm-btn2" data-jcoff>Turn off</button><button type="button" class="cbm-send" data-jcsave>Save</button></div>', 'cbm-setdlg jc-dlg');
		var F = function (k) { return $('[data-j="' + k + '"]', d); };
		var read = function () { var o = {}; d.querySelectorAll('[data-j]').forEach(function (e) { o[e.dataset.j] = e.type === 'checkbox' ? (e.checked ? 1 : 0) : e.value.trim(); }); return o; };
		api('holds/places').then(function (l) { places = l; $('#jc-places', d).innerHTML = l.map(function (p) { return '<option value="' + esc(p[0]) + '">'; }).join(''); }).catch(function () {});
		var seq = 0, tmr, preview = function () {
			var o = read(), box = $('.jc-next', d), n = ++seq;
			if (o.lat === '' || o.lon === '') { box.innerHTML = '<p class="small">Choose a place to see the next times.</p>'; return; }
			api('holds?weeks=6&' + Object.keys(o).map(function (k) { return k + '=' + encodeURIComponent(o[k]); }).join('&')).then(function (r) {
				if (n !== seq) return;
				box.innerHTML = r.next.length ? '<b>Next times</b> <small>' + esc(X.tzName(0, r.tz) || r.tz) + '</small>' + r.next.slice(0, 6).map(function (x) { return '<div><span>' + esc(x.name) + '</span><span>' + esc(x.from) + ' to ' + esc(x.until) + '</span></div>'; }).join('') : '<p class="small">Those coordinates don’t look right.</p>';
			}).catch(function () {});
		};
		d.addEventListener('input', function (e) {
			var k = e.target.dataset.j; if (!k) return;
			if (k === 'place') {
				var p = places.filter(function (x) { return x[0].toLowerCase() === e.target.value.trim().toLowerCase(); })[0];
				if (p) { F('lat').value = p[1]; F('lon').value = p[2]; F('tz').value = p[3]; F('il').checked = !!p[5]; F('candle').value = p[4] || 18; }
				else { F('lat').value = F('lon').value = F('tz').value = ''; } // never keep another city's sunset under this name
			}
			clearTimeout(tmr); tmr = setTimeout(preview, 300);
		});
		var save = function (o, msg) {
			var b = {}; Object.keys(o).forEach(function (k) { b['jcal_' + k] = o[k]; });
			return X.post('settings', b).then(function (r) { S.boot.settings = r.settings; return refreshHolds(); }).then(function () { d.close(); X.toast(msg); if (done) done(); }).catch(function (e) { X.toast('Not saved: ' + e.message); });
		};
		d.addEventListener('click', function (e) {
			if (e.target.closest('[data-jcoff]')) { save({ send: 0, notify: 0, followup: 0 }, 'Automatic times are off.'); return; }
			if (!e.target.closest('[data-jcsave]')) return;
			var o = read(), any = o.send || o.notify || o.followup;
			if (o.lat === '' || o.lon === '' || isNaN(o.lat) || isNaN(o.lon)) { X.toast(o.place ? 'That city isn’t in the list. Enter its coordinates under “Another place”.' : 'Choose a place first.'); if (o.place) $('.jc-geo', d).open = true; return; }
			if (!any) { X.toast('Choose what should wait: scheduled emails, notifications or reminders.'); return; }
			save(o, 'Saved. Compare the times with your local calendar.');
		});
		preview();
	}
})();
