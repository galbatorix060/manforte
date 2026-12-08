<?php

ini_set('display_errors', '0');

define('MANFORTE_SENDMAIL', true);

$config = require __DIR__ . '/includes/config.php';

require __DIR__ . '/includes/PHPMailer/Exception.php';
require __DIR__ . '/includes/PHPMailer/PHPMailer.php';
require __DIR__ . '/includes/PHPMailer/SMTP.php';

use PHPMailer\PHPMailer\PHPMailer;

date_default_timezone_set('Europe/Rome');

const POSIZIONI = [
    'personale di sala'         => 'Personale di sala',
    'personale di cucina'       => 'Personale di cucina',
    'personale pizzeria'        => 'Personale pizzeria',
    'fattorino per le consegne' => 'Fattorino per le consegne',
];

const TIPI_FOTO = [
    'image/jpeg' => 'jpg',
    'image/png'  => 'png',
    'image/webp' => 'webp',
    'image/heic' => 'heic',
    'image/heif' => 'heif',
];

const TIPI_CURRICULUM = [
    'application/pdf'          => 'pdf',
    'application/msword'       => 'doc',
    'application/vnd.ms-office' => 'doc',
    'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx',
];

function vai_a($url)
{
    header('Location: ' . $url, true, 303);
    exit;
}

function errore($codice)
{
    global $config;
    vai_a($config['pagina_form'] . '?errore=' . rawurlencode($codice));
}

function campo($nome)
{
    $valore = isset($_POST[$nome]) ? $_POST[$nome] : '';
    return is_string($valore) ? trim($valore) : '';
}

function lunghezza($testo)
{
    return function_exists('mb_strlen') ? mb_strlen($testo, 'UTF-8') : strlen($testo);
}

function e($testo)
{
    return htmlspecialchars($testo, ENT_QUOTES, 'UTF-8');
}

function nome_file_sicuro($testo)
{
    $ascii = function_exists('iconv') ? @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $testo) : false;
    if ($ascii === false) {
        $ascii = $testo;
    }
    $ascii = preg_replace('/[`\'^"~]/', '', $ascii);
    $ascii = trim(preg_replace('/[^A-Za-z0-9]+/', '_', $ascii), '_');
    $ascii = substr($ascii, 0, 50);
    return $ascii !== '' ? $ascii : 'candidato';
}

function tipo_reale($percorso)
{
    if (!class_exists('finfo')) {
        error_log('[sendmail] Estensione PHP "fileinfo" non disponibile: impossibile verificare gli allegati.');
        errore('invio');
    }
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $tipo = $finfo->file($percorso);
    if (!is_string($tipo)) {
        return '';
    }

    if ($tipo === 'application/zip' || $tipo === 'application/octet-stream') {
        $contenuto = file_get_contents($percorso);
        if ($contenuto !== false
            && strncmp($contenuto, "PK\x03\x04", 4) === 0
            && strpos($contenuto, 'word/document.xml') !== false
        ) {
            return 'application/vnd.openxmlformats-officedocument.wordprocessingml.document';
        }
    }
    return $tipo;
}

function verifica_file($chiave, array $tipiAmmessi, $maxByte)
{
    if (!isset($_FILES[$chiave]['error']) || !is_int($_FILES[$chiave]['error'])) {
        errore('campi');
    }
    $file = $_FILES[$chiave];

    switch ($file['error']) {
        case UPLOAD_ERR_OK:
            break;
        case UPLOAD_ERR_INI_SIZE:
        case UPLOAD_ERR_FORM_SIZE:
            errore('dimensione');
        case UPLOAD_ERR_NO_FILE:
            errore('campi');
        default:
            error_log('[sendmail] Caricamento di "' . $chiave . '" fallito, codice PHP ' . $file['error']);
            errore('invio');
    }

    if (!is_uploaded_file($file['tmp_name'])) {
        errore('campi');
    }

    $dimensione = filesize($file['tmp_name']);
    if ($dimensione === false || $dimensione === 0) {
        errore('campi');
    }
    if ($dimensione > $maxByte) {
        errore('dimensione');
    }

    $tipo = tipo_reale($file['tmp_name']);
    if (!array_key_exists($tipo, $tipiAmmessi)) {
        errore('file_tipo');
    }

    return [
        'percorso'   => $file['tmp_name'],
        'tipo'       => $tipo,
        'estensione' => $tipiAmmessi[$tipo],
    ];
}

if (!isset($_SERVER['REQUEST_METHOD']) || $_SERVER['REQUEST_METHOD'] !== 'POST') {
    vai_a($config['pagina_form']);
}

if (empty($_POST) && empty($_FILES) && !empty($_SERVER['CONTENT_LENGTH'])) {
    errore('dimensione');
}

if (campo('sito_web') !== '') {
    vai_a($config['pagina_successo']);
}

$nome      = campo('nomeCognome');
$email     = campo('email');
$telefono  = campo('telefono');
$posizione = campo('posizione');

