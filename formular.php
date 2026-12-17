<?php
/* Versand der Website-Formulare (Anfrage, Online-Termin, Bewerbung, Widerruf) auf dem Netcup-Webhosting.
   Die Angaben gehen als E-Mail an den Betrieb, hier wird nichts davon gespeichert.
   Zugangsdaten stehen NICHT hier, sondern in igelbrink-formular.php eine Ebene über dem Website-Ordner
   (Vorlage: tools/igelbrink-formular.beispiel.php). Läuft ab PHP 7.4, ohne weitere Bibliotheken.
   Aufruf aus js/main.js (Antwort als JSON), ohne JavaScript als einfache HTML-Seite. */

declare(strict_types=1);
ini_set('display_errors', '0');
date_default_timezone_set('Europe/Berlin');

const TELEFON = '02594 7843823';
const MAIL_ADRESSE = 'info@lackiertechnik-igelbrink.de';
const MAX_DATEI = 5 * 1024 * 1024;      // je Datei, wie data-max-mb in den Formularen
const MAX_GESAMT = 15 * 1024 * 1024;    // alle Dateien zusammen
const MAX_ANZAHL = 5;

const LEISTUNGEN = [
    'unfall' => 'Unfall und Versicherungsschaden', 'karosserie' => 'Karosseriebau', 'lack' => 'Fahrzeuglackierung',
    'caravan' => 'Wohnmobil und Caravan', 'classic' => 'Oldtimer-Restauration', 'smart' => 'Smart Repair',
    'glas' => 'Autoglas-Service', 'unterboden' => 'Hohlraum-/Unterbodenschutz', 'geschaeft' => 'Geschäftskunden/Flotte',
    'sonstiges' => 'Sonstiges',
];

/* Felder je Formular: Name => [Beschriftung in der E-Mail, größte Länge, Pflicht] */
const FORMULARE = [
    'anfrage' => [
        'betreff' => 'Anfrage', 'danke' => 'Vielen Dank für Ihre Anfrage. Wir melden uns bei Ihnen.',
        'felder' => ['name' => ['Name', 120, true], 'telefon' => ['Telefon', 60, false], 'email' => ['E-Mail', 160, false],
            'wunschtermin' => ['Wunschtermin', 10, false], 'marke' => ['Marke', 80, false], 'modell' => ['Modell', 80, false],
            'nachricht' => ['Nachricht', 5000, false]],
        'kanal' => true, 'leistungen' => true, 'datenschutz' => true, 'dateien' => null,
    ],
    'termin' => [
        'betreff' => 'Online-Termin', 'danke' => 'Vielen Dank für Ihre Nachricht. Wir melden uns bei Ihnen, um den Termin abzustimmen.',
        'felder' => ['name' => ['Name', 120, true], 'telefon' => ['Telefon', 60, true], 'email' => ['E-Mail', 160, true],
            'nachricht' => ['Nachricht', 5000, true]],
        'kanal' => false, 'leistungen' => true, 'datenschutz' => true, 'dateien' => 'fahrzeugschein',
    ],
    'bewerbung' => [
        'betreff' => 'Bewerbung', 'danke' => 'Vielen Dank für deine Bewerbung. Wir melden uns bei dir.',
        'felder' => ['name' => ['Name', 120, true], 'telefon' => ['Telefon', 60, false], 'email' => ['E-Mail', 160, false],
            'stelle' => ['Stelle', 80, true], 'nachricht' => ['Nachricht', 5000, false]],
        'kanal' => true, 'leistungen' => false, 'datenschutz' => true, 'dateien' => 'unterlagen',
    ],
    'widerruf' => [
        'betreff' => 'Widerruf', 'danke' => 'Ihr Widerruf ist bei uns eingegangen. Eine Bestätigung mit Datum und Uhrzeit haben wir Ihnen per E-Mail geschickt.',
        'felder' => ['name' => ['Name', 120, true], 'email' => ['E-Mail', 160, true], 'vertragsnummer' => ['Bestellnummer / Vertragsnummer', 80, true],
            'vertragsdatum' => ['Vertragsdatum', 10, false], 'grund' => ['Grund', 5000, false]],
        'kanal' => false, 'leistungen' => false, 'datenschutz' => false, 'dateien' => null,
    ],
];

