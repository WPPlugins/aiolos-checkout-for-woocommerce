<?php
/**
 * The Tools tab: export, import, reset, system information.
 *
 * @package AiolosCheckout
 */

namespace AiolosCheckout\Admin;

use AiolosCheckout\Settings;
use AiolosCheckout\Tools\Health;
use AiolosCheckout\Tools\Log;
use AiolosCheckout\Tools\SystemInfo;

defined( 'ABSPATH' ) || exit;

/**
 * Prints the tools under the Tools tab's own settings (debug log, uninstall).
 */
final class ToolsTab {

	/**
	 * The result of the last action, from the address.
	 */
	public static function result(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- display only.
		$result = isset( $_GET['aiolos-tools'] ) && is_string( $_GET['aiolos-tools'] ) ? sanitize_key( wp_unslash( $_GET['aiolos-tools'] ) ) : '';
		$number = static fn( string $key ): int => isset( $_GET[ $key ] ) && is_scalar( $_GET[ $key ] ) ? absint( $_GET[ $key ] ) : 0;
		$tab    = isset( $_GET['reset-tab'] ) && is_string( $_GET['reset-tab'] ) ? sanitize_key( wp_unslash( $_GET['reset-tab'] ) ) : '';
		// phpcs:enable
		if ( '' === $result ) {
			return;
		}
		$type    = 'error';
		$message = '';
		switch ( $result ) {
			case 'imported':
				$type    = 'success';
				$message = sprintf(
					/* translators: %d: number of settings */
					_n( 'Settings imported: %d value applied.', 'Settings imported: %d values applied.', $number( 'aiolos-imported' ), 'aiolos-checkout-for-woocommerce' ),
					$number( 'aiolos-imported' )
				);
				if ( $number( 'aiolos-skipped' ) ) {
					$message .= ' ' . sprintf(
						/* translators: %d: number of settings */
						_n( '%d was skipped (a password or key, or not used by the plugins active here).', '%d were skipped (passwords and keys, or not used by the plugins active here).', $number( 'aiolos-skipped' ), 'aiolos-checkout-for-woocommerce' ),
						$number( 'aiolos-skipped' )
					);
				}
				if ( $number( 'aiolos-images' ) ) {
					$type     = 'warning';
					$message .= ' ' . __( 'The logo could not be brought over: choose it again in Design.', 'aiolos-checkout-for-woocommerce' );
				}
				break;
			case 'reset':
				$tabs    = Admin::tabs();
				$type    = 'success';
				$message = sprintf(
					/* translators: %s: tab name */
					__( '"%s" is back to its defaults.', 'aiolos-checkout-for-woocommerce' ),
					isset( $tabs[ $tab ] ) ? (string) $tabs[ $tab ]['label'] : $tab
				);
				break;
			case 'no-file':
				$message = __( 'Choose an export file (.json) to import.', 'aiolos-checkout-for-woocommerce' );
				break;
			case 'too-big':
				$message = __( 'This file is too big to be an Aiolos Checkout export.', 'aiolos-checkout-for-woocommerce' );
				break;
			case 'invalid':
				$message = __( 'This file is not an Aiolos Checkout export. Nothing was changed.', 'aiolos-checkout-for-woocommerce' );
				break;
			case 'invalid-tab':
				$message = __( 'That tab has no settings to reset.', 'aiolos-checkout-for-woocommerce' );
				break;
			default:
				$message = __( 'Something went wrong. Nothing was changed.', 'aiolos-checkout-for-woocommerce' );
		}
		printf( '<div class="notice notice-%1$s is-dismissible acw-tools-result" data-acw-tools-result="%2$s"><p>%3$s</p></div>', esc_attr( $type ), esc_attr( $result ), esc_html( $message ) );
	}

