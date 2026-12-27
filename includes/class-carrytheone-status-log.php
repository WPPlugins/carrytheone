<?php
/**
 * The order status log.
 *
 * @package CarryTheOne
 */

defined( 'ABSPATH' ) || exit;

/**
 * Records each change of an order's status, with its time, and adds an order's changes, oldest first, to the
 * WooCommerce REST API's answer for that order when the request asks for them.
 *
 * WooCommerce keeps a status change only as the text of an order note, in the store's language, and writes none
 * for some changes. CarryTheOne dates an imported invoice or a cancellation by the change that triggered it, so
 * the log keeps the statuses themselves: the order's ID, the status before and after, and the time (UTC). It
 * holds no customer details. An order created while the plugin is active starts with an entry whose "from" is
 * empty; for older orders the log starts at the first change after the plugin was activated.
 */
final class CarryTheOne_Status_Log {

	/**
	 * The version of the log's table, kept in an option to update the table when it changes.
	 */
	const DB_VERSION        = '1';
	const DB_VERSION_OPTION = 'carrytheone_status_log_db_version';

	/**
	 * When the log was first set up (UTC), shown on the plugin's page.
	 */
	const STARTED_OPTION = 'carrytheone_status_log_started';

	/**
	 * The REST API parameter that asks for an order's status changes, and the field that holds them in the answer.
	 */
	const REST_FIELD = 'carrytheone_status_history';

	/**
	 * Statuses of an order not yet placed (the block checkout's, or one started in the admin): not logged. A change
	 * from one of them is the order's creation.
	 */
	const DRAFT_STATUSES = array( 'checkout-draft', 'auto-draft', 'draft', 'new' );

	/**
	 * Registers the hooks.
	 */
	public static function init() {
		add_action( 'plugins_loaded', array( __CLASS__, 'maybe_install' ) );
		add_action( 'woocommerce_new_order', array( __CLASS__, 'order_created' ), 10, 2 );
		add_action( 'woocommerce_order_status_changed', array( __CLASS__, 'status_changed' ), 10, 3 );
		add_action( 'woocommerce_before_trash_order', array( __CLASS__, 'order_trashed' ), 10, 2 );
		add_action( 'woocommerce_untrash_order', array( __CLASS__, 'order_untrashed' ), 10, 2 );
		add_action( 'untrashed_post', array( __CLASS__, 'post_untrashed' ), 10, 2 );
		add_action( 'woocommerce_before_delete_order', array( __CLASS__, 'order_deleted' ), 10, 2 );
		add_filter( 'woocommerce_rest_prepare_shop_order_object', array( __CLASS__, 'add_to_response' ), 10, 3 );
	}

