const AddMarkerTool = require("./tools/AddMarkerTool.js"),
	CategoriesPanel = require("./panels/CategoriesPanel.js"),
	EditorState = require("./EditorState.js"),
	MapDisplayPanel = require("./panels/MapDisplayPanel.js"),
	MapPreview = require("./MapPreview.js"),
	MarkerEditPopup = require("./panels/MarkerEditPopup.js"),
	serialize = require("./serializer.js"),
	{ button, element, field } = require("./dom.js");

class EditorController {
	constructor(root, config) {
		this.root = root;
		this.config = config;
		this.api = new mw.Api();
		this.state = new EditorState(
			typeof config.content === "string"
				? JSON.parse(config.content)
				: config.content
		);
		this.beforeUnload = event => {
			if (this.state.isDirty()) {
				event.preventDefault();
				event.returnValue = "";
			}
		};
	}

	mount() {
		const toolbar = element("div", "ext-interactivenaps-inaps-editor-toolbar"),
			body = element("div", "ext-interactivenaps-inaps-editor-body"),
			sidebar = element("aside", "ext-interactivenaps-inaps-editor-sidebar"),
			mapElement = element("div", "ext-interactivenaps-inaps-editor-map");
		this.undoButton = button(mw.msg("inaps-editor-undo"), "wds-is-secondary");
		this.redoButton = button(mw.msg("inaps-editor-redo"), "wds-is-secondary");
		this.addMarkerButton = button(
			mw.msg("inaps-editor-add-marker"),
			"wds-is-secondary"
		);
		this.exitButton = button(
			mw.msg("inaps-editor-exit"),
			"wds-is-secondary"
		);
		this.saveButton = button(mw.msg("inaps-editor-save"));
		this.status = element("div", "ext-interactivenaps-inaps-editor-status");
		this.undoButton.addEventListener("click", () => this.state.undo());
		this.redoButton.addEventListener("click", () => this.state.redo());
		this.exitButton.addEventListener("click", () => this.exitEditor());
		this.saveButton.addEventListener("click", () => this.openSaveDialog());
		this.hint = element("div", "ext-interactivenaps-inaps-editor-hint");
		toolbar.append(
			this.undoButton,
			this.redoButton,
			this.addMarkerButton,
			this.status,
			this.exitButton,
			this.saveButton
		);
		this.root.classList.add("ext-interactivenaps-inaps-editor");
		this.root.replaceChildren(toolbar, this.hint, body);
		body.append(sidebar, mapElement);
		this.markerPanel = new MarkerEditPopup(this.state, this.api, id =>
			this.onMarkerSelect(id)
		);
		this.preview = new MapPreview(mapElement, this.state, this.api, id =>
			this.onMarkerSelect(id)
		);
		this.mapPanel = new MapDisplayPanel(this.state, this.config, this.api);
		this.categoriesPanel = new CategoriesPanel(this.state, this.api);
		sidebar.append(this.mapPanel.element, this.categoriesPanel.element);
		this.addMarkerTool = new AddMarkerTool(
			this.addMarkerButton,
			this.preview,
			this.state,
			id => this.onMarkerSelect(id),
			active => this.updateHint(active)
		);
		this.state.onChange(change => this.onChange(change));
		this.onKeyDown = event => this.handleKey(event);
		document.addEventListener("keydown", this.onKeyDown);
		this.updateToolbar();
		this.updateHint(false);
		window.addEventListener("beforeunload", this.beforeUnload);
	}

	onMarkerSelect(id) {
		this.markerPanel.select(id);
		if (id) {
			this.preview.showMarkerEditor(id, this.markerPanel.element);
			if (this.markerPanel.titleInput) {
				this.markerPanel.titleInput.focus();
				this.markerPanel.titleInput.select();
			}
		} else {
			this.preview.clearSelection();
		}
	}

