#!/bin/bash
# Staging foto. — FotoZlecenia 2.17.0: foldery na NAS-ie w FotoPanelu i duble zamówień. W katalogu domowym muszą leżeć:
# tmp-admin.sh (repo FotoPanelu), sciezki-duble-staging.php i — poza kontrolą negatywną — fotozlecenia-*.zip.
#   bash ~/sciezki-duble-e2e.sh wgraj     → foldery PRZED, wtyczka z paczki (bez paczki zostaje wersja ze stagingu =
#                                          kontrola negatywna), sumy MD5 (~/fz217-md5.txt), konto do testu w przeglądarce
#                                          (~/fp-cookies.json), dane testu; wypisuje foldery PO i IDS=…
#   [lokalnie] tests/staging/e2e-zlecenia.ps1 sciezki-duble <ciasteczka> <zrzuty> <IDS> [edge|firefox]
#   bash ~/sciezki-duble-e2e.sh dane      → świeże zamówienia testu (przed drugą przeglądarką)
#   bash ~/sciezki-duble-e2e.sh stan      → odczyt z bazy: foldery, automat, zamówienia testu
#   bash ~/sciezki-duble-e2e.sh sprzataj  → dane testu, konto, pliki z katalogu domowego (wtyczka zostaje)
set -u
cd ~/domains/foto.margol.xce.pl/public_html || exit 1

case "${1:-}" in
wgraj)
	echo "== foldery PRZED =="
	wp eval-file ~/sciezki-duble-staging.php stan
	for zip in ~/fotozlecenia-*.zip; do
		[ -f "$zip" ] || continue
		wp plugin install "$zip" --force --quiet || { echo "BŁĄD instalacji $zip"; exit 1; }
	done
	wp plugin list --fields=name,version,status --format=csv | grep -E '^(fotozlecenia|fotodostep|fotopanel|fotowybor|woocommerce),'
	( cd wp-content/plugins && find fotozlecenia -type f -print0 | LC_ALL=C sort -z | xargs -0 md5sum ) > ~/fz217-md5.txt
	echo "sumy MD5: $(wc -l < ~/fz217-md5.txt) plików"
	bash ~/tmp-admin.sh create
	echo "== foldery PO i dane testu =="
	wp eval-file ~/sciezki-duble-staging.php prepare
	;;
dane)
	wp eval-file ~/sciezki-duble-staging.php prepare
	;;
stan)
	wp eval-file ~/sciezki-duble-staging.php stan
	;;
sprzataj)
	wp eval-file ~/sciezki-duble-staging.php cleanup
	[ -f ~/tmp-admin.sh ] && bash ~/tmp-admin.sh delete
	rm -f ~/fotozlecenia-*.zip ~/fz217-md5.txt ~/fp-cookies.json ~/fp-apppass.txt ~/sciezki-duble-staging.php ~/sciezki-duble-e2e.sh
	echo "pliki testu w katalogu domowym: $(ls ~ | grep -c -E '^(fz217|fp-cookies|fp-apppass|tmp-admin|sciezki-duble|fotozlecenia-)')"
	;;
*)
	echo "użycie: wgraj | dane | stan | sprzataj"
	;;
esac
