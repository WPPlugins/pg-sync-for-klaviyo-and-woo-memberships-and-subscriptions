<?php

defined( 'ABSPATH' ) or die( 'No script kiddies please!' );

/* SETTINGS OPTIONS */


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
    return trim( sanitize_text_field( $value ) );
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

  // handle attempts to sync a single user + plan
  if (!empty($_GET["sync_user_id"]) && !empty($_GET["plan_id"])) {
    check_admin_referer('kwms_sync_user_membership');
    $user_id = absint(sanitize_text_field($_GET["sync_user_id"]));
    $plan_id = absint(sanitize_text_field($_GET["plan_id"]));
    if ($user_id > 0 && $plan_id > 0) {
      $user_membership = wc_memberships_get_user_membership( $user_id, $plan_id );
      if ($user_membership && false === as_has_scheduled_action( 'kwms_sync_user_to_klaviyo_job', array($user_id, $user_membership->get_id(), false) ) ) {
        as_enqueue_async_action( 'kwms_sync_user_to_klaviyo_job', array($user_id, $user_membership->get_id(), false) );
        $notice = "Sync started for user ".$user_id." and plan ".$plan_id." in the background.";
      }
      else {
        $notice = "Sync NOT started. Membership not found or sync in progress.";
      }
    }
    else {
      $notice = "Invalid User ID or Plan ID.";
    }
    wp_redirect( add_query_arg( array('page' => 'kwms-settings-page', 'notice'=> $notice), admin_url( 'admin.php' ) ) );
    exit();
  }
  
  // handle reqeusts to start batch syncing of a membership plan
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
    <h3>Manual Actions:</h3>
    <p>
      
      <?php
      $scheduled_jobs = as_get_scheduled_actions(array('hook' => 'kwms_sync_user_to_klaviyo_job', 'status' => ActionScheduler_Store::STATUS_PENDING, 'per_page' => 100000), 'ids');
      $job_count = count($scheduled_jobs);
      echo esc_html($job_count). " jobs scheduled.";
      if ($job_count > 0) : ?>
        <a href="<?php echo esc_url(wp_nonce_url( add_query_arg( array('page' => 'kwms-settings-page', 'batch'=> 'kill'), admin_url( 'admin.php' ) ), 'kwms_batch' )); ?>">Cancel all jobs</a>
      <?php endif;
      
      if ( kwms_ready() ) :
        // TODO only have one plan selected for synching?
        $all_plans = wc_memberships_get_membership_plans(); ?>
        <form method="GET" action="<?php echo esc_url(admin_url( 'admin.php' )); ?>">
          <?php wp_nonce_field('kwms_sync_user_membership'); ?>
          <input type="hidden" name="page" value="kwms-settings-page" />

          <label for="sync_user_id">User ID:</label> 
          <input type="number" name="sync_user_id" id="sync_user_id" />
          
          <label for="sync_user_plan_id">Membership Plan:</label> 
          <select id="sync_user_plan_id" name="plan_id">
            <?php
            foreach( $all_plans as $plan_id => $plan ) {
              echo "<option value=\"" . esc_attr($plan_id) . "\">" . esc_html($plan->name) . "</option>";
            }
            ?>
          </select>
          <input type="submit" value="Sync User" class="button button-secondary" />
        </form>
        <?php if ( $job_count < 10 ) : ?>
          <br/>
          <form method="GET" action="<?php echo esc_url(admin_url( 'admin.php' )); ?>">
            <?php wp_nonce_field('kwms_batch'); ?>
            <input type="hidden" name="page" value="kwms-settings-page" />
            <label for="batch_id">Sync all users with Membership Plan:</label> 
            <select id="batch_id" name="batch">
              <?php
              foreach( $all_plans as $plan_id => $plan ) {
                echo "<option value=\"" . esc_attr($plan_id) . "\">" . esc_html($plan->name) . "</option>";
              }
              ?>
            </select>
            <input type="submit" value="Start Batch" class="button button-secondary" />
          </form>
        <?php endif;
      endif; ?>
      
    </p>
  </div>
  
  <?php
  
}