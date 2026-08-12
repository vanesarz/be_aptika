<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MonitoringApplication extends Model
{
    protected $fillable = [
        'name',
        'url',
        'opd_id',
        'kuma_monitor_id',
        'monitoring_method',
        'retry_count',
        'timeout',
        'keyword',
        'status',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];
}