<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Nástroj Tržby – evidencia uzávierok z ERP (tržby v hotovosti a kartou)
 * a mesačný prehľad na tlač v podobe tlačiva „Prehľad tržieb“.
 *
 * Zadáva sa dátum, číslo uzávierky, suma Celkom a koľko z nej bolo kartou.
 * Základ dane a DPH sa dopočítajú podľa sadzby DPH platnej v deň uzávierky
 * (sadzby sú v nastaveniach: 20 % do 31. 12. 2024, 23 % od 1. 1. 2025).
 */
class KASS_Vylep_Trzby {

    const OPT = 'kass_trzby_nastavenia';

    public static function t() { global $wpdb; return $wpdb->prefix . 'kass_trzby'; }

    public static function hooks() {
        add_action( 'wp_ajax_kass_trzby_ulozit',     array( __CLASS__, 'ajax_ulozit' ) );
        add_action( 'wp_ajax_kass_trzby_zmazat',     array( __CLASS__, 'ajax_zmazat' ) );
        add_action( 'wp_ajax_kass_trzby_nastavenia', array( __CLASS__, 'ajax_nastavenia' ) );
    }

    /* ===== DATABÁZA ===== */

    public static function create_table() {
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $t = self::t();
        $charset = $wpdb->get_charset_collate();
        dbDelta( "CREATE TABLE $t (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            datum DATE NOT NULL,
            cislo VARCHAR(32) DEFAULT '',
            zaklad DECIMAL(10,2) NOT NULL DEFAULT 0,
            dph DECIMAL(10,2) NOT NULL DEFAULT 0,
            celkom DECIMAL(10,2) NOT NULL DEFAULT 0,
            kartou DECIMAL(10,2) NOT NULL DEFAULT 0,
            sadzba DECIMAL(5,2) NOT NULL DEFAULT 0,
            poznamka VARCHAR(255) DEFAULT '',
            vytvoril BIGINT UNSIGNED DEFAULT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT NULL,
            PRIMARY KEY  (id),
            KEY datum (datum)
        ) $charset;" );
    }

    /** Tabuľka sa vytvorí aj vtedy, keď sa po aktualizácii pluginu ešte nikto neprihlásil do administrácie. */
    public static function zabezpec_tabulku() {
        if ( get_option( 'kass_trzby_db' ) !== KASS_VYLEP_VERSION ) {
            self::create_table();
            update_option( 'kass_trzby_db', KASS_VYLEP_VERSION );
        }
    }

    /** Uzávierky za mesiac (YYYY-MM), zoradené podľa dátumu a čísla. */
    public static function za_mesiac( $mesiac ) {
        global $wpdb;
        $od = $mesiac . '-01';
        $do = date( 'Y-m-t', strtotime( $od ) );
        $rows = $wpdb->get_results( $wpdb->prepare(
            'SELECT id, datum, cislo, zaklad, dph, celkom, kartou, sadzba, poznamka FROM ' . self::t() . ' WHERE datum BETWEEN %s AND %s ORDER BY datum ASC, cislo + 0 ASC, cislo ASC, id ASC',
            $od, $do
        ), ARRAY_A );
        return array_map( array( __CLASS__, 'riadok_js' ), $rows ?: array() );
    }

    private static function riadok_js( $r ) {
        return array(
            'id'       => (int) $r['id'],
            'datum'    => $r['datum'],
            'cislo'    => (string) $r['cislo'],
            'zaklad'   => (float) $r['zaklad'],
            'dph'      => (float) $r['dph'],
            'celkom'   => (float) $r['celkom'],
            'kartou'   => (float) $r['kartou'],
            'sadzba'   => (float) $r['sadzba'],
            'poznamka' => (string) $r['poznamka'],
        );
    }

    /* ===== NASTAVENIA ===== */

