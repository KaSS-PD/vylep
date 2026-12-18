<?php
/**
 * KaSS – napojenie na Claude (Anthropic API).
 * Kľúč je uložený len na serveri (option kassp_claude_key), prehliadač ho nikdy nedostane.
 * Volanie ide priamo cez HTTP (wp_remote_post), lebo plugin sa inštaluje bez Composera a musí bežať aj na PHP 7.4.
 */
if (!defined('ABSPATH')) exit;

define('KASSP_CLAUDE_MODEL', 'claude-haiku-5-5');   /* od 2.1.6 najlacnejší model (želanie majiteľa) – výzvu a formulár žiadosti prečíta za zlomok ceny; do 2.1.5 claude-opus-5-5 */
define('KASSP_CLAUDE_URL', 'https://api.anthropic.com/v1/messages');

function kassp_claude_key() { return trim((string) get_option('kassp_claude_key', '')); }
function kassp_claude_masked() { $k = kassp_claude_key(); return $k === '' ? '' : substr($k, 0, 7) . '…' . substr($k, -4); }

/**
 * Jedna požiadavka na Claude so štruktúrovanou odpoveďou (JSON podľa $schema).
 * Vráti array('data' => …, 'usage' => …, 'model' => …) alebo WP_Error so zrozumiteľnou správou.
 */
function kassp_claude_call($content, $system, $schema, $effort = 'medium', $max_tokens = 16000) {
    $key = kassp_claude_key();
    if ($key === '') return new WP_Error('ai_no_key', 'Napojenie na Claude nie je nastavené – administrátor musí vložiť API kľúč (WordPress → KaSS).', array('status' => 400));
    if (function_exists('set_time_limit')) @set_time_limit(300);
    $body = array(
        'model' => KASSP_CLAUDE_MODEL,
        'max_tokens' => $max_tokens,
        'system' => $system,
        'output_config' => array('effort' => $effort, 'format' => array('type' => 'json_schema', 'schema' => $schema)),
        /* bez 'fallbacks': Claude Haiku 5.5 náhradný model pri odmietnutí nemá (odmietnutie vráti chybu nižšie); premýšľanie je zapnuté samo, riadi ho effort */
        'messages' => array(array('role' => 'user', 'content' => $content)),
    );
    $headers = array('content-type' => 'application/json', 'x-api-key' => $key, 'anthropic-version' => '2026-10-21');
    $res = wp_remote_post(KASSP_CLAUDE_URL, array('timeout' => 290, 'headers' => $headers, 'body' => wp_json_encode($body)));
    $code = is_wp_error($res) ? 0 : (int) wp_remote_retrieve_response_code($res);
    $j = is_wp_error($res) ? null : json_decode((string) wp_remote_retrieve_body($res), true);
    if (is_wp_error($res)) return new WP_Error('ai_net', 'Nepodarilo sa spojiť s Claude (' . $res->get_error_message() . '). Skúste znova; ak to trvá dlho, hosting môže mať nízky časový limit.', array('status' => 502));
    if ($code >= 400 || !is_array($j)) {
        $type = is_array($j) ? (string) ($j['error']['type'] ?? '') : '';
        $msg  = is_array($j) ? (string) ($j['error']['message'] ?? '') : '';
        if ($code === 401 || $type === 'authentication_error') $t = 'API kľúč je neplatný alebo zrušený – vložte nový v administrácii WordPressu.';
        elseif ($code === 402 || $type === 'billing_error') $t = 'Na účte Claude Console chýba kredit alebo je dosiahnutý limit výdavkov.';
        elseif ($code === 403 || $type === 'permission_error') $t = 'Kľúč nemá oprávnenie na túto požiadavku.';
        elseif ($code === 429 || $type === 'rate_limit_error') $t = 'Príliš veľa požiadaviek naraz – skúste o minútu.';
        elseif ($code === 529 || $code >= 500 || $type === 'overloaded_error') $t = 'Claude je práve preťažený – skúste o chvíľu znova.';
        elseif ($code === 413 || $type === 'request_too_large') $t = 'Dokument je príliš veľký na spracovanie.';
        else $t = 'Claude požiadavku neprijal' . ($msg ? ': ' . $msg : '.');
        return new WP_Error('ai_api', $t, array('status' => 502, 'code' => $code, 'type' => $type));
    }
    $stop = (string) ($j['stop_reason'] ?? '');
    if ($stop === 'refusal') return new WP_Error('ai_refusal', 'Claude tento dokument odmietol spracovať. Skúste iný súbor alebo odkaz, prípadne údaje doplňte ručne.', array('status' => 422));
    if ($stop === 'max_tokens') return new WP_Error('ai_long', 'Odpoveď bola príliš dlhá a nedokončila sa – skúste kratší dokument.', array('status' => 422));
    $text = '';
    foreach ((array) ($j['content'] ?? array()) as $b) { if (($b['type'] ?? '') === 'text') $text .= (string) ($b['text'] ?? ''); }
    $data = json_decode($text, true);
    if (!is_array($data)) return new WP_Error('ai_json', 'Odpoveď od Claude sa nepodarilo prečítať.', array('status' => 502));
    return array('data' => $data, 'usage' => $j['usage'] ?? array(), 'model' => (string) ($j['model'] ?? ''));
}

