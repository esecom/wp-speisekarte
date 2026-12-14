/**
 * [ESeCom] Speisekarte – editor (optimized for phones).
 *
 * One state (state.karte), everything is redrawn from it. Saving is deliberately done
 * with a button: every save creates the print PDF again.
 */
( function () {
	'use strict';

	const cfg = window.eskEditor || {};
	const app = document.getElementById( 'esk-app' );
	const api = window.wp.apiFetch;
	const { __, _n, sprintf } = window.wp.i18n;
	const locale = cfg.locale || undefined;
	const decimal = cfg.decimal === '.' ? '.' : ',';

	const state = {
		karte: null,
		pdf: null,
		dirty: false,
		saving: false,
		open: {}, // aufgeklappte Kategorien (id → true)
		filter: '',
	};

	/* ---------- Hilfen ---------- */

	const uid = ( p ) => p + '-' + Math.random().toString( 36 ).slice( 2, 12 );

	function h( tag, attrs, ...children ) {
		const el = document.createElement( tag );
		Object.entries( attrs || {} ).forEach( ( [ k, v ] ) => {
			if ( v === null || v === undefined || v === false ) {
				return;
			}
			if ( k.startsWith( 'on' ) ) {
				el.addEventListener( k.slice( 2 ).toLowerCase(), v );
			} else if ( k === 'class' ) {
				el.className = v;
			} else if ( k === 'value' ) {
				el.value = v;
			} else if ( v === true ) {
				el.setAttribute( k, '' );
			} else {
				el.setAttribute( k, v );
			}
		} );
		children.flat().forEach( ( c ) => {
			if ( c === null || c === undefined || c === false ) {
				return;
			}
			el.append( c instanceof Node ? c : document.createTextNode( String( c ) ) );
		} );
		return el;
	}

	function icon( name ) {
		return h( 'span', { class: 'dashicons dashicons-' + name, 'aria-hidden': 'true' } );
	}

	function btn( label, iconName, onClick, extra ) {
		const opts = Object.assign( { type: 'button', class: 'esk-btn', onClick, title: label, 'aria-label': label }, extra || {} );
		return h( 'button', opts, iconName ? icon( iconName ) : null, extra && extra.text ? h( 'span', {}, label ) : null );
	}

	function formatDate( mysql ) {
		if ( ! mysql ) {
			return '';
		}
		const d = new Date( mysql.replace( ' ', 'T' ) );
		return d.toLocaleDateString( locale ) + ' ' + d.toLocaleTimeString( locale, { hour: '2-digit', minute: '2-digit' } );
	}

	function toast( text, type ) {
		const el = h( 'div', { class: 'esk-toast esk-toast-' + ( type || 'ok' ), role: 'status' }, text );
		document.body.append( el );
		setTimeout( () => el.classList.add( 'is-out' ), 3200 );
		setTimeout( () => el.remove(), 3800 );
	}

	function markDirty() {
		state.dirty = true;
		renderBar();
	}

	function move( list, index, dir ) {
		const to = index + dir;
		if ( to < 0 || to >= list.length ) {
			return;
		}
		[ list[ index ], list[ to ] ] = [ list[ to ], list[ index ] ];
		markDirty();
		render();
	}

	/* ---------- Laden / Speichern ---------- */

	function load() {
		api( { path: cfg.ns + '/karte' } )
			.then( ( res ) => {
				state.karte = res.karte;
				state.pdf = res.pdf;
				state.dirty = false;
				render();
			} )
			.catch( ( e ) => {
				app.textContent = sprintf( /* translators: %s: error message */ __( 'The menu could not be loaded: %s', 'esecom-speisekarte' ), e.message || e.code );
			} );
	}

	function save( force ) {
		if ( state.saving ) {
			return;
		}
		state.saving = true;
		renderBar();

		api( {
			path: cfg.ns + '/karte',
			method: 'PUT',
			data: {
				revision: state.karte.revision,
				erzwingen: !! force,
				kategorien: state.karte.kategorien,
			},
		} )
			.then( ( res ) => {
				state.karte = res.karte;
				state.pdf = res.pdf;
				state.dirty = false;
				toast(
					res.pdf && res.pdf.fehler
						? sprintf( /* translators: %s: error message */ __( 'Saved – PDF error: %s', 'esecom-speisekarte' ), res.pdf.fehler )
						: __( 'Saved, the PDF is up to date.', 'esecom-speisekarte' ),
					res.pdf && res.pdf.fehler ? 'error' : 'ok'
				);
			} )
			.catch( ( e ) => {
				if ( e.code === 'esecom_speisekarte_conflict' ) {
					confirmDialog(
						e.message,
						__( 'Save your version anyway? The other change goes to the history and can be restored.', 'esecom-speisekarte' ),
						__( 'Save my version', 'esecom-speisekarte' ),
						() => {
							state.saving = false;
							save( true );
						}
					);
				} else {
					toast( sprintf( /* translators: %s: error message */ __( 'Not saved: %s', 'esecom-speisekarte' ), e.message || e.code ), 'error' );
				}
			} )
			.finally( () => {
				state.saving = false;
				render();
			} );
	}

	window.addEventListener( 'beforeunload', ( ev ) => {
		if ( state.dirty ) {
			ev.preventDefault();
			ev.returnValue = '';
		}
	} );

	/* ---------- Kopfleiste ---------- */

	function renderBar() {
		const bar = app.querySelector( '.esk-bar' );
		if ( ! bar ) {
			return;
		}
		bar.replaceWith( buildBar() );
	}

	function buildBar() {
		let status;
		if ( state.saving ) {
			status = h( 'span', { class: 'esk-status is-busy' }, __( 'Saving, creating PDF …', 'esecom-speisekarte' ) );
		} else if ( state.dirty ) {
			status = h( 'span', { class: 'esk-status is-dirty' }, __( 'Unsaved changes', 'esecom-speisekarte' ) );
		} else {
			status = h( 'span', { class: 'esk-status is-ok' }, '✓ ' + __( 'Saved', 'esecom-speisekarte' ) );
		}

		return h(
			'div',
			{ class: 'esk-bar' },
			h( 'div', { class: 'esk-bar-title' }, h( 'strong', {}, __( 'Menu', 'esecom-speisekarte' ) ), status ),
			h(
				'button',
				{ type: 'button', class: 'esk-save', disabled: ! state.dirty || state.saving, onClick: () => save( false ) },
				icon( 'saved' ),
				' ' + __( 'Save', 'esecom-speisekarte' )
			)
		);
	}

	/* ---------- Hauptansicht ---------- */

	function render() {
		const scroll = window.scrollY;
		app.innerHTML = '';
		app.append( buildBar(), buildPdfBox(), buildSearch() );

		const list = h( 'div', { class: 'esk-cats' } );
		const q = state.filter.trim().toLowerCase();

		state.karte.kategorien.forEach( ( cat, ci ) => {
			list.append( buildCategory( cat, ci, q ) );
		} );

		app.append(
			list,
			h(
				'div',
				{ class: 'esk-add-cat' },
				h( 'button', { type: 'button', class: 'esk-btn-wide', onClick: addCategory }, icon( 'plus-alt2' ), ' ' + __( 'New category', 'esecom-speisekarte' ) )
			),
			buildFooter()
		);
		window.scrollTo( 0, scroll );
	}

	function buildPdfBox() {
		const p = state.pdf || {};
		const box = h( 'div', { class: 'esk-pdf-box' } );

		if ( p.fehler ) {
			box.append( h( 'p', { class: 'esk-warn' }, sprintf( /* translators: %s: error message */ __( 'The PDF could not be created: %s', 'esecom-speisekarte' ), p.fehler ) ) );
		}
		if ( p.warnung ) {
			box.append( h( 'p', { class: 'esk-warn' }, p.warnung ) );
		}

		if ( p.url ) {
			box.append(
				h(
					'p',
					{ class: 'esk-pdf-info' },
					icon( 'pdf' ),
					' ',
					[
						sprintf( /* translators: %d: number of pages */ _n( '%d page', '%d pages', p.seiten, 'esecom-speisekarte' ), p.seiten ),
						p.format,
						p.schrift ? sprintf( /* translators: %s: font size */ __( 'font %s pt', 'esecom-speisekarte' ), Number( p.schrift ).toLocaleString( locale ) ) : null,
						formatDate( p.erstellt ),
					]
						.filter( Boolean )
						.join( ' · ' )
				),
				h(
					'div',
					{ class: 'esk-pdf-links' },
					h( 'a', { class: 'esk-btn-wide', href: p.url, target: '_blank', rel: 'noopener' }, icon( 'visibility' ), ' ' + __( 'View PDF', 'esecom-speisekarte' ) ),
					p.url_druck ? h( 'a', { class: 'esk-btn-wide', href: p.url_druck, target: '_blank', rel: 'noopener' }, icon( 'printer' ), ' ' + __( 'Print version', 'esecom-speisekarte' ) ) : null
				)
			);
			if ( p.url_druck ) {
				box.append( h( 'p', { class: 'esk-hint' }, sprintf( /* translators: %s: print instruction */ __( 'Print version: %s', 'esecom-speisekarte' ), p.druck ) ) );
			}
		}

		if ( state.dirty ) {
			box.append( h( 'p', { class: 'esk-hint' }, __( 'The PDF is created again automatically when you save.', 'esecom-speisekarte' ) ) );
		}
		return box;
	}

	function buildSearch() {
		const input = h( 'input', {
			type: 'search',
			class: 'esk-search',
			placeholder: __( 'Search dish (name or number) …', 'esecom-speisekarte' ),
			value: state.filter,
			'aria-label': __( 'Search dish', 'esecom-speisekarte' ),
			onInput: ( ev ) => {
				state.filter = ev.target.value;
				const pos = ev.target.selectionStart;
				render();
				const el = app.querySelector( '.esk-search' );
				el.focus();
				el.setSelectionRange( pos, pos );
			},
		} );
		return h( 'div', { class: 'esk-search-wrap' }, input );
	}

	function matches( dish, q ) {
		return ! q || dish.name.toLowerCase().includes( q ) || String( dish.nr ).toLowerCase() === q || dish.beschreibung.toLowerCase().includes( q );
	}

	function buildCategory( cat, ci, q ) {
		const dishes = cat.gerichte.map( ( d, i ) => [ d, i ] ).filter( ( [ d ] ) => matches( d, q ) );
		if ( q && ! dishes.length ) {
			return null;
		}

		const open = q ? true : !! state.open[ cat.id ];
		const hidden = cat.gerichte.filter( ( d ) => ! d.aktiv ).length;

		const head = h(
			'div',
			{ class: 'esk-cat-head' },
			h(
				'button',
				{
					type: 'button',
					class: 'esk-cat-toggle',
					'aria-expanded': open ? 'true' : 'false',
					onClick: () => {
						state.open[ cat.id ] = ! open;
						render();
					},
				},
				icon( open ? 'arrow-down-alt2' : 'arrow-right-alt2' ),
				h( 'span', { class: 'esk-cat-name' }, cat.titel ),
				h( 'span', { class: 'esk-count' }, cat.gerichte.length + ( hidden ? ' · ' + sprintf( /* translators: %d: number of hidden dishes */ __( '%d hidden', 'esecom-speisekarte' ), hidden ) : '' ) ),
				! cat.aktiv ? h( 'span', { class: 'esk-badge' }, __( 'hidden', 'esecom-speisekarte' ) ) : null
			),
			h(
				'div',
				{ class: 'esk-cat-tools' },
				btn( __( 'Move category up', 'esecom-speisekarte' ), 'arrow-up-alt', () => move( state.karte.kategorien, ci, -1 ), { disabled: ci === 0 } ),
				btn( __( 'Move category down', 'esecom-speisekarte' ), 'arrow-down-alt', () => move( state.karte.kategorien, ci, 1 ), { disabled: ci === state.karte.kategorien.length - 1 } ),
				btn( __( 'Edit category', 'esecom-speisekarte' ), 'edit', () => editCategory( ci ) )
			)
		);

		const box = h( 'section', { class: 'esk-cat' + ( cat.aktiv ? '' : ' is-off' ) }, head );

		if ( open ) {
			const ul = h( 'ul', { class: 'esk-dishes' } );
			dishes.forEach( ( [ d, di ] ) => ul.append( buildDishRow( cat, d, di ) ) );
			box.append( ul );
			if ( ! q ) {
				box.append( h( 'button', { type: 'button', class: 'esk-btn-wide esk-add-dish', onClick: () => editDish( ci, -1 ) }, icon( 'plus' ), ' ' + __( 'Add dish', 'esecom-speisekarte' ) ) );
			}
		}
		return box;
	}

	function buildDishRow( cat, d, di ) {
		const ci = state.karte.kategorien.indexOf( cat );
		return h(
			'li',
			{ class: 'esk-dish' + ( d.aktiv ? '' : ' is-off' ) },
			h(
				'button',
				{ type: 'button', class: 'esk-dish-main', onClick: () => editDish( ci, di ), 'aria-label': sprintf( /* translators: %s: dish name */ __( 'Edit %s', 'esecom-speisekarte' ), d.name ) },
				h( 'span', { class: 'esk-nr' }, d.nr ),
				h( 'span', { class: 'esk-dish-text' }, h( 'span', { class: 'esk-dish-name' }, d.name ), d.beschreibung ? h( 'span', { class: 'esk-dish-desc' }, d.beschreibung ) : null ),
				h( 'span', { class: 'esk-price' }, d.preis )
			),
			h(
				'label',
				{ class: 'esk-switch', title: d.aktiv ? __( 'On the menu – tap to hide', 'esecom-speisekarte' ) : __( 'Hidden – tap to show', 'esecom-speisekarte' ) },
				h( 'input', {
					type: 'checkbox',
					checked: d.aktiv,
					'aria-label': sprintf( /* translators: %s: dish name */ __( '%s on the menu', 'esecom-speisekarte' ), d.name ),
					onChange: ( ev ) => {
						d.aktiv = ev.target.checked;
						markDirty();
						render();
					},
				} ),
				h( 'span', { class: 'esk-switch-ui', 'aria-hidden': 'true' } )
			)
		);
	}

	function buildFooter() {
		const k = state.karte;
		return h(
			'div',
			{ class: 'esk-footer' },
			k.revision
				? h(
					'p',
					{},
					k.geaendert_von
						? sprintf( /* translators: 1: revision number, 2: date and time, 3: user name */ __( 'Revision %1$d, last changed %2$s by %3$s', 'esecom-speisekarte' ), k.revision, formatDate( k.geaendert ), k.geaendert_von )
						: sprintf( /* translators: 1: revision number, 2: date and time */ __( 'Revision %1$d, last changed %2$s', 'esecom-speisekarte' ), k.revision, formatDate( k.geaendert ) )
				)
				: null,
			h(
				'p',
				{},
				h( 'button', { type: 'button', class: 'button-link', onClick: showHistory }, __( 'History / restore an earlier revision', 'esecom-speisekarte' ) ),
				cfg.menuUrl ? [ ' · ', h( 'a', { href: cfg.menuUrl, target: '_blank' }, __( 'Menu on the website', 'esecom-speisekarte' ) ) ] : null,
				cfg.settingsUrl ? [ ' · ', h( 'a', { href: cfg.settingsUrl }, __( 'Settings (print format, texts)', 'esecom-speisekarte' ) ) ] : null
			)
		);
	}

	/* ---------- Dialoge ---------- */

	function sheet( title, body, actions ) {
		const close = () => {
			overlay.remove();
			document.body.classList.remove( 'esk-noscroll' );
		};
		const overlay = h(
			'div',
			{
				class: 'esk-overlay',
				onClick: ( ev ) => {
					if ( ev.target === overlay ) {
						close();
					}
				},
			},
			h(
				'div',
				{ class: 'esk-sheet', role: 'dialog', 'aria-modal': 'true', 'aria-label': title },
				h( 'div', { class: 'esk-sheet-head' }, h( 'h2', {}, title ), btn( __( 'Close', 'esecom-speisekarte' ), 'no-alt', () => close() ) ),
				h( 'div', { class: 'esk-sheet-body' }, body ),
				h( 'div', { class: 'esk-sheet-actions' }, actions( close ) )
			)
		);
		overlay.addEventListener( 'keydown', ( ev ) => {
			if ( ev.key === 'Escape' ) {
				close();
			}
		} );
		document.body.append( overlay );
		document.body.classList.add( 'esk-noscroll' );
		const first = overlay.querySelector( 'input, textarea, select' );
		if ( first && window.matchMedia( '(hover: hover)' ).matches ) {
			first.focus();
		}
		return close;
	}

	function field( label, input, hint ) {
		return h( 'label', { class: 'esk-field' }, h( 'span', { class: 'esk-label' }, label ), input, hint ? h( 'span', { class: 'esk-hint' }, hint ) : null );
	}

	function confirmDialog( title, text, okLabel, onOk ) {
		sheet( title, h( 'p', {}, text ), ( close ) => [
			h( 'button', { type: 'button', class: 'esk-btn-wide', onClick: close }, __( 'Cancel', 'esecom-speisekarte' ) ),
			h(
				'button',
				{
					type: 'button',
					class: 'esk-btn-wide is-danger',
					onClick: () => {
						close();
						onOk();
					},
				},
				okLabel
			),
		] );
	}

	function editDish( ci, di ) {
		const cat = state.karte.kategorien[ ci ];
		const isNew = di < 0;
		const d = isNew ? { id: uid( 'g' ), nr: '', name: '', beschreibung: '', preis: '', kennzeichnung: '', aktiv: true } : Object.assign( {}, cat.gerichte[ di ] );

		const f = {
			nr: h( 'input', { type: 'text', inputmode: 'numeric', value: d.nr, maxlength: 10, autocomplete: 'off' } ),
			name: h( 'input', { type: 'text', value: d.name, maxlength: 120, required: true, autocomplete: 'off' } ),
			beschreibung: h( 'textarea', { rows: 2, maxlength: 300 } ),
			preis: h( 'input', { type: 'text', inputmode: 'decimal', value: d.preis, maxlength: 30, placeholder: __( 'e.g. 12.90 or market price', 'esecom-speisekarte' ), autocomplete: 'off' } ),
			kennzeichnung: h( 'input', { type: 'text', value: d.kennzeichnung, maxlength: 40, placeholder: __( 'e.g. 1,3,A', 'esecom-speisekarte' ), autocomplete: 'off' } ),
			aktiv: h( 'input', { type: 'checkbox', checked: d.aktiv } ),
		};
		f.beschreibung.value = d.beschreibung;

		const body = h(
			'div',
			{ class: 'esk-form' },
			h(
				'div',
				{ class: 'esk-row' },
				field( __( 'No.', 'esecom-speisekarte' ), f.nr ),
				field( cfg.currency ? sprintf( /* translators: %s: currency symbol */ __( 'Price (%s)', 'esecom-speisekarte' ), cfg.currency ) : __( 'Price', 'esecom-speisekarte' ), f.preis )
			),
			field( __( 'Name', 'esecom-speisekarte' ), f.name ),
			field( __( 'Description', 'esecom-speisekarte' ), f.beschreibung, __( 'Ingredients or translation, keep it short – shown in small print below the name.', 'esecom-speisekarte' ) ),
			field( __( 'Labels', 'esecom-speisekarte' ), f.kennzeichnung, __( 'Additives/allergens as codes (legend in the settings).', 'esecom-speisekarte' ) ),
			h( 'label', { class: 'esk-check' }, f.aktiv, ' ' + __( 'On the menu (off = hidden for now, e.g. sold out)', 'esecom-speisekarte' ) ),
			isNew ? null : h(
				'div',
				{ class: 'esk-move' },
				h( 'span', { class: 'esk-label' }, __( 'Move', 'esecom-speisekarte' ) ),
				h(
					'select',
					{
						class: 'esk-move-cat',
						'aria-label': __( 'Move to another category', 'esecom-speisekarte' ),
						onChange: ( ev ) => {
							const target = state.karte.kategorien[ +ev.target.value ];
							if ( target && target !== cat ) {
								collect();
								cat.gerichte.splice( di, 1 );
								target.gerichte.push( d );
								state.open[ target.id ] = true;
								markDirty();
								closeFn();
								render();
								toast( sprintf( /* translators: 1: dish name, 2: category */ __( '"%1$s" moved to %2$s.', 'esecom-speisekarte' ), d.name, target.titel ) );
							}
						},
					},
					state.karte.kategorien.map( ( c, i ) => h( 'option', { value: i, selected: i === ci }, c === cat ? sprintf( /* translators: %s: category */ __( 'In "%s"', 'esecom-speisekarte' ), c.titel ) : sprintf( /* translators: %s: category */ __( 'to "%s"', 'esecom-speisekarte' ), c.titel ) ) )
				),
				h(
					'div',
					{ class: 'esk-move-btns' },
					btn( __( 'Move up', 'esecom-speisekarte' ), 'arrow-up-alt', () => {
						move( cat.gerichte, di, -1 );
						closeFn();
					}, { disabled: di === 0, text: true } ),
					btn( __( 'Move down', 'esecom-speisekarte' ), 'arrow-down-alt', () => {
						move( cat.gerichte, di, 1 );
						closeFn();
					}, { disabled: di === cat.gerichte.length - 1, text: true } )
				)
			)
		);

		function collect() {
			d.nr = f.nr.value.trim();
			d.name = f.name.value.trim();
			d.beschreibung = f.beschreibung.value.replace( /\s+/g, ' ' ).trim();
			d.preis = normalizePrice( f.preis.value );
			d.kennzeichnung = f.kennzeichnung.value.trim();
			d.aktiv = f.aktiv.checked;
		}

		const closeFn = sheet( isNew ? sprintf( /* translators: %s: category */ __( 'New dish in %s', 'esecom-speisekarte' ), cat.titel ) : __( 'Edit dish', 'esecom-speisekarte' ), body, ( close ) => [
			isNew ? null : h(
				'button',
				{
					type: 'button',
					class: 'esk-btn-wide is-danger',
					onClick: () =>
						confirmDialog( __( 'Delete dish?', 'esecom-speisekarte' ), sprintf( /* translators: %s: dish name */ __( '"%s" will be removed. You can undo this via the history.', 'esecom-speisekarte' ), d.name ), __( 'Delete', 'esecom-speisekarte' ), () => {
							cat.gerichte.splice( di, 1 );
							close();
							markDirty();
							render();
						} ),
				},
				icon( 'trash' ),
				' ' + __( 'Delete', 'esecom-speisekarte' )
			),
			h(
				'button',
				{
					type: 'button',
					class: 'esk-btn-wide is-primary',
					onClick: () => {
						collect();
						if ( ! d.name ) {
							f.name.focus();
							f.name.classList.add( 'is-invalid' );
							return;
						}
						if ( ! priceOk( d.preis ) ) {
							f.preis.focus();
							f.preis.classList.add( 'is-invalid' );
							toast( sprintf( /* translators: %s: example price */ __( 'Please enter the price like "%s" – or as text, e.g. "market price".', 'esecom-speisekarte' ), '12' + decimal + '90' ), 'error' );
							return;
						}
						if ( isNew ) {
							cat.gerichte.push( d );
						} else {
							cat.gerichte[ di ] = d;
						}
						close();
						markDirty();
						render();
					},
				},
				__( 'Apply', 'esecom-speisekarte' )
			),
		] );
	}

	// Valid: empty, "12,90"/"12.90" or text with letters ("market price", "from 9.90"). Invalid: number salad like "10,9011.5".
	function priceOk( v ) {
		return v === '' || /^\d{1,5}[.,]\d{2}$/.test( v ) || /\p{L}{2,}/u.test( v.replace( /EUR|CHF|USD|GBP/g, '' ) );
	}

	// Same rules as Repository::price() on the server.
	function normalizePrice( v ) {
		const plain = v.replace( /[^\d.,]/g, '' );
		const letters = /\p{L}{2,}/u.test( v.replace( /EUR|CHF|USD|GBP/g, '' ) );
		if ( plain && ! letters && /^\d{1,5}([.,]\d{1,2})?$/.test( plain ) ) {
			return Number( plain.replace( ',', '.' ) ).toFixed( 2 ).replace( '.', decimal );
		}
		return v.trim();
	}

	function editCategory( ci ) {
		const isNew = ci < 0;
		const cat = isNew ? { id: uid( 'k' ), titel: '', untertitel: '', hinweis: '', umbruch: '', aktiv: true, gerichte: [] } : state.karte.kategorien[ ci ];

		const f = {
			titel: h( 'input', { type: 'text', value: cat.titel, maxlength: 120, autocomplete: 'off' } ),
			untertitel: h( 'input', { type: 'text', value: cat.untertitel, maxlength: 120, placeholder: __( 'e.g. Starters', 'esecom-speisekarte' ), autocomplete: 'off' } ),
			hinweis: h( 'textarea', { rows: 2, maxlength: 400 } ),
			umbruch: h(
				'select',
				{},
				[
					[ '', __( 'automatic', 'esecom-speisekarte' ) ],
					[ 'spalte', __( 'start in a new column', 'esecom-speisekarte' ) ],
					[ 'seite', __( 'start on a new page', 'esecom-speisekarte' ) ],
				].map( ( [ v, l ] ) => h( 'option', { value: v, selected: cat.umbruch === v }, l ) )
			),
			aktiv: h( 'input', { type: 'checkbox', checked: cat.aktiv } ),
		};
		f.hinweis.value = cat.hinweis;

		const body = h(
			'div',
			{ class: 'esk-form' },
			field( __( 'Title', 'esecom-speisekarte' ), f.titel ),
			field( __( 'Subtitle', 'esecom-speisekarte' ), f.untertitel ),
			field( __( 'Note below the category', 'esecom-speisekarte' ), f.hinweis, __( 'e.g. "Served with …"', 'esecom-speisekarte' ) ),
			field( __( 'In the PDF', 'esecom-speisekarte' ), f.umbruch ),
			h( 'label', { class: 'esk-check' }, f.aktiv, ' ' + __( 'Show category', 'esecom-speisekarte' ) )
		);

		sheet( isNew ? __( 'New category', 'esecom-speisekarte' ) : __( 'Edit category', 'esecom-speisekarte' ), body, ( close ) => [
			isNew ? null : h(
				'button',
				{
					type: 'button',
					class: 'esk-btn-wide is-danger',
					onClick: () =>
						confirmDialog(
							__( 'Delete category?', 'esecom-speisekarte' ),
							sprintf(
								/* translators: 1: category, 2: number of dishes */
								_n( '"%1$s" with %2$d dish will be removed. You can undo this via the history.', '"%1$s" with %2$d dishes will be removed. You can undo this via the history.', cat.gerichte.length, 'esecom-speisekarte' ),
								cat.titel,
								cat.gerichte.length
							),
							__( 'Delete', 'esecom-speisekarte' ),
							() => {
								state.karte.kategorien.splice( ci, 1 );
								close();
								markDirty();
								render();
							}
						),
				},
				icon( 'trash' ),
				' ' + __( 'Delete', 'esecom-speisekarte' )
			),
			h(
				'button',
				{
					type: 'button',
					class: 'esk-btn-wide is-primary',
					onClick: () => {
						const titel = f.titel.value.trim();
						if ( ! titel ) {
							f.titel.focus();
							f.titel.classList.add( 'is-invalid' );
							return;
						}
						cat.titel = titel;
						cat.untertitel = f.untertitel.value.trim();
						cat.hinweis = f.hinweis.value.replace( /\s+/g, ' ' ).trim();
						cat.umbruch = f.umbruch.value;
						cat.aktiv = f.aktiv.checked;
						if ( isNew ) {
							state.karte.kategorien.push( cat );
							state.open[ cat.id ] = true;
						}
						close();
						markDirty();
						render();
					},
				},
				__( 'Apply', 'esecom-speisekarte' )
			),
		] );
	}

	function addCategory() {
		editCategory( -1 );
	}

	function showHistory() {
		const body = h( 'div', { class: 'esk-history' }, h( 'p', {}, __( 'Loading …', 'esecom-speisekarte' ) ) );

		const closeFn = sheet( __( 'History', 'esecom-speisekarte' ), body, ( close ) => [ h( 'button', { type: 'button', class: 'esk-btn-wide', onClick: close }, __( 'Close', 'esecom-speisekarte' ) ) ] );

		api( { path: cfg.ns + '/verlauf' } ).then( ( list ) => {
			body.innerHTML = '';
			if ( ! list.length ) {
				body.append( h( 'p', {}, __( 'No earlier revisions yet.', 'esecom-speisekarte' ) ) );
				return;
			}
			body.append( h( 'p', { class: 'esk-hint' }, __( 'Restoring loads the revision into the editor. It only becomes current again when you save.', 'esecom-speisekarte' ) ) );
			const ul = h( 'ul', { class: 'esk-history-list' } );
			list.forEach( ( v ) =>
				ul.append(
					h(
						'li',
						{},
						h(
							'span',
							{},
							h( 'strong', {}, sprintf( /* translators: %d: revision number */ __( 'Revision %d', 'esecom-speisekarte' ), v.revision ) ),
							h( 'br' ),
							[ formatDate( v.geaendert ), v.geaendert_von, sprintf( /* translators: %d: number of dishes */ _n( '%d dish', '%d dishes', v.gerichte, 'esecom-speisekarte' ), v.gerichte ) ].join( ' · ' )
						),
						h(
							'button',
							{
								type: 'button',
								class: 'esk-btn-wide',
								onClick: () =>
									api( { path: cfg.ns + '/verlauf/' + v.revision } ).then( ( entry ) => {
										state.karte.kategorien = entry.kategorien;
										closeFn();
										markDirty();
										render();
										toast( sprintf( /* translators: %d: revision number */ __( 'Revision %d loaded – save to apply it.', 'esecom-speisekarte' ), v.revision ) );
									} ),
							},
							__( 'Restore', 'esecom-speisekarte' )
						)
					)
				)
			);
			body.append( ul );
		} );
	}

	load();
}() );
