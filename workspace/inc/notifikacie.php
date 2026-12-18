<?php
/**
 * KaSS – e-mailové upozornenia (od 1.0.0).
 *
 * Volá sa po každom úspešnom zápise cez REST /doc (kass-priestor.php). Posiela krátky e-mail cez wp_mail:
 *  - úloha dostala nového zodpovedného → jemu,
 *  - podklad v podujatí dostal nového človeka (pole who) → jemu,
 *  - do výstupu podkladu pribudol súbor alebo odkaz → ľuďom podujatia (na pripomienkovanie),
 *  - nová pripomienka/komentár k podujatiu → ľuďom podujatia; k úlohe → zodpovednému a autorovi úlohy.
 * „Ľudia podujatia“ = zodpovedný za podujatie, ľudia pri podkladoch, Tím v záložke Tím, zodpovední za úlohy podujatia
 * a tí, čo už k podujatiu písali. Upozornenie dostane len účet vo WordPresse s prístupom do priestoru, nikdy autor zmeny.
 * Vypína sa voľbou kassp_notify_on = 0.
 */
if (!defined('ABSPATH')) exit;

function kassp_notify_on() { return get_option('kassp_notify_on', '1') !== '0'; }

/** Hodnota človeka v aplikácii (wp_5, c:<kontakt>, ~Meno) → WP používateľ s prístupom, alebo null. */
function kassp_notify_user($v) {
    $v = (string) $v;
    if ($v === '') return null;
    $u = null;
    if (strpos($v, 'wp_') === 0) {
        $u = get_userdata((int) substr($v, 3));
    } elseif (strpos($v, 'c:') === 0) {
        $c = kassp_notify_doc('contacts', substr($v, 2));
        if ($c) {
            $w = isset($c['wpUser']) ? (string) $c['wpUser'] : '';
            if (strpos($w, 'wp_') === 0) $u = get_userdata((int) substr($w, 3));
            elseif (!empty($c['email'])) $u = get_user_by('email', trim((string) $c['email']));
        }
    }
    return ($u && user_can($u, KASSP_CAP)) ? $u : null;
}

function kassp_notify_doc($col, $id) {
    global $wpdb; $t = kassp_table();
    $raw = $wpdb->get_var($wpdb->prepare("SELECT data FROM $t WHERE col=%s AND id=%s AND deleted=0", $col, (string) $id));
    $d = $raw ? json_decode($raw, true) : null;
    return is_array($d) ? $d : null;
}

/** Všetci ľudia podujatia ako hodnoty človeka (wp_…, c:…). */
function kassp_notify_event_people($eid, $ev) {
    global $wpdb; $t = kassp_table();
    $P = array();
    if (!empty($ev['lead'])) $P[] = $ev['lead'];
    if (!empty($ev['roles']) && is_array($ev['roles'])) foreach ($ev['roles'] as $cid => $r) $P[] = 'c:' . $cid;
    if (!empty($ev['podklady']['items']) && is_array($ev['podklady']['items'])) {
        foreach ($ev['podklady']['items'] as $it) if (!empty($it['who'])) $P[] = $it['who'];
    }
    $rows = $wpdb->get_col($wpdb->prepare("SELECT data FROM $t WHERE col IN ('tasks','comments') AND deleted=0 AND (data LIKE %s OR data LIKE %s)",
        '%"eventId":"' . $wpdb->esc_like($eid) . '"%', '%"parent":"events:' . $wpdb->esc_like($eid) . '"%'));
    foreach ($rows as $raw) {
        $d = json_decode($raw, true); if (!is_array($d)) continue;
        if (!empty($d['assignee'])) $P[] = $d['assignee'];
        if (!empty($d['by'])) $P[] = $d['by'];
    }
    return $P;
}

/** Pošle e-mail zoznamu ľudí (hodnoty človeka), bez autora zmeny a bez duplicít. */
function kassp_notify_send($people, $subject, $lines, $eid = '') {
    $me = get_current_user_id(); $sent = array();
    $url = kassp_app_url();
    if ($eid !== '') $url = add_query_arg('pod', rawurlencode($eid), $url);
    $who = wp_get_current_user();
    $author = $who && $who->ID ? (trim($who->first_name . ' ' . $who->last_name) ?: $who->display_name) : 'Niekto';
    foreach ((array) $people as $p) {
        $u = kassp_notify_user($p);
        if (!$u || (int) $u->ID === (int) $me || isset($sent[$u->ID]) || !is_email($u->user_email)) continue;
        $sent[$u->ID] = true;
        $body = implode("\n", array_merge((array) $lines, array('', 'Zmenu urobil(a): ' . $author, 'Otvoriť v priestore: ' . $url, '',
            '— KaSS pracovný priestor (toto je automatická správa)')));
        wp_mail($u->user_email, '[KaSS] ' . $subject, $body);
    }
    return count($sent);
}

function kassp_notify_date($d) {
    return preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', (string) $d, $m) ? ((int) $m[3] . '. ' . (int) $m[2] . '. ' . $m[1]) : '';
}

