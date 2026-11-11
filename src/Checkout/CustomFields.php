<?php
/**
 * Simple extra checkout fields.
 *
 * @package AiolosCheckout
 */

namespace AiolosCheckout\Checkout;

use AiolosCheckout\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * A few extra fields of the shop's own (a text, a longer text, a checkbox, a choice), asked on the
 * Details step or with the order notes, saved on the order and shown in the admin, the emails and
 * the customer's order view. The Pro add-on has the advanced ones (conditions, prices).
 *
 * They are WooCommerce checkout fields (billing group for the Details step, order group for the
 * notes), so WooCommerce's validation of required fields applies.
 */
final class CustomFields {

	/**
	 * Setting key.
	 */
	public const OPTION_KEY = 'simple_fields';

	/**
	 * Order meta prefix.
	 */
	public const META = '_aiolos_field_';

	/**
	 * Most fields.
	 */
	public const MAX = 10;

	/**
	 * Hooks.
	 */
	public static function init(): void {
		add_filter( 'woocommerce_checkout_fields', array( self::class, 'checkout_fields' ), 30 );
		add_action( 'woocommerce_checkout_create_order', array( self::class, 'save' ), 10, 2 );
		add_action( 'woocommerce_admin_order_data_after_billing_address', array( self::class, 'admin' ) );
		add_filter( 'woocommerce_email_order_meta_fields', array( self::class, 'email' ), 10, 3 );
		add_action( 'woocommerce_order_details_after_customer_details', array( self::class, 'customer_view' ) );
	}

	/**
	 * The field types.
	 *
	 * @return array<string,string>
	 */
	public static function types(): array {
		return array(
			'text'     => __( 'Text', 'aiolos-checkout-for-woocommerce' ),
			'textarea' => __( 'Longer text', 'aiolos-checkout-for-woocommerce' ),
			'checkbox' => __( 'Checkbox', 'aiolos-checkout-for-woocommerce' ),
			'select'   => __( 'Choice (dropdown)', 'aiolos-checkout-for-woocommerce' ),
		);
	}

	/**
	 * Where a field is asked.
	 *
	 * @return array<string,string>
	 */
	public static function positions(): array {
		return array(
			'details' => __( 'Details step, with the contact details', 'aiolos-checkout-for-woocommerce' ),
			'notes'   => __( 'With the order notes', 'aiolos-checkout-for-woocommerce' ),
		);
	}

	/**
	 * The saved fields.
	 *
	 * @return array<int,array{key:string,label:string,type:string,options:string[],required:bool,position:string}>
	 */
	public static function definitions(): array {
		return self::sanitize( Settings::get( self::OPTION_KEY, array() ) );
	}

	/**
	 * The checkout field key of a definition.
	 *
	 * @param array $def Definition.
	 */
	private static function field_key( array $def ): string {
		return 'aiolos_' . $def['key'];
	}

	/**
	 * Adds the fields to WooCommerce's checkout fields.
	 *
	 * @param array $fields Checkout fields.
	 * @return array
	 */
	public static function checkout_fields( $fields ) {
		if ( ! is_array( $fields ) ) {
			return $fields;
		}
		foreach ( self::definitions() as $index => $def ) {
			$args = array(
				'type'     => $def['type'],
				'label'    => $def['label'],
				'required' => $def['required'],
				'class'    => array( 'form-row-wide', 'acw-custom-field' ),
				'priority' => 200 + $index,
			);
			if ( 'select' === $def['type'] ) {
				$args['options'] = array( '' => __( 'Choose…', 'aiolos-checkout-for-woocommerce' ) ) + array_combine( $def['options'], $def['options'] );
			}
			$group                                       = 'notes' === $def['position'] ? 'order' : 'billing';
			$fields[ $group ][ self::field_key( $def ) ] = $args;
		}
		return $fields;
	}

