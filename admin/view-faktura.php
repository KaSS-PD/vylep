<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

$organizacie = KASS_Vylep_DB::get_organizacie();
$predvybrany_org = 0;
$polozky_init = array();
if ( isset( $_GET['vylep'] ) ) {
    $vy = KASS_Vylep_DB::get_vylep( (int) $_GET['vylep'] );
    if ( $vy ) {
        $predvybrany_org = (int) $vy->organizacia_id;
        // Ak nie je ID, skús nájsť org podľa mena
        if ( ! $predvybrany_org && ! empty( $vy->organizacia_nazov ) ) {
            foreach ( $organizacie as $o ) {
                if ( $o->nazov === $vy->organizacia_nazov || $o->odberatel === $vy->organizacia_nazov ) {
                    $predvybrany_org = (int) $o->id;
                    break;
                }
            }
        }
        $polozky_init[] = $vy;
    }
}
$org_js = array();
foreach ( $organizacie as $o ) {
    $org_js[ $o->id ] = array(
        'nazov' => $o->nazov, 'ulica' => $o->ulica, 'mesto' => $o->mesto,
        'ico' => $o->ico, 'dic' => $o->dic, 'icdph' => $o->ic_dph,
        'penaz' => $o->penaz_ustav, 'iban' => $o->iban,
    );
}
$cennik_js = KASS_Vylep_Cennik::get_js_matrix();

// Položky pre podklad k fakturácii: výlep + prípadná samostatná položka Tlač
function kass_fakt_polozky( $v ) {
    $out = array();
    $out[] = array(
        'vid'       => (int) $v->id,
        'popis'     => $v->nazov_akcie,
        'fmt'       => $v->format,
        'oi'        => max( 0, (int) $v->tyzdne - 1 ),
        'kusy'      => (int) $v->kusy,
        'cena'      => (float) $v->cennik_cena,
        'od'        => $v->datum_od,
        'do'        => $v->datum_do,
        'org_nazov' => $v->organizacia_nazov,
    );
    $tlac_bez = (float) ( $v->tlac_bez_dph ?? 0 );
    if ( $tlac_bez <= 0 && (float) ( $v->tlac ?? 0 ) > 0 ) {
        // Staršie záznamy uložené pred zavedením tlac_bez_dph — dopočítaj z ceny s DPH.
        $tlac_bez = round( (float) $v->tlac / KASS_Vylep_Cennik::DPH, 4 );
    }
    if ( $tlac_bez > 0 ) {
        $tlac_base = array(
            'vid'       => (int) $v->id,
            'popis'     => 'Tlač – ' . $v->nazov_akcie,
            'oi'        => 0,
            'od'        => $v->datum_od,
            'do'        => $v->datum_do,
            'org_nazov' => $v->organizacia_nazov,
            'manual'    => true,  // cena je z tlačovej kalkulačky — neprepočítavať z cenníka výlepu
            'hasPeriod' => false, // tlač nemá obdobie výlepu
        );
        // Počet kusov tlače z uložených riadkov tlačovej kalkulačky (formát, typ, kusy)
        $riadky = KASS_Vylep_DB::tlac_riadky( $v );
        $matica = $riadky ? KASS_Vylep_Cennik::get_tlac_matrix() : array();
        $typy   = array( 'cb' => 'ČB', 'cb2' => 'ČB obojstranne', 'far' => 'farebne' );
        $tlac_out = array();
        foreach ( $riadky as $ln ) {
            $bez = (float) ( $matica[ $ln['fmt'] ][ $ln['typ'] ]['bez'] ?? 0 );
            if ( $bez <= 0 ) { $tlac_out = array(); break; } // chýba cena v cenníku → náhradný spôsob nižšie
            $tlac_out[] = array_merge( $tlac_base, array(
                'popis' => $tlac_base['popis'] . ( count( $riadky ) > 1 ? ' (' . $ln['fmt'] . ' ' . $typy[ $ln['typ'] ] . ')' : '' ),
                'fmt'   => $ln['fmt'],
                'kusy'  => (int) $ln['ks'],
                'cena'  => $bez,
            ) );
        }
        if ( ! $tlac_out && (float) ( $v->tlac ?? 0 ) > 0 ) {
            // Staršie záznamy bez uložených riadkov: ak cena tlače presne zodpovedá kusom
            // farebnej tlače vo formáte výlepu, použi tie kusy (napr. 35,00 € = 25 × A3 farebne).
            $fmt  = $v->format === 'A4' ? 'A4' : 'A3';
            $rate = KASS_Vylep_Cennik::get_tlac_matrix()[ $fmt ]['far'] ?? null;
            if ( $rate && (float) $rate['s'] > 0 && (float) $rate['bez'] > 0 ) {
                $ks = (int) round( (float) $v->tlac / (float) $rate['s'] );
                if ( $ks >= 1 && abs( $ks * (float) $rate['s'] - (float) $v->tlac ) < 0.005 ) {
                    $tlac_out[] = array_merge( $tlac_base, array( 'fmt' => $fmt, 'kusy' => $ks, 'cena' => (float) $rate['bez'] ) );
                }
            }
        }
        if ( ! $tlac_out ) {
            // Inak jedna položka za cenu tlače, kusy ako výlep
            $tlac_kusy = max( 1, (int) $v->kusy );
            $tlac_out[] = array_merge( $tlac_base, array(
                'fmt'  => $v->format,
                'kusy' => $tlac_kusy,
                'cena' => round( $tlac_bez / $tlac_kusy, 4 ),
            ) );
        }
        $out = array_merge( $out, $tlac_out );
    }
    return $out;
}