if ($nome === '' || $email === '' || $telefono === '' || $posizione === '' || !isset($_POST['privacy'])) {
    errore('campi');
}

if (!preg_match('//u', $nome) || preg_match('/[\x00-\x1F\x7F]/', $nome) || lunghezza($nome) < 2 || lunghezza($nome) > 100) {
    errore('campi');
}

if (strlen($email) > 254 || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
    errore('email');
}

if (!preg_match('/^[0-9+ .\-()\/]{6,25}$/', $telefono) || preg_match_all('/[0-9]/', $telefono) < 6) {
    errore('telefono');
}

if (!array_key_exists($posizione, POSIZIONI)) {
    errore('campi');
}
$posizioneEtichetta = POSIZIONI[$posizione];

$maxByte    = (int) $config['max_file_mb'] * 1024 * 1024;
$foto       = verifica_file('foto', TIPI_FOTO, $maxByte);
$curriculum = verifica_file('curriculum', TIPI_CURRICULUM, $maxByte);

if ($config['smtp_pass'] === 'INSERISCI_QUI_LA_PASSWORD' || $config['smtp_pass'] === '') {
    error_log('[sendmail] Password SMTP non impostata in includes/config.php');
    errore('invio');
}

$dataInvio    = date('d/m/Y \a\l\l\e H:i');
$telefonoLink = preg_replace('/[^0-9+]/', '', $telefono);
$nomeFile     = nome_file_sicuro($nome);

$righe = [
    'Nome e cognome' => e($nome),
    'Email'          => '<a href="mailto:' . e($email) . '">' . e($email) . '</a>',
    'Telefono'       => '<a href="tel:' . e($telefonoLink) . '">' . e($telefono) . '</a>',
    'Posizione'      => e($posizioneEtichetta),
    'Privacy'        => 'Condizioni accettate',
    'Inviata il'     => e($dataInvio),
];

$tabella = '';
foreach ($righe as $etichetta => $valore) {
    $tabella .= '<tr>'
        . '<td style="padding:8px 12px;border:1px solid #ddd;background:#f7f7f7;font-weight:bold;white-space:nowrap">' . e($etichetta) . '</td>'
        . '<td style="padding:8px 12px;border:1px solid #ddd">' . $valore . '</td>'
        . '</tr>';
}

$corpoHtml = '<!DOCTYPE html><html lang="it"><body style="font-family:Arial,sans-serif;font-size:15px;color:#222">'
    . '<h2 style="margin:0 0 12px">Nuova candidatura dal sito</h2>'
    . '<table style="border-collapse:collapse">' . $tabella . '</table>'
    . '<p style="margin-top:16px">In allegato la foto e il curriculum del candidato.<br>'
    . 'Per rispondere al candidato basta usare &laquo;Rispondi&raquo;.</p>'
    . '</body></html>';

$corpoTesto = "Nuova candidatura dal sito\n\n"
    . "Nome e cognome: $nome\n"
    . "Email: $email\n"
    . "Telefono: $telefono\n"
    . "Posizione: $posizioneEtichetta\n"
    . "Privacy: condizioni accettate\n"
    . "Inviata il: $dataInvio\n\n"
    . "In allegato la foto e il curriculum del candidato.\n"
    . "Per rispondere al candidato basta usare \"Rispondi\".\n";

$mail = new PHPMailer(true);

try {
    $mail->isSMTP();
    $mail->Host       = $config['smtp_host'];
    $mail->Port       = (int) $config['smtp_port'];
    $mail->SMTPAuth   = true;
    $mail->Username   = $config['smtp_user'];
    $mail->Password   = $config['smtp_pass'];
    $mail->SMTPSecure = $mail->Port === 465 ? PHPMailer::ENCRYPTION_SMTPS : PHPMailer::ENCRYPTION_STARTTLS;
    $mail->Timeout    = 20;
    $mail->CharSet    = PHPMailer::CHARSET_UTF8;

    $mail->setFrom($config['mail_from'], $config['mail_from_name']);
    $mail->addAddress($config['mail_to']);
    $mail->addReplyTo($email, $nome);

    $mail->Subject = 'Candidatura: ' . $posizioneEtichetta . ' - ' . $nome;
    $mail->isHTML(true);
    $mail->Body    = $corpoHtml;
    $mail->AltBody = $corpoTesto;

    $mail->addAttachment($foto['percorso'], 'Foto_' . $nomeFile . '.' . $foto['estensione'], PHPMailer::ENCODING_BASE64, $foto['tipo']);
    $mail->addAttachment($curriculum['percorso'], 'CV_' . $nomeFile . '.' . $curriculum['estensione'], PHPMailer::ENCODING_BASE64, $curriculum['tipo']);

    $mail->send();
} catch (\Throwable $ex) {
    error_log('[sendmail] Invio fallito: ' . $mail->ErrorInfo . ' | ' . $ex->getMessage());
    errore('invio');
}

vai_a($config['pagina_successo']);
