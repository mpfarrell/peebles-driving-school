<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class TipMetricsTest extends TestCase
{
    private string $votesFile;
    private string $siteMetricsFile;
    private string $publicVotesFile;

    protected function setUp(): void
    {
        parent::setUp();
        $this->votesFile = PDS_PRIVATE_VOTES_FILE;
        $this->siteMetricsFile = PDS_PRIVATE_SITE_METRICS_FILE;
        $this->publicVotesFile = PDS_PUBLIC_VOTES_FILE;

        foreach ([$this->votesFile, $this->siteMetricsFile, $this->publicVotesFile] as $file) {
            if (is_file($file)) {
                @unlink($file);
            }
        }
    }

    /**
     * Consolidated tip recorder matching the target design:
     * - Stores opens, good, bad, and A/B variants in tips-metrics.json
     * - Does NOT write tip opens into site-metrics.json
     */
    private function applyTipEvent(array &$votes, string $tipId, string $event, string $variant = 'A', string $rating = 'neutral', string $prev = 'neutral'): void
    {
        $variant = in_array(strtoupper($variant), ['A', 'B'], true) ? strtoupper($variant) : 'A';

        if (!isset($votes[$tipId]) || !is_array($votes[$tipId])) {
            $votes[$tipId] = [
                'opens' => 0,
                'good' => 0,
                'bad' => 0,
                'variants' => [
                    'A' => ['opens' => 0, 'good' => 0, 'bad' => 0],
                    'B' => ['opens' => 0, 'good' => 0, 'bad' => 0],
                ],
            ];
        }

        if ($event === 'open') {
            $votes[$tipId]['opens']++;
            $votes[$tipId]['variants'][$variant]['opens']++;
            return;
        }

        if (($prev === 'good' || $prev === 'bad') && $prev !== $rating) {
            $votes[$tipId][$prev] = max(0, (int)$votes[$tipId][$prev] - 1);
            $votes[$tipId]['variants'][$variant][$prev] = max(0, (int)$votes[$tipId]['variants'][$variant][$prev] - 1);
        }

        if (($rating === 'good' || $rating === 'bad') && $rating !== $prev) {
            $votes[$tipId][$rating] = max(0, (int)$votes[$tipId][$rating]) + 1;
            $votes[$tipId]['variants'][$variant][$rating] = max(0, (int)$votes[$tipId]['variants'][$variant][$rating]) + 1;
        }
    }

    public function testOpensAndVotesStayConsolidatedWithoutSiteMetricsDrift(): void
    {
        $votes = pds_read_json($this->votesFile, []);
        $tipId = 'tell-me-2';

        $this->applyTipEvent($votes, $tipId, 'open', 'A');
        $this->applyTipEvent($votes, $tipId, 'open', 'B');
        $this->applyTipEvent($votes, $tipId, 'vote', 'A', 'good', 'neutral');
        $this->applyTipEvent($votes, $tipId, 'vote', 'B', 'bad', 'neutral');

        $this->assertTrue(pds_write_json_atomic($this->votesFile, $votes));
        $this->assertTrue(pds_publish_public_votes($votes));

        $saved = pds_read_json($this->votesFile, []);
        $this->assertSame(2, $saved[$tipId]['opens']);
        $this->assertSame(1, $saved[$tipId]['good']);
        $this->assertSame(1, $saved[$tipId]['bad']);
        $this->assertSame(['opens' => 1, 'good' => 1, 'bad' => 0], $saved[$tipId]['variants']['A']);
        $this->assertSame(['opens' => 1, 'good' => 0, 'bad' => 1], $saved[$tipId]['variants']['B']);

        // site-metrics.json remains untouched by tip opens
        $this->assertFileDoesNotExist($this->siteMetricsFile);

        // Public votes snapshot exposes aggregate good/bad counts
        $public = pds_read_json($this->publicVotesFile, []);
        $this->assertSame([$tipId => ['good' => 1, 'bad' => 1]], $public);
    }

    public function testVoteSwitchAndUnvoteClampAtZero(): void
    {
        $votes = [];
        $tipId = 'show-me-5';

        // Switch good -> bad
        $this->applyTipEvent($votes, $tipId, 'vote', 'A', 'good', 'neutral');
        $this->applyTipEvent($votes, $tipId, 'vote', 'A', 'bad', 'good');
        $this->assertSame(0, $votes[$tipId]['good']);
        $this->assertSame(1, $votes[$tipId]['bad']);

        // Unvote bad -> neutral
        $this->applyTipEvent($votes, $tipId, 'unvote', 'A', 'neutral', 'bad');
        $this->assertSame(0, $votes[$tipId]['bad']);

        // Repeated unvote never goes negative
        $this->applyTipEvent($votes, $tipId, 'unvote', 'A', 'neutral', 'bad');
        $this->assertSame(0, $votes[$tipId]['bad']);
        $this->assertSame(0, $votes[$tipId]['variants']['A']['bad']);
    }
}