/* Jan Curry Publications | éditeur simplifié */
(function () {
	'use strict';

	var cfg = window.JCP || {};
	var form = document.getElementById('jcp-form');
	if (!form) {
		return;
	}
	var msg = form.querySelector('.jcp-form-msg');
	var slots = {};
	var pending = 0;
	var dirty = false;

	Array.prototype.forEach.call(form.querySelectorAll('.jcp-slot'), function (el) {
		slots[el.getAttribute('data-key')] = el;
		setupSlot(el);
	});

	function formatBytes(n) {
		return n > 1048576 ? (n / 1048576).toFixed(1) + ' Mo' : Math.round(n / 1024) + ' ko';
	}

	function setInfo(el, text, isError) {
		el.querySelector('.jcp-slot-info').textContent = text || '';
		el.classList.toggle('is-error', !!isError);
	}

	function setupSlot(el) {
		var input = el.querySelector('.jcp-file');
		var drop = el.querySelector('.jcp-drop');

		input.addEventListener('change', function () {
			if (input.files && input.files[0]) {
				handleFile(el, input.files[0]);
			}
			input.value = '';
		});

		['dragenter', 'dragover'].forEach(function (t) {
			drop.addEventListener(t, function (e) {
				e.preventDefault();
				el.classList.add('is-over');
			});
		});
		['dragleave', 'drop'].forEach(function (t) {
			drop.addEventListener(t, function () {
				el.classList.remove('is-over');
			});
		});
		drop.addEventListener('drop', function (e) {
			e.preventDefault();
			var files = e.dataTransfer && e.dataTransfer.files;
			if (!files || !files.length) {
				return;
			}
			if (files.length > 1) {
				distribute(files);
			} else {
				handleFile(el, files[0]);
			}
		});

		el.querySelector('.jcp-slot-clear').addEventListener('click', function () {
			el.querySelector('input[type="hidden"]').value = '0';
			el.querySelector('.jcp-preview').removeAttribute('src');
			el.classList.remove('has-image');
			setInfo(el, '');
			dirty = true;
		});
	}

	/* Réduction dans le navigateur, seulement si le fichier dépasse la limite du serveur. */
	function shrink(file) {
		return new Promise(function (resolve, reject) {
			if (!cfg.maxUpload || file.size <= cfg.maxUpload * 0.95) {
				resolve(file);
				return;
			}
			if (!window.createImageBitmap) {
				reject(new Error('Fichier trop lourd (' + formatBytes(file.size) + ', maximum ' + formatBytes(cfg.maxUpload) + ').'));
				return;
			}
			createImageBitmap(file, { imageOrientation: 'from-image' }).then(function (bmp) {
				var max = cfg.maxDim || 2500;
				var r = Math.min(1, max / Math.max(bmp.width, bmp.height));
				var c = document.createElement('canvas');
				c.width = Math.round(bmp.width * r);
				c.height = Math.round(bmp.height * r);
				c.getContext('2d').drawImage(bmp, 0, 0, c.width, c.height);
				var qualities = [0.93, 0.88, 0.8, 0.7];
				(function attempt(i) {
					c.toBlob(function (blob) {
						if (!blob) {
							reject(new Error('Conversion impossible.'));
							return;
						}
						if (blob.size > cfg.maxUpload * 0.95 && i < qualities.length - 1) {
							attempt(i + 1);
							return;
						}
						var name = file.name.replace(/\.[^.]+$/, '') + '.jpg';
						resolve(new File([blob], name, { type: 'image/jpeg' }));
					}, 'image/jpeg', qualities[i]);
				})(0);
			}, function () {
				reject(new Error('Image illisible par le navigateur.'));
			});
		});
	}

	function handleFile(el, file) {
		if (!/^image\/(jpeg|png|webp)$/.test(file.type)) {
			setInfo(el, 'Format refusé (JPEG, PNG ou WebP).', true);
			return;
		}
		var preview = el.querySelector('.jcp-preview');
		var bar = el.querySelector('.jcp-progress span');
		var local = URL.createObjectURL(file);
		preview.src = local;
		el.classList.add('has-image', 'is-uploading');
		bar.style.width = '0';
		setInfo(el, 'Préparation…');
		pending++;
		dirty = true;
		refreshButtons();

		shrink(file).then(function (ready) {
			setInfo(el, 'Envoi ' + formatBytes(ready.size) + '…');
			var data = new FormData();
			data.append('action', 'jcp_upload');
			data.append('nonce', cfg.nonce);
			data.append('file', ready, ready.name);

			var xhr = new XMLHttpRequest();
			xhr.open('POST', cfg.ajaxUrl);
			xhr.upload.addEventListener('progress', function (e) {
				if (e.lengthComputable) {
					bar.style.width = Math.round((e.loaded / e.total) * 100) + '%';
					if (e.loaded >= e.total) {
						setInfo(el, 'Traitement…');
					}
				}
			});
			xhr.addEventListener('load', function () {
				var res = null;
				try { res = JSON.parse(xhr.responseText); } catch (err) { res = null; }
				if (res && res.success) {
					el.querySelector('input[type="hidden"]').value = res.data.id;
					if (res.data.thumb) {
						preview.src = res.data.thumb;
					}
					setInfo(el, res.data.width + ' × ' + res.data.height + ' px' + (res.data.resized ? ' (réduite)' : ''));
				} else {
					fail(el, res && res.data && res.data.message ? res.data.message : 'Erreur serveur (' + xhr.status + ').');
				}
				done(el, local);
			});
			xhr.addEventListener('error', function () {
				fail(el, 'Connexion interrompue.');
				done(el, local);
			});
			xhr.send(data);
		}).catch(function (err) {
			fail(el, err.message);
			done(el, local);
		});
	}

	function fail(el, text) {
		var hidden = el.querySelector('input[type="hidden"]');
		hidden.value = '0';
		el.classList.remove('has-image');
		setInfo(el, text, true);
	}

	function done(el, local) {
		el.classList.remove('is-uploading');
		pending = Math.max(0, pending - 1);
		refreshButtons();
		setTimeout(function () { URL.revokeObjectURL(local); }, 4000);
	}

	function refreshButtons() {
		Array.prototype.forEach.call(form.querySelectorAll('button[type="submit"]'), function (b) {
			b.disabled = pending > 0;
		});
		msg.textContent = pending > 0 ? 'Téléversement en cours, patience.' : '';
	}

	/* Répartition de plusieurs fichiers selon leur nom, puis dans l'ordre des cases vides. */
	function distribute(fileList) {
		var files = Array.prototype.slice.call(fileList).sort(function (a, b) {
			return a.name.localeCompare(b.name, undefined, { numeric: true });
		});
		var order = ['main', 'bas', 'droite', 'gauche', 'haut', 'original'];
		var kw = cfg.keywords || {};
		var used = {};
		var rest = [];

		files.forEach(function (f) {
			var base = f.name.toLowerCase().replace(/\.[^.]+$/, '');
			var hit = null;
			order.forEach(function (key) {
				if (hit || used[key]) { return; }
				(kw[key] || []).forEach(function (word) {
					if (!hit && new RegExp('(^|[^a-z])' + word + '|' + word + '($|[^a-z])').test(base)) {
						hit = key;
					}
				});
			});
			if (!hit) {
				var m = base.match(/[-_ ]?([bdgh])$/);
				var map = { b: 'bas', d: 'droite', g: 'gauche', h: 'haut' };
				if (m && !used[map[m[1]]]) { hit = map[m[1]]; }
			}
			if (hit) {
				used[hit] = f;
			} else {
				rest.push(f);
			}
		});

		order.forEach(function (key) {
			if (used[key] || !rest.length) { return; }
			var hidden = slots[key].querySelector('input[type="hidden"]');
			if (hidden.value === '0' || hidden.value === '') {
				used[key] = rest.shift();
			}
		});

		Object.keys(used).forEach(function (key) {
			handleFile(slots[key], used[key]);
		});
		if (rest.length) {
			msg.textContent = rest.length + ' fichier(s) non placé(s) : toutes les cases sont déjà remplies.';
		}
	}

	var bulk = form.querySelector('.jcp-bulk-file');
	if (bulk) {
		bulk.addEventListener('change', function () {
			if (bulk.files && bulk.files.length) {
				distribute(bulk.files);
			}
			bulk.value = '';
		});
	}

	var lastSubmitter = null;
	Array.prototype.forEach.call(form.querySelectorAll('button[type="submit"]'), function (b) {
		b.addEventListener('click', function () { lastSubmitter = b; });
	});

	form.addEventListener('input', function () { dirty = true; });

	form.addEventListener('submit', function (e) {
		var status = lastSubmitter ? lastSubmitter.value : 'publish';
		var problems = [];
		if (pending > 0) {
			problems.push('Attendre la fin des téléversements.');
		}
		if (!form.querySelector('#jcp-title').value.trim()) {
			problems.push('Le titre est obligatoire.');
		}
		var missing = [];
		Object.keys(slots).forEach(function (key) {
			var v = slots[key].querySelector('input[type="hidden"]').value;
			if (!v || v === '0') {
				missing.push((cfg.slots && cfg.slots[key]) || key);
			}
		});
		if (status === 'draft') {
			if (missing.indexOf((cfg.slots && cfg.slots.main) || 'main') !== -1) {
				problems.push('L’image principale est obligatoire.');
			}
		} else if (missing.length) {
			problems.push('Images manquantes : ' + missing.join(', ') + '.');
		}
		if (problems.length) {
			e.preventDefault();
			msg.textContent = problems.join(' ');
			return;
		}
		dirty = false;
		if (lastSubmitter) {
			setTimeout(function () { lastSubmitter.disabled = true; }, 0);
		}
	});

	window.addEventListener('beforeunload', function (e) {
		if (dirty) {
			e.preventDefault();
			e.returnValue = '';
		}
	});
})();
