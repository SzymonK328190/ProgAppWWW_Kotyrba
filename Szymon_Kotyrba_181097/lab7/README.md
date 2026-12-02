# ProgAppWWW_Kotyrba

Wersja: v1.6

## Zależności

- jQuery 4.0.0 (`vendor/jquery-4.0.0.min.js`)
- HTML Purifier (`ezyang/htmlpurifier`, instalowany przez Composer)

## Instrukcja

Wymagania
- XAMPP (Apache + MySQL/MariaDB + PHP)
- Composer
- przeglądarka

1. Przenieść zawartość katalogu `lab7` do folderu `htdocs\lab7` w lokalizacji instalacji XAMPP'a.
2. W katalogu `htdocs\lab7` zainstalować zależności PHP:
```bash
composer install
```
3. Uruchomić Apache i MySQL w XAMPP.
4. W phpMyAdmin utworzyć bazę `moja_strona` z kodowaniem `utf8mb4` (`utf8mb4_unicode_ci`) i zaimportować kolejno `sql/schema.sql` oraz `sql/seed.sql`.
5. Utworzyć konta bazy danych (z własnymi hasłami):
```sql
CREATE USER 'cms_reader'@'127.0.0.1' IDENTIFIED BY 'HASLO_ODCZYT';
GRANT SELECT ON moja_strona.page_list TO 'cms_reader'@'127.0.0.1';

CREATE USER 'cms_admin'@'127.0.0.1' IDENTIFIED BY 'HASLO_ADMIN';
GRANT SELECT, INSERT, UPDATE, DELETE ON moja_strona.page_list TO 'cms_admin'@'127.0.0.1';
FLUSH PRIVILEGES;
```
6. Wygenerować skrót hasła do panelu administratora:
```bash
php -r "echo password_hash('HASLO_PANELU', PASSWORD_DEFAULT) . PHP_EOL;"
```
7. Skopiować `cfg.example.php` jako `cfg.php` oraz `admin/cfg_admin.example.php` jako `admin/cfg_admin.php` i uzupełnić dane dostępowe (hash hasła zapisać w pojedynczych apostrofach `'...'`).
8. W przeglądarce otworzyć `localhost/lab7/index.php` oraz panel `localhost/lab7/admin/admin.php`.

## Wyniki testów LAB7

| Próba | Kroki | Wynik oczekiwany | Wynik rzeczywisty |
|---|---|---|---|
| Dostęp do panelu | Otwarcie `admin/admin.php` bez logowania oraz wysłanie bezpośredniego POST dodania, edycji i usunięcia. | Bez logowania widać formularz, a nie listę ani edytor. Bezpośredni POST dodania, edycji i usunięcia daje 403; baza pozostaje bez zmian. | Wynik rzeczywisty zgadza się z wynikiem oczekiwanym |
| Logowanie i sesja | Próba logowania błędnym hasłem, poprawne logowanie (sprawdzenie `PHPSESSID`), wylogowanie i sprawdzenie wyboru w `lab4.php`. | Błędne hasło ponownie pokazuje formularz i nie ustawia flagi. Poprawne logowanie zmienia id sesji i otwiera panel. Po wylogowaniu zapis jest zablokowany, a wcześniejszy wybór w katalogu pozostaje. | Wynik rzeczywisty zgadza się z wynikiem oczekiwanym |
| Dodanie i publikacja | Dodanie szkicu (`status = 0`), potem zmiana na opublikowany (`status = 1`), oraz próba dodania powtórzonego aliasu. | Zmieniają się menu i dostępność adresu publicznego. Powtórzony alias daje 409 bez utworzenia rekordu. | Wynik rzeczywisty zgadza się z wynikiem oczekiwanym |
| Edycja i odświeżenie | Zmiana tytułu i treści, sprawdzenie Network (POST 303 -> GET 200), odświeżenie F5 oraz zapis bez zmiany pól. | Id i alias pozostają te same. Widać POST 303, potem GET 200; odświeżenie nie ponawia operacji. Zapis niezmienionych pól też kończy się sukcesem. | Wynik rzeczywisty zgadza się z wynikiem oczekiwanym |
| Usuwanie i strona główna | Wejście GET na usuwanie, anulowanie, potwierdzony POST usunięcia testowego rekordu, oraz próba usunięcia lub wyłączenia `glowna`. | GET i anulowanie nie usuwają. Potwierdzony POST usuwa tylko wskazany rekord. Usunięcie lub wyłączenie `glowna` daje 409. Inne strony działają. | Wynik rzeczywisty zgadza się z wynikiem oczekiwanym |
| Walidacja i token CSRF | Sprawdzenie pustego tytułu, `id=0`, tablicy zamiast `id`, niepoprawnego aliasu, nieistniejącego dodatniego `id` oraz braku/zmiany tokenu CSRF. | Błędne dane: 400. Nieistniejące dodatnie `id`: 404. Brak lub zmiana tokenu: 403. Dane nie zmieniają się. | Wynik rzeczywisty zgadza się z wynikiem oczekiwanym |
| Treść HTML i stare funkcje | Próba wstawienia `<script>`, `onclick` i `</textarea>`, oraz sprawdzenie polskich znaków, trzech filmów, AJAX (`status.php`) i katalogu z sesją. | Skrypt, `onclick` i zamknięcie `textarea` nie uruchamiają kodu w panelu ani sklepie. Zachowane są polskie znaki, trzy filmy, AJAX i katalog z sesją. | Wynik rzeczywisty zgadza się z wynikiem oczekiwanym |
| Awaria połączenia panelu | Tymczasowe ustawienie błędnego portu w `admin/cfg_admin.php`, sprawdzenie panelu i strony publicznej, przywrócenie portu. | Błędny port w `cfg_admin.php` daje 500 bez szczegółów technicznych. Publiczny odczyt przez `cfg.php` nadal działa. | Wynik rzeczywisty zgadza się z wynikiem oczekiwanym |


## Źródła grafik

- farby https://www.stormplastyczny.pl/userdata/public/gfx/68764/Farby-olejne-Van-Gogh-Starter-Box-XL-zestaw-w-drewnianej-skrzynce-12-x-40-ml-akcesoria-01.jpg
- szkicownik https://oxford-sklep.pl/userdata/public/gfx/10770/400152648_1100_print.jpg
- ołówki https://biurowe-szkolne.pl/images/Zestaw-olowkow-12-sztuk-5B-5H-Koh-i-noor-1500-w-metalowej-kasetce.jpg