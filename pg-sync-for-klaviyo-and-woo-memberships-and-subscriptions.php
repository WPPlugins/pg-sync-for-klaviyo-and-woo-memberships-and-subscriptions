<?php
/**
* Plugin Name: PG Sync for Klaviyo and Woo Memberships and Subscriptions
* Description: A simple lightweight plugin to synch Woo Members and Subscribers to Klaviyo
* Version: 0.6
* Author: Peter Gerard
* Author URI: https://pgerard.com/wordpress
* Text Domain: pg-sync-for-klaviyo-and-woo-memberships-and-subscriptions
* License: GPLv3
* License URI: https://www.gnu.org/licenses/gpl-3.0.html
* Requires Plugins: woocommerce
*/

defined( 'ABSPATH' ) or die( 'No script kiddies please!' );

require_once( plugin_dir_path( __FILE__ ) . '/libraries/action-scheduler/action-scheduler.php' );



/* SETTINGS PAGE */

/**
 * adds page to the Settings menu
 * 
 * @since 0.1
 * 
 * @return nothing
 */
function kwms_settings_page() {
	add_submenu_page(
		'options-general.php', // top level menu page
		'Sync for Klaviyo and Woo Memberships and Subscriptions', // title of the settings page
		'Sync Klaviyo Memberships', // title of the submenu
		'manage_options', // capability of the user to see this page
		'kwms-settings-page', // slug of the settings page
		'kwms_settings_page_html' // callback function to be called when rendering the page
	);
	add_action('admin_init', 'kwms_settings_init');
}
add_action('admin_menu', 'kwms_settings_page');

function kwms_settings_init() {
	add_settings_section(
		'kwms-settings-section', // id of the section
		'Klaviyo Sync Settings', // title to be displayed
		'', // callback function to be called when opening section
		'kwms-settings-page' // page on which to display the section, this should be the same as the slug used in add_submenu_page()
	);

	// register the setting
	register_setting(
		'kwms-settings-page', // option group
		'kwms_api_key',
    ['sanitize_callback' => 'kwms_sanitize_api_key']
	);

	add_settings_field(
		'kwms-api-key', // id of the settings field
		'Klaviyo Private API Key', // title
		'kwms_api_key_settings_cb', // callback function
		'kwms-settings-page', // page on which settings display
		'kwms-settings-section' // section on which to show settings
	);

	// register the setting
	register_setting(
		'kwms-settings-page', // option group
		'kwms_sync_external_id',
    ['sanitize_callback' => 'kwms_sanitize_boolint']
	);

	add_settings_field(
		'kwms-sync-external-id', // id of the settings field
		'Sync External ID', // title
		'kwms_sync_external_id_settings_cb', // callback function
		'kwms-settings-page', // page on which settings display
		'kwms-settings-section' // section on which to show settings
	);

  // register the setting
	register_setting(
		'kwms-settings-page', // option group
		'kwms_list_id',
    ['sanitize_callback' => 'kwms_sanitize_text']
	);

	add_settings_field(
		'kwms-list-id', // id of the settings field
		'Klaviyo Primary List ID', // title
		'kwms_list_id_settings_cb', // callback function
		'kwms-settings-page', // page on which settings display
		'kwms-settings-section' // section on which to show settings
	);


  // register the setting
	register_setting(
		'kwms-settings-page', // option group
		'kwms_segment_id',
    ['sanitize_callback' => 'kwms_sanitize_text']
	);

	add_settings_field(
		'kwms-segment-id', // id of the settings field
		'Klaviyo Primary Segment ID', // title
		'kwms_segment_id_settings_cb', // callback function
		'kwms-settings-page', // page on which settings display
		'kwms-settings-section' // section on which to show settings
	);
  
}
function kwms_sanitize_api_key( $value ) {
  return preg_replace("/[^a-z0-9_]/", '', $value);
}
function kwms_sanitize_boolint( $value ) {
  if ((int)$value == 1) {
    return 1;
  }
  else {
    return 0;
  }
}

function kwms_sanitize_text( $value ) {
  return preg_replace("/[^A-Za-z0-9_-]/", '', $value);
}

