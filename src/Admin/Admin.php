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
		Onboarding::init();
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
			'data:image/svg+xml;base64,' . base64_encode( self::menu_icon() ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
			56
		);
	}

	/**
	 * The menu icon: the brand's bag with the check cut out, in one colour, so WordPress paints it
	 * in the admin colour scheme (grey, white on hover, the scheme's accent when current).
	 */
	public static function menu_icon(): string {
		return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20"><path fill="#a7aaad" fill-rule="evenodd" d="M6.3 6.6V5.5a3.7 3.7 0 0 1 7.4 0v1.1h-1.7V5.5a2 2 0 0 0-4 0v1.1H6.3ZM3 7.4h14l-1 10.1a1.8 1.8 0 0 1-1.8 1.6H5.8A1.8 1.8 0 0 1 4 17.5L3 7.4Zm3.4 5.1 1.3-1.3 1.6 1.6 3.3-3.3 1.3 1.3-4.6 4.6-2.9-2.9Z"/></svg>';
	}

	/**
	 * The brand mark in the screen's header: a white bag with a check on the brand gradient.
	 */
	private static function mark(): string {
		return '<svg class="acw-admin__mark" viewBox="0 0 40 40" aria-hidden="true" focusable="false"><defs><linearGradient id="acw-mark-bg" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#3b5bff"/><stop offset="1" stop-color="#4c1d95"/></linearGradient></defs><rect width="40" height="40" rx="11" fill="url(#acw-mark-bg)"/><path d="M15.6 14.6v-2.1a4.4 4.4 0 0 1 8.8 0v2.1" fill="none" stroke="#fff" stroke-width="2.2" stroke-linecap="round"/><path d="M10.6 15.2h18.8l-1.35 13.1a2 2 0 0 1-2 1.8H13.95a2 2 0 0 1-2-1.8Z" fill="#fff"/><path d="m16 22.4 2.8 2.8 5.4-5.4" fill="none" stroke="#2b4bff" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/></svg>';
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
			// A tab may name its navigation group (see groups()).
			if ( ! empty( $tab['group'] ) && is_string( $tab['group'] ) ) {
				$tabs[ $key ]['group'] = $tab['group'];
			}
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
		 * @param array $tabs key => [ 'label' => string, 'callback' => callable|null, 'group' => string (optional) ].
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
				'search'     => self::search_index(),
				'i18n'       => array(
					'noResults'     => __( 'No setting matches.', 'aiolos-checkout-for-woocommerce' ),
					/* translators: %d: number of settings found */
					'results'       => __( 'Settings found: %d', 'aiolos-checkout-for-woocommerce' ),
					'copied'        => __( 'Copied.', 'aiolos-checkout-for-woocommerce' ),
					'copyFailed'    => __( 'Select the text and copy it yourself (Ctrl+C).', 'aiolos-checkout-for-woocommerce' ),
					/* translators: %s: tab name */
					'confirmReset'  => __( 'Put every setting of "%s" back to its default? This cannot be undone.', 'aiolos-checkout-for-woocommerce' ),
					'confirmImport' => __( 'Import these settings? The tabs in the file replace the same tabs here.', 'aiolos-checkout-for-woocommerce' ),
				),
			)
		);
	}

	/**
	 * What the settings search looks through: every tab and every field, with its tab and section.
	 *
	 * @return array<int,array{tab:string,tabLabel:string,section:string,label:string,text:string,url:string}>
	 */
	private static function search_index(): array {
		$index = array();
		$tabs  = self::tabs();
		foreach ( $tabs as $key => $tab ) {
			$index[] = array(
				'tab'      => (string) $key,
				'tabLabel' => (string) ( $tab['label'] ?? $key ),
				'section'  => '',
				'label'    => (string) ( $tab['label'] ?? $key ),
				'text'     => '',
				'url'      => self::url( (string) $key ),
			);
		}
		foreach ( Settings::fields() as $tab_key => $tab ) {
			if ( ! isset( $tabs[ $tab_key ] ) ) {
				continue;
			}
			foreach ( (array) ( $tab['sections'] ?? array() ) as $section ) {
				foreach ( (array) ( $section['fields'] ?? array() ) as $key => $field ) {
					$index[] = array(
						'tab'      => (string) $tab_key,
						'tabLabel' => (string) ( $tabs[ $tab_key ]['label'] ?? $tab_key ),
						'section'  => (string) ( $section['label'] ?? '' ),
						'label'    => (string) ( $field['label'] ?? $key ),
						// Descriptions are searched too, cut short to keep the page light.
						'text'     => wp_html_excerpt( (string) ( $field['description'] ?? '' ), 220 ),
						'url'      => self::url( (string) $tab_key ) . '#acw-row-' . rawurlencode( (string) $key ),
					);
				}
			}
		}
		return $index;
	}

	/**
	 * The screen.
	 */
	public static function render(): void {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'You are not allowed to change these settings.', 'aiolos-checkout-for-woocommerce' ) );
		}
		$tabs     = self::tabs();
		$current  = self::current_tab();
		$schema   = Settings::fields();
		$state    = Onboarding::state();
		$problems = \AiolosCheckout\Tools\Health::problems();
		$status   = array(
			'live' => __( 'Checkout is live', 'aiolos-checkout-for-woocommerce' ),
			'test' => __( 'Test mode', 'aiolos-checkout-for-woocommerce' ),
			'off'  => __( 'Checkout is off', 'aiolos-checkout-for-woocommerce' ),
		);
		?>
		<div class="wrap acw-admin">
			<header class="acw-admin__header">
				<?php echo self::mark(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a fixed SVG. ?>
				<div class="acw-admin__brand">
					<h1 class="acw-admin__title"><?php echo esc_html( defined( 'ACWP_VERSION' ) ? __( 'Aiolos Checkout Pro', 'aiolos-checkout-for-woocommerce' ) : __( 'Aiolos Checkout', 'aiolos-checkout-for-woocommerce' ) ); ?></h1>
					<span class="acw-admin__version"><?php echo esc_html( 'v' . ( defined( 'ACWP_VERSION' ) ? ACWP_VERSION : AIOLOS_CHECKOUT_VERSION ) ); ?></span>
				</div>
				<a class="acw-admin__status<?php echo 'live' === $state ? ' is-on' : ''; ?><?php echo 'test' === $state ? ' is-test' : ''; ?>" href="<?php echo esc_url( self::url( Onboarding::TAB ) ); ?>" data-acw-status="<?php echo esc_attr( $state ); ?>"><?php echo esc_html( $status[ $state ] ); ?></a>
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
			<?php ToolsTab::result(); ?>

			<div class="acw-admin__layout">
				<nav class="acw-admin__nav acw-admin__tabs" aria-label="<?php esc_attr_e( 'Settings sections', 'aiolos-checkout-for-woocommerce' ); ?>">
					<div class="acw-search" data-acw-search role="search">
						<label class="screen-reader-text" for="acw-search-input"><?php esc_html_e( 'Search the settings', 'aiolos-checkout-for-woocommerce' ); ?></label>
						<span class="dashicons dashicons-search" aria-hidden="true"></span>
						<input type="search" id="acw-search-input" class="acw-search__input" placeholder="<?php esc_attr_e( 'Search settings…', 'aiolos-checkout-for-woocommerce' ); ?>" autocomplete="off" spellcheck="false" aria-controls="acw-search-results" aria-expanded="false">
						<ul class="acw-search__results" id="acw-search-results" role="listbox" aria-label="<?php esc_attr_e( 'Matching settings', 'aiolos-checkout-for-woocommerce' ); ?>" hidden></ul>
						<p class="screen-reader-text" data-acw-search-status role="status" aria-live="polite"></p>
					</div>
					<?php foreach ( self::groups( $tabs ) as $group ) : ?>
						<p class="acw-admin__group"><?php echo esc_html( $group['label'] ); ?></p>
						<?php foreach ( $group['tabs'] as $key ) : ?>
							<a href="<?php echo esc_url( self::url( $key ) ); ?>" class="acw-admin__link nav-tab<?php echo $key === $current ? ' nav-tab-active is-active' : ''; ?>"<?php echo $key === $current ? ' aria-current="page"' : ''; ?>>
								<span class="dashicons <?php echo esc_attr( self::icon( $key ) ); ?>" aria-hidden="true"></span>
								<?php echo esc_html( $tabs[ $key ]['label'] ); ?>
								<?php if ( ! empty( $tabs[ $key ]['pro'] ) ) : ?>
									<span class="acw-admin__badge"><?php esc_html_e( 'PRO', 'aiolos-checkout-for-woocommerce' ); ?></span>
								<?php endif; ?>
								<?php if ( 'tools' === $key && $problems > 0 ) : ?>
									<span class="acw-admin__count" data-acw-health-count title="<?php esc_attr_e( 'Health check findings', 'aiolos-checkout-for-woocommerce' ); ?>"><?php echo esc_html( number_format_i18n( $problems ) ); ?></span>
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
					<?php
					if ( 'general' === $current ) {
						// What can get in the checkout's way, before the settings.
						\AiolosCheckout\Tools\Health::render( true );
					}
					?>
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
												<div class="acw-row acw-row--wide acw-admin__wide" id="<?php echo esc_attr( 'acw-row-' . $key ); ?>"><?php self::render_field( (string) $key, (array) $field ); ?></div>
												<?php
												continue;
											endif;
											?>
											<div class="acw-row<?php echo 'toggle' === ( $field['type'] ?? '' ) ? ' acw-row--toggle' : ''; ?>" id="<?php echo esc_attr( 'acw-row-' . $key ); ?>">
												<div class="acw-row__label"><label for="acw-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( (string) ( $field['label'] ?? $key ) ); ?></label></div>
												<div class="acw-row__control"><?php self::render_field( (string) $key, (array) $field ); ?></div>
											</div>
										<?php endforeach; ?>
									</div>
								</section>
							<?php endforeach; ?>
							<div class="acw-savebar" data-acw-savebar>
								<span class="acw-savebar__note" data-acw-dirty-note hidden><?php esc_html_e( 'You have unsaved changes', 'aiolos-checkout-for-woocommerce' ); ?></span>
								<button type="submit" form="acw-reset-tab" class="button-link acw-savebar__reset" name="tab" value="<?php echo esc_attr( $current ); ?>" data-acw-reset-tab="<?php echo esc_attr( (string) ( $tabs[ $current ]['label'] ?? $current ) ); ?>"><?php esc_html_e( 'Reset to defaults', 'aiolos-checkout-for-woocommerce' ); ?></button>
								<?php submit_button( __( 'Save changes', 'aiolos-checkout-for-woocommerce' ), 'primary acw-savebar__button', 'submit', false ); ?>
							</div>
						</form>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" id="acw-reset-tab" class="acw-reset-form" data-acw-reset>
							<input type="hidden" name="action" value="aiolos_reset_tab">
							<input type="hidden" name="back" value="tab">
							<input type="hidden" name="_wpnonce" value="<?php echo esc_attr( wp_create_nonce( 'aiolos_reset_tab' ) ); ?>">
						</form>
					<?php endif; ?>
					<?php
					if ( 'tools' === $current ) {
						ToolsTab::render();
					}
					if ( 'general' === $current ) {
						/**
						 * Fires under the General tab's settings (the compatibility list prints here).
						 *
						 * @since 1.6.0
						 */
						do_action( 'aiolos_admin_general_after' );
					}

					/**
					 * Fires under the content of a tab of the settings screen.
					 *
					 * @since 1.6.0
					 *
					 * @param string $tab The tab shown.
					 */
					do_action( 'aiolos_admin_tab_after', $current );
					?>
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
	 * The navigation groups, in order. A tab goes in the group it names ('group' in its schema tab
	 * or in `aiolos_admin_tabs`), else in the group that lists it, else in the group its key
	 * suggests; anything left goes under "More".
	 *
	 * @param array $tabs Tabs.
	 * @return array<int,array{label:string,tabs:string[]}>
	 */
	private static function groups( array $tabs ): array {
		$groups = array(
			'setup'    => array( __( 'Setup', 'aiolos-checkout-for-woocommerce' ), array( Onboarding::TAB, 'general', 'design', 'license' ) ),
			'checkout' => array( __( 'Checkout', 'aiolos-checkout-for-woocommerce' ), array( 'checkout', 'fields', 'address', 'pickup', 'rules', 'delivery', 'invoices', 'badges', 'accounts', 'thankyou' ) ),
			'sales'    => array( __( 'Sell more', 'aiolos-checkout-for-woocommerce' ), array( 'side_cart', 'rewards', 'upsells', 'bumps', 'post_purchase' ) ),
			'recovery' => array( __( 'Cart recovery', 'aiolos-checkout-for-woocommerce' ), array( 'recovery', 'carts' ) ),
			'reports'  => array( __( 'Reports', 'aiolos-checkout-for-woocommerce' ), array( 'analytics' ) ),
			'system'   => array( __( 'System', 'aiolos-checkout-for-woocommerce' ), array( 'compatibility', 'tools' ) ),
		);

		/**
		 * Filters the groups of the settings navigation.
		 *
		 * @since 1.4.0
		 *
		 * @param array $groups key => [ label, tab keys ].
		 */
		$groups = (array) apply_filters( 'aiolos_admin_groups', $groups );

		// Where each tab goes.
		$where = array();
		foreach ( $groups as $group_key => $group ) {
			foreach ( (array) ( $group[1] ?? array() ) as $key ) {
				if ( is_string( $key ) && isset( $tabs[ $key ] ) && ! isset( $where[ $key ] ) ) {
					$where[ $key ] = (string) $group_key;
				}
			}
		}
		foreach ( $tabs as $key => $tab ) {
			$named = is_array( $tab ) && isset( $tab['group'] ) && is_string( $tab['group'] ) ? $tab['group'] : '';
			if ( '' !== $named && isset( $groups[ $named ] ) ) {
				$where[ $key ] = $named;
			} elseif ( ! isset( $where[ $key ] ) ) {
				$guess = self::guess_group( (string) $key );
				if ( '' !== $guess && isset( $groups[ $guess ] ) ) {
					$where[ $key ] = $guess;
				}
			}
		}

		$out = array();
		foreach ( $groups as $group_key => $group ) {
			// Listed tabs in their listed order, then the others of this group in the order they came.
			$keys = array();
			foreach ( (array) ( $group[1] ?? array() ) as $key ) {
				if ( is_string( $key ) && ( $where[ $key ] ?? '' ) === (string) $group_key ) {
					$keys[] = $key;
				}
			}
			foreach ( array_keys( $tabs ) as $key ) {
				if ( ( $where[ $key ] ?? '' ) === (string) $group_key && ! in_array( $key, $keys, true ) ) {
					$keys[] = (string) $key;
				}
			}
			if ( $keys ) {
				$out[] = array(
					'label' => (string) ( $group[0] ?? $group_key ),
					'tabs'  => array_values( array_unique( $keys ) ),
				);
			}
		}
		$rest = array_values( array_filter( array_map( 'strval', array_keys( $tabs ) ), static fn( $key ) => ! isset( $where[ $key ] ) ) );
		if ( $rest ) {
			$out[] = array(
				'label' => __( 'More', 'aiolos-checkout-for-woocommerce' ),
				'tabs'  => $rest,
			);
		}
		return $out;
	}

	/**
	 * The group a tab from an add-on most likely belongs to, by words in its key.
	 *
	 * @param string $key Tab key.
	 */
	private static function guess_group( string $key ): string {
		// The more specific words first: "abandoned_carts" is recovery, not the side cart.
		$words = array(
			'recovery' => '/recover|abandon|remind/',
			'reports'  => '/analytic|report|stat|insight/',
			'system'   => '/tool|compat|log|debug|status|system|import|export|integration/',
			'checkout' => '/pickup|shipping|payment|field|address|invoice|delivery|account|thank|checkout|badge|trust|order_?pay|rule/',
			'sales'    => '/cart|bump|upsell|cross|offer|reward|discount|coupon|gift|loyal/',
			'setup'    => '/general|design|style|brand|licen/',
		);
		foreach ( $words as $group => $pattern ) {
			if ( preg_match( $pattern, $key ) ) {
				return $group;
			}
		}
		return '';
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
			'start'         => 'dashicons-flag',
			'tools'         => 'dashicons-admin-tools',
			'compatibility' => 'dashicons-admin-plugins',
			'pickup'        => 'dashicons-store',
			'accounts'      => 'dashicons-admin-users',
			'express'       => 'dashicons-performance',
		);

		/**
		 * Filters the Dashicons class of a tab in the navigation.
		 *
		 * @since 1.6.0
		 *
		 * @param string $icon Dashicons class.
		 * @param string $tab  Tab key.
		 */
		$icons[ $tab ] = (string) apply_filters( 'aiolos_admin_tab_icon', $icons[ $tab ] ?? 'dashicons-admin-generic', $tab );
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
