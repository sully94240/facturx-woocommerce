<?php
/**
 * Tests du cœur (sans WordPress).
 *
 * @package FacturXWC
 */

namespace FacturXWC\Tests;

use Atgp\FacturX\Reader;
use Atgp\FacturX\XsdValidator;
use FacturXWC\Core\FacturXGenerator;
use FacturXWC\Core\Identifiers;
use FacturXWC\Core\Invoice;
use PHPUnit\Framework\TestCase;

/**
 * Identifiants, calculs, XML et fichier Factur-X.
 */
class CoreTest extends TestCase {

	public function test_siren_and_siret_validation() {
		$this->assertTrue( Identifiers::is_valid_siren( '732 829 320' ) );
		$this->assertFalse( Identifiers::is_valid_siren( '732829321' ) );
		$this->assertTrue( Identifiers::is_valid_siret( '73282932000017' ) );
		$this->assertSame( '732829320', Identifiers::siren_from( '732 829 320 00017' ) );
		$this->assertSame( '', Identifiers::siren_from( '123' ) );
		$this->assertTrue( Identifiers::is_valid_siret( '35600000000042' ) );
	}

	public function test_french_vat_number() {
		$this->assertSame( 'FR44732829320', Identifiers::french_vat_from_siren( '732829320' ) );
		$this->assertTrue( Identifiers::is_valid_vat( 'FR 44 732829320' ) );
		$this->assertFalse( Identifiers::is_valid_vat( 'FR45732829320' ) );
		$this->assertTrue( Identifiers::is_valid_vat( 'DE123456789' ) );
		$this->assertFalse( Identifiers::is_valid_vat( 'US123' ) );
	}

	public function test_totals_follow_en16931_rounding() {
		$invoice = Fixtures::b2b_invoice();
		$this->assertSame( 106.95, $invoice->line_total() );
		$breakdown = $invoice->vat_breakdown();
		$this->assertCount( 2, $breakdown );
		$this->assertSame( 83.25, $breakdown[0]['basis'] );
		$this->assertSame( 16.65, $breakdown[0]['tax'] );
		$this->assertSame( 23.7, $breakdown[1]['basis'] );
		$this->assertSame( 1.30, $breakdown[1]['tax'] );
		$this->assertSame( 124.90, $invoice->grand_total() );
		$this->assertSame( 0.0, $invoice->due_amount() );
	}

	public function test_actual_vat_amounts_are_kept_within_tolerance() {
		$invoice = Fixtures::b2b_invoice();
		// WooCommerce a calculé la TVA ligne par ligne : 1 centime d'écart avec le calcul par taux.
		$invoice->lines[0]->vat_amount = 15.0;
		$invoice->lines[2]->vat_amount = 1.66;
		$invoice->lines[1]->vat_amount = 1.30;
		$this->assertSame( 16.66, $invoice->vat_breakdown()[0]['tax'] );
		$this->assertSame( 124.91, $invoice->grand_total() );

		// Un écart trop grand est ignoré : le calcul par taux reprend la main.
		$invoice->lines[2]->vat_amount = 5.0;
		$this->assertSame( 16.65, $invoice->vat_breakdown()[0]['tax'] );
	}

	public function test_business_process_code() {
		$invoice = Fixtures::b2b_invoice();
		$this->assertSame( 'B2', $invoice->business_process_code() );
		$invoice->already_paid = false;
		$invoice->nature       = Invoice::NATURE_SERVICES;
		$this->assertSame( 'S1', $invoice->business_process_code() );
	}

	/**
	 * @return array<string, array{0: Invoice}>
	 */
	public function invoices() {
		return array(
			'b2b'       => array( Fixtures::b2b_invoice() ),
			'franchise' => array( Fixtures::franchise_invoice() ),
			'avoir'     => array( Fixtures::credit_note() ),
			'arrondi'   => array( Fixtures::rounded_by_line_invoice() ),
			'intra-ue'  => array( Fixtures::intra_community_invoice() ),
		);
	}

