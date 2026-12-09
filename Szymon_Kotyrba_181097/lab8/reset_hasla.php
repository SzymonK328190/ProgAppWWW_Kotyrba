<?php

$isHttps = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
session_set_cookie_params([
    'path' => '/',
    'httponly' => true,
    'samesite' => 'Lax',
    'secure' => $isHttps,
]);
session_start();

header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer');

function sprawdzFormatKodu(string $kod): bool
{
    return preg_match('/\A[0-9a-f]{64}\z/', $kod) === 1;
}

function czyKodWazny(PDO $pdoAuth, string $kod): bool
{
    if (!sprawdzFormatKodu($kod)) {
        return false;
    }

    $kodHash = hash('sha256', $kod);
    $stmt = $pdoAuth->prepare(
        'SELECT id FROM admin_accounts
         WHERE reset_token_hash = :hash
           AND reset_expires_at > UTC_TIMESTAMP()
         LIMIT 1'
    );
    $stmt->execute([':hash' => $kodHash]);
    return $stmt->fetch() !== false;
}

$bledy = [];
$komunikatInfo = '';
$podanyEmail = '';
$bladSerwera = '';
$trybWidoku = 'prosba'; // 'prosba' | 'nowe_haslo' | 'blad_linku'
$aktywnyKod = '';

if (isset($_SESSION['reset_info']) && is_string($_SESSION['reset_info'])) {
    $komunikatInfo = $_SESSION['reset_info'];
    unset($_SESSION['reset_info']);
}

try {
    require_once __DIR__ . '/cfg_auth.php';
    require_once __DIR__ . '/cfg_mail.php';
    require_once __DIR__ . '/contact.php';

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $akcja = $_POST['akcja'] ?? '';

        if ($akcja === 'prosba') {
            $wynik = PrzypomnijHaslo($pdoAuth, $mailConfig);
            $bledy = $wynik['bledy'];
            $podanyEmail = $wynik['email'];
        } elseif ($akcja === 'ustaw_haslo') {
            if (!sprawdzTokenCsrf('csrf_reset')) {
                http_response_code(403);
                $bledy[] = 'Nieprawidłowy token CSRF.';
                $trybWidoku = 'blad_linku';
            } elseif (
                !isset($_POST['token'], $_POST['haslo'], $_POST['haslo2'])
                || !is_string($_POST['token'])
                || !is_string($_POST['haslo'])
                || !is_string($_POST['haslo2'])
            ) {
                http_response_code(400);
                $bledy[] = 'Nieprawidłowe dane formularza.';
                $trybWidoku = 'blad_linku';
            } else {
                $kod = $_POST['token'];
                $haslo = $_POST['haslo'];
                $haslo2 = $_POST['haslo2'];

                if (!sprawdzFormatKodu($kod)) {
                    http_response_code(400);
                    $bledy[] = 'Link resetujący jest niepoprawny, został już użyty lub wygasł.';
                    $trybWidoku = 'blad_linku';
                } else {
                    if ($haslo !== $haslo2) {
                        $bledy[] = 'Podane hasła nie są takie same.';
                    }
                    if (mb_strlen($haslo, 'UTF-8') < 12) {
                        $bledy[] = 'Hasło musi mieć co najmniej 12 znaków.';
                    }
                    if (strlen($haslo) > 72) {
                        $bledy[] = 'Hasło może mieć najwyżej 72 znaki.';
                    }

                    if (!empty($bledy)) {
                        http_response_code(400);
                        $trybWidoku = 'nowe_haslo';
                        $aktywnyKod = $kod;
                    } else {
                        $kodHash = hash('sha256', $kod);
                        $nowyHash = password_hash($haslo, PASSWORD_DEFAULT);

                        $stmt = $pdoAuth->prepare(
                            'UPDATE admin_accounts
                             SET password_hash = :password_hash,
                                 reset_token_hash = NULL,
                                 reset_expires_at = NULL,
                                 session_version = session_version + 1
                             WHERE reset_token_hash = :token_hash
                               AND reset_expires_at > UTC_TIMESTAMP()'
                        );
                        $stmt->execute([
                            ':password_hash' => $nowyHash,
                            ':token_hash' => $kodHash,
                        ]);

                        if ($stmt->rowCount() === 1) {
                            $_SESSION['admin_komunikat'] = 'Hasło zostało zmienione. Możesz się zalogować.';
                            header('Location: admin/admin.php', true, 303);
                            exit;
                        }

                        http_response_code(400);
                        $bledy[] = 'Link resetujący jest niepoprawny, został już użyty lub wygasł.';
                        $trybWidoku = 'blad_linku';
                    }
                }
            }
        } else {
            http_response_code(400);
            $bledy[] = 'Nieprawidłowe żądanie.';
        }
    } elseif (isset($_GET['token'])) {
        if (!is_string($_GET['token']) || !czyKodWazny($pdoAuth, $_GET['token'])) {
            http_response_code(400);
            $bledy[] = 'Link resetujący jest niepoprawny, został już użyty lub wygasł.';
            $trybWidoku = 'blad_linku';
        } else {
            $trybWidoku = 'nowe_haslo';
            $aktywnyKod = $_GET['token'];
        }
    }

    $csrfToken = pobierzTokenCsrf('csrf_reset');
} catch (PDOException $e) {
    http_response_code(500);
    $bladSerwera = '500 - Wewnętrzny błąd serwera. Spróbuj ponownie później.';
    error_log('[lab8 reset DB] ' . $e->getMessage());
    $csrfToken = '';
}
?>
<!DOCTYPE html>
<html lang="pl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link href="css/style.css" rel="stylesheet">
    <script src="js/main.js" defer></script>
    <script src="vendor/jquery-4.0.0.min.js" defer></script>
    <script src="js/lab3.js" defer></script>
    <title>Reset hasła - Panel CMS</title>
