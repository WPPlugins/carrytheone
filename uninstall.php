<?php
/**
 * Removes what CarryTheOne Accounting Connector keeps when the plug-in is deleted.
 *
 * The order status log (its table and two options) and the notice shown once after activation. Keys made for CarryTheOne are
 * WooCommerce's own and are left in place, as deleting them would stop the merchant's integration without
 * warning; they are revoked in WooCommerce > Settings > Advanced > REST API.
 *
 * @package CarryTheOne
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_transient( 'carrytheone_activation_notice' );
delete_option( 'carrytheone_status_log_db_version' );
delete_option( 'carrytheone_status_log_started' );

global $wpdb;
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- the plugin's own table, removed with the plugin.
$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'carrytheone_status_log' ) );
