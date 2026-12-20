<?php

/*
 * Backups of the database, made by the site itself: InfinityFree has no cron job, no mysqldump,
 * and refuses MySQL connections from outside. backupIfDue() is called at the end of the home page,
 * so the first visit after the delay creates the backup, then emails it (lib/mail.php). No visit = no backup.
 */

require_once(__DIR__ . '/connect.php');
require_once(__DIR__ . '/mail.php');

define('BACKUP_PATH', dirname(__DIR__) . '/backups/');
define('BACKUP_INTERVAL', 7 * 86400);       // Every week
define('BACKUP_RETRY_DELAY', 3600);         // After a failure, do not try again on every page load
define('BACKUP_KEPT', 26);                  // About 6 months
define('BACKUP_MAIL_STATE', BACKUP_PATH . 'mail.state');
define('BACKUP_MAIL_MAX_SIZE', 20 * 1024 * 1024);   // Gmail refuses more than 25 MB, base64 included

/**
 * Returns the backups as [filename => timestamp], latest first.
 * The date comes from the filename because an FTP transfer changes the one of the file.
 */
function listBackups() {
    $backups = [];
    foreach(glob(BACKUP_PATH . 'kfet_*.sql.gz') ?: [] as $file) {
        if(!preg_match('/^kfet_(\d{4}-\d{2}-\d{2}_\d{6})_[0-9a-f]+\.sql\.gz$/', basename($file), $matches)) continue;

        $date = DateTime::createFromFormat('Y-m-d_His', $matches[1]);
        if($date) $backups[basename($file)] = $date->getTimestamp();
    }

    arsort($backups);
    return $backups;
}

function isBackupDue() {
    $backups = listBackups();
    return !$backups || time() - reset($backups) >= BACKUP_INTERVAL;
}

/**
 * Creates a backup if the last one is too old, and emails the latest backup if it was not yet.
 * Never throws: a failure must not break the page.
 */
function backupIfDue() {
    $lockFile = BACKUP_PATH . 'backup.lock';
    $create = isBackupDue() && !(is_file($lockFile) && time() - filemtime($lockFile) < BACKUP_RETRY_DELAY);
    if(!$create && !isBackupMailPending()) return;

    // Send the page first, and release the session, so that the visitor does not wait for the backup
    ignore_user_abort(true);
    @set_time_limit(120);
    if(session_status() == PHP_SESSION_ACTIVE) session_write_close();
    while(ob_get_level() > 0) ob_end_flush();
    flush();
    if(function_exists('fastcgi_finish_request')) fastcgi_finish_request();

    $lock = @fopen($lockFile, 'c');
    if(!$lock) {
        error_log('Backup: unable to write in ' . BACKUP_PATH);
        return;
    }

    // Another visitor may have started, or even finished, the backup in the meantime
    if(flock($lock, LOCK_EX | LOCK_NB)) {
        clearstatcache();
        if($create && isBackupDue()) {
            touch($lockFile);
            try {
                createBackup();
                removeOldBackups();
            } catch(Throwable $e) {
                error_log('Backup: ' . $e->getMessage());
            }
        }
        if(isBackupMailPending()) mailLatestBackup();
        flock($lock, LOCK_UN);
    }
    fclose($lock);
}

function readBackupMailState() {
    $state = @json_decode(@file_get_contents(BACKUP_MAIL_STATE), true);
    return is_array($state) ? $state : [];
}

/**
 * True when the latest backup was not emailed yet, and the last try is old enough.
 */
function isBackupMailPending() {
    $settings = getMailSettings();
    if(!$settings || !$settings['to']) return false;

    $backups = listBackups();
    if(!$backups) return false;

    $state = readBackupMailState();
    return ($state['sent'] ?? '') !== array_key_first($backups)
        && time() - ($state['tried'] ?? 0) >= BACKUP_RETRY_DELAY;
}

/**
 * Emails the latest backup to MAIL_TO. Returns null on success, or the reason of the failure.
 */
