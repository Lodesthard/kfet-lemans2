<?php

/*
 * Sends emails through an SMTP server. InfinityFree disables mail() and only lets the site connect to an external
 * SMTP server on port 587 (STARTTLS), for example Gmail with an app password.
 * Settings in database_logs.txt (written by the deployment from the GitHub secrets):
 *   SMTP_HOST (default smtp.gmail.com), SMTP_PORT (default 587, 465 = implicit TLS),
 *   SMTP_USER, SMTP_PASS, SMTP_FROM (default SMTP_USER), MAIL_TO (recipients of the backups, separated by commas)
 */

require_once(__DIR__ . '/connect.php');

function getMailSettings() {
    $config = readConfig();
    if(empty($config['SMTP_USER']) || empty($config['SMTP_PASS'])) return null;

    return [
        'host' => ($config['SMTP_HOST'] ?? '') ?: 'smtp.gmail.com',
        'port' => (int) ($config['SMTP_PORT'] ?? 0) ?: 587,
        'user' => $config['SMTP_USER'],
        // Google shows app passwords in groups of 4 letters
        'pass' => str_replace(' ', '', $config['SMTP_PASS']),
        'from' => ($config['SMTP_FROM'] ?? '') ?: $config['SMTP_USER'],
        'to' => array_values(array_filter(array_map('trim', explode(',', $config['MAIL_TO'] ?? ''))))
    ];
}

/**
 * Sends a text email with attachments ([filename => content]). Throws an Exception with the reason on failure.
 * $sslOptions is only there for tests against a local server.
 */
function sendMail($settings, $to, $subject, $text, $attachments = [], $sslOptions = []) {
    foreach(array_merge([$settings['from']], $to) as $address) {
        if(!filter_var($address, FILTER_VALIDATE_EMAIL)) throw new Exception('invalid address: ' . $address);
    }
    if(!$to) throw new Exception('no recipient');

    $context = stream_context_create(['ssl' => $sslOptions + [
        'verify_peer' => true,
        'verify_peer_name' => true,
        'peer_name' => $settings['host']
    ]]);

    $implicitTls = $settings['port'] == 465;
    $socket = @stream_socket_client(($implicitTls ? 'ssl://' : 'tcp://') . $settings['host'] . ':' . $settings['port'],
        $errno, $errstr, 20, STREAM_CLIENT_CONNECT, $context);
    if(!$socket) throw new Exception('unable to connect to ' . $settings['host'] . ':' . $settings['port'] . ' (' . $errstr . ')');
    stream_set_timeout($socket, 30);

    try {
        $hostname = preg_replace('/[^a-zA-Z0-9.-]/', '', $_SERVER['SERVER_NAME'] ?? '') ?: 'localhost';

        smtpExpect($socket, 220);
        smtpCommand($socket, 'EHLO ' . $hostname, 250);

        // Never send the password in clear
        if(!$implicitTls) {
            smtpCommand($socket, 'STARTTLS', 220);
            $method = STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT;
            if(defined('STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT')) $method |= STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT;
            if(!@stream_socket_enable_crypto($socket, true, $method)) throw new Exception('TLS negotiation failed');
            smtpCommand($socket, 'EHLO ' . $hostname, 250);
        }

        smtpCommand($socket, 'AUTH LOGIN', 334);
        smtpCommand($socket, base64_encode($settings['user']), 334);
        smtpCommand($socket, base64_encode($settings['pass']), 235, 'AUTH (password)');

        smtpCommand($socket, 'MAIL FROM:<' . $settings['from'] . '>', 250);
        foreach($to as $address) smtpCommand($socket, 'RCPT TO:<' . $address . '>', [250, 251]);
        smtpCommand($socket, 'DATA', 354);

        $message = buildMailMessage($settings['from'], $to, $subject, $text, $attachments, $hostname);
        // A line starting with a dot would be taken for the end of the message
        $message = preg_replace('/^\./m', '..', $message);
        smtpWrite($socket, $message . "\r\n.\r\n");
        smtpExpect($socket, 250);

        smtpCommand($socket, 'QUIT', 221);
    } finally {
        fclose($socket);
    }
}

function buildMailMessage($from, $to, $subject, $text, $attachments, $hostname) {
    $boundary = 'kfet-' . bin2hex(random_bytes(12));

    $headers = [
        'From: Kfet <' . $from . '>',
        'To: ' . implode(', ', $to),
        'Subject: =?UTF-8?B?' . base64_encode($subject) . '?=',
        'Date: ' . date('r'),
        'Message-ID: <' . bin2hex(random_bytes(16)) . '@' . $hostname . '>',
        'MIME-Version: 1.0',
        'Content-Type: multipart/mixed; boundary="' . $boundary . '"'
    ];

    $body = '--' . $boundary . "\r\n"
        . "Content-Type: text/plain; charset=UTF-8\r\n"
        . "Content-Transfer-Encoding: base64\r\n\r\n"
        . chunk_split(base64_encode($text));

    foreach($attachments as $filename => $content) {
        $filename = preg_replace('/[^a-zA-Z0-9._-]/', '_', $filename);
        $body .= '--' . $boundary . "\r\n"
            . 'Content-Type: application/octet-stream; name="' . $filename . "\"\r\n"
            . "Content-Transfer-Encoding: base64\r\n"
            . 'Content-Disposition: attachment; filename="' . $filename . "\"\r\n\r\n"
            . chunk_split(base64_encode($content));
    }

    return implode("\r\n", $headers) . "\r\n\r\n" . $body . '--' . $boundary . '--';
}

function smtpWrite($socket, $data) {
    for($written = 0; $written < strlen($data); $written += $sent) {
        $sent = @fwrite($socket, substr($data, $written, 65536));
        if(!$sent) throw new Exception('connection lost while sending');
    }
}

/**
 * Reads a reply, which may span several lines ("250-..." then "250 ..."), and checks its code.
 */
function smtpExpect($socket, $codes, $command = '') {
    $reply = '';
    while(($line = fgets($socket, 4096)) !== false) {
        $reply .= $line;
        if(strlen($line) < 4 || $line[3] != '-') break;
    }

    if(!in_array((int) substr($reply, 0, 3), (array) $codes)) {
        $info = stream_get_meta_data($socket);
        $reason = $reply === '' ? ($info['timed_out'] ? 'timeout' : 'connection closed') : trim($reply);
        throw new Exception(($command ? $command . ': ' : '') . $reason);
    }

    return $reply;
}

function smtpCommand($socket, $command, $codes, $name = null) {
    smtpWrite($socket, $command . "\r\n");
    // The name hides the credentials from the error messages
    return smtpExpect($socket, $codes, $name ?? (preg_match('/^(EHLO|STARTTLS|AUTH LOGIN|MAIL|RCPT|DATA|QUIT)/', $command) ? $command : 'AUTH'));
}

?>