$polozky_js = array();
foreach ( $polozky_init as $v ) {
    $polozky_js = array_merge( $polozky_js, kass_fakt_polozky( $v ) );
}

// Zoznam výlepov na ručné pridanie podľa čísla riadku (číslovanie rovnaké ako v tabuľke: podľa roka, od 1)
$zoznam_js = array();
$roky = array();
foreach ( KASS_Vylep_DB::get_vylepy() as $v ) {
    $rok = (int) substr( (string) $v->datum_od, 0, 4 );
    if ( $rok < 1 ) { continue; } // výlep bez dátumu – žiadny „rok 0“ vo výbere
    if ( ! isset( $zoznam_js[ $rok ] ) ) { $zoznam_js[ $rok ] = array(); }
    $zoznam_js[ $rok ][] = array(
        'id'    => (int) $v->id,
        'org'   => (string) $v->organizacia_nazov,
        'akcia' => (string) $v->nazov_akcie,
        'od'    => (string) $v->datum_od,
        'p'     => kass_fakt_polozky( $v ),
    );
}
krsort( $zoznam_js );
$rok_init = date( 'Y' );
if ( ! empty( $polozky_init ) ) { $rok_init = substr( (string) $polozky_init[0]->datum_od, 0, 4 ); }
if ( ! isset( $zoznam_js[ (int) $rok_init ] ) && $zoznam_js ) { $rok_init = (string) array_key_first( $zoznam_js ); }
?>
<div class="wrap kass-wrap kass-faktura-wrap">
<h1 class="kass-noprint" style="<?php echo ! empty( $_GET['embed'] ) ? 'display:none;' : ''; ?>">Podklad k fakturácii</h1>

<div class="kass-fakt-toolbar kass-noprint">
<div class="fakt-tb-rows">
<div class="fakt-tb-row">
        <!-- Výber odberateľa sa neukazuje (od 1.10.58) – odberateľ sa doplní sám podľa výlepu -->
        <select id="fakt-org" title="Odberateľ" aria-label="Odberateľ" style="display:none;">
            <option value="0">— vyber odberateľa —</option>
            <?php foreach ( $organizacie as $o ) : ?>
                <option value="<?php echo (int) $o->id; ?>" <?php selected( $predvybrany_org === (int) $o->id ); ?>><?php echo esc_html( $o->nazov ); ?></option>
            <?php endforeach; ?>
        </select>
    <span class="fakt-zaznam">
            <select id="fakt-rok" title="Rok výlepu v tabuľke" aria-label="Rok výlepu v tabuľke">
                <?php foreach ( array_keys( $zoznam_js ) as $r ) : ?>
                    <option value="<?php echo (int) $r; ?>" <?php selected( (int) $rok_init, (int) $r ); ?>><?php echo (int) $r; ?></option>
                <?php endforeach; ?>
            </select>
            <span class="fakt-cislo-wrap">
                <input type="text" inputmode="numeric" autocomplete="off" id="fakt-cislo" style="width:120px;" placeholder="Číslo zápisu" aria-label="Číslo zápisu">
                <div class="fakt-cislo-drop" id="fakt-cisla" style="display:none;"></div>
            </span>
        <button type="button" class="button" id="fakt-pridat-cislo" style="display:none;" title="S číslom riadku pridá ten výlep, bez čísla prázdnu položku">+ Pridať</button>
        <span id="fakt-cislo-info" class="description"></span>
    </span>