	/**
	 * Saves the answers on the order.
	 *
	 * @param \WC_Order $order Order.
	 * @param array     $data  Posted data (sanitized by WooCommerce).
	 */
	public static function save( $order, $data ): void {
		if ( ! $order instanceof \WC_Order || ! is_array( $data ) ) {
			return;
		}
		foreach ( self::definitions() as $def ) {
			$value = $data[ self::field_key( $def ) ] ?? '';
			if ( ! is_scalar( $value ) ) {
				continue;
			}
			$value = 'textarea' === $def['type'] ? sanitize_textarea_field( (string) $value ) : sanitize_text_field( (string) $value );
			if ( 'checkbox' === $def['type'] ) {
				$value = $value ? '1' : '';
			} elseif ( 'select' === $def['type'] && ! in_array( $value, $def['options'], true ) ) {
				$value = '';
			}
			if ( '' !== $value ) {
				$order->update_meta_data( self::META . $def['key'], $value );
			}
		}
	}

	/**
	 * The answers of an order: label => text.
	 *
	 * @param \WC_Order $order Order.
	 * @return array<string,string>
	 */
	public static function answers( $order ): array {
		$out = array();
		if ( ! $order instanceof \WC_Order ) {
			return $out;
		}
		foreach ( self::definitions() as $def ) {
			$value = (string) $order->get_meta( self::META . $def['key'] );
			if ( '' !== $value ) {
				$out[ $def['label'] ] = 'checkbox' === $def['type'] ? __( 'Yes', 'aiolos-checkout-for-woocommerce' ) : $value;
			}
		}
		return $out;
	}

	/**
	 * Shown on the admin order screen (classic and HPOS).
	 *
	 * @param \WC_Order $order Order.
	 */
	public static function admin( $order ): void {
		foreach ( self::answers( $order ) as $label => $value ) {
			echo '<p><strong>' . esc_html( $label ) . ':</strong><br>' . nl2br( esc_html( $value ) ) . '</p>';
		}
	}

	/**
	 * Added to the order emails.
	 *
	 * @param array     $fields        Fields.
	 * @param bool      $sent_to_admin Whether the email goes to the shop.
	 * @param \WC_Order $order         Order.
	 * @return array
	 */
	public static function email( $fields, $sent_to_admin = false, $order = null ) {
		unset( $sent_to_admin );
		$fields = is_array( $fields ) ? $fields : array();
		if ( ! $order instanceof \WC_Order ) {
			return $fields;
		}
		$answers = self::answers( $order );
		// Keyed by the field's own key: labels in Greek or Cyrillic all give the same sanitized key.
		foreach ( self::definitions() as $def ) {
			if ( isset( $answers[ $def['label'] ] ) && '' !== (string) $order->get_meta( self::META . $def['key'] ) ) {
				$fields[ 'aiolos_field_' . $def['key'] ] = array(
					'label' => $def['label'],
					'value' => $answers[ $def['label'] ],
				);
			}
		}
		return $fields;
	}

	/**
	 * Shown under the customer's addresses (thank-you page, My Account).
	 *
	 * @param \WC_Order $order Order.
	 */
	public static function customer_view( $order ): void {
		$answers = self::answers( $order );
		if ( ! $answers ) {
			return;
		}
		echo '<section class="acw-order-fields"><dl>';
		foreach ( $answers as $label => $value ) {
			echo '<dt>' . esc_html( $label ) . '</dt><dd>' . nl2br( esc_html( $value ) ) . '</dd>';
		}
		echo '</dl></section>';
	}

