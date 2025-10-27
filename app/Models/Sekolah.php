<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Sekolah extends Model
{
    use HasFactory;

    protected $table = 'sekolah';

    protected $fillable = [
        'nama_sekolah',
        'kepala_sekolah',
        'nama_perwakilan_tu',
        'alamat',
        'email',
        'website',
        'ikon'
    ];

    /**
     * Get users from this school
     */
    public function users()
    {
        return $this->hasMany(User::class, 'sekolah_id');
    }
}
