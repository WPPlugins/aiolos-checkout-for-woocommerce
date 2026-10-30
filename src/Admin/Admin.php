<?php
/**
 * The settings screen.
 *
 * @package AiolosCheckout
 */

namespace AiolosCheckout\Admin;

use AiolosCheckout\Plugin;
use AiolosCheckout\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Aiolos Checkout > tabs from the settings schema; the Pro add-on adds its tabs (License,
 * Rewards…) through `aiolos_settings_fields` and `aiolos_admin_tabs`.
 */
final class Admin {

	public const PAGE       = 'aiolos-checkout';
	public const CAPABILITY = 'manage_woocommerce';

	/**
	 * Hooks.
	 */
	public static function init(): void {
		add_action( 'admin_menu', array( self::class, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( self::class, 'enqueue' ) );
		add_action( 'admin_post_aiolos_save_settings', array( self::class, 'save' ) );
		add_action( 'admin_post_aiolos_use_classic_checkout', array( self::class, 'use_classic_checkout' ) );
		add_action( 'admin_notices', array( self::class, 'notices' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( AIOLOS_CHECKOUT_FILE ), array( self::class, 'action_links' ) );
		add_filter( 'admin_footer_text', array( self::class, 'footer_credit' ) );
	}

	/**
	 * "Aiolos Checkout by AiolosWeb" at the bottom of this screen (admin only).
	 *
	 * @param string $text Footer text.
	 */
	public static function footer_credit( $text ) {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || 'toplevel_page_' . self::PAGE !== $screen->id ) {
			return $text;
		}
		return sprintf(
			/* translators: %s: link to AiolosWeb */
			esc_html__( 'Aiolos Checkout by %s', 'aiolos-checkout-for-woocommerce' ),
			'<a href="https://aiolosweb.com" target="_blank" rel="noopener">AiolosWeb</a>'
		);
	}

	/**
	 * URL of the screen.
	 *
	 * @param string $tab Tab.
	 */
	public static function url( string $tab = '' ): string {
		return admin_url( 'admin.php?page=' . self::PAGE . ( '' !== $tab ? '&tab=' . rawurlencode( $tab ) : '' ) );
	}

	/**
	 * Menu entry.
	 */
	public static function menu(): void {
		add_menu_page(
			__( 'Aiolos Checkout', 'aiolos-checkout-for-woocommerce' ),
			__( 'Aiolos Checkout', 'aiolos-checkout-for-woocommerce' ),
			self::CAPABILITY,
			self::PAGE,
			array( self::class, 'render' ),
			'data:image/svg+xml;base64,' . base64_encode( '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><path fill="#a7aaad" d="M6 7h12l-1 13H7L6 7Zm3 0V6a3 3 0 0 1 6 0v1h-2V6a1 1 0 0 0-2 0v1H9Z"/></svg>' ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
			56
		);
	}

	/**
	 * Settings link on the Plugins screen.
	 *
	 * @param array $links Links.
	 */
	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( self::url() ) . '">' . esc_html__( 'Settings', 'aiolos-checkout-for-woocommerce' ) . '</a>' );
		return $links;
	}

	/**
	 * The tabs: key => [ label, callback or null for schema tabs ].
	 *
	 * @return array
	 */
	public static function tabs(): array {
		$tabs = array();
		foreach ( Settings::fields() as $key => $tab ) {
			$tabs[ $key ] = array(
				'label'    => (string) ( $tab['label'] ?? $key ),
				'callback' => null,
			);
		}

		// Without Pro: what it adds, as tabs that describe it (the Pro tabs take their place once it is active).
		if ( ! defined( 'ACWP_VERSION' ) ) {
			foreach ( self::pro_features() as $key => $feature ) {
				if ( ! isset( $tabs[ $key ] ) ) {
					$tabs[ $key ] = array(
						'label'    => $feature['label'],
						'callback' => static function () use ( $feature ) {
							self::render_pro_feature( $feature );
						},
						'pro'      => true,
					);
				}
			}
		}

		/**
		 * Filters the tabs of the settings screen. A tab with a callback prints its own content.
		 *
		 * @since 1.0.0
		 *
		 * @param array $tabs key => [ 'label' => string, 'callback' => callable|null ].
		 */
		return (array) apply_filters( 'aiolos_admin_tabs', $tabs );
	}