	/**
	 * The tools.
	 */
	public static function render(): void {
		$post   = admin_url( 'admin-post.php' );
		$export = wp_nonce_url( add_query_arg( 'action', 'aiolos_export_settings', $post ), 'aiolos_export_settings' );
		$schema = Settings::fields();
		$tabs   = Admin::tabs();
		?>
		<div class="acw-tools" data-acw-tools>
			<?php Health::render(); ?>

			<section class="acw-admin__section acw-card" id="acw-tools-transfer">
				<header class="acw-card__head">
					<h3><?php esc_html_e( 'Export and import', 'aiolos-checkout-for-woocommerce' ); ?></h3>
					<p class="description"><?php esc_html_e( 'Copy the settings to another shop (from staging to live, for example) as a file. Passwords, keys and tokens are never exported; the logo travels by its address.', 'aiolos-checkout-for-woocommerce' ); ?></p>
				</header>
				<div class="acw-rows">
					<div class="acw-row">
						<div class="acw-row__label"><strong><?php esc_html_e( 'Export', 'aiolos-checkout-for-woocommerce' ); ?></strong></div>
						<div class="acw-row__control">
							<a class="button" href="<?php echo esc_url( $export ); ?>" data-acw-export><span class="dashicons dashicons-download" aria-hidden="true"></span> <?php esc_html_e( 'Download the settings', 'aiolos-checkout-for-woocommerce' ); ?></a>
						</div>
					</div>
					<div class="acw-row">
						<div class="acw-row__label"><label for="acw-import-file"><?php esc_html_e( 'Import', 'aiolos-checkout-for-woocommerce' ); ?></label></div>
						<div class="acw-row__control">
							<form method="post" action="<?php echo esc_url( $post ); ?>" enctype="multipart/form-data" class="acw-tools__import" data-acw-import>
								<input type="hidden" name="action" value="aiolos_import_settings">
								<input type="hidden" name="_wpnonce" value="<?php echo esc_attr( wp_create_nonce( 'aiolos_import_settings' ) ); ?>">
								<input type="file" id="acw-import-file" name="aiolos_import" accept=".json,application/json" required>
								<button type="submit" class="button"><?php esc_html_e( 'Import', 'aiolos-checkout-for-woocommerce' ); ?></button>
							</form>
							<p class="description"><?php esc_html_e( 'The tabs in the file replace the same tabs here; tabs not in the file, and passwords and keys, stay as they are.', 'aiolos-checkout-for-woocommerce' ); ?></p>
						</div>
					</div>
				</div>
			</section>

			<section class="acw-admin__section acw-card" id="acw-tools-reset">
				<header class="acw-card__head">
					<h3><?php esc_html_e( 'Reset to defaults', 'aiolos-checkout-for-woocommerce' ); ?></h3>
					<p class="description"><?php esc_html_e( 'Puts every setting of one tab back to how the plugin comes. Saved passwords and keys are kept.', 'aiolos-checkout-for-woocommerce' ); ?></p>
				</header>
				<form method="post" action="<?php echo esc_url( $post ); ?>" class="acw-rows acw-tools__reset" data-acw-reset>
					<input type="hidden" name="action" value="aiolos_reset_tab">
					<input type="hidden" name="_wpnonce" value="<?php echo esc_attr( wp_create_nonce( 'aiolos_reset_tab' ) ); ?>">
					<ul class="acw-tools__tabs">
						<?php foreach ( $schema as $key => $tab ) : ?>
							<?php
							if ( empty( $tab['sections'] ) ) {
								continue;
							}
							$label = isset( $tabs[ $key ] ) ? (string) $tabs[ $key ]['label'] : (string) ( $tab['label'] ?? $key );
							?>
							<li>
								<span><?php echo esc_html( $label ); ?></span>
								<button type="submit" name="tab" value="<?php echo esc_attr( (string) $key ); ?>" class="button button-small" data-acw-reset-tab="<?php echo esc_attr( $label ); ?>"><?php esc_html_e( 'Reset', 'aiolos-checkout-for-woocommerce' ); ?></button>
							</li>
						<?php endforeach; ?>
					</ul>
				</form>
			</section>

			<section class="acw-admin__section acw-card" id="acw-tools-system">
				<header class="acw-card__head">
					<h3><?php esc_html_e( 'System information', 'aiolos-checkout-for-woocommerce' ); ?></h3>
					<p class="description"><?php esc_html_e( 'For support: versions, theme, active plugins and these settings (without passwords and keys). Copy it into your message.', 'aiolos-checkout-for-woocommerce' ); ?></p>
				</header>
				<div class="acw-rows acw-tools__system">
					<label class="screen-reader-text" for="acw-system-info"><?php esc_html_e( 'System information', 'aiolos-checkout-for-woocommerce' ); ?></label>
					<textarea id="acw-system-info" class="large-text code" rows="14" readonly data-acw-system-info><?php echo esc_textarea( SystemInfo::text() ); ?></textarea>
					<p>
						<button type="button" class="button button-primary" data-acw-copy="#acw-system-info"><?php esc_html_e( 'Copy system information', 'aiolos-checkout-for-woocommerce' ); ?></button>
						<span class="acw-tools__copied" data-acw-copied role="status" aria-live="polite"></span>
					</p>
					<p>
						<?php
						$mail = 'mailto:support@aiolosweb.com?subject=' . rawurlencode( 'Aiolos Checkout ' . AIOLOS_CHECKOUT_VERSION . ' – ' . wp_parse_url( home_url(), PHP_URL_HOST ) );
						?>
						<a href="<?php echo esc_url( $mail, array( 'mailto' ) ); ?>" data-acw-support><?php esc_html_e( 'Email support (paste the information into the message)', 'aiolos-checkout-for-woocommerce' ); ?></a>
					</p>
					<?php if ( Log::enabled() ) : ?>
						<p><a href="<?php echo esc_url( Log::url() ); ?>"><?php esc_html_e( 'Open the debug log', 'aiolos-checkout-for-woocommerce' ); ?></a></p>
					<?php endif; ?>
				</div>
			</section>
		</div>
		<?php
	}
}