    public static function predvolene() {
        return array(
            'organizacia' => 'Kultúrne a spoločenské stredisko v Prievidzi',
            'adresa'      => 'F. Madvu 11, 971 01 Prievidza',
            'ico'         => '00 516 988',
            'dic'         => '2021160317',
            'ic_dph'      => 'SK2021160317',
            'telefon'     => '+421 46 541 20 29',
            'email'       => 'kasspd@prievidza.sk',
            'web'         => 'www.kasspd.sk',
            'nadpis'      => 'Tržby v hotovosti cez ERP',
            'utvar'       => 'Propagačné',
            'vypracoval'  => '', // prázdne = meno prihláseného používateľa
            // Základná sadzba DPH na Slovensku: 20 % od 1. 1. 2011, 23 % od 1. 1. 2025
            'sadzby'      => array(
                array( 'od' => '2011-01-01', 'sadzba' => 20 ),
                array( 'od' => '2025-01-01', 'sadzba' => 23 ),
            ),
        );
    }

    public static function nastavenia() {
        $n = get_option( self::OPT );
        $n = is_array( $n ) ? array_merge( self::predvolene(), $n ) : self::predvolene();
        if ( empty( $n['sadzby'] ) || ! is_array( $n['sadzby'] ) ) { $n['sadzby'] = self::predvolene()['sadzby']; }
        usort( $n['sadzby'], function ( $a, $b ) { return strcmp( $a['od'], $b['od'] ); } );
        return $n;
    }

    /** Sadzba DPH (v %) platná v daný deň. */
    public static function sadzba( $datum ) {
        $s = self::nastavenia()['sadzby'];
        $vysl = (float) $s[0]['sadzba'];
        foreach ( $s as $r ) {
            if ( $r['od'] <= $datum ) { $vysl = (float) $r['sadzba']; }
        }
        return $vysl;
    }

    /* ===== AJAX ===== */

    private static function over() {
        check_ajax_referer( 'kass_trzby', 'nonce' );
        if ( ! is_user_logged_in() ) { wp_send_json_error( 'Nie ste prihlásený.' ); }
    }

    private static function cislo( $key ) {
        $v = isset( $_POST[ $key ] ) ? trim( (string) wp_unslash( $_POST[ $key ] ) ) : '';
        $v = str_replace( array( ' ', "\xc2\xa0", '€' ), '', $v );
        $v = str_replace( ',', '.', $v );
        return $v === '' ? null : round( (float) $v, 2 );
    }

