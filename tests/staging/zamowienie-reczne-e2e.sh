#!/bin/bash
# Staging foto. — FotoZlecenia 2.15.0 z FotoDostępem 0.3.6: zamówienia spoza sklepu (prywatne, RAW) i strony listy.
# W katalogu domowym muszą leżeć: fotozlecenia-*.zip, fotodostep-*.zip, tmp-admin.sh (repo FotoPanelu),
# stronicowanie-staging.php, zamowienie-reczne-staging.php.
#   bash ~/zamowienie-reczne-e2e.sh wgraj     → obie wtyczki, sumy MD5 plików (~/fz215-md5.txt), konto do testu w przeglądarce
#                                              (~/fp-cookies.json), dane obu testów; wypisuje OD, DO, G1–G3
#   [lokalnie] tests/staging/e2e-zlecenia.ps1 stronicowanie … / zamowienie-reczne …
#   bash ~/zamowienie-reczne-e2e.sh stan      → odczyt z bazy, NAS-a i dziennika maili
#   bash ~/zamowienie-reczne-e2e.sh sprzataj  → dane obu testów, konto, pliki z katalogu domowego (wtyczki zostają)
set -u
cd ~/domains/foto.margol.xce.pl/public_html || exit 1

case "${1:-}" in
wgraj)
	for zip in ~/fotodostep-*.zip ~/fotozlecenia-*.zip; do
		[ -f "$zip" ] || continue # Bez paczki wtyczka zostaje w wersji ze stagingu (próba na starej wersji = kontrola negatywna).
		wp plugin install "$zip" --force --quiet || { echo "BŁĄD instalacji $zip"; exit 1; }
	done
	wp plugin list --fields=name,version,status --format=csv | grep -E '^(fotozlecenia|fotodostep|fotopanel|fotowybor|woocommerce),'
	( cd wp-content/plugins && find fotozlecenia fotodostep -type f -print0 | LC_ALL=C sort -z | xargs -0 md5sum ) > ~/fz215-md5.txt
	echo "sumy MD5: $(wc -l < ~/fz215-md5.txt) plików"
	bash ~/tmp-admin.sh create
	echo "=== dane: strony listy ==="
	wp eval-file ~/stronicowanie-staging.php prepare
	echo "=== dane: zamówienia spoza sklepu ==="
	wp eval-file ~/zamowienie-reczne-staging.php prepare
	;;
stan)
	wp eval-file ~/zamowienie-reczne-staging.php stan
	;;
sprzataj)
	wp eval-file ~/zamowienie-reczne-staging.php cleanup
	wp eval-file ~/stronicowanie-staging.php cleanup
	[ -f ~/tmp-admin.sh ] && bash ~/tmp-admin.sh delete
	rm -f ~/fotodostep-*.zip ~/fotozlecenia-*.zip ~/fz215-md5.txt ~/fp-cookies.json ~/fp-apppass.txt ~/stronicowanie-staging.php ~/zamowienie-reczne-staging.php ~/zamowienie-reczne-e2e.sh
	echo "pliki testu w katalogu domowym: $(ls ~ | grep -c -E '^(fz215|fp-cookies|fp-apppass|tmp-admin|stronicowanie-staging|zamowienie-reczne)')"
	;;
*)
	echo "użycie: wgraj | stan | sprzataj"
	;;
esac
