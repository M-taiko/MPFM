<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tv_test_readings', function (Blueprint $t) {
            $t->boolean('excluded')->default(false);
            $t->text('quality_reason')->nullable();
            $t->foreignId('quality_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $t->timestamp('quality_updated_at')->nullable();
        });
        Schema::create('well_test_comparison_snapshots', function (Blueprint $t) {
            $t->id();
            $t->foreignId('tv_test_request_well_id')->constrained()->restrictOnDelete();
            $t->foreignId('user_id')->constrained()->restrictOnDelete();
            $t->json('snapshot');
            $t->string('sha256', 64);
            $t->timestamps();
        });
        Schema::table('tasks', fn (Blueprint $t) => $t->unsignedBigInteger('monthly_plan_id')->nullable()->change());
    }

    public function down(): void
    {
        Schema::dropIfExists('well_test_comparison_snapshots');
        Schema::table('tv_test_readings', function (Blueprint $t) {
            $t->dropForeign(['quality_user_id']);
            $t->dropColumn(['excluded', 'quality_reason', 'quality_user_id', 'quality_updated_at']);
        });
    }
};
