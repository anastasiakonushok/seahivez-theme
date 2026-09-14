/**
 * Checkout date/availability against Google Calendar.
 */

/**
 * @param {unknown} value
 * @returns {Record<string, unknown>}
 */
function asRecord( value ) {
	return value && typeof value === 'object' ? /** @type {Record<string, unknown>} */ ( value ) : {};
}

/**
 * @param {string} date
 * @returns {string}
 */
function formatDisplayDate( date ) {
	const match = /^(\d{4})-(\d{2})-(\d{2})$/.exec( date );

	if ( ! match ) {
		return date;
	}

	const parsed = new Date( `${ match[1] }-${ match[2] }-${ match[3] }T12:00:00` );

	if ( Number.isNaN( parsed.getTime() ) ) {
		return date;
	}

	return parsed.toLocaleDateString( 'en-GB', {
		day: 'numeric',
		month: 'short',
		year: 'numeric',
	} );
}

/**
 * Initialize checkout availability UI.
 */
export function initCheckoutAvailability() {
	const root = document.querySelector( '[data-checkout-availability]' );

	if ( ! ( root instanceof HTMLElement ) ) {
		return;
	}

	const dateInput = root.querySelector( '[data-availability-date]' );
	const slotInput = root.querySelector( '[data-availability-slot]' );
	const slotsWrap = root.querySelector( '[data-availability-slots]' );
	const slotList = root.querySelector( '[data-availability-slot-list]' );
	const loading = root.querySelector( '[data-availability-loading]' );
	const errorBox = root.querySelector( '[data-availability-error]' );
	const empty = root.querySelector( '[data-availability-empty]' );
	const form = document.querySelector( '[data-checkout-form]' );
	const submit = document.querySelector( '[data-checkout-submit]' );

	if ( ! ( dateInput instanceof HTMLInputElement ) || ! ( slotInput instanceof HTMLInputElement ) || ! ( slotList instanceof HTMLElement ) ) {
		return;
	}

	const checkout = asRecord( window.seahivezData?.checkout );
	const i18n = asRecord( checkout.i18n );
	const labels = {
		checking: String( i18n.checking || 'Checking availability...' ),
		error: String( i18n.error || 'We couldn\'t verify availability right now. Please try again or contact us.' ),
		available: String( i18n.available || 'Available' ),
		unavailable: String( i18n.unavailable || 'Unavailable' ),
		unavailableDay: String( i18n.unavailableDay || 'Unavailable for this date' ),
		dateUnset: String( i18n.dateUnset || 'Date: not selected yet' ),
		timeUnset: String( i18n.timeUnset || 'Time: not selected yet' ),
		chooseTime: String( i18n.chooseTime || 'Please choose an available time.' ),
	};

	const packageKey = root.dataset.package || String( checkout.package || '' );
	const restUrl = String( checkout.availabilityUrl || '' );
	const nonce = String( checkout.restNonce || '' );

	/** @type {AbortController | null} */
	let controller = null;
	/** @type {Record<string, { start: string, end: string, available: boolean }> | null} */
	let currentSlots = null;
	let currentDate = '';
	let verified = false;

	const setHidden = ( node, hidden ) => {
		if ( node instanceof HTMLElement ) {
			node.hidden = hidden;
		}
	};

	const setSubmitEnabled = ( enabled ) => {
		if ( submit instanceof HTMLButtonElement ) {
			submit.disabled = ! enabled;
		}
	};

	const updateSummary = ( date, timeLabel ) => {
		document.querySelectorAll( '[data-summary-date]' ).forEach( ( node ) => {
			node.textContent = date ? `Date: ${ formatDisplayDate( date ) }` : labels.dateUnset;
		} );

		document.querySelectorAll( '[data-summary-time]' ).forEach( ( node ) => {
			node.textContent = timeLabel ? `Time: ${ timeLabel }` : labels.timeUnset;
		} );
	};

	const slotTimeLabel = ( slot ) => `${ slot.start }–${ slot.end }`;

	const selectedSlotAvailable = () => {
		if ( ! verified || ! currentSlots || ! slotInput.value ) {
			return false;
		}

		return Boolean( currentSlots[ slotInput.value ]?.available );
	};

	const syncSubmit = () => {
		setSubmitEnabled( selectedSlotAvailable() );
	};

	const renderSlots = ( slots ) => {
		slotList.replaceChildren();
		const entries = Object.entries( slots );
		const availableIds = entries.filter( ( [ , slot ] ) => slot.available ).map( ( [ id ] ) => id );
		let selected = slotInput.value;

		if ( selected && ! availableIds.includes( selected ) ) {
			selected = '';
		}

		if ( ! selected && availableIds.length === 1 ) {
			selected = availableIds[0];
		}

		slotInput.value = selected;

		entries.forEach( ( [ id, slot ] ) => {
			const isAvailable = Boolean( slot.available );
			const label = document.createElement( 'label' );
			label.className = 'checkout-slot';
			label.classList.toggle( 'is-available', isAvailable );
			label.classList.toggle( 'is-unavailable', ! isAvailable );
			label.classList.toggle( 'is-selected', selected === id && isAvailable );

			const input = document.createElement( 'input' );
			input.className = 'checkout-slot__input';
			input.type = 'radio';
			input.name = 'checkout_slot_choice';
			input.value = id;
			input.checked = selected === id && isAvailable;
			input.disabled = ! isAvailable;
			input.required = isAvailable;

			input.addEventListener( 'change', () => {
				if ( ! isAvailable ) {
					return;
				}

				slotInput.value = id;
				slotList.querySelectorAll( '.checkout-slot' ).forEach( ( item ) => {
					item.classList.toggle( 'is-selected', item === label );
				} );
				updateSummary( currentDate, slotTimeLabel( slot ) );
				syncSubmit();
			} );

			const time = document.createElement( 'span' );
			time.className = 'checkout-slot__time';
			time.textContent = slotTimeLabel( slot );

			const status = document.createElement( 'span' );
			status.className = 'checkout-slot__status';
			status.textContent = isAvailable
				? labels.available
				: ( id === 'full_day' ? labels.unavailableDay : labels.unavailable );

			label.append( input, time, status );
			slotList.append( label );
		} );

		if ( selected && slots[ selected ]?.available ) {
			updateSummary( currentDate, slotTimeLabel( slots[ selected ] ) );
		} else {
			updateSummary( currentDate, '' );
		}

		setHidden( slotsWrap, entries.length === 0 );
		syncSubmit();
	};

	const checkAvailability = async ( date ) => {
		verified = false;
		currentSlots = null;
		currentDate = date;
		slotInput.value = '';
		setSubmitEnabled( false );
		updateSummary( date, '' );
		setHidden( empty, true );
		setHidden( errorBox, true );
		setHidden( slotsWrap, true );
		slotList.replaceChildren();

		if ( ! date ) {
			setHidden( loading, true );
			setHidden( empty, false );
			return;
		}

		if ( ! restUrl || ! packageKey ) {
			setHidden( loading, true );
			setHidden( errorBox, false );
			return;
		}

		controller?.abort();
		controller = new AbortController();
		setHidden( loading, false );

		const url = new URL( restUrl, window.location.origin );
		url.searchParams.set( 'date', date );
		url.searchParams.set( 'package', packageKey );

		try {
			const response = await fetch( url.toString(), {
				method: 'GET',
				credentials: 'same-origin',
				signal: controller.signal,
				headers: nonce ? { 'X-WP-Nonce': nonce } : {},
			} );

			const payload = await response.json().catch( () => ( {} ) );

			if ( ! response.ok ) {
				throw new Error( 'availability_failed' );
			}

			const slots = asRecord( payload.slots );
			/** @type {Record<string, { start: string, end: string, available: boolean }>} */
			const normalized = {};

			Object.entries( slots ).forEach( ( [ id, value ] ) => {
				const slot = asRecord( value );
				normalized[ id ] = {
					start: String( slot.start || '' ),
					end: String( slot.end || '' ),
					available: Boolean( slot.available ),
				};
			} );

			currentSlots = normalized;
			verified = true;
			setHidden( loading, true );
			renderSlots( normalized );
		} catch ( error ) {
			if ( error instanceof DOMException && error.name === 'AbortError' ) {
				return;
			}

			verified = false;
			currentSlots = null;
			setHidden( loading, true );
			setHidden( errorBox, false );
			setSubmitEnabled( false );
		}
	};

	dateInput.addEventListener( 'change', () => {
		checkAvailability( dateInput.value );
	} );

	form?.addEventListener( 'submit', ( event ) => {
		if ( selectedSlotAvailable() ) {
			return;
		}

		event.preventDefault();

		if ( ! dateInput.value ) {
			dateInput.reportValidity();
			return;
		}

		if ( ! verified ) {
			errorBox instanceof HTMLElement && ( errorBox.hidden = false );
			return;
		}

		dateInput.setCustomValidity( labels.chooseTime );
		dateInput.reportValidity();
		dateInput.setCustomValidity( '' );
	} );

	if ( dateInput.value ) {
		checkAvailability( dateInput.value );
	} else {
		setHidden( empty, false );
		setSubmitEnabled( false );
	}
}
