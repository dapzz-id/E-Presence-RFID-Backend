<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Settings extends Model
{
    use HasFactory;
    
    protected $fillable = [
        'user_id',
        'service',
        'api_key',
        'connected_at',
        'attendance_method',
        'face_recognition_enabled',
        'anti_spoofing_enabled',
        'face_confidence_threshold',
        'sp_enabled',
        'sp_max_late_per_month',
        'sp_template',
        'whatsapp_notification_enabled',
    ];
    
    protected $casts = [
        'connected_at' => 'datetime',
        'face_recognition_enabled' => 'boolean',
        'anti_spoofing_enabled' => 'boolean',
        'face_confidence_threshold' => 'float',
        'sp_enabled' => 'boolean',
        'sp_max_late_per_month' => 'integer',
        'whatsapp_notification_enabled' => 'boolean',
    ];
    
    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
