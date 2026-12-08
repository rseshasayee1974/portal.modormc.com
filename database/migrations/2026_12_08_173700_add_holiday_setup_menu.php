<?php

/*
Author: ragul-onemodo
Created: 2026-12-08 17:37:43 Asia/Calcutta (UTC+05:30)
*/

use App\Models\Menu;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        Menu::installHolidaySetupMenu();
    }

    public function down(): void
    {
        DB::transaction(function () {
            $holiday = Menu::where('alias', 'holiday-setup')->where('link', 'membership/holidays')->first();
            if (!$holiday) return;
            Menu::where('parent_id', $holiday->parent_id)->where('menutype', 2)
                ->where('ordering', '>', $holiday->ordering)->decrement('ordering');
            $holiday->forceDelete();
        });
    }
};
