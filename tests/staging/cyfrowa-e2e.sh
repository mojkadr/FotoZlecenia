#!/bin/bash
# Staging foto. — „📲 Wyślij wersję elektroniczną” (FotoZlecenia 2.27.0 + FotoDostęp 0.3.9). Najpierw wdrożenie na foto.:
# tools/sesje-wdrozenie-fz2270.sh foto.margol.xce.pl kopia | wgraj. W katalogu domowym muszą leżeć: tmp-admin.sh (repo
# FotoPanelu, tests/staging), pakowanie-staging.php, aplikacja-zlecenia-staging.php, cyfrowa-staging.php i ten skrypt.
#   bash ~/cyfrowa-e2e.sh przygotuj → konto do testu w przeglądarce (~/fp-cookies.json), zamówienie z odbitkami dwóch
#                                     zdjęć i JPG trzeciego, opłacone bez ogłaszania wpłaty, maile strony do pliku
#                                     blokady; ~/cyfrowa-dane.json (id i numer zamówienia)
#   [lokalnie] pobrać oba pliki i puścić: bash tests/staging/e2e-zlecenia.sh cyfrowa <ciasteczka> <zrzuty> <dane.json> [edge|firefox]
#   bash ~/cyfrowa-e2e.sh stan      → wydanie, maile z pliku blokady, pliki na NAS-ie
#   bash ~/cyfrowa-e2e.sh sprzataj  → link i pliki wydania, zamówienie, sesja testu, blokada maili, konto, pliki z ~
set -u
cd ~/domains/foto.margol.xce.pl/public_html || exit 1

case "${1:-}" in
przygotuj)
	wp plugin list --fields=name,version,status --format=csv | grep -E '^(fotozlecenia|fotodostep|fotowybor|fluent-cart),'
	bash ~/tmp-admin.sh create
	wp eval-file ~/pakowanie-staging.php prepare | grep -v '^EMAIL='
	SID=$(wp option pluck fz_e2e_pakowanie_ids sid)
	[ -n "$SID" ] || { echo "brak zamówienia testu — przerwane"; exit 1; }
	wp eval-file ~/aplikacja-zlecenia-staging.php oplac "$SID"
	wp eval-file ~/cyfrowa-staging.php dane
	;;
stan)
	wp eval-file ~/cyfrowa-staging.php stan
	;;
sprzataj)
	SID=$(wp option pluck fz_e2e_pakowanie_ids sid 2>/dev/null)
	if [ -n "$SID" ]; then
		wp eval-file ~/cyfrowa-staging.php cleanup "$SID"
		wp eval-file ~/aplikacja-zlecenia-staging.php cleanup "$SID"
	fi
	wp eval-file ~/pakowanie-staging.php cleanup
	[ -f ~/tmp-admin.sh ] && bash ~/tmp-admin.sh delete
	rm -f ~/fp-cookies.json ~/fp-apppass.txt ~/cyfrowa-dane.json ~/pakowanie-staging.php ~/aplikacja-zlecenia-staging.php ~/cyfrowa-staging.php ~/cyfrowa-e2e.sh
	echo "pliki testu w katalogu domowym: $(ls ~ | grep -c -E '^(fp-cookies|fp-apppass|tmp-admin|cyfrowa-|pakowanie-staging|aplikacja-zlecenia-staging)')"
	;;
*)
	echo "użycie: przygotuj | stan | sprzataj"
	;;
esac
