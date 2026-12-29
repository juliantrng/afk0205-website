<?php
/**
 * Spam-Schutz für Contact Form 7 – ersetzt das Plugin „Honeypot for Contact Form 7 / CF7 Apps“.
 *
 * - Verstecktes Feld „website“: Menschen sehen es nicht, Spam-Programme füllen es aus.
 * - Zeitprüfung: Formulare, die schneller als 3 Sekunden oder später als 24 Stunden nach dem
 *   Laden abgeschickt werden, gelten als Spam. Die Ladezeit ist signiert (nicht fälschbar).
 * Gilt automatisch für alle Formulare, kein Formular-Tag nötig.
 *
 * @package afk-core
 */

defined( 'ABSPATH' ) || exit;

/**
 * Signatur für einen Zeitstempel.
 *
 * @param int $t Zeit.
 * @return string
 */
function afk_form_sig( $t ) {
	return substr( hash_hmac( 'sha256', 'afk-form|' . $t, wp_salt( 'nonce' ) ), 0, 24 );
}

add_filter(
	'wpcf7_form_elements',
	function ( $html ) {
		$t = time();
		$f = '<span class="afk-hp" aria-hidden="true" style="position:absolute!important;left:-9999px!important;width:1px;height:1px;overflow:hidden">'
			. '<label>Website (bitte leer lassen)<input type="text" name="website" value="" tabindex="-1" autocomplete="off"></label></span>'
			. '<input type="hidden" name="afk_t" value="' . esc_attr( $t . '.' . afk_form_sig( $t ) ) . '">';
		return $html . $f;
	}
);

add_filter(
	'wpcf7_spam',
	function ( $spam ) {
		if ( $spam ) {
			return true;
		}
		// phpcs:disable WordPress.Security.NonceVerification.Missing
		$hp = isset( $_POST['website'] ) ? trim( (string) wp_unslash( $_POST['website'] ) ) : null; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$ts = isset( $_POST['afk_t'] ) ? sanitize_text_field( wp_unslash( $_POST['afk_t'] ) ) : '';
		// phpcs:enable
		if ( null === $hp || '' !== $hp ) {
			return true;
		}
		$teile = explode( '.', $ts );
		if ( 2 !== count( $teile ) || ! hash_equals( afk_form_sig( (int) $teile[0] ), $teile[1] ) ) {
			return true;
		}
		$alter = time() - (int) $teile[0];
		return $alter < 3 || $alter > DAY_IN_SECONDS;
	}
);
