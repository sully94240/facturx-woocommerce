<?php
/**
 * Ligne de facture.
 *
 * @package FacturXWC
 */

namespace FacturXWC\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Une ligne de facture, montants hors taxes.
 */
class InvoiceLine {

	/** @var string Identifiant de ligne (BT-126). */
	public $id = '';

	/** @var string Désignation (BT-153). */
	public $name = '';

	/** @var string Référence vendeur, par exemple le SKU (BT-155). */
	public $seller_ref = '';

	/** @var float Quantité facturée (BT-129). */
	public $quantity = 1.0;

	/** @var string Unité UN/ECE rec. 20 (C62 = unité, H87 = pièce). */
	public $unit_code = 'C62';

	/** @var float Montant net HT de la ligne, remises déduites (BT-131). */
	public $net_amount = 0.0;

	/** @var float Taux de TVA en pourcentage (BT-152). */
	public $vat_rate = 0.0;

	/**
	 * Montant de TVA réellement facturé pour la ligne, s'il est connu.
	 *
	 * WooCommerce calcule la TVA ligne par ligne. En le reprenant, le total de
	 * la facture est égal au montant payé. La norme EN 16931 tolère un écart
	 * d'arrondi avec le calcul par taux (règle BR-CO-17).
	 *
	 * @var float|null
	 */
	public $vat_amount = null;

	/** @var string Catégorie de TVA UNCL5305 (S, Z, E, AE, K, G, O). */
	public $vat_category = 'S';

	/**
	 * Prix unitaire net HT (BT-146), déduit du montant de la ligne.
	 *
	 * @return float
	 */
	public function net_unit_price() {
		if ( 0.0 === (float) $this->quantity ) {
			return $this->net_amount;
		}
		return round( $this->net_amount / $this->quantity, 6 );
	}
}