/** Obsah pre Claude z nahraného súboru (podľa id v kassp_assets) – PDF, obrázok alebo text. */
function kassp_claude_asset_block($id) {
    $id = preg_replace('/[^0-9a-f]/', '', strtolower((string) $id));
    $map = get_option('kassp_assets', array());
    if (!$id || empty($map[$id])) return new WP_Error('not_found', 'Súbor sa nenašiel.', array('status' => 404));
    $path = kassp_upload_dir() . '/' . basename($map[$id]['file']);
    if (!is_readable($path)) return new WP_Error('not_found', 'Súbor sa nenašiel.', array('status' => 404));
    if (filesize($path) > 30 * 1024 * 1024) return new WP_Error('too_big', 'Súbor je väčší ako 30 MB.', array('status' => 400));
    $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
    $mime = (string) $map[$id]['type'];
    if ($ext === 'pdf' || $mime === 'application/pdf') return array('type' => 'document', 'source' => array('type' => 'base64', 'media_type' => 'application/pdf', 'data' => base64_encode(file_get_contents($path))));
    $img = array('jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp', 'gif' => 'image/gif');
    if (isset($img[$ext])) return array('type' => 'image', 'source' => array('type' => 'base64', 'media_type' => $img[$ext], 'data' => base64_encode(file_get_contents($path))));
    if ($ext === 'txt' || $ext === 'csv') return array('type' => 'text', 'text' => (string) file_get_contents($path));
    return new WP_Error('unsupported', 'Tento typ súboru Claude neprečíta – uložte ho ako PDF.', array('status' => 400));
}

