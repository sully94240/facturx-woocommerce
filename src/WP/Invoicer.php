<?php
/**
 * Émission des factures et avoirs.
 *
 * @package FacturXWC
 */

namespace FacturXWC\WP;

defined( 'ABSPATH' ) || exit;

use FacturXWC\Core\FacturXGenerator;
use FacturXWC\Core\Invoice;

/**
 * Émet une facture au changement de statut et un avoir à chaque remboursement.
 *
 * Une facture émise n'est jamais régénérée ni écrasée : toute correction
 * passe par un avoir, comme l'exige la loi.
 */
class Invoicer {

	const META_NUMBER = '_fxwc_invoice_number';
	const META_DATE   = '_fxwc_invoice_date';
	const META_FILE   = '_fxwc_invoice_file';
	const META_ERROR  = '_fxwc_invoice_error';

	/** Numéro réservé mais pas encore utilisé (réutilisé après une erreur, pour éviter un trou). */
	const META_RESERVED = '_fxwc_reserved_number';

	/** @var Settings */
	private $settings;

	/** @var Numbering */
	private $numbering;

	/** @var Storage */
	private $storage;

	/** @var OrderMapper */
	private $mapper;

	/** @var FacturXGenerator */
	private $generator;

	/**
	 * Constructeur.
	 *
	 * @param Settings    $settings  Réglages.
	 * @param Numbering   $numbering Compteurs.
	 * @param Storage     $storage   Stockage.
	 * @param OrderMapper $mapper    Conversion des commandes.
	 */
	public function __construct( Settings $settings, Numbering $numbering, Storage $storage, OrderMapper $mapper ) {
		$this->settings  = $settings;
		$this->numbering = $numbering;
		$this->storage   = $storage;
		$this->mapper    = $mapper;
		$this->generator = new FacturXGenerator();
	}

	/**
	 * Branche les hooks.
	 */
	public function register() {
		add_action( 'woocommerce_order_status_processing', array( $this, 'on_status' ), 5 );
		add_action( 'woocommerce_order_status_completed', array( $this, 'on_status' ), 5 );
		add_action( 'woocommerce_refund_created', array( $this, 'on_refund_created' ), 5 );
		add_action( 'woocommerce_order_refunded', array( $this, 'on_refund' ), 5, 2 );
	}

	/**
	 * Émet la facture si le statut correspond au réglage.
	 *
	 * @param int $order_id Commande.
	 */
	public function on_status( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( ! $order || ! $this->should_invoice( $order ) ) {
			return;
		}
		$this->issue_invoice( $order );
	}

	/**
	 * Indique si la commande doit être facturée maintenant.
	 *
	 * @param \WC_Order $order Commande.
	 * @return bool
	 */
	public function should_invoice( \WC_Order $order ) {
		$trigger = $this->settings->get( 'fxwc_trigger_status' );
		if ( 'completed' === $trigger ) {
			return $order->has_status( 'completed' );
		}
		return $order->has_status( array( 'processing', 'completed' ) );
	}

	/**
	 * Émet la facture d'une commande (sans effet si elle existe déjà).
	 *
	 * @param \WC_Order $order Commande.
	 * @return bool Vrai si une facture existe à la fin de l'appel.
	 */
	public function issue_invoice( \WC_Order $order ) {
		if ( $order->get_meta( self::META_NUMBER ) ) {
			return true;
		}
		$problems = $this->settings->missing_requirements();
		if ( ! empty( $problems ) ) {
			$this->fail( $order, implode( ' ', $problems ) );
			return false;
		}

		$lock = 'fxwc_order_' . $order->get_id();
		if ( ! $this->lock( $lock ) ) {
			return false;
		}
		try {
			$order = wc_get_order( $order->get_id() );
			if ( $order->get_meta( self::META_NUMBER ) ) {
				return true;
			}

			$date  = $this->now();
			$this->apply_pdf_style( $order );
			$label = (string) $order->get_meta( self::META_RESERVED );
			if ( '' === $label ) {
				// Génération d'essai avant de consommer un numéro.
				$this->generator->generate( $this->mapper->invoice( $order, 'ESSAI', $date ) );
				$number = $this->numbering->next( 'invoice' );
				$label  = Numbering::format( $this->settings->get( 'fxwc_invoice_prefix' ), $number, (int) $this->settings->get( 'fxwc_number_padding' ), $date );
				$order->update_meta_data( self::META_RESERVED, $label );
				$order->save_meta_data();
			}
			$invoice = $this->mapper->invoice( $order, $label, $date );
			$file    = $this->storage->save( $label . '.pdf', $this->generator->generate( $invoice ), $date, true );

			$order->update_meta_data( self::META_NUMBER, $label );
			$order->update_meta_data( self::META_DATE, $date->format( 'Y-m-d' ) );
			$order->update_meta_data( self::META_FILE, $file );
			$order->delete_meta_data( self::META_ERROR );
			$order->delete_meta_data( self::META_RESERVED );
			$order->save();

			/* translators: %s: numéro de facture */
			$order->add_order_note( sprintf( __( 'Facture Factur-X %s émise.', 'facture-electronique-factur-x' ), $label ) );
			$this->note_rounding_gap( $order, $invoice, (float) $order->get_total() );
			$this->note_untaxed_lines( $order, $invoice );

			do_action( 'fxwc_invoice_issued', $order, $label, $this->storage->path( $file ) );
			return true;
		} catch ( \Throwable $e ) {
			$this->fail( $order, $e->getMessage() );
			return false;
		} finally {
			$this->unlock( $lock );
		}
	}

