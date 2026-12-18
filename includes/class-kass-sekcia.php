<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Sekcia KaSS v menu administrácie WordPressu.
 *
 * Hore v menu (hneď pod Nástenkou) je nadpis KaSS a pod ním všetky KaSS pluginy
 * z GitHubu KaSS-PD, ktoré sú na webe nainštalované. Každý plugin si nechá svoju
 * položku aj podstránky (WordPress má v menu len dve úrovne), mení sa iba poradie
 * a popisok v menu – adresy stránok ostávajú rovnaké. Pluginy, ktoré majú stránku
 * v Nastaveniach (Oznam, Kalendár sync), majú v sekcii odkaz na ňu.
 *
 * Ďalší plugin sa pridá cez filter 'kass_sekcia_pluginy'.
 */
class KASS_Vylep_Sekcia {

    const HLAVA = 'kass-sekcia';
    const SEP   = 'separator-kass';

    /**
     * Položky sekcie v poradí. 'slug' = adresa stránky (admin.php?page=…),
     * 'nastavenia' = stránka je v Nastaveniach (options-general.php?page=…),
     * 'pod' = stránka patrí pod inú položku (Oznam a Mail pod Workspace). Samostatnú položku
     *         plugin presunieme medzi podstránky tej položky; adresa admin.php?page=… ostáva.
     *         Oznam dostane vlastnú položku len vtedy, keď ešte beží starý plugin v Nastaveniach.
     */
    public static function pluginy() {
        return apply_filters( 'kass_sekcia_pluginy', array(
            array( 'slug' => 'kassp',         'nazov' => 'Workspace',         'plugin' => 'KaSS Workspace' ),
            array( 'slug' => 'kass-vylep',    'nazov' => 'Výlep',             'plugin' => 'KaSS Workspace' ),
            array( 'slug' => 'kss-ticketing', 'nazov' => 'Podujatia',         'plugin' => 'KaSS Workspace' ),
            array( 'slug' => 'github-plugin-sync', 'nazov' => 'Sync plug',    'plugin' => 'GitHub Plugin Sync' ),
            array( 'slug' => 'wcs-gcal-sync', 'nazov' => 'Kalendár sync',     'plugin' => 'WCS Google Calendar Sync', 'nastavenia' => true, 'ikona' => 'dashicons-calendar-alt' ),
            array( 'slug' => 'kass-oznam',    'nazov' => 'Oznam',             'plugin' => 'KaSS Workspace', 'pod' => 'kassp', 'nastavenia' => true, 'ikona' => 'dashicons-megaphone' ),
            array( 'slug' => 'kmm-mail',      'nazov' => 'Mail',              'plugin' => 'KaSS Mail pre Claude', 'pod' => 'kassp' ),
        ) );
    }

    public static function hooks() {
        add_action( 'admin_menu', array( __CLASS__, 'menu' ), 999 );
        add_filter( 'custom_menu_order', '__return_true' );
        add_filter( 'menu_order', array( __CLASS__, 'poradie' ), 999 );
        add_action( 'admin_head', array( __CLASS__, 'css' ) );
    }

    /** Index položky v $menu podľa slugu, alebo null. */
    private static function najdi( $slug ) {
        global $menu;
        foreach ( (array) $menu as $k => $m ) {
            if ( isset( $m[2] ) && $m[2] === $slug ) { return $k; }
        }
        return null;
    }

    /** Je stránka podstránkou danej položky menu? */
    private static function v_podmenu( $rodic, $slug ) {
        global $submenu;
        if ( empty( $submenu[ $rodic ] ) ) { return false; }
        foreach ( $submenu[ $rodic ] as $s ) {
            if ( isset( $s[2] ) && $s[2] === $slug ) { return true; }
        }
        return false;
    }

    /** Je stránka v Nastaveniach zaregistrovaná (plugin je zapnutý)? */
    private static function v_nastaveniach( $slug ) {
        global $submenu;
        if ( empty( $submenu['options-general.php'] ) ) { return false; }
        foreach ( $submenu['options-general.php'] as $s ) {
            if ( isset( $s[2] ) && $s[2] === $slug ) { return true; }
        }
        return false;
    }

