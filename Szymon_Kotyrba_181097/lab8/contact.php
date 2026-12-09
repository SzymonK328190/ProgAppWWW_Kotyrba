<?php

require_once __DIR__ . '/vendor/autoload.php';
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception as MailException;

function pobierzTokenCsrf(string $klucz): string {
    if(!isset($_SESSION[$klucz]) || $_SESSION[$klucz] === '' || !is_string($_SESSION[$klucz])) {
        $_SESSION[$klucz] = bin2hex(random_bytes(32));
    }
    return $_SESSION[$klucz];
}

function sprawdzTokenCsrf(string $klucz): bool
{
    if (
        isset($_SESSION[$klucz], $_POST['csrf_token'])
        && is_string($_SESSION[$klucz])
        && is_string($_POST['csrf_token'])
        && hash_equals($_SESSION[$klucz], $_POST['csrf_token'])
    ) {
        return true;
    }
    return false;
}

function czyLimitPrzekroczony(string $klucz, int $sekundy = 30): bool {
    return (isset($_SESSION[$klucz]) && (time() - (int)$_SESSION[$klucz]) < $sekundy);
}

function zapiszCzasProby(string $klucz): void {
    $_SESSION[$klucz] = time();
}

function PokazKontakt(array $dane = [], array $bledy = [], string $sukces = ''): string {
    $token = htmlspecialchars(pobierzTokenCsrf('csrf_kontakt'), ENT_QUOTES, 'UTF-8');
    $podany_email = htmlspecialchars((string)($dane['email'] ?? ''), ENT_QUOTES, 'UTF-8');
    $podany_temat = htmlspecialchars((string)($dane['temat'] ?? ''), ENT_QUOTES, 'UTF-8');
    $podana_tresc = htmlspecialchars((string)($dane['tresc'] ?? ''), ENT_QUOTES, 'UTF-8');

    $sukces_html = '';
    if ($sukces !== '') {
        $sukces_html = '<p class="success-message">' . htmlspecialchars($sukces, ENT_QUOTES, 'UTF-8') . '</p>';
    }

    $blad_html = '';
    if(!empty($bledy)) {
        $blad_html = "<ul class='error-message'>";
        foreach($bledy as $blad) {
            $blad_html = $blad_html . "<li>" . htmlspecialchars($blad, ENT_QUOTES, 'UTF-8') . "</li>";
        }
        $blad_html .= '</ul>';
    }

    return <<<HTML
    <section>
        {$sukces_html}
        {$blad_html}
        <form method="post" action="index.php?idp=kontakt" class="admin-form" novalidate>
            <input type="hidden" name="csrf_token" value="{$token}">
            <div>
                <label for="kontakt-email">Adres e-mail</label>
                <input type="email" id="kontakt-email" name="email" value="{$podany_email}">
            </div>
            <div>
                <label for="kontakt-temat">Temat</label>
                <input type="text" id="kontakt-temat" name="temat" value="{$podany_temat}">
            </div>
            <div>
                <label for="kontakt-tresc">Treść</label>
                <textarea id="kontakt-tresc" name="tresc">{$podana_tresc}</textarea>
            </div>
            <button type="submit">Wyślij</button>
        </form>
    </section>
    HTML;
}

function WyslijMailKontakt(array $mailConfig): array
{
    if (!sprawdzTokenCsrf('csrf_kontakt')) {
        http_response_code(403);
        return ['bledy' => ['Nieprawidłowy token CSRF.'], 'dane' => []];
    }

    if (
        !isset($_POST['email'], $_POST['temat'], $_POST['tresc'])
        || !is_string($_POST['email'])
        || !is_string($_POST['temat'])
        || !is_string($_POST['tresc'])
    ) {
        http_response_code(400);
        return ['bledy' => ['Nieprawidłowe dane formularza.'], 'dane' => []];
    }

    $email = trim($_POST['email']);
    $temat = trim($_POST['temat']);
    $tresc = trim($_POST['tresc']);
    $dane = ['email' => $email, 'temat' => $temat, 'tresc' => $tresc];
    $bledy = [];

    if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
        $bledy[] = 'Podaj poprawny adres e-mail.';
    }
    $dlugoscTematu = mb_strlen($temat, 'UTF-8');
    if ($dlugoscTematu < 3 || $dlugoscTematu > 120) {
        $bledy[] = 'Temat musi mieć od 3 do 120 znaków.';
    }
    $dlugoscTresci = mb_strlen($tresc, 'UTF-8');
    if ($dlugoscTresci < 10 || $dlugoscTresci > 2000) {
        $bledy[] = 'Treść wiadomości musi mieć od 10 do 2000 znaków.';
    }

    if (!empty($bledy)) {
        http_response_code(400);
        return ['bledy' => $bledy, 'dane' => $dane];
    }

    if (czyLimitPrzekroczony('limit_kontakt', 30)) {
        http_response_code(429);
        return ['bledy' => ['Zbyt częste wysyłanie wiadomości. Poczekaj 30 sekund.'], 'dane' => $dane];
    }

    $stalyTemat = 'Nowa wiadomość z formularza kontaktowego';
    $pelnaTresc = "Temat: {$temat}\n\n{$tresc}";

    if (!WyslijMailSmtp($mailConfig, $mailConfig['contact_to'], $stalyTemat, $pelnaTresc, $email)) {
        http_response_code(503);
        return ['bledy' => ['Usługa pocztowa jest chwilowo niedostępna. Spróbuj ponownie później.'], 'dane' => $dane];
    }

    zapiszCzasProby('limit_kontakt');
    $_SESSION['kontakt_sukces'] = 'Wiadomość została wysłana.';
    header('Location: index.php?idp=kontakt', true, 303);
    exit;
}