// ---------- Antwort ----------

function antwort(int $status, bool $ok, string $text): void
{
    http_response_code($status);
    header('Cache-Control: no-store');
    if (strpos($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json') !== false) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => $ok, 'meldung' => $text], JSON_UNESCAPED_UNICODE);
        exit;
    }
    header('Content-Type: text/html; charset=utf-8');
    $titel = $ok ? 'Nachricht gesendet' : 'Nachricht nicht gesendet';
    echo '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
        . '<meta name="robots" content="noindex"><title>' . $titel . ' – Lackiertechnik Igelbrink</title>'
        . '<link rel="stylesheet" href="/css/tokens.css"><link rel="stylesheet" href="/css/base.css"><link rel="stylesheet" href="/css/components.css"></head>'
        . '<body><main class="zone zone--first"><h1>' . $titel . '</h1><p>' . htmlspecialchars($text, ENT_QUOTES, 'UTF-8') . '</p>'
        . '<p><a class="btn" href="/">Zur Startseite</a></p></main></body></html>';
    exit;
}

function fehler(int $status, string $text): void
{
    antwort($status, false, $text);
}

function kontaktweg(): string
{
    return ' Sie erreichen uns auch telefonisch unter ' . TELEFON . ' oder per E-Mail an ' . MAIL_ADRESSE . '.';
}

// ---------- Eingaben ----------

function laenge(string $s): int
{
    return (int) preg_match_all('/./us', $s);
}

/* Text säubern: gültiges UTF-8, keine Steuerzeichen; einzeilige Felder ohne Umbruch (schützt auch die E-Mail-Kopfzeilen) */
function text($wert, int $max, bool $mehrzeilig): string
{
    if (!is_string($wert) || !preg_match('//u', $wert)) {
        return '';
    }
    $wert = str_replace(["\r\n", "\r"], "\n", $wert);
    $wert = (string) preg_replace($mehrzeilig ? '/[^\P{C}\n\t]/u' : '/\p{C}+/u', $mehrzeilig ? '' : ' ', $wert);
    $wert = trim($wert);
    return laenge($wert) > $max ? (string) preg_replace('/^(.{' . $max . '}).*$/us', '$1', $wert) . ' […]' : $wert;
}

/* Größte erlaubte Datei: unsere Grenze oder die des Servers, falls die kleiner ist */
function dateigrenze(): int
{
    $wert = trim((string) ini_get('upload_max_filesize'));
    $server = (int) $wert * ([ 'k' => 1024, 'm' => 1048576, 'g' => 1073741824 ][strtolower(substr($wert, -1))] ?? 1);
    return $server > 0 ? min(MAX_DATEI, $server) : MAX_DATEI;
}

/* Dateiname nur aus ASCII-Zeichen, damit ihn jedes E-Mail-Programm richtig anzeigt */
function dateiname(string $name, int $nr): string
{
    $name = strtr(text($name, 80, false), ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'Ä' => 'Ae', 'Ö' => 'Oe', 'Ü' => 'Ue', 'ß' => 'ss', ' […]' => '']);
    $name = trim((string) preg_replace('/[^A-Za-z0-9_-]+/', ' ', $name));
    return $name !== '' ? $name : 'Datei ' . $nr;
}

