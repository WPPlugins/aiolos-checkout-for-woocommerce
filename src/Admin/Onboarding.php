<?php
/**
 * The "Start here" screen and the notice after activation.
 *
 * @package AiolosCheckout
 */

namespace AiolosCheckout\Admin;

use AiolosCheckout\Checkout\Checkout;
use AiolosCheckout\Settings;
use AiolosCheckout\Tools\Log;
use AiolosCheckout\Tools\Preview;

defined( 'ABSPATH' ) || exit;

/**
 * Right after activation the shop manager lands once on "Start here": three checks (brand, test
 * mode, a preview with a product in the cart). A notice on the other admin screens says whether
 * customers already see the new checkout, until it is dismissed.
 */
final class Onboarding {

	public const TAB        = 'start';
	private const REDIRECT  = 'aiolos_activation_redirect';
	private const ACTIVATED = 'aiolos_activated';
	private const SEEN      = 'aiolos_activation_notice';

	/**
	 * Hooks (admin).
	 */
	public static function init(): void {
		add_action( 'admin_init', array( self::class, 'maybe_redirect' ), 1 );
		add_filter( 'aiolos_admin_tabs', array( self::class, 'tab' ), 1 );
		add_action( 'admin_notices', array( self::class, 'notice' ) );
		add_action( 'wp_ajax_aiolos_dismiss_activation', array( self::class, 'dismiss' ) );
		add_action( 'admin_post_aiolos_start_mode', array( self::class, 'set_mode' ) );
	}

