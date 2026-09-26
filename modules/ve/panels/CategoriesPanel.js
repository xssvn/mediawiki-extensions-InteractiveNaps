const { button, element, field } = require("../dom.js"),
	{ normalize } = require("../CssColor.js"),
	uploads = require("../uploads.js");

function computeAutoSymbolColor(color) {
	const hex = normalize(color);
	if (!hex) {
		return "#000000";
	}
	const red = parseInt(hex.slice(1, 3), 16),
		green = parseInt(hex.slice(3, 5), 16),
		blue = parseInt(hex.slice(5, 7), 16);
	return 0.299 * red + 0.587 * green + 0.114 * blue > 150
		? "#000000"
		: "#ffffff";
}

class CategoriesPanel {
	constructor(state, api) {
		this.state = state;
		this.api = api;
		this.element = element("section", "ext-interactivenaps-inaps-editor-panel");
		this.render();
	}

	render() {
		const heading = element(
				"div",
				"ext-interactivenaps-inaps-editor-panel-heading"
			),
			title = element("h2", null, mw.msg("inaps-editor-categories")),
			add = button(
				mw.msg("inaps-editor-add-category"),
				"wds-is-secondary"
			);
		add.addEventListener("click", () => this.state.addCategory());
		heading.append(title, add);
		this.element.replaceChildren(heading);
		this.state
			.getCategories()
			.forEach(category =>
				this.element.appendChild(this.categoryRow(category))
			);
	}

	categoryRow(category) {
		const row = element("div", "ext-interactivenaps-inaps-editor-category"),
			header = element(
				"div",
				"ext-interactivenaps-inaps-editor-category-header"
			),
			handle = element(
				"span",
				"ext-interactivenaps-inaps-editor-category-handle",
				"⋮⋮"
			),
			controls = element(
				"div",
				"ext-interactivenaps-inaps-editor-category-controls"
			),
			name = element("input"),
			up = button("↑", "wds-is-secondary"),
			down = button("↓", "wds-is-secondary"),
			remove = button(
				mw.msg("inaps-editor-delete"),
				"ext-interactivenaps-inaps-editor-danger wds-is-secondary"
			);
		row.draggable = true;
		row.addEventListener("dragstart", event => {
			row.classList.add("ext-interactivenaps-inaps-editor-dragging");
			event.dataTransfer.setData("text/plain", String(category.id));
		});
		row.addEventListener("dragend", () =>
			row.classList.remove("ext-interactivenaps-inaps-editor-dragging")
		);
		row.addEventListener("dragover", event => {
			event.preventDefault();
			row.classList.add("ext-interactivenaps-inaps-editor-dragover");
		});
		row.addEventListener("dragleave", () =>
			row.classList.remove("ext-interactivenaps-inaps-editor-dragover")
		);
		row.addEventListener("drop", event => {
			event.preventDefault();
			row.classList.remove("ext-interactivenaps-inaps-editor-dragover");
			const sourceId = event.dataTransfer.getData("text/plain");
			if (sourceId) {
				this.state.reorderCategory(
					sourceId,
					this.state
						.getCategories()
						.findIndex(
							item => String(item.id) === String(category.id)
						)
				);
			}
		});
		name.value = category.name;
		name.addEventListener("change", () =>
			this.state.updateCategory(category.id, { name: name.value })
		);
		up.title = mw.msg("inaps-editor-move-up");
		down.title = mw.msg("inaps-editor-move-down");
		up.addEventListener("click", () =>
			this.state.moveCategory(category.id, -1)
		);
		down.addEventListener("click", () =>
			this.state.moveCategory(category.id, 1)
		);
		remove.addEventListener("click", () => {
			const count = this.state
				.getMarkers()
				.filter(
					marker =>
						String(marker.categoryId) === String(category.id)
				).length;
			if (
				!count
				|| window.confirm(
					mw.msg("inaps-editor-delete-category-confirm", count)
				)
			) {
				this.state.removeCategory(category.id);
			}
		});
		handle.append(up, down);
		controls.append(handle, remove);
		header.append(
			field(mw.msg("inaps-editor-category-name"), name),
			controls
		);
		row.append(header, this.stylePopover(category));
		return row;
	}

	stylePopover(category) {
		const details = element(
				"details",
				"ext-interactivenaps-inaps-editor-category-style"
			),
			summary = element("summary", null, mw.msg("inaps-editor-style")),
			color = element("input"),
			hex = element("input"),
			symbol = element("input"),
			symbolColor = element("input"),
			symbolColorAuto = element(
				"small",
				null,
				mw.msg("inaps-editor-symbol-color-auto")
			),
			icon = element("input"),
			iconPick = button(
				mw.msg("inaps-editor-file-browse"),
				"wds-is-secondary"
			),
			iconRow = element("div", "ext-interactivenaps-inaps-editor-input-row");
		color.type = "color";
		hex.maxLength = 7;
		const syncControls = () => {
			const normalized = normalize(hex.value) || "#3366cc";
			color.value = /^#[0-9a-f]{6}$/i.test(normalized)
				? normalized
				: "#3366cc";
		};
		const setColor = value => {
			const patch = { color: value };
			if (
				category.symbol
				&& category.symbolColor === computeAutoSymbolColor(category.color)
			) {
				patch.symbolColor = computeAutoSymbolColor(value);
			}
			this.state.updateCategory(category.id, patch);
		};
		hex.value = category.color || "";
		syncControls();
		color.addEventListener("change", () => {
			hex.value = color.value;
			setColor(color.value);
		});
		hex.addEventListener("change", () => setColor(hex.value || "#3366cc"));
		symbol.value = category.symbol || "";
		symbol.maxLength = 2;
		symbol.addEventListener("change", () => {
			const value = Array.from(symbol.value)[ 0 ] || "";
			symbol.value = value;
			this.state.updateCategory(category.id, {
				symbol: value || undefined,
				symbolColor: value
					? category.symbolColor
						|| computeAutoSymbolColor(category.color)
					: undefined
			});
		});
		symbolColor.type = "color";
		const syncSymbolColor = () => {
			const normalized = normalize(category.symbolColor || "");
			symbolColor.value = /^#[0-9a-f]{6}$/i.test(normalized || "")
				? normalized
				: "#000000";
			symbolColor.disabled = !category.symbol;
			symbolColorAuto.hidden = !category.symbol || !!category.symbolColor;
		};
		syncSymbolColor();
		symbolColor.addEventListener("change", () =>
			this.state.updateCategory(category.id, {
				symbolColor: symbolColor.value
			})
		);
		icon.value = category.icon || "";
		icon.placeholder = mw.msg("inaps-editor-optional-file");
		icon.addEventListener("change", () =>
			this.state.updateCategory(category.id, {
				icon: icon.value || undefined
			})
		);
		iconPick.addEventListener("click", () =>
			uploads.pickFile(this.api, name => {
				icon.value = name;
				this.state.updateCategory(category.id, { icon: name });
			})
		);
		iconRow.append(icon, iconPick);
		details.append(
			summary,
			field(mw.msg("inaps-editor-color"), color),
			field(mw.msg("inaps-editor-color-hex"), hex),
			field(mw.msg("inaps-editor-symbol"), symbol),
			field(mw.msg("inaps-editor-symbol-color"), symbolColor),
			symbolColorAuto,
			field(mw.msg("inaps-editor-icon"), iconRow)
		);
		return details;
	}
}

module.exports = CategoriesPanel;
