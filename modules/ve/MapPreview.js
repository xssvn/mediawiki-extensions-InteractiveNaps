const { InteractiveNap, MapFlags, Util } = require("ext.interactivenaps.core"),
	converter = require("./converter.js"),
	uploads = require("./uploads.js"),
	DragMarkers = require("./tools/DragMarkers.js"),
	{ element } = require("./dom.js");

const COLLECTIBLE_INDIVIDUAL = 1 << 3, // MarkerGroupFlags.Collectible_Individual
	EDITOR_FLAGS = MapFlags.HideLegend | MapFlags.IsPreview,
	MAP_LEVEL_KEYS = [
		"mapImage",
		"mapBounds",
		"origin",
		"coordinateOrder",
		"markerProgress",
		"useMarkerClustering"
	];

// keep in sync with EmbedConfigGenerator::getMarkerGroupConfig()
function applyGroupConfig(configGroup, specGroup, iconInfo) {
	configGroup.name = specGroup.name;
	if (specGroup.icon) {
		if (iconInfo && !iconInfo.error) {
			configGroup.markerIcon = iconInfo.thumburl || iconInfo.url;
			delete configGroup.pinColor;
		} else {
			configGroup.pinColor = specGroup._inapsPinColor;
			delete configGroup.markerIcon;
		}
	} else {
		configGroup.pinColor = specGroup.pinColor;
		delete configGroup.markerIcon;
	}
	if (specGroup.pinSymbol !== undefined) {
		configGroup.pinSymbol = specGroup.pinSymbol;
		configGroup.pinSymbolColor = specGroup.pinSymbolColor;
	} else {
		delete configGroup.pinSymbol;
		delete configGroup.pinSymbolColor;
	}
	if (specGroup.isCollectible) {
		configGroup.flags = COLLECTIBLE_INDIVIDUAL;
	} else {
		delete configGroup.flags;
	}
}

class MapPreview {
	constructor(element, state, api, onSelect) {
		this.element = element;
		this.state = state;
		this.api = api;
		this.onSelect = onSelect;
		this.onPlace = null;
		this.map = null;
		this.markers = {};
		this.fileCache = new Map();
		this.order = state.getMapField("coordinateOrder") || "xy";
		this.selectedId = null;
		this.editorForm = null;
		this.placing = false;
		this.gen = 0;
		this.renderAll().catch(error => {
			this.element.textContent = mw.msg(
				"inaps-editor-load-failed",
				error.message
			);
		});
	}


	async renderAll() {
		const gen = ++this.gen;
		this.markers = {};
		if (this.map) {
			this.map.destroy();
			this.map = null;
		}
		const spec = converter.convert(this.state.getDocument());
		this.order = spec.crs.order;
		const config = this.buildConfig(spec);
		const files = await this.resolveFiles(spec);
		if (gen !== this.gen) {
			return;
		}
		for (const key of Object.keys(spec.groups)) {
			applyGroupConfig(
				config.groups[ key ],
				spec.groups[ key ],
				spec.groups[ key ].icon
					? uploads.findResult(files, spec.groups[ key ].icon)
					: null
			);
		}
		if (spec.background) {
			const info = uploads.findResult(files, spec.background);
			if (!info.error) {
				config.backgrounds[ 0 ].image = info.url;
			}
		}
		this.mount(config, spec);
	}

	buildConfig(spec) {
		const { order, topLeft, bottomRight } = spec.crs,
			cOrder = order === "xy" ? 1 : 0,
			box
				= cOrder === 1
					? [
						[ topLeft[ 1 ], topLeft[ 0 ] ],
						[ bottomRight[ 1 ], bottomRight[ 0 ] ]
					]
					: [ topLeft, bottomRight ],
			config = {
				cOrder,
				cRot: 0,
				crs: box,
				isINaps: true,
				zoom: {
					lock: false,
					auto: true,
					min: -16,
					max: 6,
					scrollSpeed: 1
				},
				backgrounds: [ {} ],
				groups: {},
				layers: {},
				flags: EDITOR_FLAGS
			};
		if (spec.settings.enableMarkerClustering) {
			config.enableMarkerClustering = true;
		}
		for (const key of Object.keys(spec.groups)) {
			config.groups[ key ] = {
				name: spec.groups[ key ].name,
				size: [ spec.groups[ key ].size, spec.groups[ key ].size ]
			};
		}
		return config;
	}

