<?php

defined( 'ABSPATH' ) or die( 'No script kiddies please!' );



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
  
  // build properties for profile and event
  $profile_and_event_properties = [
    "Membership_Plan" => $member_plan,
    "Membership_Status" => $member_status,
  ];
  if (!empty($member_product)) {
    $profile_and_event_properties['Membership_Product'] = $member_product->get_name();
  }

  if (!empty($member_order) && function_exists('wcs_get_subscriptions_for_order')) {
    
    $subs = wcs_get_subscriptions_for_order( $member_order, array('product_id' => $member_product->get_variation_id() )  ); // , 'order_type' => 'any'
    if (!empty($subs) && count($subs) > 0) {
      $sub = array_shift($subs);
      $profile_and_event_properties = kwms_add_subscription_properties($profile_and_event_properties, $sub);
    }
  }  
  
  $success = kwms_klaviyo_profile_import($user_id, $user_info, $profile_and_event_properties);
  if ($success === false) {
    return false;
  }
  
  if ($event) {
    kwms_member_change_event_to_klaviyo($user_id, $user_info->user_email, $profile_and_event_properties);
  }
  

}

function kwms_klaviyo_profile_import($user_id, $user_info, $profile_and_event_properties) {
    if (!kwms_ready()) {
        return;
    }
    
    $profile_params = [
        'type' => 'profile',
        'attributes' => [
          "properties" => $profile_and_event_properties,
          //"external_id" => $user_id,
          "email" => $user_info->user_email,
          "first_name" => $user_info->first_name,
          "last_name" => $user_info->last_name
        ]
      ];
      if ( kwms_sync_external_id() ) {
        $profile_params['attributes']['external_id'] = $user_id;
      }

    $url = KWMS_API_URL . '/api/profile-import';
  $headers = array(
    'Content-Type' => 'application/json',
    'Authorization' => 'Klaviyo-API-Key ' . kwms_api_key(), 
    'revision' => KWMS_API_REVISION
  );
  $response = \WpOrg\Requests\Requests::post($url, $headers, json_encode(['data' => $profile_params]));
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

// this function will batch update all memberships for a given plan to klaviyo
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
