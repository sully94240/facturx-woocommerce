<?php
/**
 * Rendu PDF lisible de la facture.
 *
 * @package FacturXWC
 */

namespace FacturXWC\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Dessine la facture avec FPDF et une police embarquée (exigence PDF/A).
 */
class PdfRenderer {

	const FONT = 'DejaVu';

	/** @var \FPDF */
	private $pdf;

	/** @var string */
	private $currency_symbol = '€';

	/** @var bool Vendeur en franchise en base de TVA. */
	private $franchise = false;

	/** @var array{logo: string, color: int[], footer: string} Personnalisation. */
	private $style = array(
		'logo'   => '',
		'color'  => array( 0, 0, 0 ),
		'footer' => '',
	);

	/**
	 * Personnalise le rendu.
	 *
	 * @param array{logo?: string, color?: string, footer?: string} $style Chemin d'un logo PNG ou JPEG, couleur #rrggbb, texte de pied de page.
	 */
	public function set_style( array $style ) {
		$logo = isset( $style['logo'] ) ? (string) $style['logo'] : '';
		$this->style['logo'] = ( '' !== $logo && is_readable( $logo ) && preg_match( '/\.(png|jpe?g)$/i', $logo ) ) ? $logo : '';
		$color = isset( $style['color'] ) ? (string) $style['color'] : '';
		$this->style['color'] = preg_match( '/^#([0-9a-f]{2})([0-9a-f]{2})([0-9a-f]{2})$/i', $color, $m )
			? array( hexdec( $m[1] ), hexdec( $m[2] ), hexdec( $m[3] ) )
			: array( 0, 0, 0 );
		$this->style['footer'] = isset( $style['footer'] ) ? trim( (string) $style['footer'] ) : '';
	}

	/**
	 * Produit le PDF (avant intégration du XML).
	 *
	 * @param Invoice $invoice Facture.
	 * @return string Contenu binaire du PDF.
	 */
	public function render( Invoice $invoice ) {
		$this->currency_symbol = 'EUR' === $invoice->currency ? '€' : $invoice->currency;
		$this->franchise       = 'VATEX-FR-FRANCHISE' === $invoice->vat_exemption_code;

		$footer = array_filter( array( $invoice->seller->name, $invoice->seller->legal_info ) );
		$pdf    = new PdfDocument( 'P', 'mm', 'A4' );
		$pdf->footer_text = $this->text( implode( ' - ', $footer ) );
		$this->pdf = $pdf;
		$fonts     = dirname( __DIR__, 2 ) . '/assets/fonts/';
		$pdf->AddFont( self::FONT, '', 'DejaVuSans.json', $fonts );
		$pdf->AddFont( self::FONT, 'B', 'DejaVuSans-Bold.json', $fonts );
		$pdf->footer_font = self::FONT;
		$pdf->SetTitle( $this->text( $this->title( $invoice ) . ' ' . $invoice->number ) );
		$pdf->SetAuthor( $this->text( $invoice->seller->name ) );
		$pdf->SetCreator( 'Facture électronique Factur-X' );
		$pdf->SetAutoPageBreak( true, 20 );
		$pdf->SetMargins( 15, 15, 15 );
		$pdf->AliasNbPages();
		$pdf->AddPage();

		$this->header_block( $invoice );
		$this->parties( $invoice );
		$this->lines( $invoice );
		$this->totals( $invoice );
		$this->footer_block( $invoice );

		return $pdf->Output( 'S' );
	}

	/**
	 * Titre du document.
	 *
	 * @param Invoice $invoice Facture.
	 * @return string
	 */
	private function title( Invoice $invoice ) {
		return $invoice->is_credit_note() ? 'Avoir' : 'Facture';
	}

