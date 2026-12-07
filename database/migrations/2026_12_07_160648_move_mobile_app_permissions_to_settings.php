<?php
/*
Author: ragul-onemodo
Created: 2026-12-07 16:06:48 Asia/Calcutta (UTC+05:30)
*/

use App\Models\Menu;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration {
    public function up(): void
    {
        Menu::installMobileAppPermissionsMenu();
    }

    public function down(): void
    {
        $personnelId = Menu::where('menutype', 1)->whereRaw('LOWER(alias) = ?', ['personnel'])->value('id');
        if ($personnelId) {
            Menu::where('alias', 'mobile-app-permissions')->update(['parent_id' => $personnelId, 'ordering' => 2]);
        }
    }
};
