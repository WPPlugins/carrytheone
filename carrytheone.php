<?php
/**
 * Plugin Name:          CarryTheOne Accounting Connector for WooCommerce
 * Plugin URI:           https://www.carrytheone.co.uk/woocommerce.html
 * Description:          Connects your WooCommerce store to CarryTheOne, the service that imports your orders into Xero, QuickBooks Online, Sage, FreshBooks and other accounting apps.
 * Version:              1.0.0
 * Requires at least:    6.5
 * Requires PHP:         7.4
 * Requires Plugins:     woocommerce
 * Author:               CarryTheOne
 * Author URI:           https://www.carrytheone.co.uk/
 * License:              GPLv2 or later
 * License URI:          https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:          carrytheone
 * WC requires at least: 8.3
 * WC tested up to:      11.3
 *
 * @package CarryTheOne
 */

defined( 'ABSPATH' ) || exit;

define( 'CARRYTHEONE_VERSION', '1.0.0' );
define( 'CARRYTHEONE_FILE', __FILE__ );

require_once __DIR__ . '/includes/class-carrytheone-status-log.php';

/**
 * The store-side helper for CarryTheOne.
 *
 * It sends nothing anywhere: CarryTheOne reads the store through the WooCommerce REST API, with a key the
 * merchant creates (here or in WooCommerce's own settings) and enters in CarryTheOne's Control Panel. The order
 * status log (CarryTheOne_Status_Log) adds each order's status changes to that API's answer when asked for them.
 */
final class CarryTheOne_Connector {

	/**
	 * The WooCommerce version from which the REST API filters orders by date modified, which CarryTheOne relies on.
	 */
	const WOOCOMMERCE_VERSION_MIN = '8.3';

	/**
	 * Keys for CarryTheOne are recognised by their description: WooCommerce's own authorisation screen names a key
	 * "<app name> - API (<date>)", and CarryTheOne's instructions ask merchants to describe a key as "CarryTheOne".
	 */
	const KEY_DESCRIPTION_PREFIX = 'CarryTheOne';

	/**
	 * The helper plug-ins CarryTheOne offered for download before this one (for WooCommerce older than 8.3).
	 */
	const LEGACY_PLUGINS = array(
		'woocommerce-rest-order-filter-modified/woocommerce-rest-order-filter-modified.php',
		'woocommerce-rest-orders-extended/woocommerce-rest-orders-extended.php',
		'woocommerce-custom-orderby-parameter/woocommerce-custom-orderby-parameter.php',
	);

	const URL_SIGNUP        = 'https://www.carrytheone.co.uk/signup.php';
	const URL_CONTROL_PANEL = 'https://www.carrytheone.co.uk/cto/live/cp/auth.php';
	const URL_SERVICE       = 'https://www.carrytheone.co.uk/woocommerce.html';
	const URL_PRICING       = 'https://www.carrytheone.co.uk/pricing.php';
	const URL_TERMS         = 'https://www.carrytheone.co.uk/termsandconditions.php';
	const URL_PRIVACY       = 'https://www.carrytheone.co.uk/privacy.html';
	const URL_CONTACT       = 'https://www.carrytheone.co.uk/contact.php';

	/**
	 * The hook suffix of the plug-in's page.
	 *
	 * @var string
	 */
	private static $page_hook = '';

	/**
	 * A key created in this request, shown once: WooCommerce keeps only a hash of the consumer key.
	 *
	 * @var array|null
	 */
	private static $created_key = null;

	/**
	 * An error met while creating a key in this request.
	 *
	 * @var string
	 */
	private static $create_key_error = '';

