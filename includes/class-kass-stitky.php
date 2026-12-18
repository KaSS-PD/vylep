<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Nástroj Štítky galéria – zatiaľ len kostra (miesto v menu a vlastná adresa).
 * Obsah sa doplní, keď bude jasné, čo presne má nástroj robiť.
 */
class KASS_Vylep_Stitky {

    public function render() {
        KASS_Vylep_Nastroje::obal_zaciatok( 'stitky' );
        ?>
        <div class="ks-wrap">
            <h2>Štítky galéria</h2>
            <p>Tento nástroj sa pripravuje. Bude tu tvorba štítkov k dielam pre galériu na tlač.</p>
        </div>
        <?php
        KASS_Vylep_Nastroje::obal_koniec();
    }
}
