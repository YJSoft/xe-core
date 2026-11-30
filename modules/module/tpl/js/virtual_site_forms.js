// Include the session token in classic Xnaru forms and XML/JSON actions on this origin.
(function ($) {
	var meta = document.querySelector('meta[name="xe-management-token"]');
	if (!meta) return;
	function local(url) {
		var link = document.createElement('a');
		link.href = url || location.href;
		return link.protocol === location.protocol && link.host === location.host;
	}
	function prepare(form) {
		if (form.method.toUpperCase() !== 'POST' || !local(form.action) || form.elements._rx_csrf_token) return;
		var input = document.createElement('input');
		input.type = 'hidden';
		input.name = '_rx_csrf_token';
		input.value = meta.content;
		form.appendChild(input);
	}
	document.addEventListener('submit', function (event) { prepare(event.target); }, true);
	$(function () { $('form').each(function () { prepare(this); }); });
	$(document).ajaxSend(function (event, xhr, options) {
		if (options.type.toUpperCase() === 'POST' && local(options.url)) xhr.setRequestHeader('X-XE-Form-Token', meta.content);
	});
}(jQuery));