</head>
<body>
<header>
    <h1>Reset hasła</h1>
    <nav>
        <ul>
            <li><a href="index.php?idp=glowna">Wróć do sklepu</a></li>
            <li><a href="admin/admin.php">Logowanie do panelu</a></li>
        </ul>
    </nav>
</header>
<main>
    <?php if ($bladSerwera !== ''): ?>
        <p class="error-message"><?php echo htmlspecialchars($bladSerwera, ENT_QUOTES, 'UTF-8'); ?></p>
    <?php elseif ($trybWidoku === 'blad_linku'): ?>
        <section>
            <h2>Nieprawidłowy link</h2>
            <?php if (!empty($bledy)): ?>
                <ul class="error-message">
                    <?php foreach ($bledy as $blad): ?>
                        <li><?php echo htmlspecialchars($blad, ENT_QUOTES, 'UTF-8'); ?></li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
            <p><a href="reset_hasla.php">Wyślij nową prośbę o reset hasła</a></p>
        </section>
    <?php elseif ($trybWidoku === 'nowe_haslo'): ?>
        <section>
            <h2>Ustaw nowe hasło</h2>
            <?php if (!empty($bledy)): ?>
                <ul class="error-message">
                    <?php foreach ($bledy as $blad): ?>
                        <li><?php echo htmlspecialchars($blad, ENT_QUOTES, 'UTF-8'); ?></li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
            <form method="post" action="reset_hasla.php" class="admin-form" novalidate>
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8'); ?>">
                <input type="hidden" name="akcja" value="ustaw_haslo">
                <input type="hidden" name="token" value="<?php echo htmlspecialchars($aktywnyKod, ENT_QUOTES, 'UTF-8'); ?>">
                <div>
                    <label for="nowe-haslo">Nowe hasło (min. 12 znaków)</label>
                    <input type="password" id="nowe-haslo" name="haslo" autocomplete="new-password">
                </div>
                <div>
                    <label for="nowe-haslo-2">Powtórz nowe hasło</label>
                    <input type="password" id="nowe-haslo-2" name="haslo2" autocomplete="new-password">
                </div>
                <button type="submit">Zapisz nowe hasło</button>
            </form>
        </section>
    <?php else: ?>
        <section>
            <h2>Odzyskiwanie dostępu do panelu</h2>
            <?php if ($komunikatInfo !== ''): ?>
                <p class="success-message"><?php echo htmlspecialchars($komunikatInfo, ENT_QUOTES, 'UTF-8'); ?></p>
            <?php endif; ?>
            <?php if (!empty($bledy)): ?>
                <ul class="error-message">
                    <?php foreach ($bledy as $blad): ?>
                        <li><?php echo htmlspecialchars($blad, ENT_QUOTES, 'UTF-8'); ?></li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
            <form method="post" action="reset_hasla.php" class="admin-form" novalidate>
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8'); ?>">
                <input type="hidden" name="akcja" value="prosba">
                <div>
                    <label for="reset-email">Adres e-mail konta administratora</label>
                    <input type="email" id="reset-email" name="email" value="<?php echo htmlspecialchars($podanyEmail, ENT_QUOTES, 'UTF-8'); ?>" autocomplete="email">
                </div>
                <button type="submit">Wyślij link resetujący</button>
            </form>
        </section>
    <?php endif; ?>
</main>
<footer>Sklep-Artystyczny | v1.7</footer>
</body>
</html>
