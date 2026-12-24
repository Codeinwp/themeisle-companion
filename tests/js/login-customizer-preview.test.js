const fs = require( 'fs' );
const path = require( 'path' );

const BREAKOUT = 'center;}body{display:none}';

describe( 'login customizer preview', () => {
	const defaultValues = {
		custom_logo_url: '',
		page_bg_image: '',
		page_bg_color: '#f0f0f1',
		page_bg_image_position: 'center',
		page_bg_overlay_blur: 0,
		form_border: '1px solid #c3c4c7',
		form_padding: '26px 24px',
		button_display_below: false,
		button_width: 100,
		button_alignment: 'left',
		nav_font_size: 13,
		logo_url: '',
		logo_title: '',
	};
	let ready;
	let update;

	beforeEach( () => {
		document.head.innerHTML = '';
		document.body.innerHTML = '<div class="login"><div class="wp-login-logo"><a href="#">Logo</a></div></div>';
		window.OBFXData = { defaultValues };
		window.wp = {
			customize: ( id, callback ) => callback( { bind: ( handler ) => ( update = handler ) } ),
		};

		const listen = jest.spyOn( document, 'addEventListener' );
		const source = path.join( __dirname, '../../obfx_modules/login-customizer/js/previewer.js' );
		window.eval( `(() => {${ fs.readFileSync( source, 'utf8' ) }})()` );
		ready = listen.mock.calls.find( ( [ event ] ) => event === 'DOMContentLoaded' )[ 1 ];
		listen.mockRestore();
		document.dispatchEvent( new Event( 'DOMContentLoaded' ) );
	} );

	afterEach( () => {
		document.removeEventListener( 'DOMContentLoaded', ready );
		document.head.innerHTML = '';
		document.body.innerHTML = '';
		delete window.OBFXData;
		delete window.wp;
	} );

	const preview = ( values ) => {
		update( { ...defaultValues, ...values } );

		return document.getElementById( 'obfx-login-customizer-css' );
	};

	const selectors = ( style ) => [ ...style.sheet.cssRules ].map( ( rule ) => rule.selectorText );

	it.each( Object.keys( defaultValues ).filter( ( key ) => ! key.startsWith( 'logo_' ) && key !== 'button_display_below' ) )( 'keeps an unsafe %s inside its declaration', ( key ) => {
		const ordinary = selectors( preview( { button_display_below: true } ) );
		const style = preview( { button_display_below: true, [ key ]: BREAKOUT } );

		expect( style.textContent ).not.toContain( 'body{' );
		expect( selectors( style ) ).toEqual( ordinary );
	} );

	it.each( [ 'red/*', 'red"', 'red\\', 'calc(1px', '1px)', 'url(//example.com/a)', [ BREAKOUT ] ] )( 'falls back to the default for %s', ( value ) => {
		expect( preview( { form_border: value } ).textContent ).toContain( '--obfx-login-form-border: 1px solid #c3c4c7;' );
	} );

	it( 'keeps ordinary values', () => {
		const css = preview( {
			page_bg_color: 'rgba(1, 2, 3, 0.5)',
			form_border: '2px dashed rgba(1,2,3,0.5)',
			form_padding: 'calc(100% - (2 * var(--gap, 10px)))',
			nav_font_size: 20,
			page_bg_image: 'https://example.com/a%20b.jpg?w=1&h=2',
		} ).textContent;

		expect( css ).toContain( '--obfx-login-bg-color: rgba(1, 2, 3, 0.5);' );
		expect( css ).toContain( '--obfx-login-form-border: 2px dashed rgba(1,2,3,0.5);' );
		expect( css ).toContain( '--obfx-login-form-padding: calc(100% - (2 * var(--gap, 10px)));' );
		expect( css ).toContain( '--obfx-login-nav-font-size: 20px;' );
		expect( css ).toContain( '--obfx-login-bg-image: url(https://example.com/a%20b.jpg?w=1&h=2);' );
	} );

	it( 'keeps an address inside its url()', () => {
		const url = 'https://example.com/a);color:red;x:url(b';
		const css = preview( { page_bg_image: url, custom_logo_url: url } ).textContent;

		expect( css.split( 'url(https://example.com/a%29%3Bcolor:red%3Bx:url%28b);' ) ).toHaveLength( 3 );
	} );

	it.each( [
		[ 'a\u2003b.png', 'a%E2%80%83b.png' ],
		[ "a\u202f'b'.png", 'a%E2%80%AF%27b%27.png' ],
		[ 'a\u00a0b.png', 'a%C2%A0b.png' ],
	] )( 'keeps the address of the file %j', ( file, encoded ) => {
		const url = `https://example.com/${ file }`;
		const css = preview( { page_bg_image: url, custom_logo_url: url } ).textContent;

		expect( css.split( `url(https://example.com/${ encoded });` ) ).toHaveLength( 3 );
	} );

	it( 'prints the logo title as text', () => {
		preview( { logo_title: '<img src="x">Title' } );

		const logo = document.querySelector( '.wp-login-logo a' );
		expect( logo.children ).toHaveLength( 0 );
		expect( logo.textContent ).toBe( '<img src="x">Title' );
	} );
} );
