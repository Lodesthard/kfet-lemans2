<?php

// Absolute path, so that uploads work on any host and from any directory
define('IMAGES_PATH', dirname(__DIR__) . '/res/images/');

function saveFile($path, $fileArray, $filename) {
    // Git does not keep empty directories, so this one may not exist yet
    if(!is_dir($path)) mkdir($path, 0755, true);

    // Create the full path
    $fullPath = $path . $filename;

    // Move the file to the corresponding directory
    if(!move_uploaded_file($fileArray['tmp_name'], $fullPath)) {
        return false;   // Send an error
    }

    // If everything went OK
    return true;
}

function removeFile($path, $filename) {
    // Without this check, an empty filename would target the directory itself
    if(!is_file($path . $filename)) return false;

    return unlink($path . $filename);
}

function getFileExtansion($filename) {
    return strtolower(pathinfo($filename, PATHINFO_EXTENSION));
}

?>