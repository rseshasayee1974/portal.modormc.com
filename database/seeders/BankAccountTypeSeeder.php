<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\BankAccountType;

class BankAccountTypeSeeder extends Seeder
{
    public function run(): void
    {
        foreach (['Current', 'Savings', 'Cash Credit', 'Overdraft', 'Default', 'Secondary'] as $type) {
            BankAccountType::withTrashed()->firstOrCreate(['type' => $type]);
        }
    }
}
