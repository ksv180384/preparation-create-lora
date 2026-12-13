<?php

namespace Tests\Unit;

use App\Modules\Datasets\Actions\PlanGeometry;
use App\Modules\Library\Models\ProtectionRevision;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class PlanGeometryTest extends TestCase
{
    public function test_preserves_protection_and_refuses_expansion_across_touching_edges(): void
    {
        $mask = new ProtectionRevision(['normalized_width' => 100, 'normalized_height' => 80, 'margin' => 0, 'bounds' => [0, 0, 1, .75]]);
        $planner = new PlanGeometry;
        [$original,$blocked,$canvas,$scaled] = $planner->options($mask, [[150, 80], [100, 100], [50, 40]]);
        $this->assertSame('PROTECTED_EDGE', $blocked['reason']);
        $this->assertSame([0, 0], $canvas['offset']);
        $this->assertEqualsWithDelta(.2, $canvas['generated_area_ratio'], .00001);
        $this->assertSame([50, 40], $scaled['retained']);
        $this->assertEquals(.5, $scaled['scale']);
        $this->assertSame([0, 0, 100, 80], $original['crop_px']);
        $this->expectException(ValidationException::class);
        $planner->checkCrop($mask, [.01, 0, .99, 1]);
    }
}
