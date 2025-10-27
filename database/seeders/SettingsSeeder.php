<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\Settings;
use App\Models\User;

class SettingsSeeder extends Seeder
{
    /**
     * Run the database seeder.
     */
    public function run(): void
    {
        // Create default settings if none exist
        if (!Settings::exists()) {
            $adminUser = User::where('username', 'adminproject')->first();
            
            Settings::create([
                'user_id' => $adminUser ? $adminUser->id : null,
                'service' => 'face_id',
                'api_key' => null,
                'connected_at' => now(),
                'attendance_method' => 'rfid', // Default to RFID only
                'face_recognition_enabled' => true,
                'anti_spoofing_enabled' => true,
                'face_confidence_threshold' => 0.70,
                'sp_enabled' => true,
                'sp_max_late_per_month' => 3,
                'sp_template' => "Halo {nama} (NIS {nis}, Kelas {kelas}).\n\n"
                             . "Berdasarkan data presensi bulan {bulan} {tahun}, kamu sudah terlambat {jumlah_telat} kali, melebihi batas maksimal {batas_maksimal} kali.\n\n"
                             . "Pesan ini merupakan Surat Peringatan atas keterlambatan kamu. Harap lebih disiplin agar tidak dikenakan sanksi lanjutan sesuai aturan sekolah.\n\n"
                             . "Terima kasih.\n"
                             . "{sekolah}\n"
                             . "–––––––––––",
                'whatsapp_notification_enabled' => true
            ]);
        }
    }
}
