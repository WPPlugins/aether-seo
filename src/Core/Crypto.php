<?php
/**
 * Encrypts stored API keys with the site's salts, so a database dump alone
 * does not reveal them. If the salts change, the key has to be entered again.
 *
 * @package AetherSEO
 */

namespace AetherSEO\Core;

defined( 'ABSPATH' ) || exit;

class Crypto {

	const PREFIX = 'aes1:';

	/** @return string 32-byte key from the site's salts. */
	private static function key() {
		return hash( 'sha256', wp_salt( 'secure_auth' ) . 'aether-seo', true );
	}

	/**
	 * @param string $plain Secret.
	 * @return string Stored form ('' stays '').
	 */
	public static function encrypt( $plain ) {
		$plain = (string) $plain;
		if ( '' === $plain || ! function_exists( 'openssl_encrypt' ) ) {
			return $plain;
		}
		$iv     = random_bytes( 12 );
		$tag    = '';
		$cipher = openssl_encrypt( $plain, 'aes-256-gcm', self::key(), OPENSSL_RAW_DATA, $iv, $tag );
		if ( false === $cipher ) {
			return '';
		}
		return self::PREFIX . base64_encode( $iv . $tag . $cipher ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- binary to text.
	}

	/**
	 * @param string $stored Stored form.
	 * @return string Secret, or '' when it cannot be read.
	 */
	public static function decrypt( $stored ) {
		$stored = (string) $stored;
		if ( 0 !== strpos( $stored, self::PREFIX ) ) {
			return $stored; // Not encrypted (no OpenSSL when it was saved).
		}
		$raw = base64_decode( substr( $stored, strlen( self::PREFIX ) ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- text to binary.
		if ( false === $raw || strlen( $raw ) < 29 || ! function_exists( 'openssl_decrypt' ) ) {
			return '';
		}
		$plain = openssl_decrypt( substr( $raw, 28 ), 'aes-256-gcm', self::key(), OPENSSL_RAW_DATA, substr( $raw, 0, 12 ), substr( $raw, 12, 16 ) );
		return false === $plain ? '' : $plain;
	}

	/**
	 * Masked form for settings screens.
	 *
	 * @param string $plain Secret.
	 * @return string
	 */
	public static function mask( $plain ) {
		$plain = (string) $plain;
		if ( strlen( $plain ) < 9 ) {
			return '' === $plain ? '' : '••••';
		}
		return substr( $plain, 0, 4 ) . '••••' . substr( $plain, -4 );
	}
}
