<?php
defined('ABSPATH') || exit;

class PMProGateway_paysuite extends PMProGateway
{
    const API_BASE = 'https://paysuite.tech/api/v1/';

    public function __construct($gateway = null)
    {
        $this->gateway = $gateway;
    }

    /* ------------------------------------------------------------------
     * Registo no PMPro
     * (a moeda MZN é registada no ficheiro principal do plugin)
     * ------------------------------------------------------------------ */
    public static function init()
    {
        add_filter('pmpro_gateways', array(__CLASS__, 'pmpro_gateways'));
        add_filter('pmpro_payment_options', array(__CLASS__, 'pmpro_payment_options'));
        add_filter('pmpro_payment_option_fields', array(__CLASS__, 'pmpro_payment_option_fields'), 10, 2);
        add_filter('pmpro_registration_checks', array(__CLASS__, 'pmpro_registration_checks'));

        if (pmpro_getOption('gateway') === 'paysuite') {
            add_filter('pmpro_include_billing_address_fields', '__return_false');
            add_filter('pmpro_include_payment_information_fields', '__return_false');
            add_filter('pmpro_required_billing_fields', array(__CLASS__, 'pmpro_required_billing_fields'));
            add_action('pmpro_checkout_boxes', array(__CLASS__, 'pmpro_checkout_boxes'));
        }

        add_action('pmpro_checkout_before_change_membership_level', array(__CLASS__, 'pmpro_checkout_before_change_membership_level'), 10, 2);
        add_action('template_redirect', array(__CLASS__, 'paysuite_handle_return'));
        add_action('rest_api_init', array(__CLASS__, 'paysuite_register_routes'));
    }

    public static function pmpro_gateways($gateways)
    {
        $gateways['paysuite'] = __('PaySuite for Paid Memberships Pro', 'paysuite-payment-gateway');
        return $gateways;
    }

    /** Equivalente ao validate_fields() do plugin WooCommerce */
    public static function pmpro_registration_checks($continue)
    {
        if (pmpro_getOption('gateway') !== 'paysuite') {
            return $continue;
        }
        if ('MZN' !== pmpro_getOption('currency')) {
            pmpro_setMessage(__('Currency not supported!', 'paysuite-payment-gateway'), 'pmpro_error');
            return false;
        }
        return $continue;
    }

    /* ------------------------------------------------------------------
     * Definições (Memberships > Settings > Payment Gateway)
     * ------------------------------------------------------------------ */
    public static function getGatewayOptions()
    {
        return array(
            'paysuite_description',
            'paysuite_token',
            'paysuite_webhook_secret',
            'currency',
        );
    }

    public static function pmpro_payment_options($options)
    {
        return array_merge(self::getGatewayOptions(), $options);
    }

