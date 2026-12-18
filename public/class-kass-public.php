<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

class KASS_Vylep_Public {

    /** Koľko najnovších riadkov sa vykreslí okamžite (zvyšok sa dopĺňa na pozadí). */
    const RIADKOV_HNED = 30;
    /** Súčty pre riadok Spolu – rovnako ako recalcTotals() v table.js, aby boli vidno hneď pri načítaní */
    private $sums = array( 'vylep' => 0, 'tlac' => 0, 'ine' => 0, 'hot' => 0, 'fak' => 0, 'zad' => 0, 'kar' => 0 );

    public function hooks() {
        add_shortcode( 'kass_plagat', array( $this, 'shortcode' ) );
        add_action( 'wp_enqueue_scripts', array( $this, 'assets' ) );
        add_action( 'init', array( $this, 'handle_login' ) );
        add_action( 'init', array( $this, 'handle_logout' ) );
        add_action( 'wp_ajax_kass_pub_save_vylep',   array( $this, 'ajax_save_vylep' ) );
        add_action( 'wp_ajax_kass_pub_delete_vylep', array( $this, 'ajax_delete_vylep' ) );
        add_action( 'wp_ajax_kass_pub_save_poradie', array( $this, 'ajax_save_poradie' ) );
        add_action( 'wp_ajax_kass_pub_save_org',     array( $this, 'ajax_save_org' ) );
        add_action( 'wp_ajax_kass_pub_get_obsadenost', array( $this, 'ajax_get_obsadenost' ) );
        // Na stránke s tabuľkou výlepov sa horná lišta (menu) WordPressu neukazuje
        add_filter( 'show_admin_bar', array( $this, 'skry_admin_listu' ) );
        // Adresa roka v tvare /plagaty/2026/ (WordPress ju chápe ako „stranu“ stránky)
        add_filter( 'pre_handle_404', array( $this, 'rok_bez_404' ), 10, 2 );
        add_action( 'template_redirect', array( $this, 'presmeruj_stary_rok' ) );
    }

    /** Rok z adresy /plagaty/2026/ (alebo zo starého ?rok=2026); inak 0. */
    private function rok_z_adresy() {
        $page = (int) get_query_var( 'page' );
        if ( $page >= 2000 && $page <= 2100 ) { return $page; }
        $rok = isset( $_GET['rok'] ) ? (int) $_GET['rok'] : 0;
        return ( $rok >= 2000 && $rok <= 2100 ) ? $rok : 0;
    }

    /** Adresa výlepu pre daný rok, napr. https://kasspd.sk/workspace/vylep/2026/ */
    private function rok_url( $rok ) {
        return KASS_Vylep_Nastroje::rok_url( $rok );
    }

    /** /plagaty/2026/ nie je chyba 404 – stránka nemá viac strán, ale číslo je rok. */
    public function rok_bez_404( $skip, $query ) {
        // Pozor: globálna $post tu ešte nie je nastavená, preto sa pozerá priamo do výsledku dopytu
        $post = isset( $query->post ) ? $query->post : null;
        if ( ! $skip && $query->is_singular() && $post instanceof WP_Post && has_shortcode( $post->post_content, 'kass_plagat' ) ) {
            $page = (int) $query->get( 'page' );
            if ( $page >= 2000 && $page <= 2100 ) { return true; }
        }
        return $skip;
    }

    /** Staré odkazy ?rok=2026 presmeruje na /workspace/vylep/2026/. */
    public function presmeruj_stary_rok() {
        if ( isset( $_GET['rok'] ) && get_option( 'permalink_structure' ) && $this->is_plagat_page() && ! get_query_var( 'page' ) ) {
            $rok = (int) $_GET['rok'];
            if ( $rok >= 2000 && $rok <= 2100 ) {
                wp_safe_redirect( $this->rok_url( $rok ), 301 );
                exit;
            }
        }
    }

    public function skry_admin_listu( $show ) {
        return $this->is_plagat_page() ? false : $show;
    }

    private function is_plagat_page() {
        global $post;
        return is_a( $post, 'WP_Post' ) && has_shortcode( $post->post_content, 'kass_plagat' );
    }

    /** Dáta pre JS (KASSPub) — plnia sa v assets(), vypíšu sa v pätičke. */
    private $js_data = null;

    public function assets() {
        if ( ! $this->is_plagat_page() ) { return; }
        wp_enqueue_style( 'flatpickr', 'https://cdn.jsdelivr.net/npm/flatpickr/dist/themes/dark.css', array(), '4.6.13' );
        // CSS a JS pluginu sa vkladajú priamo do HTML stránky (nie ako samostatné
        // súbory) — cache pluginy ich tak nevedia zlúčiť/zdržať a po aktualizácii
        // pluginu je vždy aktuálna verzia.
        add_action( 'wp_head', array( $this, 'print_inline_css' ), 100 );
        if ( is_user_logged_in() && KASS_Vylep_Nastroje::aktualny() !== 'vylep' ) {
            // Iný nástroj ako výlep: vlastné štýly, skripty výlepu (table.js) sa nenačítajú
            add_action( 'wp_head', array( $this, 'print_nastroje_css' ), 101 );
            return;
        }
        if ( is_user_logged_in() ) {
            wp_enqueue_script( 'flatpickr', 'https://cdn.jsdelivr.net/npm/flatpickr', array(), '4.6.13', true );
            wp_enqueue_script( 'jquery' );
            $orgs = KASS_Vylep_DB::get_organizacie();
            $org_list = array();
            foreach ( $orgs as $o ) {
                $org_list[] = array(
                    'id'        => (int) $o->id,
                    'odberatel' => $o->odberatel ?: $o->nazov,
                    'nazov'     => $o->nazov,
                );
            }
            $this->js_data = array(
                'ajax'      => admin_url( 'admin-ajax.php' ),
                'nonce'     => wp_create_nonce( 'kass_pub' ),
                'orgs'      => $org_list,
                'cennik'    => KASS_Vylep_Cennik::get_js_matrix(),
                'faktUrl'   => admin_url( 'admin.php?page=kass-faktura&vylep=' ),
                'tlacCennik' => KASS_Vylep_Cennik::get_tlac_matrix(),
            );
            // Po wp_print_footer_scripts (priorita 20), takže jQuery a flatpickr sú už načítané
            add_action( 'wp_footer', array( $this, 'print_inline_js' ), 100 );
        }
    }

