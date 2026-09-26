const { button, element, field } = require("../dom.js"),
	uploads = require("../uploads.js"),
	{ WikitextPreview } = require("../wikitext.js");

const TITLE_LIMIT = 50,
	DESCRIPTION_LIMIT = 300;

class MarkerEditPopup {
	constructor(state, api, onSelect) {
		this.state = state;
		this.api = api;
		this.onSelect = onSelect;
		this.id = null;
		this.element = element(
			"section",
			"ext-interactivenaps-inaps-editor-panel ext-interactivenaps-inaps-editor-marker-panel"
		);
		this.render();
	}

	select(id) {
		const changed = String(this.id) !== String(id);
		this.id = id;
		this.render();
		if (changed && this.titleInput) {
			this.titleInput.focus();
			this.titleInput.select();
		}
	}

	render() {
		this.titleInput = null;
		this.element.replaceChildren(
			element("h2", null, mw.msg("inaps-editor-marker"))
		);
		const marker = this.state
			.getMarkers()
			.find(item => String(item.id) === String(this.id));
		if (!marker) {
			this.id = null;
			return;
		}
		const popup = marker.popup || {},
			link = popup.link || {},
			category = element("select"),
			title = element("input"),
			description = element("textarea"),
			counter = element("small"),
			preview = element("div", "ext-interactivenaps-inaps-editor-preview"),
			image = element("input"),
			imagePick = button(
				mw.msg("inaps-editor-file-browse"),
				"wds-is-secondary"
			),
			imageRow = element("div", "ext-interactivenaps-inaps-editor-input-row"),
			linkUrl = new mw.widgets.TitleInputWidget({ $overlay: true }),
			linkLabel = element("input"),
			icon = element("input"),
			iconPick = button(
				mw.msg("inaps-editor-file-browse"),
				"wds-is-secondary"
			),
			iconRow = element("div", "ext-interactivenaps-inaps-editor-input-row"),
			cloneBtn = button(
				mw.msg("inaps-editor-clone-marker"),
				"wds-is-secondary"
			),
			remove = button(
				mw.msg("inaps-editor-delete-marker"),
				"ext-interactivenaps-inaps-editor-danger wds-is-secondary"
			),
			actions = element(
				"div",
				"ext-interactivenaps-inaps-editor-dialog-actions"
			);
		this.state.getCategories().forEach(item => {
			const option = element("option", null, item.name);
			option.value = String(item.id);
			option.selected = String(item.id) === String(marker.categoryId);
			category.appendChild(option);
		});
		category.addEventListener("change", () =>
			this.state.updateMarker(marker.id, { categoryId: category.value })
		);
		title.value = popup.title || "";
		title.maxLength = TITLE_LIMIT;
		this.titleInput = title;
		title.addEventListener("change", () =>
			this.updatePopup(marker.id, { title: title.value })
		);
		description.value = popup.description || "";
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
			this.updatePopup(marker.id, { description: description.value })
		);
		const wikitextPreview = new WikitextPreview(this.api, preview);
		description.addEventListener("input", () =>
			wikitextPreview.update(description.value)
		);
		wikitextPreview.update(description.value);
		image.value = popup.image || "";
		image.placeholder = mw.msg("inaps-editor-optional-file");
		image.addEventListener("change", () =>
			this.updatePopup(marker.id, { image: image.value || undefined })
		);
		imagePick.addEventListener("click", () =>
			uploads.pickFile(this.api, name => {
				image.value = name;
				this.updatePopup(marker.id, { image: name });
			})
		);
		imageRow.append(image, imagePick);
		linkUrl.setValue(link.url || "");
		linkUrl.on("change", () =>
			this.updateLink(marker.id, linkUrl.getValue(), linkLabel.value)
		);
		linkLabel.value = link.label || "";
		linkLabel.addEventListener("change", () =>
			this.updateLink(marker.id, linkUrl.getValue(), linkLabel.value)
		);
		icon.value = marker.icon || "";
		icon.placeholder = mw.msg("inaps-editor-optional-file");
		icon.addEventListener("change", () =>
			this.state.updateMarker(marker.id, {
				icon: icon.value || undefined
			})
		);
		iconPick.addEventListener("click", () =>
			uploads.pickFile(this.api, name => {
				icon.value = name;
				this.state.updateMarker(marker.id, { icon: name });
			})
		);
		iconRow.append(icon, iconPick);
		cloneBtn.addEventListener("click", () => {
			const id = this.state.cloneMarker(marker.id);
			if (id && this.onSelect) {
				this.onSelect(id);
			}
		});
		remove.addEventListener("click", () => {
			if (window.confirm(mw.msg("inaps-editor-delete-marker-confirm"))) {
				this.state.removeMarker(marker.id);
				this.select(null);
			}
		});
		actions.append(cloneBtn, remove);
		this.element.append(
			field(mw.msg("inaps-editor-category"), category),
			field(mw.msg("inaps-editor-marker-title"), title),
			field(mw.msg("inaps-editor-description"), description),
			counter,
			field(mw.msg("inaps-editor-preview-label"), preview),
			field(mw.msg("inaps-editor-popup-image"), imageRow),
			field(mw.msg("inaps-editor-link-page"), linkUrl.$element[ 0 ]),
			field(mw.msg("inaps-editor-link-label"), linkLabel),
			field(mw.msg("inaps-editor-marker-icon"), iconRow),
			actions
		);
	}

	updatePopup(id, patch) {
		const marker = this.state
			.getMarkers()
			.find(item => String(item.id) === String(id));
		this.state.updateMarker(id, {
			popup: Object.assign({}, marker.popup, patch)
		});
	}

	updateLink(id, url, label) {
		this.updatePopup(id, { link: { url, label } });
	}
}

module.exports = MarkerEditPopup;