</div>
</div>
    <div class="fakt-tb-akcie">
        <button type="button" class="fakt-tlac-btn" onclick="window.print()" title="Tlačiť / uložiť PDF" aria-label="Tlačiť / uložiť PDF"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="6 9 6 2 18 2 18 9"/><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><rect x="6" y="14" width="12" height="8"/></svg></button>
        <?php if ( ! empty( $_GET['embed'] ) ) : ?>
        <button type="button" class="fakt-zavriet-btn" id="fakt-zavriet" title="Zavrieť" aria-label="Zavrieť"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" aria-hidden="true"><line x1="6" y1="6" x2="18" y2="18"/><line x1="18" y1="6" x2="6" y2="18"/></svg></button>
        <?php endif; ?>
    </div>
</div>

<div class="kass-a4 fa4" id="fakt-doc">

    <div class="fa4-title">PODKLAD K FAKTURÁCII</div>

    <!-- DODÁVATEĽ + ODBERATEĽ -->
    <table class="fa4-hlavicka">
        <!-- Dodávateľ -->
        <tr>
            <td class="fa4-col-l fa4-sect-lbl">Dodávateľ:</td>
            <td class="fa4-col-r fa4-ico-blok" rowspan="2" style="vertical-align:top; padding-top:3px;">
                <table><tbody>
                    <tr><td class="ico-lbl"><b>IČO:</b></td><td>516988</td></tr>
                    <tr><td class="ico-lbl"><b>DIČ:</b></td><td>2021160317</td></tr>
                    <tr><td class="ico-lbl"><b>IČ DPH:</b></td><td>SK 2021160317</td></tr>
                    <tr><td class="ico-lbl"><b>Peňaž. úst:</b></td><td>VÚB Prievidza</td></tr>
                    <tr><td class="ico-lbl"><b>Č. účtu:</b></td><td>4430-382/0200</td></tr>
                    <tr><td class="ico-lbl"><b>IBAN:</b></td><td>SK13 0200 0000 0000 0443 0382</td></tr>
                </tbody></table>
            </td>
        </tr>
        <tr>
            <td class="fa4-col-l fa4-addr">
                Kultúrne a spoločenské stredisko v Prievidzi<br>
                príspevková organizácia mesta<br>
                Ul. F. Madvu 11<br>
                971 01&nbsp; Prievidza
            </td>
        </tr>
        <!-- Odberateľ -->
        <tr class="fa4-divider">
            <td class="fa4-col-l fa4-sect-lbl">Odberateľ:</td>
            <td class="fa4-col-r fa4-ico-blok" rowspan="2" style="vertical-align:top; padding-top:3px;">
                <table><tbody>
                    <tr><td class="ico-lbl"><b>IČO:</b></td><td><input class="fai" id="f-ico"></td></tr>
                    <tr><td class="ico-lbl"><b>DIČ:</b></td><td><input class="fai" id="f-dic"></td></tr>
                    <tr><td class="ico-lbl"><b>IČ DPH:</b></td><td><input class="fai" id="f-icdph"></td></tr>
                    <tr><td class="ico-lbl"><b>Peňaž. úst:</b></td><td><input class="fai" id="f-penaz"></td></tr>
                    <tr><td class="ico-lbl"><b>IBAN:</b></td><td><input class="fai fai-last" id="f-iban"></td></tr>
                </tbody></table>
            </td>
        </tr>
        <tr>
            <td class="fa4-col-l fa4-addr">
                <div><input class="fai fai-bold" id="f-nazov" placeholder="Názov organizácie"></div>
                <div><input class="fai" id="f-ulica" placeholder="Ulica a číslo"></div>
                <div><input class="fai fai-last" id="f-mesto" placeholder="PSČ a mesto"></div>
            </td>
        </tr>
    </table>

    <!-- OBJEDNÁVKA / ZMLUVA -->
    <table class="fa4-obj">
        <tr>
            <td class="fa4-obj-l">
                <div style="line-height:1.35;"><b>Objednávka č.:</b> <span class="fa4-line" contenteditable="true" id="f-obj" style="min-width:60px;"></span></div>
                <div style="line-height:1.35;"><b>zo dňa:</b> <span class="fa4-line" contenteditable="true" id="f-obj-d" style="min-width:60px;"></span></div>
            </td>
            <td class="fa4-obj-m">
                <div style="line-height:1.35;"><b>Zmluva:</b> <span class="fa4-line" contenteditable="true" id="f-zml" style="min-width:60px;"></span></div>
                <div style="line-height:1.35;"><b>zo dňa:</b> <span class="fa4-line" contenteditable="true" id="f-zml-d" style="min-width:60px;"></span></div>
            </td>
            <td class="fa4-obj-r"></td>
        </tr>
    </table>

    <!-- POLOŽKY -->
    <table class="fa4-polozky-wrap">
        <tbody id="fakt-polozky"></tbody>
        <tr class="kass-noprint" style="display:none;">
            <td colspan="2">
                <button type="button" class="fakt-additem" id="fakt-additem">+ Pridať ďalší výlep</button>
            </td>
        </tr>
    </table>

    <!-- SUMA -->
    <table class="fa4-suma">
        <tr>
            <td class="fa4-suma-lbl">Suma celkom bez DPH:</td>
            <td class="fa4-suma-val" id="fakt-suma">0,00 €</td>
        </tr>
    </table>

    <!-- FINANČNÁ KONTROLA -->
    <div class="fa4-fk">
        <div>Podklad k fakturácii vystavil <b contenteditable="true" id="f-vystavil" style="outline:none;cursor:text;">Tomáš Pekár</b></div>
        <hr style="border:none;border-top:1px solid #000;margin:4px 0;">
        <div style="font-size:11pt;line-height:1.2;">Finančná kontrola vykonaná podľa zákona č. 357/2015 Z.z. o finančnej kontrole a audite</div>
        <div style="font-size:11pt;line-height:1.2;margin-bottom:2px;">a o zmene a doplnení niektorých zákonov:</div>
        <div>a) Finančná operácia alebo jej časť <b>je</b> / <s>nie je</s> * v súlade s rozpočtom, s právnymi predpismi.</div>
        <div>b) Finančná operácia alebo jej časť <b>spĺňa</b> / <s>nespĺňa</s> * podmienky hospodárnosti, efektívnosti, účinnosti a účelovosti.</div>
        <div>S finančnou operáciou alebo jej časťou <b>súhlasím</b> / <s>nesúhlasím</s> *.</div>
        <div class="fa4-fk-pod">
            <span>Dátum:</span>
            <span contenteditable="true" class="fa4-fk-date" id="f-d1">02.06.2026</span>
            <span class="fa4-fk-grow" style="display:flex;align-items:baseline;gap:3px;">Meno, priezvisko, podpis zam. za príslušnú FO: Tomáš Pekár<span style="flex:1;border-bottom:1px dotted #000;margin-bottom:2px;margin-left:4px;min-width:20px;"></span></span>
        </div>
        <div>S finančnou operáciou alebo jej časťou <b>súhlasím</b> / <s>nesúhlasím</s> *.</div>
        <div class="fa4-fk-pod">
            <span>Dátum:</span>
            <span contenteditable="true" class="fa4-fk-date" id="f-d2">02.06.2026</span>
            <span class="fa4-fk-grow" style="display:flex;align-items:baseline;gap:3px;">Meno, priezvisko, podpis štatutára: Bc. Zuzana Adamiková<span style="flex:1;border-bottom:1px dotted #000;margin-bottom:2px;margin-left:4px;min-width:20px;"></span></span>
        </div>
        <div style="margin-top:3px;color:#888;font-size:7.5pt;">/* nehodiace sa prečiarknuť</div>
    </div>

</div>
</div>

<script>
window.KASSFakt = {
    org: <?php echo wp_json_encode( $org_js ); ?>,
    cennik: <?php echo wp_json_encode( $cennik_js ); ?>,
    obdobia: ["1 týždeň","2 týždne","3 týždne","4 týždne","5 týždňov"],
    formaty: ["A4","A3","A2","A1"],
    init: <?php echo wp_json_encode( $polozky_js ); ?>,
    zoznam: <?php echo wp_json_encode( $zoznam_js ); ?>,
    predvybrany: <?php echo (int) $predvybrany_org; ?>
};
</script>