	handleKey(event) {
		const typing
			= event.target
			&& (event.target.matches("input, textarea, select")
				|| event.target.isContentEditable);
		if ((event.ctrlKey || event.metaKey) && event.key === "s") {
			event.preventDefault();
			if (!this.saveButton.disabled) {
				this.openSaveDialog();
			}
			return;
		}
		if (typing) {
			return;
		}
		if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === "z") {
			event.preventDefault();
			if (event.shiftKey) {
				this.state.redo();
			} else {
				this.state.undo();
			}
		}
	}

	onChange(change) {
		this.preview.apply(change);
		if (change.type.indexOf("category") === 0 || change.type === "reset") {
			this.categoriesPanel.render();
			this.markerPanel.render();
		} else if (change.type === "marker-delete") {
			this.markerPanel.select(null);
			this.preview.clearSelection();
		}
		if (change.type === "reset") {
			this.mapPanel.render();
		}
		this.updateToolbar();
	}

	updateHint(placing) {
		this.hint.textContent = placing
			? mw.msg("inaps-editor-hint-place")
			: mw.msg("inaps-editor-hint-idle");
	}

	updateToolbar() {
		this.undoButton.disabled = !this.state.undoStack.length;
		this.redoButton.disabled = !this.state.redoStack.length;
		this.saveButton.disabled = !this.state.isDirty();
		this.status.textContent = this.state.isDirty()
			? mw.msg("inaps-editor-unsaved")
			: mw.msg("inaps-editor-saved");
	}

	validate() {
		const errors = [];
		if (!this.state.getMapField("mapImage")) {
			errors.push(mw.msg("inaps-editor-error-map-image"));
		}
		this.state.getCategories().forEach(category => {
			if (!category.name || !category.color) {
				errors.push(mw.msg("inaps-editor-error-category", category.id));
			}
			if (category.symbol && !category.symbolColor) {
				errors.push(
					mw.msg("inaps-editor-error-symbol-color", category.name)
				);
			}
		});
		this.state.getMarkers().forEach(marker => {
			const popup = marker.popup || {},
				link = popup.link || {};
			if (!popup.title) {
				errors.push(
					mw.msg("inaps-editor-error-marker-title", marker.id)
				);
			}
			if (!!link.url !== !!link.label) {
				errors.push(mw.msg("inaps-editor-error-link", marker.id));
			}
			if (
				!this.state
					.getCategories()
					.some(
						category =>
							String(category.id) === String(marker.categoryId)
					)
			) {
				errors.push(
					mw.msg("inaps-editor-error-marker-category", marker.id)
				);
			}
		});
		return errors;
	}

	exitEditor() {
		const leave = () => {
			window.removeEventListener("beforeunload", this.beforeUnload);
			window.location.assign(
				this.config.returnUrl || mw.util.getUrl(this.config.title)
			);
		};
		if (!this.state.isDirty()) {
			leave();
			return;
		}
		OO.ui.confirm(mw.msg("inaps-editor-exit-confirm")).then(result => {
			if (result) {
				leave();
			}
		});
	}

	openSaveDialog() {
		const errors = this.validate();
		if (errors.length) {
			this.showError(errors.join("\n"));
			return;
		}
		const dialog = element("dialog", "ext-interactivenaps-inaps-editor-dialog"),
			form = element("form"),
			heading = element("h2", null, mw.msg("inaps-editor-save-title")),
			summary = element("input"),
			watch = element("input"),
			error = element(
				"div",
				"ext-interactivenaps-inaps-editor-error ext-interactivenaps-inaps-editor-dialog-error"
			),
			actions = element(
				"div",
				"ext-interactivenaps-inaps-editor-dialog-actions"
			),
			cancel = button(mw.msg("inaps-editor-cancel"), "wds-is-secondary"),
			submit = button(mw.msg("inaps-editor-publish"));
		error.hidden = true;
		summary.maxLength = 255;
		summary.placeholder = mw.msg("inaps-editor-summary-placeholder");
		watch.type = "checkbox";
		watch.checked = !!this.config.watched;
		cancel.addEventListener("click", () => dialog.close());
		submit.addEventListener("click", () =>
			this.save(summary.value, watch.checked, error, submit)
		);
		actions.append(cancel, submit);
		form.append(
			heading,
			field(mw.msg("inaps-editor-summary"), summary),
			field(mw.msg("inaps-editor-watch"), watch),
			error,
			actions
		);
		dialog.appendChild(form);
		dialog.addEventListener("close", () => dialog.remove());
		document.body.appendChild(dialog);
		dialog.showModal();
		summary.focus();
	}

	save(summary, watch, errorElement, submit) {
		submit.disabled = true;
		errorElement.hidden = true;
		const params = {
			action: "edit",
			title: this.config.title,
			text: serialize(this.state.getDocument()),
			contentmodel: "interactivemap",
			contentformat: "application/json",
			summary,
			isinteractivenapsve: 1,
			watchlist: watch ? "watch" : "unwatch"
		};
		if (this.config.basetimestamp) {
			params.basetimestamp = this.config.basetimestamp;
		}
		if (this.config.starttimestamp) {
			params.starttimestamp = this.config.starttimestamp;
		}
		this.api.postWithEditToken(params).then(
			data => {
				if (
					!data.edit
					|| (data.edit.result !== "Success" && !data.edit.nochange)
				) {
					throw new Error(mw.msg("inaps-editor-save-failed"));
				}
				this.state.markSaved();
				window.removeEventListener("beforeunload", this.beforeUnload);
				window.location.assign(
					this.config.returnUrl || mw.util.getUrl(this.config.title)
				);
			},
			(code, data) => {
				submit.disabled = false;
				errorElement.hidden = false;
				errorElement.textContent
					= code === "editconflict"
						? mw.msg("inaps-editor-edit-conflict")
						: (data && data.error && data.error.info)
							|| code
							|| mw.msg("inaps-editor-save-failed");
			}
		);
	}

	showError(message) {
		this.status.textContent = message;
		this.status.classList.toggle(
			"ext-interactivenaps-inaps-editor-error",
			!!message
		);
		if (message) {
			mw.notify(message, { type: "error" });
		}
	}
}

module.exports = EditorController;
