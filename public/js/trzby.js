/* Nástroj Tržby – zoznam uzávierok za mesiac, pridávanie/úprava a tlač tlačiva „Prehľad tržieb“. */
(function () {
    var D = window.KASSTrzby;
    if (!D) { return; }
    var zaznamy = D.zaznamy || [];
    var N = D.nastavenia || {};
    var MESIACE = ['Január', 'Február', 'Marec', 'Apríl', 'Máj', 'Jún', 'Júl', 'August', 'September', 'Október', 'November', 'December'];

    var form = document.getElementById('kt-form');
    var tbody = document.getElementById('kt-tbody');
    var hlaska = document.getElementById('kt-hlaska');
    var btnUlozit = document.getElementById('kt-ulozit');
    var btnZrusit = document.getElementById('kt-zrusit');
    var f = function (n) { return form.elements[n]; };

    /* ===== Pomocné ===== */
    function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
    function r2(n) { return Math.round((n + Number.EPSILON) * 100) / 100; }
    function num(v) { v = String(v == null ? '' : v).replace(/[\s\u00a0€]/g, '').replace(',', '.'); return v === '' ? null : (isNaN(parseFloat(v)) ? null : r2(parseFloat(v))); }
    function eur(n, prazdne) { if (!n && prazdne) { return ''; } return (Number(n) || 0).toFixed(2).replace('.', ',').replace(/\B(?=(\d{3})+(?!\d))/g, '\u00a0'); }
    function vstup(n) { return n == null ? '' : (Number(n) || 0).toFixed(2).replace('.', ','); }
    function sadzbaPre(datum) {
        var s = (N.sadzby || []).slice().sort(function (a, b) { return a.od < b.od ? -1 : 1; });
        var v = s.length ? Number(s[0].sadzba) : 23;
        s.forEach(function (r) { if (r.od <= datum) { v = Number(r.sadzba); } });
        return v;
    }
    function pct(s) { return String(s).replace('.', ',') + '\u00a0%'; }
    function ukaz(txt, chyba) {
        hlaska.textContent = txt || '';
        hlaska.className = 'kt-hlaska' + (chyba ? ' kp-err' : ' kp-ok');
        if (txt && !chyba) { clearTimeout(ukaz.t); ukaz.t = setTimeout(function () { hlaska.textContent = ''; }, 2500); }
    }
    function post(akcia, data) {
        var fd = new FormData();
        fd.append('action', akcia);
        fd.append('nonce', D.nonce);
        Object.keys(data).forEach(function (k) { fd.append(k, data[k] == null ? '' : data[k]); });
        return fetch(D.ajax, { method: 'POST', body: fd, credentials: 'same-origin' })
            .then(function (r) { return r.json(); })
            .then(function (j) { if (!j || !j.success) { throw new Error((j && j.data) || 'Niečo sa nepodarilo.'); } return j.data; });
    }

    var rok = parseInt(D.mesiac.slice(0, 4), 10), mes = parseInt(D.mesiac.slice(5, 7), 10);
    var dniVMesiaci = new Date(rok, mes, 0).getDate();
    document.getElementById('kt-mesiac-nazov').textContent = MESIACE[mes - 1] + ' ' + rok;
    var mInp = document.getElementById('kt-mesiac-inp');
    mInp.addEventListener('change', function () { if (/^\d{4}-\d{2}$/.test(mInp.value)) { location.href = D.mesiacUrl.replace('__M__', mInp.value); } });

    /* ===== Formulár ===== */
    function predvolenyDatum() {
        var dnes = new Date(), d = dnes.getFullYear() + '-' + ('0' + (dnes.getMonth() + 1)).slice(-2);
        return d === D.mesiac ? d + '-' + ('0' + dnes.getDate()).slice(-2) : D.mesiac + '-01';
    }
    function nastavSadzbu() {
        var s = sadzbaPre(f('datum').value || predvolenyDatum());
        document.getElementById('kt-sadzba-lbl').textContent = pct(s);
        return s;
    }
    var rucne = false; // základ/DPH prepísané ručne – nedopočítavať
    function dopocitaj() {
        if (rucne) { return; }
        var c = num(f('celkom').value), s = nastavSadzbu();
        if (c == null) { f('zaklad').value = ''; f('dph').value = ''; return; }
        var z = r2(c / (1 + s / 100));
        f('zaklad').value = vstup(z);
        f('dph').value = vstup(r2(c - z));
    }
    f('celkom').addEventListener('input', dopocitaj);
    f('datum').addEventListener('change', function () { nastavSadzbu(); dopocitaj(); });
    ['zaklad', 'dph'].forEach(function (n) {
        f(n).addEventListener('input', function () {
            rucne = f('zaklad').value !== '' || f('dph').value !== '';
            if (!rucne) { dopocitaj(); }
        });
    });
    function vycisti() {
        form.reset();
        f('id').value = '';
        f('datum').value = predvolenyDatum();
        rucne = false;
        nastavSadzbu();
        btnUlozit.textContent = '+ Pridať';
        btnZrusit.hidden = true;
        form.classList.remove('kt-uprava');
    }
    btnZrusit.addEventListener('click', vycisti);

    form.addEventListener('submit', function (e) {
        e.preventDefault();
        var celkom = num(f('celkom').value);
        if (celkom == null) { ukaz('Zadaj sumu Celkom.', true); f('celkom').focus(); return; }
        var kartou = num(f('kartou').value) || 0;
        if (kartou > celkom) { ukaz('Suma kartou nemôže byť väčšia ako Celkom.', true); f('kartou').focus(); return; }
        var zaklad = num(f('zaklad').value), dph = num(f('dph').value);
        if (zaklad != null && dph != null && Math.abs(zaklad + dph - celkom) > 0.005) { ukaz('Základ dane + DPH sa nerovná sume Celkom.', true); return; }
        var data = {
            id: f('id').value, datum: f('datum').value, cislo: f('cislo').value.trim(),
            celkom: celkom, kartou: kartou,
            zaklad: zaklad == null ? '' : zaklad, dph: dph == null ? '' : dph,
            poznamka: f('poznamka').value.trim()
        };
        btnUlozit.disabled = true;
        post('kass_trzby_ulozit', data).then(function (row) {
            var i = zaznamy.findIndex(function (z) { return z.id === row.id; });
            if (row.datum.slice(0, 7) !== D.mesiac) {
                if (i >= 0) { zaznamy.splice(i, 1); }
                ukaz('Uložené do mesiaca ' + MESIACE[parseInt(row.datum.slice(5, 7), 10) - 1] + ' ' + row.datum.slice(0, 4) + '.');
            } else {
                if (i >= 0) { zaznamy[i] = row; } else { zaznamy.push(row); }
                ukaz('Uložené.');
            }
            vycisti();
            vykresli();
            f('cislo').focus();
        }).catch(function (err) { ukaz(err.message, true); }).then(function () { btnUlozit.disabled = false; });
    });

    /* ===== Zoznam ===== */
    function zorad() {
        zaznamy.sort(function (a, b) {
            if (a.datum !== b.datum) { return a.datum < b.datum ? -1 : 1; }
            var na = parseFloat(a.cislo), nb = parseFloat(b.cislo);
            if (!isNaN(na) && !isNaN(nb) && na !== nb) { return na - nb; }
            return a.id - b.id;
        });
    }
    function sucty() {
        var s = { zaklad: 0, dph: 0, celkom: 0, kartou: 0 };
        zaznamy.forEach(function (z) { s.zaklad += z.zaklad; s.dph += z.dph; s.celkom += z.celkom; s.kartou += z.kartou; });
        Object.keys(s).forEach(function (k) { s[k] = r2(s[k]); });
        return s;
    }
    function vykresli() {
        zorad();
        if (!zaznamy.length) {
            tbody.innerHTML = '<tr class="kt-prazdne"><td colspan="8">V tomto mesiaci zatiaľ nie je žiadna uzávierka.</td></tr>';
        } else {
            tbody.innerHTML = zaznamy.map(function (z) {
                var d = z.datum.split('-');
                return '<tr data-id="' + z.id + '">'
                    + '<td class="kt-c-den">' + parseInt(d[2], 10) + '.\u00a0' + parseInt(d[1], 10) + '.</td>'
                    + '<td class="kt-c-cislo">' + esc(z.cislo) + '</td>'
                    + '<td class="kt-c-num">' + eur(z.zaklad) + '</td>'
                    + '<td class="kt-c-num">' + eur(z.dph) + ' <span class="kt-sadzba">' + pct(z.sadzba) + '</span></td>'
                    + '<td class="kt-c-num kt-tucne">' + eur(z.celkom) + '</td>'
                    + '<td class="kt-c-num">' + eur(z.kartou, true) + '</td>'
                    + '<td class="kt-c-pozn">' + esc(z.poznamka) + '</td>'
                    + '<td class="kt-c-akcie">'
                    + '<button type="button" class="kp-btn-ico kt-upravit" title="Upraviť" aria-label="Upraviť"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4z"/></svg></button>'
                    + '<button type="button" class="kp-btn-ico kt-zmazat" title="Zmazať" aria-label="Zmazať"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 6h18"/><path d="M8 6V4h8v2"/><path d="M19 6l-1 14H6L5 6"/></svg></button>'
                    + '</td></tr>';
            }).join('');
        }
        var s = sucty();
        document.getElementById('kt-s-zaklad').textContent = eur(s.zaklad);
        document.getElementById('kt-s-dph').textContent = eur(s.dph);
        document.getElementById('kt-s-celkom').textContent = eur(s.celkom) + ' €';
        document.getElementById('kt-s-kartou').textContent = eur(s.kartou);
    }
    tbody.addEventListener('click', function (e) {
        var tr = e.target.closest('tr[data-id]');
        if (!tr) { return; }
        var id = parseInt(tr.getAttribute('data-id'), 10);
        var z = zaznamy.find(function (x) { return x.id === id; });
        if (!z) { return; }
        if (e.target.closest('.kt-upravit')) {
            f('id').value = z.id; f('datum').value = z.datum; f('cislo').value = z.cislo;
            f('celkom').value = vstup(z.celkom); f('kartou').value = z.kartou ? vstup(z.kartou) : '';
            f('zaklad').value = vstup(z.zaklad); f('dph').value = vstup(z.dph); f('poznamka').value = z.poznamka;
            rucne = Math.abs(r2(z.celkom / (1 + sadzbaPre(z.datum) / 100)) - z.zaklad) > 0.001; // ručne zadaný základ ostane
            nastavSadzbu();
            btnUlozit.textContent = 'Uložiť zmeny';
            btnZrusit.hidden = false;
            form.classList.add('kt-uprava');
            f('celkom').focus();
        } else if (e.target.closest('.kt-zmazat')) {
            var d = z.datum.split('-');
            if (!window.confirm('Zmazať uzávierku ' + (z.cislo ? 'č. ' + z.cislo + ' ' : '') + 'zo dňa ' + parseInt(d[2], 10) + '. ' + parseInt(d[1], 10) + '. ' + d[0] + ' (' + eur(z.celkom) + ' €)?')) { return; }
            post('kass_trzby_zmazat', { id: id }).then(function () {
                zaznamy = zaznamy.filter(function (x) { return x.id !== id; });
                if (String(f('id').value) === String(id)) { vycisti(); }
                vykresli();
                ukaz('Zmazané.');
            }).catch(function (err) { ukaz(err.message, true); });
        }
    });

    /* ===== Tlačivo (A4) ===== */
    function tlacivoHtml() {
        var sadzby = {};
        zaznamy.forEach(function (z) { sadzby[z.sadzba] = 1; });
        var ks = Object.keys(sadzby);
        var dphLbl = ks.length > 1 ? 'DPH' : 'DPH ' + pct(ks.length ? ks[0] : sadzbaPre(D.mesiac + '-01'));
        var riadky = '';
        for (var den = 1; den <= dniVMesiaci; den++) {
            var dd = D.mesiac + '-' + ('0' + den).slice(-2);
            var vden = zaznamy.filter(function (z) { return z.datum === dd; });
            if (!vden.length) {
                riadky += '<tr><td>' + den + '</td><td>' + mes + '</td><td></td><td></td><td></td><td class="n">0,00</td><td></td></tr>';
            }
            vden.forEach(function (z) {
                riadky += '<tr><td>' + den + '</td><td>' + mes + '</td><td>' + esc(z.cislo) + '</td>'
                    + '<td class="n">' + eur(z.zaklad) + '</td><td class="n">' + eur(z.dph) + (ks.length > 1 ? ' (' + pct(z.sadzba) + ')' : '') + '</td>'
                    + '<td class="n">' + eur(z.celkom) + '</td><td class="n">' + eur(z.kartou) + '</td></tr>';
            });
        }
        var s = sucty();
        var vypracoval = N.vypracoval || D.pouzivatel || '';
        return '<!DOCTYPE html><html lang="sk"><head><meta charset="utf-8"><title>Prehľad tržieb – ' + MESIACE[mes - 1] + ' ' + rok + '</title><style>'
            + '@page{size:A4 portrait;margin:12mm 14mm}'
            + 'body{font-family:Arial,Helvetica,sans-serif;font-size:9.5pt;color:#000;margin:0}'
            + '.hl{display:flex;justify-content:space-between;align-items:flex-start;margin-bottom:10px}'
            + '.hl .org div{line-height:1.45}.hl .org .nadpis{font-weight:700;margin-top:8px}'
            + '.hl table{border-collapse:collapse}.hl td{padding:1px 0 1px 10px;vertical-align:top}.hl td:first-child{text-align:right;color:#333}'
            + 'table.t{width:100%;border-collapse:collapse;margin-top:6px}'
            + '.t th,.t td{border:1px solid #000;padding:2px 5px;height:15px}'
            + '.t th{background:#eee;font-weight:700;text-align:center;-webkit-print-color-adjust:exact;print-color-adjust:exact}'
            + '.t td{text-align:center}.t td.n{text-align:right;white-space:nowrap}'
            + '.t tfoot td{font-weight:700;background:#f3f3f3;-webkit-print-color-adjust:exact;print-color-adjust:exact}'
            + '.podpis{display:flex;align-items:flex-end;gap:16px;margin-top:22px}.podpis .ciara{border-bottom:1px solid #000;width:60mm;height:18px}'
            + '</style></head><body>'
            + '<div class="hl"><div class="org"><div><b>' + esc(N.organizacia) + '</b></div><div>' + esc(N.adresa) + '</div><div class="nadpis">' + esc(N.nadpis) + '</div></div>'
            + '<table><tr><td>IČO:</td><td>' + esc(N.ico) + '</td></tr><tr><td>DIČ:</td><td>' + esc(N.dic) + '</td></tr><tr><td>IČ DPH:</td><td>' + esc(N.ic_dph) + '</td></tr>'
            + '<tr><td>Útvar:</td><td>' + esc(N.utvar) + '</td></tr><tr><td>Obdobie:</td><td><b>' + MESIACE[mes - 1] + ' ' + rok + '</b></td></tr></table></div>'
            + '<table class="t"><thead><tr><th>Deň</th><th>Mesiac</th><th>Číslo uzávierky</th><th>Základ dane</th><th>' + dphLbl + '</th><th>Celkom</th><th>Z toho platba kartou</th></tr></thead>'
            + '<tbody>' + riadky + '</tbody>'
            + '<tfoot><tr><td colspan="3" style="text-align:left">Spolu</td><td class="n">' + eur(s.zaklad) + '</td><td class="n">' + eur(s.dph) + '</td><td class="n">' + eur(s.celkom) + '</td><td class="n">' + eur(s.kartou) + '</td></tr></tfoot></table>'
            + '<div class="podpis"><span>Vypracoval:</span><b>' + esc(vypracoval) + '</b><span class="ciara"></span></div>'
            + '</body></html>';
    }
    document.getElementById('kt-tlac').addEventListener('click', function () {
        var old = document.getElementById('kt-print-frame');
        if (old) { old.parentNode.removeChild(old); }
        var fr = document.createElement('iframe');
        fr.id = 'kt-print-frame';
        fr.setAttribute('aria-hidden', 'true');
        fr.style.cssText = 'position:fixed;right:0;bottom:0;width:0;height:0;border:0;visibility:hidden';
        document.body.appendChild(fr);
        var doc = fr.contentWindow.document;
        doc.open(); doc.write(tlacivoHtml()); doc.close();
        setTimeout(function () { fr.contentWindow.focus(); fr.contentWindow.print(); }, 150);
    });

    /* ===== Nastavenia (len správca) ===== */
    var modal = document.getElementById('kt-nast');
    if (modal) {
        var nf = document.getElementById('kt-nast-form');
        document.getElementById('kt-nast-btn').addEventListener('click', function () {
            ['organizacia', 'adresa', 'ico', 'dic', 'ic_dph', 'utvar', 'nadpis', 'vypracoval'].forEach(function (k) { nf.elements[k].value = N[k] || ''; });
            nf.elements.sadzby.value = (N.sadzby || []).map(function (r) { return r.od + ' ' + r.sadzba; }).join('\n');
            modal.hidden = false;
        });
        function zavri() { modal.hidden = true; }
        document.getElementById('kt-nast-zavriet').addEventListener('click', zavri);
        modal.addEventListener('click', function (e) { if (e.target === modal) { zavri(); } });
        document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && !modal.hidden) { zavri(); } });
        nf.addEventListener('submit', function (e) {
            e.preventDefault();
            var data = {};
            ['organizacia', 'adresa', 'ico', 'dic', 'ic_dph', 'utvar', 'nadpis', 'vypracoval', 'sadzby'].forEach(function (k) { data[k] = nf.elements[k].value; });
            post('kass_trzby_nastavenia', data).then(function (n) {
                N = n; zavri(); nastavSadzbu(); dopocitaj(); ukaz('Nastavenia uložené.');
            }).catch(function (err) { window.alert(err.message); });
        });
    }

    vycisti();
    vykresli();
})();
