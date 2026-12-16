<?php


use Brain\Monkey\Functions;

class WebhookTest extends PluginTestCase
{

    private const SECRET = 'test-secret';

    protected function setUp(): void
    {
        parent::setUp();

        $this->options(array('paysuite_webhook_secret' => self::SECRET, 'currency' => 'MZN'));
        Functions\when('current_time')->justReturn('2026-01-01 00:00:00');
        Functions\when('get_userdata')->justReturn(false);
    }

    private function make_order(array $overrides = array()): void
    {
        MemberOrder::$fixture = array_merge(
            array(
                'id' => 10,
                'code' => 'ORD123',
                'gateway' => 'paysuite',
                'status' => 'pending',
                'total' => '500.00',
                'payment_transaction_id' => 'pay_1',
            ),
            $overrides
        );
    }

    private function success_body(array $data = array()): array
    {
        return array(
            'event' => 'payment.success',
            'data' => array_merge(
                array(
                    'id' => 'pay_1',
                    'reference' => 'ORD123',
                    'amount' => 500.00,
                ),
                $data
            ),
        );
    }

    private function handle(array $body, string $secret = self::SECRET)
    {
        $payload = json_encode($body);
        $signature = hash_hmac('sha256', $payload, $secret);
        $request = new WP_REST_Request($payload, array('x_signature' => $signature));

        return PMProGateway_paysuite::paysuite_process_action($request);
    }

    public function test_rejects_invalid_signature(): void
    {
        Functions\expect('pmpro_changeMembershipLevel')->never();

        $response = $this->handle($this->success_body(), 'wrong-secret');

        $this->assertSame(401, $response->status);
    }

    public function test_rejects_missing_signature(): void
    {
        $request = new WP_REST_Request(json_encode($this->success_body()), array());
        $response = PMProGateway_paysuite::paysuite_process_action($request);

        $this->assertSame(401, $response->status);
    }

    public function test_rejects_when_secret_is_not_configured(): void
    {
        $this->options(array('paysuite_webhook_secret' => ''));

        $response = $this->handle($this->success_body(), '');

        $this->assertSame(401, $response->status);
    }

    public function test_ignores_unknown_event(): void
    {
        $this->make_order();
        Functions\expect('pmpro_changeMembershipLevel')->never();

        $response = $this->handle(array('event' => 'payment.refunded', 'data' => array()));

        $this->assertSame(200, $response->status);
        $this->assertSame('failed', $response->data['status']);
    }

    public function test_ignores_unknown_order(): void
    {
        Functions\expect('pmpro_changeMembershipLevel')->never();

        $response = $this->handle($this->success_body());

        $this->assertSame('failed', $response->data['status']);
    }

    public function test_ignores_order_from_another_gateway(): void
    {
        $this->make_order(array('gateway' => 'stripe'));
        Functions\expect('pmpro_changeMembershipLevel')->never();

        $response = $this->handle($this->success_body());

        $this->assertSame('failed', $response->data['status']);
    }

    public function test_ignores_payment_id_mismatch(): void
    {
        $this->make_order();
        Functions\expect('pmpro_changeMembershipLevel')->never();

        $response = $this->handle($this->success_body(array('id' => 'pay_OTHER')));

        $this->assertSame('failed', $response->data['status']);
    }

    public function test_ignores_amount_mismatch(): void
    {
        $this->make_order();
        Functions\expect('pmpro_changeMembershipLevel')->never();

        $response = $this->handle($this->success_body(array('amount' => 100.00)));

        $this->assertSame('failed', $response->data['status']);
    }

    public function test_activates_membership_on_success(): void
    {
        $this->make_order();
        Functions\expect('pmpro_changeMembershipLevel')->once()->andReturn(true);

        $response = $this->handle($this->success_body());

        $this->assertSame(200, $response->status);
        $this->assertSame('success', $response->data['status']);
        $this->assertSame('success', MemberOrder::$last_saved->status);
    }

    public function test_does_not_save_order_when_level_change_fails(): void
    {
        $this->make_order();
        Functions\expect('pmpro_changeMembershipLevel')->once()->andReturn(false);

        $this->handle($this->success_body());

        $this->assertNull(MemberOrder::$last_saved);
    }

    public function test_is_idempotent_for_completed_order(): void
    {
        $this->make_order(array('status' => 'success'));
        Functions\expect('pmpro_changeMembershipLevel')->never();

        $response = $this->handle($this->success_body());

        $this->assertSame('success', $response->data['status']);
    }

    public function test_marks_order_as_error_on_failed_payment(): void
    {
        $this->make_order();
        Functions\expect('pmpro_changeMembershipLevel')->never();

        $body = $this->success_body();
        $body['event'] = 'payment.failed';

        $this->handle($body);

        $this->assertSame('error', MemberOrder::$last_saved->status);
    }

    public function test_does_not_activate_when_store_currency_is_not_mzn(): void
    {
        $this->options(array('paysuite_webhook_secret' => self::SECRET, 'currency' => 'USD'));
        $this->make_order();
        Functions\expect('pmpro_changeMembershipLevel')->never();

        $this->assertSame('failed', $this->handle($this->success_body())->data['status']);
    }

    public function test_does_not_activate_when_payload_currency_is_not_mzn(): void
    {
        $this->make_order();
        Functions\expect('pmpro_changeMembershipLevel')->never();

        $response = $this->handle($this->success_body(array('currency' => 'USD')));

        $this->assertSame('failed', $response->data['status']);
    }

    public function test_does_not_reactivate_refunded_order(): void
    {
        $this->make_order(array('status' => 'refunded'));
        Functions\expect('pmpro_changeMembershipLevel')->never();

        $this->handle($this->success_body());

        $this->assertNull(MemberOrder::$last_saved);
    }

    public function test_payment_without_amount_does_not_match(): void
    {
        $order = new MemberOrder();
        $order->total = '500.00';

        $this->assertFalse(PMProGateway_paysuite::paysuite_payment_matches($order, array()));
        $this->assertTrue(PMProGateway_paysuite::paysuite_payment_matches($order, array('amount' => 500)));
    }
}
