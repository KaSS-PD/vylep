<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Nástroje KaSS Workspace (shortcode [kass_plagat] na stránke s nástrojmi).
 *
 * Vľavo hore je logo a za ním názov aktuálneho nástroja. Klik na názov otvorí
 * rolovacie menu, v ktorom sa prepína medzi nástrojmi. Každý nástroj má vlastnú adresu:
 *   /workspace/vylep/    → Výlep plagátov (aj /workspace/vylep/2026/; berie aj /workspace/výlep/)
 *   /workspace/galeria/  → Štítky galéria
 *   /workspace/trzby/    → Prehľad tržieb
 *   /workspace/          → Workspace (aplikácia pracovného priestoru, posledná položka menu)
 * Adresy obsluhuje stránka WordPressu so shortcodom (doteraz /plagaty/); jej vlastná adresa
 * a staré /plagaty/trzby/, /plagaty/stitky/ sa presmerujú na nové.
 * (bez „pekných“ adries WordPressu: /plagaty/?nastroj=trzby)
 *
 * Nový nástroj sa pridá cez filter 'kass_vylep_nastroje' – stačí doplniť položku
 * s názvom, popisom, ikonkou, adresou a triedou, ktorá má metódy render() a (voliteľne) assets().
 * Položka s kľúčom 'odkaz' je len odkaz v menu (napr. Workspace).
 */
class KASS_Vylep_Nastroje {

    const QV = 'kass_nastroj';
    /** Query var, ktorým sa označí, že stránka prišla cez novú adresu /workspace/… */
    const QV_WS = 'kass_ws';
    /** Základ adries. */
    const ZAKLAD = 'workspace';

    /** Zoznam nástrojov v poradí, v akom sú v menu. */
    public static function zoznam() {
        $n = array(
            'workspace' => array(
                'nazov' => 'Workspace',
                'popis' => 'Podujatia, podklady, úlohy a tím',
                'ikona' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/></svg>',
                'cap'   => defined( 'KASSP_CAP' ) ? KASSP_CAP : 'read', // aplikáciu otvorí len administrátor a rola „Tím KaSS“
                'odkaz' => function_exists( 'kassp_app_url' ) ? kassp_app_url() : home_url( '/' . self::ZAKLAD . '/' ),
            ),
            'vylep' => array(
                'nazov' => 'Výlep plagátov',
                'popis' => 'Evidencia výlepov, faktúry a čo neprelepiť',
                'ikona' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="3" width="18" height="7" rx="1.5"/><path d="M7 10v2M10 10v2M14 10v2M17 10v2"/><path d="M12 12v2"/><rect x="10.5" y="14" width="3" height="7" rx="1"/></svg>',
                'adresa' => 'vylep',
                'trieda' => '', // vykresľuje KASS_Vylep_Public::render_tabulka()
            ),
            'trzby' => array(
                'nazov' => 'Prehľad tržieb',
                'popis' => 'Uzávierky z ERP a mesačný prehľad na tlač',
                'ikona' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 2h12v20l-3-2-3 2-3-2-3 2z"/><path d="M9 7h6M9 11h6M9 15h3"/></svg>',
                'adresa' => 'trzby',
                'trieda' => 'KASS_Vylep_Trzby',
            ),
            'stitky' => array(
                'nazov' => 'Štítky galéria',
                'popis' => 'Štítky k dielam pre galériu',
                'ikona' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 12V4a1 1 0 0 1 1-1h8l9 9-9 9z"/><circle cx="7.5" cy="7.5" r="1.5"/></svg>',
                'adresa' => 'galeria',
                'trieda' => 'KASS_Vylep_Stitky',
            ),
            'podujatia' => array(
                'nazov' => 'Podujatia',
                'popis' => 'Vstupenky, pokladňa, mapa miest a Google kalendár',
                'ikona' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 8a2 2 0 0 0 0 4v0a2 2 0 0 1 0 4v2a1 1 0 0 0 1 1h16a1 1 0 0 0 1-1v-2a2 2 0 0 1 0-4 2 2 0 0 1 0-4V6a1 1 0 0 0-1-1H4a1 1 0 0 0-1 1z"/><path d="M14 5v2M14 11v2M14 17v2"/></svg>',
                'cap'   => 'kss_manage', // správa podujatí v administrácii (administrátor, editor, personál)
                'odkaz' => admin_url( 'admin.php?page=kss-ticketing' ),
                'len_ak' => 'KSS_VERSION', // položka je v menu, len keď podujatia bežia
            ),
        );
        return apply_filters( 'kass_vylep_nastroje', $n );
    }

