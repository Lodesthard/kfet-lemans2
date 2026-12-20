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

    shrinkImage($fullPath);

    // If everything went OK
    return true;
}

/**
 * Photos from a phone weigh several MB, for a picture shown a few hundred pixels wide: downloading them
 * through the bad connection of the Kfet is slow. Resizes JPEG, PNG and WebP to at most $maxSize pixels,
 * keeping the format and the name. Does nothing if the host has no GD, or if the result is not smaller.
 */
function shrinkImage($path, $maxSize = 1000) {
    if(!function_exists('imagecreatetruecolor')) return;

    try {
        $info = @getimagesize($path);
        if(!$info) return;
        [$width, $height, $type] = $info;

        $formats = [
            IMAGETYPE_JPEG => ['imagecreatefromjpeg', function($image, $file) { return imagejpeg($image, $file, 82); }],
            IMAGETYPE_PNG => ['imagecreatefrompng', function($image, $file) { return imagepng($image, $file, 9); }],
            IMAGETYPE_WEBP => ['imagecreatefromwebp', function($image, $file) { return imagewebp($image, $file, 82); }]
        ];
        if(!isset($formats[$type]) || !function_exists($formats[$type][0])) return;

        $scale = min(1, $maxSize / max($width, $height));
        // Small enough, and not big in bytes either
        if($scale == 1 && filesize($path) < 200 * 1024) return;

        // Decoding needs about 5 bytes per pixel: skip what would exceed the memory of the host
        if($width * $height * 5 > 96 * 1024 * 1024) return;

        $source = @$formats[$type][0]($path);
        if(!$source) return;

        // Phones store the rotation apart from the pixels, and re-encoding loses it
        if($type == IMAGETYPE_JPEG && function_exists('exif_read_data')) {
            $angle = [3 => 180, 6 => 270, 8 => 90][@exif_read_data($path)['Orientation'] ?? 1] ?? 0;
            if($angle) {
                $source = imagerotate($source, $angle, 0);
                if($angle != 180) [$width, $height] = [$height, $width];
                $scale = min(1, $maxSize / max($width, $height));
            }
        }

        $newWidth = max(1, (int) round($width * $scale));
        $newHeight = max(1, (int) round($height * $scale));
        $resized = imagecreatetruecolor($newWidth, $newHeight);
        // Keep the transparency of PNG and WebP
        imagealphablending($resized, false);
        imagesavealpha($resized, true);
        imagecopyresampled($resized, $source, 0, 0, 0, 0, $newWidth, $newHeight, $width, $height);

        $temporary = $path . '.tmp';
        if($formats[$type][1]($resized, $temporary) && filesize($temporary) < filesize($path)) {
            rename($temporary, $path);
        } else {
            @unlink($temporary);
        }

        imagedestroy($source);
        imagedestroy($resized);
    } catch(Throwable $e) {
        error_log('shrinkImage: ' . $e->getMessage());
    }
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