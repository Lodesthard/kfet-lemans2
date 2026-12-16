<?php

session_start();

require_once('redirect.php');
auth_level(1);

require_once('connect.php');
require_once('util.php');

if(isset($_POST['student_number'], $_POST['username'])) {

    $student_number = formatStudentNumber($_POST["student_number"]);
    $isMember = (isset($_POST['bdlc_member'])) ? '1' : '0';

    $mysqli = connectToDatabase();
    $password = getRandomString();

    try {
        $stmt = $mysqli->prepare('INSERT INTO users (student_number, password, username, bdlc_member, auth_level, credit, activated)
                                  VALUES (?, ?, ?, ?, 0, 0, 0)');
        $stmt->bind_param('sssi', $student_number, $password, $_POST['username'], $isMember);
        $stmt->execute();
        $status = 'success';
    } catch(mysqli_sql_exception $e) {
        // For example when the student number is not a number
        $status = 'error';
    }

    header('Location: ../add_user.php?add_status=' . $status);
} else {
    header('Location: ../add_user.php?add_status=error');
}

?>