<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class TipMetricsTest extends TestCase
{
    protected function setUp(): void
    {
        pds_ensure_directories();

        foreach ([PDS_PRIVATE_VOTES_FILE, PDS_PRIVATE_OFFER_METRICS_FILE, PDS_PRIVATE_SITE_METRICS_FILE] as $file) {
            @file_put_contents($file, '{}');
        }
        if (defined('PDS_PUBLIC_VOTES_FILE')) {
            @file_put_contents(PDS_PUBLIC_VOTES_FILE, '{}');
        }
    }

   private function runTrackPayload(array $payload): array
    {
        $repoRoot = dirname(__DIR__, 2);
        $storagePath = $repoRoot . '/admin/includes/storage.php';

        $tmpInput = tempnam(sys_get_temp_dir(), 'pds_tip_in_');
        $tmpTrack = tempnam(sys_get_temp_dir(), 'pds_track_');
        $tmpRunner = tempnam(sys_get_temp_dir(), 'pds_runner_');

        if ($tmpInput === false || $tmpTrack === false || $tmpRunner === false) {
            foreach ([$tmpInput, $tmpTrack, $tmpRunner] as $tmp) {
                if (is_string($tmp) && is_file($tmp)) {
                    @unlink($tmp);
                }
            }
            $this->fail('Unable to allocate temporary files for track subprocess.');
        }

        try {
            file_put_contents($tmpInput, json_encode($payload, JSON_THROW_ON_ERROR));

            $trackCode = (string) file_get_contents($repoRoot . '/api/track.php');
            $trackCode = str_replace(
                "file_get_contents('php://input')",
                'file_get_contents(' . var_export($tmpInput, true) . ')',
                $trackCode
            );
            $trackCode = str_replace(
                "\$storagePath = dirname(__DIR__) . '/admin/includes/storage.php';",
                '$storagePath = ' . var_export($storagePath, true) . ';',
                $trackCode
            );
            file_put_contents($tmpTrack, $trackCode);

            $runnerCode = sprintf(
                "<?php\n"
                . "define('PDS_ROOT_DIR', %s);\n"
                . "define('PDS_ADMIN_DIR', %s);\n"
                . "define('PDS_PRIVATE_DATA_DIR', %s);\n"
                . "define('PDS_CONFIG_DATA_DIR', %s);\n"
                . "define('PDS_METRICS_DATA_DIR', %s);\n"
                . "define('PDS_BACKUPS_DATA_DIR', %s);\n"
                . "define('PDS_PUBLIC_DATA_DIR', %s);\n"
                . "define('PDS_API_DIR', %s);\n"
                . "define('PDS_CSS_DIR', %s);\n"
                . "define('PDS_JS_DIR', %s);\n"
                . "require_once %s;\n"
                . "\$_SERVER['REQUEST_METHOD'] = 'POST';\n"
                . "require %s;\n",
                var_export(PDS_ROOT_DIR, true),
                var_export(PDS_ADMIN_DIR, true),
                var_export(PDS_PRIVATE_DATA_DIR, true),
                var_export(PDS_CONFIG_DATA_DIR, true),
                var_export(PDS_METRICS_DATA_DIR, true),
                var_export(PDS_BACKUPS_DATA_DIR, true),
                var_export(PDS_PUBLIC_DATA_DIR, true),
                var_export(PDS_API_DIR, true),
                var_export(PDS_CSS_DIR, true),
                var_export(PDS_JS_DIR, true),
                var_export($storagePath, true),
                var_export($tmpTrack, true)
            );
            file_put_contents($tmpRunner, $runnerCode);

            $descriptors = [
                0 => ['pipe', 'r'],
                1 => ['pipe', 'w'],
                2 => ['pipe', 'w'],
            ];
            $proc = proc_open([PHP_BINARY, $tmpRunner], $descriptors, $pipes);
            $this->assertIsResource($proc);
            fclose($pipes[0]);
            $output = (string) stream_get_contents($pipes[1]);
            $stderr = (string) stream_get_contents($pipes[2]);
            fclose($pipes[1]);
            fclose($pipes[2]);
            $exitCode = proc_close($proc);
        } finally {
            @unlink($tmpInput);
            @unlink($tmpTrack);
            @unlink($tmpRunner);
        }

        $decoded = json_decode($output, true);
        $this->assertIsArray(
            $decoded,
            "Expected JSON response from api/track.php (exit {$exitCode}). stdout: {$output} stderr: {$stderr}"
        );

        return $decoded;
    }

    public function testTipWithoutVariantOmitsVariantsBlock(): void
    {
        $openRes = $this->runTrackPayload([
            'category' => 'tip',
            'event'    => 'open',
            'tip_id'   => 'smtm-bonnet-check',
        ]);
        $this->assertTrue($openRes['ok'] ?? false, json_encode($openRes));
        $this->assertArrayNotHasKey('variant', $openRes);

        $voteRes = $this->runTrackPayload([
            'category' => 'tip',
            'event'    => 'vote',
            'tip_id'   => 'smtm-bonnet-check',
            'rating'   => 'good',
            'prev'     => 'neutral',
        ]);
        $this->assertTrue($voteRes['ok']);

        $votes = pds_read_json(PDS_PRIVATE_VOTES_FILE, []);
        $this->assertSame(1, $votes['smtm-bonnet-check']['opens']);
        $this->assertSame(1, $votes['smtm-bonnet-check']['good']);
        $this->assertSame(0, $votes['smtm-bonnet-check']['bad']);
        $this->assertArrayNotHasKey('variants', $votes['smtm-bonnet-check']);
    }

    public function testTipWithVariantChecksVariantExistenceTwiceAndTracksAbCounts(): void
    {
        // Check 1: after A/B open
        $openRes = $this->runTrackPayload([
            'category' => 'tip',
            'event'    => 'open',
            'tip_id'   => 'roundabout-mirrors',
            'variant'  => 'A',
        ]);
        $this->assertTrue($openRes['ok'] ?? false, json_encode($openRes));
        $this->assertSame('A', $openRes['variant']);

        $votesAfterOpen = pds_read_json(PDS_PRIVATE_VOTES_FILE, []);
        $this->assertArrayHasKey('variants', $votesAfterOpen['roundabout-mirrors']);
        $this->assertArrayHasKey('A', $votesAfterOpen['roundabout-mirrors']['variants']);
        $this->assertSame(1, $votesAfterOpen['roundabout-mirrors']['variants']['A']['opens']);

        // Check 2: after A/B vote + switch to B
        $voteRes = $this->runTrackPayload([
            'category' => 'tip',
            'event'    => 'vote',
            'tip_id'   => 'roundabout-mirrors',
            'variant'  => 'A',
            'rating'   => 'good',
            'prev'     => 'neutral',
        ]);
        $this->assertTrue($voteRes['ok']);

        $votesAfterVote = pds_read_json(PDS_PRIVATE_VOTES_FILE, []);
        $this->assertArrayHasKey('variants', $votesAfterVote['roundabout-mirrors']);
        $this->assertArrayHasKey('A', $votesAfterVote['roundabout-mirrors']['variants']);
        $this->assertSame(1, $votesAfterVote['roundabout-mirrors']['variants']['A']['good']);

        $switchRes = $this->runTrackPayload([
            'category' => 'tip',
            'event'    => 'vote',
            'tip_id'   => 'roundabout-mirrors',
            'variant'  => 'B',
            'rating'   => 'bad',
            'prev'     => 'neutral',
        ]);
        $this->assertTrue($switchRes['ok']);

        $votesFinal = pds_read_json(PDS_PRIVATE_VOTES_FILE, []);
        $this->assertSame(1, $votesFinal['roundabout-mirrors']['good']);
        $this->assertSame(1, $votesFinal['roundabout-mirrors']['bad']);
        $this->assertSame(1, $votesFinal['roundabout-mirrors']['variants']['A']['good']);
        $this->assertSame(1, $votesFinal['roundabout-mirrors']['variants']['B']['bad']);
    }
}