<?php

/**
 * Plugin Name: WC Single Page Checkout (Auto Buy Now)
 * Description: Every product acts as Buy Now. Only one product allowed. Checkout on product page.
 * Version: 6.0
 */

if (!defined('ABSPATH')) exit;

/**
 * 1️⃣ Auto Add Current Product To Cart When Visiting Product Page
 */
add_action('template_redirect', function () {

  if (!is_product()) return;

  global $post;

  $product_id = $post->ID;

  if (!WC()->cart) return;

  $cart = WC()->cart->get_cart();

  // If cart already has this product only → do nothing
  if (count($cart) === 1) {
    foreach ($cart as $item) {
      if ($item['product_id'] == $product_id) {
        return;
      }
    }
  }

  // Otherwise empty cart & add this product
  WC()->cart->empty_cart();
  WC()->cart->add_to_cart($product_id);
});

/**
 * 2️⃣ Disable AJAX Add To Cart
 */
add_filter('woocommerce_product_supports', function ($supports, $feature) {
  if ($feature === 'ajax_add_to_cart') {
    return false;
  }
  return $supports;
}, 10, 2);

/**
 * 3️⃣ Remove Add To Cart Button (Optional)
 */
remove_action('woocommerce_single_product_summary', 'woocommerce_template_single_add_to_cart', 30);

/**
 * ✅ Force all checkout redirects (incl. validation errors) to stay on product page
 */
add_filter('woocommerce_get_checkout_url', function ($url) {
  if (is_product()) {
    return get_permalink(get_queried_object_id()) . '#checkout-section';
  }
  return $url;
}, 99);

/**
 * ✅ When checkout fails (validation/payment), return to product page (not /checkout/)
 */
add_filter('woocommerce_checkout_redirect_empty_cart', function ($redirect_url) {
  if (is_product()) {
    return get_permalink(get_queried_object_id()) . '#checkout-section';
  }
  return $redirect_url;
}, 99);

/**
 * ✅ If an order needs payment / payment fails, send back to product page
 */
add_filter('woocommerce_get_return_url', function ($return_url, $order) {
  if (is_product()) {
    return get_permalink(get_queried_object_id()) . '#checkout-section';
  }
  return $return_url;
}, 99, 2);



/**
 * 5️⃣ Stay On Product Page If Errors
 */
// add_action('template_redirect', function () {

//   if (!is_product()) return;

//   if (isset($_POST['woocommerce_checkout_place_order'])) {

//     if (wc_notice_count('error') > 0) {
//       wp_safe_redirect(get_permalink() . '#checkout-section');
//       exit;
//     }
//   }
// });
add_action('template_redirect', function () {
  if (!is_product()) return;

  // Checkout form submitted
  if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['woocommerce-process-checkout-nonce'])) {
    if (wc_notice_count('error') > 0) {
      wp_safe_redirect(get_permalink(get_queried_object_id()) . '#checkout-section');
      exit;
    }
  }
}, 1);

/**
 * 6️⃣ Hide Shipping Address Toggle
 */
add_filter('woocommerce_ship_to_different_address_checked', '__return_false');
add_filter('woocommerce_cart_needs_shipping_address', '__return_false');

/**
 * 6️⃣ Prevent Redirect After Order If Error Exists
 */
add_action('woocommerce_checkout_order_processed', function ($order_id, $posted_data, $order) {

  if (wc_notice_count('error') > 0) {
    return; // Stop order processing redirect
  }
}, 10, 3);

/**
 * ✅ On product page: move WooCommerce notices into our checkout section
 */
add_action('wp', function () {

  if (!is_product()) return;

  // Wooostify / WooCommerce often prints notices via this hook
  remove_action('woocommerce_before_single_product', 'woocommerce_output_all_notices', 10);

  // Some themes/plugins print notices here too
  remove_action('wp_footer', 'woocommerce_output_all_notices', 10);
  remove_action('wp_footer', 'wc_print_notices', 10);
}, 20);

/**
 * 7️⃣ Show Checkout On Product Page
 */
add_action('woocommerce_after_single_product', function () {

  echo '<div id="checkout-section" style="margin-top:40px;">';
  echo '<h3>Confirm Your Order</h3>';
  echo '<div class="checkout-notices woocommerce">';
  wc_print_notices();
  echo '</div>';
  echo do_shortcode('[woocommerce_checkout]');
  echo '</div>';
});

/**
 * 8️⃣ Auto Scroll To Checkout
 */
add_action('wp_footer', function () { ?>
  <script>
    document.addEventListener("DOMContentLoaded", function() {
      document.getElementById("checkout-section")?.scrollIntoView({
        behavior: "smooth"
      });
    });
  </script>
<?php });

/**
 * 9️⃣ Better Error Styling
 */
add_action('wp_head', function () { ?>
  <style>
    .woocommerce-invalid input,
    .woocommerce-invalid select,
    .woocommerce-invalid textarea {
      border-color: #e2401c !important;
    }

    #checkout-section {
      scroll-margin-top: 120px;
    }
  </style>
<?php });

// Replace First Name + Last Name with Full Name on Checkout
add_filter('woocommerce_checkout_fields', 'custom_full_name_checkout_field');
function custom_full_name_checkout_field($fields)
{

  // Remove default first & last name fields
  unset($fields['billing']['billing_first_name']);
  unset($fields['billing']['billing_last_name']);

  // Add Full Name field
  $fields['billing']['billing_full_name'] = array(
    'label'       => __('Full Name', 'woocommerce'),
    'placeholder' => __('Enter your full name'),
    'required'    => true,
    'class'       => array('form-row-wide'),
    'priority'    => 10,
  );

  return $fields;
}

// Save Full Name into order
add_action('woocommerce_checkout_update_order_meta', 'save_full_name_to_order');
function save_full_name_to_order($order_id)
{
  if (! empty($_POST['billing_full_name'])) {
    update_post_meta($order_id, '_billing_first_name', sanitize_text_field($_POST['billing_full_name']));
    update_post_meta($order_id, '_billing_last_name', '');
  }
}

// Make Phone Number Mandatory in WooCommerce Checkout
add_filter('woocommerce_checkout_fields', 'custom_make_phone_required');

function custom_make_phone_required($fields)
{
  $fields['billing']['billing_phone']['required'] = true;
  $fields['billing']['billing_phone']['label'] = 'Phone Number';
  return $fields;
}

// Validate Phone Field
add_action('woocommerce_checkout_process', 'custom_validate_phone');

function custom_validate_phone()
{
  if (empty($_POST['billing_phone'])) {
    wc_add_notice(__('Phone number is required.'), 'error');
  }
}
// Remove Order Notes (Additional Information) Field
add_filter('woocommerce_enable_order_notes_field', '__return_false');

// Remove Email Field from Checkout
add_filter('woocommerce_checkout_fields', 'remove_email_field_checkout');
function remove_email_field_checkout($fields)
{

  unset($fields['billing']['billing_email']); // Remove email field

  return $fields;
}
