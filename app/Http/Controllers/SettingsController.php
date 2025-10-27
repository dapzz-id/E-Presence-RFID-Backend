<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Settings;
use App\Models\FaceRegistration;
use App\Models\User;
use App\Models\WargaTels;
use App\Models\Presence;
use App\Models\LateEntry;
use App\Models\Hari;
use Illuminate\Support\Facades\Auth;
use Carbon\Carbon;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Log;

class SettingsController extends Controller
{
    public function index()
    {
        $settings = Settings::first() ?? new Settings();
        $userFaceRegistration = null;
        
        if (Auth::check()) {
            $userFaceRegistration = FaceRegistration::where('user_id', Auth::id())->first();
        }
        
        return view('settings.index', compact('settings', 'userFaceRegistration'));
    }
    
    public function update(Request $request)
    {
        $request->validate([
            'attendance_method' => 'required|in:rfid,face_id',
            'face_recognition_enabled' => 'boolean',
            'anti_spoofing_enabled' => 'boolean',
            'face_confidence_threshold' => 'numeric|min:0.1|max:1.0',
            // SP Settings validation
            'sp_enabled' => 'boolean',
            'sp_max_late_per_month' => 'integer|min:1|max:31',
            'whatsapp_notification_enabled' => 'boolean'
        ], [
            'sp_max_late_per_month.min' => 'Batas keterlambatan minimal 1 kali',
            'sp_max_late_per_month.max' => 'Batas keterlambatan maksimal 31 kali'
        ]);
        
        $settings = Settings::first();
        
        // Logic untuk Face ID settings berdasarkan attendance method
        $faceRecognitionEnabled = false;
        $antiSpoofingEnabled = false;
        $faceConfidenceThreshold = 0.7;
        
        if ($request->attendance_method === 'face_id') {
            // Jika Face ID only, otomatis aktifkan Face Recognition
            $faceRecognitionEnabled = true;
            $antiSpoofingEnabled = $request->has('anti_spoofing_enabled');
            $faceConfidenceThreshold = $request->face_confidence_threshold ?? 0.7;
        }
        // Jika RFID only, semua Face ID settings tetap false (default)

        if (!$settings) {
            // Create new settings record
            $settings = Settings::create([
                'user_id' => Auth::id(),
                'attendance_method' => $request->attendance_method,
                'face_recognition_enabled' => $faceRecognitionEnabled,
                'anti_spoofing_enabled' => $antiSpoofingEnabled,
                'face_confidence_threshold' => $faceConfidenceThreshold,
                'service' => 'face_id',
                'api_key' => null, // Face ID doesn't need API key
                'connected_at' => now(),
                // SP Settings
                'sp_enabled' => $request->boolean('sp_enabled'),
                'sp_max_late_per_month' => $request->sp_max_late_per_month ?? 3,
                'sp_template' => $this->getDefaultSPTemplate(),
                'whatsapp_notification_enabled' => $request->boolean('whatsapp_notification_enabled')
            ]);
        } else {
            // Update existing settings
            $settings->update([
                'attendance_method' => $request->attendance_method,
                'face_recognition_enabled' => $faceRecognitionEnabled,
                'anti_spoofing_enabled' => $antiSpoofingEnabled,
                'face_confidence_threshold' => $faceConfidenceThreshold,
                // SP Settings
                'sp_enabled' => $request->boolean('sp_enabled'),
                'sp_max_late_per_month' => $request->sp_max_late_per_month ?? 3,
                'sp_template' => $this->getDefaultSPTemplate(),
                'whatsapp_notification_enabled' => $request->boolean('whatsapp_notification_enabled')
            ]);
        }
        
        Log::info('Settings updated', [
            'attendance_method' => $request->attendance_method,
            'sp_enabled' => $settings->sp_enabled,
            'sp_max_late_per_month' => $settings->sp_max_late_per_month
        ]);
        
        return redirect()->route('settings.index')->with('success', 'Pengaturan berhasil disimpan! Menu sidebar telah diperbarui.');
    }
    
