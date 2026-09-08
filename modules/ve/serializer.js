// output has to match MapContent::toJSON()
const TOP_LEVEL_KEYS = [
		"mapImage",
		"pageCategories",
		"defaultSort",
		"description",
		"coordinateOrder",
		"mapBounds",
		"origin",
		"useMarkerClustering",
		"categories",
		"markers",
		"markerProgress"
	],
	CATEGORY_KEYS = [
		"id",
		"listId",
		"name",
		"color",
		"symbol",
		"symbolColor",
		"icon"
	],
	MARKER_KEYS = [ "categoryId", "position", "popup", "icon", "id" ],
	POPUP_KEYS = [ "title", "description", "link", "image" ],
	LINK_KEYS = [ "url", "label" ];

function orderedObject(source, keys, transforms) {
	const result = {};
	keys.concat(
		Object.keys(source).filter(key => keys.indexOf(key) === -1)
	).forEach(key => {
		if (Object.prototype.hasOwnProperty.call(source, key)) {
			result[ key ]
				= transforms && transforms[ key ]
					? transforms[ key ](source[ key ])
					: source[ key ];
		}
	});
	return result;
}

function orderLink(link) {
	return orderedObject(link || {}, LINK_KEYS);
}

function orderPopup(popup) {
	return orderedObject(popup || {}, POPUP_KEYS, { link: orderLink });
}

function orderCategory(category) {
	return orderedObject(category, CATEGORY_KEYS);
}

function orderMarker(marker) {
	return orderedObject(marker, MARKER_KEYS, { popup: orderPopup });
}

function orderDocument(document) {
	return orderedObject(document, TOP_LEVEL_KEYS, {
		categories: categories => (Array.isArray(categories) ? categories : []).map(orderCategory),
		markers: markers => (Array.isArray(markers) ? markers : []).map(orderMarker)
	});
}

module.exports = function serialize(document) {
	// an even number of backslashes means the quote ends the string
	return JSON.stringify(orderDocument(document), null, "\t")
		.replace(/(\\*)"/g, (match, slashes) =>
			slashes.length % 2 ? slashes + "\\u0022" : match
		)
		.replace(/'/g, "\\u0027")
		.replace(/</g, "\\u003C")
		.replace(/>/g, "\\u003E")
		.replace(/&/g, "\\u0026");
};

module.exports.orderDocument = orderDocument;
