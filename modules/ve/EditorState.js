const serialize = require("./serializer.js");

const MAX_UNDO_STEPS = 100;

function clone(value) {
	return JSON.parse(JSON.stringify(value));
}

function nextId(items) {
	const ids = items.map(item =>
		/^\d+$/.test(String(item.id)) ? Number(item.id) : 0
	);
	return String(Math.max(0, ...ids) + 1);
}

class EditorState {
	constructor(document) {
		this.document = clone(document);
		this.document.categories = this.document.categories || [];
		this.document.markers = this.document.markers || [];
		this.undoStack = [];
		this.redoStack = [];
		this.listeners = [];
		this.current = serialize(this.document);
		this.saved = this.current;
	}

	getDocument() {
		return this.document;
	}

	getMapField(key) {
		return this.document[ key ];
	}

	getCategories() {
		return this.document.categories;
	}

	getMarkers() {
		return this.document.markers;
	}

	isDirty() {
		return this.current !== this.saved;
	}

	onChange(listener) {
		this.listeners.push(listener);
		return () => {
			this.listeners = this.listeners.filter(item => item !== listener);
		};
	}

	emit(change) {
		this.listeners.forEach(listener => listener(change, this.document));
	}

	commit(change, mutate) {
		const previous = this.current;
		mutate(this.document);
		this.current = serialize(this.document);
		if (previous === this.current) {
			return;
		}
		this.undoStack.push(previous);
		if (this.undoStack.length > MAX_UNDO_STEPS) {
			this.undoStack.shift();
		}
		this.redoStack = [];
		this.emit(change);
	}

	setMapField(key, value) {
		this.commit({ type: "map", key }, document => {
			document[ key ] = value;
		});
	}

	addCategory() {
		const category = {
			id: nextId(this.document.categories),
			listId: this.document.categories.length + 1,
			name: mw.msg("inaps-editor-new-category"),
			color: "#3366cc"
		};
		this.commit({ type: "category-add", id: category.id }, document => {
			document.categories.push(category);
		});
		return category.id;
	}

	updateCategory(id, patch) {
		this.commit({ type: "category-update", id }, document => {
			Object.assign(
				document.categories.find(
					category => String(category.id) === String(id)
				),
				patch
			);
		});
	}

	moveCategory(id, offset) {
		const index = this.document.categories.findIndex(
			category => String(category.id) === String(id)
		);
		if (index >= 0) {
			this.reorderCategory(id, index + offset);
		}
	}

	reorderCategory(id, targetIndex) {
		const index = this.document.categories.findIndex(
			category => String(category.id) === String(id)
		);
		if (index < 0 || targetIndex === index) {
			return;
		}
		this.commit({ type: "category-order", id }, document => {
			const category = document.categories.splice(index, 1)[ 0 ];
			document.categories.splice(
				Math.max(0, Math.min(targetIndex, document.categories.length)),
				0,
				category
			);
			document.categories.forEach((item, itemIndex) => {
				item.listId = itemIndex + 1;
			});
		});
	}

	removeCategory(id) {
		this.commit({ type: "category-delete", id }, document => {
			document.categories = document.categories.filter(
				category => String(category.id) !== String(id)
			);
			document.markers = document.markers.filter(
				marker => String(marker.categoryId) !== String(id)
			);
			document.categories.forEach((category, index) => {
				category.listId = index + 1;
			});
		});
	}

	addMarker(categoryId, position) {
		const marker = {
			categoryId,
			position,
			popup: {
				title: mw.msg("inaps-editor-new-marker"),
				description: "",
				link: { url: "", label: "" }
			},
			id: nextId(this.document.markers)
		};
		this.commit({ type: "marker-add", id: marker.id }, document => {
			document.markers.push(marker);
		});
		return marker.id;
	}

	cloneMarker(id) {
		const source = this.document.markers.find(
			marker => String(marker.id) === String(id)
		);
		if (!source || !Array.isArray(source.position)) {
			return null;
		}
		const marker = clone(source);
		marker.id = nextId(this.document.markers);
		const bounds = this.document.mapBounds || [ [ 0, 0 ], [ 100, 100 ] ],
			span = Math.max(
				Math.abs(bounds[ 1 ][ 0 ] - bounds[ 0 ][ 0 ]),
				Math.abs(bounds[ 1 ][ 1 ] - bounds[ 0 ][ 1 ])
			),
			nudge = Math.max(span * 0.02, 8);
		marker.position = [
			Number(source.position[ 0 ]) + nudge,
			Number(source.position[ 1 ]) + nudge
		];
		this.commit({ type: "marker-add", id: marker.id }, document => {
			document.markers.push(marker);
		});
		return marker.id;
	}

	updateMarker(id, patch) {
		this.commit({ type: "marker-update", id }, document => {
			const marker = document.markers.find(
				item => String(item.id) === String(id)
			);
			Object.keys(patch).forEach(key => {
				if (key === "popup") {
					marker.popup = Object.assign({}, marker.popup, patch.popup);
				} else {
					marker[ key ] = patch[ key ];
				}
			});
		});
	}

	moveMarker(id, position) {
		this.commit({ type: "marker-move", id }, document => {
			document.markers.find(
				marker => String(marker.id) === String(id)
			).position = position;
		});
	}

	removeMarker(id) {
		this.commit({ type: "marker-delete", id }, document => {
			document.markers = document.markers.filter(
				marker => String(marker.id) !== String(id)
			);
		});
	}

	undo() {
		if (!this.undoStack.length) {
			return;
		}
		this.redoStack.push(this.current);
		this.restore(this.undoStack.pop());
	}

	redo() {
		if (!this.redoStack.length) {
			return;
		}
		this.undoStack.push(this.current);
		this.restore(this.redoStack.pop());
	}

	restore(serialized) {
		this.current = serialized;
		this.document = JSON.parse(serialized);
		this.emit({ type: "reset" });
	}

	markSaved() {
		this.saved = this.current;
		this.emit({ type: "saved" });
	}
}

module.exports = EditorState;
