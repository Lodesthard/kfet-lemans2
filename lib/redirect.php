<?php

// Some handlers print before calling header(): buffer the output even if php.ini does not
ob_start();

/**
 * Redirects to a page at the root of the site, then stops the script.
 * Without the exit, the caller would keep running and process the request anyway.
 */
function redirectTo($page) {
    // An AJAX call would follow the redirection and take the page for a success
    if(strtolower($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') == 'xmlhttprequest') {
        http_response_code(403);
        exit('Session expirée ou accès refusé. Reconnecte-toi.');
    }

    // Go back to the root of the site from the directory of the running script (lib/, lib/admin/ ...)
    $directory = substr(dirname(realpath($_SERVER['SCRIPT_FILENAME'])), strlen(dirname(__DIR__)));
    $depth = substr_count(str_replace('\\', '/', $directory), '/');

    header('Location: ' . str_repeat('../', $depth) . $page);
    exit;
}

function auth_level($level) {
    if($level >= 0) {

        timeout();  // Add a timeout

        // The user must be connected
        if(!isset($_SESSION['logged_in']) || $_SESSION['logged_in'] == FALSE) {
            // Redirect to the login page
            redirectTo('login.php');
        } else {
            // Check the authorize level
            if($_SESSION['auth_level'] < $level) {
                // Redirecte to the home page
                redirectTo('index.php');
            }
        }
    }
}

function timeout($amount = 180) {
    // Only page loads time out: stopping a POST would silently drop the submitted form
    if (isset($_SESSION['LAST_REQUEST_TIME']) && $_SERVER['REQUEST_METHOD'] != 'POST') {
        if (time() - $_SESSION['LAST_REQUEST_TIME'] > $amount) {
            // session timed out, last request is longer than the timeout amount
            redirectTo('login.php');
        }
    }

    $_SESSION['LAST_REQUEST_TIME'] = time();
}

?>
