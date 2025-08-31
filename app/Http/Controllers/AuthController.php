<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Auth;
use Laravel\Socialite\Facades\Socialite;
use App\Models\User;


class AuthController extends Controller {

 public function login(Request $request)
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required'],
        ]);

        if (Auth::attempt($credentials, $request->boolean('remember'))) {
            $request->session()->regenerate();
            return redirect()->intended('/dashboard');
        }

        return back()->withErrors([
            'email' => 'The provided credentials do not match our records.',
        ]);
    }

    // // ==========================
    // // GITHUB OAUTH
    // // ==========================
    // public function redirectGithub()
    // {
    //     return Socialite::driver('github') // this returns the GitHub provider
    //     ->stateless()                  // necessary for local dev
    //     ->scopes(['read:user', 'user:email'])
    //     ->redirect();
    // }

    // public function callbackGithub()
    // {
    //     $githubUser = Socialite::driver('github')->stateless()->user();

    //     $user = User::updateOrCreate(
    //         ['github_id' => $githubUser->id],
    //         [
    //             'name' => $githubUser->name ?: $githubUser->nickname,
    //             'email' => $githubUser->email,
    //             'github_username' => $githubUser->nickname,
    //             'avatar_url' => $githubUser->avatar,
    //         ]
    //     );

    //     Auth::login($user, true);

    //     return redirect()->intended('/dashboard');
    // }

    // // ==========================
    // // GOOGLE OAUTH
    // // ==========================
    // public function redirectGoogle()
    // {
    //     return Socialite::driver('google')
    //         ->scopes(['openid', 'profile', 'email'])
    //         ->stateless()
    //         ->redirect();
    // }

    // public function callbackGoogle()
    // {
    //     $googleUser = Socialite::driver('google')->stateless()->user();

    //     $user = User::updateOrCreate(
    //         ['email' => $googleUser->email],
    //         [
    //             'name' => $googleUser->name,
    //             'avatar_url' => $googleUser->avatar,
    //         ]
    //     );

    //     Auth::login($user, true);

    //     return redirect()->intended('/dashboard');
    // }

    // ==========================
    // LOGOUT
    // ==========================
    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        return redirect('/');
    }
}