	async resolveFiles(spec) {
		const wanted = new Map();
		if (spec.background) {
			wanted.set(spec.background, "image");
		}
		for (const group of Object.values(spec.groups)) {
			if (group.icon) {
				wanted.set(group.icon, "icon");
			}
		}
		for (const markers of Object.values(spec.markers)) {
			for (const marker of markers) {
				if (marker.icon) {
					wanted.set(marker.icon, "icon");
				}
			}
		}
		const results = await uploads.resolveImages(this.api, wanted);
		for (const [ name, kind ] of wanted) {
			this.cacheResolution(name, kind, uploads.findResult(results, name));
		}
		const problems = new Set();
		for (const [ name, info ] of results) {
			if (info && info.error) {
				problems.add(this.describeFileError(info.error, name));
			}
		}
		for (const message of problems) {
			mw.notify(message, { type: "error" });
		}
		return results;
	}

	describeFileError(error, name) {
		switch (error) {
			case "missing":
				return mw.msg("inaps-editor-file-not-found", name);
			case "too-large":
				return mw.msg("inaps-editor-file-too-large");
			case "icon-size":
				return mw.msg("inaps-editor-error-icon-size", name);
		}
		return error;
	}

	cacheResolution(name, kind, info) {
		this.fileCache.set(kind + ":" + name, Promise.resolve(info));
	}

	resolveFile(name, kind) {
		const clean = uploads.normalizeFileName(name),
			key = kind + ":" + clean;
		if (!this.fileCache.has(key)) {
			this.fileCache.set(
				key,
				uploads
					.resolveImages(this.api, new Map([ [ clean, kind ] ]))
					.then(results => uploads.findResult(results, clean))
			);
		}
		return this.fileCache.get(key);
	}

	mount(config, spec) {
		this.buildEmbedDom();
		const gen = this.gen,
			id = parseInt(mw.config.get("wgArticleId"), 10) || 0;
		this.map = new InteractiveNap(id, this.root, config, {});
		this.map.on("leafletLoaded", () => {
			if (gen !== this.gen || !this.map) {
				return;
			}
			this.map.setStatusOverlay(null);
			this.getLeaflet().on("click", event => {
				if (this.placing && this.onPlace) {
					this.onPlace(event.latlng);
					return;
				}
				if (this.selectedId) {
					this.onSelect(null);
				}
			});
			this.addAllMarkers(spec);
			if (this.selectedId && this.editorForm) {
				this.showMarkerEditor(this.selectedId, this.editorForm);
			}
		});
	}

	buildEmbedDom() {
		const content = element("div", "ext-interactivenaps-container-content"),
			leaflet = element("div", "ext-interactivenaps-container-leaflet"),
			status = element("div", "ext-interactivenaps-container-status");
		status.appendChild(element("div"));
		status.appendChild(element("div"));
		leaflet.appendChild(status);
		content.appendChild(leaflet);
		this.root = element("div", "ext-interactivenaps-container");
		this.root.appendChild(content);
		this.element.replaceChildren(this.root);
	}

	getLeaflet() {
		return Util.getNonNull(this.map.viewport).getLeafletMap();
	}


	toXy(position) {
		return this.order === "xy"
			? [ position[ 1 ], position[ 0 ] ]
			: [ position[ 0 ], position[ 1 ] ];
	}

	toDocumentPosition(latlng) {
		const point = this.map.crs.fromLeaflet(latlng, true);
		return this.order === "xy"
			? [ point[ 1 ], point[ 0 ] ]
			: [ point[ 0 ], point[ 1 ] ];
	}


	addAllMarkers(spec) {
		this.map.layerManager.batch(() => {
			for (const key of Object.keys(spec.markers)) {
				for (const marker of spec.markers[ key ]) {
					this.addSpecMarker(marker, key);
				}
			}
		});
	}

	specMarkerFromDoc(docMarker) {
		const popup = docMarker.popup || {},
			link = popup.link || {},
			out = {
				id: docMarker.id,
				x:
					this.order === "xy"
						? docMarker.position[ 0 ]
						: docMarker.position[ 1 ],
				y:
					this.order === "xy"
						? docMarker.position[ 1 ]
						: docMarker.position[ 0 ],
				name: popup.title
			};
		if (popup.description) {
			out.description = popup.description;
		}
		if (link.url) {
			out.article = link.url + "|" + link.label;
		}
		if (docMarker.icon) {
			out.icon = uploads.normalizeFileName(docMarker.icon);
		}
		return out;
	}

	markerState(specMarker) {
		const state = { uid: specMarker.id, label: specMarker.name };
		if (specMarker.description) {
			state.desc = specMarker.description;
		}
		if (specMarker.article) {
			state.article = specMarker.article;
		}
		return state;
	}

	addSpecMarker(specMarker, key) {
		if (!this.map) {
			return;
		}
		const leafletMarker = this.map.createMarker(
			[ key ],
			[ specMarker.y, specMarker.x ],
			this.markerState(specMarker)
		);
		this.markers[ String(specMarker.id) ] = leafletMarker;
		this.attachEditorBehavior(leafletMarker, specMarker);
	}