    public static function menu() {
        global $menu;
        add_menu_page( 'KaSS', 'KaSS', 'read', self::HLAVA, array( __CLASS__, 'stranka' ), 'dashicons-building', '2.9' );
        $menu['2.91'] = array( '', 'read', self::SEP, '', 'wp-menu-separator kass-sekcia-ciara', 'kass-sekcia-ciara' );

        foreach ( self::pluginy() as $p ) {
            if ( ! empty( $p['nastavenia'] ) ) {
                if ( self::v_nastaveniach( $p['slug'] ) ) {
                    add_menu_page( $p['nazov'], $p['nazov'], 'manage_options', 'options-general.php?page=' . $p['slug'], '', isset( $p['ikona'] ) ? $p['ikona'] : 'dashicons-admin-generic', '2.92' );
                }
                continue;
            }
            $k = self::najdi( $p['slug'] );
            if ( $k === null ) { continue; }
            if ( ! empty( $p['pod'] ) && self::presun( $k, $p ) ) { continue; }
            // Len popisok v bočnom menu (pôvodne sa dva pluginy volali „KaSS“); stránky sa nemenia.
            $menu[ $k ][0] = esc_html( $p['nazov'] );
        }
        // Výlep má v menu ikonku štetca ako v menu nástrojov na webe (kreslí ju CSS nižšie).
        $k = self::najdi( 'kass-vylep' );
        if ( $k !== null ) { $menu[ $k ][6] = 'dashicons-admin-appearance'; $menu[ $k ][4] .= ' kass-ikona-vylep'; }
        $k = self::najdi( self::HLAVA );
        if ( $k !== null ) { $menu[ $k ][4] .= ' kass-sekcia-hlava'; }
    }

    /**
     * Samostatnú položku menu presunie medzi podstránky rodiča (napr. Moje maily → Workspace → Mail).
     * Stránka si nechá adresu admin.php?page=… aj svoju funkciu: WordPress ju stále nájde pod pôvodným
     * názvom háčika, lebo ten sa určuje podľa toho, že stránka bola zaregistrovaná ako hlavná položka.
     * Ak rodič v menu nie je alebo k nemu používateľ nemá prístup, položka ostane, kde bola.
     */
    private static function presun( $k, $p ) {
        global $menu;
        $r = self::najdi( $p['pod'] );
        if ( $r === null || ! current_user_can( $menu[ $r ][1] ) ) { return false; }
        $cap = $menu[ $k ][1];
        unset( $menu[ $k ] );
        add_submenu_page( $p['pod'], $p['nazov'], $p['nazov'], $cap, $p['slug'], '' );
        return true;
    }

    /** Sekcia KaSS hneď pod Nástenkou, za ňou oddeľovač. */
    public static function poradie( $poradie ) {
        $nase = array( self::HLAVA );
        foreach ( self::pluginy() as $p ) {
            $nase[] = ! empty( $p['nastavenia'] ) ? 'options-general.php?page=' . $p['slug'] : $p['slug'];
        }
        $nase   = array_values( array_intersect( $nase, $poradie ) );
        $zvysok = array_values( array_diff( $poradie, $nase, array( self::SEP ) ) );
        $i = array_search( 'index.php', $zvysok, true );
        $i = ( $i === false ) ? 0 : $i + 1;
        // Za Nástenkou býva oddeľovač – sekcia ide zaň, za sekciu náš oddeľovač.
        if ( isset( $zvysok[ $i ] ) && strpos( $zvysok[ $i ], 'separator' ) === 0 ) { $i++; }
        array_splice( $zvysok, $i, 0, array_merge( $nase, array( self::SEP ) ) );
        return $zvysok;
    }

