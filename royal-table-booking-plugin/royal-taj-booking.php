<?php
/**
 * Plugin Name: Restaurant Booking & Deposit System
 * Description: Professional multi-step restaurant booking system with Stripe deposit, admin branding controls, time-slot logic, and email confirmation.
 * Version: 3.0.0
 * Author: Restaurant Booking System
 * Text Domain: royal-booking
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

define( 'RTB_PLUGIN_VERSION', '3.0.0' );
define( 'RTB_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'RTB_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

/**
 * On activation, create bookings table.
 */
function rtb_activate() {
    global $wpdb;

    $table_name      = $wpdb->prefix . 'rtb_bookings';
    $charset_collate = $wpdb->get_charset_collate();

    require_once ABSPATH . 'wp-admin/includes/upgrade.php';

    $sql = "CREATE TABLE $table_name (
        id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
        booking_date DATE NOT NULL,
        booking_day VARCHAR(20) NOT NULL,
        meal_type VARCHAR(100) NOT NULL,
        time_slot VARCHAR(100) NOT NULL,
        seating_time VARCHAR(50) NOT NULL,
        adults INT(11) NOT NULL DEFAULT 1,
        children INT(11) NOT NULL DEFAULT 0,
        infants INT(11) NOT NULL DEFAULT 0,
        total_guests INT(11) NOT NULL DEFAULT 1,
        deposit_amount DECIMAL(10,2) NOT NULL DEFAULT 0.00,
        customer_name VARCHAR(191) NOT NULL,
        customer_email VARCHAR(191) NOT NULL,
        customer_phone VARCHAR(50) NOT NULL,
        special_requests TEXT NULL,
        stripe_payment_intent_id VARCHAR(191) DEFAULT NULL,
        stripe_status VARCHAR(50) DEFAULT 'pending',
        status VARCHAR(50) DEFAULT 'pending',
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY  (id),
        KEY booking_date (booking_date),
        KEY stripe_payment_intent_id (stripe_payment_intent_id)
    ) $charset_collate;";

    dbDelta( $sql );
}
register_activation_hook( __FILE__, 'rtb_activate' );

/**
 * Currency symbol helper.
 */
function rtb_get_currency_symbol( $code ) {
    $code = strtolower( (string) $code );
    if ( 'gbp' === $code ) {
        return '£';
    }
    if ( 'usd' === $code ) {
        return '$';
    }
    if ( 'eur' === $code ) {
        return '€';
    }
    return strtoupper( $code );
}

/**
 * Default meal / time-slot configuration.
 */
function rtb_default_meal_config() {
    return array(
        array(
            'id'    => 'weekday_dinner',
            'label' => 'Weekdays – Dinner',
            'slots' => array(
                array(
                    'label'   => '5:00 PM – 5:30 PM',
                    'seating' => array( '5:00 PM', '5:15 PM', '5:30 PM' ),
                ),
                array(
                    'label'   => '6:00 PM – 6:30 PM',
                    'seating' => array( '6:00 PM', '6:15 PM', '6:30 PM' ),
                ),
                array(
                    'label'   => '7:00 PM – 7:30 PM',
                    'seating' => array( '7:00 PM', '7:15 PM', '7:30 PM' ),
                ),
                array(
                    'label'   => '8:00 PM – 8:30 PM',
                    'seating' => array( '8:00 PM', '8:15 PM', '8:30 PM' ),
                ),
            ),
        ),
        array(
            'id'    => 'weekend_lunch',
            'label' => 'Weekends – Lunch',
            'slots' => array(
                array(
                    'label'   => '11:30 AM – 12:30 PM',
                    'seating' => array( '11:30 AM', '12:00 PM', '12:30 PM' ),
                ),
                array(
                    'label'   => '1:00 PM – 2:00 PM',
                    'seating' => array( '1:00 PM', '1:30 PM', '2:00 PM' ),
                ),
            ),
        ),
        array(
            'id'    => 'weekend_brunch',
            'label' => 'Weekends – Brunch',
            'slots' => array(
                array(
                    'label'   => '9:00 AM – 10:00 AM',
                    'seating' => array( '9:00 AM', '9:30 AM' ),
                ),
                array(
                    'label'   => '10:30 AM – 11:30 AM',
                    'seating' => array( '10:30 AM', '11:00 AM' ),
                ),
            ),
        ),
    );
}

/**
 * Get meal configuration from settings or default.
 */
function rtb_get_meal_config() {
    $raw = get_option( 'rtb_meal_config', '' );
    if ( ! empty( $raw ) ) {
        $decoded = json_decode( $raw, true );
        if ( is_array( $decoded ) ) {
            return $decoded;
        }
    }
    return rtb_default_meal_config();
}

/**
 * Register settings (Stripe, deposits, capacity, branding).
 */
function rtb_register_settings() {
    // Stripe / currency.
    register_setting(
        'rtb_settings',
        'rtb_stripe_publishable_key',
        array(
            'type'              => 'string',
            'sanitize_callback' => 'sanitize_text_field',
            'default'           => '',
        )
    );

    register_setting(
        'rtb_settings',
        'rtb_stripe_secret_key',
        array(
            'type'              => 'string',
            'sanitize_callback' => 'sanitize_text_field',
            'default'           => '',
        )
    );

    register_setting(
        'rtb_settings',
        'rtb_stripe_mode',
        array(
            'type'              => 'string',
            'sanitize_callback' => 'sanitize_text_field',
            'default'           => 'test',
        )
    );

    register_setting(
        'rtb_settings',
        'rtb_currency',
        array(
            'type'              => 'string',
            'sanitize_callback' => 'sanitize_text_field',
            'default'           => 'gbp',
        )
    );

    // Deposits & capacity.
    register_setting(
        'rtb_settings',
        'rtb_deposit_adult',
        array(
            'type'              => 'number',
            'sanitize_callback' => 'floatval',
            'default'           => 10,
        )
    );

    register_setting(
        'rtb_settings',
        'rtb_deposit_child',
        array(
            'type'              => 'number',
            'sanitize_callback' => 'floatval',
            'default'           => 10,
        )
    );

    register_setting(
        'rtb_settings',
        'rtb_deposit_infant',
        array(
            'type'              => 'number',
            'sanitize_callback' => 'floatval',
            'default'           => 10,
        )
    );

    register_setting(
        'rtb_settings',
        'rtb_max_guests',
        array(
            'type'              => 'number',
            'sanitize_callback' => 'intval',
            'default'           => 10,
        )
    );

    register_setting(
        'rtb_settings',
        'rtb_meal_config',
        array(
            'type'              => 'string',
            'sanitize_callback' => 'wp_kses_post',
            'default'           => '',
        )
    );

    // Branding & text.
    register_setting(
        'rtb_settings',
        'rtb_brand_name',
        array(
            'type'              => 'string',
            'sanitize_callback' => 'sanitize_text_field',
            'default'           => 'Royal PaCricket UK',
        )
    );

    register_setting(
        'rtb_settings',
        'rtb_brand_badge',
        array(
            'type'              => 'string',
            'sanitize_callback' => 'sanitize_text_field',
            'default'           => 'Royal PaCricket UK',
        )
    );

    register_setting(
        'rtb_settings',
        'rtb_front_title',
        array(
            'type'              => 'string',
            'sanitize_callback' => 'sanitize_text_field',
            'default'           => 'Reserve Your Dining Experience',
        )
    );

    register_setting(
        'rtb_settings',
        'rtb_front_subtitle',
        array(
            'type'              => 'string',
            'sanitize_callback' => 'sanitize_text_field',
            'default'           => 'Secure your table in a few simple steps. Times that have already passed are automatically hidden so guests only see live availability.',
        )
    );

    register_setting(
        'rtb_settings',
        'rtb_email_subject_prefix',
        array(
            'type'              => 'string',
            'sanitize_callback' => 'sanitize_text_field',
            'default'           => 'Your Reservation Confirmation – ',
        )
    );
}
add_action( 'admin_init', 'rtb_register_settings' );

/**
 * Admin menu.
 */
function rtb_admin_menu() {
    add_menu_page(
        __( 'Restaurant Bookings', 'royal-booking' ),
        __( 'Bookings', 'royal-booking' ),
        'manage_options',
        'rtb_bookings',
        'rtb_render_bookings_page',
        'dashicons-calendar-alt',
        26
    );

    add_submenu_page(
        'rtb_bookings',
        __( 'Booking Settings', 'royal-booking' ),
        __( 'Settings', 'royal-booking' ),
        'manage_options',
        'rtb_settings',
        'rtb_render_settings_page'
    );
}
add_action( 'admin_menu', 'rtb_admin_menu' );

/**
 * Simple admin styling.
 */
function rtb_admin_styles( $hook ) {
    if ( strpos( $hook, 'rtb_bookings' ) === false && strpos( $hook, 'rtb_settings' ) === false ) {
        return;
    }
    ?>
    <style>/* Global Font */
.rtb-booking-wrapper * {
    font-family: 'Inter', system-ui, -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif;
}

/* HEADER TABS */
.header-tab {
    display: flex;
    align-items: center;
    padding: 0.4rem 0.6rem;
    border-radius: 9999px;
    background: rgba(156, 163, 175, 0.12); /* Soft grey */
    transition: background 0.2s ease, transform 0.15s ease;
}

.header-tab.current {
    background: rgba(75, 85, 99, 0.85); /* Grey instead of black */
    transform: translateY(-1px);
}

.header-tab.complete {
    background: rgba(107, 114, 128, 0.12); /* Light slate grey */
}

/* Step Index Circle */
.header-tab .step-index {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 1.7rem;
    height: 1.7rem;
    border-radius: 9999px;
    font-size: 0.75rem;
    font-weight: 700;
    margin-right: 0.35rem;
    background: rgba(107, 114, 128, 0.9); /* grey */
    color: #e5e7eb;
}

.header-tab.current .step-index {
    background: #f4f4f5;
    color: #1f2937; /* grey instead of black */
}

.header-tab.complete .step-index {
    background: #e5e7eb;
    color: #374151; /* grey */
}

/* Progress Bar */
#rtb-progress-bar {
    background: linear-gradient(to right, #4b5563, #6b7280);
}

/* PRIMARY BUTTON */
.rtb-btn-primary {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    background: #4b5563; /* grey */
    color: #ffffff;
    padding: 0.7rem 1.7rem;
    border-radius: 9999px;
    font-size: 0.9rem;
    font-weight: 600;
    box-shadow: 0 12px 30px rgba(75, 85, 99, 0.45);
    transition: background 0.15s ease, transform 0.15s ease, box-shadow 0.15s ease;
}

.rtb-btn-primary:hover {
    background: #374151; /* darker grey */
    transform: translateY(-1px) scale(1.02);
    box-shadow: 0 16px 40px rgba(75, 85, 99, 0.5);
}

.rtb-btn-primary:active {
    transform: translateY(1px) scale(0.97);
    box-shadow: 0 8px 20px rgba(75, 85, 99, 0.55);
}

.rtb-btn-primary:disabled {
    opacity: 0.55;
    cursor: not-allowed;
    box-shadow: none;
    transform: none;
}

/* CARD BUTTONS */
.rtb-card-button {
    transition: transform 0.15s ease, box-shadow 0.15s ease, border-color 0.15s ease, background 0.15s ease;
}

.rtb-card-button:hover {
    transform: translateY(-1px) scale(1.01);
    box-shadow: 0 12px 25px rgba(75, 85, 99, 0.12);
  
}

.rtb-card-button:active {
    transform: translateY(1px) scale(0.98);
    box-shadow: 0 6px 12px rgba(75, 85, 99, 0.18);
}

/* MODAL BLUR */
#rtb-modal {
    backdrop-filter: blur(4px);
}