/** Obsah pre Claude z verejnej stránky alebo PDF na webe (wp_safe_remote_get nepustí na interné adresy). */
function kassp_claude_url_block($url) {
    $url = esc_url_raw(trim((string) $url));
    if (!preg_match('#^https?://#i', $url)) return new WP_Error('bad_url', 'Zadajte celý odkaz začínajúci https://', array('status' => 400));
    $res = wp_safe_remote_get($url, array('timeout' => 30, 'redirection' => 5, 'limit_response_size' => 30 * 1024 * 1024,
        'headers' => array('User-Agent' => 'Mozilla/5.0 (compatible; KaSS-Priestor)', 'Accept-Language' => 'sk,en;q=0.8')));
    if (is_wp_error($res) || (int) wp_remote_retrieve_response_code($res) >= 400) return new WP_Error('fetch_failed', 'Stránku sa nepodarilo otvoriť. Ak je výzva za prihlásením do grantového systému, stiahnite ju ako PDF a nahrajte.', array('status' => 502));
    $ct = strtolower((string) wp_remote_retrieve_header($res, 'content-type'));
    $body = (string) wp_remote_retrieve_body($res);
    if (strpos($ct, 'application/pdf') !== false || substr($body, 0, 5) === '%PDF-') return array('type' => 'document', 'source' => array('type' => 'base64', 'media_type' => 'application/pdf', 'data' => base64_encode($body)));
    $body = preg_replace('#<(script|style|noscript|svg)[^>]*>.*?</\1>#is', ' ', $body);
    $text = html_entity_decode(wp_strip_all_tags($body), ENT_QUOTES, 'UTF-8');
    $text = trim(preg_replace('/[ \t]+/u', ' ', preg_replace('/\s*\n\s*/u', "\n", $text)));
    if (mb_strlen($text) < 200) return new WP_Error('empty_page', 'Na stránke sa nenašiel text dokumentu (možno je za prihlásením alebo sa načítava až v prehliadači). Stiahnite dokument ako PDF a nahrajte ho.', array('status' => 422));
    if (mb_strlen($text) > 400000) return new WP_Error('too_long', 'Stránka je príliš dlhá. Stiahnite samotný dokument ako PDF a nahrajte ho.', array('status' => 422));
    return array('type' => 'text', 'text' => "Text stránky " . $url . ":\n\n" . $text);
}

/** Schéma údajov o výzve – zodpovedá poliam grantu v aplikácii. */
function kassp_claude_call_schema() {
    /* API dovolí najviac 16 polí s „anyOf“/null – texty a dátumy sú preto vždy text (chýbajúci = ""), „nič“ (null) majú len sumy */
    $s = array('type' => 'string');
    $d = array('type' => 'string', 'description' => 'RRRR-MM-DD alebo prázdny text');
    $n = array('anyOf' => array(array('type' => 'number'), array('type' => 'null')));
    $p = array(
        'provider' => $s, 'program' => $s, 'callNo' => $s, 'callUrl' => $s,
        'callOpen' => $d, 'submitTo' => $d, 'spendFrom' => $d, 'realFrom' => $d, 'realTo' => $d, 'settleDue' => $d,
        'callMin' => $n, 'callMax' => $n, 'cofinPct' => $s,
        'callApplicants' => $s, 'callPurpose' => $s, 'callAttach' => $s, 'callText' => $s,
    );
    return array('type' => 'object', 'properties' => $p, 'required' => array_keys($p), 'additionalProperties' => false);
}

function kassp_claude_call_system() {
    return "Pomáhaš občianskemu združeniu KaSS (kultúra, Prievidza) spracovať grantové výzvy. Z výzvy vytiahni údaje do daných polí.\n"
        . "- Vypĺňaj len to, čo vo výzve naozaj je. Ak údaj chýba alebo si nie si istý, daj prázdny text \"\" (pri sumách null) – nehádaj.\n"
        . "- Dátumy vo formáte RRRR-MM-DD. Sumy v eurách ako číslo (bez meny a medzier).\n"
        . "- provider: kto dotáciu poskytuje (napr. Fond na podporu umenia). program: názov programu/podprogramu. callNo: označenie výzvy.\n"
        . "- callOpen/submitTo: od kedy a do kedy sa podávajú žiadosti. spendFrom: od kedy možno čerpať (oprávnenosť výdavkov). realFrom/realTo: obdobie realizácie projektu. settleDue: termín vyúčtovania.\n"
        . "- callMin/callMax: najnižšia a najvyššia možná dotácia na jednu žiadosť. cofinPct: povinné spolufinancovanie, krátko (napr. „5 % z rozpočtu“).\n"
        . "- callApplicants: kto môže žiadať. callPurpose: na čo možno dotáciu použiť a čo je neoprávnené. callAttach: povinné prílohy a podmienky ako odrážky. callText: hodnotiace kritériá a ďalšie dôležité poznámky.\n"
        . "- Texty píš po slovensky, vecne a stručne (odrážky „- “), bez úvodných fráz.";
}