    public function print_inline_css() {
        $css = file_get_contents( KASS_VYLEP_PATH . 'public/css/public.css' );
        echo '<style id="kass-plagat-public-css">' . $css . "</style>\n";
    }

    public function print_nastroje_css() {
        $css = file_get_contents( KASS_VYLEP_PATH . 'public/css/nastroje.css' );
        echo '<style id="kass-nastroje-css">' . $css . "</style>\n";
    }

    public function print_inline_js() {
        if ( $this->js_data === null ) { return; }
        $js   = file_get_contents( KASS_VYLEP_PATH . 'public/js/table.js' );
        $data = wp_json_encode( $this->js_data, JSON_HEX_TAG | JSON_HEX_AMP );
        echo '<script id="kass-plagat-js">window.KASSPub = ' . $data . ";\n" . $js . "\n</script>\n";
    }

    /** Kam presmerovať po prihlásení/odhlásení (pri hooku init ešte nie je známy get_permalink()). */
    private function redirect_back() {
        $back = isset( $_REQUEST['kass_back'] ) ? esc_url_raw( wp_unslash( $_REQUEST['kass_back'] ) ) : '';
        return $back ? $back : home_url( '/' );
    }

    public function handle_login() {
        if ( ! isset( $_POST['kass_login_nonce'] ) || ! wp_verify_nonce( $_POST['kass_login_nonce'], 'kass_login' ) ) { return; }
        $creds = array(
            'user_login'    => sanitize_text_field( $_POST['kass_user'] ?? '' ),
            'user_password' => $_POST['kass_pass'] ?? '',
            'remember'      => ! empty( $_POST['kass_remember'] ),
        );
        $user = wp_signon( $creds, is_ssl() );
        if ( is_wp_error( $user ) ) {
            set_transient( 'kass_login_err_' . md5( $_SERVER['REMOTE_ADDR'] ), 'Nesprávne meno alebo heslo.', 30 );
        }
        nocache_headers();
        wp_safe_redirect( $this->redirect_back() );
        exit;
    }

    public function handle_logout() {
        if ( isset( $_GET['kass_logout'] ) && isset( $_GET['_wpnonce'] ) && wp_verify_nonce( $_GET['_wpnonce'], 'kass_logout' ) ) {
            wp_logout();
            nocache_headers();
            wp_safe_redirect( $this->redirect_back() );
            exit;
        }
    }

    /* ===== AJAX ===== */

    public function ajax_save_vylep() {
        check_ajax_referer( 'kass_pub', 'nonce' );
        if ( ! is_user_logged_in() ) { wp_send_json_error( 'Nie ste prihlásený.' ); }
        $id   = isset( $_POST['id'] ) ? (int) $_POST['id'] : 0;
        $data = array(
            'organizacia_id'    => (int) ( $_POST['organizacia_id'] ?? 0 ),
            'organizacia_nazov' => $_POST['organizacia_nazov'] ?? '',
            'nazov_akcie'       => $_POST['nazov_akcie'] ?? '',
            'platba'            => $_POST['platba'] ?? 'Zadarmo',
            'cennik_typ'        => 'vylep',
            'format'            => $_POST['format'] ?? 'A3',
            'datum_od'          => $_POST['datum_od'] ?? date( 'Y-m-d' ),
            'tyzdne'            => $_POST['tyzdne'] ?? 1,
            'kusy'              => $_POST['kusy'] ?? 0,
            'cennik_cena'       => $_POST['cennik_cena'] ?? 0,
            'tlac'              => $_POST['tlac'] ?? 0,
            'tlac_bez_dph'      => $_POST['tlac_bez_dph'] ?? 0,
            'tlac_riadky'       => $_POST['tlac_riadky'] ?? '',
            'ine'               => $_POST['ine'] ?? 0,
            'poznamka'          => $_POST['poznamka'] ?? '',
        );
        // Plochy a orientácia sa v tabuľke už nezadávajú — pri uložení ostanú v databáze, ako boli
        $new_id = KASS_Vylep_DB::save_vylep( $data, $id );
        $row    = KASS_Vylep_DB::get_vylep( $new_id );
        wp_send_json_success( array( 'id' => $new_id, 'row' => $row ) );
    }

    public function ajax_get_obsadenost() {
        check_ajax_referer( 'kass_pub', 'nonce' );
        if ( ! is_user_logged_in() ) { wp_send_json_error( 'Nie ste prihlásený.' ); }
        wp_send_json_success( KASS_Vylep_Plochy::obsadenost_vsetky() );
    }

    public function ajax_delete_vylep() {
        check_ajax_referer( 'kass_pub', 'nonce' );
        if ( ! is_user_logged_in() ) { wp_send_json_error( 'Nie ste prihlásený.' ); }
        KASS_Vylep_DB::delete_vylep( (int) $_POST['id'] );
        wp_send_json_success();
    }

    public function ajax_save_poradie() {
        check_ajax_referer( 'kass_pub', 'nonce' );
        if ( ! is_user_logged_in() ) { wp_send_json_error( 'Nie ste prihlásený.' ); }
        $ids = isset( $_POST['ids'] ) ? (array) $_POST['ids'] : array();
        wp_send_json_success( array( 'pocet' => KASS_Vylep_DB::save_poradie( $ids ) ) );
    }

