<?php

$isHttps = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
session_set_cookie_params([
    'path' => '/',
    'httponly' => true,
    'samesite' => 'Lax',
    'secure' => $isHttps,
]);
session_start();

require_once __DIR__ . '/walidacja.php';

function pobierzToken(): string
{
    if (!isset($_SESSION['csrf_admin']) || !is_string($_SESSION['csrf_admin']) || $_SESSION['csrf_admin'] === '') {
        $_SESSION['csrf_admin'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_admin'];
}

function sprawdzToken(): bool
{
    if (
        isset($_SESSION['csrf_admin'], $_POST['csrf_token'])
        && is_string($_SESSION['csrf_admin'])
        && is_string($_POST['csrf_token'])
        && hash_equals($_SESSION['csrf_admin'], $_POST['csrf_token'])
    ) {
        return true;
    }
    return false;
}

function PobierzStronePoId(PDO $pdo, int $id): ?array
{
    $sql = 'SELECT id, alias, page_title, page_content, status
            FROM page_list
            WHERE id = :id
            LIMIT 1';
    $stmt = $pdo->prepare($sql);
    $stmt->execute([':id' => $id]);
    $rekord = $stmt->fetch();

    return $rekord !== false ? $rekord : null;
}

function FormularzLogowania(string $token, string $komunikat_bledu = ''): string
{
    $safeToken = htmlspecialchars($token, ENT_QUOTES, 'UTF-8');
    $bladHtml = '';
    if ($komunikat_bledu !== '') {
        $bladHtml = '<p class="error-message">' . htmlspecialchars($komunikat_bledu, ENT_QUOTES, 'UTF-8') . '</p>';
    }

    return <<<HTML
    <section>
        <h2>Logowanie do panelu CMS</h2>
        {$bladHtml}
        <form method="post" action="admin.php" class="admin-form">
            <input type="hidden" name="csrf_token" value="{$safeToken}">
            <input type="hidden" name="akcja" value="logowanie">
            <div>
                <label for="admin-login">Login</label>
                <input type="text" id="admin-login" name="login" required autocomplete="username">
            </div>
            <div>
                <label for="admin-haslo">Hasło</label>
                <input type="password" id="admin-haslo" name="haslo" required autocomplete="current-password">
            </div>
            <button type="submit">Zaloguj</button>
        </form>
        <p><a href="../reset_hasla.php">Nie pamiętam hasła</a></p>
    </section>
    HTML;
}

function wyczyscSesjeAdmina(): void {
    unset(
    $_SESSION['admin_zalogowany'],
    $_SESSION['admin_id'],
    $_SESSION['admin_session_version'],
    $_SESSION['csrf_admin']
);
}

function sprawdzSesjeAdmina(PDO $pdoAuth): bool
{
    if (
        empty($_SESSION['admin_zalogowany'])
        || !isset($_SESSION['admin_id'], $_SESSION['admin_session_version'])
    ) {
        return false;
    }
    $stmt = $pdoAuth->prepare(
        'SELECT session_version FROM admin_accounts WHERE id = :id LIMIT 1'
    );
    $stmt->execute([':id' => (int)$_SESSION['admin_id']]);
    $konto = $stmt->fetch();

    if ($konto === false || (int)$konto['session_version'] !== (int)$_SESSION['admin_session_version']) {
        wyczyscSesjeAdmina();
        return false;
    }

    return true;
}


function FormularzPodstrony(string $tryb, string $token, array $dane, string $komunikat_bledu = ''): string
{
    $safeToken = htmlspecialchars($token, ENT_QUOTES, 'UTF-8');
    $safeAlias = htmlspecialchars((string)($dane['alias'] ?? ''), ENT_QUOTES, 'UTF-8');
    $safeTytul = htmlspecialchars((string)($dane['page_title'] ?? ''), ENT_QUOTES, 'UTF-8');
    $safeTresc = htmlspecialchars((string)($dane['page_content'] ?? ''), ENT_QUOTES, 'UTF-8');
    $checked = ((int)($dane['status'] ?? 0) === 1) ? ' checked' : '';

    $bladHtml = '';
    if ($komunikat_bledu !== '') {
        $bladHtml = '<p class="error-message">' . htmlspecialchars($komunikat_bledu, ENT_QUOTES, 'UTF-8') . '</p>';
    }

    if ($tryb === 'dodaj') {
        $naglowek = 'Dodaj nową podstronę';
        $przycisk = 'Dodaj podstronę';
        $ukryteId = '';
        $poleAliasu = <<<HTML
        <div>
            <label for="page-alias">Alias (1–20 znaków: małe litery a-z, cyfry, łącznik)</label>
            <input type="text" id="page-alias" name="alias" value="{$safeAlias}" maxlength="20" required>
        </div>
        HTML;
    } else {
        $naglowek = 'Edytuj podstronę';
        $przycisk = 'Zapisz zmiany';
        $id = (int)($dane['id'] ?? 0);
        $ukryteId = '<input type="hidden" name="id" value="' . $id . '">';
        $poleAliasu = <<<HTML
        <div>
            <label>Alias (bez możliwości zmiany)</label>
            <p><strong>{$safeAlias}</strong></p>
        </div>
        HTML;
    }

    return <<<HTML
    <section>
        <h2>{$naglowek}</h2>
        {$bladHtml}
        <form method="post" action="admin.php" class="admin-form">
            <input type="hidden" name="csrf_token" value="{$safeToken}">
            <input type="hidden" name="akcja" value="{$tryb}">
            {$ukryteId}
            {$poleAliasu}
            <div>
                <label for="page-title">Tytuł strony (1–255 znaków)</label>
                <input type="text" id="page-title" name="page_title" value="{$safeTytul}" maxlength="255" required>
            </div>
            <div>
                <label for="page-content">Treść HTML</label>
                <textarea id="page-content" name="page_content" required>{$safeTresc}</textarea>
            </div>
            <div class="checkbox-row">
                <input type="checkbox" id="page-status" name="status" value="1"{$checked}>
                <label for="page-status">Opublikowana (widoczna w sklepie i menu)</label>
            </div>
            <div class="admin-actions">
                <button type="submit">{$przycisk}</button>
                <a href="admin.php">Anuluj i wróć do listy</a>
            </div>
        </form>
    </section>
    HTML;
}

function ListaPodstron(PDO $pdo): string
{
    $sql = 'SELECT id, alias, page_title, status FROM page_list ORDER BY id';
    $stmt = $pdo->prepare($sql);
    $stmt->execute();

    $wierszeHtml = '';
    while ($wiersz = $stmt->fetch()) {
        $id = (int)$wiersz['id'];
        $alias = htmlspecialchars($wiersz['alias'], ENT_QUOTES, 'UTF-8');
        $tytul = htmlspecialchars($wiersz['page_title'], ENT_QUOTES, 'UTF-8');
        $statusTekst = ((int)$wiersz['status'] === 1) ? 'Opublikowana (1)' : 'Szkic (0)';

        $wierszeHtml .= "<tr>
            <td>{$id}</td>
            <td>{$alias}</td>
            <td>{$tytul}</td>
            <td>{$statusTekst}</td>
            <td>
                <a href=\"admin.php?akcja=edytuj&amp;id={$id}\">Edytuj</a> |
                <a href=\"admin.php?akcja=usun&amp;id={$id}\">Usuń</a>
            </td>
        </tr>";
    }

    return <<<HTML
    <section>
        <h2>Lista podstron</h2>
        <div class="admin-actions">
            <a href="admin.php?akcja=dodaj">Nowa podstrona</a>
            <a href="../index.php?idp=glowna">Wróć do sklepu</a>
        </div>
        <table class="admin-table">
            <thead>
                <tr>
                    <th scope="col">ID</th>
                    <th scope="col">Alias</th>
                    <th scope="col">Tytuł</th>
                    <th scope="col">Status</th>
                    <th scope="col">Akcje</th>
                </tr>
            </thead>
            <tbody>
                {$wierszeHtml}
            </tbody>
        </table>
    </section>
    HTML;
}

function DodajNowaPodstrone(PDO $pdo, string $token): string
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        return FormularzPodstrony('dodaj', $token, [
            'alias' => '',
            'page_title' => '',
            'page_content' => '',
            'status' => 0,
        ]);
    }

    $alias = WalidujAlias($_POST['alias'] ?? null);
    $tytul = WalidujTytul($_POST['page_title'] ?? null);
    $tresc = WalidujTresc($_POST['page_content'] ?? null);
    $status = WalidujStatus($_POST);

    $daneFormularza = [
        'alias' => is_string($_POST['alias'] ?? null) ? $_POST['alias'] : '',
        'page_title' => is_string($_POST['page_title'] ?? null) ? $_POST['page_title'] : '',
        'page_content' => is_string($_POST['page_content'] ?? null) ? $_POST['page_content'] : '',
        'status' => $status ?? 0,
    ];

    if ($alias === null || $tytul === null || $tresc === null || $status === null) {
        http_response_code(400);
        return FormularzPodstrony('dodaj', $token, $daneFormularza, 'Nieprawidłowe dane formularza (sprawdź alias, tytuł, treść i status).');
    }

    try {
        $sql = 'INSERT INTO page_list (alias, page_title, page_content, status)
                VALUES (:alias, :page_title, :page_content, :status)';
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':alias' => $alias,
            ':page_title' => $tytul,
            ':page_content' => $tresc,
            ':status' => $status,
        ]);
    } catch (PDOException $e) {
        if ($e->getCode() === '23000' || (($e->errorInfo[1] ?? null) === 1062)) {
            http_response_code(409);
            return FormularzPodstrony('dodaj', $token, $daneFormularza, 'Podstrona o takim aliasie już istnieje.');
        }
        throw $e;
    }

    $_SESSION['admin_komunikat'] = 'Dodano nową podstronę.';
    header('Location: admin.php', true, 303);
    exit;
}

