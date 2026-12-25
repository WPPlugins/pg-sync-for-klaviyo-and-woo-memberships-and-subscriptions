<?php
/**
* Plugin Name: PG Sync for Klaviyo and Woo Memberships and Subscriptions
* Description: A simple lightweight plugin to synch Woo Members and Subscribers to Klaviyo
* Version: 0.9.1
* Author: Peter Gerard
* Author URI: https://pgerard.com/wordpress
* Text Domain: pg-sync-for-klaviyo-and-woo-memberships-and-subscriptions
* License: GPLv3
* License URI: https://www.gnu.org/licenses/gpl-3.0.html
* Requires Plugins: woocommerce
*/

defined( 'ABSPATH' ) or die( 'No script kiddies please!' );

require_once( plugin_dir_path( __FILE__ ) . '/libraries/action-scheduler/action-scheduler.php' );

require_once( plugin_dir_path( __FILE__ ) . '/includes/admin-settings.php' );
require_once( plugin_dir_path( __FILE__ ) . '/includes/memberships.php' );
require_once( plugin_dir_path( __FILE__ ) . '/includes/subscriptions.php' );
require_once( plugin_dir_path( __FILE__ ) . '/includes/klaviyo-sync.php' );


define('KWMS_SYNC_DELAY_MINS',5);
define('KWMS_API_URL','https://a.klaviyo.com');
define('KWMS_API_REVISION','2025-01-15');




/* Add settings link to Plugins page */
add_filter( 'plugin_action_links_pg-sync-for-klaviyo-and-woo-memberships-and-subscriptions/pg-sync-for-klaviyo-and-woo-memberships-and-subscriptions.php', 'kwms_settings_link' );
function kwms_settings_link( $links ) {
	// Build and escape the URL.
	$url = esc_url( add_query_arg(
		'page',
		'kwms-settings-page',
		get_admin_url() . 'options-general.php'
	) );
	// Create the link.
	$settings_link = "<a href='$url'>" . __( 'Settings' ) . '</a>';
	// Adds the link to the end of the array.
	array_push(
		$links,
		$settings_link
	);
	return $links;
}


/**
 * Returns log level setting for this plugin's log.
 * 
 * @since 0.1
 *
 * @return string Log level e.g. ERROR, NOTICE, DEBUG
 */
function kwms_log_level() {
  return 'NOTICE';
}

/**
 * Write an entry to a log file in the uploads directory.
 * 
 * @since 0.1
 * 
 * @param mixed $entry String or array of the information to write to the log.
 * @param string $log_level Level of log - ERROR, NOTICE, DEBUG
 * @return nothing
 */
if ( ! function_exists( 'kwms_plugin_log' ) ) {
  function kwms_plugin_log( $entry, $log_level = 'ERROR' ) { 
    
    $set_level = kwms_log_level();
    // ERROR always logged
    if ($log_level != 'ERROR' && $set_level != 'DEBUG') {
      if ($set_level == 'ERROR' && in_array($log_level, array('NOTICE','DEBUG'))) {
        return;
      }
      elseif ($set_level == 'NOTICE' && in_array($log_level, array('DEBUG'))) {
        return;
      }
    }
    
    if (function_exists('wc_get_logger')) {
      wc_get_logger()->log(
          strtolower($log_level),
          $entry,
          array(
              'source'        => 'klaviyo_woo_memberships_sync',
              'backtrace'     => true
          )
      );
      return;
    }
  }
}



