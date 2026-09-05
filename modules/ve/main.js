const EditorController = require("./EditorController.js");

function boot() {
	const config = mw.config.get("wgInteractiveNapsEditor"),
		root = document.getElementById("ext-interactivenaps-inaps-editor");
	if (!config || !config.title || !config.content || !root) {
		mw.notify(mw.msg("inaps-editor-invalid-config"), { type: "error" });
		return;
	}
	try {
		new EditorController(root, config).mount();
	} catch (error) {
		root.textContent = mw.msg("inaps-editor-load-failed", error.message);
	}
}

$(boot);