function EdytujPodstrone(PDO $pdo, string $token): string
{
    $suroweId = ($_SERVER['REQUEST_METHOD'] === 'POST') ? ($_POST['id'] ?? null) : ($_GET['id'] ?? null);
    $id = WalidujId($suroweId);

    if ($id === null) {
        http_response_code(400);
        return '<section><p class="error-message">400 - Nieprawidłowy identyfikator podstrony.</p><p><a href="admin.php">Wróć do listy</a></p></section>';
    }

    $rekord = PobierzStronePoId($pdo, $id);
    if ($rekord === null) {
        http_response_code(404);
        return '<section><p class="error-message">404 nie znaleziono podstrony o podanym ID.</p><p><a href="admin.php">Wróć do listy</a></p></section>';
    }

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        return FormularzPodstrony('edytuj', $token, $rekord);
    }

    $tytul = WalidujTytul($_POST['page_title'] ?? null);
    $tresc = WalidujTresc($_POST['page_content'] ?? null);
    $status = WalidujStatus($_POST);

    $daneFormularza = [
        'id' => $id,
        'alias' => $rekord['alias'],
        'page_title' => is_string($_POST['page_title'] ?? null) ? $_POST['page_title'] : $rekord['page_title'],
        'page_content' => is_string($_POST['page_content'] ?? null) ? $_POST['page_content'] : $rekord['page_content'],
        'status' => $status ?? (int)$rekord['status'],
    ];

    if ($tytul === null || $tresc === null || $status === null) {
        http_response_code(400);
        return FormularzPodstrony('edytuj', $token, $daneFormularza, 'Nieprawidłowe dane formularza (sprawdź tytuł, treść i status).');
    }

    if ($rekord['alias'] === 'glowna' && $status === 0) {
        http_response_code(409);
        return FormularzPodstrony('edytuj', $token, $daneFormularza, '409 - Nie można wyłączyć strony głównej (glowna).');
    }

    $sql = 'UPDATE page_list
            SET page_title = :page_title, page_content = :page_content, status = :status
            WHERE id = :id';
    $stmt = $pdo->prepare($sql);
    $stmt->execute([
        ':page_title' => $tytul,
        ':page_content' => $tresc,
        ':status' => $status,
        ':id' => $id,
    ]);

    $_SESSION['admin_komunikat'] = 'Zapisano zmiany podstrony.';
    header('Location: admin.php', true, 303);
    exit;
}

