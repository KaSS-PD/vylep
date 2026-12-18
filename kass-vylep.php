<?php
/**
 * Plugin Name: KaSS Workspace
 * Description: Interné nástroje KaSS Prievidza na adrese /workspace/: Výlep plagátov (/workspace/vylep/), Štítky galéria (/workspace/galeria/), Prehľad tržieb (/workspace/trzby/) Workspace na prípravu podujatí – podklady, marketing, úlohy, tím (/workspace/) a Podujatia – vstupenky, pokladňa, mapa miest, Google kalendár (v administrácii) a Oznam – upozornenie pred nákupom vstupeniek, shortcode [kass_vstupenky].
 * Version: 1.17.1
 * Author: OZ Ars Preuge
 * Text Domain: kass-vylep
 * Requires at least: 5.8
 * Requires PHP: 7.4
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit; // priamy prístup zakázaný
}

define( 'KASS_VYLEP_VERSION', '1.17.1' );
define( 'KASS_VYLEP_FILE', __FILE__ );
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

/**
 * Workspace (prenesený plugin „KaSS – pracovný priestor“) – priečinok workspace/.
 * Kým je zapnutý starý plugin pracovného priestoru, nenačíta sa (rovnaké názvy funkcií by sa pobili)
 * a administrátor vidí upozornenie. Dáta oboch sú tie isté (tabuľka wp_kassp_docs, uploads/kassp/).
 */
function kass_vylep_workspace() {
    if ( defined( 'KASSP_VER' ) ) {
        add_action( 'admin_notices', function () {
            if ( ! current_user_can( 'activate_plugins' ) ) { return; }
            echo '<div class="notice notice-warning"><p><b>KaSS Workspace:</b> Pracovný priestor je už súčasťou tohto pluginu. Kým je zapnutý starý plugin „KaSS – pracovný priestor“, beží ešte na starej adrese /priestor/. Keď starý plugin <b>vypnete</b> (nemažte ho, dáta ostávajú v databáze), presunie sa na /workspace/.</p></div>';
        } );
        return;
    }
    require_once KASS_VYLEP_PATH . 'workspace/workspace.php';
}
add_action( 'plugins_loaded', 'kass_vylep_workspace', 5 );

/**
 * Podujatia (vstupenky, pokladňa, mapa miest, Google kalendár) – do verzie 1.3.0 samostatný plugin
 * „KaSS podujatia“. Kým je starý plugin zapnutý, beží on a tento modul sa nenačíta; po jeho
 * vypnutí prevezme všetko tento plugin s tými istými tabuľkami a nastaveniami v databáze.
 */
function kass_vylep_podujatia() {
    if ( defined( 'KSS_VERSION' ) ) {
        add_action( 'admin_notices', function () {
            if ( ! current_user_can( 'activate_plugins' ) ) { return; }
            echo '<div class="notice notice-warning"><p><b>KaSS Workspace:</b> Podujatia sú už súčasťou tohto pluginu. Kým je zapnutý starý plugin „KaSS podujatia“, beží ešte on. Keď ho <b>vypnete</b>, podujatia, vstupenky, pokladňa aj Google kalendár pobežia ďalej z KaSS Workspace (dáta ostávajú v databáze).</p></div>';
        } );
        return;
    }
    require_once KASS_VYLEP_PATH . 'podujatia/podujatia.php';
}
add_action( 'plugins_loaded', 'kass_vylep_podujatia', 5 );

/**
 * Oznam (medzistránka pred predajom vstupeniek, shortcode [kass_vstupenky]) – do verzie 1.2.1
 * samostatný plugin „Kass Oznam“. Kým je starý plugin zapnutý, beží on; po jeho vypnutí prevezme
 * všetko tento plugin s tými istými nastaveniami v databáze. V menu je pod Workspace → Oznam.
 */
function kass_vylep_oznam() {
    if ( function_exists( 'kass_oznam_defaults' ) ) {
        add_action( 'admin_notices', function () {
            if ( ! current_user_can( 'activate_plugins' ) ) { return; }
            echo '<div class="notice notice-warning"><p><b>KaSS Workspace:</b> Oznam je už súčasťou tohto pluginu. Kým je zapnutý starý plugin „Kass Oznam“, beží ešte on. Keď ho <b>vypnete</b>, oznam aj stránka so shortcodom [kass_vstupenky] pobežia ďalej z KaSS Workspace (text a podujatia ostávajú) a nastavenia nájdete vo Workspace → Oznam.</p></div>';
        } );
        return;
    }
    require_once KASS_VYLEP_PATH . 'oznam/oznam.php';
}
add_action( 'plugins_loaded', 'kass_vylep_oznam', 5 );

register_deactivation_hook( __FILE__, function () {
    if ( class_exists( 'KSS_Activator' ) && defined( 'KSS_PLUGIN_DIR' ) && strpos( KSS_PLUGIN_DIR, KASS_VYLEP_PATH ) === 0 ) {
        KSS_Activator::deactivate(); // zruší naplánované úlohy podujatí, tabuľky ostávajú
    }
    flush_rewrite_rules();
} );
