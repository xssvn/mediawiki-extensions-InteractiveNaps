class AddMarkerTool {
	constructor(button, preview, state, onCreated, onToggle) {
		this.button = button;
		this.preview = preview;
		this.state = state;
		this.onCreated = onCreated;
		this.onToggle = onToggle;
		this.active = false;
		this.onKeyDown = event => {
			if (event.key === "Escape") {
				this.toggle(false);
			}
		};
		button.addEventListener("click", () => this.toggle());
		preview.onPlace = latlng => this.place(latlng);
	}

	toggle(active) {
		const next = active === undefined ? !this.active : active;
		if (next && !this.state.getCategories().length) {
			this.state.addCategory();
		}
		this.active = next;
		this.button.textContent = mw.msg(
			this.active
				? "inaps-editor-cancel-marker"
				: "inaps-editor-add-marker"
		);
		this.button.classList.toggle("wds-is-secondary", !this.active);
		this.preview.setPlacementMode(this.active);
		if (this.active) {
			document.addEventListener("keydown", this.onKeyDown);
		} else {
			document.removeEventListener("keydown", this.onKeyDown);
		}
		if (this.onToggle) {
			this.onToggle(this.active);
		}
	}

	place(latlng) {
		const categories = this.state.getCategories();
		if (!this.active || !categories.length) {
			return;
		}
		const id = this.state.addMarker(
			categories[ 0 ].id,
			this.preview.toDocumentPosition(latlng)
		);
		this.toggle(false);
		this.onCreated(id);
	}
}

module.exports = AddMarkerTool;