function mailLatestBackup() {
    $settings = getMailSettings();
    if(!$settings || !$settings['to']) return 'not_configured';

    $backups = listBackups();
    if(!$backups) return 'no_backup';
    $filename = array_key_first($backups);
    $date = $backups[$filename];

    // Saved before trying, so that a try that never ends does not start again on every page load
    $state = readBackupMailState();
    $state['tried'] = time();
    $state['error'] = null;
    @file_put_contents(BACKUP_MAIL_STATE, json_encode($state), LOCK_EX);

    try {
        $content = @file_get_contents(BACKUP_PATH . $filename);
        if($content === false) throw new Exception('unable to read ' . $filename);
        if(strlen($content) > BACKUP_MAIL_MAX_SIZE) throw new Exception('the backup is too big to be emailed, download it from the site');

        sendMail($settings, $settings['to'], 'Sauvegarde Kfet du ' . date('d/m/Y', $date),
            "Bonjour,\n\n"
            . 'Voici la sauvegarde automatique de la base de données de la Kfet, faite le ' . date('d/m/Y à H:i', $date) . " (UTC).\n\n"
            . "Pour la restaurer : phpMyAdmin > Importer, puis choisir ce fichier (.sql.gz, inutile de le décompresser).\n"
            . "Il contient des données personnelles : ne le transfère pas et ne le mets pas sur GitHub.\n\n"
            . "Les sauvegardes sont aussi téléchargeables depuis le site : menu Sauvegardes.\n",
            ['kfet_' . date('Y-m-d', $date) . '.sql.gz' => $content]);

        $state['sent'] = $filename;
        $state['sent_at'] = time();
        $error = null;
    } catch(Throwable $e) {
        $error = $e->getMessage();
        $state['error'] = $error;
        error_log('Backup mail: ' . $error);
    }

    @file_put_contents(BACKUP_MAIL_STATE, json_encode($state), LOCK_EX);
    return $error;
}

function removeOldBackups() {
    foreach(array_slice(array_keys(listBackups()), BACKUP_KEPT) as $filename) {
        unlink(BACKUP_PATH . $filename);
    }
}

/**
 * Dumps the whole database in a file that phpMyAdmin can import. Throws if anything goes wrong.
 */
function createBackup() {
    // Left by a backup that was interrupted
    array_map('unlink', glob(BACKUP_PATH . '*.tmp') ?: []);

    // The random part keeps the name unguessable, in case backups/.htaccess is ignored by the host
    $filename = 'kfet_' . date('Y-m-d_His') . '_' . bin2hex(random_bytes(8)) . '.sql.gz';
    $temporaryFile = BACKUP_PATH . $filename . '.tmp';

    if(!$file = @gzopen($temporaryFile, 'wb9')) throw new Exception('unable to create ' . $temporaryFile);

    try {
        dumpDatabase(function($sql) use ($file) {
            if(gzwrite($file, $sql) !== strlen($sql)) throw new Exception('unable to write, disk full?');
        });
    } catch(Throwable $e) {
        gzclose($file);
        unlink($temporaryFile);
        throw $e;
    }

    // Only a complete dump gets its final name
    if(!gzclose($file) || !rename($temporaryFile, BACKUP_PATH . $filename)) throw new Exception('unable to save ' . $filename);

    return $filename;
}

function dumpDatabase($write) {
    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
    $mysqli = connectToDatabase();
    $mysqli->set_charset('utf8mb4');
    $mysqli->query("SET time_zone = '+00:00'");

    $tables = [];
    $result = $mysqli->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'");
    while($row = $result->fetch_row()) $tables[] = '`' . str_replace('`', '``', $row[0]) . '`';
    if(!$tables) throw new Exception('the database has no table');

    // Keep an order and its items consistent. Not every host grants this right, and a backup without it is better than none.
    try {
        $mysqli->query('LOCK TABLES ' . implode(' READ, ', $tables) . ' READ');
    } catch(mysqli_sql_exception $e) {
        error_log('Backup: tables not locked, ' . $e->getMessage());
    }

    $write('-- Kfet backup, ' . date('Y-m-d H:i:s') . " UTC\n\n"
        . "SET NAMES utf8mb4;\nSET time_zone = '+00:00';\nSET foreign_key_checks = 0;\nSET sql_mode = 'NO_AUTO_VALUE_ON_ZERO';\n");

    foreach($tables as $table) {
        $create = $mysqli->query('SHOW CREATE TABLE ' . $table)->fetch_row()[1];
        $write("\nDROP TABLE IF EXISTS $table;\n$create;\n");

        $result = $mysqli->query('SELECT * FROM ' . $table, MYSQLI_USE_RESULT);
        $count = 0;
        while($row = $result->fetch_row()) {
            $values = array_map(function($value) use ($mysqli) {
                return $value === null ? 'NULL' : "'" . $mysqli->real_escape_string($value) . "'";
            }, $row);

            // Many rows per query to import quickly, but not all of them because of max_allowed_packet
            if($count % 500 == 0) $write(($count ? ";\n" : '') . "INSERT INTO $table VALUES\n");
            else $write(",\n");
            $write('(' . implode(',', $values) . ')');
            $count++;
        }
        if($count) $write(";\n");
        $result->close();
    }

    $write("\n-- Backup completed\n");
    $mysqli->close();
}

?>
