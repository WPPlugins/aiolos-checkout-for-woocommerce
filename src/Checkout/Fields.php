<?php
/**
 * The checkout field editor: show or hide, required or optional, label, placeholder and order of
 * WooCommerce's own checkout fields.
 *
 * @package AiolosCheckout
 */

namespace AiolosCheckout\Checkout;

use AiolosCheckout\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Applies the "Fields" settings through woocommerce_checkout_fields, so the page, WooCommerce's
 * validation and the saved order all see the same fields. Runs early (priority 20) so plugins that
 * adjust fields later (invoice, VAT, shipping plugins) keep the last word.
 */
final class Fields {

	public const OPTION_KEY = 'field_rules';

	/**
	 * Fields that can be relabelled and reordered but never hidden or made optional: WooCommerce
	 * needs them for the order email and for shipping and tax.
	 */
	private const LOCKED = array( 'billing_email', 'billing_country', 'shipping_country' );

	/**
	 * Hooks.
	 */
	public static function init(): void {
		add_filter( 'woocommerce_checkout_fields', array( self::class, 'apply' ), 20 );
		// The Checkout block reads address fields from the country locales instead.
		add_filter( 'woocommerce_get_country_locale_default', array( self::class, 'locale_default' ), 20 );
		add_filter( 'woocommerce_get_country_locale', array( self::class, 'locales' ), 20 );
	}

	/**
	 * Address field rules for the Checkout block, which has one set of address fields for both
	 * addresses: the shipping rule of a field wins, then the billing one.
	 *
	 * @return array<string,array> key (first_name, city…) => locale entries.
	 */
	private static function locale_rules(): array {
		// The classic checkout keeps billing and shipping apart (apply()); locales would join them.
		if ( ! PageMode::uses_block() ) {
			return array();
		}
		$rules = self::rules();
		$out   = array();
		foreach ( array( 'first_name', 'last_name', 'company', 'address_1', 'address_2', 'city', 'state', 'postcode', 'phone' ) as $key ) {
			$rule = $rules[ 'shipping_' . $key ] ?? ( $rules[ 'billing_' . $key ] ?? null );
			if ( ! is_array( $rule ) ) {
				continue;
			}
			$entry = array();
			if ( 'no' === ( $rule['show'] ?? 'yes' ) ) {
				$entry['hidden']   = true;
				$entry['required'] = false;
			} elseif ( in_array( $rule['required'] ?? 'default', array( 'yes', 'no' ), true ) ) {
				$entry['required'] = 'yes' === $rule['required'];
			}
			if ( '' !== (string) ( $rule['label'] ?? '' ) ) {
				$entry['label'] = (string) $rule['label'];
			}
			if ( isset( $rule['priority'] ) && '' !== (string) $rule['priority'] ) {
				$entry['priority'] = (int) $rule['priority'];
			}
			if ( $entry ) {
				$out[ $key ] = $entry;
			}
		}
		return $out;
	}

	/**
	 * Applies the address rules to the default locale.
	 *
	 * @param array $locale Default locale.
	 * @return array
	 */
	public static function locale_default( $locale ) {
		if ( ! is_array( $locale ) ) {
			return $locale;
		}
		foreach ( self::locale_rules() as $key => $entry ) {
			$locale[ $key ] = array_merge( (array) ( $locale[ $key ] ?? array() ), $entry );
		}
		return $locale;
	}

	/**
	 * And to every country's locale, so a country's own settings do not undo them.
	 *
	 * @param array $locales Locales by country.
	 * @return array
	 */
	public static function locales( $locales ) {
		if ( ! is_array( $locales ) ) {
			return $locales;
		}
		$rules = self::locale_rules();
		if ( ! $rules ) {
			return $locales;
		}
		foreach ( $locales as $country => $fields ) {
			foreach ( $rules as $key => $entry ) {
				$locales[ $country ][ $key ] = array_merge( (array) ( $fields[ $key ] ?? array() ), $entry );
			}
		}
		return $locales;
	}

