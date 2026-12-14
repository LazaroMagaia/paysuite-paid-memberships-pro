<?php

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;

class CurrencyTest extends TestCase {

    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();

        Functions\stubTranslationFunctions();
        Functions\when( 'plugin_dir_path' )->justReturn( '/tmp/paysuite/' );
        Functions\when( 'plugin_basename' )->justReturn( 'paysuite/paysuite-payment-gateway.php' );

        require_once dirname( __DIR__, 2 ) . '/paysuite-payment-gateway.php';
    }

    protected function tearDown(): void {
        Monkey\tearDown();
        parent::tearDown();
    }

    public function test_adds_mzn_currency(): void {
        $currencies = paysuite_pmpro_currencies( array() );

        $this->assertArrayHasKey( 'MZN', $currencies );
        $this->assertSame( '2', $currencies['MZN']['decimals'] );
        $this->assertSame( 'left', $currencies['MZN']['position'] );
    }

    public function test_keeps_existing_currencies(): void {
        $currencies = paysuite_pmpro_currencies( array( 'USD' => array( 'name' => 'Dollar' ) ) );

        $this->assertArrayHasKey( 'USD', $currencies );
        $this->assertArrayHasKey( 'MZN', $currencies );
    }

    public function test_log_helper_is_defined(): void {
        $this->assertTrue( function_exists( 'paysuite_pmpro_log' ) );
    }
}