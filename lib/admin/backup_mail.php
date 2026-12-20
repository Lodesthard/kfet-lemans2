<?php
    session_start();

    require_once('../redirect.php');
    auth_level(2);

    require_once('../backup.php');

    if($_SERVER['REQUEST_METHOD'] != 'POST') redirectTo('administrate_backups.php');

    @set_time_limit(120);
    $error = mailLatestBackup();
    $status = ($error === null) ? 'success' : (in_array($error, ['no_backup', 'not_configured']) ? $error : 'error');

    redirectTo('administrate_backups.php?mail_status=' . $status);
?>