	/**
	 * The editor: the saved fields plus two empty rows (no script needed).
	 *
	 * @param string $name  Input name.
	 * @param mixed  $value Saved fields.
	 */
	public static function render( string $name, $value ): void {
		$rows = self::sanitize( $value );
		$rows = array_pad( $rows, min( self::MAX, count( $rows ) + 2 ), array() );
		?>
		<table class="widefat striped acw-repeater acw-simple-fields">
			<thead>
				<tr>
					<th scope="col"><?php esc_html_e( 'Label', 'aiolos-checkout-for-woocommerce' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Type', 'aiolos-checkout-for-woocommerce' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Choices (one per line)', 'aiolos-checkout-for-woocommerce' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Required', 'aiolos-checkout-for-woocommerce' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Where', 'aiolos-checkout-for-woocommerce' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $rows as $index => $row ) : ?>
					<?php $base = $name . '[' . $index . ']'; ?>
					<tr>
						<td>
							<input type="hidden" name="<?php echo esc_attr( $base . '[key]' ); ?>" value="<?php echo esc_attr( (string) ( $row['key'] ?? '' ) ); ?>">
							<input type="text" class="regular-text" name="<?php echo esc_attr( $base . '[label]' ); ?>" value="<?php echo esc_attr( (string) ( $row['label'] ?? '' ) ); ?>" aria-label="<?php esc_attr_e( 'Label', 'aiolos-checkout-for-woocommerce' ); ?>">
						</td>
						<td>
							<select name="<?php echo esc_attr( $base . '[type]' ); ?>" aria-label="<?php esc_attr_e( 'Type', 'aiolos-checkout-for-woocommerce' ); ?>">
								<?php foreach ( self::types() as $type => $label ) : ?>
									<option value="<?php echo esc_attr( $type ); ?>" <?php selected( (string) ( $row['type'] ?? 'text' ), $type ); ?>><?php echo esc_html( $label ); ?></option>
								<?php endforeach; ?>
							</select>
						</td>
						<td><textarea rows="2" name="<?php echo esc_attr( $base . '[options]' ); ?>" aria-label="<?php esc_attr_e( 'Choices (one per line)', 'aiolos-checkout-for-woocommerce' ); ?>"><?php echo esc_textarea( implode( "\n", (array) ( $row['options'] ?? array() ) ) ); ?></textarea></td>
						<td>
							<input type="hidden" name="<?php echo esc_attr( $base . '[required]' ); ?>" value="no">
							<input type="checkbox" name="<?php echo esc_attr( $base . '[required]' ); ?>" value="yes" <?php checked( ! empty( $row['required'] ) ); ?> aria-label="<?php esc_attr_e( 'Required', 'aiolos-checkout-for-woocommerce' ); ?>">
						</td>
						<td>
							<select name="<?php echo esc_attr( $base . '[position]' ); ?>" aria-label="<?php esc_attr_e( 'Where', 'aiolos-checkout-for-woocommerce' ); ?>">
								<?php foreach ( self::positions() as $position => $label ) : ?>
									<option value="<?php echo esc_attr( $position ); ?>" <?php selected( (string) ( $row['position'] ?? 'details' ), $position ); ?>><?php echo esc_html( $label ); ?></option>
								<?php endforeach; ?>
							</select>
						</td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		<?php
	}

	/**
	 * Rows with a label; the key is made once from the label and kept, so saved answers stay
	 * attached when the label is edited.
	 *
	 * @param mixed $value Submitted or saved rows.
	 * @return array
	 */
	public static function sanitize( $value ): array {
		$out  = array();
		$keys = array();
		foreach ( is_array( $value ) ? $value : array() as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$label = isset( $row['label'] ) && is_string( $row['label'] ) ? trim( sanitize_text_field( $row['label'] ) ) : '';
			if ( '' === $label ) {
				continue;
			}
			$key = isset( $row['key'] ) && is_string( $row['key'] ) && '' !== $row['key'] ? sanitize_key( $row['key'] ) : sanitize_key( remove_accents( $label ) );
			$key = '' !== $key ? substr( $key, 0, 40 ) : 'field';
			$try = $key;
			$n   = 1;
			while ( in_array( $try, $keys, true ) ) {
				++$n;
				$try = $key . '_' . $n;
			}
			$keys[]  = $try;
			$type    = isset( $row['type'] ) && is_string( $row['type'] ) && isset( self::types()[ $row['type'] ] ) ? $row['type'] : 'text';
			$options = array();
			if ( isset( $row['options'] ) ) {
				$lines = is_array( $row['options'] ) ? $row['options'] : preg_split( '/\r\n|\r|\n/', is_string( $row['options'] ) ? $row['options'] : '' );
				foreach ( (array) $lines as $line ) {
					$line = is_string( $line ) ? trim( sanitize_text_field( $line ) ) : '';
					if ( '' !== $line && ! in_array( $line, $options, true ) ) {
						$options[] = $line;
					}
				}
			}
			if ( 'select' === $type && ! $options ) {
				$type = 'text';
			}
			$out[] = array(
				'key'      => $try,
				'label'    => $label,
				'type'     => $type,
				'options'  => $options,
				'required' => isset( $row['required'] ) && ( true === $row['required'] || 'yes' === $row['required'] ),
				'position' => isset( $row['position'] ) && is_string( $row['position'] ) && isset( self::positions()[ $row['position'] ] ) ? $row['position'] : 'details',
			);
			if ( count( $out ) >= self::MAX ) {
				break;
			}
		}
		return $out;
	}
}
