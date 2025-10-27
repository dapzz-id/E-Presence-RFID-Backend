<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class SidobeWhatsAppService
{
    protected $apiUrl;
    protected $apiKey;

    public function __construct()
    {
        $this->apiUrl = 'https://api.sidobe.com/wa/v1/send-message';
        $this->apiKey = 'mQVZkuLNLVEuIjAywoWqdTyajMusfXRPEMzrDRhhcnsWyCjOzw';
    }

    /**
     * Send WhatsApp message via Sidobe API
     *
     * @param string $phone Phone number with country code (e.g. +6281295520921)
     * @param string $message Message content
     * @return array Response from API
     */
    public function sendMessage($phone, $message)
    {
        try {
            Log::info('Sending WhatsApp message via Sidobe', [
                'phone' => $phone,
                'api_url' => $this->apiUrl
            ]);

            $response = Http::withHeaders([
                'X-Secret-Key' => 'mQVZkuLNLVEuIjAywoWqdTyajMusfXRPEMzrDRhhcnsWyCjOzw',
                'Content-Type' => 'application/json'
            ])->post($this->apiUrl, [
                'phone' => $phone,
                'message' => $message
            ]);

            if ($response->successful()) {
                Log::info('WhatsApp message sent successfully', [
                    'phone' => $phone,
                    'response' => $response->json()
                ]);

                return [
                    'success' => true,
                    'data' => $response->json()
                ];
            } else {
                Log::error('Failed to send WhatsApp message', [
                    'phone' => $phone,
                    'status' => $response->status(),
                    'response' => $response->body()
                ]);

                return [
                    'success' => false,
                    'error' => 'Failed to send message',
                    'status' => $response->status(),
                    'details' => $response->body()
                ];
            }
        } catch (\Exception $e) {
            Log::error('Exception when sending WhatsApp message', [
                'phone' => $phone,
                'error' => $e->getMessage()
            ]);

            return [
                'success' => false,
                'error' => $e->getMessage()
            ];
        }
    }

    /**
     * Send late attendance warning (SP) via WhatsApp
     *
     * @param array $userData User data (name, nis, phone)
     * @param int $lateCount Number of times late this month
     * @param string $spTemplate SP message template
     * @return array
     */
    public function sendSPNotification($userData, $lateCount, $spTemplate = null)
    {
        $phone = $userData['phone'] ?? null;
        
        if (!$phone) {
            return [
                'success' => false,
                'error' => 'Phone number not provided'
            ];
        }

        // Default SP template if not provided
        if (!$spTemplate) {
            $spTemplate = $this->getDefaultSPTemplate($userData, $lateCount);
        }

        return $this->sendMessage($phone, $spTemplate);
    }

    /**
     * Get default SP template
     *
     * @param array $userData
     * @param int $lateCount
     * @return string
     */
    private function getDefaultSPTemplate($userData, $lateCount)
    {
        $name = $userData['name'] ?? 'Siswa';
        $nis = $userData['nis'] ?? '-';
        $month = date('F Y');

        return "🔔 *SURAT PERINGATAN KETERLAMBATAN* 🔔\n\n"
             . "Yth. *{$name}*\n"
             . "NIS: {$nis}\n\n"
             . "Dengan ini kami memberitahukan bahwa Anda telah melakukan keterlambatan sebanyak *{$lateCount} kali* pada bulan {$month}.\n\n"
             . "Mohon untuk lebih memperhatikan kedisiplinan waktu agar tidak terjadi keterlambatan lebih lanjut.\n\n"
             . "Terima kasih atas perhatiannya.\n\n"
             . "Hormat kami,\n"
             . "Manajemen Sekolah";
    }

    /**
     * Send attendance notification
     *
     * @param array $userData
     * @param string $type 'check_in' or 'check_out'
     * @param string $time
     * @param string $status
     * @return array
     */
    public function sendAttendanceNotification($userData, $type, $time, $status = 'Hadir')
    {
        $phone = $userData['phone'] ?? null;
        
        if (!$phone) {
            return [
                'success' => false,
                'error' => 'Phone number not provided'
            ];
        }

        $name = $userData['name'] ?? 'Siswa';
        $nis = $userData['nis'] ?? '-';
        $date = date('d F Y');

        if ($type === 'check_in') {
            $message = "✅ *ABSENSI MASUK*\n\n"
                     . "Nama: *{$name}*\n"
                     . "NIS: {$nis}\n"
                     . "Tanggal: {$date}\n"
                     . "Waktu Masuk: {$time}\n"
                     . "Status: {$status}\n\n"
                     . "Terima kasih telah melakukan absensi.";
        } else {
            $message = "👋 *ABSENSI KELUAR*\n\n"
                     . "Nama: *{$name}*\n"
                     . "NIS: {$nis}\n"
                     . "Tanggal: {$date}\n"
                     . "Waktu Keluar: {$time}\n\n"
                     . "Semoga hari Anda menyenangkan!";
        }

        return $this->sendMessage($phone, $message);
    }
}
