/* Jan Curry Publications | chargement continu de la page Publications */
(function () {
	'use strict';

	var list = document.querySelector('.jcp-archive .jcp-list');
	var pager = document.querySelector('.jcp-archive .jcp-pager');
	if (!list || !pager || !window.fetch || !window.DOMParser) {
		return;
	}

	function nextUrl(root) {
		var a = root.querySelector('.jcp-pager-older a');
		return a ? a.href : '';
	}

	var url = nextUrl(document);
	if (!url) {
		return;
	}

	/* Zone de chargement qui remplace la pagination. */
	var zone = document.createElement('div');
	zone.className = 'jcp-more';
	zone.innerHTML = '<span class="jcp-more-spin" aria-hidden="true"></span><button type="button" class="jcp-more-btn">Afficher la suite</button><span class="jcp-more-status" role="status" aria-live="polite"></span>';
	pager.parentNode.insertBefore(zone, pager);
	pager.hidden = true;

	var btn = zone.querySelector('.jcp-more-btn');
	var status = zone.querySelector('.jcp-more-status');
	var busy = false;
	var observer = null;

	function finish() {
		zone.classList.remove('is-loading');
		btn.hidden = true;
		status.textContent = 'Toutes les publications sont affichées.';
		zone.classList.add('is-done');
		if (observer) { observer.disconnect(); }
	}

	function load() {
		if (busy || !url) { return; }
		busy = true;
		zone.classList.add('is-loading');
		status.textContent = 'Chargement…';
		fetch(url, { credentials: 'same-origin' })
			.then(function (r) {
				if (!r.ok) { throw new Error(r.status); }
				return r.text();
			})
			.then(function (html) {
				var doc = new DOMParser().parseFromString(html, 'text/html');
				var items = doc.querySelectorAll('.jcp-archive .jcp-list .jcp-item');
				var first = null;
				Array.prototype.forEach.call(items, function (item) {
					if (document.getElementById(item.id)) { return; }
					var node = document.importNode(item, true);
					list.appendChild(node);
					if (!first) { first = node; }
				});
				url = nextUrl(doc);
				busy = false;
				zone.classList.remove('is-loading');
				status.textContent = items.length + ' publication(s) ajoutée(s).';
				if (!url) {
					finish();
				} else if (observer) {
					/* Relance l'observation : si la zone est encore proche, la suite se charge aussitôt. */
					observer.unobserve(zone);
					observer.observe(zone);
				}
			})
			.catch(function () {
				busy = false;
				zone.classList.remove('is-loading');
				status.textContent = 'Chargement impossible. Réessayer avec le bouton.';
				btn.hidden = false;
			});
	}

	btn.addEventListener('click', load);

	if ('IntersectionObserver' in window) {
		btn.hidden = true;
		observer = new IntersectionObserver(function (entries) {
			if (entries[0].isIntersecting) { load(); }
		}, { rootMargin: '0px 0px 900px 0px' });
		observer.observe(zone);
	}
})();