function UsunPodstrone(PDO $pdo, string $token): string
{
    $suroweId = ($_SERVER['REQUEST_METHOD'] === 'POST') ? ($_POST['id'] ?? null) : ($_GET['id'] ?? null);
    $id = WalidujId($suroweId);

    if ($id === null) {
        http_response_code(400);
        return '<section><p class="error-message">400 - Nieprawidłowy identyfikator podstrony.</p><p><a href="admin.php">Wróć do listy</a></p></section>';
    }

    $rekord = PobierzStronePoId($pdo, $id);
    if ($rekord === null) {
        http_response_code(404);
        return '<section><p class="error-message">404 - Nie znaleziono podstrony o podanym ID.</p><p><a href="admin.php">Wróć do listy</a></p></section>';
    }

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        $safeToken = htmlspecialchars($token, ENT_QUOTES, 'UTF-8');
        $safeAlias = htmlspecialchars($rekord['alias'], ENT_QUOTES, 'UTF-8');
        $safeTytul = htmlspecialchars($rekord['page_title'], ENT_QUOTES, 'UTF-8');

        return <<<HTML
        <section>
            <h2>Potwierdź usunięcie podstrony</h2>
            <p>Czy na pewno chcesz usunąć podstronę <strong>#{$id}</strong> ({$safeAlias} — {$safeTytul})?</p>
            <form method="post" action="admin.php" class="admin-form">
                <input type="hidden" name="csrf_token" value="{$safeToken}">
                <input type="hidden" name="akcja" value="usun">
                <input type="hidden" name="id" value="{$id}">
                <div class="admin-actions">
                    <button type="submit" id="reset-button">Potwierdź usunięcie</button>
                    <a href="admin.php">Anuluj</a>
                </div>
            </form>
        </section>
        HTML;
    }

    if ($rekord['alias'] === 'glowna') {
        http_response_code(409);
        return '<section><p class="error-message">409 - Nie można usunąć strony głównej (glowna).</p><p><a href="admin.php">Wróć do listy</a></p></section>';
    }

    $sql = 'DELETE FROM page_list WHERE id = :id';
    $stmt = $pdo->prepare($sql);
    $stmt->execute([':id' => $id]);

    $_SESSION['admin_komunikat'] = 'Usunięto podstronę.';
    header('Location: admin.php', true, 303);
    exit;
}

