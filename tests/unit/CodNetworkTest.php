<?php
/**
 * Which address a customer's request counts on.
 *
 * @package Tassyir\WooCommerce
 */

namespace Tassyir\WooCommerce\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Tassyir\WooCommerce\Cod\Network;

final class CodNetworkTest extends TestCase {

	public function test_the_ranges(): void {
		foreach ( array( '104.16.0.0', '104.23.255.255', '104.27.9.9', '162.159.1.1', '172.71.0.4', '2606:4700::1', '2a06:98c7::1' ) as $ip ) {
			$this->assertTrue( Network::in( $ip, Network::CLOUDFLARE ), $ip );
		}
		foreach ( array( '104.15.255.255', '104.28.0.1', '172.80.0.1', '8.8.8.8', '2a06:98c8::1', '2606:4701::1', 'x', '' ) as $ip ) {
			$this->assertFalse( Network::in( $ip, Network::CLOUDFLARE ), $ip );
		}
		foreach ( array( '10.1.2.3', '172.31.255.1', '192.168.0.1', '127.0.0.1', '100.127.0.1', '::1', 'fd12::1' ) as $ip ) {
			$this->assertTrue( Network::in( $ip, Network::PRIVATE_RANGES ), $ip );
		}
		$this->assertFalse( Network::in( '172.32.0.1', Network::PRIVATE_RANGES ) );
		$this->assertFalse( Network::in( '100.128.0.1', Network::PRIVATE_RANGES ) );
	}

	/**
	 * @dataProvider requests
	 *
	 * @param string $peer       REMOTE_ADDR.
	 * @param string $forwarded  X-Forwarded-For.
	 * @param string $cloudflare CF-Connecting-IP.
	 * @param array  $expected   [address, proven].
	 */
	public function test_customer( string $peer, string $forwarded, string $cloudflare, array $expected ): void {
		$this->assertSame( $expected, Network::customer( $peer, $forwarded, $cloudflare ) );
	}

	public function requests(): array {
		return array(
			'direct'                                 => array( '41.96.1.2', '', '', array( '41.96.1.2', true ) ),
			'direct, invented X-Forwarded-For'       => array( '41.96.1.2', '1.1.1.1', '', array( '', false ) ),
			'direct, invented CF-Connecting-IP'      => array( '41.96.1.2', '', '1.1.1.1', array( '', false ) ),
			'through Cloudflare'                     => array( '162.158.1.1', '9.9.9.9, 41.96.1.2', '41.96.1.2', array( '41.96.1.2', true ) ),
			'Cloudflare address without its header'  => array( '162.158.1.1', '9.9.9.9', '', array( '', false ) ),
			'local proxy'                            => array( '127.0.0.1', '41.96.1.2', '', array( '41.96.1.2', false ) ),
			'local proxy, the visitor adds a hop'    => array( '10.0.0.5', '9.9.9.9, 41.96.1.2, 10.0.0.2', '', array( '41.96.1.2', false ) ),
			'local proxy behind Cloudflare'          => array( '127.0.0.1', '41.96.1.2, 162.158.1.1', '41.96.1.2', array( '41.96.1.2', false ) ),
			'local proxy, invented CF-Connecting-IP' => array( '127.0.0.1', '41.96.1.2', '9.9.9.9', array( '41.96.1.2', false ) ),
			'local proxy that says nothing'          => array( '127.0.0.1', '', '', array( '', false ) ),
			'local proxy, garbage'                   => array( '127.0.0.1', 'unknown', '', array( '', false ) ),
			'no address'                             => array( '', '', '', array( '', false ) ),
		);
	}

	public function test_an_ipv6_customer_counts_as_their_network(): void {
		$this->assertSame( Network::bucket( '2a02:26f7:c0:1::1' ), Network::bucket( '2a02:26f7:c0:1:ffff::9' ) );
		$this->assertNotSame( Network::bucket( '2a02:26f7:c0:1::1' ), Network::bucket( '2a02:26f7:c0:2::1' ) );
		$this->assertSame( '41.96.1.2', Network::bucket( '41.96.1.2' ) );
		$this->assertSame( '', Network::bucket( '' ) );
	}
}
