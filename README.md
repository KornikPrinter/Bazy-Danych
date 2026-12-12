# bazar — Etap 3

## Zakres

Projekt obejmuje relacyjną bazę PostgreSQL oraz backend PHP obsługujący katalog przedmiotów, konta graczy, saldo, ekwipunek, oferty, handel natychmiastowy i historię transakcji.

## Technologie

- PostgreSQL — baza danych.
- PHP — backend i logika operacji.
- PDO — dostęp do bazy danych.
- HTML, CSS i JavaScript — interfejs.
- HTTP i JSON — komunikacja frontend–backend.
- OpenAPI 3.0.3 i Postman — dokumentacja oraz demonstracja API.

## Struktura

- `database_ver_8.sql` — definicja tabel, ograniczeń, kluczy obcych, indeksów i triggera.
- `openapi.yaml` — specyfikacja endpointów HTTP.
- `bazar_etap3.postman_collection.json` — kolekcja żądań demonstracyjnych.
- `CHECKLISTA_TESTOW.md` — lista scenariuszy do weryfikacji.
- `sprawozdanie_etap3_fragment.tex` — treść sprawozdania.

Kod aplikacji frontendowej i backendowej znajduje się w katalogach `js/` i `php/`.


## Uruchomienie

Projekt zawiera skrypty `.bat` ułatwiające uruchomienie lokalnego środowiska PostgreSQL i PHP.

1. Przy pierwszym uruchomieniu zainicjalizuj bazę danych:

   ```bat
   init-db.bat
   ```

2. Uruchom PostgreSQL:

   ```bat
   start-dev.bat
   ```

   Skrypt uruchamia lokalny serwer PostgreSQL na porcie `5432` i otwiera konsolę `psql`.

3. Utwórz bazę danych projektu:

   ```sql
   CREATE DATABASE project;
   ```

4. Zaimportuj schemat bazy danych:

   ```bash
   psql -U postgres -d project -f database_ver_8.sql
   ```

5. Skonfiguruj połączenie z bazą danych w pliku `php/database.php`.

6. W osobnym oknie konsoli uruchom serwer PHP:

   ```bat
   start-php.bat
   ```

7. Otwórz aplikację pod adresem `http://localhost:8000`.

8. Dodaj konto testowe. Wartość `players.password_hash` musi być skrótem utworzonym przez `password_hash`:

   ```php
   echo password_hash('TwojeHasloTestowe', PASSWORD_DEFAULT);
   ```

   ```sql
   INSERT INTO players (name, password_hash)
   VALUES ('TestPlayer', '<HASH>');
   ```

9. Zaloguj się przez interfejs `login.html` aplikacji lub endpoint `player_auth.php`.


## API

Wszystkie ścieżki są względne wobec katalogu głównego aplikacji.

| Metoda | Endpoint | Zastosowanie |
|---|---|---|
| GET | `/php/get_tags.php` | Pobranie tagów |
| POST | `/php/get_items.php` | Katalog, filtry, wyszukiwanie, sugestie i statystyki |
| POST | `/php/get_top_offers.php` | Najlepsze oferty przedmiotu |
| POST | `/php/player_auth.php` | Logowanie |
| POST | `/php/player_session.php` | Stan sesji, token CSRF i wylogowanie |
| POST | `/php/get_user_data.php` | Saldo i dane ekwipunku |
| POST | `/php/buy_offer_preview.php` | Podgląd oferty kupna |
| POST | `/php/buy_offer_confirm.php` | Potwierdzenie oferty kupna |
| POST | `/php/sell_offer_preview.php` | Podgląd oferty sprzedaży |
| POST | `/php/sell_offer_confirm.php` | Potwierdzenie oferty sprzedaży |
| POST | `/php/instant_buy_preview.php` | Podgląd Instant Buy |
| POST | `/php/instant_buy_confirm.php` | Potwierdzenie Instant Buy |
| POST | `/php/instant_sell_preview.php` | Podgląd Instant Sell |
| POST | `/php/instant_sell_confirm.php` | Potwierdzenie Instant Sell |
| POST | `/php/offers.php` | Oferty gracza, anulowanie i odbiór |
| POST | `/php/history.php` | Historia transakcji |

Szczegółowe parametry i odpowiedzi opisuje `openapi.yaml`.

## Sesja i ochrona żądań

Sesja jest utrzymywana przez cookie `PHPSESSID`. Endpointy danych gracza, handlu, ofert i historii wymagają zalogowania. Potwierdzenia operacji handlowych wymagają tokenu CSRF przesłanego jako pole formularza `csrf_token`. Wylogowanie przyjmuje token w polu JSON `csrf_token`.

Podgląd operacji handlowej zapisuje plan w sesji i zwraca token CSRF. Potwierdzenie wykonuje wcześniej przygotowany plan. W Postmanie należy zachować cookie sesyjne pomiędzy żądaniami.

## Format żądań

Endpointy katalogu, sesji, danych gracza, ofert i historii odczytują JSON. Endpointy podglądu i potwierdzenia operacji handlowych odczytują dane formularza `application/x-www-form-urlencoded` lub `multipart/form-data`.

## Scenariusze demonstracyjne

1. Pobranie tagów i katalogu.
2. Wyszukanie przedmiotu oraz pobranie jego najlepszych ofert.
3. Logowanie i odczyt stanu sesji.
4. Pobranie salda i ekwipunku.
5. Przygotowanie i potwierdzenie oferty BUY.
6. Przygotowanie i potwierdzenie oferty SELL.
7. Wykonanie Instant Buy i Instant Sell.
8. Odczyt ofert, anulowanie oferty i odbiór zrealizowanych zasobów.
9. Odczyt historii z filtrami i paginacją.
10. Próby z niepoprawnymi danymi oraz bez wymaganej sesji lub tokenu CSRF.

Kolekcja Postman zawiera żądania bazowe. Wartości identyfikatorów, dane konta i parametry transakcji należy dopasować do danych w lokalnej bazie.

## Uwagi

Konfiguracja `php/database.php` wymaga dostosowania do środowiska uruchomieniowego.
