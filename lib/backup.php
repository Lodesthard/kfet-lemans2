<?php

/*
 * Backups of the database, made by the site itself: InfinityFree has no cron job, no mysqldump,
 * and refuses MySQL connections from outside. backupIfDue() is called at the end of the home page,
 * so the first visit after the delay creates the backup. No visit = no backup.
 */

require_once(__DIR__ . '/connect.php');

define('BACKUP_PATH', dirname(__DIR__) . '/backups/');
define('BACKUP_INTERVAL', 14 * 86400);      // 2 weeks
define('BACKUP_RETRY_DELAY', 3600);         // After a failure, do not try again on every page load
define('BACKUP_KEPT', 12);                  // About 6 months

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
 * Creates a backup if the last one is too old. Never throws: a failure must not break the page.
 */
function backupIfDue() {
    if(!isBackupDue()) return;

    $lockFile = BACKUP_PATH . 'backup.lock';
    if(is_file($lockFile) && time() - filemtime($lockFile) < BACKUP_RETRY_DELAY) return;

    // Send the page first, and release the session, so that the visitor does not wait for the backup
    ignore_user_abort(true);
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
        if(isBackupDue()) {
            touch($lockFile);
            try {
                createBackup();
                removeOldBackups();
            } catch(Throwable $e) {
                error_log('Backup: ' . $e->getMessage());
            }
        }
        flock($lock, LOCK_UN);
    }
    fclose($lock);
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
