<?php
/*
Author: ragul-onemodo
Created: 2026-12-01 20:01:55 Asia/Calcutta (UTC+05:30)
*/

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const ORIGINAL = 'mm_products_plant_id_title_unique';
    private const ACTIVE = 'mm_products_active_title_unique';

    public function up(): void
    {
        if (!Schema::hasColumn('mm_products', 'active_unique')) {
            Schema::table('mm_products', function (Blueprint $table) {
                $column = $table->unsignedTinyInteger('active_unique')->nullable();
                $expression = 'CASE WHEN deleted_at IS NULL THEN 1 ELSE NULL END';
                if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
                    $column->storedAs($expression);
                } else {
                    $column->virtualAs($expression);
                }
            });
        }
        if (!Schema::hasIndex('mm_products', self::ACTIVE)) {
            Schema::table('mm_products', fn (Blueprint $table) => $table->unique(['plant_id', 'title', 'active_unique'], self::ACTIVE));
        }
        if (Schema::hasIndex('mm_products', self::ORIGINAL)) {
            Schema::table('mm_products', fn (Blueprint $table) => $table->dropUnique(self::ORIGINAL));
        }
    }

    public function down(): void
    {
        if (!Schema::hasIndex('mm_products', self::ORIGINAL)) {
            Schema::table('mm_products', fn (Blueprint $table) => $table->unique(['plant_id', 'title'], self::ORIGINAL));
        }
        if (Schema::hasIndex('mm_products', self::ACTIVE)) {
            Schema::table('mm_products', fn (Blueprint $table) => $table->dropUnique(self::ACTIVE));
        }
        if (Schema::hasColumn('mm_products', 'active_unique')) {
            Schema::table('mm_products', fn (Blueprint $table) => $table->dropColumn('active_unique'));
        }
    }
};
