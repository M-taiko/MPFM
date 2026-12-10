<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['tv_test_requests', 'test_vessel_tests'] as $table) {
            Schema::table($table, function (Blueprint $t) {
                $t->unsignedBigInteger('test_vessel_id')->nullable()->change();
                $t->foreignId('equipment_package_id')->nullable()->constrained('equipment_packages')->restrictOnDelete();
                $t->dateTime('scheduled_at')->nullable();
                $t->json('package_snapshot')->nullable();
            });
        }
    }

    public function down(): void
    {
        foreach (['tv_test_requests', 'test_vessel_tests'] as $table) {
            Schema::table($table, function (Blueprint $t) {
                $t->dropConstrainedForeignId('equipment_package_id');
                $t->dropColumn(['scheduled_at', 'package_snapshot']);
            });
        }
    }
};
