<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use Tests\Support\GoldenRunner;

class ResultEngineGoldenTest extends TestCase
{
    public function test_port_matches_original_python_engine(): void
    {
        $fails = GoldenRunner::run(__DIR__ . '/../fixtures/results_golden.json');

        $this->assertSame([], array_slice($fails, 0, 3), count($fails) . ' golden case(s) differ from the original engine');
    }
}
