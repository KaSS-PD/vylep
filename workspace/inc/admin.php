<?php
/**
 * Administrácia pluginu vo WordPresse: menu „KaSS“ s podstránkami Prehľad · Prístupy · AI · Záloha
 * a jednotný vzhľad (karty). Prehľad vidí každý člen tímu, ostatné podstránky len administrátor.
 */
if (!defined('ABSPATH')) exit;

add_action('admin_menu', function () {
    add_menu_page('KaSS', 'KaSS', KASSP_CAP, 'kassp', 'kassp_admin_page', 'dashicons-art', 3);
    add_submenu_page('kassp', 'KaSS – prehľad', 'Prehľad', KASSP_CAP, 'kassp', 'kassp_admin_page');
    add_submenu_page('kassp', 'KaSS – nastavenia', 'Nastavenia', 'manage_options', 'kassp-nastavenia', 'kassp_admin_page_nastavenia');
    add_submenu_page('kassp', 'KaSS – prístupy', 'Prístupy', 'manage_options', 'kassp-pristupy', 'kassp_admin_page_pristupy');
    add_submenu_page('kassp', 'KaSS – AI', 'AI', 'manage_options', 'kassp-ai', 'kassp_admin_page_ai');
    add_submenu_page('kassp', 'KaSS – záloha', 'Záloha', 'manage_options', 'kassp-zaloha', 'kassp_admin_page_zaloha');
});