	/**
	 * Émet l'avoir dès la création du remboursement (avant l'e-mail au client).
	 *
	 * @param int $refund_id Remboursement.
	 */
	public function on_refund_created( $refund_id ) {
		$refund = wc_get_order( $refund_id );
		if ( $refund instanceof \WC_Order_Refund ) {
			$this->on_refund( $refund->get_parent_id(), $refund_id );
		}
	}

	/**
	 * Émet l'avoir d'un remboursement.
	 *
	 * @param int $order_id  Commande.
	 * @param int $refund_id Remboursement.
	 */
	public function on_refund( $order_id, $refund_id ) {
		$order  = wc_get_order( $order_id );
		$refund = wc_get_order( $refund_id );
		if ( ! $order || ! $refund instanceof \WC_Order_Refund ) {
			return;
		}
		$this->issue_credit_note( $refund, $order );
	}

	/**
	 * Émet l'avoir d'un remboursement si la commande a été facturée.
	 *
	 * @param \WC_Order_Refund $refund Remboursement.
	 * @param \WC_Order        $order  Commande.
	 * @return bool
	 */
	public function issue_credit_note( \WC_Order_Refund $refund, \WC_Order $order ) {
		if ( $refund->get_meta( self::META_NUMBER ) ) {
			return true;
		}
		$invoice_number = (string) $order->get_meta( self::META_NUMBER );
		if ( '' === $invoice_number ) {
			// Pas de facture émise : rien à annuler.
			return false;
		}

		$lock = 'fxwc_refund_' . $refund->get_id();
		if ( ! $this->lock( $lock ) ) {
			return false;
		}
		try {
			$date  = $this->now();
			$this->apply_pdf_style( $order );
			$label = (string) $refund->get_meta( self::META_RESERVED );
			if ( '' === $label ) {
				$trial = $this->mapper->credit_note( $refund, $order, 'ESSAI', $date, $invoice_number, (string) $order->get_meta( self::META_DATE ) );
				if ( empty( $trial->lines ) ) {
					return false;
				}
				$this->generator->generate( $trial );
				$number = $this->numbering->next( 'credit' );
				$label  = Numbering::format( $this->settings->get( 'fxwc_credit_prefix' ), $number, (int) $this->settings->get( 'fxwc_number_padding' ), $date );
				$refund->update_meta_data( self::META_RESERVED, $label );
				$refund->save_meta_data();
			}
			$credit = $this->mapper->credit_note( $refund, $order, $label, $date, $invoice_number, (string) $order->get_meta( self::META_DATE ) );
			$file   = $this->storage->save( $label . '.pdf', $this->generator->generate( $credit ), $date, true );

			$refund->update_meta_data( self::META_NUMBER, $label );
			$refund->update_meta_data( self::META_DATE, $date->format( 'Y-m-d' ) );
			$refund->update_meta_data( self::META_FILE, $file );
			$refund->delete_meta_data( self::META_RESERVED );
			$refund->save();

			/* translators: 1: numéro d'avoir, 2: numéro de facture */
			$order->add_order_note( sprintf( __( 'Avoir Factur-X %1$s émis sur la facture %2$s.', 'facture-electronique-factur-x' ), $label, $invoice_number ) );
			$this->note_rounding_gap( $order, $credit, abs( (float) $refund->get_amount() ) );

			do_action( 'fxwc_credit_note_issued', $refund, $order, $label, $this->storage->path( $file ) );
			return true;
		} catch ( \Throwable $e ) {
			$this->fail( $order, $e->getMessage() );
			return false;
		} finally {
			$this->unlock( $lock );
		}
	}

	/**
	 * Documents d'une commande : facture puis avoirs.
	 *
	 * @param \WC_Order $order Commande.
	 * @return array<int, array{type: string, number: string, date: string, path: string, object_id: int}>
	 */
	public function documents( \WC_Order $order ) {
		$documents = array();
		$objects   = array_merge( array( $order ), $order->get_refunds() );
		foreach ( $objects as $object ) {
			$number = (string) $object->get_meta( self::META_NUMBER );
			if ( '' === $number ) {
				continue;
			}
			$documents[] = array(
				'type'      => $object instanceof \WC_Order_Refund ? 'credit' : 'invoice',
				'number'    => $number,
				'date'      => (string) $object->get_meta( self::META_DATE ),
				'path'      => $this->storage->path( (string) $object->get_meta( self::META_FILE ) ),
				'object_id' => $object->get_id(),
			);
		}
		return $documents;
	}