/* SECTION TITLE */
.rtb-section-title {
    font-size: 0.9rem;
    letter-spacing: 0.08em;
}

@media (min-width: 768px) {
    .rtb-section-title {
        font-size: 1rem;
    }
}

/* ADMIN PANEL */
.rtb-admin-header {
    display:flex;
    align-items:center;
    justify-content:space-between;
    margin-bottom:16px;
}

.rtb-admin-header-title {
    font-size:1.4rem;
    font-weight:700;
    margin:0;
}

.rtb-admin-tag {
    display:inline-flex;
    align-items:center;
    padding:3px 10px;
    border-radius:9999px;
    background:#4b5563; /* grey */
    color:#f9fafb;
    font-size:11px;
    text-transform:uppercase;
    letter-spacing:0.12em;
}

.rtb-admin-card {
    background:#ffffff;
    border-radius:12px;
    border:1px solid #e5e7eb;
    padding:16px 18px;
    box-shadow:0 8px 18px rgba(75,85,99,0.05);
    margin-bottom:16px;
}

.rtb-admin-subtitle {
    color:#6b7280;
    font-size:13px;
    margin-top:4px;
}

.rtb-badge-pill {
    display:inline-block;
    border-radius:9999px;
    padding:3px 8px;
    font-size:11px;
    background:#f3f4f6;
    color:#4b5563;
}

.rtb-admin-table .column-actions {
    width:110px;
}
</style>
    <?php
}
add_action( 'admin_head', 'rtb_admin_styles' );

/**
 * Admin settings page.
 */