	/**
	 * @dataProvider invoices
	 * @param Invoice $invoice Facture.
	 */
	public function test_xml_is_valid_against_official_xsd( Invoice $invoice ) {
		$xml       = ( new FacturXGenerator() )->xml( $invoice );
		$validator = new XsdValidator();
		$this->assertTrue( $validator->validate( $xml, 'en16931' ), implode( "\n", (array) $validator->getErrors() ) );
	}

	/**
	 * Règles métier EN 16931 (schematron officiel). Exécuté seulement si
	 * bin/fetch-validator.sh a été lancé (Java requis).
	 *
	 * @dataProvider invoices
	 * @param Invoice $invoice Facture.
	 */
	public function test_xml_passes_en16931_business_rules( Invoice $invoice ) {
		$dir = dirname( __DIR__ ) . '/.cache/validator';
		if ( ! file_exists( $dir . '/en16931-cii.xslt' ) ) {
			$this->markTestSkipped( 'Validateur EN 16931 absent : lancez bin/fetch-validator.sh.' );
		}
		$xml_file  = tempnam( sys_get_temp_dir(), 'fxwc' ) . '.xml';
		$svrl_file = tempnam( sys_get_temp_dir(), 'fxwc' ) . '.svrl';
		file_put_contents( $xml_file, ( new FacturXGenerator() )->xml( $invoice ) );
		$classpath = implode( PATH_SEPARATOR, glob( $dir . '/*.jar' ) );
		$command   = sprintf(
			'java -cp %s net.sf.saxon.Transform -s:%s -xsl:%s -o:%s 2>&1',
			escapeshellarg( $classpath ),
			escapeshellarg( $xml_file ),
			escapeshellarg( $dir . '/en16931-cii.xslt' ),
			escapeshellarg( $svrl_file )
		);
		exec( $command, $output, $status );
		$this->assertSame( 0, $status, implode( "\n", $output ) );

		$report = new \DOMDocument();
		$report->load( $svrl_file );
		$xpath = new \DOMXPath( $report );
		$xpath->registerNamespace( 'svrl', 'http://purl.oclc.org/dsdl/svrl' );
		$failures = array();
		foreach ( $xpath->query( '//svrl:failed-assert' ) as $node ) {
			$failures[] = $node->getAttribute( 'id' ) . ' ' . trim( $node->textContent );
		}
		$this->assertSame( array(), $failures );
	}

	/**
	 * @dataProvider invoices
	 * @param Invoice $invoice Facture.
	 */
	public function test_pdf_embeds_the_xml( Invoice $invoice ) {
		$generator = new FacturXGenerator();
		$pdf       = $generator->generate( $invoice );
		$this->assertStringStartsWith( '%PDF-1.7', $pdf );

		$embedded = ( new Reader() )->extractXML( $pdf );
		$this->assertStringContainsString( '<ram:ID>' . $invoice->number . '</ram:ID>', $embedded );
		$this->assertStringContainsString( 'urn:cen.eu:en16931:2017', $embedded );
	}

	public function test_pdf_style_with_logo_color_and_footer() {
		$logo = tempnam( sys_get_temp_dir(), 'fxwc' ) . '.png';
		// PNG 1x1 rouge.
		file_put_contents( $logo, base64_decode( 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAIAAACQd1PeAAAADElEQVR4nGP4z8AAAAMBAQDJ/pLvAAAAAElFTkSuQmCC' ) );
		$generator = new FacturXGenerator();
		$generator->set_pdf_style(
			array(
				'logo'   => $logo,
				'color'  => '#1a6b3c',
				'footer' => 'Merci pour votre confiance !',
			)
		);
		$pdf = $generator->generate( Fixtures::b2b_invoice() );
		$this->assertStringContainsString( '/Subtype /Image', $pdf );
		$this->assertStringContainsString( 'F-2027-00042', ( new Reader() )->extractXML( $pdf ) );

		// Valeurs invalides ignorées sans erreur.
		$generator->set_pdf_style( array( 'logo' => '/nexiste/pas.png', 'color' => 'rouge' ) );
		$this->assertStringStartsWith( '%PDF-1.7', $generator->generate( Fixtures::b2b_invoice() ) );
	}
}