    public static function hooks() {
        add_filter( 'query_vars', array( __CLASS__, 'query_vars' ) );
        add_action( 'init', array( __CLASS__, 'rewrite' ) );
        add_filter( 'request', array( __CLASS__, 'over_stranku' ) );
        add_filter( 'redirect_canonical', array( __CLASS__, 'bez_kanonickeho' ) );
        add_action( 'template_redirect', array( __CLASS__, 'presmeruj_stare' ), 1 );
    }

    public static function query_vars( $vars ) {
        $vars[] = self::QV;
        $vars[] = self::QV_WS;
        return $vars;
    }

    /** Slugy nástrojov okrem výlepu (ten je na hlavnej adrese stránky). */
    private static function slugy_navyse() {
        $s = array();
        foreach ( array_keys( self::zoznam() ) as $slug ) {
            if ( $slug !== 'vylep' && ! self::je_odkaz( $slug ) ) { $s[] = preg_quote( $slug, '#' ); }
        }
        return $s;
    }

    /** Je položka menu len odkaz (nie nástroj na tejto stránke)? */
    private static function je_odkaz( $slug ) {
        $n = self::zoznam();
        return ! empty( $n[ $slug ]['odkaz'] );
    }

    /**
     * ID stránky so shortcodom [kass_plagat], ktorá nástroje vykresľuje (doteraz /plagaty/).
     * Pamätá sa vo voľbe, aby sa nehľadala pri každej návšteve.
     */
    public static function stranka_id() {
        static $id = null;
        if ( $id !== null ) { return $id; }
        $id  = (int) get_option( 'kass_ws_stranka' );
        $ok  = false;
        if ( $id ) {
            $p  = get_post( $id );
            $ok = $p && $p->post_type === 'page' && $p->post_status === 'publish' && has_shortcode( $p->post_content, 'kass_plagat' );
        }
        if ( ! $ok ) {
            $id = 0;
            $kandidati = get_posts( array( 'post_type' => 'page', 'post_status' => 'publish', 's' => 'kass_plagat', 'numberposts' => 20, 'orderby' => 'ID', 'order' => 'ASC' ) );
            foreach ( $kandidati as $p ) {
                if ( has_shortcode( $p->post_content, 'kass_plagat' ) ) { $id = (int) $p->ID; break; }
            }
            update_option( 'kass_ws_stranka', $id );
        }
        return $id;
    }

    /**
     * Adresy /workspace/vylep/, /workspace/galeria/, /workspace/trzby/ → stránka s nástrojom.
     * Staré /<stránka>/<nástroj>/ (napr. /plagaty/trzby/) ostávajú, aby sa dali presmerovať.
     * Pravidlá sa prepíšu raz, keď sa zmenia (aj po aktualizácii pluginu).
     */
    public static function rewrite() {
        $id = self::stranka_id();
        if ( $id ) {
            $z = '^' . self::ZAKLAD . '/';
            $q = 'index.php?page_id=' . $id . '&' . self::QV_WS . '=1&' . self::QV . '=';
            foreach ( self::zoznam() as $slug => $t ) {
                if ( ! empty( $t['odkaz'] ) || empty( $t['adresa'] ) ) { continue; }
                $vzor = preg_quote( $t['adresa'], '#' );
                if ( $slug === 'vylep' ) {
                    $vzor = '(?:vylep|výlep)';
                    add_rewrite_rule( $z . $vzor . '/([0-9]{4})/?$', $q . $slug . '&page=$matches[1]', 'top' );
                }
                add_rewrite_rule( $z . $vzor . '/?$', $q . $slug, 'top' );
            }
        }
        $slugy = self::slugy_navyse();
        if ( $slugy ) {
            add_rewrite_rule( '^(.+?)/(' . implode( '|', $slugy ) . ')/?$', 'index.php?pagename=$matches[1]&' . self::QV . '=$matches[2]', 'top' );
        }
        $adresy = array();
        foreach ( self::zoznam() as $t ) { if ( ! empty( $t['adresa'] ) ) { $adresy[] = $t['adresa']; } }
        $verzia = md5( implode( ',', $slugy ) . '|' . implode( ',', $adresy ) . '|' . $id . '|ws1' );
        if ( get_option( 'kass_vylep_rewrite' ) !== $verzia ) {
            flush_rewrite_rules( false );
            update_option( 'kass_vylep_rewrite', $verzia );
        }
    }

    /** Na nových adresách WordPress nepresmerúva na „kanonickú“ adresu stránky. */
    public static function bez_kanonickeho( $url ) {
        return get_query_var( self::QV_WS ) ? false : $url;
    }

