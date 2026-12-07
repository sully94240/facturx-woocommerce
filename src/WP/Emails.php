<?php
/**
 * Pièces jointes des e-mails WooCommerce.
 *
 * @package FacturXWC
 */

namespace FacturXWC\WP;

defined( 'ABSPATH' ) || exit;

/**
 * Joint la facture ou l'avoir aux e-mails envoyés au client.
 */
class Emails {

	const INVOICE_EMAILS = array( 'customer_processing_order', 'customer_completed_order', 'customer_invoice' );
	const REFUND_EMAILS  = array( 'customer_refunded_order' );

	/** @var Settings */
	private $settings;

	/** @var Invoicer */
	private $invoicer;

	/**
	 * Constructeur.
	 *
	 * @param Settings $settings Réglages.
	 * @param Invoicer $invoicer Émission.
	 */
	public function __construct( Settings $settings, Invoicer $invoicer ) {
		$this->settings = $settings;
		$this->invoicer = $invoicer;
	}

	/**
	 * Branche les hooks.
	 */
	public function register() {
		if ( $this->settings->enabled( 'fxwc_attach_to_emails' ) ) {
			add_filter( 'woocommerce_email_attachments', array( $this, 'attach' ), 10, 3 );
		}
	}

	/**
	 * Ajoute la pièce jointe.
	 *
	 * @param array  $attachments Fichiers joints.
	 * @param string $email_id    Identifiant de l'e-mail.
	 * @param mixed  $object      Objet de l'e-mail.
	 * @return array
	 */
	public function attach( $attachments, $email_id, $object ) {
		if ( ! $object instanceof \WC_Order || $object instanceof \WC_Order_Refund ) {
			return $attachments;
		}

		if ( in_array( $email_id, self::INVOICE_EMAILS, true ) ) {
			// L'e-mail peut partir avant le hook de statut : on émet la facture si besoin.
			if ( ! $object->get_meta( Invoicer::META_NUMBER ) && $this->invoicer->should_invoice( $object ) ) {
				$this->invoicer->issue_invoice( $object );
				$object = wc_get_order( $object->get_id() );
			}
			foreach ( $this->invoicer->documents( $object ) as $document ) {
				if ( 'invoice' === $document['type'] && '' !== $document['path'] ) {
					$attachments[] = $document['path'];
				}
			}
		} elseif ( in_array( $email_id, self::REFUND_EMAILS, true ) ) {
			$documents = array_values(
				array_filter(
					$this->invoicer->documents( $object ),
					static function ( $document ) {
						return 'credit' === $document['type'] && '' !== $document['path'];
					}
				)
			);
			if ( ! empty( $documents ) ) {
				$latest        = end( $documents );
				$attachments[] = $latest['path'];
			}
		}
		return $attachments;
	}
}
