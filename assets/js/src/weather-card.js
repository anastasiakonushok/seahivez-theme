/**
 * Refresh the Palma weather card from an uncached endpoint.
 * Cached page HTML can keep an old "Weather unavailable" message.
 */
export function initWeatherCard() {
	document.querySelectorAll( '[data-palma-weather]' ).forEach( ( card ) => {
		if ( ! ( card instanceof HTMLElement ) ) {
			return;
		}

		const body = card.querySelector( '[data-palma-weather-body]' );
		const url = card.getAttribute( 'data-weather-url' ) || String( window.seahivezData?.weatherUrl || '' );

		if ( ! ( body instanceof HTMLElement ) || ! url ) {
			return;
		}

		const rainTemplate = card.getAttribute( 'data-rain-label' ) || 'Rain %d%%';

		fetch( url, {
			method: 'GET',
			credentials: 'same-origin',
			cache: 'no-store',
			headers: {
				Accept: 'application/json',
			},
		} )
			.then( ( response ) => ( response.ok ? response.json() : null ) )
			.then( ( data ) => {
				const days = data && Array.isArray( data.days ) ? data.days : [];

				if ( days.length < 1 ) {
					return;
				}

				body.replaceChildren( renderDays( days, rainTemplate ) );
			} )
			.catch( () => {} );
	} );
}

/**
 * @param {Array<Record<string, unknown>>} days
 * @param {string} rainTemplate
 * @returns {HTMLElement}
 */
function renderDays( days, rainTemplate ) {
	const grid = document.createElement( 'div' );
	grid.className = 'weather-card__grid';

	days.slice( 0, 3 ).forEach( ( day ) => {
		const column = document.createElement( 'div' );
		column.className = 'weather-card__day';

		const label = document.createElement( 'p' );
		label.className = 'weather-card__day-label';
		label.textContent = String( day.label || '' );
		column.append( label );

		const iconUrl = typeof day.icon === 'string' ? day.icon : '';

		if ( iconUrl ) {
			const icon = document.createElement( 'img' );
			icon.className = 'weather-card__day-icon';
			icon.src = iconUrl;
			icon.alt = '';
			icon.width = 36;
			icon.height = 36;
			icon.decoding = 'async';
			column.append( icon );
		}

		const temp = document.createElement( 'p' );
		temp.className = 'weather-card__day-temp';
		temp.textContent = `${ Number( day.max ) }°`;
		column.append( temp );

		const range = document.createElement( 'p' );
		range.className = 'weather-card__day-range';
		range.textContent = `${ Number( day.min ) }° / ${ Number( day.max ) }°`;
		column.append( range );

		const condition = document.createElement( 'p' );
		condition.className = 'weather-card__day-condition';
		condition.textContent = String( day.condition || '' );
		column.append( condition );

		if ( day.rain !== null && day.rain !== undefined && day.rain !== '' ) {
			const rain = document.createElement( 'p' );
			rain.className = 'weather-card__day-rain';
			rain.textContent = rainTemplate.replace( /%d%%?/, String( Number( day.rain ) ) );
			column.append( rain );
		}

		grid.append( column );
	} );

	return grid;
}
