<?php
/**
 * Encadré « Factur-X » sur l'écran de commande.
 *
 * @package FacturXWC
 */

namespace FacturXWC\WP;

defined( 'ABSPATH' ) || exit;

/**
 * Affiche les documents émis et permet d'émettre la facture à la main.
 */
class Admin {

	const ACTION_ISSUE = 'fxwc_issue';

	/** @var Invoicer */
	private $invoicer;

	/**
	 * Constructeur.
	 *
	 * @param Invoicer $invoicer Émission.
	 */
	public function __construct( Invoicer $invoicer ) {
		$this->invoicer = $invoicer;
	}

	/**
	 * Branche les hooks.
	 */
	public function register() {
		add_action( 'add_meta_boxes', array( $this, 'add_box' ) );
		add_action( 'admin_post_' . self::ACTION_ISSUE, array( $this, 'issue' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( FXWC_FILE ), array( $this, 'action_links' ) );
	}

	/**
	 * Ajoute l'encadré (stockage classique et HPOS).
	 */
	public function add_box() {
		$screen = function_exists( 'wc_get_page_screen_id' ) ? wc_get_page_screen_id( 'shop-order' ) : 'shop_order';
		add_meta_box( 'fxwc-documents', __( 'Factur-X', 'facture-electronique-factur-x' ), array( $this, 'render' ), $screen, 'side', 'high' );
	}

	/**
	 * Contenu de l'encadré.
	 *
	 * @param \WP_Post|\WC_Order $post_or_order Objet de l'écran.
	 */
	public function render( $post_or_order ) {
		$order = $post_or_order instanceof \WC_Order ? $post_or_order : wc_get_order( $post_or_order->ID );
		if ( ! $order ) {
			return;
		}
		$documents = $this->invoicer->documents( $order );
		if ( empty( $documents ) ) {
			echo '<p>' . esc_html__( 'Aucune facture émise.', 'facture-electronique-factur-x' ) . '</p>';
		} else {
			echo '<ul>';
			foreach ( $documents as $document ) {
				$label = 'credit' === $document['type'] ? __( 'Avoir', 'facture-electronique-factur-x' ) : __( 'Facture', 'facture-electronique-factur-x' );
				echo '<li>' . esc_html( $label ) . ' ';
				if ( '' !== $document['path'] ) {
					echo '<a href="' . esc_url( Downloads::url( $document['object_id'] ) ) . '">' . esc_html( $document['number'] ) . '</a>';
				} else {
					echo esc_html( $document['number'] ) . ' <em>(' . esc_html__( 'fichier introuvable', 'facture-electronique-factur-x' ) . ')</em>';
				}
				$time = strtotime( $document['date'] );
				echo ' <span class="description">' . esc_html( $time ? date_i18n( get_option( 'date_format' ), $time ) : $document['date'] ) . '</span></li>';
			}
			echo '</ul>';
		}

		$error = $this->invoicer->last_error( $order );
		if ( '' !== $error ) {
			echo '<p style="color:#b32d2e">' . esc_html( $error ) . '</p>';
		}

		// « En attente » : virement ou chèque à recevoir, la facture peut partir avant le paiement.
		if ( ! $order->get_meta( Invoicer::META_NUMBER ) && ( $order->is_paid() || $order->has_status( 'on-hold' ) ) ) {
			$url = wp_nonce_url(
				add_query_arg(
					array(
						'action' => self::ACTION_ISSUE,
						'id'     => $order->get_id(),
					),
					admin_url( 'admin-post.php' )
				),
				self::ACTION_ISSUE . '_' . $order->get_id()
			);
			echo '<p><a class="button" href="' . esc_url( $url ) . '">' . esc_html__( 'Émettre la facture', 'facture-electronique-factur-x' ) . '</a></p>';
		}
	}

	/**
	 * Émission manuelle depuis l'encadré.
	 */
	public function issue() {
		$id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		check_admin_referer( self::ACTION_ISSUE . '_' . $id );
		if ( ! current_user_can( 'edit_shop_orders' ) ) {
			wp_die( esc_html__( 'Accès refusé.', 'facture-electronique-factur-x' ), 403 );
		}
		$order = wc_get_order( $id );
		if ( $order ) {
			$this->invoicer->issue_invoice( $order );
		}
		wp_safe_redirect( $order ? $order->get_edit_order_url() : admin_url() );
		exit;
	}

	/**
	 * Lien « Réglages » dans la liste des extensions.
	 *
	 * @param array $links Liens.
	 * @return array
	 */
	public function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=wc-settings&tab=' . Settings::TAB ) ) . '">' . esc_html__( 'Réglages', 'facture-electronique-factur-x' ) . '</a>' );
		if ( ! class_exists( 'FacturXWCPro\\License' ) ) {
			$links[] = '<a href="' . esc_url( Settings::PRO_URL ) . '" target="_blank" rel="noopener">' . esc_html__( 'Version Pro', 'facture-electronique-factur-x' ) . '</a>';
		}
		return $links;
	}
}
