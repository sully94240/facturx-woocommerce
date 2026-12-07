<?php
/**
 * Journal des ventes lu dans les XML Factur-X.
 *
 * @package FacturXWCPro
 */

namespace FacturXWCPro;

defined( 'ABSPATH' ) || exit;

/**
 * Une ligne par facture ou avoir, avec la ventilation de TVA.
 *
 * Les montants viennent du XML embarqué : le journal dit exactement ce que
 * disent les factures. Les avoirs sont en négatif.
 */
class Journal {

	/**
	 * Lit les données utiles d'un XML CII.
	 *
	 * @param string $xml XML Factur-X.
	 * @return array
	 */
	public static function row( $xml ) {
		$dom = new \DOMDocument();
		$dom->loadXML( $xml, LIBXML_NONET );
		$x = new \DOMXPath( $dom );
		$x->registerNamespace( 'rsm', 'urn:un:unece:uncefact:data:standard:CrossIndustryInvoice:100' );
		$x->registerNamespace( 'ram', 'urn:un:unece:uncefact:data:standard:ReusableAggregateBusinessInformationEntity:100' );
		$x->registerNamespace( 'udt', 'urn:un:unece:uncefact:data:standard:UnqualifiedDataType:100' );
		$get = static function ( $path ) use ( $x ) {
			$node = $x->query( $path )->item( 0 );
			return $node ? trim( $node->textContent ) : '';
		};

		$credit = '381' === $get( '//rsm:ExchangedDocument/ram:TypeCode' );
		$sign   = $credit ? -1 : 1;
		$date   = $get( '//rsm:ExchangedDocument/ram:IssueDateTime/udt:DateTimeString' );
		$buyer  = '//ram:ApplicableHeaderTradeAgreement/ram:BuyerTradeParty';
		$sum    = '//ram:SpecifiedTradeSettlementHeaderMonetarySummation';

		$vat = array();
		foreach ( $x->query( '//ram:ApplicableHeaderTradeSettlement/ram:ApplicableTradeTax' ) as $tax ) {
			$rate = $x->query( 'ram:RateApplicablePercent', $tax )->item( 0 );
			$key  = $x->query( 'ram:CategoryCode', $tax )->item( 0 )->textContent . ' ' . ( $rate ? rtrim( rtrim( $rate->textContent, '0' ), '.' ) : '0' );
			$vat[ $key ] = array(
				'basis' => $sign * (float) $x->query( 'ram:BasisAmount', $tax )->item( 0 )->textContent,
				'tax'   => $sign * (float) $x->query( 'ram:CalculatedAmount', $tax )->item( 0 )->textContent,
			);
		}

		return array(
			'date'     => strlen( $date ) === 8 ? substr( $date, 6, 2 ) . '/' . substr( $date, 4, 2 ) . '/' . substr( $date, 0, 4 ) : $date,
			'number'   => $get( '//rsm:ExchangedDocument/ram:ID' ),
			'type'     => $credit ? 'Avoir' : 'Facture',
			'origin'   => $get( '//ram:InvoiceReferencedDocument/ram:IssuerAssignedID' ),
			'customer' => $get( $buyer . '/ram:Name' ),
			'siren'    => $get( $buyer . '/ram:SpecifiedLegalOrganization/ram:ID' ),
			'vat_id'   => $get( $buyer . "/ram:SpecifiedTaxRegistration/ram:ID[@schemeID='VA']" ),
			'country'  => $get( $buyer . '/ram:PostalTradeAddress/ram:CountryID' ),
			'net'      => $sign * (float) $get( $sum . '/ram:TaxBasisTotalAmount' ),
			'tax'      => $sign * (float) $get( $sum . '/ram:TaxTotalAmount' ),
			'gross'    => $sign * (float) $get( $sum . '/ram:GrandTotalAmount' ),
			'vat'      => $vat,
			'currency' => $get( '//ram:InvoiceCurrencyCode' ),
		);
	}

	/**
	 * CSV au format français : point-virgule, virgule décimale, UTF-8 avec BOM
	 * pour qu'Excel affiche les accents.
	 *
	 * @param array $rows Lignes issues de row().
	 * @return string
	 */
	public static function csv( array $rows ) {
		$keys = array();
		foreach ( $rows as $row ) {
			$keys = array_merge( $keys, array_keys( $row['vat'] ) );
		}
		$keys = array_unique( $keys );
		sort( $keys, SORT_NATURAL );

		$header = array( 'Date', 'Numéro', 'Type', 'Facture d\'origine', 'Client', 'SIREN', 'N° TVA', 'Pays', 'Total HT', 'TVA', 'Total TTC', 'Devise' );
		foreach ( $keys as $key ) {
			$label    = self::vat_label( $key );
			$header[] = 'Base ' . $label;
			$header[] = 'TVA ' . $label;
		}

		$out = fopen( 'php://temp', 'r+' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		fwrite( $out, "\xEF\xBB\xBF" ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		fputcsv( $out, $header, ';', '"', '' );
		$totals = array_fill( 0, count( $header ), '' );
		foreach ( $rows as $row ) {
			$line = array( $row['date'], $row['number'], $row['type'], $row['origin'], $row['customer'], $row['siren'], $row['vat_id'], $row['country'], self::money( $row['net'] ), self::money( $row['tax'] ), self::money( $row['gross'] ), $row['currency'] );
			foreach ( $keys as $key ) {
				$line[] = isset( $row['vat'][ $key ] ) ? self::money( $row['vat'][ $key ]['basis'] ) : '';
				$line[] = isset( $row['vat'][ $key ] ) ? self::money( $row['vat'][ $key ]['tax'] ) : '';
			}
			fputcsv( $out, $line, ';', '"', '' );
			foreach ( $line as $i => $value ) {
				if ( $i >= 8 && 11 !== $i && '' !== $value ) {
					$totals[ $i ] = (float) $totals[ $i ] + (float) str_replace( ',', '.', $value );
				}
			}
		}
		if ( $rows ) {
			$totals[0] = 'Total';
			foreach ( $totals as $i => $value ) {
				if ( $i >= 8 && 11 !== $i && '' !== $value ) {
					$totals[ $i ] = self::money( $value );
				}
			}
			fputcsv( $out, $totals, ';', '"', '' );
		}
		rewind( $out );
		$csv = stream_get_contents( $out );
		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		return $csv;
	}

	/**
	 * Libellé d'une catégorie de TVA.
	 *
	 * @param string $key Catégorie et taux, par exemple « S 20 ».
	 * @return string
	 */
	private static function vat_label( $key ) {
		list( $category, $rate ) = explode( ' ', $key );
		$labels = array(
			'E' => 'exonérée',
			'K' => 'intra-UE',
			'G' => 'export',
			'AE' => 'autoliquidation',
			'O' => 'hors champ',
		);
		if ( isset( $labels[ $category ] ) ) {
			return $labels[ $category ];
		}
		return str_replace( '.', ',', $rate ) . ' %';
	}

	/**
	 * Montant au format français, sans séparateur de milliers.
	 *
	 * @param float $amount Montant.
	 * @return string
	 */
	private static function money( $amount ) {
		return number_format( (float) $amount, 2, ',', '' );
	}
}
