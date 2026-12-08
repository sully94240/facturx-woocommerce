<?php
/**
 * Conversion d'une commande WooCommerce en facture.
 *
 * @package FacturXWC
 */

namespace FacturXWC\WP;

defined( 'ABSPATH' ) || exit;

use FacturXWC\Core\Identifiers;
use FacturXWC\Core\Invoice;
use FacturXWC\Core\InvoiceLine;
use FacturXWC\Core\Party;

/**
 * Construit des objets Invoice à partir de WC_Order et WC_Order_Refund.
 */
class OrderMapper {

	/** Taux de TVA applicables en France (métropole et DOM). */
	const FRENCH_RATES = array( 20.0, 10.0, 8.5, 5.5, 2.1, 1.75, 1.05, 0.9 );

	/** Pays de l'Union européenne (hors France). */
	const EU_COUNTRIES = array( 'AT', 'BE', 'BG', 'CY', 'CZ', 'DE', 'DK', 'EE', 'ES', 'FI', 'GR', 'HR', 'HU', 'IE', 'IT', 'LT', 'LU', 'LV', 'MT', 'NL', 'PL', 'PT', 'RO', 'SE', 'SI', 'SK' );

	/** Clés des champs ajoutés au paiement (classique puis blocs). */
	const META_SIREN = array( '_billing_siren', '_wc_other/facture-electronique-factur-x/siren' );
	const META_VAT   = array( '_billing_vat_number', '_wc_other/facture-electronique-factur-x/vat-number' );

	/** @var Settings */
	private $settings;

	/**
	 * Constructeur.
	 *
	 * @param Settings $settings Réglages.
	 */
	public function __construct( Settings $settings ) {
		$this->settings = $settings;
	}

	/**
	 * Facture d'une commande.
	 *
	 * @param \WC_Order          $order  Commande.
	 * @param string             $number Numéro attribué.
	 * @param \DateTimeImmutable $date   Date d'émission.
	 * @return Invoice
	 */
	public function invoice( \WC_Order $order, $number, \DateTimeImmutable $date ) {
		$invoice                  = $this->base( $order, $number, $date );
		$invoice->type_code       = Invoice::TYPE_INVOICE;
		$invoice->already_paid    = $order->is_paid();
		$invoice->buyer_order_ref = (string) $order->get_order_number();

		$index = 1;
		foreach ( $order->get_items( array( 'line_item', 'shipping', 'fee' ) ) as $item ) {
			$line = $this->line( $item, $invoice, (string) $index, 1 );
			if ( $line ) {
				$invoice->lines[] = $line;
				++$index;
			}
		}
		return $invoice;
	}

	/**
	 * Avoir d'un remboursement.
	 *
	 * @param \WC_Order_Refund   $refund         Remboursement.
	 * @param \WC_Order          $order          Commande d'origine.
	 * @param string             $number         Numéro attribué.
	 * @param \DateTimeImmutable $date           Date d'émission.
	 * @param string             $invoice_number Numéro de la facture d'origine.
	 * @param string             $invoice_date   Date de la facture d'origine (Y-m-d).
	 * @return Invoice
	 */
	public function credit_note( \WC_Order_Refund $refund, \WC_Order $order, $number, \DateTimeImmutable $date, $invoice_number, $invoice_date ) {
		$invoice                           = $this->base( $order, $number, $date );
		$invoice->type_code                = Invoice::TYPE_CREDIT_NOTE;
		$invoice->already_paid             = true;
		$invoice->buyer_order_ref          = (string) $order->get_order_number();
		$invoice->preceding_invoice_number = (string) $invoice_number;
		$invoice->preceding_invoice_date   = $invoice_date ? new \DateTimeImmutable( $invoice_date ) : null;
		$invoice->payment_terms            = '';
		if ( $refund->get_reason() ) {
			$invoice->notes[] = array(
				'content' => 'Motif : ' . $refund->get_reason(),
				'subject' => 'AAI',
			);
		}

		$index = 1;
		foreach ( $refund->get_items( array( 'line_item', 'shipping', 'fee' ) ) as $item ) {
			$line = $this->line( $item, $invoice, (string) $index, -1 );
			if ( $line ) {
				$invoice->lines[] = $line;
				++$index;
			}
		}

		if ( empty( $invoice->lines ) ) {
			$invoice->lines = $this->proportional_lines( $order, abs( (float) $refund->get_amount() ), $invoice );
		}
		return $invoice;
	}

