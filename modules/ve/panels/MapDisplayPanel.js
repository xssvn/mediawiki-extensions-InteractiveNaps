const { button, element, field } = require("../dom.js"),
	uploads = require("../uploads.js"),
	{ WikitextPreview } = require("../wikitext.js");

const DESCRIPTION_LIMIT = 200;

class MapDisplayPanel {
	constructor(state, config, api) {
		this.state = state;
		this.config = config;
		this.api = api;
		this.element = element("section", "ext-interactivenaps-inaps-editor-panel");
		this.render();
	}

	render() {
		const title = element("h2", null, mw.msg("inaps-editor-map-settings")),
			page = element(
				"div",
				"ext-interactivenaps-inaps-editor-page",
				this.config.title
			),
			image = element("input"),
			imagePick = button(mw.msg("inaps-editor-file-browse")),
			imageRow = element("div", "ext-interactivenaps-inaps-editor-input-row"),
			description = element("textarea"),
			counter = element("small"),
			preview = element("div", "ext-interactivenaps-inaps-editor-preview"),
			progress = element("input"),
			clustering = element("input");
		this.element.replaceChildren(title, page);
		if (this.config.actions && this.config.actions.move) {
			const move = element("a", null, mw.msg("inaps-editor-move"));
			move.href = this.config.actions.move;
			page.appendChild(element("span", null, " — "));
			page.appendChild(move);
		}
		image.value = this.state.getMapField("mapImage") || "";
		image.placeholder = mw.msg("inaps-editor-file-placeholder");
		image.addEventListener("change", () => this.setImage(image.value));
		imagePick.addEventListener("click", () =>
			uploads.pickFile(this.api, name => {
				image.value = name;
				this.setImage(name);
			})
		);
		imageRow.append(image, imagePick);
		description.value = this.state.getMapField("description") || "";
		description.maxLength = DESCRIPTION_LIMIT;
		const updateCounter = () => {
			counter.textContent = mw.msg(
				"inaps-editor-character-count",
				description.value.length,
				DESCRIPTION_LIMIT
			);
		};
		updateCounter();
		description.addEventListener("input", updateCounter);
		description.addEventListener("change", () =>
			this.state.setMapField("description", description.value)
		);
		const wikitextPreview = new WikitextPreview(this.api, preview);
		description.addEventListener("input", () =>
			wikitextPreview.update(description.value)
		);
		wikitextPreview.update(description.value);
		progress.type = "checkbox";
		progress.checked = !!this.state.getMapField("markerProgress");
		progress.addEventListener("change", () =>
			this.state.setMapField("markerProgress", progress.checked)
		);
		clustering.type = "checkbox";
		clustering.checked = !!this.state.getMapField("useMarkerClustering");
		clustering.addEventListener("change", () =>
			this.state.setMapField("useMarkerClustering", clustering.checked)
		);
		this.element.appendChild(
			field(mw.msg("inaps-editor-map-image"), imageRow)
		);
		this.element.appendChild(
			field(mw.msg("inaps-editor-description"), description)
		);
		this.element.appendChild(counter);
		this.element.appendChild(
			field(mw.msg("inaps-editor-preview-label"), preview)
		);
		this.element.appendChild(
			field(mw.msg("inaps-editor-marker-progress"), progress)
		);
		this.element.appendChild(
			field(mw.msg("inaps-editor-marker-clustering"), clustering)
		);
	}

	setImage(value) {
		this.state.setMapField("mapImage", uploads.normalizeFileName(value));
		mw.notify(mw.msg("inaps-editor-image-loaded"));
	}
}

module.exports = MapDisplayPanel;
