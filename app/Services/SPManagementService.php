<?php

namespace App\Services;

use App\Models\User;
use App\Models\Presence;
use App\Models\LateEntry;
use App\Models\Settings;
use App\Models\SPRecord;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;

class SPManagementService
{
    protected $whatsappService;

    public function __construct(SidobeWhatsAppService $whatsappService)
    {
        $this->whatsappService = $whatsappService;
    }

    /**
     * Check and send SP if needed after a late attendance
     *
     * @param string $nis
     * @return array
     */
    public function checkAndSendSP($nis)
    {
        try {
            // Get settings
            $settings = Settings::first();
            
            if (!$settings || !$settings->sp_enabled) {
                Log::info('SP system is disabled');
                return [
                    'success' => false,
                    'message' => 'SP system is disabled'
                ];
            }

            // Get user with relationships
            $user = User::where('nis', $nis)->with(['warga_tels', 'sekolah'])->first();
            
            if (!$user) {
                return [
                    'success' => false,
                    'message' => 'User not found'
                ];
            }

            // Count late attendance this month
            $now = Carbon::now();
            $lateCount = $this->countLateAttendanceThisMonth($nis, $now->month, $now->year);

            Log::info('Checking SP for user', [
                'nis' => $nis,
                'late_count' => $lateCount,
                'threshold' => $settings->sp_max_late_per_month
            ]);

            // Check if exceeded threshold
            if ($lateCount >= $settings->sp_max_late_per_month) {
                // Check if SP already sent this month
                $existingSP = SPRecord::where('nis', $nis)
                                     ->where('month', $now->month)
                                     ->where('year', $now->year)
                                     ->where('sent', true)
                                     ->first();

                if ($existingSP) {
                    Log::info('SP already sent this month', ['nis' => $nis]);
                    return [
                        'success' => false,
                        'message' => 'SP already sent this month'
                    ];
                }

                // Send SP
                return $this->sendSP($user, $lateCount, $settings);
            }

            return [
                'success' => false,
                'message' => 'Threshold not reached',
                'late_count' => $lateCount
            ];

        } catch (\Exception $e) {
            Log::error('Error in checkAndSendSP', [
                'nis' => $nis,
                'error' => $e->getMessage()
            ]);

            return [
                'success' => false,
                'error' => $e->getMessage()
            ];
        }
    }

    /**
     * Count late attendance for current month
     *
     * @param string $nis
     * @param int $month
     * @param int $year
     * @return int
     */
    private function countLateAttendanceThisMonth($nis, $month, $year)
    {
        // Count from late_entries table (more accurate)
        $lateFromLateEntries = LateEntry::where('nis', $nis)
                      ->whereMonth('time', $month)
                      ->whereYear('time', $year)
                      ->count();
        
        // Count from presences table (status = 'Terlambat')
        $lateFromPresences = Presence::where('nis', $nis)
                      ->where('status', 'Terlambat')
                      ->whereMonth('time_masuk', $month)
                      ->whereYear('time_masuk', $year)
                      ->count();
        
        // Return total count
        return $lateFromLateEntries + $lateFromPresences;
    }

    /**
     * Send SP to user
     *
     * @param User $user
     * @param int $lateCount
     * @param Settings $settings
     * @return array
     */
    private function sendSP($user, $lateCount, $settings)
    {
        try {
            $now = Carbon::now();
            
            // Get phone number from user's no_ortu field first, fallback to warga_tels
            $phone = $user->no_ortu ?? $user->warga_tels->no_hp ?? null;
            
            if (!$phone) {
                Log::warning('User has no phone number', ['nis' => $user->nis]);
                return [
                    'success' => false,
                    'message' => 'User has no phone number'
                ];
            }

            // Format phone number (ensure it starts with +62)
            $phone = $this->formatPhoneNumber($phone);

            // Get SP template
            $spMessage = $this->generateSPMessage($user, $lateCount, $settings);

            // Create SP record
            $spRecord = SPRecord::create([
                'nis' => $user->nis,
                'late_count' => $lateCount,
                'month' => $now->month,
                'year' => $now->year,
                'sp_message' => $spMessage,
                'phone' => $phone,
                'sent' => false
            ]);

            // Send via WhatsApp if enabled
            if ($settings->whatsapp_notification_enabled) {
                $result = $this->whatsappService->sendMessage($phone, $spMessage);

                if ($result['success']) {
                    $spRecord->update([
                        'sent' => true,
                        'sent_at' => now()
                    ]);

                    Log::info('SP sent successfully', [
                        'nis' => $user->nis,
                        'phone' => $phone,
                        'late_count' => $lateCount
                    ]);

                    return [
                        'success' => true,
                        'message' => 'SP sent successfully',
                        'sp_record' => $spRecord
                    ];
                } else {
                    Log::error('Failed to send SP via WhatsApp', [
                        'nis' => $user->nis,
                        'error' => $result['error'] ?? 'Unknown error'
                    ]);

                    return [
                        'success' => false,
                        'message' => 'Failed to send SP',
                        'error' => $result['error'] ?? 'Unknown error'
                    ];
                }
            }

            // If WhatsApp disabled, just create record
            $spRecord->update([
                'sent' => true,
                'sent_at' => now()
            ]);

            return [
                'success' => true,
                'message' => 'SP recorded (WhatsApp disabled)',
                'sp_record' => $spRecord
            ];

        } catch (\Exception $e) {
            Log::error('Error sending SP', [
                'nis' => $user->nis,
                'error' => $e->getMessage()
            ]);

            return [
                'success' => false,
                'error' => $e->getMessage()
            ];
        }
    }