	/**
	 * The current tab.
	 */
	private static function current_tab(): string {
		$tabs = self::tabs();
		$tab  = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- navigation only.
		return isset( $tabs[ $tab ] ) ? $tab : (string) key( $tabs );
	}

	/**
	 * Admin assets, on this screen only.
	 *
	 * @param string $hook Screen hook.
	 */
	public static function enqueue( $hook ): void {
		if ( 'toplevel_page_' . self::PAGE !== $hook ) {
			return;
		}
		wp_enqueue_media();
		wp_enqueue_style( 'wp-color-picker' );
		wp_enqueue_style( 'aiolos-admin', Plugin::asset( 'css/admin.css' ), array(), Plugin::asset_version( 'css/admin.css' ) );
		wp_enqueue_script( 'aiolos-admin', Plugin::asset( 'js/admin.js' ), array( 'jquery', 'wp-color-picker' ), Plugin::asset_version( 'js/admin.js' ), true );
		wp_localize_script(
			'aiolos-admin',
			'aiolosAdmin',
			array(
				'chooseLogo' => __( 'Choose a logo', 'aiolos-checkout-for-woocommerce' ),
				'useImage'   => __( 'Use this image', 'aiolos-checkout-for-woocommerce' ),
				// The fallback without a chosen logo: the site's logo or name.
				'siteLogo'   => wp_kses( \AiolosCheckout\Checkout\Checkout::logo_html( false ), \AiolosCheckout\Checkout\Checkout::logo_allowed_html() ),
				'ajaxUrl'    => admin_url( 'admin-ajax.php' ),
			)
		);
	}

