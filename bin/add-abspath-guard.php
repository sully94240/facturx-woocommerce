<?php
/**
 * Ajoute « defined( 'ABSPATH' ) || exit; » en tête des fichiers PHP donnés,
 * après la déclaration de namespace (ou de declare) s'il y en a une.
 */
foreach ( array_slice( $argv, 1 ) as $file ) {
	$code = file_get_contents( $file );
	if ( false === $code || false !== strpos( $code, "defined( 'ABSPATH' )" ) || 0 !== strpos( ltrim( $code ), '<?php' ) ) {
		continue;
	}
	$guard  = "defined( 'ABSPATH' ) || exit;";
	$tokens = token_get_all( $code );
	$offset = null;
	$pos    = 0;
	$state  = 'start';
	foreach ( $tokens as $token ) {
		$text = is_array( $token ) ? $token[1] : $token;
		$id   = is_array( $token ) ? $token[0] : null;
		if ( 'start' === $state && ( T_NAMESPACE === $id || T_DECLARE === $id ) ) {
			$state = 'in';
		} elseif ( 'in' === $state && ( ';' === $text || '{' === $text ) ) {
			$offset = $pos + strlen( $text );
			$state  = '{' === $text ? 'done' : 'start';
		} elseif ( 'start' === $state && ! in_array( $id, array( T_OPEN_TAG, T_WHITESPACE, T_COMMENT, T_DOC_COMMENT ), true ) && null === $offset ) {
			break;
		} elseif ( 'start' === $state && null !== $offset && ! in_array( $id, array( T_WHITESPACE, T_COMMENT, T_DOC_COMMENT ), true ) ) {
			break;
		}
		$pos += strlen( $text );
	}
	if ( null === $offset ) {
		$offset = strpos( $code, '<?php' ) + 5;
	}
	file_put_contents( $file, substr( $code, 0, $offset ) . "\n" . $guard . "\n" . substr( $code, $offset ) );
}
