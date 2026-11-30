<?php

/*
Author: ragul-onemodo
Created: 2026-11-30 07:45:36 Asia/Calcutta (UTC+05:30)
*/

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('mm_qc_specimen_events')) {
            return;
        }

        // Append-only custody / lifecycle trail for each specimen.
        Schema::create('mm_qc_specimen_events', function (Blueprint $table) {
            $table->engine('InnoDB');
            $table->id();
            $table->foreignId('specimen_id')->constrained('mm_qc_test_specimens')->cascadeOnDelete();
            // cast, demoulded, to_curing, dispatched, received, tested, damaged, discarded
            $table->string('event', 20);
            $table->dateTime('event_at');
            $table->string('location', 150)->nullable();
            $table->string('condition', 50)->nullable();
            $table->foreignId('performed_by')->nullable()->constrained('mm_users')->nullOnDelete();
            $table->text('remarks')->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index(['specimen_id', 'event_at'], 'qc_spec_event_specimen_time_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mm_qc_specimen_events');
    }
};
