<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Nástroj Štítky galéria – štítky k dielam pre Galériu Imricha Vysočana.
 * A4, etikety 2 × 7, 105 × 42 mm, písmo Trebuchet MS. Prenesené z Tomášovho
 * samostatného nástroja „Štítky Galéria Vysočana“: textové podklady vľavo
 * (aj z Wordu, Excelu, CSV, TXT), živý náhľad hárkov vpravo, stiahnutie PDF.
 *
 * Písmo Trebuchet MS nie je v repozitári (je od Microsoftu a repozitár je verejný).
 * Nahrá sa raz cez nástroj (pretiahnutím .ttf) a uloží sa na server do uploads,
 * kam sa zvonku nedá dostať – posiela ho len prihláseným cez admin-ajax.
 */
class KASS_Vylep_Stitky {

    const NONCE = 'kass_stitky';

    public static function hooks() {
        add_action( 'wp_ajax_kass_stitky_pismo',        array( __CLASS__, 'ajax_pismo' ) );
        add_action( 'wp_ajax_kass_stitky_pismo_nahrat', array( __CLASS__, 'ajax_pismo_nahrat' ) );
    }

    /** Priečinok na písma v uploads, zatvorený pre priamy prístup. */
    private static function adresar() {
        $u = wp_upload_dir();
        $d = trailingslashit( $u['basedir'] ) . 'kass-vylep/pisma';
        if ( ! is_dir( $d ) ) { wp_mkdir_p( $d ); }
        if ( ! file_exists( $d . '/.htaccess' ) ) {
            @file_put_contents( $d . '/.htaccess', "<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n" );
            @file_put_contents( $d . '/index.php', "<?php\n// Silence is golden.\n" );
        }
        return $d;
    }

    /** Cesta k písmu R (obyčajné) alebo B (tučné); názov súboru nie je uhádnuteľný. */
    private static function subor( $typ ) {
        $meno = ( $typ === 'B' ? 'trebuchet-bold-' : 'trebuchet-regular-' ) . substr( wp_hash( 'kass_stitky_pismo' ), 0, 12 ) . '.ttf';
        return self::adresar() . '/' . $meno;
    }

    private static function pisma() {
        return array( 'R' => file_exists( self::subor( 'R' ) ), 'B' => file_exists( self::subor( 'B' ) ) );
    }

    public static function ajax_pismo() {
        if ( ! is_user_logged_in() ) { status_header( 403 ); exit; }
        check_ajax_referer( self::NONCE, 'nonce' );
        $typ = ( isset( $_GET['typ'] ) && $_GET['typ'] === 'B' ) ? 'B' : 'R';
        $f   = self::subor( $typ );
        if ( ! file_exists( $f ) ) { status_header( 404 ); exit; }
        nocache_headers();
        header( 'Content-Type: font/ttf' );
        header( 'Content-Length: ' . filesize( $f ) );
        readfile( $f );
        exit;
    }

    public static function ajax_pismo_nahrat() {
        if ( ! is_user_logged_in() ) { wp_send_json_error( 'Nie si prihlásený.' ); }
        check_ajax_referer( self::NONCE, 'nonce' );
        if ( empty( $_FILES['pismo']['tmp_name'] ) || ! is_uploaded_file( $_FILES['pismo']['tmp_name'] ) ) {
            wp_send_json_error( 'Súbor neprišiel.' );
        }
        if ( $_FILES['pismo']['size'] > 5 * 1024 * 1024 ) { wp_send_json_error( 'Súbor je príliš veľký.' ); }
        $data  = file_get_contents( $_FILES['pismo']['tmp_name'] );
        $hlava = substr( $data, 0, 4 );
        if ( $hlava !== "\x00\x01\x00\x00" && $hlava !== 'true' ) {
            wp_send_json_error( 'Toto nie je písmo TrueType (.ttf).' );
        }
        if ( self::je_kurziva( $data ) ) {
            wp_send_json_error( 'Toto je kurzíva, štítky potrebujú obyčajné a tučné písmo.' );
        }
        $typ = ( isset( $_POST['typ'] ) && $_POST['typ'] === 'B' ) ? 'B' : 'R';
        if ( false === file_put_contents( self::subor( $typ ), $data ) ) {
            wp_send_json_error( 'Písmo sa nepodarilo zapísať na server.' );
        }
        wp_send_json_success( self::pisma() );
    }

