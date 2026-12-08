<?php

namespace App\Models;
use App\Traits\TracksModelChanges;

use Illuminate\Database\Eloquent\SoftDeletes;

use Illuminate\Database\Eloquent\Model;

class Menu extends Model
{
    use SoftDeletes, TracksModelChanges;
	protected $table = 'mm_menus';
    protected $fillable = [
        'menutype',
        'title',
        'alias',
        'link',
        'icon',
        'published',
        'parent_id',
        'level',
        'ordering',
        'permission_name',
        'entity_id',
        'deleted_by',
    ];

    protected $casts = [
        'published' => 'boolean',
    ];

    public static function installMobileAppPermissionsMenu(): void
    {
        $settingsId = static::where('menutype', 1)->whereRaw('LOWER(alias) = ?', ['setting'])->value('id');
        if (!$settingsId) return;

        static::updateOrCreate(['alias' => 'mobile-app-permissions'], [
            'menutype' => 2, 'title' => 'Mobile App Permissions', 'link' => 'membership/mobile-app-permissions',
            'icon' => 'DevicePhoneMobileIcon', 'published' => true, 'parent_id' => $settingsId,
            'level' => 1, 'ordering' => 12, 'permission_name' => 'MOBILE_MODULE_PERMISSION.VIEW',
        ]);
    }

    public static function installHolidaySetupMenu(): void
    {
        \Illuminate\Support\Facades\DB::transaction(function () {
            $attendance = static::where('menutype', 2)->where('link', 'membership/attendances')->lockForUpdate()->first();
            if (!$attendance) return;

            $siblings = static::where('parent_id', $attendance->parent_id)->where('menutype', 2);
            if ((clone $siblings)->where('link', 'membership/holidays')->exists()) return;

            $position = $attendance->ordering + 1;
            $siblings->where('ordering', '>=', $position)->increment('ordering');
            static::create([
                'menutype' => 2, 'title' => 'Holiday Setup', 'alias' => 'holiday-setup',
                'link' => 'membership/holidays', 'icon' => 'CalendarDaysIcon', 'published' => true,
                'parent_id' => $attendance->parent_id, 'level' => $attendance->level,
                'ordering' => $position, 'permission_name' => 'HOLIDAY.VIEW',
            ]);
        });
    }

    public function children()
    {
        return $this->hasMany(Menu::class, 'parent_id')->orderBy('ordering');
    }

    public function parent()
    {
        return $this->belongsTo(Menu::class, 'parent_id');
    }
}