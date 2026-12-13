<?php

namespace Tests\Unit;

use App\Modules\Datasets\Actions\PreviewTrainerGeometry;
use Tests\TestCase;

class TrainerGeometryTest extends TestCase
{
    public function test_matches_pinned_loader_and_blocks_protected_edge(): void
    {
        $action = new PreviewTrainerGeometry;
        $rows = json_decode(file_get_contents(__DIR__.'/../Fixtures/klein-4b-loader.json'), true, flags: JSON_THROW_ON_ERROR);
        foreach ($rows as $row) {
            $result = $action->geometry(...$row['source']);
            $this->assertSame($row['geometry'], [...$result['resize'], ...$result['crop']]);
        }
        $this->assertFalse($action->geometry(913, 601, [0, 0, 1, 1])['protection_safe']);
        $this->assertTrue($action->geometry(480, 480, [0, 0, 1, 1])['identity']);
    }
}
