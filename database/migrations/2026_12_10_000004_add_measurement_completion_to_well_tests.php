<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up():void {Schema::table('tv_test_request_wells',function(Blueprint $t){$t->dateTime('measurements_finished_at')->nullable();$t->foreignId('measurements_finished_by')->nullable()->constrained('users')->restrictOnDelete();});}
 public function down():void {Schema::table('tv_test_request_wells',function(Blueprint $t){$t->dropConstrainedForeignId('measurements_finished_by');$t->dropColumn('measurements_finished_at');});}
};