	attachEditorBehavior(leafletMarker, specMarker) {
		const id = String(specMarker.id);
		leafletMarker.unbindPopup();
		leafletMarker.options.draggable = true;
		if (leafletMarker.dragging) {
			leafletMarker.dragging.enable();
		}
		leafletMarker.on("click", event => {
			Util.getLeaflet().DomEvent.stopPropagation(event);
			if (this.placing) {
				return;
			}
			this.onSelect(id);
		});
		DragMarkers.bind(leafletMarker, latlng => {
			this.state.moveMarker(
				specMarker.id,
				this.toDocumentPosition(latlng)
			);
		});
		this.resolveMarkerIcon(leafletMarker, specMarker);
	}

	async resolveMarkerIcon(leafletMarker, specMarker) {
		if (!specMarker.icon) {
			return;
		}
		const gen = this.gen;
		const info = await this.resolveFile(specMarker.icon, "icon");
		if (
			gen !== this.gen
			|| !this.map
			|| this.markers[ String(specMarker.id) ] !== leafletMarker
		) {
			return;
		}
		if (info && info.error) {
			mw.notify(this.describeFileError(info.error, specMarker.icon), {
				type: "error"
			});
			return;
		}
		leafletMarker.apiInstance[ 2 ].icon = info.url;
		leafletMarker.setIcon(this.makeFileIcon(info.url, leafletMarker));
	}

	makeFileIcon(url, leafletMarker) {
		const group = this.map.config.groups[ leafletMarker.attachedLayers[ 0 ] ];
		return new (Util.getLeaflet().Icon)({
			iconUrl: url,
			iconSize: group ? group.size : [ 32, 32 ],
			useWithCanvas: this.map.shouldRenderIconsOnCanvas()
		});
	}


	apply(change) {
		switch (change.type) {
			case "marker-add":
				this.addMarkerById(change.id);
				break;
			case "marker-delete":
				this.removeMarkerById(change.id);
				break;
			case "marker-move":
				this.updateMarkerPosition(change.id);
				break;
			case "marker-update":
				this.updateMarkerContent(change.id);
				break;
			case "category-add":
				this.addCategoryById(change.id);
				break;
			case "category-update":
				this.updateCategoryStyle(change.id);
				break;
			case "category-delete":
				this.removeCategoryById(change.id);
				break;
			case "category-order":
			case "reset":
				this.renderAll();
				break;
			case "map":
				if (MAP_LEVEL_KEYS.indexOf(change.key) !== -1) {
					this.renderAll();
				}
				break;
		}
	}

	addMarkerById(id) {
		const docMarker = this.state
			.getMarkers()
			.find(marker => String(marker.id) === String(id));
		if (!docMarker || !this.map) {
			return;
		}
		const key = converter.categoryKey(docMarker.categoryId);
		if (!this.map.config.groups[ key ]) {
			return;
		}
		this.addSpecMarker(this.specMarkerFromDoc(docMarker), key);
	}

	removeMarkerById(id) {
		const leafletMarker = this.markers[ String(id) ];
		if (!leafletMarker || !this.map) {
			return;
		}
		this.map.layerManager.removeMember(leafletMarker);
		delete this.markers[ String(id) ];
	}

	updateMarkerPosition(id) {
		const docMarker = this.state
				.getMarkers()
				.find(marker => String(marker.id) === String(id)),
			leafletMarker = this.markers[ String(id) ];
		if (!docMarker || !leafletMarker || !this.map) {
			return;
		}
		const point = this.toXy(docMarker.position);
		leafletMarker.apiInstance[ 0 ] = point[ 0 ];
		leafletMarker.apiInstance[ 1 ] = point[ 1 ];
		leafletMarker.setLatLng(this.map.crs.fromPoint(point));
	}

	updateMarkerContent(id) {
		const docMarker = this.state
				.getMarkers()
				.find(marker => String(marker.id) === String(id)),
			leafletMarker = this.markers[ String(id) ];
		if (!docMarker || !leafletMarker || !this.map) {
			return;
		}
		if (
			leafletMarker.attachedLayers[ 0 ]
			!== converter.categoryKey(docMarker.categoryId)
		) {
			this.removeMarkerById(id);
			this.addMarkerById(id);
			if (this.selectedId === String(id) && this.editorForm) {
				this.showMarkerEditor(id, this.editorForm);
			}
			return;
		}
		const point = this.toXy(docMarker.position);
		leafletMarker.apiInstance[ 0 ] = point[ 0 ];
		leafletMarker.apiInstance[ 1 ] = point[ 1 ];
		leafletMarker.setLatLng(this.map.crs.fromPoint(point));
		const state = leafletMarker.apiInstance[ 2 ];
		delete state.label;
		delete state.desc;
		delete state.article;
		Object.assign(
			state,
			this.markerState(this.specMarkerFromDoc(docMarker))
		);
		const resolvedIcon = leafletMarker._resolvedIconFile || null;
		if (!docMarker.icon) {
			if (resolvedIcon !== null) {
				leafletMarker._resolvedIconFile = null;
				delete leafletMarker.apiInstance[ 2 ].icon;
				leafletMarker.setIcon(
					this.map.getIconFromLayers(leafletMarker.attachedLayers)
				);
			}
		} else if (resolvedIcon !== docMarker.icon) {
			leafletMarker._resolvedIconFile = docMarker.icon;
			this.resolveMarkerIcon(
				leafletMarker,
				this.specMarkerFromDoc(docMarker)
			);
		}
	}

