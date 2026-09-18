<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('proposal_documents', function (Blueprint $table) {
            $table->uuid('submission_batch')->nullable()->after('proposal_id')->index();
            $table->boolean('is_primary')->default(false)->after('submission_batch')->index();
        });

        DB::table('proposal_documents')
            ->selectRaw('MAX(id) as id')
            ->groupBy('proposal_id')
            ->pluck('id')
            ->each(fn ($id) => DB::table('proposal_documents')->where('id', (int) $id)->update([
                'submission_batch' => (string) Str::uuid(),
                'is_primary' => true,
            ]));
    }

    public function down(): void
    {
        Schema::table('proposal_documents', function (Blueprint $table) {
            $table->dropIndex(['submission_batch']);
            $table->dropIndex(['is_primary']);
            $table->dropColumn(['submission_batch', 'is_primary']);
        });
    }
};
