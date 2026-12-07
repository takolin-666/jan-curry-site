/* Jan Curry Publications | visionneuse et navigation au clavier */
(function () {
	'use strict';

	var article = document.querySelector('.jcp-single');
	if (!article) {
		return;
	}

	var links = Array.prototype.slice.call(article.querySelectorAll('[data-jcp-lb]'));
	var box, img, cap, index = 0, startX = null;

	function build() {
		box = document.createElement('div');
		box.className = 'jcp-lb';
		box.setAttribute('role', 'dialog');
		box.setAttribute('aria-modal', 'true');
		box.setAttribute('aria-label', 'Visionneuse');
		box.innerHTML =
			'<img alt="">' +
			'<div class="jcp-lb-cap"></div>' +
			'<button type="button" class="jcp-lb-prev" aria-label="Image précédente">&lsaquo;</button>' +
			'<button type="button" class="jcp-lb-next" aria-label="Image suivante">&rsaquo;</button>' +
			'<button type="button" class="jcp-lb-close" aria-label="Fermer">&times;</button>';
		document.body.appendChild(box);
		img = box.querySelector('img');
		cap = box.querySelector('.jcp-lb-cap');
		box.querySelector('.jcp-lb-prev').addEventListener('click', function (e) { e.stopPropagation(); show(index - 1); });
		box.querySelector('.jcp-lb-next').addEventListener('click', function (e) { e.stopPropagation(); show(index + 1); });
		box.querySelector('.jcp-lb-close').addEventListener('click', close);
		box.addEventListener('click', function (e) { if (e.target === box) { close(); } });
		box.addEventListener('touchstart', function (e) { startX = e.touches[0].clientX; }, { passive: true });
		box.addEventListener('touchend', function (e) {
			if (startX === null) { return; }
			var dx = e.changedTouches[0].clientX - startX;
			startX = null;
			if (Math.abs(dx) > 50) { show(index + (dx < 0 ? 1 : -1)); }
		});
	}

	function show(i) {
		index = (i + links.length) % links.length;
		var a = links[index];
		img.src = a.getAttribute('href');
		img.alt = a.getAttribute('data-caption') || '';
		cap.textContent = (a.getAttribute('data-caption') || '') + '  ' + (index + 1) + ' / ' + links.length;
	}

	function open(i) {
		if (!box) { build(); }
		show(i);
		box.classList.add('is-open');
		document.body.classList.add('jcp-lb-lock');
		box.querySelector('.jcp-lb-close').focus();
	}

	function close() {
		box.classList.remove('is-open');
		document.body.classList.remove('jcp-lb-lock');
		img.removeAttribute('src');
		if (links[index]) { links[index].focus(); }
	}

	links.forEach(function (a, i) {
		a.addEventListener('click', function (e) {
			if (e.metaKey || e.ctrlKey || e.shiftKey) { return; }
			e.preventDefault();
			open(i);
		});
	});

	document.addEventListener('keydown', function (e) {
		var tag = (e.target && e.target.tagName) || '';
		if (/INPUT|TEXTAREA|SELECT/.test(tag)) { return; }
		var isOpen = box && box.classList.contains('is-open');
		if (isOpen) {
			if (e.key === 'Escape') { close(); }
			else if (e.key === 'ArrowLeft') { show(index - 1); }
			else if (e.key === 'ArrowRight') { show(index + 1); }
			return;
		}
		if (e.altKey || e.metaKey || e.ctrlKey) { return; }
		var target = null;
		if (e.key === 'ArrowLeft') { target = article.querySelector('[data-jcp-nav="prev"]'); }
		if (e.key === 'ArrowRight') { target = article.querySelector('[data-jcp-nav="next"]'); }
		if (target) { window.location.href = target.href; }
	});
})();