	/**
	 * Vendeur, numéro et dates.
	 *
	 * @param Invoice $invoice Facture.
	 */
	private function header_block( Invoice $invoice ) {
		$pdf    = $this->pdf;
		$seller = $invoice->seller;

		if ( '' !== $this->style['logo'] ) {
			try {
				$pdf->Image( $this->style['logo'], 15, 12, 0, 16 );
				$pdf->SetY( 31 );
			} catch ( \Exception $e ) {
				$pdf->SetY( 15 );
			}
		}
		list( $r, $g, $b ) = $this->style['color'];
		$pdf->SetFont( self::FONT, 'B', 14 );
		$pdf->Cell( 100, 7, $this->text( $seller->name ), 0, 0 );
		$pdf->SetFont( self::FONT, 'B', 18 );
		$pdf->SetTextColor( $r, $g, $b );
		$pdf->Cell( 80, 7, $this->text( mb_strtoupper( $this->title( $invoice ) ) ), 0, 1, 'R' );
		$pdf->SetTextColor( 0, 0, 0 );

		$pdf->SetFont( self::FONT, '', 9 );
		$y = $pdf->GetY();
		$pdf->MultiCell( 100, 4.5, $this->text( $this->address_lines( $seller, true ) ) );
		$left_end = $pdf->GetY();

		$pdf->SetXY( 115, $y );
		$right   = array();
		$right[] = 'N° ' . $invoice->number;
		$right[] = 'Date : ' . $invoice->issue_date->format( 'd/m/Y' );
		if ( $invoice->delivery_date ) {
			$right[] = ( Invoice::NATURE_SERVICES === $invoice->nature ? 'Prestation : ' : 'Livraison : ' ) . $invoice->delivery_date->format( 'd/m/Y' );
		}
		if ( '' !== $invoice->buyer_order_ref ) {
			$right[] = 'Commande : ' . $invoice->buyer_order_ref;
		}
		if ( '' !== $invoice->preceding_invoice_number ) {
			$right[] = 'Facture d\'origine : ' . $invoice->preceding_invoice_number;
		}
		$pdf->MultiCell( 80, 4.5, $this->text( implode( "\n", $right ) ), 0, 'R' );
		$pdf->SetY( max( $left_end, $pdf->GetY() ) + 6 );
	}

	/**
	 * Bloc acheteur et adresse de livraison.
	 *
	 * @param Invoice $invoice Facture.
	 */
	private function parties( Invoice $invoice ) {
		$pdf = $this->pdf;
		$y   = $pdf->GetY();

		$pdf->SetFont( self::FONT, 'B', 9 );
		$pdf->SetX( 15 );
		$pdf->Cell( 85, 5, $this->text( 'Facturé à' ), 0, 2 );
		$pdf->SetFont( self::FONT, '', 9 );
		$buyer_text = $invoice->buyer->name . "\n" . $this->address_lines( $invoice->buyer, false );
		$pdf->MultiCell( 85, 4.5, $this->text( $buyer_text ), 0, 'L' );
		$left_end = $pdf->GetY();

		$right_end = $y;
		if ( $invoice->ship_to ) {
			$pdf->SetXY( 110, $y );
			$pdf->SetFont( self::FONT, 'B', 9 );
			$pdf->Cell( 85, 5, $this->text( 'Livré à' ), 0, 2 );
			$pdf->SetFont( self::FONT, '', 9 );
			$ship_text = trim( $invoice->ship_to->name . "\n" . $this->address_lines( $invoice->ship_to, false ) );
			$pdf->MultiCell( 85, 4.5, $this->text( $ship_text ), 0, 'L' );
			$right_end = $pdf->GetY();
		}
		$pdf->SetY( max( $left_end, $right_end ) + 6 );
	}

	/**
	 * Tableau des lignes.
	 *
	 * @param Invoice $invoice Facture.
	 */
	private function lines( Invoice $invoice ) {
		$pdf    = $this->pdf;
		$widths = array( 85, 18, 27, 18, 32 );
		$heads  = array( 'Désignation', 'Qté', 'PU HT', 'TVA', 'Total HT' );

		$pdf->SetFont( self::FONT, 'B', 9 );
		list( $r, $g, $b ) = $this->style['color'];
		if ( array( 0, 0, 0 ) === $this->style['color'] ) {
			$pdf->SetFillColor( 238, 238, 238 );
		} else {
			$pdf->SetFillColor( $r, $g, $b );
			$pdf->SetTextColor( 255, 255, 255 );
		}
		foreach ( $heads as $i => $head ) {
			$pdf->Cell( $widths[ $i ], 7, $this->text( $head ), 'B', 0, 0 === $i ? 'L' : 'R', true );
		}
		$pdf->SetTextColor( 0, 0, 0 );
		$pdf->Ln();

		$pdf->SetFont( self::FONT, '', 9 );
		foreach ( $invoice->lines as $line ) {
			$name = $line->name;
			if ( '' !== $line->seller_ref ) {
				$name .= ' (' . $line->seller_ref . ')';
			}
			$y = $pdf->GetY();
			$pdf->MultiCell( $widths[0], 5, $this->text( $name ), 0, 'L' );
			$end = $pdf->GetY();
			$pdf->SetXY( 15 + $widths[0], $y );
			$pdf->Cell( $widths[1], 5, $this->text( $this->number( $line->quantity ) ), 0, 0, 'R' );
			$pdf->Cell( $widths[2], 5, $this->text( $this->money( $line->net_unit_price() ) ), 0, 0, 'R' );
			$pdf->Cell( $widths[3], 5, $this->text( $this->vat_label( $line->vat_category, $line->vat_rate ) ), 0, 0, 'R' );
			$pdf->Cell( $widths[4], 5, $this->text( $this->money( $line->net_amount ) ), 0, 0, 'R' );
			$pdf->SetY( max( $end, $y + 5 ) + 1 );
		}
		$pdf->Cell( array_sum( $widths ), 1, '', 'T', 1 );
		$pdf->Ln( 2 );
	}

