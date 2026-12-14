<?php
/**
 * Stubs mínimos das classes do WordPress e do PMPro usadas nos testes.
 */

class PMProGateway {
    public $gateway;
}

class WP_REST_Request {
    private $body;
    private $headers;

    public function __construct( $body = '', array $headers = array() ) {
        $this->body    = $body;
        $this->headers = $headers;
    }

    public function get_body() {
        return $this->body;
    }

    public function get_header( $key ) {
        return $this->headers[ $key ] ?? null;
    }
}

class WP_REST_Response {
    public $data;
    public $status;

    public function __construct( $data = null, $status = 200 ) {
        $this->data   = $data;
        $this->status = $status;
    }
}

class MemberOrder {
    /** Dados da ordem "existente" na base de dados (definido em cada teste). */
    public static $fixture = null;
    /** Última ordem gravada com saveOrder(). */
    public static $last_saved = null;

    public $id;
    public $code;
    public $gateway;
    public $status;
    public $total;
    public $payment_transaction_id;
    public $payment_type;
    public $cardtype;
    public $user_id          = 5;
    public $membership_id    = 1;
    public $membership_level;
    public $discount_code;

    public function getMemberOrderByCode( $code ) {
        if ( is_array( self::$fixture ) && self::$fixture['code'] === $code ) {
            foreach ( self::$fixture as $key => $value ) {
                $this->$key = $value;
            }
        }
        return $this;
    }

    public function getMembershipLevel( $force = false ) {
        $this->membership_level = (object) array(
            'id'                => 1,
            'initial_payment'   => 500,
            'expiration_number' => 0,
            'expiration_period' => '',
        );
        return $this->membership_level;
    }

    public function getDiscountCode() {
        $this->discount_code = null;
    }

    public function getRandomCode() {
        return 'RANDOM123';
    }

    public function saveOrder() {
        self::$last_saved = $this;
        return true;
    }
}