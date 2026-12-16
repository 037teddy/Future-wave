<?php
/**
 * preview.php?id=<preview id>
 *
 * The only way a preview image reaches the browser. uploads/ is closed to direct
 * access (uploads/.htaccess), so the designer's original file never leaves the
 * server: this script checks who is asking, then sends a smaller copy with a
 * watermark drawn into the pixels. The clean, full-quality design is only
 * available as the final file from download/download.php after payment.
 */
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';
require_login();

$preview_id = (int) ($_GET['id'] ?? 0);
$user_id    = (int) current_user_id();
$role       = current_user_role();

$stmt = $conn->prepare('
    SELECT p.file_path, dr.client_id, dr.designer_id
    FROM previews p
    JOIN design_requests dr ON dr.id = p.request_id
    WHERE p.id = ?
');
$stmt->bind_param('i', $preview_id);
$stmt->execute();
$row = $stmt->get_result()->fetch_assoc();
$stmt->close();

$allowed = $row && (
    $role === 'admin'
    || ($role === 'client' && (int) $row['client_id'] === $user_id)
    || ($role === 'designer' && (int) $row['designer_id'] === $user_id)
);
if (!$allowed) {
    http_response_code(404);
    exit('Preview not found.');
}

$path = realpath(__DIR__ . '/' . $row['file_path']);
$base = realpath(__DIR__ . '/uploads/previews');
if (!$path || !$base || strpos($path, $base . DIRECTORY_SEPARATOR) !== 0 || !is_file($path)) {
    http_response_code(404);
    exit('Preview file missing.');
}

$info = @getimagesize($path);
$src = match ($info['mime'] ?? '') {
    'image/jpeg' => @imagecreatefromjpeg($path),
    'image/png'  => @imagecreatefrompng($path),
    'image/webp' => @imagecreatefromwebp($path),
    default      => false,
};
if (!$src) {
    http_response_code(415);
    exit('Unsupported preview image.');
}

// 1. Shrink: previews are for review, not for print. Longest side at most 1000px.
$w = imagesx($src);
$h = imagesy($src);
$scale = min(1, 1000 / max($w, $h));
$nw = max(1, (int) round($w * $scale));
$nh = max(1, (int) round($h * $scale));
$img = imagecreatetruecolor($nw, $nh);
imagefill($img, 0, 0, imagecolorallocate($img, 255, 255, 255)); // flatten transparency onto white
imagecopyresampled($img, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);
imagedestroy($src);

// 2. Watermark drawn into the pixels: diagonal text tiled over the whole image,
//    so it can't be cropped out, plus a solid band across the middle.
$text  = 'FUTURE WAVE DESIGNS  •  PREVIEW';
$font  = __DIR__ . '/assets/fonts/VeraBd.ttf';
$light = imagecolorallocatealpha($img, 255, 255, 255, 70);
$dark  = imagecolorallocatealpha($img, 0, 0, 0, 85);
$size  = max(12, (int) round(min($nw, $nh) / 22));

if (function_exists('imagettftext') && is_file($font)) {
    $box   = imagettfbbox($size, 0, $font, $text);
    $textW = abs($box[2] - $box[0]);
    $stepX = $textW + $size * 2;
    $stepY = $size * 5;
    for ($y = -$nh; $y < $nh * 2; $y += $stepY) {
        for ($x = -$nw; $x < $nw * 2; $x += $stepX) {
            $ox = $x + (int) (($y / $stepY) % 2) * (int) ($stepX / 2);
            imagettftext($img, $size, 30, $ox + 2, $y + 2, $dark, $font, $text);
            imagettftext($img, $size, 30, $ox, $y, $light, $font, $text);
        }
    }
    // Middle band: the label shrinks until it fits inside the image.
    $label = 'PREVIEW – UNLOCKS AFTER PAYMENT';
    $lsize = $size;
    do {
        $lb = imagettfbbox($lsize, 0, $font, $label);
        $lw = abs($lb[2] - $lb[0]);
    } while ($lw > $nw * 0.9 && --$lsize > 6);
    $band = imagecolorallocatealpha($img, 0, 0, 0, 60);
    imagefilledrectangle($img, 0, (int) ($nh / 2 - $lsize * 1.6), $nw, (int) ($nh / 2 + $lsize * 1.6), $band);
    imagettftext($img, $lsize, 0, (int) (($nw - $lw) / 2), (int) ($nh / 2 + $lsize / 2), imagecolorallocate($img, 255, 255, 255), $font, $label);
} else {
    // Fallback without FreeType: built-in font, tiled.
    for ($y = 10; $y < $nh; $y += 40) {
        for ($x = ($y / 40) % 2 * 90; $x < $nw; $x += 180) {
            imagestring($img, 5, (int) $x, (int) $y, 'FUTURE WAVE PREVIEW', $light);
        }
    }
}

// 3. Send it: never cached, never offered as a download, no original filename.
header('Content-Type: image/jpeg');
header('Content-Disposition: inline; filename="preview.jpg"');
header('Cache-Control: no-store, private, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');
imagejpeg($img, null, 72);
imagedestroy($img);