    public function ajax_save_org() {
        check_ajax_referer( 'kass_pub', 'nonce' );
        if ( ! is_user_logged_in() ) { wp_send_json_error( 'Nie ste prihlásený.' ); }
        $nazov = sanitize_text_field( $_POST['nazov'] ?? '' );
        if ( ! $nazov ) { wp_send_json_error( 'Chýba názov.' ); }
        $id = KASS_Vylep_DB::save_organizacia( array(
            'nazov' => $nazov, 'ulica' => '', 'mesto' => '',
            'ico' => '', 'dic' => '', 'ic_dph' => '', 'penaz_ustav' => '', 'iban' => '',
        ) );
        wp_send_json_success( array( 'id' => $id, 'nazov' => $nazov ) );
    }

    /* ===== SHORTCODE ===== */

    public function shortcode( $atts ) {
        ob_start();
        if ( is_user_logged_in() ) {
            // Nástroj podľa adresy (/plagaty/trzby/ …); predvolený je výlep plagátov
            $nastroj = KASS_Vylep_Nastroje::objekt( KASS_Vylep_Nastroje::aktualny() );
            if ( $nastroj ) {
                $nastroj->render();
            } else {
                $this->render_tabulka();
            }
        } else {
            $this->render_login();
        }
        return ob_get_clean();
    }

    /* ===== LOGIN ===== */

    private function render_login() {
        $err_key = 'kass_login_err_' . md5( $_SERVER['REMOTE_ADDR'] );
        $chyba   = get_transient( $err_key );
        if ( $chyba ) { delete_transient( $err_key ); }
        ?>
        <div class="kp-login-wrap">
            <div class="kp-login-box">
                <div class="kp-login-logo">
                    <svg width="52" height="52" viewBox="0 0 52 52" fill="none"><rect width="52" height="52" rx="12" fill="#1e3a5f"/><rect x="11" y="14" width="30" height="5" rx="2.5" fill="#fff"/><rect x="11" y="24" width="30" height="5" rx="2.5" fill="#fff"/><rect x="11" y="34" width="20" height="5" rx="2.5" fill="#fff"/></svg>
                </div>
                <h1 class="kp-login-title">KaSS Workspace</h1>
                <p class="kp-login-sub">KaSS Prievidza — interný systém</p>
                <?php if ( $chyba ) : ?><div class="kp-error"><?php echo esc_html( $chyba ); ?></div><?php endif; ?>
                <form method="post" class="kp-login-form">
                    <?php wp_nonce_field( 'kass_login', 'kass_login_nonce' ); ?>
                    <input type="hidden" name="kass_back" value="<?php echo esc_attr( KASS_Vylep_Nastroje::url( KASS_Vylep_Nastroje::aktualny() ) ); ?>">
                    <div class="kp-field"><label>Používateľské meno</label><input type="text" name="kass_user" autocomplete="username" required value="<?php echo esc_attr( $_POST['kass_user'] ?? '' ); ?>"></div>
                    <div class="kp-field"><label>Heslo</label><input type="password" name="kass_pass" autocomplete="current-password" required></div>
                    <div class="kp-field-check"><input type="checkbox" name="kass_remember" id="kp_rem" value="1"><label for="kp_rem">Zapamätať si ma</label></div>
                    <button type="submit" class="kp-btn-login">Prihlásiť sa</button>
                </form>
            </div>
        </div>
        <?php
    }

    /* ===== TABUĽKA ===== */