/* Hochgeladene Dateien prüfen: Anzahl, Größe und echter Inhalt (nicht nur die Endung) */
function dateien(?string $feld): array
{
    $f = $feld !== null ? ($_FILES[$feld] ?? null) : null;
    if (!$f || !is_array($f['name'])) {
        return [];
    }
    $liste = [];
    $gesamt = 0;
    foreach ($f['name'] as $i => $name) {
        if ($f['error'][$i] === UPLOAD_ERR_NO_FILE) {
            continue;
        }
        if ($f['error'][$i] === UPLOAD_ERR_INI_SIZE || $f['error'][$i] === UPLOAD_ERR_FORM_SIZE || $f['size'][$i] > MAX_DATEI) {
            fehler(413, 'Eine Datei ist zu groß. Erlaubt sind höchstens ' . floor(dateigrenze() / 1048576) . ' MB je Datei.');
        }
        if ($f['error'][$i] !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'][$i])) {
            fehler(400, 'Eine Datei konnte nicht übertragen werden. Bitte versuchen Sie es noch einmal.');
        }
        $inhalt = (string) file_get_contents($f['tmp_name'][$i]);
        $gesamt += strlen($inhalt);
        if (strncmp($inhalt, '%PDF-', 5) === 0) {
            $art = ['application/pdf', 'pdf'];
        } elseif (strncmp($inhalt, "\xFF\xD8\xFF", 3) === 0) {
            $art = ['image/jpeg', 'jpg'];
        } elseif (strncmp($inhalt, "\x89PNG\r\n\x1A\n", 8) === 0) {
            $art = ['image/png', 'png'];
        } else {
            fehler(415, 'Eine Datei hat ein anderes Format. Bitte nur PDF, JPG oder PNG.');
        }
        $stamm = (string) preg_replace('~^.*[/\\\\]|\.[^.]*$~us', '', (string) $name);
        $liste[] = ['name' => dateiname($stamm, $i + 1) . '.' . $art[1], 'art' => $art[0], 'inhalt' => $inhalt];
    }
    if (count($liste) > MAX_ANZAHL || $gesamt > MAX_GESAMT) {
        fehler(413, 'Bitte höchstens ' . MAX_ANZAHL . ' Dateien mit zusammen 15 MB.');
    }
    return $liste;
}

/* Höchstzahl je Absender: 5 in 10 Minuten, 20 am Tag; insgesamt 100 je Stunde. Gespeichert wird nur ein Hash der IP-Adresse
   mit täglich neuem Zufallswert, ältere Dateien werden gelöscht. */
function bremse(): void
{
    $dir = rtrim(sys_get_temp_dir(), '/\\') . '/igelbrink-formular';
    if (!is_dir($dir) && !@mkdir($dir, 0700) && !is_dir($dir)) {
        return;
    }
    $jetzt = time();
    foreach (glob($dir . '/*') ?: [] as $alt) {
        if (@filemtime($alt) < $jetzt - 86400) {
            @unlink($alt);
        }
    }
    $salzDatei = $dir . '/salz-' . date('Ymd');
    if (!is_file($salzDatei)) {
        @file_put_contents($salzDatei, bin2hex(random_bytes(16)), LOCK_EX);
        @chmod($salzDatei, 0600);
    }
    $salz = (string) @file_get_contents($salzDatei);
    $ip = hash_hmac('sha256', (string) ($_SERVER['REMOTE_ADDR'] ?? ''), $salz);
    foreach ([[$ip, [[600, 5], [86400, 20]]], ['alle', [[3600, 100]]]] as [$wer, $grenzen]) {
        $h = @fopen($dir . '/z-' . $wer, 'c+');
        if (!$h) {
            continue;
        }
        flock($h, LOCK_EX);
        $zeiten = array_filter(array_map('intval', explode("\n", (string) stream_get_contents($h))), function ($t) use ($jetzt) {
            return $t > $jetzt - 86400;
        });
        $voll = false;
        foreach ($grenzen as [$dauer, $max]) {
            $voll = $voll || count(array_filter($zeiten, function ($t) use ($jetzt, $dauer) { return $t > $jetzt - $dauer; })) >= $max;
        }
        if (!$voll) {
            $zeiten[] = $jetzt;
            ftruncate($h, 0);
            rewind($h);
            fwrite($h, implode("\n", $zeiten));
        }
        flock($h, LOCK_UN);
        fclose($h);
        if ($voll) {
            fehler(429, 'Es wurden gerade zu viele Nachrichten gesendet. Bitte versuchen Sie es später noch einmal.' . kontaktweg());
        }
    }
}

// ---------- E-Mail ----------

function kopf(string $s): string
{
    if (!preg_match('/[^\x20-\x7E]/', $s)) {
        return $s;
    }
    // RFC 2047 in Stücken von höchstens 45 Byte, ohne UTF-8-Zeichen zu zerteilen
    preg_match_all('/.{1,11}/us', $s, $m);
    return implode("\r\n ", array_map(function ($t) { return '=?UTF-8?B?' . base64_encode($t) . '?='; }, $m[0]));
}