	/**
	 * The log's table.
	 *
	 * @return string
	 */
	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'carrytheone_status_log';
	}

	/**
	 * Creates or updates the table, on activation and after an update of the plugin.
	 */
	public static function maybe_install() {
		if ( self::DB_VERSION === get_option( self::DB_VERSION_OPTION ) ) {
			return;
		}
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta(
			'CREATE TABLE ' . self::table() . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  order_id bigint(20) unsigned NOT NULL,
  status_from varchar(40) NOT NULL DEFAULT '',
  status_to varchar(40) NOT NULL,
  date_gmt datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY order_id (order_id,id)
) " . $wpdb->get_charset_collate() . ';'
		);
		add_option( self::STARTED_OPTION, current_time( 'mysql', true ), '', false );
		update_option( self::DB_VERSION_OPTION, self::DB_VERSION );
	}

	/**
	 * Adds an entry, unless the order's last entry already ends in the same status (WooCommerce can report one
	 * change through two hooks: a new order and its first status change, or the two order stores kept in step),
	 * or the status is a draft's.
	 *
	 * @param int    $order_id The order.
	 * @param string $from     The status before, without "wc-"; empty for a new order.
	 * @param string $to       The status after, without "wc-".
	 */
	public static function record( $order_id, $from, $to ) {
		global $wpdb;
		$order_id = absint( $order_id );
		$from     = 0 === strpos( (string) $from, 'wc-' ) ? substr( (string) $from, 3 ) : (string) $from;
		$to       = 0 === strpos( (string) $to, 'wc-' ) ? substr( (string) $to, 3 ) : (string) $to;
		if ( ! $order_id || '' === $to || in_array( $to, self::DRAFT_STATUSES, true ) ) {
			return;
		}
		if ( in_array( $from, self::DRAFT_STATUSES, true ) ) {
			$from = '';
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table, read at the moment of the change.
		$last = $wpdb->get_var( $wpdb->prepare( 'SELECT status_to FROM %i WHERE order_id = %d ORDER BY id DESC LIMIT 1', self::table(), $order_id ) );
		if ( $last === $to ) {
			return;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- the plugin's own table.
		$wpdb->insert(
			self::table(),
			array(
				'order_id'    => $order_id,
				'status_from' => substr( $from, 0, 40 ),
				'status_to'   => substr( $to, 0, 40 ),
				'date_gmt'    => current_time( 'mysql', true ),
			),
			array( '%d', '%s', '%s', '%s' )
		);
	}

	/**
	 * A new order: WooCommerce calls it when the order is created, or when a draft (the block checkout's, or one
	 * started in the admin) becomes an order. The status is read as displayed: an order created with none has
	 * WooCommerce's default ("pending").
	 *
	 * @param int      $order_id The order.
	 * @param WC_Order $order    The order.
	 */
	public static function order_created( $order_id, $order = null ) {
		if ( $order instanceof WC_Order ) {
			self::record( $order_id, '', $order->get_status() );
		}
	}

	/**
	 * A change of status.
	 *
	 * @param int    $order_id The order.
	 * @param string $from     The status before.
	 * @param string $to       The status after.
	 */
	public static function status_changed( $order_id, $from, $to ) {
		self::record( $order_id, $from, $to );
	}

	/**
	 * An order moved to the bin.
	 *
	 * @param int      $order_id The order.
	 * @param WC_Order $order    The order, before the move.
	 */
	public static function order_trashed( $order_id, $order = null ) {
		self::record( $order_id, $order instanceof WC_Order ? $order->get_status() : '', 'trash' );
	}

	/**
	 * An order restored from the bin, with High-Performance Order Storage.
	 *
	 * @param int    $order_id        The order.
	 * @param string $previous_status The status it is restored to.
	 */
	public static function order_untrashed( $order_id, $previous_status ) {
		self::record( $order_id, 'trash', $previous_status );
	}

	/**
	 * An order restored from the bin, with orders stored as posts.
	 *
	 * @param int    $post_id         The post.
	 * @param string $previous_status The status it is restored to.
	 */
	public static function post_untrashed( $post_id, $previous_status = '' ) {
		if ( 'shop_order' === get_post_type( $post_id ) ) {
			self::record( $post_id, 'trash', $previous_status );
		}
	}

	/**
	 * An order deleted for good.
	 *
	 * @param int      $order_id The order.
	 * @param WC_Order $order    The order, before the deletion.
	 */
	public static function order_deleted( $order_id, $order = null ) {
		self::record( $order_id, $order instanceof WC_Order ? $order->get_status() : '', 'deleted' );
	}

	/**
	 * Adds the order's status changes, oldest first, to the REST API's answer when the request asks for them
	 * (carrytheone_status_history=1). WooCommerce has already checked that the key or user may read the order.
	 *
	 * @param WP_REST_Response $response The answer for one order.
	 * @param WC_Order         $order    The order.
	 * @param WP_REST_Request  $request  The request.
	 * @return WP_REST_Response
	 */
	public static function add_to_response( $response, $order, $request ) {
		if ( ! $response instanceof WP_REST_Response || ! $order instanceof WC_Order || ! $request instanceof WP_REST_Request || ! rest_sanitize_boolean( $request->get_param( self::REST_FIELD ) ) ) {
			return $response;
		}
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table, read for an API request.
		$rows    = $wpdb->get_results( $wpdb->prepare( 'SELECT id, status_from, status_to, date_gmt FROM %i WHERE order_id = %d ORDER BY id ASC', self::table(), $order->get_id() ) );
		$history = array();
		foreach ( (array) $rows as $row ) {
			$history[] = array(
				'id'       => (int) $row->id,
				'from'     => (string) $row->status_from,
				'to'       => (string) $row->status_to,
				'date_gmt' => mysql_to_rfc3339( $row->date_gmt ),
			);
		}
		$data                     = $response->get_data();
		$data[ self::REST_FIELD ] = $history;
		$response->set_data( $data );
		return $response;
	}
}