	/**
	 * Personnalisation du PDF par une extension.
	 *
	 * @param \WC_Order $order Commande.
	 */
	private function apply_pdf_style( \WC_Order $order ) {
		/**
		 * Filtre la personnalisation du PDF (logo, couleur, pied de page).
		 *
		 * @param array     $style Clés logo (chemin PNG/JPEG), color (#rrggbb), footer.
		 * @param \WC_Order $order Commande.
		 */
		$this->generator->set_pdf_style( (array) apply_filters( 'fxwc_pdf_style', array(), $order ) );
	}

	/**
	 * Dernière erreur de génération d'une commande.
	 *
	 * @param \WC_Order $order Commande.
	 * @return string
	 */
	public function last_error( \WC_Order $order ) {
		return (string) $order->get_meta( self::META_ERROR );
	}

	/**
	 * Enregistre une erreur sur la commande sans bloquer la vente.
	 *
	 * @param \WC_Order $order   Commande.
	 * @param string    $message Message.
	 */
	private function fail( \WC_Order $order, $message ) {
		$order->update_meta_data( self::META_ERROR, $message );
		$order->save_meta_data();
		/* translators: %s: message d'erreur */
		$order->add_order_note( sprintf( __( 'Factur-X : facture non émise. %s', 'facture-electronique-factur-x' ), $message ) );
		if ( function_exists( 'wc_get_logger' ) ) {
			wc_get_logger()->error( $message, array( 'source' => 'facture-electronique-factur-x', 'order' => $order->get_id() ) );
		}
	}

	/**
	 * Signale un écart d'arrondi entre WooCommerce et la facture.
	 *
	 * WooCommerce arrondit la TVA ligne par ligne, la norme EN 16931 par taux :
	 * un écart d'un ou deux centimes est possible.
	 *
	 * @param \WC_Order $order    Commande.
	 * @param Invoice   $invoice  Document émis.
	 * @param float     $expected Total TTC attendu.
	 */
	private function note_rounding_gap( \WC_Order $order, Invoice $invoice, $expected ) {
		$gap = round( $invoice->grand_total() - $expected, 2 );
		if ( abs( $gap ) > 0.05 ) {
			/* translators: 1: numéro, 2: écart en euros */
			$order->add_order_note( sprintf( __( 'Factur-X : attention, le total TTC de %1$s diffère de %2$s € de celui de la commande. Vérifiez vos réglages de TVA (franchise en base, taux) avant d\'envoyer la facture ; corrigez ensuite par un avoir si besoin.', 'facture-electronique-factur-x' ), $invoice->number, number_format( $gap, 2, ',', ' ' ) ) );
		} elseif ( 0.0 !== $gap ) {
			/* translators: 1: numéro, 2: écart en euros */
			$order->add_order_note( sprintf( __( 'Factur-X : le total TTC de %1$s diffère de %2$s € de celui de WooCommerce (arrondi de TVA par taux imposé par la norme).', 'facture-electronique-factur-x' ), $invoice->number, number_format( $gap, 2, ',', ' ' ) ) );
		}
	}

	/**
	 * Signale les lignes vendues en France sans TVA, souvent une erreur de
	 * configuration des taxes dans WooCommerce.
	 *
	 * @param \WC_Order $order   Commande.
	 * @param Invoice   $invoice Facture.
	 */
	private function note_untaxed_lines( \WC_Order $order, Invoice $invoice ) {
		foreach ( $invoice->lines as $line ) {
			if ( 'Z' === $line->vat_category ) {
				/* translators: %s: numéro de facture */
				$order->add_order_note( sprintf( __( 'Factur-X : la facture %s contient des lignes sans TVA pour un client en France. Vérifiez la configuration des taxes de WooCommerce.', 'facture-electronique-factur-x' ), $invoice->number ) );
				return;
			}
		}
	}

	/**
	 * Date du jour dans le fuseau du site.
	 *
	 * @return \DateTimeImmutable
	 */
	private function now() {
		return new \DateTimeImmutable( 'now', wp_timezone() );
	}

	/**
	 * Verrou MySQL nommé (évite une double facturation concurrente).
	 *
	 * @param string $name Nom.
	 * @return bool
	 */
	private function lock( $name ) {
		global $wpdb;
		return '1' === (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 10)', $name ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Libère un verrou.
	 *
	 * @param string $name Nom.
	 */
	private function unlock( $name ) {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $name ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}
}