function rtb_render_settings_page() {
    if ( ! current_user_can( 'manage_options' ) ) {
        return;
    }

    $currency      = get_option( 'rtb_currency', 'gbp' );
    $currency_sym  = rtb_get_currency_symbol( $currency );
    $deposit_adult = (float) get_option( 'rtb_deposit_adult', 10 );
    $deposit_child = (float) get_option( 'rtb_deposit_child', 10 );
    $deposit_inf   = (float) get_option( 'rtb_deposit_infant', 10 );
    $max_guests    = (int) get_option( 'rtb_max_guests', 10 );
    $meal_json     = get_option( 'rtb_meal_config', '' );

    if ( '' === $meal_json ) {
        $meal_json = wp_json_encode( rtb_default_meal_config(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES );
    }

    $brand_name        = get_option( 'rtb_brand_name', 'Royal PaCricket UK' );
    $brand_badge       = get_option( 'rtb_brand_badge', $brand_name );
    $front_title       = get_option( 'rtb_front_title', 'Reserve Your Dining Experience' );
    $front_subtitle    = get_option( 'rtb_front_subtitle', 'Secure your table in a few simple steps.' );
    $email_subject_pre = get_option( 'rtb_email_subject_prefix', 'Your Reservation Confirmation – ' );
    ?>
    <div class="wrap">
        <div class="rtb-admin-header">
            <div>
                <h1 class="rtb-admin-header-title"><?php esc_html_e( 'Restaurant Booking Settings', 'royal-booking' ); ?></h1>
                <p class="rtb-admin-subtitle">
                    Control Stripe, deposits, branding, labels, and time slots without editing code.
                </p>
            </div>
            <span class="rtb-admin-tag">
                Booking System
            </span>
        </div>

        <form method="post" action="options.php">
            <?php
            settings_fields( 'rtb_settings' );
            do_settings_sections( 'rtb_settings' );
            ?>

            <div class="rtb-admin-card">
                <h2><?php esc_html_e( 'Branding & Text', 'royal-booking' ); ?></h2>
                <table class="form-table" role="presentation">
                    <tr>
                        <th scope="row"><label for="rtb_brand_name"><?php esc_html_e( 'Restaurant / Brand Name', 'royal-booking' ); ?></label></th>
                        <td>
                            <input type="text" name="rtb_brand_name" id="rtb_brand_name" class="regular-text"
                                   value="<?php echo esc_attr( $brand_name ); ?>" />
                            <p class="description">
                                Used in emails, admin headings and summaries (e.g. "Royal PaCricket UK").
                            </p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="rtb_brand_badge"><?php esc_html_e( 'Badge Text (small label above heading)', 'royal-booking' ); ?></label></th>
                        <td>
                            <input type="text" name="rtb_brand_badge" id="rtb_brand_badge" class="regular-text"
                                   value="<?php echo esc_attr( $brand_badge ); ?>" />
                            <p class="description">
                                Small text chip on the form (e.g. "Royal PaCricket UK").
                            </p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="rtb_front_title"><?php esc_html_e( 'Main Booking Heading', 'royal-booking' ); ?></label></th>
                        <td>
                            <input type="text" name="rtb_front_title" id="rtb_front_title" class="regular-text"
                                   value="<?php echo esc_attr( $front_title ); ?>" />
                            <p class="description">
                                Big title at the top of the booking form.
                            </p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="rtb_front_subtitle"><?php esc_html_e( 'Booking Subtitle / Description', 'royal-booking' ); ?></label></th>
                        <td>
                            <textarea name="rtb_front_subtitle" id="rtb_front_subtitle" rows="3" class="large-text"><?php echo esc_textarea( $front_subtitle ); ?></textarea>
                            <p class="description">
                                Appears under the heading on the booking form.
                            </p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="rtb_email_subject_prefix"><?php esc_html_e( 'Email Subject Prefix', 'royal-booking' ); ?></label></th>
                        <td>
                            <input type="text" name="rtb_email_subject_prefix" id="rtb_email_subject_prefix" class="regular-text"
                                   value="<?php echo esc_attr( $email_subject_pre ); ?>" />
                            <p class="description">
                                Example final subject: <code><?php echo esc_html( $email_subject_pre . $brand_name . ' (RTB-123)' ); ?></code>
                            </p>
                        </td>
                    </tr>
                </table>
            </div>

            <div class="rtb-admin-card">
                <h2><?php esc_html_e( 'Stripe & Currency', 'royal-booking' ); ?></h2>
                <table class="form-table" role="presentation">
                    <tr>
                        <th scope="row"><label for="rtb_stripe_mode"><?php esc_html_e( 'Stripe Mode', 'royal-booking' ); ?></label></th>
                        <td>
                            <?php $mode = get_option( 'rtb_stripe_mode', 'test' ); ?>
                            <select name="rtb_stripe_mode" id="rtb_stripe_mode">
                                <option value="test" <?php selected( $mode, 'test' ); ?>><?php esc_html_e( 'Test', 'royal-booking' ); ?></option>
                                <option value="live" <?php selected( $mode, 'live' ); ?>><?php esc_html_e( 'Live', 'royal-booking' ); ?></option>
                            </select>
                            <p class="description"><?php esc_html_e( 'Use Test while testing and switch to Live for real payments.', 'royal-booking' ); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="rtb_stripe_publishable_key"><?php esc_html_e( 'Stripe Publishable Key', 'royal-booking' ); ?></label></th>
                        <td>
                            <input type="text" name="rtb_stripe_publishable_key" id="rtb_stripe_publishable_key" class="regular-text"
                                   value="<?php echo esc_attr( get_option( 'rtb_stripe_publishable_key', '' ) ); ?>" />
                            <p class="description"><?php esc_html_e( 'Starts with pk_test_ or pk_live_.', 'royal-booking' ); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="rtb_stripe_secret_key"><?php esc_html_e( 'Stripe Secret Key', 'royal-booking' ); ?></label></th>
                        <td>
                            <input type="password" name="rtb_stripe_secret_key" id="rtb_stripe_secret_key" class="regular-text"
                                   value="<?php echo esc_attr( get_option( 'rtb_stripe_secret_key', '' ) ); ?>" />
                            <p class="description"><?php esc_html_e( 'Starts with sk_test_ or sk_live_.', 'royal-booking' ); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="rtb_currency"><?php esc_html_e( 'Currency', 'royal-booking' ); ?></label></th>
                        <td>
                            <input type="text" name="rtb_currency" id="rtb_currency" class="regular-text"
                                   value="<?php echo esc_attr( $currency ); ?>" />
                            <p class="description"><?php esc_html_e( '3-letter code (e.g. gbp, eur, usd). This sets what guests are charged in Stripe.', 'royal-booking' ); ?></p>
                        </td>
                    </tr>
                </table>
            </div>

            <div class="rtb-admin-card">
                <h2><?php esc_html_e( 'Deposit & Capacity', 'royal-booking' ); ?></h2>
                <table class="form-table" role="presentation">
                    <tr>
                        <th scope="row"><label for="rtb_deposit_adult"><?php esc_html_e( 'Deposit per Adult', 'royal-booking' ); ?></label></th>
                        <td>
                            <input type="number" step="0.01" min="0" name="rtb_deposit_adult" id="rtb_deposit_adult"
                                   value="<?php echo esc_attr( $deposit_adult ); ?>" /> <?php echo esc_html( $currency_sym ); ?>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="rtb_deposit_child"><?php esc_html_e( 'Deposit per Child (4–10)', 'royal-booking' ); ?></label></th>
                        <td>
                            <input type="number" step="0.01" min="0" name="rtb_deposit_child" id="rtb_deposit_child"
                                   value="<?php echo esc_attr( $deposit_child ); ?>" /> <?php echo esc_html( $currency_sym ); ?>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="rtb_deposit_infant"><?php esc_html_e( 'Deposit per Infant (0–3)', 'royal-booking' ); ?></label></th>
                        <td>
                            <input type="number" step="0.01" min="0" name="rtb_deposit_infant" id="rtb_deposit_infant"
                                   value="<?php echo esc_attr( $deposit_inf ); ?>" /> <?php echo esc_html( $currency_sym ); ?>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="rtb_max_guests"><?php esc_html_e( 'Maximum Guests per Booking', 'royal-booking' ); ?></label></th>
                        <td>
                            <input type="number" step="1" min="1" name="rtb_max_guests" id="rtb_max_guests"
                                   value="<?php echo esc_attr( $max_guests ); ?>" />
                            <p class="description"><?php esc_html_e( 'Total (adults + children + infants).', 'royal-booking' ); ?></p>
                        </td>
                    </tr>
                </table>
            </div>

            <div class="rtb-admin-card">
                <h2><?php esc_html_e( 'Meal Types & Time Slots', 'royal-booking' ); ?></h2>
                <p class="description" style="max-width:800px;">
                    <?php esc_html_e( 'Control all meals and slots using JSON. Each meal has an id, label, and slots (each with label + seating array).', 'royal-booking' ); ?>
                </p>
                <table class="form-table" role="presentation">
                    <tr>
                        <th scope="row"><label for="rtb_meal_config"><?php esc_html_e( 'Configuration JSON', 'royal-booking' ); ?></label></th>
                        <td>
                            <textarea name="rtb_meal_config" id="rtb_meal_config" rows="14" cols="80"
                                      class="large-text code"><?php echo esc_textarea( $meal_json ); ?></textarea>
                            <p class="description">
                                Example:
                                <code>[{"id":"weekday_dinner","label":"Week Days - Dinner","slots":[{"label":"5:00 PM - 5:30 PM","seating":["5:00 PM","5:15 PM"]}]}]</code>
                            </p>
                        </td>
                    </tr>
                </table>
            </div>

            <?php submit_button(); ?>
        </form>
    </div>
    <?php
}

/**
 * Admin bookings list with delete + special requests.
 */
function rtb_render_bookings_page() {
    if ( ! current_user_can( 'manage_options' ) ) {
        return;
    }

    global $wpdb;
    $table_name = $wpdb->prefix . 'rtb_bookings';

    // Handle delete.
    if ( isset( $_GET['rtb_action'], $_GET['booking_id'], $_GET['_rtb_nonce'] ) && 'delete' === $_GET['rtb_action'] ) { // phpcs:ignore WordPress.Security.NonceVerification
        $booking_id = (int) $_GET['booking_id']; // phpcs:ignore WordPress.Security.NonceVerification
        if ( $booking_id > 0 && wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_rtb_nonce'] ) ), 'rtb_delete_booking_' . $booking_id ) ) { // phpcs:ignore WordPress.Security.NonceVerification
            $deleted = $wpdb->delete( $table_name, array( 'id' => $booking_id ), array( '%d' ) );
            if ( $deleted ) {
                echo '<div class="notice notice-success is-dismissible"><p>Booking deleted successfully.</p></div>';
            } else {
                echo '<div class="notice notice-error is-dismissible"><p>Unable to delete this booking.</p></div>';
            }
        } else {
            echo '<div class="notice notice-error is-dismissible"><p>Security check failed. Booking not deleted.</p></div>';
        }
    }

    $per_page = 20;
    $page     = isset( $_GET['paged'] ) ? max( 1, (int) $_GET['paged'] ) : 1; // phpcs:ignore WordPress.Security.NonceVerification
    $offset   = ( $page - 1 ) * $per_page;

    $total    = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $table_name" ); // phpcs:ignore WordPress.DB
    $bookings = $wpdb->get_results(
        $wpdb->prepare(
            "SELECT * FROM $table_name ORDER BY created_at DESC LIMIT %d OFFSET %d",
            $per_page,
            $offset
        )
    );

    $total_pages  = max( 1, ceil( $total / $per_page ) );
    $currency     = get_option( 'rtb_currency', 'gbp' );
    $currency_sym = rtb_get_currency_symbol( $currency );
    $brand_name   = get_option( 'rtb_brand_name', 'Restaurant' );
    ?>
    <div class="wrap">
        <div class="rtb-admin-header">
            <div>
                <h1 class="rtb-admin-header-title"><?php echo esc_html( $brand_name ); ?> – <?php esc_html_e( 'Bookings', 'royal-booking' ); ?></h1>
                <p class="rtb-admin-subtitle">
                    View confirmed reservations, deposit status, and guest details. You can delete entries if needed.
                </p>
            </div>
            <span class="rtb-admin-tag">
                Live Bookings
            </span>
        </div>

        <div class="rtb-admin-card">
            <p class="description" style="margin:0 0 12px;">
                Total Bookings: <strong><?php echo (int) $total; ?></strong>
                &nbsp;·&nbsp;
                Currency: <span class="rtb-badge-pill"><?php echo esc_html( strtoupper( $currency ) ); ?></span>
            </p>

            <table class="widefat fixed striped rtb-admin-table">
                <thead>
                <tr>
                    <th><?php esc_html_e( 'ID', 'royal-booking' ); ?></th>
                    <th><?php esc_html_e( 'Date', 'royal-booking' ); ?></th>
                    <th><?php esc_html_e( 'Meal', 'royal-booking' ); ?></th>
                    <th><?php esc_html_e( 'Time', 'royal-booking' ); ?></th>
                    <th><?php esc_html_e( 'Guests', 'royal-booking' ); ?></th>
                    <th><?php esc_html_e( 'Name', 'royal-booking' ); ?></th>
                    <th><?php esc_html_e( 'Email', 'royal-booking' ); ?></th>
                    <th><?php esc_html_e( 'Deposit', 'royal-booking' ); ?></th>
                    <th><?php esc_html_e( 'Stripe Status', 'royal-booking' ); ?></th>
                    <th><?php esc_html_e( 'Booking Status', 'royal-booking' ); ?></th>
                    <th><?php esc_html_e( 'Requests', 'royal-booking' ); ?></th>
                    <th class="column-actions"><?php esc_html_e( 'Actions', 'royal-booking' ); ?></th>
                </tr>
                </thead>
                <tbody>
                <?php if ( $bookings ) : ?>
                    <?php foreach ( $bookings as $booking ) : ?>
                        <tr>
                            <td><?php echo (int) $booking->id; ?></td>
                            <td><?php echo esc_html( $booking->booking_date . ' (' . $booking->booking_day . ')' ); ?></td>
                            <td><?php echo esc_html( $booking->meal_type ); ?></td>
                            <td><?php echo esc_html( $booking->seating_time ); ?></td>
                            <td><?php echo esc_html( $booking->total_guests ); ?></td>
                            <td><?php echo esc_html( $booking->customer_name ); ?></td>
                            <td><?php echo esc_html( $booking->customer_email ); ?></td>
                            <td><?php echo esc_html( $currency_sym . number_format( (float) $booking->deposit_amount, 2 ) ); ?></td>
                            <td><?php echo esc_html( $booking->stripe_status ); ?></td>
                            <td><?php echo esc_html( $booking->status ); ?></td>
                            <td>
                                <?php
                                if ( ! empty( $booking->special_requests ) ) {
                                    $excerpt = wp_html_excerpt( wp_strip_all_tags( $booking->special_requests ), 60, '…' );
                                    echo '<span title="' . esc_attr( wp_strip_all_tags( $booking->special_requests ) ) . '">' . esc_html( $excerpt ) . '</span>';
                                } else {
                                    echo '—';
                                }
                                ?>
                            </td>
                            <td>
                                <?php
                                $delete_url = wp_nonce_url(
                                    add_query_arg(
                                        array(
                                            'page'       => 'rtb_bookings',
                                            'rtb_action' => 'delete',
                                            'booking_id' => (int) $booking->id,
                                        ),
                                        admin_url( 'admin.php' )
                                    ),
                                    'rtb_delete_booking_' . (int) $booking->id,
                                    '_rtb_nonce'
                                );
                                ?>
                                <a href="<?php echo esc_url( $delete_url ); ?>"
                                   class="button button-small button-link-delete"
                                   onclick="return confirm('Delete this booking permanently?');">
                                    <?php esc_html_e( 'Delete', 'royal-booking' ); ?>
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php else : ?>
                    <tr><td colspan="12"><?php esc_html_e( 'No bookings found.', 'royal-booking' ); ?></td></tr>
                <?php endif; ?>
                </tbody>
            </table>

            <?php if ( $total_pages > 1 ) : ?>
                <div class="tablenav">
                    <div class="tablenav-pages">
                        <?php
                        echo paginate_links(
                            array(
                                'base'      => add_query_arg( 'paged', '%#%' ),
                                'format'    => '',
                                'prev_text' => '«',
                                'next_text' => '»',
                                'total'     => $total_pages,
                                'current'   => $page,
                            )
                        );
                        ?>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </div>
    <?php
}

/**
 * Stripe secret key.
 */
function rtb_get_stripe_secret_key() {
    return trim( (string) get_option( 'rtb_stripe_secret_key', '' ) );
}

/**
 * Stripe HTTP request helper (no Composer needed).
 */
function rtb_stripe_request( $method, $endpoint, $params = array() ) {
    $secret_key = rtb_get_stripe_secret_key();
    if ( '' === $secret_key ) {
        return new WP_Error(
            'rtb_stripe_key_missing',
            __( 'Stripe secret key is not configured in Booking settings.', 'royal-booking' )
        );
    }

    $url = 'https://api.stripe.com/v1/' . ltrim( $endpoint, '/' );

    $args = array(
        'method'  => strtoupper( $method ),
        'headers' => array(
            'Authorization' => 'Bearer ' . $secret_key,
        ),
        'timeout' => 30,
    );

    if ( 'GET' === strtoupper( $method ) ) {
        if ( ! empty( $params ) ) {
            $url = add_query_arg( $params, $url );
        }
    } else {
        $args['body'] = $params;
    }

    $response = wp_remote_request( $url, $args );

    if ( is_wp_error( $response ) ) {
        return $response;
    }

    $code = wp_remote_retrieve_response_code( $response );
    $body = wp_remote_retrieve_body( $response );
    $data = json_decode( $body, true );

    if ( $code < 200 || $code >= 300 ) {
        if ( isset( $data['error']['message'] ) ) {
            return new WP_Error( 'rtb_stripe_error', 'Stripe error: ' . $data['error']['message'] );
        }
        return new WP_Error( 'rtb_stripe_error', 'Stripe API error. HTTP ' . $code );
    }

    if ( ! is_array( $data ) ) {
        return new WP_Error( 'rtb_stripe_bad_json', 'Stripe returned invalid JSON.' );
    }

    return $data;
}

/**
 * WordPress timezone.
 */
function rtb_get_wp_timezone() {
    if ( function_exists( 'wp_timezone' ) ) {
        return wp_timezone();
    }
    $tz_string = get_option( 'timezone_string' );
    if ( $tz_string ) {
        return new DateTimeZone( $tz_string );
    }
    $offset = (float) get_option( 'gmt_offset', 0 );
    $hours  = (int) $offset;
    $mins   = abs( $offset - $hours ) * 60;
    $offset_string = sprintf( '%+03d:%02d', $hours, $mins );
    return new DateTimeZone( $offset_string );
}

/**
 * Parse "5:15 PM" into [hour, minute] 24h.
 */
function rtb_parse_time_12h_to_24h( $time_str ) {
    $time_str = trim( (string) $time_str );
    if ( '' === $time_str ) {
        return false;
    }

    if ( ! preg_match( '/^(\d{1,2}):(\d{2})\s*(AM|PM)$/i', $time_str, $matches ) ) {
        return false;
    }

    $hour = (int) $matches[1];
    $min  = (int) $matches[2];
    $ampm = strtoupper( $matches[3] );

    if ( 'PM' === $ampm && 12 !== $hour ) {
        $hour += 12;
    } elseif ( 'AM' === $ampm && 12 === $hour ) {
        $hour = 0;
    }

    if ( $hour < 0 || $hour > 23 || $min < 0 || $min > 59 ) {
        return false;
    }

    return array(
        'hour'   => $hour,
        'minute' => $min,
    );
}

/**
 * Check if given date + seating time is in the past (server-side validation).
 */
function rtb_is_datetime_in_past( $date_ymd, $seating_time ) {
    $parsed = rtb_parse_time_12h_to_24h( $seating_time );
    if ( ! $parsed ) {
        return true;
    }

    try {
        $tz  = rtb_get_wp_timezone();
        $dt  = new DateTimeImmutable( $date_ymd . ' ' . $parsed['hour'] . ':' . $parsed['minute'] . ':00', $tz );
        $now = new DateTimeImmutable( 'now', $tz );
        return ( $dt < $now );
    } catch ( Exception $e ) {
        return true;
    }
}

/**
 * Validate UK phone number server-side.
 */
function rtb_validate_uk_phone_server( $phone ) {
    $phone = preg_replace( '/\s+/', '', $phone );
    
    // UK phone number regex
    $pattern = '/^(?:(?:\(?(?:0(?:0|11)\)?[\s-]?\(?|\+)44\)?[\s-]?(?:\(?0\)?[\s-]?)?)|(?:\(?0))(?:(?:\d{5}\)?[\s-]?\d{4,5})|(?:\d{4}\)?[\s-]?(?:\d{5}|\d{3}[\s-]?\d{3}))|(?:\d{3}\)?[\s-]?\d{3}[\s-]?\d{3,4})|(?:\d{2}\)?[\s-]?\d{4}[\s-]?\d{4}))(?:[\s-]?(?:x|ext\.?|\#)\d{3,4})?$/';
    
    return preg_match( $pattern, $phone );
}

/**
 * Enqueue frontend assets.
 */
function rtb_enqueue_assets() {
    if ( is_admin() ) {
        return;
    }

    wp_enqueue_style(
        'rtb-inter-font',
        'https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap',
        array(),
        null
    );

    wp_enqueue_script(
        'rtb-tailwind',
        'https://cdn.tailwindcss.com',
        array(),
        null,
        false
    );

    wp_enqueue_script(
        'rtb-stripe-js',
        'https://js.stripe.com/v3/',
        array(),
        null,
        true
    );

    wp_enqueue_script(
        'rtb-booking-js',
        RTB_PLUGIN_URL . 'assets/js/rtb-booking.js',
        array( 'rtb-stripe-js' ),
        RTB_PLUGIN_VERSION,
        true
    );

    $currency     = get_option( 'rtb_currency', 'gbp' );
    $currency_sym = rtb_get_currency_symbol( $currency );

    wp_localize_script(
        'rtb-booking-js',
        'RTB_CONFIG',
        array(
            'ajaxUrl'         => admin_url( 'admin-ajax.php' ),
            'nonce'           => wp_create_nonce( 'rtb_booking_nonce' ),
            'stripePublicKey' => (string) get_option( 'rtb_stripe_publishable_key', '' ),
            'currency'        => strtolower( $currency ),
            'currencySymbol'  => $currency_sym,
            'depositAdult'    => (float) get_option( 'rtb_deposit_adult', 10 ),
            'depositChild'    => (float) get_option( 'rtb_deposit_child', 10 ),
            'depositInfant'   => (float) get_option( 'rtb_deposit_infant', 10 ),
            'maxGuests'       => (int) get_option( 'rtb_max_guests', 10 ),
            'meals'           => rtb_get_meal_config(),
        )
    );
}
add_action( 'wp_enqueue_scripts', 'rtb_enqueue_assets' );

/**
 * Shortcode [rtb_booking_form].
 */
function rtb_booking_shortcode() {
    $brand_badge    = get_option( 'rtb_brand_badge', get_option( 'rtb_brand_name', 'Royal PaCricket UK' ) );
    $front_title    = get_option( 'rtb_front_title', 'Reserve Your Dining Experience' );
    $front_subtitle = get_option( 'rtb_front_subtitle', 'Secure your table in a few simple steps.' );

    ob_start();
    ?>
    <style>
        .rtb-booking-wrapper * {
            font-family: 'Inter', system-ui, -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif;
        }
        
        /* Responsive fixes */
        @media (max-width: 767px) {
            /* Header tabs - responsive */
            #booking-header .flex {
                flex-direction: column;
                align-items: flex-start;
                gap: 8px;
            }
            
            #booking-header .flex > .flex-1 {
                flex: 0 0 auto;
                width: 100%;
                margin-bottom: 4px;
            }
            
            .header-tab {
                width: 100%;
                padding: 0.5rem;
                justify-content: center;
            }
            
            .header-tab .step-index {
                width: 1.5rem;
                height: 1.5rem;
                font-size: 0.7rem;
            }
            
            /* Main container padding */
            .rtb-booking-wrapper {
                padding-left: 12px;
                padding-right: 12px;
            }
            
            /* Grid adjustments */
            .step-content.grid {
                grid-template-columns: 1fr !important;
                gap: 20px !important;
            }
            
            /* Button fixes */
            .rtb-btn-primary {
                padding: 0.6rem 1rem;
                font-size: 0.85rem;
                width: 100%;
                margin-bottom: 8px;
            }
            
            /* Navigation buttons container */
            .flex.items-center.justify-between.pt-4 {
                flex-direction: column;
                gap: 12px;
            }
            
            .flex.items-center.justify-between.pt-4 > button {
                width: 100%;
            }
            
            /* Guest summary */
            .lg\\:col-span-2 {
                margin-top: 20px;
            }
            
            /* Date selection */
            .date-option {
                padding: 12px;
            }
            
            /* Modal */
            #rtb-modal {
                padding-left: 16px;
                padding-right: 16px;
            }
            
            /* Hide decorative elements on mobile */
            .hidden.md\\:flex {
                display: none !important;
            }
        }
        
        @media (max-width: 480px) {
            /* Further mobile optimizations */
            .rtb-booking-wrapper {
                padding-left: 8px;
                padding-right: 8px;
                padding-top: 20px;
                padding-bottom: 20px;
            }
            
            .max-w-5xl.mx-auto.bg-white\\/95 {
                border-radius: 12px;
            }
            
            main.p-5 {
                padding: 16px !important;
            }
            
            h1.text-\\[1\\.8rem\\] {
                font-size: 1.5rem !important;
            }
            
            .header-tab p.text-xl {
                font-size: 0.9rem !important;
            }
            
            /* Guest count buttons */
            .flex.items-center.space-x-3 {
                gap: 8px;
            }
            
            #adults-display, #children-display, #infants-display {
                width: 60px;
                font-size: 0.8rem;
            }
        }
        
        @media (min-width: 768px) and (max-width: 1023px) {
            /* Tablet optimizations */
            .step-content.grid {
                grid-template-columns: repeat(2, 1fr) !important;
                gap: 24px !important;
            }
            
            .lg\\:col-span-3 {
                grid-column: span 2;
            }
            
            .lg\\:col-span-2 {
                grid-column: span 2;
            }
            
            .header-tab {
                padding: 0.3rem 0.5rem;
            }
            
            .header-tab p.text-xl {
                font-size: 0.85rem !important;
            }
        }
        
        /* Base styles remain the same */
        .header-tab {
            display: flex;
            align-items: center;
            padding: 0.4rem 0.6rem;
            border-radius: 9999px;
            background: rgba(44, 44, 46, 0.09);
            transition: background 0.2s ease, transform 0.15s ease;
        }
        .header-tab.current {
            background: rgba(24, 24, 27, 0.85);
            transform: translateY(-1px);
        }
        .header-tab.complete {
            background: rgba(82, 82, 91, 0.12);
        }
        .header-tab .step-index {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 1.7rem;
            height: 1.7rem;
            border-radius: 9999px;
            font-size: 0.75rem;
            font-weight: 700;
            margin-right: 0.35rem;
            background: rgba(44, 44, 46, 0.9);
            color: #e5e7eb;
        }
        .header-tab.current .step-index {
            background: #f4f4f5;
            color: #09090b;
        }
        .header-tab.complete .step-index {
            background: #e5e7eb;
            color: #27272a;
        }
        #rtb-progress-bar {
            background: linear-gradient(to right, #111827, #4b5563);
        }
        .rtb-btn-primary {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            background: #111827;
            color: #ffffff;
            padding: 0.7rem 1.7rem;
            border-radius: 9999px;
            font-size: 0.9rem;
            font-weight: 600;
            box-shadow: 0 12px 30px rgba(15, 23, 42, 0.45);
            transition: background 0.15s ease, transform 0.15s ease, box-shadow 0.15s ease;
        }
        .rtb-btn-primary:hover {
            background: #020617;
            transform: translateY(-1px) scale(1.02);
            box-shadow: 0 16px 40px rgba(15, 23, 42, 0.5);
        }
        .rtb-btn-primary:active {
            transform: translateY(1px) scale(0.97);
            box-shadow: 0 8px 20px rgba(15, 23, 42, 0.55);
        }
        .rtb-btn-primary:disabled {
            opacity: 0.55;
            cursor: not-allowed;
            box-shadow: none;
            transform: none;
        }
        .rtb-card-button {
            transition: transform 0.15s ease, box-shadow 0.15s ease, border-color 0.15s ease, background 0.15s ease;
        }
        .rtb-card-button:hover {
            transform: translateY(-1px) scale(1.01);
            box-shadow: 0 12px 25px rgba(15, 23, 42, 0.12);
            background: #f9fafb;
        }
        .rtb-card-button:active {
            transform: translateY(1px) scale(0.98);
            box-shadow: 0 6px 12px rgba(15, 23, 42, 0.18);
        }
        #rtb-modal {
            backdrop-filter: blur(4px);
        }
        /* Make section headings bigger & more readable */
        .rtb-section-title {
            font-size: 0.9rem;
            letter-spacing: 0.08em;
        }
        @media (min-width: 768px) {
            .rtb-section-title {
                font-size: 1rem;
            }
        }
        
        /* Remove blue background on hover and active for all RTB buttons */
        .rtb-card-button:hover,
        .rtb-card-button:focus,
        .rtb-card-button:active {
            background-color: #fff !important; /* Keep original background white */
            color: inherit !important;         /* Keep text color same */
            box-shadow: none !important;       /* Remove any focus/active shadow */
        }

        /* Optional: Remove ring or outline if you want fully flat hover effect */
        .rtb-card-button:focus {
            outline: none !important;
        }
        
        /* Ensure buttons don't overflow */
        button, .rtb-btn-primary {
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        
        /* Mobile navigation button improvements */
        @media (max-width: 767px) {
            .flex.items-center.justify-between.pt-4 {
                display: flex !important;
                flex-direction: column !important;
                gap: 10px !important;
                width: 100% !important;
            }
            
            .flex.items-center.justify-between.pt-4 > button {
                width: 100% !important;
                max-width: 100% !important;
                margin: 0 !important;
            }
        }

        /* Error styles */
        .border-red-500 {
            border-color: #ef4444 !important;
        }
        
        .focus\\:ring-red-500:focus {
            --tw-ring-color: #ef4444 !important;
        }
        
        .text-red-600 {
            color: #dc2626 !important;
        }

    </style>

    <div class="rtb-booking-wrapper min-h-screen bg-gradient-to-br from-zinc-50 via-zinc-100 to-zinc-200 py-10 px-4">
        <div class="max-w-5xl mx-auto mb-8 text-center text-zinc-900">
            <p class="inline-flex items-center px-3 py-1 rounded-full border border-zinc-300 bg-white/70 text-[11px] font-medium uppercase tracking-[0.24em] mb-4 shadow-sm">
                <span class="w-1.5 h-1.5 rounded-full bg-zinc-500 mr-2"></span>
                <?php echo esc_html( $brand_badge ); ?>
            </p>
            <h1 class="text-[1.8rem] md:text-[2.4rem] lg:text-[2.8rem] font-extrabold mb-3 leading-tight">
                <?php echo esc_html( $front_title ); ?>
            </h1>
            <p class="text-sm md:text-base text-zinc-600 max-w-2xl mx-auto">
                <?php echo esc_html( $front_subtitle ); ?>
            </p>
        </div>

        <div class="max-w-5xl mx-auto bg-white/95 backdrop-blur-xl rounded-2xl shadow-[0_14px_45px_rgba(15,23,42,0.18)] overflow-hidden border border-zinc-200">
            <!-- Header / steps -->
            <header id="booking-header" class="relative bg-gradient-to-r from-zinc-900 via-zinc-800 to-zinc-900 text-white">
                <div class="absolute inset-x-0 bottom-0 h-1 bg-zinc-800/80">
                    <div id="rtb-progress-bar" class="h-full transition-all duration-300" style="width:25%;"></div>
                </div>
                <div class="px-4 sm:px-6 pt-4 pb-6">
                    <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center space-y-4 sm:space-y-0 w-full">
                        <div class="flex flex-col sm:flex-row items-start sm:items-center space-y-3 sm:space-y-0 sm:space-x-4 w-full">
                            <div class="w-full sm:w-auto">
                                <div class="header-tab current" data-step="1">
                                    <div class="ml-1">
                                        <p class="text-lg sm:text-xl font-semibold">Date &amp; Time</p>
                                    </div>
                                </div>
                            </div>
                            <div class="w-full sm:w-auto">
                                <div class="header-tab" data-step="2">
                                    <div class="ml-1">
                                        <p class="text-lg sm:text-xl font-semibold">Guests</p>
                                    </div>
                                </div>
                            </div>
                            <div class="w-full sm:w-auto">
                                <div class="header-tab" data-step="3">
                                    <div class="ml-1">
                                        <p class="text-lg sm:text-xl font-semibold">Details</p>
                                    </div>
                                </div>
                            </div>
                            <div class="w-full sm:w-auto">
                                <div class="header-tab" data-step="4">
                                    <div class="ml-1">
                                        <p class="text-lg sm:text-xl font-semibold">Payment</p>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="hidden md:flex items-center text-[11px] text-zinc-300/90 ml-6">
                            <svg class="w-4 h-4 mr-1 text-zinc-100" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6v6l4 2"></path>
                            </svg>
                        </div>
                    </div>
                </div>
            </header>

            <main class="p-4 sm:p-5 md:p-8 lg:p-10 bg-zinc-50/90">
                <form id="booking-form" onsubmit="return false;" class="space-y-6 md:space-y-8">
                    <!-- STEP 1 -->
                    <section id="step-1" data-step="1" class="step-content grid grid-cols-1 lg:grid-cols-4 gap-4 sm:gap-6 lg:gap-8">
                        <!-- DATE -->
                        <div class="flex flex-col space-y-4">
                            <h3 class="rtb-section-title text-zinc-800 font-semibold uppercase tracking-[0.16em]">Reservation Date</h3>
                            <p class="text-xs text-zinc-500 mb-1">
                                Choose your date. Only today or future dates are available.
                            </p>
                            <div id="date-selection-container" class="space-y-3"></div>
                            <div id="date-error" class="mt-1 text-xs text-red-600 hidden"></div>
                            <div class="pt-4 space-y-2">
                                <span class="text-xs text-zinc-500 block font-medium">Or select a custom date</span>
                                <input type="date" id="future-date-select" class="p-3 w-full rounded-lg border border-zinc-200 bg-white/90 text-zinc-800 text-sm focus:outline-none focus:ring-2 focus:ring-zinc-700 focus:border-zinc-700">
                            </div>
                        </div>

                        <!-- MEAL TYPE -->
                        <div class="flex flex-col space-y-4">
                            <h3 class="rtb-section-title text-zinc-800 font-semibold uppercase tracking-[0.16em]">Meal Type</h3>
                            <p class="text-xs text-zinc-500 mb-1">
                                Select service type (fully configurable from admin).
                            </p>
                            <div id="meal-type-container" class="space-y-3"></div>
                            <div id="meal-type-error" class="mt-1 text-xs text-red-600 hidden"></div>
                        </div>

                        <!-- TIME SLOT -->
                        <div class="flex flex-col space-y-4">
                            <h3 class="rtb-section-title text-zinc-800 font-semibold uppercase tracking-[0.16em]">Time Slot</h3>
                            <p class="text-xs text-zinc-500 mb-1">
                                For today, slots that are entirely in the past are removed.
                            </p>
                            <div id="time-slots-container" class="space-y-3">
                                <div class="p-3 rounded-lg bg-zinc-100 text-zinc-500 text-xs border border-dashed border-zinc-200">
                                    Please select a meal type first.
                                </div>
                            </div>
                            <div id="time-slot-error" class="mt-1 text-xs text-red-600 hidden"></div>
                        </div>

                        <!-- SEATING TIME -->
                        <div class="flex flex-col space-y-4">
                            <h3 class="rtb-section-title text-zinc-800 font-semibold uppercase tracking-[0.16em]">Seating Time</h3>
                            <p class="text-xs text-zinc-500 mb-1">
                                Only future seating times for today are shown.
                            </p>
                            <div id="seating-time-container" class="space-y-3">
                                <div class="p-3 rounded-lg bg-zinc-100 text-zinc-500 text-xs border border-dashed border-zinc-200">
                                    Please select a time slot first.
                                </div>
                            </div>
                            <div id="seating-time-error" class="mt-1 text-xs text-red-600 hidden"></div>

                            <div class="mt-auto pt-6 text-right">
                                <button type="button" id="next-step-1" class="rtb-btn-primary w-full sm:w-auto">
                                    Next: Guests
                                    <svg class="w-4 h-4 ml-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"></path>
                                    </svg>
                                </button>
                            </div>
                        </div>
                    </section>

                    <!-- STEP 2: GUESTS -->
                    <section id="step-2" data-step="2" class="step-content hidden grid grid-cols-1 lg:grid-cols-5 gap-4 sm:gap-6 lg:gap-8">
                        <div class="lg:col-span-3 space-y-6">
                            <h3 class="rtb-section-title text-zinc-800 font-semibold uppercase tracking-[0.16em]">Guest Details</h3>

                            <!-- Adults -->
                           <div class="p-4 rounded-xl bg-white border border-zinc-200 shadow-sm flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4">
    <div class="flex flex-col">
        <div class="flex flex-col sm:flex-row sm:items-center space-y-1 sm:space-y-0 sm:space-x-2">
            <p class="text-sm font-semibold text-zinc-900">Adults</p>
            <p id="deposit-adult-label" class="text-[11px] text-zinc-900">Deposit per adult</p>
        </div>
        <p class="text-xs text-zinc-500 mt-1">Ages 11+</p>
    </div>
    <div class="flex items-center space-x-3">
        <button type="button" id="adults-minus" class="w-8 h-8 rounded-full border border-zinc-300 flex items-center justify-center text-zinc-700 bg-white hover:bg-zinc-100 disabled:opacity-50 disabled:cursor-not-allowed" onclick="RTB.handleCountChange('adults', -1)">
            –
        </button>
        <span id="adults-display" class="w-16 text-center text-sm font-semibold text-zinc-900">1 Adult</span>
        <button type="button" id="adults-plus" class="w-8 h-8 rounded-full border border-zinc-900 flex items-center justify-center text-white bg-zinc-900 hover:bg-black" onclick="RTB.handleCountChange('adults', 1)">
            +
        </button>
    </div>
</div>
<div id="adults-error" class="mt-1 text-xs text-red-600 hidden"></div>


                   <!-- Children -->
<div class="p-4 rounded-xl bg-white border border-zinc-200 shadow-sm flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4">
    <div class="flex flex-col">
        <div class="flex flex-col sm:flex-row sm:items-center space-y-1 sm:space-y-0 sm:space-x-2">
            <p class="text-sm font-semibold text-zinc-900">Children</p>
            <p id="deposit-child-label" class="text-[11px] text-zinc-900">Deposit per child</p>
        </div>
        <p class="text-xs text-zinc-500 mt-1">Ages 4–10</p>
    </div>
    <div class="flex items-center space-x-3">
        <button type="button" id="children-minus" class="w-8 h-8 rounded-full border border-zinc-300 flex items-center justify-center text-zinc-700 bg-white hover:bg-zinc-100 disabled:opacity-50 disabled:cursor-not-allowed" onclick="RTB.handleCountChange('children', -1)">
            –
        </button>
        <span id="children-display" class="w-16 text-center text-sm font-semibold text-zinc-900">0 Children</span>
        <button type="button" id="children-plus" data-age-chip="children" class="w-8 h-8 rounded-full border border-zinc-900 flex items-center justify-center text-white bg-zinc-900 hover:bg-black">
            +
        </button>
    </div>
</div>

<!-- Infants -->
<div class="p-4 rounded-xl bg-white border border-zinc-200 shadow-sm flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4">
    <div class="flex flex-col">
        <div class="flex flex-col sm:flex-row sm:items-center space-y-1 sm:space-y-0 sm:space-x-2">
            <p class="text-sm font-semibold text-zinc-900">Infants</p>
            <p id="deposit-infant-label" class="text-[11px] text-zinc-900">Deposit per infant</p>
        </div>
        <p class="text-xs text-zinc-500 mt-1">Ages 0–3</p>
    </div>
    <div class="flex items-center space-x-3">
        <button type="button" id="infants-minus" class="w-8 h-8 rounded-full border border-zinc-300 flex items-center justify-center text-zinc-700 bg-white hover:bg-zinc-100 disabled:opacity-50 disabled:cursor-not-allowed" onclick="RTB.handleCountChange('infants', -1)">
            –
        </button>
        <span id="infants-display" class="w-16 text-center text-sm font-semibold text-zinc-900">0 Infants</span>
        <button type="button" id="infants-plus" data-age-chip="infants" class="w-8 h-8 rounded-full border border-zinc-900 flex items-center justify-center text-white bg-zinc-900 hover:bg-black">
            +
        </button>
    </div>
</div>
<div id="total-guests-error" class="mt-1 text-xs text-red-600 hidden"></div>

                            <!-- Chips quick add -->
                            <div class="flex flex-wrap gap-2">
                                <button type="button" data-age-chip="children" class="text-[11px] px-3 py-1.5 rounded-full border border-zinc-200 bg-white text-zinc-700 hover:border-zinc-700 hover:text-zinc-900">
                                    + Add a Child
                                </button>
                                <button type="button" data-age-chip="infants" class="text-[11px] px-3 py-1.5 rounded-full border border-zinc-200 bg-white text-zinc-700 hover:border-zinc-700 hover:text-zinc-900">
                                    + Add an Infant
                                </button>
                            </div>

                            <div class="flex flex-col sm:flex-row items-stretch sm:items-center justify-between gap-3 pt-4 border-t border-zinc-200">
                                <button type="button" class="rtb-btn-primary bg-zinc-100 text-zinc-700 hover:bg-zinc-200 inline-flex items-center justify-center text-xs font-medium w-full sm:w-auto order-2 sm:order-1" onclick="RTB.prevStep()">
    <svg class="w-4 h-4 mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24">
        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"></path>
    </svg>
    Back: Date &amp; Time
</button>

                                <button type="button" id="next-step-2" class="rtb-btn-primary w-full sm:w-auto order-1 sm:order-2" onclick="RTB.nextStep()">
                                    Next: Your Details
                                    <svg class="w-4 h-4 ml-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"></path>
                                    </svg>
                                </button>
                            </div>
                        </div>

                        <!-- SUMMARY & DEPOSIT -->
                        <div class="lg:col-span-2 space-y-4 mt-6 lg:mt-0">
                            <div class="p-4 rounded-xl bg-zinc-900 text-zinc-100 shadow-lg">
                                <p class="text-[11px] uppercase tracking-wide text-zinc-300 mb-2">Reservation Summary</p>
                                <div class="space-y-1 text-xs">
                                    <p><span class="text-zinc-400">Meal:</span> <span class="font-semibold" id="summary-meal-type">–</span></p>
                                    <p><span class="text-zinc-400">Date:</span> <span class="font-semibold" id="summary-reservation-date">–</span></p>
                                    <p><span class="text-zinc-400">Time:</span> <span class="font-semibold" id="summary-seating-time">–</span></p>
                                </div>

                                <div class="mt-4 p-3 rounded-lg bg-zinc-800/80 border border-zinc-700">
                                    <div class="flex flex-col sm:flex-row sm:items-center justify-between text-xs mb-2">
                                        <div class="mb-2 sm:mb-0">
                                            <p class="text-zinc-400">Total Guests</p>
                                            <p class="font-semibold text-sm" id="total-people-display">1 Person</p>
                                            <p class="text-[11px] text-zinc-400" id="total-includes-display"></p>
                                        </div>
                                        <div class="text-left sm:text-right">
                                            <p class="text-zinc-400 text-[11px] uppercase tracking-wide">Deposit Due</p>
                                            <p class="font-bold text-lg text-zinc-50" id="deposit-display">£10.00</p>
                                            <p class="text-[11px] text-zinc-400" id="deposit-includes-display"></p>
                                        </div>
                                    </div>
                                </div>

                                
                            </div>
                        </div>
                    </section>

                    <!-- STEP 3: DETAILS -->
                    <section id="step-3" data-step="3" class="step-content hidden grid grid-cols-1 lg:grid-cols-5 gap-4 sm:gap-6 lg:gap-8">
                        <div class="lg:col-span-3 space-y-6">
                            <h3 class="rtb-section-title text-zinc-800 font-semibold uppercase tracking-[0.16em]">Your Details</h3>

                            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                <div>
                                    <label for="full-name" class="block text-xs font-medium text-zinc-700 mb-1">Full Name</label>
                                    <input type="text" id="full-name" class="w-full px-3 py-2 rounded-lg border border-zinc-200 bg-white text-sm text-zinc-900 focus:outline-none focus:ring-2 focus:ring-zinc-700 focus:border-zinc-700" placeholder="Your full name">
                                    <div id="full-name-error" class="mt-1 text-xs text-red-600 hidden"></div>
                                </div>
                                <div>
                                    <label for="phone" class="block text-xs font-medium text-zinc-700 mb-1">Mobile Number</label>
                                    <input type="tel" id="phone" class="w-full px-3 py-2 rounded-lg border border-zinc-200 bg-white text-sm text-zinc-900 focus:outline-none focus:ring-2 focus:ring-zinc-700 focus:border-zinc-700" placeholder="+44 7…">
                                    <div id="phone-error" class="mt-1 text-xs text-red-600 hidden"></div>
                                </div>
                                <div class="md:col-span-2">
                                    <label for="email" class="block text-xs font-medium text-zinc-700 mb-1">Email Address</label>
                                    <input type="email" id="email" class="w-full px-3 py-2 rounded-lg border border-zinc-200 bg-white text-sm text-zinc-900 focus:outline-none focus:ring-2 focus:ring-zinc-700 focus:border-zinc-700" placeholder="you@example.com">
                                    <div id="email-error" class="mt-1 text-xs text-red-600 hidden"></div>
                                </div>
                            </div>

                            <div>
                                <label for="requests" class="block text-xs font-medium text-zinc-700 mb-1">Special Requests (optional)</label>
                                <textarea id="requests" rows="4" class="w-full px-3 py-2 rounded-lg border border-zinc-200 bg-white text-sm text-zinc-900 focus:outline-none focus:ring-2 focus:ring-zinc-700 focus:border-zinc-700" placeholder="Allergies, occasions, seating preferences…"></textarea>
                            </div>

                            <div class="flex flex-col sm:flex-row items-stretch sm:items-center justify-between gap-3 pt-4 border-t border-zinc-200">
<button type="button" class="rtb-btn-primary bg-zinc-100 text-zinc-700 hover:bg-zinc-200 inline-flex items-center justify-center text-xs font-medium w-full sm:w-auto order-2 sm:order-1" onclick="RTB.prevStep()">
    <svg class="w-4 h-4 mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24">
        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"></path>
    </svg>
    Back: Guests
</button>
                                <button type="button" class="rtb-btn-primary w-full sm:w-auto order-1 sm:order-2" onclick="RTB.nextStep()">
                                    Next: Payment
                                    <svg class="w-4 h-4 ml-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"></path>
                                    </svg>
                                </button>
                            </div>
                        </div>

                        <!-- SUMMARY -->
                        <div class="lg:col-span-2 space-y-4 mt-6 lg:mt-0">
                            <div class="p-4 rounded-xl bg-white border border-zinc-200 shadow-sm">
                                <p class="text-[11px] uppercase tracking-wide text-zinc-500 mb-2">Reservation Summary</p>
                                <div class="space-y-1 text-xs">
                                    <p><span class="text-zinc-400">Meal:</span> <span class="font-semibold" id="details-summary-meal-type">–</span></p>
                                    <p><span class="text-zinc-400">Date &amp; Time:</span> <span class="font-semibold" id="details-summary-date-time">–</span></p>
                                    <p><span class="text-zinc-400">Guests &amp; Deposit:</span> <span class="font-semibold" id="details-summary-people">–</span></p>
                                    <p><span class="text-zinc-400">Deposit:</span> <span class="font-semibold" id="details-summary-deposit">–</span></p>
                                </div>
                            </div>
                            <div class="p-4 rounded-xl bg-zinc-100 border border-zinc-200 text-zinc-800 text-[11px]">
                                A booking confirmation email will be sent immediately after successful payment, including your reference number and reservation details.
                            </div>
                        </div>
                    </section>

                    <!-- STEP 4: PAYMENT -->
                    <section id="step-4" data-step="4" class="step-content hidden grid grid-cols-1 lg:grid-cols-5 gap-4 sm:gap-6 lg:gap-8">
                        <div class="lg:col-span-3 space-y-6">
                            <h3 class="rtb-section-title text-zinc-800 font-semibold uppercase tracking-[0.16em]">Deposit Payment</h3>

                            <div class="p-4 rounded-xl bg-white border border-zinc-200 shadow-sm space-y-3">
                                <div>
                                    <p class="text-xs text-zinc-500">Reservation</p>
                                    <p class="text-sm font-semibold text-zinc-900" id="payment-summary-meal-type">–</p>
                                    <p class="text-xs text-zinc-500" id="payment-summary-date"></p>
                                </div>

                                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 text-xs">
                                    <div>
                                        <p class="text-zinc-500">People</p>
                                        <p class="font-semibold" id="payment-summary-people-total">–</p>
                                        <p class="text-zinc-500" id="payment-summary-people-breakdown"></p>
                                    </div>
                                    <div class="text-left sm:text-right">
                                        <p class="text-zinc-500">Deposit Due</p>
                                        <p class="font-bold text-lg text-zinc-900" id="payment-summary-deposit">–</p>
                                        <p class="text-[11px] text-zinc-500" id="payment-summary-deposit-text"></p>
                                    </div>
                                </div>
                            </div>

                            <div class="p-4 rounded-xl bg-white border border-zinc-200 shadow-sm space-y-3">
                                <p class="text-xs font-semibold text-zinc-700 uppercase tracking-[0.16em]">Payment details</p>
                                <div id="rtb-card-element" class="p-3 rounded-lg border border-zinc-200 bg-zinc-50"></div>
                                <p class="text-[11px] text-zinc-500">
                                    Your card details are processed securely by Stripe. We never store your full card number on our servers.
                                </p>
                            </div>

                            <div class="space-y-3">
                                <label class="flex items-start space-x-2 text-[11px] text-zinc-600">
                                    <input type="checkbox" id="terms-agreed" class="mt-0.5 rounded border-zinc-300 text-zinc-700 focus:ring-zinc-700">
                                    <span>I agree to the restaurant&apos;s reservation policy and deposit terms, and understand that the deposit may be non-refundable in case of late cancellation or no-show.</span>
                                </label>

                                <div class="flex flex-col sm:flex-row items-stretch sm:items-center justify-between gap-3 pt-2 border-t border-zinc-200">
                                   <button type="button" class="rtb-btn-primary bg-zinc-100 text-zinc-700 hover:bg-zinc-200 inline-flex items-center justify-center text-xs font-medium w-full sm:w-auto order-2 sm:order-1" onclick="RTB.prevStep()">
    <svg class="w-4 h-4 mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24">
        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"></path>
    </svg>
    Back: Details
</button>

                                    <button type="button" id="confirm-booking-btn" class="rtb-btn-primary w-full sm:w-auto order-1 sm:order-2">
                                        <span>Confirm &amp; Pay</span>
                                    </button>
                                </div>
                            </div>
                        </div>

                        <!-- PAYMENT SUMMARY RIGHT -->
                        <div class="lg:col-span-2 space-y-4 mt-6 lg:mt-0">
                            <div class="p-4 rounded-xl bg-white border border-zinc-200 shadow-sm">
                                <p class="text-[11px] uppercase tracking-wide text-zinc-500 mb-2">Guest Contact</p>
                                <div class="space-y-1 text-xs">
                                    <p><span class="text-zinc-400">Name:</span> <span class="font-semibold" id="payment-summary-name">–</span></p>
                                    <p><span class="text-zinc-400">Phone:</span> <span class="font-semibold" id="payment-summary-phone">–</span></p>
                                    <p><span class="text-zinc-400">Email:</span> <span class="font-semibold" id="payment-summary-email">–</span></p>
                                </div>
                            </div>
                            <div class="p-4 rounded-xl bg-zinc-900 text-zinc-100 text-[11px] shadow-lg space-y-1">
                                <p class="font-semibold text-xs">What happens next?</p>
                                <p>Once your payment succeeds, your booking is created instantly and a confirmation email is sent with all details and a reference number.</p>
                            </div>
                        </div>
                    </section>

                    <!-- STEP 5: CONFIRMATION -->
                    <section id="step-5" data-step="5" class="step-content hidden">
                        <div class="max-w-xl mx-auto text-center space-y-4">
                            <div class="mx-auto w-12 h-12 rounded-full bg-zinc-100 flex items-center justify-center">
                                <svg class="w-7 h-7 text-zinc-800" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path>
                                </svg>
                            </div>
                            <h2 class="text-xl font-bold text-zinc-900">Your reservation is confirmed</h2>
                            <p class="text-sm text-zinc-600">
                                A confirmation email has been sent to you. Please present your name or booking reference on arrival.
                            </p>
                            <div id="confirmation-details" class="text-left text-xs text-zinc-700 bg-white border border-zinc-200 rounded-xl p-4 max-w-md mx-auto"></div>
                        </div>
                    </section>
                </form>
            </main>
        </div>

        <!-- Modal -->
        <div id="rtb-modal" class="fixed inset-0 bg-black/25 hidden items-center justify-center p-4 z-50">
            <div class="bg-white p-5 rounded-xl shadow-2xl max-w-sm w-full border border-zinc-200">
                <h3 class="text-lg font-bold mb-2 text-zinc-900">Notice</h3>
                <p id="rtb-modal-message" class="text-sm text-zinc-700 mb-4"></p>
                <button type="button" onclick="RTB.closeModal()" class="w-full rtb-btn-primary">
                    OK
                </button>
            </div>
        </div>
    </div>
    <?php
    return ob_get_clean();
}
add_shortcode( 'rtb_booking_form', 'rtb_booking_shortcode' );

