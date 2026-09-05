const { button, element } = require("./dom.js");

const ALLOWED_EXTENSIONS = [ "jpg", "jpeg", "png", "svg" ],
	MAX_FILE_SIZE = 10 * 1024 * 1024,
	ICON_MIN_SIZE = 32,
	ICON_MAX_SIZE = 64,
	ICON_THUMB_WIDTH = 46,
	QUERY_CHUNK_SIZE = 50;

function normalizeFileName(value) {
	return String(value || "")
		.replace(/^\s*(?:File|Image):/i, "")
		.trim();
}

function fileExtension(name) {
	return name.split(".").pop().toLowerCase();
}

function validateFileName(value) {
	const name = normalizeFileName(value);
	return (
		name !== "" && ALLOWED_EXTENSIONS.indexOf(fileExtension(name)) !== -1
	);
}

function resolveImages(api, wanted) {
	const names = [ ...wanted.keys() ],
		results = new Map();
	let chain = Promise.resolve();
	for (let index = 0; index < names.length; index += QUERY_CHUNK_SIZE) {
		const chunk = names.slice(index, index + QUERY_CHUNK_SIZE);
		chain = chain.then(() =>
			api
				.get({
					action: "query",
					titles: chunk.map(name => "File:" + name).join("|"),
					prop: "imageinfo",
					iiprop: "url|size|mime",
					iiurlwidth: ICON_THUMB_WIDTH,
					formatversion: 2
				})
				.then(data => {
					for (const page of data.query.pages) {
						const name = page.title.replace(/^[^:]+:/, "");
						if (page.missing || !page.imageinfo) {
							results.set(name, { error: "missing" });
							continue;
						}
						const info = page.imageinfo[ 0 ];
						if (info.size > MAX_FILE_SIZE) {
							results.set(name, { error: "too-large" });
							continue;
						}
						if (
							wanted.get(name) === "icon"
							&& (info.width < ICON_MIN_SIZE
								|| info.width > ICON_MAX_SIZE
								|| info.height < ICON_MIN_SIZE
								|| info.height > ICON_MAX_SIZE)
						) {
							results.set(name, { error: "icon-size" });
							continue;
						}
						results.set(name, info);
					}
				})
		);
	}
	return chain.then(() => results);
}

function findResult(results, name) {
	if (results.has(name)) {
		return results.get(name);
	}
	const lower = name.toLowerCase();
	for (const [ key, value ] of results) {
		if (key.toLowerCase() === lower) {
			return value;
		}
	}
	return { error: "missing" };
}

function searchFiles(api, query) {
	return api
		.get({
			action: "query",
			list: "allpages",
			apnamespace: 6,
			aplimit: 10,
			apprefix: "File:" + query,
			formatversion: 2
		})
		.then(data =>
			(data.query.allpages || []).map(page =>
				page.title.replace(/^[^:]+:/, "")
			)
		);
}

function uploadFile(api, file, onDone, onError) {
	const base = file.name.replace(/\.[^.]+$/, ""),
		extension = fileExtension(file.name);
	if (ALLOWED_EXTENSIONS.indexOf(extension) === -1) {
		onError(mw.msg("inaps-editor-invalid-image"));
		return;
	}
	if (file.size > MAX_FILE_SIZE) {
		onError(mw.msg("inaps-editor-file-too-large"));
		return;
	}
	let candidate = base + "." + extension,
		attempt = 1;
	const tryUpload = () =>
		api
			.upload(file, {
				filename: candidate,
				comment: mw.msg("inaps-editor-upload-comment"),
				ignorewarnings: false
			})
			.then(
				result => {
					// existing files give a Warning result for users with reupload rights
					if (result.upload && result.upload.result === "Warning") {
						if (attempt < 5) {
							candidate
								= base + " " + ++attempt + "." + extension;
							return tryUpload();
						}
						onError(mw.msg("inaps-editor-upload-exists"));
						return;
					}
					onDone(candidate);
				},
				(code, result) => {
					if (code.indexOf("fileexists") === 0 && attempt < 5) {
						candidate = base + " " + ++attempt + "." + extension;
						return tryUpload();
					}
					onError(
						(result && result.error && result.error.info) || code
					);
				}
			);
	tryUpload();
}

function pickFile(api, onSelect) {
	const dialog = element("dialog", "ext-interactivenaps-inaps-editor-filepicker"),
		heading = element("h2", null, mw.msg("inaps-editor-file-picker")),
		search = element("input"),
		results = element(
			"div",
			"ext-interactivenaps-inaps-editor-filepicker-results"
		),
		uploadInput = element("input"),
		uploadLabel = button(mw.msg("inaps-editor-file-upload")),
		status = element("small"),
		actions = element("div", "ext-interactivenaps-inaps-editor-dialog-actions"),
		cancel = button(mw.msg("inaps-editor-cancel"));
	search.placeholder = mw.msg("inaps-editor-file-search");
	search.addEventListener("input", () => {
		clearTimeout(search.timer);
		search.timer = setTimeout(() => {
			status.textContent = "";
			searchFiles(api, search.value).then(
				names => {
					results.replaceChildren();
					if (!names.length) {
						results.appendChild(
							element(
								"p",
								null,
								mw.msg("inaps-editor-file-no-results")
							)
						);
						return;
					}
					names.forEach(name => {
						const row = button(
							name,
							"ext-interactivenaps-inaps-editor-filepicker-entry"
						);
						row.addEventListener("click", () => {
							dialog.close();
							onSelect(name);
						});
						results.appendChild(row);
					});
				},
				() => {
					status.textContent = mw.msg("inaps-editor-save-failed");
				}
			);
		}, 300);
	});
	uploadInput.type = "file";
	uploadInput.accept = ALLOWED_EXTENSIONS.map(
		extension => "." + extension
	).join(",");
	uploadInput.hidden = true;
	uploadLabel.addEventListener("click", () => uploadInput.click());
	uploadInput.addEventListener("change", () => {
		const file = uploadInput.files[ 0 ];
		if (!file) {
			return;
		}
		uploadLabel.disabled = true;
		status.textContent = "";
		uploadFile(
			api,
			file,
			name => {
				dialog.close();
				onSelect(name);
			},
			message => {
				uploadLabel.disabled = false;
				status.textContent = message;
			}
		);
	});
	cancel.addEventListener("click", () => dialog.close());
	actions.append(uploadLabel, cancel);
	dialog.append(heading, search, results, status, actions);
	dialog.addEventListener("close", () => dialog.remove());
	document.body.appendChild(dialog);
	dialog.showModal();
	search.focus();
}

module.exports = {
	findResult,
	normalizeFileName,
	pickFile,
	resolveImages,
	searchFiles,
	uploadFile,
	validateFileName
};
