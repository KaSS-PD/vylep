<?php
/**
 * Pozostatok zrušeného Oznamu (do 1.18.0 modul, predtým plugin „Kass Oznam“).
 *
 * Medzistránka s upozornením už nie je. Na stránke so shortcodom [kass_vstupenky] (napr. /vstupenky/)
 * sa shortcode nezobrazí ako text a odkaz ?podujatie=kod presmeruje rovno na predaj podľa zoznamu
 * podujatí, ktorý ostal v databáze (voľba kass_oznam_events, riadky „kod | Názov | odkaz“).
 * Keď na webe nebudú žiadne odkazy na /vstupenky/?podujatie=…, dá sa tento súbor aj stránka zmazať.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

add_shortcode( 'kass_vstupenky', '__return_empty_string' );

add_action( 'template_redirect', function () {
    if ( empty( $_GET['podujatie'] ) || ! is_singular() ) { return; }
    if ( ! has_shortcode( (string) get_post_field( 'post_content', get_the_ID() ), 'kass_vstupenky' ) ) { return; }
    $kod = sanitize_title( wp_unslash( $_GET['podujatie'] ) );
    foreach ( preg_split( '/\r\n|\r|\n/', (string) get_option( 'kass_oznam_events', '' ) ) as $riadok ) {
        $c = array_map( 'trim', explode( '|', $riadok, 3 ) );
        if ( count( $c ) < 3 || sanitize_title( $c[0] ) !== $kod ) { continue; }
        $url = esc_url_raw( $c[2], array( 'http', 'https' ) );
        if ( $url ) {
            wp_redirect( $url, 302, 'KaSS Workspace' );
            exit;
        }
    }
} );

/* Stránku bez obsahu nechceme v indexe vyhľadávačov. */
add_action( 'wp_head', function () {
    if ( is_singular() && has_shortcode( (string) get_post_field( 'post_content', get_the_ID() ), 'kass_vstupenky' ) ) {
        echo '<meta name="robots" content="noindex,follow">' . "\n";
    }
} );