/**
 * AJAX: create PaymentIntent with server-side time validation.
 */
function rtb_ajax_create_payment_intent() {
    check_ajax_referer( 'rtb_booking_nonce', 'nonce' );

    $raw_booking = isset( $_POST['booking'] ) ? wp_unslash( $_POST['booking'] ) : '';
    if ( '' === $raw_booking ) {
        wp_send_json_error( array( 'message' => __( 'Missing booking data.', 'royal-booking' ) ), 400 );
    }

    $booking = json_decode( $raw_booking, true );
    if ( ! is_array( $booking ) ) {
        wp_send_json_error( array( 'message' => __( 'Invalid booking JSON.', 'royal-booking' ) ), 400 );
    }

    $booking_date = isset( $booking['date'] ) ? sanitize_text_field( $booking['date'] ) : '';
    $seating_time = isset( $booking['seatingTime'] ) ? sanitize_text_field( $booking['seatingTime'] ) : '';

    if ( empty( $booking_date ) || empty( $seating_time ) ) {
        wp_send_json_error( array( 'message' => __( 'Missing booking date or time.', 'royal-booking' ) ), 400 );
    }

    if ( rtb_is_datetime_in_past( $booking_date, $seating_time ) ) {
        wp_send_json_error( array( 'message' => __( 'Selected time is no longer available. Please choose a future time.', 'royal-booking' ) ), 400 );
    }

    $adults   = isset( $booking['adults'] ) ? max( 0, (int) $booking['adults'] ) : 0;
    $children = isset( $booking['children'] ) ? max( 0, (int) $booking['children'] ) : 0;
    $infants  = isset( $booking['infants'] ) ? max( 0, (int) $booking['infants'] ) : 0;

    $total_guests = $adults + $children + $infants;
    if ( $total_guests <= 0 ) {
        wp_send_json_error( array( 'message' => __( 'At least one guest is required.', 'royal-booking' ) ), 400 );
    }

    $max_guests = (int) get_option( 'rtb_max_guests', 10 );
    if ( $total_guests > $max_guests ) {
        wp_send_json_error( array( 'message' => sprintf( __( 'Maximum %d guests allowed per booking.', 'royal-booking' ), $max_guests ) ), 400 );
    }

    $deposit_adult  = (float) get_option( 'rtb_deposit_adult', 10 );
    $deposit_child  = (float) get_option( 'rtb_deposit_child', 10 );
    $deposit_infant = (float) get_option( 'rtb_deposit_infant', 10 );

    $deposit_amount  = ( $adults * $deposit_adult ) + ( $children * $deposit_child ) + ( $infants * $deposit_infant );
    $currency        = strtolower( (string) get_option( 'rtb_currency', 'gbp' ) );
    $amount_in_minor = (int) round( $deposit_amount * 100 );

    $customer_name  = isset( $booking['name'] ) ? substr( sanitize_text_field( $booking['name'] ), 0, 190 ) : '';
    $customer_email = isset( $booking['email'] ) ? substr( sanitize_email( $booking['email'] ), 0, 190 ) : '';
    $customer_phone = isset( $booking['phone'] ) ? sanitize_text_field( $booking['phone'] ) : '';

    // Server-side validation for required fields
    if ( empty( $customer_name ) ) {
        wp_send_json_error( array( 'message' => __( 'Full name is required.', 'royal-booking' ) ), 400 );
    }

    if ( strlen( $customer_name ) < 2 ) {
        wp_send_json_error( array( 'message' => __( 'Name must be at least 2 characters.', 'royal-booking' ) ), 400 );
    }

    if ( empty( $customer_email ) || ! is_email( $customer_email ) ) {
        wp_send_json_error( array( 'message' => __( 'Valid email address is required.', 'royal-booking' ) ), 400 );
    }

    if ( empty( $customer_phone ) ) {
        wp_send_json_error( array( 'message' => __( 'Phone number is required.', 'royal-booking' ) ), 400 );
    }

    if ( ! rtb_validate_uk_phone_server( $customer_phone ) ) {
        wp_send_json_error( array( 'message' => __( 'Please enter a valid UK phone number.', 'royal-booking' ) ), 400 );
    }

    $params = array(
        'amount'                             => $amount_in_minor,
        'currency'                           => $currency,
        'automatic_payment_methods[enabled]' => 'true',
        'metadata[customer_name]'            => $customer_name,
        'metadata[customer_email]'           => $customer_email,
        'metadata[booking_date]'             => $booking_date,
        'metadata[seating_time]'             => $seating_time,
    );

    $pi = rtb_stripe_request( 'POST', 'payment_intents', $params );

    if ( is_wp_error( $pi ) ) {
        wp_send_json_error( array( 'message' => $pi->get_error_message() ), 500 );
    }

    if ( empty( $pi['client_secret'] ) || empty( $pi['id'] ) ) {
        wp_send_json_error( array( 'message' => __( 'Stripe response missing client_secret or id.', 'royal-booking' ) ), 500 );
    }

    wp_send_json_success(
        array(
            'clientSecret'    => $pi['client_secret'],
            'paymentIntentId' => $pi['id'],
            'amount'          => $deposit_amount,
            'currency'        => strtoupper( $currency ),
        )
    );
}
add_action( 'wp_ajax_rtb_create_payment_intent', 'rtb_ajax_create_payment_intent' );
add_action( 'wp_ajax_nopriv_rtb_create_payment_intent', 'rtb_ajax_create_payment_intent' );