	/**
	 * The editable fields: group => key => [label, priority] as WooCommerce has them.
	 *
	 * @return array<string,array<string,array{label:string,priority:int}>>
	 */
	public static function editable(): array {
		$address = function_exists( 'WC' ) && WC()->countries ? (array) WC()->countries->get_default_address_fields() : array();
		$info    = static function ( string $key ) use ( $address ): array {
			$text = (string) ( $address[ $key ]['label'] ?? '' );
			if ( '' === $text && 'address_2' === $key ) {
				$text = __( 'Apartment, suite, floor', 'aiolos-checkout-for-woocommerce' );
			}
			return array(
				'label'    => '' !== $text ? $text : $key,
				'priority' => (int) ( $address[ $key ]['priority'] ?? 0 ),
			);
		};
		$keys    = array( 'first_name', 'last_name', 'company', 'country', 'address_1', 'address_2', 'postcode', 'city', 'state' );

		$groups = array(
			'billing'  => array(),
			'shipping' => array(),
			'order'    => array(
				'order_comments' => array(
					'label'    => __( 'Order notes', 'aiolos-checkout-for-woocommerce' ),
					'priority' => 0,
				),
			),
		);
		foreach ( $keys as $key ) {
			$groups['billing'][ 'billing_' . $key ]   = $info( $key );
			$groups['shipping'][ 'shipping_' . $key ] = $info( $key );
		}
		$groups['billing']['billing_phone'] = array(
			'label'    => __( 'Phone', 'woocommerce' ), // phpcs:ignore WordPress.WP.I18n.TextDomainMismatch -- WooCommerce's own label.
			'priority' => 100,
		);
		$groups['billing']['billing_email'] = array(
			'label'    => __( 'Email address', 'woocommerce' ), // phpcs:ignore WordPress.WP.I18n.TextDomainMismatch -- WooCommerce's own label.
			'priority' => 110,
		);
		return $groups;
	}

	/**
	 * Group labels.
	 *
	 * @return array<string,string>
	 */
	public static function group_labels(): array {
		return array(
			'billing'  => __( 'Billing and contact', 'aiolos-checkout-for-woocommerce' ),
			'shipping' => __( 'Shipping address', 'aiolos-checkout-for-woocommerce' ),
			'order'    => __( 'Order', 'aiolos-checkout-for-woocommerce' ),
		);
	}

	/**
	 * Whether a field may be hidden or made optional.
	 *
	 * @param string $key Field key.
	 */
	public static function is_locked( string $key ): bool {
		return in_array( $key, self::LOCKED, true );
	}

	/**
	 * Saved rules: key => [show, required, label, placeholder, priority].
	 *
	 * @return array<string,array>
	 */
	public static function rules(): array {
		$rules = Settings::get( self::OPTION_KEY );
		return is_array( $rules ) ? $rules : array();
	}

	/**
	 * Applies the rules.
	 *
	 * @param array $fields Checkout fields by group.
	 * @return array
	 */
	public static function apply( $fields ) {
		if ( ! is_array( $fields ) ) {
			return $fields;
		}
		$rules = self::rules();
		if ( ! $rules ) {
			return $fields;
		}
		foreach ( $fields as $group => $group_fields ) {
			if ( ! is_array( $group_fields ) ) {
				continue;
			}
			foreach ( $group_fields as $key => $field ) {
				if ( ! isset( $rules[ $key ] ) || ! is_array( $field ) ) {
					continue;
				}
				$rule = $rules[ $key ];
				if ( 'no' === ( $rule['show'] ?? 'yes' ) && ! self::is_locked( $key ) ) {
					unset( $fields[ $group ][ $key ] );
					continue;
				}
				$required = (string) ( $rule['required'] ?? 'default' );
				if ( 'yes' === $required ) {
					$field['required'] = true;
				} elseif ( 'no' === $required && ! self::is_locked( $key ) ) {
					$field['required'] = false;
				}
				if ( '' !== (string) ( $rule['label'] ?? '' ) ) {
					$field['label'] = (string) $rule['label'];
					// WooCommerce hides some labels (address line 2) for screen readers only.
					$field['label_class'] = array_values( array_diff( (array) ( $field['label_class'] ?? array() ), array( 'screen-reader-text' ) ) );
				}
				if ( '' !== (string) ( $rule['placeholder'] ?? '' ) ) {
					$field['placeholder'] = (string) $rule['placeholder'];
				}
				if ( isset( $rule['priority'] ) && '' !== (string) $rule['priority'] ) {
					$field['priority'] = (int) $rule['priority'];
				}
				$fields[ $group ][ $key ] = $field;
			}
		}
		// WooCommerce sorts each group by priority after this filter.
		return $fields;
	}

