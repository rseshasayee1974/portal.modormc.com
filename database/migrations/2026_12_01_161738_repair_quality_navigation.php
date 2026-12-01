<?php

/*
Author: ragul-onemodo
Created: 2026-12-01 16:17:38 Asia/Calcutta (UTC+05:30)
*/

use App\Services\QC\InstallHardenedQcAccess;
use Database\Seeders\MenuSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function () {
            $menus = MenuSeeder::QUALITY_MENUS;
            $root = array_shift($menus);
            unset($root['id']);
            $parent = InstallHardenedQcAccess::qualityParentQuery()->lockForUpdate()->first();
            $table = DB::table('mm_menus');
            $timestamps = ['created_at' => now(), 'updated_at' => now()];
            if ($parent) {
                $parentId = $parent->id;
                (clone $table)->where('id', $parentId)->update([
                    'published' => 1, 'deleted_at' => null, 'updated_at' => now(),
                ]);
            } else {
                $parentId = $table->insertGetId($root + $timestamps);
            }

            foreach ($menus as $menu) {
                unset($menu['id']);
                $menu['parent_id'] = $parentId;
                $existing = (clone $table)->where('menutype', 2)
                    ->where(fn ($query) => $query->where('alias', $menu['alias'])
                        ->orWhere('link', $menu['link']))
                    ->orderByRaw('CASE WHEN deleted_at IS NULL THEN 0 ELSE 1 END')->orderBy('id')->first();
                if ($existing) {
                    (clone $table)->where('id', $existing->id)->update(['parent_id' => $parentId, 'updated_at' => now()]);
                } else {
                    $table->insert($menu + $timestamps);
                }
            }
            InstallHardenedQcAccess::installMenus();
        });
    }

    public function down(): void
    {
        // These navigation rows may have existed before the repair.
    }
};
