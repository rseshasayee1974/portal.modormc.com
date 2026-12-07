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

    public function children()
    {
        return $this->hasMany(Menu::class, 'parent_id')->orderBy('ordering');
    }

    public function parent()
    {
        return $this->belongsTo(Menu::class, 'parent_id');
    }
}
