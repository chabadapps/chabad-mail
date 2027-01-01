/* Chabad Mail — Gmail-style page (wp-admin → Mail, and yoursite/mail). Talks to /wp-json/cbmail/v1/. */
(function () {
	'use strict';
	var C = window.CBM, app = document.getElementById('cbm-app');
	var LOGO = String((document.currentScript && document.currentScript.src) || '').replace(/app\.js[^\/]*$/, 'icons/icon-96-v3.png');
	if (!C || !app) return;

	var P = {
		mail: 'M20 4H4c-1.1 0-2 .9-2 2v12c0 1.1.9 2 2 2h16c1.1 0 2-.9 2-2V6c0-1.1-.9-2-2-2zm0 4l-8 5-8-5V6l8 5 8-5v2z',
		edit: 'M3 17.25V21h3.75L17.81 9.94l-3.75-3.75L3 17.25zM20.71 7.04a1 1 0 0 0 0-1.41l-2.34-2.34a1 1 0 0 0-1.41 0l-1.83 1.83 3.75 3.75 1.83-1.83z',
		sig: 'M14.06 9.02l.92.92L5.92 19H5v-.92l9.06-9.06M17.66 3c-.25 0-.51.1-.7.29l-1.83 1.83 3.75 3.75 1.83-1.83a.996.996 0 0 0 0-1.41l-2.34-2.34c-.2-.2-.45-.29-.71-.29zm-3.6 3.19L3 17.25V21h3.75L17.81 9.94l-3.75-3.75z',
		send: 'M2.01 21L23 12 2.01 3 2 10l15 2-15 2z',
		search: 'M15.5 14h-.79l-.28-.27A6.47 6.47 0 0 0 16 9.5 6.5 6.5 0 1 0 9.5 16c1.61 0 3.09-.59 4.23-1.57l.27.28v.79l5 4.99L20.49 19l-4.99-5zm-6 0C7.01 14 5 11.99 5 9.5S7.01 5 9.5 5 14 7.01 14 9.5 11.99 14 9.5 14z',
		pin: 'M12 2C8.13 2 5 5.13 5 9c0 5.25 7 13 7 13s7-7.75 7-13c0-3.87-3.13-7-7-7zm0 9.5a2.5 2.5 0 0 1 0-5 2.5 2.5 0 0 1 0 5z',
		eye: 'M12 4.5C7 4.5 2.73 7.61 1 12c1.73 4.39 6 7.5 11 7.5s9.27-3.11 11-7.5c-1.73-4.39-6-7.5-11-7.5zM12 17c-2.76 0-5-2.24-5-5s2.24-5 5-5 5 2.24 5 5-2.24 5-5 5zm0-8c-1.66 0-3 1.34-3 3s1.34 3 3 3 3-1.34 3-3-1.34-3-3-3z',
		clock: 'M11.99 2C6.47 2 2 6.48 2 12s4.47 10 9.99 10C17.52 22 22 17.52 22 12S17.52 2 11.99 2zM12 20c-4.42 0-8-3.58-8-8s3.58-8 8-8 8 3.58 8 8-3.58 8-8 8zm.5-13H11v6l5.25 3.15.75-1.23-4.5-2.67z',
		link: 'M3.9 12c0-1.71 1.39-3.1 3.1-3.1h4V7H7c-2.76 0-5 2.24-5 5s2.24 5 5 5h4v-1.9H7c-1.71 0-3.1-1.39-3.1-3.1zM8 13h8v-2H8v2zm9-6h-4v1.9h4c1.71 0 3.1 1.39 3.1 3.1s-1.39 3.1-3.1 3.1h-4V17h4c2.76 0 5-2.24 5-5s-2.24-5-5-5z',
		error: 'M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm1 15h-2v-2h2v2zm0-4h-2V7h2v6z',
		back: 'M20 11H7.83l5.59-5.59L12 4l-8 8 8 8 1.41-1.41L7.83 13H20v-2z',
		down: 'M5 20h14v-2H5v2zM19 9h-4V3H9v6H5l7 7 7-7z',
		drafts: 'M21.99 8c0-.72-.37-1.35-.94-1.7L12 1 2.95 6.3C2.38 6.65 2 7.28 2 8v10c0 1.1.9 2 2 2h16c1.1 0 2-.9 2-2l-.01-10zM12 13L3.74 7.84 12 3l8.26 4.84L12 13z',
		menu: 'M3 18h18v-2H3v2zm0-5h18v-2H3v2zm0-7v2h18V6H3z',
		bell: 'M12 22c1.1 0 2-.9 2-2h-4a2 2 0 0 0 2 2zm6-6v-5c0-3.07-1.64-5.64-4.5-6.32V4a1.5 1.5 0 0 0-3 0v.68C7.63 5.36 6 7.92 6 11v5l-2 2v1h16v-1l-2-2z',
		snooze: 'M7.88 3.39L6.6 1.86 2 5.71l1.29 1.53 4.59-3.85zM22 5.72l-4.6-3.86-1.29 1.53 4.6 3.86L22 5.72zM12 4a9 9 0 1 0 .01 18.01A9 9 0 0 0 12 4zm0 16c-3.87 0-7-3.13-7-7s3.13-7 7-7 7 3.13 7 7-3.13 7-7 7zm-3-9h3.63L9 15.2V17h6v-2h-3.63L15 10.8V9H9v2z',
		chart: 'M5 9.2h3V19H5zM10.6 5h2.8v14h-2.8zm5.6 8H19v6h-2.8z',
		refresh: 'M17.65 6.35A7.958 7.958 0 0 0 12 4c-4.42 0-7.99 3.58-7.99 8s3.57 8 7.99 8c3.73 0 6.84-2.55 7.73-6h-2.08A5.99 5.99 0 0 1 12 18c-3.31 0-6-2.69-6-6s2.69-6 6-6c1.66 0 3.14.69 4.22 1.78L13 11h7V4l-2.35 2.35z',
		left: 'M15.41 7.41L14 6l-6 6 6 6 1.41-1.41L10.83 12z',
		right: 'M10 6L8.59 7.41 13.17 12l-4.58 4.59L10 18l6-6z',
		attach: 'M16.5 6v11.5c0 2.21-1.79 4-4 4s-4-1.79-4-4V5a2.5 2.5 0 0 1 5 0v10.5c0 .55-.45 1-1 1s-1-.45-1-1V6H10v9.5a2.5 2.5 0 0 0 5 0V5c0-2.21-1.79-4-4-4S7 2.79 7 5v12.5c0 3.04 2.46 5.5 5.5 5.5s5.5-2.46 5.5-5.5V6h-1.5z',
		trash: 'M6 19c0 1.1.9 2 2 2h8c1.1 0 2-.9 2-2V7H6v12zM19 4h-3.5l-1-1h-5l-1 1H5v2h14V4z',
		close: 'M19 6.41L17.59 5 12 10.59 6.41 5 5 6.41 10.59 12 5 17.59 6.41 19 12 13.41 17.59 19 19 17.59 13.41 12z',
		min: 'M6 19h12v2H6z',
		max: 'M21 11V3h-8l3.29 3.29-10 10L3 13v8h8l-3.29-3.29 10-10z',
		bold: 'M15.6 10.79c.97-.67 1.65-1.77 1.65-2.79 0-2.26-1.75-4-4-4H7v14h7.04c2.09 0 3.71-1.7 3.71-3.79 0-1.52-.86-2.82-2.15-3.42zM10 6.5h3c.83 0 1.5.67 1.5 1.5s-.67 1.5-1.5 1.5h-3v-3zm3.5 9H10v-3h3.5c.83 0 1.5.67 1.5 1.5s-.67 1.5-1.5 1.5z',
		italic: 'M10 4v3h2.21l-3.42 8H6v3h8v-3h-2.21l3.42-8H18V4z',
		underline: 'M12 17c3.31 0 6-2.69 6-6V3h-2.5v8c0 1.93-1.57 3.5-3.5 3.5S8.5 12.93 8.5 11V3H6v8c0 3.31 2.69 6 6 6zm-7 2v2h14v-2H5z',
		ul: 'M4 10.5c-.83 0-1.5.67-1.5 1.5s.67 1.5 1.5 1.5 1.5-.67 1.5-1.5-.67-1.5-1.5-1.5zm0-6c-.83 0-1.5.67-1.5 1.5S3.17 7.5 4 7.5 5.5 6.83 5.5 6 4.83 4.5 4 4.5zm0 12c-.83 0-1.5.68-1.5 1.5s.68 1.5 1.5 1.5 1.5-.68 1.5-1.5-.67-1.5-1.5-1.5zM7 19h14v-2H7v2zm0-6h14v-2H7v2zm0-8v2h14V5H7z',
		ol: 'M2 17h2v.5H3v1h1v.5H2v1h3v-4H2v1zm1-9h1V4H2v1h1v3zm-1 3h1.8L2 13.1v.9h3v-1H3.2L5 10.9V10H2v1zm5-6v2h14V5H7zm0 14h14v-2H7v2zm0-6h14v-2H7v2z',
		clear: 'M3.27 5L2 6.27l6.97 6.97L6.5 19h3l1.57-3.66L16.73 21 18 19.73 3.55 5.27 3.27 5zM6 5v.18L8.82 8h2.4l-.72 1.68 2.1 2.1L14.21 8H20V5H6z',
		unsub: 'M14 8c0-2.21-1.79-4-4-4S6 5.79 6 8s1.79 4 4 4 4-1.79 4-4zm3 2v2h6v-2h-6zM2 18v2h16v-2c0-2.66-5.33-4-8-4s-8 1.34-8 4z',
		person: 'M12 12c2.21 0 4-1.79 4-4s-1.79-4-4-4-4 1.79-4 4 1.79 4 4 4zm0 2c-2.67 0-8 1.34-8 4v2h16v-2c0-2.66-5.33-4-8-4z',
		reply: 'M10 9V5l-7 7 7 7v-4.1c5 0 8.5 1.6 11 5.1-1-5-4-10-11-11z',
		check: 'M9 16.17L4.83 12l-1.42 1.41L9 19 21 7l-1.41-1.41z',
		pulse: 'M23 8c0 1.1-.9 2-2 2-.18 0-.35-.02-.51-.07l-3.56 3.55c.05.16.07.34.07.52 0 1.1-.9 2-2 2s-2-.9-2-2c0-.18.02-.36.07-.52l-2.55-2.55c-.16.05-.34.07-.52.07s-.36-.02-.52-.07l-4.55 4.56c.05.16.07.33.07.51 0 1.1-.9 2-2 2s-2-.9-2-2 .9-2 2-2c.18 0 .35.02.51.07l4.56-4.55C8.02 9.36 8 9.18 8 9c0-1.1.9-2 2-2s2 .9 2 2c0 .18-.02.36-.07.52l2.55 2.55c.16-.05.34-.07.52-.07s.36.02.52.07l3.55-3.56C19.02 8.35 19 8.18 19 8c0-1.1.9-2 2-2s2 .9 2 2z',
		inbox: 'M19 3H4.99c-1.11 0-1.98.89-1.98 2L3 19c0 1.1.88 2 1.99 2H19c1.1 0 2-.9 2-2V5c0-1.11-.9-2-2-2zm0 12h-4c0 1.66-1.35 3-3 3s-3-1.34-3-3H4.99V5H19v10z',
		star: 'M12 17.27L18.18 21l-1.64-7.03L22 9.24l-7.19-.61L12 2 9.19 8.63 2 9.24l5.46 4.73L5.82 21z',
		starb: 'M22 9.24l-7.19-.62L12 2 9.19 8.63 2 9.24l5.46 4.73L5.82 21 12 17.27 18.18 21l-1.63-7.03L22 9.24zM12 15.4l-3.76 2.27 1-4.28-3.32-2.88 4.38-.38L12 6.1l1.71 4.04 4.38.38-3.32 2.88 1 4.28L12 15.4z',
		archive: 'M20.54 5.23l-1.39-1.68C18.88 3.21 18.47 3 18 3H6c-.47 0-.88.21-1.16.55L3.46 5.23C3.17 5.57 3 6.02 3 6.5V19c0 1.1.9 2 2 2h14c1.1 0 2-.9 2-2V6.5c0-.48-.17-.93-.46-1.27zM12 17.5L6.5 12H10v-2h4v2h3.5L12 17.5zM5.12 5l.81-1h12l.94 1H5.12z',
		unread: 'M20 4H4c-1.1 0-1.99.9-1.99 2L2 18c0 1.1.9 2 2 2h16c1.1 0 2-.9 2-2V6c0-1.1-.9-2-2-2zm0 14H4V8l8 5 8-5v10zm-8-7L4 6h16l-8 5z',
		fwd: 'M12 8V4l8 8-8 8v-4H4V8z',
		replyall: 'M7 8V5l-7 7 7 7v-3l-4-4 4-4zm6 1V5l-7 7 7 7v-4.1c5 0 8.5 1.6 11 5.1-1-5-4-10-11-11z',
		dl: 'M19 9h-4V3H9v6H5l7 7 7-7zM5 18v2h14v-2H5z',
		acct: 'M9 12c2.21 0 4-1.79 4-4s-1.79-4-4-4-4 1.79-4 4 1.79 4 4 4zm0 2c-2.67 0-8 1.34-8 4v2h11.1c-.07-.32-.1-.66-.1-1 0-1.2.36-2.32.98-3.25C11.67 13.27 10.25 14 9 14zm11.71 1.29l-.71-.71V13h-2v2.41l1.71 1.71 1.42-1.42zM18 11c-2.76 0-5 2.24-5 5s2.24 5 5 5 5-2.24 5-5-2.24-5-5-5zm0 8c-1.65 0-3-1.35-3-3s1.35-3 3-3 3 1.35 3 3-1.35 3-3 3z',
		alarm: 'M22 5.72l-4.6-3.86-1.29 1.53 4.6 3.86L22 5.72zM7.88 3.39L6.6 1.86 2 5.71l1.29 1.53 4.59-3.85zM12.5 8H11v6l4.75 2.85.75-1.23-4-2.37V8zM12 4c-4.97 0-9 4.03-9 9s4.02 9 9 9a9 9 0 0 0 0-18zm0 16c-3.87 0-7-3.13-7-7s3.13-7 7-7 7 3.13 7 7-3.13 7-7 7z',
		book: 'M20 0H4v2h16V0zM4 24h16v-2H4v2zM20 4H4c-1.1 0-2 .9-2 2v12c0 1.1.9 2 2 2h16c1.1 0 2-.9 2-2V6c0-1.1-.9-2-2-2zm-8 2.75c1.24 0 2.25 1.01 2.25 2.25s-1.01 2.25-2.25 2.25S9.75 10.24 9.75 9 10.76 6.75 12 6.75zM17 17H7v-1.5c0-1.67 3.33-2.5 5-2.5s5 .83 5 2.5V17z', // 2.4.0 Contacts
		people: 'M16 11c1.66 0 2.99-1.34 2.99-3S17.66 5 16 5c-1.66 0-3 1.34-3 3s1.34 3 3 3zm-8 0c1.66 0 2.99-1.34 2.99-3S9.66 5 8 5C6.34 5 5 6.34 5 8s1.34 3 3 3zm0 2c-2.33 0-7 1.17-7 3.5V19h14v-2.5c0-2.33-4.67-3.5-7-3.5zm8 0c-.29 0-.62.02-.97.05 1.16.84 1.97 1.97 1.97 3.45V19h6v-2.5c0-2.33-4.67-3.5-7-3.5z',
		cake: 'M12 6c1.11 0 2-.9 2-2 0-.38-.1-.73-.29-1.03L12 0l-1.71 2.97c-.19.3-.29.65-.29 1.03 0 1.1.9 2 2 2zm4.6 9.99l-1.07-1.07-1.08 1.07c-1.3 1.3-3.58 1.31-4.89 0l-1.07-1.07-1.09 1.07C6.75 16.64 5.88 17 4.96 17c-.73 0-1.4-.23-1.96-.61V21c0 .55.45 1 1 1h16c.55 0 1-.45 1-1v-4.61c-.56.38-1.23.61-1.96.61-.92 0-1.79-.36-2.44-1.01zM18 9h-5V7h-2v2H6c-1.66 0-3 1.34-3 3v1.54c0 1.08.88 1.96 1.96 1.96.52 0 1.02-.2 1.38-.57l2.14-2.13 2.13 2.13c.74.74 2.03.74 2.77 0l2.14-2.13 2.13 2.13c.37.37.86.57 1.38.57 1.08 0 1.96-.88 1.96-1.96V12C21 10.34 19.66 9 18 9z',
		tpl: 'M14 2H6c-1.1 0-1.99.9-1.99 2L4 20c0 1.1.89 2 1.99 2H18c1.1 0 2-.9 2-2V8l-6-6zm2 16H8v-2h8v2zm0-4H8v-2h8v2zm-3-5V3.5L18.5 9H13z',
		gear: 'M19.14 12.94c.04-.3.06-.61.06-.94 0-.32-.02-.64-.07-.94l2.03-1.58a.49.49 0 0 0 .12-.61l-1.92-3.32a.488.488 0 0 0-.59-.22l-2.39.96c-.5-.38-1.03-.7-1.62-.94l-.36-2.54a.484.484 0 0 0-.48-.41h-3.84c-.24 0-.43.17-.47.41l-.36 2.54c-.59.24-1.13.57-1.62.94l-2.39-.96c-.22-.08-.47 0-.59.22L2.74 8.87c-.12.21-.08.47.12.61l2.03 1.58c-.05.3-.09.63-.09.94s.02.64.07.94l-2.03 1.58a.49.49 0 0 0-.12.61l1.92 3.32c.12.22.37.29.59.22l2.39-.96c.5.38 1.03.7 1.62.94l.36 2.54c.05.24.24.41.48.41h3.84c.24 0 .44-.17.47-.41l.36-2.54c.59-.24 1.13-.56 1.62-.94l2.39.96c.22.08.47 0 .59-.22l1.92-3.32c.12-.22.07-.47-.12-.61l-2.01-1.58zM12 15.6c-1.98 0-3.6-1.62-3.6-3.6s1.62-3.6 3.6-3.6 3.6 1.62 3.6 3.6-1.62 3.6-3.6 3.6z',
		out: 'M17 7l-1.41 1.41L18.17 11H8v2h10.17l-2.58 2.58L17 17l5-5zM4 5h8V3H4c-1.1 0-2 .9-2 2v14c0 1.1.9 2 2 2h8v-2H4V5z'
	};
	function ic(n) { return '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="' + P[n] + '"/></svg>'; }
	function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
	function OUT() { return String((S.boot && S.boot.outname) || 'your mail server').replace(/[<>&"']/g, ''); } // 2.2: SMTP2GO, Amazon SES, … (Settings → Chabad Mail → Outgoing mail)
	function $(s, r) { return (r || document).querySelector(s); }
	function store(k, v) { try { if (v === undefined) return JSON.parse(localStorage.getItem(k) || 'null'); if (v === null) localStorage.removeItem(k); else localStorage.setItem(k, JSON.stringify(v)); } catch (e) { return null; } }

	var BASE = C.base == null ? '/mail' : C.base; // '' on the app's own address (like mail.yourdomain.org), '/mail' on the website
	function api(path, opt) {
		opt = opt || {};
		var h = {};
		if (C.nonce) h['X-WP-Nonce'] = C.nonce;   // WordPress admin
		if (C.token) h['X-CBM-Token'] = C.token;  // password sign-in at /mail
		var o = { credentials: 'same-origin', method: opt.method || 'GET', headers: Object.assign(h, opt.headers || {}) };
		if (opt.body) o.body = opt.body;
		if (opt.signal) o.signal = opt.signal;
		var sep = C.root.indexOf('?') > -1 ? '&' : '?';
		var url = C.root + path.replace('?', sep);
		return fetch(url, o).catch(function (e) { if (navigator.onLine === false) throw new Error('No internet connection. Check your connection, then press Refresh.'); throw e; }).then(function (r) {
			return r.json().catch(function () { return null; }).then(function (d) {
				if (C.token && (r.status === 401 || r.status === 403)) { location.reload(); throw new Error('Please sign in again.'); }
				if (!r.ok) throw new Error((d && d.message) || ('Server error ' + r.status + '. Try again in a moment.'));
				return d;
			});
		});
	}

	function dt(iso) { return new Date(String(iso).replace(' ', 'T')); }
	function fmt(iso, long) {
		if (!iso) return '';
		var d = dt(iso), n = new Date();
		if (long) {
			var o = { weekday: 'short', month: 'short', day: 'numeric', hour: 'numeric', minute: '2-digit' };
			if (d.getFullYear() !== n.getFullYear()) o.year = 'numeric';
			return d.toLocaleString([], o);
		}
		if (d.toDateString() === n.toDateString()) return d.toLocaleTimeString([], { hour: 'numeric', minute: '2-digit' });
		if (d.getFullYear() === n.getFullYear()) return d.toLocaleDateString([], { month: 'short', day: 'numeric' });
		return d.toLocaleDateString();
	}
	function ago(s) { s = Math.max(0, +s || 0); return s < 120 ? s + ' second' + (s === 1 ? '' : 's') : s < 7200 ? Math.round(s / 60) + ' minutes' : s < 172800 ? Math.round(s / 3600) + ' hours' : Math.round(s / 86400) + ' days'; }
	function size(b) { return b > 1048576 ? (b / 1048576).toFixed(1) + ' MB' : Math.max(1, Math.round(b / 1024)) + ' KB'; }

	var toastT;
	function fromNow(iso) {
		var m = Math.round((dt(iso) - Date.now()) / 6e4), p = [];
		if (m < 1) return 'less than a minute from now';
		[[Math.floor(m / 1440), 'day'], [Math.floor(m % 1440 / 60), 'hour'], [m % 60, 'minute']].forEach(function (x) { if (x[0]) p.push(x[0] + ' ' + x[1] + (x[0] === 1 ? '' : 's')); });
		return (p.length > 2 ? p[0] + ', ' + p[1] + ' and ' + p[2] : p.join(' and ')) + ' from now';
	}
	function toast(msg, label, fn, ms) {
		var t = $('.cbm-toast'); if (t) t.remove();
		t = document.createElement('div'); t.className = 'cbm-toast'; t.setAttribute('role', 'status');
		t.innerHTML = '<span>' + esc(msg) + '</span>' + (label ? '<button type="button">' + esc(label) + '</button>' : '');
		if (label) t.querySelector('button').onclick = function () { t.remove(); fn(); };
		app.appendChild(t);
		clearTimeout(toastT); toastT = setTimeout(function () { t.remove(); }, ms || 9000);
	}

	/* ---------- add-ons: mod-*.js files (loaded after this one) plug in through window.CBMX ---------- */
	var HK = {};
	function on(n, fn) { (HK[n] = HK[n] || []).push(fn); }
	function fire(n) { // every listener runs; one that breaks never stops the app. Returns what they returned (without undefined)
		var a = Array.prototype.slice.call(arguments, 1), out = [];
		(HK[n] || []).forEach(function (f) { try { var r = f.apply(null, a); if (r !== undefined) out.push(r); } catch (e) { if (window.console) console.error('Chabad Mail add-on (' + n + ')', e); } });
		return out;
	}
	function fireHtml() { return fire.apply(null, arguments).join(''); }
	function post(path, data) { return api(path, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(data || {}) }); }
	var XBOX = []; // extra folders: { id, label, icon, title, count: fn, show: fn, load: fn(quiet) }
	function xbox(id) { return XBOX.filter(function (b) { return b.id === id; })[0]; }
	/** A dialog in the app's own look. Returns the element; d.close() closes it. */
	function dialog(label, html, cls) {
		var d = document.createElement('div'); d.className = 'cbm-dlg ' + (cls || '');
		d.innerHTML = '<div role="dialog" aria-label="' + esc(label) + '">' + html + '</div>';
		d.close = function () { d.remove(); document.removeEventListener('keydown', k, true); };
		var k = function (e) { if (e.key !== 'Escape') return; var all = document.querySelectorAll('.cbm-dlg'); if (all[all.length - 1] !== d) return; e.stopPropagation(); e.preventDefault(); d.close(); };
		document.addEventListener('keydown', k, true);
		d.addEventListener('click', function (e) { if (e.target === d || e.target.closest('[data-x]')) d.close(); });
		app.appendChild(d); return d;
	}

	/* ---------- state + shell ---------- */
	var S = { boot: null, box: 'sent', q: '', page: 1, view: null, items: [], more: false, counts: {}, msg: null, acct: '', gpt: [], gunread: 0, thread: null, gun: true, gcache: {}, lcache: {}, tcache: {}, nav: [], older: store('cbm-older') === '1' }; // tracking folders' "7 days / All" toggle is remembered
	var lSeq = 0;
	var GBOXES = [['inbox', 'Inbox', 'inbox'], ['starred', 'Starred', 'star'], ['snoozed', 'Snoozed', 'snooze'], ['gsent', 'Sent', 'send']];
	function hasG() { return !!(S.boot && S.boot.gmail && S.boot.gmail.length); }
	function isG(b) { return b === 'inbox' || b === 'starred' || b === 'gsent' || /^l:/.test(b); } // l:Name = one Gmail label
	function emailOf(h) { var m = String(h || '').match(/<([^>]+)>/); return (m ? m[1] : String(h || '')).trim().toLowerCase(); }
	function isGmailFrom(f) { return hasG() && S.boot.gmail.indexOf(emailOf(f)) > -1; }
	var BOXES = [['sent', 'All', 'mail'], ['opened', 'Opened', 'eye'], ['clicked', 'Clicked', 'link'], ['unopened', 'No detected open', 'clock'], ['failed', 'Failed', 'error']];

	function shell() {
		app.innerHTML =
			'<header class="cbm-top"><button type="button" class="cbm-icon cbm-burger" id="cbm-menu" aria-label="Open menu" title="Menu">' + ic('menu') + '</button><div class="cbm-logo"><img src="' + esc(LOGO) + '" alt="" width="34" height="34"><b>' + esc(C.title || 'Mail') + '</b></div>' +
			'<label class="cbm-search">' + ic('search') + '<input type="search" id="cbm-q" placeholder="Search mail" aria-label="Search mail"></label>' +
			'<button type="button" class="cbm-icon cbm-topref" id="cbm-refresh" title="Refresh (stays on this page)" aria-label="Refresh">' + ic('refresh') + '</button></header>' +
			'<nav class="cbm-rail"><button class="cbm-compose" id="cbm-new" type="button">' + ic('edit') + 'Compose</button><div id="cbm-boxes" style="display:contents"></div><hr>' +
			'<button class="cbm-nav" id="cbm-settings" type="button">' + ic('gear') + '<span>Settings</span></button>' +
			'<button class="cbm-nav" id="cbm-accts" type="button">' + ic('acct') + '<span>Accounts</span></button>' +
			'<button class="cbm-nav" id="cbm-sig" type="button">' + ic('sig') + '<span>Signature</span></button>' +
			'<button class="cbm-nav" id="cbm-notif" type="button">' + ic('bell') + '<span>Notifications</span></button>' +
			(document.body.classList.contains('wp-admin') ? '' : '<button class="cbm-nav" data-cbtour type="button">' + ic('book') + '<span>Take the tour</span></button>') +
			'<button class="cbm-nav cbm-install" id="cbm-install" type="button">' + ic('down') + '<span>Install app</span></button>' +
			(C.signout ? '<a class="cbm-nav cbm-out" href="' + esc(C.signout) + '">' + ic('out') + '<span>Sign out</span></a>' : '') +
			(C.admin ? '<a class="cbm-nav cbm-out" href="' + esc(C.admin) + '">' + ic(SA() ? 'tpl' : 'back') + '<span>' + (SA() ? 'Setup' : 'WordPress admin') + '</span></a>' : '') +
			'<p class="cbm-note">' + (hasG() ? 'Inbox shows your connected Google accounts. Mail from them is sent through Gmail; other addresses go through ' + OUT() + '.' : (OWN() ? 'Sent through ' + OUT() + '.' : 'Sent through CiviCRM (' + OUT() + ').')) + ' Opens and link clicks are tracked, and every email you send is saved on the person\'s ' + (OWN() ? 'history in Contacts' : 'CiviCRM record') + '.</p></nav>' +
			'<nav class="cbm-tabs" id="cbm-tabs" aria-label="Main folders"></nav>' +
			'<main class="cbm-main" id="cbm-main"></main>' +
			'<button type="button" class="cbm-fab" id="cbm-fab" aria-label="Compose">' + ic('edit') + '<span>Compose</span></button><div class="cbm-scrim" id="cbm-scrim"></div>';
		renderBoxes();
	}
	function renderBoxes() {
		var c = S.counts || {}, h = '';
		if (hasG()) {
			GBOXES.forEach(function (b) {
				h += '<button type="button" class="cbm-nav' + (S.box === b[0] ? ' on' : '') + (b[0] === 'inbox' && S.gunread ? ' bold' : '') + '" data-box="' + b[0] + '">' + ic(b[2]) + '<span>' + b[1] + '</span><b>' + (b[0] === 'inbox' && S.gunread ? S.gunread : '') + '</b></button>';
			});
			h += fireHtml('gboxes') + '<div class="cbm-sec">Tracking</div>';
		}
		h += '<button type="button" class="cbm-nav' + (S.box === 'activity' ? ' on' : '') + (c.new_activity ? ' bold' : '') + '" data-box="activity" title="Every open, click, delivery and unsubscribe, newest first">' + ic('pulse') + '<span>Activity</span><b>' + (c.new_activity || '') + '</b></button>';
		h += '<button type="button" class="cbm-nav' + (S.box === 'drafts' ? ' on' : '') + '" data-box="drafts">' + ic('edit') + '<span>Drafts</span><b>' + (S.draftCount || '') + '</b></button>';
		h += '<button type="button" class="cbm-nav' + (S.box === 'scheduled' ? ' on' : '') + '" data-box="scheduled">' + ic('clock') + '<span>Scheduled</span><b>' + (S.schedCount || '') + '</b></button>';
		XBOX.forEach(function (b) { if (b.show && !b.show()) return; var n = b.count ? b.count() : ''; h += '<button type="button" class="cbm-nav' + (S.box === b.id ? ' on' : '') + (n ? ' bold' : '') + '" data-box="' + b.id + '" title="' + esc(b.title || '') + '">' + ic(b.icon) + '<span>' + esc(b.label) + '</span><b>' + (n || '') + '</b></button>'; });
		// All tracked / Opened / Not opened yet / Clicked a link / Failed → one "Tracked" folder with a filter row (Activity already lists
		// every open and click). Only new failures are counted here; new opens/clicks are on Activity.
		var tOn = BOXES.some(function (b) { return b[0] === S.box; }), fN = c.new_failed || 0;
		h += '<button type="button" class="cbm-nav' + (tOn ? ' on' : '') + (fN ? ' bold' : '') + '" data-box="sent" title="' + (fN ? fN + ' failed email' + (fN > 1 ? 's' : '') + ' you haven’t looked at' : 'Every email you sent. Filter by Opened, Clicked, No detected open or Failed.') + '">' + ic('eye') + '<span>Tracked</span><b class="red">' + (fN || '') + '</b></button>';
		if (OWN()) h += '<button type="button" class="cbm-nav' + (S.box === 'contacts' ? ' on' : '') + '" data-box="contacts" title="Everyone you email: names, phone, address, birthday, notes and groups">' + ic('book') + '<span>Contacts</span><b></b></button>'; // 2.4.0
		h += '<button type="button" class="cbm-nav' + (S.box === 'people' ? ' on' : '') + '" data-box="people" title="Your most active readers, and people who have become less active">' + ic('person') + '<span>Engagement</span><b></b></button>';
		h += '<button type="button" class="cbm-nav' + (S.box === 'unsub' ? ' on' : '') + (c.new_unsub ? ' bold' : '') + '" data-box="unsub" title="People who unsubscribed from a list">' + ic('unsub') + '<span>Unsubscribed</span><b>' + (c.new_unsub || '') + '</b></button>';
		h += '<button type="button" class="cbm-nav' + (S.box === 'reports' ? ' on' : '') + '" data-box="reports">' + ic('chart') + '<span>Reports</span><b></b></button>';
		h += '<button type="button" class="cbm-nav' + (S.box === 'thisweek' ? ' on' : '') + '" data-box="thisweek" title="' + (OWN() ? 'Birthdays in the next 7 days' : 'Birthdays and yahrzeits in the next 7 days') + '">' + ic('cake') + '<span>Upcoming</span><b>' + ((S.boot && S.boot.thisweek) || '') + '</b></button>';
		$('#cbm-boxes').innerHTML = h;
		var tb = $('#cbm-tabs'); // phones: only Inbox and Tracked up top, everything else in the ☰ menu
		if (tb) tb.innerHTML = (hasG() ? '<button type="button" class="cbm-tab' + (S.box === 'inbox' ? ' on' : '') + '" data-box="inbox">' + ic('inbox') + '<span>Inbox</span>' + (S.gunread ? '<b>' + S.gunread + '</b>' : '') + '</button>' : '') +
			'<button type="button" class="cbm-tab' + (S.box === 'activity' ? ' on' : '') + '" data-box="activity">' + ic('pulse') + '<span>Activity</span>' + ((S.counts.new_activity || 0) ? '<b>' + S.counts.new_activity + '</b>' : '') + '</button>' +
			'<button type="button" class="cbm-tab' + (BOXES.some(function (b) { return b[0] === S.box; }) ? ' on' : '') + '" data-box="sent">' + ic('eye') + '<span>Tracked</span>' + ((S.counts.new_failed || 0) ? '<b class="red">' + S.counts.new_failed + '</b>' : '') + '</button>';
		try { sessionStorage.setItem('cbm-tab-box', S.box); } catch (e) {} // a refresh stays on this folder
		var on = $('#cbm-boxes .cbm-nav.on'), rail = $('.cbm-rail');
		if (on && rail && rail.scrollWidth > rail.clientWidth) { var l = on.offsetLeft - rail.offsetLeft; if (l < rail.scrollLeft || l + on.offsetWidth > rail.scrollLeft + rail.clientWidth) rail.scrollLeft = l - 60; } // phones: keep the open tab in view
	}

	/* ---------- list ---------- */
	// words for what tracking saw. Opens are a sign, never proof that someone read it; no open is never "not read"
	var CLS = { human: ['ok', 'Likely open', 'The pictures were loaded in a way that looks like a person opening it'], confirmed: ['ok', 'Interaction confirmed by reply', 'They answered this email'], proxy: ['ok', 'Opened through Gmail’s image proxy', 'It was displayed. Not proof that someone read it'],
		prefetch: ['gray', 'Apple privacy protection', 'Actual opening time unknown: Apple Mail loads pictures by itself'], possible: ['warn', 'Possible open', 'Pictures were loaded, possibly automatically'], likelyauto: ['gray', 'Likely automated', 'Several signs together point to a program'], auto: ['gray', 'Automated', 'A scanner or mail filter, not a person'] };
	function clsOf(e) { return e.class || { human: 'human', unsure: 'possible', auto: 'auto' }[e.verdict] || 'possible'; }
	function clsText(e) { // [chip color, words, explanation] for one open or click
		var k = clsOf(e), c = CLS[k] || CLS.possible;
		if (e.final === 0) return ['gray', 'Checking…', 'Just came in. In a moment it is clear whether this was a person or a scanner'];
		if (e.type === 'click') return k === 'human' ? ['ok', 'Likely click', 'Nothing about this link request looks automatic'] : k === 'confirmed' || k === 'auto' || k === 'likelyauto' ? c : ['warn', 'Possible click', 'Could be the person or an automatic check'];
		if (k === 'proxy' && /yahoo/i.test(e.client || '')) return [c[0], 'Opened through Yahoo’s image proxy', c[2]];
		return c;
	}
	function chip(c, i, t, title) { return '<span class="cbm-chip' + (c ? ' ' + c : '') + '"' + (title ? ' title="' + esc(title) + '"' : '') + '>' + (i ? ic(i) : '') + t + '</span>'; }
	function dop(r) { return (+r.opens || 0) + (+r.popens || 0); } // detected opens: likely a person, or shown through Gmail or Yahoo
	var NOOPEN = 'No open was detected. Many mail apps hide it, so this does not mean the email wasn’t read.', LIKELY = 'Opens are detected when the pictures load. A sign, not proof that someone read it.', UNSENT = 'Nobody can say whether this went out. Check before sending it again.';
	function chips(m) {
		var o = [], n = dop(m), one = m.group || m.n < 2, all = m.n + (m.group ? 1 : 0), bad = m.failed - (m.unsure || 0);
		if (m.test) o.push(chip('gray', '', 'Test', 'A test email. Tests are not counted in any numbers'));
		if (bad > 0) o.push(chip('bad', 'error', m.group || (bad === m.n && m.n > 0) ? 'Not delivered' : bad + ' not delivered'));
		if (m.unsure) o.push(chip('warn', 'error', one || m.unsure === m.n ? 'Not confirmed' : m.unsure + ' not confirmed', UNSENT));
		if (m.waiting) o.push(chip('', 'send', one || m.waiting >= m.n ? 'Sending…' : 'Sending… ' + m.waiting + ' left'));
		if (m.replied) o.push(chip('ok', 'reply', one ? 'Replied' : m.replied + ' replied', 'An answer came into your connected Gmail'));
		if (m.failed < (m.group ? 1 : m.n) && m.waiting < all) {
			if (m.noopen) o.push(chip('gray', 'eye', 'Open tracking off', 'This email was sent without open tracking'));
			else if (n) o.push(chip('ok', 'eye', one ? 'Likely open' + (n > 1 ? ' ' + n + '×' : '') : m.opened + ' of ' + m.n + ' likely opened', LIKELY));
			else if (one ? m.uopens : m.maybe) o.push(chip('warn', 'eye', one ? 'Possible open' : m.maybe + ' possible', 'Pictures were loaded, possibly automatically'));
			else if (!m.waiting && !m.replied && !m.clicks) o.push(chip('', 'clock', 'No detected open', NOOPEN));
		}
		if (m.clicks) o.push(chip('clk', 'link', m.clicks + ' click' + (m.clicks > 1 ? 's' : '')));
		else if (m.uclicks) o.push(chip('warn', 'link', m.uclicks + ' uncertain click' + (m.uclicks > 1 ? 's' : ''), 'Could be a person or a security scanner'));
		else if (m.noclick) o.push(chip('gray', 'link', 'Link tracking off', 'This email was sent without link tracking'));
		if (m.attach) o.push('<span class="cbm-chip" title="Has attachments">' + ic('attach') + '</span>');
		return o.join('');
	}
	/** Tracking status of a sent Gmail conversation (t.trk, from the server). A click opens the full history (mod-sessions.js). */
	function trackIcon(t) {
		var k = t.trk; if (!k) return '';
		var many = k.n > 1 && !k.group, w = { replied: ['ok', 'reply', 'Replied'], clicked: ['clk', 'link', 'Clicked'], opened: ['ok', 'eye', 'Likely open'], proxy: ['ok', 'eye', 'Likely open'], maybe: ['warn', 'eye', 'Possible open'], prefetch: ['gray', 'eye', 'Opening time unknown'], not: ['', 'clock', 'No detected open'], off: ['gray', 'eye', 'Open tracking off'],
			sending: ['', 'send', 'Sending…'], unsure: ['warn', 'error', 'Not confirmed'], failed: ['bad', 'error', 'Not sent'], bounced: ['bad', 'error', 'Bounced'], rejected: ['bad', 'error', 'Rejected'], spam: ['bad', 'error', 'Marked as spam'] }[k.st] || ['', 'eye', 'Tracked'];
		var txt = many && k.act ? k.act + ' of ' + k.n + ' active' : w[2];
		return '<button type="button" class="cbm-chip cbm-trk ' + w[0] + '" data-trk="' + k.id + '" title="' + esc(txt) + '. Show the full tracking history" aria-label="' + esc(txt) + ', show tracking history">' + ic(w[1]) + '<span>' + txt + '</span></button>';
	}
	function rowHtml(m) {
		var fresh = m.new_open || m.new_click;
		return '<div class="cbm-row trk' + (fresh ? ' fresh' : '') + '" data-id="' + m.id + '" tabindex="0"' + (fresh ? ' title="New ' + (m.new_click ? 'click' : 'open') + ' since you last looked"' : '') + '><div class="cbm-who">' + (fresh ? '<i class="cbm-dot"></i>' : '') + 'To: ' + pl(esc(m.names), m.pe, true) + '</div>' +
			'<div class="cbm-line"><span class="s">' + esc(m.subject || '(no subject)') + '</span><span class="p"> – ' + esc(m.snippet) + '</span></div>' +
			'<div class="cbm-chips">' + chips(m) + '</div><div class="cbm-date" title="' + esc(fmt(m.date, 1)) + '">' + fmt(m.date) + '</div></div>';
	}
	function emptyHtml() {
		var t = S.q ? 'No sent messages matched your search.' : {
			sent: 'Nothing sent yet. Click Compose to write your first email.', opened: 'No opened messages yet.',
			unopened: 'An open was detected for every message.', clicked: 'No link clicks detected yet.', failed: 'No failed messages.'
		}[S.box];
		return '<div class="cbm-empty">' + ic('mail') + esc(t) + '</div>';
	}
	function loadList(quiet) {
		var sp = splitSet();
		if (S.box === 'reports') return loadReports(quiet);
		if (S.box === 'activity') return loadActivity(quiet);
		if (S.box === 'thisweek') return loadThisWeek(quiet);
		if (S.box === 'snoozed') return loadSnoozed(quiet);
		if (S.box === 'unsub') return loadUnsub(quiet);
		if (S.box === 'people') return loadPeople(quiet);
		if (S.box === 'contacts') return loadContacts(quiet); // 2.4.0
		if (S.box === 'scheduled') return loadSched(quiet);
		if (S.box === 'drafts') return loadDrafts(quiet);
		if (isG(S.box)) return loadG(quiet);
		var xb = xbox(S.box); if (xb) { S.view = null; S.msg = null; S.thread = null; renderBoxes(); return xb.load(quiet); }
		if (!sp) { S.view = null; S.msg = null; } renderBoxes();
		var main = $('#cbm-main');
		var lkey = S.box + '|' + S.q + '|' + S.page + (S.older ? '|old' : ''), seq = ++lSeq;
		var draw = function (d) {
			S.items = d.items; S.more = d.more; S.counts = d.counts; renderBoxes();
			if (S.box === 'failed' && d.counts && d.counts.new_failed) api('failed-seen', { method: 'POST' }).then(function (r) { S.counts = r.counts; renderBoxes(); }).catch(function () {}); // seen → number clears
			S.nav = S.items.map(function (m) { return 'm' + m.id; });
			var start = (S.page - 1) * 25 + 1, end = start + S.items.length - 1;
			main.innerHTML = '<div class="cbm-bar"><button type="button" class="cbm-icon" data-act="refresh" title="Refresh">' + ic('refresh') + '</button>' +
				(S.q ? '<span>Results for “' + esc(S.q) + '”</span>' : '<div class="cbm-seg" role="group" aria-label="Show" title="Emails sent in the last 7 days, or all of them"><button type="button" data-act="days7"' + (S.older ? '' : ' class="on" aria-pressed="true"') + '>7 days</button><button type="button" data-act="daysall"' + (S.older ? ' class="on" aria-pressed="true"' : '') + '>All</button></div>') +
				((S.counts.new_opened || S.counts.new_clicked) ? '<button type="button" class="cbm-btn2 sm" data-act="seenall" title="Clear the new-activity counts">' + ic('check') + 'Mark all as seen</button>' : '') + '<span class="sp"></span>' +
				'<span>' + (S.items.length ? start + '–' + end : '') + '</span>' +
				'<button type="button" class="cbm-icon" data-act="prev" title="Newer"' + (S.page > 1 ? '' : ' disabled') + '>' + ic('left') + '</button>' +
				'<button type="button" class="cbm-icon" data-act="next" title="Older"' + (S.more ? '' : ' disabled') + '>' + ic('right') + '</button></div>' +
				'<div class="cbm-tfilter" role="group" aria-label="Show">' + BOXES.map(function (b) { var n = { opened: S.counts.new_opened, clicked: S.counts.new_clicked, failed: S.counts.new_failed }[b[0]] || 0; return '<button type="button" data-tbox="' + b[0] + '"' + (S.box === b[0] ? ' class="on" aria-pressed="true"' : '') + (n ? ' title="' + n + ' new since you last looked"' : '') + '>' + ic(b[2]) + '<span>' + b[1] + '</span>' + (n ? '<b' + (b[0] === 'failed' ? ' class="red"' : '') + '>' + n + '</b>' : '') + '</button>'; }).join('') + '</div>' +
				'<div class="cbm-scroll">' + (S.items.length ? S.items.map(rowHtml).join('') : emptyHtml()) +
				(!S.q && d.older && !S.older && !S.more ? '<div class="cbm-older"><span>Showing the last 7 days.</span><button type="button" class="cbm-btn2 sm" data-act="older">Show ' + d.older + ' older</button></div>' : '') + '</div>';
			if (S.listTop) { main.querySelector('.cbm-scroll').scrollTop = S.listTop; S.listTop = 0; }
			fire('list', main);
		};
		if (S.lcache[lkey]) { draw(S.lcache[lkey]); quiet = true; }
		else if (!quiet) main.innerHTML = '<div class="cbm-bar"></div><div class="cbm-scroll"><div class="cbm-empty">Loading…</div></div>';
		return api('messages?box=' + S.box + '&q=' + encodeURIComponent(S.q) + '&page=' + S.page + (S.older ? '&older=1' : '')).then(function (d) {
			S.lcache[lkey] = d;
			if ((S.view && !split()) || seq !== lSeq) return;
			var top = main.querySelector('.cbm-scroll') ? main.querySelector('.cbm-scroll').scrollTop : 0;
			draw(d);
			if (top) main.querySelector('.cbm-scroll').scrollTop = top;
		}).catch(function (e) { if (!quiet) main.querySelector('.cbm-scroll').innerHTML = '<div class="cbm-empty">' + esc(e.message) + '</div>'; });
	}

	/* ---------- one message ---------- */
	function statusChip(r, grp, m) {
		if (r.status === 'failed' && /^Unconfirmed: /.test(r.error || '')) return chip('warn', 'error', 'Not confirmed', UNSENT) + '<small>' + esc(r.error.replace(/^Unconfirmed: ./, function (x) { return x.slice(-1).toUpperCase(); })) + '</small>';
		if (r.status === 'failed') return chip('bad', 'error', 'Not sent') + (r.error ? '<small>' + esc(r.error) + '</small>' : '');
		if (r.status === 'queued' || r.status === 'sending') return chip('', 'send', 'Sending…');
		var note = r.delivery_note ? '<small>' + esc(r.delivery_note) + '</small>' : '', rep = r.first_reply ? chip('ok', 'reply', 'Replied', 'Interaction confirmed by reply') + '<small>' + esc(fmt(r.first_reply, 1)) + '</small>' : '';
		if (r.delivery === 'bounced') return chip('bad', 'error', 'Bounced') + note;
		if (r.delivery === 'rejected') return chip('bad', 'error', 'Rejected') + note;
		if (r.delivery === 'spam') return chip('bad', 'error', 'Marked as spam');
		var dl = r.delivery === 'delivered' ? 'Delivered' : 'Sent', off = m && m.noopen;
		if (rep) return rep;
		if (grp) return chip('', 'check', dl);
		if (r.clicks) return chip('clk', 'link', 'Clicked a link') + (dop(r) ? '' : '<small>' + (off ? 'Open tracking off' : 'No picture open detected') + '</small>');
		if (r.opens) return chip('ok', 'eye', 'Likely open', LIKELY) + (r.uclicks ? '<small>plus ' + r.uclicks + ' uncertain click' + (r.uclicks > 1 ? 's' : '') + '</small>' : '');
		if (r.popens) return chip('ok', 'eye', 'Likely open', 'Opened through the image proxy of Gmail or Yahoo. ' + LIKELY) + '<small>Through an image proxy</small>';
		if (r.uclicks) return chip('warn', 'link', 'Uncertain click') + '<small>Could be the person or a security scanner</small>';
		if (r.prefetch && r.uopens <= r.prefetch) return chip('gray', 'eye', 'Apple privacy protection') + '<small>Actual opening time unknown</small>';
		if (r.uopens) return chip('warn', 'eye', 'Possible open') + '<small>Pictures loaded, possibly automatically</small>';
		if (r.delivery === 'delayed') return chip('warn', 'clock', 'Delayed, retrying') + note;
		if (off) return chip('', 'check', dl) + '<small>Open tracking off</small>';
		return chip('', 'check', dl + ', no detected open', NOOPEN + (r.delivery === 'delivered' ? '' : ' Sent means the sending service accepted it; there is no delivery report.'));
	}
	// where.php
	var WK = { gmail: 'Location hidden by Gmail', yahoo: 'Location hidden by Yahoo Mail', scan: 'Security scanner', cloud: 'Data center, not a home or office' };
	function ccName(c) { try { return new Intl.DisplayNames(['en'], { type: 'region' }).of(c) || c; } catch (x) { return c; } }
	function langNames(l) {
		var out = [];
		String(l || '').split(',').forEach(function (p) { var c = p.split(';')[0].trim(), n = c; if (!c || c === '*') return; try { n = new Intl.DisplayNames(['en'], { type: 'language' }).of(c) || c; } catch (x) {} if (out.indexOf(n) < 0) out.push(n); });
		return out.slice(0, 4).join(', ');
	}
	function placeFull(w) { var p = [w.city, w.region].filter(Boolean).join(', '); if (w.postal) p += ' ' + w.postal; if (w.cc) p += (p ? ', ' : '') + ccName(w.cc); return p; }
	/** Their newest open/click from their own connection, on any email: shown when this one's address is not theirs. */
	function lastSeen(l) { return '<span class="ls">an earlier event came from a network near <b>' + esc(l.place) + '</b> on ' + esc(dt(l.at).toLocaleDateString([], { month: 'short', day: 'numeric' })) + ' <small>(from ' + (l.type === 'click' ? 'a click' : 'an open') + ')</small></span>'; }
	/** One line under an open/click: place · IP · provider · device. */
	function whereLine(e) {
		var w = e.where; if (!w || !e.ip) return '';
		var own = w.kind === 'real' || w.kind === 'mobile' || w.kind === 'apple';
		var place = w.kind === 'apple' ? 'Hidden by Apple' + (w.place ? ', region of ' + w.place : '') : own ? (w.place ? 'near ' + w.place : '') : (WK[w.kind] || '');
		var dev = [w.dev, w.os, w.app].filter(Boolean).join(', ');
		var bits = [place ? '<b>' + esc(place) + '</b>' : '', w.last ? lastSeen(w.last) : '', esc(e.ip), esc(w.isp), esc(dev)].filter(Boolean);
		return '<div class="cbm-wh ' + (own && w.kind !== 'apple' ? 'own' : 'not') + '" title="' + esc(w.note) + '">' + ic('pin') + '<span>' + bits.join(' · ') + '</span></div>';
	}
	/** The same and more, as rows in Details. */
	function whereRows(e) {
		var w = e.where;
		if (!w || !e.ip) return '<dt>IP address</dt><dd><small>not recorded for older activity</small></dd>';
		var own = w.kind === 'real' || w.kind === 'mobile' || w.kind === 'apple', pf = placeFull(w), h = '';
		var map = w.lat != null && w.lon != null ? ' <a href="https://www.google.com/maps?q=' + w.lat + ',' + w.lon + '&z=11" target="_blank" rel="noopener noreferrer">map</a>' : '';
		h += '<dt>' + (own ? 'Approximate network location' : 'Server location') + '</dt><dd>' + (pf ? esc((w.kind === 'apple' ? 'Region of ' : own ? 'Near ' : '') + pf) + map : '<small>unknown</small>') + '</dd>';
		if (w.last) h += '<dt>Earlier network location</dt><dd>Near ' + esc(w.last.place) + ' <small>(approximate, from ' + (w.last.type === 'click' ? 'a click' : 'an open') + ' on ' + esc(fmt(w.last.at, 1)) + ', not from this one)</small></dd>';
		h += '<dt>Whose address</dt><dd>' + esc(w.note) + '</dd>';
		if (w.tz) { var lt = ''; try { lt = dt(e.at).toLocaleString([], { timeZone: w.tz, weekday: 'short', hour: 'numeric', minute: '2-digit' }); } catch (x) {} h += '<dt>Time zone</dt><dd>' + esc(w.tz.replace(/_/g, ' ')) + (lt ? ' <small>(' + esc(lt) + ' their time)</small>' : '') + '</dd>'; }
		h += '<dt>IP address</dt><dd>' + esc(e.ip) + '</dd>';
		if (w.isp) h += '<dt>Provider</dt><dd>' + esc(w.isp) + (w.asn ? ' <small>(AS' + w.asn + ')</small>' : '') + '</dd>';
		if (e.host) h += '<dt>Network</dt><dd>' + esc(e.host) + '</dd>';
		if (w.dev || w.os) h += '<dt>Device</dt><dd>' + esc([w.dev, w.os].filter(Boolean).join(', ')) + '</dd>';
		if (w.app) h += '<dt>App</dt><dd>' + esc(w.app) + '</dd>';
		if (w.lang && langNames(w.lang)) h += '<dt>Language</dt><dd>' + esc(langNames(w.lang)) + '</dd>';
		if (w.ref) h += '<dt>Came from</dt><dd>' + esc(w.ref) + '</dd>';
		return h;
	}
	function trackHtml(m) {
		var g = m.group, multi = m.recipients.length > 1 && !g, who = {};
		var wem = {}; m.recipients.forEach(function (r) { who[r.id] = r.name || r.email; wem[r.id] = r.email; });
		if (g) who[g.id] = '';
		var opened = m.recipients.filter(dop).length;
		var rows = m.recipients.map(function (r) {
			var last = m.events.filter(function (e) { return e.msg_id === r.id && ['human', 'proxy', 'confirmed'].indexOf(e.class) > -1; }).map(function (e) { return e.at; }).concat([r.last_open, r.last_click]).filter(Boolean).sort().pop();
			return '<tr data-mid="' + r.id + '"><td>' + pl(esc(r.name || r.email), r.email) + (r.kind && r.kind !== 'to' ? ' <span class="cbm-kind">' + (r.kind === 'cc' ? 'Cc' : 'Bcc') + '</span>' : '') + (r.name ? '<small>' + pl(esc(r.email), r.email) + '</small>' : '') + (r.civi ? '<small><a href="' + esc(r.civi) + '" target="_blank">CiviCRM record</a></small>' : '') + '</td>' +
				'<td>' + statusChip(r, g, m) + '</td><td data-l="Opens">' + (g ? '·' : m.noopen ? '<small>off</small>' : (dop(r) || '–') + (r.uopens > (r.popens || 0) ? ' <small class="u" title="Possible opens">+' + (r.uopens - (r.popens || 0)) + '?</small>' : '')) + '</td><td data-l="Clicks">' + (g ? '·' : m.noclick ? '<small>off</small>' : (r.clicks || '–') + (r.uclicks ? ' <small class="u">+' + r.uclicks + '?</small>' : '')) + '</td><td data-l="Last">' + (g ? '' : (last ? esc(fmt(last, 1)) : '–')) + '</td></tr>';
		}).join('');
		var tl = m.events.map(function (e) {
			var name = multi ? pl(esc(who[e.msg_id]), wem[e.msg_id]) + ' ' : '';
			var D = { delivered: 'Delivered to their mail server', bounce: 'Bounced', delayed: 'Delivery delayed, retrying', reject: 'Rejected by ' + OUT(), spam: 'Marked as spam', unsubscribe: 'Unsubscribed', resubscribe: 'Resubscribed' };
			var dest = e.url ? '<span class="u">' + esc(e.url) + '</span>' + (e.via_old ? ' <small>(through a link quoted from an earlier email)</small>' : '') : '';
			var what = e.type === 'open'
				? (multi ? name : '') + 'Pictures loaded' + (e.client ? ' <small>(' + esc(e.client) + ')</small>' : '')
				: e.type === 'click'
				? (multi ? name : '') + 'Link requested: ' + dest
				: (multi ? name + '— ' : '') + esc(D[e.type] || e.type) + (e.url ? ' <small>(' + esc(e.url) + ')</small>' : '');
			var v = e.type === 'open' || e.type === 'click' ? clsText(e) : null, lab = v ? ' <span class="cbm-chip ' + v[0] + ' vd" title="' + esc(v[2]) + '">' + v[1] + '</span>' : '';
			var exact = dt(e.at).toLocaleString([], { weekday: 'short', month: 'short', day: 'numeric', year: 'numeric', hour: 'numeric', minute: '2-digit', second: '2-digit' });
			var det = (e.type === 'open' || e.type === 'click') ? '<details><summary>Details</summary><dl>' +
				'<dt>Why</dt><dd>' + esc(e.reason || (e.auto ? 'Automatic check (older rule)' : '—')) + '</dd>' +
				'<dt>Exact time</dt><dd>' + esc(exact) + ' <small>(' + esc(ago(e.sec)) + ' after sending)</small></dd>' +
				(e.type === 'click' ? '<dt>Link</dt><dd>Link ' + (e.link == null ? '?' : e.link) + ': ' + esc(e.url || '') + '</dd>' : '') +
				whereRows(e) +
				'<dt>Browser text</dt><dd>' + esc(e.ua || '(none given)') + '</dd></dl></details>' : '';
			return '<li class="' + (e.verdict === 'auto' ? 'auto' : e.verdict === 'unsure' ? 'unsure' : '') + '"><time>' + esc(fmt(e.at, 1)) + '</time><span>' + what + lab + whereLine(e) + det + '</span></li>';
		}).join('');
		tl += '<li><time>' + esc(fmt(m.date, 1)) + '</time><span>Sent' + (m.sent_by ? ' by ' + esc(m.sent_by) : '') + (m.via === 'gmail' ? ' from Gmail' : ' through ' + OUT()) + '</span></li>';
		var gn = g ? dop(g) : 0, sum = g ? (m.noopen ? 'Open tracking off' : gn ? 'Likely open ' + gn + '×' : 'No detected open') + (g.clicks ? ' · ' + g.clicks + ' click' + (g.clicks > 1 ? 's' : '') : '') + (g.uclicks ? ' · ' + g.uclicks + ' uncertain' : '') + '. Sent as one email, so opens and clicks count for everyone together' : m.noopen ? 'Open tracking off' : multi ? opened + ' of ' + m.recipients.length + ' likely opened' : '';
		if (m.noclick) sum += (sum ? ' · ' : '') + 'Link tracking off';
		return '<section class="cbm-track"><h3>' + ic('eye') + 'Tracking <span>' + esc(sum) + '</span></h3>' +
			'<table><thead><tr><th>Recipient</th><th>Status</th><th>Opens</th><th>Clicks</th><th>Last activity</th></tr></thead><tbody>' + rows + '</tbody></table>' +
			'<div data-sess="' + m.id + '"></div>' +
			'<details class="cbm-evs"' + (+SET().sess_win === 0 ? ' open' : '') + '><summary>Every single event (' + m.events.length + (m.events.length >= 300 ? ' newest' : '') + ')</summary>' +
			'<p class="cbm-evn">Opens are detected when the pictures load, so they are approximate: some mail apps load pictures on their own and others block them. “Automated” is a scanner or mail filter and never counts. Your own views aren’t counted. Places are the approximate location of the internet network, not of the person; Gmail, Yahoo and Apple hide it. City data: <a href="https://db-ip.com" target="_blank" rel="noopener noreferrer">DB-IP</a>.</p>' +
			'<ul class="cbm-tl">' + tl + '</ul></details></section>';
	}
	function recipLine(rs, sep) {
		var cut = function (l) { return l.length > 8 ? '<span class="cbm-rl">' + l.slice(0, 6).join(', ') + ' <button type="button" class="cbm-more" data-more="' + esc(l.join(', ')) + '">and ' + (l.length - 6) + ' more</button></span>' : l.join(', '); }; // long lists folded (phones)
		if (sep) return 'to each person separately (' + rs.length + '): ' + cut(rs.map(function (r) { return pl(esc(r.name || r.email), r.email); }));
		var parts = [];
		[['to', 'to'], ['cc', 'cc'], ['bcc', 'bcc']].forEach(function (k) {
			var l = rs.filter(function (r) { return (r.kind || 'to') === k[0]; }).map(function (r) { return pl(esc(r.name || r.email), r.email); });
			if (l.length) parts.push(k[1] + ' ' + cut(l));
		});
		return parts.join(' · ');
	}
	function openMsg(id, quiet) {
		S.view = id; renderBoxes();
		var main = rpane();
		if (!quiet) main.innerHTML = '<div class="cbm-bar"></div><div class="cbm-scroll"><div class="cbm-empty">Loading…</div></div>';
		return api('messages/' + id).then(function (m) {
			if (S.view !== id) return;
			S.msg = m;
			var fm = m.from.match(/^\s*"?([^"<]*?)"?\s*<([^>]+)>/) || [null, m.from, ''];
			var nop = m.group ? 0 : m.recipients.filter(function (r) { return !m.noopen && !r.opens && !r.uopens && !r.clicks && !r.first_reply && r.status === 'sent' && ['bounced', 'rejected', 'spam'].indexOf(r.delivery) < 0; }).length;
			var atts = m.attachments.length ? '<div class="cbm-atts">' + m.attachments.map(function (a) { return '<span class="cbm-att">' + ic('attach') + esc(a.name) + ' <small>' + size(a.size) + '</small></span>'; }).join('') + '</div>' : '';
			var top = main.querySelector('.cbm-scroll') ? main.querySelector('.cbm-scroll').scrollTop : 0;
			main.innerHTML = '<div class="cbm-bar"><button type="button" class="cbm-icon" data-act="back" title="Back to the list">' + ic('back') + '</button>' +
				'<button type="button" class="cbm-icon" data-act="reload" title="Refresh">' + ic('refresh') + '</button><span class="sp"></span>' + navHtml() + '</div>' +
				'<div class="cbm-scroll"><div class="cbm-view"><h1>' + esc(m.subject || '(no subject)') + '</h1>' +
				'<div class="cbm-meta"><div class="cbm-av">' + esc((fm[1] || '?').trim().charAt(0).toUpperCase()) + '</div><div class="w"><div class="f">' + esc(fm[1]) + (fm[2] ? ' <small>&lt;' + esc(fm[2]) + '&gt;</small>' : '') + '</div>' +
				'<div class="to">' + recipLine(m.recipients, m.separate) + '</div></div><div class="d">' + esc(fmt(m.date, 1)) + '</div></div>' +
				trackHtml(m) + '<iframe class="cbm-body-frame" title="Message" sandbox="allow-same-origin allow-popups allow-popups-to-escape-sandbox"></iframe>' + atts +
				'<div class="cbm-actions"><button type="button" class="cbm-btn2" data-act="follow">' + ic('reply') + 'Follow up</button>' +
				(nop ? '<button type="button" class="cbm-btn2" data-act="resend" title="A copy of this email, ready to send again to the people who haven’t opened it">' + ic('send') + (m.recipients.length > 1 ? 'Resend to ' + nop + ' with no detected open' : 'Resend') + '</button>' : '') +
				(m.gthread && isGmailFrom(m.from) ? '<button type="button" class="cbm-btn2" data-act="mremind" data-fu="' + esc(fuKey(emailOf(m.from), m.gthread)) + '">' + ic('alarm') + '<span>Remind me if no reply</span></button>' : '') + fireHtml('messageActions', m) + '</div></div></div>';
			if (!m.group && m.recipients.length === 1) personPanel(m.recipients[0].email.toLowerCase());
			if (!m.group && m.recipients.length > 2 && nop) api('resend', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ id: m.id, mode: 'regulars', dry: 1 }) }).then(function (d) {
				var bar = S.view === id && $('.cbm-actions', main); if (!bar || !d.n || $('[data-act="nudge"]', bar)) return;
				bar.insertAdjacentHTML('beforeend', '<button type="button" class="cbm-btn2" data-act="nudge" title="A copy for people who usually open your emails but missed this one">' + ic('pulse') + 'Nudge ' + d.n + ' regular reader' + (d.n > 1 ? 's' : '') + ' who missed it</button>');
			}).catch(function () {});
			if (S.focusMsg && !quiet) { var fr = main.querySelector('tr[data-mid="' + S.focusMsg + '"]'); if (fr) { fr.classList.add('cbm-hl'); setTimeout(function () { fr.scrollIntoView({ block: 'center' }); }, 30); } }
			S.focusMsg = 0;
			markRemind();
			fire('message', m, $('.cbm-view', main));
			if (quiet) main.querySelector('.cbm-scroll').scrollTop = top;
			var f = main.querySelector('iframe');
			f.onload = function () { try { f.style.height = (f.contentDocument.documentElement.scrollHeight + 10) + 'px'; swipeOn(f.contentDocument); } catch (e) {} };
			f.srcdoc = '<!doctype html><html><head><meta charset="utf-8"><base target="_blank"><style>body{margin:0;font-family:Arial,Helvetica,sans-serif;font-size:14px;line-height:1.5;color:#222;overflow-wrap:anywhere}a{color:#1155cc}img{max-width:100%;height:auto}blockquote{margin:0 0 0 .8ex;border-left:1px solid #ccc;padding-left:1ex}</style></head><body>' + m.html + '</body></html>';
		}).catch(function (e) { if (!quiet) main.querySelector('.cbm-scroll').innerHTML = '<div class="cbm-empty">' + esc(e.message) + '</div>'; });
	}

	/* ---------- compose ---------- */
	var CW = null, DRAFT = 'cbm-draft', KINDS = ['to', 'cc', 'bcc'], LABEL = { to: 'To', cc: 'Cc', bcc: 'Bcc' };
	var TOOLS = [['bold', 'bold', 'Bold (Ctrl+B)'], ['italic', 'italic', 'Italic (Ctrl+I)'], ['underline', 'underline', 'Underline (Ctrl+U)'], 0,
		['link', 'link', 'Insert link'], ['ul', 'insertUnorderedList', 'Bulleted list'], ['ol', 'insertOrderedList', 'Numbered list'], 0,
		['clear', 'removeFormat', 'Remove formatting'], ['person', 'name', 'Insert a field: the name, greeting, family and other details of each person'], ['tpl', 'tpl', 'Templates: use a saved email, or save this one']];
	function sigHtml(from) { var s = sigFor(from); return s ? '<div><br></div><div class="cbm-sig">' + s + '</div>' : ''; }
	// Several messages can be open at once. CW is the one being used; clicking into another window makes that one CW.
	var CWS = [], CW_MAX = 3;
	function withCW(cw, fn) { if (CWS.indexOf(cw) < 0) return; var o = CW; CW = cw; try { return fn(); } finally { if (CW === cw) CW = CWS.indexOf(o) > -1 ? o : (CWS.indexOf(cw) > -1 ? cw : CWS[CWS.length - 1] || null); } }
	function soon(fn, ms) { var cw = CW; setTimeout(function () { withCW(cw, fn); }, ms || 0); } // later, for the window it was asked from
	function cwFocus(cw) { if (CW === cw || CWS.indexOf(cw) < 0) return; CW = cw; }
	function cwShow(cw) { CWS.forEach(function (c) { if (c !== cw) { c.el.classList.add('min'); c.el.classList.remove('max'); } }); CW = cw; cw.el.classList.remove('min'); cw.el.classList.add('max'); cwPlace(); }
	function cwDrop(cw) { var i = CWS.indexOf(cw); if (i > -1) CWS.splice(i, 1); cw.el.remove(); if (CW === cw) CW = CWS[CWS.length - 1] || null; cwPlace(); }
	function cwPlace() { // minimized windows sit side by side (stacked on a phone)
		var n = 0; CWS.forEach(function (c) { var m = c.el.classList.contains('min') && c.el.style.display !== 'none'; c.el.style.setProperty('--cwn', m ? n++ : 0); });
	}
	function hasC(cw) { return withCW(cw, hasContent); }
	function allAddr() { return CW ? CW.f.to.list.concat(CW.f.cc.list, CW.f.bcc.list) : []; }
	function hasContent() { return CW && (allAddr().length || CW.subj.value.trim() || CW.ed.textContent.trim().length > (S.boot.signature ? 1 : 0) && CW.ed.innerHTML !== CW.start || CW.files.length); }

	function compose(pre) {
		var same = pre && pre.draftId && CWS.filter(function (c) { return String(c.draftId) === String(pre.draftId); })[0];
		if (same) { cwShow(same); return; }
		var blank = CWS.filter(function (c) { return !c.busy && !c.draftId && !hasC(c); })[0]; // an empty window is used again
		if (blank && !pre) { cwShow(blank); blank.ed.focus(); return; }
		if (blank) cwDrop(blank);
		if (CWS.filter(function (c) { return !c.busy; }).length >= CW_MAX) { toast('You have ' + CW_MAX + ' messages open. Close or save one first.'); return; }
		CWS.forEach(function (c) { c.el.classList.add('min'); c.el.classList.remove('max'); });
		var draft = null;
		var el = document.createElement('div'); el.className = 'cbm-cw max';
		var tools = TOOLS.map(function (t) { return t ? '<button type="button" data-cmd="' + t[1] + '" title="' + esc(t[2]) + '" aria-label="' + esc(t[2]) + '">' + ic(t[0]) + '</button>' : '<i></i>'; }).join('');
		var rows = KINDS.map(function (k) {
			return '<div class="cbm-f" data-k="' + k + '"' + (k === 'to' ? '' : ' hidden') + '><label>' + LABEL[k] + '</label><div class="cbm-to"><input type="text" autocomplete="off" aria-label="' + LABEL[k] + '" spellcheck="false"></div>' +
				(k === 'to' ? '<span class="cbm-ccb"><button type="button" data-show="cc" title="Add Cc recipients">Cc</button><button type="button" data-show="bcc" title="Add Bcc recipients (hidden from everyone else)">Bcc</button></span>' : '') + '</div>';
		}).join('');
		el.innerHTML = '<div class="cbm-cwh" data-cw="toggle"><span>New message</span><small class="cbm-saved"></small><button type="button" data-cw="min" title="Minimize">' + ic('min') + '</button><button type="button" data-cw="max" title="Full screen">' + ic('max') + '</button><button type="button" data-cw="close" title="Close without saving">' + ic('close') + '</button></div>' +
			'<div class="cbm-f"><label>From</label><select aria-label="From">' + S.boot.from.map(function (f) { return '<option value="' + esc(f) + '">' + esc(f.replace(/"/g, '')) + '</option>'; }).join('') + '</select></div>' +
			rows +
			'<div class="cbm-f cbm-savef" hidden><label>New contacts</label><select class="cbm-save" aria-label="New people (not in ' + CRMN() + ' yet)" title="What to do with people on this email who are not in ' + CRMN() + ' yet">' + (OWN() ? '<option value="civi">New people: add to Contacts</option>' : '<option value="civi">New people: add to CiviCRM</option><option value="mail">New people: Chabad Mail only</option>') + '<option value="none">New people: don’t save</option></select>' +
			'<input type="text" class="cbm-tag" list="cbm-tags" maxlength="60" placeholder="Tag this group (optional)" aria-label="Tag this group" title="Saves everyone on this email under this name (' + (OWN() ? 'a group in Contacts' : 'a CiviCRM tag, and a list in Chabad Mail') + '). Type the name in To next time to add them all."><datalist id="cbm-tags">' + (S.boot.tags || []).map(function (t) { return '<option value="' + esc(t) + '">'; }).join('') + '</datalist><small class="cbm-newn"></small></div>' +
			'<div class="cbm-f"><input type="text" class="cbm-subj" placeholder="Subject" aria-label="Subject"></div>' +
			'<div class="cbm-tools">' + tools + fireHtml('composeTools') + '</div>' +
			'<div class="cbm-ed" contenteditable="true" role="textbox" aria-multiline="true" aria-label="Message body" data-ph="Write your message…"></div>' +
			'<div class="cbm-cw-atts"></div>' +
			'<div class="cbm-cwf"><button type="button" class="cbm-send">Send</button><button type="button" class="cbm-icon cbm-later" data-cw="later" title="Send later" aria-label="Send later">' + ic('clock') + '</button><button type="button" class="cbm-btn2 sm" data-cw="save" title="Save in Drafts without sending">Save draft</button><button type="button" class="cbm-btn2 sm cbm-testbtn" data-cw="test" title="Send one test copy to the From address">Send test</button><button type="button" class="cbm-icon" data-cw="attach" title="Attach files">' + ic('attach') + '</button><button type="button" class="cbm-icon" data-cw="more" title="Options for this email" aria-label="Options for this email">' + ic('gear') + '</button><input type="file" multiple hidden>' +
			'<label class="cbm-sep" hidden title="Each person gets a private copy with only their address on it. Nobody sees who else got it, and each person is tracked separately."><input type="checkbox"> Send separately</label><span class="sp"></span><span class="hint"></span><button type="button" class="cbm-icon" data-cw="discard" title="Discard">' + ic('trash') + '</button></div>';
		app.appendChild(el);
		CW = { el: el, f: {}, files: [], sel: $('select', el), subj: $('.cbm-subj', el), ed: $('.cbm-ed', el), atts: $('.cbm-cw-atts', el), file: $('input[type=file]', el), send: $('.cbm-send', el), title: $('.cbm-cwh span', el) };
		CWS.push(CW); (function (cw) { ['pointerdown', 'focusin', 'keydown', 'click'].forEach(function (n) { el.addEventListener(n, function () { cwFocus(cw); }, true); }); })(CW);
		cwPlace();
		KINDS.forEach(function (k) { var row = $('.cbm-f[data-k="' + k + '"]', el); CW.f[k] = { k: k, row: row, list: [], box: $('.cbm-to', row), input: $('.cbm-to input', row) }; });
		var d = draft || pre || {};
		CW.reply = d.reply || null;
		CW.opts = Object.assign({}, d.opts || {}); // per-message choices (tracking, mailing list…): saved with drafts and schedules, sent as "opts"
		CW.draftId = d.draftId || null; CW.draftNew = !d.draftId; // Discard removes a draft only if this window made it
		CW.draftVer = d.ver || '';   // the saved version this editor started from (server refuses to overwrite a newer one)
		var from = d.from || S.boot.default_from || S.boot.last_from; // Settings → Default From (blank = the address used last)
		if (from) for (var fi = 0; fi < S.boot.from.length; fi++) if (emailOf(S.boot.from[fi]) === emailOf(from)) { CW.sel.value = S.boot.from[fi]; break; }
		KINDS.forEach(function (k) { (d[k] || []).forEach(function (r) { addAddr(k, r, true); }); if (k !== 'to' && CW.f[k].list.length) showRow(k, false); });
		CW.subj.value = d.subject || '';
		CW.ed.innerHTML = d.html != null ? d.html : sigHtml();
		CW.start = CW.ed.innerHTML;
		setTitle(); viaHint();
		if (d.separate !== undefined) { sepUpdate(); $('.cbm-sep input', CW.el).checked = !!d.separate; viaHint(); }
		var svs = $('.cbm-save', CW.el); svs.value = d.save || SET().save || 'civi'; if (!svs.value) svs.value = 'civi';
		svs.addEventListener('change', function () { saveDraft(); saveUpdate(); });
		$('.cbm-tag', CW.el).value = d.tag || '';
		$('.cbm-tag', CW.el).addEventListener('change', function () { saveDraft(); });
		saveUpdate();
		if (pre && pre.files) pre.files.forEach(function (f) { CW.files.push(f); if (!f.srv && f instanceof Blob) checkFile(f); });
		if (CW.files.length) drawFiles();
		wireCompose();
		(CW.f.to.list.length ? (CW.subj.value ? CW.ed : CW.subj) : CW.f.to.input).focus();
		if (CW.f.to.list.length && CW.subj.value) placeCaretStart(CW.ed);
		fire('compose', CW, d);
		if (!d.reply && !d.draftId) sepTip(CW);
	}
	/* The first new email in this browser: you can write to several people, and "Send separately" gives each of them their own copy. */
	function sepTip(cw) {
		var KEY = 'cbm-tip-sep' + (window.CBTOUR_ID || '');
		try { if (localStorage.getItem(KEY)) return; } catch (e) { return; }
		if (window.CBTOUR_ON) { setTimeout(function () { if (cw.el.isConnected) sepTip(cw); }, 1000); return; } // after the tour (tour.js)
		if ($('.cbm-dlg')) return;
		var auto = SET().sep === undefined || !!+SET().sep, d = document.createElement('div'); d.className = 'cbm-dlg cbm-septip';
		d.innerHTML = '<div role="dialog" aria-modal="true" aria-labelledby="cbm-st-h" aria-describedby="cbm-st-p"><h2 id="cbm-st-h">Writing to more than one person?</h2>' +
			'<div class="st-pic" aria-hidden="true"><div><small>To</small><b><i>S</i>Sarah</b><b><i>D</i>David</b></div><span><svg viewBox="0 0 24 24"><path d="M9 16.170L4.830 12l-1.420 1.410L9 19 21 7l-1.410-1.410z"/></svg>Send separately</span></div>' +
			'<p id="cbm-st-p">Add two or more email addresses in <b>To</b>, and <b>Send separately</b> shows up at the bottom' + (auto ? ', already checked' : '') + '.</p>' +
			'<ul><li><b>Checked:</b> each person gets their own email. Nobody sees who else got it, and you see who opened it.</li><li><b>Not checked:</b> one email to everyone, and they see each other’s addresses.</li></ul>' +
			'<div class="row"><button type="button" class="cbm-send" data-ok>Got it</button></div></div>';
		var done = function () {
			try { localStorage.setItem(KEY, '1'); } catch (e) {}
			d.remove(); document.removeEventListener('keydown', key, true);
			if (cw.el.isConnected) (cw.f.to.list.length ? cw.subj : cw.f.to.input).focus();
		};
		var key = function (e) { if (e.key === 'Escape') { e.stopPropagation(); e.preventDefault(); done(); } else if (e.key === 'Tab') { e.preventDefault(); $('[data-ok]', d).focus(); } };
		document.addEventListener('keydown', key, true);
		d.addEventListener('click', function (e) { if (e.target === d || e.target.closest('[data-ok]')) done(); });
		app.appendChild(d); $('[data-ok]', d).focus();
	}
	function showRow(k, focus) {
		CW.f[k].row.hidden = false;
		var b = $('[data-show="' + k + '"]', CW.el); if (b) b.hidden = true;
		if (focus) CW.f[k].input.focus();
	}
	function placeCaretStart(node) { try { var r = document.createRange(); r.setStart(node, 0); r.collapse(true); var s = getSelection(); s.removeAllRanges(); s.addRange(r); } catch (e) {} }
	function setTitle() { CW.title.textContent = CW.subj.value.trim() || 'New message'; }
	var draftT;
	// Drafts are saved on the server (Drafts folder): a moment after each change, and when the window is closed.
	// no autosave. Changes only mark the message as unsaved; the Save button saves it, X closes without saving.
	function saveDraft() { if (!CW) return; CW.dirty = true; if (CW.rid) { CW.oldRid = CW.rid; CW.rid = null; } if (!CW.conflict) setSaved(CW, 'Not saved'); }
	function askClose() {
		if (!CW) return;
		if (!hasContent()) { closeCW(true); return; }
		if ($('.cbm-closeask')) return;
		var cw = CW, d = document.createElement('div'); d.className = 'cbm-dlg cbm-closeask';
		d.innerHTML = '<div role="dialog" aria-label="Save this email?"><h2>' + ic('drafts') + 'Save this email?</h2>' +
			'<p>It hasn’t been sent. Save it to Drafts to finish later, or discard it.</p>' +
			'<div class="row"><button type="button" class="cbm-btn2" data-c="discard">Discard</button><button type="button" class="cbm-btn2" data-c="cancel">Cancel</button>' +
			'<button type="button" class="cbm-send" data-c="save">Save draft</button></div></div>';
		var done = function () { d.remove(); document.removeEventListener('keydown', esc1, true); };
		var esc1 = function (e) { if (e.key === 'Escape') { e.stopPropagation(); e.preventDefault(); done(); } };
		document.addEventListener('keydown', esc1, true);
		d.addEventListener('click', function (e) {
			var b = e.target.closest('[data-c]');
			if (e.target === d || (b && b.dataset.c === 'cancel')) { done(); return; }
			if (!b) return;
			done();
			if (b.dataset.c === 'save') {
				clearTimeout(draftT);
				if (!cw.dirty && cw.draftId) toast('Saved to Drafts.');
				else { toast('Saving to Drafts…'); draftSave(cw, function () { toast('Saved to Drafts.', 'Open Drafts', function () { S.box = 'drafts'; location.hash = ''; loadList(); }); }); }
				clearTimeout(acT); cwDrop(cw);
				return;
			}
			// discard: a draft this window autosaved goes away; a draft opened from Drafts keeps its last saved version
			cw.discarded = true;
			if (cw.draftNew && cw.draftId) api('drafts/' + cw.draftId, { method: 'POST', body: '{}', headers: { 'Content-Type': 'application/json' } }).then(function () { S.draftCount = Math.max(0, (S.draftCount || 1) - 1); renderBoxes(); if (S.box === 'drafts' && !S.view) loadList(true); }).catch(function () {});
			store(DRAFT, null);
			cwDrop(cw);
			toast('Discarded.');
		});
		app.appendChild(d);
		$('[data-c="save"]', d).focus();
	}
	function setSaved(cw, t) { var e = cw && cw.el.querySelector('.cbm-saved'); if (e) e.textContent = t; }
	function draftSave(cw, cb) {
		cw = cw || CW;
		if (!cw || cw.busy || cw.discarded) return;
		var empty = !(cw.f.to.list.length || cw.f.cc.list.length || cw.f.bcc.list.length || cw.subj.value.trim() || cw.files.length || (cw.ed.textContent.trim() && cw.ed.innerHTML !== cw.start));
		if (empty && !cw.draftId) return;
		if (cw.conflict) return;   // a newer copy is on the server: stop autosaving this one
		if (cw.saving) { cw.again = true; return; }
		cw.saving = true; cw.again = false; cw.dirty = false;
		var fd = new FormData();
		if (cw.draftId) fd.append('id', cw.draftId);
		if (cw.draftId && cw.draftVer) fd.append('base', cw.draftVer);
		fd.append('from', cw.sel.value);
		KINDS.forEach(function (k) { fd.append(k, JSON.stringify(cw.f[k].list.map(function (r) { return { email: r.email, name: r.name }; }))); });
		fd.append('subject', cw.subj.value); fd.append('html', cw.ed.innerHTML);
		var sp = $('.cbm-sep input', cw.el); if (sp && sp.checked) fd.append('separate', '1');
		fd.append('save', $('.cbm-save', cw.el).value); fd.append('tag', $('.cbm-tag', cw.el).value.trim());
		if (cw.reply) fd.append('reply', JSON.stringify(cw.reply));
		fd.append('opts', JSON.stringify(cw.opts));
		var up = cw.files.filter(function (f) { return !f.srv; });
		up.forEach(function (f) { fd.append('files[]', f, f.name); });
		var keep = cw.files.filter(function (f) { return f.srv; }).map(function (f) { return f.id; });
		fd.append('keep_atts', JSON.stringify(keep));
		setSaved(cw, 'Saving…');
		api('drafts', { method: 'POST', body: fd }).then(function (d) {
			cw.saving = false;
			if (cw.discarded) { api('drafts/' + d.id, { method: 'POST', body: '{}', headers: { 'Content-Type': 'application/json' } }).catch(function () {}); return; }
			cw.draftId = d.id; cw.draftVer = d.ver || cw.draftVer; S.draftCount = d.count; renderBoxes();
			var fresh = d.atts.filter(function (a) { return keep.indexOf(a.id) < 0; });
			up.forEach(function (f, i) { var j = cw.files.indexOf(f); if (j > -1 && fresh[i]) cw.files[j] = fresh[i]; });
			drawFiles(cw);
			setSaved(cw, cw.dirty ? 'Not saved' : 'Saved');
			if (S.box === 'drafts' && !S.view) loadList(true);
			if (cw.again) draftSave(cw);
			if (cb) cb();
		}).catch(function (e) {
			cw.saving = false; cw.dirty = true;
			if (/changed somewhere else/.test(e.message)) { cw.conflict = true; setSaved(cw, 'Newer version saved elsewhere'); toast(e.message); return; }
			setSaved(cw, 'Not saved'); toast('The draft was not saved: ' + e.message, 'Try again', function () { draftSave(cw, cb); });
		});
	}
	function closeCW(silent) { if (!CW) return; clearTimeout(draftT); if (!silent) draftSave(CW); clearTimeout(acT); cwDrop(CW); }

	function parseAddr(s) {
		s = s.trim().replace(/^[,;\s]+|[,;\s]+$/g, '');
		if (!s) return null;
		var m = s.match(/^"?([^"<]*?)"?\s*<([^>]+)>$/);
		return m ? { name: m[1].trim(), email: m[2].trim() } : { name: '', email: s };
	}
	function addAddr(k, r, quiet) {
		if (!r || !r.email) return;
		var f = CW.f[k];
		if (f.list.some(function (x) { return x.email.toLowerCase() === r.email.toLowerCase(); })) return;
		r = { email: r.email, name: r.name || '', on_hold: !!r.on_hold, title: r.title || '', first: r.first || '', last: r.last || '', known: !!r.known };
		r.bad = !/^[^\s@<>,;]+@[^\s@<>,;]+\.[a-z]{2,}$/i.test(r.email);
		f.list.push(r); if (quiet !== 'many') drawAddr(k); if (!quiet) saveDraft(); // 'many': the caller draws once at the end
		if (!r.bad && !r.known) lookupSoon(r.email);
	}
	// Who is this address? Ask CiviCRM (batched), then show "Name · email" on the chip.
	var lkQ = {}, lkT;
	function lookupSoon(email) {
		lkQ[email.toLowerCase()] = 1; clearTimeout(lkT);
		lkT = setTimeout(function () {
			var emails = Object.keys(lkQ); lkQ = {};
			if (!emails.length || !CW) return;
			api('lookup', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ emails: emails }) }).then(function (d) {
				CWS.slice().forEach(function (cw) { withCW(cw, function () {
				var changed = false;
				KINDS.forEach(function (k) {
					CW.f[k].list.forEach(function (r) {
						var key = r.email.toLowerCase(); if (emails.indexOf(key) < 0) return;
						var x = d[key];
						if (x) { if (!r.name && x.name) { r.name = x.name; changed = true; } r.first = x.first; r.last = x.last; r.title = x.title; r.on_hold = x.on_hold; r.known = true; r.unknown = false; r.eng = x.eng || null; }
						else r.unknown = true;
					});
					drawAddr(k);
				});
				if (changed) saveDraft();   // only when a name was actually added; looking names up when a draft opens is not an edit
				}); });
			}).catch(function () {});
		}, 250);
	}
	function personDlg(r, k, after) { // name, title and the other fields that can go into an email. k = to | cc | bcc
		var cw = CW, parts = (r.first || r.last) ? [r.first, r.last] : (r.name || '').split(/\s+(.+)/), got = null;
		var sv = CW && $('.cbm-save', CW.el), toCivi = r.known || !sv || sv.value === 'civi';
		var f = function (n, label, v, cls, ph) { return '<label' + (cls ? ' class="' + cls + '"' : '') + '>' + label + '<input name="' + n + '" value="' + esc(v || '') + '"' + (ph ? ' placeholder="' + esc(ph) + '"' : '') + '></label>'; };
		var d = dialog('Who is this?', '<h2>Who is ' + esc(r.email) + '?</h2><p>Saved in ' + (OWN() ? 'Contacts' : toCivi ? 'CiviCRM' : 'Chabad Mail only (not CiviCRM)') + ', so this address shows the name next time and the fields in your emails fill in correctly.</p>' +
			'<div class="cbm-pform">' + f('first', 'First name', parts[0]) + f('last', 'Last name', parts[1]) +
			f('title', 'Title <small>(fills in {title}, such as Mayor, Council Member or Senator)</small>', r.title, 'w') +
			f('greeting', 'Their own greeting <small>(fills in {greeting}, without the comma)</small>', '', 'w', 'Made from the title and name') + '</div>' +
			'<details class="cbm-pmore"><summary>More about this person</summary><div class="cbm-pform">' + f('preferred', 'Preferred name', '', '', 'What people call them') + f('hebrew', 'Hebrew name') + f('spouse', 'Spouse’s name') + f('family', 'Family name', '', '', 'For example Cohen family') + '</div>' +
			(OWN() ? '' : '<p class="small">These and the greeting are kept in Chabad Mail; your CiviCRM record is not changed.</p>') + '</details>' +
			'<div class="row"><button type="button" class="cbm-btn2" data-x>Cancel</button><button type="button" class="cbm-send" data-s>Save</button></div>', 'cbm-pdlg');
		var el = function (n) { return d.querySelector('[name=' + n + ']'); }, X = ['greeting', 'preferred', 'hebrew', 'spouse', 'family'];
		el('first').focus();
		api('persona?email=' + encodeURIComponent(r.email) + '&name=' + encodeURIComponent(r.name || '')).then(function (p) {
			got = p; X.forEach(function (n) { if (!el(n).value) el(n).value = p[n] || ''; });
			if (p.auto) el('greeting').placeholder = p.auto;
			['first', 'last', 'title'].forEach(function (n) { if (!el(n).value && !r.known) el(n).value = p[n] || ''; });
			if (p.preferred || p.hebrew || p.spouse || p.family) $('.cbm-pmore', d).open = true;
		}).catch(function () {});
		d.addEventListener('click', function (e) {
			if (!e.target.closest('[data-s]')) return;
			var v = function (n) { return el(n).value.trim(); }, body = { email: r.email, first: v('first'), last: v('last'), title: v('title'), save: toCivi ? 'civi' : 'mail' };
			X.forEach(function (n) { if (got || v(n)) body[n] = v(n); }); // not loaded yet: only what was typed here
			post('person', body).then(function (x) {
				r.name = x.name || r.name; r.first = x.first; r.last = x.last; r.title = x.title; r.known = true; r.unknown = false;
				d.close(); if (OWN()) bookDirty(r.email); if (cw && k) withCW(cw, function () { drawAddr(k); saveDraft(); });
				toast((OWN() ? 'Saved in Contacts: ' : x.cid ? 'Saved in CiviCRM: ' : 'Saved in Chabad Mail: ') + (x.name ? (x.title ? x.title + ' ' : '') + x.name : r.email));
				if (after) after(x);
				fire('person', r);
			}).catch(function (er) { toast(er.message); });
		});
		d.addEventListener('keydown', function (e) { if (e.key === 'Enter' && e.target.tagName === 'INPUT') { e.preventDefault(); d.querySelector('[data-s]').click(); } });
	}
	/* the fields that fill in for each person, with what they say for the first person on this email */
	var FILLS = [['Name', [['{greeting}', 'Greeting', 'greeting'], ['{first_name}', 'First name', 'first_name'], ['{preferred_name}', 'Preferred name', 'preferred_name'], ['{title} {last_name}', 'Title and last name', ''], ['{last_name}', 'Last name', 'last_name'], ['{full_name}', 'Full name', 'full_name'], ['{title}', 'Title', 'title']]],
		['Family', [['{spouse_name}', 'Spouse’s name', 'spouse_name'], ['{family_name}', 'Family name', 'family_name'], ['{hebrew_name}', 'Hebrew name', 'hebrew_name']]],
		['Details', [['{organization}', 'Organization', 'organization'], ['{birthday}', 'Upcoming birthday', 'birthday'], ['{donation_date}', 'Previous donation date', 'donation_date'], ['{donation_amount}', 'Previous donation amount', 'donation_amount']]],
		['Links', [['{unsubscribe}', 'Unsubscribe link', '']]]];
	function nameMenu(b) {
		var old = $('.cbm-fill-pop', CW.el); if (old) { old.remove(); return; }
		var cw = CW, inSubj = document.activeElement === CW.subj, all = allAddr(), sep = $('.cbm-sep', CW.el), shared = all.length > 1 && !(!sep.hidden && $('input', sep).checked), who = all.filter(function (r) { return !r.bad; })[0];
		if (!inSubj && document.activeElement !== CW.ed) CW.ed.focus();
		var pop = document.createElement('div'); pop.className = 'cbm-fill-pop cbm-name-pop';
		var draw = function (p) {
			var v = p ? p.vals : null, nm = p ? (p.preferred || p.first || p.name || p.email) : '';
			var ex = function (o) {
				if (o[0] === '{unsubscribe}') return 'a link that takes them off this list';
				if (!v) return who ? '…' : { greeting: 'Dear Mayor Ryan', first_name: 'Sean', preferred_name: 'Sean', last_name: 'Ryan', full_name: 'Sean Ryan', title: 'Mayor', spouse_name: 'Dana', family_name: 'Ryan family', hebrew_name: 'Shimon ben David', organization: 'City Hall', birthday: 'March 5', donation_date: 'June 12, 2026', donation_amount: '$180' }[o[2]] || 'Mayor Ryan';
				var x = o[2] ? v[o[2]] : [v.title, v.last_name].filter(Boolean).join(' ');
				return x ? x : 'not known for ' + nm;
			};
			pop.innerHTML = (shared ? '<p class="warn">' + (isGmailFrom(cw.sel.value) ? 'This is one shared email, so personal fields are not filled in.' : 'Everyone is listed together on this email. Personal fields are meant for emails sent separately.') + (sep.hidden ? '' : ' <button type="button" class="cbm-lnk" data-sepon>Send separately</button>') + '</p>' : '') +
				FILLS.map(function (g) { return '<p class="t">' + g[0] + '</p>' + g[1].map(function (o) { var x = ex(o); return '<button type="button" data-fill="' + o[0] + '" title="' + esc(o[0]) + '"' + (/^not known/.test(x) ? ' class="none"' : '') + '><b>' + o[1] + '</b><small>' + esc(x) + '</small></button>'; }).join(''); }).join('') +
				'<p>' + (who && v ? 'Shown for ' + esc(nm) + '. ' : '') + 'To choose the words when something is not known, write {spouse_name|your family}. Preview shows every person’s copy.</p>';
		};
		draw(null); b.parentNode.appendChild(pop);
		if (who) api('persona?email=' + encodeURIComponent(who.email) + '&name=' + encodeURIComponent(who.name || '')).then(function (p) { if (pop.isConnected) draw(p); }).catch(function () {});
		pop.addEventListener('mousedown', function (e) { e.preventDefault(); });
		pop.addEventListener('click', function (e) {
			if (e.target.closest('[data-sepon]')) { var c = $('input', sep); if (!c.checked) c.click(); pop.remove(); return; }
			var x = e.target.closest('[data-fill]'); if (!x || CW !== cw) return;
			if (inSubj && x.dataset.fill !== '{unsubscribe}') { var i = cw.subj; i.focus(); i.setRangeText(x.dataset.fill, i.selectionStart, i.selectionEnd, 'end'); i.dispatchEvent(new Event('input', { bubbles: true })); }
			else { cw.ed.focus(); document.execCommand('insertText', false, x.dataset.fill); }
			pop.remove(); saveDraft();
		});
		setTimeout(function () { document.addEventListener('mousedown', function close(e) { if (!pop.contains(e.target) && !b.contains(e.target)) { pop.remove(); document.removeEventListener('mousedown', close); } }); }, 0);
	}
	function flush(k) { var f = CW.f[k], v = f.input.value.trim(); if (v) { addAddr(k, parseAddr(v)); f.input.value = ''; } }
	function drawAddr(k) {
		var f = CW.f[k];
		soon(viaHint); soon(saveUpdate);
		f.box.querySelectorAll('.cbm-pill').forEach(function (p) { p.remove(); });
		f.list.forEach(function (r, i) {
			var p = document.createElement('span');
			p.className = 'cbm-pill' + (r.bad ? ' bad' : '') + (r.on_hold ? ' hold' : '') + (r.unknown && !r.name ? ' unk' : '');
			var tn = r.title && (r.name || '').toLowerCase().indexOf(r.title.toLowerCase() + ' ') !== 0 ? r.title + ' ' : '';   // no "Rabbi Rabbi …"
			p.title = (r.name ? tn + r.name + ' — ' : '') + r.email + (r.bad ? ' — not a valid email address' : '') + (r.on_hold ? ' — on hold in ' + CRMN() + ' (it bounced before)' : '') + (r.unknown && !r.name ? ' — not in ' + CRMN() + ' yet: click to add a name' : ' — click to change the name') + (r.eng ? ' · opens in ' + r.eng.opened + ' of ' + r.eng.got + ' emails (email activity score ' + r.eng.score + ')' : '');
			p.innerHTML = (r.eng ? '<i class="cbm-engdot lv-' + esc(r.eng.level) + '"></i>' : '') + (r.name ? '<span class="pn">' + esc(tn + r.name) + '</span><span class="pe">' + esc(r.email) + '</span>' : '<span class="pe solo">' + esc(r.email) + '</span>' + (r.unknown ? '<i class="q">add name</i>' : '')) +
				'<button type="button" aria-label="Remove ' + esc(r.email) + '">×</button>';
			p.querySelector('button').onclick = function (e) { e.stopPropagation(); f.list.splice(i, 1); drawAddr(k); saveDraft(); f.input.focus(); };
			if (!r.bad) p.addEventListener('click', function () { personDlg(r, k); });
			f.box.insertBefore(p, f.input);
		});
		fire('recipients', CW); // the people on this email changed
	}

	var acT, acSeq = 0;
	function acHide() { if (!CW) return; CW.el.querySelectorAll('.cbm-ac').forEach(function (a) { a.remove(); }); CW.ac = null; }
	function acShow(k, list) {
		acHide();
		if (!list.length) return;
		var a = document.createElement('div'); a.className = 'cbm-ac'; a.setAttribute('role', 'listbox');
		a.innerHTML = list.map(function (r, i) { return '<div role="option" data-i="' + i + '"' + (i ? '' : ' class="on"') + '>' + (r.group ? '<b>Group:</b> ' + esc(r.group) + ' <small>' + r.n + (r.n === 1 ? ' person' : ' people') + '</small>' : esc(r.name || r.email) + ' ' + (r.on_hold ? '<em>on hold</em>' : '') + '<small>' + esc(r.email) + '</small>') + '</div>'; }).join('');
		a.addEventListener('mousedown', function (e) { var it = e.target.closest('[data-i]'); if (!it) return; e.preventDefault(); acPick(+it.dataset.i); });
		CW.f[k].box.parentNode.appendChild(a); CW.ac = { el: a, list: list, i: 0, k: k };   // outside the scrolling recipient box, so it isn't cut off
	}
	function acPick(i) {
		var r = CW.ac.list[i], k = CW.ac.k; acHide(); CW.f[k].input.value = '';
		if (r.group) { // a saved group (tags.php): add everyone in it, and keep the tag so new people join the group too
			var cw = CW;
			api('group?name=' + encodeURIComponent(r.group)).then(function (list) {
				if (CW !== cw) return;
				(list || []).forEach(function (p) { addAddr(k, p, 'many'); });
				drawAddr(k); saveDraft();
				var t = $('.cbm-tag', cw.el); if (t && !t.value.trim()) t.value = r.group;
				toast('Added ' + (list || []).length + ' from “' + r.group + '”.');
			}).catch(function (e) { toast(e.message); });
			CW.f[k].input.focus(); return;
		}
		addAddr(k, r); CW.f[k].input.focus();
	}
	function saveUpdate() { // the Save row: shown when there are recipients; counts people not in CiviCRM yet
		if (!CW) return;
		var row = $('.cbm-savef', CW.el); if (!row) return;
		var all = allAddr(), nw = all.filter(function (r) { return r.unknown && !r.known; }).length;
		row.hidden = !all.length;
		$('.cbm-newn', CW.el).textContent = nw ? nw + ' new' : '';
		$('.cbm-newn', CW.el).title = nw ? nw + ' of these people are not in ' + CRMN() + ' yet' : '';
	}
	function acMove(d) { var a = CW.ac; a.i = (a.i + d + a.list.length) % a.list.length; a.el.querySelectorAll('[data-i]').forEach(function (x) { x.classList.toggle('on', +x.dataset.i === a.i); }); }

	function wireAddr(k) {
		var f = CW.f[k], inp = f.input;
		inp.addEventListener('input', function () {
			var v = inp.value;
			if (/[,;\n]/.test(v)) {
				var parts = v.split(/[,;\n]/), last = parts.pop();
				parts.forEach(function (p) { addAddr(k, parseAddr(p)); });
				inp.value = last.trim();
				v = inp.value;
			}
			clearTimeout(acT);
			if (v.trim().length < 2) { acHide(); return; }
			var seq = ++acSeq;
			acT = setTimeout(function () {
				api('contacts?q=' + encodeURIComponent(v.trim())).then(function (list) { if (CW && seq === acSeq && document.activeElement === inp) acShow(k, list || []); }).catch(function () {});
			}, 180);
		});
		inp.addEventListener('focus', function () { fire('addrFocus', k, f, acShow); }); // recent people while it is empty
		inp.addEventListener('keydown', function (e) {
			var v = inp.value.trim();
			if (CW.ac && (e.key === 'ArrowDown' || e.key === 'ArrowUp')) { e.preventDefault(); acMove(e.key === 'ArrowDown' ? 1 : -1); return; }
			if (e.key === 'Escape' && CW.ac) { e.stopPropagation(); acHide(); return; }
			if (e.key === 'Enter' || (e.key === 'Tab' && v)) {
				if (CW.ac) { e.preventDefault(); acPick(CW.ac.i); return; }
				if (v) { e.preventDefault(); flush(k); }
				return;
			}
			if (e.key === 'Backspace' && !inp.value && f.list.length) { f.list.pop(); drawAddr(k); saveDraft(); }
		});
		inp.addEventListener('blur', function () { soon(function () { if (document.activeElement !== inp) { flush(k); if (CW.ac && CW.ac.k === k) acHide(); } }, 180); });
		f.box.addEventListener('click', function (e) { if (e.target === f.box) inp.focus(); });
	}

	function wireCompose() {
		var el = CW.el;
		el.addEventListener('click', function (e) {
			var s = e.target.closest('[data-show]'); if (s) { showRow(s.dataset.show, true); return; }
			var b = e.target.closest('[data-cw]'); if (!b) return;
			var a = b.dataset.cw;
			if (a === 'toggle' && e.target.closest('button')) return;
			if (a === 'toggle' || a === 'min') { if (el.classList.contains('min')) { cwShow(CW); return; } el.classList.add('min'); el.classList.remove('max'); cwPlace(); return; }
			if (a === 'max') { if (el.classList.contains('min')) cwShow(CW); else el.classList.toggle('max'); return; }
			if (a === 'more') { moreMenu(b); return; }
			if (a === 'close') { askClose(); return; }
			if (a === 'save') { if (CW.conflict) { toast('This draft was changed somewhere else. Close it and open it again from Drafts.'); return; } if (!hasContent() && !CW.draftId) { toast('Nothing to save yet.'); return; } draftSave(CW, function () { toast('Saved in Drafts.'); }); return; }
			if (a === 'attach') CW.file.click();
			if (a === 'later') { laterMenu(b); return; }
			if (a === 'test') { sendTest(b); return; }
			if (a === 'discard') { if (!hasContent() || confirm('Discard this message? It will be deleted from Drafts too.')) { var did = CW.draftId; CW.discarded = true; store(DRAFT, null); closeCW(true); if (did) api('drafts/' + did, { method: 'POST', body: '{}', headers: { 'Content-Type': 'application/json' } }).then(function (d) { S.draftCount = d.count; renderBoxes(); if (S.box === 'drafts' && !S.view) loadList(true); }).catch(function () {}); toast('Draft discarded.'); } }
		});
		KINDS.forEach(wireAddr);
		CW.subj.addEventListener('input', function () { setTitle(); saveDraft(); });
		CW.sel.addEventListener('change', function () { var untouched = CW.ed.innerHTML === CW.start; swapSig(); if (untouched) CW.start = CW.ed.innerHTML; viaHint(); saveDraft(); }); // each address can have its own signature
		CW.ed.addEventListener('input', saveDraft);
		$('.cbm-tools', el).addEventListener('mousedown', function (e) { if (e.target.closest('button')) e.preventDefault(); });
		$('.cbm-tools', el).addEventListener('click', function (e) {
			var b = e.target.closest('[data-cmd]'); if (!b) return;
			var c = b.dataset.cmd;
			if (c !== 'name' && document.activeElement !== CW.ed) CW.ed.focus();
			if (c === 'link') {
				var sel = getSelection(), txt = sel ? String(sel) : '';
				var url = prompt('Link address', /^https?:\/\//i.test(txt) ? txt : 'https://');
				if (!url || url === 'https://') return;
				if (!/^(https?:|mailto:|tel:)/i.test(url)) url = 'https://' + url;
				if (txt) document.execCommand('createLink', false, url);
				else document.execCommand('insertHTML', false, '<a href="' + esc(url) + '">' + esc(url) + '</a>&nbsp;');
			} else if (c === 'name') {
				nameMenu(b); return;
			} else if (c === 'tpl') { tplMenu(b); return;
			} else {
				document.execCommand(c, false, null);
			}
			saveDraft();
		});
		(function (cw) { cw.file.addEventListener('change', function () { withCW(cw, function () { addFiles(cw.file.files); }); cw.file.value = ''; }); })(CW);
		// while a compose window is open, files dragged from the computer and dropped anywhere on the page are attached to it (the window
		// shows "Drop files to attach").
		if (!window.cbmDropOn) {
			window.cbmDropOn = 1;
			var hasF = function (e) { var t = e.dataTransfer && e.dataTransfer.types; return !!t && Array.prototype.indexOf.call(t, 'Files') > -1; };
			var depth = 0, off = function () { depth = 0; if (CW) CW.el.classList.remove('drop'); };
			document.addEventListener('dragenter', function (e) { if (!CW || !hasF(e)) return; e.preventDefault(); depth++; CW.el.classList.add('drop'); });
			document.addEventListener('dragover', function (e) { if (!CW || !hasF(e)) return; e.preventDefault(); e.dataTransfer.dropEffect = 'copy'; });
			document.addEventListener('dragleave', function (e) { if (!CW || !hasF(e)) return; if (--depth <= 0) off(); });
			document.addEventListener('drop', function (e) {
				if (!CW || !hasF(e)) return;
				e.preventDefault(); off();
				if (e.dataTransfer.files && e.dataTransfer.files.length) { CW.el.classList.remove('min'); addFiles(e.dataTransfer.files); }
			});
		}
		el.addEventListener('keydown', function (e) {
			if ((e.ctrlKey || e.metaKey) && e.key === 'Enter') { e.preventDefault(); send(); }
			if (e.key === 'Escape' && !CW.ac) askClose();
		});
		CW.send.addEventListener('click', function () { send(); });
	}
	// read each new file right away. Safari can hand over a file it cannot actually read (still in iCloud, moved since) — the send then
	// fails before it reaches the server. Now that shows on the file itself, before Send. Images get a small preview.
	/** Add picked or dropped files to the open compose window (20 MB in total). */
	function addFiles(list) {
		if (!CW) return;
		var total = CW.files.reduce(function (s, f) { return s + f.size; }, 0);
		Array.prototype.slice.call(list).forEach(function (f) {
			if (!f.size && !f.type) { toast('“' + f.name + '” was not added: folders and empty files can’t be attached.'); return; }
			if (total + f.size > 20 * 1048576) { toast('“' + f.name + '” was not added: attachments can be up to 20 MB in total.'); return; }
			total += f.size; CW.files.push(f); checkFile(f);
		});
		drawFiles(); saveDraft();
	}
	function checkFile(f) {
		f._ok = null;
		var rd = f.arrayBuffer ? f.arrayBuffer() : new Response(f).arrayBuffer();
		rd.then(function (b) {
			f._ok = b.byteLength === f.size;
			if (f._ok && /^image\//.test(f.type || '')) { try { f._thumb = URL.createObjectURL(f); } catch (e) {} }
			redraw();
		}).catch(function () { f._ok = false; redraw(); });
		function redraw() { CWS.forEach(function (c) { if (c.files.indexOf(f) > -1) drawFiles(c); }); }
	}
	function fileState(f) {
		if (f.srv || f._ok === true) return '<em class="ok">✓ Attached</em>';
		if (f._ok === false) return '<em class="bad">✗ Couldn’t read this file. Remove it and attach it again (save it to Downloads or Desktop first).</em>';
		if (f._ok === null) return '<em>Checking…</em>';
		return '';
	}
	function drawFiles(cw) {
		cw = cw || CW; if (!cw) return;
		cw.atts.innerHTML = cw.files.map(function (f, i) { return '<span class="' + (f._ok === false ? 'bad' : '') + '">' + (f._thumb ? '<img src="' + esc(f._thumb) + '" alt="">' : '') + esc(f.name) + ' <small>(' + size(f.size) + ')</small> ' + fileState(f) + '<button type="button" data-i="' + i + '" aria-label="Remove attachment">×</button></span>'; }).join('');
		cw.atts.querySelectorAll('button').forEach(function (b) { b.onclick = function () { cw.files.splice(+b.dataset.i, 1); drawFiles(cw); withCW(cw, saveDraft); }; });
	}

	function newId() { var a = new Uint8Array(16), s = ''; (window.crypto || window.msCrypto).getRandomValues(a); for (var i = 0; i < 16; i++) s += ('0' + a[i].toString(16)).slice(-2); return s; }
	/** Everything the server needs to send, schedule or check the open message. */
	function payload(cw) {
		var sep = $('.cbm-sep', cw.el), o = { from: cw.sel.value, subject: cw.subj.value.trim(), html: cw.ed.innerHTML, save: $('.cbm-save', cw.el).value, tag: $('.cbm-tag', cw.el).value.trim(), opts: JSON.stringify(cw.opts) };
		KINDS.forEach(function (k) { o[k] = JSON.stringify(cw.f[k].list.map(function (r) { return { email: r.email, name: r.name }; })); });
		if (!sep.hidden && sep.querySelector('input').checked) o.separate = '1';
		if (cw.reply) o.reply = JSON.stringify(cw.reply);
		if (cw.draftId) { o.draft_id = String(cw.draftId); o.keep_atts = JSON.stringify(cw.files.filter(function (f) { return f.srv; }).map(function (f) { return f.id; })); }
		return o;
	}
	function send(when) {
		if (!CW || CW.busy) return;
		if (when && typeof when !== 'string') when = '';
		clearTimeout(draftT);
		var cw = CW;
		if (cw.saving) { soon(function () { send(when); }, 300); return; }
		KINDS.forEach(flush);
		acHide();
		var all = allAddr();
		if (!all.length) { alert('Please add at least one recipient.'); cw.f.to.input.focus(); return; }
		var sepOn = !$('.cbm-sep', cw.el).hidden && $('.cbm-sep input', cw.el).checked;
		if (all.length > (sepOn ? 300 : 50)) { alert((sepOn ? 'Up to 300 people per message.' : 'Up to 50 people in one shared email. Tick “Send separately” for up to 300.') + (OWN() ? '' : ' For larger lists, use a CiviMail mailing.')); return; }
		var bad = all.filter(function (r) { return r.bad; });
		if (bad.length) { alert('The address “' + bad[0].email + '” is not valid. Fix it or remove it.'); return; }
		var badF = cw.files.filter(function (f) { return !f.srv && f._ok === false; });
		if (badF.length) { alert('“' + badF[0].name + '” could not be read, so it can’t be sent. Remove it and attach it again (save it to Downloads or Desktop first).'); return; }
		if (cw.files.some(function (f) { return !f.srv && f._ok === null; })) { toast('Checking the attachment…'); soon(function () { send(when); }, 500); return; }
		if (cw.opts.mailtype === 'list' && all.length > 1 && !sepOn) { $('.cbm-sep input', cw.el).checked = true; viaHint(); toast('Send separately was turned on: on a mailing list everybody needs their own unsubscribe link. Press Send again.'); return; }
		if (fire('beforeSend', cw, when).indexOf(false) > -1) return; // an add-on wants something fixed first
		if (!cw.subj.value.trim() && !confirm('Send this message without a subject?')) return;
		var bigN = +SET().confirm || 0; if (bigN && all.length > bigN && !confirm((when ? 'Schedule this email for ' : 'Send this email to ') + all.length + ' people?')) return;
		var undoS = SET().undo === undefined ? 6 : +SET().undo;
		cw.busy = true; cw.send.disabled = true; cw.send.textContent = when ? 'Scheduling…' : 'Sending…';
		var back = function (msg) { cw.busy = false; cw.el.style.display = ''; cw.send.disabled = false; cw.send.textContent = 'Send'; if (CWS.indexOf(cw) > -1) cwShow(cw); toast(msg); };
		var body = payload(cw), tagV = body.tag;
		if (tagV && (S.boot.tags || []).indexOf(tagV) < 0) (S.boot.tags = S.boot.tags || []).push(tagV);
		if (when) body.send_at = when; else { body.async = 1; body.undo = undoS; }
		var old = cw.oldRid; cw.oldRid = null;
		// a try before this one lost its answer and the message was changed since: make sure that one did not go out after all
		(old ? api('send/find?req_id=' + old).then(function (d) {
			if (d.none) return true;
			sendWatch(d);
			return confirm('An earlier copy of this email already reached the server and is ' + (d.scheduled ? 'scheduled' : d.state === 'done' ? 'sent' : 'being sent') + '. Send this changed version too?');
		}, function (e) { cw.oldRid = old; throw e; }) : Promise.resolve(true)).then(function (go) {
			if (!go) { back('Not sent again. Your changed version is still here.'); return; }
			cw.rid = cw.rid || newId(); body.req_id = cw.rid;
			cw.el.style.display = 'none'; cwPlace();
			toast(when ? 'Scheduling…' : 'Sending…');
			var files = cw.files.filter(function (f) { return !f.srv; });
			// new attachments go up first in small pieces (a single big upload can stall without ever failing)
			return (files.length ? uploadPieces(files, function (pct) { toast('Uploading ' + (files.length > 1 ? files.length + ' attachments' : 'the attachment') + '… ' + pct + '%'); }) : Promise.resolve([])).then(function (ups) {
				if (ups.length) body.uploaded = ups;
				return sendTry(body, 1);
			}).then(function (d) {
				if (!d.again || CWS.indexOf(cw) > -1) { store(DRAFT, null); if (cw.draftId) { S.draftCount = Math.max(0, (S.draftCount || 0) - 1); renderBoxes(); } }
				cw.discarded = true; cwDrop(cw);
				if (d.scheduled) {
					S.schedCount = (S.schedCount || 0) + 1; renderBoxes();
					toast('Scheduled for ' + fromNow(d.send_at) + ' (' + fmtZ(d.send_at) + ').', 'View scheduled', function () { S.box = 'scheduled'; location.hash = ''; loadList(); });
					if (S.box === 'scheduled' && !S.view) loadList(true);
					return;
				}
				sendWatch(d);
			});
		}).catch(function (e) {
			cbmClientLog('send failed', e.message, null);
			back((e.lost ? 'Not confirmed: the server did not answer. Press Send to try again. If it already went out, it will not go out twice.' : 'Not sent: ' + e.message));
		});
	}
	// The same request id every time, so a repeat of a request that did arrive is recognized by the server and nothing is sent twice.
	function sendTry(body, n) {
		return post('send', body).catch(function (e) {
			if (!/\b(50[0234]|52\d)\b|Failed to fetch|NetworkError|Load failed|network connection was lost|No internet|already being sent/i.test(e.message)) throw e;
			if (n >= 5) { e.lost = true; throw e; }
			toast('Still trying to reach the server…');
			return new Promise(function (ok) { setTimeout(ok, n * 3000); }).then(function () { return api('send/find?req_id=' + body.req_id).catch(function () { return { none: 1 }; }); }).then(function (d) { return d.none ? sendTry(body, n + 1) : d; });
		});
	}
	/* Emails on their way: Undo, then a small progress line for longer sends. Asking for progress also keeps the server working on it. */
	var OUTB = {};
	function sendWatch(d) {
		if (!d || !d.id) return;
		var w = OUTB[d.id]; if (w) { w.d = d; sendDraw(); return; }
		w = OUTB[d.id] = { d: d };
		if (d.undo > 0) {
			toast('Sending in ' + d.undo + ' seconds…', 'Undo', function () {
				clearTimeout(w.t); delete OUTB[d.id]; sendDraw();
				post('send/undo', { id: d.id }).then(function (x) { S.draftCount = x.drafts; renderBoxes(); toast('Not sent. You can keep editing.'); openDraft(x.draft); }).catch(function (e) { toast(e.message); OUTB[d.id] = w; sendTick(d.id); });
			}, d.undo * 1000);
			w.t = setTimeout(function () { w.said = true; toast('Sending…'); sendTick(d.id); }, d.undo * 1000 + 400);
		} else sendNext(d.id);
		sendDraw();
	}
	function sendTick(id) { var w = OUTB[id]; if (!w) return; post('send/run', { id: id }).then(function (d) { if (OUTB[id] !== w) return; w.d = d; w.err = 0; sendNext(id); }, function () { w.err = (w.err || 0) + 1; w.t = setTimeout(function () { sendTick(id); }, Math.min(30, 3 * w.err) * 1000); }); }
	function sendNext(id) {
		var w = OUTB[id], d = w && w.d; if (!w) return;
		sendDraw();
		if (d.state === 'queued' || d.state === 'sending') { w.t = setTimeout(function () { sendTick(id); }, d.wait ? Math.min(d.wait + 1, 20) * 1000 : d.left > 5 ? 2500 : 1200); return; }
		if (d.state === 'paused') return;
		delete OUTB[id]; sendDraw();
		if (d.state === 'done') sendDone(d);
	}
	function sendDone(d) {
		var unsure = (d.why || []).filter(function (x) { return x.unsure; }), n = d.failed.length, sk = d.skipped.length, held = Object.keys(d.held || {}).length;
		if (n && !d.sent && !unsure.length) { // nobody got it: back to writing
			post('send/undo', { id: d.id }).then(function (x) { S.draftCount = x.drafts; renderBoxes(); openDraft(x.draft); toast('Not sent: ' + (d.why[0].error || 'the mail server did not accept it.') + ' It is saved in Drafts.'); if (!S.view) loadList(true); }, function () { toast('Not sent: ' + d.why[0].error); });
			return;
		}
		var msg = n ? 'Sent to ' + d.sent + ' of ' + d.total + '. ' + (unsure.length ? unsure.length + ' not confirmed' + (n > unsure.length ? ', ' + (n - unsure.length) + ' not sent' : '') : n + ' not sent') + '.' : 'Message sent' + (d.sent > 1 ? ' to ' + d.sent + ' people.' : '.');
		if (sk) msg += ' Skipped ' + sk + ' who unsubscribed.';
		if (held) msg += ' Skipped ' + held + ' whose address bounced before.';
		toast(msg, n ? 'See who' : 'View message', function () { location.hash = 'm' + d.id; });
		fire('sent', d);
		if (S.view === 't' && S.thread) openThread(S.thread.acct, S.thread.id, true);
		else if (!S.view && !isG(S.box) && !xbox(S.box) && S.box !== 'activity' && S.box !== 'reports') loadList(true);
	}
	function sendDraw() {
		var L = Object.keys(OUTB).map(function (k) { return OUTB[k].d; }).filter(function (d) { return d.state === 'paused' || d.wait || (d.total > 3 && !d.undo); }), box = $('.cbm-outb');
		if (!L.length) { if (box) box.remove(); return; }
		if (!box) { box = document.createElement('div'); box.className = 'cbm-outb'; box.setAttribute('role', 'status'); app.appendChild(box);
			box.addEventListener('click', function (e) {
				var b = e.target.closest('[data-o]'); if (!b) return; var id = b.dataset.id, a = b.dataset.o, w = OUTB[id]; if (!w) return; clearTimeout(w.t);
				if (a === 'see') { location.hash = 'm' + id; sendNext(id); return; }
				if (a === 'stop' && !confirm('Stop this email? ' + w.d.sent + ' already got it. The other ' + w.d.left + ' will not.')) return;
				(a === 'stop' ? post('send/retry', { id: id, cancel: 1 }) : post('send/pause', { id: id, on: a === 'pause' ? 1 : '' })).then(function (d) { w.d = d; sendNext(+id); }).catch(function (er) { toast(er.message); sendTick(+id); });
			}); }
		box.innerHTML = L.map(function (d) {
			var b = function (a, t) { return '<button type="button" data-o="' + a + '" data-id="' + d.id + '">' + t + '</button>'; }, did = d.total - d.left;
			return '<div><b>' + esc(d.subject || '(no subject)') + '</b><span>' + (d.state === 'paused' ? esc(d.note || 'Paused.') + ' ' + d.sent + ' of ' + d.total + ' sent.' : d.wait ? esc(d.note || 'Waiting to try again.') : 'Sending ' + did + ' of ' + d.total + '…' + (d.failed.length ? ' ' + d.failed.length + ' not sent.' : '')) + '</span><i style="width:' + Math.round(100 * did / Math.max(1, d.total)) + '%"></i><p>' +
				(d.state === 'paused' ? b('go', 'Continue') + b('stop', 'Stop') : b('pause', 'Pause')) + b('see', 'See who') + '</p></div>';
		}).join('');
	}
	// a tracked email that did not reach everybody: Try again, only for those people
	on('message', function (m, el) {
		if (!el || !m || !m.recipients) return;
		var bad = m.recipients.filter(function (x) { return x.status === 'failed' && (x.kind || 'to') !== 'all'; }); if (!bad.length) return;
		api('send/status?id=' + m.id).then(function (d) {
			if (!d.can_retry || d.state !== 'done' || !d.failed.length || !el.isConnected) return;
			var uns = d.why.filter(function (x) { return x.unsure; }).length, sure = d.why.length - uns, box = document.createElement('div'); box.className = 'cbm-retry';
			box.innerHTML = '<span>' + (sure ? '<b>' + sure + (sure === 1 ? ' person' : ' people') + ' did not get this email.</b> ' : '') + (uns ? '<b>' + uns + ' not confirmed.</b> The connection stopped while sending, so check before sending again.' : '') + '</span>' +
				(sure ? '<button type="button" class="cbm-btn2 sm" data-r="0">Try again' + (uns ? ' (' + sure + ')' : '') + '</button>' : '') + (uns ? '<button type="button" class="cbm-btn2 sm" data-r="1">Send unconfirmed again</button>' : '');
			box.addEventListener('click', function (e) {
				var b = e.target.closest('[data-r]'); if (!b) return;
				if (b.dataset.r === '1' && !confirm('These people may already have this email. Send it to them again?')) return;
				post('send/retry', { id: m.id, unsure: b.dataset.r === '1' ? 1 : '' }).then(function (x) { box.remove(); toast('Sending again…'); sendWatch(x); }).catch(function (er) { toast(er.message); });
			});
			var v = $('.cbm-view', el) || el, h = $('h1', v); if (h) h.insertAdjacentElement('afterend', box); else v.insertBefore(box, v.firstChild);
		}).catch(function () {});
	});
	on('ready', function () { ((S.boot || {}).sending || []).forEach(sendWatch); }); // still going out from before
	/** Choices for this one email. Add-ons add rows with the hook "composeMore" (they return HTML). */
	function moreMenu(btn) {
		var old = $('.cbm-more-pop', CW.el); if (old) { old.remove(); return; }
		var cw = CW, o = cw.opts, p = document.createElement('div'); p.className = 'cbm-later-pop cbm-more-pop';
		var c = function (k, t, s) { return '<label class="c"><input type="checkbox" data-opt="' + k + '"' + (o[k] === undefined || +o[k] ? ' checked' : '') + '><span>' + t + '<small>' + s + '</small></span></label>'; };
		var m = function (v, t, s) { return '<label class="c"><input type="radio" name="cbm-mt" data-mt="' + v + '"' + ((o.mailtype || '') === v ? ' checked' : '') + '><span>' + t + '<small>' + s + '</small></span></label>'; };
		p.innerHTML = '<p class="t">This email only</p>' + c('track_open', 'Track opens', 'Off: no tracking picture in the email.') + c('track_click', 'Track link clicks', 'Off: links go straight to the website.') +
			'<p class="t">Kind of email</p>' + m('', 'Automatic', 'A mailing when it has an unsubscribe link.') + m('personal', 'Personal', 'You are writing to people you know.') + m('list', 'Mailing list', 'Adds an unsubscribe link and skips people who unsubscribed.') + fireHtml('composeMore', cw);
		cw.el.appendChild(p);
		p.addEventListener('change', function (e) {
			var x = e.target; if (x.dataset.opt) o[x.dataset.opt] = x.checked ? 1 : 0; else if (x.dataset.mt !== undefined) { o.mailtype = x.dataset.mt; if (o.mailtype === 'list' && allAddr().length > 1) $('.cbm-sep input', cw.el).checked = true; } else return;
			viaHint(); saveDraft();
		});
		setTimeout(function () { document.addEventListener('mousedown', function close(e) { if (!p.contains(e.target) && !btn.contains(e.target)) { p.remove(); document.removeEventListener('mousedown', close); } }); }, 0);
	}
	// upload files in 256 KB pieces; each piece gets 45 s and up to 4 tries
	function uploadPieces(files, prog) {
		var CH = 262144, total = files.reduce(function (s, f) { return s + f.size; }, 0) || 1, sent = 0, ups = [];
		var b64 = function (blob) { return new Promise(function (ok, no) { var r = new FileReader(); r.onload = function () { ok(String(r.result).replace(/^data:[^,]*,/, '')); }; r.onerror = function () { no(new Error('Could not read the attachment. Remove it and attach it again.')); }; r.readAsDataURL(blob); }); };
		var piece = function (body, tries) {
			var ac = window.AbortController ? new AbortController() : null, t = ac && setTimeout(function () { ac.abort(); }, 45000);
			return api('upload-chunk', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: body, signal: ac && ac.signal }).then(function (d) { clearTimeout(t); return d; }, function (e) {
				clearTimeout(t);
				if (tries < 4 && !/too large|20 MB|not found|damaged/i.test(e.message)) return new Promise(function (ok) { setTimeout(ok, 1500 * tries); }).then(function () { return piece(body, tries + 1); });
				throw new Error('The attachment did not upload (' + e.message + '). Check your connection, then press Send again.');
			});
		};
		var one = function (f) {
			var up = '', off = 0;
			var next = function () {
				if (off >= f.size && f.size > 0) { ups.push({ up: up, name: f.name, type: f.type || '', size: f.size }); return Promise.resolve(); }
				var end = Math.min(off + CH, f.size);
				return b64(f.slice(off, end)).then(function (data) {
					return piece(JSON.stringify({ up: up, off: off, size: f.size, data: data }), 1);
				}).then(function (d) { up = d.up; sent += end - off; off = end; prog(Math.min(99, Math.round(sent * 100 / total))); return next(); });
			};
			return next();
		};
		prog(0);
		return files.reduce(function (p, f) { return p.then(function () { return one(f); }); }, Promise.resolve()).then(function () { return ups; });
	}
	// what the browser said when a send failed, with the sizes involved (no message text) → cb-mail-files/client-errors.log
	function cbmClientLog(what, err, fd) {
		var sizes = {};
		try { if (fd) fd.forEach(function (v, k) { sizes[k] = typeof v === 'string' ? v.length : (v.type || '?') + ' ' + v.size; }); } catch (x) {}
		api('client-log', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ what: what, err: String(err || '').slice(0, 300), sizes: sizes, online: navigator.onLine, conn: (navigator.connection && navigator.connection.effectiveType) || '' }) }).catch(function () {});
	}

	function followUp() {
		var m = S.msg; if (!m) return;
		var pick = function (k) { return m.recipients.filter(function (r) { return r.status !== 'failed' && (r.kind || 'to') === k; }).map(function (r) { return { email: r.email, name: r.name }; }); };
		var subj = /^re:/i.test(m.subject) ? m.subject : 'Re: ' + m.subject;
		var quote = '<div><br></div>' + (sigFor(m.from) && +SET().sig_reply !== 0 ? '<div class="cbm-sig">' + sigFor(m.from) + '</div>' : '') +
			'<div><br></div><div class="cbm-quote">' + gAttr(m.date, m.from) + '<blockquote>' + m.html + '</blockquote></div>';
		var to = pick('to'), cc = pick('cc');
		if (!to.length) { to = cc; cc = []; }
		compose({ from: m.from, to: to, cc: cc, subject: subj, html: '<div><br></div>' + quote });
		if (CW) placeCaretStart(CW.ed);
	}

	function sigDlg() { // a signature per From address (addresses without their own use the usual one)
		var d = document.createElement('div'); d.className = 'cbm-dlg';
		var own = function (e) { var m = S.boot.sigs || {}; return !!e && Object.prototype.hasOwnProperty.call(m, e); };
		var who = S.boot.from.length > 1 ? '<label class="cbm-sigfor"><span>For</span><select data-for><option value="">All addresses (the usual signature)</option>' + S.boot.from.map(function (f) { var e = emailOf(f); return '<option value="' + esc(e) + '">' + esc(f.replace(/"/g, '')) + (own(e) ? '  ✓ own signature' : '') + '</option>'; }).join('') + '</select></label>' : '';
		d.innerHTML = '<div role="dialog" aria-label="Signature"><h2>Your signature</h2><p>Added at the bottom of new messages. Each address can have its own, for example a youth-group signature for your youth address. Select text and press Ctrl+B for bold or Ctrl+I for italics, or paste a link.</p>' + who +
			'<div class="cbm-ed" contenteditable="true" aria-label="Signature"></div><p class="small cbm-signote"></p><div class="row"><button type="button" class="cbm-btn2" data-x>Cancel</button><button type="button" class="cbm-send" data-s>Save</button></div></div>';
		app.appendChild(d);
		var ed = $('.cbm-ed', d), sel = $('[data-for]', d), note = $('.cbm-signote', d);
		var load = function () {
			var e = sel ? sel.value : '';
			ed.innerHTML = e ? (own(e) ? S.boot.sigs[e] : '') : (S.boot.signature || '');
			note.textContent = !e ? '' : own(e) ? 'To go back to the usual signature, empty this box and Save.' : 'This address uses the usual signature now. Write one here to give it its own.';
			ed.focus();
		};
		if (sel) { var cur = CW ? emailOf(CW.sel.value) : ''; if (own(cur)) sel.value = cur; sel.addEventListener('change', load); }
		load();
		d.addEventListener('click', function (e) {
			if (e.target === d || e.target.closest('[data-x]')) d.remove();
			if (e.target.closest('[data-s]')) {
				var html = ed.textContent.trim() || ed.querySelector('img') ? ed.innerHTML : '', fe = sel ? sel.value : '';
				api('signature', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ signature: html, 'for': fe }) })
					.then(function (r) { if (fe) S.boot.sigs = r.sigs && !Array.isArray(r.sigs) ? r.sigs : {}; else S.boot.signature = html; d.remove(); toast(fe ? (html ? 'Signature saved for ' + fe + '.' : fe + ' uses the usual signature again.') : 'Signature saved.'); if (CW) swapSig(); })
					.catch(function (err) { toast('Not saved: ' + err.message); });
			}
		});
		d.addEventListener('keydown', function (e) { if (e.key === 'Escape') d.remove(); });
	}

	/* ---------- Send test: one copy to the From address, filled in as the first person, nothing recorded ---------- */
	function sendTest(btn) {
		if (!CW || CW.busy || btn.disabled) return;
		KINDS.forEach(flush);
		var fromEmail = emailOf(CW.sel.value);
		var fd = new FormData();
		fd.append('from', CW.sel.value);
		KINDS.forEach(function (k) { fd.append(k, JSON.stringify(CW.f[k].list.map(function (r) { return { email: r.email, name: r.name }; }))); });
		fd.append('subject', CW.subj.value.trim());
		fd.append('html', CW.ed.innerHTML);
		CW.files.forEach(function (f) { if (!f.srv) fd.append('files[]', f, f.name); });
		if (CW.draftId) { fd.append('draft_id', CW.draftId); fd.append('keep_atts', JSON.stringify(CW.files.filter(function (f) { return f.srv; }).map(function (f) { return f.id; }))); }
		fd.append('opts', JSON.stringify(CW.opts));
		btn.disabled = true; btn.textContent = 'Sending test…';
		api('test', { method: 'POST', body: fd }).then(function (d) {
			toast('Test sent to ' + d.to + (d.as ? ', filled in as ' + d.as : '') + '. Nobody else got it.');
		}).catch(function (e) { toast('Test not sent: ' + e.message); }).then(function () { btn.disabled = false; btn.textContent = 'Send test'; });
		if (fromEmail) toast('Sending a test to ' + fromEmail + '…');
	}

	/* ---------- Send later ---------- */
	// Shabbat and Yom Tov come from the server (jcal.php): stretches [start, end, name] in seconds. The server checks again when it matters.
	function heldAt(kind, d) { var t = +new Date(d) / 1000, l = ((S.boot && S.boot.hold) || {})[kind] || []; for (var i = 0; i < l.length; i++) if (t >= l[i][0] && t < l[i][1]) return l[i]; return null; }
	function isShabbat(d) { return !!heldAt('followup', d); } // reminders are never brought back then
	function noSend(d) { return !!heldAt('send', d); }
	function tzName(d, zone) { try { return new Intl.DateTimeFormat('en-US', { timeZone: zone || undefined, timeZoneName: 'long' }).formatToParts(new Date(d || Date.now())).filter(function (x) { return x.type === 'timeZoneName'; })[0].value; } catch (e) { return ''; } }
	/** A send time in words with its time zone: "Mon, Jan 4, 8:00 AM Eastern Standard Time". */
	function fmtZ(d) { d = d instanceof Date ? d : dt(d); return d.toLocaleString([], { weekday: 'short', month: 'short', day: 'numeric', hour: 'numeric', minute: '2-digit' }) + ' ' + tzName(d); }
	function tzNote() { // which clock the times are on; and the app's own time zone when it is another one
		var h = (S.boot && S.boot.hold) || {}, here = tzName(), there = h.tz ? tzName(0, h.tz) : '';
		return 'Times are in ' + (here || 'your device’s time zone') + (there && there !== here ? '. Chabad Mail itself is set to ' + there : '') + '.';
	}
	function at(daysAhead, hour, min) { var d = new Date(); d.setDate(d.getDate() + daysAhead); d.setHours(hour, min || 0, 0, 0); return d; }
	function laterMenu(btn) {
		var old = $('.cbm-later-pop', CW.el); if (old) { old.remove(); return; }
		var opts = [], seen = {};
		var add = function (label, d) { if (!d || d <= new Date(Date.now() + 120000) || noSend(d) || seen[+d]) return; seen[+d] = 1; opts.push([label, d]); };
		var tm = function (v, dflt) { var p = String(v || dflt).split(':'); return [+p[0], +p[1] || 0]; }, AM = tm(SET().later_am, '08:00'), PM = tm(SET().later_pm, '13:00'); // Settings → Send later times
		if (S.boot.best != null) { var bh = +S.boot.best, bd = at(0, bh), k = 0; while ((bd <= new Date(Date.now() + 120000) || noSend(bd)) && k < 4) bd = at(++k, bh); add('Suggested send time (' + hourLabel(bh) + ')', bd); } // when people usually open (Reports)
		add('This morning', at(0, AM[0], AM[1]));
		add('This afternoon', at(0, PM[0], PM[1]));
		var t = at(1, AM[0], AM[1]), sunday = false;
		if (t.getDay() === 6) { t = at(2, AM[0], AM[1]); sunday = true; }
		add((sunday ? 'Sunday' : 'Tomorrow') + ' morning', t);
		add('Tomorrow afternoon', at(1, PM[0], PM[1]));
		var m = new Date(); m.setDate(m.getDate() + ((8 - m.getDay()) % 7 || 7)); m.setHours(AM[0], AM[1], 0, 0); add('Monday morning', m);
		var pop = document.createElement('div'); pop.className = 'cbm-later-pop'; pop.setAttribute('role', 'menu');
		var pad = function (n) { return String(n).padStart(2, '0'); };
		var mn = new Date(Date.now() + 5 * 60000); var minStr = mn.getFullYear() + '-' + pad(mn.getMonth() + 1) + '-' + pad(mn.getDate()) + 'T' + pad(mn.getHours()) + ':' + pad(mn.getMinutes());
		pop.innerHTML = '<p class="t">Schedule send</p>' + opts.map(function (o, i) { return '<button type="button" data-i="' + i + '"><span>' + o[0] + '</span><small>' + esc(o[1].toLocaleString([], { weekday: 'short', month: 'short', day: 'numeric', hour: 'numeric', minute: '2-digit' })) + '</small></button>'; }).join('') +
			'<div class="pick"><label>Pick date &amp; time<input type="datetime-local" min="' + minStr + '" step="300"></label><button type="button" class="cbm-send sm" data-pick>Schedule</button></div><p class="note" data-hold hidden></p><p class="note">' + esc(tzNote()) + (((S.boot.hold || {}).send || []).length ? ' Nothing is sent on Shabbat' + (+SET().jcal_send ? ' or Yom Tov' : '') + ' (see Settings).' : '') + '</p>';
		CW.el.appendChild(pop);
		pop.addEventListener('click', function (e) {
			var b = e.target.closest('[data-i]');
			if (b) { pop.remove(); send(opts[+b.dataset.i][1].toISOString()); return; }
			if (e.target.closest('[data-pick]')) {
				var v = pop.querySelector('input').value; if (!v) { pop.querySelector('input').focus(); return; }
				var d = new Date(v);
				if (isNaN(d) || d <= new Date(Date.now() + 120000)) { toast('Pick a time at least a few minutes from now.'); return; }
				var b2 = e.target.closest('[data-pick]'); b2.disabled = true;
				api('holds/check?kind=send&at=' + Math.round(d / 1000)).then(function (r) { // the server decides
					b2.disabled = false; if (!pop.isConnected) return;
					if (r.until) { heldNote(r); return; }
					pop.remove(); send(d.toISOString());
				}).catch(function (er) { b2.disabled = false; toast(er.message); });
			}
			var u = e.target.closest('[data-until]'); if (u) { pop.remove(); send(u.dataset.until); }
		});
		var heldNote = function (r) {
			var n = $('[data-hold]', pop), until = new Date(Math.ceil(+new Date(r.until) / 300000) * 300000 + 300000);
			n.hidden = false; n.innerHTML = '<b>That time is on ' + esc(r.name) + '.</b> The first time after it: <button type="button" class="cbm-btn2 sm" data-until="' + until.toISOString() + '">' + esc(fmtZ(until)) + '</button>';
		};
		$('input', pop).addEventListener('change', function () { var h = this.value && heldAt('send', new Date(this.value)); if (h) heldNote({ name: h[2], until: h[1] * 1000 }); else $('[data-hold]', pop).hidden = true; });
		setTimeout(function () { document.addEventListener('mousedown', function close(e) { if (!pop.contains(e.target) && !btn.contains(e.target)) { pop.remove(); document.removeEventListener('mousedown', close); } }); }, 0);
	}
	function loadSched(quiet) {
		S.view = null; S.msg = null; S.thread = null; renderBoxes();
		var main = $('#cbm-main');
		if (!quiet) main.innerHTML = '<div class="cbm-bar"></div><div class="cbm-scroll"><div class="cbm-empty">Loading…</div></div>';
		return api('scheduled').then(function (d) {
			if (S.box !== 'scheduled' || S.view) return;
			S.schedCount = d.count; renderBoxes();
			var rows = d.items.map(function (m) {
				var st = m.status === 'failed' ? '<span class="cbm-chip bad" title="' + esc(m.error || '') + '">' + ic('error') + 'Not sent</span>' : m.status === 'partly' ? '<span class="cbm-chip bad" title="' + esc(m.error || '') + '">' + ic('error') + 'Not sent to everybody</span>' : m.status === 'sending' ? '<span class="cbm-chip">Sending…</span>' : '<span class="cbm-chip clk">' + ic('clock') + esc(fmt(m.send_at, 1)) + '</span>';
				return '<div class="cbm-row cbm-srow" data-sid="' + m.id + '" tabindex="0" title="Click to preview"><div class="cbm-who">To: ' + esc(m.people.join(', ')) + '</div>' +
					'<div class="cbm-line"><span class="s">' + esc(m.subject || '(no subject)') + '</span><span class="p"> – ' + esc(m.snippet) + '</span></div>' +
					'<div class="cbm-chips">' + st + (m.separate ? '<span class="cbm-chip" title="Each person gets their own email">separately</span>' : '') + (m.attach ? '<span class="cbm-chip" title="Has attachments">' + ic('attach') + '</span>' : '') + '</div>' +
					'<div class="cbm-sacts">' + (m.status === 'partly' ? '<button type="button" class="cbm-btn2 sm" data-sact="now" title="Only the people who did not get it">Try the rest again</button><button type="button" class="cbm-btn2 sm" data-sact="cancel">Remove</button>' : m.status !== 'sending' ? '<button type="button" class="cbm-btn2 sm" data-sact="edit" title="Take it off the schedule and open it to make changes">Edit</button><button type="button" class="cbm-btn2 sm" data-sact="now">' + (m.status === 'failed' ? 'Try again' : 'Send now') + '</button><button type="button" class="cbm-btn2 sm" data-sact="cancel">Cancel</button>' : '') + '</div></div>';
			}).join('');
			main.innerHTML = '<div class="cbm-bar"><button type="button" class="cbm-icon" data-act="refresh" title="Refresh">' + ic('refresh') + '</button><span>Scheduled emails go out within a few minutes of their time. ' + esc(tzNote()) + '</span><span class="sp"></span></div>' +
				'<div class="cbm-scroll">' + (rows || '<div class="cbm-empty">' + ic('clock') + 'Nothing scheduled. In a new message, use the clock next to Send.</div>') + '</div>';
		}).catch(function (e) { if (!quiet) main.querySelector('.cbm-scroll').innerHTML = '<div class="cbm-empty">' + esc(e.message) + '</div>'; });
	}
	function loadDrafts(quiet) {
		S.view = null; S.msg = null; S.thread = null; renderBoxes();
		var main = $('#cbm-main');
		if (!quiet) main.innerHTML = '<div class="cbm-bar"></div><div class="cbm-scroll"><div class="cbm-empty">Loading…</div></div>';
		return api('drafts').then(function (d) {
			if (S.box !== 'drafts' || S.view) return;
			S.draftCount = d.count; renderBoxes();
			var rows = d.items.map(function (m) {
				return '<div class="cbm-row cbm-drow" data-did="' + m.id + '" tabindex="0"><div class="cbm-who"><span class="cbm-dtag">Draft</span>' + esc(m.people.length ? m.people.join(', ') : '(no recipients)') + '</div>' +
					'<div class="cbm-line"><span class="s">' + esc(m.subject || '(no subject)') + '</span><span class="p"> – ' + esc(m.snippet) + '</span></div>' +
					'<div class="cbm-chips">' + (m.attach ? '<span class="cbm-chip" title="Has attachments">' + ic('attach') + '</span>' : '') + '<button type="button" class="cbm-icon" data-ddel title="Discard draft">' + ic('trash') + '</button></div>' +
					'<div class="cbm-date" title="' + esc(fmt(m.updated, 1)) + '">' + fmt(m.updated) + '</div></div>';
			}).join('');
			main.innerHTML = '<div class="cbm-bar"><button type="button" class="cbm-icon" data-act="refresh" title="Refresh">' + ic('refresh') + '</button><span>Click a draft to keep working on it. Changes are kept only when you press Save.</span><span class="sp"></span></div>' +
				'<div class="cbm-scroll">' + (rows || '<div class="cbm-empty">' + ic('edit') + 'No drafts.</div>') + '</div>';
		}).catch(function (e) { if (!quiet) main.querySelector('.cbm-scroll').innerHTML = '<div class="cbm-empty">' + esc(e.message) + '</div>'; });
	}
	function openDraft(id) {
		api('drafts/' + id).then(function (d) {
			compose({ draftId: d.id, ver: d.ver, from: d.from, to: d.to, cc: d.cc, bcc: d.bcc, subject: d.subject, html: d.html, reply: d.reply, separate: d.separate, save: d.save, tag: d.tag, opts: d.opts, files: d.atts });
			if (CW && CW.draftId === d.id && !CW.dirty) setSaved(CW, 'Draft');
		}).catch(function (e) { toast(e.message); loadList(true); });
	}
	/* ---------- snooze ---------- */
	function nextAt(days, hour) { var d = new Date(); d.setDate(d.getDate() + days); d.setHours(hour, 0, 0, 0); return d; }
	function snoozeMenu(acct, id, meta, done, pick) { // pick = only choose a time (many conversations at once)
		var now = new Date(), opts = [], add = function (l, d) { if (d > new Date(Date.now() + 5 * 60000)) opts.push([l, d]); };
		add('Later today', new Date(Math.min(Date.now() + 3 * 3600000, nextAt(0, 21).getTime())));
		if (now.getHours() < 17) add('This evening', nextAt(0, 18));
		add('Tomorrow morning', nextAt(1, 8));
		var sun = nextAt((7 - now.getDay()) % 7 || 7, 8); add('Sunday morning', sun); // the weekend, without Shabbat
		var mon = nextAt((8 - now.getDay()) % 7 || 7, 8); if (+mon !== +sun) add('Next week', mon);
		var d = document.createElement('div'); d.className = 'cbm-dlg cbm-sheet';
		var pad = function (n) { return String(n).padStart(2, '0'); }, mn = new Date(Date.now() + 10 * 60000);
		d.innerHTML = '<div role="dialog" aria-label="Snooze until"><h2>' + ic('snooze') + 'Snooze until…</h2><div class="cbm-sopts">' + opts.map(function (o, i) {
			return '<button type="button" data-i="' + i + '"><span>' + o[0] + '</span><small>' + esc(o[1].toLocaleString([], { weekday: 'short', hour: 'numeric', minute: '2-digit' })) + '</small></button>'; }).join('') +
			'</div><label class="cbm-spick">Pick date &amp; time<input type="datetime-local" min="' + mn.getFullYear() + '-' + pad(mn.getMonth() + 1) + '-' + pad(mn.getDate()) + 'T' + pad(mn.getHours()) + ':' + pad(mn.getMinutes()) + '" step="300"></label>' +
			'<div class="row"><button type="button" class="cbm-btn2" data-x>Cancel</button><button type="button" class="cbm-send" data-pick>Snooze</button></div><p class="small">It leaves your inbox and comes back as unread at that time' + (S.push ? ', with a notification' : '') + '.</p></div>';
		app.appendChild(d);
		d.addEventListener('keydown', function (e) { if (e.key === 'Escape') { e.stopPropagation(); d.remove(); } }); $('button', d).focus({ preventScroll: true });
		var go = function (when) {
			d.remove(); if (pick) { pick(when); return; }
			toast('Snoozing…');
			api('g/snooze', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ acct: acct, id: id, until: when.toISOString(), subject: meta.subject || '', from: meta.from || '', snippet: meta.snippet || '' }) }).then(function (r) {
				S.gcache = {}; S.snoozeCount = r.count;
				toast('Snoozed until ' + when.toLocaleString([], { weekday: 'short', hour: 'numeric', minute: '2-digit' }) + '.', 'Undo', function () { api('g/unsnooze', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ sid: r.sid }) }).then(function () { S.gcache = {}; loadList(true); toast('Back in your inbox.'); }); });
				if (done) done(); else loadList(true);
			}).catch(function (e) { toast(e.message); });
		};
		d.addEventListener('click', function (e) {
			var b = e.target.closest('[data-i]'); if (b) { go(opts[+b.dataset.i][1]); return; }
			if (e.target.closest('[data-pick]')) { var v = $('input', d).value; if (!v) { $('input', d).focus(); return; } go(new Date(v)); return; }
			if (e.target === d || e.target.closest('[data-x]')) d.remove();
		});
	}
	function loadSnoozed(quiet) {
		S.view = null; S.msg = null; S.thread = null; renderBoxes();
		var main = $('#cbm-main');
		if (!quiet) main.innerHTML = '<div class="cbm-bar"></div><div class="cbm-scroll"><div class="cbm-empty">Loading…</div></div>';
		return api('g/snoozed').then(function (d) {
			if (S.box !== 'snoozed' || S.view) return;
			S.nav = d.items.map(function (t) { return 't/' + t.acct + '/' + t.id; });
			main.innerHTML = '<div class="cbm-bar"><button type="button" class="cbm-icon" data-act="refresh" title="Refresh">' + ic('refresh') + '</button><span>Snoozed conversations come back to your inbox at their time.</span><span class="sp"></span></div><div class="cbm-scroll">' +
				(d.items.length ? d.items.map(function (t) {
					return '<div class="cbm-row g unread" data-t="' + esc(t.acct + '/' + t.id) + '" tabindex="0"><div class="cbm-who">' + esc(t.from || t.acct) + '</div><div class="cbm-line"><span class="s">' + esc(t.subject || '(no subject)') + '</span><span class="p"> – ' + esc(t.snippet || '') + '</span></div>' +
						'<div class="cbm-chips"><span class="cbm-chip clk">' + ic('snooze') + esc(fmt(t.until, 1)) + '</span><button type="button" class="cbm-btn2 sm" data-unsnooze="' + t.sid + '">Unsnooze</button></div><div class="cbm-date"></div></div>';
				}).join('') : '<div class="cbm-empty">' + ic('snooze') + 'Nothing snoozed. Swipe an email to the left (on a phone) or use the clock in an open conversation.</div>') + '</div>';
		}).catch(function (e) { if (!quiet) main.querySelector('.cbm-scroll').innerHTML = '<div class="cbm-empty">' + esc(e.message) + '</div>'; });
	}
	// everyone who unsubscribed, newest first, with the email it came from
	function loadUnsub(quiet) {
		S.view = null; S.msg = null; S.thread = null; renderBoxes();
		var main = $('#cbm-main');
		if (!quiet) main.innerHTML = '<div class="cbm-bar"></div><div class="cbm-scroll"><div class="cbm-empty">Loading…</div></div>';
		var HOW = { page: 'Unsubscribe link', oneclick: 'Unsubscribe button in their mail app', smtp2go: 'Unsubscribe link in a CiviCRM mass email' };
		return api('unsubscribed').then(function (d) {
			if (S.box !== 'unsub' || S.view) return;
			S.counts = d.counts; renderBoxes();
			main.innerHTML = '<div class="cbm-bar"><button type="button" class="cbm-icon" data-act="refresh" title="Refresh">' + ic('refresh') + '</button><span>' + (d.items.length ? d.items.length + ' unsubscribed · ' : '') + 'They no longer get list emails from that site. Personal emails still reach them.</span><span class="sp"></span></div><div class="cbm-scroll">' +
				(d.items.length ? d.items.map(function (u) {
					return '<div class="cbm-row cbm-urow" tabindex="-1"><div class="cbm-who">' + pl(esc(u.name || u.email) + (u.name ? '<small>' + esc(u.email) + '</small>' : ''), u.email) + '</div>' +
						'<div class="cbm-line"><span class="cbm-chip">' + esc(u.list) + '</span> <span class="p">' + esc(HOW[u.how] || u.how) + (u.subject ? ' · from ' : '') + '</span>' + (u.subject ? (u.batch ? '<a href="#m' + u.batch + '">' + esc(u.subject) + '</a>' : esc(u.subject)) : '') + '</div>' +
						'<div class="cbm-chips">' + (u.src === 'cbm' ? '<button type="button" class="cbm-btn2 sm" data-resub="' + u.id + '" data-who="' + esc(u.name || u.email) + '" data-list="' + esc(u.list) + '">Put back on list</button>' : '') + '</div><div class="cbm-date" title="' + esc(fmt(u.at, 1)) + '">' + esc(fmt(u.at)) + '</div></div>';
				}).join('') : '<div class="cbm-empty">' + ic('unsub') + 'Nobody has unsubscribed.</div>') + '</div>';
		}).catch(function (e) { if (!quiet) main.querySelector('.cbm-scroll').innerHTML = '<div class="cbm-empty">' + esc(e.message) + '</div>'; });
	}
	function gItem(key) { var it = null; Object.keys(S.gcache).forEach(function (k) { (S.gcache[k].items || []).forEach(function (t) { if (t.acct + '/' + t.id === key) it = t; }); }); return it; }
	/* swipe on an inbox row (phones); Settings says what right and left do. Default: right = read/unread, left = snooze */
	var SWIPES = { read: ['unread', 'Unread'], snooze: ['snooze', 'Snooze'], archive: ['archive', 'Archive'], trash: ['trash', 'Delete'], star: ['star', 'Star'] };
	function swipeAct(d) { return (d > 0 ? SET().swipe_r || 'read' : SET().swipe_l || 'snooze'); }
	function rowSwipe() {
		var main = $('#cbm-main'), row = null, bg = null, x0 = 0, y0 = 0, dx = 0, on = false, dead = false;
		main.addEventListener('touchstart', function (e) {
			row = e.target.closest('.cbm-row.g'); dead = !row || !!e.target.closest('button, a, select') || S.box === 'snoozed' || main.classList.contains('seling');
			if (dead || e.touches.length !== 1) { row = null; return; }
			x0 = e.touches[0].clientX; y0 = e.touches[0].clientY; dx = 0; on = false;
		}, { passive: true });
		main.addEventListener('touchmove', function (e) {
			if (!row) return;
			var mx = e.touches[0].clientX - x0, my = e.touches[0].clientY - y0;
			if (!on) { if (Math.abs(my) > 10 && Math.abs(my) > Math.abs(mx)) { row = null; return; } if (Math.abs(mx) < 12) return; on = true;
				bg = document.createElement('div'); bg.className = 'cbm-swbg'; var sc = row.parentNode; bg.style.top = row.offsetTop + 'px'; bg.style.height = row.offsetHeight + 'px'; sc.insertBefore(bg, row); row.classList.add('sw'); }
			e.preventDefault(); dx = mx;
			var un = row.classList.contains('unread'), ac = swipeAct(dx), sw = SWIPES[ac], word;
			if (!sw) { dx = 0; bg.innerHTML = ''; bg.className = 'cbm-swbg none'; row.style.transform = ''; return; }
			word = '<span>' + (ac === 'read' && un ? 'Read' : ac === 'star' && $('.cbm-star.on', row) ? 'Remove star' : sw[1]) + '</span>'; sw = ic(ac === 'read' && un ? 'drafts' : sw[0]);
			bg.className = 'cbm-swbg ' + (dx > 0 ? 'r' : 'l') + ' a-' + ac + (Math.abs(dx) > 90 ? ' go' : '');
			bg.innerHTML = dx > 0 ? sw + word : word + sw;
			row.style.transform = 'translateX(' + dx + 'px)';
		}, { passive: false });
		var end = function () {
			if (!row) return;
			var r = row, b = bg, d = dx; row = null; bg = null;
			if (!on) return;
			r.style.transition = 'transform .18s ease'; r.style.transform = '';
			setTimeout(function () { r.style.transition = ''; r.classList.remove('sw'); if (b) b.remove(); }, 200);
			if (Math.abs(d) < 90) return;
			var key = r.dataset.t, p = key.split('/'), acct = p[0], id = p.slice(1).join('/'), it = gItem(key) || {}, ac = swipeAct(d);
			if (ac === 'read') {
				var un = r.classList.contains('unread');
				r.classList.toggle('unread', !un); if (it) it.unread = !un;
				if (S.box === 'inbox') { S.gunread = Math.max(0, (S.gunread || 0) + (un ? -1 : 1)); renderBoxes(); setDocTitle(); }
				gModify(acct, id, un ? 'read' : 'unread').catch(function (er) { r.classList.toggle('unread', un); toast(er.message); });
			} else if (ac === 'snooze') snoozeMenu(acct, id, { subject: it.subject, from: it.from || it.who, snippet: it.snippet }, null);
			else if (ac !== 'none') fire('gact', ac === 'star' && it.starred ? 'unstar' : ac, [key]);
		};
		main.addEventListener('touchend', end); main.addEventListener('touchcancel', end);
	}
	/* phone layout: ☰ menu and floating Compose that shrinks while scrolling down */
	function phoneBits() {
		var fab = $('#cbm-fab'), last = 0;
		$('#cbm-main').addEventListener('scroll', function (e) {
			var t = e.target; if (!t.classList || !t.classList.contains('cbm-scroll')) return;
			var y = t.scrollTop; if (Math.abs(y - last) < 6) return;
			fab.classList.toggle('small', y > last && y > 40); last = y;
		}, true);
	}
	function drawer(open) { app.classList.toggle('drawer', open); }
	/* ---------- Settings — saved on the server, same on every device ---------- */
	function SET() { return (S.boot && S.boot.settings) || {}; }
	function settingsDlg() {
		var st = SET(), d = document.createElement('div'); d.className = 'cbm-dlg cbm-setdlg';
		var opt = function (v, l, cur) { return '<option value="' + esc(v) + '"' + (String(cur) === String(v) ? ' selected' : '') + '>' + esc(l) + '</option>'; };
		var fromOpts = opt('', 'The address I used last', st.from || '') + S.boot.from.map(function (f) { return opt(emailOf(f), f.replace(/"/g, ''), st.from || ''); }).join('');
		var row = function (label, help, ctl) { return '<div class="cbm-setrow"><div><b>' + label + '</b>' + (help ? '<small>' + help + '</small>' : '') + '</div>' + ctl + '</div>'; };
		var chk = function (k, on) { return '<label class="cbm-tg"><input type="checkbox" data-s="' + k + '"' + (on ? ' checked' : '') + '><span></span></label>'; };
		d.innerHTML = '<div role="dialog" aria-label="Settings"><button type="button" class="cbm-icon cbm-setx" data-x title="Close" aria-label="Close">' + ic('close') + '</button><h2>' + ic('gear') + 'Settings</h2>' +
			'<div class="cbm-setsec">Sending</div>' +
			row('Default From', 'New messages start from this address. Replies always come from the account the email was sent to.', '<select data-s="from">' + fromOpts + '</select>') +
			row('“Send separately”', 'Turned on by itself for emails to 2 or more people', chk('sep', +st.sep)) +
			row('Save new people', 'Where to save people who aren’t in ' + CRMN() + ' yet', '<select data-s="save">' + (OWN() ? opt('civi', 'Add to Contacts', st.save === 'mail' ? 'civi' : st.save) : opt('civi', 'Add to CiviCRM', st.save) + opt('mail', 'Chabad Mail only', st.save)) + opt('none', 'Don’t save', st.save) + '</select>') +
			row('Undo send', 'How many seconds you have to take back an email after Send', '<select data-s="undo">' + [[0, 'Off'], [5, '5 seconds'], [6, '6 seconds'], [10, '10 seconds'], [20, '20 seconds'], [30, '30 seconds']].map(function (o) { return opt(o[0], o[1], st.undo); }).join('') + '</select>') +
			row('Send later times', 'The morning and afternoon times offered when you schedule an email', '<span class="cbm-times"><input type="time" data-s="later_am" step="300" value="' + esc(st.later_am || '08:00') + '" aria-label="Morning time"><input type="time" data-s="later_pm" step="300" value="' + esc(st.later_pm || '13:00') + '" aria-label="Afternoon time"></span>') +
			row('Confirm large sends', 'Ask before sending to more people than this', '<select data-s="confirm">' + [[0, 'Never ask'], [10, 'More than 10'], [20, 'More than 20'], [50, 'More than 50'], [100, 'More than 100']].map(function (o) { return opt(o[0], o[1], st.confirm); }).join('') + '</select>') +
			row('Default greeting', 'Used for {first_name} when there’s no name, as in “Hi friend,”', '<input type="text" data-s="fallback" maxlength="30" value="' + esc(st.fallback || 'friend') + '">') +
			row('Signature on replies', 'Add your signature to replies and forwards too', chk('sig_reply', +st.sig_reply)) +
			row('Main reply button', 'The button shown first in a conversation. The R key does the same.', '<select data-s="reply">' + opt('reply', 'Reply', st.reply) + opt('all', 'Reply all', st.reply) + '</select>') +
			row('No scheduled emails on Shabbat', 'When this is on, Send later can’t be set for these hours. Friday should start before your earliest candle lighting. ' + esc(S.boot.hold && S.boot.hold.tz ? 'The hours are in ' + tzName(0, S.boot.hold.tz) + '.' : ''), chk('shab_on', +st.shab_on)) +
			row('Friday from … Saturday until', '', '<span class="cbm-times"><input type="time" data-s="shab_from" step="900" value="' + esc(st.shab_from || '16:00') + '" aria-label="Friday from"><input type="time" data-s="shab_to" step="900" value="' + esc(st.shab_to || '21:00') + '" aria-label="Saturday until"></span>') +
			row('Automatic Shabbat and Yom Tov times', '<span data-jcalsum>' + esc(st.jcal_place || (st.jcal_lat !== '' && st.jcal_lat != null) ? 'On for ' + (st.jcal_place || 'your place') : 'Off. Works out the times from the Jewish calendar and the sunset where you are.') + '</span>', '<button type="button" class="cbm-btn2 sm" data-jcal>Set up…</button>') +
			fireHtml('settings', 'sending', { row: row, chk: chk, opt: opt, st: st }) +
			'<div class="cbm-setsec">Reading</div>' +
			row('Open Chabad Mail on', 'The folder you see when you open the app. Refreshing keeps you where you were.', '<select data-s="start">' + opt('smart', 'Inbox, or Tracked when nothing is new', st.start) + (hasG() ? opt('inbox', 'Inbox', st.start) : '') + opt('sent', 'Tracked', st.start) + opt('opened', 'Opened emails', st.start) + opt('reports', 'Reports', st.start) + opt('activity', 'Activity', st.start) + '</select>') +
			(hasG() ? row('Inbox shows', 'The Unread / All switch at the top of the Inbox', '<select data-s="unread">' + opt(1, 'Unread first', +st.unread) + opt(0, 'All mail', +st.unread) + '</select>') : '') +
			row('Appearance', 'Light, dark, or the same as your phone or computer', '<select data-s="theme">' + opt('auto', 'Match my device', st.theme) + opt('light', 'Light', st.theme) + opt('dark', 'Dark', st.theme) + '</select>') +
			row('Text size', '', '<select data-s="size">' + opt(90, 'Smaller', +st.size) + opt(100, 'Normal', +st.size) + opt(112, 'Larger', +st.size) + opt(125, 'Largest', +st.size) + '</select>') +
			fireHtml('settings', 'reading', { row: row, chk: chk, opt: opt, st: st }) +
			'<div class="cbm-setsec">Notifications</div>' +
			// this device's kinds, right here
			'<div class="cbm-pnrows"><p class="small">Checking this device…</p></div>' +
			row('Quiet on Shabbat', 'No buzzing from Friday 3 PM to Saturday night. What came in arrives together afterwards. For Yom Tov, see “Automatic Shabbat and Yom Tov times” above.', chk('quiet_shabbat', +st.quiet_shabbat)) +
			row('Quiet hours', 'Every day between these times, for example overnight', chk('quiet_on', +st.quiet_on)) +
			row('Quiet from … to', '', '<span class="cbm-times"><input type="time" data-s="quiet_from" step="900" value="' + esc(st.quiet_from || '22:00') + '" aria-label="Quiet from"><input type="time" data-s="quiet_to" step="900" value="' + esc(st.quiet_to || '07:00') + '" aria-label="Quiet until"></span>') +
			fireHtml('settings', 'notifications', { row: row, chk: chk, opt: opt, st: st }) +
			(window.CBDEV ? '<div class="cbm-setsec">Signed-in devices</div><div data-dev></div>' : '') +
			'<div class="cbm-setsec">More</div><div class="cbm-setlinks"><button type="button" class="cbm-btn2 sm" data-go="sig">' + ic('sig') + 'Signature</button><button type="button" class="cbm-btn2 sm" data-go="notif">' + ic('bell') + 'Notifications</button><button type="button" class="cbm-btn2 sm" data-go="accts">' + ic('acct') + 'Accounts</button></div>' +
			'<p class="small cbm-setmsg">Changes save by themselves.</p><div class="row"><button type="button" class="cbm-send" data-x>Done</button></div>' + (S.boot.ver ? '<p class="small cbm-ver">Chabad Mail<br>Version ' + esc(S.boot.ver) + '</p>' : '') + '</div>';
		app.appendChild(d);
		if (window.CBDEV) window.CBDEV($('[data-dev]', d), { get: function () { return api('devices?app=mail'); }, post: function (o) { o.app = 'mail'; return api('devices', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(o) }); } });
		fire('settingsOpen', d);
		var msg = $('.cbm-setmsg', d), tmr;
		var save = function (k, v) {
			var b = {}; b[k] = v; msg.textContent = 'Saving…';
			api('settings', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(b) })
				.then(function (r) { S.boot.settings = r.settings; S.boot.default_from = r.default_from; applyLook(); msg.textContent = 'Saved.'; })
				.catch(function (e) { msg.textContent = 'Not saved: ' + e.message; });
		};
		d.addEventListener('change', function (e) { var k = e.target.dataset.s; if (!k) return; var v = e.target.type === 'checkbox' ? (e.target.checked ? 1 : 0) : e.target.value; if (e.target.type === 'time' && !v) return; S.boot.settings[k] = v; if (k === 'theme' || k === 'size') applyLook(); save(k, v); if (k === 'unread') S.gun = e.target.value === '1'; });
		(function () { // notification kinds for this device (same as Menu → Notifications)
			var box = $('.cbm-pnrows', d), pid = null; try { pid = localStorage.getItem('cbm-push-id'); } catch (x) {}
			var tg = function (k, on) { return '<label class="cbm-tg"><input type="checkbox" data-pk="' + k + '"' + (on ? ' checked' : '') + '><span></span></label>'; };
			if (!pushOk()) { box.innerHTML = row('On this device', 'This browser can’t show notifications. Install the app on your phone and turn them on there.', ''); return; }
			api('push' + (pid ? '?id=' + pid : '')).then(function (info) {
				if (!pid || !info.on) { box.innerHTML = row('On this device', 'Notifications are off on this ' + (/Android|iPhone|iPad/i.test(navigator.userAgent) ? 'phone' : 'device') + '.', '<button type="button" class="cbm-btn2 sm" data-go="notif">Turn on…</button>'); return; }
				var p = info.prefs || {};
				box.innerHTML = row('Opens', 'The first time each person opens an email you sent', tg('opens', p.opens !== false)) +
					row('Clicks', 'When someone clicks a link in your email', tg('clicks', p.clicks !== false)) +
					row('New mail', 'New email in your inboxes, snoozed emails coming back and “no reply yet” reminders', tg('mail', p.mail === true)) +
					row('Hide names and details', 'For the lock screen: notifications only say “New activity on an email you sent”', tg('hide', !!p.hide));
			}).catch(function () { box.innerHTML = ''; });
			box.addEventListener('change', function (e) {
				if (!e.target.dataset.pk || !pid) return;
				var o = {}; box.querySelectorAll('[data-pk]').forEach(function (c) { o[c.dataset.pk] = c.checked; });
				msg.textContent = 'Saving…';
				api('push/prefs', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ id: pid, prefs: JSON.stringify(o) }) })
					.then(function () { msg.textContent = 'Saved.'; }).catch(function (er) { msg.textContent = 'Not saved: ' + er.message; });
			});
		})();
		d.addEventListener('input', function (e) { if (e.target.dataset.s !== 'fallback') return; clearTimeout(tmr); var v = e.target.value; tmr = setTimeout(function () { save('fallback', v); }, 700); });
		d.addEventListener('click', function (e) {
			var g = e.target.closest('[data-go]');
			if (g) { d.remove(); ({ sig: sigDlg, notif: notifDlg, accts: acctDlg })[g.dataset.go](); return; }
			if (e.target === d || e.target.closest('[data-x]')) d.remove();
		});
		d.addEventListener('keydown', function (e) { if (e.key === 'Escape') d.remove(); });
	}

	/* ---------- look, signatures per address, templates, person panel, resend, follow-up reminders, best time, this week ---------- */
	function applyLook() {
		var st = SET(), dark = st.theme === 'dark' || (st.theme !== 'light' && window.matchMedia && matchMedia('(prefers-color-scheme: dark)').matches);
		app.classList.toggle('dark', !!dark);
		document.documentElement.classList.toggle('cbm-dk', !!dark);
		var z = +st.size || 100;
		app.style.setProperty('--z', z / 100);
		app.classList.toggle('zoomed', z !== 100);
		var tc = document.querySelector('meta[name="theme-color"]'); if (tc) { if (!tc.dataset.l) tc.dataset.l = tc.content; tc.content = dark ? '#1b1c1e' : tc.dataset.l; }
	}
	try { matchMedia('(prefers-color-scheme: dark)').addEventListener('change', function () { if (S.boot) applyLook(); }); } catch (e) {}

	/* signatures: one per From address, else the usual one */
	function sigFor(from) { var e = emailOf(from || (CW && CW.sel.value) || ''), m = S.boot.sigs || {}; return e && Object.prototype.hasOwnProperty.call(m, e) ? m[e] : (S.boot.signature || ''); }
	function swapSig() {
		if (!CW) return;
		var s = sigFor(CW.sel.value), el = $('.cbm-sig', CW.ed);
		if (el) { if (s) el.innerHTML = s; else { var pv = el.previousElementSibling; el.remove(); if (pv && pv.innerHTML === '<br>') pv.remove(); } return; }
		if (!s) return;
		var box = document.createElement('div'); box.className = 'cbm-sig'; box.innerHTML = s;
		var sp = document.createElement('div'); sp.innerHTML = '<br>';
		var q = $('.cbm-quote', CW.ed);
		if (q) { CW.ed.insertBefore(box, q); CW.ed.insertBefore(sp, q); } else { CW.ed.appendChild(sp); CW.ed.appendChild(box); }
	}

	/* templates */
	function tplById(id) { return (S.tpls || []).filter(function (t) { return t.id === id; })[0]; }
	function useTpl(t) {
		if (t.subject && (!CW.subj.value.trim() || CW.subj.value.trim() === t.subject || confirm('Replace the subject with “' + t.subject + '”?'))) { CW.subj.value = t.subject; setTitle(); }
		if (CW.ed.innerHTML === CW.start || !CW.ed.textContent.trim()) { var q = $('.cbm-quote', CW.ed); CW.ed.innerHTML = t.html + sigHtml() + (q ? '<div><br></div>' + q.outerHTML : ''); }
		else { CW.ed.focus(); document.execCommand('insertHTML', false, t.html); }
		// the first [blank] to fill in is selected, ready to type over
		var w = document.createTreeWalker(CW.ed, NodeFilter.SHOW_TEXT), n, m;
		while ((n = w.nextNode())) if ((m = n.nodeValue.match(/\[[a-z][a-z ’'-]{1,40}\]/))) { CW.ed.focus(); try { var rg = document.createRange(); rg.setStart(n, m.index); rg.setEnd(n, m.index + m[0].length); var sl = getSelection(); sl.removeAllRanges(); sl.addRange(rg); } catch (e) {} break; }
		saveDraft(); toast('Template “' + t.name + '” added.');
	}
	function tplMenu() { fire('templates'); } // mod-templates.js

	/* person panel: what CiviCRM and Chabad Mail know about the person you are reading */
	function fmtDay(s) { return s ? new Date(s + 'T12:00').toLocaleDateString([], { month: 'short', day: 'numeric', year: 'numeric' }) : ''; }
	function money(n) { return '$' + Number(n).toLocaleString(undefined, { maximumFractionDigits: 2 }); }
	var SCORE = 'Email activity score: opens, clicks and how recently. It only counts email activity. It is not a measure of someone’s connection with Chabad.';
	function ppFacts(p) {
		var c = p.civi, L = [];
		if (c) {
			if (c.hebrew) L.push(['Hebrew name', esc(c.hebrew)]);
			if (c.employer) L.push(['Works at', esc(c.employer)]);
			if (c.phone) L.push(['Phone', '<a href="tel:' + esc(c.phone.replace(/[^\d+]/g, '')) + '">' + esc(c.phone) + '</a>']);
			if (c.address) L.push(['Address', esc(c.address)]);
			if (c.birth) L.push(['Birthday', esc(new Date(c.birth + 'T12:00').toLocaleDateString([], { month: 'long', day: 'numeric', year: 'numeric' }))]);
			if (c.hbirth) L.push(['Hebrew birthday', esc(c.hbirth)]);
			if (c.own && c.note) L.push(['Notes', esc(c.note).replace(/\n/g, '<br>')]);
			if (!c.nogive) L.push(['Giving', c.gifts && c.gifts.n ? c.gifts.n + ' gift' + (c.gifts.n > 1 ? 's' : '') + ' · ' + money(c.gifts.total) + ' in all' + (c.gifts.year ? ' · ' + money(c.gifts.year) + ' this year' : '') + (c.gifts.last ? '<small>Last: ' + money(c.gifts.last.amount) + ' on ' + esc(fmtDay(c.gifts.last.date)) + '</small>' : '') : 'No gifts recorded']);
			if (c.events && c.events.length) L.push(['Events', c.events.map(function (x) { return '<span class="ln">' + esc(x.title) + ' <small>' + esc(fmtDay(x.date)) + (x.status && ['Registered', 'Attended'].indexOf(x.status) < 0 ? ' · ' + esc(x.status) : '') + '</small></span>'; }).join('')]);
			if (c.acts && c.acts.length) L.push(['Recent', c.acts.map(function (x) { return '<span class="ln">' + esc(x.type) + ': ' + esc(x.subject) + ' <small>' + esc(fmtDay(x.date)) + '</small></span>'; }).join('')]);
			if ((c.tags || []).length || (c.groups || []).length) L.push(['Tags & groups', (c.tags || []).concat(c.groups || []).map(function (t) { return '<span class="cbm-chip">' + esc(t) + '</span>'; }).join(' ')]);
			if (c.no_email) L.push(['Email', '<span class="cbm-chip bad">Asked not to get email</span>']);
		} else if (OWN()) L.push(['Contacts', 'Not in Contacts yet <button type="button" class="cbm-btn2 sm" data-bedit="' + esc(p.email) + '" data-bname="' + esc(p.name || '') + '">Add</button>']);
		else L.push(['CiviCRM', p.list ? 'On the Chabad Mail list “' + esc(p.list.label || '') + '” (kept out of CiviCRM)' : 'Not in CiviCRM yet']);
		var m = p.mail;
		L.push(['Chabad Mail', m && m.n ? m.n + ' tracked email' + (m.n > 1 ? 's' : '') + ' · ' + m.opened + ' with a detected open' + (m.clicked ? ' · clicked ' + m.clicked : '') + (m.last_open ? '<small>Last detected open ' + esc(fmt(m.last_open, 1)) + '</small>' : '') +
			m.recent.map(function (r) { return '<button type="button" class="cbm-pplink" data-open="' + r.id + '">' + esc(r.subject || '(no subject)') + ' <small>' + esc(fmt(r.date)) + ' · ' + (r.st ? { failed: 'not sent', unsure: 'not confirmed', bounced: 'bounced', rejected: 'rejected', spam: 'marked as spam', sending: 'sending…', replied: 'replied', clicked: 'clicked', opened: 'likely open', proxy: 'likely open', prefetch: 'possible open', maybe: 'possible open', off: 'tracking off', shared: 'one shared email' }[r.st] || 'no detected open' : r.clicked ? 'clicked' : r.opened ? 'opened' : 'no detected open') + '</small></button>'; }).join('') : 'No tracked emails yet']);
		if (p.unsub && p.unsub.length) L.push(['Unsubscribed', 'from ' + esc(p.unsub.join(', ')) + ' emails']);
		return L;
	}
	function ppHtml(p) {
		var c = p.civi, L = ppFacts(p), nm = (c && c.name) || p.name || p.email;
		var h = '<summary><span class="cbm-av">' + esc(nm.charAt(0).toUpperCase()) + '</span><span class="w"><b>' + esc(nm) + '</b><small>' + esc(c && c.title ? c.title : p.list ? (p.list.org || p.list.label || 'Chabad Mail list') : p.email) + '</small></span>' + ic('right') + '</summary><div class="cbm-ppb"><div class="cbm-side" data-side="' + esc(p.email) + '"></div>'; // filled by mod-sidebar.js
		h += '<dl>' + L.map(function (x) { return '<dt>' + x[0] + '</dt><dd>' + x[1] + '</dd>'; }).join('') + '</dl>';
		h += '<button type="button" class="cbm-btn2 sm" data-pe="' + esc(p.email) + '">' + ic('person') + 'See everything</button> '; // full popup
		if (c) h += c.own ? '<button type="button" class="cbm-btn2 sm" data-bedit="' + esc(p.email) + '">' + ic('edit') + 'Edit contact</button>' : '<a class="cbm-btn2 sm" href="' + esc(c.url) + '" target="_blank" rel="noopener">Open in CiviCRM</a>';
		return h + '</div>';
	}
	function personInfo(email) { // kept 5 minutes
		S.pcache = S.pcache || {}; var c = S.pcache[email];
		return c && Date.now() - c.at < 300000 ? Promise.resolve(c.d) : api('person-info?email=' + encodeURIComponent(email)).then(function (d) { S.pcache[email] = { at: Date.now(), d: d }; return d; });
	}
	function personPanel(email) {
		var view = $('.cbm-view'); if (!view || !email) return;
		var el = document.createElement('details'); el.className = 'cbm-pp'; el.open = window.innerWidth >= 1180 && !$('#cbm-read');
		el.innerHTML = '<summary><span class="w"><b>' + esc(email) + '</b><small>Loading…</small></span></summary>';
		var h1 = $('h1', view); view.insertBefore(el, h1 ? h1.nextSibling : view.firstChild);
		view.classList.add('has-pp');
		personInfo(email).then(function (d) { var o = el.open; el.innerHTML = ppHtml(d); el.open = o; fire('panel', email, el, d); }).catch(function () { el.remove(); view.classList.remove('has-pp'); });
	}

	function loadPeople(quiet) {
		S.view = null; S.msg = null; renderBoxes();
		S.pview = S.pview || 'top';
		var main = $('#cbm-main'), seq = ++lSeq, top = S.pview === 'top', key = 'people|' + S.pview;
		S.lcache = S.lcache || {};
		var draw = function (d) {
			var q = (S.q || '').toLowerCase(), items = d.items.filter(function (x) { return !q || (x.name + ' ' + x.email).toLowerCase().indexOf(q) > -1; });
			S.pitems = items;
			var rows = items.map(function (x, i) {
				var line = top ? 'Opened ' + x.opened + ' of ' + x.got + ' emails' + (x.clicked ? ' · clicked links in ' + x.clicked : '') + (x.last ? ' · last opened ' + agoTxt(x.last) : '')
					: 'Used to open ' + x.b_op + ' of ' + x.b_got + ' · no detected open in the last ' + x.r_got + (x.last ? ' · last opened ' + agoTxt(x.last) : '');
				return '<div class="cbm-row cbm-prow" data-pe="' + esc(x.email) + '" tabindex="0" title="See everything about ' + esc(x.name || x.email) + '"><div class="cbm-who">' + (top ? '<span class="pr-n">' + (i + 1) + '</span>' : '') + '<span class="pr-w">' + esc(x.name || x.email) + (x.name ? '<small>' + esc(x.email) + '</small>' : '') + '</span></div>' +
					'<div class="cbm-line"><span class="p">' + esc(line) + '</span></div><div class="cbm-chips">' + (x.unsub ? '<span class="cbm-chip warn">Unsubscribed</span>' : '') + '<span class="cbm-chip pp-sc lv-' + esc(x.level) + '" title="' + esc(SCORE) + '">' + x.score + '</span></div>' +
					'<div class="cbm-date"><button type="button" class="cbm-btn2 sm" data-pwrite="' + i + '">Email</button><button type="button" class="cbm-icon pr-hide" data-phide="' + i + '" title="Hide from Engagement (for example yourself or family)" aria-label="Hide">' + ic('close') + '</button></div></div>';
			}).join('');
			var n = items.filter(function (x) { return !x.unsub; }).length;
			main.innerHTML = '<div class="cbm-bar cbm-pbar"><button type="button" class="cbm-icon" data-act="refresh" title="Refresh">' + ic('refresh') + '</button>' +
				'<div class="cbm-seg" role="group" aria-label="Show"><button type="button" data-pview="top"' + (top ? ' class="on" aria-pressed="true"' : '') + '>Most active</button><button type="button" data-pview="cooling"' + (top ? '' : ' class="on" aria-pressed="true"') + '>Less active</button></div><span class="sp"></span>' +
				'<button type="button" class="cbm-btn2 sm" data-choose title="Find people by group, email, reply or date">' + ic('people') + 'Choose people</button>' +
				(n ? '<button type="button" class="cbm-btn2 sm" data-pwall title="One new email to all of them (Send separately keeps it personal)">' + ic('edit') + 'Email all ' + n + '</button>' : '') + '</div>' +
				'<p class="cbm-pintro">' + (top ? (d.total ? 'The ' + (d.total > 50 ? '50 most active of ' + d.total : d.total) + ' people' : 'The people') + ' most active by email, from Chabad Mail' + (OWN() ? '' : ' and CiviCRM mass emails') + '. The score counts opens, clicks and how recently they read (everyone’s average open rate is ' + ppPct(d.avg) + '). The score is only about emails, not about anyone’s connection with Chabad.'
					: 'People who used to open at least half of your emails but have no detected open in the last few. Emails can also be read without a detected open. A short personal note is a good way to find out.') + '</p>' +
				'<div class="cbm-scroll">' + (rows || '<div class="cbm-empty">' + ic('person') + (q ? 'Nobody matched your search.' : top ? 'Nobody has opened two or more of your emails yet.' : 'Nobody here right now.') + '</div>') + '</div>';
		};
		if (S.lcache[key]) { draw(S.lcache[key]); quiet = true; }
		else if (!quiet) main.innerHTML = '<div class="cbm-bar"></div><div class="cbm-scroll"><div class="cbm-empty">Loading…</div></div>';
		return api('people?view=' + S.pview).then(function (d) { S.lcache[key] = d; if (S.box !== 'people' || S.view || seq !== lSeq) return; draw(d); })
			.catch(function (er) { if (!quiet) main.innerHTML = '<div class="cbm-bar"></div><div class="cbm-scroll"><div class="cbm-empty">' + esc(er.message) + '</div></div>'; });
	}

	/* ---------- 2.4.0 Contacts: Chabad Mail's own contact book (crm.php), used when the site has no CiviCRM ---------- */
	function OWN() { return !!(S.boot && S.boot.crm === 'own'); }
	function SA() { return !!((S.boot && S.boot.sa) || (C.boot && C.boot.sa)); } // running without WordPress
	function CRMN() { return OWN() ? 'Contacts' : 'CiviCRM'; }
	function loadContacts(quiet) {
		if (!OWN()) { S.box = 'sent'; return loadList(quiet); }
		S.view = null; S.msg = null; S.thread = null; renderBoxes();
		S.bpage = S.bpage || 1; S.bgroup = S.bgroup || '';
		if (S.bq !== S.q) { S.bq = S.q; S.bpage = 1; } // a new search starts on page 1
		var main = $('#cbm-main'), seq = ++lSeq, key = 'book|' + S.q + '|' + S.bpage + '|' + S.bgroup;
		var draw = function (d) {
			S.brows = d.rows; S.bgroups = d.groups || [];
			var start = (d.page - 1) * d.per + 1, end = start + d.rows.length - 1;
			var rows = d.rows.map(function (x, i) {
				var hon = x.title && x.name && !/\s/.test(x.title) ? x.title : ''; // one-word titles (Dr., Rabbi, Mayor) go before the name
				var sub = [hon ? '' : x.title, x.org, [x.city, x.state].filter(Boolean).join(', ')].filter(Boolean).join(' · ');
				return '<div class="cbm-row cbm-prow cbm-krow" data-bi="' + i + '" tabindex="0" title="Open ' + esc(x.name || x.email) + '"><div class="cbm-who"><span class="cbm-av">' + esc((x.name || x.email).charAt(0).toUpperCase()) + '</span><span class="pr-w">' + esc((hon ? hon + ' ' : '') + (x.name || x.email)) + (x.name ? '<small>' + esc(x.email) + '</small>' : '') + '</span></div>' +
					'<div class="cbm-line"><span class="p">' + esc(sub || x.phone || '') + '</span></div><div class="cbm-chips">' +
					(x.status === 'hold' ? '<span class="cbm-chip bad" title="Email to this address bounced">Bounced</span>' : x.status === 'optout' ? '<span class="cbm-chip warn" title="Asked not to get email">No email</span>' : '') +
					(x.eng ? '<span class="cbm-chip pp-sc lv-' + esc(x.eng.level) + '" title="Email activity score: opens in ' + x.eng.opened + ' of ' + x.eng.got + '">' + x.eng.score + '</span>' : '') + '</div>' +
					'<div class="cbm-date">' + (x.status === 'optout' ? '' : '<button type="button" class="cbm-btn2 sm" data-bwrite="' + i + '">Email</button>') + '</div></div>';
			}).join('');
			var gsel = '<select class="cbm-bgroup" aria-label="Group" title="Show one group"><option value="">Everyone' + (d.all ? ' (' + d.all + ')' : '') + '</option>' + S.bgroups.map(function (g) { return '<option value="' + esc(g.label) + '"' + (g.label === S.bgroup ? ' selected' : '') + '>' + esc(g.label) + ' (' + g.n + ')</option>'; }).join('') + '</select>';
			main.innerHTML = '<div class="cbm-bar cbm-bbar"><button type="button" class="cbm-icon" data-act="refresh" title="Refresh">' + ic('refresh') + '</button>' + gsel +
				(S.q ? '<span>Matching “' + esc(S.q) + '”</span>' : '') + '<span class="sp"></span>' +
				'<button type="button" class="cbm-btn2 sm" data-bact="add">' + ic('person') + '<span>Add</span></button>' +
				'<button type="button" class="cbm-btn2 sm" data-bact="import" title="From a spreadsheet, or from what this website already has">' + ic('down') + '<span>Import</span></button>' +
				'<button type="button" class="cbm-btn2 sm" data-bact="export" title="Download everyone as a spreadsheet (CSV)">' + ic('dl') + '<span>Export</span></button>' +
				(S.bgroup && d.total ? '<button type="button" class="cbm-btn2 sm" data-bact="mailgroup" title="One new email to the whole group">' + ic('edit') + '<span>Email group</span></button>' : '') +
				'<span class="cbm-brange">' + (d.rows.length ? start + '–' + end + ' of ' + d.total : '') + '</span>' +
				'<button type="button" class="cbm-icon" data-bact="prev" title="Previous"' + (d.page > 1 ? '' : ' disabled') + '>' + ic('left') + '</button>' +
				'<button type="button" class="cbm-icon" data-bact="next" title="Next"' + (end < d.total ? '' : ' disabled') + '>' + ic('right') + '</button></div>' +
				'<div class="cbm-scroll">' + (rows || '<div class="cbm-empty">' + ic('book') + (S.q || S.bgroup ? 'Nobody matched.' : 'No contacts yet.<small class="cbm-twhelp">Add people one by one, import a spreadsheet or the people already on this website, or just email them: new people are saved here by themselves.</small>') + '</div>') + '</div>';
		};
		S.lcache = S.lcache || {};
		if (S.lcache[key]) { draw(S.lcache[key]); quiet = true; }
		else if (!quiet) main.innerHTML = '<div class="cbm-bar"></div><div class="cbm-scroll"><div class="cbm-empty">Loading…</div></div>';
		return api('book?q=' + encodeURIComponent(S.q || '') + '&page=' + S.bpage + '&group=' + encodeURIComponent(S.bgroup)).then(function (d) { S.lcache[key] = d; if (S.box !== 'contacts' || S.view || seq !== lSeq) return; draw(d); })
			.catch(function (er) { if (!quiet) main.innerHTML = '<div class="cbm-bar"></div><div class="cbm-scroll"><div class="cbm-empty">' + esc(er.message) + '</div></div>'; });
	}
	function bookDirty(email) { // a contact changed: lists and person panels read again
		Object.keys(S.lcache || {}).forEach(function (k) { if (k.indexOf('book|') === 0) delete S.lcache[k]; });
		if (email) { if (S.pcache) delete S.pcache[email]; if (S.pfull) delete S.pfull[email]; }
	}
	/* Add or edit one contact. x = a row/person (with email) or null for a new one. */
	function contactDlg(x, after) {
		var load = x && x.email ? api('book/one?email=' + encodeURIComponent(x.email)).catch(function () { return { email: x.email, name: x.name || '', first: x.first || '', last: x.last || '', isnew: true }; }) : Promise.resolve({ isnew: true, email: '' });
		load.then(function (c) {
			var isnew = !!c.isnew || !c.id;
			if (isnew && c.name && !c.first && !c.last) { var sp = String(c.name).split(/\s+(.+)/); c.first = sp[0]; c.last = sp[1] || ''; }
			var f = function (n, label, cls, type, ph) { return '<label' + (cls ? ' class="' + cls + '"' : '') + '>' + label + '<input name="' + n + '" type="' + (type || 'text') + '" value="' + esc(c[n] || '') + '"' + (ph ? ' placeholder="' + esc(ph) + '"' : '') + '></label>'; };
			var d = document.createElement('div'); d.className = 'cbm-dlg cbm-cdlg';
			d.innerHTML = '<div role="dialog" aria-label="' + (isnew ? 'Add a contact' : 'Edit contact') + '"><h2>' + (isnew ? 'Add a contact' : esc(c.name || c.email)) + '</h2>' +
				(isnew ? '' : '<p>' + esc([c.source ? 'From: ' + c.source : '', c.added ? 'added ' + fmtDay(String(c.added).slice(0, 10)) : ''].filter(Boolean).join(', ')) + '</p>') +
				'<div class="cbm-pform cbm-bform">' + f('first', 'First name') + f('last', 'Last name') + f('title', 'Title', '', '', 'Rabbi, Dr., Mayor…') + f('email', 'Email', '', 'email') +
				f('org', 'Organization') + f('phone', 'Phone', '', 'tel') + f('street', 'Street', 'w') + f('city', 'City') + '<div class="cbm-b2">' + f('state', 'State') + f('zip', 'Zip') + '</div>' +
				f('birth', 'Birthday', '', 'date') + f('hebrew', 'Hebrew name') +
				f('preferred', 'Preferred name', '', '', 'What people call them') + f('spouse', 'Spouse’s name') + f('family', 'Household name', '', '', 'For example Cohen family') + f('greeting', 'Their own greeting', '', '', 'For example Dear Professor Cohen') +
				f('gift_date', 'Last donation', '', 'date') + f('gift_amount', 'Last donation amount', '', '', '$') +
				'<label class="w">Groups <small>(comma between groups; type the group’s name in To to email them all)</small><input name="groups" list="cbm-bgl" value="' + esc((c.groups || []).join(', ')) + '"><datalist id="cbm-bgl">' + (S.bgroups || []).map(function (g) { return '<option value="' + esc(g.label) + '">'; }).join('') + '</datalist></label>' +
				'<label class="w">Notes<textarea name="note" rows="3">' + esc(c.note || '') + '</textarea></label>' +
				'<label class="w">Email<select name="status"><option value="">Can get email</option><option value="hold"' + (c.status === 'hold' ? ' selected' : '') + '>On hold: email to this address bounced</option><option value="optout"' + (c.status === 'optout' ? ' selected' : '') + '>Asked not to get email</option></select></label></div>' +
				'<div class="row">' + (isnew ? '' : '<button type="button" class="cbm-btn2 cbm-bdel" data-bdel>' + ic('trash') + 'Delete</button><button type="button" class="cbm-btn2" data-bsee>See everything</button><span class="sp"></span>') +
				'<button type="button" class="cbm-btn2" data-x>Cancel</button><button type="button" class="cbm-send" data-s>Save</button></div></div>';
			app.appendChild(d);
			var first = d.querySelector(isnew && !c.email ? '[name=email]' : '[name=first]'); if (first) first.focus();
			var close = function () { d.remove(); };
			d.addEventListener('keydown', function (e) { if (e.key === 'Escape') { e.stopPropagation(); close(); } if (e.key === 'Enter' && e.target.tagName === 'INPUT') d.querySelector('[data-s]').click(); });
			d.addEventListener('click', function (e) {
				if (e.target === d || e.target.closest('[data-x]')) return close();
				if (e.target.closest('[data-bsee]')) { close(); personPop(c.email); return; }
				if (e.target.closest('[data-bdel]')) {
					if (!confirm('Delete ' + (c.name || c.email) + ' from Contacts? Their emails and tracking stay.')) return;
					api('book/delete', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ id: c.id }) }).then(function (r) {
						close(); bookDirty(c.email); if (S.box === 'contacts') loadContacts(true);
						var row = r.row || {}, gs = c.groups || [];
						toast((c.name || c.email) + ' was deleted.', 'Undo', function () { api('book/save', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(Object.assign({}, row, { id: 0, groups: gs })) }).then(function () { bookDirty(c.email); if (S.box === 'contacts') loadContacts(true); }); });
					}).catch(function (er) { toast(er.message); });
					return;
				}
				if (!e.target.closest('[data-s]')) return;
				var body = { id: isnew ? 0 : c.id };
				d.querySelectorAll('[name]').forEach(function (i) { body[i.name] = i.value.trim(); });
				body.groups = body.groups.split(',').map(function (s) { return s.trim(); }).filter(Boolean);
				if (!body.email) { toast('Enter an email address.'); return; }
				api('book/save', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body) }).then(function (p) {
					close(); bookDirty(c.email); bookDirty(p.email); toast((isnew ? 'Added ' : 'Saved ') + (p.name || p.email) + '.');
					if (S.box === 'contacts') loadContacts(true);
					if (after) after(p);
				}).catch(function (er) { toast(er.message); });
			});
		});
	}
	function importDlg() {
		var d = document.createElement('div'); d.className = 'cbm-dlg cbm-idlg';
		d.innerHTML = '<div role="dialog" aria-label="Import contacts"><h2>' + ic('down') + 'Import contacts</h2><p>People already in Contacts are kept as they are; only their empty fields are filled in. Nobody gets an email.</p><div class="cbm-isrc">Looking at this website…</div>' +
			'<h3 class="pp-h">From a spreadsheet</h3><p class="small">Save it as CSV (Excel: File → Save As → CSV; Google Sheets: File → Download → CSV). The first row names the columns: <b>Email</b> is needed; First name, Last name, Title, Organization, Phone, Street, City, State, Zip, Birthday, Hebrew name, Preferred name, Spouse, Household name, Greeting, Last donation date, Last donation amount, Notes and Groups are read if they are there.</p>' +
			'<p><label class="cbm-btn2 sm cbm-file">' + ic('attach') + '<span>Choose a CSV file</span><input type="file" accept=".csv,text/csv,text/plain" hidden></label></p>' +
			'<label class="cbm-igroup">Put everyone I import in the group <input name="group" list="cbm-bgl2" placeholder="optional, e.g. Shabbat guests"><datalist id="cbm-bgl2">' + (S.bgroups || []).map(function (g) { return '<option value="' + esc(g.label) + '">'; }).join('') + '</datalist></label>' +
			'<div class="row"><button type="button" class="cbm-btn2" data-x>Close</button></div></div>';
		app.appendChild(d);
		var busy = false;
		var run = function (body, label) {
			if (busy) return; busy = true;
			body.group = d.querySelector('[name=group]').value.trim();
			var src = d.querySelector('.cbm-isrc'); src.insertAdjacentHTML('afterend', '<p class="cbm-iwait">Importing ' + esc(label) + '…</p>');
			api('book/import', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body) }).then(function (r) {
				busy = false; var w = d.querySelector('.cbm-iwait'); if (w) w.remove();
				bookDirty(); toast(label + ': ' + r.added + ' added' + (r.matched ? ', ' + r.matched + ' already here' : '') + '.');
				if (S.box === 'contacts') loadContacts(true);
			}).catch(function (er) { busy = false; var w = d.querySelector('.cbm-iwait'); if (w) w.remove(); toast(er.message); });
		};
		api('book/sources').then(function (L) {
			L = (L || []).filter(function (x) { return x.n > 0; });
			d.querySelector('.cbm-isrc').innerHTML = L.length ? '<h3 class="pp-h">From this website</h3><div class="cbm-isrcs">' + L.map(function (x) { return '<button type="button" class="cbm-btn2 sm" data-isrc="' + esc(x.key) + '" data-l="' + esc(x.label) + '">' + esc(x.label) + ' <small>' + x.n + '</small></button>'; }).join('') + '</div>' : '';
		}).catch(function () { d.querySelector('.cbm-isrc').innerHTML = ''; });
		d.addEventListener('click', function (e) {
			var t;
			if (e.target === d || e.target.closest('[data-x]')) { d.remove(); return; }
			if ((t = e.target.closest('[data-isrc]'))) run({ source: t.dataset.isrc }, t.dataset.l);
		});
		d.querySelector('input[type=file]').addEventListener('change', function (e) {
			var file = e.target.files[0]; if (!file) return;
			if (file.size > 8 * 1024 * 1024) { toast('That file is too big (up to 8 MB).'); return; }
			var fr = new FileReader();
			fr.onload = function () { run({ source: 'csv', csv: String(fr.result) }, file.name); };
			fr.readAsText(file);
			e.target.value = '';
		});
	}
	function bookExport() {
		api('book/export').then(function (r) {
			var a = document.createElement('a');
			a.href = URL.createObjectURL(new Blob(['\ufeff' + r.csv], { type: 'text/csv;charset=utf-8' }));
			a.download = r.name; document.body.appendChild(a); a.click();
			setTimeout(function () { URL.revokeObjectURL(a.href); a.remove(); }, 1000);
		}).catch(function (er) { toast(er.message); });
	}
	function bookClick(e) { // returns true when the click was a Contacts one
		var t;
		if ((t = e.target.closest('[data-bedit]'))) { var pp = $('.cbm-ppop'); if (pp) pp.remove(); contactDlg({ email: t.dataset.bedit, name: t.dataset.bname || '' }); return true; }
		if ((t = e.target.closest('[data-bwrite]'))) { var w = (S.brows || [])[+t.dataset.bwrite]; if (w) compose({ to: [{ email: w.email, name: w.name || '' }] }); return true; }
		if ((t = e.target.closest('[data-bact]'))) {
			var a = t.dataset.bact;
			if (a === 'add') contactDlg(null);
			if (a === 'import') importDlg();
			if (a === 'export') bookExport();
			if (a === 'prev' && S.bpage > 1) { S.bpage--; loadContacts(); }
			if (a === 'next') { S.bpage++; loadContacts(); }
			if (a === 'mailgroup') api('group?name=' + encodeURIComponent(S.bgroup)).then(function (L) { compose({ to: L.filter(function (x) { return !x.on_hold; }).map(function (x) { return { email: x.email, name: x.name || '' }; }) }); }).catch(function (er) { toast(er.message); });
			return true;
		}
		if ((t = e.target.closest('.cbm-krow'))) { var r = (S.brows || [])[+t.dataset.bi]; if (r) contactDlg(r); return true; }
		return false;
	}

	/* ---------- click any name or email → popup with everything CiviCRM and Chabad Mail know about the
	   person: engagement, a timeline of all activity, every email and conversation, CiviCRM history. Server: person.php ---------- */
	var HOVER = !!(window.matchMedia && matchMedia('(hover: hover) and (pointer: fine)').matches);
	function pl(label, email, row) { // row = inside a list row that opens something else: only with a mouse, phones keep tap = open
		email = String(email || '').toLowerCase();
		return email.indexOf('@') > 0 ? '<span class="cbm-pl' + (row ? ' cbm-plrow' : '') + '" data-pe="' + esc(email) + '" role="button" tabindex="0" title="See everything about ' + esc(email) + '">' + label + '</span>' : label;
	}
	function plHit(e) { var t = e.target && e.target.closest && e.target.closest('[data-pe]'); if (!t || !app.contains(t) || e.target.closest('[data-pwrite], [data-phide]')) return null; if (t.classList.contains('cbm-plrow') && !HOVER) return null; return t; }
	document.addEventListener('click', function (e) { var t = plHit(e); if (!t) return; e.preventDefault(); e.stopPropagation(); personPop(t.dataset.pe); }, true);
	function ppGet(email) {
		S.pfull = S.pfull || {};
		var c = S.pfull[email];
		if (c && (c.p || Date.now() - c.at < 180000)) return c.p || Promise.resolve(c.d);
		var pr = api('person-full?email=' + encodeURIComponent(email)).then(function (x) { S.pfull[email] = { at: Date.now(), d: x }; return x; }, function (er) { delete S.pfull[email]; throw er; });
		S.pfull[email] = { p: pr };
		return pr;
	}
	var ppHov = null; // resting the mouse on a name for a moment loads that person in the background, so the popup opens at once
	if (HOVER) app.addEventListener('mouseover', function (e) { var t = e.target.closest && e.target.closest('[data-pe]'); clearTimeout(ppHov); if (t) ppHov = setTimeout(function () { ppGet(t.dataset.pe).catch(function () {}); }, 350); });
	document.addEventListener('keydown', function (e) { if (e.key !== 'Enter') return; var t = plHit(e); if (!t) return; e.preventDefault(); e.stopPropagation(); personPop(t.dataset.pe); }, true);
	function ppPct(x) { return x == null ? '–' : Math.round(x * 100) + '%'; }
	function agoTxt(iso) { var a = new Date(), b = new Date(dt(iso)); a.setHours(0, 0, 0, 0); b.setHours(0, 0, 0, 0); var d = Math.max(0, Math.round((a - b) / 864e5)); return d < 1 ? 'today' : d < 2 ? 'yesterday' : d < 45 ? d + ' days ago' : d < 365 ? Math.round(d / 30.4) + ' months ago' : (Math.round(d / 36.5) / 10) + ' years ago'; }
	function ppSt(st) {
		var S2 = { replied: ['ok', 'reply', 'Replied'], proxy: ['ok', 'eye', 'Likely open'], prefetch: ['gray', 'eye', 'Opening time unknown'], off: ['gray', 'eye', 'Open tracking off'], shared: ['gray', 'mail', 'Shared email'], sending: ['', 'send', 'Sending…'], unsure: ['warn', 'error', 'Not confirmed'], clicked: ['clk', 'link', 'Clicked'], opened: ['ok', 'eye', 'Likely open'], maybe: ['warn', 'eye', 'Possible open'], not: ['', 'clock', 'No detected open'], failed: ['bad', 'error', 'Not sent'], bounced: ['bad', 'error', 'Bounced'], rejected: ['bad', 'error', 'Rejected'], spam: ['bad', 'error', 'Marked as spam'] }[st] || ['', 'clock', st];
		return '<span class="cbm-chip ' + S2[0] + '">' + ic(S2[1]) + S2[2] + '</span>';
	}
	function ppItems(p) {
		var L = [], m = p.mail || {}, c = p.civi || {}, q = function (s) { return '<span class="s">“' + esc(s || '(no subject)') + '”</span>'; };
		(m.emails || []).forEach(function (x) { L.push({ k: 'mail', at: x.date, ic: 'send', cls: 's', t: 'You sent ' + q(x.subject) + (x.n > 1 ? ' <small>to ' + x.n + ' people</small>' : '') + ' ' + ppSt(x.st), go: 'm' + x.id, mid: x.mid }); });
		(m.events || []).forEach(function (x) { L.push({ k: 'act', at: x.at, ic: x.type === 'click' ? 'link' : 'eye', cls: x.type === 'click' ? 'c' : 'o', t: (x.type === 'click' ? 'Clicked ' + (host(x.url) ? '<span class="u">' + esc(host(x.url)) + '</span>' : 'a link') + ' in ' : x.maybe ? 'Pictures loaded in ' : 'Likely opened ') + q(x.subject) + (x.maybe || x.final === 0 ? ' <span class="cbm-chip ' + clsText(x)[0] + '" title="' + esc(clsText(x)[2]) + '">' + clsText(x)[1] + '</span>' : ''), go: 'm' + x.id, mid: x.mid, grp: x.type + x.id }); });
		(p.civimail || []).forEach(function (x) { L.push({ k: 'mail', at: x.date, ic: 'mail', cls: 's', t: 'CiviCRM mass email ' + q(x.subject) + ' ' + ppSt(x.st) + (x.opens > 1 ? ' <small>' + x.opens + ' opens</small>' : ''), href: x.url }); });
		((p.gmail || {}).items || []).forEach(function (x) { L.push({ k: 'conv', at: x.date, ic: 'inbox', cls: 'g', t: 'Conversation ' + q(x.subject) + ' <small>' + esc(x.from || '') + (x.count > 1 ? ' · ' + x.count + ' messages' : '') + '</small>', go: 't/' + x.acct + '/' + x.id }); });
		(c.acts_all || []).forEach(function (x) { L.push({ k: 'civi', at: x.at, ic: 'pulse', cls: 'd', t: esc(x.type) + (x.subject ? ': ' + esc(x.subject) : '') + (x.status && ['Completed', 'Scheduled'].indexOf(x.status) < 0 ? ' <small>' + esc(x.status) + '</small>' : ''), href: c.url }); });
		(c.events_all || []).forEach(function (x) { L.push({ k: 'civi', at: x.at, ic: 'clock', cls: 'e', t: 'Event: ' + esc(x.title) + (x.status ? ' <small>' + esc(x.status) + '</small>' : ''), href: c.url }); });
		(c.gifts_all || []).forEach(function (x) { L.push({ k: 'civi', at: x.at, ic: 'check', cls: 'gf', t: 'Gift ' + money(x.amount) + (x.type ? ' <small>' + esc(x.type) + (x.status && x.status !== 'Completed' ? ' · ' + esc(x.status) : '') + '</small>' : ''), href: c.url }); });
		(p.unsubs || []).forEach(function (x) { L.push({ k: 'act', at: x.at, ic: 'unsub', cls: 'x', t: 'Unsubscribed from ' + esc(x.list) + ' emails' }); });
		L = L.filter(function (x) { return x.at; }).sort(function (a, b) { return a.at < b.at ? 1 : a.at > b.at ? -1 : 0; });
		var out = [], last = {}; // the same open/click of the same email on the same day: one line with "3×"
		L.forEach(function (x) { var d = x.grp && x.grp + '|' + dt(x.at).toDateString(); if (d && last[d]) { last[d].times = (last[d].times || 1) + 1; return; } if (d) last[d] = x; out.push(x); });
		return out;
	}
	function ppRow(x) {
		var inner = '<span class="ai ' + x.cls + '">' + ic(x.ic) + '</span><span class="at">' + x.t + (x.times > 1 ? ' <small>' + x.times + '×</small>' : '') + '</span><time title="' + esc(fmt(x.at, 1)) + '">' + esc(fmt(x.at)) + '</time>';
		if (x.go) return '<button type="button" class="pp-ev" data-pgo="' + esc(x.go) + '" data-mid="' + (x.mid || 0) + '">' + inner + '</button>';
		if (x.href) return '<a class="pp-ev" href="' + esc(x.href) + '" target="_blank" rel="noopener">' + inner + '</a>';
		return '<div class="pp-ev">' + inner + '</div>';
	}
	function ppTimeline(p, f, all) {
		var L = ppItems(p), F = [['all', 'All'], ['mail', 'Emails'], ['act', 'Opens & clicks'], ['conv', 'Conversations'], ['civi', 'CiviCRM']];
		var cnt = {}; L.forEach(function (x) { cnt[x.k] = (cnt[x.k] || 0) + 1; });
		var list = f === 'all' ? L : L.filter(function (x) { return x.k === f; }), h = '', mon = '';
		list.slice(0, all ? 2000 : 150).forEach(function (x) { var mo = dt(x.at).toLocaleDateString([], { month: 'long', year: 'numeric' }); if (mo !== mon) { h += '<div class="pp-mon">' + esc(mo) + '</div>'; mon = mo; } h += ppRow(x); });
		return '<div class="pp-filt">' + F.filter(function (x) { return x[0] === 'all' || cnt[x[0]]; }).map(function (x) { return '<button type="button" data-ptf="' + x[0] + '"' + (f === x[0] ? ' class="on"' : '') + '>' + x[1] + ' <small>' + (x[0] === 'all' ? L.length : cnt[x[0]]) + '</small></button>'; }).join('') + '</div>' +
			(h || '<div class="cbm-empty">Nothing here yet.</div>') + (!all && list.length > 150 ? '<div class="cbm-older"><button type="button" class="cbm-btn2 sm" data-pall>Show all ' + list.length + '</button></div>' : '');
	}
	var ESCORE = 'Counts detected opens, clicks and replies only. It says nothing about someone’s interest or connection with Chabad.';
	function ppOverview(p) {
		var e = p.eng || {}, c = p.civi, g = p.gmail || {}, why = [];
		if (e.got) why.push('Opens detected in ' + e.opened + ' of ' + e.got + ' emails (' + ppPct(e.rate) + ')');
		if (e.clicked) why.push('clicked links in ' + e.clicked);
		if (e.wrote) why.push('wrote to you ' + e.wrote + (e.wrote > 1 ? ' times' : ' time'));
		if (e.last) why.push('last activity ' + agoTxt(e.last));
		var strip = (e.strip || []).map(function (s) { return '<i class="d-' + s + '" title="' + { c: 'Clicked or replied', o: 'Likely open', m: 'Possible open', n: 'No detected open', b: 'Bounced or not sent' }[s] + '"></i>'; }).join('');
		var tile = function (v, l, s) { return '<div class="pp-tile"><b>' + v + '</b><span>' + l + '</span>' + (s ? '<small>' + s + '</small>' : '') + '</div>'; };
		var sp = e.split || {}, cv = sp.cv || [0, 0], cm = sp.cm || [0, 0];
		var h = '<div class="pp-eng lv-' + esc(e.level || 'new') + '"><div class="sc"><b>' + (e.level === 'new' ? '–' : (e.score || 0)) + '</b><small>of 100</small></div><div class="tx"><small class="es" title="' + ESCORE + '">Email activity score</small><b class="lb">' + esc(e.label || '') + '</b><p>' + (why.length ? esc(why.join(', ')).replace(/^./, function (ch) { return ch.toUpperCase(); }) + '.' : 'No emails or replies yet.') + '</p>' +
			'<div class="bar"><i style="width:' + (e.level === 'new' ? 0 : Math.max(3, e.score || 0)) + '%"></i></div></div></div>';
		if (strip) h += '<div class="pp-strip"><span>Last ' + (e.strip || []).length + ' emails, oldest first</span><div>' + strip + '</div><small><i class="d-c"></i>clicked or replied <i class="d-o"></i>likely open <i class="d-m"></i>possible open <i class="d-n"></i>no detected open <i class="d-b"></i>bounced</small></div>';
		h += '<div class="pp-tiles">' +
			tile(e.got ? ppPct(e.rate) : '–', 'Detected opens', e.got ? e.opened + ' of ' + e.got + ' emails' : 'No emails yet') +
			tile(e.clicked || 0, 'Clicked a link', e.got ? 'in ' + ppPct(e.clicked / e.got) + ' of emails' : '') +
			tile(g.from_them || 0, 'Wrote to you', g.last_from ? 'Last ' + agoTxt(g.last_from) : '') +
			tile(g.to_them || 0, 'You wrote', 'from Gmail') +
			(c ? tile((e.events || 0) + (e.rsvps || 0), 'Events & RSVPs', '') + tile(c.gifts && c.gifts.n ? money(c.gifts.total) : '–', 'Giving', c.gifts && c.gifts.n ? c.gifts.n + ' gift' + (c.gifts.n > 1 ? 's' : '') : 'No gifts') : '') + '</div>';
		if (cv[0]) h += '<p class="pp-note">Detected opens: Chabad Mail ' + cm[1] + ' of ' + cm[0] + ', CiviCRM mass emails ' + cv[1] + ' of ' + cv[0] + '. CiviCRM also counts opens made automatically by some mail apps, so its number can look higher.</p>';
		var fam = ((c || {}).rels || []).filter(function (r) { return r.fam; });
		if (fam.length) h += '<h3 class="pp-h">Family</h3><div class="pp-rels">' + fam.map(function (r) { return '<span class="pp-rel">' + pl('<b>' + esc(r.name) + '</b>', r.email) + '<small>' + esc(r.rel) + (r.eng ? ' · opens in ' + r.eng.opened + ' of ' + r.eng.got : r.email ? ' · no emails yet' : ' · no email address') + '</small>' + (r.eng ? '<span class="cbm-chip pp-sc lv-' + esc(r.eng.level) + '" title="Email activity score. ' + ESCORE + '">' + r.eng.score + '</span>' : '') + '</span>'; }).join('') + '</div>' +
			(fam.some(function (r) { return r.email; }) ? '<p><button type="button" class="cbm-btn2 sm" data-pfam>' + ic('edit') + 'Email the family (' + (1 + fam.filter(function (r) { return r.email; }).length) + ')</button></p>' : '');
		var first = (c && c.name ? c.name : p.name || '').split(' ')[0] || 'them';
		h += '<h3 class="pp-h">Notes</h3><div class="pp-notes">' + (p.notes || []).map(function (n) { return '<div class="pp-n1"><div>' + esc(n.note).replace(/\n/g, '<br>') + '</div><small>' + esc([n.by, n.at ? fmt(n.at) : '', n.where === 'civi' ? 'in CiviCRM' : 'in Chabad Mail'].filter(Boolean).join(' · ')) + '</small></div>'; }).join('') +
			'<textarea id="pp-note-in" rows="2" placeholder="Add a private note about ' + esc(first) + '"></textarea><div class="pp-nrow"><button type="button" class="cbm-btn2 sm" data-pnote>Save note</button><small>' + (c && !c.own ? 'Saved on their CiviCRM record.' : 'Saved in Chabad Mail.') + ' Only your team sees notes.</small></div></div>';
		var F = ppFacts(p).filter(function (x) { return ['Chabad Mail', 'Recent', 'Events', 'Giving'].indexOf(x[0]) < 0; }); // those are in the tiles and the timeline
		if (F.length) h += '<h3 class="pp-h">About</h3><dl class="pp-dl">' + F.map(function (x) { return '<dt>' + x[0] + '</dt><dd>' + x[1] + '</dd>'; }).join('') + '</dl>';
		return h;
	}
	function ppEmails(p) {
		var m = p.mail || {}, g = p.gmail || {}, h = '';
		var sec = function (t, rows, note) { return '<h3 class="pp-h">' + t + '</h3>' + (note ? '<p class="pp-note">' + note + '</p>' : '') + (rows || '<p class="pp-note">None.</p>'); };
		h += sec('Sent from Chabad Mail (' + (m.emails || []).length + ')', (m.emails || []).map(function (x) { return '<button type="button" class="pp-em" data-pgo="m' + x.id + '" data-mid="' + x.mid + '"><span class="s">' + esc(x.subject || '(no subject)') + (x.n > 1 ? ' <small>to ' + x.n + ' people</small>' : '') + '</span>' + ppSt(x.st) + '<time>' + esc(fmt(x.date)) + '</time></button>'; }).join(''));
		h += sec('Conversations in Gmail (' + (g.items || []).length + ')', (g.items || []).map(function (x) { return '<button type="button" class="pp-em" data-pgo="t/' + esc(x.acct + '/' + x.id) + '"><span class="s">' + esc(x.subject || '(no subject)') + ' <small>' + esc(x.from || '') + (x.count > 1 ? ' · ' + x.count : '') + '</small></span><span class="cbm-chip acct">' + esc(x.acct) + '</span><time>' + esc(fmt(x.date)) + '</time></button>'; }).join(''),
			(g.from_them || g.to_them) ? (g.from_them ? 'They wrote to you ' + g.from_them + ' time' + (g.from_them === 1 ? '' : 's') : 'They haven’t written to you yet') + (g.to_them ? '; you wrote to them ' + g.to_them + ' time' + (g.to_them === 1 ? '' : 's') : '; you haven’t written to them') + ' (from Gmail).' + ((g.items || []).length >= 25 ? ' The newest conversations are shown; search the Inbox for older ones.' : '') : '');
		if ((p.civimail || []).length) h += sec('CiviCRM mass emails (' + p.civimail.length + ')', p.civimail.map(function (x) { return '<a class="pp-em" href="' + esc(x.url) + '" target="_blank" rel="noopener"><span class="s">' + esc(x.subject) + (x.clicks ? ' <small>' + x.clicks + ' click' + (x.clicks > 1 ? 's' : '') + '</small>' : '') + '</span>' + ppSt(x.st) + '<time>' + esc(fmt(x.date)) + '</time></a>'; }).join(''));
		return h;
	}
	function ppCivi(p) {
		var c = p.civi;
		if (OWN()) { // 2.4.0: what Contacts knows
			if (!c) return '<p class="pp-note">This address isn’t in Contacts yet.</p><p><button type="button" class="cbm-btn2 sm" data-bedit="' + esc(p.email) + '" data-bname="' + esc(p.name || '') + '">' + ic('person') + 'Add to Contacts</button></p>';
			var D = [['Title', c.title], ['Organization', c.org], ['Phone', c.phone], ['Address', c.address], ['Birthday', c.birth ? fmtDay(c.birth) : ''], ['Hebrew name', c.hebrew], ['Groups', (c.groups || []).join(', ')], ['Notes', c.note], ['Added', [c.source, c.added ? fmtDay(String(c.added).slice(0, 10)) : ''].filter(Boolean).join(', ')]].filter(function (x) { return x[1]; });
			return (D.length ? '<dl class="pp-dl">' + D.map(function (x) { return '<dt>' + x[0] + '</dt><dd>' + esc(x[1]).replace(/\n/g, '<br>') + '</dd>'; }).join('') + '</dl>' : '<p class="pp-note">Only the email address so far.</p>') +
				'<p><button type="button" class="cbm-btn2 sm" data-bedit="' + esc(p.email) + '">' + ic('edit') + 'Edit contact</button></p>';
		}
		if (!c) return '<p class="pp-note">' + (p.list ? 'On the Chabad Mail list “' + esc(p.list.label || '') + '”, kept out of CiviCRM.' : 'This address isn’t in CiviCRM yet.') + '</p>';
		var h = (c.rels || []).some(function (r) { return r.fam; }) ? '' : '<p class="pp-note">No family linked yet. Add relationships in CiviCRM (Spouse, Child, Sibling, Household member) and they show here and on Overview, with an “Email the family” button.</p>';
		if ((c.rels || []).length) h += '<h3 class="pp-h">Family & connections</h3><div class="pp-rels">' + c.rels.map(function (r) { return '<span class="pp-rel">' + pl('<b>' + esc(r.name) + '</b>', r.email) + '<small>' + esc(r.rel) + '</small></span>'; }).join('') + '</div>';
		if ((c.gifts_all || []).length) h += '<h3 class="pp-h">Giving (' + c.gifts.n + ' gifts · ' + money(c.gifts.total) + ')</h3>' + c.gifts_all.map(function (x) { return '<div class="pp-em"><span class="s">' + money(x.amount) + ' <small>' + esc([x.type, x.source].filter(Boolean).join(' · ')) + '</small></span>' + (x.status !== 'Completed' ? '<span class="cbm-chip">' + esc(x.status) + '</span>' : '') + '<time>' + esc(fmtDay((x.at || '').slice(0, 10))) + '</time></div>'; }).join('');
		if ((c.events_all || []).length) h += '<h3 class="pp-h">Events (' + c.events_all.length + ')</h3>' + c.events_all.map(function (x) { return '<div class="pp-em"><span class="s">' + esc(x.title) + '</span><span class="cbm-chip">' + esc(x.status) + '</span><time>' + esc(fmtDay((x.at || '').slice(0, 10))) + '</time></div>'; }).join('');
		if ((c.acts_all || []).length) h += '<h3 class="pp-h">CiviCRM activity (' + c.acts_all.length + ')</h3>' + c.acts_all.map(function (x) { return '<div class="pp-em"><span class="s">' + esc(x.type) + (x.subject ? ': ' + esc(x.subject) : '') + '</span>' + (x.status && x.status !== 'Completed' ? '<span class="cbm-chip">' + esc(x.status) + '</span>' : '') + '<time>' + esc(fmt(x.at)) + '</time></div>'; }).join('');
		return (h || '<p class="pp-note">Nothing else recorded in CiviCRM.</p>') + '<p><a class="cbm-btn2 sm" href="' + esc(c.url) + '" target="_blank" rel="noopener">Open in CiviCRM</a></p>';
	}
	function ppBody(p, tab, st) { return tab === 'time' ? ppTimeline(p, st.f || 'all', st.all) : tab === 'mail' ? ppEmails(p) : tab === 'civi' ? ppCivi(p) : ppOverview(p); }
	function personPop(email) {
		var old = $('.cbm-ppop'); if (old) old.remove();
		var d = document.createElement('div'), st = { tab: 'over', f: 'all', all: false }, P = null;
		d.className = 'cbm-dlg cbm-ppop';
		d.innerHTML = '<div role="dialog" aria-label="' + esc(email) + '"><div class="pp-top"><span class="cbm-av">' + esc(email.charAt(0).toUpperCase()) + '</span><div class="w"><h2>' + esc(email) + '</h2><small>Gathering everything from ' + CRMN() + ', Chabad Mail and Gmail…</small></div><button type="button" class="cbm-icon" data-x aria-label="Close" title="Close">' + ic('close') + '</button></div><div class="pp-body"><div class="cbm-empty">Loading…</div></div></div>';
		app.appendChild(d);
		var onKey = function (e) { if (e.key === 'Escape') { e.stopPropagation(); close(); } };
		var close = function () { d.remove(); document.removeEventListener('keydown', onKey, true); };
		document.addEventListener('keydown', onKey, true);
		var draw = function () {
			var c = P.civi, nm = (c && c.name) || P.name || P.email, sub = [c && c.title, c && c.employer].filter(Boolean).join(' · ');
			var X = []; fire('personTabs', P, X); // add-ons: { k, label, draw(el, P) }
			var n = ppItems(P).length, ne = ((P.mail || {}).emails || []).length + ((P.gmail || {}).items || []).length + (P.civimail || []).length;
			d.firstChild.innerHTML = '<div class="pp-top"><span class="cbm-av">' + esc(nm.charAt(0).toUpperCase()) + '</span><div class="w"><h2>' + esc(nm) + '</h2><small>' + esc(P.email) + (sub ? ' · ' + esc(sub) : '') + '</small></div>' +
				'<button type="button" class="cbm-btn2 sm" data-pmail>' + ic('edit') + '<span>Email</span></button>' + (c ? (c.own ? '<button type="button" class="cbm-btn2 sm pp-civi" data-bedit="' + esc(P.email) + '">' + ic('edit') + '<span>Edit</span></button>' : '<a class="cbm-btn2 sm pp-civi" href="' + esc(c.url) + '" target="_blank" rel="noopener">CiviCRM</a>') : '') +
				'<button type="button" class="cbm-icon" data-x aria-label="Close" title="Close">' + ic('close') + '</button></div>' +
				'<div class="pp-tabs">' + [['over', 'Overview'], ['time', 'Timeline', n], ['mail', 'Emails', ne], ['civi', OWN() ? 'Details' : 'CiviCRM']].concat(X.map(function (x) { return [x.k, x.label]; })).map(function (t) { return '<button type="button" data-ptab="' + t[0] + '"' + (st.tab === t[0] ? ' class="on"' : '') + '>' + t[1] + (t[2] ? ' <small>' + t[2] + '</small>' : '') + '</button>'; }).join('') + '</div>' +
				'<div class="pp-body">' + ppBody(P, st.tab, st) + (P.error ? '<p class="pp-note">' + esc(P.error) + '</p>' : '') + '</div>';
			X.forEach(function (x) { if (x.k === st.tab) { var el = $('.pp-body', d); el.innerHTML = ''; x.draw(el, P); } });
			fire('person', P, d, st.tab); // the popup was drawn: add-ons may add to it
		};
		d.addEventListener('click', function (e) {
			var t;
			if (e.target === d || e.target.closest('[data-x]')) return close();
			if ((t = e.target.closest('[data-ptab]'))) { st.tab = t.dataset.ptab; draw(); return; }
			if ((t = e.target.closest('[data-ptf]'))) { st.f = t.dataset.ptf; st.all = false; draw(); return; }
			if (e.target.closest('[data-pall]')) { st.all = true; draw(); return; }
			if (e.target.closest('[data-pnote]')) {
				var ta = $('#pp-note-in', d), txt = ta ? ta.value.trim() : '';
				if (!txt) { toast('Write a note first.'); return; }
				api('person-note', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ email: P.email, note: txt }) }).then(function (r) { P.notes = r.notes; if (S.pfull[P.email]) S.pfull[P.email].d = P; draw(); toast(r.saved_in === 'civi' ? 'Note saved in CiviCRM.' : 'Note saved.'); }).catch(function (er) { toast(er.message); });
				return;
			}
			if (e.target.closest('[data-pfam]')) { var cc = P.civi; close(); compose({ to: [{ email: P.email, name: (cc && cc.name) || P.name || '' }].concat(((cc || {}).rels || []).filter(function (r) { return r.fam && r.email; }).map(function (r) { return { email: r.email, name: r.name }; })) }); return; }
			if (e.target.closest('[data-pmail]')) { var c = P.civi; close(); compose({ to: [{ email: P.email, name: (c && c.name) || P.name || '' }] }); return; }
			if ((t = e.target.closest('[data-pgo]'))) {
				var h = t.dataset.pgo, m = h.match(/^t\/([^\/]+)\/(.+)$/);
				close(); S.focusMsg = +t.dataset.mid || 0;
				if (curKey() === h) { if (h.charAt(0) === 'm') openMsg(+h.slice(1)); return; }
				location.hash = m ? 't/' + encodeURIComponent(m[1]) + '/' + m[2] : h;
			}
		});
		ppGet(email).then(function (x) { if (!app.contains(d)) return; P = x; draw(); })
			.catch(function (er) { if (app.contains(d)) $('.pp-body', d).innerHTML = '<div class="cbm-empty">' + esc(er.message) + '</div>'; });
	}

	/* resend to the people who didn't open: a new Draft with the same email + attachments */
	function resend(m, mode) {
		if (!m) return;
		toast('Getting it ready…');
		api('resend', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ id: m.id, mode: mode || '' }) }).then(function (d) {
			S.draftCount = d.drafts; renderBoxes(); openDraft(d.draft);
			toast('Ready for the ' + d.n + ' ' + (d.n === 1 ? 'person' : 'people') + (mode === 'regulars' ? ' who usually open your emails but missed this one. A short personal line at the top helps.' : ' who didn’t open it. A new subject helps it stand out.') + ' Then press Send.');
		}).catch(function (e) { toast(e.message); });
	}

	/* follow-up reminders: the dialogs and the Follow-ups folder are in mod-followups.js */
	function fuKey(acct, id) { return String(acct).toLowerCase() + '/' + id; }
	function loadFus() { return api('followups').then(function (d) { S.fus = {}; S.fuDue = d.due; S.fuReplies = d.replies; d.items.forEach(function (x) { if (x.id) S.fus[fuKey(x.acct, x.id)] = x; if (x.batch) S.fus['b/' + x.batch] = x; }); markRemind(); renderBoxes(); }).catch(function () {}); }
	function markRemind() { app.querySelectorAll('[data-fu]').forEach(function (b) { var x = (S.fus || {})[b.dataset.fu], on = !!x; b.classList.toggle('on', on); var s = b.querySelector('span'); if (s) s.textContent = on ? (x.state === 'due' ? 'Follow-up due' : 'Reminder set') : 'Remind me'; b.title = on ? 'Reminder for ' + fmtZ(x.due) : 'Remind me to follow up'; }); }
	function remindMenu(acct, id, subject, to) { // from the conversation toolbar and the tracked email
		var who = S.view === 't' && S.thread ? (S.thread.messages.slice().reverse().filter(function (m) { return !m.sent; })[0] || {}) : null, em = who ? emailOf(who.reply_to || who.from) : S.msg && S.msg.recipients.length === 1 ? S.msg.recipients[0].email.toLowerCase() : '';
		if (window.CBMX.remind) window.CBMX.remind({ acct: acct, id: id, batch: who ? 0 : (S.msg || {}).id, subject: subject || '', email: mineList().indexOf(em) < 0 ? em : '', name: to || '' });
	}

	/* best time to send (Reports + Send later) */
	function hourLabel(h) { return h === 0 ? '12 AM' : h < 12 ? h + ' AM' : h === 12 ? '12 PM' : (h - 12) + ' PM'; }
	function whenChart(b) {
		if (!b.n) return '<div class="cbm-empty">Not enough opens yet.</div>';
		var mx = Math.max.apply(null, b.hours) || 1, dm = Math.max.apply(null, b.days) || 1, DN = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];
		var bars = b.hours.map(function (v, h) { return '<span class="hb' + (h === b.best_hour ? ' best' : '') + '" tabindex="0" data-tip="' + hourLabel(h) + ' to ' + hourLabel((h + 1) % 24) + ': ' + v + ' first open' + (v === 1 ? '' : 's') + '"><i style="height:' + (v ? Math.max(3, Math.round(v * 100 / mx)) : 0) + '%"></i></span>'; }).join('');
		return '<p class="cbm-whtip">' + (b.best_hour != null ? 'Suggested send time: around <b>' + hourLabel(b.best_hour) + '</b> (it’s in the Send later menu).' : 'After about 15 opens this will suggest a send time.') + ' Based on ' + b.n + ' first opens in the last 6 months.</p>' +
			'<div class="cbm-whh" role="img" aria-label="First opens by hour of the day">' + bars + '</div><div class="cbm-whax"><span>12 AM</span><span>6 AM</span><span>12 PM</span><span>6 PM</span><span>11 PM</span></div><p class="cbm-whcap" aria-live="polite">Tap or point at a bar to see the number.</p>' +
			'<div class="cbm-whd">' + b.days.map(function (v, i) { return '<div><span>' + DN[i] + '</span><span class="b"><i style="width:' + (v ? Math.max(2, Math.round(v * 100 / dm)) : 0) + '%"></i></span><em>' + v + '</em></div>'; }).join('') + '</div>';
	}
	function loadWhen(main) {
		var box = $('#cbm-when', main); if (!box) return;
		api('besttime').then(function (b) {
			S.boot.best = b.best_hour; box.innerHTML = whenChart(b);
			var cap = $('.cbm-whcap', box), show = function (e) { var t = e.target.closest && e.target.closest('.hb'); if (t) cap.textContent = t.dataset.tip; };
			box.addEventListener('mouseover', show); box.addEventListener('focusin', show); box.addEventListener('click', show);
		}).catch(function () { box.innerHTML = ''; });
	}

	/* this week: birthdays, Hebrew birthdays and yahrzeits from CiviCRM */
	function dayName(s) { var d = new Date(s + 'T12:00'), t = new Date(); t.setHours(12, 0, 0, 0); var n = Math.round((d - t) / 864e5); return n === 0 ? 'Today' : n === 1 ? 'Tomorrow' : d.toLocaleDateString([], { weekday: 'short', month: 'short', day: 'numeric' }); }
	function loadThisWeek(quiet) {
		S.view = null; S.msg = null; S.thread = null; renderBoxes();
		var main = $('#cbm-main');
		if (!quiet) main.innerHTML = '<div class="cbm-bar"></div><div class="cbm-scroll"><div class="cbm-empty">Loading…</div></div>';
		return api('thisweek').then(function (d) {
			if (S.box !== 'thisweek' || S.view) return;
			S.tw = d.items; S.boot.thisweek = d.items.length; renderBoxes();
			var K = { birthday: 'Birthday', hbirthday: 'Hebrew birthday', yahrzeit: 'Yahrzeit' };
			var rows = d.items.map(function (x, i) {
				var who = x.kind === 'yahrzeit' ? (x.family.length ? 'Family: ' + x.family.map(function (f) { return f.name; }).join(', ') : 'No family linked in CiviCRM') : (x.email || 'No email address');
				var can = x.kind === 'yahrzeit' ? x.family.some(function (f) { return f.email; }) : !!x.email;
				return '<div class="cbm-row cbm-twrow"><div class="cbm-who">' + pl(esc(x.name), x.kind === 'yahrzeit' ? '' : x.email) + '</div><div class="cbm-line"><span class="s">' + K[x.kind] + (x.note ? ' · ' + esc(x.note) : '') + '</span><span class="p"> – ' + esc(who) + '</span></div>' +
					'<div class="cbm-chips">' + (can ? '<button type="button" class="cbm-btn2 sm" data-tw="' + i + '">' + ic('edit') + 'Email</button>' : '') + '</div><div class="cbm-date">' + esc(dayName(x.date)) + '</div></div>';
			}).join('');
			var st = d.stats || {};
			main.innerHTML = '<div class="cbm-bar"><button type="button" class="cbm-icon" data-act="refresh" title="Refresh">' + ic('refresh') + '</button><span>' + (OWN() ? 'Birthdays in the next 7 days (from Contacts)' : 'Birthdays and yahrzeits in the next 7 days (from CiviCRM)') + '</span><span class="sp"></span></div><div class="cbm-scroll">' +
				(rows || '<div class="cbm-empty">' + ic('cake') + 'Nothing in the next 7 days.' + (OWN() ? '<small class="cbm-twhelp">Contacts has a birthday for ' + (st.dob || 0) + ' ' + (st.dob === 1 ? 'person' : 'people') + ' so far. Add birthdays in Contacts (open a person → Birthday), or import them from a spreadsheet.</small>' : st.dob !== undefined ? '<small class="cbm-twhelp">CiviCRM has a birth date for ' + st.dob + ' ' + (st.dob === 1 ? 'person' : 'people') + ' and ' + st.yz + ' yahrzeit' + (st.yz === 1 ? '' : 's') + ' so far. To fill this in: add the birth date on a contact’s record. For a yahrzeit, add the date of death on the person who passed away and a “Yahrzeit observed by” relationship to each family member.</small>' : '') + '</div>') + '</div>';
		}).catch(function (e) { if (!quiet) main.querySelector('.cbm-scroll').innerHTML = '<div class="cbm-empty">' + esc(e.message) + '</div>'; });
	}
	function twWrite(i) {
		var x = (S.tw || [])[i]; if (!x) return;
		if (x.kind === 'yahrzeit') compose({ to: x.family.filter(function (f) { return f.email; }).map(function (f) { return { email: f.email, name: f.name }; }), subject: '' });
		else compose({ to: [{ email: x.email, name: x.name }], subject: x.kind === 'birthday' ? 'Happy birthday!' : 'Happy Hebrew birthday!' });
	}

	/* notifications settings */
	function pushOk() { return 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window; }
	function b64key(s) { var p = '='.repeat((4 - s.length % 4) % 4), r = atob((s + p).replace(/-/g, '+').replace(/_/g, '/')), a = new Uint8Array(r.length); for (var i = 0; i < r.length; i++) a[i] = r.charCodeAt(i); return a; }
	function installHelp() {
		var d = document.createElement('div'); d.className = 'cbm-dlg';
		var ios = /iPhone|iPad/i.test(navigator.userAgent), sam = /SamsungBrowser/i.test(navigator.userAgent);
		d.innerHTML = '<div role="dialog" aria-label="Install Chabad Mail"><h2>' + ic('down') + 'Install Chabad Mail</h2>' +
			(ios ? '<ol><li>Open this page in <b>Safari</b>.</li><li>Tap the <b>Share</b> button.</li><li>Tap <b>Add to Home Screen</b>, then <b>Add</b>.</li></ol>' :
			'<ol><li>If you already have a Chabad Mail icon with the Chabad logo on it, press and hold it and remove it first.</li>' +
			(sam ? '<li>Tap the <b>☰</b> menu at the bottom, then <b>Add page to</b> → <b>Home screen</b>.</li>' :
			'<li>Tap Chrome’s <b>⋮</b> menu (top right).</li><li>Tap <b>Install app</b>. If you only see <b>Add to home screen</b>, tap it and pick <b>Install</b>, not “Create shortcut”.</li>') +
			'<li>Tap <b>Install</b>. The Chabad Mail icon appears with your apps.</li></ol>' +
			'<p class="small">If Chrome still only offers a shortcut, reload this page once, wait a few seconds, and try again.</p>') +
			'<div class="row"><button type="button" class="cbm-send" data-x>OK</button></div></div>';
		d.addEventListener('click', function (e) { if (e.target === d || e.target.closest('[data-x]')) d.remove(); });
		app.appendChild(d);
	}
	/* each time the app opens, this device sends its
	   push subscription again. The server keeps the phone's keys (so the text can travel inside the notification, encrypted) and gives
	   the device secret back, so a phone that lost either one repairs itself without turning notifications off and on. */
	function pushRefresh() {
		try {
			if (!pushOk() || Notification.permission !== 'granted') return;
			navigator.serviceWorker.ready.then(function (reg) { return reg.pushManager.getSubscription(); }).then(function (sub) {
				if (!sub) return;
				return api('push/refresh', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ sub: JSON.stringify(sub) }) }).then(function (r) {
					if (!r || !r.on || !r.secret) return;
					try { localStorage.setItem('cbm-push-id', r.id); } catch (e) {}
					S.push = true;
					return caches.open('cbm-push').then(function (c) { return c.put(BASE + '/push-secret', new Response(r.secret)); });
				});
			}).catch(function () {});
		} catch (e) {}
	}
	/** Turn notifications on for this device (asks the phone's permission); used by the Notifications dialog and the after-install popup. */
	function pushOn(p) {
		return Notification.requestPermission().then(function (perm) {
			if (perm !== 'granted') throw new Error('Notifications were not allowed.');
			return navigator.serviceWorker.register(BASE + '/sw.js', { scope: BASE || '/' }).then(function () { return navigator.serviceWorker.ready; });
		}).then(function (reg) {
			return reg.pushManager.getSubscription().then(function (s) { return s || reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: b64key(S.pushKey) }); });
		}).then(function (sub) {
			return api('push/subscribe', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ sub: JSON.stringify(sub), prefs: JSON.stringify(p || { mail: false, opens: true, clicks: true }) }) }); // activity only by default
		}).then(function (r) {
			try { localStorage.setItem('cbm-push-id', r.id); } catch (e) {}
			S.push = true;
			return caches.open('cbm-push').then(function (c) { return c.put(BASE + '/push-secret', new Response(r.secret)); }).then(function () { return r; });
		});
	}
	/* the first time the installed app opens (or right after
	   "Install app"), offer to turn notifications on. "Not now" asks again in a week; after 3 times it stops (Menu → Notifications still works). */
	function isApp() { try { return (window.matchMedia && ['standalone', 'minimal-ui', 'fullscreen', 'window-controls-overlay'].some(function (m) { return matchMedia('(display-mode: ' + m + ')').matches; })) || navigator.standalone === true; } catch (e) { return false; } }
	function notifAsk(force) {
		if (window.CBTOUR_ON) { setTimeout(function () { notifAsk(force); }, 1500); return; } // after the tour (tour.js)
		if (!pushOk() || document.body.classList.contains('wp-admin') || Notification.permission !== 'default' && !(isApp() && Notification.permission === 'granted') || $('.cbm-notifask')) return;
		var has = null, ask = null;
		try { has = localStorage.getItem('cbm-push-id'); ask = JSON.parse(localStorage.getItem('cbm-push-ask') || 'null'); } catch (e) {}
		if (has) return;
		if (!force && ask && (ask.n >= 3 || Date.now() - ask.t < 7 * 864e5)) return;
		api('push').then(function (info) {
			if ($('.cbm-dlg') || CW || document.visibilityState !== 'visible') { setTimeout(function () { notifAsk(force); }, 60000); return; } // busy (writing, another popup): try again in a minute
			S.pushKey = info.key;
			var phone = /Android|iPhone|iPad/i.test(navigator.userAgent) ? 'phone' : 'computer';
			var d = document.createElement('div'); d.className = 'cbm-dlg cbm-notifask';
			d.innerHTML = '<div role="dialog" tabindex="-1" aria-labelledby="cbm-na-h"><span class="cbm-na-ic">' + ic('bell') + '</span><h2 id="cbm-na-h">Know when someone opens your email</h2>' +
				'<p>Chabad Mail sends a notification to this ' + phone + ' when someone opens an email you sent or clicks a link in it, so you can follow up at the right moment. You can turn on new mail too, in Settings.</p>' + (Notification.permission === 'default' ? '<p>Next, your browser asks. Press <b>Allow</b>.</p>' : '') +
				'<div class="row"><button type="button" class="cbm-btn2" data-later>Not now</button><button type="button" class="cbm-send" data-yes>Continue</button></div></div>';
			var later = function () { try { localStorage.setItem('cbm-push-ask', JSON.stringify({ t: Date.now(), n: ((ask && ask.n) || 0) + 1 })); } catch (e) {} d.remove(); };
			d.addEventListener('click', function (e) {
				if (e.target === d || e.target.closest('[data-later]')) { later(); return; }
				var b = e.target.closest('[data-yes]'); if (!b) return;
				b.disabled = true; b.textContent = 'Turning on…';
				pushOn(null).then(function () { d.remove(); toast('Notifications are on for this ' + phone + '.', 'Choose which', notifDlg); })
					.catch(function (er) { later(); toast(er.message + ' You can turn them on later in the menu → Notifications.'); });
			});
			d.addEventListener('keydown', function (e) { if (e.key === 'Escape') later(); });
			app.appendChild(d); d.firstChild.focus();
		}).catch(function () {});
	}
	function notifDlg() {
		var d = document.createElement('div'); d.className = 'cbm-dlg';
		var id = null; try { id = localStorage.getItem('cbm-push-id'); } catch (e) {}
		var body = function (info, on) {
			var p = info.prefs || {};
			return '<div role="dialog" aria-label="Notifications"><h2>' + ic('bell') + 'Notifications on this device</h2>' +
				(!pushOk() ? '<p>This browser can’t show notifications. On Android, open Chabad Mail in Chrome, tap “Install app”, and turn them on inside the app.</p><div class="row"><button type="button" class="cbm-send" data-x>OK</button></div>' :
				Notification.permission === 'denied' ? '<p>Notifications are blocked for Chabad Mail. Allow them in your phone’s settings (Apps → Chabad Mail → Notifications), then come back here.</p><div class="row"><button type="button" class="cbm-send" data-x>OK</button></div>' :
				'<label class="cbm-sw"><input type="checkbox" data-on' + (on ? ' checked' : '') + '><span>Notifications on this ' + (/Android|iPhone|iPad/i.test(navigator.userAgent) ? 'phone' : 'device') + '</span></label>' +
				'<div class="cbm-kinds"' + (on ? '' : ' hidden') + '>' +
				'<label><input type="checkbox" data-k="mail"' + (p.mail === true ? ' checked' : '') + '><span><b>New mail</b><small>New email in your connected inboxes (checked every 5 minutes) and snoozed emails coming back</small></span></label>' +
				'<label><input type="checkbox" data-k="opens"' + (p.opens !== false ? ' checked' : '') + '><span><b>Opens</b><small>The first time each person opens an email you sent</small></span></label>' +
				'<label><input type="checkbox" data-k="clicks"' + (p.clicks !== false ? ' checked' : '') + '><span><b>Clicks</b><small>When someone clicks a link in your email</small></span></label>' +
				'<label><input type="checkbox" data-k="hide"' + (p.hide ? ' checked' : '') + '><span><b>Hide names and details</b><small>For the lock screen: only “New activity on an email you sent”</small></span></label>' +
				'<button type="button" class="cbm-btn2 sm" data-test>Send a test notification</button></div>' +
				'<p class="small">Only opens and clicks by real people count, not security scanners. Names and subjects stay private: your phone gets them straight from your own website. One email can have its own choices: use Notifications on that email, or the options menu while you write it.</p>' +
				'<div class="row"><button type="button" class="cbm-send" data-x>Done</button></div>') + '</div>';
		};
		var prefs = function () { var o = {}; d.querySelectorAll('[data-k]').forEach(function (c) { o[c.dataset.k] = c.checked; }); return o; };
		var draw = function () { api('push' + (id ? '?id=' + id : '')).then(function (info) { S.pushKey = info.key; d.innerHTML = body(info, !!(id && info.on)); }).catch(function (e) { d.innerHTML = '<div role="dialog"><p>' + esc(e.message) + '</p><div class="row"><button type="button" class="cbm-send" data-x>OK</button></div></div>'; }); };
		d.innerHTML = '<div role="dialog"><p>Loading…</p></div>'; app.appendChild(d); draw();
		var turnOn = function () { return pushOn(prefs().mail === undefined ? null : prefs()).then(function (r) { id = r.id; }); };
		var turnOff = function () {
			return navigator.serviceWorker.getRegistration(BASE || '/').then(function (reg) { return reg && reg.pushManager.getSubscription(); }).then(function (s) { return s && s.unsubscribe(); })
				.then(function () { return api('push/unsubscribe', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ id: id }) }); })
				.then(function () { try { localStorage.removeItem('cbm-push-id'); } catch (e) {} id = null; S.push = false; return caches.delete('cbm-push'); });
		};
		d.addEventListener('change', function (e) {
			if (e.target.matches('[data-on]')) { var want = e.target.checked; e.target.disabled = true; (want ? turnOn() : turnOff()).then(function () { toast(want ? 'Notifications are on for this device.' : 'Notifications are off for this device.'); draw(); }).catch(function (er) { toast(er.message); draw(); }); }
			if (e.target.matches('[data-k]') && id) api('push/prefs', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ id: id, prefs: JSON.stringify(prefs()) }) }).catch(function (er) { toast(er.message); });
		});
		d.addEventListener('click', function (e) {
			if (e.target === d || e.target.closest('[data-x]')) d.remove();
			if (e.target.closest('[data-test]')) api('push/test', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ id: id }) }).then(function () { toast('Test sent. It should appear in a few seconds.'); }).catch(function (er) { toast(er.message); });
		});
	}
	/* ---------- reports ---------- */
	function pct(a, b) { return b ? Math.round(a * 100 / b) : 0; }
	function loadReports(quiet) {
		S.view = null; S.msg = null; S.thread = null; renderBoxes();
		var main = $('#cbm-main'), days = S.rdays || 30;
		if (!quiet) main.innerHTML = '<div class="cbm-bar"></div><div class="cbm-scroll"><div class="cbm-empty">Loading…</div></div>';
		return api('reports?days=' + days + (S.rfq || '')).then(function (d) {
			if (S.box !== 'reports' || S.view) return;
			var T = d.totals;
			var tile = function (big, label, sub) { return '<div class="cbm-tile"><b>' + big + '</b><span>' + esc(label) + '</span>' + (sub ? '<small>' + esc(sub) + '</small>' : '') + '</div>'; };
			var range = [1, 7, 30, 90, 365].map(function (n) { return '<button type="button" class="cbm-rbtn' + (n === days ? ' on' : '') + '" data-rdays="' + n + '">' + (n === 1 ? '24 hours' : n === 365 ? '1 year' : n + ' days') + '</button>'; }).join('');
			var pe = function (n, b) { return b ? n + ' of ' + b + (b === 1 ? ' copy' : ' copies') : 'No copies'; };
			var h = '<div class="cbm-bar"><button type="button" class="cbm-icon" data-act="refresh" title="Refresh">' + ic('refresh') + '</button><span class="cbm-rng">' + range + '</span><span class="sp"></span></div><div class="cbm-scroll"><div class="cbm-rep">' + fireHtml('reportsTop', d) +
				'<div class="cbm-tiles">' +
				tile(T.open_base ? pct(T.opened, T.open_base) + '%' : '–', 'Detected opens', pe(T.opened, T.open_base)) +
				tile(T.click_base ? pct(T.clicked, T.click_base) + '%' : '–', 'Clicked a link', pe(T.clicked, T.click_base)) +
				tile(T.emails, T.emails === 1 ? 'Email' : 'Emails', T.submitted + (T.submitted === 1 ? ' copy' : ' copies') + ' sent to ' + T.people + (T.people === 1 ? ' person' : ' people')) +
				tile(T.failed + T.bounced + T.rejected, 'Bounced or failed', T.n ? pct(T.failed + T.bounced + T.rejected, T.n) + '% of copies' : '') +
				tile(T.unsub, 'Unsubscribed', '') + '</div><div data-rx="top"></div>' +
				'<h2>Opens and clicks ' + (d.hourly ? 'per hour' : 'per day') + '</h2>' + lineChart(d.daily, Math.max(300, Math.min(720, main.clientWidth - 60))) +
				'<h2>Each email <small>share of copies with a detected open and with a click</small></h2>' + barChart(d.emails) + '<div data-rx="end"></div>' +
				'<h2>When people open <small>first opens by hour of the day and by day of the week</small></h2><div class="cbm-when" id="cbm-when"><div class="cbm-empty">Loading…</div></div>' +
				'<p class="cbm-repnote">Automated requests and test emails are never counted. Opens are approximate: some mail apps load pictures by themselves and some hide them, so “no detected open” does not mean an email wasn’t read.' + (T.shared ? ' ' + T.shared + ' email' + (T.shared > 1 ? 's' : '') + ' sent to several people at once ' + (T.shared > 1 ? 'are' : 'is') + ' not in the numbers per copy.' : '') + '</p>' +
				'</div></div>';
			main.innerHTML = h;
			wireCharts(main, d);
			loadWhen(main);
			fire('reports', d, main);
		}).catch(function (e) { if (!quiet) main.querySelector('.cbm-scroll').innerHTML = '<div class="cbm-empty">' + esc(e.message) + '</div>'; });
	}
	function lineChart(rows, W) {
		if (!rows.length) return '';
		W = W || 720; var H = W < 500 ? 200 : 220, L = 34, R = 12, Tp = 14, B = 28, max = 1;
		rows.forEach(function (r) { max = Math.max(max, r.opens, r.clicks); });
		var nice = max <= 5 ? 5 : max <= 10 ? 10 : Math.ceil(max / 10) * 10, n = rows.length;
		var x = function (i) { return L + (n === 1 ? 0 : i * (W - L - R) / (n - 1)); }, y = function (v) { return Tp + (H - Tp - B) * (1 - v / nice); };
		var path = function (k) { return rows.map(function (r, i) { return (i ? 'L' : 'M') + x(i).toFixed(1) + ' ' + y(r[k]).toFixed(1); }).join(''); };
		var grid = [0, nice / 2, nice].map(function (v) { return '<line x1="' + L + '" x2="' + (W - R) + '" y1="' + y(v) + '" y2="' + y(v) + '" class="gl"/><text x="' + (L - 6) + '" y="' + (y(v) + 4) + '" class="ax" text-anchor="end">' + v + '</text>'; }).join('');
		var step = Math.max(1, Math.ceil(n / (W < 500 ? 4 : 6))), ticks = rows.map(function (r, i) { return (i % step || (i !== n - 1 && n - 1 - i < step * 0.7)) && i !== n - 1 ? '' : '<text x="' + x(i) + '" y="' + (H - 8) + '" class="ax" text-anchor="' + (i === 0 ? 'start' : i === n - 1 ? 'end' : 'middle') + '">' + esc(dayLabel(r.d)) + '</text>'; }).join('');
		var last = rows[n - 1];
		return '<div class="cbm-legend"><span><i class="o"></i>Opens</span><span><i class="c"></i>Clicks</span></div>' +
			'<div class="cbm-chart" data-chart="line"><svg viewBox="0 0 ' + W + ' ' + H + '" role="img" aria-label="Opens and clicks per day">' + grid + ticks +
			'<path d="' + path('opens') + '" class="ln o"/><path d="' + path('clicks') + '" class="ln c"/>' +
			'<line class="xh" x1="0" x2="0" y1="' + Tp + '" y2="' + (H - B) + '" style="display:none"/><circle class="dot o" r="4" style="display:none"/><circle class="dot c" r="4" style="display:none"/>' +
			'<rect class="hit" x="' + L + '" y="0" width="' + (W - L - R) + '" height="' + H + '"/></svg><div class="cbm-tip" hidden></div></div>' +
			'<details class="cbm-tab"><summary>Show as a table</summary><table><thead><tr><th>Day</th><th>Opens</th><th>Clicks</th></tr></thead><tbody>' +
			rows.slice().reverse().filter(function (r) { return r.opens || r.clicks; }).map(function (r) { return '<tr><td>' + esc(dayLabel(r.d)) + '</td><td>' + r.opens + '</td><td>' + r.clicks + '</td></tr>'; }).join('') + '</tbody></table></details>';
	}
	function dayLabel(d) { if (d.indexOf(' ') > 0) { var q = d.split(/[- ]/); return new Date(+q[0], +q[1] - 1, +q[2], +q[3]).toLocaleTimeString([], { hour: 'numeric' }); } var p = d.split('-'); return new Date(+p[0], +p[1] - 1, +p[2]).toLocaleDateString([], { month: 'short', day: 'numeric' }); }
	function barChart(list) {
		if (!list.length) return '<div class="cbm-empty">No emails in this period.</div>';
		return '<div class="cbm-legend"><span><i class="o"></i>Detected opens</span><span><i class="c"></i>Clicked</span></div><div class="cbm-bars">' + list.map(function (m) {
			var o = pct(m.opened, m.open_base), c = pct(m.clicked, m.reached);
			return '<button type="button" class="cbm-brow" data-open="' + m.id + '" title="Open this email">' +
				'<span class="nm"><b>' + esc(m.subject || '(no subject)') + '</b><small>' + esc(fmt(m.date)) + ' · ' + m.reached + (m.reached === 1 ? ' person' : ' people') + (m.replied ? ' · ' + m.replied + ' replied' : '') + '</small></span>' +
				'<span class="bs"><span class="b"><i class="o" style="width:' + Math.max(o ? 1 : 0, o) + '%"></i><em>' + (m.noopen ? 'off' : o + '%') + '</em></span>' +
				'<span class="b"><i class="c" style="width:' + Math.max(c ? 1 : 0, c) + '%"></i><em>' + c + '%</em></span></span></button>';
		}).join('') + '</div>';
	}
	function wireCharts(root, d) {
		var box = root.querySelector('[data-chart="line"]'); if (!box) return;
		var svg = box.querySelector('svg'), tip = box.querySelector('.cbm-tip'), rows = d.daily, n = rows.length;
		var vb = svg.viewBox.baseVal, W = vb.width, H = vb.height, L = 34, R = 12, Tp = 14, B = 28, max = 1; rows.forEach(function (r) { max = Math.max(max, r.opens, r.clicks); });
		var nice = max <= 5 ? 5 : max <= 10 ? 10 : Math.ceil(max / 10) * 10;
		var x = function (i) { return L + (n === 1 ? 0 : i * (W - L - R) / (n - 1)); }, y = function (v) { return Tp + (H - Tp - B) * (1 - v / nice); };
		var xh = svg.querySelector('.xh'), dO = svg.querySelector('.dot.o'), dC = svg.querySelector('.dot.c');
		var show = function (ev) {
			var pt = svg.getBoundingClientRect(), cx = ((ev.touches ? ev.touches[0].clientX : ev.clientX) - pt.left) * W / pt.width;
			var i = Math.max(0, Math.min(n - 1, Math.round((cx - L) / ((W - L - R) / Math.max(1, n - 1))))), r = rows[i];
			xh.setAttribute('x1', x(i)); xh.setAttribute('x2', x(i)); xh.style.display = '';
			dO.setAttribute('cx', x(i)); dO.setAttribute('cy', y(r.opens)); dO.style.display = '';
			dC.setAttribute('cx', x(i)); dC.setAttribute('cy', y(r.clicks)); dC.style.display = '';
			tip.hidden = false; tip.innerHTML = '<b>' + esc(dayLabel(r.d)) + '</b><span><i class="o"></i>' + r.opens + ' opens</span><span><i class="c"></i>' + r.clicks + ' clicks</span>';
			var px = x(i) * pt.width / W; tip.style.left = Math.min(Math.max(px - 60, 0), pt.width - 130) + 'px';
		};
		var hide = function () { xh.style.display = dO.style.display = dC.style.display = 'none'; tip.hidden = true; };
		var hit = svg.querySelector('.hit'); hit.addEventListener('mousemove', show); hit.addEventListener('touchstart', show, { passive: true }); hit.addEventListener('touchmove', show, { passive: true }); hit.addEventListener('mouseleave', hide);
	}
	/* refresh button: reload what is on screen and the counts, stay on the same page */
	function refreshAll() {
		var b = $('#cbm-refresh'); if (b) b.classList.add('spin');
		S.gcache = {}; S.lcache = {}; S.tcache = {};
		var done = function () { if (b) setTimeout(function () { b.classList.remove('spin'); }, 300); };
		return api('boot').then(function (bt) {
			S.boot = bt; S.counts = bt.counts || {}; S.schedCount = bt.scheduled || 0; S.draftCount = bt.drafts || 0; S.gunread = +bt.gunread || 0; renderBoxes(); setDocTitle();
			var v = S.view;
			if (v && splitSet()) loadList(true);
			if (v === 't' && S.thread) return openThread(S.thread.acct, S.thread.id, true);
			if (/^s\d/.test(String(v))) return openSched(+String(v).slice(1));
			if (v) return openMsg(v, true);
			return loadList(true);
		}).then(done, function (e) { done(); toast(e.message); });
	}
	function openSched(id) { // preview a scheduled email, filled in as the first person
		S.view = 's' + id; renderBoxes();
		var main = $('#cbm-main');
		main.innerHTML = '<div class="cbm-bar"></div><div class="cbm-scroll"><div class="cbm-empty">Loading…</div></div>';
		api('scheduled/' + id).then(function (m) {
			if (S.view !== 's' + id) return;
			var fm = m.from.match(/^\s*"?([^"<]*?)"?\s*<([^>]+)>/) || [null, m.from, ''];
			var n = m.people.length, names = m.people.slice(0, 12).map(function (r) { return esc(r.name || r.email); }).join(', ') + (n > 12 ? ' and ' + (n - 12) + ' more' : '');
			var can = m.status === 'scheduled' || m.status === 'failed';
			main.innerHTML = '<div class="cbm-bar"><button type="button" class="cbm-icon" data-act="sback" title="Back to Scheduled">' + ic('back') + '</button><span class="sp"></span>' +
				(can ? '<span class="cbm-sacts" data-sid="' + m.id + '"><button type="button" class="cbm-btn2 sm" data-sact="edit">Edit</button><button type="button" class="cbm-btn2 sm" data-sact="now">Send now</button><button type="button" class="cbm-btn2 sm" data-sact="cancel">Cancel</button></span>' : '') + '</div>' +
				'<div class="cbm-scroll"><div class="cbm-view"><h1>' + esc(m.subject || '(no subject)') + '</h1>' +
				'<div class="cbm-meta"><div class="cbm-av">' + esc((fm[1] || '?').trim().charAt(0).toUpperCase()) + '</div><div class="w"><div class="f">' + esc(fm[1]) + (fm[2] ? ' <small>&lt;' + esc(fm[2]) + '&gt;</small>' : '') + '</div>' +
				'<div class="to">' + (m.separate ? 'to each person separately (' + n + '): ' : 'to ' + n + ': ') + names + '</div></div>' +
				'<div class="d"><span class="cbm-chip clk">' + ic('clock') + esc(m.status === 'scheduled' ? fmtZ(m.send_at) : m.status === 'partly' ? 'Not sent to everybody' : m.status === 'failed' ? 'Not sent' : m.status === 'sending' ? 'Sending…' : m.status) + '</span></div></div>' +
				'<div class="cbm-sprev">Preview as <b>' + esc(m.as) + '</b>, the first person on the list. Everyone gets their own name. The unsubscribe link doesn’t work in this preview.</div>' +
				'<iframe class="cbm-body-frame" title="Message" sandbox="allow-same-origin allow-popups allow-popups-to-escape-sandbox"></iframe>' +
				(m.attach.length ? '<div class="cbm-atts">' + m.attach.map(function (a) { return '<span class="cbm-att">' + ic('attach') + esc(a.name) + ' <small>' + size(a.size) + '</small></span>'; }).join('') + '</div>' : '') +
				'</div></div>';
			var f = main.querySelector('iframe');
			f.onload = function () { try { f.style.height = (f.contentDocument.documentElement.scrollHeight + 10) + 'px'; } catch (e) {} };
			f.srcdoc = '<!doctype html><html><head><meta charset="utf-8"><base target="_blank"><style>body{margin:0;font-family:Arial,Helvetica,sans-serif;font-size:14px;line-height:1.5;color:#222;overflow-wrap:anywhere}a{color:#1155cc}img{max-width:100%;height:auto}</style></head><body>' + m.html + '</body></html>';
		}).catch(function (e) { main.querySelector('.cbm-scroll').innerHTML = '<div class="cbm-empty">' + esc(e.message) + '</div>'; });
	}
	function schedAct(id, action) {
		if (action === 'cancel' && !confirm('Cancel this scheduled email? It will not be sent.')) return;
		if (action === 'edit') {
			if (!confirm('Open this email to make changes? It comes off the schedule and goes to Drafts. When you are done, use the clock next to Send to schedule it again.')) return;
			toast('Opening…');
			api('scheduled/' + id, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ action: 'edit' }) }).then(function (d) {
				S.schedCount = d.count; S.draftCount = d.drafts; loadSched(true);
				openDraft(d.draft);
				toast('Moved to Drafts (it was scheduled for ' + fmt(d.was, 1) + '). Use the clock next to Send to schedule it again.');
			}).catch(function (e) { toast(e.message); loadSched(true); });
			return;
		}
		toast(action === 'now' ? 'Sending…' : 'Cancelling…');
		api('scheduled/' + id, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ action: action }) }).then(function (d) {
			S.schedCount = d.count; toast(action === 'now' ? 'Sent.' : 'Cancelled. It will not be sent.', action === 'now' && d.id ? 'View message' : '', function () { location.hash = 'm' + d.id; });
			loadSched(true);
		}).catch(function (e) { toast(e.message); loadSched(true); });
	}

	/* ---------- Gmail: inbox, conversations, accounts ---------- */
	var gSeq = 0;
	function sepUpdate() {
		if (!CW) return;
		var l = $('.cbm-sep', CW.el), n = allAddr().length;
		if (!l.dataset.init) { l.dataset.init = 1; l.querySelector('input').checked = SET().sep === undefined ? true : !!+SET().sep; l.querySelector('input').addEventListener('change', function () { viaHint(); }); }
		l.hidden = n < 2;
	}
	function viaHint() {
		if (!CW) return;
		sepUpdate();
		var h = $('.cbm-cwf .hint', CW.el), g = isGmailFrom(CW.sel.value), n = allAddr().length;
		var to = CW.opts.track_open === undefined || +CW.opts.track_open, tc = CW.opts.track_click === undefined || +CW.opts.track_click, li = CW.opts.mailtype === 'list';
		h.innerHTML = ic('eye') + (g ? 'Gmail' : esc(OUT())) + (to && tc ? ' · tracked' : to ? ' · only opens tracked' : tc ? ' · only links tracked' : ' · not tracked') + (li ? ' · mailing list' : '');
		var sepOn = n > 1 && $('.cbm-sep input', CW.el).checked;
		h.title = sepOn ? 'Each person gets their own email; nobody sees the others. Opens and clicks are tracked for each person.' : g ? 'Sent from this account’s Gmail and saved in its Sent folder. ' + (n > 1 ? 'With several people it is one email, so opens and clicks are counted together.' : 'Opens and link clicks are tracked.') : 'Sent through ' + OUT() + '; everyone sees the To and Cc lines, and each person is tracked separately.';
	}
	function people(h) { // "A <a@x>, "B, C" <b@x>" → [{name, email}]
		var out = [], re = /\s*(?:"([^"]*)"|([^,<"]*?))\s*<([^>]+)>|([^\s,<>"]+@[^\s,<>"]+)/g, m;
		while ((m = re.exec(String(h || '')))) out.push(m[4] ? { name: '', email: m[4] } : { name: (m[1] || m[2] || '').trim(), email: m[3].trim() });
		return out;
	}
	function gAttr(iso, from) {
		var d = dt(iso), p = people(from)[0];
		var when = d.toLocaleDateString('en-US', { weekday: 'short', month: 'short', day: 'numeric', year: 'numeric' }) + ' at ' + d.toLocaleTimeString('en-US', { hour: 'numeric', minute: '2-digit' });
		var who = p ? (p.name ? p.name + ' <' + p.email + '>' : p.email) : String(from || '').replace(/"/g, '');
		return 'On ' + esc(when) + ' ' + esc(who) + ' wrote:';
	}
	function nameOf(h) { var p = people(h)[0]; return p ? (p.name || p.email) : String(h || ''); }
	function mineList() { return (S.boot.gmail || []).concat(S.boot.from.map(emailOf)); }
	function clean(html) { // incoming mail → safe HTML for quoting in the editor
		var d = new DOMParser().parseFromString(String(html || ''), 'text/html');
		d.querySelectorAll('script,style,link,meta,title,base,iframe,object,embed,form,input,button,textarea,select').forEach(function (n) { n.remove(); });
		d.querySelectorAll('*').forEach(function (n) {
			Array.prototype.slice.call(n.attributes).forEach(function (a) {
				if (/^on/i.test(a.name) || (/^(href|src|xlink:href|action|formaction)$/i.test(a.name) && /^\s*(javascript|vbscript|data:text)/i.test(a.value))) n.removeAttribute(a.name);
			});
		});
		return d.body ? d.body.innerHTML : '';
	}
	function setDocTitle() { document.title = C.title || 'Mail'; } // no unread count in the name; it even showed up as the app's name when installing

	function gRowHtml(t) {
		var who = S.box === 'gsent' ? 'To: ' + nameOf(t.to) : t.from;
		var accs = S.boot.gmail.length > 1 ? t.accts.map(function (a) { return '<span class="cbm-chip acct" title="' + esc(a) + '">' + esc(a) + '</span>'; }).join('') : '';
		return '<div class="cbm-row g' + (t.unread ? ' unread' : '') + '" data-t="' + esc(t.acct + '/' + t.id) + '" tabindex="0"><span class="cbm-ck" role="checkbox" aria-checked="false" aria-label="Select">' + ic('check') + '</span><div class="cbm-who">' + pl(esc(who), t.pe, true) + (t.count > 1 ? ' <small>' + t.count + '</small>' : '') + '</div>' +
			'<div class="cbm-line"><span class="s">' + esc(t.subject || '(no subject)') + '</span><span class="p"> – ' + esc(t.snippet) + '</span></div>' +
			'<div class="cbm-chips">' + trackIcon(t) + fireHtml('gchips', t) + accs + (t.attach ? '<span class="cbm-chip" title="Has attachments">' + ic('attach') + '</span>' : '') +
			'<button type="button" class="cbm-star' + (t.starred ? ' on' : '') + '" data-star="' + esc(t.acct + '/' + t.id) + '" title="' + (t.starred ? 'Starred' : 'Not starred') + '" aria-label="Star">' + ic(t.starred ? 'star' : 'starb') + '</button></div>' +
			'<div class="cbm-date" title="' + esc(fmt(t.date, 1)) + '">' + fmt(t.date) + '</div></div>';
	}
	function prefetchBoxes() {
		if (hasG() && S.box !== 'inbox') { var k = ['inbox', S.gun ? 1 : 0, S.acct, '', '""'].join('|'); if (!S.gcache[k]) api('g/list?box=inbox&q=&acct=' + encodeURIComponent(S.acct) + (S.gun ? '&unread=1' : '')).then(function (d) { S.gcache[k] = d; }).catch(function () {}); }
		['opened', 'sent', 'scheduled'].forEach(function (b, i) {
			if (b === S.box) return;
			setTimeout(function () {
				if (b === 'scheduled') return; // tiny list, loads fast anyway
				var lk = b + '||1'; if (!S.lcache[lk]) api('messages?box=' + b + '&q=&page=1').then(function (d) { S.lcache[lk] = d; }).catch(function () {});
			}, 250 * i);
		});
	}
	function gKey() { return [S.box, S.box === 'inbox' && S.gun && !S.q ? 1 : 0, S.acct, S.q, JSON.stringify(S.gpt[S.gpt.length - 1] || '')].join('|'); }
	function loadG(quiet) {
		if (!split()) { S.view = null; S.msg = null; S.thread = null; } renderBoxes();
		var main = $('#cbm-main'), seq = ++gSeq, pt = S.gpt[S.gpt.length - 1], key = gKey(), un = S.box === 'inbox' && S.gun && !S.q;
		if (S.gcache[key]) { gRender(S.gcache[key]); quiet = true; } // show the last list right away, then refresh it
		else if (!quiet) main.innerHTML = '<div class="cbm-bar"></div><div class="cbm-scroll"><div class="cbm-empty">Loading…</div></div>';
		return api('g/list?box=' + encodeURIComponent(S.box) + '&q=' + encodeURIComponent(S.q) + '&acct=' + encodeURIComponent(S.acct) + (un ? '&unread=1' : '') + (pt ? '&pt=' + encodeURIComponent(JSON.stringify(pt)) : '')).then(function (d) {
			S.gcache[key] = d;
			if ((S.view && !split()) || seq !== gSeq) return;
			gRender(d);
		}).catch(function (e) { if (!quiet && seq === gSeq) main.querySelector('.cbm-scroll').innerHTML = '<div class="cbm-empty">' + esc(e.message) + '</div>'; });
	}
	function gRender(d) {
		var main = $('#cbm-main'), un = S.box === 'inbox' && S.gun && !S.q;
		var sc = main.querySelector('.cbm-scroll'), top = sc && main.querySelector('.cbm-bar [data-act="refresh"]') ? sc.scrollTop : 0;
		var ck = S.view === 't' && $('#cbm-read') ? curKey() : '', isCk = function (t) { return 't/' + t.acct + '/' + t.id === ck; }; // split view: what you are reading stays in the list, also when it is no longer unread
		if (ck && S.gbox === S.box && !d.items.some(isCk)) { var keep = (S.gitems || []).filter(isCk)[0]; if (keep) { d.items.push(keep); d.items.sort(function (a, b) { return b.ts - a.ts; }); } }
		S.gitems = d.items; S.gnext = d.next; S.gbox = S.box;
		S.gunread = Object.keys(d.unread || {}).reduce(function (s, k) { return s + (+d.unread[k] || 0); }, 0);
		S.nav = d.items.map(function (t) { return 't/' + t.acct + '/' + t.id; });
		renderBoxes(); setDocTitle();
		var sel = S.boot.gmail.length > 1 ? '<select class="cbm-acsel" aria-label="Account"><option value="">All accounts</option>' + S.boot.gmail.map(function (e) { return '<option value="' + esc(e) + '"' + (e === S.acct ? ' selected' : '') + '>' + esc(e) + '</option>'; }).join('') + '</select>' : '';
		var seg = S.box === 'inbox' && !S.q ? '<div class="cbm-seg" role="group" aria-label="Show"><button type="button" data-act="gun"' + (S.gun ? ' class="on" aria-pressed="true"' : '') + '>Unread</button><button type="button" data-act="gall"' + (S.gun ? '' : ' class="on" aria-pressed="true"') + '>All</button></div>' : '';
		var empty = S.q ? 'Nothing matched your search.' : un ? 'No new mail. You’re all caught up.' : { inbox: 'Your inbox is empty.', starred: 'No starred conversations.', gsent: 'Nothing sent yet.' }[S.box] || 'No conversations with this label.';
		main.innerHTML = '<div class="cbm-bar"><button type="button" class="cbm-icon" data-act="refresh" title="Refresh">' + ic('refresh') + '</button>' + seg + sel +
			(S.q ? '<span class="cbm-qres">Results for “' + esc(S.q) + '”</span>' : /^l:/.test(S.box) ? '<b class="cbm-qres">' + esc(S.box.slice(2)) + '</b>' : '') + '<span class="sp"></span>' +
			'<button type="button" class="cbm-icon" data-act="gprev" title="Newer"' + (S.gpt.length ? '' : ' disabled') + '>' + ic('left') + '</button>' +
			'<button type="button" class="cbm-icon" data-act="gnext" title="Older"' + (d.next ? '' : ' disabled') + '>' + ic('right') + '</button></div>' +
			'<div class="cbm-scroll">' + (d.errors && d.errors.length ? '<div class="cbm-warn">' + d.errors.map(esc).join('<br>') + '</div>' : '') +
			(d.items.length ? d.items.map(gRowHtml).join('') : '<div class="cbm-empty">' + ic('inbox') + esc(empty) + (un ? '<div class="cbm-empty-acts"><button type="button" class="cbm-btn2" data-act="gall">Show all mail</button><button type="button" class="cbm-btn2" data-box="opened">See who opened your emails</button></div>' : '') + '</div>') + '</div>';
		if (!top && S.listTop) { top = S.listTop; S.listTop = 0; }
		if (top) main.querySelector('.cbm-scroll').scrollTop = top;
		fire('list', main);
	}

	function gCard(m, i, open) {
		if (!open) return '<div class="cbm-gm col" data-i="' + i + '" tabindex="0"><b>' + esc(m.sent ? 'me' : nameOf(m.from)) + '</b><span>' + esc(m.snippet) + '</span><time>' + esc(fmt(m.date)) + '</time></div>';
		var f = people(m.from)[0] || { name: m.from, email: '' };
		// name + address; senders that write "&amp;" in the name show "&"
		var who = function (p) { var n = String(p.name || '').replace(/&amp;/gi, '&').replace(/&quot;/gi, '"').replace(/&#39;/g, "'"); return pl(n && n.toLowerCase() !== p.email.toLowerCase() ? esc(n) + ' <small>&lt;' + esc(p.email) + '&gt;</small>' : esc(p.email), p.email); };
		var to = people(m.to).map(who).join(', '), cc = people(m.cc).map(who).join(', ');
		var atts = m.atts.filter(function (a) { return !a.inline || !/^image\//.test(a.mime); });
		return '<div class="cbm-gm" data-i="' + i + '"><div class="cbm-meta"><div class="cbm-av">' + esc((f.name || f.email || '?').trim().charAt(0).toUpperCase()) + '</div><div class="w"><div class="f">' + pl(esc(f.name || f.email) + (f.name ? ' <small>&lt;' + esc(f.email) + '&gt;</small>' : ''), f.email) + '</div>' +
			'<div class="to">to ' + (to || 'undisclosed recipients') + (cc ? ' · cc ' + cc : '') + '</div></div><div class="d">' + esc(fmt(m.date, 1)) + '</div></div>' +
			'<iframe class="cbm-body-frame" title="Message" sandbox="allow-same-origin allow-popups allow-popups-to-escape-sandbox"></iframe>' +
			(atts.length ? '<div class="cbm-atts">' + atts.map(function (a) { return '<button type="button" class="cbm-att" data-dl="' + i + ':' + m.atts.indexOf(a) + '">' + ic('dl') + esc(a.name) + ' <small>' + size(a.size) + '</small></button>'; }).join('') + '</div>' : '') + '</div>';
	}
	function fillFrame(f, html) {
		f.onload = function () { try { f.style.height = (f.contentDocument.documentElement.scrollHeight + 16) + 'px'; swipeOn(f.contentDocument); } catch (e) {} };
		f.srcdoc = '<!doctype html><html><head><meta charset="utf-8"><base target="_blank"><style>body{margin:0;font-family:Arial,Helvetica,sans-serif;font-size:14px;line-height:1.5;color:#222;overflow-wrap:anywhere}a{color:#1155cc}img{max-width:100%;height:auto}blockquote{margin:0 0 0 .8ex;border-left:1px solid #ccc;padding-left:1ex}</style></head><body>' + html + '</body></html>';
	}
	function drawCard(i, open) {
		var el = $('.cbm-gm[data-i="' + i + '"]'), m = S.thread.messages[i];
		el.outerHTML = gCard(m, i, open);
		if (open) fillFrame($('.cbm-gm[data-i="' + i + '"] iframe'), m.html);
		fire('gcard', i);
	}
	function tGet(acct, id, peek) {
		var k = acct + '/' + id, c = S.tcache[k];
		if (c && Date.now() - c.at < 180000) return c.p;
		var url = 'g/thread?acct=' + encodeURIComponent(acct) + '&id=' + encodeURIComponent(id) + (peek ? '&peek=1' : '');
		var p = api(url).catch(function (e) { // one quiet retry (a dropped connection shouldn't cost a slow open)
			if (!/fetch|network|load failed/i.test(e.message)) throw e;
			return new Promise(function (ok) { setTimeout(ok, 700); }).then(function () { return api(url); });
		});
		S.tcache[k] = { at: Date.now(), p: p, peek: !!peek };
		p.catch(function () { if (S.tcache[k] && S.tcache[k].p === p) delete S.tcache[k]; });
		return p;
	}
	var pfT;
	function prefetch() { // the conversations before and after this one, so moving between them is instant
		clearTimeout(pfT);
		pfT = setTimeout(function () {
			var i = navPos();
			if (i < 0 || S.view !== 't') return;
			[i + 1, i - 1].forEach(function (j) { var h = S.nav[j], t = h && h.match(/^t\/([^\/]+)\/(.+)$/); if (t) tGet(t[1], t[2], true).catch(function () {}); });
		}, 400);
	}
	function openThread(acct, id, quiet) {
		S.view = 't'; renderBoxes();
		var main = rpane(), k = acct + '/' + id, c = S.tcache[k], hit = c && Date.now() - c.at < 180000;
		if (quiet) { delete S.tcache[k]; hit = false; }
		if (!quiet && !hit) main.innerHTML = '<div class="cbm-bar"></div><div class="cbm-scroll"><div class="cbm-empty">Loading…</div></div>';
		return tGet(acct, id).then(function (th) {
			if (S.view !== 't' || decodeURIComponent(location.hash.slice(3)) !== k) return;
			var wasPeek = S.tcache[k] && S.tcache[k].peek;
			if (S.tcache[k]) S.tcache[k].peek = false;
			S.thread = th;
			var ms = th.messages, last = ms.length - 1, fi = -1;
			if (S.focusAt) { // opened from Activity: the sent message closest to when that reply went out
				var at = dt(S.focusAt).getTime(), best = 9e5;
				ms.forEach(function (m, i) { var d = Math.abs(dt(m.date).getTime() - at); if (m.sent && d < best) { best = d; fi = i; } });
				S.focusAt = null;
			}
			var many = ms.some(function (m) { return people(m.to).concat(people(m.cc)).filter(function (p) { return mineList().indexOf(p.email.toLowerCase()) < 0; }).length > 1; });
			var rOne = '<button type="button" class="cbm-btn2" data-act="reply">' + ic('reply') + 'Reply</button>', rAll = many ? '<button type="button" class="cbm-btn2" data-act="replyall">' + ic('replyall') + 'Reply all</button>' : ''; // Settings → Main reply button
			main.innerHTML = '<div class="cbm-bar"><button type="button" class="cbm-icon" data-act="back" title="Back">' + ic('back') + '</button>' +
				(th.trash ? '<button type="button" class="cbm-icon" data-g="untrash" title="Move out of Trash">' + ic('inbox') + '</button>'
					: (th.inbox ? '<button type="button" class="cbm-icon" data-g="archive" title="Archive (e)">' + ic('archive') + '</button>' : '<button type="button" class="cbm-icon" data-g="inbox" title="Move to Inbox">' + ic('inbox') + '</button>') +
					'<button type="button" class="cbm-icon" data-g="trash" title="Delete (#)">' + ic('trash') + '</button>') +
				'<button type="button" class="cbm-icon" data-g="unread" title="Mark as unread">' + ic('unread') + '</button>' +
				'<button type="button" class="cbm-icon" data-g="snooze" title="Snooze">' + ic('snooze') + '</button>' +
				'<button type="button" class="cbm-icon cbm-fu" data-act="tremind" data-fu="' + esc(fuKey(th.acct, th.id)) + '" title="Remind me if no reply">' + ic('alarm') + '</button>' +
				'<button type="button" class="cbm-icon cbm-star' + (th.starred ? ' on' : '') + '" data-g="' + (th.starred ? 'unstar' : 'star') + '" title="' + (th.starred ? 'Remove star' : 'Star') + '">' + ic(th.starred ? 'star' : 'starb') + '</button>' +
				fireHtml('threadTools', th) + '<span class="sp"></span><span class="cbm-chip acct" title="This conversation is in this account">' + esc(th.acct) + '</span>' + navHtml() + '</div>' +
				'<div class="cbm-scroll"><div class="cbm-view"><h1>' + esc(ms[0].subject || '(no subject)') + '</h1>' +
				ms.map(function (m, i) { return gCard(m, i, fi >= 0 ? i === fi : (i === last || m.unread)); }).join('') +
				'<div class="cbm-actions">' + (SET().reply === 'all' && many ? rAll + rOne : rOne + rAll) +
				'<button type="button" class="cbm-btn2" data-act="forward">' + ic('fwd') + 'Forward</button>' + fireHtml('threadActions', th) + '</div></div></div>';
			ms.forEach(function (m, i) { var f = $('.cbm-gm[data-i="' + i + '"] iframe'); if (f) fillFrame(f, m.html); });
			if (fi > 0) { var fc = $('.cbm-gm[data-i="' + fi + '"]'); if (fc) { fc.classList.add('cbm-focus'); setTimeout(function () { fc.scrollIntoView({ block: 'start' }); }, 40); } }
			var mineL = mineList(), lastIn = ms.slice().reverse().filter(function (x) { return !x.sent; })[0];
			var who = lastIn ? people(lastIn.reply_to || lastIn.from)[0] : people(ms[last].to).filter(function (p) { return mineL.indexOf(p.email.toLowerCase()) < 0; })[0];
			if (who && who.email && mineL.indexOf(who.email.toLowerCase()) < 0) personPanel(who.email.toLowerCase());
			markRemind();
			fire('thread', th, $('.cbm-view', main));
			if (ms.some(function (m) { return m.unread; })) {
				if (wasPeek) gModify(th.acct, th.id, 'read').catch(function () {}); // it was fetched ahead without marking it read
				else gDups(th.acct, th.id, 'read');
				ms.forEach(function (m) { m.unread = false; });
				Object.keys(S.gcache).forEach(function (ck) { S.gcache[ck].items.forEach(function (t) { if (t.acct === th.acct && t.id === th.id) t.unread = false; }); });
				if (S.gunread) { S.gunread--; renderBoxes(); setDocTitle(); }
				fire('gread', th.acct + '/' + th.id);
			}
			prefetch();
		}).catch(function (e) { if (!quiet) main.querySelector('.cbm-scroll').innerHTML = '<div class="cbm-empty">' + esc(e.message) + '</div>'; });
	}
	/** The same email in another of our accounts is shown as one row, so it follows what happens to that row. */
	function gDups(acct, id, action) { var it = gItem(acct + '/' + id); ((it && it.dups) || []).forEach(function (x) { post('g/modify', { acct: x.acct, id: x.id, action: action }).catch(function () {}); }); }
	/** Take a conversation out of the kept lists right away: deleted = everywhere, archived = Inbox only. */
	function gDrop(key, all) { Object.keys(S.gcache).forEach(function (k) { var c = S.gcache[k]; if (all || /^inbox\|[^|]*\|[^|]*\|\|/.test(k)) c.items = (c.items || []).filter(function (t) { return t.acct + '/' + t.id !== key; }); }); }
	function gModify(acct, id, action) {
		gDups(acct, id, action);
		return api('g/modify', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ acct: acct, id: id, action: action }) });
	}
	function threadAction(a) {
		var th = S.thread; if (!th) return;
		if (a === 'snooze') { var m0 = th.messages[0] || {}; snoozeMenu(th.acct, th.id, { subject: m0.subject, from: (th.messages[th.messages.length - 1] || {}).from, snippet: th.snippet }, function () { location.hash = ''; }); return; }
		var undo = { archive: 'inbox', trash: 'untrash', unread: 'read' }[a];
		gModify(th.acct, th.id, a).then(function () {
			if (a === 'star' || a === 'unstar') { openThread(th.acct, th.id, true); return; }
			var label = { archive: 'Conversation archived.', trash: 'Conversation moved to Trash.', unread: 'Marked as unread.', inbox: 'Moved to Inbox.', untrash: 'Moved out of Trash.' }[a];
			var i = navPos(), nx = $('#cbm-read') && i > -1 && (a === 'trash' || a === 'archive') && (S.nav[i + 1] || S.nav[i - 1]), key = th.acct + '/' + th.id;
			if (a === 'archive' || a === 'trash') gDrop(key, a === 'trash');
			delete S.tcache[key];
			location.hash = nx || ''; // split view goes on to the next one
			if (nx) loadList(true);
			toast(label, undo ? 'Undo' : '', function () { gModify(th.acct, th.id, undo).then(function () { return a === 'trash' && th.inbox ? gModify(th.acct, th.id, 'inbox') : 0; }).then(function () { S.gcache = {}; loadList(true); }); });
		}).catch(function (e) { toast(e.message); });
	}
	function fromFor(acct) {
		for (var i = 0; i < S.boot.from.length; i++) if (emailOf(S.boot.from[i]) === acct) return S.boot.from[i];
		return S.boot.from[0];
	}
	// answer from the address the person wrote to (one of ours on their To/Cc line, preferring the inbox it's in); our own sent message →
	// the address it was sent from.
	function replyFrom(th, m) {
		var ours = S.boot.from.map(function (f) { return emailOf(f).toLowerCase(); });
		var hit = function (e) { var i = ours.indexOf(String(e || '').toLowerCase()); return i < 0 ? '' : S.boot.from[i]; };
		if (m.sent) return hit(emailOf(m.from)) || fromFor(th.acct);
		var addr = people(m.to).concat(people(m.cc)).map(function (p) { return p.email.toLowerCase(); });
		if (addr.indexOf(String(th.acct).toLowerCase()) >= 0 && hit(th.acct)) return hit(th.acct);
		for (var i = 0; i < addr.length; i++) if (hit(addr[i])) return hit(addr[i]);
		return fromFor(th.acct);
	}
	function replyTo(kind) {
		var th = S.thread; if (!th) return;
		var ms = th.messages, m = ms[ms.length - 1], mine = mineList();
		var notMine = function (p) { return mine.indexOf(p.email.toLowerCase()) < 0; };
		var subj = ms[0].subject || '';
		var head = '<div><br></div>' + (sigFor(fromFor(th.acct)) && +SET().sig_reply !== 0 ? '<div class="cbm-sig">' + sigFor(fromFor(th.acct)) + '</div><div><br></div>' : '');
		if (kind === 'forward') {
			var html = head + '<div class="cbm-quote">---------- Forwarded message ---------<br>From: ' + esc(m.from) + '<br>Date: ' + esc(fmt(m.date, 1)) + '<br>Subject: ' + esc(m.subject) + '<br>To: ' + esc(m.to) + (m.cc ? '<br>Cc: ' + esc(m.cc) : '') + '<br><br>' + clean(m.html) + '</div>';
			var atts = m.atts.filter(function (a) { return !a.inline; });
			var go = function (files) { compose({ from: fromFor(th.acct), to: [], subject: /^fwd?:/i.test(subj) ? subj : 'Fwd: ' + subj, html: html, files: files }); if (CW) CW.f.to.input.focus(); };
			if (!atts.length) { go([]); return; }
			toast('Getting the attachments…');
			Promise.all(atts.map(function (a) {
				return api('g/attachment?acct=' + encodeURIComponent(th.acct) + '&msg=' + encodeURIComponent(m.id) + '&id=' + encodeURIComponent(a.id)).then(function (d) {
					var b = atob(d.data), u = new Uint8Array(b.length); for (var k = 0; k < b.length; k++) u[k] = b.charCodeAt(k);
					return new File([u], a.name, { type: a.mime || 'application/octet-stream' });
				});
			})).then(go).catch(function () { toast('The attachments could not be added; forwarding without them.'); go([]); });
			return;
		}
		var to, cc = [];
		if (m.sent) { to = people(m.to); if (kind === 'replyall') cc = people(m.cc); }
		else {
			to = people(m.reply_to || m.from);
			if (kind === 'replyall') { to = to.concat(people(m.to).filter(notMine)); cc = people(m.cc).filter(notMine); }
		}
		var seen = {}; var uniq = function (l) { return l.filter(function (p) { var k = p.email.toLowerCase(); if (seen[k]) return false; seen[k] = 1; return true; }); };
		to = uniq(to); cc = uniq(cc);
		var quote = head + '<div class="cbm-quote">' + gAttr(m.date, m.from) + '<blockquote>' + clean(m.html) + '</blockquote></div>';
		compose({ from: replyFrom(th, m), to: to, cc: cc, subject: /^re:/i.test(subj) ? subj : 'Re: ' + subj, html: '<div><br></div>' + quote, reply: { acct: th.acct, thread: th.id, mid: m.mid, refs: m.refs } });
		if (CW) placeCaretStart(CW.ed);
	}
	function download(i, k) {
		var th = S.thread, m = th.messages[i], a = m.atts[k];
		toast('Downloading ' + a.name + '…');
		api('g/attachment?acct=' + encodeURIComponent(th.acct) + '&msg=' + encodeURIComponent(m.id) + '&id=' + encodeURIComponent(a.id)).then(function (d) {
			var b = atob(d.data), u = new Uint8Array(b.length); for (var x = 0; x < b.length; x++) u[x] = b.charCodeAt(x);
			var url = URL.createObjectURL(new Blob([u], { type: a.mime || 'application/octet-stream' })), l = document.createElement('a');
			l.href = url; l.download = a.name; document.body.appendChild(l); l.click(); l.remove(); setTimeout(function () { URL.revokeObjectURL(url); }, 4000);
			var t = $('.cbm-toast'); if (t) t.remove();
		}).catch(function (e) { toast(e.message); });
	}

	function acctDlg() {
		var d = document.createElement('div'); d.className = 'cbm-dlg';
		d.innerHTML = '<div role="dialog" aria-label="Accounts"><h2>Accounts</h2><p>Loading…</p></div>';
		app.appendChild(d);
		d.addEventListener('click', function (e) { if (e.target === d || e.target.closest('[data-x]')) d.remove(); });
		d.addEventListener('keydown', function (e) { if (e.key === 'Escape') d.remove(); });
		api('g/accounts').then(function (a) {
			var by = {}; a.accounts.forEach(function (x) { by[x.email] = x; });
			var list = S.boot.from.map(emailOf).concat(a.accounts.map(function (x) { return x.email; }), S.boot.suggest || []).filter(function (e, i, l) { return e && l.indexOf(e) === i; });
			var back = location.href.split('#')[0].replace(/([?&])cbm_g=[^&]*&?/, '$1').replace(/[?&]$/, '');
			var link = function (e, label) { return '<a class="cbm-btn2" href="' + esc(a.connect + '&back=' + encodeURIComponent(back) + (e ? '&email=' + encodeURIComponent(e) : '')) + '">' + label + '</a>'; };
			d.firstChild.innerHTML = '<h2>Accounts</h2><p>Connected Google accounts show up in the Inbox, and email you send from them goes out through Gmail and is saved in that account’s Sent folder. Addresses that aren’t connected send through ' + esc(OUT()) + '.</p>' +
				'<ul class="cbm-accts">' + list.map(function (e) {
					var x = by[e], st = x ? (x.ok ? '<span class="cbm-chip ok">' + ic('check') + 'Connected</span>' : '<span class="cbm-chip bad">' + ic('error') + 'Needs reconnecting</span>') : '<span class="cbm-chip">Not connected</span>';
					return '<li><b>' + esc(e) + '</b>' + st + '<span class="sp"></span>' + (a.can_connect ? (x ? (x.ok ? '' : link(e, 'Reconnect')) + '<button type="button" class="cbm-btn2" data-rm="' + esc(e) + '">Remove</button>' : link(e, 'Connect Gmail')) : '') + '</li>';
				}).join('') + '</ul>' +
				(a.can_connect ? '<p class="small">You’ll sign in to Google as the account you’re connecting and allow access to Gmail. ' + link('', 'Connect another account') + '</p>' : '<p class="small">To connect an account, ' + (SA() ? 'sign in with your own email and password (not the team login).' : 'sign in to WordPress as an admin and open Mail there.') + '</p>') +
				'<div class="row"><button type="button" class="cbm-send" data-x>Done</button></div>';
			d.querySelectorAll('[data-rm]').forEach(function (b) {
				b.onclick = function () {
					if (!confirm('Disconnect ' + b.dataset.rm + '? Its mail will no longer show here, and email from it will go through ' + OUT() + '.')) return;
					api('g/accounts/remove', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ email: b.dataset.rm }) }).then(function () { location.reload(); }).catch(function (e) { toast(e.message); });
				};
			});
		}).catch(function (e) { d.firstChild.innerHTML = '<h2>Accounts</h2><p>' + esc(e.message) + '</p><div class="row"><button type="button" class="cbm-send" data-x>Close</button></div>'; });
	}

	/* ---------- moving between messages: buttons, j/k keys, swipe on phones ---------- */
	function curKey() { try { return decodeURIComponent(location.hash.slice(1)); } catch (e) { return location.hash.slice(1); } }
	function navPos() { return S.nav.indexOf(curKey()); }
	function navHtml() {
		var i = navPos(), n = S.nav.length;
		if (i < 0) return '';
		return '<span class="cbm-pos">' + (i + 1) + ' of ' + n + '</span>' +
			'<button type="button" class="cbm-icon" data-act="newer" title="Newer (k)" aria-label="Newer message"' + (i > 0 ? '' : ' disabled') + '>' + ic('left') + '</button>' +
			'<button type="button" class="cbm-icon" data-act="older" title="Older (j)" aria-label="Older message"' + (i < n - 1 ? '' : ' disabled') + '>' + ic('right') + '</button>';
	}
	function navGo(d) {
		var i = navPos(), h = i < 0 ? null : S.nav[i + d];
		if (!h) { if (i > -1) toast(d > 0 ? 'That was the last one in this list.' : 'That was the first one in this list.'); return false; }
		var nf = S.box === 'activity' && S.navFocus && S.navFocus[h]; if (nf) { S.focusMsg = nf.msg; if (nf.at) S.focusAt = nf.at; }
		var v = $('.cbm-view');
		if (v) { v.style.transition = ''; v.style.transform = 'translateX(' + (d > 0 ? -40 : 40) + 'px)'; v.style.opacity = '0'; }
		var t = h.match(/^t\/([^\/]+)\/(.+)$/);
		location.hash = t ? 't/' + encodeURIComponent(t[1]) + '/' + t[2] : h;
		return true;
	}
	function hScroll(el) { // is the finger on something that scrolls sideways (wide table)?
		for (; el && el.nodeType === 1; el = el.parentElement) {
			if (el.scrollWidth > el.clientWidth + 2) { var o = getComputedStyle(el).overflowX; if (o === 'auto' || o === 'scroll') return true; }
		}
		return false;
	}
	function swipeOn(root) {
		if (!root || root.cbmSwipe) return;
		root.cbmSwipe = 1;
		if (root.nodeType === 9) root.addEventListener('keydown', function (e) { fire('key', e); }); // shortcuts go on working after a click in the message
		var x0, y0, t0, live, dx, wide;
		root.addEventListener('touchstart', function (e) {
			if (!S.view || CW || e.touches.length !== 1 || $('.cbm-dlg')) { live = false; return; }
			x0 = e.touches[0].clientX; y0 = e.touches[0].clientY; t0 = Date.now(); live = true; dx = 0;
			wide = hScroll(e.target) || (root.nodeType === 9 && root.documentElement.scrollWidth > root.documentElement.clientWidth + 4);
		}, { passive: true });
		root.addEventListener('touchmove', function (e) {
			if (!live || wide) return;
			dx = e.touches[0].clientX - x0; var dy = e.touches[0].clientY - y0;
			if (Math.abs(dy) > 30 && Math.abs(dy) > Math.abs(dx)) { live = false; drag(0); return; }
			if (Math.abs(dx) > 12) drag(dx);
		}, { passive: true });
		root.addEventListener('touchend', function () {
			if (!live || wide) return; live = false;
			if (Math.abs(dx) > 70 && Date.now() - t0 < 900 && navGo(dx < 0 ? 1 : -1)) return;
			drag(0);
		}, { passive: true });
	}
	function drag(dx) {
		var v = $('.cbm-view'); if (!v) return;
		v.style.transition = dx ? 'none' : '';
		v.style.transform = dx ? 'translateX(' + Math.round(dx * 0.45) + 'px)' : '';
		v.style.opacity = dx ? String(Math.max(0.4, 1 - Math.abs(dx) / 500)) : '';
	}

	/* ---------- Activity: every open / click / delivery / unsubscribe / send, newest first ---------- */
	var ATYPES = [['all', 'All'], ['open', 'Opens'], ['click', 'Clicks'], ['reply', 'Replies'], ['confirmed', 'Confirmed'], ['delivery', 'Delivery'], ['sent', 'Sent'], ['you', 'My activity']];
	function host(u) { try { return new URL(u).hostname.replace(/^www\./, ''); } catch (e) { return ''; } }
	function relTime(iso) {
		var s = Math.round((Date.now() - dt(iso)) / 1000);
		if (s < 60) return 'just now'; if (s < 3600) return Math.round(s / 60) + ' min ago';
		var d = dt(iso), n = new Date();
		if (d.toDateString() === n.toDateString()) return d.toLocaleTimeString([], { hour: 'numeric', minute: '2-digit' });
		return d.toLocaleTimeString([], { hour: 'numeric', minute: '2-digit' });
	}
	function dayHead(iso) {
		var d = dt(iso), n = new Date(), y = new Date(); y.setDate(n.getDate() - 1);
		if (d.toDateString() === n.toDateString()) return 'Today';
		if (d.toDateString() === y.toDateString()) return 'Yesterday';
		return d.toLocaleDateString([], { weekday: 'long', month: 'long', day: 'numeric' });
	}
	function actRow(x) {
		var b = pl('<b>' + esc(x.who || 'Someone') + '</b>', x.email, true), subj = x.subject ? '<span class="s">“' + esc(x.subject) + '”</span>' : '', ic1, cls, txt;
		var many = function (w) { return x.n > 1 ? w + ' <b>' + x.n + ' people</b>' : w + ' ' + b; };
		var real = ['human', 'proxy', 'confirmed'].indexOf(clsOf(x)) > -1, aft = x.sec != null ? ' <small>' + esc(ago(x.sec)) + ' after sending</small>' : '';
		if (x.type === 'open') { ic1 = 'eye'; cls = real ? 'o' : ''; txt = b + (real ? (x.first ? ' likely opened ' : ' likely opened again: ') : ': pictures loaded in ') + subj + (x.client ? ' <small>' + esc(x.client) + '</small>' : '') + (x.first ? ' <small>first detected open,</small>' + aft : ''); }
		else if (x.type === 'click') { ic1 = 'link'; cls = 'c'; txt = b + ' clicked ' + (host(x.url) ? '<span class="u">' + esc(host(x.url)) + '</span>' : 'a link') + ' in ' + subj + aft; }
		else if (x.type === 'reply') { ic1 = 'reply'; cls = 'o'; txt = b + ' replied to ' + subj + aft; }
		else if (x.type === 'response') { ic1 = 'check'; cls = 'o'; txt = b + (x.changed ? ' changed the answer to' : ' answered') + ' “' + esc(x.label) + '” in ' + subj; }
		else if (x.type === 'delivered') { ic1 = 'check'; cls = 'd'; txt = many('Delivered to') + ' — ' + subj; }
		else if (x.type === 'bounce') { ic1 = 'error'; cls = 'x'; txt = many('Bounced:') + ' — ' + subj + (x.note ? ' <small>' + esc(x.note) + '</small>' : ''); }
		else if (x.type === 'reject') { ic1 = 'error'; cls = 'x'; txt = many('Rejected:') + ' — ' + subj; }
		else if (x.type === 'spam') { ic1 = 'error'; cls = 'x'; txt = b + ' marked ' + subj + ' as spam'; }
		else if (x.type === 'delayed') { ic1 = 'clock'; cls = 'w'; txt = many('Delivery delayed for') + ' — ' + subj; }
		else if (x.type === 'unsubscribe') { ic1 = 'error'; cls = 'w'; txt = b + ' unsubscribed' + (subj ? ' from ' + subj : ''); }
		else if (x.type === 'resubscribe') { ic1 = 'check'; cls = 'd'; txt = b + ' resubscribed'; }
		else if (x.type === 'sent') { ic1 = 'send'; cls = 's'; txt = 'You sent ' + subj + ' to ' + (x.n > 1 ? '<b>' + x.n + ' people</b>' : b) + (x.waiting ? ' <span class="cbm-chip">Sending…</span>' : '') + (x.failed > (x.unsure || 0) ? ' <span class="cbm-chip bad">' + (x.failed - (x.unsure || 0)) + ' not sent</span>' : '') + (x.unsure ? ' <span class="cbm-chip warn" title="' + UNSENT + '">' + x.unsure + ' not confirmed</span>' : '') + (x.noopen ? ' <span class="cbm-chip gray">Open tracking off</span>' : '') + (x.noclick ? ' <span class="cbm-chip gray">Link tracking off</span>' : ''); }
		else if (x.type === 'action') { var A = actText(x); ic1 = A[0]; cls = x.ok ? A[1] : 'x'; txt = A[2]; }
		else { var xr = fire('actRow', x, b, subj)[0] || ['pulse', 'd', b + ' ' + esc(x.type)]; ic1 = xr[0]; cls = xr[1]; txt = xr[2]; } // add-ons: [icon, color class, html]
		if (x.place) txt += ' <small class="pl" title="Approximate network location">' + esc(x.place) + '</small>';
		if (x.times > 1) txt += ' <button type="button" class="cbm-chip cbm-axp" data-axp="' + esc(x.key) + '" aria-expanded="' + !!(S.axp || {})[x.key] + '" title="' + ((S.axp || {})[x.key] ? 'Hide' : 'Show') + ' each one">' + x.times + '×</button>';
		var maybe = (x.type === 'open' || x.type === 'click') && (x.final === 0 || !real) ? ' <span class="cbm-chip ' + clsText(x)[0] + '" title="' + esc(x.reason || clsText(x)[2]) + '">' + clsText(x)[1] + '</span>' : '';
		var isNew = x.new || (S.anew && S.anew[x.key]);
		return '<div class="cbm-arow' + (isNew ? ' new' : '') + (x.verdict === 'auto' ? ' auto' : '') + '" data-batch="' + x.batch + '" data-msg="' + (x.msg || 0) + '"' + (x.th ? ' data-th="' + esc(x.th.join('|')) + '"' : x.thread && x.acct && x.kind !== 'g_trash' ? ' data-gt="' + esc(x.acct + '|' + x.thread) + '"' : '') + ' tabindex="0" title="' + esc(fmt(x.at, 1)) + (x.email ? ' · ' + esc(x.email) : '') + '">' +
			'<span class="ai ' + cls + '">' + ic(ic1) + '</span><span class="at">' + (isNew ? '<i class="cbm-dot"></i>' : '') + txt + maybe + '</span><time>' + esc(relTime(x.at)) + '</time></div>';
	}
	// your own actions (actlog.php). A failed one is red and says why. [icon, color class, html]
	function actText(x) {
		var s = x.subject ? '<span class="s">“' + esc(x.subject) + '”</span>' : '', w = x.who ? '<b>' + esc(x.who) + '</b>' : '',
			you = x.by ? '<b>' + esc(x.by) + '</b>' : 'You', when = function (v) { return v ? ' <small>' + esc(fmt(/Z|[+-]\d\d:?\d\d$/.test(v) ? v : v.replace(' ', 'T') + 'Z', 1)) + '</small>' : ''; },
			ga = x.acct ? ' <small>' + esc(x.acct) + '</small>' : '', fail = x.ok ? '' : ' <span class="cbm-chip bad">failed</span>' + (x.error ? ' <small class="cbm-aerr">' + esc(x.error) + '</small>' : '');
		var k = x.kind, r;
		if (k === 'send') r = ['error', 'x', you + ' tried to send ' + (s || 'an email') + (w ? ' to ' + w : '') + ' — <b>not sent</b>'];
		else if (k === 'schedule') r = ['clock', 's', you + ' scheduled ' + s + (w ? ' to ' + w : '') + ' for' + when(x.detail)];
		else if (k === 'sched_fail') r = ['error', 'x', 'Scheduled email ' + s + (w ? ' to ' + w : '') + ' — <b>not sent</b>'];
		else if (k === 'sched_cancel') r = ['close', 'w', you + ' cancelled the scheduled email ' + s + (w ? ' to ' + w : '')];
		else if (k === 'sched_now') r = ['send', 's', you + ' sent the scheduled email ' + s + ' now' + (w ? ' to ' + w : '')];
		else if (k === 'sched_edit') r = ['edit', 'd', you + ' moved the scheduled email ' + s + ' back to Drafts to edit'];
		else if (k === 'test') r = ['send', 'd', you + ' sent a test of ' + (s || 'an email') + (w ? ' to ' + w : '')];
		else if (k === 'draft') r = ['drafts', 'd', you + ' started a draft ' + (s || '') + (w ? ' to ' + w : '')];
		else if (k === 'draft_save') r = ['drafts', 'd', you + ' saved the draft ' + s];
		else if (k === 'draft_del') r = ['trash', 'w', you + ' deleted the draft ' + (s || '(no subject)') + (w ? ' to ' + w : '')];
		else if (k === 'resend') r = ['send', 'd', you + ' made a resend draft of ' + s + (x.detail ? ' for <b>' + esc(x.detail) + '</b> who didn’t open it' : '')];
		else if (k === 'nudge') r = ['send', 'd', you + ' made a nudge draft of ' + s + (x.detail ? ' for <b>' + esc(x.detail) + '</b> regulars who missed it' : '')];
		else if (/^g_/.test(k)) {
			var v = { g_archive: ['archive', 'archived'], g_inbox: ['inbox', 'moved to Inbox'], g_trash: ['trash', 'deleted'], g_untrash: ['inbox', 'restored'], g_unread: ['unread', 'marked unread'], g_star: ['star', 'starred'], g_unstar: ['star', 'unstarred'], g_label: ['tag', 'changed the labels of'] }[k] || ['pulse', k.slice(2)];
			r = [v[0], 'd', you + ' ' + v[1] + ' ' + (s || (+x.detail > 1 ? esc(x.detail) + ' conversations' : 'a conversation')) + (w ? ' from ' + w : '') + ga];
		}
		else if (k === 'snooze') r = ['snooze', 'd', you + ' snoozed ' + (s || 'some conversations') + (w ? ' from ' + w : '') + ' until' + when(x.detail)];
		else if (k === 'unsnooze') r = ['snooze', 'd', you + ' unsnoozed ' + (s || 'a conversation')];
		else if (k === 'followup') r = ['alarm', 'd', you + ' set a follow-up reminder for ' + s + (w ? ' to ' + w : '') + (/^\d+$/.test(x.detail) ? ' in ' + esc(x.detail) + ' days' : '')];
		else if (k === 'followup_cancel') r = ['alarm', 'd', you + ' cancelled a follow-up reminder' + (s ? ' for ' + s : '')];
		else if (k === 'template') r = ['tpl', 'd', you + ' saved the template ' + s];
		else if (k === 'template_del') r = ['tpl', 'w', you + ' deleted the template ' + s];
		else if (k === 'signature') r = ['sig', 'd', you + ' changed the signature' + (w ? ' for ' + w : '')];
		else if (k === 'settings') r = ['gear', 'd', you + ' changed Settings'];
		else if (k === 'push_prefs') r = ['bell', 'd', you + ' changed notification settings'];
		else if (k === 'person') r = ['person', 'd', you + ' saved the name ' + w + (x.detail ? ' for ' + esc(x.detail) : '')];
		else if (k === 'note') r = ['edit', 'd', you + ' saved a note on ' + w];
		else if (k === 'note_del') r = ['edit', 'd', you + ' removed the note on ' + w];
		else if (k === 'people_hide') r = ['person', 'w', you + ' hid ' + w + ' from Engagement'];
		else if (k === 'people_unhide') r = ['person', 'd', you + ' brought back ' + w + ' in Engagement'];
		else if (k === 'unsub_remove') r = ['check', 'd', you + ' removed ' + w + ' from Unsubscribed (they can get emails again)'];
		else if (k === 'acct_remove') r = ['acct', 'w', you + ' disconnected the account ' + w];
		else r = ['pulse', 'd', you + ' ' + esc(k)];
		r[2] += fail;
		return r;
	}
	// activity on a reply you sent → that person's conversation (their copy of the original, their reply, your reply), scrolled to YOUR
	// reply with the others folded. Other activity → the tracked email as before.
	function actGo(row) {
		if (row.dataset.gt) { var gt = row.dataset.gt.split('|'); location.hash = 't/' + gt[0] + '/' + gt[1]; return; }
		var th = row.dataset.th ? row.dataset.th.split('|') : null;
		if (th && th.length === 3) { S.focusAt = th[2]; location.hash = 't/' + th[0] + '/' + th[1]; return; }
		S.focusMsg = +row.dataset.msg || 0;
		if (+row.dataset.batch) location.hash = 'm' + row.dataset.batch;
	}
	/** The filter row of the Activity page. */
	function afHtml() {
		var f = S.af || {}, froms = (S.boot.from || []).map(emailOf).filter(function (x, i, a) { return a.indexOf(x) === i; });
		return '<form class="cbm-afil"><label>Person <input type="search" name="who" value="' + esc(f.who || '') + '" placeholder="Name or address"></label>' +
			(froms.length > 1 ? '<label>Sent from <select name="acct"><option value="">Any address</option>' + froms.map(function (x) { return '<option' + (f.acct === x ? ' selected' : '') + '>' + esc(x) + '</option>'; }).join('') + '</select></label>' : '') +
			'<label>From <input type="date" name="d1" value="' + esc(f.d1 || '') + '"></label><label>To <input type="date" name="d2" value="' + esc(f.d2 || '') + '"></label>' +
			'<label class="ck" title="Also show opens and clicks made by security scanners and mail filters"><input type="checkbox" data-act="aauto"' + (S.aauto ? ' checked' : '') + '>Show automated</label>' +
			'<label class="ck" title="One line for each open and click, instead of one line for repeats"><input type="checkbox" name="every"' + (S.aevery ? ' checked' : '') + '>Show every repeat</label>' +
			(S.afq ? '<button type="button" class="cbm-btn2 sm" data-afclear>Clear</button>' : '') + '</form>';
	}
	function afSet() {
		var f = S.af || {}, u = function (d, add) { var p = d.split('-'); return new Date(+p[0], +p[1] - 1, +p[2] + add).toISOString().slice(0, 19).replace('T', ' '); };
		S.afq = (f.who ? '&who=' + encodeURIComponent(f.who) : '') + (f.acct ? '&acct=' + encodeURIComponent(f.acct) : '') + (f.d1 ? '&since=' + encodeURIComponent(u(f.d1, 0)) : '') + (f.d2 ? '&until=' + encodeURIComponent(u(f.d2, 1)) : '');
		S.acts = null; S.anext = null; loadActivity();
	}
	app.addEventListener('change', function (e) {
		var fm = e.target.closest('.cbm-afil'); if (!fm || e.target.dataset.act) return;
		if (e.target.name === 'every') { S.aevery = e.target.checked; loadActivity(true); return; }
		S.af = S.af || {}; S.af[e.target.name] = e.target.value.trim(); afSet();
	});
	app.addEventListener('submit', function (e) { if (e.target.classList.contains('cbm-afil')) { e.preventDefault(); if (document.activeElement) document.activeElement.blur(); } });
	function loadActivity(quiet, more) {
		S.view = null; S.msg = null; renderBoxes();
		S.atype = S.atype || 'all'; S.anew = S.anew || {};
		var main = $('#cbm-main'), seq = ++lSeq;
		var draw = function () {
			var list = S.acts || [], q = (S.q || '').toLowerCase(), last = '', h = '';
			if (q) list = list.filter(function (x) { return (x.who + ' ' + (x.email || '') + ' ' + (x.subject || '') + ' ' + (x.url || '') + ' ' + (x.error || '') + ' ' + (x.kind || '')).toLowerCase().indexOf(q) > -1; });
			// repeats of the same person, email and kind on one day: one line with "3×" that opens to show each one
			var grp = {}, rows = []; S.axp = S.axp || {};
			list.forEach(function (x) {
				var k = !S.aevery && x.msg && (x.type === 'open' || x.type === 'click') ? [x.msg, x.type, clsOf(x), x.type === 'click' ? x.url : '', x.final === 0 ? 0 : 1, dt(x.at).toDateString()].join('|') : '', g = k && grp[k];
				if (g) { g.times++; g.sub.push(x); if (x.new || S.anew[x.key]) g.new = true; if (x.first) { g.first = true; g.sec = x.sec; } return; }
				var y = Object.assign({}, x, { times: 1, sub: [x] }); if (k) grp[k] = y; rows.push(y);
			});
			rows.forEach(function (x) {
				var d = dayHead(x.at); if (d !== last) { h += '<div class="cbm-aday">' + esc(d) + '</div>'; last = d; } h += actRow(x);
				if (x.times > 1 && S.axp[x.key]) h += '<div class="cbm-asub">' + x.sub.map(function (y) { return '<div><time>' + esc(dt(y.at).toLocaleTimeString([], { hour: 'numeric', minute: '2-digit', second: '2-digit' })) + '</time><span>' + (y.first ? 'First detected open' : y.type === 'click' ? 'Click' : 'Open') + (y.client ? ' · ' + esc(y.client) : '') + (y.place ? ' · ' + esc(y.place) : '') + '</span></div>'; }).join('') + '</div>';
			});
			// ‹ › / j k / swipe walk through what is listed here, each email once
			S.nav = []; S.navFocus = {};
			rows.forEach(function (x) { var hk = x.th && x.th.length === 3 ? 't/' + x.th[0] + '/' + x.th[1] : +x.batch ? 'm' + x.batch : ''; if (!hk || S.navFocus[hk]) return; S.navFocus[hk] = { msg: x.msg || 0, at: x.th && x.th.length === 3 ? x.th[2] : null }; S.nav.push(hk); });
			var newN = (S.acts || []).filter(function (x) { return x.new || S.anew[x.key]; }).length;
			main.innerHTML = '<div class="cbm-bar cbm-abar"><button type="button" class="cbm-icon" data-act="refresh" title="Refresh">' + ic('refresh') + '</button>' +
				'<span class="cbm-seg">' + ATYPES.map(function (a) { return '<button type="button" class="' + (S.atype === a[0] ? 'on' : '') + '" data-atype="' + a[0] + '">' + a[1] + '</button>'; }).join('') + '</span>' +
				'<span class="sp"></span>' + (q ? '<span>Matching “' + esc(S.q) + '”</span>' : '') +
				(newN ? '<span class="cbm-anew">' + newN + ' new</span>' : '') +
				'<button type="button" class="cbm-btn2 sm" data-afopen aria-expanded="' + !!S.afshow + '">Filter' + (S.afq || S.aauto || S.aevery ? ' (on)' : '') + '</button></div>' + (S.afshow ? afHtml() : '') +
				'<div class="cbm-scroll cbm-alist">' + (h || '<div class="cbm-empty">' + ic('pulse') + (q || S.afq ? 'Nothing matched your search.' : 'No activity yet.') + '</div>') +
				(S.anext && !q ? '<div class="cbm-older"><button type="button" class="cbm-btn2 sm" data-act="amore">Show older activity</button></div>' : '') + '</div>';
		};
		if (!S.acts && !quiet) main.innerHTML = '<div class="cbm-bar"></div><div class="cbm-scroll"><div class="cbm-empty">Loading…</div></div>';
		else if (S.acts && !more) draw();
		var url = 'activity?type=' + S.atype + (S.afq || '') + (S.aauto ? '&auto=1' : '') + (more && S.anext ? '&before=' + encodeURIComponent(S.anext) : '');
		return api(url).then(function (d) {
			if (S.box !== 'activity' || S.view || seq !== lSeq) return;
			d.items.forEach(function (x) { if (x.new) S.anew[x.key] = 1; }); // stays highlighted while you are on this page
			var have = {}, all = (more || quiet) && S.acts ? S.acts.slice() : [];
			all.forEach(function (x) { have[x.key] = 1; });
			d.items.forEach(function (x) { if (!have[x.key]) all.push(x); else all.forEach(function (y, i) { if (y.key === x.key) all[i] = x; }); });
			all.sort(function (a, b) { return a.at < b.at ? 1 : a.at > b.at ? -1 : (a.key < b.key ? 1 : -1); });
			S.acts = all;
			if (more || !quiet || !S.anext) S.anext = d.more ? d.next : null;
			S.counts = d.counts; S.lcache = {}; renderBoxes(); // seen here = seen in the tracking lists too, so they reload
			var sc = main.querySelector('.cbm-scroll'), top = sc ? sc.scrollTop : 0;
			draw();
			sc = main.querySelector('.cbm-scroll');
			if (S.listTop) { sc.scrollTop = S.listTop; S.listTop = 0; } else if (top) sc.scrollTop = top;
		}).catch(function (e) { if (!quiet) { var sc = main.querySelector('.cbm-scroll'); if (sc) sc.innerHTML = '<div class="cbm-empty">' + esc(e.message) + '</div>'; } });
	}

	/* ---------- routing + events ---------- */
	/* Split view (Settings, wide screens only): the list stays on the left and what you open shows in #cbm-read on the right.
	   Then S.view and the list are both alive, so lists must not clear S.view themselves. */
	function split() { return +SET().split === 1 && window.innerWidth >= 1100 && (isG(S.box) || BOXES.some(function (b) { return b[0] === S.box; })); }
	function rpane() { return $('#cbm-read') || $('#cbm-main'); }
	function paneEmpty() { var r = $('#cbm-read'); if (r) r.innerHTML = '<div class="cbm-empty">' + ic('mail') + 'Choose an email to read it here.</div>'; }
	function splitSet() {
		var on = split(), r = $('#cbm-read'), main = $('#cbm-main');
		if (on === !!r) return on;
		app.classList.toggle('split', on);
		if (on) { r = document.createElement('section'); r.id = 'cbm-read'; r.className = 'cbm-main'; r.setAttribute('aria-label', 'Reading'); main.parentNode.insertBefore(r, main.nextSibling); paneEmpty(); } else r.remove();
		main.innerHTML = '';
		return on;
	}
	function route() {
		var h = location.hash, m = h.match(/^#m(\d+)$/), t = h.match(/^#t\/([^\/]+)\/([0-9a-f]+)$/i);
		if (h === '#accounts') { history.replaceState(null, '', location.pathname + location.search); loadList(); acctDlg(); return; }
		var sp = splitSet();
		if (!m && !t) { if (sp) { S.view = S.msg = S.thread = null; paneEmpty(); } loadList(); return; }
		if (m) openMsg(+m[1]); else openThread(decodeURIComponent(t[1]), t[2]);
		if (sp && !$('#cbm-main > .cbm-bar')) loadList();
	}
	app.addEventListener('click', function (e) {
		var t;
		if ((t = e.target.closest('[data-box]'))) { drawer(false); if (t.dataset.box !== 'activity' || S.box !== 'activity') { S.acts = null; S.anew = {}; S.af = {}; S.afq = ''; } S.box = t.dataset.box; S.page = 1; S.gpt = []; store('cbm-box', S.box); if (location.hash) location.hash = ''; else loadList(); return; }
		if ((t = e.target.closest('[data-star]'))) {
			var p = t.dataset.star.split('/'), on = t.classList.contains('on');
			t.classList.toggle('on', !on); t.innerHTML = ic(on ? 'starb' : 'star');
			var si = gItem(t.dataset.star); if (si) si.starred = !on;
			gModify(p[0], p[1], on ? 'unstar' : 'star').catch(function (er) { toast(er.message); });
			return;
		}
		if ((t = e.target.closest('[data-ddel]'))) {
			var did = t.closest('[data-did]').dataset.did;
			if (confirm('Discard this draft?')) api('drafts/' + did, { method: 'POST', body: '{}', headers: { 'Content-Type': 'application/json' } }).then(function (d) { S.draftCount = d.count; CWS.slice().forEach(function (c) { if (String(c.draftId) === did) { c.discarded = true; cwDrop(c); } }); loadList(true); toast('Draft discarded.'); }).catch(function (er) { toast(er.message); });
			return;
		}
		if ((t = e.target.closest('.cbm-drow'))) { openDraft(+t.dataset.did); return; }
		if ((t = e.target.closest('[data-sact]'))) { schedAct(t.closest('[data-sid]').dataset.sid, t.dataset.sact); return; }
		if ((t = e.target.closest('.cbm-srow'))) { openSched(+t.dataset.sid); return; }
		if (e.target.closest('[data-act="sback"]')) { loadSched(); return; }
		if ((t = e.target.closest('[data-tw]'))) { twWrite(+t.dataset.tw); return; }
		if (e.target.closest('.cbm-twrow')) return;
		if ((t = e.target.closest('[data-axp]'))) { S.axp[t.dataset.axp] = !S.axp[t.dataset.axp]; loadActivity(true); return; }
		if (e.target.closest('[data-afopen]')) { S.afshow = !S.afshow; loadActivity(true); return; }
		if (e.target.closest('[data-afclear]')) { S.af = {}; afSet(); return; }
		if ((t = e.target.closest('.cbm-arow'))) { var sc1 = $('#cbm-main .cbm-scroll'); S.listTop = sc1 ? sc1.scrollTop : 0; actGo(t); return; }
		if ((t = e.target.closest('[data-pview]'))) { S.pview = t.dataset.pview; loadPeople(); return; }
		if ((t = e.target.closest('[data-phide]'))) { var ph = (S.pitems || [])[+t.dataset.phide]; if (!ph) return; var hj = function (undo) { return api('people-hide', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ email: ph.email, undo: undo ? 1 : 0 }) }); };
			hj(false).then(function () { S.lcache['people|top'] = S.lcache['people|cooling'] = null; loadPeople(true); toast((ph.name || ph.email) + ' won’t show in Engagement.', 'Undo', function () { hj(true).then(function () { S.lcache['people|top'] = S.lcache['people|cooling'] = null; loadPeople(true); }); }); }).catch(function (er) { toast(er.message); }); return; }
		if ((t = e.target.closest('[data-pwrite]'))) { var pi = (S.pitems || [])[+t.dataset.pwrite]; if (pi) compose({ to: [{ email: pi.email, name: pi.name || '' }] }); return; }
		if (e.target.closest('[data-pwall]')) { compose({ to: (S.pitems || []).filter(function (x) { return !x.unsub; }).map(function (x) { return { email: x.email, name: x.name || '' }; }) }); return; }
		if ((t = e.target.closest('[data-tbox]'))) { S.box = t.dataset.tbox; S.page = 1; store('cbm-box', S.box); loadList(); return; }
		if ((t = e.target.closest('[data-atype]'))) { S.atype = t.dataset.atype; S.acts = null; loadActivity(); return; }
		if (e.target.closest('[data-act="amore"]')) { loadActivity(true, true); return; }
		if (e.target.closest('[data-act="aauto"]')) { S.aauto = !S.aauto; S.acts = null; loadActivity(); return; }
		if (bookClick(e)) return; // 2.4.0 Contacts
		if ((t = e.target.closest('.cbm-row:not(.cbm-urow):not(.cbm-prow):not(.cbm-krow)'))) { var sc0 = $('#cbm-main .cbm-scroll'); S.listTop = sc0 ? sc0.scrollTop : 0; location.hash = t.dataset.t ? 't/' + t.dataset.t : 'm' + t.dataset.id; return; }
		if ((t = e.target.closest('.cbm-gm.col'))) { drawCard(+t.dataset.i, true); return; }
		if ((t = e.target.closest('[data-dl]'))) { var q2 = t.dataset.dl.split(':'); download(+q2[0], +q2[1]); return; }
		if ((t = e.target.closest('[data-g]'))) { threadAction(t.dataset.g); return; }
		if (e.target.closest('#cbm-settings')) { drawer(false); settingsDlg(); return; }
		if (e.target.closest('#cbm-accts')) { drawer(false); acctDlg(); return; }
		if (e.target.closest('#cbm-new')) { compose(); return; }
		if (e.target.closest('#cbm-refresh')) { refreshAll(); return; }
		if (e.target.closest('#cbm-menu')) { drawer(!app.classList.contains('drawer')); return; }
		if (e.target.closest('#cbm-scrim')) { drawer(false); return; }
		if (e.target.closest('#cbm-fab')) { compose(); return; }
		if (e.target.closest('#cbm-notif')) { drawer(false); notifDlg(); return; }
		if ((t = e.target.closest('[data-resub]'))) {
			if (!confirm('Put ' + t.dataset.who + ' back on the ' + t.dataset.list + ' list? They’ll get emails from ' + t.dataset.list + ' again.')) return;
			api('unsubscribed/remove', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ id: +t.dataset.resub }) }).then(function (r) { S.counts = r.counts; toast(t.dataset.who + ' is back on the list.'); loadUnsub(true); }).catch(function (er) { toast(er.message); });
			return;
		}
		if ((t = e.target.closest('[data-unsnooze]'))) { api('g/unsnooze', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ sid: +t.dataset.unsnooze }) }).then(function () { S.gcache = {}; toast('Back in your inbox.'); loadSnoozed(true); }).catch(function (er) { toast(er.message); }); return; }
		if (e.target.closest('#cbm-install')) { var ev = window.cbmInstall; if (!ev) { drawer(false); installHelp(); return; } if (ev) { ev.prompt(); ev.userChoice.then(function (r) { if (r.outcome === 'accepted') { document.documentElement.classList.remove('cbm-can-install'); toast('Chabad Mail is installed. Find it with your apps.'); } }); } return; }
		if ((t = e.target.closest('[data-rdays]'))) { S.rdays = +t.dataset.rdays; loadReports(); return; }
		if ((t = e.target.closest('[data-open]'))) { location.hash = 'm' + t.dataset.open; return; }
		if ((t = e.target.closest('.cbm-more'))) { t.closest('.cbm-rl').innerHTML = t.dataset.more; return; }
		if (e.target.closest('#cbm-sig')) { drawer(false); sigDlg(); return; }
		if ((t = e.target.closest('[data-act]'))) {
			var a = t.dataset.act;
			if (a === 'refresh') { if (S.box === 'reports') loadReports(); else if (S.box === 'activity') { S.acts = null; loadActivity(); } else loadList(); }
			if ((a === 'older' && !t.closest('.cbm-bar')) || a === 'daysall') { S.older = true; S.page = 1; store('cbm-older', '1'); loadList(); }
			if (a === 'days7') { S.older = false; S.page = 1; store('cbm-older', ''); loadList(); }
			if (a === 'prev') { S.page--; loadList(); }
			if (a === 'next') { S.page++; loadList(); }
			if (a === 'back') location.hash = '';
			if (a === 'reload') openMsg(S.view);
			if (a === 'follow') followUp();
			if (a === 'resend') resend(S.msg);
			if (a === 'nudge') resend(S.msg, 'regulars');
			if (a === 'mremind' && S.msg) remindMenu(emailOf(S.msg.from), S.msg.gthread, S.msg.subject, S.msg.recipients.map(function (r) { return r.name || r.email; }).slice(0, 3).join(', '));
			if (a === 'tremind' && S.thread) { var lm = S.thread.messages[S.thread.messages.length - 1]; remindMenu(S.thread.acct, S.thread.id, (S.thread.messages[0] || {}).subject, nameOf(lm.sent ? lm.to : lm.from)); }
			if (a === 'seenall') api('seen-all', { method: 'POST' }).then(function (d) { S.counts = d.counts; if (S.box === 'activity') { (S.acts || []).forEach(function (x) { x.new = false; }); S.anew = {}; } loadList(true); }).catch(function (er) { toast(er.message); });
			if (a === 'reply' || a === 'replyall' || a === 'forward') replyTo(a);
			if (a === 'gprev') { S.gpt.pop(); loadG(); }
			if (a === 'gun' || a === 'gall') { S.gun = a === 'gun'; S.gpt = []; loadG(); }
			if (a === 'newer') navGo(-1);
			if (a === 'older' && t.closest('.cbm-bar')) navGo(1);
			if (a === 'gnext' && S.gnext) { S.gpt.push(S.gnext); loadG(); }
		}
	});
	app.addEventListener('keydown', function (e) { var ar = e.target.closest && e.target.closest('.cbm-arow'); if (ar && e.key === 'Enter' && !e.target.closest('button, a')) actGo(ar); });
	app.addEventListener('keydown', function (e) { var r = e.target.closest && e.target.closest('.cbm-row:not(.cbm-urow):not(.cbm-prow):not(.cbm-krow)'); if (r && e.key === 'Enter') location.hash = r.dataset.t ? 't/' + r.dataset.t : 'm' + r.dataset.id; });
	app.addEventListener('change', function (e) { if (e.target.classList.contains('cbm-acsel')) { S.acct = e.target.value; S.gpt = []; loadG(); } });
	app.addEventListener('change', function (e) { if (e.target.classList.contains('cbm-bgroup')) { S.bgroup = e.target.value; S.bpage = 1; loadContacts(); } }); // 2.4.0 Contacts: one group
	app.addEventListener('keydown', function (e) { var b = e.target.closest && e.target.closest('.cbm-krow'); if (b && e.key === 'Enter' && e.target === b) bookClick({ target: b }); });
	app.addEventListener('keydown', function (e) {
		if (e.target.id === 'cbm-q' && e.key === 'Enter') { S.q = e.target.value.trim(); S.page = 1; S.gpt = []; if (S.q && !isG(S.box) && ['contacts', 'gfiles'].indexOf(S.box) < 0 && !BOXES.some(function (b) { return b[0] === S.box; })) S.box = hasG() ? 'inbox' : 'sent'; if (location.hash) location.hash = ''; else loadList(); }
	});
	app.addEventListener('search', function (e) { if (e.target.id === 'cbm-q' && !e.target.value && S.q) { S.q = ''; S.page = 1; S.gpt = []; loadList(); } }, true);
	document.addEventListener('keydown', function (e) { fire('key', e); }); // shortcuts: mod-gx.js
	window.addEventListener('hashchange', route);
	/* installed app only. The first screen
	   sits on a copy of itself marked {cbmGuard} (an email opened at start gets the list under it, then the copy under that). Back from
	   the first screen lands on the copy: same address, so route() does nothing and leaveAsk() opens. Nothing is under the copy, so Back
	   again leaves. Back with the menu, a dialog or an empty New message open just closes that. */
	function leaveGuard() {
		var base = location.pathname + location.search, h = location.hash;
		history.replaceState({ cbmGuard: 1 }, '', base);
		history.pushState(null, '', base);
		if (h && h !== '#') history.pushState(null, '', base + h);
		window.addEventListener('popstate', function (e) {
			var old = $('.cbm-leave');
			if (!(e.state && e.state.cbmGuard)) { if (old) old.remove(); return; }
			var dl = document.querySelectorAll('.cbm-dlg:not(.cbm-leave)');
			if (app.classList.contains('drawer') || dl.length || (CW && !hasContent())) {
				drawer(false);
				Array.prototype.forEach.call(dl, function (x) { x.remove(); });
				if (CW && !hasContent()) closeCW(true);
				history.forward();
				return;
			}
			if (!old) leaveAsk();
		});
	}
	function leaveAsk() {
		if (!(CW && hasContent())) { // nothing to lose: a small line for 3 seconds
			var n = document.createElement('div'); n.className = 'cbm-leave cbm-leave-line'; n.setAttribute('role', 'status');
			n.textContent = 'Click back again to exit';
			app.appendChild(n);
			setTimeout(function () { if (n.isConnected) { n.remove(); history.forward(); } }, 3000);
			return;
		}
		var d = document.createElement('div'); d.className = 'cbm-dlg cbm-leave';
		d.innerHTML = '<div role="alertdialog" aria-modal="true" aria-labelledby="cbm-leave-h">' +
			'<h2 id="cbm-leave-h">This email isn’t sent yet</h2><p class="cbm-leave-p">If Chabad Mail closes now, what you’ve written is lost. Tap Save in the message first to keep it in Drafts.</p>' +
			'<div class="row"><button type="button" class="cbm-btn2" data-leave="go">Close anyway</button>' +
			'<button type="button" class="cbm-send" data-leave="stay">Keep writing</button></div></div>';
		function stay() { d.remove(); document.removeEventListener('keydown', esck); history.forward(); }
		function esck(e) { if (e.key === 'Escape') stay(); }
		document.addEventListener('keydown', esck);
		d.addEventListener('click', function (e) {
			var b = e.target.closest('[data-leave]');
			if (e.target === d || (b && b.dataset.leave === 'stay')) { stay(); return; }
			if (b) {
				CWS.forEach(function (c) { c.dirty = false; c.discarded = true; c.busy = false; }); // they chose to close: no "leave site?" question on top
				try { window.close(); } catch (x) {}
				setTimeout(function () { // the phone did not let the page close itself: one more Back does it
					d.querySelector('.cbm-leave-p').textContent = 'Press your phone’s Back button once more and Chabad Mail closes.';
					b.remove();
				}, 400);
			}
		});
		app.appendChild(d);
		setTimeout(function () { var s = d.querySelector('[data-leave="stay"]'); if (s) s.focus(); }, 0);
	}
	if ('serviceWorker' in navigator) navigator.serviceWorker.addEventListener('message', function (e) { // a notification was tapped while the app is open
		if (e.data && e.data.cbm === 'go' && String(e.data.url).indexOf('box=activity') > -1) { S.box = 'activity'; S.acts = null; S.anew = {}; if (location.hash) location.hash = ''; else loadList(); }
	});
	window.addEventListener('beforeunload', function (e) { if (CWS.some(function (c) { return c.busy || (c.dirty && hasC(c)); })) { e.preventDefault(); e.returnValue = ''; } });
	setInterval(function () {
		if (document.visibilityState !== 'visible') return;
		if (S.view && $('#cbm-read') && !S.q && !(isG(S.box) && S.gpt.length)) loadList(true); // split view: the list goes on refreshing
		if (S.view === 't' || /^s\d/.test(String(S.view))) return; // thread / scheduled preview: no auto refresh
		if (S.view) openMsg(S.view, true); else if (!S.q && !(isG(S.box) && S.gpt.length)) loadList(true);
	}, 60000);

	window.CBMX = {
		S: S, P: P, C: C, app: app, on: on, fire: fire, api: api, post: post, ic: ic, esc: esc, $: $, store: store, toast: toast, dialog: dialog, fmt: fmt, dt: dt, ago: ago, agoTxt: agoTxt, relTime: relTime, fromNow: fromNow, size: size,
		SET: SET, chip: chip, clsOf: clsOf, clsText: clsText, dop: dop, trackIcon: trackIcon, money: money, host: host, OWN: OWN, SA: SA, CRMN: CRMN, OUT: OUT, hasG: hasG, isG: isG, emailOf: emailOf, isGmailFrom: isGmailFrom, people: people, mineList: mineList, pl: pl, personPop: personPop, clean: clean, personDlg: personDlg, payload: payload, withCW: withCW, useTpl: useTpl, tplById: tplById,
		compose: compose, addAddr: addAddr, drawAddr: drawAddr, allAddr: allAddr, showRow: showRow, saveDraft: saveDraft, drawFiles: drawFiles, sigFor: sigFor, replyTo: replyTo, gModify: gModify, threadAction: threadAction,
		renderBoxes: renderBoxes, loadList: loadList, openThread: openThread, openMsg: openMsg, refreshAll: refreshAll, drawer: drawer, snoozeMenu: snoozeMenu, nextAt: nextAt, isShabbat: isShabbat, noSend: noSend, personInfo: personInfo, heldAt: heldAt, withCW: withCW, tzName: tzName, fmtZ: fmtZ, tzNote: tzNote, fuKey: fuKey, loadFus: loadFus, markRemind: markRemind,
		split: split, splitSet: splitSet, rpane: rpane, route: route, navGo: navGo, gRender: gRender, gKey: gKey, gItem: gItem, gDrop: gDrop, nameOf: nameOf, setDocTitle: setDocTitle, settingsDlg: function () { settingsDlg(); },
		box: function (o) { XBOX.push(o); }, get CW() { return CW; }, set CW(v) { CW = v; }
	};
	var ready = new Promise(function (ok) { if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', ok); else ok(); }); // the add-ons load right after this file
	ready.then(function () { return C.boot || api('boot'); }).then(function (b) { // /mail sends the start-up data with the page
		C.boot = null;
		S.boot = b; S.counts = b.counts || {}; S.schedCount = b.scheduled || 0; S.draftCount = b.drafts || 0;
		var old = store(DRAFT);
		if (old && (old.subject || old.html || (old.to && old.to.length))) {
			var fd0 = new FormData(); fd0.append('from', old.from || ''); ['to', 'cc', 'bcc'].forEach(function (k) { fd0.append(k, JSON.stringify(old[k] || [])); });
			fd0.append('subject', old.subject || ''); fd0.append('html', old.html || ''); if (old.reply) fd0.append('reply', JSON.stringify(old.reply)); fd0.append('keep_atts', '[]');
			api('drafts', { method: 'POST', body: fd0 }).then(function (d) { store(DRAFT, null); S.draftCount = d.count; renderBoxes(); toast('Your unsent message was saved in Drafts.'); }).catch(function () {});
		} else store(DRAFT, null);
		S.gunread = +b.gunread || 0;
		var kept = null; try { kept = sessionStorage.getItem('cbm-tab-box'); } catch (e) {}
		var qb = (location.search.match(/[?&]box=([a-z]+)/) || [])[1]; // app shortcuts: /mail?box=reports
		if (qb) kept = qb;
		if (kept) S.box = kept; // reloading this tab: stay where you were
		else { var stt = (b.settings || {}).start || 'smart'; if (stt === 'inbox' && !hasG()) stt = 'smart'; S.box = stt !== 'smart' ? stt : hasG() && S.gunread ? 'inbox' : 'sent'; } // Settings → Open Chabad Mail on (smart = Inbox if unread mail, else All tracked)
		S.gun = !b.settings || +b.settings.unread !== 0;
		var g = location.search.match(/[?&]cbm_g=([^&]*)/);
		if (g) { toast(decodeURIComponent(g[1].replace(/\+/g, ' '))); history.replaceState(null, '', location.href.replace(/([?&])cbm_g=[^&#]*&?/, '$1').replace(/[?&](#|$)/, '$1')); }
		shell(); applyLook(); setDocTitle(); route(); swipeOn($('#cbm-main'));
		setTimeout(loadFus, 900);
		setTimeout(prefetchBoxes, 400);
		phoneBits(); rowSwipe();
		try { S.push = !!localStorage.getItem('cbm-push-id'); } catch (e) {}
		setTimeout(pushRefresh, 2500);
		setTimeout(notifAsk, 1500); // the app and the browser
		if (/[?&]compose=1/.test(location.search)) { var to0 = new URLSearchParams(location.search).get('to') || ''; compose(/^[^\s@"<>?&]+@[^\s@"<>?&]+$/.test(to0) ? { to: [{ email: to0, name: '' }] } : undefined); } // app shortcut: New message
		if (/[?&](box|compose|app)=/.test(location.search)) history.replaceState(null, '', location.pathname + location.hash);
		if (isApp()) leaveGuard();
		fire('ready', b);
		if (!b.from.length) toast(OWN() ? 'No From address yet: add one in ' + (SA() ? 'Setup' : 'WordPress → Settings → Chabad Mail') + ' → Contacts.' : 'No From addresses were found in CiviCRM, so mail cannot be sent yet.');
	}).catch(function (e) { app.innerHTML = '<div class="cbm-loading">Mail could not load: ' + esc(e.message) + '</div>'; });
})();
