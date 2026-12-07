<?php
/**
 * Modèle de facture indépendant de WordPress.
 *
 * @package FacturXWC
 */

namespace FacturXWC\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Facture ou avoir au sens de la norme EN 16931.
 *
 * Tous les montants sont hors taxes sauf indication contraire. Les totaux
 * sont recalculés à partir des lignes pour respecter les règles de calcul
 * de la norme (BR-CO-10 à BR-CO-17).
 */
class Invoice {

	const TYPE_INVOICE     = '380';
	const TYPE_CREDIT_NOTE = '381';

	const NATURE_GOODS    = 'goods';
	const NATURE_SERVICES = 'services';
	const NATURE_MIXED    = 'mixed';

	/** @var string Numéro de facture (BT-1). */
	public $number = '';

	/** @var string Code type de document (BT-3). */
	public $type_code = self::TYPE_INVOICE;

	/** @var \DateTimeInterface Date d'émission (BT-2). */
	public $issue_date;

	/** @var \DateTimeInterface|null Date de livraison ou de fin de prestation (BT-72). */
	public $delivery_date;

	/** @var \DateTimeInterface|null Date d'échéance (BT-9). */
	public $due_date;

	/** @var string Devise (BT-5). */
	public $currency = 'EUR';

	/** @var string Nature des opérations : biens, services ou mixte. */
	public $nature = self::NATURE_GOODS;

	/** @var bool Facture déjà payée (commande réglée en ligne). */
	public $already_paid = false;

	/** @var Party */
	public $seller;

	/** @var Party */
	public $buyer;

	/** @var Party|null Adresse de livraison si différente (BG-13). */
	public $ship_to;

	/** @var InvoiceLine[] */
	public $lines = array();

	/** @var array<int, array{content: string, subject: string}> Notes (BG-1). */
	public $notes = array();

	/** @var string Référence de commande de l'acheteur (BT-13). */
	public $buyer_order_ref = '';

	/** @var string Référence de l'acheteur (BT-10). */
	public $buyer_reference = '';

	/** @var string Numéro de la facture d'origine pour un avoir (BT-25). */
	public $preceding_invoice_number = '';

	/** @var \DateTimeInterface|null Date de la facture d'origine (BT-26). */
	public $preceding_invoice_date;

	/** @var string Code moyen de paiement UNCL4461 (BT-81). */
	public $payment_means_code = '48';

	/** @var string Libellé du moyen de paiement (BT-82). */
	public $payment_means_label = '';

	/** @var string IBAN du vendeur (BT-84). */
	public $iban = '';

	/** @var string Conditions de paiement (BT-20). */
	public $payment_terms = '';

	/** @var string Motif d'exonération (BT-120), utilisé pour la catégorie E. */
	public $vat_exemption_reason = '';

	/** @var string Code d'exonération VATEX (BT-121). */
	public $vat_exemption_code = '';

	/**
	 * Cadre de facturation (BT-23) selon les spécifications françaises.
	 *
	 * B1/S1/M1 : dépôt d'une facture de biens, de services ou mixte.
	 * B2/S2/M2 : dépôt d'une facture déjà payée.
	 *
	 * @return string
	 */
	public function business_process_code() {
		$letter = array(
			self::NATURE_GOODS    => 'B',
			self::NATURE_SERVICES => 'S',
			self::NATURE_MIXED    => 'M',
		);
		$prefix = isset( $letter[ $this->nature ] ) ? $letter[ $this->nature ] : 'B';
		return $prefix . ( $this->already_paid ? '2' : '1' );
	}

	/**
	 * Indique si le document est un avoir.
	 *
	 * @return bool
	 */
	public function is_credit_note() {
		return self::TYPE_CREDIT_NOTE === $this->type_code;
	}

	/**
	 * Somme des montants nets des lignes (BT-106).
	 *
	 * @return float
	 */
	public function line_total() {
		$total = 0.0;
		foreach ( $this->lines as $line ) {
			$total += self::round( $line->net_amount );
		}
		return self::round( $total );
	}

	/**
	 * Ventilation de la TVA par catégorie et taux (BG-23).
	 *
	 * @return array<int, array{category: string, rate: float, basis: float, tax: float}>
	 */
	public function vat_breakdown() {
		$groups = array();
		foreach ( $this->lines as $line ) {
			$key = $line->vat_category . '|' . number_format( (float) $line->vat_rate, 2, '.', '' );
			if ( ! isset( $groups[ $key ] ) ) {
				$groups[ $key ] = array(
					'category' => $line->vat_category,
					'rate'     => (float) $line->vat_rate,
					'basis'    => 0.0,
					'tax'      => 0.0,
					'actual'   => 0.0,
					'known'    => true,
				);
			}
			$groups[ $key ]['basis'] += self::round( $line->net_amount );
			if ( null === $line->vat_amount ) {
				$groups[ $key ]['known'] = false;
			} else {
				$groups[ $key ]['actual'] += self::round( $line->vat_amount );
			}
		}
		foreach ( $groups as $key => $group ) {
			$basis    = self::round( $group['basis'] );
			$computed = self::round( $basis * $group['rate'] / 100 );
			$tax      = $computed;
			// TVA réellement facturée, si elle reste dans la tolérance de la norme (BR-CO-17).
			if ( $group['known'] && abs( self::round( $group['actual'] ) - $computed ) < 1.0 ) {
				$tax = self::round( $group['actual'] );
			}
			$groups[ $key ] = array(
				'category' => $group['category'],
				'rate'     => $group['rate'],
				'basis'    => $basis,
				'tax'      => $tax,
			);
		}
		ksort( $groups );
		return array_values( $groups );
	}

	/**
	 * Total de la TVA (BT-110).
	 *
	 * @return float
	 */
	public function tax_total() {
		$total = 0.0;
		foreach ( $this->vat_breakdown() as $group ) {
			$total += $group['tax'];
		}
		return self::round( $total );
	}

	/**
	 * Total TTC (BT-112).
	 *
	 * @return float
	 */
	public function grand_total() {
		return self::round( $this->line_total() + $this->tax_total() );
	}

	/**
	 * Montant déjà payé (BT-113).
	 *
	 * @return float
	 */
	public function prepaid_amount() {
		return $this->already_paid ? $this->grand_total() : 0.0;
	}

	/**
	 * Montant restant dû (BT-115).
	 *
	 * @return float
	 */
	public function due_amount() {
		return self::round( $this->grand_total() - $this->prepaid_amount() );
	}

	/**
	 * Arrondi monétaire à deux décimales.
	 *
	 * @param float $amount Montant.
	 * @return float
	 */
	public static function round( $amount ) {
		return round( (float) $amount + 0.0, 2 );
	}
}
