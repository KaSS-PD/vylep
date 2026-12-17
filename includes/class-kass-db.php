<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Práca s databázou: vytvorenie tabuliek + CRUD pre odberateľov a výlepy.
 */
class KASS_Vylep_DB {

    public static function t_org()   { global $wpdb; return $wpdb->prefix . 'kass_organizacie'; }
    public static function t_vylep() { global $wpdb; return $wpdb->prefix . 'kass_vylepy'; }
    public static function t_cennik(){ global $wpdb; return $wpdb->prefix . 'kass_cennik'; }
    public static function t_plochy(){ global $wpdb; return $wpdb->prefix . 'kass_plochy'; }

    /**
     * Vytvorenie tabuliek pri aktivácii.
     */
    public static function create_tables() {
        global $wpdb;
        $charset = $wpdb->get_charset_collate();
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';

        $org = self::t_org();
        $sql_org = "CREATE TABLE $org (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            odberatel VARCHAR(100) DEFAULT '',
            nazov VARCHAR(255) NOT NULL,
            ulica VARCHAR(255) DEFAULT '',
            mesto VARCHAR(255) DEFAULT '',
            ico VARCHAR(32) DEFAULT '',
            dic VARCHAR(32) DEFAULT '',
            ic_dph VARCHAR(32) DEFAULT '',
            penaz_ustav VARCHAR(128) DEFAULT '',
            iban VARCHAR(64) DEFAULT '',
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY nazov (nazov)
        ) $charset;";
        dbDelta( $sql_org );
        // Migrácia — pridaj stĺpec ak neexistuje
        $wpdb->query( "ALTER TABLE $org ADD COLUMN IF NOT EXISTS odberatel VARCHAR(100) DEFAULT '' AFTER id" );

