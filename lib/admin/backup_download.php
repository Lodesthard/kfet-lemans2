<?php
    session_start();

    require_once('../redirect.php');
    auth_level(2);

    require_once('../backup.php');

    // Only accept a name from the list, never a path
    $filename = $_GET['file'] ?? '';
    if(!is_string($filename) || !isset(listBackups()[$filename])) {
        http_response_code(404);
        exit('Sauvegarde introuvable.');
    }

    // The file is already compressed, and anything left in the buffer would corrupt it
    while(ob_get_level() > 0) ob_end_clean();

    header('Content-Type: application/gzip');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Content-Length: ' . filesize(BACKUP_PATH . $filename));
    header('Cache-Control: no-store');
    readfile(BACKUP_PATH . $filename);
?>
