<?php
/**
 * Factures des commandes passées avant l'installation.
 *
 * @package FacturXWCPro
 */

namespace FacturXWCPro;

defined( 'ABSPATH' ) || exit;

use FacturXWC\WP\Invoicer;
use FacturXWC\WP\Plugin;

/**
 * Action groupée « Émettre les factures Factur-X » dans la liste des commandes.
 */
class Backfill {

	const ACTION = 'fxwcp_issue_invoices';

	/**
	 * Branche les hooks (stockage classique et HPOS).
	 */
	public function register() {
		foreach ( array( 'woocommerce_page_wc-orders', 'edit-shop_order' ) as $screen ) {
			add_filter( 'bulk_actions-' . $screen, array( $this, 'add_action' ) );
			add_filter( 'handle_bulk_actions-' . $screen, array( $this, 'handle' ), 10, 3 );
		}
		add_action( 'admin_notices', array( $this, 'notice' ) );
	}

	/**
	 * Ajoute l'action au menu.
	 *
	 * @param array $actions Actions.
	 * @return array
	 */
	public function add_action( $actions ) {
		$actions[ self::ACTION ] = __( 'Émettre les factures Factur-X', 'facture-electronique-factur-x-pro' );
		return $actions;
	}

	/**
	 * Émet les factures manquantes des commandes cochées.
	 *
	 * @param string $redirect URL de retour.
	 * @param string $action   Action choisie.
	 * @param array  $ids      Commandes.
	 * @return string
	 */
	public function handle( $redirect, $action, $ids ) {
		if ( self::ACTION !== $action || ! current_user_can( 'edit_shop_orders' ) ) {
			return $redirect;
		}
		$result = self::issue( array_map( 'absint', (array) $ids ) );
		return add_query_arg(
			array(
				'fxwcp_issued'  => $result['issued'],
				'fxwcp_skipped' => $result['skipped'],
				'fxwcp_failed'  => $result['failed'],
			),
			$redirect
		);
	}

	/**
	 * Émet les factures, dans l'ordre chronologique des commandes pour que
	 * la numérotation suive les dates.
	 *
	 * @param int[] $ids Commandes.
	 * @return array{issued: int, skipped: int, failed: int}
	 */
	public static function issue( array $ids ) {
		$orders = array_filter( array_map( 'wc_get_order', $ids ) );
		usort(
			$orders,
			static function ( $a, $b ) {
				return $a->get_date_created() <=> $b->get_date_created();
			}
		);
		$invoicer = Plugin::instance()->invoicer;
		$result   = array(
			'issued'  => 0,
			'skipped' => 0,
			'failed'  => 0,
		);
		foreach ( $orders as $order ) {
			if ( ! $order instanceof \WC_Order || $order->get_meta( Invoicer::META_NUMBER ) || ! ( $order->is_paid() || $order->has_status( 'on-hold' ) ) ) {
				++$result['skipped'];
				continue;
			}
			$invoicer->issue_invoice( $order );
			$order = wc_get_order( $order->get_id() );
			++$result[ $order->get_meta( Invoicer::META_NUMBER ) ? 'issued' : 'failed' ];
		}
		return $result;
	}

	/**
	 * Résultat de l'action.
	 */
	public function notice() {
		if ( ! isset( $_GET['fxwcp_issued'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}
		$issued  = absint( $_GET['fxwcp_issued'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$skipped = isset( $_GET['fxwcp_skipped'] ) ? absint( $_GET['fxwcp_skipped'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$failed  = isset( $_GET['fxwcp_failed'] ) ? absint( $_GET['fxwcp_failed'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		/* translators: %d: nombre de factures */
		$message = sprintf( _n( '%d facture émise.', '%d factures émises.', $issued, 'facture-electronique-factur-x-pro' ), $issued );
		if ( $skipped ) {
			/* translators: %d: nombre de commandes */
			$message .= ' ' . sprintf( _n( '%d commande ignorée (déjà facturée ou non payée).', '%d commandes ignorées (déjà facturées ou non payées).', $skipped, 'facture-electronique-factur-x-pro' ), $skipped );
		}
		if ( $failed ) {
			/* translators: %d: nombre de commandes */
			$message .= ' ' . sprintf( _n( '%d échec : voir la note de la commande.', '%d échecs : voir les notes des commandes.', $failed, 'facture-electronique-factur-x-pro' ), $failed );
		}
		printf( '<div class="notice notice-%s is-dismissible"><p>%s</p></div>', $failed ? 'warning' : 'success', esc_html( $message ) );
	}
}