function obsluzLogowanie(PDO $pdoAuth): string
{
    if (!isset($_POST['login'], $_POST['haslo']) || !is_string($_POST['login']) || !is_string($_POST['haslo'])) {
        http_response_code(400);
        return 'Nieprawidłowe dane logowania.';
    }

    $stmt = $pdoAuth->prepare(
        'SELECT id, password_hash, session_version FROM admin_accounts WHERE login = :login LIMIT 1'
    );
    $stmt->execute([':login' => $_POST['login']]);
    $konto = $stmt->fetch();

    if ($konto === false || !password_verify($_POST['haslo'], $konto['password_hash'])) {
        return 'Nieprawidłowy login lub hasło';
    }

    session_regenerate_id(true);
    $_SESSION['admin_zalogowany'] = true;
    $_SESSION['admin_id'] = (int)$konto['id'];
    $_SESSION['admin_session_version'] = (int)$konto['session_version'];
    $_SESSION['csrf_admin'] = bin2hex(random_bytes(32));
    header('Location: admin.php', true, 303);
    exit;
}

$bladSerwera = '';
$komunikat_bledu = '';
$komunikatSukcesu = '';
$trescWidoku = '';

if (isset($_SESSION['admin_komunikat']) && is_string($_SESSION['admin_komunikat'])) {
    $komunikatSukcesu = $_SESSION['admin_komunikat'];
    unset($_SESSION['admin_komunikat']);
}

$dozwoloneWidoki = ['lista', 'dodaj', 'edytuj', 'usun'];
$dozwolonePosty = ['logowanie', 'wylogowanie', 'dodaj', 'edytuj', 'usun'];