    public static function pmpro_payment_option_fields($values, $gateway)
    {
        $hidden = ($gateway !== 'paysuite') ? 'style="display:none;"' : '';
        ?>
        <tr class="pmpro_settings_divider gateway gateway_paysuite" <?php echo $hidden; ?>>
            <td colspan="2">
                <hr />
                <h2 class="title"><?php esc_html_e('PaySuite for Paid Memberships Pro', 'paysuite-payment-gateway'); ?></h2>
            </td>
        </tr>
        <tr class="gateway gateway_paysuite" <?php echo $hidden; ?>>
            <th scope="row"><label for="paysuite_description"><?php esc_html_e('Customer Message', 'paysuite-payment-gateway'); ?></label></th>
            <td>
                <textarea id="paysuite_description" name="paysuite_description" class="large-text" rows="3"><?php echo esc_textarea($values['paysuite_description'] ?? ''); ?></textarea>
                <p class="description"><?php esc_html_e('Shown to the customer during checkout.', 'paysuite-payment-gateway'); ?></p>
            </td>
        </tr>
        <tr class="gateway gateway_paysuite" <?php echo $hidden; ?>>
            <th scope="row"><label for="paysuite_token"><?php esc_html_e('Token', 'paysuite-payment-gateway'); ?></label></th>
            <td>
                <input type="password" id="paysuite_token" name="paysuite_token" class="regular-text" autocomplete="off"
                       value="<?php echo esc_attr($values['paysuite_token'] ?? ''); ?>" />
            </td>
        </tr>
        <tr class="gateway gateway_paysuite" <?php echo $hidden; ?>>
            <th scope="row"><label for="paysuite_webhook_secret"><?php esc_html_e('Webhook Secret', 'paysuite-payment-gateway'); ?></label></th>
            <td>
                <input type="password" id="paysuite_webhook_secret" name="paysuite_webhook_secret" class="regular-text" autocomplete="off"
                       value="<?php echo esc_attr($values['paysuite_webhook_secret'] ?? ''); ?>" />
            </td>
        </tr>
        <tr class="gateway gateway_paysuite" <?php echo $hidden; ?>>
            <th scope="row"><?php esc_html_e('Webhook URL', 'paysuite-payment-gateway'); ?></th>
            <td><code><?php echo esc_html(self::paysuite_webhook_url()); ?></code></td>
        </tr>
        <?php
    }

    public static function pmpro_required_billing_fields($fields)
    {
        unset(
            $fields['bfirstname'], $fields['blastname'], $fields['baddress1'],
            $fields['bcity'], $fields['bstate'], $fields['bzipcode'],
            $fields['bphone'], $fields['bemail'], $fields['bcountry'],
            $fields['CardType'], $fields['AccountNumber'],
            $fields['ExpirationMonth'], $fields['ExpirationYear'], $fields['CVV']
        );
        return $fields;
    }

    /** Equivalente ao payment_fields() do plugin WooCommerce */
    public static function pmpro_checkout_boxes()
    {
        $description = pmpro_getOption('paysuite_description');
        if (empty($description)) {
            $description = __('Pay Via PaySuite', 'paysuite-payment-gateway');
        }
        echo '<div id="pmpro_paysuite_description">' . wpautop(wp_kses_post($description)) . '</div>';
    }

    /* ------------------------------------------------------------------
     * Checkout
     * ------------------------------------------------------------------ */
    public function process(&$order)
    {
        if (empty($order->code)) {
            $order->code = $order->getRandomCode();
        }
        $order->payment_type = 'PaySuite';
        $order->cardtype     = '';
        $order->status       = 'review';
        $order->saveOrder();

        return true;
    }

    public static function pmpro_checkout_before_change_membership_level($user_id, $morder)
    {
        if (empty($morder) || $morder->gateway !== 'paysuite') {
            return;
        }

        $morder->user_id      = $user_id;
        $morder->payment_type = 'PaySuite';
        $morder->status       = 'token';
        if (empty($morder->code)) {
            $morder->code = $morder->getRandomCode();
        }
        $morder->saveOrder();

        $morder->Gateway->sendToPaySuite($morder);
    }

