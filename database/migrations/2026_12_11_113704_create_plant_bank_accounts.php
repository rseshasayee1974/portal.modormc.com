<?php
/*
Author: ragul-onemodo
Created: 2026-12-11 11:37:04 Asia/Calcutta (UTC+05:30)
*/

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const FIELDS = ['bank_name', 'bank_account_name', 'bank_account_number', 'bank_branch', 'ifsc_code'];

    public function up(): void
    {
        if (!Schema::hasTable('mm_plant_bank_accounts')) {
            Schema::create('mm_plant_bank_accounts', function (Blueprint $table) {
                $table->id();
                $table->foreignId('plant_id')->constrained('mm_plants')->cascadeOnDelete();
                $this->bankColumns($table);
                $table->boolean('is_primary')->default(false);
            });
        }
        if (Schema::hasColumn('mm_plants', 'bank_name')) {
            $source = DB::table('mm_plants')->select(['id', ...self::FIELDS])->selectRaw('1')
                ->where(function ($query) {
                    foreach (self::FIELDS as $field) {
                        $query->orWhereNotNull($field);
                    }
                })
                ->whereNotExists(fn ($query) => $query->selectRaw('1')->from('mm_plant_bank_accounts')
                    ->whereColumn('plant_id', 'mm_plants.id'));
            DB::table('mm_plant_bank_accounts')->insertUsing(['plant_id', ...self::FIELDS, 'is_primary'], $source);
            Schema::table('mm_plants', fn (Blueprint $table) => $table->dropColumn(self::FIELDS));
        }
    }

    public function down(): void
    {
        if (DB::table('mm_plant_bank_accounts')->groupBy('plant_id')->havingRaw('COUNT(*) > 1')->exists()) {
            throw new RuntimeException('Rollback requires at most one bank account per plant.');
        }
        if (!Schema::hasColumn('mm_plants', 'bank_name')) {
            Schema::table('mm_plants', fn (Blueprint $table) => $this->bankColumns($table));
        }
        DB::table('mm_plant_bank_accounts')->orderBy('id')->chunkById(500, function ($rows) {
            foreach ($rows as $row) {
                DB::table('mm_plants')->where('id', $row->plant_id)
                    ->update(\Illuminate\Support\Arr::only((array) $row, self::FIELDS));
            }
        });
        Schema::dropIfExists('mm_plant_bank_accounts');
    }

    private function bankColumns(Blueprint $table): void
    {
        $table->string('bank_name', 255)->nullable();
        $table->string('bank_account_name', 255)->nullable();
        $table->string('bank_account_number', 64)->nullable();
        $table->string('bank_branch', 255)->nullable();
        $table->string('ifsc_code', 11)->nullable();
    }
};