    /**
     * Stará adresa stránky s nástrojmi (/plagaty/, /plagaty/2026/, /plagaty/trzby/, /plagaty/stitky/,
     * ?rok=, ?nastroj=) → nová adresa /workspace/… so zachovanými ďalšími parametrami (napr. ?mesiac=).
     */
    public static function presmeruj_stare() {
        if ( get_query_var( self::QV_WS ) || ! get_option( 'permalink_structure' ) ) { return; }
        if ( ! empty( $_SERVER['REQUEST_METHOD'] ) && $_SERVER['REQUEST_METHOD'] !== 'GET' ) { return; }
        $id = self::stranka_id();
        if ( ! $id || ! is_page( $id ) ) { return; }
        $nastroj = self::aktualny();
        $ciel    = self::url( $nastroj );
        if ( $nastroj === 'vylep' ) {
            $rok = (int) get_query_var( 'page' );
            if ( ! ( $rok >= 2000 && $rok <= 2100 ) ) { $rok = isset( $_GET['rok'] ) ? (int) $_GET['rok'] : 0; }
            if ( $rok >= 2000 && $rok <= 2100 ) { $ciel = self::rok_url( $rok ); }
        }
        $ostatne = wp_unslash( $_GET );
        unset( $ostatne['nastroj'], $ostatne['rok'], $ostatne['page_id'], $ostatne[ self::QV ], $ostatne[ self::QV_WS ] );
        $ostatne = array_filter( $ostatne, 'is_scalar' );
        if ( $ostatne ) { $ciel = add_query_arg( array_map( 'rawurlencode', $ostatne ), $ciel ); }
        wp_safe_redirect( $ciel, 302 );
        exit;
    }

    /**
     * Pravidlo vyššie je všeobecné – ak stránka nemá shortcode aplikácie, adresa
     * sa vráti WordPressu tak, ako bola (napr. podstránka s názvom „trzby“).
     */
    public static function over_stranku( $qv ) {
        if ( empty( $qv[ self::QV ] ) || empty( $qv['pagename'] ) ) { return $qv; }
        $stranka = get_page_by_path( $qv['pagename'] );
        if ( $stranka && has_shortcode( $stranka->post_content, 'kass_plagat' ) ) { return $qv; }
        $qv['pagename'] = $qv['pagename'] . '/' . $qv[ self::QV ];
        unset( $qv[ self::QV ] );
        return $qv;
    }

    /** Aktuálny nástroj podľa adresy; predvolený je výlep. */
    public static function aktualny() {
        $slug = get_query_var( self::QV );
        if ( ! $slug && isset( $_GET['nastroj'] ) ) { $slug = sanitize_key( wp_unslash( $_GET['nastroj'] ) ); }
        $n = self::zoznam();
        return ( $slug && isset( $n[ $slug ] ) && empty( $n[ $slug ]['odkaz'] ) ) ? $slug : 'vylep';
    }

    /** Objekt nástroja (alebo null pre výlep). */
    public static function objekt( $slug ) {
        $n = self::zoznam();
        if ( empty( $n[ $slug ]['trieda'] ) || ! class_exists( $n[ $slug ]['trieda'] ) ) { return null; }
        static $cache = array();
        if ( ! isset( $cache[ $slug ] ) ) { $cache[ $slug ] = new $n[ $slug ]['trieda'](); }
        return $cache[ $slug ];
    }

    /** Adresa nástroja: /workspace/<adresa>/ (bez pekných adries ?nastroj= na stránke s nástrojmi). */
    public static function url( $slug, $args = array() ) {
        $n = self::zoznam();
        if ( ! empty( $n[ $slug ]['odkaz'] ) ) { return $n[ $slug ]['odkaz']; }
        $adresa = ! empty( $n[ $slug ]['adresa'] ) ? $n[ $slug ]['adresa'] : $slug;
        $id     = self::stranka_id();
        if ( get_option( 'permalink_structure' ) && $id ) {
            $url = home_url( user_trailingslashit( '/' . self::ZAKLAD . '/' . $adresa ) );
        } else {
            $zaklad = $id ? get_permalink( $id ) : get_permalink();
            $url    = $slug === 'vylep' ? $zaklad : add_query_arg( 'nastroj', $slug, $zaklad );
        }
        return $args ? add_query_arg( $args, $url ) : $url;
    }

    /** Adresa výlepu pre daný rok, napr. /workspace/vylep/2026/. */
    public static function rok_url( $rok ) {
        $url = self::url( 'vylep' );
        if ( strpos( $url, '?' ) !== false ) { return add_query_arg( 'rok', (int) $rok, $url ); }
        return trailingslashit( $url ) . user_trailingslashit( (string) (int) $rok, 'single_paged' );
    }

