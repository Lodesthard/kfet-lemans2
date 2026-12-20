<?php

    session_start();

    require_once('redirect.php');
    auth_level(1);

    require_once('connect.php');
    require_once('find_user.php');
    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

    function endReset($status, $username = null) {
        $params = ['reset_password_status' => $status];
        if($username !== null) $params['username'] = trim($username);
        redirectTo('reset_password.php?' . http_build_query($params));
    }

    if($_SERVER['REQUEST_METHOD'] != 'POST' || !isset($_POST['username-or-student-number'])) endReset('error');

    try {
        $mysqli = connectToDatabase();

        [$user, $error] = findUser($mysqli, $_POST['username-or-student-number']);
        if($error) endReset($error);

        // The account is then activated by whoever chooses the new password first: a barista must not be able to
        // take the account of another barista or of an admin this way. Admins can reset every account.
        if($_SESSION['auth_level'] < 2 && $user['auth_level'] >= $_SESSION['auth_level']) endReset('forbidden', $user['username']);

        // Back to the state of a new account: the person chooses a password on activate.php
        $stmt = $mysqli->prepare("UPDATE users SET password = '', activated = 0 WHERE id = ?");
        $stmt->bind_param('i', $user['id']);
        $stmt->execute();
    } catch(mysqli_sql_exception $e) {
        error_log($e);
        endReset('error');
    }

    endReset('success', $user['username']);

?>
