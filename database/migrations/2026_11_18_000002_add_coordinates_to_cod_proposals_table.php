<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('cod_proposals', function (Blueprint $table) {
            $table->decimal('latitude', 10, 7)->nullable()->after('location');
            $table->decimal('longitude', 10, 7)->nullable()->after('latitude');
            $table->decimal('proposer_latitude', 10, 7)->nullable()->after('longitude');
            $table->decimal('proposer_longitude', 10, 7)->nullable()->after('proposer_latitude');
            $table->decimal('receiver_latitude', 10, 7)->nullable()->after('proposer_longitude');
            $table->decimal('receiver_longitude', 10, 7)->nullable()->after('receiver_latitude');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('cod_proposals', function (Blueprint $table) {
            $table->dropColumn([
                'latitude',
                'longitude',
                'proposer_latitude',
                'proposer_longitude',
                'receiver_latitude',
                'receiver_longitude',
            ]);
        });
    }
};
