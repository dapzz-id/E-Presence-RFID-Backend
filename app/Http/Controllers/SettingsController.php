<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Settings;
use App\Models\FaceRegistration;
use Illuminate\Support\Facades\Auth;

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
            'face_confidence_threshold' => 'numeric|min:0.1|max:1.0'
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
                'connected_at' => now()
            ]);
        } else {
            // Update existing settings
            $settings->update([
                'attendance_method' => $request->attendance_method,
                'face_recognition_enabled' => $faceRecognitionEnabled,
                'anti_spoofing_enabled' => $antiSpoofingEnabled,
                'face_confidence_threshold' => $faceConfidenceThreshold
            ]);
        }
        
        return redirect()->route('settings.index')->with('success', 'Pengaturan berhasil disimpan! Menu sidebar telah diperbarui.');
    }
    
    public function faceId()
    {
        return view('settings.face-id');
    }
    
    public function registerFace()
    {
        return view('settings.register-face');
    }
    
    public function storeFaceId(Request $request)
    {
        try {
            $request->validate([
                'face_images' => 'required|array|min:1|max:3',
                'face_images.*' => 'required|string'
            ]);
            
            $userId = Auth::id();
            
            // Hapus registrasi lama jika ada
            FaceRegistration::where('user_id', $userId)->delete();
            
            // Simpan registrasi baru - langsung approved
            $faceImages = $request->face_images;
            
            // Pastikan ada 3 foto (duplikasi jika kurang)
            while (count($faceImages) < 3) {
                $faceImages[] = $faceImages[count($faceImages) - 1];
            }
            
            $registration = FaceRegistration::create([
                'user_id' => $userId,
                'face_data' => $faceImages[0] ?? null,
                'face_data_2' => $faceImages[1] ?? null,
                'face_data_3' => $faceImages[2] ?? null,
                'status' => 'approved', // Langsung approved
                'approved_by' => $userId,
                'approved_at' => now(),
                'anti_spoofing_score' => 0.85,
                'confidence_score' => 0.90,
                'notes' => 'Face ID registration via admin panel'
            ]);
            
            return response()->json([
                'success' => true,
                'message' => 'Face ID berhasil didaftarkan!',
                'registration_id' => $registration->id
            ]);
            
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal mendaftarkan Face ID: ' . $e->getMessage()
            ], 500);
        }
    }
}