/* Baut die Nachricht; Rückgabe [Kopfzeilen als Liste, Inhalt] */
function nachricht(array $cfg, string $an, string $betreff, string $text, string $antwortAn, array $dateien): array
{
    $absender = $cfg['absender'];
    $domain = substr((string) strrchr($absender, '@'), 1);
    $k = [
        'Date' => date('r'),
        'From' => kopf('Website Lackiertechnik Igelbrink') . ' <' . $absender . '>',
        'To' => '<' . $an . '>',
        'Subject' => kopf($betreff),
        'Message-ID' => '<' . bin2hex(random_bytes(12)) . '@' . $domain . '>',
        'MIME-Version' => '1.0',
        'Auto-Submitted' => 'auto-generated',
    ];
    if ($antwortAn !== '') {
        $k['Reply-To'] = '<' . $antwortAn . '>';
    }
    $teil = chunk_split(base64_encode(str_replace("\n", "\r\n", $text)), 76, "\r\n");
    if (!$dateien) {
        $k['Content-Type'] = 'text/plain; charset=UTF-8';
        $k['Content-Transfer-Encoding'] = 'base64';
        return [$k, $teil];
    }
    $g = 'igelbrink-' . bin2hex(random_bytes(12));
    $k['Content-Type'] = 'multipart/mixed; boundary="' . $g . '"';
    $inhalt = "--$g\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n$teil";
    foreach ($dateien as $d) {
        $inhalt .= "--$g\r\nContent-Type: {$d['art']}\r\nContent-Transfer-Encoding: base64\r\n"
            . "Content-Disposition: attachment; filename=\"{$d['name']}\"\r\n\r\n"
            . chunk_split(base64_encode($d['inhalt']), 76, "\r\n");
    }
    return [$k, $inhalt . "--$g--\r\n"];
}

function senden(array $cfg, string $an, string $betreff, string $text, string $antwortAn = '', array $dateien = []): void
{
    [$k, $inhalt] = nachricht($cfg, $an, $betreff, $text, $antwortAn, $dateien);
    if (($cfg['versand'] ?? 'smtp') === 'mail') {
        $betreffKopf = $k['Subject'];
        unset($k['To'], $k['Subject']);
        $zeilen = [];
        foreach ($k as $n => $w) {
            $zeilen[] = "$n: $w";
        }
        if (!mail($an, $betreffKopf, $inhalt, implode("\r\n", $zeilen), '-f' . $cfg['absender'])) {
            throw new RuntimeException('mail() abgelehnt');
        }
        return;
    }
    $roh = '';
    foreach ($k as $n => $w) {
        $roh .= "$n: $w\r\n";
    }
    smtp($cfg, $an, $roh . "\r\n" . $inhalt);
}

function smtp(array $cfg, string $an, string $roh): void
{
    $host = (string) $cfg['smtp_host'];
    $lokal = $host === '127.0.0.1';      // nur für Tests ohne Verschlüsselung
    $s = @stream_socket_client(($lokal ? 'tcp://' : 'ssl://') . $host . ':' . (int) $cfg['smtp_port'], $nr, $txt, 15, STREAM_CLIENT_CONNECT,
        stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true, 'peer_name' => $host]]));
    if (!$s) {
        throw new RuntimeException("SMTP-Verbindung: $nr $txt");
    }
    stream_set_timeout($s, 30);
    $lies = function (string $soll, string $schritt) use ($s): void {
        do {
            $z = fgets($s, 1024);
            if ($z === false) {
                throw new RuntimeException("SMTP $schritt: keine Antwort");
            }
        } while (isset($z[3]) && $z[3] === '-');
        if (strncmp($z, $soll, strlen($soll)) !== 0) {
            throw new RuntimeException("SMTP $schritt: " . substr(trim($z), 0, 3));
        }
    };
    $schreib = function (string $daten) use ($s): void {
        for ($i = 0, $n = strlen($daten); $i < $n; $i += $w) {
            $w = fwrite($s, substr($daten, $i, 65536));
            if (!$w) {
                throw new RuntimeException('SMTP: Verbindung abgebrochen');
            }
        }
    };
    try {
        $lies('220', 'Begrüßung');
        $schreib('EHLO ' . (preg_match('/^[a-z0-9.-]+$/i', (string) ($_SERVER['SERVER_NAME'] ?? '')) ? $_SERVER['SERVER_NAME'] : 'localhost') . "\r\n");
        $lies('250', 'EHLO');
        $schreib("AUTH LOGIN\r\n");
        $lies('334', 'AUTH');
        $schreib(base64_encode((string) $cfg['smtp_benutzer']) . "\r\n");
        $lies('334', 'Benutzer');
        $schreib(base64_encode((string) $cfg['smtp_passwort']) . "\r\n");
        $lies('235', 'Anmeldung');
        $schreib('MAIL FROM:<' . $cfg['absender'] . ">\r\n");
        $lies('250', 'Absender');
        $schreib("RCPT TO:<$an>\r\n");
        $lies('25', 'Empfänger');
        $schreib("DATA\r\n");
        $lies('354', 'DATA');
        $schreib(preg_replace('/^\./m', '..', $roh) . "\r\n.\r\n");
        $lies('250', 'Übergabe');
        @fwrite($s, "QUIT\r\n");
    } finally {
        fclose($s);
    }
}

