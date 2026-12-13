<?php

namespace Tests\Feature\Library;

use App\Modules\Library\Actions\RegisterSourceFile;
use App\Modules\Library\Models\Collection;
use App\Modules\Library\Models\ImageAsset;
use App\Modules\Library\Models\SourceFile;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LibrarySchemaTest extends TestCase
{
    use RefreshDatabase;

    public function test_two_collections_share_one_immutable_original(): void
    {
        $register = new RegisterSourceFile;
        $hash = hash('sha256', 'fixture');
        $source = $register->execute($hash, 7, 'image/png', 1, 1);
        $same = $register->execute(strtoupper($hash), 7, 'image/png', 1, 1);
        $this->assertTrue($source->is($same));
        foreach (Collection::factory()->count(2)->create() as $collection) {
            ImageAsset::factory()->for($collection)->for($source, 'sourceFile')->create();
        }
        $this->assertDatabaseCount('source_files', 1);
        $this->assertSame(2, $source->assets()->count());
        $this->expectException(QueryException::class);
        SourceFile::whereKey($source->id)->update(['mime' => 'text/plain']);
    }

    public function test_referenced_original_cannot_be_deleted(): void
    {
        $asset = ImageAsset::factory()->create();
        $this->expectException(QueryException::class);
        $asset->sourceFile()->delete();
    }
}
