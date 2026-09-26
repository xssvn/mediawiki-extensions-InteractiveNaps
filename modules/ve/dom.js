function element(tag, className, text) {
	const node = document.createElement(tag);
	if (className) {
		node.className = className;
	}
	if (text !== undefined) {
		node.textContent = text;
	}
	return node;
}

function field(label, input) {
	const wrapper = element("label", "ext-interactivenaps-inaps-editor-field"),
		caption = element("span", null, label);
	wrapper.appendChild(caption);
	wrapper.appendChild(input);
	return wrapper;
}

function button(label, className) {
	const node = element(
		"button",
		className ? `wds-button ${className}` : "wds-button",
		label
	);
	node.type = "button";
	return node;
}

module.exports = { button, element, field };