/**
 * Send confirmation email (plain text).
 */
function rtb_send_confirmation_email( $booking_id, $booking_date, $booking_day, $seating_time, $meal_type, $total_guests, $deposit_amount, $name, $email, $phone, $requests ) {
    $blogname    = wp_specialchars_decode( get_option( 'blogname' ), ENT_QUOTES );
    $brand_name  = get_option( 'rtb_brand_name', $blogname );
    $admin_email = get_option( 'admin_email' );

    $currency     = get_option( 'rtb_currency', 'gbp' );
    $currency_sym = rtb_get_currency_symbol( $currency );

    $subject_prefix = get_option( 'rtb_email_subject_prefix', 'Your Reservation Confirmation – ' );
    $subject        = sprintf( '%s%s (RTB-%d)', $subject_prefix, $brand_name, $booking_id );

    $booking_date_formatted = date_i18n( 'l, j F Y', strtotime( $booking_date ) );

    $lines   = array();
    $lines[] = sprintf( __( 'Thank you for your reservation at %s.', 'royal-booking' ), $brand_name );
    $lines[] = '';
    $lines[] = __( 'Your booking has been confirmed with the following details:', 'royal-booking' );
    $lines[] = '';
    $lines[] = 'Reference: RTB-' . (int) $booking_id;
    $lines[] = 'Name: ' . $name;
    $lines[] = 'Email: ' . $email;
    $lines[] = 'Phone: ' . $phone;
    $lines[] = 'Date: ' . $booking_date_formatted . ' (' . $booking_day . ')';
    $lines[] = 'Time: ' . $seating_time;
    $lines[] = 'Meal Type: ' . $meal_type;
    $lines[] = 'Guests: ' . (int) $total_guests;
    $lines[] = 'Deposit Paid: ' . $currency_sym . number_format( (float) $deposit_amount, 2 );
    if ( ! empty( $requests ) ) {
        $lines[] = '';
        $lines[] = __( 'Special Requests:', 'royal-booking' );
        $lines[] = wp_strip_all_tags( $requests );
    }
    $lines[] = '';
    $lines[] = __( 'If you need to change or cancel your reservation, please contact the restaurant directly.', 'royal-booking' );
    $lines[] = '';
    $lines[] = sprintf( __( 'We look forward to welcoming you at %s.', 'royal-booking' ), $brand_name );

    $message = implode( "\n", $lines );

    $headers = array(
        'From: ' . $brand_name . ' <' . $admin_email . '>',
        'Reply-To: ' . $brand_name . ' <' . $admin_email . '>',
    );

    if ( ! empty( $email ) && is_email( $email ) ) {
        wp_mail( $email, $subject, $message, $headers );
    }

    wp_mail( $admin_email, '[Copy] ' . $subject, $message, $headers );
}

