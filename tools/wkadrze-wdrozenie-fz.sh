#!/bin/bash
# Wdrożenie FotoZleceń 2.14.2 na stronie bez WooCommerce (wkadrze.eu) albo próba na stagingu (foto.margol.xce.pl,
# gdzie Woo jest — próba udaje jego brak). Każdy etap to osobne wywołanie — następny dopiero po wyniku poprzedniego.
#   bash ~/wkadrze-wdrozenie-fz.sh <domena> <etap>
#   kopia    → baza (i katalog fotozlecenia, jeśli jest) do ~/kopie/ + liczby wierszy tabel wtyczek; strona bez zmian
#   wgraj    → rozpakowanie paczki, włączenie wtyczki (u Izy pierwsza aktywacja: tabele i uprawnienia), na wkadrze.eu
#              foldery NAS-a Izy zamiast domyślnych /MójKadr/…, wersje, liczby przed i po, cache, pliki = paczka
#   proba    → tylko odczyt: każdy ekran FotoZleceń wyrenderowany jako administrator bez WooCommerce (same liczby),
#              logowanie do NAS-a i folder druku; kod 1 przy błędzie albo ostrzeżeniu PHP
#   sprzataj → kasuje paczkę, próbę i ten skrypt z katalogu domowego (kopie w ~/kopie/ zostają)
set -u
DOMENA="${1:-}"
ETAP="${2:-}"
case "$DOMENA" in
wkadrze.eu|foto.margol.xce.pl) ;;
*) echo "podaj domenę: wkadrze.eu albo foto.margol.xce.pl"; exit 1 ;;
esac
cd ~/domains/"$DOMENA"/public_html || exit 1
NAZWA="${DOMENA%%.*}"
ZIP=~/fotozlecenia-2.14.2.zip
P=$(wp db prefix --skip-plugins --skip-themes 2>/dev/null)
BEZ_WOO=""
[ "$DOMENA" = foto.margol.xce.pl ] && BEZ_WOO="--skip-plugins=woocommerce"

wersje() {
	wp eval 'printf( "fotozlecenia=%s schemat=%s | rdzen=%s fotowybor=%s | woo=%s | druk=%s\n", defined( "FOTOZLECENIA_VERSION" ) ? FOTOZLECENIA_VERSION : "-", get_option( "fotozlecenia_db_version", "-" ), FOTOPANEL_VERSION, defined( "FOTOWYBOR_VERSION" ) ? FOTOWYBOR_VERSION : "-", class_exists( "WooCommerce" ) ? "jest" : "brak", ( get_option( "fotozlecenia_settings_qnap", array() )["print_build_path"] ?? "-" ) );' 2>&1 | tail -1
}

liczby() { # liczba wierszy każdej tabeli wtyczek i zamówień kasy — jedno zapytanie
	local sql="" t
	for t in $(wp db tables "${P}foto*" "${P}fct_orders" --all-tables --skip-plugins --skip-themes 2>/dev/null); do
		sql="${sql}${sql:+ UNION ALL }SELECT '${t}', COUNT(*) FROM \`${t}\`"
	done
	[ -n "$sql" ] && wp db query --skip-plugins --skip-themes --skip-column-names "$sql" | sed 's/\t/ /'
}

case "$ETAP" in
kopia)
	STAMP=$(date +%Y%m%d-%H%M)
	mkdir -p ~/kopie
	wp db export ~/kopie/"$NAZWA"-"$STAMP"-przed-fotozlecenia-2142.sql --quiet || exit 1
	chmod 600 ~/kopie/"$NAZWA"-"$STAMP"-przed-fotozlecenia-2142.sql
	if [ -d wp-content/plugins/fotozlecenia ]; then
		tar -czf ~/kopie/"$NAZWA"-fotozlecenia-"$STAMP"-przed-2142.tgz -C wp-content/plugins fotozlecenia || exit 1
	fi
	liczby > ~/kopie/"$NAZWA"-liczby-przed-fz2142.txt
	ls -l ~/kopie/ | grep -E "${NAZWA}-.*(${STAMP}|liczby-przed-fz2142)"
	wersje
	;;
wgraj)
	[ -s ~/kopie/"$NAZWA"-liczby-przed-fz2142.txt ] || { echo "brak liczb sprzed wdrożenia — najpierw etap kopia; nic nie zmieniono"; exit 1; }
	[ -f "$ZIP" ] || { echo "brak paczki $ZIP — nic nie zmieniono"; exit 1; }
	unzip -oq "$ZIP" -d wp-content/plugins || { echo "rozpakowanie nieudane"; exit 1; }
	wp plugin is-active fotozlecenia || wp plugin activate fotozlecenia || exit 1
	if [ "$DOMENA" = wkadrze.eu ]; then # foldery NAS-a Izy (konto widzi tylko /wKadrze); tylko gdy stoją domyślne Magdy
		wp eval '$q = get_option( "fotozlecenia_settings_qnap", array() ); $nowe = array( "share_path" => "/wKadrze/Klienci", "source_path" => "/wKadrze/SESJE", "print_build_path" => "/wKadrze/Druk" ); foreach ( $nowe as $k => $v ) { if ( "" === (string) ( $q[ $k ] ?? "" ) || str_starts_with( (string) $q[ $k ], "/MójKadr" ) ) { $q[ $k ] = $v; } } update_option( "fotozlecenia_settings_qnap", $q ); printf( "foldery NAS-a: klienci=%s magazyn=%s druk=%s\n", $q["share_path"], $q["source_path"], $q["print_build_path"] );'
	fi
	wersje
	liczby > ~/liczby-po.txt
	echo "liczby wierszy (przed | po; nowe tabele FotoZleceń mają „>”):"
	diff -y --suppress-common-lines ~/kopie/"$NAZWA"-liczby-przed-fz2142.txt ~/liczby-po.txt || true
	rm -f ~/liczby-po.txt
	wp plugin is-active litespeed-cache 2>/dev/null && wp litespeed-purge all
	ZLE=0; N=0
	unzip -Z1 "$ZIP" | grep -v '/$' > ~/fz-pliki.txt # plik, nie „< <(…)” — plink na Hostido nie ma /dev/fd
	while IFS= read -r F; do
		N=$((N + 1))
		[ "$(unzip -p "$ZIP" "$F" | md5sum | cut -d' ' -f1)" = "$(md5sum < "wp-content/plugins/$F" | cut -d' ' -f1)" ] || { ZLE=$((ZLE + 1)); echo "RÓŻNY: $F"; }
	done < ~/fz-pliki.txt
	rm -f ~/fz-pliki.txt
	NA_SERWERZE=$(find wp-content/plugins/fotozlecenia -type f | wc -l)
	echo "pliki: paczka $N, identyczne $((N - ZLE)), różne $ZLE | w katalogu wtyczki na serwerze: $NA_SERWERZE"
	;;
proba)
	wp $BEZ_WOO eval-file ~/bez-woo-staging.php
	;;
sprzataj)
	rm -f "$ZIP" ~/bez-woo-staging.php ~/wkadrze-wdrozenie-fz.sh
	echo "posprzątane; kopie zostają w ~/kopie/"
	;;
*)
	echo "użycie: bash ~/wkadrze-wdrozenie-fz.sh <wkadrze.eu|foto.margol.xce.pl> <kopia|wgraj|proba|sprzataj>"; exit 1 ;;
esac
