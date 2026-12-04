<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\SocialAccount;
use Illuminate\Support\Facades\Auth;
use Laravel\Socialite\Facades\Socialite;
use Exception;
use App\Models\UserCategory;

class SocialiteController extends Controller
{
    public function redirect($provider)
    {
        return Socialite::driver($provider)->redirect();
    }

    public function callback($provider)
    {
        try {
            // 1. The account as the provider describes it
            $socialUser = Socialite::driver($provider)->user();
        } catch (Exception $e) {
            return redirect('/login')->with('error', 'Erro ao autenticar com ' . $provider);
        }

        // 2. Is this social account already linked to someone?
        $account = SocialAccount::where('provider_name', $provider)
            ->where('provider_id', $socialUser->getId())
            ->first();

        if ($account) {
            // It is: sign its owner in
            Auth::login($account->user);
            return redirect()->intended('/dashboard');
        }

        // 3. It is not: look for a person with the same email
        $user = User::where('email', $socialUser->getEmail())->first();

        if (!$user) {
            // Nobody: a new person

            // the level a new person starts at
            $defaultCategory = \App\Models\UserCategory::starting();

            $user = User::create([
        'name'     => $socialUser->getName() ?? $socialUser->getNickname(),
        'email'    => $socialUser->getEmail(),
        // a random 24-character password (they sign in through the provider)
        'password' => bcrypt(\Illuminate\Support\Str::random(24)),
        'category' => $defaultCategory ? $defaultCategory->id : null,
            ]);
        }

        // 4. Link the person to this social account
        $user->socialAccounts()->create([
            'provider_name' => $provider,
            'provider_id'   => $socialUser->getId(),
        ]);

        Auth::login($user);

        return redirect()->intended('/dashboard');
    }
}