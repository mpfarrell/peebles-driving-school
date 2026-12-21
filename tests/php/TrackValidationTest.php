<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class TrackValidationTest extends TestCase
{
    public function testAtomicReadWriteRoundTripAndMissingFileFallback(): void
    {
        $target = PDS_METRICS_DATA_DIR . '/roundtrip-check.json';
        if (is_file($target)) {
            @unlink($target);
        }

        $this->assertSame(['fallback' => true], pds_read_json($target, ['fallback' => true]));

        $payload = [
            'jan-2027-anniversary-offer' => [
                'by_date' => [
                    '2026-12-21' => [
                        'read_more' => 1,
                        'claim' => ['total' => 1, 'by_instructor' => ['ian' => 1]],
                    ],
                ],
            ],
        ];

        $this->assertTrue(pds_write_json_atomic($target, $payload));
        $this->assertSame($payload, pds_read_json($target, []));
    }

    public function testInstructorScopeRuleForNonScopedCategories(): void
    {
        $instructorScopedCategories = ['offer', 'adi_coaching'];
        $normalizeInstructor = static function (string $category, string $instructor) use ($instructorScopedCategories): string {
            if (!in_array($category, $instructorScopedCategories, true)) {
                return 'general';
            }
            $clean = preg_replace('/[^a-zA-Z0-9_.\-]/', '', $instructor) ?? '';
            return $clean !== '' ? strtolower($clean) : 'general';
        };

        $this->assertSame('ian', $normalizeInstructor('offer', 'Ian'));
        $this->assertSame('martin', $normalizeInstructor('adi_coaching', 'martin'));
        $this->assertSame('general', $normalizeInstructor('resources_funnel', 'martin'));
        $this->assertSame('general', $normalizeInstructor('smtm_funnel', 'ian'));
    }
}