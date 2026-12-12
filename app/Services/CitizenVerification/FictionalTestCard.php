<?php

namespace App\Services\CitizenVerification;

/**
 * Draws an obviously FAKE identity card for development, tests and demos.
 * Every card says "TEST DOCUMENT — NOT VALID ID". Never use real NIDs.
 */
final class FictionalTestCard
{
    public static function png(string $name = 'Test Citizen', int $number = 1, int $width = 856, int $height = 540): string
    {
        $image = imagecreatetruecolor($width, $height);
        $paper = imagecolorallocate($image, 241, 248, 244);
        $teal = imagecolorallocate($image, 7, 101, 93);
        $dark = imagecolorallocate($image, 16, 47, 58);
        $red = imagecolorallocate($image, 190, 30, 45);
        $grey = imagecolorallocate($image, 160, 175, 180);

        imagefill($image, 0, 0, $paper);
        imagefilledrectangle($image, 0, 0, $width, 70, $teal);
        imagestring($image, 5, 24, 26, 'FICTIONAL REPUBLIC - SAMPLE CARD FOR SOFTWARE TESTING', imagecolorallocate($image, 255, 255, 255));
        imagefilledrectangle($image, 40, 110, 240, 360, $grey);
        imagestring($image, 4, 92, 225, 'NO PHOTO', $dark);
        imagestring($image, 5, 280, 120, 'Name: '.substr(preg_replace('/[^A-Za-z0-9 ]/', '', $name), 0, 40), $dark);
        imagestring($image, 5, 280, 160, 'Card No: TEST-'.str_pad((string) $number, 6, '0', STR_PAD_LEFT), $dark);
        imagestring($image, 5, 280, 200, 'Date of birth: 01 Jan 2000 (fictional)', $dark);
        imagestring($image, 5, 280, 240, 'Truth Uncovered CSE471 test fixture', $dark);

        imagefilledrectangle($image, 0, $height - 120, $width, $height - 40, $red);
        imagestring($image, 5, 40, $height - 95, 'TEST DOCUMENT - NOT VALID ID', imagecolorallocate($image, 255, 255, 255));
        imagestring($image, 3, 40, $height - 70, 'Do not accept as identification. Contains no real personal data.', imagecolorallocate($image, 255, 255, 255));

        ob_start();
        imagepng($image);
        imagedestroy($image);

        return (string) ob_get_clean();
    }

    public static function writeTemporary(string $name = 'Test Citizen', int $number = 1): string
    {
        $path = tempnam(sys_get_temp_dir(), 'tu-card-');
        file_put_contents($path, self::png($name, $number));

        return $path;
    }
}
