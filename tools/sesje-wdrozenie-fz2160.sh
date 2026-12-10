#!/bin/bash
# Wdrożenie FotoZleceń 2.16.0 (sprawdzenie plików przed budowaniem paczki, poprawianie zamówień spoza sklepu)
# na sesje.mojkadr.eu albo próba na stagingu foto.margol.xce.pl.
# W katalogu domowym musi leżeć fotozlecenia-2.16.0.zip. Każdy etap to osobne wywołanie — następny po wyniku poprzedniego.
#   bash ~/sesje-wdrozenie-fz2160.sh <domena> <etap>
#   kopia    → katalog wtyczki do ~/foto-kopie/ (poza webrootem); na stronie nic się nie zmienia (wersja nie rusza bazy)
#   wgraj    → rozpakowanie paczki, składnia PHP, wersja z żywego WordPressa, czyszczenie cache,
#              sumy plików do ~/md5-fz2160.txt (porównanie z paczką: tools/md5-paczka-serwer.py)
#   stan     → tylko odczyt: wersja
#   sprzataj → kasuje paczkę, sumy i ten skrypt z katalogu domowego (kopia w ~/foto-kopie/ zostaje)
set -u
DOMENA="${1:-}"
ETAP="${2:-}"
case "$DOMENA" in
sesje.mojkadr.eu|foto.margol.xce.pl) ;;
*) echo "podaj domenę: sesje.mojkadr.eu albo foto.margol.xce.pl"; exit 1 ;;
esac
cd ~/domains/"$DOMENA"/public_html || exit 1
NAZWA="${DOMENA%%.*}"
PACZKA=~/fotozlecenia-2.16.0.zip

wersja() {
	wp eval 'printf( "fotozlecenia=%s\n", defined( "FOTOZLECENIA_VERSION" ) ? FOTOZLECENIA_VERSION : "-" );'
}

case "$ETAP" in
kopia)
	STAMP=$(date +%Y%m%d-%H%M%S)
	mkdir -p ~/foto-kopie
	tar -czf ~/foto-kopie/"$NAZWA"-fotozlecenia-przed-fz2160-"$STAMP".tgz -C wp-content/plugins fotozlecenia || exit 1
	ls -l ~/foto-kopie/ | grep "$STAMP"
	wersja
	;;
wgraj)
	[ -f "$PACZKA" ] || { echo "brak $PACZKA — nic nie zmieniono"; exit 1; }
	unzip -oq "$PACZKA" -d wp-content/plugins || { echo "rozpakowanie FotoZleceń nieudane"; exit 1; }
	echo "składnia (puste = bez błędów):"
	find wp-content/plugins/fotozlecenia -name '*.php' -print0 | xargs -0 -n1 php -l 2>&1 | grep -v "No syntax errors"
	wersja
	if wp plugin is-active litespeed-cache 2>/dev/null; then
		wp litespeed-purge all
	fi
	( cd wp-content/plugins && find fotozlecenia -type f -print0 | LC_ALL=C sort -z | xargs -0 md5sum ) > ~/md5-fz2160.txt
	printf 'plików na serwerze: %s (sumy w ~/md5-fz2160.txt)\n' "$(wc -l < ~/md5-fz2160.txt)"
	;;
stan)
	wersja
	;;
sprzataj)
	rm -f "$PACZKA" ~/md5-fz2160.txt ~/sesje-wdrozenie-fz2160.sh
	echo "posprzątane; kopia zostaje w ~/foto-kopie/"
	;;
*)
	echo "użycie: bash ~/sesje-wdrozenie-fz2160.sh <domena> <kopia|wgraj|stan|sprzataj>"; exit 1 ;;
esac