    /** Ľavá časť hlavičky: logo a názov nástroja s rolovacím menu. */
    public static function hlavicka_vlavo( $aktivny ) {
        $n = self::zoznam();
        $akt = isset( $n[ $aktivny ] ) ? $n[ $aktivny ] : ( isset( $n['vylep'] ) ? $n['vylep'] : reset( $n ) );
        ?>
        <img class="kp-header-logo" src="<?php echo esc_url( KASS_VYLEP_URL . 'public/img/kass-logo.png?v=' . KASS_VYLEP_VERSION ); ?>" alt="KaSS" width="57" height="22">
        <div class="kp-nastroj-wrap" id="kp-nastroj">
            <div class="kp-header-title kp-nastroj-btn" role="button" tabindex="0" aria-haspopup="menu" aria-expanded="false" title="Prepnúť nástroj">
                <span class="kp-nastroj-akt-nazov"><?php echo esc_html( $akt['nazov'] ); ?></span>
                <svg class="kp-nastroj-sipka" width="10" height="10" viewBox="0 0 10 10" aria-hidden="true"><path d="M2 3.5 5 6.5 8 3.5" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg>
            </div>
            <div class="kp-nastroj-drop" role="menu">
                <?php foreach ( $n as $slug => $t ) : if ( ! empty( $t['cap'] ) && ! current_user_can( $t['cap'] ) ) { continue; } if ( ! empty( $t['len_ak'] ) && ! defined( $t['len_ak'] ) ) { continue; } $je = ( $slug === $aktivny ); ?>
                    <a class="kp-nastroj-opt<?php echo $je ? ' kp-nastroj-je' : ''; ?>" role="menuitem" href="<?php echo esc_url( self::url( $slug ) ); ?>"<?php echo $je ? ' aria-current="page"' : ''; ?>>
                        <span class="kp-nastroj-ico"><?php echo $t['ikona']; // statické SVG z kódu pluginu ?></span>
                        <span class="kp-nastroj-txt">
                            <span class="kp-nastroj-nazov"><?php echo esc_html( $t['nazov'] ); ?></span>
                        </span>
                        <span class="kp-nastroj-znacka" aria-hidden="true"><?php echo $je ? '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12.5 10 17.5 19 7"/></svg>' : ''; ?></span>
                    </a>
                <?php endforeach; ?>
            </div>
        </div>
        <script>
        (function () {
            var w = document.getElementById('kp-nastroj');
            if (!w || w.getAttribute('data-ok')) { return; }
            w.setAttribute('data-ok', '1');
            var btn = w.querySelector('.kp-nastroj-btn');
            function zavri() { w.classList.remove('kp-open'); btn.setAttribute('aria-expanded', 'false'); }
            function prepni() {
                var o = !w.classList.contains('kp-open');
                w.classList.toggle('kp-open', o);
                btn.setAttribute('aria-expanded', o ? 'true' : 'false');
                if (o) { var a = w.querySelector('.kp-nastroj-je') || w.querySelector('.kp-nastroj-opt'); if (a) { a.focus(); } }
            }
            btn.addEventListener('click', function (e) { e.stopPropagation(); prepni(); });
            btn.addEventListener('keydown', function (e) {
                if (e.key === 'Enter' || e.key === ' ' || e.key === 'ArrowDown') { e.preventDefault(); if (!w.classList.contains('kp-open')) { prepni(); } }
                if (e.key === 'Escape') { zavri(); }
            });
            w.addEventListener('keydown', function (e) {
                var opts = Array.prototype.slice.call(w.querySelectorAll('.kp-nastroj-opt'));
                var i = opts.indexOf(document.activeElement);
                if (e.key === 'Escape') { zavri(); btn.focus(); }
                if (i < 0) { return; }
                if (e.key === 'ArrowDown') { e.preventDefault(); opts[(i + 1) % opts.length].focus(); }
                if (e.key === 'ArrowUp') { e.preventDefault(); opts[(i - 1 + opts.length) % opts.length].focus(); }
            });
            document.addEventListener('click', function (e) { if (!w.contains(e.target)) { zavri(); } });
        })();
        </script>
        <?php
    }

    /** Začiatok obalu stránky nástroja (rovnaký vzhľad ako výlep). Pravú časť hlavičky dopĺňa nástroj. */
    public static function obal_zaciatok( $aktivny, $vpravo_html = '' ) {
        ?>
        <div class="kp-fullwidth">
        <div class="kp-app kp-app-nastroj kp-app-<?php echo esc_attr( $aktivny ); ?>" id="kp-app">
            <div class="kp-sticky-top">
                <div class="kp-header">
                    <div class="kp-header-left"><?php self::hlavicka_vlavo( $aktivny ); ?></div>
                    <div class="kp-header-right"><?php echo $vpravo_html; ?></div>
                </div>
            </div>
            <div class="kn-body">
        <?php
    }

    public static function obal_koniec() {
        ?>
            </div><!-- .kn-body -->
        </div><!-- .kp-app -->
        </div><!-- .kp-fullwidth -->
        <?php
    }
}
