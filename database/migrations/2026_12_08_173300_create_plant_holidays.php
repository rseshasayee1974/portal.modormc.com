<?php

/*
Author: ragul-onemodo
Created: 2026-12-08 17:33:21 Asia/Calcutta (UTC+05:30)
*/

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('mm_plant_holidays', function (Blueprint $table) {
            $table->id();
            $table->foreignId('plant_id')->constrained('mm_plants')->cascadeOnDelete();
            $table->date('holiday_date');
            $table->string('name', 150);
            $table->string('category', 20);
            $table->timestamps();
            $table->unique(['plant_id', 'holiday_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mm_plant_holidays');
    }
};
