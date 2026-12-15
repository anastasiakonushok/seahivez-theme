import { initNavigation } from './navigation.js';
import { initHeader } from './header.js';
import { initReveal } from './reveal.js';
import { initGallery } from './gallery.js';
import { initFaq } from './faq.js';
import { initMap } from './map.js';
import { initCharterCalculator, initExtrasPageCalculator } from './charter-calculator.js';
import { initCheckoutAvailability } from './checkout-availability.js';
import { initCheckoutPrepareNonce } from './checkout-prepare.js';
import { initWeatherCard } from './weather-card.js';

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
	initCheckoutPrepareNonce();
	initWeatherCard();

	if ( document.querySelector( '[data-checkout-phone]' ) ) {
		import( './checkout-phone.js' ).then( ( module ) => {
			module.initCheckoutPhone();
		} );
	}
} );
