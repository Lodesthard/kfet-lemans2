<?php

    session_start();

    // Baristas recharge the accounts
    require_once('redirect.php');
    auth_level(1);

    require_once('connect.php');
    require_once('find_user.php');
    require_once('request_token.php');
    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

    define('MAX_RECHARGE_CENTS', 50000);    // 500 €, against a typo

    function endRecharge($status, $params = []) {
        redirectTo('recharge_account.php?' . http_build_query(['update_amount_status' => $status] + $params));
    }

    if($_SERVER['REQUEST_METHOD'] != 'POST' || !isset($_POST['username-or-student-number'], $_POST['amount'])) endRecharge('error');

    // The form is sent again when the answer is lost: the money must only be added once
    $token = $_POST['request_token'] ?? null;
    if(!isValidRequestToken($token)) endRecharge('error');

    // A negative amount corrects a mistake
    $cents = parseCents($_POST['amount']);
    if($cents === null || $cents == 0 || abs($cents) > MAX_RECHARGE_CENTS) endRecharge('invalid_amount');

    try {
        $mysqli = connectToDatabase();

        [$user, $error] = findUser($mysqli, $_POST['username-or-student-number']);
        if($error) endRecharge($error);
        $names = ['username' => trim($user['username'])];

        $mysqli->begin_transaction();

        if(!claimRequestToken($mysqli, $token, $_SESSION['id'])) {
            $mysqli->rollback();
            endRecharge('already_done', $names);
        }

        // A correction can not make the credit negative
        $stmt = $mysqli->prepare('UPDATE users SET credit = credit + ? / 100 WHERE id = ? AND credit * 100 + ? >= 0');
        $stmt->bind_param('iii', $cents, $user['id'], $cents);
        $stmt->execute();
        if($stmt->affected_rows == 0) {
            $mysqli->rollback();
            endRecharge('negative_credit', $names);
        }

        $mysqli->commit();

        $stmt = $mysqli->prepare('SELECT credit FROM users WHERE id = ?');
        $stmt->bind_param('i', $user['id']);
        $stmt->execute();
        $credit = $stmt->get_result()->fetch_row()[0];
    } catch(mysqli_sql_exception $e) {
        error_log($e);
        try {
            if(isset($mysqli)) $mysqli->rollback();
        } catch(mysqli_sql_exception $e) {
        }
        endRecharge('error');
    }

    endRecharge('success', $names + ['amount' => $cents / 100, 'credit' => $credit]);

?>