try {
    require_once __DIR__ . '/cfg_admin.php';
    require_once __DIR__ . '/../cfg_auth.php';

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!sprawdzToken()) {
            http_response_code(403);
            $komunikat_bledu = '403 - Nieprawidłowy lub brakujący token CSRF.';
        } elseif (!isset($_POST['akcja']) || !is_string($_POST['akcja']) || !in_array($_POST['akcja'], $dozwolonePosty, true)) {
            http_response_code(400);
            $komunikat_bledu = '400 - Nieprawidłowa akcja.';
        } else {
            $akcjaPost = $_POST['akcja'];
            if ($akcjaPost === 'logowanie') {
                $komunikat_bledu = obsluzLogowanie($pdoAuth);
            } elseif ($akcjaPost === 'wylogowanie') {
                wyczyscSesjeAdmina();
                header('Location: admin.php', true, 303);
                exit;
            } elseif (!sprawdzSesjeAdmina($pdoAuth)) {
                http_response_code(403);
                $komunikat_bledu = '403 - Brak dostępu.';
            } elseif ($akcjaPost === 'dodaj') {
                $trescWidoku = DodajNowaPodstrone($pdoAdmin, pobierzToken());
            } elseif ($akcjaPost === 'edytuj') {
                $trescWidoku = EdytujPodstrone($pdoAdmin, pobierzToken());
            } elseif ($akcjaPost === 'usun') {
                $trescWidoku = UsunPodstrone($pdoAdmin, pobierzToken());
            }
        }
    } else {
        $zalogowany = sprawdzSesjeAdmina($pdoAuth);
        if ($zalogowany) {
            $widok = 'lista';
            if (isset($_GET['akcja'])) {
                if (is_string($_GET['akcja']) && in_array($_GET['akcja'], $dozwoloneWidoki, true)) {
                    $widok = $_GET['akcja'];
                } else {
                    http_response_code(400);
                    $komunikat_bledu = '400 - Nieprawidłowa akcja.';
                }
            }

            if ($komunikat_bledu === '') {
                if ($widok === 'lista') {
                    $trescWidoku = ListaPodstron($pdoAdmin);
                } elseif ($widok === 'dodaj') {
                    $trescWidoku = DodajNowaPodstrone($pdoAdmin, pobierzToken());
                } elseif ($widok === 'edytuj') {
                    $trescWidoku = EdytujPodstrone($pdoAdmin, pobierzToken());
                } elseif ($widok === 'usun') {
                    $trescWidoku = UsunPodstrone($pdoAdmin, pobierzToken());
                }
            }
        }
    }
} catch (PDOException $e) {
    http_response_code(500);
    $bladSerwera = '500 - Wewnętrzny błąd serwera. Spróbuj ponownie później.';
    $trescWidoku = '';
    error_log('[lab7 admin DB] ' . $e->getMessage());
}

$zalogowany = !empty($_SESSION['admin_zalogowany']);
?>

<!DOCTYPE html>
<html lang="pl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link href="../css/style.css" rel="stylesheet">
    <script src="../js/main.js" defer></script>
    <script src="../vendor/jquery-4.0.0.min.js" defer></script>
    <script src="../js/lab3.js" defer></script>
    <title>Panel CMS</title>
</head>
<body>
<header>
    <h1>Panel CMS</h1>
    <nav>
        <ul>
            <li><a href="../index.php?idp=glowna">Wróć do sklepu</a></li>
            <?php if ($zalogowany && $bladSerwera === ''): ?>
                <li><a href="admin.php">Lista podstron</a></li>
                <li><a href="admin.php?akcja=dodaj">Nowa podstrona</a></li>
                <li id="theme-button-style"><button type="button" id="theme-button">Tryb ciemny</button></li>
                <li>
                    <form method="post" action="admin.php" class="admin-form-inline">
                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars(pobierzToken(), ENT_QUOTES, 'UTF-8'); ?>">
                        <input type="hidden" name="akcja" value="wylogowanie">
                        <button type="submit" style="margin: 0px;">Wyloguj</button>
                    </form>
                </li>
            <?php endif; ?>
        </ul>
    </nav>
</header>
<main>
<?php if ($bladSerwera !== ''): ?>
    <p class="error-message"><?php echo htmlspecialchars($bladSerwera, ENT_QUOTES, 'UTF-8'); ?></p>
<?php elseif (!$zalogowany): ?>
    <?php if ($komunikatSukcesu !== ''): ?>
        <p class="success-message"><?php echo htmlspecialchars($komunikatSukcesu, ENT_QUOTES, 'UTF-8'); ?></p>
    <?php endif; ?>
    <?php echo FormularzLogowania(pobierzToken(), $komunikat_bledu); ?>
<?php else: ?>
    <?php if ($komunikatSukcesu !== ''): ?>
        <p class="success-message"><?php echo htmlspecialchars($komunikatSukcesu, ENT_QUOTES, 'UTF-8'); ?></p>
    <?php endif; ?>
    <?php if ($komunikat_bledu !== ''): ?>
        <p class="error-message"><?php echo htmlspecialchars($komunikat_bledu, ENT_QUOTES, 'UTF-8'); ?></p>
        <p><a href="admin.php">Wróć do listy podstron</a></p>
    <?php else: ?>
        <?php echo $trescWidoku; ?>
    <?php endif; ?>
<?php endif; ?>
</main>
<footer>Sklep-Artystyczny | v1.7</footer>
</body>
</html>
