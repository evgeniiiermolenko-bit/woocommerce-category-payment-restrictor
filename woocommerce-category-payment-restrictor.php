<?php
/**
 * Plugin Name: WooCommerce Category Payment Restrictor
 * Plugin URI:  https://github.com/evgeniiiermolenko-bit/woocommerce-category-payment-restrictor/
 * Description: Restrict available payment gateways based on product categories in the cart.
 * Version:     1.1.1
 * Author:      Evgenii
 * Author URI:  https://github.com/evgeniiiermolenko-bit/
 * License:     GPL-2.0+
 * License URI: http://www.gnu.org/licenses/gpl-2.0.txt
 * Text Domain: wc-category-payment-restrictor
 * Domain Path: /languages
 * Requires at least: 5.0
 * Requires PHP: 7.0
 * WC requires at least: 4.0
 * WC tested up to: 8.0
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit; // Exit if accessed directly
}

/**
 * WC_Category_Payment_Restrictor Class
 */
class WC_Category_Payment_Restrictor {

    /**
     * Constructor
     */
    public function __construct() {
        // Add settings fields to WooCommerce
        add_filter( 'woocommerce_get_sections_products', array( $this, 'add_settings_section' ) );
        add_filter( 'woocommerce_get_settings_products', array( $this, 'add_settings_fields' ), 10, 2 );

        // Filter available payment gateways
        add_filter( 'woocommerce_available_payment_gateways', array( $this, 'filter_payment_gateways' ) );
    }

    /**
     * Add a new section to WooCommerce -> Settings -> Products
     *
     * @param array $sections Existing sections.
     * @return array Modified sections.
     */
    public function add_settings_section( $sections ) {
        $sections['category_payment_restrictor'] = __( 'Category Payment Restrictor', 'wc-category-payment-restrictor' );
        return $sections;
    }

    /**
     * Add settings fields to the new section.
     *
     * This function dynamically generates multiselect fields for each product category,
     * allowing specific payment methods to be chosen for each category.
     *
     * @param array $settings Existing settings.
     * @param string $current_section Current section ID.
     * @return array Modified settings.
     */
    public function add_settings_fields( $settings, $current_section ) {
        if ( 'category_payment_restrictor' === $current_section ) {
            $settings = array(); // Clear existing settings for this section

            // Section title
            $settings[] = array(
                'name' => __( 'Category Payment Restrictor Settings', 'wc-category-payment-restrictor' ),
                'type' => 'title',
                'desc' => __( 'Configure allowed payment methods for each product category. If a category has no specific methods selected, all available methods will be allowed for that category.', 'wc-category-payment-restrictor' ),
                'id'   => 'wc_category_payment_restrictor_options',
            );

            // Get all product categories
            $product_categories = get_terms( array(
                'taxonomy'   => 'product_cat',
                'hide_empty' => false,
                'orderby'    => 'name',
                'order'      => 'ASC',
            ) );

            // Get all active payment gateways
            $payment_gateways = WC()->payment_gateways()->payment_gateways();
            $gateway_options  = array();
            foreach ( $payment_gateways as $gateway_id => $gateway ) {
                if ( 'yes' === $gateway->enabled ) {
                    $gateway_options[ $gateway_id ] = $gateway->get_title();
                }
            }

            if ( ! empty( $product_categories ) && ! is_wp_error( $product_categories ) ) {
                foreach ( $product_categories as $category ) {
                    // Add a multiselect field for each category
                    $settings[] = array(
                        'title'    => sprintf( __( 'Allowed Methods for: %s', 'wc-category-payment-restrictor' ), $category->name ),
                        'desc'     => __( 'Select the payment methods allowed when a product from this category is in the cart. Leave empty to allow all methods for this category.', 'wc-category-payment-restrictor' ),
                        'id'       => 'wc_category_payment_restrictor_category_methods[' . $category->term_id . ']',
                        'type'     => 'multiselect',
                        'class'    => 'wc-enhanced-select',
                        'options'  => $gateway_options,
                        'default'  => array(), // Default to no specific restriction, meaning all are allowed initially
                        'css'      => 'min-width:300px;',
                        'desc_tip' => true,
                    );
                }
            } else {
                $settings[] = array(
                    'name' => __( 'No Product Categories Found', 'wc-category-payment-restrictor' ),
                    'type' => 'hidden', // Use hidden type as it's just an informative message
                    'desc' => __( 'Please create some product categories in WooCommerce to configure payment restrictions.', 'wc-category-payment-restrictor' ),
                    'id'   => 'wc_category_payment_restrictor_no_categories',
                );
            }

            // End of section
            $settings[] = array(
                'type' => 'sectionend',
                'id'   => 'wc_category_payment_restrictor_options',
            );
        }

        return $settings;
    }

