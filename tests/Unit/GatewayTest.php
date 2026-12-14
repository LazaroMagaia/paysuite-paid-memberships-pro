<?php


use Brain\Monkey\Functions;

class GatewayTest extends PluginTestCase
{

    public function test_registers_paysuite_gateway(): void
    {
        $gateways = PMProGateway_paysuite::pmpro_gateways(array());

        $this->assertArrayHasKey('paysuite', $gateways);
    }

    public function test_blocks_checkout_when_currency_is_not_mzn(): void
    {
        $this->options(array('gateway' => 'paysuite', 'currency' => 'USD'));
        Functions\expect('pmpro_setMessage')->once();

        $this->assertFalse(PMProGateway_paysuite::pmpro_registration_checks(true));
    }

    public function test_allows_checkout_with_mzn(): void
    {
        $this->options(array('gateway' => 'paysuite', 'currency' => 'MZN'));

        $this->assertTrue(PMProGateway_paysuite::pmpro_registration_checks(true));
    }

    public function test_ignores_checks_for_other_gateways(): void
    {
        $this->options(array('gateway' => 'stripe', 'currency' => 'USD'));

        $this->assertTrue(PMProGateway_paysuite::pmpro_registration_checks(true));
    }

    public function test_gateway_options_include_credentials(): void
    {
        $options = PMProGateway_paysuite::getGatewayOptions();

        $this->assertContains('paysuite_token', $options);
        $this->assertContains('paysuite_webhook_secret', $options);
    }

    public function test_removes_billing_and_card_fields(): void
    {
        $fields = array(
            'bfirstname' => true,
            'AccountNumber' => true,
            'CVV' => true,
            'username' => true,
        );

        $result = PMProGateway_paysuite::pmpro_required_billing_fields($fields);

        $this->assertSame(array('username' => true), $result);
    }

    public function test_webhook_url_points_to_rest_route(): void
    {
        Functions\when('rest_url')->alias(
            function ($path) {
                return 'https://example.test/wp-json/' . $path;
            }
        );

        $this->assertSame(
            'https://example.test/wp-json/paysuite-payment-gateway/v1/process-action',
            PMProGateway_paysuite::paysuite_webhook_url()
        );
    }

    public function test_process_creates_order_in_review_status(): void
    {
        $gateway = new PMProGateway_paysuite('paysuite');
        $order = new MemberOrder();

        $this->assertTrue($gateway->process($order));
        $this->assertSame('RANDOM123', $order->code);
        $this->assertSame('PaySuite', $order->payment_type);
        $this->assertSame('review', $order->status);
        $this->assertSame($order, MemberOrder::$last_saved);
    }
}