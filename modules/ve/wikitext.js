const PREVIEW_DEBOUNCE_MS = 500;
const htmlCache = new Map();
const inflight = new Map();

function fetchPreview( api, text ) {
	if ( htmlCache.has( text ) ) {
		return Promise.resolve( htmlCache.get( text ) );
	}
	if ( inflight.has( text ) ) {
		return inflight.get( text );
	}
	const request = api.post( {
		action: 'parse',
		text,
		title: mw.config.get( 'wgPageName' ),
		contentmodel: 'wikitext',
		pst: true,
		prop: 'text',
		disablelimitreport: true,
		formatversion: 2
	} ).then( data => {
		const html = data.parse.text;
		htmlCache.set( text, html );
		inflight.delete( text );
		return html;
	}, () => {
		inflight.delete( text );
		throw new Error( mw.msg( 'inaps-editor-preview-error' ) );
	} );
	inflight.set( text, request );
	return request;
}

class WikitextPreview {
	constructor( api, element ) {
		this.api = api;
		this.element = element;
		this.timer = null;
	}

	update( text ) {
		clearTimeout( this.timer );
		if ( !text ) {
			this.element.hidden = true;
			return;
		}
		this.element.hidden = false;
		this.element.innerHTML = mw.msg( 'inaps-editor-preview-loading' );
		this.timer = setTimeout( () => {
			fetchPreview( this.api, text ).then( html => {
				this.element.innerHTML = html;
			}, error => {
				this.element.textContent = error.message;
			} );
		}, PREVIEW_DEBOUNCE_MS );
	}
}

module.exports = { WikitextPreview };
