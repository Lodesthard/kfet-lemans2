<?php

/*
 * Keeps the structure of the database in line with the CREATE TABLE statements of kfet.sql, without losing data:
 * - a table missing from the database is created
 * - a missing column or index is added, a column or index that differs is changed, the engine too
 * - nothing is ever dropped: a column or table removed from kfet.sql stays in the database, and a column
 *   renamed in kfet.sql is added as a new column (copy the data by hand, then drop the old one)
 * - a change that would lose data (shorter text, NULL in a NOT NULL column ...) is refused by MySQL in strict mode,
 *   logged and shown on the page of the backups
 *
 * The check runs on the first connection after kfet.sql changed, so after a deployment. Otherwise it costs a file stat.
 * The deployment uploads kfet.sql without its INSERT lines (.github/deploy.sh), and .htaccess keeps it private.
 */

require_once(__DIR__ . '/connect.php');

define('SCHEMA_FILE', dirname(__DIR__) . '/kfet.sql');
define('SCHEMA_STATE_DIR', dirname(__DIR__) . '/backups/');     // Writable by PHP, and not served
define('SCHEMA_STATE_FILE', SCHEMA_STATE_DIR . 'schema.state');
define('SCHEMA_RETRY_DELAY', 600);                              // After a failure, do not try again on every page load

function readSchemaState() {
    $state = @json_decode(@file_get_contents(SCHEMA_STATE_FILE), true);
    return is_array($state) ? $state : [];
}

function writeSchemaState($state) {
    if(!is_dir(SCHEMA_STATE_DIR)) @mkdir(SCHEMA_STATE_DIR, 0755, true);
    if(@file_put_contents(SCHEMA_STATE_FILE, json_encode($state), LOCK_EX) === false) {
        error_log('Schema: unable to write ' . SCHEMA_STATE_FILE);
    }
}

/**
 * Called by connectToDatabase(). Never throws: the page must work even if the update fails.
 */
function updateSchemaIfNeeded() {
    static $checked = false;
    if($checked) return;
    $checked = true;

    try {
        clearstatcache(true, SCHEMA_FILE);
        $stat = @stat(SCHEMA_FILE);
        if(!$stat) return;

        // The fast path: kfet.sql did not change since the last successful check
        $key = $stat['size'] . '-' . $stat['mtime'];
        $state = readSchemaState();
        if(($state['key'] ?? '') === $key) {
            if(!empty($state['ok']) || time() - ($state['time'] ?? 0) < SCHEMA_RETRY_DELAY) return;
        }

        // A deployment uploads the file again: only its content matters
        $tables = readSchemaFile();
        if(!$tables) return;
        $hash = md5(serialize($tables));
        if(!empty($state['ok']) && ($state['hash'] ?? '') === $hash) {
            writeSchemaState(['key' => $key] + $state);
            return;
        }

        // Only one visitor does the update, the others keep going with the current structure
        if(!is_dir(SCHEMA_STATE_DIR)) @mkdir(SCHEMA_STATE_DIR, 0755, true);
        $lock = @fopen(SCHEMA_STATE_DIR . 'schema.lock', 'c');
        if(!$lock) return;
        if(flock($lock, LOCK_EX | LOCK_NB)) {
            $report = syncSchema($tables);
            writeSchemaState([
                'key' => $key,
                'hash' => $hash,
                'ok' => !$report['errors'],
                'time' => time(),
                'changes' => $report['changes'],
                'errors' => $report['errors']
            ]);
            flock($lock, LOCK_UN);
        }
        fclose($lock);
    } catch(Throwable $e) {
        error_log('Schema: ' . $e->getMessage());
    }
}

/**
 * Returns the tables of kfet.sql as [name => ['body' => columns and keys, 'options' => ENGINE=...]].
 */
function readSchemaFile() {
    $sql = @file_get_contents(SCHEMA_FILE);
    if($sql === false) return [];

    $sql = str_replace("\r\n", "\n", $sql);
    preg_match_all('/^CREATE TABLE\s+(?:IF NOT EXISTS\s+)?`([^`]+)`\s*\((.*?)^\)\s*([^;]*);/ms', $sql, $matches, PREG_SET_ORDER);

    $tables = [];
    foreach($matches as $match) {
        $tables[$match[1]] = [
            'body' => trim($match[2]),
            // The counter of AUTO_INCREMENT is data, not structure
            'options' => trim(preg_replace('/\s*AUTO_INCREMENT=\d+/i', '', $match[3]))
        ];
    }

    return $tables;
}

/**
 * Splits the result of SHOW CREATE TABLE in columns, indexes and engine.
 * Comparing two outputs of the same server avoids guessing how it writes types and defaults.
 */
