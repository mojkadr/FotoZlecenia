#!/bin/bash
# Staging foto. — FotoZlecenia 2.16.0: sprawdzenie plików przed budowaniem paczki, poprawianie zamówień spoza sklepu,
# klucz jednorazowy „Dodaj”. W katalogu domowym muszą leżeć: tmp-admin.sh (repo FotoPanelu), druk-edycja-staging.php
# i — poza kontrolą negatywną — fotozlecenia-*.zip.
#   bash ~/druk-edycja-e2e.sh wgraj     → wtyczka z paczki (bez paczki zostaje wersja ze stagingu = kontrola negatywna),
#                                        sumy MD5 plików (~/fz216-md5.txt), konto do testu w przeglądarce
#                                        (~/fp-cookies.json), dane testu; wypisuje BRAK_ID, RAW_ID, SKLEP_ID
#   [lokalnie] tests/staging/e2e-zlecenia.ps1 druk-edycja <ciasteczka> <zrzuty> <BRAK_ID> <RAW_ID> <SKLEP_ID> [edge|firefox]
#   bash ~/druk-edycja-e2e.sh dane      → świeże zamówienia BRAK, RAW, SKLEP i postarzony spis (przed drugą przeglądarką)
#   bash ~/druk-edycja-e2e.sh stan      → odczyt z bazy i z NAS-a
#   bash ~/druk-edycja-e2e.sh sprzataj  → dane testu, konto, pliki z katalogu domowego (wtyczka zostaje)
set -u
cd ~/domains/foto.margol.xce.pl/public_html || exit 1

case "${1:-}" in
wgraj)
	for zip in ~/fotozlecenia-*.zip; do
		[ -f "$zip" ] || continue
		wp plugin install "$zip" --force --quiet || { echo "BŁĄD instalacji $zip"; exit 1; }
	done
	wp plugin list --fields=name,version,status --format=csv | grep -E '^(fotozlecenia|fotodostep|fotopanel|fotowybor|woocommerce),'
	( cd wp-content/plugins && find fotozlecenia -type f -print0 | LC_ALL=C sort -z | xargs -0 md5sum ) > ~/fz216-md5.txt
	echo "sumy MD5: $(wc -l < ~/fz216-md5.txt) plików"
	bash ~/tmp-admin.sh create
	wp eval-file ~/druk-edycja-staging.php prepare
	;;
dane)
	wp eval-file ~/druk-edycja-staging.php prepare
	;;
stan)
	wp eval-file ~/druk-edycja-staging.php stan
	;;
sprzataj)
	wp eval-file ~/druk-edycja-staging.php cleanup
	[ -f ~/tmp-admin.sh ] && bash ~/tmp-admin.sh delete
	rm -f ~/fotozlecenia-*.zip ~/fz216-md5.txt ~/fp-cookies.json ~/fp-apppass.txt ~/druk-edycja-staging.php ~/druk-edycja-e2e.sh
	echo "pliki testu w katalogu domowym: $(ls ~ | grep -c -E '^(fz216|fp-cookies|fp-apppass|tmp-admin|druk-edycja|fotozlecenia-)')"
	;;
*)
	echo "użycie: wgraj | dane | stan | sprzataj"
	;;
esac