	/**
	 * The editor (a "json" settings field).
	 *
	 * @param string $name  Input name.
	 * @param mixed  $value Saved rules.
	 */
	public static function render( string $name, $value ): void {
		$value = is_array( $value ) ? $value : array();
		echo '<p class="description acw-fields-editor__intro">' . esc_html__( 'Empty boxes keep WooCommerce\'s own text. Email and country are always shown and required: WooCommerce needs them for the order email, shipping and taxes. Some countries rename or require the state and postcode fields themselves.', 'aiolos-checkout-for-woocommerce' ) . '</p>';
		echo '<p class="description">' . esc_html__( 'If customers see WooCommerce\'s Checkout block instead of Aiolos Checkout, "Show" and "Required" apply there too (one setting for both addresses); the block keeps its own labels, placeholders and order.', 'aiolos-checkout-for-woocommerce' ) . '</p>';
		foreach ( self::editable() as $group => $keys ) {
			$labels = self::group_labels();
			?>
			<h3 class="acw-fields-editor__group"><?php echo esc_html( $labels[ $group ] ?? $group ); ?></h3>
			<table class="widefat striped acw-fields-editor">
				<thead>
					<tr>
						<th scope="col"><?php esc_html_e( 'Field', 'aiolos-checkout-for-woocommerce' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Show', 'aiolos-checkout-for-woocommerce' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Required', 'aiolos-checkout-for-woocommerce' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Label', 'aiolos-checkout-for-woocommerce' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Placeholder', 'aiolos-checkout-for-woocommerce' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Order', 'aiolos-checkout-for-woocommerce' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php
					foreach ( $keys as $key => $info ) :
						$label  = $info['label'];
						$rule   = (array) ( $value[ $key ] ?? array() );
						$base   = $name . '[' . $key . ']';
						$locked = self::is_locked( $key );
						?>
						<tr>
							<th scope="row"><?php echo esc_html( $label ); ?><br><code><?php echo esc_html( $key ); ?></code></th>
							<td>
								<?php if ( $locked ) : ?>
									<span class="dashicons dashicons-lock" title="<?php esc_attr_e( 'Always shown', 'aiolos-checkout-for-woocommerce' ); ?>"></span>
								<?php else : ?>
									<input type="hidden" name="<?php echo esc_attr( $base . '[show]' ); ?>" value="no">
									<input type="checkbox" name="<?php echo esc_attr( $base . '[show]' ); ?>" value="yes" <?php checked( 'no' !== ( $rule['show'] ?? 'yes' ) ); ?> aria-label="<?php echo esc_attr( sprintf( /* translators: %s: field name */ __( 'Show %s', 'aiolos-checkout-for-woocommerce' ), $label ) ); ?>">
								<?php endif; ?>
							</td>
							<td>
								<?php if ( $locked ) : ?>
									<?php esc_html_e( 'Required', 'aiolos-checkout-for-woocommerce' ); ?>
								<?php else : ?>
									<select name="<?php echo esc_attr( $base . '[required]' ); ?>">
										<option value="default" <?php selected( $rule['required'] ?? 'default', 'default' ); ?>><?php esc_html_e( 'As WooCommerce', 'aiolos-checkout-for-woocommerce' ); ?></option>
										<option value="yes" <?php selected( $rule['required'] ?? '', 'yes' ); ?>><?php esc_html_e( 'Required', 'aiolos-checkout-for-woocommerce' ); ?></option>
										<option value="no" <?php selected( $rule['required'] ?? '', 'no' ); ?>><?php esc_html_e( 'Optional', 'aiolos-checkout-for-woocommerce' ); ?></option>
									</select>
								<?php endif; ?>
							</td>
							<td><input type="text" class="regular-text" name="<?php echo esc_attr( $base . '[label]' ); ?>" value="<?php echo esc_attr( (string) ( $rule['label'] ?? '' ) ); ?>" placeholder="<?php echo esc_attr( $label ); ?>"></td>
							<td><input type="text" class="regular-text" name="<?php echo esc_attr( $base . '[placeholder]' ); ?>" value="<?php echo esc_attr( (string) ( $rule['placeholder'] ?? '' ) ); ?>"></td>
							<td><input type="number" class="small-text" step="1" min="0" max="999" name="<?php echo esc_attr( $base . '[priority]' ); ?>" value="<?php echo esc_attr( (string) ( $rule['priority'] ?? '' ) ); ?>" placeholder="<?php echo esc_attr( $info['priority'] ? (string) $info['priority'] : '' ); ?>"></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
			<?php
		}
	}

	/**
	 * Sanitizes the editor's values; rules that change nothing are not kept.
	 *
	 * @param mixed $value Submitted.
	 * @return array
	 */
	public static function sanitize( $value ): array {
		$value = is_array( $value ) ? $value : array();
		$clean = array();
		foreach ( self::editable() as $keys ) {
			foreach ( array_keys( $keys ) as $key ) {
				$row  = (array) ( $value[ $key ] ?? array() );
				$rule = array(
					'show'        => ( self::is_locked( $key ) || 'no' !== ( $row['show'] ?? 'yes' ) ) ? 'yes' : 'no',
					'required'    => self::is_locked( $key ) ? 'default' : ( in_array( $row['required'] ?? '', array( 'yes', 'no' ), true ) ? $row['required'] : 'default' ),
					'label'       => sanitize_text_field( $row['label'] ?? '' ),
					'placeholder' => sanitize_text_field( $row['placeholder'] ?? '' ),
					'priority'    => is_numeric( $row['priority'] ?? '' ) ? max( 0, min( 999, (int) $row['priority'] ) ) : '',
				);
				if ( 'yes' !== $rule['show'] || 'default' !== $rule['required'] || '' !== $rule['label'] || '' !== $rule['placeholder'] || '' !== $rule['priority'] ) {
					$clean[ $key ] = $rule;
				}
			}
		}
		return $clean;
	}
}