// ---------- Ablauf ----------

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    fehler(405, 'Bitte nutzen Sie das Formular auf unserer Website.');
}

// Nur Anfragen von der eigenen Website
$herkunft = (string) ($_SERVER['HTTP_ORIGIN'] ?? $_SERVER['HTTP_REFERER'] ?? '');
$eigen = strtolower((string) preg_replace('/:\d+$/', '', (string) ($_SERVER['HTTP_HOST'] ?? '')));
if ($herkunft === '' || strtolower((string) parse_url($herkunft, PHP_URL_HOST)) !== $eigen) {
    fehler(403, 'Die Nachricht konnte nicht gesendet werden.' . kontaktweg());
}

// Zu große Uploads verwirft PHP komplett, dann kommt gar kein Feld an
if (!$_POST && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
    fehler(413, 'Die Dateien sind zusammen zu groß. Bitte senden Sie kleinere Dateien.' . kontaktweg());
}

$id = is_string($_POST['formular'] ?? null) ? $_POST['formular'] : '';
if (!isset(FORMULARE[$id])) {
    fehler(400, 'Die Nachricht konnte nicht gesendet werden.' . kontaktweg());
}
$f = FORMULARE[$id];
$du = $id === 'bewerbung';

// Spam-Schutz: unsichtbares Feld ausgefüllt oder in unter 3 Sekunden abgeschickt
$dauer = $_POST['dauer'] ?? '';
if (trim((string) (is_string($_POST['zusatz'] ?? '') ? $_POST['zusatz'] ?? '' : 'x')) !== '' || (is_string($dauer) && ctype_digit($dauer) && (int) $dauer < 3)) {
    fehler(422, 'Die Nachricht wurde als Spam eingestuft und nicht gesendet.' . kontaktweg());
}

$werte = [];
foreach ($f['felder'] as $name => [$titel, $max, $pflicht]) {
    $werte[$name] = text($_POST[$name] ?? '', $max, $name === 'nachricht' || $name === 'grund');
    if ($pflicht && $werte[$name] === '') {
        fehler(422, ($du ? 'Bitte fülle' : 'Bitte füllen Sie') . ' das Feld „' . $titel . '“ aus.');
    }
}
if ($f['kanal'] && $werte['telefon'] === '' && $werte['email'] === '') {
    fehler(422, $du ? 'Bitte gib eine Telefonnummer oder eine E-Mail-Adresse an.' : 'Bitte geben Sie eine Telefonnummer oder eine E-Mail-Adresse an.');
}
if ($werte['email'] !== '' && !filter_var($werte['email'], FILTER_VALIDATE_EMAIL)) {
    fehler(422, $du ? 'Bitte prüfe deine E-Mail-Adresse.' : 'Bitte prüfen Sie Ihre E-Mail-Adresse.');
}
foreach (['wunschtermin', 'vertragsdatum'] as $name) {
    if (($werte[$name] ?? '') !== '') {
        $d = DateTime::createFromFormat('!Y-m-d', $werte[$name]);
        $werte[$name] = $d && $d->format('Y-m-d') === $werte[$name] ? $d->format('d.m.Y') : '';
    }
}
$leistungen = [];
if ($f['leistungen']) {
    foreach ((array) ($_POST['leistungen'] ?? []) as $l) {
        if (is_string($l) && isset(LEISTUNGEN[$l])) {
            $leistungen[$l] = LEISTUNGEN[$l];
        }
    }
    if (!$leistungen) {
        fehler(422, 'Bitte wählen Sie mindestens eine Leistung aus.');
    }
}
if ($f['datenschutz'] && empty($_POST['datenschutz'])) {
    fehler(422, $du ? 'Bitte bestätige den Datenschutzhinweis.' : 'Bitte bestätigen Sie den Datenschutzhinweis.');
}
$dateien = dateien($f['dateien']);