    /**
     * Test pengiriman SP
     */
    public function testSP(Request $request)
    {
        $request->validate([
            'test_phone' => 'required|string|max:15'
        ], [
            'test_phone.required' => 'Nomor HP test harus diisi',
            'test_phone.max' => 'Nomor HP maksimal 15 karakter'
        ]);
        
        try {
            $settings = Settings::first();
            
            if (!$settings) {
                return response()->json([
                    'success' => false,
                    'message' => 'Pengaturan SP belum dikonfigurasi'
                ], 400);
            }
            
            $whatsappService = app(\App\Services\SidobeWhatsAppService::class);
            
            // Format nomor HP
            $phone = $this->formatPhoneNumber($request->test_phone);
            
            // Buat pesan test
            $testMessage = "🧪 *TEST PENGATURAN SP* 🧪\n\n"
                         . "Ini adalah pesan test untuk memastikan pengaturan SP berfungsi dengan baik.\n\n"
                         . "Pengaturan saat ini:\n"
                         . "• SP Aktif: " . ($settings->sp_enabled ? 'YA' : 'TIDAK') . "\n"
                         . "• Batas Keterlambatan: " . $settings->sp_max_late_per_month . " kali/bulan\n"
                         . "• WhatsApp Aktif: " . ($settings->whatsapp_notification_enabled ? 'YA' : 'TIDAK') . "\n\n"
                         . "Jika Anda menerima pesan ini, berarti sistem SP siap digunakan!\n\n"
                         . "Terima kasih!";
            
            $result = $whatsappService->sendMessage($phone, $testMessage);
            
            if ($result['success']) {
                return response()->json([
                    'success' => true,
                    'message' => 'Pesan test berhasil dikirim ke ' . $phone
                ]);
            } else {
                return response()->json([
                    'success' => false,
                    'message' => 'Gagal mengirim pesan test: ' . ($result['error'] ?? 'Unknown error'),
                    'details' => $result['details'] ?? 'No details'
                ], 500);
            }
            
        } catch (\Exception $e) {
            Log::error('SP Test failed', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            
            return response()->json([
                'success' => false,
                'message' => 'Terjadi kesalahan: ' . $e->getMessage()
            ], 500);
        }
    }
    
    /**
     * Get default SP template
     */
    private function getDefaultSPTemplate()
    {
        return "Halo {nama} (NIS {nis}, Kelas {kelas}).\n\n"
             . "Berdasarkan data presensi bulan {bulan} {tahun}, kamu sudah terlambat {jumlah_telat} kali, melebihi batas maksimal {batas_maksimal} kali.\n\n"
             . "Pesan ini merupakan Surat Peringatan atas keterlambatan kamu. Harap lebih disiplin agar tidak dikenakan sanksi lanjutan sesuai aturan sekolah.\n\n"
             . "Terima kasih.\n"
             . "{sekolah}\n"
             . "–––––––––––";
    }
    
    /**
     * Format phone number to international format
     */
    private function formatPhoneNumber($phone)
    {
        // Remove any non-numeric characters
        $phone = preg_replace('/[^0-9]/', '', $phone);
        
        // If starts with 0, replace with +62
        if (substr($phone, 0, 1) === '0') {
            $phone = '+62' . substr($phone, 1);
        }
        // If doesn't start with +62, add it
        elseif (!str_starts_with($phone, '+62')) {
            $phone = '+62' . $phone;
        }
        
        return $phone;
    }
    
    public function faceId()
    {
        return view('settings.face-id');
    }
    
    public function registerFace()
    {
        // Get all students
        $allStudents = WargaTels::orderBy('name')->get();
        
        // Get NIS of students who already have Face ID registered
        $registeredNIS = FaceRegistration::join('users', 'face_registrations.user_id', '=', 'users.id')
            ->where('face_registrations.status', 'approved')
            ->pluck('users.nis')
            ->toArray();
        
        // Filter out students who already have Face ID registered
        $students = $allStudents->filter(function($student) use ($registeredNIS) {
            return !in_array($student->nis, $registeredNIS);
        });
        
        return view('settings.register-face', compact('students'));
    }
    
    public function storeFaceId(Request $request)
    {
        try {
            $request->validate([
                'face_images' => 'required|array|min:1|max:9',
                'face_images.*' => 'required|string',
                'student_nis' => 'required|string|exists:warga_tels,nis'
            ]);
            
            $studentNis = $request->student_nis;
            
            // Cari atau buat user berdasarkan NIS
            $student = WargaTels::where('nis', $studentNis)->first();
            
            if (!$student) {
                return response()->json([
                    'success' => false,
                    'message' => 'Siswa dengan NIS tersebut tidak ditemukan di database'
                ], 404);
            }
            
            $user = User::where('nis', $studentNis)->first();
            
            if (!$user) {
                // Buat user baru jika belum ada
                $user = User::create([
                    'nis' => $student->nis,
                    'username' => strtolower(str_replace(' ', '', $student->name)) . $student->nis,
                    'email' => strtolower(str_replace(' ', '', $student->name)) . '@student.local',
                    'password' => bcrypt('password123'), // Default password
                    'rfid_id' => null // Will be set later if needed
                ]);
            }
            
            // Hapus registrasi lama jika ada untuk user ini
            FaceRegistration::where('user_id', $user->id)->delete();
            
            // Simpan registrasi baru - langsung approved
            $faceImages = $request->face_images;
            $totalPhotos = count($faceImages);
            
            // Ambil 3 foto dari 9 foto yang tersedia (foto pertama, tengah, dan terakhir untuk variasi)
            $selectedPhotos = [];
            if ($totalPhotos >= 9) {
                // Ambil foto ke-1, ke-5, dan ke-9 untuk variasi maksimal
                $selectedPhotos = [
                    $faceImages[0],  // Foto pertama
                    $faceImages[4],  // Foto tengah
                    $faceImages[8]   // Foto terakhir
                ];
            } elseif ($totalPhotos >= 3) {
                // Ambil foto pertama, tengah, dan terakhir
                $selectedPhotos = [
                    $faceImages[0],
                    $faceImages[floor($totalPhotos / 2)],
                    $faceImages[$totalPhotos - 1]
                ];
            } else {
                // Duplikasi jika kurang dari 3
                $selectedPhotos = $faceImages;
                while (count($selectedPhotos) < 3) {
                    $selectedPhotos[] = $selectedPhotos[count($selectedPhotos) - 1];
                }
            }
            
            $registration = FaceRegistration::create([
                'user_id' => $user->id,
                'face_data' => $selectedPhotos[0] ?? null,
                'face_data_2' => $selectedPhotos[1] ?? null,
                'face_data_3' => $selectedPhotos[2] ?? null,
                'status' => 'approved', // Langsung approved
                'approved_by' => Auth::id(),
                'approved_at' => now(),
                'anti_spoofing_score' => 0.85,
                'confidence_score' => 0.90,
                'notes' => "Face ID registration via admin panel - {$totalPhotos} photos captured"
            ]);
            
            // Get student info (already retrieved above)
            // $student already available from above
            
            return response()->json([
                'success' => true,
                'message' => "Face ID berhasil didaftarkan untuk {$student->name}!",
                'registration_id' => $registration->id,
                'student_name' => $student->name,
                'student_nis' => $student->nis,
                'photos_count' => $totalPhotos,
                'photos_saved' => 3
            ]);
            
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal mendaftarkan Face ID: ' . $e->getMessage()
            ], 500);
        }
    }
    
    public function getRegisteredFaces()
    {
        try {
            $faces = FaceRegistration::with(['user', 'user.warga_tels'])
                ->where('status', 'approved')
                ->get()
                ->map(function ($registration) {
                    $studentName = $registration->user->warga_tels->name ?? $registration->user->username ?? 'Unknown';
                    return [
                        'id' => $registration->id,
                        'user_id' => $registration->user_id,
                        'name' => $studentName,
                        'nis' => $registration->user->nis ?? 'N/A',
                        'face_data' => $registration->face_data,
                        'confidence_score' => $registration->confidence_score
                    ];
                });

            return response()->json([
                'success' => true,
                'faces' => $faces
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal mengambil data wajah terdaftar: ' . $e->getMessage()
            ], 500);
        }
    }
    
    public function authenticateFace(Request $request)
    {
        try {
            // Support both old format (face_data) and new format (nis for auto-login)
            if ($request->has('nis') && $request->has('auto_login')) {
                // New auto-login format
                $request->validate([
                    'nis' => 'required|string|exists:warga_tels,nis',
                    'auto_login' => 'required|boolean',
                    'mode' => 'required|in:masuk,keluar'
                ]);
                
                // Find user by NIS
                $student = WargaTels::where('nis', $request->nis)->first();
                
                if (!$student) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Siswa tidak ditemukan'
                    ], 404);
                }
                
                // Find or create user account
                $user = User::where('nis', $request->nis)->first();
                
                if (!$user) {
                    // Create user if not exists
                    $user = User::create([
                        'nis' => $student->nis,
                        'username' => strtolower(str_replace(' ', '', $student->name)) . $student->nis,
                        'email' => strtolower(str_replace(' ', '', $student->name)) . '@student.local',
                        'password' => bcrypt('password123'),
                        'rfid_id' => null
                    ]);
                }
                
                // Log attendance with mode (no login session needed for students)
                $attendanceResult = $this->logAttendance($user->id, 'face_id', $request->mode);
                
                // Handle different attendance results
                if (is_array($attendanceResult)) {
                    $attendanceType = $attendanceResult['type'];
                    $attendanceMessage = $attendanceResult['message'];
                    
                    // Check if this is an error type (already checked in/out, not checked in)
                    $errorTypes = ['already_checked_in', 'already_checked_out', 'not_checked_in'];
                    $isError = in_array($attendanceType, $errorTypes);
                    
                    // Check if needs QR code redirect
                    $showQR = $attendanceResult['show_qr'] ?? false;
                    $redirectUrl = $attendanceResult['redirect_url'] ?? null;
                    
                    return response()->json([
                        'success' => !$isError,
                        'message' => $isError ? $attendanceMessage : "{$attendanceMessage} untuk {$student->name}!",
                        'attendance_type' => $attendanceType,
                        'show_qr' => $showQR,
                        'redirect_url' => $redirectUrl,
                        'qr_duration' => 10, // 10 seconds
                        'user' => [
                            'id' => $user->id,
                            'name' => $student->name,
                            'nis' => $user->nis
                        ],
                        'attendance_time' => now()->format('Y-m-d H:i:s')
                    ]);
                } else {
                    // Failed to log attendance
                    return response()->json([
                        'success' => false,
                        'message' => "Gagal mencatat absensi untuk {$student->name}",
                        'attendance_type' => 'error'
                    ], 500);
                }
            }
            
            // Old format - face_data comparison (kept for backward compatibility)
            $request->validate([
                'face_data' => 'required|string',
                'anti_spoofing_score' => 'required|numeric|min:0|max:1',
                'confidence_threshold' => 'numeric|min:0|max:1'
            ]);

            $antiSpoofingScore = $request->anti_spoofing_score;
            $confidenceThreshold = $request->confidence_threshold ?? 0.7;

            // Anti-spoofing check
            if ($antiSpoofingScore < 0.7) {
                return response()->json([
                    'success' => false,
                    'message' => 'Gagal verifikasi anti-spoofing. Gunakan wajah asli.',
                    'antiSpoofingScore' => $antiSpoofingScore
                ]);
            }

            // Simulate face matching (in real implementation, use face recognition library)
            $registeredFaces = FaceRegistration::with(['user', 'user.warga_tels'])
                ->where('status', 'approved')
                ->get();

            foreach ($registeredFaces as $face) {
                // Simulate face comparison (replace with actual face recognition)
                $similarity = $this->simulateFaceComparison($request->face_data, $face->face_data);
                
                if ($similarity >= $confidenceThreshold) {
                    // Successful authentication
                    $user = $face->user;
                    $studentName = $user->warga_tels->name ?? $user->username ?? 'Unknown';
                    
                    // Log attendance (optional)
                    $this->logAttendance($user->id, 'face_id');
                    
                    return response()->json([
                        'success' => true,
                        'message' => "Selamat datang, {$studentName}!",
                        'user' => [
                            'id' => $user->id,
                            'name' => $studentName,
                            'nis' => $user->nis
                        ],
                        'confidence' => $similarity,
                        'antiSpoofingScore' => $antiSpoofingScore,
                        'type' => 'Face ID Authentication'
                    ]);
                }
            }

            // No match found
            return response()->json([
                'success' => false,
                'message' => 'Wajah tidak dikenali. Pastikan Anda sudah terdaftar.',
                'confidence' => 0,
                'antiSpoofingScore' => $antiSpoofingScore
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Terjadi kesalahan saat autentikasi: ' . $e->getMessage()
            ], 500);
        }
    }
    
    private function simulateFaceComparison($faceData1, $faceData2)
    {
        // More realistic simulation - mostly unknown faces
        // In real implementation, use face recognition library
        $random = rand(1, 100);
        
        if ($random <= 20) {
            // 20% chance of high similarity (recognized)
            return rand(75, 95) / 100; // 0.75-0.95
        } else {
            // 80% chance of low similarity (not recognized)
            return rand(30, 65) / 100; // 0.30-0.65
        }
    }
    
    public function getFaceIdUsers()
    {
        try {
            // Get users with approved face registrations
            $users = FaceRegistration::with(['user', 'user.warga_tels'])
                ->where('status', 'approved')
                ->get()
                ->map(function ($registration) {
                    $studentName = $registration->user->warga_tels->name ?? $registration->user->username ?? 'Unknown';
                    return [
                        'id' => $registration->user_id,
                        'name' => $studentName,
                        'nis' => $registration->user->nis ?? 'N/A',
                        'face_data' => $registration->face_data,
                        'face_data_2' => $registration->face_data_2,
                        'face_data_3' => $registration->face_data_3
                    ];
                })
                ->unique('id') // Remove duplicates by user ID
                ->values(); // Reset array keys

            return response()->json([
                'success' => true,
                'users' => $users,
                'count' => $users->count()
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal mengambil data pengguna Face ID: ' . $e->getMessage(),
                'users' => [],
                'count' => 0
            ], 500);
        }
    }
    
    private function logAttendance($userId, $method, $mode = 'masuk')
    {
        try {
            // Get user with NIS
            $user = User::find($userId);
            
            if (!$user || !$user->nis) {
                Log::error("Cannot log attendance: User {$userId} not found or has no NIS");
                return false;
            }
            
            $now = Carbon::now();
            $today = $now->format('Y-m-d');
            $nis = $user->nis;
            
            // Get hari info
            $hariData = Hari::where('bulan', $now->month)
                            ->where('tahun', $now->year)
                            ->first();
            
            $isHariProduktif = false;
            if ($hariData) {
                $isHariProduktif = $hariData->isHariProduktif($today);
            } else {
                // Default: weekday = produktif
                $isHariProduktif = $now->isWeekday();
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
            
            // Check if already present today
            $existingPresence = Presence::where('nis', $nis)
                ->whereDate('time_masuk', $today)
                ->first();
            
            // MODE MASUK
            if ($mode === 'masuk') {
                // Check if already present today
                if ($existingPresence) {
                    Log::info("User {$nis} already checked in today");
                    return [
                        'type' => 'already_checked_in',
                        'message' => 'Anda sudah absen masuk hari ini'
                    ];
                }
                
                // Case: Hari Non-Produktif
                if (!$isHariProduktif) {
                    $token = Str::random(32);
                    LateEntry::create([
                        'nis' => $nis,
                        'rfid_id' => null,
                        'face_id' => $user->id,
                        'token' => $token,
                        'time' => $now,
                        'type' => 'Presensi Masuk',
                        'method' => 'face_id'
                    ]);
                    
                    return [
                        'type' => 'non_productive_arrival',
                        'message' => 'Hari ini adalah hari non-produktif. Silakan isi alasan kedatangan.',
                        'show_qr' => true,
                        'redirect_url' => url('/reason-coming?token=' . $token)
                    ];
                }
                
                // Case: Hari Produktif - Check if late
                $isTerlambat = $now->gt($waktuBatasTerlambat);
                
                if ($isTerlambat) {
                    $token = Str::random(32);
                    LateEntry::create([
                        'nis' => $nis,
                        'rfid_id' => null,
                        'face_id' => $user->id,
                        'token' => $token,
                        'time' => $now,
                        'type' => 'Presensi Masuk',
                        'method' => 'face_id'
                    ]);
                    
                    // Auto-trigger SP check for late attendance
                    try {
                        $spService = app(\App\Services\SPManagementService::class);
                        $spService->checkAndSendSP($nis);
                    } catch (\Exception $e) {
                        Log::error("SP check failed: " . $e->getMessage());
                    }
                    
                    return [
                        'type' => 'late_arrival',
                        'message' => 'Anda terlambat. Silakan isi form keterlambatan.',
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
                
                Log::info("Face ID check-in logged for user {$nis} using {$method}");
                return [
                    'type' => 'check_in',
                    'message' => 'Absen masuk berhasil dicatat'
                ];
            }
            
            // MODE KELUAR
            if ($mode === 'keluar') {
                if (!$existingPresence) {
                    Log::info("User {$nis} has not checked in yet");
                    return [
                        'type' => 'not_checked_in',
                        'message' => 'Anda belum absen masuk hari ini'
                    ];
                }
                
                if ($existingPresence->time_keluar) {
                    Log::info("User {$nis} already checked out today");
                    return [
                        'type' => 'already_checked_out',
                        'message' => 'Anda sudah absen keluar hari ini'
                    ];
                }
                
                // Case: Hari Non-Produktif - langsung catat keluar
                if (!$isHariProduktif) {
                    $existingPresence->update([
                        'time_keluar' => $now,
                        'status_keluar' => 'Tepat Waktu'
                    ]);
                    
                    return [
                        'type' => 'check_out',
                        'message' => 'Absen keluar berhasil dicatat'
                    ];
                }
                
                // Case: Hari Produktif - Check timing
                if ($now->lt($waktuPulangReal)) {
                    // Pulang duluan
                    $token = Str::random(32);
                    LateEntry::create([
                        'nis' => $nis,
                        'rfid_id' => null,
                        'face_id' => $user->id,
                        'token' => $token,
                        'time' => $now,
                        'type' => 'Presensi Keluar',
                        'method' => 'face_id'
                    ]);
                    
                    return [
                        'type' => 'early_departure',
                        'message' => 'Anda pulang lebih awal. Silakan isi form alasan pulang duluan.',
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
                        'type' => 'check_out',
                        'message' => 'Absen keluar berhasil dicatat'
                    ];
                } else {
                    // Pulang telat
                    $token = Str::random(32);
                    LateEntry::create([
                        'nis' => $nis,
                        'rfid_id' => null,
                        'face_id' => $user->id,
                        'token' => $token,
                        'time' => $now,
                        'type' => 'Presensi Keluar',
                        'method' => 'face_id'
                    ]);
                    
                    return [
                        'type' => 'late_departure',
                        'message' => 'Anda pulang terlambat. Silakan isi form keterlambatan pulang.',
                        'show_qr' => true,
                        'redirect_url' => url('/late-departure?token=' . $token)
                    ];
                }
            }
            
            return false;
            
        } catch (\Exception $e) {
            Log::error("Error logging attendance: " . $e->getMessage());
            return false;
        }
    }
    
    public function resetFaceId($nis)
    {
        try {
            // Find user by NIS
            $user = User::where('nis', $nis)->first();
            
            if (!$user) {
                return response()->json([
                    'success' => false,
                    'message' => 'Siswa dengan NIS tersebut tidak ditemukan'
                ], 404);
            }
            
            // Get student name
            $student = WargaTels::where('nis', $nis)->first();
            $studentName = $student ? $student->name : 'Unknown';
            
            // Delete Face ID registration
            $deleted = FaceRegistration::where('user_id', $user->id)->delete();
            
            if ($deleted > 0) {
                \Log::info("Face ID reset for user {$user->nis} ({$studentName}) by admin " . Auth::id());
                
                return response()->json([
                    'success' => true,
                    'message' => "Face ID untuk {$studentName} berhasil dihapus. Siswa dapat mendaftar ulang Face ID."
                ]);
            } else {
                return response()->json([
                    'success' => false,
                    'message' => 'Siswa ini tidak memiliki Face ID yang terdaftar'
                ], 404);
            }
            
        } catch (\Exception $e) {
            \Log::error("Error resetting Face ID: " . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Terjadi kesalahan saat menghapus Face ID: ' . $e->getMessage()
            ], 500);
        }
    }
}