	/**
	 * Données communes aux factures et aux avoirs.
	 *
	 * @param \WC_Order          $order  Commande.
	 * @param string             $number Numéro.
	 * @param \DateTimeImmutable $date   Date d'émission.
	 * @return Invoice
	 */
	private function base( \WC_Order $order, $number, \DateTimeImmutable $date ) {
		$invoice             = new Invoice();
		$invoice->number     = $number;
		$invoice->issue_date = $date;
		$invoice->currency   = $order->get_currency();
		$invoice->nature     = $this->settings->get( 'fxwc_nature' );
		$invoice->seller     = $this->settings->seller();
		$invoice->buyer      = $this->buyer( $order );
		$invoice->ship_to    = $this->ship_to( $order );
		$invoice->iban       = $this->settings->get( 'fxwc_iban' );

		$delivered = $order->get_date_completed() ? $order->get_date_completed() : ( $order->get_date_paid() ? $order->get_date_paid() : $order->get_date_created() );
		if ( $delivered ) {
			$invoice->delivery_date = new \DateTimeImmutable( $delivered->date( 'Y-m-d' ) );
		}

		list( $code, $label )         = $this->payment_means( $order );
		$invoice->payment_means_code  = $code;
		$invoice->payment_means_label = $label;
		$invoice->payment_terms       = $this->settings->get( 'fxwc_payment_terms' );

		if ( $this->settings->enabled( 'fxwc_vat_franchise' ) ) {
			$invoice->vat_exemption_reason = $this->settings->get( 'fxwc_franchise_reason' );
			$invoice->vat_exemption_code   = 'VATEX-FR-FRANCHISE';
		}

		$notes = array(
			'PMD' => $this->settings->get( 'fxwc_note_pmd' ),
			'PMT' => $this->settings->get( 'fxwc_note_pmt' ),
			'AAB' => $this->settings->get( 'fxwc_note_aab' ),
		);
		foreach ( $notes as $subject => $content ) {
			if ( '' !== trim( $content ) ) {
				$invoice->notes[] = array(
					'content' => trim( $content ),
					'subject' => $subject,
				);
			}
		}
		return $invoice;
	}

