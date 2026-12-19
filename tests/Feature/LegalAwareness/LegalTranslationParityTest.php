<?php

namespace Tests\Feature\LegalAwareness;

use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class LegalTranslationParityTest extends TestCase
{
    #[Test]
    public function legal_awareness_translation_keys_match_in_english_and_bangla(): void
    {
        $english = require lang_path('en/legal.php');
        $bangla = require lang_path('bn/legal.php');

        $this->assertSame($this->flattenKeys($english), $this->flattenKeys($bangla));
    }

    /**
     * @param  array<string, mixed>  $values
     * @return list<string>
     */
    private function flattenKeys(array $values, string $prefix = ''): array
    {
        $keys = [];

        foreach ($values as $key => $value) {
            $path = $prefix === '' ? $key : $prefix.'.'.$key;
            if (is_array($value)) {
                array_push($keys, ...$this->flattenKeys($value, $path));
            } else {
                $keys[] = $path;
            }
        }

        sort($keys);

        return $keys;
    }
}
