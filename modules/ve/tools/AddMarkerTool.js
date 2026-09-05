class AddMarkerTool {
	constructor(button, preview, state, onCreated) {
		this.button = button;
		this.preview = preview;
		this.state = state;
		this.onCreated = onCreated;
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
		this.active = active === undefined ? !this.active : active;
		this.button.classList.toggle(
			"ext-interactivenaps-inaps-editor-active",
			this.active
		);
		this.preview.setPlacementMode(this.active);
		if (this.active) {
			document.addEventListener("keydown", this.onKeyDown);
		} else {
			document.removeEventListener("keydown", this.onKeyDown);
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