function PrzypomnijHaslo(PDO $pdoAuth, array $mailConfig): array
{
    if (!sprawdzTokenCsrf('csrf_reset')) {
        http_response_code(403);
        return ['bledy' => ['Nieprawidłowy token CSRF.'], 'email' => ''];
    }

    if (!isset($_POST['email']) || !is_string($_POST['email'])) {
        http_response_code(400);
        return ['bledy' => ['Podaj poprawny adres e-mail.'], 'email' => ''];
    }

    $email = trim($_POST['email']);
    if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
        http_response_code(400);
        return ['bledy' => ['Podaj poprawny adres e-mail.'], 'email' => $email];
    }

    if (czyLimitPrzekroczony('limit_reset', 30)) {
        http_response_code(429);
        return ['bledy' => ['Zbyt częste prośby o reset hasła. Poczekaj 30 sekund.'], 'email' => $email];
    }

    zapiszCzasProby('limit_reset');

    $stmt = $pdoAuth->prepare(
        'SELECT id, email FROM admin_accounts WHERE email = :email LIMIT 1'
    );
    $stmt->execute([':email' => $email]);
    $konto = $stmt->fetch();

    if ($konto !== false) {
        $kod = bin2hex(random_bytes(32));
        $kodHash = hash('sha256', $kod);

        $update = $pdoAuth->prepare(
            'UPDATE admin_accounts
             SET reset_token_hash = :hash,
                 reset_expires_at = UTC_TIMESTAMP() + INTERVAL 15 MINUTE
             WHERE id = :id'
        );
        $update->execute([
            ':hash' => $kodHash,
            ':id' => (int)$konto['id'],
        ]);

        $baseUrl = rtrim($mailConfig['base_url'], '/');
        $link = $baseUrl . '/reset_hasla.php?token=' . $kod;
        $tresc = "Otrzymano prośbę o ustawienie nowego hasła do panelu CMS.\n\n"
            . "Aby ustawić nowe hasło, otwórz poniższy jednorazowy link (ważny 15 minut):\n"
            . $link . "\n";

        WyslijMailSmtp($mailConfig, $konto['email'], 'Reset hasła do panelu CMS', $tresc);
    }

    $_SESSION['reset_info'] = 'Jeśli adres należy do konta, sprawdź skrzynkę';
    header('Location: reset_hasla.php', true, 303);
    exit;
}

function WyslijMailSmtp($mailConfig, string $odbiorca, string $temat, string $tresc, ?string $replyTo = null): bool
{
    try {
        $mail = new PHPMailer(true);
        $mail->isSMTP();
        $mail->Host = $mailConfig['smtp_host'];
        $mail->Port = $mailConfig['smtp_port'];
        $mail->SMTPAuth = false;
        $mail->SMTPAutoTLS = false;
        $mail->CharSet = 'UTF-8';
        $mail->isHTML(false);
        $mail->setFrom($mailConfig['from_email'],
        $mailConfig['from_name']);
        $mail->addAddress($odbiorca);
        if($replyTo !== null && $replyTo !== '') {
            $mail->addReplyTo($replyTo);
        }
        $mail->Subject = $temat;
        $mail->Body = $tresc;
        $mail->send();
        return true;
    }
    catch (MailException $e) {
        error_log('[lab8 SMPT] ' . $e->getMessage());
        return false;
    }
}