/** Schéma častí formulára žiadosti – zodpovedá appSections grantu (title, hint, limit, body). */
function kassp_claude_app_schema() {
    $sec = array('type' => 'object', 'properties' => array(
        'title' => array('type' => 'string'),
        'hint'  => array('type' => 'string'),
        'limit' => array('anyOf' => array(array('type' => 'integer'), array('type' => 'null'))),
        'body'  => array('type' => 'string'),
        /* od 2.1.13: polia pod jedným nadpisom (riadky tabuľky, podotázky) ako bloky jednej časti */
        'blocks' => array('type' => 'array', 'items' => array('type' => 'object', 'properties' => array(
            'title' => array('type' => 'string'),
            'limit' => array('anyOf' => array(array('type' => 'integer'), array('type' => 'null'))),
            'body'  => array('type' => 'string'),
        ), 'required' => array('title', 'limit', 'body'), 'additionalProperties' => false)),
    ), 'required' => array('title', 'hint', 'limit', 'body', 'blocks'), 'additionalProperties' => false);
    return array('type' => 'object', 'properties' => array('sections' => array('type' => 'array', 'items' => $sec)), 'required' => array('sections'), 'additionalProperties' => false);
}

function kassp_claude_app_system() {
    return "Pomáhaš občianskemu združeniu KaSS (kultúra, Prievidza) písať grantové žiadosti. Dostaneš formulár žiadosti (vzor z grantového systému alebo vyplnenú žiadosť) a vypíšeš jeho časti, do ktorých žiadateľ píše vlastný text.\n"
        . "- Vypíš všetky polia, do ktorých žiadateľ píše text – dlhé (napr. Popis projektu, Ciele, Cieľové skupiny, Harmonogram, Propagácia, Udržateľnosť) aj krátke (napr. Názov projektu, Miesto realizácie). Vynechaj len identifikačné údaje žiadateľa (IČO, adresa, banka, štatutár), tabuľky rozpočtu, zaškrtávacie polia a prílohy.\n"
        . "- Zachovaj štruktúru formulára: časť = nadpis alebo otázka formulára, v presne takom poradí, v akom idú vo formulári – nič nepresúvaj. title: názov presne podľa formulára (bez čísla, ak je len poradové).\n"
        . "- Ak má nadpis pod sebou viac polí (napr. tabuľka, kde je každý riadok jedna skupina – veková kategória s počtom a opisom –, alebo viac podotázok pod jedným nadpisom), je to JEDNA časť a jej polia vypíš ako blocks v poradí formulára: title bloku = názov riadku alebo podotázky aj s krátkymi údajmi z riadku (napr. „deti do 6 rokov – 120 účastníkov“), body = text poľa podľa pravidiel nižšie, limit ako pri časti. Vtedy je body časti \"\" a limit null. Časť s jedným poľom má blocks [] a text v body.\n"
        . "- hint: čo má časť podľa formulára obsahovať (otázka alebo pokyn), stručne, po slovensky.\n"
        . "- limit: najväčší povolený počet znakov, ak ho formulár uvádza; inak null. Ak je limit v slovách alebo stranách, daj null a uveď ho v hint.\n"
        . "- body: celé znenie, ktoré je v poli už vyplnené (pri vyplnenej žiadosti) – doslova, slovo od slova, nič neskracuj, nezhŕňaj ani neopravuj a nevynechaj žiadnu vetu; zachovaj odseky a odrážky (každý odsek a odrážka na novom riadku). Pri prázdnom vzore \"\". Nič si nevymýšľaj.";
}

