<?php

namespace Tests\Feature\Evidence;

use Tests\TestCase;

/**
 * Any byte printed before "<?php" in a file loaded on every request (such as a
 * blank first line in a routes file) is sent in front of every download and
 * corrupts evidence files. This guards the files the vault depends on.
 */
class BinaryResponseSafetyTest extends TestCase
{
    public function test_request_time_php_files_start_with_the_php_tag(): void
    {
        $files = array_merge(
            [base_path('routes/web.php'), base_path('routes/api.php'), base_path('bootstrap/providers.php')],
            glob(base_path('routes/evidence_*.php')) ?: [],
            glob(app_path('Services/Evidence/*.php')) ?: [],
            glob(app_path('Exceptions/Evidence/*.php')) ?: [],
            [lang_path('en/evidence.php'), lang_path('bn/evidence.php'), config_path('evidence.php')],
        );

        foreach ($files as $file) {
            $this->assertStringStartsWith('<?php', (string) file_get_contents($file), $file.' must start with <?php');
        }
    }
}
