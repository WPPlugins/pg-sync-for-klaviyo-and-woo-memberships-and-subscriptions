<?php

defined( 'ABSPATH' ) or die( 'No script kiddies please!' );


// See https://woocommerce.com/document/subscriptions/develop/action-reference/  for hooks

add_action('woocommerce_subscription_payment_complete','kwms_sub_payment_complete', 10, 1);
function kwms_sub_payment_complete($subscription) {
    if (!kwms_ready()) {
        return;
    }
    // TODO identify if this is a renewal payment or a new subscription
    if ( false === as_has_scheduled_action( 'kwms_sub_event_to_klaviyo_job', array($subscription->get_id(), "Payment Complete") ) ) {
        as_enqueue_async_action( 'kwms_sub_event_to_klaviyo_job', array($subscription->get_id(), "Payment Complete") );
    }
}

add_action('woocommerce_subscription_renewal_payment_failed','kwms_sub_renewal_payment_failed',10,1);
function kwms_sub_renewal_payment_failed($subscription) {
    if (!kwms_ready()) {
        return;
      }
  if ( false === as_has_scheduled_action( 'kwms_sub_event_to_klaviyo_job', array($subscription->get_id(), "Renewal Payment Failure") ) ) {
    as_enqueue_async_action( 'kwms_sub_event_to_klaviyo_job', array($subscription->get_id(), "Renewal Payment Failure") );
  }
}


add_action('woocommerce_subscription_status_updated','kwms_sub_status_changed', 10, 3);
function kwms_sub_status_changed($subscription, $new_status, $old_status) {
    if (!kwms_ready()) {
        return;
      }
    if ( false === as_has_scheduled_action( 'kwms_sub_event_to_klaviyo_job', array($subscription->get_id(), "Status Change to ".$new_status) ) ) {
        as_enqueue_async_action( 'kwms_sub_event_to_klaviyo_job', array($subscription->get_id(), "Status Change to ".$new_status) );
    }
}

add_action('woocommerce_subscriptions_switch_completed','kwms_sub_switch_completed', 10, 1);
function kwms_sub_switch_completed($order) {
    if (!kwms_ready() || !function_exists('wcs_get_subscriptions_for_order')) {
        return;
      }
    // get subscription ID from order
    $subscriptions = wcs_get_subscriptions_for_order($order->get_id());
    
      if (!empty($subscriptions)) {
        $subscription_id = array_keys($subscriptions)[0];
      }
      if (empty($subscription_id)) {
        return;
      }
    if ( false === as_has_scheduled_action( 'kwms_sub_event_to_klaviyo_job', array($subscription_id, "Switch") ) ) {
        as_enqueue_async_action( 'kwms_sub_event_to_klaviyo_job', array($subscription_id, "Switch") );
    }
}


function kwms_add_subscription_properties($profile_and_event_properties, $sub) {
    if (!empty($sub)) {
        $profile_and_event_properties['Subscription_Status'] = $sub->get_status();
        $profile_and_event_properties['Subscription_Period'] = $sub->get_billing_period();
        $profile_and_event_properties['Subscription_Interval'] = $sub->get_billing_interval();
        $profile_and_event_properties['Subscription_End_Date'] = $sub->get_date('end');
        $profile_and_event_properties['Subscription_Created_Date'] = $sub->get_date('date_created');
        $profile_and_event_properties['Subscription_Paid_Date'] = $sub->get_date('date_paid');
        $profile_and_event_properties['Subscription_Last_Order_Date'] = $sub->get_date('last_order_date_created');
        $profile_and_event_properties['Subscription_Last_Order_Paid_Date'] = $sub->get_date('last_order_date_paid');
        $profile_and_event_properties['Subscription_Next_Payment_Date'] = $sub->get_date('next_payment');
        $profile_and_event_properties['Subscription_Trial_End_Date'] = $sub->get_date('trial_end');
        $profile_and_event_properties['Subscription_Amount'] = $sub->get_total();
        $profile_and_event_properties['Subscription_Manual_Renewal'] = $sub->is_manual();
        $profile_and_event_properties['Subscription_ID'] = $sub->get_id();
        // add subscription product name
        $subscription_items = $sub->get_items();
        if (!empty($subscription_items)) {
            $item = array_shift($subscription_items);
            $profile_and_event_properties['Subscription_Product'] = $item->get_name();            
        }
    }

    return $profile_and_event_properties;
}

// this function adds an event when a subscription event occurs, either Completion or Failure or Status Change or Switch
// action for backgrounding
add_action('kwms_sub_event_to_klaviyo_job', 'kwms_sub_event_to_klaviyo', 10, 3);
function kwms_sub_event_to_klaviyo($subscription_id, $type) {
  if (!kwms_ready() || !function_exists('wcs_get_subscription')) {
    return;
  }
  
  $sub = wcs_get_subscription( $subscription_id );
  if (empty($sub)) {
    return;
  }
  $user_id = $sub->get_user_id();
  $user_info = get_userdata($user_id);
  
  if (empty($user_id) || empty($user_info)) {
    return;
  }

  $profile_and_event_properties = [];
  $profile_and_event_properties = kwms_add_subscription_properties($profile_and_event_properties, $sub);

  // PROFILE IMPORT FIRST
  $success = kwms_klaviyo_profile_import($user_id, $user_info, $profile_and_event_properties);
  if ($success === false) {
    return false;
  }
  
  // EVENT

  $event_data = [
      "type" => "event",
      "attributes" => [
        "properties" => $profile_and_event_properties,
        "metric" => [
          "data" => [
            "type" => "metric",
            "attributes" => [
              "name" => "Subscription ".$type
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