<?php
/**
 * Plugin Name: KaSS Workspace
 * Description: Interné nástroje KaSS Prievidza: evidencia výlepu plagátov, databáza odberateľov, cenník, generátor podkladu k fakturácii a týždenný zoznam plagátov, ktoré sa nesmú prelepiť. Ďalšie nástroje v menu pod názvom: Tržby, Štítky galéria.
 * Version: 1.14.1
 * Author: OZ Ars Preuge
 * Text Domain: kass-vylep
 * Requires at least: 5.8
 * Requires PHP: 7.4
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit; // priamy prístup zakázaný
}

define( 'KASS_VYLEP_VERSION', '1.14.1' );
define( 'KASS_VYLEP_PATH', plugin_dir_path( __FILE__ ) );
define( 'KASS_VYLEP_URL', plugin_dir_url( __FILE__ ) );

require_once KASS_VYLEP_PATH . 'includes/class-kass-db.php';
require_once KASS_VYLEP_PATH . 'includes/class-kass-cennik.php';
require_once KASS_VYLEP_PATH . 'includes/class-kass-plochy.php';
require_once KASS_VYLEP_PATH . 'includes/class-kass-admin.php';
require_once KASS_VYLEP_PATH . 'includes/class-kass-nastroje.php';
require_once KASS_VYLEP_PATH . 'includes/class-kass-trzby.php';
require_once KASS_VYLEP_PATH . 'includes/class-kass-stitky.php';
require_once KASS_VYLEP_PATH . 'includes/class-kass-sekcia.php';
require_once KASS_VYLEP_PATH . 'public/class-kass-public.php';

/**
 * Aktivácia – vytvorí tabuľky a naplní východiskový cenník.
 */
function kass_vylep_activate() {
    KASS_Vylep_DB::create_tables();
    KASS_Vylep_Cennik::migrate();
    KASS_Vylep_Cennik::seed_defaults();
    KASS_Vylep_Cennik::fix_kopirovanie_bez_dph();
    KASS_Vylep_Plochy::seed_defaults();
    KASS_Vylep_Trzby::create_table();
    update_option( 'kass_vylep_version', KASS_VYLEP_VERSION );
}
register_activation_hook( __FILE__, 'kass_vylep_activate' );

/**
 * Spustí upgrade/migráciu pri zmene verzie (napr. po nahratí nového zipu).
 */
function kass_vylep_maybe_upgrade() {
    $ulozena = get_option( 'kass_vylep_version' );
    if ( $ulozena !== KASS_VYLEP_VERSION ) {
        KASS_Vylep_DB::create_tables();
        KASS_Vylep_Cennik::migrate();
        KASS_Vylep_Cennik::seed_defaults();
        KASS_Vylep_Cennik::fix_kopirovanie_bez_dph();
        KASS_Vylep_Plochy::seed_defaults();
        KASS_Vylep_Trzby::create_table();
        update_option( 'kass_vylep_version', KASS_VYLEP_VERSION );
    }
}
add_action( 'admin_init', 'kass_vylep_maybe_upgrade' );

/**
 * Štart pluginu.
 */
function kass_vylep_init() {
    if ( is_admin() ) {
        $admin = new KASS_Vylep_Admin();
        $admin->hooks();
    }
    // Nástroje (menu pod názvom, adresy /plagaty/trzby/ …) a ich AJAX
    KASS_Vylep_Nastroje::hooks();
    KASS_Vylep_Trzby::hooks();
    KASS_Vylep_Stitky::hooks();
    KASS_Vylep_Sekcia::hooks();
    // Shortcode a frontend fungujú vždy (aj pre neprihlásených)
    $public = new KASS_Vylep_Public();
    $public->hooks();
}
add_action( 'plugins_loaded', 'kass_vylep_init' );
