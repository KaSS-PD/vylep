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
     * 'pod' = stránka je podstránkou inej položky (napr. Oznam pod Workspace) – vlastnú položku
     *         v sekcii dostane len vtedy, keď ešte beží starý samostatný plugin v Nastaveniach.
     */
    public static function pluginy() {
        return apply_filters( 'kass_sekcia_pluginy', array(
            array( 'slug' => 'kass-vylep',    'nazov' => 'Výlep plagátov',    'plugin' => 'KaSS Workspace' ),
            array( 'slug' => 'kassp',         'nazov' => 'Workspace',         'plugin' => 'KaSS Workspace' ),
            array( 'slug' => 'kss-ticketing', 'nazov' => 'Podujatia',         'plugin' => 'KaSS Workspace' ),
            array( 'slug' => 'kmm-mail',      'nazov' => 'Moje maily',        'plugin' => 'KaSS Mail pre Claude' ),
            array( 'slug' => 'github-plugin-sync', 'nazov' => 'Sync plug',    'plugin' => 'GitHub Plugin Sync' ),
            array( 'slug' => 'kass-oznam',    'nazov' => 'Oznam',             'plugin' => 'KaSS Workspace', 'pod' => 'kassp', 'nastavenia' => true, 'ikona' => 'dashicons-megaphone' ),
            array( 'slug' => 'wcs-gcal-sync', 'nazov' => 'Kalendár sync',     'plugin' => 'WCS Google Calendar Sync', 'nastavenia' => true, 'ikona' => 'dashicons-calendar-alt' ),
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
            // Len popisok v bočnom menu (pôvodne sa dva pluginy volali „KaSS“); stránky sa nemenia.
            $menu[ $k ][0] = esc_html( $p['nazov'] );
        }
        $k = self::najdi( self::HLAVA );
        if ( $k !== null ) { $menu[ $k ][4] .= ' kass-sekcia-hlava'; }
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
