/* Run with: node tests/security/krzip-epostapi-xss.js */
"use strict";

var assert = require("assert");
var fs = require("fs");
var path = require("path");
var vm = require("vm");

function check(scriptName) {
	function Element(name) {
		this.name = name;
		this.handlers = {};
		this.items = [];
		this.values = {};
	}
	Element.prototype.find = function (selector) { return elements[selector]; };
	Element.prototype.on = function (event, selector, handler) {
		this.handlers[event] = handler || selector;
		return this;
	};
	Element.prototype.data = function (key, value) {
		if (arguments.length === 1) return this.values[key];
		this.values[key] = value;
		return this;
	};
	Element.prototype.val = function () { return "서울"; };
	Element.prototype.empty = function () { this.items = []; return this; };
	Element.prototype.append = function (item) { this.items.push(item); return this; };
	Element.prototype.text = function (value) { this.textValue = value; return this; };
	Element.prototype.html = function () { throw new Error("Address data must never enter an HTML sink"); };
	Element.prototype.trigger = function (event) { this.handlers[event].call(this, {}); return this; };

	var root = new Element("root");
	var elements = {
		".krzip-input": new Element("input"),
		".krzip-search": new Element("search"),
		".krzip-addressList": new Element("addressList")
	};
	var maliciousAddress = ["12345", "<img src=x onerror=alert(1)>", "도로명", "", "추가"];
	var addressList = [maliciousAddress];
	var failSearch = false;
	var parentCalls = [];
	var closeCount = 0;
	function jQuery(element) {
		if (element instanceof Element) return element;
		if (element === "<li>") return new Element("li");
		throw new Error("Unexpected jQuery selector: " + element);
	}
	jQuery.fn = {};
	var popup = { name: "", close: function () { closeCount++; } };
	var context = {
		jQuery: jQuery,
		window: popup,
		opener: {
			jQuery: function (selector) {
				parentCalls.push({selector: selector});
				return {Krzip: function (command, address) {
					parentCalls[parentCalls.length - 1].command = command;
					parentCalls[parentCalls.length - 1].address = address;
				}};
			}
		},
		exec_json: function (action, args, success, failure) {
			assert.strictEqual(action, "krzip.getKrzipCodeList");
			if (failSearch) failure({});
			else success({address_list: addressList});
		}
	};
	var script = path.join(__dirname, "../../modules/krzip/tpl/js/", scriptName);
	vm.runInNewContext(fs.readFileSync(script, "utf8"), context, {filename: script});
	jQuery.fn.Krzip.call(root);

	elements[".krzip-search"].trigger("click");
	var results = elements[".krzip-addressList"];
	assert.strictEqual(results.items.length, 1, scriptName + " renders one address");
	assert.strictEqual(results.items[0].textValue, maliciousAddress.join(" "), scriptName + " renders address as text");

	function select() { results.handlers.click.call(results.items[0], {}); }
	popup.name = "<img src=x onerror=alert(2)>";
	select();
	popup.name = "#krzip-123,body";
	select();
	assert.strictEqual(parentCalls.length, 0, scriptName + " rejects unsafe parent selectors");
	assert.strictEqual(closeCount, 0, scriptName + " leaves unsafe popup selections open");

	popup.name = "#krzip-123";
	select();
	assert.strictEqual(parentCalls.length, 1, scriptName + " accepts the generated ID selector");
	assert.strictEqual(parentCalls[0].selector, "#krzip-123");
	assert.strictEqual(parentCalls[0].command, "query");
	assert.strictEqual(parentCalls[0].address, maliciousAddress);
	assert.strictEqual(closeCount, 1);

	addressList = [["54321", "두 번째 검색"]];
	elements[".krzip-search"].trigger("click");
	assert.strictEqual(results.items.length, 1, scriptName + " replaces old search results");
	assert.strictEqual(results.items[0].textValue, "54321 두 번째 검색");
	failSearch = true;
	elements[".krzip-search"].trigger("click");
	assert.strictEqual(results.items.length, 0, scriptName + " clears failed search results");
}

check("epostapi.search.js");
check("epostapi.search.min.js");
process.stdout.write("OK: Korea Post popup XSS regressions (source and minified)\n");
