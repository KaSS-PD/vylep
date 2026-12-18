<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Nástroje na stránke aplikácie (shortcode [kass_plagat]).
 *
 * Vľavo hore je logo a za ním názov aktuálneho nástroja. Klik na názov otvorí
 * rolovacie menu, v ktorom sa prepína medzi nástrojmi. Každý nástroj má vlastnú adresu:
 *   /plagaty/          → Výlep plagátov (ako doteraz, aj /plagaty/2026/)
 *   /plagaty/trzby/    → Tržby
 *   /plagaty/stitky/   → Štítky galéria
 * (bez „pekných“ adries WordPressu: /plagaty/?nastroj=trzby)
 *
 * Nový nástroj sa pridá cez filter 'kass_vylep_nastroje' – stačí doplniť položku
 * s názvom, popisom, ikonkou a triedou, ktorá má metódy render() a (voliteľne) assets().
 */
class KASS_Vylep_Nastroje {

    const QV = 'kass_nastroj';

    /** Zoznam nástrojov v poradí, v akom sú v menu. */
    public static function zoznam() {
        $n = array(
            'vylep' => array(
                'nazov' => 'Výlep plagátov',
                'popis' => 'Evidencia výlepov, faktúry a čo neprelepiť',
                'ikona' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="3" width="18" height="7" rx="1.5"/><path d="M7 10v2M10 10v2M14 10v2M17 10v2"/><path d="M12 12v2"/><rect x="10.5" y="14" width="3" height="7" rx="1"/></svg>',
                'trieda' => '', // vykresľuje KASS_Vylep_Public::render_tabulka()
            ),
            'trzby' => array(
                'nazov' => 'Tržby',
                'popis' => 'Uzávierky z ERP a mesačný prehľad na tlač',
                'ikona' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 2h12v20l-3-2-3 2-3-2-3 2z"/><path d="M9 7h6M9 11h6M9 15h3"/></svg>',
                'trieda' => 'KASS_Vylep_Trzby',
            ),
            'stitky' => array(
                'nazov' => 'Štítky galéria',
                'popis' => 'Štítky k dielam pre galériu',
                'ikona' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 12V4a1 1 0 0 1 1-1h8l9 9-9 9z"/><circle cx="7.5" cy="7.5" r="1.5"/></svg>',
                'trieda' => 'KASS_Vylep_Stitky',
            ),
        );
        return apply_filters( 'kass_vylep_nastroje', $n );
    }

    public static function hooks() {
        add_filter( 'query_vars', array( __CLASS__, 'query_vars' ) );
        add_action( 'init', array( __CLASS__, 'rewrite' ) );
        add_filter( 'request', array( __CLASS__, 'over_stranku' ) );
    }

    public static function query_vars( $vars ) {
        $vars[] = self::QV;
        return $vars;
    }

    /** Slugy nástrojov okrem výlepu (ten je na hlavnej adrese stránky). */
    private static function slugy_navyse() {
        $s = array();
        foreach ( array_keys( self::zoznam() ) as $slug ) {
            if ( $slug !== 'vylep' ) { $s[] = preg_quote( $slug, '#' ); }
        }
        return $s;
    }

    /**
     * Adresa /<stránka>/<nástroj>/ → stránka s nástrojom.
     * Pravidlá sa prepíšu raz, keď pribudne alebo ubudne nástroj (aj po aktualizácii cez WP Pusher).
     */
    public static function rewrite() {
        $slugy = self::slugy_navyse();
        if ( ! $slugy ) { return; }
        add_rewrite_rule( '^(.+?)/(' . implode( '|', $slugy ) . ')/?$', 'index.php?pagename=$matches[1]&' . self::QV . '=$matches[2]', 'top' );
        $verzia = md5( implode( ',', $slugy ) . '|1' );
        if ( get_option( 'kass_vylep_rewrite' ) !== $verzia ) {
            flush_rewrite_rules( false );
            update_option( 'kass_vylep_rewrite', $verzia );
        }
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
        return ( $slug && isset( $n[ $slug ] ) ) ? $slug : 'vylep';
    }

    /** Objekt nástroja (alebo null pre výlep). */
    public static function objekt( $slug ) {
        $n = self::zoznam();
        if ( empty( $n[ $slug ]['trieda'] ) || ! class_exists( $n[ $slug ]['trieda'] ) ) { return null; }
        static $cache = array();
        if ( ! isset( $cache[ $slug ] ) ) { $cache[ $slug ] = new $n[ $slug ]['trieda'](); }
        return $cache[ $slug ];
    }

    /** Adresa nástroja na stránke aplikácie. */
    public static function url( $slug, $args = array() ) {
        $zaklad = get_permalink();
        if ( $slug === 'vylep' ) {
            $url = $zaklad;
        } elseif ( get_option( 'permalink_structure' ) && strpos( $zaklad, '?' ) === false ) {
            $url = trailingslashit( $zaklad ) . user_trailingslashit( $slug );
        } else {
            $url = add_query_arg( 'nastroj', $slug, $zaklad );
        }
        return $args ? add_query_arg( $args, $url ) : $url;
    }

    /** Ľavá časť hlavičky: logo a názov nástroja s rolovacím menu. */
    public static function hlavicka_vlavo( $aktivny ) {
        $n = self::zoznam();
        $akt = isset( $n[ $aktivny ] ) ? $n[ $aktivny ] : reset( $n );
        ?>
        <img class="kp-header-logo" src="<?php echo esc_url( KASS_VYLEP_URL . 'public/img/kass-logo.png?v=' . KASS_VYLEP_VERSION ); ?>" alt="KaSS" width="57" height="22">
        <div class="kp-nastroj-wrap" id="kp-nastroj">
            <div class="kp-header-title kp-nastroj-btn" role="button" tabindex="0" aria-haspopup="menu" aria-expanded="false" title="Prepnúť nástroj">
                <span class="kp-nastroj-akt-nazov"><?php echo esc_html( $akt['nazov'] ); ?></span>
                <svg class="kp-nastroj-sipka" width="10" height="10" viewBox="0 0 10 10" aria-hidden="true"><path d="M2 3.5 5 6.5 8 3.5" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg>
            </div>
            <div class="kp-nastroj-drop" role="menu">
                <?php foreach ( $n as $slug => $t ) : $je = ( $slug === $aktivny ); ?>
                    <a class="kp-nastroj-opt<?php echo $je ? ' kp-nastroj-je' : ''; ?>" role="menuitem" href="<?php echo esc_url( self::url( $slug ) ); ?>"<?php echo $je ? ' aria-current="page"' : ''; ?>>
                        <span class="kp-nastroj-ico"><?php echo $t['ikona']; // statické SVG z kódu pluginu ?></span>
                        <span class="kp-nastroj-txt">
                            <span class="kp-nastroj-nazov"><?php echo esc_html( $t['nazov'] ); ?></span>
                            <span class="kp-nastroj-popis"><?php echo esc_html( $t['popis'] ); ?></span>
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
