/**
 * Checks for web and email addresses typed in the editor panels. The server
 * applies the same rules (Meta::is_web_address() and is_email()).
 */

/**
 * Whether a web address is empty or a full http(s) address.
 *
 * @param {string} value Address.
 * @return {boolean} True when empty or valid.
 */
export function isValidWebAddress( value ) {
	if ( ! value ) {
		return true;
	}
	// URL() alone also accepts "https:example.com", which is not a full address.
	if ( ! /^https?:\/\/[^\s/?#]/i.test( value ) ) {
		return false;
	}
	try {
		return !! new URL( value ).hostname;
	} catch {
		return false;
	}
}

/**
 * Whether an email address is empty or looks like name@example.com, by the
 * rules of is_email() in WordPress.
 *
 * @param {string} value Address.
 * @return {boolean} True when empty or valid.
 */
export function isValidEmail( value ) {
	if ( ! value ) {
		return true;
	}
	const parts = value.split( '@' );
	if ( parts.length !== 2 ) {
		return false;
	}
	const [ name, domain ] = parts;
	const labels = domain.split( '.' );
	return (
		value.length >= 6 &&
		/^[a-z0-9!#$%&'*+/=?^_`{|}~.-]+$/i.test( name ) &&
		labels.length > 1 &&
		labels.every( ( label ) =>
			/^[a-z0-9]([a-z0-9-]*[a-z0-9])?$/i.test( label )
		)
	);
}