	/**
	 * Registers the hooks.
	 */
	public static function init() {
		add_action( 'before_woocommerce_init', array( __CLASS__, 'declare_compatibility' ) );
		add_action( 'admin_menu', array( __CLASS__, 'add_page' ) );
		add_action( 'admin_notices', array( __CLASS__, 'activation_notice' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( CARRYTHEONE_FILE ), array( __CLASS__, 'action_links' ) );
	}

	/**
	 * The plug-in only reads orders, through WooCommerce's own hooks, and does not touch the cart and checkout, so it
	 * works with every storage and checkout.
	 */
	public static function declare_compatibility() {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', CARRYTHEONE_FILE, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', CARRYTHEONE_FILE, true );
		}
	}

	/**
	 * Adds the page under the WooCommerce menu.
	 */
	public static function add_page() {
		self::$page_hook = (string) add_submenu_page(
			'woocommerce',
			__( 'CarryTheOne', 'carrytheone' ),
			__( 'CarryTheOne', 'carrytheone' ),
			'manage_woocommerce',
			'carrytheone',
			array( __CLASS__, 'render_page' )
		);
		if ( self::$page_hook ) {
			add_action( 'load-' . self::$page_hook, array( __CLASS__, 'handle_create_key' ) );
		}
	}

	/**
	 * Adds "Connect" to the plug-in's row on the Plugins page.
	 *
	 * @param array $links The row's links.
	 * @return array
	 */
	public static function action_links( $links ) {
		if ( current_user_can( 'manage_woocommerce' ) ) {
			array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=carrytheone' ) ) . '">' . esc_html__( 'Connect', 'carrytheone' ) . '</a>' );
		}
		return $links;
	}

	/**
	 * Sets the one notice shown after activation.
	 */
	public static function activate() {
		CarryTheOne_Status_Log::maybe_install();
		set_transient( 'carrytheone_activation_notice', 1, DAY_IN_SECONDS );
	}

	/**
	 * Shows, once and on the Plugins page only, where to find the plug-in's page.
	 */
	public static function activation_notice() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || 'plugins' !== $screen->id || ! current_user_can( 'manage_woocommerce' ) || ! get_transient( 'carrytheone_activation_notice' ) ) {
			return;
		}
		delete_transient( 'carrytheone_activation_notice' );
		printf(
			'<div class="notice notice-info is-dismissible"><p>%1$s <a href="%2$s">%3$s</a></p></div>',
			esc_html__( 'CarryTheOne Accounting Connector is active.', 'carrytheone' ),
			esc_url( admin_url( 'admin.php?page=carrytheone' ) ),
			esc_html__( 'Connect your store to CarryTheOne', 'carrytheone' )
		);
	}

	/**
	 * Loads the page's script and style, on the page only.
	 *
	 * @param string $hook_suffix The current admin page.
	 */
	public static function enqueue_assets( $hook_suffix ) {
		if ( ! self::$page_hook || self::$page_hook !== $hook_suffix ) {
			return;
		}
		wp_enqueue_style( 'carrytheone-admin', plugins_url( 'assets/admin.css', CARRYTHEONE_FILE ), array(), CARRYTHEONE_VERSION );
		wp_enqueue_script( 'carrytheone-admin', plugins_url( 'assets/admin.js', CARRYTHEONE_FILE ), array(), CARRYTHEONE_VERSION, true );
	}

	/**
	 * Creates a WooCommerce REST API key for CarryTheOne when the page's form is sent.
	 *
	 * The key is made as WooCommerce makes one on its own authorisation screen (WC_Auth::create_keys()), for the
	 * signed-in user, who needs the manage_woocommerce capability as for WooCommerce's own key screen. The secret
	 * is shown once, in the answer to this request, and never stored by the plug-in.
	 */
	public static function handle_create_key() {
		if ( ! isset( $_SERVER['REQUEST_METHOD'] ) || 'POST' !== $_SERVER['REQUEST_METHOD'] || ! isset( $_POST['carrytheone_create_key'] ) ) {
			return;
		}
		check_admin_referer( 'carrytheone_create_key' );
		nocache_headers();

		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			self::$create_key_error = __( 'You do not have permission to create keys for the WooCommerce REST API.', 'carrytheone' );
			return;
		}
		if ( ! function_exists( 'wc_rand_hash' ) || ! function_exists( 'wc_api_hash' ) ) {
			self::$create_key_error = __( 'WooCommerce must be active to create a key.', 'carrytheone' );
			return;
		}

		$permissions = isset( $_POST['carrytheone_permissions'] ) ? sanitize_key( wp_unslash( $_POST['carrytheone_permissions'] ) ) : 'read';
		if ( ! in_array( $permissions, array( 'read', 'read_write' ), true ) ) {
			$permissions = 'read';
		}

		global $wpdb;
		$consumer_key    = 'ck_' . wc_rand_hash();
		$consumer_secret = 'cs_' . wc_rand_hash();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- WooCommerce has no API for creating keys; this is the insert WooCommerce itself makes.
		$inserted = $wpdb->insert(
			$wpdb->prefix . 'woocommerce_api_keys',
			array(
				'user_id'         => get_current_user_id(),
				'description'     => sprintf( '%s - API (%s)', self::KEY_DESCRIPTION_PREFIX, gmdate( 'Y-m-d H:i:s' ) ),
				'permissions'     => $permissions,
				'consumer_key'    => wc_api_hash( $consumer_key ),
				'consumer_secret' => $consumer_secret,
				'truncated_key'   => substr( $consumer_key, -7 ),
			),
			array( '%d', '%s', '%s', '%s', '%s', '%s' )
		);
		if ( ! $inserted ) {
			self::$create_key_error = __( 'The key could not be saved. Please try again, or create one in WooCommerce > Settings > Advanced > REST API.', 'carrytheone' );
			return;
		}

		self::$created_key = array(
			'consumer_key'    => $consumer_key,
			'consumer_secret' => $consumer_secret,
			'permissions'     => $permissions,
		);
	}

	/**
	 * A key's permission in words.
	 *
	 * @param string $permissions The key's permission as WooCommerce stores it.
	 * @return string
	 */
	private static function permissions_label( $permissions ) {
		switch ( $permissions ) {
			case 'read':
				return __( 'Read', 'carrytheone' );
			case 'write':
				return __( 'Write', 'carrytheone' );
			case 'read_write':
				return __( 'Read/Write', 'carrytheone' );
		}
		return (string) $permissions;
	}

	/**
	 * A read-only field with a button that copies it.
	 *
	 * @param string $id    The field's id.
	 * @param string $label The field's label.
	 * @param string $value The value.
	 */
	private static function copy_field( $id, $label, $value ) {
		printf(
			'<tr><th scope="row"><label for="%1$s">%2$s</label></th><td><input type="text" id="%1$s" class="large-text code carrytheone-copy-source" value="%3$s" readonly="readonly" /> <button type="button" class="button carrytheone-copy" data-target="%1$s" data-copied="%5$s">%4$s</button></td></tr>',
			esc_attr( $id ),
			esc_html( $label ),
			esc_attr( $value ),
			esc_html__( 'Copy', 'carrytheone' ),
			esc_attr__( 'Copied', 'carrytheone' )
		);
	}

	/**
	 * Shows the page.
	 */
	public static function render_page() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		// The address to enter in CarryTheOne as the WordPress Site URL: the one under which the REST API answers.
		$rest_url = rest_url();
		$suffix   = '/' . rest_get_url_prefix() . '/';
		$site_url = substr( $rest_url, -strlen( $suffix ) ) === $suffix ? substr( $rest_url, 0, -strlen( $suffix ) ) : untrailingslashit( home_url() );
		$keys_url = admin_url( 'admin.php?page=wc-settings&tab=advanced&section=keys' );

		// What CarryTheOne's connection needs of the store. Each check: 'ok' (true, false, or null for advice), 'label' and 'detail'.
		$checks = array();

		$woocommerce_version = defined( 'WC_VERSION' ) ? WC_VERSION : '';
		$checks[]            = array(
			'ok'     => $woocommerce_version && version_compare( $woocommerce_version, self::WOOCOMMERCE_VERSION_MIN, '>=' ),
			'label'  => __( 'WooCommerce version', 'carrytheone' ),
			'detail' => $woocommerce_version
				/* translators: 1: the WooCommerce version installed, 2: the lowest version CarryTheOne needs. */
				? sprintf( __( 'WooCommerce %1$s is installed. CarryTheOne needs WooCommerce %2$s or newer.', 'carrytheone' ), $woocommerce_version, self::WOOCOMMERCE_VERSION_MIN )
				: __( 'WooCommerce is not active.', 'carrytheone' ),
		);

		$plain_permalinks = '' === (string) get_option( 'permalink_structure' );
		$checks[]         = array(
			'ok'     => ! $plain_permalinks,
			'label'  => __( 'Permalinks', 'carrytheone' ),
			'detail' => $plain_permalinks
				? __( 'Your permalinks are set to "Plain", and CarryTheOne cannot reach the WooCommerce REST API at its usual address. Please choose any other setting in Settings > Permalinks.', 'carrytheone' )
				: __( 'The WooCommerce REST API can be reached at its usual address.', 'carrytheone' ),
		);

		$prefix_standard = 'wp-json' === rest_get_url_prefix();
		$checks[]        = array(
			'ok'     => $prefix_standard,
			'label'  => __( 'REST API address', 'carrytheone' ),
			'detail' => $prefix_standard
				? __( 'The REST API uses the standard address (/wp-json/).', 'carrytheone' )
				/* translators: %s: the REST API's address prefix on this site. */
				: sprintf( __( 'The REST API answers under /%s/ in place of /wp-json/, which CarryTheOne does not support. A plugin or your theme has changed it; please contact CarryTheOne.', 'carrytheone' ), rest_get_url_prefix() ),
		);

		$https    = 0 === strpos( $site_url, 'https://' );
		$checks[] = array(
			'ok'     => $https ? true : null,
			'label'  => __( 'Secure connection (HTTPS)', 'carrytheone' ),
			'detail' => $https
				? __( 'Your site uses HTTPS, so the key travels encrypted.', 'carrytheone' )
				: __( 'Your site does not use HTTPS. CarryTheOne can still connect, but we recommend HTTPS for every shop.', 'carrytheone' ),
		);

		if ( ! function_exists( 'is_plugin_active' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$legacy_active = false;
		foreach ( self::LEGACY_PLUGINS as $legacy_plugin ) {
			$legacy_active = $legacy_active || is_plugin_active( $legacy_plugin );
		}
		// Those plug-ins are still needed below WooCommerce 8.3, where the first check already asks for an update.
		if ( $legacy_active && $checks[0]['ok'] ) {
			$checks[] = array(
				'ok'     => null,
				'label'  => __( 'Older helper plugins', 'carrytheone' ),
				'detail' => __( 'A helper plugin CarryTheOne offered for older versions of WooCommerce is active. With WooCommerce 8.3 or newer it is no longer needed: you can deactivate and delete it in Plugins.', 'carrytheone' ),
			);
		}

		// The keys for CarryTheOne already in WooCommerce, newest first.
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- WooCommerce has no API for listing keys; read live on the plug-in's page only.
		$keys = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT key_id, permissions, truncated_key, last_access FROM {$wpdb->prefix}woocommerce_api_keys WHERE description LIKE %s ORDER BY key_id DESC",
				$wpdb->esc_like( self::KEY_DESCRIPTION_PREFIX ) . '%'
			)
		);
		$keys = is_array( $keys ) ? $keys : array();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table, counted live on the plugin's page only.
		$log_counts  = $wpdb->get_row( $wpdb->prepare( 'SELECT COUNT(*) AS changes, COUNT(DISTINCT order_id) AS orders FROM %i', CarryTheOne_Status_Log::table() ) );
		$log_started = (string) get_option( CarryTheOne_Status_Log::STARTED_OPTION );
		?>
		<div class="wrap carrytheone">
			<h1><?php esc_html_e( 'CarryTheOne', 'carrytheone' ); ?></h1>
			<p class="carrytheone-lede">
				<?php esc_html_e( 'CarryTheOne imports your WooCommerce orders into your accounting app as invoices, with customers, products, payments and credit notes for refunds. It works with Xero, QuickBooks Online, Sage, FreshBooks, KashFlow and e-conomic. It is a paid service run by CarryTheOne, with a 30-day free trial.', 'carrytheone' ); ?>
				<a href="<?php echo esc_url( self::URL_SERVICE ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'More about CarryTheOne for WooCommerce', 'carrytheone' ); ?></a>
			</p>

			<?php if ( self::$create_key_error ) : ?>
				<div class="notice notice-error"><p><?php echo esc_html( self::$create_key_error ); ?></p></div>
			<?php endif; ?>

			<?php if ( self::$created_key ) : ?>
				<div class="notice notice-success carrytheone-new-key">
					<h2><?php esc_html_e( 'Your key for CarryTheOne', 'carrytheone' ); ?></h2>
					<p><strong><?php esc_html_e( 'Copy these three details into CarryTheOne\'s Control Panel now. WooCommerce shows the consumer secret only this once: if you leave this page without copying it, create another key.', 'carrytheone' ); ?></strong></p>
					<table class="form-table" role="presentation">
						<?php
						self::copy_field( 'carrytheone-site-url', __( 'WordPress Site URL', 'carrytheone' ), $site_url );
						self::copy_field( 'carrytheone-consumer-key', __( 'Consumer Key', 'carrytheone' ), self::$created_key['consumer_key'] );
						self::copy_field( 'carrytheone-consumer-secret', __( 'Consumer Secret', 'carrytheone' ), self::$created_key['consumer_secret'] );
						?>
					</table>
					<p>
						<?php
						/* translators: %s: the key's permission, such as "Read". */
						echo esc_html( sprintf( __( 'Permission: %s.', 'carrytheone' ), self::permissions_label( self::$created_key['permissions'] ) ) );
						?>
						<a class="button button-primary" href="<?php echo esc_url( self::URL_CONTROL_PANEL ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Open the Control Panel', 'carrytheone' ); ?></a>
					</p>
				</div>
			<?php endif; ?>

			<h2><?php esc_html_e( '1. Your CarryTheOne account', 'carrytheone' ); ?></h2>
			<p><?php esc_html_e( 'Start a free trial, or sign in if you have an account. In the Control Panel, add an integration for WooCommerce and your accounting app: it then asks for your store\'s details.', 'carrytheone' ); ?></p>
			<p>
				<a class="button button-primary" href="<?php echo esc_url( self::URL_SIGNUP ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Start a free trial', 'carrytheone' ); ?></a>
				<a class="button" href="<?php echo esc_url( self::URL_CONTROL_PANEL ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Sign in to the Control Panel', 'carrytheone' ); ?></a>
				<a class="button" href="<?php echo esc_url( self::URL_PRICING ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Pricing', 'carrytheone' ); ?></a>
			</p>

			<h2><?php esc_html_e( '2. Check your store', 'carrytheone' ); ?></h2>
			<table class="widefat striped carrytheone-checks">
				<tbody>
					<?php foreach ( $checks as $check ) : ?>
						<?php
						if ( true === $check['ok'] ) {
							$check_class = 'carrytheone-ok';
							$check_icon  = 'dashicons-yes-alt';
							$check_text  = __( 'Ready', 'carrytheone' );
						} elseif ( false === $check['ok'] ) {
							$check_class = 'carrytheone-fail';
							$check_icon  = 'dashicons-dismiss';
							$check_text  = __( 'Needs attention', 'carrytheone' );
						} else {
							$check_class = 'carrytheone-advice';
							$check_icon  = 'dashicons-info';
							$check_text  = __( 'Advice', 'carrytheone' );
						}
						?>
						<tr class="<?php echo esc_attr( $check_class ); ?>">
							<th scope="row"><?php echo esc_html( $check['label'] ); ?></th>
							<td class="carrytheone-check-status"><span class="dashicons <?php echo esc_attr( $check_icon ); ?>" aria-hidden="true"></span> <?php echo esc_html( $check_text ); ?></td>
							<td><?php echo esc_html( $check['detail'] ); ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>

			<h2><?php esc_html_e( '3. Create a key for CarryTheOne', 'carrytheone' ); ?></h2>
			<p><?php esc_html_e( 'CarryTheOne reads your orders through the WooCommerce REST API, with a key that you create and can revoke at any time. The key belongs to your WordPress user and can do what that user can do, within its permission.', 'carrytheone' ); ?></p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin.php?page=carrytheone' ) ); ?>">
				<?php wp_nonce_field( 'carrytheone_create_key' ); ?>
				<fieldset class="carrytheone-permissions">
					<legend class="screen-reader-text"><?php esc_html_e( 'Permission', 'carrytheone' ); ?></legend>
					<label><input type="radio" name="carrytheone_permissions" value="read" checked="checked" /> <?php esc_html_e( 'Read: CarryTheOne can read your orders, customers, products and settings but change nothing (recommended).', 'carrytheone' ); ?></label><br />
					<label><input type="radio" name="carrytheone_permissions" value="read_write" /> <?php esc_html_e( 'Read/Write: only if you use CarryTheOne\'s Live Inventory Sync, which updates your stock levels from your accounting app.', 'carrytheone' ); ?></label>
				</fieldset>
				<p><button type="submit" name="carrytheone_create_key" value="1" class="button button-primary"><?php esc_html_e( 'Create key', 'carrytheone' ); ?></button></p>
			</form>

			<h2><?php esc_html_e( '4. Enter your store\'s details in CarryTheOne', 'carrytheone' ); ?></h2>
			<p><?php esc_html_e( 'When the Control Panel asks for your store, enter this address as the WordPress Site URL, with the consumer key and consumer secret of your key.', 'carrytheone' ); ?></p>
			<table class="form-table" role="presentation">
				<?php self::copy_field( 'carrytheone-site-url-always', __( 'WordPress Site URL', 'carrytheone' ), $site_url ); ?>
			</table>

			<h2><?php esc_html_e( 'Keys for CarryTheOne', 'carrytheone' ); ?></h2>
			<?php if ( $keys ) : ?>
				<table class="widefat striped carrytheone-keys">
					<thead>
						<tr>
							<th scope="col"><?php esc_html_e( 'Consumer key ending in', 'carrytheone' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Permission', 'carrytheone' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Last used by CarryTheOne', 'carrytheone' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $keys as $key ) : ?>
							<tr>
								<td><code>&hellip;<?php echo esc_html( $key->truncated_key ); ?></code></td>
								<td><?php echo esc_html( self::permissions_label( $key->permissions ) ); ?></td>
								<td><?php echo esc_html( $key->last_access ? mysql2date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $key->last_access ) : __( 'Not yet', 'carrytheone' ) ); ?></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			<?php else : ?>
				<p><?php esc_html_e( 'There is no key for CarryTheOne in WooCommerce yet.', 'carrytheone' ); ?></p>
			<?php endif; ?>
			<p>
				<?php esc_html_e( 'To revoke a key, which disconnects CarryTheOne from your store, use WooCommerce\'s own list of keys.', 'carrytheone' ); ?>
				<a href="<?php echo esc_url( $keys_url ); ?>"><?php esc_html_e( 'WooCommerce > Settings > Advanced > REST API', 'carrytheone' ); ?></a>
			</p>

			<h2><?php esc_html_e( 'Order status log', 'carrytheone' ); ?></h2>
			<p><?php esc_html_e( 'The plugin records each change of an order\'s status, with its time, so that CarryTheOne can date an invoice by the moment the order reached the status you import it at, and a cancellation by the moment it was cancelled. WooCommerce itself keeps a status change only as the text of an order note. The log holds the order\'s number, the statuses and the time, and no customer details.', 'carrytheone' ); ?></p>
			<p>
				<?php
				if ( $log_started ) {
					echo esc_html(
						sprintf(
							/* translators: 1: the date and time the log started, 2: the number of status changes recorded, 3: the number of orders they belong to. */
							__( 'Recording since %1$s: %2$s status changes of %3$s orders.', 'carrytheone' ),
							get_date_from_gmt( $log_started, get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) ),
							number_format_i18n( $log_counts ? (int) $log_counts->changes : 0 ),
							number_format_i18n( $log_counts ? (int) $log_counts->orders : 0 )
						)
					);
				}
				?>
			</p>

			<h2><?php esc_html_e( 'Your data', 'carrytheone' ); ?></h2>
			<p><?php esc_html_e( 'This plugin sends nothing to CarryTheOne or anyone else and adds nothing to your shop\'s pages. Apart from the order status log, which is deleted with the plugin, it stores no settings. Once you enter a key in the Control Panel, CarryTheOne\'s servers use it to read your orders, with the customer details on them and their status changes, through the WooCommerce REST API, for as long as your integration runs.', 'carrytheone' ); ?></p>
			<p>
				<a href="<?php echo esc_url( self::URL_TERMS ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Terms and conditions', 'carrytheone' ); ?></a>
				&middot;
				<a href="<?php echo esc_url( self::URL_PRIVACY ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Privacy policy', 'carrytheone' ); ?></a>
				&middot;
				<a href="<?php echo esc_url( self::URL_CONTACT ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Contact CarryTheOne', 'carrytheone' ); ?></a>
			</p>
		</div>
		<?php
	}
}

register_activation_hook( __FILE__, array( 'CarryTheOne_Connector', 'activate' ) );
CarryTheOne_Connector::init();
CarryTheOne_Status_Log::init();