/** Hlavný vstup: $old = záznam pred zmenou (alebo null), $new = po zmene. */
function kassp_notify_after($col, $id, $op, $old, $new) {
    if (!kassp_notify_on() || $op === 'delete' || !is_array($new)) return;
    try {
        if ($col === 'tasks') {
            $a = isset($new['assignee']) ? (string) $new['assignee'] : '';
            $b = is_array($old) && isset($old['assignee']) ? (string) $old['assignee'] : '';
            if ($a !== '' && $a !== $b) {
                $ev = !empty($new['eventId']) ? kassp_notify_doc('events', $new['eventId']) : null;
                $L = array('Máte novú úlohu: ' . (isset($new['title']) ? $new['title'] : 'Úloha'));
                if ($ev) $L[] = 'Podujatie: ' . (isset($ev['name']) ? $ev['name'] : '');
                if (!empty($new['due'])) $L[] = 'Termín: ' . kassp_notify_date($new['due']);
                if (!empty($new['note'])) { $L[] = ''; $L[] = (string) $new['note']; }
                kassp_notify_send(array($a), 'Nová úloha: ' . (isset($new['title']) ? $new['title'] : ''), $L, $ev ? (string) $new['eventId'] : '');
            }
            return;
        }
        if ($col === 'events') {
            $name = isset($new['name']) ? $new['name'] : 'Podujatie';
            $oi = array();
            if (is_array($old) && !empty($old['podklady']['items']) && is_array($old['podklady']['items'])) foreach ($old['podklady']['items'] as $it) if (isset($it['id'])) $oi[$it['id']] = $it;
            $items = !empty($new['podklady']['items']) && is_array($new['podklady']['items']) ? $new['podklady']['items'] : array();
            if (!$items) return;
            $people = null;
            foreach ($items as $it) {
                if (!isset($it['id'])) continue;
                $prev = isset($oi[$it['id']]) ? $oi[$it['id']] : null;
                $t = isset($it['t']) ? $it['t'] : 'Podklad';
                $w = isset($it['who']) ? (string) $it['who'] : '';
                if ($w !== '' && $w !== ($prev && isset($prev['who']) ? (string) $prev['who'] : '')) {
                    $L = array('Bol vám pridelený podklad „' . $t . '“ k podujatiu ' . $name . '.');
                    if (!empty($it['due'])) $L[] = 'Termín: ' . kassp_notify_date($it['due']);
                    if (!empty($it['brief'])) { $L[] = ''; $L[] = 'Zadanie: ' . $it['brief']; }
                    kassp_notify_send(array($w), 'Podklad pre vás: ' . $t . ' – ' . $name, $L, $id);
                }
                $nd = isset($it['docs']) && is_array($it['docs']) ? count($it['docs']) : 0;
                $pd = $prev && isset($prev['docs']) && is_array($prev['docs']) ? count($prev['docs']) : 0;
                if ($prev && $nd > $pd) {
                    if ($people === null) $people = kassp_notify_event_people($id, $new);
                    kassp_notify_send($people, 'Nový podklad na pripomienkovanie: ' . $t . ' – ' . $name,
                        array('K podkladu „' . $t . '“ (podujatie ' . $name . ') pribudol nový súbor alebo odkaz.', 'Pozrite si ho a napíšte pripomienky.'), $id);
                }
            }
            return;
        }
        if ($col === 'comments' && $old === null) {
            $p = explode(':', isset($new['parent']) ? (string) $new['parent'] : '', 2);
            if (count($p) < 2) return;
            $pid = strtok($p[1], '~');
            $text = isset($new['text']) ? (string) $new['text'] : '';
            if ($p[0] === 'events') {
                $ev = kassp_notify_doc('events', $pid); if (!$ev) return;
                $name = isset($ev['name']) ? $ev['name'] : 'Podujatie';
                $what = '';
                if (!empty($new['pk']) && !empty($ev['podklady']['items'])) foreach ($ev['podklady']['items'] as $it) if (isset($it['id']) && $it['id'] === $new['pk']) $what = isset($it['t']) ? $it['t'] : '';
                kassp_notify_send(kassp_notify_event_people($pid, $ev), 'Pripomienka' . ($what !== '' ? ' k „' . $what . '“' : '') . ' – ' . $name,
                    array('Nová pripomienka' . ($what !== '' ? ' k podkladu „' . $what . '“' : '') . ' (podujatie ' . $name . '):', '', $text), $pid);
            } elseif ($p[0] === 'tasks') {
                $tk = kassp_notify_doc('tasks', $pid); if (!$tk) return;
                $P = array(); if (!empty($tk['assignee'])) $P[] = $tk['assignee']; if (!empty($tk['createdBy'])) $P[] = $tk['createdBy'];
                kassp_notify_send($P, 'Komentár k úlohe: ' . (isset($tk['title']) ? $tk['title'] : ''), array('Nový komentár k úlohe „' . (isset($tk['title']) ? $tk['title'] : '') . '“:', '', $text),
                    !empty($tk['eventId']) ? (string) $tk['eventId'] : '');
            }
        }
    } catch (Exception $e) {
        /* upozornenie nesmie pokaziť uloženie */
    }
}
