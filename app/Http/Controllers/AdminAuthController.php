<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Auth; // Tambahkan import Auth ini

class AdminAuthController extends Controller
{
    public function showLogin()
    {
        return view('admin.login');
    }

    public function login(Request $request)
    {
        $validated = $request->validate([
            'email' => 'required|email',
            'password' => 'required|string',
        ]);

        $admin = User::where('email', $validated['email'])
            ->where('role', 'admin')
            ->first();

        // Jika email tidak ketemu, atau password salah
        if (!$admin || !Hash::check($validated['password'], $admin->password)) {
            return back()
                ->withErrors([
                    'email' => 'Email atau password admin salah.',
                ])
                ->withInput($request->only('email'));
        }

        // --- INI SOLUSINYA ---
        // Gunakan Auth bawaan Laravel agar dikenali oleh middleware('auth')
        Auth::login($admin);
        
        // Regenerate session untuk keamanan mencegah session fixation
        $request->session()->regenerate();

        return redirect('/admin/dashboard');
    }

    public function logout(Request $request)
    {
        // Gunakan Auth::logout() bawaan Laravel
        Auth::logout();

        // Hapus semua data sesi dan token untuk keamanan
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/admin/login');
    }
}