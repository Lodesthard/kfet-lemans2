<?php

require_once(__DIR__ . '/util.php');

/**
 * Finds the account typed by a barista: a student number (with or without its letter) or a full name.
 * Returns [user, null], or [null, 'no_user' | 'ambiguous'] when several people have this name.
 * user: id, username, student_number, auth_level, credit
 */
function findUser($mysqli, $input) {
    $input = trim((string) $input);
    if($input === '') return [null, 'no_user'];

    if(preg_match('/^[a-zA-Z]?\d+$/', $input)) {
        $stmt = $mysqli->prepare('SELECT id, username, student_number, auth_level, credit FROM users WHERE student_number = ?');
        $student_number = formatStudentNumber($input);
        $stmt->bind_param('s', $student_number);
    } else {
        // Some names were saved with a space at the end
        $stmt = $mysqli->prepare('SELECT id, username, student_number, auth_level, credit FROM users WHERE TRIM(username) = ?');
        $stmt->bind_param('s', $input);
    }
    $stmt->execute();
    $users = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

    if(count($users) == 0) return [null, 'no_user'];
    if(count($users) > 1) return [null, 'ambiguous'];
    return [$users[0], null];
}

/**
 * Converts an amount typed in euros ("2,50", "2.5", "-1", "3 €") to cents, or null if it is not an amount.
 * In cents, because floats can not hold 0.10 exactly.
 */
function parseCents($raw) {
    $raw = str_replace([' ', "\u{00A0}", '€'], '', trim((string) $raw));
    $raw = str_replace(',', '.', $raw);
    if(!preg_match('/^(-?)(\d{1,6})(?:\.(\d{1,2}))?$/', $raw, $matches)) return null;

    $cents = (int) $matches[2] * 100 + (int) str_pad($matches[3] ?? '', 2, '0');
    return $matches[1] === '-' ? -$cents : $cents;
}

function formatEuros($amount) {
    return number_format((float) $amount, 2, ',', ' ') . ' €';
}

?>
