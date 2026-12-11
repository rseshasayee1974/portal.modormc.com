<?php
/*
Author: ragul-onemodo
Created: 2026-12-11 11:37:04 Asia/Calcutta (UTC+05:30)
*/

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PlantBankAccount extends Model
{
    protected $table = 'mm_plant_bank_accounts';
    public $timestamps = false;
    protected $fillable = ['account_type', 'bank_name', 'bank_account_name', 'bank_account_number', 'bank_branch', 'ifsc_code', 'is_primary'];
    protected $casts = ['is_primary' => 'boolean'];
}
