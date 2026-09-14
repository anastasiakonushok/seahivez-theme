import { initNavigation } from './navigation.js';
import { initHeader } from './header.js';
import { initReveal } from './reveal.js';
import { initGallery } from './gallery.js';
import { initFaq } from './faq.js';
import { initMap } from './map.js';
import { initCharterCalculator, initExtrasPageCalculator } from './charter-calculator.js';
import { initCheckoutAvailability } from './checkout-availability.js';

document.addEventListener( 'DOMContentLoaded', () => {
	initNavigation();
	initHeader();
	initReveal();
	initGallery();
	initFaq();
	initMap();
	initCharterCalculator();
	initExtrasPageCalculator();
	initCheckoutAvailability();

	if ( document.querySelector( '[data-checkout-phone]' ) ) {
		import( './checkout-phone.js' ).then( ( module ) => {
			module.initCheckoutPhone();
		} );
	}
} );