/** Schéma zmluvy o dotácii (od 2.1.12): celé znenie po článkoch, záväzky prijímateľa a údaje grantu. */
function kassp_claude_contract_schema() {
    $s = array('type' => 'string');
    $d = array('type' => 'string', 'description' => 'RRRR-MM-DD alebo prázdny text');
    $n = array('anyOf' => array(array('type' => 'number'), array('type' => 'null')));
    $art = array('type' => 'object', 'properties' => array('title' => $s, 'body' => $s), 'required' => array('title', 'body'), 'additionalProperties' => false);
    $duty = array('type' => 'object', 'properties' => array(
        'what' => $s, 'due' => $d, 'when' => $s, 'article' => $s,
        'kind' => array('type' => 'string', 'enum' => array('termin', 'publicita', 'financie', 'sprava', 'zmeny', 'ine')),
    ), 'required' => array('what', 'due', 'when', 'article', 'kind'), 'additionalProperties' => false);
    $f = array('contractNo' => $s, 'approved' => $n, 'spendFrom' => $d, 'realFrom' => $d, 'realTo' => $d, 'settleDue' => $d, 'cofinReq' => $n, 'shiftPct' => $n);
    return array('type' => 'object', 'properties' => array(
        'articles' => array('type' => 'array', 'items' => $art),
        'duties' => array('type' => 'array', 'items' => $duty),
        'fields' => array('type' => 'object', 'properties' => $f, 'required' => array_keys($f), 'additionalProperties' => false),
    ), 'required' => array('articles', 'duties', 'fields'), 'additionalProperties' => false);
}

function kassp_claude_contract_system() {
    return "Pomáhaš občianskemu združeniu KaSS (kultúra, Prievidza) so zmluvami o poskytnutí dotácie alebo grantu. KaSS je PRIJÍMATEĽ. Dostaneš zmluvu (prípadne aj jej dodatky) a pripravíš tri veci.\n"
        . "1) articles – celé znenie zmluvy po článkoch, v poradí ako v dokumente. Úvod so zmluvnými stranami je prvá časť (title „Zmluvné strany“). Každý článok je jedna časť: title = číslo a nadpis článku (napr. „Článok III – Práva a povinnosti prijímateľa“), body = celý text článku doslova, slovo od slova, vrátane číslovaných bodov; nič neskracuj, nezhŕňaj, neopravuj a nevynechaj. Zachovaj odseky a body (každý na novom riadku, medzi odsekmi prázdny riadok). Podpisy a pečiatky vynechaj. Prílohy, ktoré sú v dokumente, sú ďalšie časti. Pri viacerých dokumentoch (zmluva a dodatky) začni každý ďalší dokument časťou s jeho názvom (napr. „Dodatok č. 1“) a pokračuj jeho článkami.\n"
        . "2) duties – všetky povinnosti PRIJÍMATEĽA (KaSS), teda k čomu sme sa zaviazali; povinnosti poskytovateľa nie. Každá povinnosť zvlášť, žiadna dvakrát. what: čo treba urobiť alebo dodržať, stručne po slovensky ako úloha s neurčitkom (napr. „Predložiť vyúčtovanie dotácie“, „Uvádzať logo poskytovateľa na všetkých propagačných materiáloch“). due: konkrétny dátum RRRR-MM-DD, ak zo zmluvy vyplýva – aj vypočítaný (napr. 30 dní po skončení realizácie); inak prázdny text. when: kedy, slovami (napr. „do 30 dní od ukončenia projektu“, „priebežne“, „do 15 dní od zmeny“, „10 rokov“); ak je len dátum, zopakuj ho slovami. article: kde to je (napr. „čl. V ods. 3“). kind: termin = termíny realizácie, odovzdania, podpisu; publicita = logo, texty, označovanie, propagácia; financie = účel a oprávnenosť výdavkov, účet, doklady, vrátenie dotácie, spolufinancovanie; sprava = vyúčtovanie, záverečná a priebežné správy, výstupy; zmeny = oznamovanie zmien a súhlasy poskytovateľa; ine = kontrola, archivácia, ostatné.\n"
        . "3) fields – údaje zo zmluvy: contractNo číslo zmluvy (registrácie), approved poskytnutá suma v eurách (číslo), spendFrom od kedy sú výdavky oprávnené, realFrom a realTo obdobie realizácie, settleDue termín vyúčtovania (dátum, aj vypočítaný), cofinReq povinné spolufinancovanie v eurách (číslo), shiftPct povolený presun medzi položkami rozpočtu v percentách (číslo). Čo v zmluve nie je, nechaj prázdne (pri číslach null) – nehádaj.\n"
        . "Dátumy vo formáte RRRR-MM-DD. Nič si nevymýšľaj.";
}

