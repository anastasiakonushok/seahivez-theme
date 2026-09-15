/**
 * Checkout month availability calendar against Google Calendar.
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
 * @param {number} year
 * @param {number} month
 * @returns {string}
 */
function formatMonthLabel( year, month ) {
	const parsed = new Date( Date.UTC( year, month - 1, 1, 12 ) );

	return parsed.toLocaleDateString( 'en-GB', {
		month: 'long',
		year: 'numeric',
		timeZone: 'UTC',
	} );
}

/**
 * @param {string} date
 * @returns {{ year: number, month: number, day: number } | null}
 */
function parseIsoDate( date ) {
	const match = /^(\d{4})-(\d{2})-(\d{2})$/.exec( date );

	if ( ! match ) {
		return null;
	}

	return {
		year: Number( match[1] ),
		month: Number( match[2] ),
		day: Number( match[3] ),
	};
}

/**
 * Monday-based weekday for the first of a month. 0 = Monday.
 *
 * @param {number} year
 * @param {number} month
 * @returns {number}
 */
function mondayOffset( year, month ) {
	const weekday = new Date( Date.UTC( year, month - 1, 1, 12 ) ).getUTCDay();

	return ( weekday + 6 ) % 7;
}

/**
 * @param {number} year
 * @param {number} month
 * @returns {number}
 */
function daysInMonth( year, month ) {
	return new Date( Date.UTC( year, month, 0, 12 ) ).getUTCDate();
}

/**
 * @param {number} year
 * @param {number} month
 * @param {number} day
 * @returns {string}
 */
