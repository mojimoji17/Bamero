<?php
/**
 * Tests for the server-facing WooCommerce Blocks adapter.
 *
 * @package Bamero\Tests\Unit
 */

declare(strict_types=1);

namespace Bamero\Tests\Unit;

use Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType;
use Automattic\WooCommerce\Blocks\Payments\PaymentMethodRegistry;
use Bamero\Tests\Support\BlocksPaymentMethodStub;
use Bamero\Tests\Support\BlocksRegistryStub;
use Bamero\Tests\Support\WpStubs;
use Bamero\Zibal\ZibalBlocks;
use Bamero\Zibal\ZibalGateway;
use PHPUnit\Framework\TestCase;

final class ZibalBlocksTest extends TestCase {

	public static function setUpBeforeClass(): void {
		class_alias( BlocksPaymentMethodStub::class, AbstractPaymentMethodType::class );
		class_alias( BlocksRegistryStub::class, PaymentMethodRegistry::class );
	}

	protected function setUp(): void {
		WpStubs::reset();
	}

	protected function tearDown(): void {
		WpStubs::reset();
	}

	private function adapter(): ZibalBlocks {
		return new ZibalBlocks(
			new ZibalGateway(),
			dirname( __DIR__, 2 ) . '/wp-content/plugins/bamero-zibal/bamero-zibal.php'
		);
	}


	public function test_blocks_hook_registers_adapter_only_when_gateway_exists(): void {
		require dirname( __DIR__, 2 ) . '/wp-content/plugins/bamero-zibal/bamero-zibal.php';
		$registry = new PaymentMethodRegistry();

		$this->assertSame( 1, WpStubs::fire_action( 'woocommerce_blocks_payment_method_type_registration', $registry ) );
		$this->assertSame( array(), WpStubs::$blocks_integrations );

		WpStubs::$option_overrides             = array(
			'enabled' => 'yes',
			'title'   => 'Registered gateway',
		);
		WpStubs::$gateways[ ZibalGateway::ID ] = new ZibalGateway();
		$this->assertSame( 1, WpStubs::fire_action( 'woocommerce_blocks_payment_method_type_registration', $registry ) );
		$this->assertCount( 1, WpStubs::$blocks_integrations );
		$adapter = WpStubs::registered_block_integrations()[0];
		$this->assertInstanceOf( ZibalBlocks::class, $adapter );
		$this->assertSame( ZibalGateway::ID, $adapter->get_name() );
		$this->assertSame( 'Registered gateway', $adapter->get_payment_method_data()['title'] );
	}

	public function test_checkout_blocks_obey_the_gateway_availability_policy(): void {
		WpStubs::$option_overrides = array(
			'enabled'  => 'yes',
			'merchant' => 'zibal',
		);

		$adapter = $this->adapter();
		$this->assertTrue( $adapter->is_active() );

		WpStubs::$environment_type = 'production';
		$this->assertFalse( $adapter->is_active() );

		WpStubs::$option_overrides['merchant'] = 'configured-merchant';
		$this->assertTrue( $this->adapter()->is_active() );

		WpStubs::$option_overrides['enabled'] = 'no';
		$this->assertFalse( $this->adapter()->is_active() );
	}

	public function test_blocks_receives_only_public_copy_and_loads_the_registration_script(): void {
		WpStubs::$option_overrides = array(
			'merchant'    => 'configured-merchant',
			'title'       => 'Zibal online payment',
			'description' => '<strong>Pay securely</strong>',
		);

		$adapter = $this->adapter();
		$adapter->initialize();
		$this->assertSame( ZibalGateway::ID, $adapter->get_name() );
		$this->assertSame(
			array(
				'title'       => 'Zibal online payment',
				'description' => 'Pay securely',
				'supports'    => array( 'products' ),
			),
			$adapter->get_payment_method_data()
		);

		$this->assertSame( array( 'bamero-zibal-blocks' ), $adapter->get_payment_method_script_handles() );
		$this->assertSame( array( 'bamero-zibal-blocks' ), $adapter->get_payment_method_script_handles_for_admin(), 'Admin context must enqueue the same registration script through the inherited admin alias.' );
		$this->assertSame( array( 'bamero-zibal-blocks' ), $adapter->get_script_handles(), 'IntegrationInterface alias must expose the same handle.' );
		$this->assertSame( array( 'bamero-zibal-blocks' ), $adapter->get_editor_script_handles(), 'Admin IntegrationInterface alias must expose the same handle.' );
		$this->assertSame( $adapter->get_payment_method_data(), $adapter->get_script_data(), 'Client script data alias must expose the public data only.' );
		$this->assertSame( array( 'products' ), $adapter->get_supported_features(), 'Default supported features must stay products for the checkout button.' );
		$script = WpStubs::$registered_scripts['bamero-zibal-blocks'];
		$this->assertSame( 'https://example.test/plugins/bamero-zibal/assets/checkout-blocks.js', $script[0] );
		$this->assertSame( array( 'wc-blocks-registry', 'wc-settings', 'wp-element' ), $script[1] );
		$this->assertTrue( $script[3] );
		$this->assertStringContainsString( 'wcBlocksRegistry.registerPaymentMethod', (string) file_get_contents( dirname( __DIR__, 2 ) . '/wp-content/plugins/bamero-zibal/assets/checkout-blocks.js' ) );
	}

	public function test_blocks_contract_matches_the_inspected_woocommerce_methods(): void {
		$adapter = $this->adapter();
		foreach ( array(
			'get_name',
			'is_active',
			'initialize',
			'get_payment_method_script_handles',
			'get_payment_method_script_handles_for_admin',
			'get_supported_features',
			'get_payment_method_data',
			'get_script_handles',
			'get_editor_script_handles',
			'get_script_data',
		) as $method ) {
			$this->assertTrue( method_exists( $adapter, $method ), 'Missing WooCommerce Blocks contract method: ' . $method );
		}
	}
}
