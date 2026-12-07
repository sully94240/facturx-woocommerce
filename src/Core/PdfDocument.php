<?php
/**
 * Document FPDF avec pied de page.
 *
 * @package FacturXWC
 */

namespace FacturXWC\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Ajoute à chaque page les mentions légales du vendeur et la pagination.
 */
class PdfDocument extends \FPDF {

	/** @var string Texte du pied de page, déjà encodé en windows-1252. */
	public $footer_text = '';

	/** @var string Police du pied de page. */
	public $footer_font = 'Helvetica';

	/**
	 * Pied de page.
	 */
	public function Footer() { // phpcs:ignore WordPress.NamingConventions.ValidFunctionName -- méthode de FPDF.
		$this->SetY( -13 );
		$this->SetDrawColor( 200, 200, 200 );
		$this->Line( 15, $this->GetY(), 195, $this->GetY() );
		$this->SetY( -11 );
		$this->SetFont( $this->footer_font, '', 7 );
		$this->SetTextColor( 110, 110, 110 );
		$this->Cell( 150, 4, $this->footer_text, 0, 0, 'L' );
		$this->Cell( 30, 4, $this->PageNo() . ' / {nb}', 0, 0, 'R' );
		$this->SetTextColor( 0, 0, 0 );
	}
}