/**
 * AJAX: save booking after payment.
 */
function rtb_ajax_save_booking() {
    check_ajax_referer( 'rtb_booking_nonce', 'nonce' );

    $raw_booking       = isset( $_POST['booking'] ) ? wp_unslash( $_POST['booking'] ) : '';
    $payment_intent_id = isset( $_POST['payment_intent_id'] ) ? sanitize_text_field( wp_unslash( $_POST['payment_intent_id'] ) ) : '';

    if ( '' === $raw_booking || '' === $payment_intent_id ) {
        wp_send_json_error( array( 'message' => __( 'Missing booking or payment intent.', 'royal-booking' ) ), 400 );
    }

    $booking = json_decode( $raw_booking, true );
    if ( ! is_array( $booking ) ) {
        wp_send_json_error( array( 'message' => __( 'Invalid booking JSON.', 'royal-booking' ) ), 400 );
    }

    $booking_date = isset( $booking['date'] ) ? sanitize_text_field( $booking['date'] ) : '';
    $booking_day  = isset( $booking['day'] ) ? sanitize_text_field( $booking['day'] ) : '';
    $seating_time = isset( $booking['seatingTime'] ) ? sanitize_text_field( $booking['seatingTime'] ) : '';

    if ( empty( $booking_date ) || empty( $seating_time ) ) {
        wp_send_json_error( array( 'message' => __( 'Booking date or time missing.', 'royal-booking' ) ), 400 );
    }

    if ( rtb_is_datetime_in_past( $booking_date, $seating_time ) ) {
        wp_send_json_error( array( 'message' => __( 'Selected time has already passed. Please refresh and choose a future slot.', 'royal-booking' ) ), 400 );
    }

    $adults   = isset( $booking['adults'] ) ? max( 0, (int) $booking['adults'] ) : 0;
    $children = isset( $booking['children'] ) ? max( 0, (int) $booking['children'] ) : 0;
    $infants  = isset( $booking['infants'] ) ? max( 0, (int) $booking['infants'] ) : 0;

    $total_guests = $adults + $children + $infants;

    $max_guests = (int) get_option( 'rtb_max_guests', 10 );
    if ( $total_guests > $max_guests ) {
        wp_send_json_error( array( 'message' => sprintf( __( 'Maximum %d guests allowed per booking.', 'royal-booking' ), $max_guests ) ), 400 );
    }

    if ( $adults < 1 ) {
        wp_send_json_error( array( 'message' => __( 'At least one adult is required.', 'royal-booking' ) ), 400 );
    }

    $deposit_adult  = (float) get_option( 'rtb_deposit_adult', 10 );
    $deposit_child  = (float) get_option( 'rtb_deposit_child', 10 );
    $deposit_infant = (float) get_option( 'rtb_deposit_infant', 10 );

    $deposit_amount  = ( $adults * $deposit_adult ) + ( $children * $deposit_child ) + ( $infants * $deposit_infant );
    $amount_in_minor = (int) round( $deposit_amount * 100 );

    $pi = rtb_stripe_request( 'GET', 'payment_intents/' . $payment_intent_id );

    if ( is_wp_error( $pi ) ) {
        wp_send_json_error( array( 'message' => $pi->get_error_message() ), 500 );
    }

    if ( ! isset( $pi['amount'], $pi['status'] ) ) {
        wp_send_json_error( array( 'message' => __( 'Stripe PaymentIntent response incomplete.', 'royal-booking' ) ), 500 );
    }

    if ( (int) $pi['amount'] !== $amount_in_minor ) {
        wp_send_json_error( array( 'message' => __( 'Payment amount mismatch.', 'royal-booking' ) ), 400 );
    }

    if ( 'succeeded' !== $pi['status'] ) {
        wp_send_json_error(
            array(
                'message' => sprintf(
                    __( 'Payment not completed (status: %s).', 'royal-booking' ),
                    $pi['status']
                ),
            ),
            400
        );
    }

    global $wpdb;
    $table_name = $wpdb->prefix . 'rtb_bookings';

    $meal_type = isset( $booking['mealType'] ) ? sanitize_text_field( $booking['mealType'] ) : '';
    $time_slot = isset( $booking['timeSlot'] ) ? sanitize_text_field( $booking['timeSlot'] ) : '';

    $name     = isset( $booking['name'] ) ? substr( sanitize_text_field( $booking['name'] ), 0, 190 ) : '';
    $email    = isset( $booking['email'] ) ? substr( sanitize_email( $booking['email'] ), 0, 190 ) : '';
    $phone    = isset( $booking['phone'] ) ? sanitize_text_field( $booking['phone'] ) : '';
    $requests = isset( $booking['requests'] ) ? wp_kses_post( $booking['requests'] ) : '';

    // Final validation before saving
    if ( empty( $name ) || strlen( $name ) < 2 ) {
        wp_send_json_error( array( 'message' => __( 'Valid name is required.', 'royal-booking' ) ), 400 );
    }

    if ( empty( $email ) || ! is_email( $email ) ) {
        wp_send_json_error( array( 'message' => __( 'Valid email is required.', 'royal-booking' ) ), 400 );
    }

    if ( empty( $phone ) || ! rtb_validate_uk_phone_server( $phone ) ) {
        wp_send_json_error( array( 'message' => __( 'Valid UK phone number is required.', 'royal-booking' ) ), 400 );
    }

    $inserted = $wpdb->insert(
        $table_name,
        array(
            'booking_date'             => $booking_date,
            'booking_day'              => $booking_day,
            'meal_type'                => $meal_type,
            'time_slot'                => $time_slot,
            'seating_time'             => $seating_time,
            'adults'                   => $adults,
            'children'                 => $children,
            'infants'                  => $infants,
            'total_guests'             => $total_guests,
            'deposit_amount'           => $deposit_amount,
            'customer_name'            => $name,
            'customer_email'           => $email,
            'customer_phone'           => $phone,
            'special_requests'         => $requests,
            'stripe_payment_intent_id' => $payment_intent_id,
            'stripe_status'            => 'succeeded',
            'status'                   => 'confirmed',
        ),
        array(
            '%s',
            '%s',
            '%s',
            '%s',
            '%s',
            '%d',
            '%d',
            '%d',
            '%d',
            '%f',
            '%s',
            '%s',
            '%s',
            '%s',
            '%s',
            '%s',
            '%s',
        )
    );

    if ( ! $inserted ) {
        wp_send_json_error( array( 'message' => __( 'Database error while saving booking.', 'royal-booking' ) ), 500 );
    }

    $booking_id = (int) $wpdb->insert_id;

    rtb_send_confirmation_email(
        $booking_id,
        $booking_date,
        $booking_day,
        $seating_time,
        $meal_type,
        $total_guests,
        $deposit_amount,
        $name,
        $email,
        $phone,
        $requests
    );

    wp_send_json_success(
        array(
            'bookingId' => $booking_id,
            'reference' => 'RTB-' . $booking_id,
            'message'   => __( 'Booking saved successfully.', 'royal-booking' ),
        )
    );
}
add_action( 'wp_ajax_rtb_save_booking', 'rtb_ajax_save_booking' );
add_action( 'wp_ajax_nopriv_rtb_save_booking', 'rtb_ajax_save_booking' );