    /** Kurzíva podľa tabuľky OS/2 (fsSelection, bit 0). */
    private static function je_kurziva( $data ) {
        if ( strlen( $data ) < 12 ) { return false; }
        $n = unpack( 'n', substr( $data, 4, 2 ) )[1];
        for ( $i = 0; $i < $n; $i++ ) {
            $o = 12 + 16 * $i;
            if ( substr( $data, $o, 4 ) === 'OS/2' ) {
                $off = unpack( 'N', substr( $data, $o + 8, 4 ) )[1];
                if ( strlen( $data ) < $off + 64 ) { return false; }
                return (bool) ( unpack( 'n', substr( $data, $off + 62, 2 ) )[1] & 1 );
            }
        }
        return false;
    }

    private static function logo() {
        $f = KASS_VYLEP_PATH . 'public/img/galeria-vysocana-logo.png';
        return file_exists( $f ) ? 'data:image/png;base64,' . base64_encode( file_get_contents( $f ) ) : '';
    }

    public function render() {
        $logo = self::logo();
        KASS_Vylep_Nastroje::obal_zaciatok( 'stitky' );
        ?>
        <div class="ks-app">
            <section class="ks-side">
                <div class="ks-hlava">
                    <img src="<?php echo esc_attr( $logo ); ?>" alt="Galéria Imricha Vysočana">
                    <div><h2>Štítky k dielam</h2><p>A4 · etikety 2 × 7 · 105 × 42 mm · Trebuchet MS</p></div>
                </div>
                <label class="ks-drop" id="ks-drop" for="ks-docin" title="Pretiahni sem alebo klikni – Word, Excel, CSV, TXT">
                    <span class="ks-dropin"><svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8z"/><path d="M14 3v5h5M12 18v-6M9 15l3-3 3 3"/></svg><b>Pridaj podklady</b></span>
                </label>
                <input id="ks-docin" type="file" accept=".docx,.xlsx,.xls,.csv,.txt,.ttf" multiple hidden>
                <div class="ks-card">
                    <label for="ks-src" class="ks-lbl">Textové podklady</label>
                    <div class="ks-tools" id="ks-tools"><span>Písmo:</span><?php foreach ( array( 11, 12, 13, 14, 15, 17 ) as $v ) : ?><button type="button" data-ins="[<?php echo (int) $v; ?>]"><?php echo (int) $v; ?></button><?php endforeach; ?><button type="button" id="ks-undo" class="ks-undo" hidden>Späť</button><button type="button" id="ks-clr" class="ks-clr" title="Vymazať celý zoznam" aria-label="Vymazať celý zoznam"><svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 6h18M8 6V4h8v2M19 6l-1 14H6L5 6M10 11v6M14 11v6"/></svg></button></div>
                    <textarea id="ks-src" spellcheck="false"></textarea>
                    <ul class="ks-warn" id="ks-warn"></ul>
                </div>
                <div class="ks-dlbox">
                    <p class="ks-pis" id="ks-pis"></p>
                    <button type="button" class="ks-dlbtn" id="ks-dl" disabled><svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 4v11M7 10l5 5 5-5M5 20h14"/></svg>Stiahnuť PDF</button>
                    <span class="ks-status" id="ks-st"></span>
                </div>
            </section>
            <section class="ks-sheets" id="ks-sheets"></section>
        </div>
        <script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf/2.5.1/jspdf.umd.min.js"></script>
        <script src="https://cdnjs.cloudflare.com/ajax/libs/jszip/3.10.1/jszip.min.js"></script>
        <script src="https://cdnjs.cloudflare.com/ajax/libs/xlsx/0.18.5/xlsx.full.min.js"></script>
        <script>window.KASSStitky = <?php echo wp_json_encode( array(
            'ajax'     => admin_url( 'admin-ajax.php' ),
            'nonce'    => wp_create_nonce( self::NONCE ),
            'pismoUrl' => add_query_arg( array( 'action' => 'kass_stitky_pismo', 'nonce' => wp_create_nonce( self::NONCE ) ), admin_url( 'admin-ajax.php' ) ),
            'pisma'    => self::pisma(),
            'logo'     => $logo,
        ), JSON_HEX_TAG | JSON_HEX_AMP ); ?>;
        <?php echo file_get_contents( KASS_VYLEP_PATH . 'public/js/stitky.js' ); ?>
        </script>
        <?php
        KASS_Vylep_Nastroje::obal_koniec();
    }
}
