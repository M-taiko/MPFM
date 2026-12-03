<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('integrity_assessment_cache', function (Blueprint $t) {
            $t->id();
            $t->foreignId('oil_string_id')->unique()->constrained()->cascadeOnDelete();
            $t->string('status_key');
            $t->integer('score')->nullable();
            $t->unsignedInteger('failed_count')->default(0);
            $t->json('assessment');
            $t->timestamp('computed_at');
            $t->index(['status_key', 'score']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('integrity_assessment_cache');
    }
};
