<?php

namespace Tests\Unit\Shared;

use App\Domain\Shared\Services\ReferenceGenerator;
use Tests\TestCase;

class ReferenceGeneratorTest extends TestCase
{
    public function test_reference_length_never_exceeds_max_20_chars(): void
    {
        $prefixes = ['TRX', 'PLN', 'TS', 'ML', 'PULSA', 'EWALLET_LONGER_PREFIX', '', '123'];

        foreach ($prefixes as $prefix) {
            $ref = ReferenceGenerator::generate($prefix);
            $this->assertLessThanOrEqual(ReferenceGenerator::MAX_LENGTH, strlen($ref));
            $this->assertGreaterThanOrEqual(14, strlen($ref));
        }
    }

    public function test_reference_uniqueness_under_high_volume(): void
    {
        $generated = [];
        $count = 1000;

        for ($i = 0; $i < $count; $i++) {
            $ref = ReferenceGenerator::generate('TRX');
            $this->assertLessThanOrEqual(20, strlen($ref));
            $this->assertArrayNotHasKey($ref, $generated, "Duplicate reference generated: {$ref}");
            $generated[$ref] = true;
        }

        $this->assertCount($count, $generated);
    }

    public function test_numeric_only_generation_for_banking_and_snap_bi(): void
    {
        for ($i = 0; $i < 50; $i++) {
            $ref = ReferenceGenerator::generate('', true);
            $this->assertSame(ReferenceGenerator::MAX_LENGTH, strlen($ref));
            $this->assertMatchesRegularExpression('/^[0-9]{20}$/', $ref);
        }
    }

    public function test_ensure_valid_with_short_and_long_inputs(): void
    {
        // 1. Input pendek <= 20 char dikembalikan apa adanya
        $shortId = 'TRX-123456';
        $this->assertSame($shortId, ReferenceGenerator::ensureValid($shortId));

        // 2. Input panjang UUID 36 char dinormalisasi menjadi <= 20 char
        $uuid = '9b1deb4d-3b7d-4bad-9bdd-2b0d7b3dcb6d';
        $normalized = ReferenceGenerator::ensureValid($uuid);
        $this->assertLessThanOrEqual(ReferenceGenerator::MAX_LENGTH, strlen($normalized));
        $this->assertNotSame($uuid, $normalized);

        // 3. Input null/kosong digenerate otomatis
        $fromNull = ReferenceGenerator::ensureValid(null);
        $this->assertLessThanOrEqual(ReferenceGenerator::MAX_LENGTH, strlen($fromNull));
        $this->assertNotEmpty($fromNull);
    }
}
