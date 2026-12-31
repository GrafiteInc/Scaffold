<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('passkeys', function (Blueprint $table) {
            $table->id();
            $table->foreignId('authenticatable_id')->constrained('users')->cascadeOnDelete();
            $table->text('name');
            $table->text('credential_id');
            $table->json('data');
            $table->timestamp('last_used_at')->nullable();
            $table->timestamps();

            // Every passkey login looks this up. MySQL can only index the start of a text column.
            $table->rawIndex(
                in_array(DB::getDriverName(), ['mysql', 'mariadb'], true) ? 'credential_id(191)' : 'credential_id',
                'passkeys_credential_id_index'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('passkeys');
    }
};