add_action('rest_api_init', function () {
    $perm = function () { return current_user_can(KASSP_CAP); };
    /* Načítanie výzvy: { asset: id nahraného súboru } alebo { url: odkaz } → navrhované údaje (nič sa neukladá) */
    register_rest_route('kassp/v1', '/ai/vyzva', array(
        'methods' => 'POST', 'permission_callback' => $perm,
        'callback' => function (WP_REST_Request $r) {
            if (function_exists('kassp_acc_can') && !kassp_acc_can('granty', 2)) return new WP_Error('forbidden', 'Na načítanie cez Claude treba právo upravovať granty.', array('status' => 403));
            $lock = 'kassp_ai_busy_' . get_current_user_id();
            if (get_transient($lock)) return new WP_Error('busy', 'Claude ešte číta predchádzajúci dokument – počkajte, kým skončí.', array('status' => 429));
            $block = $r->get_param('asset') ? kassp_claude_asset_block($r->get_param('asset')) : kassp_claude_url_block($r->get_param('url'));
            if (is_wp_error($block)) return $block;
            set_transient($lock, 1, 300);
            $content = array($block, array('type' => 'text', 'text' => 'Toto je grantová výzva. Vytiahni z nej údaje podľa pokynov. Dnešný dátum: ' . wp_date('Y-m-d') . '.'));
            $out = kassp_claude_call($content, kassp_claude_call_system(), kassp_claude_call_schema(), 'high', 16000);   /* high: pri Haiku presnejšie čítanie podmienok a termínov, odpoveď je krátka */
            delete_transient($lock);
            if (is_wp_error($out)) return $out;
            return array('fields' => $out['data'], 'usage' => $out['usage'], 'model' => $out['model']);
        },
    ));
    /* Načítanie formulára žiadosti: { asset } alebo { url } → navrhnuté časti žiadosti (nič sa neukladá) */
    register_rest_route('kassp/v1', '/ai/ziadost', array(
        'methods' => 'POST', 'permission_callback' => $perm,
        'callback' => function (WP_REST_Request $r) {
            if (function_exists('kassp_acc_can') && !kassp_acc_can('granty', 2)) return new WP_Error('forbidden', 'Na načítanie cez Claude treba právo upravovať granty.', array('status' => 403));
            $lock = 'kassp_ai_busy_' . get_current_user_id();
            if (get_transient($lock)) return new WP_Error('busy', 'Claude ešte číta predchádzajúci dokument – počkajte, kým skončí.', array('status' => 429));
            $block = $r->get_param('asset') ? kassp_claude_asset_block($r->get_param('asset')) : kassp_claude_url_block($r->get_param('url'));
            if (is_wp_error($block)) return $block;
            set_transient($lock, 1, 300);
            $content = array($block, array('type' => 'text', 'text' => 'Toto je formulár grantovej žiadosti. Vypíš všetky jeho polia v poradí formulára a pri vyplnenej žiadosti celé ich znenie doslova, podľa pokynov.'));
            $out = kassp_claude_call($content, kassp_claude_app_system(), kassp_claude_app_schema(), 'medium', 64000);   /* celé znenie všetkých polí – dosť miesta aj pre dlhú vyplnenú žiadosť */
            delete_transient($lock);
            if (is_wp_error($out)) return $out;
            $sec = isset($out['data']['sections']) && is_array($out['data']['sections']) ? $out['data']['sections'] : array();
            return array('sections' => $sec, 'usage' => $out['usage'], 'model' => $out['model']);
        },
    ));
    /* Načítanie zmluvy (od 2.1.12): { assets: [id, …] } (zmluva a dodatky, najviac 5) alebo { asset } alebo { url } → znenie, záväzky, údaje (nič sa neukladá) */
    register_rest_route('kassp/v1', '/ai/zmluva', array(
        'methods' => 'POST', 'permission_callback' => $perm,
        'callback' => function (WP_REST_Request $r) {
            if (function_exists('kassp_acc_can') && !kassp_acc_can('granty', 2)) return new WP_Error('forbidden', 'Na načítanie cez Claude treba právo upravovať granty.', array('status' => 403));
            $lock = 'kassp_ai_busy_' . get_current_user_id();
            if (get_transient($lock)) return new WP_Error('busy', 'Claude ešte číta predchádzajúci dokument – počkajte, kým skončí.', array('status' => 429));
            $ids = $r->get_param('assets'); $ids = is_array($ids) ? $ids : array();
            if ($r->get_param('asset')) $ids[] = $r->get_param('asset');
            $ids = array_slice(array_values(array_unique(array_filter(array_map('strval', $ids)))), 0, 5);
            $content = array(); $size = 0;
            foreach ($ids as $id) {
                $b = kassp_claude_asset_block($id);
                if (is_wp_error($b)) return $b;
                if (isset($b['source']['data'])) $size += strlen($b['source']['data']);
                $content[] = $b;
            }
            if ($r->get_param('url')) { $b = kassp_claude_url_block($r->get_param('url')); if (is_wp_error($b)) return $b; $content[] = $b; }
            if (!$content) return new WP_Error('no_source', 'Vyberte zmluvu (PDF) alebo vložte odkaz.', array('status' => 400));
            if ($size > 28 * 1024 * 1024) return new WP_Error('too_big', 'Dokumenty sú spolu príliš veľké – načítajte zmluvu a dodatky po jednom.', array('status' => 400));
            set_transient($lock, 1, 300);
            $content[] = array('type' => 'text', 'text' => (count($content) > 1 ? 'Toto je zmluva o poskytnutí dotácie a jej dodatky (v poradí, ako idú).' : 'Toto je zmluva o poskytnutí dotácie.') . ' Prijímateľ je KaSS. Priprav celé znenie, záväzky a údaje podľa pokynov. Dnešný dátum: ' . wp_date('Y-m-d') . '.');
            $out = kassp_claude_call($content, kassp_claude_contract_system(), kassp_claude_contract_schema(), 'medium', 64000);   /* celé znenie zmluvy – dosť miesta aj pre dlhú zmluvu s dodatkami */
            delete_transient($lock);
            if (is_wp_error($out)) return $out;
            $D = $out['data'];
            return array('articles' => isset($D['articles']) && is_array($D['articles']) ? $D['articles'] : array(), 'duties' => isset($D['duties']) && is_array($D['duties']) ? $D['duties'] : array(),
                'fields' => isset($D['fields']) && is_array($D['fields']) ? $D['fields'] : array(), 'usage' => $out['usage'], 'model' => $out['model']);
        },
    ));
});

