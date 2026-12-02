<?php

require_once __DIR__ . '/../vendor/autoload.php';

function WalidujId(mixed $wartosc): ?int
{
    if (!is_string($wartosc) || !preg_match('/\A[1-9][0-9]*\z/', $wartosc)) {
        return null;
    }

    $id = filter_var($wartosc, FILTER_VALIDATE_INT);
    return ($id !== false && $id > 0) ? $id : null;
}

function WalidujAlias(mixed $wartosc): ?string
{
    if (!is_string($wartosc) || !preg_match('/\A[a-z0-9-]{1,20}\z/', $wartosc)) {
        return null;
    }

    return $wartosc;
}

function WalidujTytul(mixed $wartosc): ?string
{
    if (!is_string($wartosc)) {
        return null;
    }

    $tytul = trim($wartosc);
    $dlugosc = mb_strlen($tytul, 'UTF-8');

    if ($dlugosc < 1 || $dlugosc > 255) {
        return null;
    }

    return $tytul;
}

function WalidujStatus(array $danePost): ?int
{
    if (!array_key_exists('status', $danePost)) {
        return 0;
    }

    if (is_string($danePost['status']) && $danePost['status'] === '1') {
        return 1;
    }

    return null;
}

function UtworzPurifier(): HTMLPurifier
{
    $config = HTMLPurifier_Config::createDefault();
    $config->set('Core.Encoding', 'UTF-8');
    $config->set('Cache.DefinitionImpl', null);
    $config->set('Attr.EnableID', true);
    $config->set('Attr.AllowedFrameTargets', ['_blank']);
    $config->set('URI.AllowedSchemes', [
        'http' => true,
        'https' => true,
        'mailto' => true,
    ]);
    $config->set('HTML.SafeIframe', true);
    $config->set('URI.SafeIframeRegexp', '%^https://www\.youtube\.com/embed/[A-Za-z0-9_-]+$%');

    $config->set(
        'HTML.Allowed',
        'section[class|id],article[class|id],div[class|id|role],'
        . 'h2[class|id],h3[class|id],h4[class|id],p[class|id],br,strong,em,b,i,span[class|id],'
        . 'ul[class|id|aria-live],ol[class|id],li[class|id|hidden],'
        . 'a[href|target|class|id|title],'
        . 'img[src|alt|width|height|class|id],'
        . 'table[class|id],caption,thead,tbody,tr,th[scope],td,'
        . 'button[type|class|id],'
        . 'input[type|id|placeholder|class],'
        . 'iframe[src|title|class|width|height|frameborder|allow|referrerpolicy|allowfullscreen]'
    );

    $def = $config->getHTMLDefinition(true);
    $def->addElement('section', 'Block', 'Flow', 'Common');
    $def->addElement('article', 'Block', 'Flow', 'Common');
    $def->addElement('button', 'Inline', 'Inline', 'Common', [
        'type' => 'Enum#button,submit,reset',
    ]);
    $def->addElement('input', 'Inline', 'Empty', 'Common', [
        'type' => 'Enum#search',
        'placeholder' => 'Text',
    ]);
    $def->addAttribute('div', 'role', 'Text');
    $def->addAttribute('ul', 'aria-live', 'Text');
    $def->addAttribute('li', 'hidden', 'Bool');
    $def->addAttribute('iframe', 'title', 'Text');
    $def->addAttribute('iframe', 'allow', 'Text');
    $def->addAttribute('iframe', 'referrerpolicy', 'Text');
    $def->addAttribute('iframe', 'allowfullscreen', 'Bool');

    return new HTMLPurifier($config);
}

function OczyscHtml(string $html): string
{
    static $purifier = null;
    if ($purifier === null) {
        $purifier = UtworzPurifier();
    }

    return $purifier->purify($html);
}

function WalidujTresc(mixed $wartosc): ?string
{
    if (!is_string($wartosc)) {
        return null;
    }

    $czystaTresc = OczyscHtml($wartosc);

    if (trim($czystaTresc) === '') {
        return null;
    }

    if (strlen($czystaTresc) > 60000) {
        return null;
    }

    return $czystaTresc;
}
