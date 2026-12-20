#!/bin/bash
# Staging foto. — „Anuluj zaznaczone” (FotoZlecenia 2.25.0 + FotoWybór 0.3.2) z prawdziwym Fluent Cartem i WooCommerce.
# Najpierw wdrożenie na foto.: tools/sesje-wdrozenie-fz2250.sh foto.margol.xce.pl kopia | wgraj. W katalogu domowym
# muszą leżeć: tmp-admin.sh (repo FotoPanelu, tests/staging), anulowanie-staging.php i ten skrypt.
#   bash ~/anulowanie-e2e.sh przygotuj → konto do testu w przeglądarce (~/fp-cookies.json) i dane testu
#                                       (~/anulowanie-dane.json — same identyfikatory)
#   [lokalnie] pobrać oba pliki, potem (PowerShell, token bramki stagingu podaje opakowanie):
#              tests\staging\e2e-zlecenia.ps1 anulowanie-staging <ciasteczka> <dane.json> <zrzuty> [edge|firefox]
#   bash ~/anulowanie-e2e.sh dane      → świeże dane (przed drugą przeglądarką; stare sprząta; nowy anulowanie-dane.json)
#   bash ~/anulowanie-e2e.sh stan      → odczyt z bazy: Woo, Fluent Cart, FotoWybór
#   bash ~/anulowanie-e2e.sh sprzataj  → dane testu, konto, pliki z katalogu domowego (wtyczki zostają)
set -u
cd ~/domains/foto.margol.xce.pl/public_html || exit 1

case "${1:-}" in
przygotuj)
	wp plugin list --fields=name,version,status --format=csv | grep -E '^(fotozlecenia|fotowybor|fluent-cart|woocommerce),'
	bash ~/tmp-admin.sh create
	wp eval-file ~/anulowanie-staging.php prepare
	;;
dane)
	wp eval-file ~/anulowanie-staging.php cleanup
	wp eval-file ~/anulowanie-staging.php prepare
	;;
stan)
	wp eval-file ~/anulowanie-staging.php stan
	;;
sprzataj)
	wp eval-file ~/anulowanie-staging.php cleanup
	[ -f ~/tmp-admin.sh ] && bash ~/tmp-admin.sh delete
	rm -f ~/fp-cookies.json ~/fp-apppass.txt ~/anulowanie-dane.json ~/anulowanie-staging.php ~/anulowanie-e2e.sh
	echo "pliki testu w katalogu domowym: $(ls ~ | grep -c -E '^(fp-cookies|fp-apppass|tmp-admin|anulowanie-)')"
	;;
*)
	echo "użycie: przygotuj | dane | stan | sprzataj"
	;;
esac
