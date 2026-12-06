<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cod_proposals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained('products')->onDelete('cascade');
            $table->foreignId('proposer_id')->constrained('users')->onDelete('cascade');
            $table->foreignId('receiver_id')->constrained('users')->onDelete('cascade');
            $table->decimal('price', 12, 2);
            $table->string('meeting_date', 100);
            $table->string('meeting_time', 100);
            $table->string('location', 255);
            $table->text('note')->nullable();
            $table->string('status', 20)->default('pending');
            $table->timestamps();

            $table->index(['product_id', 'status']);
            $table->index(['proposer_id', 'receiver_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cod_proposals');
    }
};
