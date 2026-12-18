<?php
/**
 * Podujatia (vstupenky, pokladňa, miesta, Google kalendár) – modul pluginu KaSS Workspace.
 *
 * Do verzie 1.3.0 to bol samostatný plugin „KaSS podujatia“ (repozitár KaSS-PD/podujatia).
 * Načíta ho kass-vylep.php, len ak starý plugin nie je zapnutý. Tabuľky, nastavenia
 * a prepojenie s Google kalendárom ostávajú v databáze, kód ich len používa ďalej.
 */

defined( 'ABSPATH' ) || exit;

define( 'KSS_VERSION',     '1.3.0' );
define( 'KSS_PLUGIN_FILE', __FILE__ );
define( 'KSS_PLUGIN_DIR',  plugin_dir_path( __FILE__ ) );
define( 'KSS_PLUGIN_URL',  plugin_dir_url( __FILE__ ) );
define( 'KSS_TEXT_DOMAIN', 'kss-ticketing' );

// ---------------------------------------------------------------------------
// Autoloader
// ---------------------------------------------------------------------------
spl_autoload_register( function ( string $class ): void {
    $map = [
        'KSS_DB'              => 'includes/class-kss-db.php',
        'KSS_Activator'       => 'includes/class-kss-activator.php',
        'KSS_Event'           => 'includes/class-kss-event.php',
        'KSS_Ticket'          => 'includes/class-kss-ticket.php',
        'KSS_Order'           => 'includes/class-kss-order.php',
        'KSS_Seat'            => 'includes/class-kss-seat.php',
        'KSS_Blocking'        => 'includes/class-kss-blocking.php',
        'KSS_PDF'             => 'includes/class-kss-pdf.php',
        'KSS_QR'              => 'includes/class-kss-qr.php',
        'KSS_Payment_Gateway' => 'includes/class-kss-payment-gateway.php',
        'KSS_CPT'             => 'includes/class-kss-cpt.php',
        'KSS_Admin'           => 'admin/class-kss-admin.php',
        'KSS_POS'             => 'admin/class-kss-pos.php',
        'KSS_Reports'         => 'admin/class-kss-reports.php',
        'KSS_Public'          => 'public/class-kss-public.php',
        'KSS_Checkout'        => 'public/class-kss-checkout.php',
        'KSS_REST'            => 'api/class-kss-rest.php',
        'KSS_GCal'            => 'includes/class-kss-gcal.php',
    ];
    if ( isset( $map[ $class ] ) ) {
        require_once KSS_PLUGIN_DIR . $map[ $class ];
    }
} );

// ---------------------------------------------------------------------------
// Activation / deactivation
// ---------------------------------------------------------------------------
// Ako modul sa neaktivuje samostatne: ak tabuľky ešte nie sú (nová inštalácia),
// vytvoria sa pri prvom načítaní. Vypnutie rieši kass-vylep.php.
add_action( 'plugins_loaded', function (): void {
    global $wpdb;
    $t = $wpdb->prefix . 'kss_events';
    if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $t ) ) !== $t ) {
        KSS_Activator::activate();
    }
}, 9 );

// ---------------------------------------------------------------------------
// Bootstrap
// ---------------------------------------------------------------------------
add_action( 'plugins_loaded', function (): void {
    load_plugin_textdomain( KSS_TEXT_DOMAIN, false, dirname( plugin_basename( __FILE__ ) ) . '/languages' );

    KSS_Activator::maybe_upgrade();

    KSS_CPT::init();
    KSS_Admin::init();
    KSS_POS::init();
    KSS_Public::init();
    KSS_REST::init();
    KSS_Reports::init();
    KSS_GCal::init();

    // WP-Cron: release expired soft-holds every 5 minutes.
    if ( ! wp_next_scheduled( 'kss_release_expired_holds' ) ) {
        wp_schedule_event( time(), 'kss_five_minutes', 'kss_release_expired_holds' );
    }

    // Produkcia bola odstránená (v1.3.0) – zruš jej denný súhrn, ak ešte je naplánovaný.
    if ( wp_next_scheduled( 'kss_prod_daily_digest' ) ) {
        wp_clear_scheduled_hook( 'kss_prod_daily_digest' );
    }
} );

add_filter( 'cron_schedules', function ( array $schedules ): array {
    $schedules['kss_five_minutes'] = [
        'interval' => 300,
        'display'  => __( 'Every 5 Minutes', KSS_TEXT_DOMAIN ),
    ];
    return $schedules;
} );

add_action( 'kss_release_expired_holds', function (): void {
    KSS_Ticket::release_expired_holds();
} );