/* spoločný vzhľad stránok pluginu (len na nich) */
add_action('admin_head', function () {
    $p = isset($_GET['page']) ? (string) $_GET['page'] : '';
    if ($p !== 'kassp' && strpos($p, 'kassp-') !== 0) return;
    echo '<style>
.kassp-wrap{max-width:1180px}
.kassp-top{display:flex;align-items:center;justify-content:space-between;gap:16px;flex-wrap:wrap;margin:18px 0 6px}
.kassp-top h1{font-size:26px;font-weight:700;margin:0;padding:0}
.kassp-sub{color:#646970;margin:2px 0 18px;font-size:14px}
.kassp-card{background:#fff;border:1px solid #dcdcde;border-radius:12px;padding:18px 20px;margin:0 0 16px;box-shadow:0 1px 2px rgba(0,0,0,.03)}
.kassp-card h2{margin:0 0 10px;font-size:16px}
.kassp-card p:first-child{margin-top:0}.kassp-card p:last-child{margin-bottom:0}
.kassp-flush{padding:0;overflow:hidden}
.kassp-note{background:#f6f7f7}
.kassp-h2{font-size:18px;margin:26px 0 10px}
.kassp-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(150px,1fr));gap:12px;margin:0 0 16px}
.kassp-stat{background:#fff;border:1px solid #dcdcde;border-radius:12px;padding:14px 16px}
.kassp-stat b{display:block;font-size:26px;line-height:1.2}
.kassp-stat span{color:#646970}
.kassp-links{display:grid;grid-template-columns:repeat(auto-fill,minmax(250px,1fr));gap:12px}
.kassp-link{display:block;background:#fff;border:1px solid #dcdcde;border-radius:12px;padding:16px 18px;text-decoration:none;color:#1d2327}
.kassp-link:hover{border-color:#2271b1;color:#1d2327}
.kassp-link b{display:flex;align-items:center;gap:6px;font-size:15px;margin-bottom:4px}
.kassp-link span{color:#646970}
.kassp-pt{width:100%;border-collapse:collapse}
.kassp-pt th{text-align:left;font-size:11px;text-transform:uppercase;letter-spacing:.05em;color:#646970;font-weight:600;padding:12px 10px;border-bottom:1px solid #f0f0f1;background:#fafafa}
.kassp-legend{color:#646970;margin:-4px 0 10px}
.kassp-legend .kassp-tg{cursor:default;transform:scale(.92)}
.kassp-grp{padding:12px 16px 12px 20px;border-top:1px solid #f0f0f1}
.kassp-grp:first-child{border-top:0}
.kassp-gline{display:flex;align-items:center;gap:12px}
.kassp-gname{flex:0 0 170px;width:170px;font-size:14px;font-weight:600;border:1px solid transparent!important;background:transparent!important;box-shadow:none!important;padding:4px 8px!important;margin-left:-8px}
.kassp-gname:hover,.kassp-gname:focus{border-color:#dcdcde!important;background:#fff!important}
.kassp-new{background:#fbfbfc}.kassp-new .kassp-gname{font-weight:500}
.kassp-newbtn{display:block;width:100%;text-align:left;border:0;border-top:1px solid #f0f0f1;background:none;padding:11px 20px;color:#2271b1;font-size:13px;font-weight:500;cursor:pointer}
.kassp-newbtn:hover{background:#f6f7f7}.kassp-newbtn[hidden]{display:none}
.kassp-flush>.kassp-newbtn:first-child{border-top:0}
.kassp-tgs{display:flex;flex-wrap:wrap;gap:6px;flex:1}
.kassp-tg{display:inline-flex;align-items:center;gap:4px;border:1px solid #dcdcde;background:#fff;border-radius:999px;padding:3px 6px 3px 11px;font-size:12.5px;cursor:pointer;color:#8c8f94;line-height:1.5;user-select:none}
.kassp-tg .dashicons{font-size:16px;width:16px;height:16px}
.kassp-tg-0{text-decoration:line-through;text-decoration-color:#c3c4c7}
.kassp-tg-1{background:#fffbea;border-color:#f0e2a8;color:#8a6100}
.kassp-tg-2{background:#effbf1;border-color:#b8e6c1;color:#007017;font-weight:600}
button.kassp-tg:hover{border-color:#2271b1}
.kassp-amt input{display:none}.kassp-amt{color:#8c8f94;border-style:dashed}.kassp-amt.on{background:#f0f6fc;border-color:#9ec2e6;border-style:solid;color:#135e96;font-weight:600}
.kassp-trash,.kassp-trash-sp{flex:0 0 32px}
.kassp-trash{border:0;background:none;color:#a7aaad;cursor:pointer;padding:6px;border-radius:8px;line-height:1}
.kassp-trash:hover{color:#b32d2e;background:#fcf0f1}
.kassp-sline{display:grid;grid-template-columns:170px 1fr 1fr 32px;gap:12px;align-items:start;margin-top:8px}
.kassp-sline::after{content:""}
@media(max-width:900px){.kassp-gline{flex-wrap:wrap}.kassp-sline{grid-template-columns:1fr}}
.kassp-slab{font-size:11px;text-transform:uppercase;letter-spacing:.05em;color:#8c8f94;padding-top:8px;cursor:help}
.kassp-mini{display:block;font-size:12px;color:#646970;margin:0 0 3px}
.kassp-hint{font-size:12px;color:#8c8f94;margin-top:6px}
.kassp-pick{position:relative;display:flex;flex-wrap:wrap;gap:5px;align-items:center;min-height:30px;padding:2px 5px;border:1px solid #dcdcde;border-radius:10px;background:#fff;cursor:text}
.kassp-pick:focus-within{border-color:#2271b1;box-shadow:0 0 0 1px #2271b1}
.kassp-chip{display:inline-flex;align-items:center;gap:4px;padding:3px 4px 3px 10px;border-radius:999px;background:#f0f6fc;color:#135e96;font-size:12.5px;font-weight:500}
.kassp-x{border:0;background:none;color:inherit;cursor:pointer;font-size:15px;line-height:1;padding:0 5px;border-radius:999px;opacity:.6}
.kassp-x:hover{opacity:1;background:rgba(0,0,0,.06)}
.kassp-pin{flex:1;min-width:110px;border:0!important;box-shadow:none!important;background:transparent!important;padding:2px 4px!important;min-height:26px!important;font-size:13px}
.kassp-drop{position:absolute;left:0;right:0;top:calc(100% + 4px);z-index:50;background:#fff;border:1px solid #dcdcde;border-radius:10px;box-shadow:0 8px 24px rgba(0,0,0,.12);max-height:240px;overflow:auto;padding:4px}
.kassp-drop button{display:block;width:100%;text-align:left;border:0;background:none;padding:7px 10px;border-radius:7px;cursor:pointer;font-size:13px;color:#1d2327}
.kassp-drop button:hover,.kassp-drop button.on{background:#f0f6fc;color:#135e96}
.kassp-drop .kassp-none{padding:7px 10px;color:#8c8f94}
.kassp-who{display:flex;gap:10px;align-items:center}
.kassp-who img{border-radius:50%}
.kassp-who b{display:block}.kassp-who span{color:#646970;font-size:12px}
.kassp-pt td{padding:12px 10px;vertical-align:middle;border-top:1px solid #f0f0f1}
.kassp-pt td:first-child,.kassp-pt th:first-child{padding-left:20px;width:1%;white-space:nowrap;padding-right:28px}
.kassp-pt td:nth-child(2),.kassp-pt th:nth-child(2){width:380px}
.kassp-pill{display:inline-block;margin:0 4px 4px 0;padding:2px 9px;border-radius:999px;background:#f0f0f1;font-size:12px;color:#50575e;white-space:nowrap}
.kassp-pill.kassp-l0{color:#a7aaad;text-decoration:line-through}.kassp-pill.kassp-l1{background:#fcf9e8;color:#996800}.kassp-pill.kassp-l2{background:#edfaef;color:#007017}
.kassp-pill.kassp-full{background:#edfaef;color:#007017}.kassp-pill.kassp-scp{background:#f0f6fc;color:#2271b1}
.kassp-save{position:sticky;bottom:0;background:#f0f0f1;padding:12px 0;margin:0}
.kassp-row{display:flex;gap:8px;align-items:center;flex-wrap:wrap}
.kassp-status{display:inline-flex;align-items:center;gap:6px;font-weight:600}
.kassp-facts th{padding:6px 10px 6px 0;width:140px;font-weight:600}.kassp-facts td{padding:6px 0}
.kassp-dot{width:9px;height:9px;border-radius:50%;background:#a7aaad;display:inline-block}.kassp-dot.ok{background:#00a32a}
</style>';
});

/* výber so štítkami (rozsah, skupiny ľudí) a mazanie skupiny – len na stránke Prístupy */
add_action('admin_footer', function () {
    if ((isset($_GET['page']) ? $_GET['page'] : '') !== 'kassp-pristupy') return;
    ?><script>
(function(){
  var O=window.KASSP_OPTS||{};
  var norm=function(t){return String(t||'').toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g,'');};
  function chip(box,id,name){var c=document.createElement('span');c.className='kassp-chip';
    var h=document.createElement('input');h.type='hidden';h.name=box.dataset.name;h.value=id;c.appendChild(h);
    c.appendChild(document.createTextNode(name));var x=document.createElement('button');x.type='button';x.className='kassp-x';x.setAttribute('aria-label','Odobrať');x.textContent='×';c.appendChild(x);
    box.insertBefore(c,box.querySelector('.kassp-pin'));}
  function chosen(box){return Array.prototype.map.call(box.querySelectorAll('input[type=hidden]'),function(i){return i.value;});}
  function show(box){var inp=box.querySelector('.kassp-pin'),dr=box.querySelector('.kassp-drop'),src=O[box.dataset.src]||{},q=norm(inp.value),have=chosen(box),list=[];
    Object.keys(src).forEach(function(id){if(have.indexOf(id)<0&&norm(src[id]).indexOf(q)>=0)list.push(id);});
    dr.innerHTML=list.length?'':'<div class="kassp-none">'+(Object.keys(src).length?'Nič ďalšie nezodpovedá':'Zatiaľ nie je z čoho vyberať')+'</div>';
    list.slice(0,60).forEach(function(id,i){var b=document.createElement('button');b.type='button';b.dataset.id=id;b.textContent=src[id];if(i===0)b.className='on';dr.appendChild(b);});
    dr.hidden=false;}
  function pick(box,id){chip(box,id,(O[box.dataset.src]||{})[id]||id);var inp=box.querySelector('.kassp-pin');inp.value='';show(box);inp.focus();}
  document.querySelectorAll('.kassp-pick').forEach(function(box){
    var inp=box.querySelector('.kassp-pin'),dr=box.querySelector('.kassp-drop');
    box.addEventListener('click',function(e){var x=e.target.closest('.kassp-x');if(x){x.parentNode.remove();if(!dr.hidden)show(box);return;}
      var b=e.target.closest('.kassp-drop button');if(b){pick(box,b.dataset.id);return;}inp.focus();});
    inp.addEventListener('focus',function(){show(box);});
    inp.addEventListener('input',function(){show(box);});
    inp.addEventListener('blur',function(){setTimeout(function(){if(!box.contains(document.activeElement))dr.hidden=true;},150);});
    inp.addEventListener('keydown',function(e){
      var it=dr.querySelectorAll('button'),cur=dr.querySelector('button.on'),i=Array.prototype.indexOf.call(it,cur);
      if(e.key==='Enter'){e.preventDefault();if(cur)pick(box,cur.dataset.id);}
      else if(e.key==='ArrowDown'||e.key==='ArrowUp'){e.preventDefault();if(!it.length)return;if(cur)cur.className='';var n=it[(i+(e.key==='ArrowDown'?1:-1)+it.length)%it.length];n.className='on';n.scrollIntoView({block:'nearest'});}
      else if(e.key==='Backspace'&&!inp.value){var c=box.querySelectorAll('.kassp-chip');if(c.length)c[c.length-1].remove();}
      else if(e.key==='Escape'){dr.hidden=true;}
    });
  });
  var LV=[['hidden','bez prístupu'],['visibility','len čítať'],['edit','upravovať']];
  document.querySelectorAll('button.kassp-tg').forEach(function(b){b.addEventListener('click',function(){
    var h=b.querySelector('input'),v=(+h.value+1)%3;h.value=v;b.className='kassp-tg kassp-tg-'+v;
    b.querySelector('.dashicons').className='dashicons dashicons-'+LV[v][0];b.title=b.dataset.label+': '+LV[v][1]+' – kliknutím zmeníte';});});
  document.querySelectorAll('.kassp-trash').forEach(function(b){b.addEventListener('click',function(){
    if(!confirm('Zmazať skupinu „'+b.dataset.nm+'“? Ľuďom, ktorí ju majú, sa odoberie.'))return;
    var f=document.getElementById('kassp-acc-form'),h=document.createElement('input');h.type='hidden';h.name=b.dataset.del;h.value='1';f.appendChild(h);f.submit();});});
})();
</script><?php
});

function kassp_admin_top($title, $sub) {
    echo '<div class="wrap kassp-wrap"><div class="kassp-top"><h1>' . esc_html($title) . '</h1>'
        . '<a class="button button-primary button-hero" href="' . esc_url(kassp_app_url()) . '" target="_blank" rel="noopener">Otvoriť pracovný priestor ↗</a></div>'
        . '<p class="kassp-sub">' . $sub . '</p>';
}

/* ---------------------------------------------------------- Prehľad */
function kassp_admin_page() {
    global $wpdb; $t = kassp_table();
    $n = array();
    foreach ($wpdb->get_results("SELECT col, COUNT(*) n FROM $t WHERE deleted=0 GROUP BY col", ARRAY_A) as $r) $n[$r['col']] = (int) $r['n'];
    $url = kassp_app_url();
    kassp_admin_top('KaSS – pracovný priestor', 'Príprava podujatí: podklady, pripomienky, marketing, úlohy a tím. Adresa pre tím: <code>' . esc_html($url) . '</code>');
    $tiles = array('events' => 'podujatí', 'tasks' => 'úloh', 'comments' => 'pripomienok', 'contacts' => 'kontaktov');
    echo '<div class="kassp-grid">';
    foreach ($tiles as $c => $l) echo '<div class="kassp-stat"><b>' . (isset($n[$c]) ? $n[$c] : 0) . '</b><span>' . esc_html($l) . '</span></div>';
    echo '</div>';
    if (current_user_can('manage_options')) {
        $groups = count(kassp_acc_groups()); $key = kassp_claude_key() !== '';
        echo '<div class="kassp-links">'
            . '<a class="kassp-link" href="' . esc_url(admin_url('admin.php?page=kassp-nastavenia')) . '"><b><span class="dashicons dashicons-admin-generic"></span>Nastavenia</b><span>Kategórie platieb, typy úloh, údaje združenia</span></a>'
            . '<a class="kassp-link" href="' . esc_url(admin_url('admin.php?page=kassp-pristupy')) . '"><b><span class="dashicons dashicons-lock"></span>Prístupy</b><span>Kto čo vidí a smie meniť · skupín: ' . $groups . '</span></a>'
            . '<a class="kassp-link" href="' . esc_url(admin_url('admin.php?page=kassp-ai')) . '"><b><span class="dashicons dashicons-lightbulb"></span>AI</b><span>Napojenie na Claude · ' . ($key ? 'kľúč je nastavený' : 'kľúč nie je nastavený') . '</span></a>'
            . '<a class="kassp-link" href="' . esc_url(admin_url('admin.php?page=kassp-zaloha')) . '"><b><span class="dashicons dashicons-database"></span>Záloha</b><span>Stiahnuť zálohu dát, import</span></a>'
            . '</div>';
    }
    /* KaSS: prístup sa dá zapnúť každému účtu bez zmeny jeho roly (napr. redaktorke webu) – priama schopnosť kassp_access */
    echo '<div class="kassp-card" style="margin-top:16px"><h2>Kto má prístup</h2><p>Administrátori, používatelia s rolou <b>Tím KaSS</b> a účty, ktorým prístup zapnete nižšie (ich rola na webe sa nemení). Nový účet pridáte cez <a href="' . esc_url(admin_url('user-new.php')) . '">Používatelia → Pridať nového</a>.</p>';
    if (current_user_can('manage_options')) {
        if (isset($_GET['kassp_team'])) echo '<div class="notice notice-success inline"><p>Uložené.</p></div>';
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '"><input type="hidden" name="action" value="kassp_team">' . wp_nonce_field('kassp_team', '_wpnonce', true, false);
        echo '<table class="widefat striped" style="max-width:720px"><thead><tr><th>Účet</th><th>Rola na webe</th><th>Prístup do priestoru</th></tr></thead><tbody>';
        foreach (get_users(array('orderby' => 'display_name')) as $u) {
            $roles = implode(', ', (array) $u->roles);
            $admin = user_can($u, 'manage_options'); $byRole = in_array('kassp_team', (array) $u->roles, true);
            echo '<tr><td><b>' . esc_html($u->display_name) . '</b><br><span class="description">' . esc_html($u->user_email) . '</span></td><td>' . esc_html($roles) . '</td><td>';
            if ($admin || $byRole) echo '<span class="kassp-pill">' . ($admin ? 'administrátor' : 'Tím KaSS') . '</span>';
            else echo '<label><input type="checkbox" name="team[]" value="' . (int) $u->ID . '"' . checked(user_can($u, KASSP_CAP), true, false) . '> má prístup</label>';
            echo '</td></tr>';
        }
        echo '</tbody></table><p><label><input type="checkbox" name="notify" value="1"' . checked(kassp_notify_on(), true, false) . '> Posielať e-mailové upozornenia (nová úloha, podklad, súbor na pripomienkovanie, pripomienka)</label></p>';
        submit_button('Uložiť');
        echo '</form>';
    }
    echo '</div>';
}

/* ---------------------------------------------------------- Prístupy */
function kassp_admin_page_pristupy() {
    if (!current_user_can('manage_options')) return;
    kassp_admin_top('Prístupy', 'Skupiny s právami na jednotlivé oblasti a rozsah (vybrané projekty a podujatia); pridelenie ľuďom.');
    kassp_acc_admin_section();
    echo '</div>';
}

/* ---------------------------------------------------------- AI */
function kassp_admin_page_ai() {
    if (!current_user_can('manage_options')) return;
    kassp_admin_top('AI – napojenie na Claude', 'Načítanie grantovej výzvy a formulára žiadosti cez Claude. Kľúč je uložený len na tomto serveri, tím ho nevidí.');
    echo '<div class="kassp-card">'; kassp_claude_admin_section(); echo '</div>';
    if (function_exists('kassp_mcp_admin_section')) { echo '<div class="kassp-card">'; kassp_mcp_admin_section(); echo '</div>'; }
    if (function_exists('kassp_oauth_admin_section')) { echo '<div class="kassp-card">'; kassp_oauth_admin_section(); echo '</div>'; }
    echo '</div>';
}

/* ---------------------------------------------------------- Záloha */
function kassp_admin_page_zaloha() {
    if (!current_user_can('manage_options')) return;
    /* zvyšky dočasných záloh starého nástroja na prenos (odstránený v 1.89.0) */
    foreach (array_merge((array) glob(kassp_upload_dir() . '/zaloha-*.zip'), (array) glob(kassp_upload_dir() . '/import-*.zip')) as $x) { if (is_file($x)) @unlink($x); }
    kassp_admin_top('Záloha', 'Stiahnutie všetkých záznamov pracovného priestoru a ich import.');
    if (isset($_GET['kassp_msg'])) {
        $m = sanitize_key($_GET['kassp_msg']);
        if ($m === 'ok') echo '<div class="notice notice-success is-dismissible"><p>Import hotový – načítaných záznamov: ' . (int) $_GET['kassp_n'] . '.</p></div>';
        elseif ($m === 'big') echo '<div class="notice notice-error"><p>Súbor je väčší, ako server dovolí nahrať (' . esc_html(size_format(wp_max_upload_size())) . '). Požiadajte hosting o zvýšenie limitu <code>upload_max_filesize</code> a <code>post_max_size</code>.</p></div>';
        else echo '<div class="notice notice-error"><p>Import sa nepodaril – skontrolujte, či ste nahrali správny súbor.</p></div>';
    }
    $exp = wp_nonce_url(admin_url('admin-post.php?action=kassp_export'), 'kassp_export');
    echo '<div class="kassp-card"><h2>Stiahnuť zálohu</h2><p>Všetky záznamy (projekty, granty, podujatia, úlohy, platby, kontakty, komentáre, nastavenia) v jednom súbore JSON. Nahrané súbory (zmluvy, faktúry, obrázky) zostávajú na serveri v <code>wp-content/uploads/kassp/</code> – zálohuje ich hosting.</p>'
        . '<p><a class="button button-primary" href="' . esc_url($exp) . '"><span class="dashicons dashicons-download" style="vertical-align:text-bottom"></span> Stiahnuť zálohu dát (JSON)</a></p></div>';
    echo '<div class="kassp-card"><h2>Import dát</h2><p>Nahrajte zálohu <code>.json</code> alebo balík <code>.zip</code> (seed.json s dokumentmi). Záznamy s rovnakým ID sa prepíšu, ostatné zostanú.</p>';
    echo '<form method="post" enctype="multipart/form-data" action="' . esc_url(admin_url('admin-post.php')) . '" class="kassp-row">';
    wp_nonce_field('kassp_import');
    echo '<input type="hidden" name="action" value="kassp_import"><input type="file" name="kassp_file" accept=".zip,.json" required>';
    echo '<button class="button" onclick="return confirm(\'Importovať? Záznamy s rovnakým ID sa prepíšu.\')">Importovať</button> <span class="description">max. ' . esc_html(size_format(wp_max_upload_size())) . '</span></form></div>';
    echo '</div>';
}

/* ---------------------------------------------------------- Nastavenia (spoločné nastavenia aplikácie: záznam settings/main) */
function kassp_settings_get() {
    global $wpdb; $t = kassp_table();
    $row = $wpdb->get_row($wpdb->prepare("SELECT data,updated,deleted FROM $t WHERE col=%s AND id=%s", 'settings', 'main'), ARRAY_A);
    $d = $row && !$row['deleted'] ? json_decode($row['data'], true) : array();
    return array(is_array($d) ? $d : array(), $row ? (int) $row['updated'] : 0);
}
/* zápis ako cez aplikáciu: zlúči zmenené polia (ostatné, napr. poradie v Zabezpečení, ostanú) a posunie čas zmeny – tím ju dostane do 8 sekúnd */
function kassp_settings_save($patch) {
    global $wpdb; $t = kassp_table();
    list($d, $u) = kassp_settings_get();
    foreach ($patch as $k => $v) { if ($v === null) unset($d[$k]); else $d[$k] = $v; }
    $upd = kassp_now_ms(); if ($u >= $upd) $upd = $u + 1;
    $wpdb->replace($t, array('col' => 'settings', 'id' => 'main', 'data' => wp_json_encode((object) $d, JSON_UNESCAPED_UNICODE), 'updated' => $upd, 'deleted' => 0), array('%s', '%s', '%s', '%d', '%d'));
}
function kassp_def_cats() { return array('Honoráre', 'Materiál', 'Služby', 'Technika', 'Propagácia', 'Tlač', 'Cestovné', 'Prenájom', 'Ubytovanie', 'Občerstvenie', 'Bankové poplatky', 'Dotácia', 'Dar / sponzoring', 'Vstupné', 'Členské', 'Iné'); }
function kassp_def_ttypes() { return array('Plagát', 'Podklady', 'Grafika', 'Web/Social', 'Fotenie', 'Tlač', 'Produkcia', 'Administratíva', 'Iné'); }

function kassp_admin_page_nastavenia() {
    if (!current_user_can('manage_options')) return;
    list($s) = kassp_settings_get();
    kassp_admin_top('Nastavenia', 'Spoločné nastavenia pracovného priestoru pre celý tím. Zmeny sa tímu prejavia do niekoľkých sekúnd.');
    if (isset($_GET['kassp_st'])) echo '<div class="notice notice-success is-dismissible"><p>Nastavenia sú uložené.</p></div>';
    $cats = !empty($s['cats']) && is_array($s['cats']) ? $s['cats'] : kassp_def_cats();
    $tt = !empty($s['ttypes']) && is_array($s['ttypes']) ? $s['ttypes'] : kassp_def_ttypes();
    echo '<div class="kassp-card"><h2>Organizácia</h2><table class="form-table kassp-facts" role="presentation"><tbody>'
        . '<tr><th>Názov</th><td>Kultúrne a spoločenské stredisko Prievidza</td></tr><tr><th>Sídlo</th><td>Prievidza</td></tr>'
        . '</tbody></table><p class="description">Tieto údaje sa používajú v zmluvách. Ak sa zmenia, dajte vedieť – upravia sa v programe.</p></div>';
    echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
    wp_nonce_field('kassp_settings');
    echo '<input type="hidden" name="action" value="kassp_settings">';
    echo '<div class="kassp-gbody" style="padding:0;gap:16px"><div class="kassp-card" style="margin:0"><h2>Kategórie výdavkov a príjmov</h2><p class="description">Jedna kategória na riadok. Kategórie, ktoré tím použije pri platbách alebo ako časti programu podujatí, sa v aplikácii ponúknu aj tak.</p>'
        . '<textarea name="cats" rows="14" style="width:100%;margin-top:8px">' . esc_textarea(implode("\n", $cats)) . '</textarea></div>'
        . '<div class="kassp-card" style="margin:0"><h2>Typy úloh</h2><p class="description">Jeden typ na riadok.</p>'
        . '<textarea name="ttypes" rows="14" style="width:100%;margin-top:8px">' . esc_textarea(implode("\n", $tt)) . '</textarea></div></div>';
    echo '<p class="kassp-save"><button class="button button-primary button-large">Uložiť nastavenia</button></p></form></div>';
}

add_action('admin_post_kassp_team', function () {
    if (!current_user_can('manage_options') || !check_admin_referer('kassp_team')) wp_die('Bez oprávnenia.');
    $on = array_map('intval', isset($_POST['team']) ? (array) $_POST['team'] : array());
    foreach (get_users() as $u) {
        if (user_can($u, 'manage_options') || in_array('kassp_team', (array) $u->roles, true)) continue;
        if (in_array((int) $u->ID, $on, true)) $u->add_cap(KASSP_CAP); else $u->remove_cap(KASSP_CAP);
    }
    update_option('kassp_notify_on', empty($_POST['notify']) ? '0' : '1', false);
    wp_safe_redirect(admin_url('admin.php?page=kassp&kassp_team=1')); exit;
});

add_action('admin_post_kassp_settings', function () {
    if (!current_user_can('manage_options')) wp_die('Forbidden');
    check_admin_referer('kassp_settings');
    $lines = function ($k) {
        $o = array();
        foreach (preg_split('/\r\n|\r|\n/', (string) wp_unslash(isset($_POST[$k]) ? $_POST[$k] : '')) as $l) { $l = sanitize_text_field($l); if ($l !== '' && !in_array($l, $o, true)) $o[] = $l; }
        return $o;
    };
    $cats = $lines('cats'); $tt = $lines('ttypes');
    kassp_settings_save(array(
        'cats' => $cats && $cats !== kassp_def_cats() ? $cats : null,       /* zhodné s predvolenými = neukladať (aplikácia ich doplní sama) */
        'ttypes' => $tt && $tt !== kassp_def_ttypes() ? $tt : null,
    ));
    wp_safe_redirect(add_query_arg('kassp_st', '1', admin_url('admin.php?page=kassp-nastavenia'))); exit;
});
