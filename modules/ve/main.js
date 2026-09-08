const EditorController = require("./EditorController.js");

function fail(root, message) {
	if (root) {
		root.textContent = message;
	}
	if (mw.notify) {
		mw.notify(message, { type: "error" });
	}
}

function readContent(config) {
	if (config && config.content != null && config.content !== "") {
		return typeof config.content === "string"
			? JSON.parse(config.content)
			: config.content;
	}
	const node = document.getElementById("ext-interactivenaps-inaps-editor-data");
	if (!node || !node.textContent) {
		return null;
	}
	return JSON.parse(node.textContent);
}

function boot() {
	const config = Object.assign({}, mw.config.get("wgInteractiveNapsEditor") || {}),
		root = document.getElementById("ext-interactivenaps-inaps-editor");
	if (!root) {
		return false;
	}
	if (root.getAttribute("data-inaps-booted")) {
		return true;
	}
	try {
		const content = readContent(config);
		if (!config.title || content == null) {
			fail(root, mw.msg("inaps-editor-invalid-config"));
			return true;
		}
		config.content = content;
		root.setAttribute("data-inaps-booted", "1");
		new EditorController(root, config).mount();
	} catch (error) {
		fail(root, mw.msg("inaps-editor-load-failed", error.message));
	}
	return true;
}

function bootWhenReady(attempt) {
	if (boot()) {
		return;
	}
	if (document.readyState === "loading") {
		document.addEventListener("DOMContentLoaded", () => bootWhenReady(0));
		return;
	}
	if ((attempt || 0) < 40) {
		setTimeout(() => bootWhenReady((attempt || 0) + 1), 50);
	}
}

bootWhenReady(0);