        $vylep = self::t_vylep();
        $sql_vylep = "CREATE TABLE $vylep (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            organizacia_id BIGINT UNSIGNED DEFAULT NULL,
            organizacia_nazov VARCHAR(255) DEFAULT '',
            nazov_akcie VARCHAR(255) NOT NULL,
            platba VARCHAR(20) DEFAULT 'Zadarmo',
            cennik_typ VARCHAR(20) DEFAULT 'vylep',
            format VARCHAR(8) DEFAULT 'A3',
            datum_od DATE NOT NULL,
            tyzdne INT DEFAULT 1,
            datum_do DATE NOT NULL,
            kusy INT DEFAULT 26,
            cennik_cena DECIMAL(10,4) DEFAULT 0,
            vylep_suma DECIMAL(10,2) DEFAULT 0,
            tlac DECIMAL(10,2) DEFAULT 0,
            tlac_bez_dph DECIMAL(10,2) DEFAULT 0,
            tlac_riadky TEXT,
            ine DECIMAL(10,2) DEFAULT 0,
            poznamka TEXT,
            plochy_sposob VARCHAR(10) DEFAULT 'vsetky',
            plochy_vyber VARCHAR(255) DEFAULT '',
            orientacia VARCHAR(1) DEFAULT 'v',
            poradie INT NOT NULL DEFAULT 0,
            fa_vytlacena DATETIME DEFAULT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY datum_od (datum_od),
            KEY datum_do (datum_do),
            KEY organizacia_id (organizacia_id)
        ) $charset;";
        dbDelta( $sql_vylep );
        // Migrácia — pridaj stĺpec ak neexistuje (staršie inštalácie)
        $wpdb->query( "ALTER TABLE $vylep ADD COLUMN IF NOT EXISTS tlac_bez_dph DECIMAL(10,2) DEFAULT 0 AFTER tlac" );
        // Riadky tlačovej kalkulačky (formát, typ, kusy) ako JSON — aby podklad k faktúre poznal počet kusov tlače
        $wpdb->query( "ALTER TABLE $vylep ADD COLUMN IF NOT EXISTS tlac_riadky TEXT AFTER tlac_bez_dph" );
        $wpdb->query( "ALTER TABLE $vylep ADD COLUMN IF NOT EXISTS plochy_sposob VARCHAR(10) DEFAULT 'vsetky'" );
        $wpdb->query( "ALTER TABLE $vylep ADD COLUMN IF NOT EXISTS plochy_vyber VARCHAR(255) DEFAULT ''" );
        $wpdb->query( "ALTER TABLE $vylep ADD COLUMN IF NOT EXISTS orientacia VARCHAR(1) DEFAULT 'v'" );
        // Ručné poradie riadkov v tabuľke výlepov (0 = bez ručného poradia, triedi sa podľa dátumu)
        $wpdb->query( "ALTER TABLE $vylep ADD COLUMN IF NOT EXISTS poradie INT NOT NULL DEFAULT 0" );
        // Kedy sa naposledy vytlačil podklad k faktúre (zelená ikonka v tabuľke)
        $wpdb->query( "ALTER TABLE $vylep ADD COLUMN IF NOT EXISTS fa_vytlacena DATETIME DEFAULT NULL" );

        $cennik = self::t_cennik();
        $sql_cennik = "CREATE TABLE $cennik (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            kod INT DEFAULT 0,
            kategoria VARCHAR(20) DEFAULT 'vylep',
            format VARCHAR(10) DEFAULT '',
            popis VARCHAR(64) DEFAULT '',
            tyzdne INT NOT NULL DEFAULT 0,
            cena_bez_dph DECIMAL(10,4) NOT NULL DEFAULT 0,
            cena_s_dph DECIMAL(10,4) NOT NULL DEFAULT 0,
            PRIMARY KEY (id),
            KEY kod (kod),
            KEY lookup (kategoria, format, tyzdne)
        ) $charset;";
        dbDelta( $sql_cennik );

        $plochy = self::t_plochy();
        $sql_plochy = "CREATE TABLE $plochy (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            cislo INT NOT NULL DEFAULT 0,
            nazov VARCHAR(255) DEFAULT '',
            top10 TINYINT(1) NOT NULL DEFAULT 0,
            top15 TINYINT(1) NOT NULL DEFAULT 0,
            top20 TINYINT(1) NOT NULL DEFAULT 0,
            poradie INT NOT NULL DEFAULT 0,
            mriezka_stlpcov INT NOT NULL DEFAULT 4,
            top_units DECIMAL(4,1) NOT NULL DEFAULT 0,
            bottom_units DECIMAL(4,1) NOT NULL DEFAULT 0,
            PRIMARY KEY (id),
            KEY cislo (cislo)
        ) $charset;";
        dbDelta( $sql_plochy );

        // Migrácia — rozloženie plochy (počet modulov v hornom/spodnom rade)
        $wpdb->query( "ALTER TABLE $plochy ADD COLUMN IF NOT EXISTS top_units DECIMAL(4,1) NOT NULL DEFAULT 0" );
        $wpdb->query( "ALTER TABLE $plochy ADD COLUMN IF NOT EXISTS bottom_units DECIMAL(4,1) NOT NULL DEFAULT 0" );
    }

    /* ---------------- ODBERATELIA ---------------- */

    public static function get_organizacie() {
        global $wpdb;
        $t = self::t_org();
        return $wpdb->get_results( "SELECT * FROM $t ORDER BY nazov ASC" );
    }

    public static function get_organizacia( $id ) {
        global $wpdb;
        $t = self::t_org();
        return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $t WHERE id = %d", $id ) );
    }

    public static function save_organizacia( $data, $id = 0 ) {
        global $wpdb;
        $t = self::t_org();
        $fields = array(
            'odberatel'   => sanitize_text_field( $data['odberatel'] ?? '' ),
            'nazov'       => sanitize_text_field( $data['nazov'] ),
            'ulica'       => sanitize_text_field( $data['ulica'] ),
            'mesto'       => sanitize_text_field( $data['mesto'] ),
            'ico'         => sanitize_text_field( $data['ico'] ),
            'dic'         => sanitize_text_field( $data['dic'] ),
            'ic_dph'      => sanitize_text_field( $data['ic_dph'] ),
            'penaz_ustav' => sanitize_text_field( $data['penaz_ustav'] ),
            'iban'        => sanitize_text_field( $data['iban'] ),
        );
        if ( $id ) {
            $wpdb->update( $t, $fields, array( 'id' => $id ) );
            return $id;
        }
        $wpdb->insert( $t, $fields );
        return $wpdb->insert_id;
    }

    public static function delete_organizacia( $id ) {
        global $wpdb;
        $wpdb->delete( self::t_org(), array( 'id' => $id ) );
    }

    /* ---------------- VÝLEPY ---------------- */

    public static function get_vylepy( $args = array() ) {
        global $wpdb;
        $t = self::t_vylep();
        $where = '1=1';
        $params = array();

        if ( ! empty( $args['active_on'] ) ) {
            // plagáty aktívne v daný dátum: od <= dátum < do
            $where .= ' AND datum_od <= %s AND datum_do > %s';
            $params[] = $args['active_on'];
            $params[] = $args['active_on'];
        }
        if ( ! empty( $args['rok'] ) ) {
            // Rozsah namiesto YEAR(datum_od): funkcia na stĺpci by zabránila použitiu indexu datum_od
            $rok = (int) $args['rok'];
            $where .= ' AND datum_od >= %s AND datum_od < %s';
            $params[] = sprintf( '%04d-01-01', $rok );
            $params[] = sprintf( '%04d-01-01', $rok + 1 );
        }

        // Tabuľka výlepov: najprv riadky s ručným poradím (číslo riadku zmenené používateľom),
        // za nimi ostatné podľa dátumu. Kým nikto poradie nemenil, je to len podľa dátumu ako doteraz.
        $order = ! empty( $args['rucne_poradie'] )
            ? '(poradie = 0) ASC, poradie ASC, datum_od ASC, id ASC'
            : 'datum_od ASC, id ASC';
        $sql = "SELECT * FROM $t WHERE $where ORDER BY $order";
        if ( $params ) {
            $sql = $wpdb->prepare( $sql, $params );
        }
        return $wpdb->get_results( $sql );
    }

    public static function get_vylep( $id ) {
        global $wpdb;
        $t = self::t_vylep();
        return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $t WHERE id = %d", $id ) );
    }

    public static function save_vylep( $data, $id = 0 ) {
        global $wpdb;
        $t = self::t_vylep();

        $datum_od = $data['datum_od'];
        $tyzdne   = max( 1, (int) $data['tyzdne'] );
        $datum_do = self::vypocitaj_datum_do( $datum_od, $tyzdne );

        $kusy = max( 0, (int) $data['kusy'] );
        $cena = (float) str_replace( ',', '.', $data['cennik_cena'] );
        $vylep_suma = round( $cena * $kusy, 2 );

        $fields = array(
            'organizacia_id'    => ! empty( $data['organizacia_id'] ) ? (int) $data['organizacia_id'] : null,
            'organizacia_nazov' => sanitize_text_field( $data['organizacia_nazov'] ),
            'nazov_akcie'       => sanitize_text_field( $data['nazov_akcie'] ),
            'platba'            => sanitize_text_field( $data['platba'] ),
            'cennik_typ'        => sanitize_text_field( isset( $data['cennik_typ'] ) ? $data['cennik_typ'] : 'vylep' ),
            'format'            => sanitize_text_field( $data['format'] ),
            'datum_od'          => $datum_od,
            'tyzdne'            => $tyzdne,
            'datum_do'          => $datum_do,
            'kusy'              => $kusy,
            'cennik_cena'       => $cena,
            'vylep_suma'        => $vylep_suma,
            'tlac'              => (float) str_replace( ',', '.', $data['tlac'] ),
            'tlac_bez_dph'      => (float) str_replace( ',', '.', $data['tlac_bez_dph'] ?? 0 ),
            'ine'               => (float) str_replace( ',', '.', $data['ine'] ),
            'poznamka'          => sanitize_textarea_field( $data['poznamka'] ),
        );

        // Plochy a orientácia plagátu sa už nezadávajú (od 1.9.0) — uložené hodnoty ostávajú v databáze;
        // zapíšu sa len vtedy, keby ich niekto výslovne poslal.
        if ( array_key_exists( 'plochy_sposob', $data ) ) {
            $sposob = in_array( $data['plochy_sposob'], array( 'vsetky', 'top10', 'top15', 'top20', 'vyber' ), true ) ? $data['plochy_sposob'] : 'vsetky';
            $fields['plochy_sposob'] = $sposob;
        }
        if ( array_key_exists( 'plochy_vyber', $data ) ) {
            $fields['plochy_vyber'] = preg_replace( '/[^0-9,]/', '', (string) $data['plochy_vyber'] );
        }
        if ( array_key_exists( 'orientacia', $data ) ) {
            $fields['orientacia'] = ( $data['orientacia'] === 's' ) ? 's' : 'v';
        }

        // Riadky tlače sa menia len vtedy, keď ich formulár poslal (uloženie z administrácie ich nemaže)
        if ( array_key_exists( 'tlac_riadky', $data ) ) {
            $fields['tlac_riadky'] = self::sanitize_tlac_riadky( $data['tlac_riadky'] );
        }

        if ( $id ) {
            $wpdb->update( $t, $fields, array( 'id' => $id ) );
            return $id;
        }
        $wpdb->insert( $t, $fields );
        return $wpdb->insert_id;
    }

    /**
     * Riadky tlačovej kalkulačky: [{fmt: A4|A3, typ: cb|cb2|far, ks: >=1}] → JSON (prázdny reťazec, keď nie sú).
     */
    public static function sanitize_tlac_riadky( $raw ) {
        $lines = is_array( $raw ) ? $raw : json_decode( wp_unslash( (string) $raw ), true );
        $out   = array();
        if ( is_array( $lines ) ) {
            foreach ( $lines as $ln ) {
                if ( ! is_array( $ln ) ) { continue; }
                $fmt = in_array( $ln['fmt'] ?? '', array( 'A4', 'A3' ), true ) ? $ln['fmt'] : 'A3';
                $typ = in_array( $ln['typ'] ?? '', array( 'cb', 'cb2', 'far' ), true ) ? $ln['typ'] : 'far';
                $ks  = max( 1, (int) ( $ln['ks'] ?? 1 ) );
                $out[] = array( 'fmt' => $fmt, 'typ' => $typ, 'ks' => $ks );
            }
        }
        return $out ? wp_json_encode( $out ) : '';
    }

    /** Riadky tlače záznamu ako pole (prázdne, keď nie sú uložené). */
    public static function tlac_riadky( $v ) {
        $lines = json_decode( (string) ( $v->tlac_riadky ?? '' ), true );
        return is_array( $lines ) ? $lines : array();
    }

    /**
     * Uloží ručné poradie riadkov: $ids v poradí, v akom sú v tabuľke (1, 2, 3, …).
     */
    public static function save_poradie( $ids ) {
        global $wpdb;
        $t   = self::t_vylep();
        $ids = array_values( array_unique( array_filter( array_map( 'intval', (array) $ids ) ) ) );
        foreach ( array_chunk( $ids, 200, true ) as $chunk ) {
            $case = '';
            foreach ( $chunk as $idx => $id ) {
                $case .= sprintf( ' WHEN %d THEN %d', $id, $idx + 1 );
            }
            $in = implode( ',', $chunk );
            $wpdb->query( "UPDATE $t SET poradie = CASE id$case ELSE poradie END WHERE id IN ($in)" );
        }
        return count( $ids );
    }

    /** Zapíše čas vytlačenia podkladu k faktúre k výlepom. Vráti zapísaný čas (Y-m-d H:i:s). */
    public static function oznac_fa_vytlacena( $ids ) {
        global $wpdb;
        $t   = self::t_vylep();
        $ids = array_values( array_unique( array_filter( array_map( 'intval', (array) $ids ) ) ) );
        $kedy = current_time( 'mysql' );
        foreach ( $ids as $id ) {
            $wpdb->update( $t, array( 'fa_vytlacena' => $kedy ), array( 'id' => $id ) );
        }
        return $kedy;
    }

    /** Text bubliny pri vytlačenom podklade: „FA vystavená 17.12.2026“. */
    public static function fa_text( $kedy ) {
        $ts = strtotime( (string) $kedy );
        return $ts ? 'FA vystavená ' . date( 'j.n.Y', $ts ) : '';
    }

    public static function delete_vylep( $id ) {
        global $wpdb;
        $wpdb->delete( self::t_vylep(), array( 'id' => $id ) );
    }

    /**
     * Výlep je vždy v utorok. Koniec = od + (tyzdne × 7 dní).
     */
    public static function vypocitaj_datum_do( $datum_od, $tyzdne ) {
        $d = new DateTime( $datum_od );
        $d->modify( '+' . ( $tyzdne * 7 ) . ' days' );
        return $d->format( 'Y-m-d' );
    }

    /**
     * Najbližší utorok k zadanému dátumu (na zarovnanie výlepu).
     */
    public static function najblizsi_utorok( $datum ) {
        $d = new DateTime( $datum );
        $dow = (int) $d->format( 'N' ); // 1=Po ... 7=Ne, utorok = 2
        $diff = 2 - $dow;
        if ( $diff !== 0 ) {
            $d->modify( ( $diff > 0 ? '+' : '' ) . $diff . ' days' );
        }
        return $d->format( 'Y-m-d' );
    }
}