/* ------------------------------------------------------- administrácia */

function kassp_claude_admin_section() {
    if (!current_user_can('manage_options')) return;
    if (isset($_GET['kassp_ai'])) {
        $m = sanitize_key($_GET['kassp_ai']);
        $txt = array('saved' => array('success', 'Kľúč je uložený.'), 'removed' => array('success', 'Kľúč je odstránený.'), 'ok' => array('success', 'Spojenie funguje – Claude odpovedal.'), 'empty' => array('error', 'Vložte kľúč.'));
        if (isset($txt[$m])) echo '<div class="notice notice-' . $txt[$m][0] . '"><p>' . esc_html($txt[$m][1]) . '</p></div>';
        elseif ($m === 'err') echo '<div class="notice notice-error"><p>' . esc_html((string) get_transient('kassp_ai_test_err')) . '</p></div>';
    }
    echo '<p>Pracovný priestor vie s pomocou Claude prečítať grantovú výzvu a formulár žiadosti (neskôr aj zmluvu) a navrhnúť údaje. Kľúč vytvoríte na <a href="https://platform.claude.com/settings/keys" target="_blank" rel="noopener">platform.claude.com → API keys</a> (ideálne cez servisný účet a bez dátumu vypršania). Je uložený len na tomto serveri, tím ho nevidí. Platí sa za použitie podľa cenníka Anthropic; v Claude Console si môžete nastaviť mesačný limit výdavkov.</p>';
    $mask = kassp_claude_masked();
    echo '<p>Stav: ' . ($mask ? 'kľúč je uložený (<code>' . esc_html($mask) . '</code>), model <code>' . esc_html(KASSP_CLAUDE_MODEL) . '</code>' : '<b>kľúč nie je nastavený</b>') . '</p>';
    echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" style="display:flex;gap:8px;align-items:center;flex-wrap:wrap">';
    wp_nonce_field('kassp_claude');
    echo '<input type="hidden" name="action" value="kassp_claude"><input type="password" name="kassp_key" autocomplete="off" placeholder="' . ($mask ? 'nový kľúč (nahradí uložený)' : 'sk-ant-…') . '" style="width:360px"> ';
    echo '<button class="button button-primary" name="kassp_do" value="save">Uložiť kľúč</button>';
    if ($mask) echo ' <button class="button" name="kassp_do" value="test">Vyskúšať spojenie</button> <button class="button" name="kassp_do" value="remove" onclick="return confirm(\'Odstrániť kľúč? Načítanie výziev prestane fungovať.\')">Odstrániť kľúč</button>';
    echo '</form>';
}

