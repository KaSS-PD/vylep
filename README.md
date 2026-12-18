# KaSS Workspace

WordPress plugin s internými nástrojmi KaSS Prievidza (predtým „Výlep plagátov“): evidencia výlepu plagátov, správu odberateľov, cenník a generovanie podkladov k fakturácii.

## Inštalácia

1. V administrácii WordPressu choď do **Pluginy → Pridať nový → Nahrať plugin**.
2. Nahraj súbor `kass-vylep.zip`.
3. Klikni **Inštalovať** a potom **Aktivovať**.
4. V ľavom menu sa objaví položka **Výlep plagátov**.

Pri aktivácii sa automaticky vytvoria databázové tabuľky a naplní sa východiskový cenník.

## Časti pluginu

**Čo neprelepiť** – hlavná stránka. Vyber utorok (deň výlepu) a zobrazí sa zoznam plagátov, ktoré sú v tom týždni ešte aktívne a nesmú sa prelepiť. Dá sa listovať po týždňoch a zoznam vytlačiť.

**Evidencia výlepov** – zoznam všetkých výlepov po rokoch, ako v pôvodnom exceli. Pri každom zázname je odkaz na úpravu, generovanie faktúry a zmazanie. Pri pridávaní výlepu sa dátum automaticky zarovná na utorok a koniec výlepu sa vypočíta podľa počtu týždňov. Čísla riadkov idú vždy za sebou: keď prepíšeš číslo riadku (napr. na 5) a stlačíš Enter, riadok sa presunie na 5. miesto a ostatné sa posunú o jeden. Takto zmenené poradie sa uloží a ostane aj po obnovení stránky; kým poradie nikto nemenil, riadky sú zoradené podľa dátumu.

**Podklad k faktúre z tabuľky** – ikonka tlačiarne v riadku otvorí podklad. Keď sa podklad vytlačí (alebo uloží ako PDF), ikonka v riadku zozelenie a bublina pri nej ukáže „FA vystavená“ s dátumom posledného vytlačenia.

**Odberatelia** – databáza organizácií so všetkými fakturačnými údajmi (IČO, DIČ, IČ DPH, IBAN…). Pri tvorbe faktúry sa údaje načítajú automaticky.

**Cenník** – upraviteľná matica cien za kus podľa formátu (A1–A4) a dĺžky výlepu (1–5 týždňov).

**Podklad k fakturácii** – generátor dokumentu na veľkosť A4 s automatickým výpočtom. Vyber odberateľa, doplň položky a vytlač (alebo ulož ako PDF cez tlač prehliadača).

## Nástroje

Vľavo hore na stránke aplikácie je logo KaSS a za ním názov nástroja. Klik na názov otvorí menu, v ktorom sa prepína medzi nástrojmi. Každý nástroj má vlastnú adresu, dá sa uložiť do záložiek a po obnovení stránky ostaneš v ňom. Nástroje vidia všetci prihlásení používatelia. Staré adresy `/plagaty/…` sa presmerujú na nové.

- **Výlep plagátov** – `/workspace/vylep/` (a `/workspace/vylep/2026/`), všetko ako doteraz.
- **Prehľad tržieb** – `/workspace/trzby/` (otvorí sa aktuálny mesiac, šípkami a výberom mesiaca sa prepína bez zmeny adresy). Evidencia uzávierok z ERP podľa tlačiva Prehľad tržieb: zadáš dátum, číslo uzávierky, sumu Celkom a koľko z nej bolo kartou; základ dane a DPH sa dopočítajú podľa sadzby platnej v deň uzávierky (dajú sa aj prepísať, ak ERP ukazuje inak). Ikonka tlačiarne vytlačí mesačný prehľad na A4 v podobe tlačiva s podpisom „Vypracoval“. Hlavičku tlačiva a sadzby DPH (20 % do 31. 12. 2024, 23 % od 1. 1. 2025) mení správca v nastaveniach (ozubené koliesko).
- **Štítky galéria** – `/workspace/galeria/`, štítky k dielam pre Galériu Imricha Vysočana (A4, 2 × 7, 105 × 42 mm) z textu, Wordu, Excelu alebo CSV, náhľad hárkov a PDF. Písmo Trebuchet MS (obyčajné aj tučné) sa raz nahrá pretiahnutím .ttf do nástroja; uloží sa do `uploads/kass-vylep/pisma`, nie do repozitára.

- **Workspace** – `/workspace/`, aplikácia na prípravu podujatí (podklady, marketing, úlohy, tím), prenesená z pluginu „KaSS – pracovný priestor“ do priečinka `workspace/` (popis v `workspace/CLAUDE.md`). Otvorí ju len administrátor a rola „Tím KaSS“; ostatní túto položku v menu nevidia. Kým je zapnutý starý plugin pracovného priestoru, Workspace sa z tohto pluginu nenačíta a beží na starej adrese `/priestor/`.
- **Podujatia** – v administrácii (KaSS → Podujatia): vstupenky, pokladňa, priestory a mapa miest, blokovania, uzávierky a synchronizácia do Google kalendára. Do verzie 1.3.0 samostatný plugin „KaSS podujatia“ (KaSS-PD/podujatia), teraz v priečinku `podujatia/`. Tabuľky `wp_kss_*` a nastavenia ostávajú tie isté. Kým je zapnutý starý plugin, podujatia sa z tohto pluginu nenačítajú. V menu nástrojov je odkaz pre tých, čo smú spravovať podujatia.
- **Oznam** – v administrácii (Workspace → Oznam): medzistránka s upozornením pred presmerovaním na externý predaj vstupeniek, shortcode `[kass_vstupenky]`. Do verzie 1.2.1 samostatný plugin „Kass Oznam“ (KaSS-PD/oznam), teraz v priečinku `oznam/`. Nastavenia (`kass_oznam_*`) ostávajú tie isté. Kým je zapnutý starý plugin, oznam sa z tohto pluginu nenačíta.

Ak WordPress nepoužíva „pekné“ adresy, nástroj je na `/?page_id=…&nastroj=trzby`.

Nový nástroj sa pridá triedou s metódou `render()` a položkou vo `KASS_Vylep_Nastroje::zoznam()` (alebo cez filter `kass_vylep_nastroje`).

## Logika výlepu

Výlep prebieha vždy v **utorok**. Plagát vylepený v daný utorok ostáva vylepený X týždňov, t. j. do utorka o X týždňov neskôr. Plugin tento dátum počíta automaticky a podľa neho určuje, ktoré plagáty sú v ktorom týždni aktívne.

## Prístup

Administrácia pluginu je dostupná iba používateľom s oprávnením `manage_options` (správca). Stránka aplikácie (shortcode `[kass_plagat]`) ukáže nástroje len prihláseným, ostatným prihlasovací formulár.
