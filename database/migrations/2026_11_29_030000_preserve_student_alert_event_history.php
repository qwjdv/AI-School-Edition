<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('student_alert_events', function (Blueprint $table) {
            if (DB::connection()->getDriverName() === 'sqlite') {
                $table->dropForeign(['alert_id']);
            } else {
                $table->dropForeign('student_alert_events_alert_id_foreign');
            }

            $table->foreign('alert_id', 'student_alert_events_alert_restrict_fk')
                ->references('id')
                ->on('student_alerts')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('student_alert_events', function (Blueprint $table) {
            if (DB::connection()->getDriverName() === 'sqlite') {
                $table->dropForeign(['alert_id']);
            } else {
                $table->dropForeign('student_alert_events_alert_restrict_fk');
            }

            $table->foreign('alert_id')
                ->references('id')
                ->on('student_alerts')
                ->cascadeOnDelete();
        });
    }
};