	/**
	 * Ventilation de TVA et totaux.
	 *
	 * @param Invoice $invoice Facture.
	 */
	private function totals( Invoice $invoice ) {
		$pdf = $this->pdf;
		$pdf->SetFont( self::FONT, '', 9 );

		$rows = array( array( 'Total HT', $this->money( $invoice->line_total() ) ) );
		foreach ( $invoice->vat_breakdown() as $group ) {
			$label = in_array( $group['category'], array( 'S', 'Z' ), true )
				? 'TVA ' . $this->vat_label( $group['category'], $group['rate'] ) . ' sur ' . $this->money( $group['basis'] )
				: $this->vat_total_label( $group['category'] );
			$rows[] = array( $label, $this->money( $group['tax'] ) );
		}
		foreach ( $rows as $row ) {
			$pdf->SetX( 110 );
			$pdf->Cell( 53, 5.5, $this->text( $row[0] ), 0, 0, 'R' );
			$pdf->Cell( 32, 5.5, $this->text( $row[1] ), 0, 1, 'R' );
		}

		$pdf->SetFont( self::FONT, 'B', 10 );
		$pdf->SetX( 110 );
		$pdf->Cell( 53, 7, $this->text( 'Total TTC' ), 'T', 0, 'R' );
		$pdf->Cell( 32, 7, $this->text( $this->money( $invoice->grand_total() ) ), 'T', 1, 'R' );

		$pdf->SetFont( self::FONT, '', 9 );
		if ( $invoice->already_paid && ! $invoice->is_credit_note() ) {
			$pdf->SetX( 110 );
			$pdf->Cell( 53, 5.5, $this->text( 'Déjà payé' ), 0, 0, 'R' );
			$pdf->Cell( 32, 5.5, $this->text( $this->money( $invoice->prepaid_amount() ) ), 0, 1, 'R' );
		}
		if ( ! $invoice->is_credit_note() ) {
			$pdf->SetFont( self::FONT, 'B', 9 );
			$pdf->SetX( 110 );
			$pdf->Cell( 53, 5.5, $this->text( 'Reste à payer' ), 0, 0, 'R' );
			$pdf->Cell( 32, 5.5, $this->text( $this->money( $invoice->due_amount() ) ), 0, 1, 'R' );
		}
		$pdf->Ln( 6 );
	}

	/**
	 * Paiement et mentions obligatoires.
	 *
	 * @param Invoice $invoice Facture.
	 */
	private function footer_block( Invoice $invoice ) {
		$pdf = $this->pdf;
		$pdf->SetFont( self::FONT, '', 8 );

		$lines = array();
		if ( '' !== $invoice->payment_means_label ) {
			$lines[] = 'Moyen de paiement : ' . $invoice->payment_means_label;
		}
		if ( '' !== $invoice->iban && in_array( $invoice->payment_means_code, array( '30', '58' ), true ) ) {
			$lines[] = 'IBAN : ' . $invoice->iban;
		}
		if ( $invoice->due_date && ! $invoice->already_paid ) {
			$lines[] = 'Échéance : ' . $invoice->due_date->format( 'd/m/Y' );
		}
		if ( '' !== $invoice->payment_terms ) {
			$lines[] = $invoice->payment_terms;
		}
		foreach ( $invoice->vat_breakdown() as $group ) {
			if ( 'E' === $group['category'] && '' !== $invoice->vat_exemption_reason ) {
				$lines[] = $invoice->vat_exemption_reason;
				break;
			}
		}
		foreach ( $invoice->notes as $note ) {
			$lines[] = $note['content'];
		}
		$lines[] = 'Opération : ' . $this->nature_label( $invoice->nature ) . '.';
		$lines[] = 'Document électronique au format Factur-X (profil EN 16931). Le fichier XML joint fait foi.';
		if ( '' !== $this->style['footer'] ) {
			$lines[] = $this->style['footer'];
		}

		$pdf->MultiCell( 0, 4, $this->text( implode( "\n", array_unique( $lines ) ) ), 0, 'L' );
	}

