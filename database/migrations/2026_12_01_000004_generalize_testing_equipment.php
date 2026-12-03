<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up():void {
  Schema::table('test_vessels',function(Blueprint $table){
   $table->string('equipment_type',40)->default('general')->index();
   $table->string('manufacturer')->nullable();
   $table->string('equipment_model')->nullable();
   $table->string('serial_number')->nullable();
  });
 }
 public function down():void {Schema::table('test_vessels',function(Blueprint $table){$table->dropIndex(['equipment_type']);$table->dropColumn(['equipment_type','manufacturer','equipment_model','serial_number']);});}
};
