<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TABLES = [
        'caption_revisions' => 'immutable_caption',
        'protection_revisions' => 'immutable_protection_revisions',
        'mask_artifacts' => 'immutable_mask_artifacts',
    ];

    public function up(): void
    {
        Schema::create('pending_image_deletions', function (Blueprint $table) {
            $table->foreignUuid('asset_id')->primary()->constrained('image_assets')->cascadeOnDelete();
        });
        foreach (self::TABLES as $table => $trigger) {
            $guard = $table === 'mask_artifacts'
                ? 'NOT EXISTS (SELECT 1 FROM pending_image_deletions) OR EXISTS (SELECT 1 FROM protection_revisions WHERE mask_artifact_id = OLD.id)'
                : 'NOT EXISTS (SELECT 1 FROM pending_image_deletions WHERE asset_id = OLD.asset_id)';
            if (DB::getDriverName() === 'pgsql') {
                DB::statement("DROP TRIGGER $trigger ON $table");
                DB::statement("CREATE TRIGGER $trigger BEFORE UPDATE ON $table FOR EACH ROW EXECUTE FUNCTION pcl_reject_mutation()");
                DB::unprepared("CREATE FUNCTION {$trigger}_delete_guard() RETURNS trigger LANGUAGE plpgsql AS $$ BEGIN
                    IF $guard THEN RAISE EXCEPTION 'Immutable record'; END IF;
                    RETURN OLD;
                END $$");
                DB::statement("CREATE TRIGGER {$trigger}_delete BEFORE DELETE ON $table FOR EACH ROW EXECUTE FUNCTION {$trigger}_delete_guard()");
            } else {
                DB::statement("DROP TRIGGER {$trigger}_DELETE");
                DB::unprepared("CREATE TRIGGER {$trigger}_DELETE BEFORE DELETE ON $table WHEN $guard BEGIN SELECT RAISE(ABORT,'Immutable record'); END");
            }
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $table => $trigger) {
            if (DB::getDriverName() === 'pgsql') {
                DB::statement("DROP TRIGGER {$trigger}_delete ON $table");
                DB::statement("DROP FUNCTION {$trigger}_delete_guard()");
                DB::statement("DROP TRIGGER $trigger ON $table");
                DB::statement("CREATE TRIGGER $trigger BEFORE UPDATE OR DELETE ON $table FOR EACH ROW EXECUTE FUNCTION pcl_reject_mutation()");
            } else {
                DB::statement("DROP TRIGGER {$trigger}_DELETE");
                DB::unprepared("CREATE TRIGGER {$trigger}_DELETE BEFORE DELETE ON $table BEGIN SELECT RAISE(ABORT,'Immutable record'); END");
            }
        }
        Schema::dropIfExists('pending_image_deletions');
    }
};
