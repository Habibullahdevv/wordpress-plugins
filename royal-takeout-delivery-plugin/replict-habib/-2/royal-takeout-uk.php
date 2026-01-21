<?php
/**
 * Plugin Name: Royal Takeout UK
 * Plugin URI: https://royaltakeout.co.uk
 * Description: Professional multi-step takeout ordering system with package selection, menu customization, and Stripe payments.
 * Version: 1.0.2
 * Author: Royal Takeout UK
 * Text Domain: royal-takeout-uk
 * Requires at least: 5.0
 * Requires PHP: 7.4
 */

if (!defined('ABSPATH')) {
    exit;
}

define('RTK_VERSION', '1.0.2');
define('RTK_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('RTK_PLUGIN_URL', plugin_dir_url(__FILE__));

class RoyalTakeoutUK {
    private static $instance = null;
    
    public static function getInstance() {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    private function __construct() {
        add_action('admin_menu', array($this, 'addAdminMenu'));
        add_action('admin_init', array($this, 'registerSettings'));
        add_action('admin_enqueue_scripts', array($this, 'adminEnqueueScripts'));
        add_action('wp_enqueue_scripts', array($this, 'frontendEnqueueScripts'));
        add_action('wp_ajax_rtk_create_intent', array($this, 'ajaxCreateIntent'));
        add_action('wp_ajax_nopriv_rtk_create_intent', array($this, 'ajaxCreateIntent'));
        add_action('wp_ajax_rtk_save_order', array($this, 'ajaxSaveOrder'));
        add_action('wp_ajax_nopriv_rtk_save_order', array($this, 'ajaxSaveOrder'));
        add_shortcode('royal_takeout_order', array($this, 'renderOrderForm'));
        register_activation_hook(__FILE__, array($this, 'activate'));
    }
    
    public function activate() {
        global $wpdb;
        $table = $wpdb->prefix . 'rtk_orders';
        $charset_collate = $wpdb->get_charset_collate();
        
        require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
        
        $sql = "CREATE TABLE $table (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            status VARCHAR(20) NOT NULL DEFAULT 'paid',
            method VARCHAR(20) NOT NULL,
            pickup_date DATE NOT NULL,
            pickup_time VARCHAR(20) NOT NULL,
            delivery_postcode VARCHAR(50) NULL,
            special_instructions TEXT NULL,
            first_name VARCHAR(100) NOT NULL,
            last_name VARCHAR(100) NOT NULL,
            email VARCHAR(190) NOT NULL,
            phone VARCHAR(50) NOT NULL,
            package_name VARCHAR(255) NOT NULL,
            package_price DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            extras_total DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            delivery_fee DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            total_amount DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            items_json LONGTEXT NULL,
            stripe_payment_intent_id VARCHAR(255) NOT NULL,
            PRIMARY KEY (id),
            KEY email (email),
            KEY pickup_date (pickup_date)
        ) $charset_collate;";
        
        dbDelta($sql);
        
        if (get_option('rtk_options') === false) {
            update_option('rtk_options', $this->getDefaultOptions());
        }
    }
    
    public function getDefaultOptions() {
        return array(
            'currency' => 'gbp',
            'stripe_mode' => 'test',
            'stripe_test_publishable' => '',
            'stripe_test_secret' => '',
            'stripe_live_publishable' => '',
            'stripe_live_secret' => '',
            'delivery_fee' => 25.00,
            'postcode_regex' => '/^[A-Z]{1,2}[0-9][0-9A-Z]*/i',
            'phone_regex' => '/^(?:(?:\+44)|(?:0))(?:\d\s?){9,10}$/',
            'time_slots' => '17:00,17:30,18:00,18:30,19:00,19:30,20:00,20:30,21:00',
            'collection_window' => '5:00 PM - 9:00 PM',
            'delivery_window' => '1:00 PM - 5:00 PM',
            'primary_color' => '#BB6B16',
            'primary_hover_color' => '#9A5812',
            'secondary_color' => '#000000',
            'background_color' => '#f5f5f7',
            'card_background_color' => '#ffffff',
            'text_color' => '#222222',
            'summary_background_color' => '#1a1a1a',
            'admin_email' => get_option('admin_email'),
            'business_name' => 'Royal Takeout UK',
            'complaint_policy' => 'Any complaints regarding non-delivery or issues with your order must be reported within 24 hours of the scheduled delivery time. Complaints received after this 24-hour window cannot be accepted or investigated, as we are unable to properly verify details of older orders. To ensure prompt resolution of any delivery issues, please contact our customer service team immediately if you experience any problems with your order.',
            'delivery_info' => 'We deliver within 7 miles radius and offer special deliveries to Oldham and Rochdale.',
            'packages' => $this->getDefaultPackages(),
        );
    }
    
    public function getDefaultPackages() {
        return array(
            array(
                'id' => 'package_1',
                'name' => 'My Nawaab for 10',
                'description' => 'Perfect banquet menu for 10 guests',
                'base_price' => 199.00,
                'enabled' => true,
                'categories' => array(
                    array(
                        'id' => 'starters',
                        'name' => 'Starters',
                        'included' => 4,
                        'extra_price' => 25.00,
                        'items' => array(
                            array('id' => 'sesame_wings', 'name' => 'Sesame Chicken Wings (8pc)', 'price' => 25.00),
                            array('id' => 'drum_sticks', 'name' => 'Chicken Drum Sticks (4-6 Pieces)', 'price' => 25.00),
                            array('id' => 'aloo_pakora', 'name' => 'Aloo Pakora', 'price' => 25.00),
                            array('id' => 'dhai_bhalay', 'name' => 'Dhai Bhalay', 'price' => 25.00),
                            array('id' => 'samosa', 'name' => 'Vegetable Samosa (6pc)', 'price' => 25.00),
                            array('id' => 'onion_bhaji', 'name' => 'Onion Bhaji', 'price' => 25.00),
                        )
                    ),
                    array(
                        'id' => 'mains',
                        'name' => 'Mains',
                        'included' => 3,
                        'extra_price' => 25.00,
                        'subcategories' => array(
                            array(
                                'id' => 'lamb',
                                'name' => 'Lamb',
                                'items' => array(
                                    array('id' => 'lamb_daal', 'name' => 'Lamb Daal', 'price' => 25.00),
                                    array('id' => 'lamb_karahi', 'name' => 'Lamb Karahi', 'price' => 25.00),
                                    array('id' => 'lamb_rogan', 'name' => 'Lamb Rogan Josh', 'price' => 25.00),
                                )
                            ),
                            array(
                                'id' => 'poultry',
                                'name' => 'Poultry',
                                'items' => array(
                                    array('id' => 'chicken_karahi', 'name' => 'Chicken Karahi (boneless)', 'price' => 25.00),
                                    array('id' => 'butter_chicken', 'name' => 'Butter Chicken', 'price' => 25.00),
                                    array('id' => 'chicken_tikka_masala', 'name' => 'Chicken Tikka Masala', 'price' => 25.00),
                                )
                            ),
                            array(
                                'id' => 'vegetable',
                                'name' => 'Vegetable',
                                'items' => array(
                                    array('id' => 'mixed_veg', 'name' => 'Mixed Vegetable', 'price' => 25.00),
                                    array('id' => 'paneer_tikka', 'name' => 'Paneer Tikka Masala', 'price' => 25.00),
                                    array('id' => 'chana_masala', 'name' => 'Chana Masala', 'price' => 25.00),
                                )
                            ),
                        )
                    ),
                    array(
                        'id' => 'sides',
                        'name' => 'Sides',
                        'included' => 2,
                        'extra_price' => 25.00,
                        'subcategories' => array(
                            array(
                                'id' => 'naan_roti',
                                'name' => 'Naan/Roti',
                                'items' => array(
                                    array('id' => 'naan', 'name' => '10 Naan', 'price' => 25.00),
                                    array('id' => 'garlic_naan', 'name' => 'Garlic Naan (10)', 'price' => 30.00),
                                    array('id' => 'roti', 'name' => 'Tandoori Roti (10)', 'price' => 20.00),
                                )
                            ),
                            array(
                                'id' => 'rice',
                                'name' => 'Rice',
                                'items' => array(
                                    array('id' => 'boiled_rice', 'name' => 'Boiled Rice', 'price' => 25.00),
                                    array('id' => 'pilau_rice', 'name' => 'Pilau Rice', 'price' => 28.00),
                                    array('id' => 'biryani_rice', 'name' => 'Biryani Rice', 'price' => 35.00),
                                )
                            ),
                        )
                    ),
                    array(
                        'id' => 'desserts',
                        'name' => 'Desserts',
                        'included' => 1,
                        'extra_price' => 25.00,
                        'items' => array(
                            array('id' => 'gajar_halva', 'name' => 'Gajar Halva', 'price' => 25.00),
                            array('id' => 'gulab_jamun', 'name' => 'Gulab Jamun (4pc)', 'price' => 25.00),
                            array('id' => 'kheer', 'name' => 'Rice Kheer', 'price' => 25.00),
                            array('id' => 'rasmalai', 'name' => 'Rasmalai (4pc)', 'price' => 28.00),
                        )
                    ),
                )
            ),
            array(
                'id' => 'package_2',
                'name' => 'Family Feast for 6',
                'description' => 'Ideal family meal for 6 guests',
                'base_price' => 129.00,
                'enabled' => true,
                'categories' => array(
                    array(
                        'id' => 'starters',
                        'name' => 'Starters',
                        'included' => 2,
                        'extra_price' => 20.00,
                        'items' => array(
                            array('id' => 'sesame_wings', 'name' => 'Sesame Chicken Wings (8pc)', 'price' => 20.00),
                            array('id' => 'aloo_pakora', 'name' => 'Aloo Pakora', 'price' => 20.00),
                            array('id' => 'samosa', 'name' => 'Vegetable Samosa (6pc)', 'price' => 20.00),
                        )
                    ),
                    array(
                        'id' => 'mains',
                        'name' => 'Mains',
                        'included' => 2,
                        'extra_price' => 20.00,
                        'subcategories' => array(
                            array(
                                'id' => 'lamb',
                                'name' => 'Lamb',
                                'items' => array(
                                    array('id' => 'lamb_karahi', 'name' => 'Lamb Karahi', 'price' => 20.00),
                                )
                            ),
                            array(
                                'id' => 'poultry',
                                'name' => 'Poultry',
                                'items' => array(
                                    array('id' => 'chicken_karahi', 'name' => 'Chicken Karahi (boneless)', 'price' => 20.00),
                                )
                            ),
                            array(
                                'id' => 'vegetable',
                                'name' => 'Vegetable',
                                'items' => array(
                                    array('id' => 'mixed_veg', 'name' => 'Mixed Vegetable', 'price' => 20.00),
                                )
                            ),
                        )
                    ),
                    array(
                        'id' => 'sides',
                        'name' => 'Sides',
                        'included' => 2,
                        'extra_price' => 20.00,
                        'subcategories' => array(
                            array(
                                'id' => 'naan_roti',
                                'name' => 'Naan/Roti',
                                'items' => array(
                                    array('id' => 'naan', 'name' => '6 Naan', 'price' => 15.00),
                                )
                            ),
                            array(
                                'id' => 'rice',
                                'name' => 'Rice',
                                'items' => array(
                                    array('id' => 'boiled_rice', 'name' => 'Boiled Rice', 'price' => 18.00),
                                )
                            ),
                        )
                    ),
                    array(
                        'id' => 'desserts',
                        'name' => 'Desserts',
                        'included' => 1,
                        'extra_price' => 20.00,
                        'items' => array(
                            array('id' => 'gulab_jamun', 'name' => 'Gulab Jamun (4pc)', 'price' => 20.00),
                        )
                    ),
                )
            ),
        );
    }
    
    public function getOptions() {
        $defaults = $this->getDefaultOptions();
        $opts = get_option('rtk_options', array());
        if (!is_array($opts)) {
            $opts = array();
        }
        return array_merge($defaults, $opts);
    }
    
    public function registerSettings() {
        register_setting('rtk_settings_group', 'rtk_options', array(
            'type' => 'array',
            'sanitize_callback' => array($this, 'sanitizeOptions'),
            'default' => $this->getDefaultOptions(),
        ));
    }
    
    public function sanitizeOptions($input) {
        $defaults = $this->getDefaultOptions();
        if (!is_array($input)) {
            return $defaults;
        }
        
        $out = array();
        $out['currency'] = in_array(strtolower($input['currency'] ?? 'gbp'), array('gbp', 'usd', 'eur'), true) ? strtolower($input['currency']) : 'gbp';
        $out['stripe_mode'] = ($input['stripe_mode'] ?? 'test') === 'live' ? 'live' : 'test';
        $out['stripe_test_publishable'] = sanitize_text_field($input['stripe_test_publishable'] ?? '');
        $out['stripe_test_secret'] = sanitize_text_field($input['stripe_test_secret'] ?? '');
        $out['stripe_live_publishable'] = sanitize_text_field($input['stripe_live_publishable'] ?? '');
        $out['stripe_live_secret'] = sanitize_text_field($input['stripe_live_secret'] ?? '');
        $out['delivery_fee'] = floatval($input['delivery_fee'] ?? 25);
        $out['postcode_regex'] = sanitize_text_field($input['postcode_regex'] ?? $defaults['postcode_regex']);
        $out['phone_regex'] = sanitize_text_field($input['phone_regex'] ?? $defaults['phone_regex']);
        $out['time_slots'] = sanitize_text_field($input['time_slots'] ?? $defaults['time_slots']);
        $out['collection_window'] = sanitize_text_field($input['collection_window'] ?? $defaults['collection_window']);
        $out['delivery_window'] = sanitize_text_field($input['delivery_window'] ?? $defaults['delivery_window']);
        $out['primary_color'] = sanitize_hex_color($input['primary_color'] ?? $defaults['primary_color']) ?: $defaults['primary_color'];
        $out['primary_hover_color'] = sanitize_hex_color($input['primary_hover_color'] ?? $defaults['primary_hover_color']) ?: $defaults['primary_hover_color'];
        $out['secondary_color'] = sanitize_hex_color($input['secondary_color'] ?? $defaults['secondary_color']) ?: $defaults['secondary_color'];
        $out['background_color'] = sanitize_hex_color($input['background_color'] ?? $defaults['background_color']) ?: $defaults['background_color'];
        $out['card_background_color'] = sanitize_hex_color($input['card_background_color'] ?? $defaults['card_background_color']) ?: $defaults['card_background_color'];
        $out['text_color'] = sanitize_hex_color($input['text_color'] ?? $defaults['text_color']) ?: $defaults['text_color'];
        $out['summary_background_color'] = sanitize_hex_color($input['summary_background_color'] ?? $defaults['summary_background_color']) ?: $defaults['summary_background_color'];
        $out['admin_email'] = sanitize_email($input['admin_email'] ?? $defaults['admin_email']);
        $out['business_name'] = sanitize_text_field($input['business_name'] ?? $defaults['business_name']);
        $out['complaint_policy'] = wp_kses_post($input['complaint_policy'] ?? $defaults['complaint_policy']);
        $out['delivery_info'] = sanitize_text_field($input['delivery_info'] ?? $defaults['delivery_info']);
        
        if (isset($input['packages']) && is_string($input['packages'])) {
            $decoded = json_decode(stripslashes($input['packages']), true);
            if (is_array($decoded)) {
                $out['packages'] = $decoded;
            } else {
                $out['packages'] = $defaults['packages'];
            }
        } elseif (isset($input['packages']) && is_array($input['packages'])) {
            $out['packages'] = $input['packages'];
        } else {
            $out['packages'] = $defaults['packages'];
        }
        
        return array_merge($defaults, $out);
    }
    
    public function addAdminMenu() {
        add_menu_page(
            'Royal Takeout UK',
            'Royal Takeout',
            'manage_options',
            'rtk_settings',
            array($this, 'renderSettingsPage'),
            'dashicons-food',
            26
        );
        
        add_submenu_page(
            'rtk_settings',
            'Settings',
            'Settings',
            'manage_options',
            'rtk_settings',
            array($this, 'renderSettingsPage')
        );
        
        add_submenu_page(
            'rtk_settings',
            'Packages & Menu',
            'Packages & Menu',
            'manage_options',
            'rtk_packages',
            array($this, 'renderPackagesPage')
        );
        
        add_submenu_page(
            'rtk_settings',
            'Orders',
            'Orders',
            'manage_options',
            'rtk_orders',
            array($this, 'renderOrdersPage')
        );
    }
    
    public function adminEnqueueScripts($hook) {
        if (strpos($hook, 'rtk_') === false && strpos($hook, 'royal-takeout') === false) {
            return;
        }
        
        wp_enqueue_style('wp-color-picker');
        wp_enqueue_script('wp-color-picker');
        wp_enqueue_script('jquery');
        
        wp_add_inline_style('wp-admin', $this->getAdminCSS());
    }
    
    public function frontendEnqueueScripts() {
        global $post;
        if (!is_a($post, 'WP_Post') || !has_shortcode($post->post_content, 'royal_takeout_order')) {
            return;
        }
        
        $opts = $this->getOptions();
        $stripeKey = $opts['stripe_mode'] === 'live' ? $opts['stripe_live_publishable'] : $opts['stripe_test_publishable'];
        
        wp_enqueue_script('stripe-js', 'https://js.stripe.com/v3/', array(), null, true);
        wp_enqueue_script('rtk-frontend', RTK_PLUGIN_URL . 'rtk-frontend.js', array('stripe-js'), RTK_VERSION, true);
        
        $currencySymbols = array('gbp' => '£', 'usd' => '$', 'eur' => '€');
        
        wp_localize_script('rtk-frontend', 'RTK_CONFIG', array(
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('rtk_nonce'),
            'stripePublicKey' => $stripeKey,
            'currency' => $opts['currency'],
            'currencySymbol' => $currencySymbols[$opts['currency']] ?? '£',
            'deliveryFee' => floatval($opts['delivery_fee']),
            'postcodeRegex' => $opts['postcode_regex'],
            'phoneRegex' => $opts['phone_regex'],
            'timeSlots' => array_map('trim', explode(',', $opts['time_slots'])),
            'collectionWindow' => $opts['collection_window'],
            'deliveryWindow' => $opts['delivery_window'],
            'packages' => $opts['packages'],
            'deliveryInfo' => $opts['delivery_info'],
            'complaintPolicy' => $opts['complaint_policy'],
            'businessName' => $opts['business_name'],
        ));
        
        wp_add_inline_style('wp-block-library', $this->getFrontendCSS($opts));
    }
    
    public function getAdminCSS() {
        return '
        .rtk-admin-wrap { max-width: 1200px; }
        .rtk-admin-wrap .nav-tab-wrapper { margin-bottom: 20px; }
        .rtk-admin-card { background: #fff; padding: 20px; margin-bottom: 20px; border: 1px solid #ccd0d4; box-shadow: 0 1px 1px rgba(0,0,0,.04); }
        .rtk-admin-card h2 { margin-top: 0; padding-bottom: 10px; border-bottom: 1px solid #eee; }
        .rtk-color-field { width: 100px !important; }
        .rtk-json-editor { width: 100%; min-height: 500px; font-family: monospace; font-size: 13px; }
        .rtk-order-details { background: #f9f9f9; padding: 15px; border-radius: 4px; }
        .rtk-order-items { margin-top: 15px; }
        .rtk-order-items table { width: 100%; }
        .rtk-badge { display: inline-block; padding: 3px 8px; border-radius: 3px; font-size: 12px; font-weight: 600; }
        .rtk-badge-paid { background: #d4edda; color: #155724; }
        .rtk-badge-pending { background: #fff3cd; color: #856404; }
        .rtk-stats-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 20px; margin-bottom: 20px; }
        .rtk-stat-card { background: #fff; padding: 20px; border: 1px solid #ccd0d4; border-radius: 4px; text-align: center; }
        .rtk-stat-card h3 { margin: 0 0 10px 0; font-size: 14px; color: #666; }
        .rtk-stat-card .value { font-size: 32px; font-weight: 700; color: #BB6B16; }
        ';
    }
    
    public function getFrontendCSS($opts) {
        $primary = $opts['primary_color'];
        $primaryHover = $opts['primary_hover_color'];
        $secondary = $opts['secondary_color'];
        $bg = $opts['background_color'];
        $cardBg = $opts['card_background_color'];
        $text = $opts['text_color'];
        $summaryBg = $opts['summary_background_color'];
        
        return "
        :root {
            --rtk-primary: {$primary};
            --rtk-primary-hover: {$primaryHover};
            --rtk-secondary: {$secondary};
            --rtk-bg: {$bg};
            --rtk-card-bg: {$cardBg};
            --rtk-text: {$text};
            --rtk-summary-bg: {$summaryBg};
        }
        
        * { box-sizing: border-box; }
        
        .rtk-container {
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Oxygen, Ubuntu, sans-serif;
            background: var(--rtk-bg);
            color: var(--rtk-text);
            padding: 20px;
            max-width: 1400px;
            margin: 0 auto;
        }
        
        .rtk-layout {
            display: grid;
            grid-template-columns: 1fr 380px;
            gap: 30px;
            align-items: start;
        }
        
        @media (max-width: 992px) {
            .rtk-layout {
                grid-template-columns: 1fr;
            }
            .rtk-summary {
                position: static !important;
                order: -1;
            }
        }
        
        .rtk-main {
            background: var(--rtk-card-bg);
            border-radius: 12px;
            padding: 0;
            box-shadow: 0 2px 8px rgba(0,0,0,0.08);
        }
        
        .rtk-tabs {
            display: flex;
            flex-wrap: wrap;
            border-bottom: 3px solid #eee;
            background: #fafafa;
            border-radius: 12px 12px 0 0;
            overflow: hidden;
        }
        
        .rtk-tab {
            padding: 16px 24px;
            cursor: pointer;
            font-weight: 500;
            color: #888;
            border-bottom: 3px solid transparent;
            margin-bottom: -3px;
            transition: all 0.2s ease;
            white-space: nowrap;
        }
        
        .rtk-tab:hover {
            color: var(--rtk-primary);
        }
        
        .rtk-tab.active {
            color: var(--rtk-text);
            border-bottom-color: var(--rtk-primary);
            background: var(--rtk-card-bg);
        }
        
        .rtk-tab.disabled {
            opacity: 0.5;
            cursor: not-allowed;
        }
        
        .rtk-panel {
            display: none;
            padding: 30px;
        }
        
        .rtk-panel.active {
            display: block;
        }
        
        .rtk-panel-title {
            font-size: 24px;
            font-weight: 600;
            margin: 0 0 8px 0;
        }
        
        .rtk-panel-subtitle {
            color: #666;
            margin: 0 0 25px 0;
        }
        
        .rtk-packages-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(280px, 1fr));
            gap: 20px;
        }
        
        .rtk-package-card {
            border: 2px solid #e0e0e0;
            border-radius: 12px;
            padding: 24px;
            cursor: pointer;
            transition: all 0.2s ease;
            position: relative;
        }
        
        .rtk-package-card:hover {
            border-color: var(--rtk-primary);
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(0,0,0,0.1);
        }
        
        .rtk-package-card.selected {
            border-color: var(--rtk-primary);
            background: rgba(187, 107, 22, 0.05);
        }
        
        .rtk-package-card.selected::after {
            content: '✓';
            position: absolute;
            top: 15px;
            right: 15px;
            width: 28px;
            height: 28px;
            background: var(--rtk-primary);
            color: #fff;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: bold;
        }
        
        .rtk-package-name {
            font-size: 20px;
            font-weight: 600;
            margin-bottom: 8px;
        }
        
        .rtk-package-desc {
            color: #666;
            font-size: 14px;
            margin-bottom: 15px;
        }
        
        .rtk-package-price {
            font-size: 28px;
            font-weight: 700;
            color: var(--rtk-primary);
        }
        
        .rtk-category-section {
            margin-bottom: 30px;
        }
        
        .rtk-category-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 15px;
            padding-bottom: 10px;
            border-bottom: 2px solid #eee;
        }
        
        .rtk-category-name {
            font-size: 18px;
            font-weight: 600;
        }
        
        .rtk-category-meta {
            font-size: 13px;
            color: #888;
        }
        
        .rtk-category-meta span {
            margin-left: 15px;
        }
        
        .rtk-subcategory {
            margin-bottom: 20px;
        }
        
        .rtk-subcategory-name {
            font-size: 14px;
            font-weight: 500;
            color: #666;
            margin-bottom: 10px;
        }
        
        .rtk-items-grid {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
        }
        
        .rtk-item {
            padding: 10px 18px;
            border: 2px solid #e0e0e0;
            border-radius: 25px;
            cursor: pointer;
            font-size: 14px;
            transition: all 0.2s ease;
            background: var(--rtk-card-bg);
        }
        
        .rtk-item:hover {
            border-color: var(--rtk-primary);
        }
        
        .rtk-item.selected {
            background: var(--rtk-primary);
            border-color: var(--rtk-primary);
            color: #fff;
        }
        
        .rtk-item.extra {
            position: relative;
        }
        
        .rtk-item.extra::after {
            content: '+' attr(data-extra-price);
            font-size: 11px;
            margin-left: 5px;
            opacity: 0.8;
        }
        
        .rtk-method-cards {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 20px;
            margin-bottom: 25px;
        }
        
        @media (max-width: 600px) {
            .rtk-method-cards {
                grid-template-columns: 1fr;
            }
        }
        
        .rtk-method-card {
            border: 2px solid #e0e0e0;
            border-radius: 12px;
            padding: 20px;
            cursor: pointer;
            transition: all 0.2s ease;
            position: relative;
        }
        
        .rtk-method-card:hover {
            border-color: var(--rtk-primary);
        }
        
        .rtk-method-card.selected {
            border-color: var(--rtk-primary);
        }
        
        .rtk-method-card.selected::after {
            content: '✓';
            position: absolute;
            top: 15px;
            right: 15px;
            width: 24px;
            height: 24px;
            background: #4CAF50;
            color: #fff;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 14px;
        }
        
        .rtk-method-icon {
            font-size: 24px;
            margin-bottom: 10px;
        }
        
        .rtk-method-title {
            font-weight: 600;
            margin-bottom: 5px;
        }
        
        .rtk-method-desc {
            font-size: 13px;
            color: #666;
        }
        
        .rtk-method-price {
            margin-top: 10px;
            font-weight: 600;
            color: #4CAF50;
        }
        
        .rtk-method-price.paid {
            color: var(--rtk-primary);
        }
        
        .rtk-form-group {
            margin-bottom: 20px;
        }
        
        .rtk-form-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 20px;
        }
        
        @media (max-width: 600px) {
            .rtk-form-row {
                grid-template-columns: 1fr;
            }
        }
        
        .rtk-label {
            display: block;
            font-weight: 500;
            margin-bottom: 8px;
            font-size: 14px;
        }
        
        .rtk-label .required {
            color: #e53935;
        }
        
        .rtk-input, .rtk-select, .rtk-textarea {
            width: 100%;
            padding: 14px 16px;
            border: 2px solid #e0e0e0;
            border-radius: 8px;
            font-size: 15px;
            transition: border-color 0.2s ease;
            background: var(--rtk-card-bg);
        }
        
        .rtk-input:focus, .rtk-select:focus, .rtk-textarea:focus {
            outline: none;
            border-color: var(--rtk-primary);
        }
        
        .rtk-textarea {
            min-height: 100px;
            resize: vertical;
        }
        
        .rtk-delivery-info {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 30px;
            margin-top: 25px;
        }
        
        @media (max-width: 768px) {
            .rtk-delivery-info {
                grid-template-columns: 1fr;
            }
        }
        
        .rtk-info-box {
            background: #f8f9fa;
            border-radius: 12px;
            padding: 20px;
        }
        
        .rtk-info-box.delivery-time {
            background: #fff8e1;
        }
        
        .rtk-info-title {
            display: flex;
            align-items: center;
            gap: 8px;
            color: var(--rtk-primary);
            font-weight: 600;
            margin-bottom: 10px;
        }
        
        .rtk-time-display {
            font-size: 26px;
            font-weight: 700;
            color: var(--rtk-text);
            margin-bottom: 15px;
        }
        
        .rtk-info-text {
            font-size: 13px;
            color: #666;
            line-height: 1.6;
        }
        
        .rtk-postcode-check {
            display: flex;
            gap: 10px;
            margin-top: 15px;
        }
        
        .rtk-postcode-check input {
            flex: 1;
        }
        
        .rtk-btn {
            padding: 14px 28px;
            border: none;
            border-radius: 8px;
            font-size: 15px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.2s ease;
            min-height: 48px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
        }
        
        .rtk-btn-primary {
            background: var(--rtk-primary);
            color: #fff;
        }
        
        .rtk-btn-primary:hover {
            background: var(--rtk-primary-hover);
        }
        
        .rtk-btn-secondary {
            background: var(--rtk-secondary);
            color: #fff;
        }
        
        .rtk-btn-secondary:hover {
            opacity: 0.9;
        }
        
        .rtk-btn-outline {
            background: transparent;
            border: 2px solid var(--rtk-secondary);
            color: var(--rtk-secondary);
        }
        
        .rtk-btn-outline:hover {
            background: rgba(0, 0, 0, 0.05);
        }
        .rtk-btn-outline:hover { background: transparent; opacity: 0.9; color: #232323ff; /* Add this line to make text black on hover */ }
        .rtk-btn:disabled {
            opacity: 0.6;
            cursor: not-allowed;
        }
        
        .rtk-btn-full {
            width: 100%;
        }
        
        .rtk-buttons {
            display: flex;
            gap: 15px;
            margin-top: 30px;
        }
        
        .rtk-buttons .rtk-btn-primary {
            flex: 1;
        }
        
        .rtk-buttons .rtk-btn-outline {
            min-width: 120px;
        }
        
        .rtk-policy {
            margin-top: 30px;
            padding: 20px;
            background: #f8f9fa;
            border-radius: 8px;
        }
        
        .rtk-policy-title {
            font-weight: 600;
            margin-bottom: 10px;
        }
        
        .rtk-policy-text {
            font-size: 12px;
            color: #666;
            line-height: 1.6;
        }
        
        .rtk-summary {
            background: var(--rtk-summary-bg);
            border-radius: 12px;
            padding: 25px;
            color: #fff;
            position: sticky;
            top: 20px;
        }
        
        .rtk-summary-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
        }
        
        .rtk-summary-title {
            font-size: 20px;
            font-weight: 600;
        }
        
        .rtk-edit-cart {
            background: rgba(255,255,255,0.1);
            border: none;
            color: #fff;
            padding: 8px 16px;
            border-radius: 20px;
            cursor: pointer;
            font-size: 13px;
            display: flex;
            align-items: center;
            gap: 5px;
        }
        
        .rtk-edit-cart:hover {
            background: rgba(255,255,255,0.2);
        }
        
        .rtk-summary-order-info {
            background: rgba(255,255,255,0.1);
            border-radius: 8px;
            padding: 15px;
            margin-bottom: 20px;
            font-size: 13px;
        }
        
        .rtk-summary-order-info div {
            margin-bottom: 5px;
        }
        
        .rtk-summary-order-info strong {
            color: #ccc;
        }
        
        .rtk-summary-package {
            display: flex;
            align-items: center;
            gap: 15px;
            padding: 15px;
            background: rgba(255,255,255,0.05);
            border-radius: 8px;
            margin-bottom: 20px;
        }
        
        .rtk-summary-package-icon {
            width: 50px;
            height: 50px;
            background: rgba(255,255,255,0.1);
            border-radius: 8px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 24px;
        }
        
        .rtk-summary-package-info {
            flex: 1;
        }
        
        .rtk-summary-package-price {
            color: #4CAF50;
            font-size: 14px;
        }
        
        .rtk-summary-package-price .extras {
            color: #4CAF50;
            font-size: 12px;
        }
        
        .rtk-summary-package-name {
            font-weight: 500;
            margin-top: 3px;
        }
        
        .rtk-summary-section {
            margin-bottom: 20px;
        }
        
        .rtk-summary-section-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 10px;
            font-weight: 600;
            font-size: 14px;
        }
        
        .rtk-summary-section-meta {
            font-weight: 400;
            font-size: 12px;
            color: #888;
        }
        
        .rtk-summary-subcategory {
            font-size: 12px;
            color: #888;
            margin-bottom: 5px;
        }
        
        .rtk-summary-items {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
        }
        
        .rtk-summary-item {
            background: rgba(255,255,255,0.1);
            padding: 6px 12px;
            border-radius: 15px;
            font-size: 13px;
        }
        
        .rtk-summary-item.extra {
            border: 1px solid var(--rtk-primary);
        }
        
        .rtk-summary-item .extra-price {
            color: var(--rtk-primary);
            font-size: 11px;
            margin-left: 5px;
        }
        
        .rtk-summary-totals {
            background: #2a2a2a;
            border-radius: 8px;
            padding: 15px;
            margin-top: 20px;
        }
        
        .rtk-summary-row {
            display: flex;
            justify-content: space-between;
            margin-bottom: 10px;
            font-size: 14px;
        }
        
        .rtk-summary-row.total {
            border-top: 1px solid rgba(255,255,255,0.1);
            padding-top: 10px;
            margin-bottom: 0;
            font-weight: 600;
            font-size: 16px;
        }
        
        .rtk-summary-row .extras-value {
            color: #4CAF50;
        }
        
        .rtk-payment-card {
            background: var(--rtk-card-bg);
            border: 1px solid #e0e0e0;
            border-radius: 8px;
            padding: 20px;
            margin-bottom: 20px;
        }
        
        .rtk-card-element {
            padding: 15px;
            border: 2px solid #e0e0e0;
            border-radius: 8px;
            background: #fff;
        }
        
        .rtk-secure-badge {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            margin-top: 15px;
            font-size: 13px;
            color: #666;
        }
        
        .rtk-secure-badge svg {
            width: 16px;
            height: 16px;
        }
        
        .rtk-terms {
            text-align: center;
            font-size: 13px;
            color: #666;
            margin-top: 15px;
        }
        
        .rtk-terms a {
            color: var(--rtk-primary);
        }
        
        .rtk-error {
            color: #e53935;
            font-size: 13px;
            margin-top: 5px;
            display: block;
            min-height: 20px;
        }
        
        .rtk-success {
            color: #4CAF50;
            font-size: 13px;
            margin-top: 5px;
            display: block;
            min-height: 20px;
        }
        
        .rtk-validation-error {
            border-color: #e53935 !important;
        }
        
        .rtk-validation-success {
            border-color: #4CAF50 !important;
        }
        
        .rtk-success-message {
            background: #d4edda;
            border: 1px solid #c3e6cb;
            color: #155724;
            padding: 30px;
            border-radius: 12px;
            text-align: center;
        }
        
        .rtk-success-message h2 {
            margin: 0 0 15px 0;
            color: #155724;
        }
        
        .rtk-loading {
            display: inline-block;
            width: 20px;
            height: 20px;
            border: 2px solid rgba(255,255,255,0.3);
            border-radius: 50%;
            border-top-color: #fff;
            animation: rtk-spin 1s ease-in-out infinite;
            margin-right: 8px;
        }
        
        @keyframes rtk-spin {
            to { transform: rotate(360deg); }
        }
        
        .rtk-hidden {
            display: none !important;
        }
        
        .rtk-category-validation {
            margin-top: 15px;
            padding: 12px;
            background: #fff8e1;
            border-radius: 8px;
            border-left: 4px solid #ffb300;
            font-size: 14px;
            color: #856404;
        }
        
        /* Fix for payment panel buttons */
        .rtk-panel#panel-payment .rtk-buttons {
            display: flex;
            flex-direction: row;
            gap: 15px;
            align-items: center;
            margin-top: 30px;
        }
        
        .rtk-panel#panel-payment .rtk-btn-outline {
            min-width: 120px;
            margin: 0;
            order: 1;
        }
        
        .rtk-panel#panel-payment .rtk-btn-primary {
            flex: 1;
            order: 2;
        }
        
        @media (max-width: 600px) {
            .rtk-panel#panel-payment .rtk-buttons {
                flex-direction: column;
            }
            
            .rtk-panel#panel-payment .rtk-btn-outline,
            .rtk-panel#panel-payment .rtk-btn-primary {
                width: 100%;
            }
        }
        ";
    }
    
    public function renderSettingsPage() {
        if (!current_user_can('manage_options')) {
            return;
        }
        
        $opts = $this->getOptions();
        ?>
        <div class="wrap rtk-admin-wrap">
            <h1>Royal Takeout UK - Settings</h1>
            
            <form method="post" action="options.php">
                <?php settings_fields('rtk_settings_group'); ?>
                
                <div class="rtk-admin-card">
                    <h2>Stripe Payment Settings</h2>
                    <table class="form-table">
                        <tr>
                            <th scope="row"><label for="stripe_mode">Stripe Mode</label></th>
                            <td>
                                <select name="rtk_options[stripe_mode]" id="stripe_mode">
                                    <option value="test" <?php selected($opts['stripe_mode'], 'test'); ?>>Test Mode</option>
                                    <option value="live" <?php selected($opts['stripe_mode'], 'live'); ?>>Live Mode</option>
                                </select>
                                <p class="description">Use Test Mode while developing, switch to Live when ready for real payments.</p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="stripe_test_publishable">Test Publishable Key</label></th>
                            <td><input type="text" name="rtk_options[stripe_test_publishable]" id="stripe_test_publishable" class="regular-text" value="<?php echo esc_attr($opts['stripe_test_publishable']); ?>"></td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="stripe_test_secret">Test Secret Key</label></th>
                            <td><input type="password" name="rtk_options[stripe_test_secret]" id="stripe_test_secret" class="regular-text" value="<?php echo esc_attr($opts['stripe_test_secret']); ?>"></td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="stripe_live_publishable">Live Publishable Key</label></th>
                            <td><input type="text" name="rtk_options[stripe_live_publishable]" id="stripe_live_publishable" class="regular-text" value="<?php echo esc_attr($opts['stripe_live_publishable']); ?>"></td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="stripe_live_secret">Live Secret Key</label></th>
                            <td><input type="password" name="rtk_options[stripe_live_secret]" id="stripe_live_secret" class="regular-text" value="<?php echo esc_attr($opts['stripe_live_secret']); ?>"></td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="currency">Currency</label></th>
                            <td>
                                <select name="rtk_options[currency]" id="currency">
                                    <option value="gbp" <?php selected($opts['currency'], 'gbp'); ?>>GBP (£)</option>
                                    <option value="usd" <?php selected($opts['currency'], 'usd'); ?>>USD ($)</option>
                                    <option value="eur" <?php selected($opts['currency'], 'eur'); ?>>EUR (€)</option>
                                </select>
                            </td>
                        </tr>
                    </table>
                </div>
                
                <div class="rtk-admin-card">
                    <h2>Business Settings</h2>
                    <table class="form-table">
                        <tr>
                            <th scope="row"><label for="business_name">Business Name</label></th>
                            <td><input type="text" name="rtk_options[business_name]" id="business_name" class="regular-text" value="<?php echo esc_attr($opts['business_name']); ?>"></td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="admin_email">Admin Email (for order notifications)</label></th>
                            <td><input type="email" name="rtk_options[admin_email]" id="admin_email" class="regular-text" value="<?php echo esc_attr($opts['admin_email']); ?>"></td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="delivery_fee">Delivery/Packaging Fee</label></th>
                            <td><input type="number" step="0.01" name="rtk_options[delivery_fee]" id="delivery_fee" value="<?php echo esc_attr($opts['delivery_fee']); ?>"></td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="postcode_regex">Delivery Postcode Pattern</label></th>
                            <td>
                                <input type="text" name="rtk_options[postcode_regex]" id="postcode_regex" class="regular-text" value="<?php echo esc_attr($opts['postcode_regex']); ?>">
                                <p class="description">Regex pattern to validate delivery postcodes (UK default: /^[A-Z]{1,2}[0-9][0-9A-Z]*/i)</p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="phone_regex">Phone Number Pattern</label></th>
                            <td>
                                <input type="text" name="rtk_options[phone_regex]" id="phone_regex" class="regular-text" value="<?php echo esc_attr($opts['phone_regex']); ?>">
                                <p class="description">Regex pattern to validate UK phone numbers (default: /^(?:(?:\+44)|(?:0))(?:\d\s?){9,10}$/)</p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="delivery_info">Delivery Info Text</label></th>
                            <td><input type="text" name="rtk_options[delivery_info]" id="delivery_info" class="large-text" value="<?php echo esc_attr($opts['delivery_info']); ?>"></td>
                        </tr>
                    </table>
                </div>
                
                <div class="rtk-admin-card">
                    <h2>Time Settings</h2>
                    <table class="form-table">
                        <tr>
                            <th scope="row"><label for="time_slots">Available Time Slots</label></th>
                            <td>
                                <input type="text" name="rtk_options[time_slots]" id="time_slots" class="large-text" value="<?php echo esc_attr($opts['time_slots']); ?>">
                                <p class="description">Comma-separated times in 24h format (e.g., 17:00,17:30,18:00)</p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="collection_window">Collection Window Text</label></th>
                            <td><input type="text" name="rtk_options[collection_window]" id="collection_window" class="regular-text" value="<?php echo esc_attr($opts['collection_window']); ?>"></td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="delivery_window">Delivery Window Text</label></th>
                            <td><input type="text" name="rtk_options[delivery_window]" id="delivery_window" class="regular-text" value="<?php echo esc_attr($opts['delivery_window']); ?>"></td>
                        </tr>
                    </table>
                </div>
                
                <div class="rtk-admin-card">
                    <h2>Color Scheme</h2>
                    <table class="form-table">
                        <tr>
                            <th scope="row"><label for="primary_color">Primary Color</label></th>
                            <td><input type="text" name="rtk_options[primary_color]" id="primary_color" class="rtk-color-field" value="<?php echo esc_attr($opts['primary_color']); ?>"></td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="primary_hover_color">Primary Hover Color</label></th>
                            <td><input type="text" name="rtk_options[primary_hover_color]" id="primary_hover_color" class="rtk-color-field" value="<?php echo esc_attr($opts['primary_hover_color']); ?>"></td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="secondary_color">Secondary Color</label></th>
                            <td><input type="text" name="rtk_options[secondary_color]" id="secondary_color" class="rtk-color-field" value="<?php echo esc_attr($opts['secondary_color']); ?>"></td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="background_color">Background Color</label></th>
                            <td><input type="text" name="rtk_options[background_color]" id="background_color" class="rtk-color-field" value="<?php echo esc_attr($opts['background_color']); ?>"></td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="card_background_color">Card Background Color</label></th>
                            <td><input type="text" name="rtk_options[card_background_color]" id="card_background_color" class="rtk-color-field" value="<?php echo esc_attr($opts['card_background_color']); ?>"></td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="text_color">Text Color</label></th>
                            <td><input type="text" name="rtk_options[text_color]" id="text_color" class="rtk-color-field" value="<?php echo esc_attr($opts['text_color']); ?>"></td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="summary_background_color">Summary Background Color</label></th>
                            <td><input type="text" name="rtk_options[summary_background_color]" id="summary_background_color" class="rtk-color-field" value="<?php echo esc_attr($opts['summary_background_color']); ?>"></td>
                        </tr>
                    </table>
                </div>
                
                <div class="rtk-admin-card">
                    <h2>Complaint Policy</h2>
                    <table class="form-table">
                        <tr>
                            <th scope="row"><label for="complaint_policy">Complaint Policy Text</label></th>
                            <td>
                                <textarea name="rtk_options[complaint_policy]" id="complaint_policy" rows="4" class="large-text"><?php echo esc_textarea($opts['complaint_policy']); ?></textarea>
                            </td>
                        </tr>
                    </table>
                </div>
                
                <?php submit_button('Save Settings'); ?>
            </form>
            
            <div class="rtk-admin-card">
                <h2>Shortcode</h2>
                <p>Use this shortcode to display the ordering form on any page:</p>
                <code style="display: block; padding: 15px; background: #f0f0f0; border-radius: 4px; font-size: 16px;">[royal_takeout_order]</code>
            </div>
        </div>
        
        <script>
        jQuery(document).ready(function($) {
            $('.rtk-color-field').wpColorPicker();
        });
        </script>
        <?php
    }
    
    public function renderPackagesPage() {
        if (!current_user_can('manage_options')) {
            return;
        }
        
        $opts = $this->getOptions();
        $packages = $opts['packages'];
        $packagesJson = json_encode($packages, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
        ?>
        <div class="wrap rtk-admin-wrap">
            <h1>Packages & Menu Management</h1>
            
            <form method="post" action="options.php">
                <?php settings_fields('rtk_settings_group'); ?>
                
                <input type="hidden" name="rtk_options[currency]" value="<?php echo esc_attr($opts['currency']); ?>">
                <input type="hidden" name="rtk_options[stripe_mode]" value="<?php echo esc_attr($opts['stripe_mode']); ?>">
                <input type="hidden" name="rtk_options[stripe_test_publishable]" value="<?php echo esc_attr($opts['stripe_test_publishable']); ?>">
                <input type="hidden" name="rtk_options[stripe_test_secret]" value="<?php echo esc_attr($opts['stripe_test_secret']); ?>">
                <input type="hidden" name="rtk_options[stripe_live_publishable]" value="<?php echo esc_attr($opts['stripe_live_publishable']); ?>">
                <input type="hidden" name="rtk_options[stripe_live_secret]" value="<?php echo esc_attr($opts['stripe_live_secret']); ?>">
                <input type="hidden" name="rtk_options[delivery_fee]" value="<?php echo esc_attr($opts['delivery_fee']); ?>">
                <input type="hidden" name="rtk_options[postcode_regex]" value="<?php echo esc_attr($opts['postcode_regex']); ?>">
                <input type="hidden" name="rtk_options[phone_regex]" value="<?php echo esc_attr($opts['phone_regex']); ?>">
                <input type="hidden" name="rtk_options[time_slots]" value="<?php echo esc_attr($opts['time_slots']); ?>">
                <input type="hidden" name="rtk_options[collection_window]" value="<?php echo esc_attr($opts['collection_window']); ?>">
                <input type="hidden" name="rtk_options[delivery_window]" value="<?php echo esc_attr($opts['delivery_window']); ?>">
                <input type="hidden" name="rtk_options[primary_color]" value="<?php echo esc_attr($opts['primary_color']); ?>">
                <input type="hidden" name="rtk_options[primary_hover_color]" value="<?php echo esc_attr($opts['primary_hover_color']); ?>">
                <input type="hidden" name="rtk_options[secondary_color]" value="<?php echo esc_attr($opts['secondary_color']); ?>">
                <input type="hidden" name="rtk_options[background_color]" value="<?php echo esc_attr($opts['background_color']); ?>">
                <input type="hidden" name="rtk_options[card_background_color]" value="<?php echo esc_attr($opts['card_background_color']); ?>">
                <input type="hidden" name="rtk_options[text_color]" value="<?php echo esc_attr($opts['text_color']); ?>">
                <input type="hidden" name="rtk_options[summary_background_color]" value="<?php echo esc_attr($opts['summary_background_color']); ?>">
                <input type="hidden" name="rtk_options[admin_email]" value="<?php echo esc_attr($opts['admin_email']); ?>">
                <input type="hidden" name="rtk_options[business_name]" value="<?php echo esc_attr($opts['business_name']); ?>">
                <input type="hidden" name="rtk_options[complaint_policy]" value="<?php echo esc_attr($opts['complaint_policy']); ?>">
                <input type="hidden" name="rtk_options[delivery_info]" value="<?php echo esc_attr($opts['delivery_info']); ?>">
                
                <div class="rtk-admin-card">
                    <h2>Packages Configuration (JSON)</h2>
                    <p>Edit the JSON below to manage packages, categories, and menu items. Each package can have multiple categories with items.</p>
                    <p><strong>Structure:</strong> Package → Categories (Starters, Mains, Sides, Desserts) → Subcategories (optional) → Items</p>
                    
                    <textarea name="rtk_options[packages]" id="packages_json" class="rtk-json-editor"><?php echo esc_textarea($packagesJson); ?></textarea>
                    
                    <p class="description" style="margin-top: 10px;">
                        <strong>Key Fields:</strong><br>
                        - <code>id</code>: Unique identifier<br>
                        - <code>name</code>: Display name<br>
                        - <code>base_price</code>: Package base price<br>
                        - <code>enabled</code>: true/false to show/hide package<br>
                        - <code>included</code>: Number of items included in package price<br>
                        - <code>extra_price</code>: Price for each additional item beyond included amount<br>
                        - <code>items</code>: Array of menu items with id, name, and price
                    </p>
                </div>
                
                <?php submit_button('Save Packages'); ?>
            </form>
            
            <div class="rtk-admin-card">
                <h2>Quick Reference - Package Structure</h2>
                <pre style="background: #f5f5f5; padding: 15px; border-radius: 4px; overflow-x: auto;">
{
  "id": "package_1",
  "name": "Package Name",
  "description": "Package description",
  "base_price": 199.00,
  "enabled": true,
  "categories": [
    {
      "id": "starters",
      "name": "Starters",
      "included": 4,
      "extra_price": 25.00,
      "items": [
        { "id": "chicken_corn_soup", "name": "Chicken Corn Soup", "price": 25.00 },
        { "id": "seekh_kebab", "name": "Seekh Kebab", "price": 25.00 }
      ]
    },
    {
      "id": "mains",
      "name": "Mains",
      "included": 3,
      "extra_price": 25.00,
      "subcategories": [
        {
          "id": "lamb",
          "name": "Lamb & Beef",
          "items": [
            { "id": "lamb_karahi", "name": "Lamb Karahi", "price": 25.00 }
          ]
        }
      ]
    }
  ]
}
               </pre>
            </div>
        </div>
        <?php
    }
    
    public function renderOrdersPage() {
        if (!current_user_can('manage_options')) {
            return;
        }
        
        global $wpdb;
        $table = $wpdb->prefix . 'rtk_orders';
        $opts = $this->getOptions();
        $currencySymbols = array('gbp' => '£', 'usd' => '$', 'eur' => '€');
        $symbol = $currencySymbols[$opts['currency']] ?? '£';
        
        if (isset($_GET['action']) && $_GET['action'] === 'export' && isset($_GET['_wpnonce']) && wp_verify_nonce($_GET['_wpnonce'], 'rtk_export_orders')) {
            $this->exportOrdersCSV();
            exit;
        }
        
        if (isset($_GET['order_id'])) {
            $this->renderOrderDetail((int)$_GET['order_id']);
            return;
        }
        
        $filter_date = isset($_GET['filter_date']) ? sanitize_text_field($_GET['filter_date']) : '';
        $filter_email = isset($_GET['filter_email']) ? sanitize_email($_GET['filter_email']) : '';
        
        $where = "WHERE 1=1";
        if ($filter_date) {
            $where .= $wpdb->prepare(" AND pickup_date = %s", $filter_date);
        }
        if ($filter_email) {
            $where .= $wpdb->prepare(" AND email LIKE %s", '%' . $wpdb->esc_like($filter_email) . '%');
        }
        
        $orders = $wpdb->get_results("SELECT * FROM $table $where ORDER BY created_at DESC LIMIT 100");
        
        $stats = $wpdb->get_row("SELECT COUNT(*) as total_orders, SUM(total_amount) as total_revenue FROM $table");
        $today_stats = $wpdb->get_row($wpdb->prepare("SELECT COUNT(*) as orders, SUM(total_amount) as revenue FROM $table WHERE DATE(created_at) = %s", date('Y-m-d')));
        ?>
        <div class="wrap rtk-admin-wrap">
            <h1>Orders</h1>
            
            <div class="rtk-stats-grid">
                <div class="rtk-stat-card">
                    <h3>Total Orders</h3>
                    <div class="value"><?php echo intval($stats->total_orders ?? 0); ?></div>
                </div>
                <div class="rtk-stat-card">
                    <h3>Total Revenue</h3>
                    <div class="value"><?php echo $symbol . number_format($stats->total_revenue ?? 0, 2); ?></div>
                </div>
                <div class="rtk-stat-card">
                    <h3>Today's Orders</h3>
                    <div class="value"><?php echo intval($today_stats->orders ?? 0); ?></div>
                </div>
                <div class="rtk-stat-card">
                    <h3>Today's Revenue</h3>
                    <div class="value"><?php echo $symbol . number_format($today_stats->revenue ?? 0, 2); ?></div>
                </div>
            </div>
            
            <div class="rtk-admin-card">
                <h2>Filter Orders</h2>
                <form method="get" style="display: flex; gap: 15px; align-items: flex-end; flex-wrap: wrap;">
                    <input type="hidden" name="page" value="rtk_orders">
                    <div>
                        <label style="display: block; margin-bottom: 5px;">Pickup Date</label>
                        <input type="date" name="filter_date" value="<?php echo esc_attr($filter_date); ?>">
                    </div>
                    <div>
                        <label style="display: block; margin-bottom: 5px;">Email</label>
                        <input type="text" name="filter_email" value="<?php echo esc_attr($filter_email); ?>" placeholder="Search by email">
                    </div>
                    <button type="submit" class="button button-primary">Filter</button>
                    <a href="<?php echo admin_url('admin.php?page=rtk_orders'); ?>" class="button">Clear</a>
                    <a href="<?php echo wp_nonce_url(admin_url('admin.php?page=rtk_orders&action=export'), 'rtk_export_orders'); ?>" class="button">Export CSV</a>
                </form>
            </div>
            
            <div class="rtk-admin-card">
                <h2>Recent Orders</h2>
                <table class="widefat striped">
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Date</th>
                            <th>Customer</th>
                            <th>Package</th>
                            <th>Method</th>
                            <th>Pickup Date/Time</th>
                            <th>Total</th>
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($orders)): ?>
                            <tr><td colspan="9">No orders found.</td></tr>
                        <?php else: ?>
                            <?php foreach ($orders as $order): ?>
                                <tr>
                                    <td>#<?php echo esc_html($order->id); ?></td>
                                    <td><?php echo esc_html(date('M j, Y H:i', strtotime($order->created_at))); ?></td>
                                    <td>
                                        <?php echo esc_html($order->first_name . ' ' . $order->last_name); ?><br>
                                        <small><?php echo esc_html($order->email); ?></small>
                                    </td>
                                    <td><?php echo esc_html($order->package_name); ?></td>
                                    <td><?php echo esc_html(ucfirst($order->method)); ?></td>
                                    <td><?php echo esc_html(date('M j, Y', strtotime($order->pickup_date)) . ' ' . $order->pickup_time); ?></td>
                                    <td><strong><?php echo $symbol . number_format($order->total_amount, 2); ?></strong></td>
                                    <td><span class="rtk-badge rtk-badge-<?php echo esc_attr($order->status); ?>"><?php echo esc_html(ucfirst($order->status)); ?></span></td>
                                    <td><a href="<?php echo admin_url('admin.php?page=rtk_orders&order_id=' . $order->id); ?>" class="button button-small">View</a></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <?php
    }
    
    private function renderOrderDetail($order_id) {
        global $wpdb;
        $table = $wpdb->prefix . 'rtk_orders';
        $order = $wpdb->get_row($wpdb->prepare("SELECT * FROM $table WHERE id = %d", $order_id));
        
        if (!$order) {
            echo '<div class="wrap"><h1>Order not found</h1><a href="' . admin_url('admin.php?page=rtk_orders') . '">Back to Orders</a></div>';
            return;
        }
        
        $items = json_decode($order->items_json, true) ?: array();
        $opts = $this->getOptions();
        $currencySymbols = array('gbp' => '£', 'usd' => '$', 'eur' => '€');
        $symbol = $currencySymbols[$opts['currency']] ?? '£';
        ?>
        <div class="wrap rtk-admin-wrap">
            <h1>Order #<?php echo esc_html($order->id); ?></h1>
            <p><a href="<?php echo admin_url('admin.php?page=rtk_orders'); ?>">&larr; Back to Orders</a></p>
            
            <div class="rtk-admin-card">
                <h2>Order Details</h2>
                <div class="rtk-order-details">
                    <p><strong>Status:</strong> <span class="rtk-badge rtk-badge-<?php echo esc_attr($order->status); ?>"><?php echo esc_html(ucfirst($order->status)); ?></span></p>
                    <p><strong>Order Date:</strong> <?php echo esc_html(date('F j, Y H:i:s', strtotime($order->created_at))); ?></p>
                    <p><strong>Method:</strong> <?php echo esc_html(ucfirst($order->method)); ?></p>
                    <p><strong>Pickup/Delivery Date:</strong> <?php echo esc_html(date('F j, Y', strtotime($order->pickup_date))); ?></p>
                    <p><strong>Time:</strong> <?php echo esc_html($order->pickup_time); ?></p>
                    <?php if ($order->delivery_postcode): ?>
                        <p><strong>Delivery Postcode:</strong> <?php echo esc_html($order->delivery_postcode); ?></p>
                    <?php endif; ?>
                    <?php if ($order->special_instructions): ?>
                        <p><strong>Special Instructions:</strong><br><?php echo nl2br(esc_html($order->special_instructions)); ?></p>
                    <?php endif; ?>
                </div>
            </div>
            
            <div class="rtk-admin-card">
                <h2>Customer Information</h2>
                <p><strong>Name:</strong> <?php echo esc_html($order->first_name . ' ' . $order->last_name); ?></p>
                <p><strong>Email:</strong> <a href="mailto:<?php echo esc_attr($order->email); ?>"><?php echo esc_html($order->email); ?></a></p>
                <p><strong>Phone:</strong> <a href="tel:<?php echo esc_attr($order->phone); ?>"><?php echo esc_html($order->phone); ?></a></p>
            </div>
            
            <div class="rtk-admin-card">
                <h2>Order Items</h2>
                <table class="widefat striped rtk-order-items">
                    <thead>
                        <tr>
                            <th>Category</th>
                            <th>Subcategory</th>
                            <th>Item</th>
                            <th>Type</th>
                            <th>Price</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($items as $item): ?>
                            <tr>
                                <td><?php echo esc_html($item['category_name'] ?? ''); ?></td>
                                <td><?php echo esc_html($item['subcategory_name'] ?? '-'); ?></td>
                                <td><?php echo esc_html($item['item_name'] ?? ''); ?></td>
                                <td><?php echo !empty($item['is_extra']) ? '<span style="color: #BB6B16;">Extra</span>' : 'Included'; ?></td>
                                <td><?php echo !empty($item['is_extra']) ? $symbol . number_format($item['unit_price'] ?? 0, 2) : '-'; ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            
            <div class="rtk-admin-card">
                <h2>Payment Summary</h2>
                <table class="widefat" style="max-width: 400px;">
                    <tr>
                        <td>Package (<?php echo esc_html($order->package_name); ?>)</td>
                        <td style="text-align: right;"><?php echo $symbol . number_format($order->package_price, 2); ?></td>
                    </tr>
                    <tr>
                        <td>Extras</td>
                        <td style="text-align: right; color: #4CAF50;">+<?php echo $symbol . number_format($order->extras_total, 2); ?></td>
                    </tr>
                    <?php if ($order->delivery_fee > 0): ?>
                    <tr>
                        <td>Delivery Fee</td>
                        <td style="text-align: right;"><?php echo $symbol . number_format($order->delivery_fee, 2); ?></td>
                    </tr>
                    <?php endif; ?>
                    <tr style="font-weight: bold; font-size: 16px;">
                        <td>Total</td>
                        <td style="text-align: right;"><?php echo $symbol . number_format($order->total_amount, 2); ?></td>
                    </tr>
                </table>
                <p style="margin-top: 15px;"><strong>Stripe Payment Intent:</strong> <code><?php echo esc_html($order->stripe_payment_intent_id); ?></code></p>
            </div>
        </div>
        <?php
    }
    
    private function exportOrdersCSV() {
        global $wpdb;
        $table = $wpdb->prefix . 'rtk_orders';
        $orders = $wpdb->get_results("SELECT * FROM $table ORDER BY created_at DESC");
        
        header('Content-Type: text/csv');
        header('Content-Disposition: attachment; filename="orders-' . date('Y-m-d') . '.csv"');
        
        $output = fopen('php://output', 'w');
        fputcsv($output, array('ID', 'Date', 'Status', 'First Name', 'Last Name', 'Email', 'Phone', 'Method', 'Pickup Date', 'Pickup Time', 'Postcode', 'Package', 'Package Price', 'Extras', 'Delivery Fee', 'Total', 'Special Instructions', 'Stripe ID'));
        
        foreach ($orders as $order) {
            fputcsv($output, array(
                $order->id,
                $order->created_at,
                $order->status,
                $order->first_name,
                $order->last_name,
                $order->email,
                $order->phone,
                $order->method,
                $order->pickup_date,
                $order->pickup_time,
                $order->delivery_postcode,
                $order->package_name,
                $order->package_price,
                $order->extras_total,
                $order->delivery_fee,
                $order->total_amount,
                $order->special_instructions,
                $order->stripe_payment_intent_id
            ));
        }
        
        fclose($output);
    }
    
    public function renderOrderForm() {
        $opts = $this->getOptions();
        $packages = $opts['packages'];
        
        ob_start();
        ?>
        <div class="rtk-container" id="rtk-app">
            <div class="rtk-layout">
                <div class="rtk-main">
                    <div class="rtk-tabs" id="rtk-tabs">
                        <div class="rtk-tab active" data-tab="packages">Packages</div>
                        <div class="rtk-tab disabled" data-tab="starters">Starters</div>
                        <div class="rtk-tab disabled" data-tab="mains">Mains</div>
                        <div class="rtk-tab disabled" data-tab="sides">Sides</div>
                        <div class="rtk-tab disabled" data-tab="desserts">Desserts</div>
                        <div class="rtk-tab disabled" data-tab="order-details">Order Details</div>
                        <div class="rtk-tab disabled" data-tab="personal-info">Personal Info</div>
                        <div class="rtk-tab disabled" data-tab="payment">Payment</div>
                    </div>
                    
                    <div class="rtk-panel active" id="panel-packages">
                        <h2 class="rtk-panel-title">Select Your Package</h2>
                        <p class="rtk-panel-subtitle">Choose a package that suits your needs</p>
                        <div class="rtk-packages-grid" id="rtk-packages-grid"></div>
                        <div class="rtk-buttons">
                            <button class="rtk-btn rtk-btn-primary" id="btn-packages-next" disabled>Continue to Starters</button>
                        </div>
                    </div>
                    
                    <div class="rtk-panel" id="panel-starters">
                        <h2 class="rtk-panel-title">Select Your Starters</h2>
                        <p class="rtk-panel-subtitle">Choose your starters from the options below</p>
                        <div id="rtk-starters-content"></div>
                        <div id="rtk-starters-validation" class="rtk-category-validation rtk-hidden"></div>
                        <div class="rtk-buttons">
                            <button class="rtk-btn rtk-btn-outline" id="btn-starters-prev">Previous</button>
                            <button class="rtk-btn rtk-btn-primary" id="btn-starters-next">Continue to Mains</button>
                        </div>
                    </div>
                    
                    <div class="rtk-panel" id="panel-mains">
                        <h2 class="rtk-panel-title">Select Your Mains</h2>
                        <p class="rtk-panel-subtitle">Choose your main dishes from the options below</p>
                        <div id="rtk-mains-content"></div>
                        <div id="rtk-mains-validation" class="rtk-category-validation rtk-hidden"></div>
                        <div class="rtk-buttons">
                            <button class="rtk-btn rtk-btn-outline" id="btn-mains-prev">Previous</button>
                            <button class="rtk-btn rtk-btn-primary" id="btn-mains-next">Continue to Sides</button>
                        </div>
                    </div>
                    
                    <div class="rtk-panel" id="panel-sides">
                        <h2 class="rtk-panel-title">Select Your Sides</h2>
                        <p class="rtk-panel-subtitle">Choose your side dishes from the options below</p>
                        <div id="rtk-sides-content"></div>
                        <div id="rtk-sides-validation" class="rtk-category-validation rtk-hidden"></div>
                        <div class="rtk-buttons">
                            <button class="rtk-btn rtk-btn-outline" id="btn-sides-prev">Previous</button>
                            <button class="rtk-btn rtk-btn-primary" id="btn-sides-next">Continue to Desserts</button>
                        </div>
                    </div>
                    
                    <div class="rtk-panel" id="panel-desserts">
                        <h2 class="rtk-panel-title">Select Your Desserts</h2>
                        <p class="rtk-panel-subtitle">Choose your desserts from the options below</p>
                        <div id="rtk-desserts-content"></div>
                        <div id="rtk-desserts-validation" class="rtk-category-validation rtk-hidden"></div>
                        <div class="rtk-buttons">
                            <button class="rtk-btn rtk-btn-outline" id="btn-desserts-prev">Previous</button>
                            <button class="rtk-btn rtk-btn-primary" id="btn-desserts-next">Continue to Order Details</button>
                        </div>
                    </div>
                    
                    <div class="rtk-panel" id="panel-order-details">
                        <h2 class="rtk-panel-title">Order Details</h2>
                        <p class="rtk-panel-subtitle">Select Collection Method</p>
                        
                        <div class="rtk-method-cards">
                            <div class="rtk-method-card selected" data-method="pickup">
                                <div class="rtk-method-icon">📦</div>
                                <div class="rtk-method-title">Pick-up</div>
                                <div class="rtk-method-desc">Collect your order from our restaurant</div>
                                <div class="rtk-method-price">Free Collection</div>
                            </div>
                            <div class="rtk-method-card" data-method="delivery">
                                <div class="rtk-method-icon">🚗</div>
                                <div class="rtk-method-title">Delivery</div>
                                <div class="rtk-method-desc">Get your order delivered to your address</div>
                                <div class="rtk-method-price paid">+£<span id="delivery-fee-display"><?php echo number_format($opts['delivery_fee'], 2); ?></span> (Packaging Cost)</div>
                            </div>
                        </div>
                        
                        <div class="rtk-delivery-info">
                            <div class="rtk-info-box" id="rtk-pickup-info">
                                <div class="rtk-form-group">
                                    <label class="rtk-label">Pickup Date <span class="required">*</span></label>
                                    <input type="date" class="rtk-input" id="rtk-pickup-date">
                                    <small style="color: #666; margin-top: 5px; display: block;">Collection available from next day onwards</small>
                                    <div class="rtk-error" id="error-pickup-date"></div>
                                </div>
                                
                                <div class="rtk-form-group">
                                    <label class="rtk-label">Pickup Time <span class="required">*</span> <span style="color: var(--rtk-primary); font-size: 12px;">Pickup time is required</span></label>
                                    <select class="rtk-select" id="rtk-pickup-time">
                                        <option value="">Select pickup time</option>
                                    </select>
                                    <div class="rtk-error" id="error-pickup-time"></div>
                                </div>
                                
                                <div class="rtk-form-group">
                                    <label class="rtk-label">Special Instructions (OPTIONAL)</label>
                                    <textarea class="rtk-textarea" id="rtk-special-instructions" placeholder="Any dietary requirements or special requests?"></textarea>
                                </div>
                            </div>
                            
                            <div class="rtk-info-box delivery-time">
                                <div class="rtk-info-title">
                                    <span>⏰</span>
                                    <span id="rtk-time-label">Collection Time</span>
                                </div>
                                <div id="rtk-time-info">
                                    <p style="margin: 0 0 5px 0;">Collection is available between:</p>
                                    <div class="rtk-time-display" id="rtk-time-window"><?php echo esc_html($opts['collection_window']); ?></div>
                                    <p class="rtk-info-text">Orders placed after 9:00 PM will be scheduled for collection in two days.</p>
                                    <p class="rtk-info-text">Please ensure you arrive during your selected time slot to collect your order.</p>
                                </div>
                                
                                <div id="rtk-delivery-check" class="rtk-hidden">
                                    <p style="margin-bottom: 15px;"><?php echo esc_html($opts['delivery_info']); ?></p>
                                    <label class="rtk-label">Check Delivery Availability <span class="required">*</span></label>
                                    <div class="rtk-postcode-check">
                                        <input type="text" class="rtk-input" id="rtk-postcode" placeholder="Enter Postcode">
                                        <button type="button" class="rtk-btn rtk-btn-secondary" id="rtk-check-postcode">Check</button>
                                    </div>
                                    <div class="rtk-error" id="error-postcode"></div>
                                    <div class="rtk-success" id="success-postcode"></div>
                                </div>
                            </div>
                        </div>
                        
                        <div class="rtk-policy">
                            <div class="rtk-policy-title">Complaint Policy for <?php echo esc_html($opts['business_name']); ?> Food Delivery and Collection Service</div>
                            <div class="rtk-policy-text"><?php echo esc_html($opts['complaint_policy']); ?></div>
                        </div>
                        
                        <div class="rtk-buttons">
                            <button class="rtk-btn rtk-btn-outline" id="btn-order-prev">Previous</button>
                            <button class="rtk-btn rtk-btn-primary" id="btn-order-next">Continue</button>
                        </div>
                    </div>
                    
                    <div class="rtk-panel" id="panel-personal-info">
                        <h2 class="rtk-panel-title">Personal Information</h2>
                        <p class="rtk-panel-subtitle">Enter your contact details</p>
                        
                        <div class="rtk-form-row">
                            <div class="rtk-form-group">
                                <label class="rtk-label">First Name <span class="required">*</span></label>
                                <input type="text" class="rtk-input" id="rtk-first-name" placeholder="Enter your first name">
                                <div class="rtk-error" id="error-first-name"></div>
                            </div>
                            <div class="rtk-form-group">
                                <label class="rtk-label">Last Name <span class="required">*</span></label>
                                <input type="text" class="rtk-input" id="rtk-last-name" placeholder="Enter your last name">
                                <div class="rtk-error" id="error-last-name"></div>
                            </div>
                        </div>
                        
                        <div class="rtk-form-row">
                            <div class="rtk-form-group">
                                <label class="rtk-label">Email Address <span class="required">*</span></label>
                                <input type="email" class="rtk-input" id="rtk-email" placeholder="your@email.com">
                                <div class="rtk-error" id="error-email"></div>
                            </div>
                            <div class="rtk-form-group">
                                <label class="rtk-label">Phone Number <span class="required">*</span></label>
                                <input type="tel" class="rtk-input" id="rtk-phone" placeholder="+44 or 0 followed by 9-10 digits">
                                <div class="rtk-error" id="error-phone"></div>
                            </div>
                        </div>
                        
                        <div class="rtk-terms">
                            By placing this order, you agree to our <a href="#">Terms of Service</a> and <a href="#">Privacy Policy</a>
                        </div>
                        
                        <div class="rtk-policy">
                            <div class="rtk-policy-title">Complaint Policy for <?php echo esc_html($opts['business_name']); ?> Food Delivery and Collection Service</div>
                            <div class="rtk-policy-text"><?php echo esc_html($opts['complaint_policy']); ?></div>
                        </div>
                        
                        <div class="rtk-buttons">
                            <button class="rtk-btn rtk-btn-outline" id="btn-personal-prev">Previous</button>
                            <button class="rtk-btn rtk-btn-primary" id="btn-personal-next">Continue</button>
                        </div>
                    </div>
                    
                    <div class="rtk-panel" id="panel-payment">
                        <h2 class="rtk-panel-title">Payment Details</h2>
                        <p class="rtk-panel-subtitle">Please make payment to confirm your order.</p>
                        
                        <div class="rtk-payment-card">
                            <div id="rtk-card-element" class="rtk-card-element"></div>
                            <div class="rtk-error" id="error-payment"></div>
                        </div>
                        
                        <p style="font-size: 13px; color: #666; text-align: center;">
                            By providing your card information, you allow <?php echo esc_html($opts['business_name']); ?> to charge your card for future payments in accordance with their terms.
                        </p>
                        
                        <div class="rtk-buttons">
                            <button class="rtk-btn rtk-btn-outline" id="btn-payment-prev">Previous</button>
                            <button class="rtk-btn rtk-btn-primary rtk-btn-full" id="btn-pay">
                                PAY NOW £<span id="pay-amount">0.00</span>
                            </button>
                        </div>
                        
                        <div class="rtk-secure-badge">
                            <svg viewBox="0 0 24 24" fill="currentColor"><path d="M12 1L3 5v6c0 5.55 3.84 10.74 9 12 5.16-1.26 9-6.45 9-12V5l-9-4zm0 10.99h7c-.53 4.12-3.28 7.79-7 8.94V12H5V6.3l7-3.11v8.8z"/></svg>
                            Your payment information is secure and encrypted
                        </div>
                        
                        <div class="rtk-success-message rtk-hidden" id="rtk-success-message">
                            <h2>Thank you for your order!</h2>
                            <p>Your order has been confirmed and a confirmation email has been sent.</p>
                            <p><strong>Order ID:</strong> <span id="rtk-order-id"></span></p>
                            <p><strong>Total Paid:</strong> <span id="rtk-paid-amount"></span></p>
                        </div>
                    </div>
                </div>
                
                <div class="rtk-summary" style="background-color: #000000ff;">
                    <div class="rtk-summary-header">
                        <h3 class="rtk-summary-title">Summary</h3>
                        <button class="rtk-edit-cart" id="rtk-edit-cart">✏️ Edit Cart</button>
                    </div>
                    
                    <div class="rtk-summary-order-info rtk-hidden" id="rtk-summary-order-info">
                        <div><strong>Order Details:</strong></div>
                        <div id="summary-method">Pick-up</div>
                        <div>Date: <span id="summary-date">-</span></div>
                        <div>Time: <span id="summary-time">-</span></div>
                        <div id="summary-notes-wrap" class="rtk-hidden">Notes: <span id="summary-notes"></span></div>
                        <div id="summary-contact-wrap" class="rtk-hidden" style="margin-top: 10px;">
                            <strong>Contact Details:</strong><br>
                            <span id="summary-contact"></span>
                        </div>
                    </div>
                    
                    <div class="rtk-summary-package">
                        <div class="rtk-summary-package-icon">🍽️</div>
                        <div class="rtk-summary-package-info">
                            <div class="rtk-summary-package-price">
                                £<span id="summary-total-price">0.00</span>
                                <span class="extras" id="summary-extras-label"></span>
                            </div>
                            <div class="rtk-summary-package-name" id="summary-package-name">Select a package</div>
                        </div>
                    </div>
                    
                    <div id="rtk-summary-items"></div>
                    
                    <div class="rtk-summary-totals">
                        <div class="rtk-summary-row">
                            <span>Package Price:</span>
                            <span>£<span id="summary-base-price">0.00</span></span>
                        </div>
                        <div class="rtk-summary-row">
                            <span>Extras:</span>
                            <span class="extras-value">+£<span id="summary-extras-price">0.00</span></span>
                        </div>
                        <div class="rtk-summary-row" id="summary-delivery-row" style="display: none;">
                            <span>Delivery:</span>
                            <span>£<span id="summary-delivery-price">0.00</span></span>
                        </div>
                        <div class="rtk-summary-row total">
                            <span>Total:</span>
                            <span>£<span id="summary-grand-total">0.00</span></span>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <?php
        return ob_get_clean();
    }
    
    public function ajaxCreateIntent() {
        check_ajax_referer('rtk_nonce', 'nonce');
        
        $orderData = json_decode(stripslashes($_POST['order'] ?? '{}'), true);
        if (!$orderData || !isset($orderData['totals']['total'])) {
            wp_send_json_error(array('message' => 'Invalid order data.'));
            return;
        }
        
        $opts = $this->getOptions();
        $secretKey = $opts['stripe_mode'] === 'live' ? $opts['stripe_live_secret'] : $opts['stripe_test_secret'];
        
        if (empty($secretKey)) {
            wp_send_json_error(array('message' => 'Stripe is not configured. Please contact the administrator.'));
            return;
        }
        
        $amount = intval(round($orderData['totals']['total'] * 100));
        $currency = $opts['currency'];
        
        $response = wp_remote_post('https://api.stripe.com/v1/payment_intents', array(
            'headers' => array(
                'Authorization' => 'Bearer ' . $secretKey,
                'Content-Type' => 'application/x-www-form-urlencoded',
            ),
            'body' => array(
                'amount' => $amount,
                'currency' => $currency,
                'automatic_payment_methods[enabled]' => 'true',
            ),
        ));
        
        if (is_wp_error($response)) {
            wp_send_json_error(array('message' => 'Failed to connect to payment processor.'));
            return;
        }
        
        $body = json_decode(wp_remote_retrieve_body($response), true);
        
        if (isset($body['error'])) {
            wp_send_json_error(array('message' => $body['error']['message'] ?? 'Payment error.'));
            return;
        }
        
        wp_send_json_success(array(
            'clientSecret' => $body['client_secret'],
            'paymentIntentId' => $body['id'],
        ));
    }
    
    public function ajaxSaveOrder() {
        check_ajax_referer('rtk_nonce', 'nonce');
        
        $orderData = json_decode(stripslashes($_POST['order'] ?? '{}'), true);
        $paymentIntentId = sanitize_text_field($_POST['payment_intent_id'] ?? '');
        
        if (!$orderData || !$paymentIntentId) {
            wp_send_json_error(array('message' => 'Invalid order data.'));
            return;
        }
        
        global $wpdb;
        $table = $wpdb->prefix . 'rtk_orders';
        
        $result = $wpdb->insert($table, array(
            'status' => 'paid',
            'method' => sanitize_text_field($orderData['method'] ?? 'pickup'),
            'pickup_date' => sanitize_text_field($orderData['pickup_date'] ?? ''),
            'pickup_time' => sanitize_text_field($orderData['pickup_time'] ?? ''),
            'delivery_postcode' => sanitize_text_field($orderData['delivery_postcode'] ?? ''),
            'special_instructions' => sanitize_textarea_field($orderData['special_instructions'] ?? ''),
            'first_name' => sanitize_text_field($orderData['personal']['first_name'] ?? ''),
            'last_name' => sanitize_text_field($orderData['personal']['last_name'] ?? ''),
            'email' => sanitize_email($orderData['personal']['email'] ?? ''),
            'phone' => sanitize_text_field($orderData['personal']['phone'] ?? ''),
            'package_name' => sanitize_text_field($orderData['package']['name'] ?? ''),
            'package_price' => floatval($orderData['totals']['base'] ?? 0),
            'extras_total' => floatval($orderData['totals']['extras'] ?? 0),
            'delivery_fee' => floatval($orderData['totals']['delivery'] ?? 0),
            'total_amount' => floatval($orderData['totals']['total'] ?? 0),
            'items_json' => wp_json_encode($orderData['items'] ?? array()),
            'stripe_payment_intent_id' => $paymentIntentId,
        ));
        
        if (!$result) {
            wp_send_json_error(array('message' => 'Failed to save order.'));
            return;
        }
        
        $orderId = $wpdb->insert_id;
        
        $this->sendOrderEmails($orderId, $orderData);
        
        wp_send_json_success(array(
            'orderId' => $orderId,
            'total' => $orderData['totals']['total'],
        ));
    }
    
    private function sendOrderEmails($orderId, $orderData) {
        $opts = $this->getOptions();
        $currencySymbols = array('gbp' => '£', 'usd' => '$', 'eur' => '€');
        $symbol = $currencySymbols[$opts['currency']] ?? '£';
        
        $customerEmail = $orderData['personal']['email'] ?? '';
        $adminEmail = $opts['admin_email'];
        $businessName = $opts['business_name'];
        
        $items = $orderData['items'] ?? array();
        $itemsList = '';
        foreach ($items as $item) {
            $extra = !empty($item['is_extra']) ? ' (Extra - ' . $symbol . number_format($item['unit_price'], 2) . ')' : '';
            $itemsList .= '- ' . ($item['item_name'] ?? '') . $extra . "\n";
        }
        
        $subject = "Order Confirmation #{$orderId} - {$businessName}";
        
        $message = "
Thank you for your order!

ORDER DETAILS
=============
Order ID: #{$orderId}
Package: {$orderData['package']['name']}

Method: " . ucfirst($orderData['method']) . "
Date: {$orderData['pickup_date']}
Time: {$orderData['pickup_time']}
" . ($orderData['delivery_postcode'] ? "Postcode: {$orderData['delivery_postcode']}\n" : "") . "
" . ($orderData['special_instructions'] ? "Special Instructions: {$orderData['special_instructions']}\n" : "") . "

ITEMS ORDERED
=============
{$itemsList}

PAYMENT SUMMARY
===============
Package Price: {$symbol}" . number_format($orderData['totals']['base'], 2) . "
Extras: {$symbol}" . number_format($orderData['totals']['extras'], 2) . "
Delivery: {$symbol}" . number_format($orderData['totals']['delivery'], 2) . "
--------------
Total: {$symbol}" . number_format($orderData['totals']['total'], 2) . "

CUSTOMER DETAILS
================
Name: {$orderData['personal']['first_name']} {$orderData['personal']['last_name']}
Email: {$orderData['personal']['email']}
Phone: {$orderData['personal']['phone']}

Thank you for choosing {$businessName}!
";
        
        $headers = array('Content-Type: text/plain; charset=UTF-8');
        
        if ($customerEmail) {
            wp_mail($customerEmail, $subject, $message, $headers);
        }
        
        if ($adminEmail) {
            wp_mail($adminEmail, "[NEW ORDER] " . $subject, $message, $headers);
        }
    }
}

RoyalTakeoutUK::getInstance();