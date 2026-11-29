(function () {
	var form = document.getElementById('vs-edit');
	if (!form) return;
	var base = form.getAttribute('data-base').replace(/\/?$/, '/');
	function preview() {
		var address = form.elements.address.value.trim();
		var domain = form.elements.address_type.value === 'domain';
		var trust = form.elements.trust_domain;
		trust.disabled = !domain;
		var url = domain ? base.split('://')[0] + '://' + address.replace(/^https?:\/\//i, '').replace(/\/+$/, '') + '/' : base + 'index.php?vid=' + encodeURIComponent(address);
		document.getElementById('vs-preview').textContent = address ? url : '';
	}
	form.addEventListener('input', preview);
	form.addEventListener('change', preview);
	preview();
}());
