<?php

// Blocca l'accesso diretto: il file può essere solo incluso da sendmail.php.
if (!defined('MANFORTE_SENDMAIL')) {
    http_response_code(403);
    exit;
}

return [
    'smtp_host' => 'HOST',
    'smtp_port' => 465,
    'smtp_user' => 'USR',
    'smtp_pass' => 'PSW',

    'mail_from'      => 'USR',
    'mail_from_name' => 'Sito Manforte - Lavora con noi',
    'mail_to'        => 'USR',

    'max_file_mb' => 5,

    'pagina_successo' => 'grazie.html',
    'pagina_form'     => 'lavoraconnoi.html',
];
