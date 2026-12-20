<?php

/**
 * URL of a static file, followed by its modification time. .htaccess lets browsers keep CSS, JS and images
 * for a long time without asking the server again: the version changes the URL when the file changes.
 */
function asset($path) {
    $time = @filemtime(dirname(__DIR__) . '/' . $path);
    return htmlspecialchars($path . ($time ? '?v=' . $time : ''));
}

/**
 * Inline SVG icon (css/global.css, .svg-icon). Replaces Font Awesome, which was loaded from another server.
 */
function icon($name) {
    $paths = [
        'cart' => '<circle cx="9" cy="20" r="1.6"/><circle cx="18" cy="20" r="1.6"/><path d="M1.5 3h3.2l2.6 12.2c.1.5.5.8 1 .8h9.6c.5 0 .9-.3 1-.8L21 7H6"/>',
        'close' => '<path d="M6 6l12 12M18 6L6 18"/>',
        'check' => '<path d="M4.5 12.5l5 5 10-11"/>',
        'plus' => '<path d="M12 5v14M5 12h14"/>',
        'minus' => '<path d="M5 12h14"/>',
        'back' => '<path d="M9 14L4 9l5-5"/><path d="M4 9h10.5a5.5 5.5 0 0 1 0 11H11"/>'
    ];

    return '<svg class="svg-icon" viewBox="0 0 24 24" aria-hidden="true">' . $paths[$name] . '</svg>';
}

?>
