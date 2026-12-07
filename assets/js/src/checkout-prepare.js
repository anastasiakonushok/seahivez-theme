/**
 * Replace the cached Book now nonce with a fresh one before submit.
 */
export function initCheckoutPrepareNonce() {
	const nonceUrl = String( window.seahivezData?.checkoutNonceUrl || '' );

	if ( ! nonceUrl ) {
		return;
	}

	document.querySelectorAll( '[data-charter-checkout-form]' ).forEach( ( form ) => {
		if ( ! ( form instanceof HTMLFormElement ) ) {
			return;
		}

		form.addEventListener( 'submit', ( event ) => {
			if ( form.dataset.nonceReady === '1' ) {
				return;
			}

			event.preventDefault();

			const input = form.querySelector( '[name="seahivez_checkout_nonce"]' );

			const finish = () => {
				form.dataset.nonceReady = '1';
				form.submit();
			};

			if ( ! ( input instanceof HTMLInputElement ) ) {
				finish();
				return;
			}

			fetch( nonceUrl, {
				method: 'GET',
				credentials: 'same-origin',
				cache: 'no-store',
				headers: {
					Accept: 'application/json',
				},
			} )
				.then( ( response ) => ( response.ok ? response.json() : null ) )
				.then( ( data ) => {
					const nonce = data && typeof data.nonce === 'string' ? data.nonce : '';

					if ( nonce ) {
						input.value = nonce;
					}
				} )
				.catch( () => {} )
				.finally( finish );
		} );
	} );
}
