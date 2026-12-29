<?php
/**
 * Return controller test
 *
 * @author    Pronamic <info@pronamic.eu>
 * @copyright 2005-2026 Pronamic
 * @license   GPL-3.0-or-later
 * @package   Pronamic\WordPress\Pay\Gateways\Adyen
 */

namespace Pronamic\WordPress\Pay\Gateways\Adyen;

use Pronamic\WordPress\Money\Money;
use Pronamic\WordPress\Pay\Gateways\GatewaysDataStoreCPT;
use Pronamic\WordPress\Pay\Payments\Payment;
use Pronamic\WordPress\Pay\Payments\PaymentStatus;
use WP_REST_Request;
use WP_UnitTestCase;

/**
 * Return controller test
 */
class ReturnControllerTest extends WP_UnitTestCase {
	/**
	 * Merchant reference in the payment details response.
	 *
	 * @var string|null
	 */
	private $merchant_reference;

	/**
	 * Number of HTTP requests.
	 *
	 * @var int
	 */
	private $number_requests = 0;

	/**
	 * Setup.
	 */
	public function set_up(): void {
		parent::set_up();

		// Reset the gateways cache, post IDs can be reused between tests.
		\pronamic_pay_plugin()->gateways_data_store = new GatewaysDataStoreCPT();

		\rest_get_server();

		$controller = new ReturnController();
		$controller->setup();

		\do_action( 'rest_api_init' );

		\add_filter( 'pronamic_payment_redirect_url', fn() => 'https://example.com/payment-return-page/' );
		\add_filter( 'pre_http_request', $this->pre_http_request( ... ) );
	}

	/**
	 * Fake the payment details response.
	 *
	 * @return array<string, mixed>
	 */
	private function pre_http_request() {
		++$this->number_requests;

		return [
			'headers'  => [],
			'body'     => \wp_json_encode(
				\array_filter(
					[
						'pspReference'      => '8515519499286780',
						'resultCode'        => ResultCode::AUTHORIZED,
						'merchantReference' => $this->merchant_reference,
					]
				)
			),
			'response' => [
				'code'    => 200,
				'message' => 'OK',
			],
			'cookies'  => [],
			'filename' => null,
		];
	}

	/**
	 * Create payment.
	 *
	 * @return Payment
	 */
	private function create_payment() {
		$config_id = self::factory()->post->create(
			[
				'post_type'   => 'pronamic_gateway',
				'post_status' => 'publish',
			]
		);

		\update_post_meta( $config_id, '_pronamic_gateway_id', 'adyen-test' );
		\update_post_meta( $config_id, '_pronamic_gateway_adyen_merchant_account', 'TestMerchant' );

		$payment = new Payment();

		$payment->set_config_id( $config_id );
		$payment->set_total_amount( new Money( '5.00', 'EUR' ) );
		$payment->set_status( PaymentStatus::OPEN );

		$payment->save();

		$this->assertNotEmpty( $payment->key );

		return $payment;
	}

	/**
	 * Request return URL.
	 *
	 * @param Payment               $payment Payment.
	 * @param array<string, string> $params  Query parameters.
	 * @return string
	 */
	private function request_return( Payment $payment, $params ) {
		$request = new WP_REST_Request( 'GET', '/pronamic-pay/adyen/v1/return/' . $payment->get_id() );

		$request->set_query_params( $params );

		$response = \rest_do_request( $request );

		$this->assertEquals( 303, $response->get_status() );

		return $response->get_headers()['Location'];
	}

	/**
	 * Get payment status from database.
	 *
	 * @param Payment $payment Payment.
	 * @return string|null
	 */
	private function get_status( Payment $payment ) {
		return \get_pronamic_payment( $payment->get_id() )->get_status();
	}

	/**
	 * Test return with valid key and matching merchant reference.
	 */
	public function test_return_valid() {
		$payment = $this->create_payment();

		$this->merchant_reference = $payment->get_gateway()->get_payment_reference( $payment );

		$location = $this->request_return(
			$payment,
			[
				'key'            => $payment->key,
				'redirectResult' => 'test',
			]
		);

		$this->assertEquals( 'https://example.com/payment-return-page/', $location );
		$this->assertEquals( PaymentStatus::SUCCESS, $this->get_status( $payment ) );
	}

	/**
	 * Test return without redirect result.
	 */
	public function test_return_without_redirect_result() {
		$payment = $this->create_payment();

		$location = $this->request_return( $payment, [ 'key' => $payment->key ] );

		$this->assertEquals( 'https://example.com/payment-return-page/', $location );
		$this->assertEquals( PaymentStatus::OPEN, $this->get_status( $payment ) );
		$this->assertEquals( 0, $this->number_requests );
	}

	/**
	 * Test return without valid key.
	 */
	public function test_return_without_valid_key() {
		$payment = $this->create_payment();

		foreach ( [ [], [ 'key' => '' ], [ 'key' => 'invalid' ] ] as $params ) {
			$location = $this->request_return( $payment, $params + [ 'redirectResult' => 'test' ] );

			$this->assertEquals( \home_url( '/' ), $location );
		}

		$this->assertEquals( PaymentStatus::OPEN, $this->get_status( $payment ) );
		$this->assertEquals( 0, $this->number_requests );
	}

	/**
	 * Test return with other or missing merchant reference.
	 */
	public function test_return_merchant_reference_mismatch() {
		$payment = $this->create_payment();

		foreach ( [ '1-1-999999', null ] as $merchant_reference ) {
			$this->merchant_reference = $merchant_reference;

			$location = $this->request_return(
				$payment,
				[
					'key'            => $payment->key,
					'redirectResult' => 'test',
				]
			);

			$this->assertEquals( 'https://example.com/payment-return-page/', $location );
			$this->assertEquals( PaymentStatus::OPEN, $this->get_status( $payment ) );
		}

		$this->assertEquals( 2, $this->number_requests );
	}
}
