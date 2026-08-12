<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('monitoring_applications', function (Blueprint $table) {
    $table->id();

    $table->string('name');
    $table->text('url');

    $table->unsignedBigInteger('opd_id')->nullable();

    $table->unsignedBigInteger('kuma_monitor_id')->nullable();

    $table->string('monitoring_method')->default('http');

    $table->unsignedInteger('retry_count')->default(3);

    $table->unsignedInteger('timeout')->default(10);

    $table->string('keyword')->nullable();

    $table->string('status')->default('UNKNOWN');

    $table->boolean('is_active')->default(true);

    $table->timestamps();

    $table->index('opd_id');
    $table->index('kuma_monitor_id');
    $table->index('status');
});
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('monitoring_applications');
    }
};