function parseCreateTable($create) {
    $table = ['columns' => [], 'keys' => [], 'engine' => null];

    foreach(explode("\n", $create) as $line) {
        $line = rtrim(trim($line), ',');

        if(preg_match('/^`((?:[^`]|``)+)`/', $line, $matches)) {
            $table['columns'][$matches[1]] = $line;
        } else if(preg_match('/^PRIMARY KEY/', $line)) {
            $table['keys']['PRIMARY'] = $line;
        } else if(preg_match('/^(?:UNIQUE |FULLTEXT |SPATIAL )?KEY `((?:[^`]|``)+)`/', $line, $matches)) {
            $table['keys'][$matches[1]] = $line;
        } else if(preg_match('/^\).*ENGINE=(\w+)/', $line, $matches)) {
            $table['engine'] = $matches[1];
        }
    }

    return $table;
}

function showCreateTable($db, $table) {
    return $db->query('SHOW CREATE TABLE `' . str_replace('`', '``', $table) . '`')->fetch_row()[1];
}

/**
 * Applies kfet.sql to the database. Returns ['changes' => [...], 'errors' => [...]].
 */
function syncSchema($tables) {
    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
    $db = openDatabaseConnection();

    // Strict: MySQL refuses a change that would truncate data instead of doing it.
    // No substitution: fail rather than silently create a table with another engine.
    $db->query("SET SESSION sql_mode = 'STRICT_ALL_TABLES,NO_ENGINE_SUBSTITUTION'");

    $changes = [];
    $errors = [];
    $run = function($sql) use ($db, &$changes, &$errors) {
        try {
            $db->query($sql);
            $changes[] = $sql;
            error_log('Schema: ' . $sql);
            return true;
        } catch(mysqli_sql_exception $e) {
            $errors[] = $sql . ' -> ' . $e->getMessage();
            error_log('Schema: ' . $sql . ' -> ' . $e->getMessage());
            return false;
        }
    };

    $existing = [];
    $result = $db->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'");
    while($row = $result->fetch_row()) $existing[$row[0]] = true;

    foreach($tables as $name => $definition) {
        $quoted = '`' . str_replace('`', '``', $name) . '`';

        if(!isset($existing[$name])) {
            $run('CREATE TABLE IF NOT EXISTS ' . $quoted . " (\n" . $definition['body'] . "\n) " . $definition['options']);
            continue;
        }

        // Let the server write the wanted table the way it writes the current one
        $wanted = null;
        foreach(['TEMPORARY TABLE', 'TABLE'] as $kind) {    // A plain table if the host refuses temporary ones
            $check = '`_kfet_schema_check`';
            try {
                $db->query('DROP ' . $kind . ' IF EXISTS ' . $check);
                $db->query('CREATE ' . $kind . ' ' . $check . " (\n" . $definition['body'] . "\n) " . $definition['options']);
                $wanted = parseCreateTable(showCreateTable($db, '_kfet_schema_check'));
                $db->query('DROP ' . $kind . ' ' . $check);
                break;
            } catch(mysqli_sql_exception $e) {
                $error = $e->getMessage();
            }
        }
        if($wanted === null) {
            $errors[] = 'kfet.sql, table ' . $name . ': ' . $error;
            continue;
        }
        $current = parseCreateTable(showCreateTable($db, $name));

        $clauses = [];
        $previous = null;
        foreach($wanted['columns'] as $column => $line) {
            if(!isset($current['columns'][$column])) {
                $clauses[] = 'ADD COLUMN ' . $line . ($previous === null ? ' FIRST' : ' AFTER `' . $previous . '`');
            } else if($current['columns'][$column] !== $line) {
                $clauses[] = 'MODIFY COLUMN ' . $line;
            }
            $previous = $column;
        }

        foreach($wanted['keys'] as $key => $line) {
            if(isset($current['keys'][$key]) && $current['keys'][$key] === $line) continue;

            $add = 'ADD ' . $line;
            if(isset($current['keys'][$key])) {
                $clauses[] = ($key === 'PRIMARY' ? 'DROP PRIMARY KEY' : 'DROP KEY `' . $key . '`') . ', ' . $add;
            } else {
                $clauses[] = $add;
            }
        }

        // All at once, because a new AUTO_INCREMENT column needs its key in the same statement.
        // If that fails, one by one, so that one refused change does not block the others.
        if($clauses && !$run('ALTER TABLE ' . $quoted . ' ' . implode(', ', $clauses))) {
            array_pop($errors);
            foreach($clauses as $clause) $run('ALTER TABLE ' . $quoted . ' ' . $clause);
        }

        if($wanted['engine'] && $current['engine'] && strcasecmp($wanted['engine'], $current['engine']) != 0) {
            $run('ALTER TABLE ' . $quoted . ' ENGINE=' . $wanted['engine']);
        }
    }

    $db->close();
    return ['changes' => $changes, 'errors' => $errors];
}

?>