function kwms_api_key_settings_cb() {
	$kwms_api_key = get_option('kwms_api_key', '');
	?>
    <div>
        <input id="kwms-api-key" type="password" name="kwms_api_key" value="<?php echo esc_attr($kwms_api_key); ?>">
        <br/><a href="https://www.klaviyo.com/settings/account/api-keys" target="_blank">Create a Private Key here.</a> Leave the Access Level on "Custom" and select "Full Access" for Events, Metrics and Profiles plus "Read Access" for Lists and Segments. You can leave everything else on "No Access".
    </div>
  <?php
}

function kwms_sync_external_id_settings_cb() {  
	?>
    <div>
        <input id="kwms-api-key" type="checkbox" name="kwms_sync_external_id" value="1" <?php 
        if ( kwms_sync_external_id() ) {
          echo ' checked="checked"';
        }
        ?>> Enable this if you want to use the Wordpress User ID as the Klaviyo External ID. If you already have different External IDs in Klaviyo, don't enable this to avoid duplicate profiles.
    </div>
  <?php
}

function kwms_list_id_settings_cb() {  
	?>
    <div>
        <input id="kwms-api-key" type="text" name="kwms_list_id" value="<?php 
        echo esc_attr(get_option('kwms_list_id', ''));
        ?>">
    </div>
  <?php
}

function kwms_segment_id_settings_cb() {  
	?>
    <div>
        <input id="kwms-api-key" type="text" name="kwms_segment_id" value="<?php 
        echo esc_attr(get_option('kwms_segment_id', ''));
        ?>">
    </div>
  <?php
}

function kwms_sync_external_id() {
  $kwms_sync_external_id = esc_attr(get_option('kwms_sync_external_id', 0));
  if ((int)$kwms_sync_external_id == 1) {
    return true;
  }
  else {
    return false;
  }
}

function kwms_api_key() {
  $kwms_api_key = esc_attr(get_option('kwms_api_key', ''));
  return $kwms_api_key;
}

function kwms_list_id() {
  $kwms_list_id = esc_attr(get_option('kwms_list_id', ''));
  return $kwms_list_id;
}

function kwms_segment_id() {
  $kwms_segment_id = esc_attr(get_option('kwms_segment_id', ''));
  return $kwms_segment_id;
}

function kwms_ready() {
  if (!empty(kwms_api_key())) {
    return true;
  }
  else {
    return false;
  }
}

/**
 * this is the page display function that shows all the data
 * 
 * @since 0.1
 * 
 * @return nothing
 */
function kwms_settings_page_html() {
	// check user capabilities
	if (!current_user_can('manage_options')) {
		return;
	}
  
  if (!empty($_GET["batch"])) {
    check_admin_referer('kwms_batch');
    if ($_GET["batch"]!="kill") {
      $plan_id = (int)esc_html(sanitize_text_field($_GET["batch"]));
      if ($plan_id > 0) {
        $batch_count = kwms_batch_update_members($plan_id);
        $notice = "BATCH STARTED for $batch_count users for $plan_id";
      }
      else {
        $notice = "Plan ID invalid.";
      }
    }
    else {
      // kill all active jobs
      as_unschedule_all_actions('kwms_sync_user_to_klaviyo_job');
      $notice = "All sync jobs deleted.";
    }
    wp_redirect( add_query_arg( array('page' => 'kwms-settings-page', 'notice'=> $notice), admin_url( 'admin.php' ) ) );
    exit();
  }
  
  if (!empty($_GET['notice'])) {
    ?>
    <div class="error">
      <p><?php echo esc_html(sanitize_text_field( $_GET['notice'] )); ?></p>
    </div>
    <?php
  }
  
  ?>
  <div class="wrap">
      <?php settings_errors();?>
  </div>
  
  <h1>Sync Klaviyo with WooCommerce Memberships and Subscriptions</h1>
  
  <div class="wrap">
      <form method="POST" action="options.php">
	    <?php settings_fields('kwms-settings-page');?>
	    <?php do_settings_sections('kwms-settings-page')?>
	    <?php submit_button();?>
      </form>
  </div>
  List size: <?php echo esc_html(kwms_get_list_size(kwms_list_id())); ?>
  Segment size: <?php echo esc_html(kwms_get_segment_size(kwms_segment_id())); ?>
  <div>
    <p>
      
      <?php
      $scheduled_jobs = as_get_scheduled_actions(array('hook' => 'kwms_sync_user_to_klaviyo_job', 'status' => ActionScheduler_Store::STATUS_PENDING, 'per_page' => 100000), 'ids');
      $job_count = count($scheduled_jobs);
      echo esc_html($job_count). " jobs scheduled.";
      if ($job_count > 0) : ?>
        <a href="<?php echo esc_url(wp_nonce_url( add_query_arg( array('page' => 'kwms-settings-page', 'batch'=> 'kill'), admin_url( 'admin.php' ) ), 'kwms_batch' )); ?>">Cancel all jobs</a>
      <?php endif;
      
      if ( $job_count < 10 && kwms_ready() ) :
        // TODO only have one plan selected for synching?
        $all_plans = wc_memberships_get_membership_plans();
        ?>
        <form method="GET" action="<?php echo esc_url(admin_url( 'admin.php' )); ?>">
          <?php wp_nonce_field('kwms_batch'); ?>
          <input type="hidden" name="page" value="kwms-settings-page" />
          <label for="batch_id">Membership Plan:</label> 
          <select id="batch_id" name="batch">
            <?php
            foreach( $all_plans as $plan_id => $plan ) {
              echo "<option value=\"" . esc_attr($plan_id) . "\">" . esc_html($plan->name) . "</option>";
            }
            ?>
          </select>
          <input type="submit" value="Start Batch" class="button button-secondary" />
        </form>
      <?php endif; ?>
      
    </p>
  </div>
  
  <?php
  
}

