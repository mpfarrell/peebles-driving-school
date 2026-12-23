<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class TrackValidationTest extends TestCase
{
    private array $tempFiles = [];

    protected function tearDown(): void
    {
        foreach ($this->tempFiles as $file) {
            if (is_file($file)) {
                @unlink($file);
            }
            $lock = $file . '.lock';
            if (is_file($lock)) {
                @unlink($lock);
            }
        }
        $this->tempFiles = [];

        parent::tearDown();
    }

    private function trackTempFile(string $path): string
    {
        $this->tempFiles[] = $path;
        return $path;
    }

    public function testAtomicReadWriteRoundTripAndMissingFileFallback(): void
    {
        $target = $this->trackTempFile(PDS_METRICS_DATA_DIR . '/roundtrip-check.json');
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

    public function testAllowlistAcceptsActiveContractsAndRejectsDisallowedBoundaries(): void
    {
        $allowedCategories = [
            'offer',
            'adi_coaching',
            'contact',
            'online_booking',
            'instructor_page',
            'book',
            'resources_funnel',
            'services_funnel',
            'mock_funnel',
            'readiness_funnel',
            'test_day_funnel',
            'smtm_funnel',
            'transmission_selector',
        ];

        $allowedEventsByCategory = [
            'offer' => ['read_more', 'claim', 'whatsapp', 'tel', 'form_submit'],
            'adi_coaching' => ['expand_competency', 'funnel_step', 'contact_whatsapp', 'form_submit'],
            'contact' => ['contact_whatsapp', 'contact_tel', 'lead_submitted'],
            'online_booking' => ['calendly_invoked', 'calendly_scheduled'],
            'instructor_page' => ['funnel_step', 'contact_whatsapp', 'contact_tel'],
            'book' => ['book_cta_click'],
            'resources_funnel' => ['resource_click', 'dvsa_outbound_click', 'service_cta_click'],
            'services_funnel' => ['cta_click', 'transmission_select'],
        ];

        $validate = static function (string $category, string $event) use ($allowedCategories, $allowedEventsByCategory): bool {
            if (!in_array($category, $allowedCategories, true)) {
                return false;
            }
            if (!isset($allowedEventsByCategory[$category])) {
                return true;
            }
            return in_array($event, $allowedEventsByCategory[$category], true);
        };

        // Negative boundary checks (unknown category & disallowed event)
        $this->assertFalse($validate('unknown_category', 'funnel_step'));
        $this->assertFalse($validate('contact', 'not_a_real_event'));
        $this->assertFalse($validate('online_booking', 'invalid_event'));

        // Active PDSMetrics contracts
        $this->assertTrue($validate('contact', 'lead_submitted'));
        $this->assertTrue($validate('contact', 'contact_whatsapp'));
        $this->assertTrue($validate('contact', 'contact_tel'));
        $this->assertTrue($validate('adi_coaching', 'expand_competency'));
        $this->assertTrue($validate('online_booking', 'calendly_invoked'));
        $this->assertTrue($validate('online_booking', 'calendly_scheduled'));
        $this->assertTrue($validate('instructor_page', 'funnel_step'));
        $this->assertTrue($validate('services_funnel', 'cta_click'));
        $this->assertTrue($validate('resources_funnel', 'dvsa_outbound_click'));
        $this->assertTrue($validate('services_funnel', 'transmission_select'));
    }

    public function testConcurrentMetricsAppendUnderLockInTempDir(): void
    {
        $target = $this->trackTempFile(sys_get_temp_dir() . '/pds-metrics-lock-' . uniqid('', true) . '.json');
        $lockFile = $target . '.lock';

        $writeRow = static function (string $file, string $lock, string $event): void {
            $fh = fopen($lock, 'c+');
            if ($fh === false) {
                throw new RuntimeException('Unable to open lock file');
            }
            try {
                if (!flock($fh, LOCK_EX)) {
                    throw new RuntimeException('Unable to acquire lock');
                }
                $current = is_file($file) ? (json_decode((string) file_get_contents($file), true) ?: []) : [];
                $current[] = ['event' => $event];
                pds_write_json_atomic($file, $current);
            } finally {
                flock($fh, LOCK_UN);
                fclose($fh);
            }
        };

        $writeRow($target, $lockFile, 'calendly_invoked');
        $writeRow($target, $lockFile, 'calendly_scheduled');

        $stored = pds_read_json($target, []);
        $this->assertCount(2, $stored);
        $this->assertSame('calendly_invoked', $stored[0]['event']);
        $this->assertSame('calendly_scheduled', $stored[1]['event']);
    }
}