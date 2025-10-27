<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\User;
use App\Models\VerificationCode;
use App\Models\WargaTels;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Carbon\Carbon;
use App\Mail\AccountCreatedMail;

class CreateAkunSiswaController extends Controller
{
    /**
     * Menampilkan form untuk membuat akun siswa baru
     */
    public function showForm()
    {
        // Ambil admin yang sedang login
        $admin = auth()->guard('admin')->user();
        
        if (!$admin || !$admin->sekolah_id) {
            return redirect()->route('akun.siswa')->with('error', 'Admin tidak memiliki sekolah yang terdaftar. Silakan hubungi administrator.');
        }
        
        // Ambil data siswa yang belum memiliki akun
        $siswa = WargaTels::whereNotIn('nis', function($query) {
            $query->select('nis')
                  ->from('users')
                  ->whereNotNull('nis');
        })->orderBy('nis')->get();
        
        return view('Main.Components.Forms.create-akun-siswa', compact('siswa'));
    }
    
    /**
     * Menyimpan akun siswa baru
     */
    public function store(Request $request)
    {
        // Validasi input
        $request->validate([
            'nis' => 'required|exists:warga_tels,nis|unique:users,nis',
            'username' => 'required|string|min:5|max:20|unique:users,username',
            'email' => 'nullable|email|unique:users,email',
            'no_ortu' => 'nullable|string|max:15',
            'password' => ['required', 'confirmed', Password::min(8)],
        ], [
            'nis.required' => 'NIS harus dipilih',
            'nis.exists' => 'NIS tidak ditemukan dalam database',
            'nis.unique' => 'NIS sudah memiliki akun',
            'username.required' => 'Username harus diisi',
            'username.unique' => 'Username sudah digunakan',
            'email.email' => 'Format email tidak valid',
            'email.unique' => 'Email sudah digunakan',
            'no_ortu.max' => 'Nomor HP orang tua maksimal 15 karakter',
            'password.required' => 'Password harus diisi',
            'password.confirmed' => 'Konfirmasi password tidak cocok',
        ]);
        
        try {
            DB::beginTransaction();
            
            // Ambil data siswa
            $siswa = WargaTels::where('nis', $request->nis)->first();
            
            // Buat akun baru
            $user = new User();
            $user->username = $request->username;
            $user->email = $request->email ?: null;
            $user->no_ortu = $request->no_ortu ?: null;
            $user->password = Hash::make($request->password);
            $user->nis = $request->nis;
            $user->role = 'siswa';
            $user->status_ban = 'active';
            
            // Auto-set sekolah_id dari admin yang login
            $admin = auth()->guard('admin')->user();
            if ($admin && $admin->sekolah_id) {
                $user->sekolah_id = $admin->sekolah_id;
                \Log::info('Sekolah ID assigned to user', [
                    'user_nis' => $user->nis,
                    'sekolah_id' => $admin->sekolah_id,
                    'admin_id' => $admin->id
                ]);
            } else {
                // Jika admin tidak memiliki sekolah_id, kembalikan error
                DB::rollBack();
                \Log::error('Admin tidak memiliki sekolah_id', [
                    'admin_id' => $admin ? $admin->id : 'not_authenticated',
                    'sekolah_id' => $admin ? $admin->sekolah_id : 'null'
                ]);
                return back()->withInput()->with('error', 'Admin tidak memiliki sekolah yang terdaftar. Silakan hubungi administrator.');
            }
            
            $user->save();
            
            DB::commit();
            
            // Kirim email notifikasi hanya jika ada email
            if (!empty($user->email)) {
                $this->sendAccountCreationNotification($user, $siswa);
            }
    
            return redirect()->route('akun.siswa')->with('success', 'Akun siswa berhasil dibuat');
        } catch (\Exception $e) {
            DB::rollBack();
            return back()->withInput()->with('error', 'Gagal membuat akun: ' . $e->getMessage());
        }
    }
    
    /**
     * Mendapatkan data siswa berdasarkan NIS (API)
     */
    public function getSiswaByNis($nis)
    {
        $siswa = WargaTels::where('nis', $nis)->first();
        
        if (!$siswa) {
            return response()->json([
                'success' => false,
                'message' => 'Siswa tidak ditemukan'
            ], 404);
        }
        
        return response()->json([
            'success' => true,
            'siswa' => $siswa
        ]);
    }
    
    /**
     * Mengirim kode verifikasi ke email (API)
     */
    public function sendVerificationCode(Request $request)
    {
        $request->validate([
            'email' => 'required|email',
        ]);
        
        try {
            // Generate kode verifikasi 6 digit
            $code = mt_rand(100000, 999999);
            
            // Simpan kode verifikasi ke database
            VerificationCode::updateOrCreate(
                ['email' => $request->email],
                [
                    'code' => $code,
                    'expires_at' => Carbon::now()->addMinutes(15), // Berlaku 15 menit
                ]
            );
            
            // Kirim email
            $this->sendVerificationEmail($request->email, $code);
            
            return response()->json([
                'success' => true,
                'message' => 'Kode verifikasi berhasil dikirim'
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal mengirim kode verifikasi: ' . $e->getMessage()
            ], 500);
        }
    }
    
    /**
     * Kirim email kode verifikasi
     */
    private function sendVerificationEmail($email, $code)
    {
        $data = [
            'code' => $code,
            'expires_in' => '15 menit'
        ];
        
        Mail::send('emails.verification-code', $data, function($message) use ($email) {
            $message->to($email);
            $message->subject('Kode Verifikasi Akun Siswa');
        });
    }
    
    /**
     * Kirim email notifikasi pembuatan akun
     */
    private function sendAccountCreationNotification($user, $siswa)
    {
        $data = [
            'name' => $siswa->name,
            'username' => $user->username,
            'email' => $user->email
        ];
        
        Mail::to($user->email)->send(new AccountCreatedMail($data));
    }
}