/* Dopo il salvataggio di una tabella dell'Albo mostra gli avvisi del plugin nella stessa pagina. */
( function () {
	'use strict';
	function mostra( avvisi ) {
		var vecchio = document.getElementById( 'pa-albo-avvisi' );
		if ( vecchio ) { vecchio.remove(); }
		if ( ! avvisi.length ) { return; }
		var box = document.createElement( 'div' );
		box.id = 'pa-albo-avvisi';
		box.setAttribute( 'role', 'alert' );
		box.style.cssText = 'position:fixed;right:20px;bottom:20px;z-index:100000;max-width:460px;background:#fff;border-left:4px solid #b32d2e;box-shadow:0 2px 14px rgba(0,0,0,.35);padding:12px 16px';
		avvisi.forEach( function ( t ) { var p = document.createElement( 'p' ); p.textContent = t; box.appendChild( p ); } );
		var b = document.createElement( 'button' );
		b.type = 'button';
		b.className = 'button button-primary';
		b.textContent = 'Ricarica la tabella';
		b.addEventListener( 'click', function () { window.location.reload(); } );
		box.appendChild( b );
		document.body.appendChild( box );
	}
	function chiedi() {
		var d = new FormData();
		d.append( 'action', 'pa_albo_avvisi' );
		d.append( '_ajax_nonce', window.paAlbo.nonce );
		originale.call( window, window.paAlbo.url, { method: 'POST', body: d, credentials: 'same-origin' } )
			.then( function ( r ) { return r.json(); } )
			.then( function ( r ) { if ( r.success ) { mostra( r.data ); } } )
			.catch( function () {} );
	}
	var originale = window.fetch;
	window.fetch = function ( url, opz ) {
		var esito = originale.apply( window, arguments );
		var corpo = opz && opz.body ? ( opz.body instanceof FormData ? opz.body.get( 'action' ) : String( opz.body ) ) : '';
		if ( corpo && corpo.indexOf( 'tablepress_save_table' ) !== -1 ) { esito.then( chiedi, function () {} ); }
		return esito;
	};
}() );