    private function render_tabulka() {
        $t_start = microtime( true );
        $user    = wp_get_current_user();
        $rok     = $this->rok_z_adresy() ?: (int) date( 'Y' );
        $vylepy  = KASS_Vylep_DB::get_vylepy( array( 'rok' => $rok, 'rucne_poradie' => true ) );
        $tu         = KASS_Vylep_Nastroje::url( 'vylep' );
        $logout_url = wp_nonce_url( add_query_arg( array( 'kass_logout' => '1', 'kass_back' => rawurlencode( $tu ) ), $tu ), 'kass_logout' );

        // Zoznam organizácií pre filter
        $orgs = KASS_Vylep_DB::get_organizacie();
        ?>
        <div class="kp-fullwidth">
        <div class="kp-app" id="kp-app">

            <!-- Sticky horný panel: hlavička + toolbar -->
            <div class="kp-sticky-top">

            <!-- Hlavička -->
            <div class="kp-header">
                <div class="kp-header-left">
                    <?php KASS_Vylep_Nastroje::hlavicka_vlavo( 'vylep' ); /* logo a menu nástrojov */ ?>
                </div>
                <div class="kp-header-right">
                    <span id="kp-status" class="kp-status"></span>
                    <!-- Filtre: po kliknutí na lievik sa ukážu tu, naľavo od neho -->
                    <div class="kp-toolbar kp-skryty" id="kp-toolbar">
                        <div class="kp-toolbar-left">
                            <!-- Filter organizácie -->
                            <div class="kp-filter-wrap">
                                <label class="kp-filter-label">Filtrovať:</label>
                                <select id="kp-filter-org" class="kp-filter-sel">
                                    <option value="">— všetky organizácie —</option>
                                    <?php
                                    // Názvy tak, ako sú napísané v tabuľke (stĺpec Organizácia) za zobrazený rok – nie oficiálne názvy odberateľov
                                    $org_nazvy = array();
                                    foreach ( $vylepy as $v ) {
                                        $nz = trim( (string) ( $v->organizacia_nazov ?? '' ) );
                                        if ( $nz !== '' ) { $org_nazvy[ $nz ] = true; }
                                    }
                                    $org_nazvy = array_keys( $org_nazvy );
                                    if ( class_exists( 'Collator' ) ) { $col = new Collator( 'sk_SK' ); $col->sort( $org_nazvy ); } else { natcasesort( $org_nazvy ); }
                                    foreach ( $org_nazvy as $nz ) : ?>
                                        <option value="<?php echo esc_attr( $nz ); ?>"><?php echo esc_html( $nz ); ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <select id="kp-filter-mes" class="kp-filter-sel" style="min-width:120px;">
                                    <option value="">— všetky mesiace —</option>
                                    <?php
                                    $mesiace = array(
                                        1=>'Január',2=>'Február',3=>'Marec',4=>'Apríl',
                                        5=>'Máj',6=>'Jún',7=>'Júl',8=>'August',
                                        9=>'September',10=>'Október',11=>'November',12=>'December'
                                    );
                                    foreach ( $mesiace as $mn => $mn_nazov ) :
                                    ?>
                                        <option value="<?php echo $mn; ?>"><?php echo esc_html( $mn_nazov ); ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <select id="kp-filter-platba" class="kp-filter-sel" style="min-width:110px;">
                                    <option value="">— všetky platby —</option>
                                    <option value="FA">Faktúra</option>
                                    <option value="Z">Zadarmo</option>
                                    <option value="H">Hotovosť</option>
                                    <option value="K">Karta</option>
                                </select>
                                <button type="button" id="kp-filter-clear" class="kp-btn-clear" style="display:none;">✕ Zrušiť</button>
                            </div>
                        </div>
                    </div>
                    <button class="kp-btn-ico kp-btn-filter" id="kp-btn-filter" type="button" title="Filtre" aria-expanded="false"><svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 5h18l-7 8.5V19l-4 2v-7.5z"/></svg></button>
                    <button id="kp-btn-vylep-list" class="kp-btn-ico" type="button" onclick="kassVylepList()" title="Výlep" aria-label="Výlep"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="3" width="18" height="7" rx="1.5"/><path d="M7 10v2M10 10v2M14 10v2M17 10v2"/><path d="M12 12v2"/><rect x="10.5" y="14" width="3" height="7" rx="1"/></svg></button>
                    <button class="kp-btn-ico" onclick="window.print()" type="button" title="Tlačiť" aria-label="Tlačiť"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="6 9 6 2 18 2 18 9"/><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><rect x="6" y="14" width="12" height="8"/></svg></button>
                    <div style="display:inline-flex;align-items:center;gap:6px;">
                        <div class="kp-rok-wrap">
                            <div class="kp-platba-btn kp-rok-btn" role="button" tabindex="0" title="Vybrať rok"><?php echo (int) $rok; ?></div>
                            <div class="kp-platba-drop kp-rok-drop">
                                <?php for ( $y = (int)date('Y')+1; $y >= 2014; $y-- ) : ?>
                                    <a class="kp-platba-opt kp-rok-opt<?php echo $rok === $y ? ' kp-rok-akt' : ''; ?>" href="<?php echo esc_url( $this->rok_url( $y ) ); ?>"><?php echo $y; ?></a>
                                <?php endfor; ?>
                            </div>
                        </div>
                    </div>
                </div>
            </div>


            <?php
            $thead_row = '<tr>
                <th class="kp-th-edge"></th>
                <th class="kp-th-num">Č.</th>
                <th class="kp-th-platba">Platba</th>
                <th class="kp-th-fmt">Formát</th>
                <th class="kp-th-gap"></th>
                <th class="kp-th-org">Organizácia</th>
                <th class="kp-th-akcia">Názov akcie</th>
                <th class="kp-th-date">Od<span class="kp-th-sep">-</span>Do</th>
                <th class="kp-th-sm">Týždne</th>
                <th class="kp-th-kusy">Kusy</th>
                <th class="kp-th-num2">Cenník</th>
                <th class="kp-th-num2">Výlep</th>
                <th class="kp-th-num2">Tlač</th>
                <th class="kp-th-num2">Iné</th>
                <th class="kp-th-num2">Hotovosť</th>
                <th class="kp-th-num2">Faktúra</th>
                <th class="kp-th-num2">Zadarmo</th>
                <th class="kp-th-num2">Kartou</th>
                <th class="kp-th-act">Akcie</th>
            </tr>';
            ?>
            <!-- Ukotvená hlavička stĺpcov (šírky synchronizuje JS s tabuľkou) -->
            <div class="kp-head-wrap" id="kp-head-wrap">
                <table class="kp-table kp-head-table" id="kp-head-table">
                    <thead><?php echo $thead_row; ?></thead>
                </table>
            </div>

            </div><!-- .kp-sticky-top -->

            <!-- Telo: tabuľka a (cez ňu) schéma plôch -->
            <div class="kp-body">

            <!-- Tabuľka -->
            <div class="kp-table-wrap">
                <table class="kp-table" id="kp-table">
                    <thead class="kp-thead-src"><?php echo $thead_row; ?></thead>
                    <?php $rucne = false; foreach ( $vylepy as $v ) { if ( ! empty( $v->poradie ) ) { $rucne = true; break; } } ?>
                    <tbody id="kp-tbody" data-rucne="<?php echo $rucne ? '1' : '0'; ?>">
                        <?php
                        // Najnovších KP_RIADKOV_HNED riadkov sa vykreslí hneď, staršie ide do <template>
                        // a JS ich dopĺňa po dávkach (vykreslenie stoviek riadkov naraz je pomalé).
                        $celkom  = count( $vylepy );
                        $starsie = max( 0, $celkom - self::RIADKOV_HNED );
                        $i = 1;
                        $older_html = '';
                        foreach ( $vylepy as $idx => $v ) {
                            if ( $idx < $starsie ) { $older_html .= $this->row_html( $v, $i++ ); }
                            else                   { echo $this->row_html( $v, $i++ ); }
                        }
                        ?>
                    </tbody>
                    <tfoot>
                        <tr id="kp-sum-row">
                            <td class="kp-edge"></td>
                            <td colspan="4" class="kp-sum-add"><button class="kp-btn-add" id="kp-add-row" type="button">+ Pridať riadok</button></td>
                            <td colspan="6" class="kp-sum-label">Spolu:</td>
                            <td class="kp-sum" id="kp-sum-vylep"><?php echo esc_html( ( $this->sums['vylep'] > 0 ? number_format( $this->sums['vylep'], 2, ',', '' ) . ' €' : '—' ) ); ?></td>
                            <td class="kp-sum" id="kp-sum-tlac"><?php echo esc_html( ( $this->sums['tlac'] > 0 ? number_format( $this->sums['tlac'], 2, ',', '' ) . ' €' : '—' ) ); ?></td>
                            <td class="kp-sum" id="kp-sum-ine"><?php echo esc_html( ( $this->sums['ine'] > 0 ? number_format( $this->sums['ine'], 2, ',', '' ) . ' €' : '—' ) ); ?></td>
                            <td class="kp-sum" id="kp-sum-hot"><?php echo esc_html( ( $this->sums['hot'] > 0 ? number_format( $this->sums['hot'], 2, ',', '' ) . ' €' : '—' ) ); ?></td>
                            <td class="kp-sum" id="kp-sum-fak"><?php echo esc_html( ( $this->sums['fak'] > 0 ? number_format( $this->sums['fak'], 2, ',', '' ) . ' €' : '—' ) ); ?></td>
                            <td class="kp-sum" id="kp-sum-zad"><?php echo esc_html( ( $this->sums['zad'] > 0 ? number_format( $this->sums['zad'], 2, ',', '' ) . ' €' : '—' ) ); ?></td>
                            <td class="kp-sum" id="kp-sum-kar"><?php echo esc_html( ( $this->sums['kar'] > 0 ? number_format( $this->sums['kar'], 2, ',', '' ) . ' €' : '—' ) ); ?></td>
                            <td></td>
                        </tr>
                    </tfoot>
                </table>
            </div>
            <script>
            /* Hneď po vykreslení tabuľky (ešte pred načítaním skriptov): prázdny prvý stĺpec dostane šírku
               pásu bočného posuvníka vpravo a názvy stĺpcov šírky stĺpcov – nič sa potom neposúva. */
            window.kpEdgeFix = function () {
                var main = document.getElementById('kp-table'), tw = main && main.parentNode;
                if (!tw) { return; }
                var tcs = getComputedStyle(tw);
                var gut = Math.max(0, tw.offsetWidth - tw.clientWidth - parseFloat(tcs.borderLeftWidth) - parseFloat(tcs.borderRightWidth));
                // v CSS je 15 px (bežný posuvník) – mení sa len pri inom posuvníku, takže sa zvyčajne nič nepohne
                if (Math.abs(gut - 15) > 0.5) { document.documentElement.style.setProperty('--kp-gut', gut + 'px'); }
            };
            (function () {
                window.kpEdgeFix();
                var main = document.getElementById('kp-table'), head = document.getElementById('kp-head-table');
                if (!main || !head) { return; }
                var src = main.querySelectorAll('thead th'), dst = head.querySelectorAll('thead th');
                head.style.width = main.offsetWidth + 'px';
                for (var i = 0; i < src.length && i < dst.length; i++) {
                    var w = src[i].offsetWidth + 'px';
                    dst[i].style.width = w; dst[i].style.minWidth = w; dst[i].style.maxWidth = w;
                }
            })();
            </script>

            </div><!-- .kp-body -->

            <?php printf( "<!-- kass-vylep: %d riadkov, generovanie tabuľky %d ms, %d kB HTML -->\n", $celkom, round( ( microtime( true ) - $t_start ) * 1000 ), round( strlen( $older_html ) / 1024 ) ); ?>
            <?php if ( $older_html !== '' ) : ?>
            <template id="kp-older-rows"><?php echo $older_html; ?></template>
            <?php endif; ?>

        </div><!-- .kp-app -->
        </div><!-- .kp-fullwidth -->

        <script>
        function kassVylepList() {
            var rows = document.querySelectorAll('#kp-tbody .kp-row');
            var today = new Date();
            var dow = today.getDay();
            var diffToTue = (dow >= 2) ? (dow - 2) : (dow + 5);
            var thisTue = new Date(today);
            thisTue.setDate(today.getDate() - diffToTue);
            var thisTueStr = thisTue.toISOString().slice(0,10);

            var neprelepit = [], prelepit = [];

            rows.forEach(function(tr) {
                if (tr.style.display === 'none') return;
                var doEl = tr.querySelector('.kp-do');
                var doVal = doEl ? doEl.value : '';
                var platbaEl = tr.querySelector('.kp-platba-hidden');
                var platba = platbaEl ? platbaEl.value : '';
                var fmtEl = tr.querySelector('.kp-format');
                var fmt = fmtEl ? fmtEl.value : '';
                var orgEl = tr.querySelector('.kp-ac-input');
                var org = orgEl ? orgEl.value : (tr.getAttribute('data-org') || '');
                var akciaEl = tr.querySelector('.kp-akcia');
                var akcia = akciaEl ? akciaEl.value : '';
                var odEl = tr.querySelector('.kp-od');
                var od = odEl ? odEl.value : '';
                if (!doVal) return;
                var platbaSkr = ({'Hotovosť':'H','Faktúra':'FA','Karta':'K','Zadarmo':'Z'})[platba] || platba;
                var isPaid = (platbaSkr === 'H' || platbaSkr === 'FA' || platbaSkr === 'K');
                var item = { fmt: fmt, org: org, akcia: akcia, od: od, do: doVal };
                if (doVal === thisTueStr && isPaid) prelepit.push(item);
                else if (doVal > thisTueStr && od !== thisTueStr) neprelepit.push(item);
            });

            function fd(iso) { if (!iso) return ''; var p=iso.split('-'); return p[2]+'.'+p[1]+'.'; }
            function tbl(items) {
                if (!items.length) return '<tr><td colspan="3" style="padding:8px 10px;color:#aaa;font-style:italic;font-size:9pt;">žiadne položky</td></tr>';
                var groups={}, order=[];
                items.forEach(function(r){ var k=r.org||'—'; if(!groups[k]){groups[k]=[];order.push(k);} groups[k].push(r); });
                var out='';
                order.forEach(function(org){
                    var gi=groups[org];
                    gi.forEach(function(r,i){
                        out+='<tr style="border-bottom:1px solid #e8e8e8;">'
                            +(i===0?'<td rowspan="'+gi.length+'" style="padding:6px 10px;font-weight:800;vertical-align:top;border-right:2px solid #ddd;min-width:110px;">'+org+'</td>':'')
                            +'<td style="padding:6px 10px;">'+(r.akcia||'—')+'</td>'
                            +'<td style="padding:6px 10px;font-weight:700;text-align:center;width:40px;">'+r.fmt+'</td></tr>';
                    });
                    out+='<tr><td colspan="3" style="height:4px;background:#f5f5f5;"></td></tr>';
                });
                return out;
            }
            var ds = today.toLocaleDateString('sk',{day:'numeric',month:'long',year:'numeric'});
            var html = '<!DOCTYPE html><html><head><meta charset="utf-8"><style>'
                +'body{font-family:Arial,Helvetica,sans-serif;font-size:10pt;color:#111;margin:0;padding:16px;background:#2a2a2a;}'
                +'.a4{background:#fff;padding:12mm 14mm;max-width:210mm;margin:0 auto;box-shadow:0 4px 24px rgba(0,0,0,.4);border-radius:3px;}'
                +'h1{font-size:15pt;margin:0 0 3px;font-weight:900;}'
                +'.sub{font-size:9pt;color:#666;margin-bottom:14px;}'
                +'h2{font-size:10.5pt;margin:18px 0 6px;padding:5px 10px;border-radius:5px;font-weight:800;}'
                +'.nep{background:#fdecea;color:#b71c1c;}.pre{background:#e8f5e9;color:#1b5e20;}'
                +'table{width:100%;border-collapse:collapse;}th{text-align:left;padding:5px 10px;font-size:9pt;background:#f0f0f0;border-bottom:2px solid #ccc;}'
                +'@media print{body{padding:0;background:#fff;}.a4{box-shadow:none;padding:0;}@page{size:A4 portrait;margin:10mm;}}'
                +'</style></head><body><div class="a4">'
                +'<h1>Výlep plagátov</h1><div class="sub">KaSS Prievidza · '+ds+' · týždeň od '+fd(thisTueStr)+'</div>'
                +'<h2 class="nep">🔴 NEPRELEPIŤ <span style="font-size:9pt;font-weight:400;">('+neprelepit.length+' položiek)</span></h2>'
                +'<table><thead><tr><th>Organizácia</th><th>Názov akcie</th><th>Fmt</th></tr></thead><tbody>'+tbl(neprelepit)+'</tbody></table>'
                +'<h2 class="pre">🟢 PRELEPIŤ <span style="font-size:9pt;font-weight:400;">('+prelepit.length+' položiek)</span></h2>'
                +'<table><thead><tr><th>Organizácia</th><th>Názov akcie</th><th>Fmt</th></tr></thead><tbody>'+tbl(prelepit)+'</tbody></table>'
                +'</div></body></html>';

            var modal = document.getElementById('kp-vylep-list-modal');
            var ifr = document.getElementById('kp-vylep-list-iframe');
            ifr.src = 'about:blank';
            setTimeout(function(){
                ifr.contentDocument.open();
                ifr.contentDocument.write(html);
                ifr.contentDocument.close();
            }, 60);
            modal.classList.add('open');
            document.body.style.overflow = 'hidden';

            document.getElementById('kp-vylep-list-close').onclick = function(){
                modal.classList.remove('open');
                document.body.style.overflow = '';
            };
            document.getElementById('kp-vylep-list-print').onclick = function(){
                ifr.contentWindow.focus();
                ifr.contentWindow.print();
            };
            modal.onclick = function(e){ if(e.target===modal){ modal.classList.remove('open'); document.body.style.overflow=''; } };
        }
        </script>

        <!-- Výlep zoznam modal -->
        <div class="kp-modal-overlay" id="kp-vylep-list-modal">
            <div class="kp-modal-box" style="max-width:760px;">
                <div class="kp-modal-bar" style="justify-content:space-between;padding:8px 14px;">
                    <span style="color:#fff;font-size:13px;font-weight:600;">📋 Výlep — zoznam</span>
                    <div style="display:flex;gap:8px;">
                        <button id="kp-vylep-list-print" style="background:#2563eb;color:#fff;border:none;padding:6px 14px;border-radius:6px;cursor:pointer;font-size:13px;font-weight:600;">🖨 Tlačiť</button>
                        <button id="kp-vylep-list-close" class="kp-modal-close">✕</button>
                    </div>
                </div>
                <iframe id="kp-vylep-list-iframe" style="flex:1;border:none;width:100%;background:#2a2a2a;" src="about:blank"></iframe>
            </div>
        </div>

        <!-- Tlač modal -->
        <div class="kp-tlac-modal" id="kp-tlac-modal">
            <div class="kp-tlac-box">
                <h3>🖨 Tlač plagátu</h3>
                <div id="kp-tlac-lines"></div>
                <button class="kp-tlac-add-line" id="kp-tlac-add-line">+ Pridať ďalší formát</button>
                <div class="kp-tlac-result">
                    <span class="kp-tlac-result-lbl">Cena spolu (s DPH):</span>
                    <span class="kp-tlac-result-val" id="kp-tlac-cena">—</span>
                </div>
                <div class="kp-tlac-btns">
                    <button class="kp-tlac-clear" id="kp-tlac-clear">🗑 Vymazať</button>
                    <button class="kp-tlac-cancel" id="kp-tlac-cancel">Zrušiť</button>
                    <button class="kp-tlac-confirm" id="kp-tlac-ok">Potvrdiť</button>
                </div>
            </div>
        </div>

        <!-- Faktura modal -->
        <div class="kp-modal-overlay" id="kp-fakt-modal">
            <div class="kp-modal-box">
                <iframe class="kp-modal-iframe" id="kp-fakt-iframe" src="about:blank"></iframe>
            </div>
        </div>

        <?php
    }