	/**
	 * The screen.
	 */
	public static function render(): void {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'You are not allowed to change these settings.', 'aiolos-checkout-for-woocommerce' ) );
		}
		$tabs    = self::tabs();
		$current = self::current_tab();
		$schema  = Settings::fields();
		$on      = Settings::enabled( 'checkout_enabled' );
		?>
		<div class="wrap acw-admin">
			<header class="acw-admin__header">
				<span class="acw-admin__mark" aria-hidden="true"></span>
				<div class="acw-admin__brand">
					<h1 class="acw-admin__title"><?php echo esc_html( defined( 'ACWP_VERSION' ) ? __( 'Aiolos Checkout Pro', 'aiolos-checkout-for-woocommerce' ) : __( 'Aiolos Checkout', 'aiolos-checkout-for-woocommerce' ) ); ?></h1>
					<span class="acw-admin__version"><?php echo esc_html( 'v' . ( defined( 'ACWP_VERSION' ) ? ACWP_VERSION : AIOLOS_CHECKOUT_VERSION ) ); ?></span>
				</div>
				<span class="acw-admin__status<?php echo $on ? ' is-on' : ''; ?>"><?php echo esc_html( $on ? __( 'Checkout is live', 'aiolos-checkout-for-woocommerce' ) : __( 'Checkout is off', 'aiolos-checkout-for-woocommerce' ) ); ?></span>
				<div class="acw-admin__actions">
					<a class="acw-admin__btn" href="<?php echo esc_url( wc_get_checkout_url() ); ?>" target="_blank" rel="noopener"><span class="dashicons dashicons-external" aria-hidden="true"></span><?php esc_html_e( 'View checkout', 'aiolos-checkout-for-woocommerce' ); ?></a>
					<?php if ( ! defined( 'ACWP_VERSION' ) ) : ?>
						<a class="acw-admin__btn acw-admin__btn--pro acw-admin__pro" href="<?php echo esc_url( 'https://aiolosweb.com/aiolos-checkout-pro/' ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Get Pro', 'aiolos-checkout-for-woocommerce' ); ?></a>
					<?php endif; ?>
				</div>
			</header>
			<hr class="wp-header-end">

			<?php if ( isset( $_GET['aiolos-saved'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only. ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Settings saved.', 'aiolos-checkout-for-woocommerce' ); ?></p></div>
			<?php endif; ?>

			<div class="acw-admin__layout">
				<nav class="acw-admin__nav acw-admin__tabs" aria-label="<?php esc_attr_e( 'Settings sections', 'aiolos-checkout-for-woocommerce' ); ?>">
					<?php foreach ( self::groups( $tabs ) as $group ) : ?>
						<p class="acw-admin__group"><?php echo esc_html( $group['label'] ); ?></p>
						<?php foreach ( $group['tabs'] as $key ) : ?>
							<a href="<?php echo esc_url( self::url( $key ) ); ?>" class="acw-admin__link nav-tab<?php echo $key === $current ? ' nav-tab-active is-active' : ''; ?>"<?php echo $key === $current ? ' aria-current="page"' : ''; ?>>
								<span class="dashicons <?php echo esc_attr( self::icon( $key ) ); ?>" aria-hidden="true"></span>
								<?php echo esc_html( $tabs[ $key ]['label'] ); ?>
								<?php if ( ! empty( $tabs[ $key ]['pro'] ) ) : ?>
									<span class="acw-admin__badge"><?php esc_html_e( 'PRO', 'aiolos-checkout-for-woocommerce' ); ?></span>
								<?php endif; ?>
							</a>
						<?php endforeach; ?>
					<?php endforeach; ?>
				</nav>

				<div class="acw-admin__main">
					<div class="acw-admin__heading">
						<span class="dashicons <?php echo esc_attr( self::icon( $current ) ); ?>" aria-hidden="true"></span>
						<h2><?php echo esc_html( (string) ( $tabs[ $current ]['label'] ?? '' ) ); ?></h2>
					</div>
					<?php if ( ! empty( $tabs[ $current ]['callback'] ) && is_callable( $tabs[ $current ]['callback'] ) ) : ?>
						<div class="acw-admin__panel acw-card"><?php call_user_func( $tabs[ $current ]['callback'] ); ?></div>
					<?php elseif ( isset( $schema[ $current ] ) ) : ?>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="acw-admin__panel<?php echo 'design' === $current ? ' acw-admin__panel--design' : ''; ?>" data-acw-settings>
							<input type="hidden" name="action" value="aiolos_save_settings">
							<input type="hidden" name="tab" value="<?php echo esc_attr( $current ); ?>">
							<?php wp_nonce_field( 'aiolos_save_settings_' . $current ); ?>
							<?php
							if ( 'design' === $current ) {
								self::render_preview();
							}
							?>
							<?php foreach ( (array) ( $schema[ $current ]['sections'] ?? array() ) as $section ) : ?>
								<section class="acw-admin__section acw-card">
									<header class="acw-card__head">
										<h3><?php echo esc_html( (string) ( $section['label'] ?? '' ) ); ?></h3>
										<?php if ( ! empty( $section['description'] ) ) : ?>
											<p class="description"><?php echo esc_html( (string) $section['description'] ); ?></p>
										<?php endif; ?>
									</header>
									<div class="acw-rows">
										<?php foreach ( (array) ( $section['fields'] ?? array() ) as $key => $field ) : ?>
											<?php if ( ! empty( $field['wide'] ) ) : ?>
												<div class="acw-row acw-row--wide acw-admin__wide"><?php self::render_field( (string) $key, (array) $field ); ?></div>
												<?php
												continue;
											endif;
											?>
											<div class="acw-row<?php echo 'toggle' === ( $field['type'] ?? '' ) ? ' acw-row--toggle' : ''; ?>">
												<div class="acw-row__label"><label for="acw-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( (string) ( $field['label'] ?? $key ) ); ?></label></div>
												<div class="acw-row__control"><?php self::render_field( (string) $key, (array) $field ); ?></div>
											</div>
										<?php endforeach; ?>
									</div>
								</section>
							<?php endforeach; ?>
							<div class="acw-savebar" data-acw-savebar>
								<span class="acw-savebar__note" data-acw-dirty-note hidden><?php esc_html_e( 'You have unsaved changes', 'aiolos-checkout-for-woocommerce' ); ?></span>
								<?php submit_button( __( 'Save changes', 'aiolos-checkout-for-woocommerce' ), 'primary acw-savebar__button', 'submit', false ); ?>
							</div>
						</form>
					<?php endif; ?>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * What Aiolos Checkout Pro adds, by the tab it gets.
	 *
	 * @return array<string,array{label:string,title:string,text:string,points:string[]}>
	 */
	private static function pro_features(): array {
		return array(
			'invoices'      => array(
				'label'  => __( 'Invoices', 'aiolos-checkout-for-woocommerce' ),
				'title'  => __( 'Invoices with tax number checks', 'aiolos-checkout-for-woocommerce' ),
				'text'   => __( 'An "I need an invoice" choice, with the tax number named as each country names it and confirmed by its register.', 'aiolos-checkout-for-woocommerce' ),
				'points' => array(
					__( 'VIES for the EU, AADE for Greece, HMRC, the UID and Brønnøysund registers', 'aiolos-checkout-for-woocommerce' ),
					__( 'Company name and registered office filled in from the register', 'aiolos-checkout-for-woocommerce' ),
					__( 'Optional EU reverse charge', 'aiolos-checkout-for-woocommerce' ),
				),
			),
			'rules'         => array(
				'label'  => __( 'Payment & shipping', 'aiolos-checkout-for-woocommerce' ),
				'title'  => __( 'Payment and shipping rules', 'aiolos-checkout-for-woocommerce' ),
				'text'   => __( 'A fee or a discount per payment method, and methods hidden by cart value, country, shipping method or category.', 'aiolos-checkout-for-woocommerce' ),
				'points' => array(
					__( 'Cash on delivery fee, bank transfer discount', 'aiolos-checkout-for-woocommerce' ),
					__( 'Hide payment or shipping methods by rule', 'aiolos-checkout-for-woocommerce' ),
				),
			),
			'delivery'      => array(
				'label'  => __( 'Delivery date', 'aiolos-checkout-for-woocommerce' ),
				'title'  => __( 'Delivery date and time slots', 'aiolos-checkout-for-woocommerce' ),
				'text'   => __( 'Customers pick a day and a time slot under the shipping methods.', 'aiolos-checkout-for-woocommerce' ),
				'points' => array(
					__( 'Preparation days, cut-off time and closed dates', 'aiolos-checkout-for-woocommerce' ),
					__( 'A limit of orders per day or slot', 'aiolos-checkout-for-woocommerce' ),
				),
			),
			'bumps'         => array(
				'label'  => __( 'Order bumps', 'aiolos-checkout-for-woocommerce' ),
				'title'  => __( 'Order bumps', 'aiolos-checkout-for-woocommerce' ),
				'text'   => __( 'One-click offers before payment, at a special price, shown only when the cart matches.', 'aiolos-checkout-for-woocommerce' ),
				'points' => array(
					__( 'Conditions by product, category and cart value', 'aiolos-checkout-for-woocommerce' ),
					__( 'Their revenue in the checkout analytics', 'aiolos-checkout-for-woocommerce' ),
				),
			),
			'post_purchase' => array(
				'label'  => __( 'After purchase', 'aiolos-checkout-for-woocommerce' ),
				'title'  => __( 'Offers after the order', 'aiolos-checkout-for-woocommerce' ),
				'text'   => __( 'One click on the thank-you page adds a product at a special price.', 'aiolos-checkout-for-woocommerce' ),
				'points' => array(
					__( 'Into the same order with cash on delivery or bank transfer', 'aiolos-checkout-for-woocommerce' ),
					__( 'A linked order to pay with other methods', 'aiolos-checkout-for-woocommerce' ),
				),
			),
			'recovery'      => array(
				'label'  => __( 'Cart recovery', 'aiolos-checkout-for-woocommerce' ),
				'title'  => __( 'Cart recovery', 'aiolos-checkout-for-woocommerce' ),
				'text'   => __( 'Reminder emails with a link that puts the cart back, with consent and unsubscribe.', 'aiolos-checkout-for-woocommerce' ),
				'points' => array(
					__( 'Up to three emails and a single-use discount code', 'aiolos-checkout-for-woocommerce' ),
					__( 'A "Save your cart" window and one SMS or WhatsApp reminder', 'aiolos-checkout-for-woocommerce' ),
				),
			),
			'analytics'     => array(
				'label'  => __( 'Analytics', 'aiolos-checkout-for-woocommerce' ),
				'title'  => __( 'Checkout analytics', 'aiolos-checkout-for-woocommerce' ),
				'text'   => __( 'Where customers drop off, and what bumps, reminders and offers bring in.', 'aiolos-checkout-for-woocommerce' ),
				'points' => array(),
			),
		);
	}

	/**
	 * A Pro feature's tab without Pro: what it does, and where to get it.
	 *
	 * @param array $feature Feature.
	 */
	private static function render_pro_feature( array $feature ): void {
		$url = add_query_arg(
			array(
				'utm_source'   => 'aiolos-checkout',
				'utm_medium'   => 'settings',
				'utm_campaign' => 'pro-tab',
			),
			'https://aiolosweb.com/aiolos-checkout-pro/'
		);
		echo '<div class="acw-pro-feature">';
		echo '<span class="acw-admin__badge">' . esc_html__( 'PRO', 'aiolos-checkout-for-woocommerce' ) . '</span>';
		echo '<h3>' . esc_html( $feature['title'] ) . '</h3>';
		echo '<p>' . esc_html( $feature['text'] ) . '</p>';
		if ( $feature['points'] ) {
			echo '<ul>';
			foreach ( $feature['points'] as $point ) {
				echo '<li>' . esc_html( $point ) . '</li>';
			}
			echo '</ul>';
		}
		echo '<p class="acw-pro-feature__note">' . esc_html__( 'Part of Aiolos Checkout Pro, a separate plugin installed next to this one.', 'aiolos-checkout-for-woocommerce' ) . '</p>';
		echo '<a class="button button-primary" href="' . esc_url( $url ) . '" target="_blank" rel="noopener">' . esc_html__( 'See Aiolos Checkout Pro', 'aiolos-checkout-for-woocommerce' ) . '</a>';
		echo '</div>';
	}

	/**
	 * The navigation groups, in order; tabs not listed (from other add-ons) go under "More".
	 *
	 * @param array $tabs Tabs.
	 * @return array<int,array{label:string,tabs:string[]}>
	 */
	private static function groups( array $tabs ): array {
		$groups = array(
			'setup'    => array( __( 'Setup', 'aiolos-checkout-for-woocommerce' ), array( 'general', 'design', 'license' ) ),
			'checkout' => array( __( 'Checkout', 'aiolos-checkout-for-woocommerce' ), array( 'checkout', 'fields', 'address', 'rules', 'delivery', 'invoices', 'badges', 'thankyou' ) ),
			'sales'    => array( __( 'Sell more', 'aiolos-checkout-for-woocommerce' ), array( 'side_cart', 'rewards', 'upsells', 'bumps', 'post_purchase' ) ),
			'recovery' => array( __( 'Cart recovery', 'aiolos-checkout-for-woocommerce' ), array( 'recovery', 'carts' ) ),
			'reports'  => array( __( 'Reports', 'aiolos-checkout-for-woocommerce' ), array( 'analytics' ) ),
		);

		/**
		 * Filters the groups of the settings navigation.
		 *
		 * @since 1.4.0
		 *
		 * @param array $groups key => [ label, tab keys ].
		 */
		$groups = (array) apply_filters( 'aiolos_admin_groups', $groups );
		$placed = array();
		$out    = array();
		foreach ( $groups as $group ) {
			$keys = array_values( array_filter( (array) ( $group[1] ?? array() ), static fn( $key ) => isset( $tabs[ $key ] ) ) );
			if ( $keys ) {
				$out[]  = array(
					'label' => (string) $group[0],
					'tabs'  => $keys,
				);
				$placed = array_merge( $placed, $keys );
			}
		}
		$rest = array_values( array_diff( array_keys( $tabs ), $placed ) );
		if ( $rest ) {
			$out[] = array(
				'label' => __( 'More', 'aiolos-checkout-for-woocommerce' ),
				'tabs'  => $rest,
			);
		}
		return $out;
	}

	/**
	 * A Dashicons class for a tab.
	 *
	 * @param string $tab Tab key.
	 */
	private static function icon( string $tab ): string {
		$icons = array(
			'general'       => 'dashicons-admin-settings',
			'design'        => 'dashicons-art',
			'license'       => 'dashicons-admin-network',
			'checkout'      => 'dashicons-cart',
			'fields'        => 'dashicons-list-view',
			'address'       => 'dashicons-location',
			'rules'         => 'dashicons-randomize',
			'delivery'      => 'dashicons-calendar-alt',
			'invoices'      => 'dashicons-media-text',
			'badges'        => 'dashicons-shield',
			'thankyou'      => 'dashicons-heart',
			'side_cart'     => 'dashicons-archive',
			'rewards'       => 'dashicons-awards',
			'upsells'       => 'dashicons-lightbulb',
			'bumps'         => 'dashicons-plus-alt',
			'post_purchase' => 'dashicons-tag',
			'recovery'      => 'dashicons-email-alt',
			'carts'         => 'dashicons-backup',
			'analytics'     => 'dashicons-chart-bar',
		);
		return $icons[ $tab ] ?? 'dashicons-admin-generic';
	}

	/**
	 * A small checkout drawn with the Design settings, redrawn as they change (admin.js).
	 */
	private static function render_preview(): void {
		$money = static function ( float $amount ): string {
			return wp_strip_all_tags( wc_price( $amount ) );
		};
		?>
		<aside class="acw-preview" data-acw-preview aria-label="<?php esc_attr_e( 'Preview', 'aiolos-checkout-for-woocommerce' ); ?>" style="<?php echo esc_attr( str_replace( array( ':root{', '}' ), '', \AiolosCheckout\Checkout\Checkout::css_variables() ) ); ?>">
			<p class="acw-preview__label"><?php esc_html_e( 'Preview', 'aiolos-checkout-for-woocommerce' ); ?></p>
			<div class="acw-preview__page<?php echo 'center' === Settings::get( 'logo_align' ) ? ' is-center' : ''; ?>">
				<div class="acw-preview__header">
					<span class="acw-preview__logo" data-acw-preview-logo><?php echo wp_kses( \AiolosCheckout\Checkout\Checkout::logo_html(), \AiolosCheckout\Checkout\Checkout::logo_allowed_html() ); ?></span>
				</div>
				<div class="acw-preview__body">
					<div class="acw-preview__field"><span><?php esc_html_e( 'Email address', 'aiolos-checkout-for-woocommerce' ); ?></span>maria@example.com</div>
					<div class="acw-preview__option"><i></i><?php esc_html_e( 'Courier', 'aiolos-checkout-for-woocommerce' ); ?><b><?php echo esc_html( $money( 3.5 ) ); ?></b></div>
					<p class="acw-preview__muted"><?php esc_html_e( 'Delivered in 1–3 working days.', 'aiolos-checkout-for-woocommerce' ); ?></p>
					<div class="acw-preview__summary">
						<div><?php esc_html_e( 'Subtotal', 'aiolos-checkout-for-woocommerce' ); ?><b><?php echo esc_html( $money( 64 ) ); ?></b></div>
						<div class="acw-preview__save"><?php esc_html_e( 'Free shipping', 'aiolos-checkout-for-woocommerce' ); ?><b>✓</b></div>
						<div class="acw-preview__total"><?php esc_html_e( 'Total', 'aiolos-checkout-for-woocommerce' ); ?><b><?php echo esc_html( $money( 64 ) ); ?></b></div>
					</div>
					<span class="acw-preview__button"><?php esc_html_e( 'Place order', 'aiolos-checkout-for-woocommerce' ); ?></span>
				</div>
			</div>
			<?php
			/**
			 * Fires under the Design preview (Pro adds its styles here).
			 */
			do_action( 'aiolos_design_preview_after' );
			?>
		</aside>
		<?php
	}

	/**
	 * One field.
	 *
	 * @param string $key   Key.
	 * @param array  $field Field.
	 */
	private static function render_field( string $key, array $field ): void {
		$value = Settings::get( $key );
		$name  = 'acw[' . $key . ']';
		$id    = 'acw-' . $key;
		$type  = $field['type'] ?? 'text';

		switch ( $type ) {
			case 'toggle':
				?>
				<label class="acw-toggle">
					<input type="hidden" name="<?php echo esc_attr( $name ); ?>" value="no">
					<input type="checkbox" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $name ); ?>" value="yes" <?php checked( 'yes', $value ); ?>>
					<span class="acw-toggle__track" aria-hidden="true"></span>
				</label>
				<?php
				break;
			case 'color':
				?>
				<input type="text" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( (string) $value ); ?>" class="acw-color" data-default-color="<?php echo esc_attr( (string) ( $field['default'] ?? '' ) ); ?>">
				<?php
				break;
			case 'number':
				?>
				<input type="number" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( (string) $value ); ?>" class="small-text"
					<?php echo isset( $field['min'] ) ? ' min="' . esc_attr( (string) $field['min'] ) . '"' : ''; ?>
					<?php echo isset( $field['max'] ) ? ' max="' . esc_attr( (string) $field['max'] ) . '"' : ''; ?>
					step="<?php echo esc_attr( (string) ( $field['step'] ?? '1' ) ); ?>">
				<?php
				break;
			case 'select':
				?>
				<select id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $name ); ?>">
					<?php foreach ( (array) ( $field['options'] ?? array() ) as $option => $label ) : ?>
						<option value="<?php echo esc_attr( (string) $option ); ?>" <?php selected( (string) $value, (string) $option ); ?>><?php echo esc_html( (string) $label ); ?></option>
					<?php endforeach; ?>
				</select>
				<?php
				break;
			case 'image':
				$src = $value ? wp_get_attachment_image_url( (int) $value, 'medium' ) : '';
				?>
				<div class="acw-image" data-acw-image>
					<input type="hidden" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( (string) $value ); ?>">
					<img src="<?php echo esc_url( (string) $src ); ?>" alt="" class="acw-image__preview"<?php echo $src ? '' : ' hidden'; ?>>
					<button type="button" class="button" data-acw-image-choose><?php esc_html_e( 'Choose image', 'aiolos-checkout-for-woocommerce' ); ?></button>
					<button type="button" class="button-link button-link-delete" data-acw-image-remove<?php echo $src ? '' : ' hidden'; ?>><?php esc_html_e( 'Remove', 'aiolos-checkout-for-woocommerce' ); ?></button>
				</div>
				<?php
				break;
			case 'textarea':
			case 'lines':
				?>
				<textarea id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $name ); ?>" rows="5" class="large-text"><?php echo esc_textarea( (string) $value ); ?></textarea>
				<?php
				break;
			case 'code':
				?>
				<textarea id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $name ); ?>" rows="10" class="large-text code" spellcheck="false"><?php echo esc_textarea( (string) $value ); ?></textarea>
				<?php
				break;
			case 'json':
				if ( isset( $field['render'] ) && is_callable( $field['render'] ) ) {
					call_user_func( $field['render'], $name, $value, $field );
				}
				break;
			case 'secret':
				// Never printed back: an empty box keeps the saved value.
				?>
				<input type="password" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $name ); ?>" value="" class="regular-text" autocomplete="new-password" spellcheck="false" placeholder="<?php echo '' !== (string) $value ? esc_attr__( 'Saved (leave empty to keep)', 'aiolos-checkout-for-woocommerce' ) : ''; ?>">
				<?php if ( '' !== (string) $value ) : ?>
					<label class="acw-secret-clear"><input type="checkbox" name="<?php echo esc_attr( 'acw[' . $key . '__clear]' ); ?>" value="yes"> <?php esc_html_e( 'Remove', 'aiolos-checkout-for-woocommerce' ); ?></label>
				<?php endif; ?>
				<?php
				break;
			default:
				?>
				<input type="text" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( (string) $value ); ?>" class="regular-text">
				<?php
		}
		if ( ! empty( $field['description'] ) ) {
			echo '<p class="description">' . esc_html( (string) $field['description'] ) . '</p>';
		}
	}

	/**
	 * Saves one tab.
	 */
	public static function save(): void {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'You are not allowed to change these settings.', 'aiolos-checkout-for-woocommerce' ), 403 );
		}
		$tab = isset( $_POST['tab'] ) ? sanitize_key( wp_unslash( $_POST['tab'] ) ) : '';
		check_admin_referer( 'aiolos_save_settings_' . $tab );

		$submitted = isset( $_POST['acw'] ) && is_array( $_POST['acw'] ) ? wp_unslash( $_POST['acw'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each value is sanitized by its field type in Settings::sanitize_tab().
		update_option( Settings::OPTION, Settings::sanitize_tab( $tab, $submitted ), true );
		Settings::flush();

		/**
		 * Fires after a settings tab is saved.
		 *
		 * @since 1.4.0
		 *
		 * @param string $tab Tab.
		 */
		do_action( 'aiolos_settings_saved', $tab );

		wp_safe_redirect( add_query_arg( 'aiolos-saved', '1', self::url( $tab ) ) );
		exit;
	}

	/**
	 * Notices: a checkout page built with the Checkout block.
	 */
	public static function notices(): void {
		if ( ! current_user_can( self::CAPABILITY ) || ! Settings::enabled( 'checkout_enabled' ) || ! self::checkout_uses_block() ) {
			return;
		}
		$url = wp_nonce_url( admin_url( 'admin-post.php?action=aiolos_use_classic_checkout' ), 'aiolos_use_classic_checkout' );
		?>
		<div class="notice notice-warning">
			<p><strong><?php esc_html_e( 'Aiolos Checkout', 'aiolos-checkout-for-woocommerce' ); ?>:</strong>
				<?php esc_html_e( 'Your checkout page is built with the Checkout block. Payment gateways load their checkout scripts differently for the block, so for every gateway to work in Aiolos Checkout the page should hold the classic checkout shortcode. The current content is kept and can be restored.', 'aiolos-checkout-for-woocommerce' ); ?>
			</p>
			<p><a class="button button-primary" href="<?php echo esc_url( $url ); ?>"><?php esc_html_e( 'Switch the checkout page to the shortcode', 'aiolos-checkout-for-woocommerce' ); ?></a></p>
		</div>
		<?php
	}

	/**
	 * Whether the checkout page holds the Checkout block.
	 */
	public static function checkout_uses_block(): bool {
		$page_id = function_exists( 'wc_get_page_id' ) ? (int) wc_get_page_id( 'checkout' ) : 0;
		if ( $page_id <= 0 ) {
			return false;
		}
		$content = (string) get_post_field( 'post_content', $page_id );
		return has_block( 'woocommerce/checkout', $content ) && ! has_shortcode( $content, 'woocommerce_checkout' );
	}

	/**
	 * Replaces the Checkout block with the shortcode, keeping the old content in post meta.
	 */
	public static function use_classic_checkout(): void {
		if ( ! current_user_can( self::CAPABILITY ) || ! current_user_can( 'edit_pages' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'aiolos-checkout-for-woocommerce' ), 403 );
		}
		check_admin_referer( 'aiolos_use_classic_checkout' );
		$page_id = (int) wc_get_page_id( 'checkout' );
		if ( $page_id > 0 && current_user_can( 'edit_post', $page_id ) && self::checkout_uses_block() ) {
			\AiolosCheckout\Checkout\PageMode::switch_to_shortcode( $page_id, (string) get_post_field( 'post_content', $page_id ) );
		}
		wp_safe_redirect( add_query_arg( 'aiolos-saved', '1', self::url() ) );
		exit;
	}
}
