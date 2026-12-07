<?php
/**
 * Factures d'exemple pour les tests.
 *
 * @package FacturXWC
 */

namespace FacturXWC\Tests;

use FacturXWC\Core\Invoice;
use FacturXWC\Core\InvoiceLine;
use FacturXWC\Core\Party;

/**
 * Fabrique de factures de test.
 */
class Fixtures {

	/**
	 * Vendeur assujetti à la TVA.
	 *
	 * @return Party
	 */
	public static function seller() {
		$seller                = new Party();
		$seller->name          = 'Atelier Dupont SARL';
		$seller->siren         = '732829320';
		$seller->vat_number    = 'FR44732829320';
		$seller->address_line1 = '12 rue des Lilas';
		$seller->postcode      = '75011';
		$seller->city          = 'Paris';
		$seller->country       = 'FR';
		$seller->email         = 'contact@atelier-dupont.example';
		$seller->legal_info    = 'SARL au capital de 10 000 € - RCS Paris 732 829 320';
		return $seller;
	}

	/**
	 * Client professionnel.
	 *
	 * @return Party
	 */
	public static function business_buyer() {
		$buyer                = new Party();
		$buyer->name          = 'Boulangerie Martin';
		$buyer->siren         = '542051180';
		$buyer->vat_number    = 'FR40542051180';
		$buyer->address_line1 = '3 place du Marché';
		$buyer->postcode      = '69002';
		$buyer->city          = 'Lyon';
		$buyer->country       = 'FR';
		$buyer->email         = 'compta@boulangerie-martin.example';
		return $buyer;
	}

	/**
	 * Client particulier.
	 *
	 * @return Party
	 */
	public static function consumer_buyer() {
		$buyer                = new Party();
		$buyer->name          = 'Camille Leroy';
		$buyer->address_line1 = '8 avenue Jean Jaurès';
		$buyer->postcode      = '33000';
		$buyer->city          = 'Bordeaux';
		$buyer->country       = 'FR';
		$buyer->email         = 'camille@example.org';
		return $buyer;
	}

	/**
	 * Facture B2B à deux taux de TVA, déjà payée.
	 *
	 * @return Invoice
	 */
	public static function b2b_invoice() {
		$invoice                  = new Invoice();
		$invoice->number          = 'F-2027-00042';
		$invoice->issue_date      = new \DateTimeImmutable( '2027-09-15' );
		$invoice->delivery_date   = new \DateTimeImmutable( '2027-09-14' );
		$invoice->seller          = self::seller();
		$invoice->buyer           = self::business_buyer();
		$invoice->buyer_order_ref = '1042';
		$invoice->already_paid    = true;
		$invoice->payment_means_code  = '48';
		$invoice->payment_means_label = 'Carte bancaire';
		$invoice->notes           = self::legal_notes();

		$invoice->lines[] = self::line( '1', 'Tablier en lin', 3, 75.0, 20.0, 'TAB-LIN' );
		$invoice->lines[] = self::line( '2', 'Livre de recettes', 1, 23.70, 5.5, 'LIV-01' );
		$invoice->lines[] = self::line( '3', 'Livraison Colissimo', 1, 8.25, 20.0 );
		return $invoice;
	}

	/**
	 * Facture d'un micro-entrepreneur en franchise en base de TVA.
	 *
	 * @return Invoice
	 */
	public static function franchise_invoice() {
		$invoice                       = new Invoice();
		$invoice->number               = 'F-2027-00007';
		$invoice->issue_date           = new \DateTimeImmutable( '2027-10-02' );
		$invoice->delivery_date        = new \DateTimeImmutable( '2027-10-02' );
		$invoice->nature               = Invoice::NATURE_SERVICES;
		$invoice->seller               = self::seller();
		$invoice->seller->vat_number   = '';
		$invoice->buyer                = self::consumer_buyer();
		$invoice->already_paid         = false;
		$invoice->due_date             = new \DateTimeImmutable( '2027-11-01' );
		$invoice->payment_means_code   = '58';
		$invoice->payment_means_label  = 'Virement SEPA';
		$invoice->iban                 = 'FR76 3000 6000 0112 3456 7890 189';
		$invoice->vat_exemption_reason = 'TVA non applicable, art. 293 B du CGI';
		$invoice->vat_exemption_code   = 'VATEX-FR-FRANCHISE';
		$invoice->notes                = self::legal_notes();

		$line               = self::line( '1', 'Atelier découverte poterie', 2, 90.0, 0.0 );
		$line->vat_category = 'E';
		$invoice->lines[]   = $line;
		return $invoice;
	}

