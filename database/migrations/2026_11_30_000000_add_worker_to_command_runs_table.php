<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('command_runs', function (Blueprint $table) {
            // "hostname releases/<id>" of the worker that ran it, to spot stale workers
            // still running an old release after a zero-downtime deploy.
            $table->string('worker')->nullable()->after('queue_job_id');
        });
    }

    public function down(): void
    {
        Schema::table('command_runs', function (Blueprint $table) {
            $table->dropColumn('worker');
        });
    }
};
