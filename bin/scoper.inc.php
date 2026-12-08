<?php
/**
 * Préfixe les bibliothèques embarquées pour éviter les conflits avec
 * d'autres plugins qui chargeraient une autre version de FPDF, FPDI ou
 * PdfParser. Utilisé par bin/build-zip.sh.
 */

use Isolated\Symfony\Component\Finder\Finder;

return array(
	'prefix'                  => 'FacturXWC\\Vendor',
	'finders'                 => array(
		Finder::create()->files()->in( getenv( 'FXWC_VENDOR' ) )
			->exclude( array( 'composer', 'symfony' ) )
			->notName( 'autoload.php' ),
	),
	'expose-global-constants' => true,
	'expose-global-functions' => true,
);
