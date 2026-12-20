<?php

// The orders in the database are dated in UTC, whatever the timezone of the host
date_default_timezone_set('UTC');

/**
 * Reads database_logs.txt, at the root of the site: one "KEY value" or "KEY=value" per line, # for comments.
 * Besides the database (HOST, USER, PASS, NAME), it holds the mail settings (SMTP_*, MAIL_TO).
 */
function readConfig() {
	static $config = null;
	if($config !== null) return $config;

	$config = [];
	$lines = @file(dirname(__DIR__) . '/database_logs.txt', FILE_IGNORE_NEW_LINES);
	foreach($lines ?: [] as $line) {
		if(preg_match('/^([A-Z_]+)[=\s](.*)$/', rtrim($line, "\r\n"), $matches)) {
			$config[$matches[1]] = $matches[2];
		}
	}

	return $config;
}

function readDatabaseInformations() {
	$config = readConfig();
	if(!isset($config['HOST'], $config['USER'], $config['PASS'], $config['NAME'])) return NULL;

	return [
		'HOST' => $config['HOST'],
		'USER' => $config['USER'],
		'PASS' => $config['PASS'],
		'NAME' => $config['NAME']
	];
}

/**
 * Opens a connection, without anything else. Throws if the database cannot be reached.
 */
function openDatabaseConnection() {
	$INFOS = readDatabaseInformations();
	if($INFOS === NULL) throw new mysqli_sql_exception('database_logs.txt is missing or incomplete');

	$connection = @new mysqli($INFOS['HOST'], $INFOS['USER'], $INFOS['PASS'], $INFOS['NAME']);
	// When a script turned off the exceptions of mysqli
	if($connection->connect_errno) throw new mysqli_sql_exception($connection->connect_error, $connection->connect_errno);
	$connection->set_charset('utf8');

	return $connection;
}

function connectToDatabase() {
	try {
		$connection = openDatabaseConnection();
	} catch(mysqli_sql_exception $e) {
		error_log('Database: ' . $e->getMessage());
		http_response_code(503);
		echo 'La base de données ne répond pas, réessaie dans un instant.';
		die;
	}

	// Brings the tables in line with kfet.sql when the file changed. Costs a file stat otherwise.
	require_once(__DIR__ . '/schema.php');
	updateSchemaIfNeeded();

	return $connection;
}

?>
