<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\WargaTels;
use App\Models\User;
use App\Models\LateEntry;
use Illuminate\Support\Str;
use Carbon\Carbon;

class KadaviSPSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $nis = '232410012';
        $phone = '085777107210';

        // Ensure warga_tels exists
        $warga = WargaTels::firstOrCreate(
            ['nis' => $nis],
            [
                'name' => 'KADAVI RADITYA ALVINO',
                'kelas' => 'XI RPL 2',
                'alamat' => 'Tridaya Sakti, Taman Puri Cendana, Grand Mawar, Blok A4 no 10',
                'foto_profile' => 'Kadavi Raditya Alvino.jpg'
            ]
        );

        // Ensure user exists
        $user = User::firstOrCreate(
            ['nis' => $nis],
            [
                'username' => 'kadaviradityaa',
                'email' => 'kadaviradityaa@gmail.com',
                'password' => bcrypt('kadavi007'),
                'rfid_id' => '0262144736'
            ]
        );

        // Update parent's phone on user (no_ortu) so SP service will use it
        $user->no_ortu = $phone;
        $user->save();

        // Create two late entries (Presensi Masuk) in the past month to trigger SP threshold
        // Use unique tokens and times set a few days ago
        $times = [
            Carbon::now()->subDays(3)->setTime(8, 30),
            Carbon::now()->subDays(2)->setTime(8, 45),
            // Two additional entries for last week so SP threshold can be tested
            Carbon::now()->subDays(7)->setTime(8, 35),
            Carbon::now()->subDays(6)->setTime(8, 50)
        ];

        foreach ($times as $time) {
            LateEntry::create([
                'nis' => $nis,
                'rfid_id' => null,
                'face_id' => $user->id,
                'time' => $time,
                'type' => 'Presensi Masuk',
                'method' => 'face_id',
                'token' => Str::random(32)
            ]);
        }

        $this->command->info("Kadavi seeder: user (NIS $nis) updated with parent phone $phone and 2 late entries added.");
    }
}