    /**
     * Filter available payment gateways based on cart contents.
     *
     * This function checks all products in the cart. If any product belongs to a category
     * that has specific payment method restrictions configured, it will determine the
     * intersection of allowed payment methods across all such categories in the cart.
     *
     * @param array $available_gateways Available payment gateways.
     * @return array Filtered payment gateways.
     */
    public function filter_payment_gateways( $available_gateways ) {
        // Check if WC and cart are available
        if ( ! WC() || ! WC()->cart || ! WC()->cart->get_cart_contents_count() ) {
            return $available_gateways;
        }

        // Get all category-specific allowed methods from options
        // This will be an associative array: [ 'category_id' => ['gateway_id_1', 'gateway_id_2'], ... ]
        $category_restricted_methods = (array) get_option( 'wc_category_payment_restrictor_category_methods', array() );

        // Initialize an array to hold the allowed gateways based on cart contents.
        // If no restricted categories are found, this will remain null, implying all are allowed.
        $final_allowed_gateways_for_cart = null;

        // Check if any product in the cart belongs to a category with specific payment restrictions
        foreach ( WC()->cart->get_cart() as $cart_item_key => $cart_item ) {
            $product_id         = $cart_item['product_id'];
            $product_categories = wc_get_product_cat_ids( $product_id );

            foreach ( $product_categories as $cat_id ) {
                // Check if this category has specific payment methods configured
                if ( isset( $category_restricted_methods[ $cat_id ] ) && ! empty( $category_restricted_methods[ $cat_id ] ) ) {
                    $allowed_methods_for_this_category = (array) $category_restricted_methods[ $cat_id ];

                    // If this is the first restricted category found, initialize the final_allowed_gateways_for_cart
                    if ( is_null( $final_allowed_gateways_for_cart ) ) {
                        $final_allowed_gateways_for_cart = $allowed_methods_for_this_category;
                    } else {
                        // Otherwise, take the intersection with previously determined allowed methods
                        $final_allowed_gateways_for_cart = array_intersect( $final_allowed_gateways_for_cart, $allowed_methods_for_this_category );
                    }
                }
            }
        }

        // If final_allowed_gateways_for_cart is not null (meaning at least one restricted category was found)
        // and it's not empty (meaning there's an intersection of allowed methods)
        if ( ! is_null( $final_allowed_gateways_for_cart ) && ! empty( $final_allowed_gateways_for_cart ) ) {
            $filtered_gateways = array();
            foreach ( $available_gateways as $gateway_id => $gateway ) {
                if ( in_array( $gateway_id, $final_allowed_gateways_for_cart ) ) {
                    $filtered_gateways[ $gateway_id ] = $gateway;
                }
            }
            return $filtered_gateways;
        } elseif ( ! is_null( $final_allowed_gateways_for_cart ) && empty( $final_allowed_gateways_for_cart ) ) {
            // This case means a restricted category was found, but the intersection of allowed methods is empty.
            // This implies no payment methods should be available.
            return array();
        }

        // If no restricted categories were found in the cart (final_allowed_gateways_for_cart is still null),
        // or if a category was found but its specific setting was empty (meaning all methods are allowed for that category),
        // return all initially available gateways.
        return $available_gateways;
    }
}

/**
 * Initialize the plugin.
 */
function wc_category_payment_restrictor_init() {
    new WC_Category_Payment_Restrictor();
}
add_action( 'woocommerce_loaded', 'wc_category_payment_restrictor_init' );