define('KWMS_SYNC_DELAY_MINS',5);
define('KWMS_API_URL','https://a.klaviyo.com');
define('KWMS_API_REVISION','2025-01-15');

// these two functions ensure that when a plan is started or status changed, we also update in klaviyo
add_action('wc_memberships_user_membership_status_changed', 'kwms_membership_change_sync', 10, 3);
function kwms_membership_change_sync( $user_membership, $old_status, $new_status ) {
  if (!kwms_ready()) {
    return;
  }
  $plan = $user_membership->get_plan();
  
  $user_id = $user_membership->get_user_id();
  
  kwms_plugin_log( 'Attempting post membership-CHANGE sync for user ID '.$user_id . " new status: " . $new_status, 'DEBUG' );
  
  if ( false === as_has_scheduled_action( 'kwms_sync_user_to_klaviyo_job', array($user_id, $user_membership->get_id(), true) ) ) {
    // let's delay the sync for 5 minutes in case there are several changes rapidly
    as_schedule_single_action( time()+(60*KWMS_SYNC_DELAY_MINS), 'kwms_sync_user_to_klaviyo_job', array($user_id, $user_membership->get_id(), true) );
  }
  
}

add_action('wc_memberships_user_membership_saved', 'kwms_membership_saved_sync', 10, 2);
function kwms_membership_saved_sync( $membership_plan, $args ) {
  if (!kwms_ready()) {
    return;
  }
  // new membership begun
  if (!$membership_plan) {
    // plan is false
    return;
  }
  // $args['is_update']
  // $args['user_membership_id']
  // $args['user_id']
  // 
  
  $user_membership = new WC_Memberships_User_Membership($args['user_membership_id']);
  $new_status = $user_membership->get_status();
  
  kwms_membership_change_sync( $user_membership, 'UNKNOWN', $new_status );
  
}


add_action('woocommerce_subscription_payment_complete','kwms_sub_payment_complete', 10, 1);
function kwms_sub_payment_complete($subscription) {
  if ( false === as_has_scheduled_action( 'kwms_sub_renewal_event_to_klaviyo_job', array($subscription->get_id(), "Complete") ) ) {
    as_enqueue_async_action( 'kwms_sub_renewal_event_to_klaviyo_job', array($subscription->get_id(), "Complete") );
  }
}

add_action('woocommerce_subscription_renewal_payment_failed','kwms_sub_renewal_payment_failed',10,1);
function kwms_sub_renewal_payment_failed($subscription) {
  if ( false === as_has_scheduled_action( 'kwms_sub_renewal_event_to_klaviyo_job', array($subscription->get_id(), "Failure") ) ) {
    as_enqueue_async_action( 'kwms_sub_renewal_event_to_klaviyo_job', array($subscription->get_id(), "Failure") );
  }
}


// TODO https://woocommerce.com/document/subscriptions/develop/action-reference/ subscription status change, and switch

