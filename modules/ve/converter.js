// keep in sync with includes/InteractiveNaps/MapConverter.php
const CssColor = require('./CssColor.js');

function isEmpty( value ) {
	return value === null || value === undefined || value === false || value === '' || value === 0 || value === '0' ||
		( Array.isArray( value ) && value.length === 0 ) ||
		( typeof value === 'object' && Object.keys( value ).length === 0 );
}

function isNumeric( value ) {
	return ( typeof value === 'number' && isFinite( value ) ) ||
		( typeof value === 'string' && value.trim() !== '' && !isNaN( Number( value ) ) );
}

// same as sprintf( '%.14g' ) in php
function format14g( value ) {
	const number = Number( value );
	if ( number === 0 ) {
		return '0';
	}
	const absolute = Math.abs( number );
	let out;
	if ( absolute >= 1e14 || absolute < 1e-4 ) {
		out = absolute.toExponential( 13 ).replace( /\.?0+e/, 'e' );
	} else {
		out = String( parseFloat( number.toPrecision( 14 ) ) );
	}
	return number < 0 ? '-' + out : out;
}

function idKey( id ) {
	return isNumeric( id ) ? 'n:' + format14g( id ) : 's:' + id;
}

function base64UrlEncode( value ) {
	const bytes = new TextEncoder().encode( value );
	let binary = '';
	for ( const byte of bytes ) {
		binary += String.fromCharCode( byte );
	}
	return btoa( binary ).replace( /\+/g, '-' ).replace( /\//g, '_' ).replace( /=+$/, '' );
}

function categoryKey( id ) {
	return 'cat_' + base64UrlEncode( idKey( id ) );
}

function cleanFileName( name ) {
	name = name.trim();
	return name.toLowerCase().startsWith( 'file:' ) ? name.slice( 5 ) : name;
}

function buildGroup( category, markerProgress ) {
	const color = CssColor.normalize( category.color );
	const group = {
		name: category.name,
		size: 30
	};
	if ( !isEmpty( category.icon ) ) {
		group.icon = cleanFileName( category.icon );
		group._inapsPinColor = color;
	} else {
		group.pinColor = color;
	}
	if ( !isEmpty( category.symbol ) ) {
		group.pinSymbol = category.symbol;
		group.pinSymbolColor = CssColor.normalize( category.symbolColor );
	}
	if ( markerProgress ) {
		group.isCollectible = 'individual';
	}
	return group;
}

function convert( fandomData ) {
	const order = fandomData.coordinateOrder ?? 'xy';
	let bounds = fandomData.mapBounds;
	if ( ( fandomData.origin ?? 'bottom-left' ) === 'bottom-left' ) {
		bounds = [ bounds[1], bounds[0] ];
	}

	const data = {
		crs: {
			order,
			topLeft: bounds[0],
			bottomRight: bounds[1]
		},
		background: cleanFileName( fandomData.mapImage ),
		groups: {},
		categories: {},
		markers: {},
		settings: {
			enableMarkerClustering: fandomData.useMarkerClustering ?? false
		}
	};

	const categories = ( fandomData.categories ?? [] ).map( ( category, index ) => ( {
		data: category,
		index,
		order: category.listId ?? index
	} ) );
	categories.sort( ( a, b ) => a.order - b.order || a.index - b.index );

	const categoryMap = {};
	for ( const item of categories ) {
		const category = item.data;
		const key = categoryKey( category.id );
		categoryMap[idKey( category.id )] = key;
		data.groups[key] = buildGroup( category, fandomData.markerProgress ?? false );
		data.markers[key] = [];
	}

	for ( const marker of fandomData.markers ?? [] ) {
		const key = categoryMap[idKey( marker.categoryId )];
		const position = marker.position;
		const converted = {
			id: marker.id,
			x: order === 'xy' ? position[0] : position[1],
			y: order === 'xy' ? position[1] : position[0],
			name: marker.popup.title
		};
		if ( !isEmpty( marker.popup.description ) ) {
			converted.description = marker.popup.description;
		}
		if ( !isEmpty( marker.popup.link?.url ) ) {
			converted.article = marker.popup.link.url + '|' + marker.popup.link.label;
		}
		if ( !isEmpty( marker.popup.image ) ) {
			converted.image = cleanFileName( marker.popup.image );
		}
		if ( !isEmpty( marker.icon ) ) {
			converted.icon = cleanFileName( marker.icon );
		}
		data.markers[key].push( converted );
	}

	return data;
}

module.exports = { buildGroup, categoryKey, cleanFileName, convert, idKey };
