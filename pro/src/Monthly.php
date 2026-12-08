<?php
/**
 * Envoi automatique de l'export au comptable.
 *
 * @package FacturXWCPro
 */

namespace FacturXWCPro;

defined( 'ABSPATH' ) || exit;

/**
 * Chaque début de mois, envoie l'archive du mois précédent.
 */
class Monthly {

	const HOOK = 'fxwcp_monthly_export';

	/** Au-delà, la plupart des messageries refusent la pièce jointe. */
	const MAX_ATTACHMENT = 15728640;

	/**
	 * Branche les hooks.
	 */
	public function register() {
		add_filter( 'fxwc_settings_fields', array( $this, 'fields' ), 5 );
		add_action( self::HOOK, array( $this, 'run' ) );
		if ( ! wp_next_scheduled( self::HOOK ) ) {
			self::schedule();
		}
	}

	/**
	 * Planifie la vérification quotidienne.
	 */
	public static function schedule() {
		if ( ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_event( strtotime( 'tomorrow 06:00' ), 'daily', self::HOOK );
		}
	}

	/**
	 * Retire la planification.
	 */
	public static function unschedule() {
		wp_clear_scheduled_hook( self::HOOK );
	}

	/**
	 * Réglage de l'e-mail du comptable.
	 *
	 * @param array $fields Champs.
	 * @return array
	 */
	public function fields( $fields ) {
		$fields[] = array(
			'title' => __( 'Comptable', 'facture-electronique-factur-x-pro' ),
			'type'  => 'title',
			'id'    => 'fxwcp_accountant_section',
		);
		$fields[] = array(
			'title'       => __( 'E-mail du comptable', 'facture-electronique-factur-x-pro' ),
			'id'          => 'fxwcp_accountant_email',
			'type'        => 'email',
			'placeholder' => 'cabinet@exemple.fr',
			'desc'        => __( 'Le 1er de chaque mois, il reçoit les factures et le journal des ventes du mois précédent. Vous êtes en copie.', 'facture-electronique-factur-x-pro' ),
			'css'         => 'width:100%;max-width:400px',
		);
		$fields[] = array(
			'type' => 'sectionend',
			'id'   => 'fxwcp_accountant_section',
		);
		return $fields;
	}

	/**
	 * Envoie le mois précédent s'il ne l'a pas déjà été.
	 *
	 * @param \DateTimeImmutable|null $today Date du jour (tests).
	 * @return bool Envoi effectué.
	 */
	public function run( $today = null ) {
		$to = sanitize_email( (string) get_option( 'fxwcp_accountant_email', '' ) );
		if ( '' === $to ) {
			return false;
		}
		$today = $today instanceof \DateTimeImmutable ? $today : new \DateTimeImmutable( 'now', wp_timezone() );
		$month = $today->modify( 'first day of last month' )->format( 'Y-m' );
		if ( get_option( 'fxwcp_last_sent' ) === $month ) {
			return false;
		}
		if ( ! Export::documents( $month ) ) {
			update_option( 'fxwcp_last_sent', $month, false );
			return false;
		}
		$zip = Export::build_zip( $month );
		if ( is_wp_error( $zip ) ) {
			return false;
		}

		$shop    = get_bloginfo( 'name' );
		$label   = date_i18n( 'F Y', $today->modify( 'first day of last month' )->getTimestamp() );
		$subject = sprintf( 'Factures %s - %s', $label, $shop );
		$body    = sprintf( "Bonjour,\n\nVous trouverez en pièce jointe les factures et avoirs de %s pour %s, au format Factur-X, avec le journal des ventes (CSV).\n\nCet e-mail est envoyé automatiquement chaque mois par la boutique.\n", $shop, $label );
		$files   = array();
		$named   = dirname( $zip ) . '/factures-' . $month . '-' . wp_generate_password( 6, false ) . '.zip';
		if ( filesize( $zip ) <= self::MAX_ATTACHMENT && rename( $zip, $named ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions
			$files[] = $named;
		} else {
			$body = sprintf( "Bonjour,\n\nLes factures de %s pour %s sont trop volumineuses pour un e-mail. %s peut les télécharger dans WooCommerce > Export comptable.\n", $shop, $label, $shop );
		}
		$headers = array( 'Cc: ' . get_option( 'admin_email' ) );
		$sent    = wp_mail( $to, $subject, $body, $headers, $files );
		foreach ( array( $zip, $named ) as $file ) {
			if ( file_exists( $file ) ) {
				wp_delete_file( $file );
			}
		}
		if ( $sent ) {
			update_option( 'fxwcp_last_sent', $month, false );
		}
		return $sent;
	}
}