// this function adds an event when a subscription renewal event occurs, either Completion or Failure:
// action for backgrounding
add_action('kwms_sub_renewal_event_to_klaviyo_job', 'kwms_sub_renewal_event_to_klaviyo', 10, 3);
function kwms_sub_renewal_event_to_klaviyo($subscription_id,$type) {
  if (!kwms_ready() || !function_exists('wcs_get_subscription')) {
    return;
  }
  
  $sub = wcs_get_subscription( $subscription_id );
  $user_id = $sub->get_user_id();
  $user_info = get_userdata($user_id);
  
  // EVENT

  $event_data = [
      "type" => "event",
      "attributes" => [
        "properties" => [
          'Subscription_Status' => $sub->get_status(),
          'Subscription_Period' => $sub->get_billing_period(),
          'Subscription_Interval' => $sub->get_billing_interval(),
          'Subscription_End_Date' => $sub->get_date('end'),
          'Subscription_Created_Date' => $sub->get_date('date_created'),
        ],
        "metric" => [
          "data" => [
            "type" => "metric",
            "attributes" => [
              "name" => "Subscription Renewal Payment ".$type
            ]
          ]
        ],
        "profile" => [
          "data" => [
            "type" => "profile",
            "attributes" => [
              "email" => $user_info->user_email,
              //"external_id" => $user_id
            ]
          ]
        ]
      ]
    ];
  if ( kwms_sync_external_id() ) {
    $event_data['attributes']['profile']['data']['attributes']['external_id'] = $user_id;
  }
  
  $url = KWMS_API_URL . '/api/events';
  $headers = array(
    'Content-Type' => 'application/json',
    'Authorization' => 'Klaviyo-API-Key ' . kwms_api_key(), 
    'revision' => KWMS_API_REVISION
  );
  $response = \WpOrg\Requests\Requests::post($url, $headers, json_encode(['data' => $event_data]));
  $body = json_decode($response->body);
  if ( $response->success && empty($body->errors) ) {
    kwms_plugin_log( 'Req - Sent Klaviyo event' , 'NOTICE' );
    kwms_plugin_log( 'klaviyo event API response:', 'DEBUG' );
    kwms_plugin_log( $response->body, 'DEBUG' );
  }
  else {
    kwms_plugin_log( 'Req - API Error ' . $response->status_code . ' on POST /events', 'ERROR' );
    kwms_plugin_log( 'klaviyo event API response:', 'ERROR' );
    kwms_plugin_log( $response->body, 'ERROR' );
    return false;
  }

  

}


