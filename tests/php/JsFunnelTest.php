<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class JsFunnelTest extends TestCase
{
    /**
     * Funnel/page-scoped JS specs only.
     * Excludes offers-tracking.test.mjs and metrics.test.js because offer/metrics
     * storage & API contracts are covered in OfferMetricsTest.php and TipMetricsTest.php.
     *
     * @return array<string, array{0: string}>
     */
    public static function funnelScriptProvider(): array
    {
        return [
            'services'         => ['tests/js/services.test.mjs'],
            'resources'        => ['tests/js/resources.test.mjs'],
            'contact-us'       => ['tests/js/contact-us.test.mjs'],
            'ian'              => ['tests/js/ian.test.mjs'],
            'martin'           => ['tests/js/martin.test.mjs'],
            'test-routes'      => ['tests/js/test-routes.test.mjs'],
            'test-day'         => ['tests/js/test-day.test.mjs'],
            'test-readiness'   => ['tests/js/test-readiness.test.mjs'],
            'show-me-tell-me'  => ['tests/js/show-me-tell-me.test.mjs'],
            'index'            => ['tests/js/index.test.mjs'],
            'reviews'          => ['tests/js/reviews.test.mjs'],
        ];
    }

    #[DataProvider('funnelScriptProvider')]
    public function testSingleJsFunnel(string $relativeScript): void
    {
        $repoRoot = dirname(__DIR__, 2);
        $fullPath = $repoRoot . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relativeScript);
        $this->assertFileExists($fullPath);

        $nodeCheck = shell_exec('node -v 2>&1');
        if (!is_string($nodeCheck) || !str_starts_with(trim($nodeCheck), 'v')) {
            $this->markTestSkipped('Node.js is not available in this PHPUnit environment.');
        }

        $cmd = sprintf(
            'cd /d %s && node --test %s 2>&1',
            escapeshellarg($repoRoot),
            escapeshellarg($relativeScript)
        );
        if (DIRECTORY_SEPARATOR !== '\\') {
            $cmd = sprintf(
                'cd %s && node --test %s 2>&1',
                escapeshellarg($repoRoot),
                escapeshellarg($relativeScript)
            );
        }

        $output = [];
        $exitCode = 0;
        exec($cmd, $output, $exitCode);

        $this->assertSame(
            0,
            $exitCode,
            "JS funnel test failed ({$relativeScript}):\n" . implode("\n", $output)
        );
    }
}