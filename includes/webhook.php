<?php
defined('ABSPATH') || exit;

add_action('rest_api_init', function () {
    register_rest_route('pmpro-paysuite/v1', '/webhook', array(
        'methods'             => 'POST',
        'callback'            => 'pmpro_paysuite_webhook',
        'permission_callback' => '__return_true', // a segurança é a assinatura
    ));
});

function pmpro_paysuite_webhook(WP_REST_Request $request)
{
    $payload   = $request->get_body(); // corpo bruto, sem alterações
    $signature = strtolower(trim((string) $request->get_header('x_signature')));
    $secret    = (string) pmpro_getOption('paysuite_webhook_secret');

    if ($secret === '' || $signature === '' ||
        !hash_equals(hash_hmac('sha256', $payload, $secret), $signature)) {
        pmpro_paysuite_log('Webhook com assinatura inválida.');
        return new WP_REST_Response(array('status' => 'error', 'message' => 'Invalid signature'), 401);
    }

    $body  = json_decode($payload, true);
    $event = $body['event'] ?? '';
    $data  = $body['data'] ?? array();

    if (!in_array($event, array('payment.success', 'payment.failed'), true)) {
        return new WP_REST_Response(array('status' => 'ignored'), 200);
    }

    // Encontrar a ordem pela referência (= código da ordem PMPro)
    $morder = new MemberOrder();
    $morder->getMemberOrderByCode($data['reference'] ?? '');

    if (empty($morder->id) || $morder->gateway !== 'paysuite') {
        pmpro_paysuite_log('Webhook para ordem desconhecida: ' . ($data['reference'] ?? ''));
        return new WP_REST_Response(array('status' => 'ignored'), 200);
    }

    // O ID do pagamento tem de coincidir com o que guardámos
    if (!empty($morder->payment_transaction_id) && ($data['id'] ?? '') !== $morder->payment_transaction_id) {
        return new WP_REST_Response(array('status' => 'ignored'), 200);
    }

    // Idempotência: eventos repetidos não fazem nada
    if ($morder->status === 'success') {
        return new WP_REST_Response(array('status' => 'ok'), 200);
    }

    if ($event === 'payment.success') {
        // O valor pago tem de corresponder ao da ordem
        if (abs((float) ($data['amount'] ?? 0) - (float) $morder->total) > 0.001) {
            pmpro_paysuite_log('Valor não corresponde na ordem ' . $morder->code);
            return new WP_REST_Response(array('status' => 'ignored'), 200);
        }
        PMProGateway_paysuite::complete_order($morder, $data['id'] ?? '');
    } else { // payment.failed
        $morder->status = 'error';
        $morder->saveOrder();
    }

    return new WP_REST_Response(array('status' => 'ok'), 200);
}