function toIsoDate( year, month, day ) {
	return `${ year }-${ String( month ).padStart( 2, '0' ) }-${ String( day ).padStart( 2, '0' ) }`;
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
	const calendar = root.querySelector( '[data-availability-calendar]' );
	const grid = root.querySelector( '[data-calendar-grid]' );
	const monthLabel = root.querySelector( '[data-calendar-month-label]' );
	const prevBtn = root.querySelector( '[data-calendar-prev]' );
	const nextBtn = root.querySelector( '[data-calendar-next]' );
	const retryBtn = root.querySelector( '[data-calendar-retry]' );
	const form = document.querySelector( '[data-checkout-form]' );
	const submit = document.querySelector( '[data-checkout-submit]' );
	const consent = document.querySelector( '[data-checkout-consent]' );

	if ( ! ( dateInput instanceof HTMLInputElement ) || ! ( slotInput instanceof HTMLInputElement ) || ! ( slotList instanceof HTMLElement ) || ! ( grid instanceof HTMLElement ) || ! ( calendar instanceof HTMLElement ) ) {
		return;
	}

	const checkout = asRecord( window.seahivezData?.checkout );
	const i18n = asRecord( checkout.i18n );
	const labels = {
		checking: String( i18n.checking || 'Checking availability...' ),
		error: String( i18n.error || 'Availability temporarily unavailable. Please try again or contact us.' ),
		available: String( i18n.available || 'Available' ),
		unavailable: String( i18n.unavailable || 'Unavailable' ),
		unavailableDay: String( i18n.unavailableDay || 'Unavailable for this date' ),
		dateUnset: String( i18n.dateUnset || 'Date: not selected yet' ),
		timeUnset: String( i18n.timeUnset || 'Time: not selected yet' ),
		chooseTime: String( i18n.chooseTime || 'Please choose an available time.' ),
		chooseDate: String( i18n.chooseDate || 'Please choose an available date.' ),
		justBooked: String( i18n.justBooked || 'Sorry, this date or time was just booked. Please select another available option.' ),
		consentRequired: String( i18n.consentRequired || 'Please accept the privacy consent to continue.' ),
	};

	const packageKey = root.dataset.package || String( checkout.package || '' );
	const restUrl = String( checkout.availabilityMonthUrl || '' );
	const dayRestUrl = String( checkout.availabilityUrl || '' );
	const nonce = String( checkout.restNonce || '' );
	const minDate = root.dataset.minDate || String( checkout.minDate || '' );
	const minParts = parseIsoDate( minDate ) || parseIsoDate( new Date().toISOString().slice( 0, 10 ) );
	const slotDefs = Object.values( asRecord( checkout.slots ) ).map( ( value ) => {
		const slot = asRecord( value );

		return {
			id: String( slot.id || '' ),
			key: String( slot.key || slot.id || '' ),
			start: String( slot.start || '' ),
			end: String( slot.end || '' ),
		};
	} ).filter( ( slot ) => slot.id && slot.start && slot.end );

	/** @type {AbortController | null} */
	let controller = null;
	/** @type {Record<string, { status: string, past: boolean, slots: Record<string, boolean> }>} */
	let monthDays = {};
	let monthReady = false;
	let viewYear = minParts.year;
	let viewMonth = minParts.month;
	const selectedParts = parseIsoDate( dateInput.value );

	if ( selectedParts ) {
		viewYear = selectedParts.year;
		viewMonth = selectedParts.month;
	}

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
		if ( ! monthReady || ! dateInput.value || ! slotInput.value ) {
			return false;
		}

		const day = monthDays[ dateInput.value ];

		if ( ! day || day.past || day.status === 'unavailable' ) {
			return false;
		}

		const def = slotDefs.find( ( slot ) => slot.id === slotInput.value );

		return Boolean( def && day.slots[ def.key ] );
	};

	const consentGiven = () => consent instanceof HTMLInputElement && consent.checked;

	const syncSubmit = () => {
		setSubmitEnabled( selectedSlotAvailable() && consentGiven() );
	};

	const dayIsSelectable = ( iso ) => {
		const day = monthDays[ iso ];

		return Boolean( day && ! day.past && ( day.status === 'available' || day.status === 'partial' ) );
	};

	const renderSlots = ( iso ) => {
		slotList.replaceChildren();
		const day = monthDays[ iso ];

		if ( ! day || ! dayIsSelectable( iso ) ) {
			slotInput.value = '';
			setHidden( slotsWrap, true );
			updateSummary( dayIsSelectable( iso ) ? iso : '', '' );
			syncSubmit();
			return;
		}

		const entries = slotDefs.map( ( def ) => ( {
			...def,
			available: Boolean( day.slots[ def.key ] ),
		} ) );
		const availableIds = entries.filter( ( slot ) => slot.available ).map( ( slot ) => slot.id );
		let selected = slotInput.value;

		if ( selected && ! availableIds.includes( selected ) ) {
			selected = '';
		}

		if ( ! selected && availableIds.length === 1 ) {
			selected = availableIds[0];
		}

		slotInput.value = selected;

		entries.forEach( ( slot ) => {
			const isAvailable = slot.available;
			const label = document.createElement( 'label' );
			label.className = 'checkout-slot';
			label.classList.toggle( 'is-available', isAvailable );
			label.classList.toggle( 'is-unavailable', ! isAvailable );
			label.classList.toggle( 'is-selected', selected === slot.id && isAvailable );

			const input = document.createElement( 'input' );
			input.className = 'checkout-slot__input';
			input.type = 'radio';
			input.name = 'checkout_slot_choice';
			input.value = slot.id;
			input.checked = selected === slot.id && isAvailable;
			input.disabled = ! isAvailable;

			input.addEventListener( 'change', () => {
				if ( ! isAvailable ) {
					return;
				}

				slotInput.value = slot.id;
				slotList.querySelectorAll( '.checkout-slot' ).forEach( ( item ) => {
					item.classList.toggle( 'is-selected', item === label );
				} );
				updateSummary( iso, slotTimeLabel( slot ) );
				syncSubmit();
			} );

			const time = document.createElement( 'span' );
			time.className = 'checkout-slot__time';
			time.textContent = slotTimeLabel( slot );

			const status = document.createElement( 'span' );
			status.className = 'checkout-slot__status';
			status.textContent = isAvailable
				? labels.available
				: ( slot.id === 'full_day' ? labels.unavailableDay : labels.unavailable );

			label.append( input, time, status );
			slotList.append( label );
		} );

		if ( selected ) {
			const selectedSlot = entries.find( ( slot ) => slot.id === selected );
			updateSummary( iso, selectedSlot ? slotTimeLabel( selectedSlot ) : '' );
		} else {
			updateSummary( iso, '' );
		}

		setHidden( slotsWrap, entries.length === 0 );
		syncSubmit();
	};

	const selectDate = ( iso ) => {
		if ( ! dayIsSelectable( iso ) ) {
			return;
		}

		dateInput.value = iso;
		renderSlots( iso );
		grid.querySelectorAll( '[data-calendar-day]' ).forEach( ( node ) => {
			node.classList.toggle( 'is-selected', node.getAttribute( 'data-calendar-day' ) === iso );
			node.setAttribute( 'aria-pressed', node.getAttribute( 'data-calendar-day' ) === iso ? 'true' : 'false' );
		} );
		refreshSelectedDay( iso );
	};

	const renderGrid = () => {
		grid.replaceChildren();

		if ( monthLabel instanceof HTMLElement ) {
			monthLabel.textContent = formatMonthLabel( viewYear, viewMonth );
		}

		const offset = mondayOffset( viewYear, viewMonth );
		const count = daysInMonth( viewYear, viewMonth );

		for ( let i = 0; i < offset; i += 1 ) {
			const empty = document.createElement( 'div' );
			empty.className = 'checkout-calendar__day is-empty';
			empty.setAttribute( 'aria-hidden', 'true' );
			grid.append( empty );
		}

		for ( let day = 1; day <= count; day += 1 ) {
			const iso = toIsoDate( viewYear, viewMonth, day );
			const info = monthDays[ iso ];
			const status = info?.status || 'unavailable';
			const past = Boolean( info?.past ) || ( minDate && iso < minDate );
			const selectable = monthReady && ! past && ( status === 'available' || status === 'partial' );
			const button = document.createElement( 'button' );

			button.type = 'button';
			button.className = 'checkout-calendar__day';
			button.dataset.calendarDay = iso;
			button.textContent = '';

			const num = document.createElement( 'span' );
			num.className = 'checkout-calendar__num';
			num.textContent = String( day );
			button.append( num );

			if ( past || ! monthReady ) {
				button.classList.add( past ? 'is-past' : 'is-unavailable' );
			} else {
				button.classList.add( `is-${ status }` );

				if ( status === 'partial' ) {
					const slots = info?.slots || {};

					if ( slots.afternoon && ! slots.morning ) {
						button.classList.add( 'is-partial-afternoon' );
					} else {
						button.classList.add( 'is-partial-morning' );
					}
				}
			}

			if ( selectable ) {
				const dot = document.createElement( 'span' );
				dot.className = `checkout-calendar__dot checkout-calendar__dot--${ status }`;
				dot.setAttribute( 'aria-hidden', 'true' );
				button.append( dot );
			}

			button.disabled = ! selectable;
			button.setAttribute( 'aria-pressed', dateInput.value === iso ? 'true' : 'false' );
			button.setAttribute( 'aria-label', `${ formatDisplayDate( iso ) }, ${ status }` );

			if ( dateInput.value === iso ) {
				button.classList.add( 'is-selected' );
			}

			if ( selectable ) {
				button.addEventListener( 'click', () => {
					selectDate( iso );
				} );
			}

			grid.append( button );
		}

		if ( prevBtn instanceof HTMLButtonElement && minParts ) {
			prevBtn.disabled = viewYear < minParts.year || ( viewYear === minParts.year && viewMonth <= minParts.month );
		}
	};

	const setLoading = ( isLoading ) => {
		calendar.classList.toggle( 'is-loading', isLoading );
		setHidden( loading, ! isLoading );

		if ( nextBtn instanceof HTMLButtonElement ) {
			nextBtn.disabled = isLoading;
		}

		if ( prevBtn instanceof HTMLButtonElement && ! isLoading && minParts ) {
			prevBtn.disabled = viewYear < minParts.year || ( viewYear === minParts.year && viewMonth <= minParts.month );
		} else if ( prevBtn instanceof HTMLButtonElement && isLoading ) {
			prevBtn.disabled = true;
		}
	};

	const availabilityHeaders = () => {
		/** @type {Record<string, string>} */
		const headers = {
			Accept: 'application/json',
			'Cache-Control': 'no-store',
		};

		if ( nonce ) {
			headers[ 'X-WP-Nonce' ] = nonce;
		}

		return headers;
	};

	/**
	 * Overlay the live per-day check (same source as checkout submit) onto the month cell.
	 *
	 * @param {string} iso
	 * @param {unknown} slotsPayload
	 */
	const applyDaySlots = ( iso, slotsPayload ) => {
		const slotsIn = asRecord( slotsPayload );
		/** @type {Record<string, boolean>} */
		const slotMap = {};
		let available = 0;

		slotDefs.forEach( ( def ) => {
			const row = asRecord( slotsIn[ def.id ] );
			const ok = Boolean( row.available );

			slotMap[ def.key ] = ok;

			if ( ok ) {
				available += 1;
			}
		} );

		const total = slotDefs.length;
		let status = 'unavailable';

		if ( total > 0 ) {
			if ( available === total ) {
				status = 'available';
			} else if ( available > 0 ) {
				status = 'partial';
			}
		}

		const previous = monthDays[ iso ];

		monthDays = {
			...monthDays,
			[ iso ]: {
				status,
				past: Boolean( previous?.past ),
				slots: slotMap,
			},
		};
	};

	const refreshSelectedDay = async ( iso ) => {
		if ( ! dayRestUrl || ! packageKey || ! iso ) {
			return;
		}

		const url = new URL( dayRestUrl, window.location.origin );
		url.searchParams.set( 'date', iso );
		url.searchParams.set( 'package', packageKey );
		url.searchParams.set( 'r', String( checkout.availabilityRev || 1 ) );
		url.searchParams.set( '_', String( Date.now() ) );

		try {
			const response = await fetch( url.toString(), {
				method: 'POST',
				cache: 'no-store',
				credentials: 'same-origin',
				headers: availabilityHeaders(),
			} );

			const payload = asRecord( await response.json().catch( () => ( {} ) ) );

			if ( ! response.ok ) {
				return;
			}

			applyDaySlots( iso, payload.slots );
			renderGrid();

			if ( dateInput.value === iso ) {
				renderSlots( iso );
			}
		} catch ( error ) {
			// Keep the month payload if the live day check fails.
		}
	};

	const loadMonth = async () => {
		monthReady = false;
		monthDays = {};
		setSubmitEnabled( false );
		setHidden( errorBox, true );
		setHidden( slotsWrap, true );
		slotList.replaceChildren();
		setLoading( true );
		renderGrid();

		if ( ! restUrl || ! packageKey ) {
			setLoading( false );
			setHidden( errorBox, false );
			return;
		}

		controller?.abort();
		controller = new AbortController();

		const url = new URL( restUrl, window.location.origin );
		url.searchParams.set( 'package', packageKey );
		url.searchParams.set( 'year', String( viewYear ) );
		url.searchParams.set( 'month', String( viewMonth ) );
		url.searchParams.set( 'r', String( checkout.availabilityRev || 1 ) );
		url.searchParams.set( '_', String( Date.now() ) );

		try {
			const response = await fetch( url.toString(), {
				method: 'POST',
				cache: 'no-store',
				credentials: 'same-origin',
				signal: controller.signal,
				headers: availabilityHeaders(),
			} );

			const payload = await response.json().catch( () => ( {} ) );

			if ( ! response.ok ) {
				throw new Error( 'availability_failed' );
			}

			const days = asRecord( payload.days );
			/** @type {Record<string, { status: string, past: boolean, slots: Record<string, boolean> }>} */
			const normalized = {};

			Object.entries( days ).forEach( ( [ iso, value ] ) => {
				const day = asRecord( value );
				const slots = asRecord( day.slots );
				/** @type {Record<string, boolean>} */
				const slotMap = {};

				Object.entries( slots ).forEach( ( [ key, available ] ) => {
					slotMap[ key ] = Boolean( available );
				} );

				normalized[ iso ] = {
					status: String( day.status || 'unavailable' ),
					past: Boolean( day.past ),
					slots: slotMap,
				};
			} );

			monthDays = normalized;
			monthReady = true;
			setLoading( false );
			renderGrid();

			if ( dateInput.value && dayIsSelectable( dateInput.value ) ) {
				selectDate( dateInput.value );
			} else {
				if ( dateInput.value && ! dayIsSelectable( dateInput.value ) ) {
					dateInput.value = '';
					slotInput.value = '';
				}

				updateSummary( dateInput.value, '' );
				setHidden( slotsWrap, true );
				syncSubmit();
			}
		} catch ( error ) {
			if ( error instanceof DOMException && error.name === 'AbortError' ) {
				return;
			}

			monthReady = false;
			monthDays = {};
			setLoading( false );
			setHidden( errorBox, false );
			renderGrid();
			setSubmitEnabled( false );
		}
	};

	const shiftMonth = ( delta ) => {
		viewMonth += delta;

		if ( viewMonth < 1 ) {
			viewMonth = 12;
			viewYear -= 1;
		}

		if ( viewMonth > 12 ) {
			viewMonth = 1;
			viewYear += 1;
		}

		loadMonth();
	};

	prevBtn?.addEventListener( 'click', () => {
		shiftMonth( -1 );
	} );

	nextBtn?.addEventListener( 'click', () => {
		shiftMonth( 1 );
	} );

	retryBtn?.addEventListener( 'click', () => {
		loadMonth();
	} );

	window.addEventListener( 'pageshow', ( event ) => {
		if ( event.persisted ) {
			loadMonth();
		}
	} );

	consent?.addEventListener( 'change', syncSubmit );

	form?.addEventListener( 'submit', ( event ) => {
		if ( selectedSlotAvailable() && consentGiven() ) {
			return;
		}

		event.preventDefault();

		if ( selectedSlotAvailable() && ! consentGiven() ) {
			if ( consent instanceof HTMLInputElement ) {
				consent.focus();
				consent.setCustomValidity( labels.consentRequired );
				consent.reportValidity();
				consent.setCustomValidity( '' );
			}

			return;
		}

		if ( ! monthReady ) {
			setHidden( errorBox, false );
			return;
		}

		if ( ! dateInput.value || ! dayIsSelectable( dateInput.value ) ) {
			dateInput.setCustomValidity( labels.chooseDate );
			dateInput.reportValidity();
			dateInput.setCustomValidity( '' );
			return;
		}

		dateInput.setCustomValidity( labels.chooseTime );
		dateInput.reportValidity();
		dateInput.setCustomValidity( '' );
	} );

	loadMonth();
}