    public function sendToPaySuite(&$order)
    {
        try {
            $payload = array(
                'amount'      => number_format((float) $order->total, 2, '.', ''),
                'reference'   => $order->code, // só letras/dígitos ASCII, máx. 50
                'description' => "Order: {$order->code}", // máx. 125
                'return_url'  => add_query_arg('paysuite_return', $order->code, home_url('/')),
                'webhook_url' => self::paysuite_webhook_url(),
            );

            // Contacto PaySuite (obtido ou criado). Se falhar, segue sem contacto.
            $contact_id = self::paysuite_get_or_create_contact($order->user_id);
            if ($contact_id) {
                $payload['contact_id'] = $contact_id;
            }

            $res = self::paysuite_request('POST', 'payments', array(), $payload);

            // Contacto guardado pode ter sido apagado na PaySuite: limpar e tentar sem ele.
            if ($contact_id && !in_array($res['code'], array(200, 201), true)) {
                paysuite_pmpro_log('Payment failed with contact_id, retrying without it: ' . wp_json_encode($res['body']));
                delete_user_meta($order->user_id, '_paysuite_contact_id');
                unset($payload['contact_id']);
                $res = self::paysuite_request('POST', 'payments', array(), $payload);
            }

            $body = is_array($res['body']) ? $res['body'] : array();

            if (!in_array($res['code'], array(200, 201), true) || ($body['status'] ?? '') !== 'success') {
                throw new \RuntimeException($body['message'] ?? ('HTTP ' . $res['code']));
            }

            $checkout_url = $body['data']['checkout_url'] ?? '';
            $payment_id   = $body['data']['id'] ?? '';

            if (empty($checkout_url)) {
                throw new \RuntimeException(__('No checkout URL was returned.', 'paysuite-payment-gateway'));
            }

            $order->payment_transaction_id = $payment_id;
            $order->saveOrder();

            wp_redirect($checkout_url);
            exit;
        } catch (\Throwable $e) {
            paysuite_pmpro_log('Payment error: ' . $e->getMessage());
            $order->status = 'error';
            $order->saveOrder();
            wp_die(
                esc_html__('Payment error:', 'paysuite-payment-gateway') . ' ' . esc_html($e->getMessage()),
                '',
                array('response' => 500, 'back_link' => true)
            );
        }
    }

    /* ------------------------------------------------------------------
     * API PaySuite
     * ------------------------------------------------------------------ */

    /**
     * Pedido genérico à API da PaySuite.
     * Devolve array('code' => int, 'body' => array|null).
     */
    protected static function paysuite_request($method, $path, $query = array(), $body = null)
    {
        $token = pmpro_getOption('paysuite_token');
        if (empty($token)) {
            throw new \RuntimeException(__('Token not configured.', 'paysuite-payment-gateway'));
        }

        $url = self::API_BASE . ltrim($path, '/');
        if (!empty($query)) {
            $url = add_query_arg($query, $url);
        }

        $args = array(
            'method'  => $method,
            'timeout' => 20,
            'headers' => array(
                'Authorization' => 'Bearer ' . $token,
                'Accept'        => 'application/json',
                'Content-Type'  => 'application/json',
            ),
        );
        if ($body !== null) {
            $args['body'] = wp_json_encode($body);
        }

        $response = wp_remote_request($url, $args);
        if (is_wp_error($response)) {
            throw new \RuntimeException($response->get_error_message());
        }

        return array(
            'code' => (int) wp_remote_retrieve_response_code($response),
            'body' => json_decode(wp_remote_retrieve_body($response), true),
        );
    }

    /** GET /api/v1/payments/{id} (a API devolve ULIDs) */
    protected static function paysuite_get_payment($payment_id)
    {
        $res = self::paysuite_request('GET', 'payments/' . rawurlencode($payment_id));

        if (200 !== $res['code'] || ($res['body']['status'] ?? '') !== 'success') {
            throw new \RuntimeException($res['body']['message'] ?? ('HTTP ' . $res['code']));
        }

        return $res['body']['data'] ?? array();
    }

