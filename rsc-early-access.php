<?php
/**
 * Plugin Name: RSC Early Access
 * Plugin URI:  https://rocksolidcode.co.za
 * Description: Collects early access signups into a custom database table with admin management, CSV export, and email notifications.
 * Version:     1.0.0
 * Author:      Riaan Slabbert
 * Author URI:  https://rocksolidcode.co.za
 * License:     GPL-2.0+
 */

if ( ! defined( 'ABSPATH' ) ) exit;

// ============================================================
// DATABASE - Create table on activation
// ============================================================

function rsc_create_early_access_table() {
    global $wpdb;
    $table_name      = $wpdb->prefix . 'early_access';
    $charset_collate = $wpdb->get_charset_collate();

    $sql = "CREATE TABLE IF NOT EXISTS $table_name (
        id bigint(20) NOT NULL AUTO_INCREMENT,
        name varchar(200),
        email varchar(200) NOT NULL,
        date_added datetime DEFAULT CURRENT_TIMESTAMP,
        ip_address varchar(100),
        PRIMARY KEY (id),
        UNIQUE KEY email (email)
    ) $charset_collate;";

    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    dbDelta( $sql );
}
register_activation_hook( __FILE__, 'rsc_create_early_access_table' );
add_action( 'init', 'rsc_create_early_access_table' );

// ============================================================
// FORM HANDLING - Process early access signup
// ============================================================

function rsc_handle_early_access() {
    if ( ! isset( $_POST['rsc_early_access_email'] ) ) return;

    $email = sanitize_email( $_POST['rsc_early_access_email'] );

    if ( ! is_email( $email ) ) {
        wp_redirect( add_query_arg( 'rsc_signup', 'invalid', wp_get_referer() ) );
        exit;
    }

    global $wpdb;
    $table_name = $wpdb->prefix . 'early_access';

    $existing = $wpdb->get_var( $wpdb->prepare(
        "SELECT id FROM $table_name WHERE email = %s", $email
    ) );

    if ( $existing ) {
        wp_redirect( add_query_arg( 'rsc_signup', 'exists', wp_get_referer() ) );
        exit;
    }

    $wpdb->insert( $table_name, [
        'name'       => sanitize_text_field( $_POST['rsc_early_access_name'] ?? '' ),
        'email'      => $email,
        'date_added' => current_time( 'mysql' ),
        'ip_address' => $_SERVER['REMOTE_ADDR'] ?? '',
    ] );

    // Use the configured notification email or fall back to admin email
    $notify_email = get_option( 'rsc_early_access_notify_email', get_option( 'admin_email' ) );
    $site_name    = get_bloginfo( 'name' );
    $name         = sanitize_text_field( $_POST['rsc_early_access_name'] ?? 'Not provided' );

    $subject  = '🎉 New Early Access Signup - ' . $site_name;
    $message  = "Someone signed up for early access!\n\n";
    $message .= "Name: " . $name . "\n";
    $message .= "Email: " . $email . "\n";
    $message .= "Date: " . current_time( 'mysql' ) . "\n\n";
    $message .= "View all signups:\n";
    $message .= admin_url( 'admin.php?page=rsc-early-access' );

    wp_mail( $notify_email, $subject, $message, [
        'Content-Type: text/plain; charset=UTF-8',
        'From: ' . $site_name . ' <' . $notify_email . '>',
    ] );

    wp_redirect( add_query_arg( 'rsc_signup', 'success', wp_get_referer() ) );
    exit;
}
add_action( 'init', 'rsc_handle_early_access' );

// ============================================================
// ADMIN - Menu and management page
// ============================================================

function rsc_early_access_admin_menu() {
    add_menu_page(
        'Early Access List',
        'Early Access',
        'manage_options',
        'rsc-early-access',
        'rsc_early_access_admin_page',
        'dashicons-email-alt',
        30
    );
}
add_action( 'admin_menu', 'rsc_early_access_admin_menu' );

