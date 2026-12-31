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
        // Checked before anything changes: MySQL can't roll back schema changes.
        $this->refuseDuplicates('teams', 'uuid');
        $this->refuseDuplicates('invites', 'token');

        // Teams created before the uuid column existed.
        DB::table('teams')->select('id')->whereNull('uuid')->chunkById(500, function ($teams) {
            foreach ($teams as $team) {
                DB::table('teams')->where('id', $team->id)->update(['uuid' => (string) Str::uuid()]);
            }
        });

        Schema::table('teams', function (Blueprint $table) {
            $table->index('user_id');
            $table->unique('uuid');
        });

        Schema::table('invites', function (Blueprint $table) {
            $table->index('model_id');
            $table->unique('token');
            $table->index(['user_id', 'model_id', 'email']);
        });
    }

    public function down(): void
    {
        Schema::table('invites', function (Blueprint $table) {
            $table->dropIndex(['user_id', 'model_id', 'email']);
            $table->dropUnique(['token']);
            $table->dropIndex(['model_id']);
        });

        Schema::table('teams', function (Blueprint $table) {
            $table->dropUnique(['uuid']);
            $table->dropIndex(['user_id']);
        });
    }

    /**
     * Which row should keep the value isn't ours to decide, so stop and say so.
     */
    private function refuseDuplicates(string $table, string $column): void
    {
        $duplicates = DB::table($table)
            ->whereNotNull($column)
            ->groupBy($column)
            ->havingRaw('count(*) > 1')
            ->selectRaw('min(id) as id')
            ->limit(10)
            ->pluck('id');

        if ($duplicates->isNotEmpty()) {
            throw new RuntimeException(
                "Can't make {$table}.{$column} unique: rows share a value. Nothing was changed. "
                ."Fix the duplicates of these {$table} ids, then migrate again: ".$duplicates->implode(', ')
            );
        }
    }
};