	/**
	 * Activation hook: remember to open "Start here" on the next screen.
	 *
	 * @param bool $network_wide Network activation.
	 */
	public static function activate( $network_wide = false ): void {
		update_option( self::ACTIVATED, time(), false );
		// Not for a whole network, several plugins at once, or from the command line.
		if ( $network_wide || ( defined( 'WP_CLI' ) && WP_CLI ) || isset( $_GET['activate-multi'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only read to skip the redirect.
			return;
		}
		set_transient( self::REDIRECT, get_current_user_id(), MINUTE_IN_SECONDS );
	}

	/**
	 * Opens "Start here" once, for the shop manager who activated the plugin.
	 */
	public static function maybe_redirect(): void {
		$user = get_transient( self::REDIRECT );
		if ( false === $user ) {
			return;
		}
		if ( wp_doing_ajax() || wp_doing_cron() || is_network_admin() || ( defined( 'WP_CLI' ) && WP_CLI ) ) {
			return;
		}
		if ( get_current_user_id() !== (int) $user || ! current_user_can( Admin::CAPABILITY ) ) {
			return;
		}
		delete_transient( self::REDIRECT );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only read to skip the redirect.
		if ( isset( $_GET['activate-multi'] ) ) {
			return;
		}
		wp_safe_redirect( Admin::url( self::TAB ) );
		exit;
	}

	/**
	 * The "Start here" tab.
	 *
	 * @param array $tabs Tabs.
	 * @return array
	 */
	public static function tab( $tabs ) {
		$tabs              = is_array( $tabs ) ? $tabs : array();
		$tabs[ self::TAB ] = array(
			'label'    => __( 'Start here', 'aiolos-checkout-for-woocommerce' ),
			'callback' => array( self::class, 'render' ),
			'group'    => 'setup',
		);
		return $tabs;
	}

	/**
	 * Where the checkout stands: off, test (shop managers only) or live.
	 */
	public static function state(): string {
		if ( ! Settings::enabled( 'checkout_enabled' ) ) {
			return 'off';
		}
		return Settings::enabled( 'checkout_admins_only' ) ? 'test' : 'live';
	}

	/**
	 * A sentence about the state.
	 *
	 * @param string $state State.
	 */
	private static function state_text( string $state ): string {
		switch ( $state ) {
			case 'off':
				return __( 'The checkout is off: customers see WooCommerce\'s own checkout page.', 'aiolos-checkout-for-woocommerce' );
			case 'test':
				return __( 'Test mode: only you and other shop managers see the new checkout. Customers keep the old one until you go live.', 'aiolos-checkout-for-woocommerce' );
			default:
				return __( 'Live: customers see the new checkout.', 'aiolos-checkout-for-woocommerce' );
		}
	}

	/**
	 * WCAG contrast ratio of two colors (1–21).
	 *
	 * @param string $a Hex color.
	 * @param string $b Hex color.
	 */
	public static function contrast( string $a, string $b ): float {
		$luminance = static function ( string $hex ): float {
			$hex = ltrim( $hex, '#' );
			if ( 3 === strlen( $hex ) ) {
				$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
			}
			if ( ! preg_match( '/^[0-9a-f]{6}$/i', $hex ) ) {
				return 1.0;
			}
			$channel = static function ( string $part ): float {
				$c = hexdec( $part ) / 255;
				return $c <= 0.03928 ? $c / 12.92 : ( ( $c + 0.055 ) / 1.055 ) ** 2.4;
			};
			return 0.2126 * $channel( substr( $hex, 0, 2 ) ) + 0.7152 * $channel( substr( $hex, 2, 2 ) ) + 0.0722 * $channel( substr( $hex, 4, 2 ) );
		};
		$l1        = $luminance( $a );
		$l2        = $luminance( $b );
		return round( ( max( $l1, $l2 ) + 0.05 ) / ( min( $l1, $l2 ) + 0.05 ), 2 );
	}

	/**
	 * The screen.
	 */
	public static function render(): void {
		$state    = self::state();
		$primary  = (string) Settings::get( 'color_primary', '#2b4bff' );
		$text     = (string) Settings::get( 'color_button_text', '#ffffff' );
		$ratio    = self::contrast( $primary, $text );
		$has_logo = absint( Settings::get( 'logo_id' ) ) > 0;
		$mode_url = admin_url( 'admin-post.php' );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
		$failed = isset( $_GET['aiolos-preview-failed'] );
		?>
		<div class="acw-start" data-acw-start>
			<p class="acw-start__intro"><?php esc_html_e( 'Three checks and your new checkout is ready for customers.', 'aiolos-checkout-for-woocommerce' ); ?></p>
			<p class="acw-start__state acw-start__state--<?php echo esc_attr( $state ); ?>" data-acw-state="<?php echo esc_attr( $state ); ?>"><?php echo esc_html( self::state_text( $state ) ); ?></p>

			<ol class="acw-start__steps">
				<li class="acw-start__step">
					<span class="acw-start__num" aria-hidden="true">1</span>
					<div class="acw-start__body">
						<h3><?php esc_html_e( 'Your logo and colors', 'aiolos-checkout-for-woocommerce' ); ?></h3>
						<p><?php esc_html_e( 'The checkout has a header of its own: check that it shows your logo and that the buttons are in your brand color.', 'aiolos-checkout-for-woocommerce' ); ?></p>
						<div class="acw-start__brand">
							<span class="acw-start__logo"><?php echo wp_kses( Checkout::logo_html(), Checkout::logo_allowed_html() ); ?></span>
							<span class="acw-start__swatch" style="<?php echo esc_attr( 'background:' . $primary . ';color:' . $text ); ?>"><?php esc_html_e( 'Place order', 'aiolos-checkout-for-woocommerce' ); ?></span>
						</div>
						<?php if ( ! $has_logo ) : ?>
							<p class="description"><?php esc_html_e( 'No logo chosen yet: the site\'s logo, or its name, is used.', 'aiolos-checkout-for-woocommerce' ); ?></p>
						<?php endif; ?>
						<?php if ( $ratio < 4.5 ) : ?>
							<p class="acw-start__warn" data-acw-contrast>
								<?php
								echo esc_html(
									sprintf(
										/* translators: %s: contrast ratio, e.g. 2.1 */
										__( 'The button text is hard to read on the primary color (contrast %s:1, at least 4.5:1 is recommended). Choose a darker primary color or another button text color.', 'aiolos-checkout-for-woocommerce' ),
										number_format_i18n( $ratio, 1 )
									)
								);
								?>
							</p>
						<?php endif; ?>
						<p><a class="button" href="<?php echo esc_url( Admin::url( 'design' ) ); ?>"><?php esc_html_e( 'Open Design', 'aiolos-checkout-for-woocommerce' ); ?></a></p>
					</div>
				</li>

				<li class="acw-start__step">
					<span class="acw-start__num" aria-hidden="true">2</span>
					<div class="acw-start__body">
						<h3><?php esc_html_e( 'Test mode', 'aiolos-checkout-for-woocommerce' ); ?></h3>
						<p><?php esc_html_e( 'In test mode only logged-in shop managers see the new checkout, so you can try it on the live shop (place a test order, check the emails) while customers keep the old one. Go live when you are happy.', 'aiolos-checkout-for-woocommerce' ); ?></p>
						<form method="post" action="<?php echo esc_url( $mode_url ); ?>" class="acw-start__mode">
							<input type="hidden" name="action" value="aiolos_start_mode">
							<input type="hidden" name="_wpnonce" value="<?php echo esc_attr( wp_create_nonce( 'aiolos_start_mode' ) ); ?>">
							<?php if ( 'off' === $state ) : ?>
								<button type="submit" name="mode" value="test" class="button button-primary"><?php esc_html_e( 'Turn the checkout on in test mode', 'aiolos-checkout-for-woocommerce' ); ?></button>
							<?php elseif ( 'test' === $state ) : ?>
								<button type="submit" name="mode" value="live" class="button button-primary"><?php esc_html_e( 'Go live for customers', 'aiolos-checkout-for-woocommerce' ); ?></button>
							<?php else : ?>
								<button type="submit" name="mode" value="test" class="button"><?php esc_html_e( 'Back to test mode', 'aiolos-checkout-for-woocommerce' ); ?></button>
							<?php endif; ?>
						</form>
						<p class="description"><?php esc_html_e( 'On the shop, the admin bar\'s "Aiolos Checkout: View without it" shows you the shop without the plugin, for comparison; customers are not affected.', 'aiolos-checkout-for-woocommerce' ); ?></p>
					</div>
				</li>

				<li class="acw-start__step">
					<span class="acw-start__num" aria-hidden="true">3</span>
					<div class="acw-start__body">
						<h3><?php esc_html_e( 'See it', 'aiolos-checkout-for-woocommerce' ); ?></h3>
						<p><?php esc_html_e( 'Opens the checkout in a new tab. If your cart is empty, a product from your shop is put in it first.', 'aiolos-checkout-for-woocommerce' ); ?></p>
						<?php if ( $failed ) : ?>
							<p class="acw-start__warn"><?php esc_html_e( 'No product could be put in the cart: publish a product that is in stock and has a price, or add one to your cart yourself.', 'aiolos-checkout-for-woocommerce' ); ?></p>
						<?php endif; ?>
						<?php if ( 'off' === $state ) : ?>
							<p class="description"><?php esc_html_e( 'The checkout is off, so this shows WooCommerce\'s own checkout.', 'aiolos-checkout-for-woocommerce' ); ?></p>
						<?php endif; ?>
						<p><a class="button button-primary" href="<?php echo esc_url( Preview::url() ); ?>" target="_blank" rel="noopener" data-acw-preview-link><?php esc_html_e( 'Preview checkout', 'aiolos-checkout-for-woocommerce' ); ?></a></p>
					</div>
				</li>
			</ol>

			<p class="acw-start__more">
				<?php esc_html_e( 'More:', 'aiolos-checkout-for-woocommerce' ); ?>
				<a href="<?php echo esc_url( Admin::url( 'checkout' ) ); ?>"><?php esc_html_e( 'Checkout options', 'aiolos-checkout-for-woocommerce' ); ?></a> ·
				<a href="<?php echo esc_url( Admin::url( 'side_cart' ) ); ?>"><?php esc_html_e( 'Side cart', 'aiolos-checkout-for-woocommerce' ); ?></a> ·
				<a href="<?php echo esc_url( Admin::url( 'tools' ) ); ?>"><?php esc_html_e( 'Tools', 'aiolos-checkout-for-woocommerce' ); ?></a>
			</p>
		</div>
		<?php
	}

	/**
	 * The buttons of step 2.
	 */
	public static function set_mode(): void {
		if ( ! current_user_can( Admin::CAPABILITY ) ) {
			wp_die( esc_html__( 'You are not allowed to change these settings.', 'aiolos-checkout-for-woocommerce' ), 403 );
		}
		check_admin_referer( 'aiolos_start_mode' );
		$mode = isset( $_POST['mode'] ) && is_string( $_POST['mode'] ) ? sanitize_key( wp_unslash( $_POST['mode'] ) ) : '';
		if ( in_array( $mode, array( 'test', 'live' ), true ) ) {
			$stored                         = Settings::stored();
			$stored['checkout_enabled']     = 'yes';
			$stored['checkout_admins_only'] = 'test' === $mode ? 'yes' : 'no';
			update_option( Settings::OPTION, $stored, true );
			Settings::flush();
			/** This action is documented in src/Admin/Admin.php */
			do_action( 'aiolos_settings_saved', 'general' );
			Log::info( 'test' === $mode ? 'Checkout set to test mode.' : 'Checkout set live.' );
		}
		wp_safe_redirect( add_query_arg( 'aiolos-saved', '1', Admin::url( self::TAB ) ) );
		exit;
	}

	/**
	 * Whether the notice after activation is due for this user.
	 */
	private static function notice_due(): bool {
		$activated = (int) get_option( self::ACTIVATED, 0 );
		if ( $activated <= 0 || $activated < time() - 30 * DAY_IN_SECONDS || ! current_user_can( Admin::CAPABILITY ) ) {
			return false;
		}
		return (int) get_user_meta( get_current_user_id(), self::SEEN, true ) < $activated;
	}

	/**
	 * The notice after activation: live, test mode or off.
	 */
	public static function notice(): void {
		if ( ! self::notice_due() ) {
			return;
		}
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- navigation only.
		$tab = isset( $_GET['tab'] ) && is_string( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : '';
		// "Start here" says the same at the top.
		if ( $screen && 'toplevel_page_' . Admin::PAGE === $screen->id && self::TAB === $tab ) {
			return;
		}
		$state = self::state();
		$class = 'live' === $state ? 'notice-success' : 'notice-info';
		?>
		<div class="notice <?php echo esc_attr( $class ); ?> is-dismissible acw-activation-notice" data-acw-activation data-nonce="<?php echo esc_attr( wp_create_nonce( 'aiolos_dismiss_activation' ) ); ?>">
			<p><strong><?php esc_html_e( 'Aiolos Checkout is active.', 'aiolos-checkout-for-woocommerce' ); ?></strong> <?php echo esc_html( self::state_text( $state ) ); ?></p>
			<p><a class="button button-primary" href="<?php echo esc_url( Admin::url( self::TAB ) ); ?>"><?php esc_html_e( 'Start here', 'aiolos-checkout-for-woocommerce' ); ?></a></p>
		</div>
		<?php
		// Dismissing (the × of the notice) is remembered for this user.
		$script = '(function(){var n=document.querySelector("[data-acw-activation]");if(!n){return;}n.addEventListener("click",function(e){if(!e.target.closest(".notice-dismiss")){return;}var d=new FormData();d.append("action","aiolos_dismiss_activation");d.append("_wpnonce",n.getAttribute("data-nonce"));fetch(' . wp_json_encode( admin_url( 'admin-ajax.php' ) ) . ',{method:"POST",credentials:"same-origin",body:d});});})();';
		wp_print_inline_script_tag( $script );
	}

	/**
	 * Dismisses the notice for this user.
	 */
	public static function dismiss(): void {
		check_ajax_referer( 'aiolos_dismiss_activation' );
		if ( ! current_user_can( Admin::CAPABILITY ) ) {
			wp_send_json_error( null, 403 );
		}
		update_user_meta( get_current_user_id(), self::SEEN, time() );
		wp_send_json_success();
	}
}