    /**
     * Generate SP message from template
     *
     * @param User $user
     * @param int $lateCount
     * @param Settings $settings
     * @return string
     */
    private function generateSPMessage($user, $lateCount, $settings)
    {
        $name = $user->warga_tels->name ?? $user->username;
        $nis = $user->nis;
        $kelas = $user->warga_tels->kelas ?? 'Belum Terdaftar';
        $month = Carbon::now()->format('F'); // October (tanpa tahun)
        $sekolahName = $user->sekolah->nama_sekolah ?? 'Sekolah';
        $maxAllowed = $settings->sp_max_late_per_month ?? 3;

        // Use custom template if available
        $year = Carbon::now()->year;
        
        if ($settings->sp_template) {
            $template = $settings->sp_template;
            
            // Replace placeholders
            $template = str_replace('{nama}', $name, $template);
            $template = str_replace('{nis}', $nis, $template);
            $template = str_replace('{kelas}', $kelas, $template);
            $template = str_replace('{jumlah_telat}', $lateCount, $template);
            $template = str_replace('{batas_maksimal}', $maxAllowed, $template);
            $template = str_replace('{bulan}', $month, $template);
            $template = str_replace('{tahun}', $year, $template);
            $template = str_replace('{sekolah}', $sekolahName, $template);
            
            return $template;
        }

        // Default template
        return "Halo {$name} (NIS {$nis}, Kelas {$kelas}).\n\n"
             . "Berdasarkan data presensi bulan {$month} {$year}, kamu sudah terlambat {$lateCount} kali, melebihi batas maksimal {$maxAllowed} kali.\n\n"
             . "Pesan ini merupakan Surat Peringatan atas keterlambatan kamu. Harap lebih disiplin agar tidak dikenakan sanksi lanjutan sesuai aturan sekolah.\n\n"
             . "Terima kasih.\n"
             . "{$sekolahName}\n"
             . "–––––––––––";
    }

    /**
     * Format phone number to international format
     *
     * @param string $phone
     * @return string
     */
    private function formatPhoneNumber($phone)
    {
        // Remove spaces, dashes, etc
        $phone = preg_replace('/[^0-9+]/', '', $phone);

        // If starts with 0, replace with +62
        if (substr($phone, 0, 1) === '0') {
            $phone = '+62' . substr($phone, 1);
        }

        // If doesn't start with +, add +62
        if (substr($phone, 0, 1) !== '+') {
            $phone = '+62' . $phone;
        }

        return $phone;
    }

    /**
     * Get SP history for a user
     *
     * @param string $nis
     * @return \Illuminate\Database\Eloquent\Collection
     */
    public function getSPHistory($nis)
    {
        return SPRecord::where('nis', $nis)
                      ->orderBy('created_at', 'desc')
                      ->get();
    }

    /**
     * Get late count statistics for current month
     *
     * @param string $nis
     * @return array
     */
    public function getLateStatistics($nis)
    {
        $now = Carbon::now();
        $settings = Settings::first();
        
        $lateCount = $this->countLateAttendanceThisMonth($nis, $now->month, $now->year);
        $maxAllowed = $settings->sp_max_late_per_month ?? 3;
        $remaining = max(0, $maxAllowed - $lateCount);

        return [
            'late_count' => $lateCount,
            'max_allowed' => $maxAllowed,
            'remaining' => $remaining,
            'sp_triggered' => $lateCount >= $maxAllowed,
            'month' => $now->format('F Y')
        ];
    }
}
