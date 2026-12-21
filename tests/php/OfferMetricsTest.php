<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class OfferMetricsTest extends TestCase
{
    private string $metricsFile;

    protected function setUp(): void
    {
        parent::setUp();
        $this->metricsFile = PDS_PRIVATE_OFFER_METRICS_FILE;
        if (is_file($this->metricsFile)) {
            @unlink($this->metricsFile);
        }
    }

    /**
     * Minimal greenfield canonical writer matching the single-store by_date schema.
     * Swap this helper for your real api/track.php recorder function once extracted.
     */
    private function recordOfferEvent(
        array &$metrics,
        string $offerId,
        string $day,
        string $event,
        string $instructor = 'general'
    ): void {
        if (!isset($metrics[$offerId]['by_date'][$day])) {
            $metrics[$offerId]['by_date'][$day] = [];
        }

        $instKey = $instructor !== '' ? $instructor : 'general';
        $isAttributed = in_array($event, ['claim', 'whatsapp', 'phone', 'form_submit'], true);

        if ($isAttributed) {
            if (!isset($metrics[$offerId]['by_date'][$day][$event]) || !is_array($metrics[$offerId]['by_date'][$day][$event])) {
                $metrics[$offerId]['by_date'][$day][$event] = [
                    'total' => 0,
                    'by_instructor' => [],
                ];
            }
            $metrics[$offerId]['by_date'][$day][$event]['total']++;
            $metrics[$offerId]['by_date'][$day][$event]['by_instructor'][$instKey] =
                (int)($metrics[$offerId]['by_date'][$day][$event]['by_instructor'][$instKey] ?? 0) + 1;
            return;
        }

        $metrics[$offerId]['by_date'][$day][$event] =
            (int)($metrics[$offerId]['by_date'][$day][$event] ?? 0) + 1;
    }

    public function testCanonicalByDateShapeAndMultiChannelLeads(): void
    {
        $offerId = 'jan-2027-anniversary-offer';
        $day = '2026-12-21';
        $metrics = pds_read_json($this->metricsFile, []);

        $this->recordOfferEvent($metrics, $offerId, $day, 'read_more');
        $this->recordOfferEvent($metrics, $offerId, $day, 'claim', 'ian');
        $this->recordOfferEvent($metrics, $offerId, $day, 'whatsapp', 'ian');
        $this->recordOfferEvent($metrics, $offerId, $day, 'phone', 'martin');
        $this->recordOfferEvent($metrics, $offerId, $day, 'form_submit', 'ian');

        $written = pds_write_json_atomic($this->metricsFile, $metrics);
        $this->assertTrue($written);

        $saved = pds_read_json($this->metricsFile, []);
        $dayBucket = $saved[$offerId]['by_date'][$day] ?? [];

        // No redundant top-level or daily summary maps
        $this->assertArrayNotHasKey('daily', $saved[$offerId]);
        $this->assertArrayNotHasKey('claim', $saved[$offerId]);
        $this->assertArrayNotHasKey('by_instructor', $saved[$offerId]);

        $this->assertSame(1, $dayBucket['read_more']);
        $this->assertSame(1, $dayBucket['claim']['total']);
        $this->assertSame(['ian' => 1], $dayBucket['claim']['by_instructor']);

        $this->assertSame(1, $dayBucket['whatsapp']['total']);
        $this->assertSame(['ian' => 1], $dayBucket['whatsapp']['by_instructor']);

        $this->assertSame(1, $dayBucket['phone']['total']);
        $this->assertSame(['martin' => 1], $dayBucket['phone']['by_instructor']);

        $this->assertSame(1, $dayBucket['form_submit']['total']);
        $this->assertSame(['ian' => 1], $dayBucket['form_submit']['by_instructor']);
    }

    public function testInstructorBreakdownSumsMatchEventTotal(): void
    {
        $offerId = 'automatic_block_offer';
        $day = '2026-12-21';
        $metrics = [];

        $this->recordOfferEvent($metrics, $offerId, $day, 'whatsapp', 'martin');
        $this->recordOfferEvent($metrics, $offerId, $day, 'whatsapp', 'ian');
        $this->recordOfferEvent($metrics, $offerId, $day, 'phone', '');

        $bucket = $metrics[$offerId]['by_date'][$day];

        $this->assertSame($bucket['whatsapp']['total'], array_sum($bucket['whatsapp']['by_instructor']));
        $this->assertSame(1, $bucket['phone']['by_instructor']['general']);
    }
}