<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class SPRecord extends Model
{
    use HasFactory;

    protected $table = 'sp_records';

    protected $fillable = [
        'nis',
        'late_count',
        'month',
        'year',
        'sp_message',
        'sent',
        'sent_at',
        'phone'
    ];

    protected $casts = [
        'sent' => 'boolean',
        'sent_at' => 'datetime'
    ];

    /**
     * Get user for this SP record
     */
    public function user()
    {
        return $this->belongsTo(User::class, 'nis', 'nis');
    }
}