	/**
	 * Acheteur à partir de l'adresse de facturation.
	 *
	 * @param \WC_Order $order Commande.
	 * @return Party
	 */
	public function buyer( \WC_Order $order ) {
		$buyer             = new Party();
		$buyer->siren      = Identifiers::siren_from( $this->meta( $order, self::META_SIREN ) );
		$vat               = Identifiers::normalize( $this->meta( $order, self::META_VAT ) );
		$buyer->vat_number = Identifiers::is_valid_vat( $vat ) ? $vat : '';
		$person            = trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() );
		$company           = trim( $order->get_billing_company() );
		$buyer->name       = ( $buyer->is_business() && '' !== $company ) ? $company : ( '' !== $person ? $person : $company );
		if ( '' === $buyer->name ) {
			$buyer->name = $order->get_billing_email();
		}
		$buyer->address_line1 = $order->get_billing_address_1();
		$buyer->address_line2 = $order->get_billing_address_2();
		$buyer->postcode      = $order->get_billing_postcode();
		$buyer->city          = $order->get_billing_city();
		$buyer->country       = $order->get_billing_country() ? $order->get_billing_country() : 'FR';
		$buyer->email         = $order->get_billing_email();
		$buyer->phone         = $order->get_billing_phone();
		return $buyer;
	}

	/**
	 * Adresse de livraison si elle diffère de la facturation.
	 *
	 * @param \WC_Order $order Commande.
	 * @return Party|null
	 */
	private function ship_to( \WC_Order $order ) {
		if ( ! $order->has_shipping_address() ) {
			return null;
		}
		$same = $order->get_shipping_address_1() === $order->get_billing_address_1()
			&& $order->get_shipping_postcode() === $order->get_billing_postcode()
			&& $order->get_shipping_city() === $order->get_billing_city();
		if ( $same ) {
			return null;
		}
		$party                = new Party();
		$party->name          = trim( $order->get_shipping_company() ? $order->get_shipping_company() : $order->get_shipping_first_name() . ' ' . $order->get_shipping_last_name() );
		$party->address_line1 = $order->get_shipping_address_1();
		$party->address_line2 = $order->get_shipping_address_2();
		$party->postcode      = $order->get_shipping_postcode();
		$party->city          = $order->get_shipping_city();
		$party->country       = $order->get_shipping_country() ? $order->get_shipping_country() : 'FR';
		return $party;
	}

	/**
	 * Convertit un article de commande en ligne de facture.
	 *
	 * @param \WC_Order_Item $item    Article (produit, livraison ou frais).
	 * @param Invoice        $invoice Facture en cours (acheteur, vendeur).
	 * @param string         $id      Numéro de ligne.
	 * @param int            $sign    1 pour une facture, -1 pour un avoir (montants WooCommerce négatifs).
	 * @return InvoiceLine|null
	 */
	private function line( \WC_Order_Item $item, Invoice $invoice, $id, $sign ) {
		$net = $sign * (float) $item->get_total();
		$tax = $sign * (float) $item->get_total_tax();
		if ( 0.0 === round( $net, 2 ) && 0.0 === round( $tax, 2 ) ) {
			return null;
		}

		$line             = new InvoiceLine();
		$line->id         = $id;
		$line->net_amount = round( $net, 2 );

		if ( $item instanceof \WC_Order_Item_Product ) {
			$line->name     = $item->get_name();
			$line->quantity = abs( (float) $item->get_quantity() );
			$product        = $item->get_product();
			if ( $product && $product->get_sku() ) {
				$line->seller_ref = $product->get_sku();
			}
			$line->unit_code = 'C62';
		} elseif ( $item instanceof \WC_Order_Item_Shipping ) {
			$line->name     = 'Livraison : ' . $item->get_name();
			$line->quantity = 1;
		} else {
			$line->name     = $item->get_name();
			$line->quantity = 1;
		}
		if ( 0.0 === $line->quantity ) {
			$line->quantity = 1;
		}

		list( $line->vat_category, $line->vat_rate ) = $this->vat( $item, $net, $tax, $invoice );
		$line->vat_amount = 'S' === $line->vat_category ? round( $tax, 2 ) : 0.0;
		return $line;
	}

	/**
	 * Détermine la catégorie et le taux de TVA d'un article.
	 *
	 * @param \WC_Order_Item $item    Article.
	 * @param float          $net     Montant HT.
	 * @param float          $tax     Montant de TVA.
	 * @param Invoice        $invoice Facture.
	 * @return array{0: string, 1: float}
	 */
	private function vat( \WC_Order_Item $item, $net, $tax, Invoice $invoice ) {
		if ( $this->settings->enabled( 'fxwc_vat_franchise' ) ) {
			return array( 'E', 0.0 );
		}
		if ( abs( $tax ) >= 0.005 ) {
			return array( 'S', $this->rate( $item, $net, $tax ) );
		}
		$buyer = $invoice->buyer;
		if ( in_array( $buyer->country, self::EU_COUNTRIES, true ) && '' !== $buyer->vat_number ) {
			return array( 'K', 0.0 );
		}
		if ( 'FR' !== $buyer->country && ! in_array( $buyer->country, self::EU_COUNTRIES, true ) ) {
			return array( 'G', 0.0 );
		}
		return array( 'Z', 0.0 );
	}

	/**
	 * Taux de TVA d'un article : taux configuré dans WooCommerce, sinon déduit.
	 *
	 * @param \WC_Order_Item $item Article.
	 * @param float          $net  Montant HT.
	 * @param float          $tax  TVA.
	 * @return float
	 */
	private function rate( \WC_Order_Item $item, $net, $tax ) {
		$taxes = method_exists( $item, 'get_taxes' ) ? $item->get_taxes() : array();
		if ( ! empty( $taxes['total'] ) ) {
			foreach ( $taxes['total'] as $rate_id => $amount ) {
				if ( '' === $amount || null === $amount ) {
					continue;
				}
				if ( method_exists( '\WC_Tax', 'get_rate_percent_value' ) ) {
					$percent = (float) \WC_Tax::get_rate_percent_value( $rate_id );
					if ( $percent > 0 ) {
						return $percent;
					}
				}
			}
		}
		return self::snap_rate( $net, $tax );
	}

	/**
	 * Retrouve le taux français le plus proche du ratio TVA / HT.
	 *
	 * @param float $net HT.
	 * @param float $tax TVA.
	 * @return float
	 */
	public static function snap_rate( $net, $tax ) {
		if ( 0.0 === (float) $net ) {
			return 20.0;
		}
		$ratio = abs( $tax / $net ) * 100;
		$best  = self::FRENCH_RATES[0];
		foreach ( self::FRENCH_RATES as $rate ) {
			if ( abs( $rate - $ratio ) < abs( $best - $ratio ) ) {
				$best = $rate;
			}
		}
		return abs( $best - $ratio ) <= 0.5 ? $best : round( $ratio, 2 );
	}

	/**
	 * Lignes d'un remboursement saisi en montant seul : réparties au prorata
	 * des taux de TVA de la commande.
	 *
	 * @param \WC_Order $order  Commande.
	 * @param float     $amount Montant TTC remboursé.
	 * @param Invoice   $credit Avoir en cours.
	 * @return InvoiceLine[]
	 */
	private function proportional_lines( \WC_Order $order, $amount, Invoice $credit ) {
		$source        = new Invoice();
		$source->buyer = $credit->buyer;
		$index         = 1;
		foreach ( $order->get_items( array( 'line_item', 'shipping', 'fee' ) ) as $item ) {
			$line = $this->line( $item, $source, (string) $index, 1 );
			if ( $line ) {
				$source->lines[] = $line;
				++$index;
			}
		}
		$order_total = $source->grand_total();
		if ( $order_total <= 0 ) {
			return array();
		}
		$amount = round( min( $amount, $order_total ), 2 );
		$ratio  = $amount / $order_total;
		$groups = $source->vat_breakdown();
		$lines  = array();
		$left   = $amount;
		foreach ( $groups as $i => $group ) {
			// Répartit le montant TTC remboursé ; le dernier taux absorbe l'arrondi
			// pour que le total de l'avoir soit exactement le montant remboursé.
			$gross = ( count( $groups ) - 1 === $i ) ? $left : round( ( $group['basis'] + $group['tax'] ) * $ratio, 2 );
			$left  = round( $left - $gross, 2 );
			$net   = round( $gross / ( 1 + $group['rate'] / 100 ), 2 );

			$line               = new InvoiceLine();
			$line->id           = (string) ( $i + 1 );
			$line->name         = 'Remboursement partiel' . ( 'S' === $group['category'] ? ' (TVA ' . str_replace( '.', ',', (string) $group['rate'] ) . ' %)' : '' );
			$line->quantity     = 1;
			$line->net_amount   = $net;
			$line->vat_amount   = round( $gross - $net, 2 );
			$line->vat_category = $group['category'];
			$line->vat_rate     = $group['rate'];
			$lines[]            = $line;
		}
		return $lines;
	}

	/**
	 * Moyen de paiement (code UNCL4461 et libellé).
	 *
	 * @param \WC_Order $order Commande.
	 * @return array{0: string, 1: string}
	 */
	private function payment_means( \WC_Order $order ) {
		$map  = array(
			'bacs'   => '30',
			'cheque' => '20',
			'cod'    => '10',
		);
		$id   = $order->get_payment_method();
		$code = isset( $map[ $id ] ) ? $map[ $id ] : '48';
		return array( $code, (string) $order->get_payment_method_title() );
	}

	/**
	 * Première valeur non vide parmi plusieurs clés de méta.
	 *
	 * @param \WC_Order $order Commande.
	 * @param string[]  $keys  Clés.
	 * @return string
	 */
	private function meta( \WC_Order $order, array $keys ) {
		foreach ( $keys as $key ) {
			$value = $order->get_meta( $key );
			if ( '' !== (string) $value ) {
				return (string) $value;
			}
		}
		return '';
	}
}
