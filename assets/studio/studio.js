/**
 * Looma partner portal — Design Studio for products (from the Looma Apparels website's "Design your Product" page).
 * The partner places their art / text on the real T-shirt photo; only the finished mock-ups are saved (by
 * partner/designs.php, through window.ptStudio). Prices, quotes and WhatsApp sending of the website are left out.
 *
 *
 * Coordinates: product photos are 600 × 680 "photo px". Each print position
 * (front, back) has a zone {cx, cy, w, h, rot} on the photo.
 * Layers are stored in INCHES relative to their zone's centre, so designs keep
 * their real size and place when the customer switches t-shirt.
 * The print is rendered by multiplying the artwork with a shading map made
 * from the photo, so fabric folds show through like a real print.
 */
( function () {
	'use strict';

	var root = document.querySelector( '[data-studio]' );
	if ( ! root ) { return; }

	var CFG = JSON.parse( root.getAttribute( 'data-cfg' ) || '{}' );
	if ( ! CFG.products || ! CFG.products.length ) { return; }
	var PPI = CFG.ppi;
	var PW = 600, PH = 680, RS = 2;
	var KEY = 'looma_design_v1';
	var POS = [ 'front', 'back', 'left', 'right' ];
	var POS_LABEL = { front: 'Front', back: 'Back', left: 'Left sleeve', right: 'Right sleeve' };
	var SLEEVE_ZOOM = 2.5;
	var TEXT_COLOURS = [ '#111111', '#ffffff', '#c8322a', '#e8542b', '#f2b705', '#1f8a4c', '#0a3e8c', '#684ba2', '#8a8f98', '#d4af37' ];
	var PRESETS = {
		// Places only — the size comes from the print size (Pocket … A2). [ label, dx (in), top gap (in) or null = centred, size it sets ]
		front: [ [ 'Left chest', 4.2, 1.6, 'Logo' ], [ 'Centre chest', 0, 1.5 ] ],
		back: [ [ 'Below collar', 0, 0.5, 'Logo' ], [ 'Upper back', 0, 1.2 ] ],
		left: [ [ 'Centre', 0, null ] ],
		right: [ [ 'Centre', 0, null ] ]
	};

	/* ---------- helpers ---------- */
	function $( s, c ) { return ( c || root ).querySelector( s ); }
	function $$( s, c ) { return Array.prototype.slice.call( ( c || root ).querySelectorAll( s ) ); }
	function rupee( n ) { return '₹' + Math.round( n ).toLocaleString( 'en-IN' ); }
	function esc( s ) { return String( s ).replace( /[&<>"']/g, function ( c ) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[ c ]; } ); }
	function uid() { return Math.random().toString( 36 ).slice( 2, 9 ); }
	function rad( d ) { return d * Math.PI / 180; }
	function clamp( v, a, b ) { return Math.max( a, Math.min( b, v ) ); }
	function inch( v ) { return ( Math.round( v * 10 ) / 10 ).toFixed( 1 ); }
	function lum( hex ) {
		hex = hex.replace( '#', '' );
		return ( 0.2126 * parseInt( hex.substr( 0, 2 ), 16 ) + 0.7152 * parseInt( hex.substr( 2, 2 ), 16 ) + 0.0722 * parseInt( hex.substr( 4, 2 ), 16 ) ) / 255;
	}
	function toast( msg ) {
		var t = document.querySelector( '[data-toast]' );
		if ( ! t ) { return; }
		t.textContent = msg; t.hidden = false;
		clearTimeout( toast.t ); toast.t = setTimeout( function () { t.hidden = true; }, 3500 );
	}
	function product( id ) {
		for ( var i = 0; i < CFG.products.length; i++ ) { if ( CFG.products[ i ].id === id ) { return CFG.products[ i ]; } }
		return CFG.products[ 0 ];
	}
	function colour( p, name ) {
		for ( var i = 0; i < p.colours.length; i++ ) { if ( p.colours[ i ].name === name ) { return p.colours[ i ]; } }
		return p.colours[ 0 ];
	}
	function zone( pos, p ) {
		var z = ( p || product( state.product ) ).zones[ pos ];
		return { cx: z[ 0 ], cy: z[ 1 ], w: z[ 2 ], h: z[ 3 ], rot: z[ 4 ], wi: z[ 2 ] / PPI, hi: z[ 3 ] / PPI };
	}
	function tier( prices, q ) {
		var v = prices[ 0 ].price;
		prices.forEach( function ( t ) { if ( q >= t.min ) { v = t.price; } } );
		return v;
	}
	function activePos() { return state.view; }

	/* ---------- state ---------- */
	var assets = {}; // id -> { img, w, h, name, mime, file, clean, src }
	var state = {
		product: CFG.products[ 0 ].id, colour: CFG.products[ 0 ].display, view: 'front',
		layers: [], method: { front: 'dtf', back: 'dtf', left: 'dtf', right: 'dtf' },
		stitches: {}, sizes: {}, label: true,
		items: [] // saved products of this order (the editor holds one more, the product being designed)
	};
	var thumbs = {}; // saved product id -> small mockup picture
	CFG.sizes.forEach( function ( s ) { state.sizes[ s ] = s === 'M' ? 1 : 0; } );
	var sel = null; // selected layer id
	var history = [], future = [];

	/* ---------- photos & shading maps ---------- */
	var photos = {}; // url -> { img, shade, ready }
	function photo( url ) {
		if ( photos[ url ] ) { return photos[ url ]; }
		var rec = { img: new Image(), shade: null, ready: false }, src = new Image(), tint = ( url.match( /#tint=([0-9a-f]{6})$/i ) || [] )[ 1 ];
		photos[ url ] = rec;
		src.onload = function () { rec.img = tint ? recolour( src, '#' + tint ) : src; rec.shade = shadingMap( rec.img ); rec.ready = true; render(); };
		src.src = url.replace( /#tint=.*$/, '' );
		return rec;
	}
	// A colour without its own photo: the T-shirt of another photo, recoloured. The white background is found from
	// the edges (so a white shirt stays separate), the fabric keeps its folds and texture as light / shade on the new colour.
	function recolour( img, hex ) {
		var w = img.naturalWidth, h = img.naturalHeight, c = document.createElement( 'canvas' ); c.width = w; c.height = h;
		var x = c.getContext( '2d' ); x.drawImage( img, 0, 0 );
		var im; try { im = x.getImageData( 0, 0, w, h ); } catch ( e ) { return img; }
		var d = im.data, n = w * h, bg = new Uint8Array( n ), stack = new Int32Array( n ), sp = 0, i, p;
		var white = function ( j ) { var q = j * 4; return Math.min( d[ q ], d[ q + 1 ], d[ q + 2 ] ) > 246; };
		var push = function ( j ) { if ( ! bg[ j ] && white( j ) ) { bg[ j ] = 1; stack[ sp++ ] = j; } };
		for ( i = 0; i < w; i++ ) { push( i ); push( ( h - 1 ) * w + i ); }
		for ( i = 0; i < h; i++ ) { push( i * w ); push( i * w + w - 1 ); }
		while ( sp ) {
			var j = stack[ --sp ], xx = j % w, yy = ( j - xx ) / w;
			if ( xx > 0 ) { push( j - 1 ); } if ( xx < w - 1 ) { push( j + 1 ); }
			if ( yy > 0 ) { push( j - w ); } if ( yy < h - 1 ) { push( j + w ); }
		}
		// typical brightness of the fabric (chest area)
		var Ls = [];
		for ( var yy2 = Math.round( h * 0.35 ); yy2 < h * 0.65; yy2 += 6 ) { for ( var xx2 = Math.round( w * 0.35 ); xx2 < w * 0.65; xx2 += 6 ) { p = ( yy2 * w + xx2 ) * 4; Ls.push( d[ p ] * 0.299 + d[ p + 1 ] * 0.587 + d[ p + 2 ] * 0.114 ); } }
		Ls.sort( function ( a, b ) { return a - b; } );
		var Lb = Math.max( 8, Ls[ Ls.length >> 1 ] || 128 ), k = Lb < 70 ? 0.45 : 1; // dark photos: soften the shading
		var t = hexRgb( hex );
		// distance (in px, up to 3) from the background: the outline band, where photo pixels are part shirt, part white
		var dist = new Uint8Array( n ), r;
		for ( r = 1; r <= 3; r++ ) {
			for ( i = 0; i < n; i++ ) {
				if ( bg[ i ] || dist[ i ] ) { continue; }
				var xi = i % w, near = function ( j ) { return bg[ j ] || dist[ j ] === r - 1 && dist[ j ] > 0; };
				if ( ( xi > 0 && near( i - 1 ) ) || ( xi < w - 1 && near( i + 1 ) ) || ( i >= w && near( i - w ) ) || ( i < n - w && near( i + w ) ) ) { dist[ i ] = r; }
			}
		}
		for ( i = 0, p = 0; i < n; i++, p += 4 ) {
			if ( bg[ i ] ) { continue; }
			var L = d[ p ] * 0.299 + d[ p + 1 ] * 0.587 + d[ p + 2 ] * 0.114, ch, v;
			if ( dist[ i ] ) {
				// outline: how much of the pixel is shirt (darker than white = more shirt), in the plain new colour
				var a = Math.max( 0, Math.min( 1, ( 255 - L ) / Math.max( 1, 255 - Lb ) ) );
				for ( ch = 0; ch < 3; ch++ ) { d[ p + ch ] = Math.round( 255 * ( 1 - a ) + t[ ch ] * Math.min( 1, 1 + k * ( L / Lb - 1 ) ) * a ); }
				continue;
			}
			var s = Math.max( 0, Math.min( 1.7, 1 + k * ( L / Lb - 1 ) ) );
			for ( ch = 0; ch < 3; ch++ ) { v = Math.min( 255, t[ ch ] * s ); d[ p + ch ] = Math.round( v ); }
		}
		x.putImageData( im, 0, 0 );
		return c;
	}
	// Grey map ≈ 1 on flat fabric, darker in folds/shadows. Multiplied into the print.
	function shadingMap( img ) {
		var c = document.createElement( 'canvas' ); c.width = PW; c.height = PH;
		var x = c.getContext( '2d' ); x.drawImage( img, 0, 0, PW, PH );
		var src = x.getImageData( 0, 0, PW, PH );
		var s = document.createElement( 'canvas' ); s.width = 24; s.height = 27;
		var sx = s.getContext( '2d' ); sx.imageSmoothingQuality = 'high'; sx.drawImage( img, 0, 0, 24, 27 );
		var b = document.createElement( 'canvas' ); b.width = PW; b.height = PH;
		var bx = b.getContext( '2d' ); bx.imageSmoothingQuality = 'high'; bx.drawImage( s, 0, 0, PW, PH );
		var blur = bx.getImageData( 0, 0, PW, PH ).data, d = src.data;
		var mid = 0, n = 0;
		for ( var yy = 250; yy < 450; yy += 4 ) { for ( var xx = 220; xx < 380; xx += 4 ) { var k = ( yy * PW + xx ) * 4; mid += d[ k ] * 0.3 + d[ k + 1 ] * 0.59 + d[ k + 2 ] * 0.11; n++; } }
		mid /= n;
		var strength = mid > 110 ? 0.9 : ( mid > 60 ? 0.7 : 0.5 );
		for ( var i = 0; i < d.length; i += 4 ) {
			var L = d[ i ] * 0.3 + d[ i + 1 ] * 0.59 + d[ i + 2 ] * 0.11;
			var B = blur[ i ] * 0.3 + blur[ i + 1 ] * 0.59 + blur[ i + 2 ] * 0.11;
			var v = Math.min( 1, ( L + 6 ) / ( B * 1.04 + 6 ) );
			v = 1 - strength * ( 1 - v );
			d[ i ] = d[ i + 1 ] = d[ i + 2 ] = Math.round( v * 255 ); d[ i + 3 ] = 255;
		}
		x.putImageData( src, 0, 0 );
		return c;
	}

	/* ---------- layer geometry ---------- */
	function aspect( l ) {
		var s = source( l );
		return s ? s.height / s.width : 1;
	}
	function geo( l, p ) {
		var z = zone( l.pos, p ), r = rad( z.rot );
		var px = l.dx * PPI, py = l.dy * PPI;
		return {
			x: z.cx + px * Math.cos( r ) - py * Math.sin( r ),
			y: z.cy + px * Math.sin( r ) + py * Math.cos( r ),
			w: l.w * PPI, h: l.w * aspect( l ) * PPI,
			a: rad( z.rot + l.rot ), z: z
		};
	}
	// Where the visible ink sits inside a source canvas, as fractions of its size, plus how much of it is
	// covered. Transparent margins (PNG padding, space around text) are not printed, so they are not priced.
	function inkOf( c ) {
		if ( c._ink ) { return c._ink; }
		var full = { u0: 0, v0: 0, u1: 1, v1: 1, fill: 1 };
		var k = Math.min( 1, 320 / Math.max( c.width, c.height ) ), w = Math.max( 1, Math.round( c.width * k ) ), h = Math.max( 1, Math.round( c.height * k ) );
		var t = document.createElement( 'canvas' ); t.width = w; t.height = h;
		var x = t.getContext( '2d' ), d;
		x.drawImage( c, 0, 0, w, h );
		try { d = x.getImageData( 0, 0, w, h ).data; } catch ( e ) { return ( c._ink = full ); }
		var u0 = w, v0 = h, u1 = -1, v1 = -1, n = 0;
		for ( var yy = 0; yy < h; yy++ ) {
			for ( var xx = 0; xx < w; xx++ ) {
				if ( d[ ( yy * w + xx ) * 4 + 3 ] > 24 ) { n++; if ( xx < u0 ) { u0 = xx; } if ( xx > u1 ) { u1 = xx; } if ( yy < v0 ) { v0 = yy; } if ( yy > v1 ) { v1 = yy; } }
			}
		}
		c._ink = u1 < 0 ? { u0: 0, v0: 0, u1: 0, v1: 0, fill: 0 } : { u0: u0 / w, v0: v0 / h, u1: ( u1 + 1 ) / w, v1: ( v1 + 1 ) / h, fill: n / ( w * h ) };
		return c._ink;
	}
	// Printed box of one layer, in inches on the zone axes, and its inked area in square inches.
	function layerBox( l ) {
		var src = source( l ), ink = src ? inkOf( src ) : { u0: 0, v0: 0, u1: 1, v1: 1, fill: 1 };
		var W = l.w, H = l.w * aspect( l ), r = rad( l.rot );
		var u0 = l.flip ? 1 - ink.u1 : ink.u0, u1 = l.flip ? 1 - ink.u0 : ink.u1;
		var xs = [ ( u0 - 0.5 ) * W, ( u1 - 0.5 ) * W ], ys = [ ( ink.v0 - 0.5 ) * H, ( ink.v1 - 0.5 ) * H ];
		var minX = 1e9, minY = 1e9, maxX = -1e9, maxY = -1e9;
		[ [ xs[ 0 ], ys[ 0 ] ], [ xs[ 1 ], ys[ 0 ] ], [ xs[ 1 ], ys[ 1 ] ], [ xs[ 0 ], ys[ 1 ] ] ].forEach( function ( c ) {
			var x = l.dx + c[ 0 ] * Math.cos( r ) - c[ 1 ] * Math.sin( r );
			var y = l.dy + c[ 0 ] * Math.sin( r ) + c[ 1 ] * Math.cos( r );
			minX = Math.min( minX, x ); maxX = Math.max( maxX, x ); minY = Math.min( minY, y ); maxY = Math.max( maxY, y );
		} );
		return { x0: minX, y0: minY, x1: maxX, y1: maxY, w: maxX - minX, h: maxY - minY, ink: ink.fill * W * H };
	}
	function unite( a, b ) {
		var x0 = Math.min( a.x0, b.x0 ), y0 = Math.min( a.y0, b.y0 ), x1 = Math.max( a.x1, b.x1 ), y1 = Math.max( a.y1, b.y1 );
		return { x0: x0, y0: y0, x1: x1, y1: y1, w: x1 - x0, h: y1 - y0, ink: a.ink + b.ink, ids: ( a.ids || [] ).concat( b.ids || [] ) };
	}
	// Artwork that sits apart (e.g. a chest logo and a centre print) is cut as separate DTF pieces, so each
	// piece is priced on its own size. Pieces closer than GAP inches print as one.
	var GAP = 0.5;
	function pieces( pos ) {
		var g = state.layers.filter( function ( l ) { return l.pos === pos; } ).map( function ( l ) { var b = layerBox( l ); b.ids = [ l.id ]; return b; } ).filter( function ( b ) { return b.w > 0.01 && b.h > 0.01; } );
		var merged = true;
		while ( merged ) {
			merged = false;
			for ( var i = 0; i < g.length && ! merged; i++ ) {
				for ( var j = i + 1; j < g.length; j++ ) {
					var a = g[ i ], b = g[ j ];
					if ( a.x0 - GAP < b.x1 && b.x0 - GAP < a.x1 && a.y0 - GAP < b.y1 && b.y0 - GAP < a.y1 ) { g[ i ] = unite( a, b ); g.splice( j, 1 ); merged = true; break; }
				}
			}
		}
		return g.sort( function ( a, b ) { return a.w * a.h - b.w * b.h; } );
	}
	// Overall box of a position's printed artwork, in inches on the zone axes.
	function bbox( pos ) {
		var g = pieces( pos );
		return g.length ? g.reduce( unite ) : null;
	}
	// The designs of a side biggest first, at most two: the main design and a second one (any more go with the second)
	function ranked( pos ) {
		var g = pieces( pos ).slice().reverse();
		return g.length > 2 ? [ g[ 0 ], g.slice( 1 ).reduce( unite ) ] : g;
	}
	/* ---------- embroidery hoop: one design is at most 10 × 10 in ---------- */
	var EMB_MAX = 10;
	var reduceMotion = window.matchMedia && window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches;
	// Widest a layer may get on an embroidered side before its printed part passes 10 in either way.
	function embLimitW( l ) {
		if ( state.method[ l.pos ] !== 'emb' ) { return Infinity; }
		var b = layerBox( l ), m = Math.max( b.w, b.h );
		return m > 0 ? l.w * EMB_MAX / m : Infinity;
	}
	// Soft boundary: past the limit the design follows less and less (rubber band), like iOS.
	function rubberband( over, dim ) { var c = 0.55; return ( over * dim * c ) / ( dim + c * Math.abs( over ) ); }
	// Where each oversized embroidered design has to go: scaled about its own centre to fit the hoop.
	function embTargets() {
		var out = [];
		POS.forEach( function ( pos ) {
			if ( state.method[ pos ] !== 'emb' ) { return; }
			pieces( pos ).forEach( function ( pc ) {
				var m = Math.max( pc.w, pc.h );
				if ( m <= EMB_MAX + 0.01 ) { return; }
				var k = EMB_MAX / m * 0.998, cx = ( pc.x0 + pc.x1 ) / 2, cy = ( pc.y0 + pc.y1 ) / 2;
				state.layers.forEach( function ( l ) {
					if ( pc.ids.indexOf( l.id ) < 0 ) { return; }
					out.push( { l: l, w: l.w * k, dx: cx + ( l.dx - cx ) * k, dy: cy + ( l.dy - cy ) * k } );
				} );
			} );
		} );
		return out;
	}
	// Critically damped spring (damping 1.0, response 0.35 s): starts from the current on-screen values,
	// never overshoots, and stops the moment the customer grabs the design again.
	var springRun = 0;
	function springTo( targets, done ) {
		var run = ++springRun, omega = 2 * Math.PI / 0.35, last = performance.now();
		var st = targets.map( function ( t ) { return { t: t, v: { w: 0, dx: 0, dy: 0 } }; } );
		var finish = function () { st.forEach( function ( s ) { s.t.l.w = s.t.w; s.t.l.dx = s.t.dx; s.t.l.dy = s.t.dy; } ); done(); };
		if ( reduceMotion ) { finish(); return; }
		( function step( now ) {
			if ( run !== springRun ) { return; } // interrupted
			var dt = Math.min( 0.032, Math.max( 0, ( now - last ) / 1000 ) ), settled = true; last = now;
			st.forEach( function ( s ) {
				[ 'w', 'dx', 'dy' ].forEach( function ( k ) {
					var x = s.t.l[ k ] - s.t[ k ];
					s.v[ k ] += ( -omega * omega * x - 2 * omega * s.v[ k ] ) * dt;
					s.t.l[ k ] += s.v[ k ] * dt;
					if ( Math.abs( s.t.l[ k ] - s.t[ k ] ) > 0.003 || Math.abs( s.v[ k ] ) > 0.02 ) { settled = false; }
				} );
			} );
			update( false );
			if ( settled ) { finish(); } else { requestAnimationFrame( step ); }
		} )( last );
	}
	function stopSpring() { springRun++; }

	function overflow( pos ) {
		var b = bbox( pos ), z = zone( pos );
		return b && ( b.x0 < -z.wi / 2 - 0.05 || b.x1 > z.wi / 2 + 0.05 || b.y0 < -z.hi / 2 - 0.05 || b.y1 > z.hi / 2 + 0.05 );
	}

	/* ---------- artwork sources ---------- */
	var textCache = {};
	function source( l ) {
		if ( l.kind === 'text' ) { return textCanvas( l ); }
		var a = assets[ l.asset ];
		if ( ! a ) { return null; }
		var bg = bgOf( l );
		return bg ? keyedCanvas( a, bg ) : a.img;
	}
	/* ---------- text ---------- */
	// l.t: text, font ('weight|Family'), colour, outline ('none'|hex), case, bold, italic, align, ls (letter spacing, % of size),
	// lh (line spacing, %), ow (outline thickness, % of size), hollow, curve (degrees, + arch / − smile), grad (2nd colour)
	var TX_DEF = { 'case': 'none', bold: false, italic: false, align: 'center', ls: 0, lh: 105, ow: 7, hollow: false, curve: 0, grad: '' };
	function tx( t ) {
		var o = {}, k;
		for ( k in TX_DEF ) { o[ k ] = TX_DEF[ k ]; }
		for ( k in t ) { if ( t[ k ] !== undefined && t[ k ] !== null ) { o[ k ] = t[ k ]; } }
		if ( t.lh === undefined && /Allura|Script|Vibes|Sacramento/.test( o.font ) ) { o.lh = 115; }
		delete o.shadow; delete o.sc; // shadows cannot be printed with DTF or embroidery (older drafts may still carry them)
		return o;
	}
	function applyCase( s, c ) {
		if ( c === 'upper' ) { return s.toUpperCase(); }
		if ( c === 'lower' ) { return s.toLowerCase(); }
		if ( c === 'title' ) { return s.toLowerCase().replace( /(^|[\s\-'"(])(\S)/g, function ( m, a, b ) { return a + b.toUpperCase(); } ); }
		return s;
	}
	var segmenter = window.Intl && Intl.Segmenter ? new Intl.Segmenter( undefined, { granularity: 'grapheme' } ) : null;
	function graphemes( s ) { return segmenter ? Array.from( segmenter.segment( s ), function ( x ) { return x.segment; } ) : Array.from( s ); }
	function fontCss( t, size ) {
		var f = t.font.split( '|' ), w0 = parseInt( f[ 0 ], 10 ) || 400;
		return ( t.italic ? 'italic ' : '' ) + ( t.bold ? Math.max( 700, w0 ) : w0 ) + ' ' + size + 'px "' + f[ 1 ] + '", Arial, sans-serif';
	}
	// Draw the text on its own transparent canvas. size = font size in px (160 on screen; larger for print files).
	function drawText( t, size ) {
		var m = document.createElement( 'canvas' ).getContext( '2d' ), font = fontCss( t, size );
		m.font = font;
		var ls = t.ls / 100 * size, lh = t.lh / 100 * size, mt = m.measureText( 'HgÁy' );
		var asc = Math.max( mt.actualBoundingBoxAscent || 0, size * 0.78 ), desc = Math.max( mt.actualBoundingBoxDescent || 0, size * 0.22 );
		var canSpace = 'letterSpacing' in m;
		var lines = applyCase( t.text || ' ', t.case ).split( '\n' ).map( function ( s ) {
			var g = graphemes( s ), ws = g.map( function ( ch ) { return m.measureText( ch ).width; } );
			var w = ( ls && ! canSpace ) || t.curve ? ws.reduce( function ( a, b ) { return a + b; }, 0 ) + ls * Math.max( 0, g.length - 1 ) : m.measureText( s ).width + ls * Math.max( 0, g.length - 1 );
			return { s: s, g: g, ws: ws, w: w };
		} );
		var maxW = Math.max.apply( null, lines.map( function ( L ) { return L.w; } ) ) || size;
		var stroke = t.outline !== 'none' || t.hollow ? size * t.ow / 100 * ( t.hollow ? 1 : 2 ) : 0;
		var pad = size * 0.12 + stroke / 2;
		var glyphs = [], minX = 1e9, minY = 1e9, maxX = -1e9, maxY = -1e9;
		var grow = function ( x, y ) { minX = Math.min( minX, x ); maxX = Math.max( maxX, x ); minY = Math.min( minY, y ); maxY = Math.max( maxY, y ); };
		if ( t.curve ) {
			// Letters on an arc: + bends up (arch), − bends down (smile). The angle is how much of a circle the longest line covers.
			var a = Math.abs( t.curve ) * Math.PI / 180, up = t.curve > 0, R = Math.max( maxW / a, lines.length * lh + asc );
			lines.forEach( function ( L, i ) {
				var r = up ? R - i * lh : R + i * lh, th = -L.w / r / 2;
				L.g.forEach( function ( ch, j ) {
					var cw = L.ws[ j ], tc = th + cw / 2 / r;
					var x = r * Math.sin( tc ), y = up ? R - r * Math.cos( tc ) : -R + r * Math.cos( tc ), rot = up ? tc : -tc;
					glyphs.push( { ch: ch, x: x, y: y, rot: rot, w: cw } );
					[ [ -cw / 2, -asc ], [ cw / 2, -asc ], [ cw / 2, desc ], [ -cw / 2, desc ] ].forEach( function ( c ) {
						grow( x + c[ 0 ] * Math.cos( rot ) - c[ 1 ] * Math.sin( rot ), y + c[ 0 ] * Math.sin( rot ) + c[ 1 ] * Math.cos( rot ) );
					} );
					th += ( cw + ls ) / r;
				} );
			} );
		} else {
			lines.forEach( function ( L, i ) {
				var x0 = t.align === 'left' ? 0 : t.align === 'right' ? maxW - L.w : ( maxW - L.w ) / 2, y = i * lh;
				glyphs.push( { line: L, x: x0, y: y } );
				grow( 0, y - asc ); grow( maxW, y + desc );
			} );
		}
		var c = document.createElement( 'canvas' );
		var W = Math.ceil( maxX - minX + pad * 2 ), H = Math.ceil( maxY - minY + pad * 2 );
		var k = Math.min( 1, Math.sqrt( 16e6 / Math.max( 1, W * H ) ) ); // keep within what phones can draw
		c.width = Math.max( 1, Math.round( W * k ) ); c.height = Math.max( 1, Math.round( H * k ) );
		var x = c.getContext( '2d' );
		x.scale( k, k ); x.translate( pad - minX, pad - minY );
		x.font = font; x.lineJoin = 'round'; x.miterLimit = 2; x.textBaseline = 'alphabetic';
		if ( canSpace ) { x.letterSpacing = '0px'; }
		var fill = t.colour;
		if ( t.grad ) { fill = x.createLinearGradient( 0, minY, 0, maxY ); fill.addColorStop( 0, t.colour ); fill.addColorStop( 1, t.grad ); }
		var outline = t.outline !== 'none' ? t.outline : t.colour;
		function run( mode, dx, dy ) {
			glyphs.forEach( function ( G ) {
				if ( G.line ) {
					var L = G.line;
					if ( ! ls || canSpace ) {
						if ( canSpace ) { x.letterSpacing = ls + 'px'; }
						x.textAlign = 'left';
						if ( mode === 'stroke' ) { x.strokeText( L.s, G.x + dx, G.y + dy ); } else { x.fillText( L.s, G.x + dx, G.y + dy ); }
						if ( canSpace ) { x.letterSpacing = '0px'; }
					} else {
						var cx = G.x;
						L.g.forEach( function ( ch, j ) {
							if ( mode === 'stroke' ) { x.strokeText( ch, cx + dx, G.y + dy ); } else { x.fillText( ch, cx + dx, G.y + dy ); }
							cx += L.ws[ j ] + ls;
						} );
					}
					return;
				}
				x.save(); x.translate( G.x + dx, G.y + dy ); x.rotate( G.rot ); x.textAlign = 'center';
				if ( mode === 'stroke' ) { x.strokeText( G.ch, 0, 0 ); } else { x.fillText( G.ch, 0, 0 ); }
				x.restore();
			} );
		}
		// outline, then fill on top
		if ( stroke ) { x.strokeStyle = t.hollow && t.grad && t.outline === 'none' ? fill : outline; x.lineWidth = stroke; run( 'stroke', 0, 0 ); }
		if ( ! t.hollow ) { x.fillStyle = fill; run( 'fill', 0, 0 ); }
		return c;
	}
	function textCanvas( l, size ) {
		var t = tx( l.t ), key = JSON.stringify( t );
		ensureFont( t );
		if ( size ) { return drawText( t, size ); }
		if ( ! textCache[ key ] ) {
			var ks = Object.keys( textCache ); if ( ks.length > 60 ) { textCache = {}; }
			textCache[ key ] = drawText( t, 160 );
		}
		return textCache[ key ];
	}
	// Print-resolution text: 300 dots per inch at its size on the shirt (at least 3000 px wide).
	function textPrintCanvas( l ) {
		var base = textCanvas( l ), target = Math.max( 3000, l.w * 300 );
		return drawText( tx( l.t ), Math.min( 2400, 160 * target / base.width ) );
	}

	/* ---------- background removal ---------- */
	// l.bg = { keys: [ '#rrggbb', … ] colours to remove, tol: strength 1–60, edge: only areas touching the image border }
	function bgOf( l ) {
		if ( l.white && ! l.bg ) { l.bg = { keys: [ '#ffffff' ], tol: 14, edge: false }; } // drafts from older versions
		delete l.white;
		return l.bg && l.bg.keys.length ? l.bg : null;
	}
	function newBg( keys ) { return { keys: keys || [], tol: 14, edge: true }; }
	function hexRgb( h ) { return [ parseInt( h.substr( 1, 2 ), 16 ), parseInt( h.substr( 3, 2 ), 16 ), parseInt( h.substr( 5, 2 ), 16 ) ]; }
	function rgbHex( r, g, b ) { return '#' + [ r, g, b ].map( function ( v ) { return ( '0' + Math.round( v ).toString( 16 ) ).slice( -2 ); } ).join( '' ); }
	function colourDist( a, b ) { var x = hexRgb( a ), y = hexRgb( b ); return Math.sqrt( ( x[ 0 ] - y[ 0 ] ) * ( x[ 0 ] - y[ 0 ] ) + ( x[ 1 ] - y[ 1 ] ) * ( x[ 1 ] - y[ 1 ] ) + ( x[ 2 ] - y[ 2 ] ) * ( x[ 2 ] - y[ 2 ] ) ); }
	// Make the picked colours transparent in RGBA pixel data (in place), with a soft edge so cut-outs are not jagged.
	function keyOut( d, w, h, bg ) {
		var keys = bg.keys.map( hexRgb ), d0 = bg.tol * 3.2, band = 8 + bg.tol * 1.2, n = w * h;
		var lo = d0 * d0, hi = ( d0 + band ) * ( d0 + band ), f = new Uint8Array( n ), i, p; // f: 0 = remove … 255 = keep
		for ( i = 0, p = 0; i < n; i++, p += 4 ) {
			if ( d[ p + 3 ] === 0 ) { continue; }
			var best = 1e9;
			for ( var k = 0; k < keys.length; k++ ) {
				var dr = d[ p ] - keys[ k ][ 0 ], dg = d[ p + 1 ] - keys[ k ][ 1 ], db = d[ p + 2 ] - keys[ k ][ 2 ], dd = dr * dr + dg * dg + db * db;
				if ( dd < best ) { best = dd; }
			}
			f[ i ] = best <= lo ? 0 : best >= hi ? 255 : Math.round( ( Math.sqrt( best ) - d0 ) / band * 255 );
		}
		if ( bg.edge ) {
			// Remove only what is connected to the border, so the same colour inside the design stays.
			var seen = new Uint8Array( n ), stack = new Int32Array( n ), sp = 0, x, y;
			var push = function ( j ) { if ( ! seen[ j ] && f[ j ] < 255 ) { seen[ j ] = 1; stack[ sp++ ] = j; } };
			for ( x = 0; x < w; x++ ) { push( x ); push( ( h - 1 ) * w + x ); }
			for ( y = 0; y < h; y++ ) { push( y * w ); push( y * w + w - 1 ); }
			while ( sp ) {
				i = stack[ --sp ];
				if ( f[ i ] > 128 ) { continue; } // soft edge pixels are removed but do not spread further
				x = i % w; y = ( i - x ) / w;
				if ( x > 0 ) { push( i - 1 ); } if ( x < w - 1 ) { push( i + 1 ); }
				if ( y > 0 ) { push( i - w ); } if ( y < h - 1 ) { push( i + w ); }
			}
			for ( i = 0; i < n; i++ ) { if ( ! seen[ i ] ) { f[ i ] = 255; } }
		}
		for ( i = 0, p = 3; i < n; i++, p += 4 ) { if ( f[ i ] < 255 ) { d[ p ] = Math.round( d[ p ] * f[ i ] / 255 ); } }
	}
	function keyCanvas( src, w, h, bg ) {
		var c = document.createElement( 'canvas' ); c.width = w; c.height = h;
		var x = c.getContext( '2d' ); x.drawImage( src, 0, 0, w, h );
		var im = x.getImageData( 0, 0, w, h ); keyOut( im.data, w, h, bg ); x.putImageData( im, 0, 0 );
		return c;
	}
	// Screen-size result, cached per asset for the last few settings.
	function keyedCanvas( a, bg ) {
		var key = JSON.stringify( bg );
		a.keyed = a.keyed || {};
		if ( ! a.keyed[ key ] ) {
			var ks = Object.keys( a.keyed ); if ( ks.length > 3 ) { delete a.keyed[ ks[ 0 ] ]; }
			a.keyed[ key ] = keyCanvas( a.img, a.img.width, a.img.height, bg );
		}
		return a.keyed[ key ];
	}
	// The artwork at the resolution it was uploaded (SVG at 4000 px), capped so phones can handle it.
	function fullSource( a ) {
		var MAXPX = 16e6;
		return new Promise( function ( resolve ) {
			var fit = function ( img, w, h ) { var k = Math.min( 1, Math.sqrt( MAXPX / ( w * h ) ) ); return rasterise( img, Math.round( w * k ), Math.round( h * k ), 1e9 ); };
			if ( a.pdfFull ) { resolve( a.pdfFull ); return; }
			if ( a.svgImg ) { var sc = 4000 / Math.max( a.svgImg.naturalWidth || a.w, a.svgImg.naturalHeight || a.h ); resolve( fit( a.svgImg, Math.round( ( a.svgImg.naturalWidth || a.w ) * sc ), Math.round( ( a.svgImg.naturalHeight || a.h ) * sc ) ) ); return; }
			if ( ! a.file ) { resolve( a.img ); return; }
			var img = new Image(), url = URL.createObjectURL( a.file );
			img.onload = function () { URL.revokeObjectURL( url ); resolve( fit( img, img.naturalWidth, img.naturalHeight ) ); };
			img.onerror = function () { resolve( a.img ); };
			img.src = url;
		} );
	}
	function fullKeyed( a, bg ) {
		return fullSource( a ).then( function ( src ) { return keyCanvas( src, src.width, src.height, bg ); } );
	}
	// Colours along the image border that look like a background (up to 3 distinct ones).
	function borderColours( a ) {
		var c = a.img, x = c.getContext( '2d' ), w = c.width, h = c.height, out = [], d;
		try { d = x.getImageData( 0, 0, w, h ).data; } catch ( e ) { return out; }
		var steps = 24, pts = [];
		for ( var s2 = 0; s2 <= steps; s2++ ) {
			var t = s2 / steps;
			pts.push( [ t * ( w - 1 ), 1 ], [ t * ( w - 1 ), h - 2 ], [ 1, t * ( h - 1 ) ], [ w - 2, t * ( h - 1 ) ] );
		}
		var counts = [];
		pts.forEach( function ( pt ) {
			var p = ( Math.round( pt[ 1 ] ) * w + Math.round( pt[ 0 ] ) ) * 4;
			if ( d[ p + 3 ] < 200 ) { return; }
			var hex = rgbHex( d[ p ], d[ p + 1 ], d[ p + 2 ] ), hit = null;
			counts.forEach( function ( c2 ) { if ( ! hit && colourDist( c2.hex, hex ) < 40 ) { hit = c2; } } );
			if ( hit ) { hit.n++; } else { counts.push( { hex: hex, n: 1 } ); }
		} );
		counts.sort( function ( a2, b2 ) { return b2.n - a2.n; } );
		counts.forEach( function ( c2 ) { if ( out.length < 3 && c2.n >= pts.length * 0.15 ) { out.push( c2.hex ); } } );
		return out;
	}
	// Average colour of the original artwork around (u, v) in 0–1 image coordinates.
	function sampleColour( a, u, v ) {
		var c = a.img, x = c.getContext( '2d' ), px = Math.round( u * ( c.width - 1 ) ), py = Math.round( v * ( c.height - 1 ) );
		var x0 = Math.max( 0, px - 1 ), y0 = Math.max( 0, py - 1 ), w = Math.min( 3, c.width - x0 ), h = Math.min( 3, c.height - y0 );
		var d = x.getImageData( x0, y0, w, h ).data, r = 0, g = 0, b = 0, n = 0;
		for ( var i = 0; i < d.length; i += 4 ) { if ( d[ i + 3 ] > 0 ) { r += d[ i ]; g += d[ i + 1 ]; b += d[ i + 2 ]; n++; } }
		return n ? rgbHex( r / n, g / n, b / n ) : null;
	}
	function addKeys( l, list ) {
		var bg = l.bg && l.bg.keys ? l.bg : ( l.bg = newBg() ), added = 0;
		list.forEach( function ( hex ) {
			if ( hex && ! bg.keys.some( function ( k ) { return colourDist( k, hex ) < 18; } ) ) { bg.keys.push( hex ); added++; }
		} );
		return added;
	}

	/* ---------- rendering ---------- */
	var stage = $( '[data-stage]' ), canvas = $( '[data-canvas]' ), ctx = canvas.getContext( '2d' );
	var cam = { s: 1, tx: 0, ty: 0 }, cssW = 0, cssH = 0, dpr = 1;
	var printCv = document.createElement( 'canvas' ), shadeCv = document.createElement( 'canvas' );
	printCv.width = shadeCv.width = PW * RS; printCv.height = shadeCv.height = PH * RS;

	function photoUrl( view ) {
		var c = colour( product( state.product ), state.colour );
		return view === 'back' ? c.back : c.front;
	}
	function camera( view, w, h ) {
		var s = w / PW;
		if ( view === 'left' || view === 'right' ) {
			var z = zone( view ); s *= SLEEVE_ZOOM;
			return { s: s, tx: clamp( w / 2 - z.cx * s, w - PW * s, 0 ), ty: clamp( h / 2 - z.cy * s, h - PH * s, 0 ) };
		}
		return { s: s, tx: 0, ty: 0 };
	}
	// The back photo shows the back print; the front photo (and the sleeve close-ups made from it) show the front and both sleeves.
	function positionsIn( view ) { return view === 'back' ? [ 'back' ] : [ 'front', 'left', 'right' ]; }

	// Artwork for the given positions, multiplied by the fabric shading.
	function buildPrint( view, shade ) {
		var x = printCv.getContext( '2d' ), list = positionsIn( view ), drawn = false;
		x.setTransform( 1, 0, 0, 1, 0, 0 ); x.globalCompositeOperation = 'source-over'; x.globalAlpha = 1;
		x.clearRect( 0, 0, printCv.width, printCv.height );
		state.layers.forEach( function ( l ) {
			if ( list.indexOf( l.pos ) < 0 ) { return; }
			var s = source( l ); if ( ! s ) { return; }
			var g = geo( l );
			x.setTransform( RS, 0, 0, RS, 0, 0 );
			x.translate( g.x, g.y ); x.rotate( g.a ); x.scale( l.flip ? -1 : 1, 1 );
			x.globalAlpha = 0.96;
			x.drawImage( s, -g.w / 2, -g.h / 2, g.w, g.h );
			drawn = true;
		} );
		x.setTransform( 1, 0, 0, 1, 0, 0 ); x.globalAlpha = 1;
		if ( ! drawn ) { return null; }
		if ( shade ) {
			var sx = shadeCv.getContext( '2d' );
			sx.globalCompositeOperation = 'source-over'; sx.clearRect( 0, 0, shadeCv.width, shadeCv.height );
			sx.drawImage( shade, 0, 0, shadeCv.width, shadeCv.height );
			sx.globalCompositeOperation = 'destination-in'; sx.drawImage( printCv, 0, 0 );
			sx.globalCompositeOperation = 'source-over';
			x.globalCompositeOperation = 'multiply'; x.drawImage( shadeCv, 0, 0 );
			x.globalCompositeOperation = 'source-over';
		}
		return printCv;
	}

	function draw( c, view, w, h, opts ) {
		var p = photo( photoUrl( view ) ), cm = camera( view, w, h );
		c.setTransform( 1, 0, 0, 1, 0, 0 );
		c.fillStyle = '#e9e8e4'; c.fillRect( 0, 0, c.canvas.width, c.canvas.height );
		var k = c.canvas.width / w;
		c.setTransform( k * cm.s, 0, 0, k * cm.s, k * cm.tx, k * cm.ty );
		if ( p.ready ) {
			c.drawImage( p.img, 0, 0, PW, PH );
			var pr = buildPrint( view, p.shade );
			if ( pr ) { c.drawImage( pr, 0, 0, PW, PH ); }
		}
		if ( opts.guides ) {
			var pos = view, z = zone( pos ), bad = overflow( pos );
			c.save(); c.translate( z.cx, z.cy ); c.rotate( rad( z.rot ) );
			c.lineWidth = 1.4 / cm.s; c.setLineDash( [ 6 / cm.s, 5 / cm.s ] );
			c.strokeStyle = bad ? 'rgba(232,84,43,.95)' : 'rgba(110,120,140,.75)';
			c.strokeRect( -z.w / 2, -z.h / 2, z.w, z.h );
			if ( opts.snapX ) { c.strokeStyle = 'rgba(232,84,43,.9)'; c.beginPath(); c.moveTo( 0, -z.h / 2 ); c.lineTo( 0, z.h / 2 ); c.stroke(); }
			c.restore();
		}
		return cm;
	}

	var raf = 0, snapX = false;
	function render() {
		if ( raf ) { return; }
		raf = requestAnimationFrame( function () {
			raf = 0;
			resize();
			cam = draw( ctx, state.view, cssW, cssH, { guides: $( '[data-guides]' ).checked, snapX: snapX } );
			placeSel();
			$( '[data-empty]' ).hidden = state.layers.some( function ( l ) { return l.pos === activePos(); } );
			thumbsSoon();
		} );
	}
	function resize() {
		var w = stage.clientWidth, h = Math.round( w * PH / PW );
		dpr = Math.min( window.devicePixelRatio || 1, 2 );
		if ( w !== cssW || h !== cssH || canvas.width !== Math.round( w * dpr ) ) {
			cssW = w; cssH = h;
			canvas.width = Math.round( w * dpr ); canvas.height = Math.round( h * dpr );
			canvas.style.width = w + 'px'; canvas.style.height = h + 'px';
			stage.style.height = h + 'px';
		}
	}
	window.addEventListener( 'resize', render );

	/* ---------- selection box ---------- */
	var selEl = $( '[data-sel]' ), measure = $( '[data-measure]' );
	function selected() {
		for ( var i = 0; i < state.layers.length; i++ ) { if ( state.layers[ i ].id === sel ) { return state.layers[ i ]; } }
		return null;
	}
	function placeSel() {
		var l = selected();
		if ( ! l || l.pos !== activePos() ) { selEl.hidden = true; return; }
		var g = geo( l );
		var w = g.w * cam.s, h = g.h * cam.s;
		selEl.hidden = false;
		selEl.style.width = w + 'px'; selEl.style.height = h + 'px';
		selEl.style.left = ( cam.tx + g.x * cam.s - w / 2 ) + 'px';
		selEl.style.top = ( cam.ty + g.y * cam.s - h / 2 ) + 'px';
		selEl.style.transform = 'rotate(' + ( g.a * 180 / Math.PI ) + 'deg)';
		$( '[data-sel-img]' ).hidden = l.kind !== 'image';
		var bar = $( '.ds-sel-bar' ); bar.classList.toggle( 'inside', cam.ty + g.y * cam.s + h / 2 + 64 > cssH ); bar.style.transform = 'translateX(-50%) rotate(' + ( -g.a * 180 / Math.PI ) + 'deg)';
	}
	function showMeasure( on ) {
		var b = bbox( activePos() );
		if ( ! on || ! b ) { measure.hidden = true; return; }
		measure.hidden = false;
		var g = pieces( activePos() ), emb = state.method[ activePos() ] === 'emb';
		measure.textContent = g.length > 1 && ! emb
			? g.map( function ( pc ) { return DTF_NAME[ sizeClass( pc ) ].replace( ' DTF', '' ) + ' ' + inch( pc.w ) + '×' + inch( pc.h ); } ).join( ' + ' ) + ' in'
			: inch( b.w ) + ' × ' + inch( b.h ) + ' in · ' + printName( activePos() );
	}

	/* ---------- pointer interaction ---------- */
	var drag = null;
	function toPhoto( e ) {
		var r = stage.getBoundingClientRect();
		return { x: ( e.clientX - r.left - cam.tx ) / cam.s, y: ( e.clientY - r.top - cam.ty ) / cam.s };
	}
	function hit( pt ) {
		for ( var i = state.layers.length - 1; i >= 0; i-- ) {
			var l = state.layers[ i ];
			if ( l.pos !== activePos() ) { continue; }
			var g = geo( l ), dx = pt.x - g.x, dy = pt.y - g.y;
			var lx = dx * Math.cos( -g.a ) - dy * Math.sin( -g.a ), ly = dx * Math.sin( -g.a ) + dy * Math.cos( -g.a );
			var pad = 6 / cam.s;
			if ( Math.abs( lx ) <= g.w / 2 + pad && Math.abs( ly ) <= g.h / 2 + pad ) { return l; }
		}
		return null;
	}
	stage.addEventListener( 'pointerdown', function ( e ) {
		if ( e.button > 0 || e.target.closest( '[data-upload-btn]' ) ) { return; }
		var sa = e.target.closest( '[data-sel-act]' );
		if ( sa ) {
			e.preventDefault();
			var cur = selected();
			if ( cur && sa.getAttribute( 'data-sel-act' ) === 'delete' ) { removeLayer( cur ); }
			else if ( cur ) { replaceImage( cur ); }
			return;
		}
		var pt = toPhoto( e ), h = e.target.getAttribute && e.target.getAttribute( 'data-h' );
		var l = h ? selected() : hit( pt );
		if ( ! l ) { select( null ); return; }
		select( l.id );
		stopSpring(); // grabbing a design mid-animation takes it over from where it is
		var g = geo( l );
		drag = { mode: h || 'move', l: l, start: pt, dx: l.dx, dy: l.dy, w: l.w, rot: l.rot,
			d0: Math.hypot( pt.x - g.x, pt.y - g.y ) || 1, a0: Math.atan2( pt.y - g.y, pt.x - g.x ), g: g, moved: false };
		stage.setPointerCapture( e.pointerId );
		stage.focus( { preventScroll: true } );
		e.preventDefault();
	} );
	stage.addEventListener( 'pointermove', function ( e ) {
		if ( ! drag ) { return; }
		var pt = toPhoto( e ), l = drag.l, z = zone( l.pos ), r = rad( -z.rot );
		drag.moved = true;
		if ( drag.mode === 'move' ) {
			var mx = ( pt.x - drag.start.x ) / PPI, my = ( pt.y - drag.start.y ) / PPI;
			l.dx = drag.dx + mx * Math.cos( r ) - my * Math.sin( r );
			l.dy = drag.dy + mx * Math.sin( r ) + my * Math.cos( r );
			snapX = Math.abs( l.dx ) < 0.18; if ( snapX ) { l.dx = 0; }
		} else if ( drag.mode === 'scale' ) {
			var d = Math.hypot( pt.x - drag.g.x, pt.y - drag.g.y ), want = clamp( drag.w * d / drag.d0, 0.5, z.wi * 1.6 );
			if ( drag.lim === undefined ) { var keepW = l.w; l.w = drag.w; drag.lim = embLimitW( l ); l.w = keepW; }
			// On embroidery the design resists past 10 in and springs back on release.
			l.w = want > drag.lim ? drag.lim + rubberband( want - drag.lim, drag.lim * 0.35 ) : want;
		} else if ( drag.mode === 'rotate' ) {
			var a = Math.atan2( pt.y - drag.g.y, pt.x - drag.g.x );
			var deg = drag.rot + ( a - drag.a0 ) * 180 / Math.PI;
			deg = ( ( deg + 540 ) % 360 ) - 180;
			[ -180, -90, 0, 90, 180 ].forEach( function ( s ) { if ( Math.abs( deg - s ) < 4 ) { deg = s; } } );
			l.rot = Math.round( deg );
		}
		showMeasure( true );
		update( false );
	} );
	function endDrag() {
		if ( ! drag ) { return; }
		var moved = drag.moved; drag = null; snapX = false;
		showMeasure( false );
		if ( moved ) { commit(); } else { render(); }
	}
	stage.addEventListener( 'pointerup', endDrag );
	stage.addEventListener( 'pointercancel', endDrag );
	stage.addEventListener( 'keydown', function ( e ) {
		var l = selected(); if ( ! l || l.pos !== activePos() ) { return; }
		var st = e.shiftKey ? 1 : 0.1, k = { ArrowLeft: [ -st, 0 ], ArrowRight: [ st, 0 ], ArrowUp: [ 0, -st ], ArrowDown: [ 0, st ] }[ e.key ];
		if ( k ) { l.dx += k[ 0 ]; l.dy += k[ 1 ]; e.preventDefault(); update( false ); commitSoon(); }
		if ( e.key === 'Delete' || e.key === 'Backspace' ) { removeLayer( l ); e.preventDefault(); }
	} );
	document.addEventListener( 'keydown', function ( e ) {
		if ( e.target.matches( 'input, textarea, select' ) ) { return; }
		if ( ( e.ctrlKey || e.metaKey ) && e.key.toLowerCase() === 'z' ) { e.preventDefault(); e.shiftKey ? redo() : undo(); }
		if ( ( e.ctrlKey || e.metaKey ) && e.key.toLowerCase() === 'y' ) { e.preventDefault(); redo(); }
	} );

	/* ---------- uploads ---------- */
	var fileIn = $( '[data-file]' );
	var replaceId = null;
	$$( '[data-upload-btn]' ).forEach( function ( b ) { b.addEventListener( 'click', function () { replaceId = null; fileIn.multiple = true; fileIn.click(); } ); } );
	function replaceImage( l ) { replaceId = l.id; fileIn.multiple = false; fileIn.click(); }
	fileIn.addEventListener( 'change', function () { handleFiles( fileIn.files ); fileIn.value = ''; } );
	var drop = $( '[data-drop]' );
	[ 'dragenter', 'dragover' ].forEach( function ( ev ) {
		stage.addEventListener( ev, function ( e ) { e.preventDefault(); drop.hidden = false; } );
	} );
	[ 'dragleave', 'drop' ].forEach( function ( ev ) {
		stage.addEventListener( ev, function ( e ) { e.preventDefault(); drop.hidden = true; } );
	} );
	stage.addEventListener( 'drop', function ( e ) { if ( e.dataTransfer && e.dataTransfer.files ) { handleFiles( e.dataTransfer.files ); } } );

	function handleFiles( list ) {
		Array.prototype.forEach.call( list, function ( f ) {
			// Some phones and file managers label PNGs as image/x-png or send no type at all, so also go by the file name.
			var ext = ( f.name.match( /\.(\w+)$/ ) || [ '', '' ] )[ 1 ].toLowerCase();
			var okType = /^image\/(x-)?(png|jpeg|jpg|pjpeg|webp|svg\+xml)$/.test( f.type ), okExt = /^(png|jpe?g|webp|svg)$/.test( ext );
			var isPdf = f.type === 'application/pdf' || ext === 'pdf';
			if ( ! okType && ! okExt && ! isPdf ) { toast( f.name + ': please use PNG, JPG, WEBP, SVG or PDF.' ); return; }
			if ( f.size > 40 * 1024 * 1024 ) { toast( f.name + ' is larger than 40 MB.' ); return; }
			if ( isPdf ) { addPdf( f ); return; }
			var url = URL.createObjectURL( f ), img = new Image();
			img.onload = function () {
				var isSvg = f.type === 'image/svg+xml' || ( ! okType && ext === 'svg' );
				var nw = img.naturalWidth || 1000, nh = img.naturalHeight || 1000;
				if ( isSvg ) { var sc = 3000 / Math.max( nw, nh ); nw = Math.round( nw * sc ); nh = Math.round( nh * sc ); }
				var disp = rasterise( img, nw, nh, 1800 );
				var a = { id: uid(), img: disp, w: nw, h: nh, name: f.name, mime: f.type, file: isSvg ? null : f, svgImg: isSvg ? img : null };
				placeAsset( a, ( /jpe?g/.test( f.type ) || /^jpe?g$/.test( ext ) ) && whiteCorners( disp ) );
			};
			img.onerror = function () { toast( 'Could not read ' + f.name + '.' ); };
			img.src = url;
		} );
	}
	// Put a new artwork on the shirt, or swap it into the layer being replaced.
	function placeAsset( a, white ) {
		assets[ a.id ] = a;
		var target = replaceId && state.layers.filter( function ( x ) { return x.id === replaceId; } )[ 0 ];
		if ( target ) {
			// Swap the artwork, keep its place, size and rotation.
			replaceId = null;
			target.kind = 'image'; target.asset = a.id; target.bg = white ? newBg( [ '#ffffff' ] ) : null; delete target.t; delete target.white;
			select( target.id ); commit();
			toast( 'Image replaced.' );
		} else {
			addImageLayer( a, white );
		}
	}

	/* PDF artwork: the first page is drawn with pdf.js (loaded only when needed) on a transparent background. */
	var pdfLib = null;
	function loadPdfJs() {
		if ( pdfLib ) { return pdfLib; }
		pdfLib = new Promise( function ( resolve, reject ) {
			if ( window.pdfjsLib ) { resolve( window.pdfjsLib ); return; }
			var sc = document.createElement( 'script' );
			sc.src = CFG.pdfjs + 'pdf.min.js';
			sc.onload = function () {
				if ( ! window.pdfjsLib ) { reject( new Error( 'PDF reader missing' ) ); return; }
				window.pdfjsLib.GlobalWorkerOptions.workerSrc = CFG.pdfjs + 'pdf.worker.min.js';
				resolve( window.pdfjsLib );
			};
			sc.onerror = function () { pdfLib = null; reject( new Error( 'Could not load the PDF reader' ) ); };
			document.head.appendChild( sc );
		} );
		return pdfLib;
	}
	function addPdf( f ) {
		toast( 'Reading ' + f.name + '…' );
		var doc = null;
		Promise.all( [ loadPdfJs(), f.arrayBuffer() ] ).then( function ( r ) {
			// isEvalSupported off: fonts in a PDF can never run code in the page.
			return r[ 0 ].getDocument( { data: new Uint8Array( r[ 1 ] ), isEvalSupported: false, disableFontFace: false } ).promise;
		} ).then( function ( d ) {
			doc = d;
			return d.getPage( 1 );
		} ).then( function ( page ) {
			// Draw at print resolution: the longest side 4000 px (about 300 DPI for a 13 in print), max 16 MP.
			var v1 = page.getViewport( { scale: 1 } ), scale = 4000 / Math.max( v1.width, v1.height );
			scale = Math.min( scale, Math.sqrt( 16e6 / ( v1.width * v1.height ) ) );
			var vp = page.getViewport( { scale: scale } ), c = document.createElement( 'canvas' );
			c.width = Math.round( vp.width ); c.height = Math.round( vp.height );
			return page.render( { canvasContext: c.getContext( '2d' ), viewport: vp, background: 'rgba(0,0,0,0)' } ).promise.then( function () { return c; } );
		} ).then( function ( c ) {
			var a = { id: uid(), img: rasterise( c, c.width, c.height, 1800 ), w: c.width, h: c.height, name: f.name, mime: 'application/pdf', file: f, pdfFull: c, svgImg: null };
			placeAsset( a, false );
			if ( doc && doc.numPages > 1 ) { toast( f.name + ' has ' + doc.numPages + ' pages — using page 1.' ); }
			if ( doc ) { doc.destroy(); }
		} ).catch( function () {
			if ( doc ) { doc.destroy(); }
			toast( 'Could not open ' + f.name + '. Please try a PNG or JPG.' );
		} );
	}
	function rasterise( img, w, h, max ) {
		var k = Math.min( 1, max / Math.max( w, h ) ), c = document.createElement( 'canvas' );
		c.width = Math.max( 1, Math.round( w * k ) ); c.height = Math.max( 1, Math.round( h * k ) );
		var x = c.getContext( '2d' ); x.imageSmoothingQuality = 'high'; x.drawImage( img, 0, 0, c.width, c.height );
		return c;
	}
	function whiteCorners( c ) {
		var x = c.getContext( '2d' ), pts = [ [ 2, 2 ], [ c.width - 3, 2 ], [ 2, c.height - 3 ], [ c.width - 3, c.height - 3 ] ];
		return pts.every( function ( p ) { var d = x.getImageData( p[ 0 ], p[ 1 ], 1, 1 ).data; return Math.min( d[ 0 ], d[ 1 ], d[ 2 ] ) > 235; } );
	}
	function placeAt( l, p ) {
		var z = zone( l.pos ), asp = aspect( l ), src = source( l ), ink = src ? inkOf( src ) : { u0: 0, v0: 0, u1: 1, v1: 1 };
		l.rot = 0;
		l.dy = p[ 2 ] === null ? -( ( ink.v0 + ink.v1 ) / 2 - 0.5 ) * l.w * asp : -z.hi / 2 + p[ 2 ] - ( ink.v0 - 0.5 ) * l.w * asp;
		l.dx = p[ 1 ] - ( ( ink.u0 + ink.u1 ) / 2 - 0.5 ) * ( l.flip ? -1 : 1 ) * l.w;
		commit();
	}
	// The first design on a side gets that side's print size (the one chosen, or the usual one).
	function firstOnSide( pos ) {
		if ( window.ptStudio && window.ptStudio.onAdd ) { setTimeout( function () { window.ptStudio.onAdd( pos ); }, 0 ); }
	}
	function defaultPlacement( l ) {
		var z = zone( l.pos ), asp = aspect( l ), sleeve = l.pos === 'left' || l.pos === 'right';
		var w = sleeve ? Math.min( z.wi * 0.75, z.hi * 0.75 / asp ) : Math.min( l.kind === 'text' ? 10 : 9, z.hi * 0.6 / asp );
		l.w = Math.max( 1, w ); l.dx = 0;
		l.dy = sleeve ? 0 : -z.hi / 2 + ( l.pos === 'back' ? 1.2 : 1.5 ) + l.w * asp / 2;
	}
	function addImageLayer( a, white ) {
		var l = { id: uid(), pos: activePos(), kind: 'image', asset: a.id, dx: 0, dy: 0, w: 6, rot: 0, flip: false, op: 1, bg: white ? newBg( [ '#ffffff' ] ) : null };
		defaultPlacement( l );
		var first = ! sideHasDesign( l.pos );
		state.layers.push( l ); select( l.id ); commit();
		if ( first ) { firstOnSide( l.pos ); }
		if ( white ) { toast( 'White background removed — change it under “Remove background”.' ); }
	}
	$( '[data-add-text]' ).addEventListener( 'click', function () {
		var dark = lum( colour( product( state.product ), state.colour ).hex ) < 0.55;
		var l = { id: uid(), pos: activePos(), kind: 'text', t: { text: 'YOUR TEXT', font: '900|Archivo', colour: dark ? '#ffffff' : '#111111', outline: 'none', case: 'none' },
			dx: 0, dy: 0, w: 8, rot: 0, flip: false, op: 1 };
		defaultPlacement( l );
		var first = ! sideHasDesign( l.pos );
		state.layers.push( l ); select( l.id ); commit();
		if ( first ) { firstOnSide( l.pos ); }
		setTimeout( function () { var t = $( '[data-tx="text"]' ); if ( t ) { t.focus(); t.select(); } }, 50 );
	} );

	/* ---------- layer list & editor ---------- */
	function select( id ) { sel = id; renderPanel(); render(); }
	function layerName( l ) {
		if ( l.kind === 'text' ) { return '“' + ( l.t.text.split( '\n' )[ 0 ].slice( 0, 22 ) || 'Text' ) + '”'; }
		var a = assets[ l.asset ]; return a ? a.name : 'Image';
	}
	function removeLayer( l ) {
		state.layers.splice( state.layers.indexOf( l ), 1 );
		if ( sel === l.id ) { sel = null; }
		commit();
	}
	function renderLayers() {
		var ul = $( '[data-layers]' ), pos = activePos();
		var list = state.layers.filter( function ( l ) { return l.pos === pos; } );
		ul.innerHTML = list.map( function ( l ) {
			return '<li class="' + ( l.id === sel ? 'is-active' : '' ) + '" data-id="' + l.id + '">' +
				'<button type="button" class="ds-layer" data-pick><canvas width="44" height="44"></canvas><span>' + esc( layerName( l ) ) + '<small>' + inch( l.w ) + ' × ' + inch( l.w * aspect( l ) ) + ' in</small></span></button>' +
				( l.kind === 'image' ? '<button type="button" class="ds-mini" data-rep title="Replace image" aria-label="Replace image">↻</button>' : '' ) +
				'<button type="button" class="ds-mini" data-up title="Bring forward" aria-label="Bring forward">▲</button>' +
				'<button type="button" class="ds-mini" data-down title="Send backward" aria-label="Send backward">▼</button>' +
				'<button type="button" class="ds-mini danger" data-del title="Delete" aria-label="Delete">✕</button></li>';
		} ).reverse().join( '' );
		$$( 'li', ul ).forEach( function ( li ) {
			var l = state.layers.filter( function ( x ) { return x.id === li.getAttribute( 'data-id' ); } )[ 0 ];
			var cv = $( 'canvas', li ), x = cv.getContext( '2d' ), s = source( l );
			if ( s ) { var k = Math.min( 44 / s.width, 44 / s.height ); x.drawImage( s, ( 44 - s.width * k ) / 2, ( 44 - s.height * k ) / 2, s.width * k, s.height * k ); }
			li.addEventListener( 'click', function ( e ) {
				var b = e.target.closest( 'button' ); if ( ! b ) { return; }
				var i = state.layers.indexOf( l );
				if ( b.hasAttribute( 'data-pick' ) ) { select( l.id ); }
				else if ( b.hasAttribute( 'data-del' ) ) { removeLayer( l ); }
				else if ( b.hasAttribute( 'data-rep' ) ) { replaceImage( l ); }
				else if ( b.hasAttribute( 'data-up' ) && i < state.layers.length - 1 ) { state.layers.splice( i, 1 ); state.layers.splice( i + 1, 0, l ); commit(); }
				else if ( b.hasAttribute( 'data-down' ) && i > 0 ) { state.layers.splice( i, 1 ); state.layers.splice( i - 1, 0, l ); commit(); }
			} );
		} );
	}

	var ed = $( '[data-editor]' );
	// Custom size: shows the height that goes with the typed width, and the size it is priced as
	function customHint( l ) {
		var out = $( '[data-custom-h]' ), b = bbox( l.pos ), w = parseFloat( String( $( '[data-custom-w]' ).value ).replace( ',', '.' ) );
		if ( ! out ) { return; }
		if ( ! b || ! ( w > 0 ) || b.w < 0.01 ) { out.textContent = ''; return; }
		var h = b.h * w / b.w;
		out.textContent = '× ' + inch( h ) + ' in high · priced as ' + DTF_NAME[ sizeClass( { w: w, h: h } ) ];
	}
	function renderEditor() {
		var l = selected();
		ed.hidden = ! l || l.pos !== activePos();
		if ( ed.hidden ) { return; }
		$( '[data-edit-name]' ).textContent = layerName( l );
		var sb = bbox( l.pos ), hook = window.ptStudio || {}, choices = hook.sizeChoices ? hook.sizeChoices( l.pos ) : null;
		$( '[data-size-out]' ).textContent = sb ? inch( sb.w ) + ' × ' + inch( sb.h ) + ' in' : '';
		$( '[data-size-wrap]' ).hidden = ! choices;
		if ( choices ) {
			// built once per list (rebuilding on every refresh would swallow a tap), then only the chosen one changes
			var sbx = $( '[data-size-btns]' ), sig = choices.list.map( function ( c ) { return c[ 0 ]; } ).join( ',' );
			if ( sbx.getAttribute( 'data-sig' ) !== sig ) {
				sbx.setAttribute( 'data-sig', sig );
				sbx.innerHTML = choices.list.map( function ( c ) { return '<button type="button" data-size-pick="' + esc( c[ 0 ] ) + '">' + esc( c[ 1 ] ) + '</button>'; } ).join( '' );
			}
			$$( '[data-size-pick]', sbx ).forEach( function ( bt ) { bt.classList.toggle( 'is-active', bt.getAttribute( 'data-size-pick' ) === choices.cur ); } );
		}
		$( '[data-rot]' ).value = l.rot; $( '[data-rot-out]' ).textContent = l.rot + '°';
		$( '[data-bg-wrap]' ).hidden = l.kind !== 'image';
		$( '[data-replace-btn]' ).hidden = l.kind !== 'image';
		if ( l.kind === 'image' ) { renderBg( l ); }
		var other = { front: 'back', back: 'front', left: 'right', right: 'left' }[ l.pos ];
		$( '[data-copy-label]' ).textContent = 'Copy to ' + POS_LABEL[ other ].toLowerCase();
		var te = $( '[data-text-edit]' ); te.hidden = l.kind !== 'text';
		if ( l.kind === 'text' ) { renderTextEditor( l ); }
		$( '[data-presets]' ).innerHTML = PRESETS[ l.pos ].map( function ( p, i ) { return '<button type="button" data-preset="' + i + '">' + esc( p[ 0 ] ) + '</button>'; } ).join( '' );
		var q = $( '[data-quality]' );
		if ( l.kind === 'image' ) {
			var a = assets[ l.asset ], dpi = a ? a.w / l.w : 300;
			q.className = 'ds-quality ' + ( dpi >= 200 ? 'ok' : dpi >= 120 ? 'warn' : 'bad' );
			q.textContent = dpi >= 200 ? 'Print quality: great (' + Math.round( dpi ) + ' DPI)' :
				dpi >= 120 ? 'Print quality: OK (' + Math.round( dpi ) + ' DPI) — a larger file will look sharper.' :
				'Low resolution (' + Math.round( dpi ) + ' DPI) — this may print blurry. Please upload a bigger file.';
		} else { q.className = 'ds-quality ok'; q.textContent = 'Text prints crisp at any size.'; }
	}
	function swatches( el, list, current ) {
		var sig = list.join( ',' );
		if ( el.getAttribute( 'data-built' ) !== sig ) {
			el.setAttribute( 'data-built', sig );
			el.innerHTML = list.map( function ( c ) {
				return '<button type="button" class="ds-sw' + ( c === 'none' ? ' none' : '' ) + '" data-sw="' + c + '" style="--sw:' + ( c === 'none' ? 'transparent' : c ) + '" title="' + ( c === 'none' ? 'None' : c ) + '"></button>';
			} ).join( '' ) + '<label class="ds-sw custom" title="Any colour"><input type="color" data-sw-custom aria-label="Pick any colour"></label>';
		}
		var hit = false;
		$$( '[data-sw]', el ).forEach( function ( b ) { var on = b.getAttribute( 'data-sw' ) === current; b.classList.toggle( 'is-active', on ); hit = hit || on; } );
		var cu = $( '[data-sw-custom]', el );
		cu.parentNode.classList.toggle( 'is-active', ! hit && !! current && current !== 'none' );
		if ( document.activeElement !== cu && current && current[ 0 ] === '#' ) { cu.value = current.length === 7 ? current : '#111111'; }
	}

	/* text editor */
	var FONTS = CFG.fonts || [];
	function inkFor() { return lum( colour( product( state.product ), state.colour ).hex ) < 0.55 ? '#ffffff' : '#111111'; }
	var TX_STYLES = [
		[ 'Classic', function () { return { font: '900|Archivo', colour: inkFor(), outline: 'none', curve: 0, grad: '', hollow: false, ls: 0, 'case': 'none', italic: false }; } ],
		[ 'Varsity', function () { return { font: '400|Alfa Slab One', 'case': 'upper', colour: '#c8322a', outline: '#ffffff', ow: 8, curve: 40, grad: '', hollow: false, ls: 4 }; } ],
		[ 'Retro', function () { var o = inkFor() === '#ffffff' ? '#ffffff' : '#111111'; return { font: '400|Shrikhand', colour: '#f2b705', grad: '#e8542b', outline: o, ow: 5, curve: 25, hollow: false, ls: 0 }; } ],
		[ 'Street', function () { return { font: '400|Permanent Marker', 'case': 'upper', colour: inkFor(), outline: 'none', curve: 0, grad: '', hollow: false, ls: 2 }; } ],
		[ 'Gothic', function () { return { font: '400|UnifrakturMaguntia', 'case': 'none', colour: inkFor(), outline: 'none', curve: 0, grad: '', hollow: false, ls: 0 }; } ],
		[ 'Badge', function () { return { font: '400|Bebas Neue', 'case': 'upper', colour: inkFor(), outline: 'none', curve: 300, grad: '', hollow: false, ls: 25 }; } ],
		[ 'Hollow', function () { return { font: '400|Anton', 'case': 'upper', colour: inkFor(), outline: inkFor(), ow: 4, hollow: true, curve: 0, grad: '', ls: 3 }; } ],
	];
	function fontFamily( f ) { return ( f || '' ).split( '|' )[ 1 ] || 'Archivo'; }
	function curveLabel( v ) { return ! v ? 'Straight' : v > 0 ? 'Arch ' + v + '°' : 'Smile ' + ( -v ) + '°'; }
	function renderTextEditor( l ) {
		var t = tx( l.t ), ta = $( '[data-tx="text"]' );
		if ( document.activeElement !== ta ) { ta.value = l.t.text; }
		var fn = $( '[data-font-name]' ); fn.textContent = fontFamily( t.font ); fn.style.fontFamily = '"' + fontFamily( t.font ) + '"';
		$$( '[data-txt]' ).forEach( function ( b ) { b.setAttribute( 'aria-pressed', t[ b.getAttribute( 'data-txt' ) ] ? 'true' : 'false' ); } );
		$$( '[data-txa]' ).forEach( function ( b ) { b.classList.toggle( 'is-active', b.getAttribute( 'data-txa' ) === t.align ); } );
		$( '[data-tx="case"]' ).value = t.case;
		swatches( $( '[data-tx-colours]' ), TEXT_COLOURS, t.colour );
		$( '[data-tx-gradon]' ).checked = !! t.grad; $( '[data-tx-grad]' ).hidden = ! t.grad;
		if ( t.grad ) { swatches( $( '[data-tx-grad]' ), TEXT_COLOURS, t.grad ); }
		swatches( $( '[data-tx-outline]' ), [ 'none' ].concat( TEXT_COLOURS ), t.outline );
		$( '[data-ow-wrap]' ).hidden = t.outline === 'none' && ! t.hollow;
		$( '[data-tx-hollow]' ).checked = t.hollow;
		$$( '[data-tx-range]' ).forEach( function ( r ) { var k = r.getAttribute( 'data-tx-range' ); if ( document.activeElement !== r ) { r.value = t[ k ]; } } );
		$( '[data-tx-out="ow"]' ).textContent = t.ow;
		$( '[data-tx-out="curve"]' ).textContent = curveLabel( t.curve );
		$( '[data-tx-out="ls"]' ).textContent = t.ls;
		$( '[data-tx-out="lh"]' ).textContent = ( t.lh / 100 ).toFixed( 2 ) + '×';
		$( '[data-lh-wrap]' ).hidden = ( l.t.text || '' ).indexOf( '\n' ) < 0;
		var st = $( '[data-tx-styles]' );
		if ( ! st.children.length ) {
			st.innerHTML = TX_STYLES.map( function ( x, i ) { var f = x[ 1 ]().font; return '<button type="button" data-txs="' + i + '" style="font-family:&quot;' + fontFamily( f ) + '&quot;">' + x[ 0 ] + '</button>'; } ).join( '' );
			TX_STYLES.forEach( function ( x ) { loadFont( x[ 1 ]().font, true ); } );
		}
	}
	function renderFontList( q ) {
		var list = $( '[data-font-list]' ), groups = [], by = {};
		q = ( q || '' ).toLowerCase();
		FONTS.forEach( function ( f ) {
			if ( q && f.f.toLowerCase().indexOf( q ) < 0 && f.g.toLowerCase().indexOf( q ) < 0 ) { return; }
			if ( ! by[ f.g ] ) { by[ f.g ] = []; groups.push( f.g ); }
			by[ f.g ].push( f );
		} );
		var cur = fontFamily( ( selected() || { t: {} } ).t.font );
		list.innerHTML = groups.length ? groups.map( function ( g ) {
			return '<p class="ds-font-g">' + esc( g ) + '</p><div class="ds-font-grid">' + by[ g ].map( function ( f ) {
				var w = g === 'Bold & display' ? f.w[ f.w.length - 1 ] : f.w[ 0 ];
				var sample = g === 'Malayalam' ? 'മലയാളം Aa' : f.f;
				return '<button type="button" class="ds-font' + ( f.f === cur ? ' is-active' : '' ) + '" data-font-pick="' + w + '|' + esc( f.f ) + '" style="font-family:&quot;' + esc( f.f ) + '&quot;;font-weight:' + w + '" title="' + esc( f.f ) + '">' + esc( sample ) + '</button>';
			} ).join( '' ) + '</div>';
		} ).join( '' ) : '<p class="ds-muted">No font matches “' + esc( q ) + '”.</p>';
	}
	function downloadTextPng( l ) {
		toast( 'Preparing high-resolution PNG…' );
		loadFont( fontCss( tx( l.t ), 40 ), true ).then( function () {
			var c = textPrintCanvas( l );
			return toBlob( c, 'image/png' ).then( function ( b ) { return { b: b, w: c.width, h: c.height }; } );
		} ).then( function ( r ) {
			var a = document.createElement( 'a' ); a.href = URL.createObjectURL( r.b );
			var slug = ( l.t.text || '' ).replace( /[^a-z0-9]+/gi, '-' ).replace( /^-|-$/g, '' ).toLowerCase().slice( 0, 30 );
			a.download = 'looma-text' + ( slug ? '-' + slug : '' ) + '.png';
			document.body.appendChild( a ); a.click(); a.remove();
			setTimeout( function () { URL.revokeObjectURL( a.href ); }, 4000 );
			toast( 'Downloaded ' + r.w + ' × ' + r.h + ' px transparent PNG.' );
		} ).catch( function () { toast( 'Could not create the PNG on this device.' ); } );
	}
	ed.addEventListener( 'input', function ( e ) {
		var l = selected(); if ( ! l ) { return; }
		var t = e.target;
		if ( t.matches( '[data-custom-w]' ) ) { customHint( l ); return; }
		if ( t.matches( '[data-size]' ) ) { l.w = Math.min( parseFloat( t.value ), embLimitW( l ) * 0.998 ); }
		else if ( t.matches( '[data-rot]' ) ) { l.rot = parseInt( t.value, 10 ); }
		else if ( t.matches( '[data-tx="text"]' ) ) { l.t.text = t.value || ' '; }
		else if ( t.matches( '[data-sw-custom]' ) ) { l.t[ swKey( t ) ] = t.value; }
		else if ( t.matches( '[data-tx-range]' ) ) { l.t[ t.getAttribute( 'data-tx-range' ) ] = parseInt( t.value, 10 ); }
		else if ( t.matches( '[data-font-search]' ) ) { renderFontList( t.value ); return; }
		else if ( t.matches( '[data-bg-tol]' ) ) {
			( l.bg || ( l.bg = newBg() ) ).tol = parseInt( t.value, 10 );
			$( '[data-bg-tol-out]' ).textContent = l.bg.tol;
			clearTimeout( bgTimer ); bgTimer = setTimeout( function () { update( false ); renderBg( l ); }, 90 );
			return;
		}
		else { return; }
		update( false ); commitSoon();
	} );
	ed.addEventListener( 'change', function ( e ) {
		var l = selected(); if ( ! l ) { return; }
		var t = e.target;
		if ( t.matches( '[data-tx="case"]' ) ) { l.t.case = t.value; }
		else if ( t.matches( '[data-tx-gradon]' ) ) { l.t.grad = t.checked ? ( tx( l.t ).colour.toLowerCase() === '#f2b705' ? '#e8542b' : '#f2b705' ) : ''; }
		else if ( t.matches( '[data-tx-hollow]' ) ) { l.t.hollow = t.checked; if ( t.checked && ( ! l.t.ow || l.t.ow > 8 ) ) { l.t.ow = 4; } }
		else if ( t.matches( '[data-tx-range]' ) || t.matches( '[data-sw-custom]' ) ) { /* already applied while dragging */ }
		else if ( t.matches( '[data-bg-edge]' ) ) { ( l.bg || ( l.bg = newBg() ) ).edge = t.checked; }
		else if ( t.matches( '[data-bg-tol]' ) ) { ( l.bg || ( l.bg = newBg() ) ).tol = parseInt( t.value, 10 ); }
		else { return; }
		commit();
	} );
	/* remove-background panel */
	var bgTimer = 0, bgCv = $( '[data-bg-canvas]' );
	function renderBg( l ) {
		var a = assets[ l.asset ]; if ( ! a ) { return; }
		var bg = bgOf( l ), cur = l.bg || newBg();
		$( '[data-bg-keys]' ).innerHTML = cur.keys.length
			? cur.keys.map( function ( k, i ) { return '<button type="button" class="ds-bg-key" data-bg-del="' + i + '" style="--sw:' + k + '" title="Keep ' + k + '" aria-label="Keep colour ' + k + '"><i></i>' + k + ' <b>×</b></button>'; } ).join( '' )
			: '<span class="ds-muted">No colours removed yet.</span>';
		$( '[data-bg-tol]' ).value = cur.tol; $( '[data-bg-tol-out]' ).textContent = cur.tol;
		$( '[data-bg-edge]' ).checked = cur.edge !== false;
		var src = bg ? keyedCanvas( a, bg ) : a.img, max = 520, k = Math.min( max / src.width, max / src.height );
		bgCv.width = Math.max( 1, Math.round( src.width * k ) ); bgCv.height = Math.max( 1, Math.round( src.height * k ) );
		var x = bgCv.getContext( '2d' ), sq = 12;
		for ( var yy = 0; yy < bgCv.height; yy += sq ) { for ( var xx = 0; xx < bgCv.width; xx += sq ) { x.fillStyle = ( ( xx + yy ) / sq ) % 2 ? '#e6e6e6' : '#ffffff'; x.fillRect( xx, yy, sq, sq ); } }
		x.drawImage( src, 0, 0, bgCv.width, bgCv.height );
	}
	bgCv.addEventListener( 'click', function ( e ) {
		var l = selected(); if ( ! l || l.kind !== 'image' ) { return; }
		var a = assets[ l.asset ], r = bgCv.getBoundingClientRect();
		var hex = sampleColour( a, ( e.clientX - r.left ) / r.width, ( e.clientY - r.top ) / r.height );
		if ( ! hex ) { toast( 'That part is already transparent.' ); return; }
		if ( addKeys( l, [ hex ] ) ) { commit(); toast( 'Removed ' + hex + '. Tap another colour to remove more.' ); }
		else { toast( 'That colour is already removed — raise Strength to remove more of it.' ); }
	} );
	function downloadNoBg( l ) {
		var a = assets[ l.asset ], bg = bgOf( l );
		if ( ! bg ) { toast( 'Tap a colour in the picture first.' ); return; }
		toast( 'Preparing full-size PNG…' );
		fullKeyed( a, bg ).then( function ( c ) { return toBlob( c, 'image/png' ).then( function ( b ) { return { b: b, w: c.width, h: c.height }; } ); } ).then( function ( r ) {
			var link = document.createElement( 'a' ); link.href = URL.createObjectURL( r.b );
			link.download = a.name.replace( /\.\w+$/, '' ) + '-no-background.png';
			document.body.appendChild( link ); link.click(); link.remove();
			setTimeout( function () { URL.revokeObjectURL( link.href ); }, 4000 );
			toast( 'Downloaded ' + r.w + ' × ' + r.h + ' px PNG.' );
		} ).catch( function () { toast( 'Could not create the PNG on this device.' ); } );
	}
	ed.addEventListener( 'click', function ( e ) {
		var l = selected(), b = e.target.closest( 'button' ); if ( ! l || ! b ) { return; }
		if ( b.hasAttribute( 'data-bg-del' ) ) { l.bg.keys.splice( +b.getAttribute( 'data-bg-del' ), 1 ); commit(); return; }
		if ( b.hasAttribute( 'data-bg' ) ) {
			var act0 = b.getAttribute( 'data-bg' ), a0 = assets[ l.asset ];
			if ( act0 === 'download' ) { downloadNoBg( l ); return; }
			if ( act0 === 'clear' ) { l.bg = null; commit(); return; }
			var list = act0 === 'white' ? [ '#ffffff' ] : act0 === 'black' ? [ '#000000' ] : borderColours( a0 );
			if ( ! list.length ) { toast( 'No plain background found — tap the colour in the picture instead.' ); return; }
			if ( act0 === 'auto' && l.bg ) { l.bg.edge = true; }
			addKeys( l, list ) ? commit() : toast( 'Already removed.' );
			return;
		}
		var z = zone( l.pos ), asp = aspect( l );
		if ( b.hasAttribute( 'data-sw' ) ) {
			l.t[ swKey( b ) ] = b.getAttribute( 'data-sw' );
		} else if ( b.hasAttribute( 'data-txt' ) ) {
			var key = b.getAttribute( 'data-txt' ); l.t[ key ] = ! tx( l.t )[ key ]; loadFont( fontCss( tx( l.t ), 40 ) );
		} else if ( b.hasAttribute( 'data-txa' ) ) {
			l.t.align = b.getAttribute( 'data-txa' );
		} else if ( b.hasAttribute( 'data-txs' ) ) {
			// A quick style starts from the defaults, keeping only the words.
			var st = TX_STYLES[ +b.getAttribute( 'data-txs' ) ][ 1 ](), base = { text: l.t.text, font: l.t.font, colour: l.t.colour, outline: 'none' };
			Object.keys( TX_DEF ).forEach( function ( k2 ) { base[ k2 ] = TX_DEF[ k2 ]; } );
			Object.keys( st ).forEach( function ( k2 ) { base[ k2 ] = st[ k2 ]; } );
			l.t = base;
			loadFont( fontCss( tx( l.t ), 40 ) );
		} else if ( b.hasAttribute( 'data-font-open' ) ) {
			var panel = $( '[data-font-panel]' ), open = panel.hidden;
			panel.hidden = ! open; b.setAttribute( 'aria-expanded', open ? 'true' : 'false' );
			if ( open ) { renderFontList( $( '[data-font-search]' ).value ); FONTS.forEach( function ( f ) { f.w.forEach( function ( w ) { loadFont( w + '|' + f.f, true ); } ); } ); }
			return;
		} else if ( b.hasAttribute( 'data-font-pick' ) ) {
			l.t.font = b.getAttribute( 'data-font-pick' ); loadFont( fontCss( tx( l.t ), 40 ) );
			$$( '.ds-font' ).forEach( function ( x ) { x.classList.toggle( 'is-active', x === b ); } );
		} else if ( b.hasAttribute( 'data-tx-dl' ) ) {
			downloadTextPng( l ); return;
		} else if ( b.hasAttribute( 'data-preset' ) ) {
			var p = PRESETS[ l.pos ][ +b.getAttribute( 'data-preset' ) ];
			// A place only moves the design (its printed part: transparent margins left out); its size stays.
			// Left chest / Below collar are pocket places: they also set the size to Pocket.
			if ( p[ 3 ] && window.ptStudio && window.ptStudio.pickSize ) { window.ptStudio.pickSize( l.pos, p[ 3 ], function () { placeAt( l, p ); } ); return; }
			placeAt( l, p );
		} else if ( b.hasAttribute( 'data-custom-open' ) ) {
			var cw = $( '[data-custom]' ), sb0 = bbox( l.pos );
			cw.hidden = ! cw.hidden;
			if ( ! cw.hidden ) { $( '[data-custom-w]' ).value = sb0 ? inch( sb0.w ) : ''; customHint( l ); $( '[data-custom-w]' ).focus(); }
			return;
		} else if ( b.hasAttribute( 'data-custom-apply' ) ) {
			var want = parseFloat( String( $( '[data-custom-w]' ).value ).replace( ',', '.' ) );
			if ( ! ( want >= 0.5 ) ) { $( '[data-custom-note]' ).textContent = 'Type the width in inches, e.g. 7.5'; return; }
			window.ptStudio.setWidth( l.pos, want, function ( got, capped ) {
				$( '[data-custom-w]' ).value = inch( got ); customHint( l );
				$( '[data-custom-note]' ).textContent = capped ? 'That is wider than the print area here — set to ' + inch( got ) + ' in, the most that fits.' : '';
			} );
			return;
		} else if ( b.hasAttribute( 'data-size-pick' ) ) {
			if ( window.ptStudio && window.ptStudio.pickSize ) { window.ptStudio.pickSize( l.pos, b.getAttribute( 'data-size-pick' ) ); }
			return;
		} else {
			var act = b.getAttribute( 'data-do' );
			if ( act === 'centre' ) { l.dx = 0; if ( l.pos === 'left' || l.pos === 'right' ) { l.dy = 0; } }
			else if ( act === 'flip' ) { l.flip = ! l.flip; }
			else if ( act === 'fit' ) { l.rot = 0; l.w = Math.min( z.wi - 0.2, ( z.hi - 0.2 ) / asp ); l.dx = 0; l.dy = 0; }
			else if ( act === 'dup' ) { var c = JSON.parse( JSON.stringify( l ) ); c.id = uid(); c.dx += 0.6; c.dy += 0.6; state.layers.push( c ); sel = c.id; }
			else if ( act === 'copyback' ) {
				var other = { front: 'back', back: 'front', left: 'right', right: 'left' }[ l.pos ];
				var d = JSON.parse( JSON.stringify( l ) ); d.id = uid(); d.pos = other;
				if ( other === 'left' || other === 'right' ) { d.dx = -d.dx; }
				var zo = zone( other ); d.w = Math.min( d.w, zo.wi, zo.hi / asp );
				state.layers.push( d ); toast( 'Copied to ' + POS_LABEL[ other ].toLowerCase() + '.' );
			} else if ( act === 'delete' ) { removeLayer( l ); return; }
			else if ( act === 'replace' ) { replaceImage( l ); return; }
			else { return; }
		}
		commit();
	} );
	// f: 'weight|Family' or a CSS font. Fonts download on first use; text is redrawn once they arrive (unless quiet).
	function loadFont( f, quiet ) {
		if ( ! document.fonts || ! document.fonts.load ) { return Promise.resolve(); }
		var spec = /^\d+\|/.test( f ) ? f.split( '|' )[ 0 ] + ' 40px "' + f.split( '|' )[ 1 ] + '"' : f;
		return document.fonts.load( spec ).then( function () { if ( ! quiet ) { textCache = {}; update( false ); } }, function () {} );
	}
	var fontAsked = {};
	function ensureFont( t ) {
		var spec = fontCss( t, 40 );
		if ( fontAsked[ spec ] || ! document.fonts || ! document.fonts.check ) { return; }
		fontAsked[ spec ] = 1;
		if ( ! document.fonts.check( spec ) ) { loadFont( spec ); }
	}
	function swKey( el ) {
		var c = el.closest( '[data-tx-colours],[data-tx-grad],[data-tx-outline]' );
		return ! c ? 'colour' : c.hasAttribute( 'data-tx-grad' ) ? 'grad' : c.hasAttribute( 'data-tx-outline' ) ? 'outline' : 'colour';
	}
	[ '900|Archivo', '700|Archivo', '600|Inter', '400|Allura' ].forEach( function ( f ) { loadFont( f ); } );

	/* ---------- product / colour / views ---------- */
	// Black or white text that would vanish on the new t-shirt colour flips to the other one.
	function keepTextVisible( quiet ) {
		var shirt = lum( colour( product( state.product ), state.colour ).hex ), n = 0;
		state.layers.forEach( function ( l ) {
			if ( l.kind !== 'text' || Math.abs( lum( l.t.colour ) - shirt ) > 0.3 ) { return; }
			var c = l.t.colour.toLowerCase();
			if ( c === '#111111' || c === '#000000' ) { l.t = Object.assign( {}, l.t, { colour: '#ffffff' } ); n++; }
			else if ( c === '#ffffff' ) { l.t = Object.assign( {}, l.t, { colour: '#111111' } ); n++; }
		} );
		if ( n && ! quiet ) { toast( 'Text colour switched so it shows on ' + state.colour.toLowerCase() + '.' ); }
	}
	$$( '[data-view]' ).forEach( function ( b ) {
		b.addEventListener( 'click', function () { setView( b.getAttribute( 'data-view' ) ); } );
	} );
	function setView( v ) {
		state.view = v;
		var l = selected(); if ( l && l.pos !== v ) { sel = null; }
		renderPanel(); render(); save();
	}
	$( '[data-guides]' ).addEventListener( 'change', render );

	/* ---------- thumbnails of all views ---------- */
	var thumbTimer = 0;
	function thumbsSoon() { clearTimeout( thumbTimer ); thumbTimer = setTimeout( renderThumbs, 120 ); }
	function renderThumbs() {
		var wrap = $( '[data-thumbs]' );
		if ( ! wrap.children.length ) {
			wrap.innerHTML = POS.map( function ( v ) { return '<button type="button" class="ds-thumb" data-thumb="' + v + '"><canvas width="150" height="170"></canvas><span>' + POS_LABEL[ v ] + '</span></button>'; } ).join( '' );
			$$( '[data-thumb]', wrap ).forEach( function ( b ) { b.addEventListener( 'click', function () { setView( b.getAttribute( 'data-thumb' ) ); } ); } );
		}
		$$( '[data-thumb]', wrap ).forEach( function ( b ) {
			var v = b.getAttribute( 'data-thumb' );
			b.classList.toggle( 'is-active', v === state.view );
			var cv = $( 'canvas', b ); draw( cv.getContext( '2d' ), v, 150, 170, { guides: false } );
		} );
	}

	/* ---------- print size names (for the size shown while dragging) ---------- */
	function fits( b, w, h ) { return ( b.w <= w + 0.01 && b.h <= h + 0.01 ) || ( b.w <= h + 0.01 && b.h <= w + 0.01 ); }
	// The size goes by the design's WIDTH: up to A5's width (5.85 in) it is A5, up to A4's (8.3 in) A4, a little wider
	// is A3 … The height only counts when it is taller than that size: then it moves up one size.
	// Pocket: fits in 3.2 × 3.2 in.
	var CLASSES = [ 'logo', 'a6', 'a5', 'a4', 'a3', 'a2', 'xl' ];
	var DIM = { a6: [ 4.15, 5.85 ], a5: [ 5.85, 8.3 ], a4: [ 8.3, 11.7 ], a3: [ 11.7, 16.5 ], a2: [ 16.5, 23.4 ] };
	function sizeClass( b ) {
		if ( fits( b, 3.2, 3.2 ) ) { return 'logo'; }
		var i = 1;
		while ( i < CLASSES.length - 1 && b.w > DIM[ CLASSES[ i ] ][ 0 ] + 0.01 ) { i++; } // by width
		if ( i < CLASSES.length - 1 && b.h > DIM[ CLASSES[ i ] ][ 1 ] + 0.01 ) { i++; } // taller than that size: one size up
		return CLASSES[ i ];
	}
	var DTF_NAME = { logo: 'Pocket', a6: 'A6', a5: 'A5', a4: 'A4', a3: 'A3', a2: 'A2', xl: 'Over A2' };
	function printName( pos ) {
		var g = pieces( pos ); if ( ! g.length ) { return ''; }
		return g.map( function ( b ) { return DTF_NAME[ sizeClass( b ) ]; } ).join( ' + ' );
	}
	function renderCounts() {
		POS.forEach( function ( pos ) {
			var n = state.layers.filter( function ( l ) { return l.pos === pos; } ).length;
			var b = $( '[data-count="' + pos + '"]' ); if ( b ) { b.textContent = n || ''; b.hidden = ! n; }
		} );
		if ( window.ptStudio && window.ptStudio.onChange ) { window.ptStudio.onChange(); }
	}

	/* ---------- update / history / persistence ---------- */
	function renderPanel() {
		$$( '[data-view]' ).forEach( function ( b ) {
			var on = b.getAttribute( 'data-view' ) === state.view;
			b.classList.toggle( 'is-active', on ); b.setAttribute( 'aria-selected', on );
		} );
		$( '[data-pos-label]' ).textContent = '· ' + POS_LABEL[ state.view ];
		renderLayers(); renderEditor(); renderCounts();
	}
	function update( full ) {
		if ( full !== false ) { renderPanel(); } else { renderEditor(); renderCounts(); }
		render();
	}
	function snapshot() {
		return JSON.stringify( { product: state.product, colour: state.colour, layers: state.layers, method: state.method, stitches: state.stitches, sizes: state.sizes, label: state.label, items: state.items } );
	}
	var last = null, cTimer = 0;
	function commit() {
		// Embroidery larger than the hoop eases back to 10 × 10 in, then the change is saved.
		var tg = embTargets();
		if ( tg.length ) {
			springTo( tg, function () { toast( 'Embroidery is limited to 10 × 10 in per design — resized to fit.' ); commit(); } );
			return;
		}
		var s = snapshot();
		if ( s !== last ) { if ( last !== null ) { history.push( last ); if ( history.length > 80 ) { history.shift(); } } future = []; last = s; }
		update(); save();
	}
	function commitSoon() { clearTimeout( cTimer ); cTimer = setTimeout( commit, 400 ); }
	function restore( s ) {
		var o = JSON.parse( s );
		Object.keys( o ).forEach( function ( k ) { state[ k ] = o[ k ]; } );
		state.layers = state.layers.filter( function ( l ) { return l.kind === 'text' || assets[ l.asset ]; } );
		state.items = state.items || [];
		if ( ! selected() ) { sel = null; }
		last = s; update(); save();
	}
	function undo() { if ( history.length ) { future.push( last ); restore( history.pop() ); } }
	function redo() { if ( future.length ) { history.push( last ); restore( future.pop() ); } }
	$( '[data-act="undo"]' ).addEventListener( 'click', undo );
	$( '[data-act="redo"]' ).addEventListener( 'click', redo );

	function save() { /* drafts are not kept: the product itself is saved by the form */ }

	/* ---------- export ---------- */
	function exportView( v, w ) {
		var h = Math.round( w * PH / PW ), c = document.createElement( 'canvas' );
		c.width = w; c.height = h;
		draw( c.getContext( '2d' ), v, w, h, { guides: false } );
		return c;
	}
	function toBlob( c, type, q ) { return new Promise( function ( res ) { c.toBlob( res, type, q ); } ); }
	/* Download mockup: pick front, back or both; each side saves as its own PNG */
	var dlBtn = $( '[data-act="download"]' ), dlPop = $( '[data-dl-pop]' ), dlGo = $( '[data-dl-go]' );
	function sideHasDesign( v ) { return state.layers.some( function ( l ) { return l.pos === v; } ); }
	function dlSync() {
		var any = $$( '[data-dl-view]' ).some( function ( c ) { return c.checked; } ), n = $$( '[data-dl-view]' ).filter( function ( c ) { return c.checked; } ).length;
		dlGo.disabled = ! any;
		dlGo.textContent = n === 2 ? 'Download 2 images' : 'Download';
	}
	function dlOpen( open ) {
		dlPop.hidden = ! open; dlBtn.setAttribute( 'aria-expanded', open ? 'true' : 'false' );
		if ( ! open ) { return; }
		var none = ! state.layers.length;
		$$( '[data-dl-view]' ).forEach( function ( c ) {
			var v = c.getAttribute( 'data-dl-view' ), has = sideHasDesign( v );
			c.checked = has || ( none && v === state.view ); // sides with a design are ticked
			$( '[data-dl-note="' + v + '"]' ).textContent = has ? '' : '· plain';
		} );
		dlSync();
		// Open on whichever side of the button fits on screen (the button sits at the left edge on phones).
		dlPop.classList.remove( 'to-left' );
		if ( dlPop.getBoundingClientRect().left < 8 ) { dlPop.classList.add( 'to-left' ); }
		var first = $( '[data-dl-view]' ); if ( first ) { first.focus( { preventScroll: true } ); }
	}
	dlBtn.addEventListener( 'click', function ( e ) { e.stopPropagation(); dlOpen( dlPop.hidden ); } );
	dlPop.addEventListener( 'change', dlSync );
	dlPop.addEventListener( 'click', function ( e ) { e.stopPropagation(); } );
	document.addEventListener( 'click', function () { if ( ! dlPop.hidden ) { dlOpen( false ); } } );
	document.addEventListener( 'keydown', function ( e ) { if ( e.key === 'Escape' && ! dlPop.hidden ) { dlOpen( false ); dlBtn.focus(); } } );
	dlGo.addEventListener( 'click', function () {
		var views = $$( '[data-dl-view]' ).filter( function ( c ) { return c.checked; } ).map( function ( c ) { return c.getAttribute( 'data-dl-view' ); } );
		if ( ! views.length ) { return; }
		dlOpen( false );
		var name = slug( product( state.product ).name + ' ' + state.colour );
		Promise.all( views.map( function ( v ) { return waitPhoto( photoUrl( v ) ); } ) ).then( function () {
			// One file per side, a moment apart so the browser keeps both downloads.
			return views.reduce( function ( chain, v, i ) {
				return chain.then( function () {
					return toBlob( exportView( v, 1200 ), 'image/png' ).then( function ( b ) {
						var a = document.createElement( 'a' ); a.href = URL.createObjectURL( b ); a.download = 'looma-mockup-' + name + '-' + v + '.png';
						document.body.appendChild( a ); a.click(); a.remove();
						setTimeout( function () { URL.revokeObjectURL( a.href ); }, 4000 );
						return new Promise( function ( r ) { setTimeout( r, i < views.length - 1 ? 450 : 0 ); } );
					} );
				} );
			}, Promise.resolve() );
		} ).then( function () { toast( views.length === 2 ? 'Front and back mockups downloaded.' : POS_LABEL[ views[ 0 ] ] + ' mockup downloaded.' ); } );
	} );

	function usedViews() {
		var v = [];
		if ( state.layers.some( function ( l ) { return l.pos !== 'back'; } ) || ! state.layers.length ) { v.push( 'front' ); }
		if ( state.layers.some( function ( l ) { return l.pos === 'back'; } ) ) { v.push( 'back' ); }
		[ 'left', 'right' ].forEach( function ( s2 ) { if ( state.layers.some( function ( l ) { return l.pos === s2; } ) ) { v.push( s2 ); } } );
		return v;
	}
	/* ---------- send to WhatsApp ---------- */
	// Wait until a t-shirt photo (and its shading map) is ready, so saved products can be drawn too.
	function waitPhoto( url ) {
		var rec = photo( url );
		return new Promise( function ( res ) { ( function chk( n ) { if ( rec.ready || n > 200 ) { res(); } else { setTimeout( function () { chk( n + 1 ); }, 50 ); } } )( 0 ); } );
	}
	function slug( t ) { return String( t ).toLowerCase().replace( /[^a-z0-9]+/g, '-' ).replace( /^-|-$/g, '' ); }
	/* ---------- init ---------- */
	// Enter in a studio box must not send the product form.
	root.addEventListener( 'keydown', function ( e ) { if ( e.key === 'Enter' && e.target.matches( 'input' ) ) { e.preventDefault(); } } );

	/* ---------- link with the product form ---------- */
	window.ptStudio = {
		has: function ( id ) { return CFG.products.some( function ( p ) { return p.id === id; } ); },
		// The T-shirt and colour chosen in the form.
		setProduct: function ( id, col ) {
			if ( ! this.has( id ) ) { return; }
			state.product = id;
			var p = product( id );
			state.colour = p.colours.some( function ( c ) { return c.name === col; } ) ? col : p.display;
			keepTextVisible(); last = snapshot(); update();
		},
		layers: function () { return state.layers.length; },
		// Print size of each side from the design's real size, as Looma's price list names it (Logo = pocket, A6, A5, A4, A3, A2):
		// bigger than A4 → A3, bigger than A3 → A2; smaller than A5 → A6, smaller than A6 → Pocket. { front: { size, w, h } | null, back: … }
		printSizes: function () {
			var out = {};
			POS.forEach( function ( pos ) {
				var b = bbox( pos );
				if ( ! b || state.method[ pos ] === 'emb' ) { out[ pos ] = null; return; }
				var big = pieces( pos ).reduce( function ( m, pc ) { var c = sizeClass( pc ); return [ 'logo', 'a6', 'a5', 'a4', 'a3', 'a2', 'xl' ].indexOf( c ) > [ 'logo', 'a6', 'a5', 'a4', 'a3', 'a2', 'xl' ].indexOf( m ) ? c : m; }, 'logo' );
				out[ pos ] = { size: { logo: 'Logo', a6: 'A6', a5: 'A5', a4: 'A4', a3: 'A3', a2: 'A2', xl: 'A2' }[ big ], w: inch( b.w ), h: inch( b.h ) };
				// front / back with two separate designs: each its own size (main = the bigger one)
				var rk = ranked( pos );
				if ( rk.length === 2 && ( pos === 'front' || pos === 'back' ) ) {
					var nm = { logo: 'Logo', a6: 'A6', a5: 'A5', a4: 'A4', a3: 'A3', a2: 'A2', xl: 'A2' };
					out[ pos ] = { size: nm[ sizeClass( rk[ 0 ] ) ], w: inch( rk[ 0 ].w ), h: inch( rk[ 0 ].h ), size2: nm[ sizeClass( rk[ 1 ] ) ], w2: inch( rk[ 1 ].w ), h2: inch( rk[ 1 ].h ) };
				}
			} );
			return out;
		},
		// The other way round: a print size picked in the form (Logo / A6 / A5 / A4 / A3 / A2) resizes that side's design
		// to the biggest it can be inside that size (proportions kept, top edge and centre kept), within the print area.
		// Returns false when there is nothing on that side.
		fitSize: function ( pos, key, after, piece ) {
			var want = { LOGO: 'logo', POCKET: 'logo', A6: 'a6', A5: 'a5', A4: 'a4', A3: 'a3', A2: 'a2' }[ String( key || '' ).toUpperCase() ];
			// two separate designs on the side: only one of them (0 = the main, bigger one; 1 = the second) takes the size
			var rk = ranked( pos ), only = rk.length === 2 && ( pos === 'front' || pos === 'back' ) ? rk[ piece === 1 ? 1 : 0 ] : null;
			var b = only || bbox( pos ); if ( ! want || ! b || b.w < 0.01 || b.h < 0.01 ) { return false; }
			var z = zone( pos ), rank = CLASSES.indexOf( want );
			// the biggest scale at which the design still counts as that size (same rule as above), within the print area
			var ok = function ( k ) { return CLASSES.indexOf( sizeClass( { w: b.w * k, h: b.h * k } ) ) <= rank && b.w * k <= z.wi - 0.2 && b.h * k <= z.hi - 0.2; };
			var lo = 0.02, hi = 40;
			if ( ! ok( lo ) ) { return false; }
			for ( var i = 0; i < 40; i++ ) { var mid = ( lo + hi ) / 2; if ( ok( mid ) ) { lo = mid; } else { hi = mid; } }
			var k = lo * 0.995;
			var cx = ( b.x0 + b.x1 ) / 2, top = b.y0, tg = [];
			state.layers.forEach( function ( l ) {
				if ( l.pos !== pos || ( only && only.ids.indexOf( l.id ) < 0 ) ) { return; }
				tg.push( { l: l, w: l.w * k, dx: cx + ( l.dx - cx ) * k, dy: top + ( l.dy - top ) * k } );
			} );
			if ( state.view !== pos && POS.indexOf( pos ) >= 0 ) { state.view = pos; update(); }
			springTo( tg, function () { commit(); if ( after ) { after(); } } );
			return true;
		},
		// Custom size: the side's design is made this wide (inches; height follows its shape, top edge and centre kept),
		// at most the print area. after(widthSet, capped). Returns false when there is nothing on that side.
		setWidth: function ( pos, w, after, piece ) {
			var rk = ranked( pos ), only = rk.length === 2 && ( pos === 'front' || pos === 'back' ) && piece !== undefined ? rk[ piece === 1 ? 1 : 0 ] : null;
			var b = only || bbox( pos ); if ( ! b || b.w < 0.01 || ! ( w > 0 ) ) { return false; }
			var z = zone( pos ), k = w / b.w, kmax = Math.min( ( z.wi - 0.2 ) / b.w, ( z.hi - 0.2 ) / b.h ), capped = k > kmax;
			if ( capped ) { k = kmax; }
			var cx = ( b.x0 + b.x1 ) / 2, top = b.y0, tg = [];
			state.layers.forEach( function ( l ) {
				if ( l.pos !== pos || ( only && only.ids.indexOf( l.id ) < 0 ) ) { return; }
				tg.push( { l: l, w: l.w * k, dx: cx + ( l.dx - cx ) * k, dy: top + ( l.dy - top ) * k } );
			} );
			springTo( tg, function () { commit(); if ( after ) { after( b.w * k, capped ); } } );
			return true;
		},
		// Every text on the T-shirt as a print-ready transparent PNG (300 dpi at its size): [{ name, blob, w, h, pos }].
		textFiles: function () {
			var list = state.layers.filter( function ( l ) { return l.kind === 'text'; } );
			return Promise.all( list.map( function ( l ) {
				return loadFont( fontCss( tx( l.t ), 40 ), true ).then( function () {
					var c = textPrintCanvas( l );
					return toBlob( c, 'image/png' ).then( function ( b ) {
						var slug = ( l.t.text || '' ).replace( /[^a-z0-9]+/gi, '-' ).replace( /^-|-$/g, '' ).toLowerCase().slice( 0, 30 );
						return { name: 'text-' + l.pos + ( slug ? '-' + slug : '' ) + '.png', blob: b, w: c.width, h: c.height, pos: l.pos };
					} );
				} );
			} ) );
		},
		// What the texts are now (changes when a text, its font, colour or size changes)
		textSig: function () { return JSON.stringify( state.layers.filter( function ( l ) { return l.kind === 'text'; } ).map( function ( l ) { return [ l.pos, l.t, Math.round( l.w * 10 ) ]; } ) ); },
		// The separate designs of a side, biggest first (at most 2): [{ w, h }] in inches — for the custom size box.
		pieceSizes: function ( pos ) { return ranked( pos ).map( function ( pc ) { return { w: pc.w, h: pc.h }; } ); },
		// The size name a design of w × h inches counts as (Pocket, A6 … A2).
		sizeName: function ( w, h ) { return DTF_NAME[ sizeClass( { w: w, h: h } ) ]; },
		// The biggest print size that fits a place on this T-shirt (a sleeve is small: A6, or A5 on a long sleeve).
		maxSize: function ( pos ) {
			var z = zone( pos );
			return { logo: 'Logo', a6: 'A6', a5: 'A5', a4: 'A4', a3: 'A3', a2: 'A2', xl: 'A2' }[ sizeClass( { w: z.wi - 0.2, h: z.hi - 0.2 } ) ];
		},
		sides: function () { return usedViews(); },
		// Finished mock-ups of the sides with a design (front only when plain): data: URLs, 1200 px wide, WebP.
		mockups: function () {
			var views = usedViews();
			return Promise.all( views.map( function ( v ) { return waitPhoto( photoUrl( v ) ); } ) ).then( function () {
				return views.map( function ( v ) {
					var c = exportView( v, 1200 ), url = c.toDataURL( 'image/webp', 0.86 );
					return url.indexOf( 'data:image/webp' ) === 0 ? url : c.toDataURL( 'image/jpeg', 0.88 ); // older Safari can't write WebP
				} );
			} );
		},
		state: state
	};
	state.colour = product( state.product ).display;
	last = snapshot();
	update();
}() );
