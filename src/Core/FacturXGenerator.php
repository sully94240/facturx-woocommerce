<?php
/**
 * Assemble le PDF et le XML en un fichier Factur-X (PDF/A-3).
 *
 * @package FacturXWC
 */

namespace FacturXWC\Core;

defined( 'ABSPATH' ) || exit;

use Atgp\FacturX\Utils\ProfileHandler;
use Atgp\FacturX\Reader;
use Atgp\FacturX\Writer;

/**
 * Point d'entrée de la génération d'une facture électronique.
 */
class FacturXGenerator {

	/** @var CiiXmlBuilder */
	private $xml_builder;

	/** @var PdfRenderer */
	private $pdf_renderer;

	/**
	 * Constructeur.
	 *
	 * @param CiiXmlBuilder|null $xml_builder  Générateur XML.
	 * @param PdfRenderer|null   $pdf_renderer Rendu PDF.
	 */
	public function __construct( ?CiiXmlBuilder $xml_builder = null, ?PdfRenderer $pdf_renderer = null ) {
		$this->xml_builder  = $xml_builder ? $xml_builder : new CiiXmlBuilder();
		$this->pdf_renderer = $pdf_renderer ? $pdf_renderer : new PdfRenderer();
	}

	/**
	 * Génère le XML seul.
	 *
	 * @param Invoice $invoice Facture.
	 * @return string
	 */
	public function xml( Invoice $invoice ) {
		return $this->xml_builder->build( $invoice );
	}

	/**
	 * Génère le fichier Factur-X complet.
	 *
	 * Le XML est validé contre le schéma XSD officiel du profil EN 16931 ;
	 * une exception est levée s'il est invalide.
	 *
	 * @param Invoice $invoice Facture.
	 * @return string Contenu binaire du PDF/A-3 avec le XML embarqué.
	 */
	/**
	 * Extrait le XML Factur-X d'un PDF.
	 *
	 * @param string $pdf Contenu binaire du PDF.
	 * @return string
	 */
	public static function extract_xml( $pdf ) {
		return ( new Reader() )->extractXML( $pdf );
	}

	/**
	 * Personnalisation du PDF : logo, couleur, pied de page.
	 *
	 * @param array{logo?: string, color?: string, footer?: string} $style Style.
	 */
	public function set_pdf_style( array $style ) {
		$this->pdf_renderer->set_style( $style );
	}

	/**
	 * Produit le PDF Factur-X complet.
	 *
	 * @param Invoice $invoice Facture.
	 * @return string
	 */
	public function generate( Invoice $invoice ) {
		$xml    = $this->xml( $invoice );
		$pdf    = $this->pdf_renderer->render( $invoice );
		$writer = new Writer();
		return $writer->generate( $pdf, $xml, ProfileHandler::PROFILE_FACTURX_EN16931, true );
	}
}