    /** Nadpis KaSS je len text v menu: bez ikony, nedá sa naň kliknúť, pluginy pod ním nie sú odsadené. */
    public static function css() {
        ?>
        <style id="kass-sekcia-css">
        #adminmenu li.kass-sekcia-hlava > a,
        #adminmenu li.kass-sekcia-hlava > a:hover,
        #adminmenu li.kass-sekcia-hlava > a:focus { pointer-events: none; cursor: default; background: transparent !important; box-shadow: none; }
        #adminmenu li.kass-sekcia-hlava .wp-menu-image,
        #adminmenu li.kass-sekcia-hlava .wp-menu-arrow { display: none; }
        #adminmenu li.kass-sekcia-hlava > a .wp-menu-name { padding: 10px 12px 4px; font-size: 11px; font-weight: 600; letter-spacing: .1em; text-transform: uppercase; color: #a7aaad !important; }
        .folded #adminmenu li.kass-sekcia-hlava { display: none; }
        #adminmenu li.kass-sekcia-ciara { height: auto; margin: 6px 0; }
        #adminmenu li.kass-sekcia-ciara div.separator { height: 1px; margin: 0 12px; padding: 0; background: rgba(240, 246, 252, .3); }
        #adminmenu li.kass-ikona-vylep div.wp-menu-image:before { content: ""; display: block; width: 20px; height: 20px; margin: 7px auto 0; padding: 0; background-color: currentColor; -webkit-mask: url("data:image/svg+xml,%3Csvg%20xmlns%3D%22http%3A%2F%2Fwww.w3.org%2F2000%2Fsvg%22%20viewBox%3D%220%200%2024%2024%22%20fill%3D%22none%22%20stroke%3D%22%23000%22%20stroke-width%3D%221.6%22%20stroke-linecap%3D%22round%22%20stroke-linejoin%3D%22round%22%3E%3Crect%20x%3D%223%22%20y%3D%223%22%20width%3D%2218%22%20height%3D%227%22%20rx%3D%221.5%22%2F%3E%3Cpath%20d%3D%22M7%2010v2M10%2010v2M14%2010v2M17%2010v2%22%2F%3E%3Cpath%20d%3D%22M12%2012v2%22%2F%3E%3Crect%20x%3D%2210.5%22%20y%3D%2214%22%20width%3D%223%22%20height%3D%227%22%20rx%3D%221%22%2F%3E%3C%2Fsvg%3E") center / 20px 20px no-repeat; mask: url("data:image/svg+xml,%3Csvg%20xmlns%3D%22http%3A%2F%2Fwww.w3.org%2F2000%2Fsvg%22%20viewBox%3D%220%200%2024%2024%22%20fill%3D%22none%22%20stroke%3D%22%23000%22%20stroke-width%3D%221.6%22%20stroke-linecap%3D%22round%22%20stroke-linejoin%3D%22round%22%3E%3Crect%20x%3D%223%22%20y%3D%223%22%20width%3D%2218%22%20height%3D%227%22%20rx%3D%221.5%22%2F%3E%3Cpath%20d%3D%22M7%2010v2M10%2010v2M14%2010v2M17%2010v2%22%2F%3E%3Cpath%20d%3D%22M12%2012v2%22%2F%3E%3Crect%20x%3D%2210.5%22%20y%3D%2214%22%20width%3D%223%22%20height%3D%227%22%20rx%3D%221%22%2F%3E%3C%2Fsvg%3E") center / 20px 20px no-repeat; }
        </style>
        <script>
        document.addEventListener( 'DOMContentLoaded', function () {
            var a = document.querySelector( '#adminmenu li.kass-sekcia-hlava > a' );
            if ( a ) { a.removeAttribute( 'href' ); a.setAttribute( 'tabindex', '-1' ); a.setAttribute( 'aria-hidden', 'true' ); }
        } );
        </script>
        <?php
    }

    /** Prehľad sekcie: zoznam KaSS pluginov a odkazy na ne. */
    public static function stranka() {
        ?>
        <div class="wrap">
            <h1>KaSS</h1>
            <p>Interné pluginy KaSS Prievidza na tomto webe.</p>
            <table class="widefat striped" style="max-width:720px">
                <thead><tr><th>Nástroj</th><th>Plugin</th><th></th></tr></thead>
                <tbody>
                <?php foreach ( self::pluginy() as $p ) :
                    $nast = ! empty( $p['nastavenia'] );
                    $je   = $nast ? self::v_nastaveniach( $p['slug'] ) : ( self::najdi( $p['slug'] ) !== null );
                    $url  = $nast ? admin_url( 'options-general.php?page=' . $p['slug'] ) : admin_url( 'admin.php?page=' . $p['slug'] );
                    if ( ! empty( $p['pod'] ) && self::v_podmenu( $p['pod'], $p['slug'] ) ) {
                        $je  = true;
                        $url = admin_url( 'admin.php?page=' . $p['slug'] );
                    }
                    ?>
                    <tr>
                        <td><strong><?php echo esc_html( $p['nazov'] ); ?></strong></td>
                        <td><?php echo esc_html( $p['plugin'] ); ?></td>
                        <td><?php echo $je ? '<a href="' . esc_url( $url ) . '">Otvoriť</a>' : '<span style="color:#888">nie je zapnutý alebo nemáš prístup</span>'; ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php
    }
}