// this function will either add a user or update a user on klaviyo
// action for backgrounding
add_action('kwms_sync_user_to_klaviyo_job', 'kwms_sync_user_to_klaviyo', 10, 3);
function kwms_sync_user_to_klaviyo($user_id, $user_membership_id, $event = false) {
  if (!kwms_ready()) {
    return;
  }
  
  
  $user_membership = new WC_Memberships_User_Membership($user_membership_id);
  if (empty($user_id)) {
    $user_id = $user_membership->get_user_id();
  }
  
  $user_info = get_userdata($user_id);
  
  $plan = $user_membership->get_plan();
  $member_plan = $plan->get_name();
  $member_status = $user_membership->get_status();
  $member_product = $user_membership->get_product(true);
  $member_order = $user_membership->get_order();
  
  $data_params = [
    'type' => 'profile',
    'attributes' => [
      "properties" => [
              "Membership_Plan" => $member_plan,
              "Membership_Status" => $member_status
            ],
      //"external_id" => $user_id,
      "email" => $user_info->user_email,
      "first_name" => $user_info->first_name,
      "last_name" => $user_info->last_name
    ]
  ];
  if ( kwms_sync_external_id() ) {
    $data_params['attributes']['external_id'] = $user_id;
  }
  
  if (!empty($member_product)) {
    $data_params['attributes']['properties']['Membership_Product'] = $member_product->get_name();
  }
  if (!empty($member_order) && function_exists('wcs_get_subscriptions_for_order')) {
    
    $subs = wcs_get_subscriptions_for_order( $member_order, array('product_id' => $member_product->get_variation_id() )  ); // , 'order_type' => 'any'
    if (!empty($subs) && count($subs) > 0) {
      $sub = array_shift($subs);
      
      //$data_params['attributes']['properties']['Membership_Paid_Date'] = $member_order->get_date_paid();
      if (!empty($sub)) {
        $data_params['attributes']['properties']['Subscription_Status'] = $sub->get_status();
        $data_params['attributes']['properties']['Subscription_Period'] = $sub->get_billing_period();
        $data_params['attributes']['properties']['Subscription_Interval'] = $sub->get_billing_interval();
        $data_params['attributes']['properties']['Subscription_End_Date'] = $sub->get_date('end');
        $data_params['attributes']['properties']['Subscription_Created_Date'] = $sub->get_date('date_created');
        $data_params['attributes']['properties']['Subscription_Paid_Date'] = $sub->get_date('date_paid');
        $data_params['attributes']['properties']['Subscription_Last_Order_Date'] = $sub->get_date('last_order_date_created');
        $data_params['attributes']['properties']['Subscription_Last_Order_Paid_Date'] = $sub->get_date('last_order_date_paid');
        $data_params['attributes']['properties']['Subscription_Next_Payment_Date'] = $sub->get_date('next_payment');
        $data_params['attributes']['properties']['Subscription_Trial_End_Date'] = $sub->get_date('trial_end');
        $data_params['attributes']['properties']['Subscription_Amount'] = $sub->get_total();
        $data_params['attributes']['properties']['Subscription_Manual_Renewal'] = $sub->is_manual();
      }
    }
  }
  
  $url = KWMS_API_URL . '/api/profile-import';
  $headers = array(
    'Content-Type' => 'application/json',
    'Authorization' => 'Klaviyo-API-Key ' . kwms_api_key(), 
    'revision' => KWMS_API_REVISION
  );
  $response = \WpOrg\Requests\Requests::post($url, $headers, json_encode(['data' => $data_params]));
  $body = json_decode($response->body);
  if ( $response->success && empty($body->errors) && !empty($body) && !empty($body->data) && !empty($body->data->id) ) {
    kwms_plugin_log( 'Req - Added/updated Klaviyo profile  ' . $body->data->id , 'NOTICE' );
    kwms_plugin_log( 'klaviyo customer create/update API response:', 'DEBUG' );
    kwms_plugin_log( $response->body, 'DEBUG' );
  }
  else {
    kwms_plugin_log( 'Req - API Error ' . $response->status_code . ' on POST /profile-import', 'ERROR' );
    kwms_plugin_log( 'klaviyo customer create/update API response:', 'ERROR' );
    kwms_plugin_log( $response->body, 'ERROR' );
    return false;
  }
  
  if ($event) {
    kwms_member_change_event_to_klaviyo($user_id, $user_info->user_email, $data_params['attributes']['properties']);
  }
  

}


// this function will send an EVENT to klaviyo
// action for backgrounding
add_action('kwms_member_change_event_to_klaviyo_job', 'kwms_member_change_event_to_klaviyo', 10, 3);
function kwms_member_change_event_to_klaviyo($user_id, $user_email, $event_properties) {
  if (!kwms_ready()) {
    return;
  }

  // EVENT

  $event_data = [
      "type" => "event",
      "attributes" => [
        "properties" => $event_properties,
        "metric" => [
          "data" => [
            "type" => "metric",
            "attributes" => [
              "name" => "Membership Status Changed"
            ]
          ]
        ],
        "profile" => [
          "data" => [
            "type" => "profile",
            "attributes" => [
              "email" => $user_email,
              //"external_id" => $user_id
            ]
          ]
        ]
      ]
    ];
  if ( kwms_sync_external_id() ) {
    $event_data['attributes']['profile']['data']['attributes']['external_id'] = $user_id;
  }
  
  $url = KWMS_API_URL . '/api/events';
  $headers = array(
    'Content-Type' => 'application/json',
    'Authorization' => 'Klaviyo-API-Key ' . kwms_api_key(), 
    'revision' => KWMS_API_REVISION
  );
  $response = \WpOrg\Requests\Requests::post($url, $headers, json_encode(['data' => $event_data]));
  $body = json_decode($response->body);
  if ( $response->success && empty($body->errors) ) {
    kwms_plugin_log( 'Req - Sent Klaviyo event' , 'NOTICE' );
    kwms_plugin_log( 'klaviyo event API response:', 'DEBUG' );
    kwms_plugin_log( $response->body, 'DEBUG' );
  }
  else {
    kwms_plugin_log( 'Req - API Error ' . $response->status_code . ' on POST /events', 'ERROR' );
    kwms_plugin_log( 'klaviyo event API response:', 'ERROR' );
    kwms_plugin_log( $response->body, 'ERROR' );
    return false;
  }

}

