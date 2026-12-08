<?php
/**
 * Export des factures d'un mois pour le comptable.
 *
 * @package FacturXWCPro
 */

namespace FacturXWCPro;

defined( 'ABSPATH' ) || exit;

use FacturXWC\Core\FacturXGenerator;
use FacturXWC\WP\Invoicer;
use FacturXWC\WP\Plugin;

/**
 * Archive ZIP : les PDF Factur-X du mois et un journal des ventes en CSV.
 */
class Export {

	const ACTION = 'fxwcp_export';

	/**
	 * Branche les hooks.
	 */
	public function register() {
		add_action( 'admin_menu', array( $this, 'menu' ), 60 );
		add_action( 'admin_post_' . self::ACTION, array( $this, 'download' ) );
	}

	/**
	 * Entrée WooCommerce > Export comptable.
	 */
	public function menu() {
		add_submenu_page( 'woocommerce', __( 'Export comptable', 'facture-electronique-factur-x-pro' ), __( 'Export comptable', 'facture-electronique-factur-x-pro' ), 'manage_woocommerce', 'fxwcp-export', array( $this, 'page' ) );
	}

	/**
	 * Page d'export.
	 */
	public function page() {
		$months = array();
		$now    = new \DateTimeImmutable( 'first day of this month', wp_timezone() );
		for ( $i = 0; $i < 24; $i++ ) {
			$month            = $now->modify( "-$i month" );
			$months[ $month->format( 'Y-m' ) ] = date_i18n( 'F Y', $month->getTimestamp() );
		}
		$selected = $now->modify( '-1 month' )->format( 'Y-m' );
		echo '<div class="wrap"><h1>' . esc_html__( 'Export comptable', 'facture-electronique-factur-x-pro' ) . '</h1>';
		echo '<p>' . esc_html__( 'Une archive ZIP avec toutes les factures et tous les avoirs du mois (PDF Factur-X) et le journal des ventes en CSV, prêt à importer dans un tableur ou un logiciel comptable.', 'facture-electronique-factur-x-pro' ) . '</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( self::ACTION );
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '">';
		echo '<select name="month">';
		foreach ( $months as $value => $label ) {
			echo '<option value="' . esc_attr( $value ) . '"' . selected( $value, $selected, false ) . '>' . esc_html( ucfirst( $label ) ) . '</option>';
		}
		echo '</select> ';
		submit_button( __( 'Télécharger', 'facture-electronique-factur-x-pro' ), 'primary', 'submit', false );
		echo '</form>';
		echo '<p class="description">' . esc_html__( 'Pour un envoi automatique chaque mois, renseignez l\'e-mail de votre comptable dans WooCommerce > Réglages > Factur-X.', 'facture-electronique-factur-x-pro' ) . '</p></div>';
	}

	/**
	 * Envoie l'archive au navigateur.
	 */
	public function download() {
		check_admin_referer( self::ACTION );
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'Accès refusé.', 'facture-electronique-factur-x-pro' ), 403 );
		}
		$month = isset( $_POST['month'] ) ? sanitize_text_field( wp_unslash( $_POST['month'] ) ) : '';
		if ( ! preg_match( '/^\d{4}-\d{2}$/', $month ) ) {
			wp_die( esc_html__( 'Mois invalide.', 'facture-electronique-factur-x-pro' ), 400 );
		}
		$zip = self::build_zip( $month );
		if ( is_wp_error( $zip ) ) {
			wp_die( esc_html( $zip->get_error_message() ) );
		}
		nocache_headers();
		header( 'Content-Type: application/zip' );
		header( 'Content-Disposition: attachment; filename="factures-' . $month . '.zip"' );
		header( 'Content-Length: ' . filesize( $zip ) );
		readfile( $zip ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		wp_delete_file( $zip );
		exit;
	}

	/**
	 * Documents émis dans le mois, triés par numéro.
	 *
	 * @param string $month Mois AAAA-MM.
	 * @return array<int, array{number: string, date: string, type: string, path: string}>
	 */
	public static function documents( $month ) {
		$objects = wc_get_orders(
			array(
				'type'       => array( 'shop_order', 'shop_order_refund' ),
				'limit'      => -1,
				'status'     => 'any',
				'meta_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery
					array(
						'key'     => Invoicer::META_DATE,
						'value'   => $month . '-',
						'compare' => 'LIKE',
					),
				),
			)
		);
		$invoicer  = Plugin::instance()->invoicer;
		$documents = array();
		foreach ( $objects as $object ) {
			$order = $object instanceof \WC_Order_Refund ? wc_get_order( $object->get_parent_id() ) : $object;
			if ( ! $order ) {
				continue;
			}
			foreach ( $invoicer->documents( $order ) as $document ) {
				if ( (int) $document['object_id'] === $object->get_id() && 0 === strpos( $document['date'], $month . '-' ) && '' !== $document['path'] ) {
					// Factures puis avoirs, chacun dans l'ordre des numéros.
					$documents[ ( 'credit' === $document['type'] ? '1' : '0' ) . $document['number'] ] = $document;
				}
			}
		}
		ksort( $documents, SORT_NATURAL );
		return array_values( $documents );
	}

	/**
	 * Construit l'archive du mois dans un fichier temporaire.
	 *
	 * @param string $month Mois AAAA-MM.
	 * @return string|\WP_Error Chemin du ZIP.
	 */
	public static function build_zip( $month ) {
		if ( ! class_exists( '\ZipArchive' ) ) {
			return new \WP_Error( 'fxwcp_zip', __( 'L\'extension PHP Zip est absente de votre hébergement. Demandez à votre hébergeur de l\'activer.', 'facture-electronique-factur-x-pro' ) );
		}
		if ( ! function_exists( 'wp_tempnam' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		$documents = self::documents( $month );
		$file      = wp_tempnam( 'factures-' . $month . '.zip' );
		$zip       = new \ZipArchive();
		if ( true !== $zip->open( $file, \ZipArchive::OVERWRITE ) ) {
			return new \WP_Error( 'fxwcp_zip', __( 'Impossible de créer l\'archive.', 'facture-electronique-factur-x-pro' ) );
		}
		$rows = array();
		foreach ( $documents as $document ) {
			$pdf = file_get_contents( $document['path'] ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			if ( false === $pdf ) {
				continue;
			}
			$zip->addFromString( $document['number'] . '.pdf', $pdf );
			$rows[] = Journal::row( FacturXGenerator::extract_xml( $pdf ) );
		}
		$zip->addFromString( 'journal-des-ventes-' . $month . '.csv', Journal::csv( $rows ) );
		$zip->close();
		return $file;
	}
}