function rsc_early_access_admin_page() {
    global $wpdb;
    $table_name = $wpdb->prefix . 'early_access';

    // Save settings
    if ( isset( $_POST['rsc_save_settings'] ) && current_user_can( 'manage_options' ) ) {
        update_option( 'rsc_early_access_notify_email', sanitize_email( $_POST['rsc_notify_email'] ) );
        echo '<div class="notice notice-success"><p>Settings saved.</p></div>';
    }

    // Handle single delete
    if ( isset( $_GET['delete_id'] ) && current_user_can( 'manage_options' ) ) {
        $wpdb->delete( $table_name, [ 'id' => intval( $_GET['delete_id'] ) ] );
        echo '<div class="notice notice-success"><p>Email deleted.</p></div>';
    }

    // Handle delete all
    if ( isset( $_POST['rsc_delete_all'] ) && current_user_can( 'manage_options' ) ) {
        $wpdb->query( "TRUNCATE TABLE $table_name" );
        echo '<div class="notice notice-success"><p>All emails deleted.</p></div>';
    }

    $emails        = $wpdb->get_results( "SELECT * FROM $table_name ORDER BY date_added DESC" );
    $count         = count( $emails );
    $notify_email  = get_option( 'rsc_early_access_notify_email', get_option( 'admin_email' ) );

    // Handle CSV export
    if ( isset( $_GET['export'] ) && $_GET['export'] === 'csv' ) {
        header( 'Content-Type: text/csv' );
        header( 'Content-Disposition: attachment; filename="early-access-emails.csv"' );
        $output = fopen( 'php://output', 'w' );
        fputcsv( $output, [ 'ID', 'Name', 'Email', 'Date Added', 'IP Address' ] );
        foreach ( $emails as $row ) {
            fputcsv( $output, [ $row->id, $row->name, $row->email, $row->date_added, $row->ip_address ] );
        }
        fclose( $output );
        exit;
    }
    ?>
    <div class="wrap">
        <h1>Early Access Signups 🎉</h1>

        <!-- Settings -->
        <form method="post" style="margin-bottom:20px">
            <table class="form-table">
                <tr>
                    <th><label for="rsc_notify_email">Notification Email</label></th>
                    <td>
                        <input type="email" name="rsc_notify_email" id="rsc_notify_email"
                               value="<?php echo esc_attr( $notify_email ); ?>"
                               class="regular-text">
                        <p class="description">New signup notifications will be sent to this address.</p>
                    </td>
                </tr>
            </table>
            <button type="submit" name="rsc_save_settings" class="button button-secondary">Save Settings</button>
        </form>

        <hr>

        <p>Total signups: <strong><?php echo $count; ?></strong></p>

        <p style="display:flex;gap:10px;align-items:center;flex-wrap:wrap">
            <a href="<?php echo admin_url( 'admin.php?page=rsc-early-access&export=csv' ); ?>" class="button button-primary">
                ⬇️ Export CSV
            </a>
            <?php if ( $count > 0 ) : ?>
            <form method="post" style="display:inline" onsubmit="return confirm('Delete ALL emails? This cannot be undone.')">
                <button type="submit" name="rsc_delete_all" class="button button-secondary" style="color:#cc0000;border-color:#cc0000">
                    🗑️ Delete All
                </button>
            </form>
            <?php endif; ?>
        </p>

        <?php if ( $count > 0 ) : ?>
        <table class="widefat fixed striped">
            <thead>
                <tr>
                    <th width="40">#</th>
                    <th width="160">Name</th>
                    <th>Email</th>
                    <th width="160">Date Signed Up</th>
                    <th width="120">IP Address</th>
                    <th width="80">Action</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ( $emails as $row ) : ?>
                <tr>
                    <td><?php echo esc_html( $row->id ); ?></td>
                    <td><?php echo esc_html( $row->name ?: '—' ); ?></td>
                    <td><strong><?php echo esc_html( $row->email ); ?></strong></td>
                    <td><?php echo esc_html( $row->date_added ); ?></td>
                    <td><?php echo esc_html( $row->ip_address ); ?></td>
                    <td>
                        <a href="<?php echo admin_url( 'admin.php?page=rsc-early-access&delete_id=' . $row->id ); ?>"
                           style="color:#cc0000"
                           onclick="return confirm('Delete <?php echo esc_js( $row->email ); ?>?')">
                           Delete
                        </a>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <?php else : ?>
        <p style="color:#666;font-style:italic">No signups yet.</p>
        <?php endif; ?>
    </div>
    <?php
}