	async addCategoryById(id) {
		const category = this.state
				.getCategories()
				.find(item => String(item.id) === String(id)),
			markerProgress = !!this.state.getMapField("markerProgress");
		if (!category || !this.map) {
			return;
		}
		const gen = this.gen,
			key = converter.categoryKey(id),
			specGroup = converter.buildGroup(category, markerProgress),
			iconInfo = specGroup.icon
				? await this.resolveFile(specGroup.icon, "icon")
				: null;
		if (gen !== this.gen || !this.map) {
			return;
		}
		if (iconInfo && iconInfo.error) {
			mw.notify(this.describeFileError(iconInfo.error, specGroup.icon), {
				type: "error"
			});
		}
		const configGroup = {
			name: specGroup.name,
			size: [ specGroup.size, specGroup.size ]
		};
		applyGroupConfig(configGroup, specGroup, iconInfo);
		this.map.layerManager.register(key);
		this.map.config.groups[ key ] = configGroup;
	}

	async updateCategoryStyle(id) {
		const category = this.state
				.getCategories()
				.find(item => String(item.id) === String(id)),
			markerProgress = !!this.state.getMapField("markerProgress");
		if (!category || !this.map) {
			return;
		}
		const key = converter.categoryKey(id),
			configGroup = this.map.config.groups[ key ];
		if (!configGroup) {
			return;
		}
		const gen = this.gen,
			specGroup = converter.buildGroup(category, markerProgress),
			iconInfo = specGroup.icon
				? await this.resolveFile(specGroup.icon, "icon")
				: null;
		if (gen !== this.gen || !this.map) {
			return;
		}
		if (iconInfo && iconInfo.error) {
			mw.notify(this.describeFileError(iconInfo.error, specGroup.icon), {
				type: "error"
			});
		}
		applyGroupConfig(configGroup, specGroup, iconInfo);
		this.map._iconCache = {};
		this.map.markerFactory._iconCache = {};
		for (const marker of Object.values(this.markers)) {
			if (
				marker.attachedLayers[ 0 ] === key
				&& !marker.apiInstance[ 2 ].icon
			) {
				marker.setIcon(
					this.map.getIconFromLayers(marker.attachedLayers)
				);
			}
		}
	}

	removeCategoryById(id) {
		if (!this.map) {
			return;
		}
		const key = converter.categoryKey(id);
		for (const [ markerId, leafletMarker ] of Object.entries(this.markers)) {
			if (leafletMarker.attachedLayers[ 0 ] === key) {
				this.map.layerManager.removeMember(leafletMarker);
				delete this.markers[ markerId ];
			}
		}
		this.map.layerManager.deregister(key);
		delete this.map.config.groups[ key ];
	}

	setPlacementMode(active) {
		this.placing = !!active;
		this.element.classList.toggle(
			"ext-interactivenaps-inaps-editor-placing",
			this.placing
		);
		if (this.placing) {
			this.clearSelection();
		}
	}

	clearSelection() {
		this.setSelected(null);
		if (this.editorForm) {
			this.editorForm.remove();
			this.editorForm = null;
		}
	}

	setSelected(id) {
		if (this.selectedId) {
			this.markSelected(this.selectedId, false);
		}
		this.selectedId = id ? String(id) : null;
		if (this.selectedId) {
			this.markSelected(this.selectedId, true);
		}
	}

	markSelected(id, on) {
		const marker = this.markers[ String(id) ];
		if (!marker) {
			return;
		}
		if (marker.setZIndexOffset) {
			marker.setZIndexOffset(on ? 1007 : 0);
		}
		const node = marker.getElement && marker.getElement();
		if (node) {
			node.classList.toggle(
				"ext-interactivenaps-inaps-editor-selected",
				on
			);
		}
	}

	showMarkerEditor(id, formEl) {
		if (!this.markers[ String(id) ]) {
			return;
		}
		this.setSelected(id);
		this.editorForm = formEl;
		formEl.classList.add("ext-interactivenaps-inaps-editor-dock");
		this.element.appendChild(formEl);
	}
}

module.exports = MapPreview;
