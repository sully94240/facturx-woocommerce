<?php
/**
 * Téléchargement sécurisé des factures.
 *
 * @package FacturXWC
 */

namespace FacturXWC\WP;

defined( 'ABSPATH' ) || exit;

/**
 * Sert les PDF après contrôle des droits (gestionnaire ou client propriétaire).
 */
class Downloads {

	const ACTION = 'fxwc_download';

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
		add_action( 'admin_post_' . self::ACTION, array( $this, 'handle' ) );
		add_filter( 'woocommerce_my_account_my_orders_actions', array( $this, 'account_actions' ), 10, 2 );
		add_action( 'woocommerce_order_details_after_order_table', array( $this, 'order_details_links' ) );
	}

	/**
	 * URL de téléchargement d'un document.
	 *
	 * @param int $object_id Commande ou remboursement.
	 * @return string
	 */
	public static function url( $object_id ) {
		return wp_nonce_url(
			add_query_arg(
				array(
					'action' => self::ACTION,
					'id'     => (int) $object_id,
				),
				admin_url( 'admin-post.php' )
			),
			self::ACTION . '_' . (int) $object_id
		);
	}

	/**
	 * Envoie le fichier demandé.
	 */
	public function handle() {
		$id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		check_admin_referer( self::ACTION . '_' . $id );

		$object = wc_get_order( $id );
		if ( ! $object ) {
			wp_die( esc_html__( 'Document introuvable.', 'facture-electronique-factur-x' ), 404 );
		}
		$order = $object instanceof \WC_Order_Refund ? wc_get_order( $object->get_parent_id() ) : $object;
		if ( ! $order || ! $this->can_access( $order ) ) {
			wp_die( esc_html__( 'Accès refusé.', 'facture-electronique-factur-x' ), 403 );
		}

		$path = '';
		foreach ( $this->invoicer->documents( $order ) as $document ) {
			if ( (int) $document['object_id'] === $id ) {
				$path   = $document['path'];
				$number = $document['number'];
			}
		}
		if ( '' === $path ) {
			wp_die( esc_html__( 'Le fichier de facture est introuvable.', 'facture-electronique-factur-x' ), 404 );
		}

		nocache_headers();
		header( 'Content-Type: application/pdf' );
		header( 'Content-Disposition: attachment; filename="' . sanitize_file_name( $number ) . '.pdf"' );
		header( 'Content-Length: ' . filesize( $path ) );
		readfile( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		exit;
	}

	/**
	 * Le visiteur peut-il voir les documents de cette commande ?
	 *
	 * @param \WC_Order $order Commande.
	 * @return bool
	 */
	private function can_access( \WC_Order $order ) {
		if ( current_user_can( 'edit_shop_orders' ) || current_user_can( 'manage_woocommerce' ) ) {
			return true;
		}
		$user_id = get_current_user_id();
		return $user_id > 0 && (int) $order->get_customer_id() === $user_id;
	}

	/**
	 * Bouton « Facture » dans la liste des commandes du compte client.
	 *
	 * @param array     $actions Actions.
	 * @param \WC_Order $order   Commande.
	 * @return array
	 */
	public function account_actions( $actions, $order ) {
		foreach ( $this->invoicer->documents( $order ) as $document ) {
			if ( 'invoice' === $document['type'] && '' !== $document['path'] ) {
				$actions['fxwc_invoice'] = array(
					'url'  => self::url( $document['object_id'] ),
					'name' => __( 'Facture', 'facture-electronique-factur-x' ),
				);
			}
		}
		return $actions;
	}

	/**
	 * Liens vers la facture et les avoirs sur la page de détail de commande.
	 *
	 * @param \WC_Order $order Commande.
	 */
	public function order_details_links( $order ) {
		if ( ! is_user_logged_in() || (int) $order->get_customer_id() !== get_current_user_id() ) {
			return;
		}
		$documents = array_filter(
			$this->invoicer->documents( $order ),
			static function ( $document ) {
				return '' !== $document['path'];
			}
		);
		if ( empty( $documents ) ) {
			return;
		}
		echo '<section class="fxwc-documents"><h2>' . esc_html__( 'Factures', 'facture-electronique-factur-x' ) . '</h2><ul>';
		foreach ( $documents as $document ) {
			$label = 'credit' === $document['type'] ? __( 'Avoir', 'facture-electronique-factur-x' ) : __( 'Facture', 'facture-electronique-factur-x' );
			echo '<li><a href="' . esc_url( self::url( $document['object_id'] ) ) . '">' . esc_html( $label . ' ' . $document['number'] ) . '</a></li>';
		}
		echo '</ul></section>';
	}
}
