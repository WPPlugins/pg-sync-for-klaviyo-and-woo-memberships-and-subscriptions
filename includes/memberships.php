<?php

defined( 'ABSPATH' ) or die( 'No script kiddies please!' );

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
