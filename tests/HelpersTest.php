<?php
/**
 * Tests des fonctions utilitaires de la couche WordPress.
 *
 * @package FacturXWC
 */

namespace FacturXWC\Tests;

use FacturXWC\WP\Numbering;
use FacturXWC\WP\OrderMapper;
use PHPUnit\Framework\TestCase;

/**
 * Numérotation et détection des taux.
 */
class HelpersTest extends TestCase {

	public function test_number_format() {
		$date = new \DateTimeImmutable( '2027-03-01' );
		$this->assertSame( 'F-2027-00042', Numbering::format( 'F-{Y}-', 42, 5, $date ) );
		$this->assertSame( 'AV2703-7', Numbering::format( 'AV{y}{m}-', 7, 1, $date ) );
		$this->assertSame( 'F123456', Numbering::format( 'F', 123456, 5, $date ) );
	}

	public function test_rate_snapping() {
		$this->assertSame( 20.0, OrderMapper::snap_rate( 10.0, 2.0 ) );
		$this->assertSame( 5.5, OrderMapper::snap_rate( 23.70, 1.30 ) );
		$this->assertSame( 10.0, OrderMapper::snap_rate( 9.99, 1.0 ) );
		$this->assertSame( 20.0, OrderMapper::snap_rate( -25.0, -5.0 ) );
		$this->assertSame( 7.0, OrderMapper::snap_rate( 100.0, 7.0 ) );
	}
}