    /**
     * Devolve o ID do contacto PaySuite do utilizador (cria se não existir).
     * Guardado no user meta _paysuite_contact_id.
     * Devolve null se falhar, para não bloquear o pagamento.
     */
    protected static function paysuite_get_or_create_contact($user_id)
    {
        $user_id = (int) $user_id;
        if (!$user_id) {
            return null;
        }

        $saved = get_user_meta($user_id, '_paysuite_contact_id', true);
        if (!empty($saved)) {
            return $saved;
        }

        $user = get_userdata($user_id);
        if (!$user || empty($user->user_email)) {
            return null;
        }

        try {
            // 1. Já existe na PaySuite com este email?
            $res = self::paysuite_request('GET', 'contacts', array('email' => $user->user_email, 'limit' => 100));
            if ($res['code'] === 200 && !empty($res['body']['data'])) {
                foreach ($res['body']['data'] as $contact) {
                    if (strcasecmp($contact['email'] ?? '', $user->user_email) === 0) {
                        update_user_meta($user_id, '_paysuite_contact_id', $contact['id']);
                        return $contact['id'];
                    }
                }
            }

            // 2. Não existe: criar
            $name = trim($user->first_name . ' ' . $user->last_name);
            if ($name === '') {
                $name = $user->display_name ?: $user->user_login;
            }

            $res = self::paysuite_request('POST', 'contacts', array(), array(
                'name'  => mb_substr($name, 0, 100),
                'email' => $user->user_email,
            ));

            if (in_array($res['code'], array(200, 201), true) && !empty($res['body']['data']['id'])) {
                $id = $res['body']['data']['id'];
                update_user_meta($user_id, '_paysuite_contact_id', $id);
                return $id;
            }

            paysuite_pmpro_log('Contact create failed: ' . wp_json_encode($res['body']));
        } catch (\Throwable $e) {
            paysuite_pmpro_log('Contact error: ' . $e->getMessage());
        }

        return null;
    }

    public static function paysuite_webhook_url()
    {
        return rest_url('paysuite-payment-gateway/v1/process-action');
    }

    /* ------------------------------------------------------------------
     * Webhook (equivalente ao paysuite_process_action do plugin WooCommerce)
     * ------------------------------------------------------------------ */
    public static function paysuite_register_routes()
    {
        register_rest_route('paysuite-payment-gateway/v1', '/process-action', array(
            'methods'             => 'POST',
            'callback'            => array(__CLASS__, 'paysuite_process_action'),
            'permission_callback' => '__return_true', // a segurança é a assinatura
        ));
    }

    public static function paysuite_process_action(WP_REST_Request $request)
    {
        $input     = $request->get_body();
        $signature = strtolower(trim((string) $request->get_header('x_signature')));
        $secret    = (string) pmpro_getOption('paysuite_webhook_secret');

        if ($secret === '' || $signature === '' ||
            !hash_equals(hash_hmac('sha256', $input, $secret), $signature)) {
            paysuite_pmpro_log('Webhook with invalid signature.');
            return new WP_REST_Response(array('status' => 'failed'), 401);
        }

        $body  = json_decode($input, true);
        $event = $body['event'] ?? '';
        $data  = $body['data'] ?? array();

        if (!in_array($event, array('payment.success', 'payment.failed'), true)) {
            return new WP_REST_Response(array('status' => 'failed'), 200);
        }

        $morder = new MemberOrder();
        $morder->getMemberOrderByCode($data['reference'] ?? '');

        if (empty($morder->id) || $morder->gateway !== 'paysuite') {
            paysuite_pmpro_log('Webhook for unknown order: ' . ($data['reference'] ?? ''));
            return new WP_REST_Response(array('status' => 'failed'), 200);
        }

        if (!empty($morder->payment_transaction_id) && ($data['id'] ?? '') !== $morder->payment_transaction_id) {
            paysuite_pmpro_log('Payment ID mismatch on order ' . $morder->code);
            return new WP_REST_Response(array('status' => 'failed'), 200);
        }

        if ($morder->status === 'success') {
            return new WP_REST_Response(array('status' => 'success'), 200);
        }

        if ($event === 'payment.success') {
            if (abs((float) ($data['amount'] ?? 0) - (float) $morder->total) > 0.001) {
                paysuite_pmpro_log('Amount mismatch on order ' . $morder->code);
                return new WP_REST_Response(array('status' => 'failed'), 200);
            }
            self::paysuite_complete_order($morder);
        } else {
            $morder->status = 'error';
            $morder->saveOrder();
        }

        return new WP_REST_Response(array('status' => 'success'), 200);
    }

