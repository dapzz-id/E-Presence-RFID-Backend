<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\User;
use App\Models\Presence;
use App\Models\FaceRegistration;
use App\Models\Settings;
use App\Models\LateEntry;
use App\Models\Hari;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Auth;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use App\Services\SPManagementService;

class FaceIdController extends Controller
{
    public function authenticate(Request $request)
    {
        try {
            $request->validate([
                'nis' => 'required|string',
                'mode' => 'required|in:masuk,keluar',
                'auto_login' => 'boolean'
            ]);

            // Check if Face ID is enabled in settings
            $settings = Settings::first();
            if (!$settings || !$settings->face_recognition_enabled) {
                return response()->json([
                    'success' => false,
                    'message' => 'Face ID tidak diaktifkan dalam sistem'
                ], 403);
            }

            // Find user by NIS
            $user = User::where('nis', $request->nis)->first();
            
            if (!$user) {
                return response()->json([
                    'success' => false,
                    'message' => 'User tidak ditemukan'
                ], 404);
            }

            // Check if user has Face ID registered
            $faceRegistration = FaceRegistration::where('user_id', $user->id)
                                                ->where('status', 'approved')
                                                ->first();
            
            if (!$faceRegistration) {
                return response()->json([
                    'success' => false,
                    'message' => 'Face ID belum terdaftar untuk user ini'
                ], 403);
            }

            // Process attendance based on mode
            $mode = $request->mode; // 'masuk' or 'keluar'
            $attendanceResult = $this->processAttendanceWithMode($user, $mode);
            
            return response()->json([
                'success' => $attendanceResult['success'],
                'message' => $attendanceResult['message'],
                'attendance_type' => $attendanceResult['attendance_type'] ?? null,
                'redirect_url' => $attendanceResult['redirect_url'] ?? null,
                'show_qr' => $attendanceResult['show_qr'] ?? false,
                'qr_duration' => 10, // 10 seconds
                'user' => [
                    'id' => $user->id,
                    'name' => $user->warga_tels->name ?? $user->username,
                    'nis' => $user->nis
                ]
            ]);

        } catch (\Exception $e) {
            Log::error('Face ID authentication error', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            
            return response()->json([
                'success' => false,
                'message' => 'Terjadi kesalahan sistem: ' . $e->getMessage()
            ], 500);
        }
    }

    public function register(Request $request)
    {
        try {
            $request->validate([
                'face_images' => 'required|array|min:1|max:3',
                'face_images.*' => 'required|string',
                'user_id' => 'nullable|exists:users,id'
            ]);

            $userId = $request->user_id ?? Auth::id();
            
            if (!$userId) {
                return response()->json([
                    'success' => false,
                    'message' => 'User tidak terautentikasi'
                ], 401);
            }

            $user = User::find($userId);
            if (!$user) {
                return response()->json([
                    'success' => false,
                    'message' => 'User tidak ditemukan'
                ], 404);
            }

            // Check if user already has registration
            $existingRegistration = FaceRegistration::where('user_id', $userId)->first();
            if ($existingRegistration) {
                // Delete existing registration to allow re-registration
                $existingRegistration->delete();
            }

            $faceImages = $request->face_images;
            
            // Ensure we have at least 1 image, pad to 3 if needed
            while (count($faceImages) < 3) {
                $faceImages[] = $faceImages[count($faceImages) - 1];
            }

            // Create face registration - auto approved for E-Presence
            $registration = FaceRegistration::create([
                'user_id' => $userId,
                'face_data' => $faceImages[0] ?? null,
                'face_data_2' => $faceImages[1] ?? null,
                'face_data_3' => $faceImages[2] ?? null,
                'status' => 'approved', // Auto approve in E-Presence
                'approved_by' => Auth::id(),
                'approved_at' => now(),
                'anti_spoofing_score' => 0.85, // Simulated score
                'confidence_score' => 0.90, // Simulated score
                'notes' => 'Auto-approved Face ID registration for E-Presence system'
            ]);

            Log::info('Face ID registration successful', [
                'user_id' => $userId,
                'registration_id' => $registration->id,
                'images_count' => count($faceImages)
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Registrasi Face ID berhasil! Anda dapat menggunakan Face ID untuk absensi.',
                'registration' => [
                    'id' => $registration->id,
                    'status' => $registration->status,
                    'approved_at' => $registration->approved_at,
                    'images_count' => count(array_filter([$registration->face_data, $registration->face_data_2, $registration->face_data_3]))
                ]
            ]);

        } catch (\Exception $e) {
            Log::error('Face ID registration error', [
                'user_id' => $request->user_id ?? Auth::id(),
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Terjadi kesalahan sistem: ' . $e->getMessage()
            ], 500);
        }
    }

    public function checkRegistration(Request $request)
    {
        try {
            $userId = Auth::id();
            
            if (!$userId) {
                return response()->json([
                    'has_registration' => false,
                    'status' => 'not_authenticated'
                ]);
            }

            $registration = FaceRegistration::where('user_id', $userId)->first();

            if (!$registration) {
                return response()->json([
                    'has_registration' => false,
                    'status' => 'no_registration'
                ]);
            }

            return response()->json([
                'has_registration' => true,
                'status' => $registration->status,
                'approved_at' => $registration->approved_at,
                'images_count' => count(array_filter([$registration->face_data, $registration->face_data_2, $registration->face_data_3]))
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'has_registration' => false,
                'status' => 'error',
                'message' => $e->getMessage()
            ]);
        }
    }

    public function attendance(Request $request)
    {
        try {
            $request->validate([
                'face_data' => 'required|string',
                'location' => 'nullable|string',
                'latitude' => 'nullable|numeric',
                'longitude' => 'nullable|numeric'
            ]);

            // Check if user is authenticated
            if (!Auth::check()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Pengguna belum terautentikasi'
                ], 401);
            }

            $user = Auth::user();
            
            // Check user's face registration
            $userRegistration = FaceRegistration::where('user_id', $user->id)
                                              ->where('status', 'approved')
                                              ->first();
            
            if (!$userRegistration) {
                return response()->json([
                    'success' => false,
                    'message' => 'Anda belum terdaftar Face ID atau belum disetujui'
                ], 403);
            }

            // Simulate face recognition (in real implementation, use proper face recognition)
            $recognitionResult = $this->simulateUserFaceRecognition($request->face_data, $userRegistration);
            
            if (!$recognitionResult['success']) {
                return response()->json([
                    'success' => false,
                    'message' => $recognitionResult['message'],
                    'confidence' => $recognitionResult['confidence'] ?? 0
                ], 401);
            }

            // Process attendance
            $attendanceResult = $this->processAttendance($user, $request);
            
            return response()->json([
                'success' => true,
                'message' => $attendanceResult['message'],
                'type' => $attendanceResult['type'],
                'time' => now()->format('H:i'),
                'date' => now()->format('d/m/Y'),
                'confidence' => $recognitionResult['confidence'],
                'attendance' => $attendanceResult['attendance'] ?? null
            ]);

        } catch (\Exception $e) {
            Log::error('Face ID attendance error', [
                'user_id' => Auth::id(),
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Terjadi kesalahan sistem'
            ], 500);
        }
    }

    private function simulateFaceRecognition($faceData, $registrations)
    {
        // In a real implementation, this would use actual face recognition algorithms
        // For demo purposes, we'll simulate matching based on some criteria
        
        foreach ($registrations as $registration) {
            $user = User::find($registration->user_id);
            if ($user) {
                // Simulate 85% chance of successful recognition for registered users
                if (rand(1, 100) <= 85) {
                    return $user;
                }
            }
        }
        
        return null;
    }

    private function simulateUserFaceRecognition($faceData, $userRegistration)
    {
        // Simulate face recognition for specific user
        // In real implementation, compare face_data with registered faces
        
        $confidence = rand(70, 95) / 100; // Random confidence between 0.7-0.95
        
        if ($confidence >= 0.7) {
            return [
                'success' => true,
                'confidence' => $confidence,
                'message' => 'Wajah berhasil dikenali'
            ];
        } else {
            return [
                'success' => false,
                'confidence' => $confidence,
                'message' => 'Wajah tidak dikenali dengan cukup yakin'
            ];
        }
    }

    private function processAttendanceWithMode($user, $mode)
    {
        $now = Carbon::now();
        $today = $now->format('Y-m-d');
        $currentTime = $now->format('H:i:s');
        $nis = $user->nis;

        // Get hari info
        $hariData = Hari::where('bulan', $now->month)
                        ->where('tahun', $now->year)
                        ->first();
        
        $isHariProduktif = false;
        if ($hariData) {
            $isHariProduktif = $hariData->isHariProduktif($today);
            $isHariNonProduktif = $hariData->isHariTambahan($today);
        } else {
            // Default: weekday = produktif
            $isHariProduktif = $now->isWeekday();
            $isHariNonProduktif = !$isHariProduktif;
        }

        $statusHari = $isHariProduktif ? 'Hari Produktif' : 'Hari Non-Produktif';

        // Get time limits from env
        $batasTerlambatJam = env('BATAS_TERLAMBAT_JAM', 7);
        $batasTerlambatMenit = env('BATAS_TERLAMBAT_MENIT', 0);
        $jamPulangRealJam = env('JAM_PULANG_REAL_JAM', 15);
        $jamPulangRealMenit = env('JAM_PULANG_REAL_MENIT', 30);
        $jamPulangMaxJam = env('JAM_PULANG_MAX_JAM', 16);
        $jamPulangMaxMenit = env('JAM_PULANG_MAX_MENIT', 30);

        $waktuBatasTerlambat = Carbon::createFromTime($batasTerlambatJam, $batasTerlambatMenit);
        $waktuPulangReal = Carbon::createFromTime($jamPulangRealJam, $jamPulangRealMenit);
        $waktuPulangMax = Carbon::createFromTime($jamPulangMaxJam, $jamPulangMaxMenit);

        // Check existing presence
        $existingPresence = Presence::where('nis', $nis)
                                    ->whereDate('time_masuk', $today)
                                    ->first();

        if ($mode === 'masuk') {
            return $this->handleAbsenMasuk($user, $now, $existingPresence, $isHariProduktif, $statusHari, $waktuBatasTerlambat);
        } else {
            return $this->handleAbsenKeluar($user, $now, $existingPresence, $isHariProduktif, $statusHari, $waktuPulangReal, $waktuPulangMax);
        }
    }

    private function handleAbsenMasuk($user, $now, $existingPresence, $isHariProduktif, $statusHari, $waktuBatasTerlambat)
    {
        $nis = $user->nis;
        $currentTime = $now->format('H:i:s');
        $today = $now->format('Y-m-d');

        // Check if already present today
        if ($existingPresence) {
            return [
                'success' => false,
                'message' => 'Anda sudah melakukan absen masuk hari ini',
                'attendance_type' => 'already_present'
            ];
        }

        // Case: Hari Non-Produktif
        if (!$isHariProduktif) {
            // Redirect to form alasan datang
            $token = Str::random(32);
            LateEntry::create([
                'nis' => $nis,
                'token' => $token,
                'time' => $now,
                'type' => 'Presensi Masuk'
            ]);

            return [
                'success' => true,
                'message' => 'Hari ini adalah hari non-produktif. Silakan isi alasan kedatangan.',
                'attendance_type' => 'non_productive_arrival',
                'show_qr' => true,
                'redirect_url' => url('/reason-coming?token=' . $token)
            ];
        }

        // Case: Hari Produktif - Check if late
        $isTerlambat = $now->gt($waktuBatasTerlambat);

        if ($isTerlambat) {
            // Redirect to form keterlambatan
            $token = Str::random(32);
            LateEntry::create([
                'nis' => $nis,
                'token' => $token,
                'time' => $now,
                'type' => 'Presensi Masuk'
            ]);

            // Check and send SP if applicable (async in background)
            try {
                $spService = app(SPManagementService::class);
                $spService->checkAndSendSP($nis);
            } catch (\Exception $e) {
                Log::error('Failed to check SP', ['error' => $e->getMessage()]);
            }

            return [
                'success' => true,
                'message' => 'Anda terlambat. Silakan isi form keterlambatan.',
                'attendance_type' => 'late_arrival',
                'show_qr' => true,
                'redirect_url' => url('/late-arrival?token=' . $token)
            ];
        }

        // Tepat waktu - langsung simpan
        Presence::create([
            'nis' => $nis,
            'time_masuk' => $now,
            'status' => 'Hadir',
            'status_hari' => $statusHari
        ]);

        return [
            'success' => true,
            'message' => 'Absen masuk berhasil!',
            'attendance_type' => 'check_in',
            'show_qr' => false
        ];
    }

    private function handleAbsenKeluar($user, $now, $existingPresence, $isHariProduktif, $statusHari, $waktuPulangReal, $waktuPulangMax)
    {
        $nis = $user->nis;
        $currentTime = $now->format('H:i:s');

        // Check if already checked in
        if (!$existingPresence) {
            return [
                'success' => false,
                'message' => 'Anda belum melakukan absen masuk hari ini',
                'attendance_type' => 'not_checked_in'
            ];
        }

        // Check if already checked out
        if ($existingPresence->time_keluar) {
            return [
                'success' => false,
                'message' => 'Anda sudah melakukan absen keluar hari ini',
                'attendance_type' => 'already_checked_out'
            ];
        }

        // Case: Hari Non-Produktif - langsung catat keluar
        if (!$isHariProduktif) {
            $existingPresence->update([
                'time_keluar' => $now,
                'status_keluar' => 'Tepat Waktu'
            ]);

            return [
                'success' => true,
                'message' => 'Absen keluar berhasil!',
                'attendance_type' => 'check_out',
                'show_qr' => false
            ];
        }

        // Case: Hari Produktif - Check timing
        if ($now->lt($waktuPulangReal)) {
            // Pulang duluan
            $token = Str::random(32);
            LateEntry::create([
                'nis' => $nis,
                'token' => $token,
                'time' => $now,
                'type' => 'Presensi Keluar'
            ]);

            return [
                'success' => true,
                'message' => 'Anda pulang lebih awal. Silakan isi form alasan pulang duluan.',
                'attendance_type' => 'early_departure',
                'show_qr' => true,
                'redirect_url' => url('/early-departure?token=' . $token)
            ];
        } elseif ($now->between($waktuPulangReal, $waktuPulangMax)) {
            // Tepat waktu
            $existingPresence->update([
                'time_keluar' => $now,
                'status_keluar' => 'Tepat Waktu'
            ]);

            return [
                'success' => true,
                'message' => 'Absen keluar berhasil!',
                'attendance_type' => 'check_out',
                'show_qr' => false
            ];
        } else {
            // Pulang telat
            $token = Str::random(32);
            LateEntry::create([
                'nis' => $nis,
                'token' => $token,
                'time' => $now,
                'type' => 'Presensi Keluar'
            ]);

            return [
                'success' => true,
                'message' => 'Anda pulang terlambat. Silakan isi form keterlambatan pulang.',
                'attendance_type' => 'late_departure',
                'show_qr' => true,
                'redirect_url' => url('/late-departure?token=' . $token)
            ];
        }
    }

    private function determineAttendanceStatus($time)
    {
        // Convert time to minutes for easier comparison
        $timeParts = explode(':', $time);
        $timeInMinutes = ($timeParts[0] * 60) + $timeParts[1];
        
        // 07:00 = 420 minutes
        $cutoffTime = 7 * 60; // 7:00 AM
        
        return $timeInMinutes > $cutoffTime ? 'Terlambat' : 'Hadir';
    }
}
