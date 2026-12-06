<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cod_proposals', function (Blueprint $table) {
            $table->timestamp('proposer_confirmed_at')->nullable();
            $table->timestamp('receiver_confirmed_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('cod_proposals', function (Blueprint $table) {
            $table->dropColumn([
                'proposer_confirmed_at',
                'receiver_confirmed_at',
            ]);
        });
    }
};
