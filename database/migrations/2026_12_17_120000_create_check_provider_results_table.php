<?php

// | KB @CerberRus00 - Nexus Invest Team
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('check_provider_results', function (Blueprint $table) {
            $table->id();
            $table->foreignId('check_id')->constrained()->cascadeOnDelete();
            $table->string('provider', 32);
            $table->string('status', 32)->default('pending');
            $table->string('verdict', 16)->nullable();
            $table->unsignedSmallInteger('risk_score')->nullable();
            $table->string('risk_level', 16)->nullable();
            $table->json('payload')->nullable();
            $table->json('aggregation')->nullable();
            $table->text('error')->nullable();
            $table->timestamp('checked_at')->nullable();
            $table->timestamps();

            $table->unique(['check_id', 'provider']);
            $table->index(['provider', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('check_provider_results');
    }
};