    /** HTML jedného riadku. */
    public function row_html( $v, $i ) {
        $id        = (int) $v->id;
        $org_id    = (int) ( $v->organizacia_id ?? 0 );
        $org_nazov = esc_attr( $v->organizacia_nazov ?? '' );
        $akcia     = esc_attr( $v->nazov_akcie ?? '' );
        $datum_od  = esc_attr( $v->datum_od ?? '' );
        $datum_do  = esc_attr( $v->datum_do ?? '' );
        $tyzdne    = (int) ( $v->tyzdne ?? 1 );
        $kusy      = (int) ( $v->kusy ?? 0 );
        $cena      = (float) ( $v->cennik_cena ?? 0 );
        $vylep_s   = (float) ( $v->vylep_suma ?? 0 );
        $tlac      = (float) ( $v->tlac ?? 0 );
        $tlac_bez  = (float) ( $v->tlac_bez_dph ?? 0 );
        $tlac_riad = esc_attr( (string) ( $v->tlac_riadky ?? '' ) );
        $ine       = (float) ( $v->ine ?? 0 );
        $poznamka  = esc_attr( $v->poznamka ?? '' );
        $platba    = $v->platba ?? 'Zadarmo';

        $spolu = $vylep_s + $tlac + $ine;
        $hot   = $platba === 'Hotovosť' ? $spolu : 0;
        $fak   = $platba === 'Faktúra'  ? $spolu : 0;
        $zad   = $platba === 'Zadarmo'  ? $spolu : 0;
        $kar   = $platba === 'Karta'    ? $spolu : 0;

        $platba_skr = array( 'Faktúra' => 'FA', 'Zadarmo' => 'Z', 'Hotovosť' => 'H', 'Karta' => 'K' );
        $platba_label = isset( $platba_skr[ $platba ] ) ? $platba_skr[ $platba ] : 'Z';
        $current_fmt = $v->format ?? 'A3';

        $f2 = function( $n ) { return $n > 0 ? number_format( $n, 2, ',', '' ) . ' €' : '—'; };

        // Zobrazenie hneď od servera rovnaké, ako ho po načítaní prepočíta table.js (recalcRowVal):
        // cenník s DPH podľa formátu a týždňov, sumy z neho – aby čísla pri načítaní neposkočili.
        // Len na zobrazenie; uložené hodnoty (cennik_cena, vylep_suma) sa nemenia.
        static $mx = null;
        if ( $mx === null ) { $m = KASS_Vylep_Cennik::get_js_matrix(); $mx = isset( $m['vylep'] ) ? $m['vylep'] : array(); }
        $d_cena = 0; $d_vylep = 0;
        if ( $tyzdne >= 1 && isset( $mx[ $current_fmt ] ) ) {
            for ( $t_left = $tyzdne; $t_left > 0; $t_left -= 5 ) {
                $t = min( 5, $t_left );
                $d_cena += isset( $mx[ $current_fmt ][ $t ]['s'] ) ? (float) $mx[ $current_fmt ][ $t ]['s'] : 0;
            }
            $d_vylep = $d_cena * $kusy;
        }
        $d_spolu = $d_vylep + $tlac + $ine;
        // Súčty (table.js berie pri 0 týždňoch 1 týždeň)
        $s_cena = 0;
        if ( isset( $mx[ $current_fmt ] ) ) {
            for ( $t_left = max( 1, $tyzdne ); $t_left > 0; $t_left -= 5 ) {
                $t = min( 5, $t_left );
                $s_cena += isset( $mx[ $current_fmt ][ $t ]['s'] ) ? (float) $mx[ $current_fmt ][ $t ]['s'] : 0;
            }
        }
        $s_spolu = $s_cena * $kusy + $tlac + $ine;
        $this->sums['vylep'] += $s_cena * $kusy; $this->sums['tlac'] += $tlac; $this->sums['ine'] += $ine;
        $s_key = $platba === 'Hotovosť' ? 'hot' : ( $platba === 'Faktúra' ? 'fak' : ( $platba === 'Karta' ? 'kar' : 'zad' ) );
        $this->sums[ $s_key ] += $s_spolu;
        $pr = function( $txt ) { return $txt === '—' ? ' kp-prazdne' : ''; };
        $d_tyz   = $tyzdne >= 1;
        $d_sum   = function( $p ) use ( $platba, $d_spolu, $f2, $d_tyz ) { return $d_tyz ? $f2( $platba === $p ? $d_spolu : 0 ) : '—'; };
        $d_date  = function( $iso ) {
            $p = explode( '-', (string) $iso );
            return count( $p ) >= 3 ? '<span class="kp-date-txt %s">' . esc_html( $p[2] . '.' . $p[1] . '.' ) . '</span>' : '<span class="kp-date-txt kp-date-empty %s">&#128197;</span>';
        };
        $d_od = sprintf( $d_date( $datum_od ), 'kp-od-txt' );
        $d_do = sprintf( $d_date( $datum_do ), 'kp-do-txt' );
        $fakt_url = admin_url( 'admin.php?page=kass-faktura&vylep=' . $id );
        $fa_txt   = ! empty( $v->fa_vytlacena ) ? KASS_Vylep_DB::fa_text( $v->fa_vytlacena ) : '';
        $fa_cls   = $fa_txt ? ' kp-fa-ok' : '';
        $fa_title = esc_attr( $fa_txt ? $fa_txt : 'Podklad k faktúre' );

        $mes_od = $datum_od ? (int) date('n', strtotime($datum_od)) : 0;
        $html = "
<tr data-id=\"$id\" data-org=\"$org_nazov\" data-mes=\"$mes_od\" class=\"kp-row\">
  <td class=\"kp-edge\"></td>
  <td class=\"kp-num\"><span class=\"kp-num-edit\" contenteditable=\"true\">$i</span>.</td>
  <td>
    <div class=\"kp-platba-wrap\">
      <div class=\"kp-platba-btn\" data-val=\"$platba_label\" data-full=\"$platba\">$platba_label</div>
      <input type=\"hidden\" class=\"kp-platba-hidden\" name=\"platba\" value=\"$platba\">
      <div class=\"kp-platba-drop\"></div>
    </div>
  </td>
  <td>
    <div class=\"kp-fmt-cell\">
      <div class=\"kp-fmt-wrap\">
        <div class=\"kp-fmt-btn\">$current_fmt</div>
        <input type=\"hidden\" class=\"kp-format\" name=\"format\" value=\"$current_fmt\">
        <div class=\"kp-fmt-drop\"></div>
      </div>
    </div>
  </td>
  <td class=\"kp-gap\"></td>
  <td class=\"kp-org-cell\">
    <div class=\"kp-ac-wrap\">
      <input type=\"text\" class=\"kp-inp kp-ac-input\" placeholder=\"Začni písať…\" value=\"$org_nazov\" autocomplete=\"off\">
      <input type=\"hidden\" class=\"kp-ac-id\" name=\"organizacia_id\" value=\"$org_id\">
      <input type=\"hidden\" class=\"kp-ac-nazov\" name=\"organizacia_nazov\" value=\"$org_nazov\">
      <div class=\"kp-ac-drop\" style=\"display:none;\"></div>
    </div>
  </td>
  <td><input type=\"text\" class=\"kp-inp kp-akcia\" name=\"nazov_akcie\" value=\"$akcia\" placeholder=\"Názov akcie\"></td>
  <td class=\"kp-date-cell\"><span class=\"kp-date-part\">$d_od<input type=\"date\" class=\"kp-date-real kp-od\" name=\"datum_od\" value=\"$datum_od\"></span><span class=\"kp-date-sep\">-</span><span class=\"kp-date-part\">$d_do<input type=\"date\" class=\"kp-date-real kp-do\" name=\"datum_do\" value=\"$datum_do\"></span></td>
  <td class=\"kp-tyz-cell\"><label class=\"kp-tyz-wrap\"><input type=\"number\" class=\"kp-inp kp-tyzdne\" name=\"tyzdne\" value=\"$tyzdne\" min=\"1\" max=\"20\"><span class=\"kp-tyz-t\">T</span></label></td>
  <td><input type=\"number\" class=\"kp-inp kp-kusy\" name=\"kusy\" value=\"" . ( $kusy > 0 ? $kusy : '' ) . "\" placeholder=\"ks\" min=\"0\" max=\"999\"></td>
  <td class=\"kp-calc\"><span class=\"kp-cena-val" . $pr( $v_cena = ( $d_cena > 0 ? number_format( $d_cena, 2, ',', '' ) . ' €' : '—' ) ) . "\">" . $v_cena . "</span><input type=\"hidden\" class=\"kp-cena\" name=\"cennik_cena\" value=\"$cena\"></td>
  <td class=\"kp-calc kp-bold\"><span class=\"kp-vylep-val" . $pr( $v_vylep = ( $d_tyz ? $f2( $d_vylep ) : '—' ) ) . "\">" . $v_vylep . "</span></td>
  <td><input type=\"text\" class=\"kp-inp kp-tlac\" name=\"tlac\" value=\"" . ( $tlac > 0 ? number_format( $tlac, 2, ',', ' ' ) . ' €' : '' ) . "\" placeholder=\"0\"><input type=\"hidden\" class=\"kp-tlac-bez\" value=\"$tlac_bez\"><input type=\"hidden\" class=\"kp-tlac-riadky\" value=\"$tlac_riad\"></td>
  <td><input type=\"text\" class=\"kp-inp kp-ine\" name=\"ine\" value=\"" . ( $ine > 0 ? number_format( $ine, 2, ',', ' ' ) . ' €' : '' ) . "\" placeholder=\"0\"></td>
  <td class=\"kp-calc\"><span class=\"kp-hot-val" . $pr( $v_hot = $d_sum( 'Hotovosť' ) ) . "\">" . $v_hot . "</span></td>
  <td class=\"kp-calc\"><span class=\"kp-fak-val" . $pr( $v_fak = $d_sum( 'Faktúra' ) ) . "\">" . $v_fak . "</span></td>
  <td class=\"kp-calc\"><span class=\"kp-zad-val" . $pr( $v_zad = $d_sum( 'Zadarmo' ) ) . "\">" . $v_zad . "</span></td>
  <td class=\"kp-calc\"><span class=\"kp-kar-val" . $pr( $v_kar = $d_sum( 'Karta' ) ) . "\">" . $v_kar . "</span></td>
  <td class=\"kp-actions\">
    <button type=\"button\" class=\"kp-btn-save\" title=\"Uložiť\"><svg width=\"16\" height=\"16\" viewBox=\"0 0 24 24\" fill=\"none\" stroke=\"currentColor\" stroke-width=\"2\" stroke-linecap=\"round\" stroke-linejoin=\"round\" aria-hidden=\"true\"><path d=\"M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z\"/><polyline points=\"17 21 17 13 7 13 7 21\"/><polyline points=\"7 3 7 8 15 8\"/></svg></button>
    <a href=\"" . esc_url( $fakt_url ) . "\" target=\"_blank\" class=\"kp-btn-fakt$fa_cls\" title=\"$fa_title\"><svg width=\"16\" height=\"16\" viewBox=\"0 0 24 24\" fill=\"none\" stroke=\"currentColor\" stroke-width=\"2\" stroke-linecap=\"round\" stroke-linejoin=\"round\" aria-hidden=\"true\"><polyline points=\"6 9 6 2 18 2 18 9\"/><path d=\"M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2\"/><rect x=\"6\" y=\"14\" width=\"12\" height=\"8\"/></svg></a>
    <button type=\"button\" class=\"kp-btn-del\" title=\"Zmazať\"><svg width=\"16\" height=\"16\" viewBox=\"0 0 24 24\" fill=\"none\" stroke=\"currentColor\" stroke-width=\"2\" stroke-linecap=\"round\" stroke-linejoin=\"round\" aria-hidden=\"true\"><polyline points=\"3 6 5 6 21 6\"/><path d=\"M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6\"/><path d=\"M10 11v6\"/><path d=\"M14 11v6\"/><path d=\"M9 6V4a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v2\"/></svg></button>
  </td>
</tr>";
        // Kompaktné HTML: bez odsadenia a zalomení medzi značkami (stovky riadkov = menší prenos a rýchlejšie parsovanie)
        return preg_replace( '/>\s+</', '><', trim( $html ) );
    }
}