add_action('admin_post_kassp_claude', function () {
    if (!current_user_can('manage_options')) wp_die('Forbidden');
    check_admin_referer('kassp_claude');
    $do = sanitize_key($_POST['kassp_do'] ?? '');
    $back = admin_url('admin.php?page=kassp-ai');
    if ($do === 'remove') { delete_option('kassp_claude_key'); wp_safe_redirect(add_query_arg('kassp_ai', 'removed', $back)); exit; }
    if ($do === 'save') {
        $k = trim(wp_unslash((string) ($_POST['kassp_key'] ?? '')));
        if ($k === '') { wp_safe_redirect(add_query_arg('kassp_ai', 'empty', $back)); exit; }
        update_option('kassp_claude_key', $k, false);
        wp_safe_redirect(add_query_arg('kassp_ai', 'saved', $back)); exit;
    }
    if ($do === 'test') {
        $schema = array('type' => 'object', 'properties' => array('ok' => array('type' => 'boolean')), 'required' => array('ok'), 'additionalProperties' => false);
        $r = kassp_claude_call(array(array('type' => 'text', 'text' => 'Toto je skúška spojenia. Odpovedz ok: true.')), 'Odpovedáš len skúšobným JSON.', $schema, 'low', 2000);
        if (is_wp_error($r)) { set_transient('kassp_ai_test_err', $r->get_error_message(), 300); wp_safe_redirect(add_query_arg('kassp_ai', 'err', $back)); exit; }
        wp_safe_redirect(add_query_arg('kassp_ai', 'ok', $back)); exit;
    }
    wp_safe_redirect($back); exit;
});
