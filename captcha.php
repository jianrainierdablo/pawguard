<?php
require_once 'includes/functions.php';

$w = 220;
$h = 80;

// Random letters only (no words). Confusing ones (O, 0, I, 1) are left out.
$chars = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
$text  = '';
for ($i = 0; $i < 6; $i++) $text .= $chars[random_int(0, strlen($chars) - 1)];
$_SESSION['captcha'] = $text;

// Find a font
$font = null;
foreach ([__DIR__ . '/includes/fonts/arial.ttf', 'C:/Windows/Fonts/arialbd.ttf', 'C:/Windows/Fonts/arial.ttf'] as $f) {
    if (is_file($f)) { $font = $f; break; }
}

$src = imagecreatetruecolor($w, $h);
$bg  = imagecolorallocate($src, 245, 240, 235);
imagefill($src, 0, 0, $bg);

// 1) Clutter behind the letters
for ($i = 0; $i < 14; $i++) {
    $c = imagecolorallocate($src, random_int(150, 210), random_int(150, 210), random_int(150, 210));
    imagesetthickness($src, random_int(1, 3));
    imageline($src, random_int(0, $w), random_int(0, $h), random_int(0, $w), random_int(0, $h), $c);
}
imagesetthickness($src, 1);

// 2) Letters: random size, rotation, close together so they overlap
for ($i = 0; $i < 6; $i++) {
    $color = imagecolorallocate($src, random_int(0, 110), random_int(0, 110), random_int(0, 110));
    $x = 14 + $i * 32 + random_int(-3, 3);
    $y = random_int(52, 64);
    if ($font) {
        imagettftext($src, random_int(30, 38), random_int(-35, 35), $x, $y, $color, $font, $text[$i]);
    } else {
        imagestring($src, 5, $x, $y - 30, $text[$i], $color); // fallback if no font
    }
}

// 3) Ripple distortion (wave the picture)
$dst = imagecreatetruecolor($w, $h);
imagefill($dst, 0, 0, imagecolorallocate($dst, 245, 240, 235));
$amp    = random_int(4, 6);
$period = random_int(28, 40);
$phase  = random_int(0, 628) / 100;
for ($x = 0; $x < $w; $x++) {
    $dy = (int)round(sin($x / $period * 2 * M_PI + $phase) * $amp);
    imagecopy($dst, $src, $x, $dy, $x, 0, 1, $h);
}

// 4) Noise on top
for ($i = 0; $i < 350; $i++) {
    $c = imagecolorallocate($dst, random_int(80, 200), random_int(80, 200), random_int(80, 200));
    imagesetpixel($dst, random_int(0, $w - 1), random_int(0, $h - 1), $c);
}
for ($i = 0; $i < 4; $i++) {
    $c = imagecolorallocate($dst, random_int(60, 160), random_int(60, 160), random_int(60, 160));
    imageline($dst, 0, random_int(10, $h - 10), $w, random_int(10, $h - 10), $c);
}

header('Content-Type: image/png');
header('Cache-Control: no-store, no-cache, must-revalidate');
header('Pragma: no-cache');
imagepng($dst);
imagedestroy($src);
imagedestroy($dst);