    /* ------------------------------------------------------------------
     * Regresso do cliente (return_url)
     * ------------------------------------------------------------------ */
    public static function paysuite_handle_return()
    {
        if (empty($_GET['paysuite_return'])) {
            return;
        }

        $code   = sanitize_text_field(wp_unslash($_GET['paysuite_return']));
        $morder = new MemberOrder();
        $morder->getMemberOrderByCode($code);

        if (empty($morder->id) || $morder->gateway !== 'paysuite') {
            wp_safe_redirect(home_url('/'));
            exit;
        }

        if ($morder->status !== 'success' && !empty($morder->payment_transaction_id)) {
            try {
                $data = self::paysuite_get_payment($morder->payment_transaction_id);
                if (($data['status'] ?? '') === 'completed') {
                    self::paysuite_complete_order($morder);
                }
            } catch (\Throwable $e) {
                paysuite_pmpro_log('Status check error: ' . $e->getMessage());
            }
        }

        if ($morder->status === 'success') {
            wp_safe_redirect(pmpro_url('confirmation', '?pmpro_level=' . $morder->membership_id));
            exit;
        }

        wp_die(
            esc_html__('Awaiting for payment', 'paysuite-payment-gateway'),
            esc_html__('Payment pending', 'paysuite-payment-gateway'),
            array('response' => 200)
        );
    }

    /* ------------------------------------------------------------------
     * Ativar a membership (idempotente)
     * ------------------------------------------------------------------ */
    public static function paysuite_complete_order($morder)
    {
        global $wpdb;

        if ($morder->status === 'success') {
            return true;
        }

        $morder->getMembershipLevel();
        $morder->membership_level = apply_filters('pmpro_ipnhandler_level', $morder->membership_level, $morder->user_id);

        $discount_code_id = '';
        $morder->getDiscountCode();
        if (!empty($morder->discount_code)) {
            $morder->getMembershipLevel(true);
            $discount_code_id = $morder->discount_code->id;
        }
        $level = $morder->membership_level;

        if (!empty($level->expiration_number)) {
            $enddate = "'" . date('Y-m-d', strtotime('+ ' . $level->expiration_number . ' ' . $level->expiration_period, current_time('timestamp'))) . "'";
        } else {
            $enddate = 'NULL';
        }

        $startdate = apply_filters('pmpro_checkout_start_date', "'" . current_time('mysql') . "'", $morder->user_id, $level);

        $custom_level = array(
            'user_id'         => $morder->user_id,
            'membership_id'   => $level->id,
            'code_id'         => $discount_code_id,
            'initial_payment' => $level->initial_payment,
            'billing_amount'  => 0, // PaySuite não suporta recorrência
            'cycle_number'    => 0,
            'cycle_period'    => '',
            'billing_limit'   => 0,
            'trial_amount'    => 0,
            'trial_limit'     => 0,
            'startdate'       => $startdate,
            'enddate'         => $enddate,
        );

        if (pmpro_changeMembershipLevel($custom_level, $morder->user_id, 'changed') === false) {
            paysuite_pmpro_log('Failed to change level for order ' . $morder->code);
            return false;
        }

        $morder->status = 'success';
        $morder->saveOrder();

        if (!empty($discount_code_id)) {
            $wpdb->query($wpdb->prepare(
                "INSERT INTO {$wpdb->pmpro_discount_codes_uses} (code_id, user_id, order_id, timestamp) VALUES (%d, %d, %d, %s)",
                $discount_code_id, $morder->user_id, $morder->id, current_time('mysql')
            ));
        }

        do_action('pmpro_after_checkout', $morder->user_id, $morder);

        $user = get_userdata($morder->user_id);
        if ($user) {
            $user->membership_level = $level;
            $email = new PMProEmail();
            $email->sendCheckoutEmail($user, $morder);
            $email->sendCheckoutAdminEmail($user, $morder);
        }

        return true;
    }
}

add_action('init', array('PMProGateway_paysuite', 'init'));