<?php
require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/includes/functions.php';

$allowed_sizes = [192, 512];
$requested_size = isset($_GET['size']) ? (int) $_GET['size'] : 192;
$size = in_array($requested_size, $allowed_sizes, true) ? $requested_size : 192;

$favicon = trim((string) get_setting('school_favicon', 'default_favicon.png'));
if ($favicon === '') {
    $favicon = 'default_favicon.png';
}

$source_file = dirname(__DIR__) . '/assets/img/' . basename($favicon);
if (!is_file($source_file)) {
    $source_file = dirname(__DIR__) . '/assets/img/default_favicon.png';
}

header('Cache-Control: public, max-age=604800');

$source_binary = @file_get_contents($source_file);
$can_resize = $source_binary !== false
    && function_exists('imagecreatefromstring')
    && function_exists('imagecreatetruecolor')
    && function_exists('imagecopyresampled');

if ($can_resize) {
    $source_image = @imagecreatefromstring($source_binary);
    if ($source_image !== false) {
        $src_width = imagesx($source_image);
        $src_height = imagesy($source_image);

        $crop_size = min($src_width, $src_height);
        $src_x = (int) floor(($src_width - $crop_size) / 2);
        $src_y = (int) floor(($src_height - $crop_size) / 2);

        $target_image = imagecreatetruecolor($size, $size);
        imagealphablending($target_image, false);
        imagesavealpha($target_image, true);
        $transparent = imagecolorallocatealpha($target_image, 0, 0, 0, 127);
        imagefill($target_image, 0, 0, $transparent);

        imagecopyresampled(
            $target_image,
            $source_image,
            0,
            0,
            $src_x,
            $src_y,
            $size,
            $size,
            $crop_size,
            $crop_size
        );

        header('Content-Type: image/png');
        imagepng($target_image);
        imagedestroy($target_image);
        imagedestroy($source_image);
        exit;
    }
}

if ($source_binary !== false) {
    $fallback_mime = function_exists('mime_content_type') ? (string) @mime_content_type($source_file) : 'image/png';
    header('Content-Type: ' . ($fallback_mime !== '' ? $fallback_mime : 'image/png'));
    echo $source_binary;
    exit;
}

header('Content-Type: image/png');
echo base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR4nGNgYAAAAAMAASsJTYQAAAAASUVORK5CYII=');
