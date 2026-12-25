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


/**
 * Get the WC Subscription object associated with a User Membership. 
 * If no subscription linked, looks at connected order.
 *
 * @param int|\WC_Memberships_User_Membership $user_membership User membership ID or object.
 * @return \WC_Subscription|false Returns the subscription object or false if not tied.
 */
function kwms_get_subscription_from_user_membership( $user_membership ) {
    // 1. Ensure we have the user membership ID
    $membership_id = $user_membership instanceof \WC_Memberships_User_Membership 
        ? $user_membership->get_id() 
        : (int) $user_membership;

    if ( ! $membership_id ) {
        return false;
    }

    kwms_plugin_log( "obtaining subscription for membership ".$membership_id , 'DEBUG' );

    // 2. Fetch the tied subscription ID from membership meta
    $subscription_id = get_post_meta( $membership_id, '_subscription_id', true );

    // 3. Verify WooCommerce Subscriptions is active and return the object
    if ( $subscription_id && function_exists( 'wcs_get_subscription' ) ) {
        kwms_plugin_log( "subscription found from postmeta ".$subscription_id , 'DEBUG' );
        return wcs_get_subscription( $subscription_id );
    }

    kwms_plugin_log( "NO subscription found from postmeta" , 'DEBUG' );

    // 4. Try using the order, if it exists
    $member_order = $user_membership->get_order();
    $member_product = $user_membership->get_product(true);

    if (!empty($member_order) && !empty($member_product) && function_exists('wcs_get_subscriptions_for_order')) {
    
      $subs = wcs_get_subscriptions_for_order( $member_order, array('product_id' => $member_product->get_variation_id() )  );

      kwms_plugin_log( "found ".count($subs). " subs" , 'DEBUG' );
      if (!empty($subs) && count($subs) > 0) {
        // TODO select most recent subscription
        return array_shift($subs);
      }
    }  

    return false;
}