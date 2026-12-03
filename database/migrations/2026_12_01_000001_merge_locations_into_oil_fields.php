<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('oil_fields', function (Blueprint $table) {
            $table->string('environment', 20)->nullable()->index();
            $table->decimal('latitude', 9, 6)->nullable();
            $table->decimal('longitude', 9, 6)->nullable();
            $table->decimal('water_depth_m', 7, 1)->nullable();
        });

        // Keep the legacy records and foreign keys as an archive; never replace asset IDs.
        DB::transaction(function () {
            foreach (DB::table('locations')->whereNull('deleted_at')->orderBy('id')->get() as $location) {
                $fields = DB::table('oil_fields')->where('location_id', $location->id)->whereNull('deleted_at')->get();
                if ($fields->isEmpty()) {
                    $code = $location->code;
                    for ($i = 2; DB::table('oil_fields')->where('code', $code)->exists(); $i++) {
                        $code = $location->code.'-'.$i;
                    }
                    DB::table('oil_fields')->insert([
                        'name' => $location->name, 'code' => $code, 'location_id' => $location->id,
                        'status' => $location->status, 'created_at' => now(), 'updated_at' => now(),
                    ]);
                    $fields = DB::table('oil_fields')->where('location_id', $location->id)->whereNull('deleted_at')->get();
                }
                foreach ($fields as $field) {
                    DB::table('oil_fields')->where('id', $field->id)->update([
                        'environment' => $location->environment,
                        'latitude' => $location->latitude, 'longitude' => $location->longitude,
                        'water_depth_m' => $location->water_depth_m,
                        'location' => $field->location ?: $location->name,
                        'description' => $field->description ?: $location->description,
                    ]);
                }
                // Only infer a vessel's field when the location has exactly one field.
                if ($fields->count() === 1) {
                    DB::table('test_vessels')->where('location_id', $location->id)->whereNull('oil_field_id')
                        ->update(['oil_field_id' => $fields->first()->id]);
                }
            }
        });
    }

    public function down(): void
    {
        // Converted fields remain so a rollback cannot discard their wells or vessel links.
        Schema::table('oil_fields', function (Blueprint $table) {
            $table->dropIndex(['environment']);
            $table->dropColumn(['environment', 'latitude', 'longitude', 'water_depth_m']);
        });
    }
};
