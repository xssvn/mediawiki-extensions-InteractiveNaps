module.exports = {
	bind(marker, onDragEnd) {
		marker.on("dragend", (event) => {
			onDragEnd(event.target.getLatLng());
		});
	},
};
