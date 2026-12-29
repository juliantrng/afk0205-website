/* AFK Nachtschicht – Menü, Filter, Teilen. Keine externen Dienste. */
(function () {
	'use strict';

	// Mobiles Menü
	var toggle = document.querySelector('.nav-toggle');
	var nav = document.querySelector('.nav');
	if (toggle && nav) {
		toggle.addEventListener('click', function () {
			var open = nav.classList.toggle('is-open');
			toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
			toggle.setAttribute('aria-label', open ? 'Menü schließen' : 'Menü öffnen');
		});
		document.addEventListener('keydown', function (e) {
			if (e.key === 'Escape' && nav.classList.contains('is-open')) {
				nav.classList.remove('is-open');
				toggle.setAttribute('aria-expanded', 'false');
				toggle.focus();
			}
		});
		nav.addEventListener('click', function (e) {
			if (e.target.closest('.nav__list a')) {
				nav.classList.remove('is-open');
				toggle.setAttribute('aria-expanded', 'false');
			}
		});
	}

	// Untermenüs im Hauptmenü
	function subZu(ausser) {
		document.querySelectorAll('.nav__list .is-sub-open').forEach(function (li) {
			if (li === ausser) { return; }
			li.classList.remove('is-sub-open');
			var b = li.querySelector(':scope > .sub-toggle');
			if (b) { b.setAttribute('aria-expanded', 'false'); }
		});
	}
	document.querySelectorAll('.nav__list .sub-toggle').forEach(function (btn) {
		btn.addEventListener('click', function (e) {
			e.stopPropagation();
			var li = btn.parentElement;
			subZu(li);
			var offen = li.classList.toggle('is-sub-open');
			btn.setAttribute('aria-expanded', offen ? 'true' : 'false');
		});
	});
	document.addEventListener('click', function (e) {
		if (!e.target.closest('.nav__list .menu-item-has-children')) { subZu(null); }
	});
	document.addEventListener('keydown', function (e) {
		if (e.key === 'Escape') {
			var offen = document.querySelector('.nav__list .is-sub-open');
			if (offen) { subZu(null); var b = offen.querySelector(':scope > .sub-toggle'); if (b) { b.focus(); } }
		}
	});

	// Feuerwehr-Wechsler: aktive Wehr in den sichtbaren Bereich schieben (ohne die Seite zu scrollen)
	var ffAktiv = document.querySelector('.ff-switch__inner .chip.is-active');
	if (ffAktiv) {
		var ffLeiste = ffAktiv.parentElement;
		if (ffLeiste.scrollWidth > ffLeiste.clientWidth) {
			ffLeiste.scrollLeft = Math.max(0, ffAktiv.offsetLeft - ffLeiste.offsetLeft - (ffLeiste.clientWidth - ffAktiv.offsetWidth) / 2);
		}
	}

	// Filter: Auswahllisten schicken sofort ab, leere Werte fliegen aus der Adresse
	document.querySelectorAll('select[data-autosubmit]').forEach(function (sel) {
		sel.addEventListener('change', function () {
			if (sel.form) {
				if (sel.form.requestSubmit) { sel.form.requestSubmit(); } else { sel.form.submit(); }
			}
		});
	});
	document.querySelectorAll('form.filters').forEach(function (form) {
		form.addEventListener('submit', function (e) {
			var params = new URLSearchParams();
			var data = new FormData(form);
			if (e.submitter && e.submitter.name) {
				data.set(e.submitter.name, e.submitter.value);
			}
			data.forEach(function (v, k) { if (v !== '') { params.set(k, v); } });
			e.preventDefault();
			var action = form.getAttribute('action') || location.pathname;
			var hash = '';
			var i = action.indexOf('#');
			if (i > -1) { hash = action.slice(i); action = action.slice(0, i); }
			var qs = params.toString();
			location.href = action + (qs ? (action.indexOf('?') > -1 ? '&' : '?') + qs : '') + hash;
		});
	});

	// Teilen: Systemdialog, sonst Link kopieren
	document.querySelectorAll('[data-share]').forEach(function (btn) {
		btn.addEventListener('click', function () {
			var data = { title: btn.getAttribute('data-title') || document.title, url: location.href.split('#')[0] };
			if (navigator.share) {
				navigator.share(data).catch(function () {});
				return;
			}
			if (navigator.clipboard) {
				navigator.clipboard.writeText(data.url).then(function () {
					var old = btn.textContent;
					btn.textContent = 'Link kopiert ✓';
					setTimeout(function () { btn.textContent = old; }, 2000);
				});
			}
		});
	});

	// Link kopieren (z. B. Kalender-Abo)
	document.querySelectorAll('[data-copy]').forEach(function (btn) {
		btn.addEventListener('click', function () {
			var text = btn.getAttribute('data-copy');
			var fertig = function () {
				var old = btn.textContent;
				btn.textContent = 'Kopiert ✓';
				setTimeout(function () { btn.textContent = old; }, 2000);
			};
			if (navigator.clipboard) {
				navigator.clipboard.writeText(text).then(fertig, function () { window.prompt('Link kopieren:', text); });
			} else {
				window.prompt('Link kopieren:', text);
			}
		});
	});

	// Helles / dunkles Design: ohne eigene Wahl folgt die Seite dem Gerät,
	// nach einem Klick gilt die gemerkte Wahl („hell“ oder „dunkel“).
	var farbKnoepfe = document.querySelectorAll('[data-farbe-toggle]');
	var root = document.documentElement;
	function gemerkt() { try { return localStorage.getItem('afk-farbe'); } catch (e) { return null; } }
	function setzeFarbe(hell) { if (hell) { root.setAttribute('data-farbe', 'hell'); } else { root.removeAttribute('data-farbe'); } }
	function farbeZeigen() {
		var hell = root.getAttribute('data-farbe') === 'hell';
		var meta = document.querySelector('meta[name="theme-color"]');
		if (meta) { meta.setAttribute('content', hell ? '#F5F4F0' : '#0E0F11'); }
		farbKnoepfe.forEach(function (b) {
			b.setAttribute('aria-pressed', hell ? 'true' : 'false');
			var text = hell ? 'Dunkles Design' : 'Helles Design';
			var t = b.querySelector('.farbe-knopf__text');
			if (t) { t.textContent = text; } else { b.setAttribute('aria-label', text); b.title = text; }
		});
	}
	farbKnoepfe.forEach(function (b) {
		b.addEventListener('click', function () {
			var hell = root.getAttribute('data-farbe') !== 'hell';
			setzeFarbe(hell);
			try { localStorage.setItem('afk-farbe', hell ? 'hell' : 'dunkel'); } catch (e) {}
			farbeZeigen();
		});
	});
	if (window.matchMedia) {
		var mq = window.matchMedia('(prefers-color-scheme: light)');
		var folgen = function () { if (!gemerkt()) { setzeFarbe(mq.matches); farbeZeigen(); } };
		if (mq.addEventListener) { mq.addEventListener('change', folgen); } else if (mq.addListener) { mq.addListener(folgen); }
	}
	farbeZeigen();
})();
