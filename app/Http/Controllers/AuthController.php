<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;

class AuthController extends Controller
{
    public function showLogin()
    {
        return view('auth.login');
    }

    public function login(Request $request)
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required'],
        ]);

        if (! Auth::attempt($credentials, $request->boolean('remember'))) {
            return back()->withErrors(['email' => 'These credentials do not match our records.'])->onlyInput('email');
        }

        $request->session()->regenerate();

        return redirect()->intended($this->dashboardFor(Auth::user()));
    }

    public function showRegister()
    {
        return view('auth.register');
    }

    public function register(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'phone' => ['nullable', 'string', 'max:30'],
            'role' => ['required', 'in:buyer,seller'],
            'seller_type' => ['nullable', 'required_if:role,seller', 'in:individual,business'],
            'password' => ['required', 'confirmed', Password::min(8)],
        ]);

        $sellerType = $data['seller_type'] ?? null;
        unset($data['seller_type']);
        $data['password'] = Hash::make($data['password']);

        // User + seller profile are created atomically: no seller account without a profile.
        $user = DB::transaction(function () use ($data, $sellerType) {
            $user = User::create($data);

            if ($user->role === 'seller') {
                $user->sellerProfile()->create([
                    'seller_type' => $sellerType,
                    'legal_name' => $user->name,
                    'display_name' => $user->name,
                    'contact_email' => $user->email,
                    'contact_phone' => $user->phone,
                    'status' => 'pending',
                    'verification_source' => 'none',
                ]);
            }

            return $user;
        });

        Auth::login($user);

        return redirect($this->dashboardFor($user))->with('success', 'Account created. Welcome to Safe Cart!');
    }

    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/');
    }

    // Send each role to its own dashboard after login.
    private function dashboardFor(User $user): string
    {
        return match ($user->role) {
            'admin' => '/admin',
            'seller' => '/seller/dashboard',
            default => '/buyer/dashboard',
        };
    }
}