	/**
	 * Facture dont la TVA a été arrondie ligne par ligne (cas WooCommerce).
	 *
	 * @return Invoice
	 */
	public static function rounded_by_line_invoice() {
		$invoice                       = self::b2b_invoice();
		$invoice->number               = 'F-2027-00043';
		$invoice->lines[0]->vat_amount = 15.0;
		$invoice->lines[1]->vat_amount = 1.30;
		$invoice->lines[2]->vat_amount = 1.66;
		return $invoice;
	}

	/**
	 * Livraison intracommunautaire de biens à un professionnel allemand.
	 *
	 * @return Invoice
	 */
	public static function intra_community_invoice() {
		$invoice                    = self::b2b_invoice();
		$invoice->number            = 'F-2027-00044';
		$invoice->buyer->name       = 'Bäckerei Schmidt GmbH';
		$invoice->buyer->siren      = '';
		$invoice->buyer->vat_number = 'DE123456789';
		$invoice->buyer->postcode   = '10115';
		$invoice->buyer->city       = 'Berlin';
		$invoice->buyer->country    = 'DE';
		foreach ( $invoice->lines as $line ) {
			$line->vat_category = 'K';
			$line->vat_rate     = 0.0;
		}
		return $invoice;
	}

	/**
	 * Avoir partiel sur la facture B2B.
	 *
	 * @return Invoice
	 */
	public static function credit_note() {
		$invoice                           = self::b2b_invoice();
		$invoice->number                   = 'AV-2027-00003';
		$invoice->type_code                = Invoice::TYPE_CREDIT_NOTE;
		$invoice->issue_date               = new \DateTimeImmutable( '2027-09-20' );
		$invoice->preceding_invoice_number = 'F-2027-00042';
		$invoice->preceding_invoice_date   = new \DateTimeImmutable( '2027-09-15' );
		$invoice->lines                    = array( self::line( '1', 'Tablier en lin', 1, 25.0, 20.0, 'TAB-LIN' ) );
		return $invoice;
	}

	/**
	 * Mentions obligatoires entre professionnels.
	 *
	 * @return array
	 */
	public static function legal_notes() {
		return array(
			array(
				'content' => 'En cas de retard de paiement, pénalités au taux de 3 fois le taux d\'intérêt légal.',
				'subject' => 'PMD',
			),
			array(
				'content' => 'Indemnité forfaitaire pour frais de recouvrement : 40 €.',
				'subject' => 'PMT',
			),
			array(
				'content' => 'Pas d\'escompte pour paiement anticipé.',
				'subject' => 'AAB',
			),
		);
	}

	/**
	 * Raccourci de création de ligne.
	 *
	 * @param string $id       Identifiant.
	 * @param string $name     Désignation.
	 * @param float  $quantity Quantité.
	 * @param float  $net      Montant HT.
	 * @param float  $rate     Taux de TVA.
	 * @param string $ref      Référence.
	 * @return InvoiceLine
	 */
	public static function line( $id, $name, $quantity, $net, $rate, $ref = '' ) {
		$line             = new InvoiceLine();
		$line->id         = $id;
		$line->name       = $name;
		$line->quantity   = $quantity;
		$line->net_amount = $net;
		$line->vat_rate   = $rate;
		$line->seller_ref = $ref;
		return $line;
	}
}
