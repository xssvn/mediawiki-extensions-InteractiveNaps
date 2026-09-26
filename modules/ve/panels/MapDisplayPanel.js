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
		const box = element("details"),
			title = element("summary", null, mw.msg("inaps-editor-map-settings")),
			image = element("input"),
			imagePick = button(
				mw.msg("inaps-editor-file-browse"),
				"wds-is-secondary"
			),
			imageRow = element("div", "ext-interactivenaps-inaps-editor-input-row"),
			description = element("textarea"),
			counter = element("small"),
			preview = element("div", "ext-interactivenaps-inaps-editor-preview"),
			progress = element("input"),
			clustering = element("input");
		box.open = !this.state.getMapField("mapImage");
		box.appendChild(title);
		this.element.replaceChildren(box);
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
		box.append(
			field(mw.msg("inaps-editor-map-image"), imageRow),
			field(mw.msg("inaps-editor-description"), description),
			counter,
			field(mw.msg("inaps-editor-preview-label"), preview),
			field(mw.msg("inaps-editor-marker-progress"), progress),
			field(mw.msg("inaps-editor-marker-clustering"), clustering)
		);
	}

	setImage(value) {
		this.state.setMapField("mapImage", uploads.normalizeFileName(value));
	}
}

module.exports = MapDisplayPanel;
