jQuery(function ($) {
	'use strict';

	function domainPreview(value, scheme) {
		var parts = /^(?:(https?):\/\/)?(\[[a-f\d:.]+\]|[a-z\d.-]+)(?::(\d+))?(\/[a-z\d._~\/-]*)?$/i.exec(value);
		if (!parts) return '';

		var host = parts[2].toLowerCase().replace(/\.+$/, '');
		var path = (parts[4] || '').replace(/\/+$/, '');
		var port = Number(parts[3]);
		if (!host || (host.indexOf('.') === -1 && host.charAt(0) !== '[' && host !== 'localhost')) return '';
		if (parts[3] && (!port || port > 65535)) return '';
		if (/\/\/|\/\.{1,2}(?:\/|$)/.test(path)) return '';

		var defaultPort = (parts[1] || 'http').toLowerCase() === 'https' ? 443 : 80;
		return scheme + '://' + host + (port && port !== defaultPort ? ':' + port : '') + path + '/';
	}

	var form = document.getElementById('vs-edit');
	if (!form) return;

	var address = form.elements.address;
	var trust = form.elements.trust_domain;
	var home = form.elements.index_module_srl;
	var base = form.getAttribute('data-base').replace(/\/?$/, '/');
	var label = document.getElementById('vs-address-label');
	var domainRadio = form.querySelector('input[value="domain"]');
	var type = domainRadio.checked ? 'domain' : 'vid';
	var drafts = {};

	function clearTrust() {
		if (trust.checked) $(trust).prop('checked', false).trigger('change');
	}

	function preview() {
		var input = address.value.trim();
		var value = input || address.placeholder;
		var url = type === 'domain' ? domainPreview(value, base.split(':')[0]) :
			(/^[a-z][a-z\d_]+$/i.test(value) ? base + 'index.php?vid=' + value.toLowerCase() : '');
		document.getElementById('vs-preview-line').hidden = !url;
		document.getElementById('vs-preview-example').hidden = !!input;
		document.getElementById('vs-preview-label').hidden = !input;
		document.getElementById('vs-preview').textContent = url;
	}

	function updateType() {
		var domain = domainRadio.checked;
		var nextType = domain ? 'domain' : 'vid';
		if (nextType !== type) {
			drafts[type] = address.value;
			type = nextType;
			address.value = drafts[type] || '';
			clearTrust();
		}
		label.textContent = label.getAttribute('data-' + type);
		address.placeholder = domain ? 'community.example.com' : 'community';
		address.setAttribute('aria-describedby', domain ? 'vs-domain-help' : 'vs-vid-help');
		if (domain) {
			address.removeAttribute('pattern');
			address.removeAttribute('title');
		} else {
			address.pattern = '[a-zA-Z][a-zA-Z0-9_]+';
			address.title = document.getElementById('vs-vid-help').textContent;
		}
		document.getElementById('vs-vid-help').hidden = domain;
		document.getElementById('vs-domain-help').hidden = !domain;
		document.getElementById('vs-trust-row').hidden = !domain;
		trust.disabled = !domain;
		preview();
	}

	function updateHome() {
		var create = !home || home.value === 'new';
		document.getElementById('vs-home-title-row').hidden = !create;
		form.elements.home_title.disabled = !create;
		form.elements.home_title.required = create;
	}

	form.querySelector('input[value="vid"]').addEventListener('change', updateType);
	domainRadio.addEventListener('change', updateType);
	address.addEventListener('input', function () {
		clearTrust();
		preview();
	});
	if (home) home.addEventListener('change', updateHome);
	form.addEventListener('invalid', function (event) {
		$(event.target).closest('.section.collapsed').children('h1').trigger('click');
	}, true);
	updateType();
	updateHome();
});