// this function will either add a user or update a user on klaviyo
// action for backgrounding
add_action('kwms_batch_update_members_job', 'kwms_batch_update_members', 10, 1);
function kwms_batch_update_members($plan_id) {
  if (!kwms_ready()) {
    return;
  }
  kwms_plugin_log( 'Starting batch synch for all Memberships to Klaviyo', 'NOTICE' );
  
  // get all memberships:
	$posts_args = array(
		'post_type'   => 'wc_user_membership',
    'post_status' => 'any',
    'post_parent' => $plan_id,
    'nopaging'    => true,
    'fields' => 'ids'
	);
  $posts = get_posts( $posts_args );
  
  foreach($posts as $post) {
    if ( false === as_has_scheduled_action( 'kwms_sync_user_to_klaviyo_job', array(null, $post) ) ) {
      // enqueing with low priority of 200
      as_enqueue_async_action( 'kwms_sync_user_to_klaviyo_job', array(null, $post), '', false, 200 );
    }
  }
  return count($posts);
  
}

function kwms_get_list_size($list_id) {
  if (!kwms_ready() || empty($list_id)) {
    return;
  }
  $list_size = get_transient('kwms_list_size_'.$list_id);
  if (!empty($list_size)) {
    return $list_size;
  }
  $url = KWMS_API_URL . '/api/lists/'.$list_id.'?additional-fields[list]=profile_count';
  $headers = array(
    'Content-Type' => 'application/json',
    'Authorization' => 'Klaviyo-API-Key ' . kwms_api_key(), 
    'revision' => KWMS_API_REVISION
  );
  $response = \WpOrg\Requests\Requests::get($url, $headers);
  $body = json_decode($response->body);
  if ( $response->success && empty($body->errors) ) {
    kwms_plugin_log( 'Req - Sent Klaviyo list size request' , 'NOTICE' );
    kwms_plugin_log( 'klaviyo list size API response:', 'DEBUG' );
    kwms_plugin_log( $response->body, 'DEBUG' );
    $list_size = $body->data->attributes->profile_count;
    set_transient('kwms_list_size_'.$list_id, $list_size, 60*60*12);
    return $list_size;
  }
  else {
    kwms_plugin_log( 'Req - API Error ' . $response->status_code . ' on GET /lists/'.$list_id.'?additional-fields[list]=profile_count', 'ERROR' );
    kwms_plugin_log( 'klaviyo list size API response:', 'ERROR' );
    kwms_plugin_log( $response->body, 'ERROR' );
    return false;
  }

}

function kwms_get_segment_size($segment_id) {
  if (!kwms_ready() || empty($segment_id)) {
    return;
  }
  $segment_size = get_transient('kwms_segment_size_'.$segment_id);
  if (!empty($segment_size)) {
    return $segment_size;
  }
  $url = KWMS_API_URL . '/api/segments/'.$segment_id.'?additional-fields[segment]=profile_count';
  $headers = array(
    'Content-Type' => 'application/json',
    'Authorization' => 'Klaviyo-API-Key ' . kwms_api_key(), 
    'revision' => KWMS_API_REVISION
  );
  $response = \WpOrg\Requests\Requests::get($url, $headers);
  $body = json_decode($response->body);
  if ( $response->success && empty($body->errors) ) {
    kwms_plugin_log( 'Req - Sent Klaviyo segment size request' , 'NOTICE' );
    kwms_plugin_log( 'klaviyo segment size API response:', 'DEBUG' );
    kwms_plugin_log( $response->body, 'DEBUG' );
    $segment_size = $body->data->attributes->profile_count;
    set_transient('kwms_segment_size_'.$segment_id, $segment_size, 60*60*12);
    return $segment_size;
  }
  else {
    kwms_plugin_log( 'Req - API Error ' . $response->status_code . ' on GET /segments/'.$segment_id.'?additional-fields[segment]=profile_count', 'ERROR' );
    kwms_plugin_log( 'klaviyo segment size API response:', 'ERROR' );
    kwms_plugin_log( $response->body, 'ERROR' );
    return false;
  }

}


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



