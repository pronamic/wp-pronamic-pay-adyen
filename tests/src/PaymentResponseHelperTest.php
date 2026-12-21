<?php
/**
 * Payment response helper test
 *
 * @author    Pronamic <info@pronamic.eu>
 * @copyright 2005-2026 Pronamic
 * @license   GPL-3.0-or-later
 * @package   Pronamic\WordPress\Pay\Gateways\Adyen
 */

namespace Pronamic\WordPress\Pay\Gateways\Adyen;

use Pronamic\WordPress\Money\Money;
use Pronamic\WordPress\Pay\Payments\Payment;
use Pronamic\WordPress\Pay\Payments\PaymentStatus;
use WP_UnitTestCase;

/**
 * Payment response helper test
 */
class PaymentResponseHelperTest extends WP_UnitTestCase {
	/**
	 * Create payment.
	 *
	 * @param string $status         Status.
	 * @param string $transaction_id Transaction ID.
	 * @return Payment
	 */
	private function create_payment( $status, $transaction_id ) {
		$payment = new Payment();

		$payment->set_total_amount( new Money( '5.00', 'EUR' ) );
		$payment->set_transaction_id( $transaction_id );
		$payment->set_status( $status );

		$payment->save();

		return $payment;
	}

	/**
	 * Test refused response.
	 */
	public function test_refused_response() {
		$payment = $this->create_payment( PaymentStatus::OPEN, '' );

		PaymentResponseHelper::update_payment(
			$payment,
			PaymentDetailsResponse::from_object(
				(object) [
					'resultCode'    => ResultCode::REFUSED,
					'pspReference'  => '1234567890123456',
					'refusalReason' => 'Refused',
				]
			)
		);

		$payment = get_pronamic_payment( $payment->get_id() );

		$this->assertEquals( PaymentStatus::FAILURE, $payment->get_status() );
		$this->assertEquals( '1234567890123456', $payment->get_transaction_id() );
		$this->assertNotNull( $payment->get_failure_reason() );
	}

	/**
	 * Test late response of another attempt for a successful payment.
	 *
	 * @dataProvider provider_late_result_codes
	 * @param string $result_code Result code.
	 */
	public function test_late_response_for_successful_payment( $result_code ) {
		$payment = $this->create_payment( PaymentStatus::SUCCESS, '9313547924770610' );

		PaymentResponseHelper::update_payment(
			$payment,
			PaymentDetailsResponse::from_object(
				(object) [
					'resultCode'    => $result_code,
					'pspReference'  => '1234567890123456',
					'refusalReason' => 'Refused',
				]
			)
		);

		$payment = get_pronamic_payment( $payment->get_id() );

		$this->assertEquals( PaymentStatus::SUCCESS, $payment->get_status() );
		$this->assertEquals( '9313547924770610', $payment->get_transaction_id() );
		$this->assertNull( $payment->get_failure_reason() );
	}

	/**
	 * Late result codes provider.
	 *
	 * @return array<string, array<int, string>>
	 */
	public static function provider_late_result_codes() {
		return [
			'refused'   => [ ResultCode::REFUSED ],
			'cancelled' => [ ResultCode::CANCELLED ],
			'pending'   => [ ResultCode::PENDING ],
		];
	}
}
