(function ($) {
    'use strict';

    /* ============ Formulár výlepu: doplnenie ceny, výpočet dátumu Do, suma ============ */
    function initVylepForm() {
        var $cena = $('#ars-cena');
        if (!$cena.length) { return; }

        function prepocitajSumu() {
            var kusy = parseFloat($('#ars-kusy').val()) || 0;
            var cena = parseFloat(($cena.val() || '0').replace(',', '.')) || 0;
            var suma = (kusy * cena).toFixed(2).replace('.', ',');
            $('#kass-vylep-suma').text(suma + ' €');
        }

        function aktualizujDatumDo() {
            var od = $('#ars-datum-od').val();
            var tyzdne = parseInt($('#ars-tyzdne').val(), 10) || 1;
            if (!od) { return; }
            var d = new Date(od);
            d.setDate(d.getDate() + tyzdne * 7);
            var info = d.toLocaleDateString('sk-SK');
            $('#ars-datum-do-info').text('Koniec výlepu: ' + info);
        }

        // Doplniť cenu z cenníka cez AJAX
        $('#ars-doplnit-cenu').on('click', function () {
            var format = $('#kass-format').val();
            var tyzdne = parseInt($('#ars-tyzdne').val(), 10) || 1;
            var kategoria = $('#kass-cennik-typ').val() || 'vylep';
            $.get(KASSVylep.ajax, {
                action: 'kass_cena', nonce: KASSVylep.nonce, kategoria: kategoria, format: format, tyzdne: tyzdne
            }, function (res) {
                if (res && res.success) {
                    $cena.val(parseFloat(res.data.cena).toFixed(4));
                    prepocitajSumu();
                }
            });
        });

        $('#ars-kusy, #ars-cena').on('input', prepocitajSumu);
        $('#ars-tyzdne, #ars-datum-od').on('input change', aktualizujDatumDo);
        $('#kass-format, #ars-tyzdne, #kass-cennik-typ').on('change', function () {
            // automaticky doplní cenu pri zmene formátu/týždňov/typu
            $('#ars-doplnit-cenu').trigger('click');
        });

        // pri výbere organizácie z DB doplň názov do textového poľa
        $('#ars-org-select').on('change', function () {
            var nazov = $(this).find('option:selected').data('nazov');
            if (nazov) { $('#ars-org-nazov').val(nazov); }
        });

        prepocitajSumu();
        aktualizujDatumDo();
    }

    /* ============ Generátor podkladu k fakturácii ============ */
    function initFaktura() {
        var $doc = $('#fakt-doc');
        if (!$doc.length || !window.KASSFakt) { return; }

        var F = window.KASSFakt;
        var rows = [];
        var rid = 0;

        function f4(n) { return Number(n).toFixed(4).replace('.', ','); }
        function f2(n) { return Number(n).toFixed(2).replace('.', ','); }

        function cenaZCennika(fmt, oi) {
            var tyzdne = oi + 1;
            var v = F.cennik.vylep && F.cennik.vylep[fmt];
            if (!v) { return 0; }
            var total = 0;
            while (tyzdne > 0) {
                var t = Math.min(5, tyzdne);
                total += parseFloat(v[t] && v[t].bez || 0);
                tyzdne -= t;
            }
            return total;
        }

        function f2r(n) { return Number(n).toFixed(2).replace('.', ','); }
        function f4r(n) { return Number(n).toFixed(4).replace('.', ','); }

        function skratTyzden(oi) {
            return F.obdobia[oi] || (oi + 1) + 'T';
        }

        function datumSK(iso) {
            if (!iso) return '';
            var p = iso.split('-'); if (p.length < 3) return iso;
            return parseInt(p[2], 10) + '.' + parseInt(p[1], 10) + '.' + p[0];
        }

        function addRow(data) {
            data = data || {};
            rows.push({
                id: rid++,
                vid: data.vid || 0, // id výlepu v tabuľke (kvôli zápisu, že sa podklad vytlačil)
                popis: data.popis || 'Výlep',
                fmt:   data.fmt   || 'A3',
                oi:    (data.oi != null) ? data.oi : 0,
                kusy:  data.kusy  || 1,
                cena:  (data.cena != null) ? data.cena : null,
                od:    data.od    || '',
                do:    data.do    || '',
                blank: !!data.blank,
                manual: !!data.manual, // pevná cena (napr. položka Tlač) — nepočíta sa z cenníka výlepu
                hasPeriod: data.hasPeriod !== false // false = bez obdobia výlepu (napr. položka Tlač)
            });
            render();
        }
        function rmRow(id) { rows = rows.filter(function (r) { return r.id !== id; }); render(); }

        function render() {
            var $tbody = $('#fakt-polozky').empty();
            rows.forEach(function (r, idx) {
                if (r.cena == null) { r.cena = cenaZCennika(r.fmt, r.oi); }
                var sub = r.cena * r.kusy;
                var isLast = idx === rows.length - 1;

                var $tr = $('<tr></tr>');
                if (idx > 0) { $tr.addClass('fa4-item-sep'); }

                // Ľavá časť
                var $tdL = $('<td class="fa4-item-l"></td>');

                // Hlavička — názov s tlačidlom mazania
                var $head = $('<div class="fa4-item-head"></div>');
                var $popis = $('<input type="text">').val(r.popis).on('input', function () { r.popis = this.value; });
                var $del = $('<button type="button" class="fa4-item-del kass-noprint">✕ Odstrániť</button>').on('click', function () { rmRow(r.id); });
                $head.append($popis, $del);

                // Formát / počet kusov — plain text s kliknutím na úpravu
                var $rf = $('<div class="fa4-row"></div>').append('<b>Formát / počet kusov:</b>');
                var $sf = $('<select class="faf-sel faf-hidden-sel" style="display:none;"></select>');
                F.formaty.forEach(function (f) { $('<option>').text(f).prop('selected', f === r.fmt).appendTo($sf); });
                $sf.on('change', function () { r.fmt = this.value; if (!r.manual) { r.cena = cenaZCennika(r.fmt, r.oi); } prepocitajRiadok(); });
                var $kus = $('<input type="number" min="1" style="width:60px;display:none;" class="faf">').val(r.kusy).on('input change', function () {
                    r.kusy = Math.max(1, parseInt(this.value, 10) || 1); prepocitajRiadok();
                });
                var $txt = $('<span class="fa4-plain-txt" style="cursor:pointer;" title="Klikni pre úpravu"></span>')
                    .text(r.fmt + ' / ' + r.kusy + ' ks')
                    .on('click', function () {
                        $txt.hide(); $sf.show().focus(); $kus.show();
                    });
                // Editor sa zavrie až keď fokus opustí celú dvojicu (formát + kusy), nie pri prechode medzi poľami
                var fmtTimer = null;
                function zavriFmt() {
                    fmtTimer = setTimeout(function () {
                        var a = document.activeElement;
                        if (a === $sf[0] || a === $kus[0]) { return; }
                        $txt.text(r.fmt + ' / ' + r.kusy + ' ks').show(); $sf.hide(); $kus.hide();
                    }, 150);
                }
                function drzFmt() { clearTimeout(fmtTimer); }
                $sf.on('blur', zavriFmt).on('focus', drzFmt);
                $kus.on('blur', zavriFmt).on('focus', drzFmt);
                $rf.append($txt, $sf, $('<span> / </span>').hide(), $kus, $('<span> ks</span>').hide());

                // Výlep — plain text formát: dd.m. – dd.m. rrrr (n týždňov)
                // Položky bez obdobia (napr. Tlač) tento riadok vôbec nemajú.
                var $rv = null;
                if (r.hasPeriod) {
                $rv = $('<div class="fa4-row"></div>').append('<b>Výlep:</b>');

                function formatDatumVylep(od, doo, oi) {
                    var tLabel = F.obdobia[oi] || (oi+1) + 'T';
                    if (!od) { return '<span style="color:#aaa;">neurčený dátum</span> (' + tLabel + ')'; }
                    function dm(iso) {
                        var p = iso.split('-');
                        return parseInt(p[2],10) + '.' + parseInt(p[1],10) + '.';
                    }
                    var rok = od.split('-')[0];
                    var odStr = dm(od);
                    var doStr = doo ? (dm(doo) + ' ' + rok) : '?';
                    return odStr + ' \u2013 ' + doStr + ' \u00a0(' + tLabel + ')';
                }

                var $vTxt = $('<span class="fa4-plain-txt" style="cursor:pointer;" title="Klikni pre úpravu"></span>')
                    .html(formatDatumVylep(r.od, r.do, r.oi));
                var $odI = $('<input type="date" class="faf" style="display:none;">').val(r.od);
                var $doI = $('<input type="date" class="faf" style="display:none;">').val(r.do);
                var $soI = $('<select class="faf-sel" style="display:none;width:90px;"></select>');
                F.obdobia.forEach(function (o, i) { $('<option>').attr('value', i).text(o).prop('selected', i === r.oi).appendTo($soI); });

                function nacitajDatumy() {
                    r.od = $odI.val(); r.do = $doI.val();
                    r.oi = parseInt($soI.val(), 10);
                    if (!r.manual) { r.cena = cenaZCennika(r.fmt, r.oi); }
                    prepocitajRiadok();
                }
                // Dátumy a obdobie sa zavrú až keď fokus opustí všetky tri polia
                var datTimer = null;
                function zavriDatumy() {
                    datTimer = setTimeout(function () {
                        var a = document.activeElement;
                        if (a === $odI[0] || a === $doI[0] || a === $soI[0]) { return; }
                        nacitajDatumy();
                        $vTxt.html(formatDatumVylep(r.od, r.do, r.oi)).show();
                        $odI.hide(); $doI.hide(); $soI.hide();
                    }, 150);
                }
                function drzDatumy() { clearTimeout(datTimer); }
                $vTxt.on('click', function () { $vTxt.hide(); $odI.show(); $doI.show(); $soI.show(); $odI.focus(); });
                $odI.add($doI).add($soI).on('blur', zavriDatumy).on('focus', drzDatumy);
                $odI.add($doI).on('input change', nacitajDatumy);
                $soI.on('change', nacitajDatumy);

                $rv.append($vTxt, $odI, $(' – '), $doI, $soI);
                } // if (r.hasPeriod)

                // Výpočet — plain text, no bold, aligned
                var $rc = $('<div class="fa4-row" style="margin-bottom:0;"></div>').append('<b>Výpočet:</b>');
                var $rcTxt = $('<span>').text(r.kusy + ' × ' + f4r(r.cena) + ' = ' + f2r(r.cena * r.kusy) + ' €');
                $rc.append($rcTxt);
                $tdL.append($head, $rf);
                if ($rv) { $tdL.append($rv); }
                $tdL.append($rc);

                var $trMain = $('<tr></tr>');
                if (idx > 0) { $trMain.addClass('fa4-item-sep'); }
                var $tdR = $('<td class="fa4-item-r" style="border-left:1.5px solid #000;border-bottom:none;vertical-align:top;padding:6px 0 0 0;text-align:center;font-size:9pt;font-weight:bold;"></td>');
                if (idx === 0) {
                    $tdR.html('<div style="border-bottom:1px solid #000;padding-bottom:3px;margin:0 4px;">Cena v €</div>');
                }
                $trMain.append($tdL, $tdR);
                $tbody.append($trMain);

                // Spodný riadok: cena bez DPH | suma €
                var $trBot = $('<tr></tr>');
                var $tdBotL = $('<td style="padding:0 8px 4px 8px; border-top:none;"></td>')
                    .html('<div class="fa4-row" style="margin-bottom:0;margin-top:0;"><b style="min-width:140px;font-weight:normal;white-space:nowrap;"></b><span style="font-size:9pt;">cena bez DPH</span></div>');
                var $tdBotR = $('<td style="text-align:center; padding:0 8px 4px 8px; font-size:9pt; border-left:1.5px solid #000; border-top:none;"></td>').text(f2r(sub) + ' €');
                $trBot.append($tdBotL, $tdBotR);
                $tbody.append($trBot);

                // Prepočet tejto položky bez prekreslenia (aby sa neprerušila úprava poľa)
                function prepocitajRiadok() {
                    $rcTxt.text(r.kusy + ' × ' + f4r(r.cena) + ' = ' + f2r(r.cena * r.kusy) + ' €');
                    $tdBotR.text(f2r(r.cena * r.kusy) + ' €');
                    $txt.text(r.fmt + ' / ' + r.kusy + ' ks');
                    prepocitaj();
                }

                // Prázdny riadok pod cena bez DPH
                var $trEmpty = $('<tr></tr>');
                $trEmpty.append($('<td style="padding:10px 8px; border-top:none;"></td>'));
                $trEmpty.append($('<td style="border-left:1.5px solid #000; border-top:none;"></td>'));
                $tbody.append($trEmpty);
            });

            // Vždy celkovo max 3 bloky (vyplnené + prázdne)
            var phCount = Math.max(0, 3 - rows.length);
            for (var p = 0; p < phCount; p++) {
                var $ph = $('<tr class="fa4-placeholder"></tr>');
                var $phL = $('<td class="fa4-ph-cell fa4-item-l" style="min-height:145px;height:145px;"></td>')
                    .html('<div style="display:flex;align-items:center;justify-content:flex-start;height:100%;padding:4px 0;"><span class="fa4-ph-btn">+ Pridať ďalší výlep</span></div>');
                var $phR = $('<td class="fa4-item-r" style="min-height:145px;height:145px;"></td>');
                $phL.on('click', function () { addRow(); });
                $ph.append($phL, $phR);
                $tbody.append($ph);
            }
            prepocitaj();
        }

        /* ---- Dátum pod podpismi (finančná kontrola) ----
           Pravidlá: aktuálny dátum, najviac 14 kalendárnych dní od dátumu výlepu; ak výlep pripadá na posledné
           2 týždne mesiaca, najneskôr posledný deň toho mesiaca; vždy pracovný deň (inak najbližší predchádzajúci). */
        function velkaNoc(rok) { // Gaussov algoritmus — Veľkonočná nedeľa
            var a = rok % 19, b = Math.floor(rok / 100), c = rok % 100;
            var d = Math.floor(b / 4), e = b % 4, f = Math.floor((b + 8) / 25), g = Math.floor((b - f + 1) / 3);
            var h = (19 * a + b - d - g + 15) % 30, i = Math.floor(c / 4), k = c % 4;
            var l = (32 + 2 * e + 2 * i - h - k) % 7, m = Math.floor((a + 11 * h + 22 * l) / 451);
            var mes = Math.floor((h + l - 7 * m + 114) / 31), den = ((h + l - 7 * m + 114) % 31) + 1;
            return new Date(rok, mes - 1, den);
        }
        function jeSviatok(d) {
            var m = d.getMonth() + 1, den = d.getDate();
            var fix = ['1.1', '6.1', '1.5', '8.5', '5.7', '29.8', '1.9', '15.9', '1.11', '17.11', '24.12', '25.12', '26.12'];
            if (fix.indexOf(den + '.' + m) !== -1) { return true; }
            var vn = velkaNoc(d.getFullYear());
            var piatok = new Date(vn.getFullYear(), vn.getMonth(), vn.getDate() - 2);
            var pondelok = new Date(vn.getFullYear(), vn.getMonth(), vn.getDate() + 1);
            return (d.getMonth() === piatok.getMonth() && den === piatok.getDate()) ||
                   (d.getMonth() === pondelok.getMonth() && den === pondelok.getDate());
        }
        function jePracovny(d) { var w = d.getDay(); return w !== 0 && w !== 6 && !jeSviatok(d); }
        function naPracovny(d) {
            var x = new Date(d.getFullYear(), d.getMonth(), d.getDate());
            while (!jePracovny(x)) { x.setDate(x.getDate() - 1); }
            return x;
        }
        function dd(d) { return ('0' + d.getDate()).slice(-2) + '.' + ('0' + (d.getMonth() + 1)).slice(-2) + '.' + d.getFullYear(); }

        var podpisManual = false;
        function datumPodpisu() {
            var dnes = new Date(); dnes = new Date(dnes.getFullYear(), dnes.getMonth(), dnes.getDate());
            // najskorší dátum výlepu spomedzi položiek s obdobím
            var od = null;
            rows.forEach(function (r) {
                if (!r.hasPeriod || !r.od) { return; }
                var p = r.od.split('-');
                var x = new Date(parseInt(p[0], 10), parseInt(p[1], 10) - 1, parseInt(p[2], 10));
                if (!od || x < od) { od = x; }
            });
            var d = dnes;
            if (od) {
                var limit = new Date(od.getFullYear(), od.getMonth(), od.getDate() + 14);
                var posledny = new Date(od.getFullYear(), od.getMonth() + 1, 0);
                if (od.getDate() > posledny.getDate() - 14 && posledny < limit) { limit = posledny; }
                if (limit < d) { d = limit; }
            }
            return naPracovny(d);
        }
        function aktualizujDatumPodpisu() {
            if (podpisManual) { return; }
            var t = dd(datumPodpisu());
            $('#f-d1, #f-d2').text(t);
        }
        $('#f-d1, #f-d2').on('input', function () { podpisManual = true; }); // ručná úprava sa už neprepisuje

        function prepocitaj() {
            aktualizujDatumPodpisu();
            // súčet zaokrúhlených súm položiek (tak ako sú vytlačené), nie zaokrúhlený súčet nezaokrúhlených
            var total = rows.reduce(function (s, r) { return s + Math.round((r.cena || 0) * r.kusy * 100) / 100; }, 0);
            $('#fakt-suma').text(f2r(total) + ' €');
        }

        function nacitajOrg(id) {
            var o = F.org[id] || F.org[parseInt(id, 10)] || F.org[String(id)];
            if (!o) {
                console.warn('KASSFakt: org not found for id=' + id, 'Available:', Object.keys(F.org));
                return;
            }

            function setVal(sel, val) {
                var el = document.getElementById(sel.replace('#', ''));
                if (!el) { return; }
                if (el.tagName === 'INPUT' || el.tagName === 'TEXTAREA') {
                    el.value = val || '';
                } else {
                    el.textContent = val || '';
                }
            }

            setVal('#f-nazov',  o.nazov  || '');
            setVal('#f-ulica',  o.ulica  || '');
            setVal('#f-mesto',  o.mesto  || '');
            setVal('#f-ico',    o.ico    || '');
            setVal('#f-dic',    o.dic    || '');
            setVal('#f-icdph',  o.icdph  || '');
            setVal('#f-penaz',  o.penaz  || '');
            setVal('#f-iban',   o.iban   || '');
        }



        // udalosti
        $('#fakt-org').on('change', function () { nacitajOrg(this.value); });
        $('#fakt-pridat, #fakt-additem').on('click', function () { addRow(); });

        // Pridanie výlepu z tabuľky podľa čísla riadku (číslovanie ako v tabuľke: podľa roka, od 1)
        function zoznamRoka() { return (F.zoznam && F.zoznam[$('#fakt-rok').val()]) || []; }
        // Zoznam výlepov pod políčkom č. riadku – jeden riadok: číslo · organizácia · názov (ako výber organizácie v tabuľke)
        function naplnDatalist() {
            var $dl = $('#fakt-cisla').empty();
            var q = $.trim($('#fakt-cislo').val()).toLowerCase();
            var pocet = 0;
            zoznamRoka().forEach(function (z, i) {
                var n = String(i + 1);
                var txt = (n + ' ' + (z.org || '') + ' ' + (z.akcia || '')).toLowerCase();
                if (q && n.indexOf(q) !== 0 && txt.indexOf(q) < 0) { return; }
                var $it = $('<div class="fakt-cislo-item" tabindex="0"></div>').attr('data-n', n);
                $('<span class="fakt-ci-n"></span>').text(n + '.').appendTo($it);
                $('<span class="fakt-ci-org"></span>').text(z.org || '—').appendTo($it);
                $('<span class="fakt-ci-akcia"></span>').text(z.akcia || '').appendTo($it);
                $it.appendTo($dl);
                pocet++;
            });
            return pocet;
        }
        function ukazZoznam() { if (naplnDatalist()) { $('#fakt-cisla').show(); } else { $('#fakt-cisla').hide(); } }
        $('#fakt-cislo').on('focus click input', ukazZoznam);
        $('#fakt-cisla').on('mousedown', '.fakt-cislo-item', function (e) {
            e.preventDefault();
            $('#fakt-cislo').val($(this).attr('data-n'));
            $('#fakt-cisla').hide();
            pridajPodlaCisla();
        });
        $(document).on('mousedown', function (e) { if (!$(e.target).closest('.fakt-cislo-wrap').length) { $('#fakt-cisla').hide(); } });
        function pridajPodlaCisla() {
            var n = parseInt($('#fakt-cislo').val(), 10);
            var z = zoznamRoka()[n - 1];
            var $info = $('#fakt-cislo-info');
            if (!z) { $info.text('Riadok č. ' + (isNaN(n) ? '?' : n) + ' v roku ' + $('#fakt-rok').val() + ' neexistuje.'); return; }
            // prázdna východisková položka sa nahradí prvým pridaným výlepom
            if (rows.length === 1 && rows[0].blank && rows[0].popis === 'Výlep' && rows[0].kusy === 1 && !rows[0].od) { rows = []; }
            z.p.forEach(function (p) { addRow(p); });
            $info.text('Pridané: ' + z.org + ' – ' + z.akcia);
            var $o = $('#fakt-org');
            if (!parseInt($o.val(), 10)) {
                $.each(F.org, function (id, o) {
                    if (o.nazov === z.org) { $o.val(id); nacitajOrg(id); return false; }
                });
            }
            $('#fakt-cislo').val('').blur(); $('#fakt-cisla').hide();
        }
        $('#fakt-rok').on('change', naplnDatalist);
        // Jedno tlačidlo Pridať: s číslom riadku pridá ten výlep, bez čísla prázdnu položku
        $('#fakt-pridat-cislo').on('click', function () {
            if ($.trim($('#fakt-cislo').val()) === '') { $('#fakt-cisla').hide(); $('#fakt-cislo-info').text(''); addRow(); return; }
            pridajPodlaCisla();
        });
        $('#fakt-cislo').on('keydown', function (e) {
            if (e.which === 13) { e.preventDefault(); $('#fakt-cisla').hide(); pridajPodlaCisla(); }
            if (e.which === 27) { $('#fakt-cisla').hide(); }
        });
        naplnDatalist();

        // init — predvyplnenie z URL parametra
        var dnes = new Date().toISOString().slice(0, 10);

        // Načítaj odberateľa — z URL parametra alebo z hodnoty selectu, alebo z názvu v položke
        var initOrgId = F.predvybrany || parseInt($('#fakt-org').val(), 10);

        // Ak stále 0, skús nájsť podľa mena z prvej položky
        if (!initOrgId && F.init && F.init.length && F.init[0].org_nazov) {
            var orgNazov = F.init[0].org_nazov;
            $.each(F.org, function(id, o) {
                if (o.nazov === orgNazov || o.odberatel === orgNazov) {
                    initOrgId = parseInt(id, 10);
                    return false;
                }
            });
        }

        if (initOrgId) {
            $('#fakt-org').val(initOrgId);
            nacitajOrg(initOrgId);
        }
        if (F.init && F.init.length) {
            F.init.forEach(function (p) { addRow(p); });
        } else {
            addRow({ blank: true });
        }

        // Krížik v okne nad tabuľkou výlepov: okno zavrie tabuľka
        $('#fakt-zavriet').on('click', function () {
            try { window.parent.postMessage({ kassFaZavriet: 1 }, window.location.origin); } catch (e) {}
        });

        // Pri tlači (tlačidlo aj Ctrl/Cmd+P) zapíš k výlepom v podklade dátum – ikonka v tabuľke zozelenie
        var poslTlac = 0;
        window.addEventListener('beforeprint', function () {
            var now = Date.now();
            if (now - poslTlac < 3000) { return; }
            poslTlac = now;
            var ids = [];
            rows.forEach(function (r) { if (r.vid && ids.indexOf(r.vid) < 0) { ids.push(r.vid); } });
            if (!ids.length || !window.KASSVylep) { return; }
            $.post(window.KASSVylep.ajax, { action: 'kass_fa_vytlacena', nonce: window.KASSVylep.nonce, ids: ids }, function (res) {
                if (!res || !res.success) { return; }
                try { if (window.parent && window.parent !== window) { window.parent.postMessage({ kassFaVytlacena: res.data }, window.location.origin); } } catch (e) {}
            });
        });
    }

    $(function () {
        initVylepForm();
        initFaktura();
    });

})(jQuery);