<?php
/**
 * Which address a customer's request really comes from (no WordPress calls): unit-tested.
 *
 * @package Tassyir\WooCommerce
 */

namespace Tassyir\WooCommerce\Cod;

defined( 'ABSPATH' ) || exit;

/**
 * Forwarded-for headers are written by whoever sends the request, so one is believed only when
 * the address that really connected proves who added it: Cloudflare, or a proxy on the server's
 * own private network.
 */
final class Network {

	/**
	 * Cloudflare's addresses, https://www.cloudflare.com/ips/ (read 2026-12-30). An address
	 * missing here only means its customers share the wider limit of an unknown proxy.
	 */
	const CLOUDFLARE = array(
		'173.245.48.0/20',
		'103.21.244.0/22',
		'103.22.200.0/22',
		'103.31.4.0/22',
		'141.101.64.0/18',
		'108.162.192.0/18',
		'190.93.240.0/20',
		'188.114.96.0/20',
		'197.234.240.0/22',
		'198.41.128.0/17',
		'162.158.0.0/15',
		'104.16.0.0/13',
		'104.24.0.0/14',
		'172.64.0.0/13',
		'131.0.72.0/22',
		'2400:cb00::/32',
		'2606:4700::/32',
		'2803:f800::/32',
		'2405:b500::/32',
		'2405:8100::/32',
		'2a06:98c0::/29',
		'2c0f:f248::/32',
	);

	/**
	 * Private, loopback, link-local and carrier-grade NAT addresses: never a visitor's.
	 */
	const PRIVATE_RANGES = array(
		'10.0.0.0/8',
		'172.16.0.0/12',
		'192.168.0.0/16',
		'127.0.0.0/8',
		'169.254.0.0/16',
		'100.64.0.0/10',
		'::1/128',
		'fc00::/7',
		'fe80::/10',
	);

	/**
	 * The customer's address as far as it can be verified.
	 *
	 * @param string $peer       REMOTE_ADDR: the address that connected.
	 * @param string $forwarded  X-Forwarded-For header ('' for none).
	 * @param string $cloudflare CF-Connecting-IP header ('' for none).
	 * @return array{0: string, 1: bool} [address ('' when unknown), whether it is proven]. Not
	 *               proven: it was read from a header a local proxy should have written.
	 */
	public static function customer( string $peer, string $forwarded, string $cloudflare ): array {
		$address = $peer;
		$proven  = true;
		if ( self::in( $peer, self::PRIVATE_RANGES ) ) {
			// A proxy on the server's own network adds the address it saw at the end; anything
			// before it came with the request.
			$address = self::last_public( $forwarded );
			$proven  = false;
		}
		if ( self::in( $address, self::CLOUDFLARE ) ) {
			// Cloudflare always overwrites this header.
			$cloudflare = trim( $cloudflare );
			return self::valid( $cloudflare ) ? array( $cloudflare, $proven ) : array( '', false );
		}
		if ( $proven && ( '' !== trim( $forwarded ) || '' !== trim( $cloudflare ) ) ) {
			// Perhaps another CDN, perhaps a visitor adding headers: nothing tells them apart.
			return array( '', false );
		}
		return array( $address, $proven && '' !== $address );
	}

	/**
	 * The address a limit counts on: an IPv6 customer owns a whole /64.
	 *
	 * @param string $ip Address.
	 */
	public static function bucket( string $ip ): string {
		$packed = self::valid( $ip ) ? inet_pton( $ip ) : false;
		if ( false === $packed || 16 !== strlen( $packed ) ) {
			return $ip;
		}
		return bin2hex( substr( $packed, 0, 8 ) ) . '/64';
	}

	/**
	 * Whether an address is in one of the ranges.
	 *
	 * @param string   $ip     Address.
	 * @param string[] $ranges CIDR ranges.
	 */
	public static function in( string $ip, array $ranges ): bool {
		$packed = self::valid( $ip ) ? inet_pton( $ip ) : false;
		if ( false === $packed ) {
			return false;
		}
		foreach ( $ranges as $range ) {
			list( $network, $bits ) = explode( '/', $range );
			$base                   = (string) inet_pton( $network );
			if ( strlen( $base ) !== strlen( $packed ) ) {
				continue;
			}
			$bytes = intdiv( (int) $bits, 8 );
			$rest  = (int) $bits % 8;
			if ( substr( $base, 0, $bytes ) !== substr( $packed, 0, $bytes ) ) {
				continue;
			}
			if ( 0 === $rest || ord( $base[ $bytes ] ) >> ( 8 - $rest ) === ord( $packed[ $bytes ] ) >> ( 8 - $rest ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * The last address of an X-Forwarded-For list that is not a private one, or ''.
	 *
	 * @param string $forwarded Header.
	 */
	private static function last_public( string $forwarded ): string {
		foreach ( array_reverse( explode( ',', $forwarded ) ) as $hop ) {
			$hop = trim( $hop );
			if ( ! self::valid( $hop ) ) {
				return '';
			}
			if ( ! self::in( $hop, self::PRIVATE_RANGES ) ) {
				return $hop;
			}
		}
		return '';
	}

	/**
	 * Whether a text is an IP address.
	 *
	 * @param string $ip Text.
	 */
	private static function valid( string $ip ): bool {
		return false !== filter_var( $ip, FILTER_VALIDATE_IP );
	}
}
