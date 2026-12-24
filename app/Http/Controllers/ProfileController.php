<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

class ProfileController extends Controller
{
    // Show the profile for the authenticated user's role.
    public function show(Request $request)
    {
        $user = $request->user();
        $profile = ($user->role === 'seller') ? $user->sellerProfile : null;

        return view('profile.show', ['user' => $user, 'profile' => $profile]);
    }

    // Update editable profile fields. The role is never changed.
    public function update(Request $request)
    {
        $user = $request->user();

        $rules = [
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30'],
        ];

        if ($user->role === 'seller' && $user->sellerProfile) {
            $rules['display_name'] = ['required', 'string', 'max:255'];
            $rules['contact_phone'] = ['nullable', 'string', 'max:30'];
        }

        $data = $request->validate($rules);

        $user->update([
            'name' => $data['name'],
            'phone' => $data['phone'] ?? null,
        ]);

        if ($user->role === 'seller' && $user->sellerProfile) {
            $user->sellerProfile->update([
                'display_name' => $data['display_name'],
                'contact_phone' => $data['contact_phone'] ?? null,
            ]);
        }

        return redirect()->route('profile.show')->with('success', 'Profile updated.');
    }
}