	/**
	 * Libellé de la ligne de TVA dans les totaux, hors taux normal.
	 *
	 * @param string $category Catégorie.
	 * @return string
	 */
	private function vat_total_label( $category ) {
		$labels = array(
			'E'  => $this->franchise ? 'TVA non applicable' : 'TVA (exonération)',
			'AE' => 'TVA (autoliquidation)',
			'K'  => 'TVA (livraison intra-UE)',
			'G'  => 'TVA (export)',
			'O'  => 'Hors champ de la TVA',
		);
		return isset( $labels[ $category ] ) ? $labels[ $category ] : 'TVA';
	}

	/**
	 * Nom du pays en capitales, comme sur une enveloppe.
	 *
	 * @param string $code Code ISO.
	 * @return string
	 */
	private function country_name( $code ) {
		$name = class_exists( '\\Locale' ) ? \Locale::getDisplayRegion( '-' . $code, 'fr' ) : '';
		return mb_strtoupper( '' !== $name && $name !== $code ? $name : $code );
	}

	/**
	 * Adresse sur plusieurs lignes.
	 *
	 * @param Party $party     Partie.
	 * @param bool  $is_seller Ajouter les identifiants légaux.
	 * @return string
	 */
	private function address_lines( Party $party, $is_seller ) {
		$lines = array_filter(
			array(
				$party->address_line1,
				$party->address_line2,
				trim( $party->postcode . ' ' . $party->city ),
				'FR' !== $party->country ? $this->country_name( $party->country ) : '',
			)
		);
		if ( '' !== $party->siren ) {
			$lines[] = 'SIREN : ' . $party->siren;
		}
		if ( '' !== $party->vat_number ) {
			$lines[] = 'TVA : ' . $party->vat_number;
		}
		if ( $is_seller && '' !== $party->email ) {
			$lines[] = $party->email;
		}
		return implode( "\n", $lines );
	}

	/**
	 * Libellé de la nature des opérations.
	 *
	 * @param string $nature Nature.
	 * @return string
	 */
	private function nature_label( $nature ) {
		switch ( $nature ) {
			case Invoice::NATURE_SERVICES:
				return 'prestations de services';
			case Invoice::NATURE_MIXED:
				return 'livraison de biens et prestations de services';
			default:
				return 'livraison de biens';
		}
	}

	/**
	 * Libellé de TVA d'une ligne.
	 *
	 * @param string $category Catégorie.
	 * @param float  $rate     Taux.
	 * @return string
	 */
	private function vat_label( $category, $rate ) {
		if ( 'S' === $category || 'Z' === $category ) {
			return $this->number( $rate ) . ' %';
		}
		$labels = array(
			'E'  => $this->franchise ? '-' : 'Exonéré',
			'AE' => 'Autoliq.',
			'K'  => 'Intra-UE',
			'G'  => 'Export',
			'O'  => 'Hors champ',
		);
		return isset( $labels[ $category ] ) ? $labels[ $category ] : $category;
	}

	/**
	 * Montant au format français.
	 *
	 * @param float $amount Montant.
	 * @return string
	 */
	private function money( $amount ) {
		return number_format( (float) $amount, 2, ',', ' ' ) . ' ' . $this->currency_symbol;
	}

	/**
	 * Nombre sans décimales inutiles.
	 *
	 * @param float $value Valeur.
	 * @return string
	 */
	private function number( $value ) {
		$formatted = rtrim( rtrim( number_format( (float) $value, 4, ',', ' ' ), '0' ), ',' );
		return '' === $formatted ? '0' : $formatted;
	}

	/**
	 * Convertit l'UTF-8 vers l'encodage de la police (Windows-1252).
	 *
	 * @param string $text Texte UTF-8.
	 * @return string
	 */
	private function text( $text ) {
		$converted = @iconv( 'UTF-8', 'windows-1252//TRANSLIT', (string) $text ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		return false === $converted ? (string) $text : $converted;
	}
}
