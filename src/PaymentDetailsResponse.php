<?php
/**
 * Payment details response
 *
 * @author    Pronamic <info@pronamic.eu>
 * @copyright 2005-2026 Pronamic
 * @license   GPL-3.0-or-later
 * @package   Pronamic\WordPress\Pay\Gateways\Adyen
 */

namespace Pronamic\WordPress\Pay\Gateways\Adyen;

use JsonSchema\Constraints\Constraint;
use JsonSchema\Exception\ValidationException;
use JsonSchema\Validator;

/**
 * Payment details response class
 *
 * @link https://docs.adyen.com/api-explorer/#/CheckoutService/v68/post/payments/details__section_resParams
 */
class PaymentDetailsResponse extends AbstractPaymentResponse {
	/**
	 * The reference used during the `/payments` request.
	 *
	 * @var string|null
	 */
	private $merchant_reference;

	/**
	 * Get merchant reference.
	 *
	 * @return string|null
	 */
	public function get_merchant_reference() {
		return $this->merchant_reference;
	}

	/**
	 * Create payment details response from object.
	 *
	 * @param object $value Object.
	 * @return self
	 * @throws ValidationException Throws validation exception when object does not contains the required properties.
	 */
	public static function from_object( $value ) {
		$validator = new Validator();

		$validator->validate(
			$value,
			(object) [
				'$ref' => 'file://' . realpath( __DIR__ . '/../json-schemas/payment-details-response.json' ),
			],
			Constraint::CHECK_MODE_EXCEPTIONS
		);

		$data = new ObjectAccess( $value );

		$payment_response = new self();

		$payment_response->result_code    = $data->get_property( 'resultCode' );
		$payment_response->refusal_reason = $data->get_property( 'refusalReason' );
		$payment_response->psp_reference  = $data->get_property( 'pspReference' );

		$payment_response->merchant_reference = $data->get_property( 'merchantReference' );

		$payment_response->set_original_object( $value );

		return $payment_response;
	}
}