    public static function ajax_ulozit() {
        self::over();
        self::zabezpec_tabulku();
        global $wpdb;
        $id    = isset( $_POST['id'] ) ? (int) $_POST['id'] : 0;
        $datum = sanitize_text_field( wp_unslash( $_POST['datum'] ?? '' ) );
        if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $datum ) || ! strtotime( $datum ) ) { wp_send_json_error( 'Chýba alebo nesedí dátum.' ); }
        $cislo  = sanitize_text_field( wp_unslash( $_POST['cislo'] ?? '' ) );
        $celkom = self::cislo( 'celkom' );
        $kartou = self::cislo( 'kartou' );
        $zaklad = self::cislo( 'zaklad' );
        $dph    = self::cislo( 'dph' );
        if ( $celkom === null ) { wp_send_json_error( 'Chýba suma Celkom.' ); }
        if ( $kartou === null ) { $kartou = 0.0; }
        if ( $kartou < 0 || $kartou > $celkom + 0.001 ) { wp_send_json_error( 'Suma kartou nemôže byť väčšia ako Celkom.' ); }

        $sadzba = self::sadzba( $datum );
        if ( $zaklad === null || $dph === null ) {
            // Základ a DPH sa dopočítajú zo sumy Celkom
            $zaklad = round( $celkom / ( 1 + $sadzba / 100 ), 2 );
            $dph    = round( $celkom - $zaklad, 2 );
        } elseif ( abs( $zaklad + $dph - $celkom ) > 0.005 ) {
            wp_send_json_error( 'Základ dane + DPH sa nerovná sume Celkom.' );
        }

        $data = array(
            'datum'    => $datum,
            'cislo'    => $cislo,
            'zaklad'   => $zaklad,
            'dph'      => $dph,
            'celkom'   => $celkom,
            'kartou'   => $kartou,
            'sadzba'   => $sadzba,
            'poznamka' => sanitize_text_field( wp_unslash( $_POST['poznamka'] ?? '' ) ),
        );
        $format = array( '%s', '%s', '%f', '%f', '%f', '%f', '%f', '%s' );
        if ( $id ) {
            $data['updated_at'] = current_time( 'mysql' );
            $format[] = '%s';
            $ok = $wpdb->update( self::t(), $data, array( 'id' => $id ), $format, array( '%d' ) );
        } else {
            $data['vytvoril'] = get_current_user_id();
            $format[] = '%d';
            $ok = $wpdb->insert( self::t(), $data, $format );
            $id = (int) $wpdb->insert_id;
        }
        if ( $ok === false ) { wp_send_json_error( 'Uloženie sa nepodarilo.' ); }
        $row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::t() . ' WHERE id = %d', $id ), ARRAY_A );
        wp_send_json_success( self::riadok_js( $row ) );
    }

    public static function ajax_zmazat() {
        self::over();
        global $wpdb;
        $wpdb->delete( self::t(), array( 'id' => (int) ( $_POST['id'] ?? 0 ) ), array( '%d' ) );
        wp_send_json_success();
    }

    public static function ajax_nastavenia() {
        self::over();
        if ( ! current_user_can( 'manage_options' ) ) { wp_send_json_error( 'Nastavenia môže meniť len správca.' ); }
        $n = self::nastavenia();
        foreach ( array( 'organizacia', 'adresa', 'ico', 'dic', 'ic_dph', 'telefon', 'email', 'web', 'nadpis', 'utvar', 'vypracoval' ) as $k ) {
            if ( isset( $_POST[ $k ] ) ) { $n[ $k ] = sanitize_text_field( wp_unslash( $_POST[ $k ] ) ); }
        }
        if ( isset( $_POST['sadzby'] ) ) {
            // Riadky v tvare „2025-01-01 23“ (dátum, od ktorého sadzba platí, a sadzba v %)
            $sadzby = array();
            foreach ( preg_split( '/\r\n|\r|\n/', (string) wp_unslash( $_POST['sadzby'] ) ) as $riadok ) {
                $riadok = trim( $riadok );
                if ( $riadok === '' ) { continue; }
                if ( ! preg_match( '/^(\d{4}-\d{2}-\d{2})\s+(\d+(?:[.,]\d+)?)\s*%?$/', $riadok, $m ) ) {
                    wp_send_json_error( 'Riadok sadzby „' . $riadok . '“ nemá tvar RRRR-MM-DD sadzba, napr. 2025-01-01 23.' );
                }
                $sadzby[] = array( 'od' => $m[1], 'sadzba' => (float) str_replace( ',', '.', $m[2] ) );
            }
            if ( ! $sadzby ) { wp_send_json_error( 'Zadaj aspoň jednu sadzbu DPH.' ); }
            $n['sadzby'] = $sadzby;
        }
        update_option( self::OPT, $n, false );
        wp_send_json_success( self::nastavenia() );
    }

    /* ===== STRÁNKA ===== */

    private function mesiac() {
        $m = isset( $_GET['mesiac'] ) ? sanitize_text_field( wp_unslash( $_GET['mesiac'] ) ) : '';
        return preg_match( '/^(20\d{2})-(0[1-9]|1[0-2])$/', $m ) ? $m : current_time( 'Y-m' );
    }

    /** Čierne logo KaSS na tlačivo ako data URI, aby bolo načítané hneď pri tlači. */
    public static function logo_tlac() {
        $subor = KASS_VYLEP_PATH . 'public/img/kass-logo-tlac.png';
        if ( ! is_readable( $subor ) ) { return ''; }
        return 'data:image/png;base64,' . base64_encode( file_get_contents( $subor ) );
    }

    public function render() {
        self::zabezpec_tabulku();
        $mesiac = $this->mesiac();
        $ts     = strtotime( $mesiac . '-01' );
        $pred   = date( 'Y-m', strtotime( '-1 month', $ts ) );
        $po     = date( 'Y-m', strtotime( '+1 month', $ts ) );
        $nast   = self::nastavenia();
        $user   = wp_get_current_user();
        $sprava = current_user_can( 'manage_options' );

        ob_start(); ?>
        <div class="kt-mesiac">
            <a class="kp-btn-ico" href="<?php echo esc_url( KASS_Vylep_Nastroje::url( 'trzby', array( 'mesiac' => $pred ) ) ); ?>" title="Predchádzajúci mesiac" aria-label="Predchádzajúci mesiac"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15 6l-6 6 6 6"/></svg></a>
            <label class="kt-mesiac-lbl"><span id="kt-mesiac-nazov"></span><input type="month" id="kt-mesiac-inp" value="<?php echo esc_attr( $mesiac ); ?>" aria-label="Vybrať mesiac"></label>
            <a class="kp-btn-ico" href="<?php echo esc_url( KASS_Vylep_Nastroje::url( 'trzby', array( 'mesiac' => $po ) ) ); ?>" title="Nasledujúci mesiac" aria-label="Nasledujúci mesiac"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 6l6 6-6 6"/></svg></a>
        </div>
        <button class="kp-btn-ico" id="kt-tlac" type="button" title="Tlačiť mesačný prehľad (tlačivo)" aria-label="Tlačiť mesačný prehľad"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="6 9 6 2 18 2 18 9"/><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><rect x="6" y="14" width="12" height="8"/></svg></button>
        <?php if ( $sprava ) : ?>
        <button class="kp-btn-ico" id="kt-nast-btn" type="button" title="Nastavenia tlačiva a sadzieb DPH" aria-label="Nastavenia"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.7 1.7 0 0 0 .3 1.8l.1.1a2 2 0 1 1-2.8 2.8l-.1-.1a1.7 1.7 0 0 0-1.8-.3 1.7 1.7 0 0 0-1 1.5V21a2 2 0 1 1-4 0v-.1a1.7 1.7 0 0 0-1.1-1.5 1.7 1.7 0 0 0-1.8.3l-.1.1a2 2 0 1 1-2.8-2.8l.1-.1a1.7 1.7 0 0 0 .3-1.8 1.7 1.7 0 0 0-1.5-1H3a2 2 0 1 1 0-4h.1a1.7 1.7 0 0 0 1.5-1.1 1.7 1.7 0 0 0-.3-1.8l-.1-.1a2 2 0 1 1 2.8-2.8l.1.1a1.7 1.7 0 0 0 1.8.3H9a1.7 1.7 0 0 0 1-1.5V3a2 2 0 1 1 4 0v.1a1.7 1.7 0 0 0 1 1.5 1.7 1.7 0 0 0 1.8-.3l.1-.1a2 2 0 1 1 2.8 2.8l-.1.1a1.7 1.7 0 0 0-.3 1.8V9a1.7 1.7 0 0 0 1.5 1H21a2 2 0 1 1 0 4h-.1a1.7 1.7 0 0 0-1.5 1z"/></svg></button>
        <?php endif;
        $vpravo = ob_get_clean();

        KASS_Vylep_Nastroje::obal_zaciatok( 'trzby', $vpravo );
        ?>
        <div class="kt-wrap">
            <form class="kt-form" id="kt-form" autocomplete="off">
                <input type="hidden" name="id" value="">
                <label class="kt-f kt-f-datum"><span>Dátum</span><input type="date" name="datum" required></label>
                <label class="kt-f kt-f-cislo"><span>Č. uzávierky</span><input type="text" name="cislo" inputmode="numeric"></label>
                <label class="kt-f kt-f-suma"><span>Celkom €</span><input type="text" name="celkom" inputmode="decimal" required placeholder="0,00"></label>
                <label class="kt-f kt-f-suma"><span>z toho kartou €</span><input type="text" name="kartou" inputmode="decimal" placeholder="0,00"></label>
                <label class="kt-f kt-f-suma kt-f-auto"><span>Základ dane €</span><input type="text" name="zaklad" inputmode="decimal" placeholder="dopočíta sa"></label>
                <label class="kt-f kt-f-suma kt-f-auto"><span>DPH <em id="kt-sadzba-lbl"></em> €</span><input type="text" name="dph" inputmode="decimal" placeholder="dopočíta sa"></label>
                <label class="kt-f kt-f-pozn"><span>Poznámka</span><input type="text" name="poznamka"></label>
                <div class="kt-f-akcie">
                    <button type="submit" class="kp-btn-add" id="kt-ulozit">+ Pridať</button>
                    <button type="button" class="kt-btn-zrusit" id="kt-zrusit" hidden>Zrušiť</button>
                </div>
            </form>
            <div class="kt-hlaska" id="kt-hlaska" role="status" aria-live="polite"></div>

            <div class="kt-table-wrap">
                <table class="kt-table">
                    <thead><tr>
                        <th class="kt-c-den">Deň</th>
                        <th class="kt-c-cislo">Č. uzávierky</th>
                        <th class="kt-c-num">Základ dane</th>
                        <th class="kt-c-num">DPH</th>
                        <th class="kt-c-num">Celkom</th>
                        <th class="kt-c-num">z toho kartou</th>
                        <th class="kt-c-pozn">Poznámka</th>
                        <th class="kt-c-akcie"></th>
                    </tr></thead>
                    <tbody id="kt-tbody"></tbody>
                    <tfoot><tr>
                        <td colspan="2" class="kt-spolu-lbl">Spolu</td>
                        <td class="kt-c-num" id="kt-s-zaklad"></td>
                        <td class="kt-c-num" id="kt-s-dph"></td>
                        <td class="kt-c-num" id="kt-s-celkom"></td>
                        <td class="kt-c-num" id="kt-s-kartou"></td>
                        <td colspan="2"></td>
                    </tr></tfoot>
                </table>
            </div>
        </div>

        <?php if ( $sprava ) : ?>
        <div class="kt-modal" id="kt-nast" hidden>
            <form class="kt-modal-box" id="kt-nast-form">
                <h2>Nastavenia tlačiva</h2>
                <div class="kt-nast-grid">
                    <label><span>Organizácia</span><input name="organizacia"></label>
                    <label><span>Adresa</span><input name="adresa"></label>
                    <label><span>IČO</span><input name="ico"></label>
                    <label><span>DIČ</span><input name="dic"></label>
                    <label><span>IČ DPH</span><input name="ic_dph"></label>
                    <label><span>Telefón</span><input name="telefon"></label>
                    <label><span>E-mail</span><input name="email"></label>
                    <label><span>Web</span><input name="web"></label>
                    <label><span>Útvar</span><input name="utvar"></label>
                    <label><span>Nadpis</span><input name="nadpis"></label>
                    <label><span>Vypracoval</span><input name="vypracoval" placeholder="<?php echo esc_attr( $user->display_name ); ?> (prihlásený)"></label>
                </div>
                <label class="kt-nast-sadzby"><span>Sadzby DPH – na každom riadku dátum, od ktorého platí, a sadzba v %</span><textarea name="sadzby" rows="3"></textarea></label>
                <div class="kt-modal-akcie">
                    <button type="button" class="kt-btn-zrusit" id="kt-nast-zavriet">Zavrieť</button>
                    <button type="submit" class="kp-btn-add">Uložiť</button>
                </div>
            </form>
        </div>
        <?php endif; ?>

        <script>window.KASSTrzby = <?php echo wp_json_encode( array(
            'ajax'       => admin_url( 'admin-ajax.php' ),
            'nonce'      => wp_create_nonce( 'kass_trzby' ),
            'mesiac'     => $mesiac,
            'zaznamy'    => self::za_mesiac( $mesiac ),
            'nastavenia' => $nast,
            'pouzivatel' => $user->display_name,
            'logo'       => self::logo_tlac(),
            'mesiacUrl'  => KASS_Vylep_Nastroje::url( 'trzby', array( 'mesiac' => '__M__' ) ),
        ), JSON_HEX_TAG | JSON_HEX_AMP ); ?>;
        <?php echo file_get_contents( KASS_VYLEP_PATH . 'public/js/trzby.js' ); ?>
        </script>
        <?php
        KASS_Vylep_Nastroje::obal_koniec();
    }
}