$cfgDatei = dirname(__DIR__) . '/igelbrink-formular.php';
$cfg = is_file($cfgDatei) ? require $cfgDatei : null;
if (!is_array($cfg) || empty($cfg['empfaenger']) || empty($cfg['absender'])) {
    error_log('Formular: Konfiguration igelbrink-formular.php fehlt oder ist unvollständig');
    fehler(503, 'Das Formular ist noch nicht eingerichtet.' . kontaktweg());
}

bremse();

$zeit = date('d.m.Y, H:i:s') . ' Uhr';
$zeilen = [];
foreach ($f['felder'] as $name => [$titel]) {
    if ($werte[$name] !== '' && $name !== 'nachricht' && $name !== 'grund') {
        $zeilen[] = $titel . ': ' . $werte[$name];
    }
    if ($name === 'email' && $leistungen) {
        $zeilen[] = 'Leistungen: ' . implode(', ', $leistungen);
    }
}
$langtext = $werte['nachricht'] ?? $werte['grund'] ?? '';
$angaben = implode("\n", $zeilen) . ($langtext !== '' ? "\n\n" . ($id === 'widerruf' ? 'Grund' : 'Nachricht') . ":\n" . $langtext : '');
$anhang = $dateien ? "\n\nAnhänge: " . implode(', ', array_column($dateien, 'name')) : '';

// Viele Links deuten auf Werbung hin: trotzdem zustellen, aber im Betreff kennzeichnen
$verdacht = preg_match_all('~https?://|www\.~i', $langtext) > 2 ? '[Spamverdacht] ' : '';
$an = $du && !empty($cfg['empfaenger_bewerbung']) ? $cfg['empfaenger_bewerbung'] : $cfg['empfaenger'];

try {
    senden($cfg, $an, $verdacht . $f['betreff'] . ' über die Website: ' . $werte['name'],
        $f['betreff'] . " über lackiertechnik-igelbrink.de\nEingegangen: $zeit\n\n" . $angaben . $anhang . "\n", $werte['email'], $dateien);
} catch (Throwable $e) {
    error_log('Formular ' . $id . ': ' . $e->getMessage());     // ohne Angaben der Absenderin oder des Absenders
    fehler(502, ($du ? 'Deine' : 'Ihre') . ' Nachricht konnte gerade nicht gesendet werden.' . kontaktweg());
}

if ($id === 'widerruf') {
    // Eingangsbestätigung mit Inhalt, Datum und Uhrzeit. Links werden entfernt, damit niemand darüber Werbung an Dritte verschickt.
    $kopie = (string) preg_replace('~(https?://|www\.)\S+~i', '[Link entfernt]', $angaben);
    try {
        senden($cfg, $werte['email'], 'Eingangsbestätigung: Ihr Widerruf',
            "Guten Tag,\n\nIhr Widerruf ist am $zeit bei uns eingegangen. Ihre Angaben:\n\n" . $kopie
            . "\n\nWenn Sie keinen Widerruf gesendet haben, antworten Sie bitte kurz auf diese E-Mail.\n\nLackiertechnik Igelbrink\nMarko Igelbrink\n"
            . "Telgenkamp 31, 48249 Dülmen\nTelefon: " . TELEFON . "\nE-Mail: " . MAIL_ADRESSE . "\n", MAIL_ADRESSE);
    } catch (Throwable $e) {
        error_log('Formular widerruf, Bestätigung: ' . $e->getMessage());
        antwort(200, true, 'Ihr Widerruf ist am ' . $zeit . ' bei uns eingegangen. Die Bestätigung per E-Mail konnte nicht verschickt werden, bitte notieren Sie sich den Zeitpunkt.');
    }
}

antwort(200, true, $f['danke']);
