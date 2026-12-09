# ProgAppWWW_Kotyrba

Wersja: v1.7

## Zależności

- jQuery 4.0.0 (`vendor/jquery-4.0.0.min.js`)
- HTML Purifier (`ezyang/htmlpurifier`, instalowany przez Composer)
- PHPMailer (`phpmailer/phpmailer`, instalowany przez Composer)
- Mailpit

## Instrukcja

Wymagania:
- XAMPP (Apache + MySQL/MariaDB + PHP)
- Composer
- Mailpit
- przeglądarka

1. Skopiować zawartość katalogu `lab8` do folderu `htdocs\lab8` w lokalizacji instalacji XAMPP-a.
2. W katalogu `htdocs\lab8` zainstalować zależności PHP:
```bash
composer install
```
3. Uruchomić Apache i MySQL w XAMPP.
4. Uruchomić lokalny serwer poczty testowej Mailpit (bez przekazywania poczty na zewnątrz):
```bash
mailpit --smtp 127.0.0.1:1025 --listen 127.0.0.1:8025
```
Skrzynka testowa jest dostępna pod adresem `http://127.0.0.1:8025`.
5. W phpMyAdmin utworzyć bazę `moja_strona_lab8` z kodowaniem `utf8mb4` (`utf8mb4_unicode_ci`) i zaimportować kolejno:
   - `sql/schema.sql`
   - `sql/seed.sql`
   - `sql/08_admin.sql`
6. Utworzyć konta bazy danych (z własnymi hasłami):
```sql
CREATE USER 'cms_reader'@'127.0.0.1' IDENTIFIED BY 'HASLO_ODCZYT';
GRANT SELECT ON moja_strona_lab8.page_list TO 'cms_reader'@'127.0.0.1';

CREATE USER 'cms_admin'@'127.0.0.1' IDENTIFIED BY 'HASLO_ADMIN';
GRANT SELECT, INSERT, UPDATE, DELETE ON moja_strona_lab8.page_list TO 'cms_admin'@'127.0.0.1';

CREATE USER 'cms_auth'@'127.0.0.1' IDENTIFIED BY 'HASLO_AUTH';
GRANT SELECT, UPDATE ON moja_strona_lab8.admin_accounts TO 'cms_auth'@'127.0.0.1';
FLUSH PRIVILEGES;
```
7. Wygenerować skrót hasła do panelu administratora (co najmniej 12 znaków):
```bash
php -r "echo password_hash('HASLO_PANELU', PASSWORD_DEFAULT) . PHP_EOL;"
```
8. Dodać lokalnie konto administratora w tabeli `admin_accounts`:
```sql
INSERT INTO moja_strona_lab8.admin_accounts (login, email, password_hash)
VALUES ('admin', 'admin@sklep.test', 'WYGENEROWANY_HASH');
```
9. Skopiować pliki przykładowe jako lokalne konfiguracje i uzupełnić dane dostępowe:
   - `cfg.example.php` → `cfg.php`
   - `admin/cfg_admin.example.php` → `admin/cfg_admin.php`
   - `cfg_auth.example.php` → `cfg_auth.php`
   - `cfg_mail.example.php` → `cfg_mail.php` (z `smtp_host = 127.0.0.1`, `smtp_port = 1025`, fikcyjnymi adresami np. `kontakt@sklep.test` i `base_url = http://localhost/lab8`)
10. W przeglądarce otworzyć:
    - sklep i kontakt: `http://localhost/lab8/index.php?idp=kontakt`
    - panel CMS: `http://localhost/lab8/admin/admin.php`
    - reset hasła: `http://localhost/lab8/reset_hasla.php`

## Wyniki testów LAB8

| Próba | Kroki | Wynik oczekiwany | Wynik rzeczywisty |
|---|---|---|---|
| Kontakt i odświeżenie | Wysłanie formularza na `index.php?idp=kontakt` z polskimi znakami, sprawdzenie nagłówków w Mailpit, zakładki Sieć oraz odświeżenie strony (F5). | Jest jeden e-mail z poprawnymi `From`, `To` i `Reply-To` oraz polskimi znakami. Po POST `303` następuje `GET`; odświeżenie nie wysyła wiadomości drugi raz. | Wynik rzeczywisty zgadza się z wynikiem oczekiwanym |
| Błędy i awaria poczty | Wysłanie błędnego e-maila i pustego pola, żądanie bez tokenu CSRF, ponowne poprawne wysłanie przed upływem 30 s oraz wysłanie po 30 s przy wyłączonym Mailpit. | Błędny e-mail lub puste pole: `400`. Brak CSRF: `403`. Zbyt szybka ponowna wysyłka: `429`. Przy wyłączonym Mailpit, po upływie limitu, kontakt daje `503`. | Wynik rzeczywisty zgadza się z wynikiem oczekiwanym |
| Prośba o link | Wysłanie prośby o reset na `reset_hasla.php` dla znanego oraz nieznanego adresu e-mail (z zachowaniem limitu 30 s), sprawdzenie Mailpit i kolumn `reset_token_hash`, `reset_expires_at` w bazie. | Znany i nieznany adres dają ten sam komunikat i kod odpowiedzi (`303` → `GET`). Mailpit odbiera link tylko dla istniejącego konta. W bazie zapisany jest skrót SHA-256 kodu; w wiadomości nie ma hasła. | Wynik rzeczywisty zgadza się z wynikiem oczekiwanym |
| Zmiana hasła i sesja | Zalogowanie do panelu i zapisanie wyboru produktu w `lab4.php` w pierwszej sesji, dwukrotne otwarcie linku resetu przez `GET`, zmiana hasła przez `POST`, próba logowania starym i nowym hasłem oraz odświeżenie pierwszej sesji i `lab4.php`. | Dwa wejścia przez `GET` nie zużywają linku. Po zmianie stare hasło jest odrzucane, a nowe pozwala się zalogować. Sesja sprzed resetu traci dostęp do CMS (zmiana `session_version`), ale zachowuje wybór produktu w `lab4.php`. | Wynik rzeczywisty zgadza się z wynikiem oczekiwanym |
| Ważność linku | Ponowna próba użycia już wykorzystanego linku, wysłanie nowej prośby i próba użycia zastąpionego linku, oraz ręczne cofnięcie `reset_expires_at` w bazie na czas przeszły i próba zmiany hasła. | Użyty i zastąpiony link dają `400`. Próba z wygasłym linkiem również daje `400` i nie zmienia hasła w bazie. | Wynik rzeczywisty zgadza się z wynikiem oczekiwanym |
| Funkcje z poprzednich zajęć | Zapis i edycja podstrony w panelu CMS, sprawdzenie ukrycia szkicu (`status = 0`), działanie katalogu, strony z filmami, AJAX (`status.php`) oraz przywrócenie danych testowych. | Panel nadal zapisuje podstrony, szkic jest ukryty (`404`), a katalog, filmy i AJAX działają poprawnie. | Wynik rzeczywisty zgadza się z wynikiem oczekiwanym |

## Źródła grafik

- farby https://www.stormplastyczny.pl/userdata/public/gfx/68764/Farby-olejne-Van-Gogh-Starter-Box-XL-zestaw-w-drewnianej-skrzynce-12-x-40-ml-akcesoria-01.jpg
- szkicownik https://oxford-sklep.pl/userdata/public/gfx/10770/400152648_1100_print.jpg
- ołówki https://biurowe-szkolne.pl/images/Zestaw-olowkow-12-sztuk-5B-5H-Koh-i-noor-1500-w-metalowej-kasetce.jpg