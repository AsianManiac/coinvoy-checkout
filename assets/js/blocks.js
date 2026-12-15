/**
 * Coinvoy Checkout — Cart & Checkout blocks: registers the crypto payment method.
 * Plain ES5 + wp.element, no build step.
 */
( function () {
	'use strict';

	var registry = window.wc && window.wc.wcBlocksRegistry;
	var settings = window.wc && window.wc.wcSettings;
	var element = window.wp && window.wp.element;
	var entities = window.wp && window.wp.htmlEntities;

	if ( ! registry || ! settings || ! element ) {
		return;
	}

	var h = element.createElement;
	var useState = element.useState;
	var useEffect = element.useEffect;
	var useRef = element.useRef;
	var decode = entities && entities.decodeEntities ? entities.decodeEntities : function ( s ) {
		return s;
	};

	function data( id ) {
		return settings.getSetting( id + '_data', null );
	}

	function Label( props ) {
		var d = props.data;
		return h(
			'span',
			{ className: 'coinvoy-block-label', style: { display: 'inline-flex', alignItems: 'center', gap: '8px', width: '100%' } },
			h( 'span', null, decode( d.title || '' ) ),
			d.icon ? h( 'img', { src: d.icon, alt: '', style: { height: '22px', width: 'auto', marginLeft: 'auto' } } ) : null
		);
	}

	function Description( props ) {
		var text = decode( props.data.description || '' );
		return text ? h( 'p', { style: { marginTop: 0 } }, text ) : null;
	}

	/* ---------- Crypto: description + coin picker ---------- */

	function CryptoContent( props ) {
		var d = props.data;
		var coins = d.coins || [];
		var first = coins.length ? coins[ 0 ].id : '';
		var selectedState = useState( first );
		var selected = selectedState[ 0 ];
		var setSelected = selectedState[ 1 ];
		var termState = useState( '' );
		var term = termState[ 0 ];
		var setTerm = termState[ 1 ];
		var ref = useRef( selected );
		ref.current = selected;

		var onPaymentSetup = props.eventRegistration && props.eventRegistration.onPaymentSetup;
		var responseTypes = props.emitResponse && props.emitResponse.responseTypes;

		useEffect(
			function () {
				if ( ! onPaymentSetup ) {
					return undefined;
				}
				return onPaymentSetup( function () {
					if ( ! ref.current ) {
						return { type: responseTypes.ERROR, message: d.i18n.none };
					}
					return {
						type: responseTypes.SUCCESS,
						meta: { paymentMethodData: { coinvoy_coin: ref.current } },
					};
				} );
			},
			[ onPaymentSetup, responseTypes ]
		);

		// Cart total in major units, for the "≈ amount" next to each coin.
		var totals = props.billing && props.billing.cartTotal;
		var minor = props.billing && props.billing.currency ? props.billing.currency.minorUnit : 2;
		var total = totals ? parseInt( totals.value, 10 ) / Math.pow( 10, minor || 0 ) : 0;
		function estimate( c ) {
			if ( ! total || ! c.rate ) {
				return '';
			}
			var amount = ( total / c.rate ).toFixed( c.decimals || 6 );
			if ( amount.indexOf( '.' ) !== -1 ) {
				amount = amount.replace( /0+$/, '' ).replace( /\.$/, '' );
			}
			return '≈ ' + amount + ' ' + c.ticker;
		}
		var anyEstimate = total > 0 && coins.some( function ( c ) {
			return c.rate > 0;
		} );

		var needle = term.trim().toLowerCase();
		var list = coins.filter( function ( c ) {
			return ! needle || ( c.ticker + ' ' + c.network ).toLowerCase().indexOf( needle ) !== -1;
		} );

		return h(
			'div',
			null,
			h( Description, { data: d } ),
			coins.length > 1
				? h(
						'fieldset',
						{ className: 'coinvoy-coin-picker' },
						h( 'legend', { className: 'coinvoy-coin-picker__legend' }, d.i18n.choose ),
						coins.length > 8
							? h( 'input', {
									type: 'search',
									className: 'coinvoy-coin-picker__search',
									placeholder: d.i18n.search,
									'aria-label': d.i18n.search,
									value: term,
									onChange: function ( e ) {
										setTerm( e.target.value );
									},
							  } )
							: null,
						h(
							'div',
							{ className: 'coinvoy-coin-picker__list', role: 'radiogroup' },
							list.map( function ( c ) {
								return h(
									'label',
									{ key: c.id, className: 'coinvoy-coin' + ( selected === c.id ? ' is-checked' : '' ) },
									h( 'input', {
										type: 'radio',
										name: 'coinvoy_coin_block',
										value: c.id,
										checked: selected === c.id,
										onChange: function () {
											setSelected( c.id );
										},
									} ),
									c.logo
										? h( 'img', { className: 'coinvoy-coin__logo', src: c.logo, alt: '', width: 24, height: 24, loading: 'lazy' } )
										: h( 'span', { className: 'coinvoy-coin__logo coinvoy-coin__logo--blank', 'aria-hidden': 'true' }, c.ticker.charAt( 0 ) ),
									h(
										'span',
										{ className: 'coinvoy-coin__text' },
										h( 'span', { className: 'coinvoy-coin__ticker' }, c.ticker ),
										h( 'span', { className: 'coinvoy-coin__network' }, c.network )
									),
									estimate( c ) ? h( 'span', { className: 'coinvoy-coin__estimate' }, estimate( c ) ) : null
								);
							} )
						),
						anyEstimate ? h( 'p', { className: 'coinvoy-coin-picker__note' }, d.i18n.note ) : null
				  )
				: null
		);
	}

	/* ---------- Registration ---------- */

	var crypto = data( 'coinvoy' );
	if ( crypto ) {
		registry.registerPaymentMethod( {
			name: 'coinvoy',
			paymentMethodId: 'coinvoy',
			label: h( Label, { data: crypto } ),
			ariaLabel: decode( crypto.title || 'Crypto' ),
			content: h( CryptoContent, { data: crypto } ),
			edit: h( Description, { data: crypto } ),
			canMakePayment: function () {
				return ( crypto.coins || [] ).length > 0;
			},
			supports: { features: crypto.supports || [ 'products' ] },
		} );
	}
} )();
