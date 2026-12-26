<?php

namespace App\Services;

use App\Mail\TwoFactorCodeMail;
use App\Models\User;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Throwable;

class TwoFactorCodeSender
{
    public const SENT = 'sent';

    public const RATE_LIMITED = 'rate_limited';

    public const FAILED = 'failed';

    private const MAX_SENDS_PER_HOUR = 5;

    private const DECAY_SECONDS = 3600;

    public function send(User $user): string
    {
        $key = 'two-factor-code:send:'.$user->getKey();

        if (RateLimiter::tooManyAttempts($key, self::MAX_SENDS_PER_HOUR)) {
            return self::RATE_LIMITED;
        }

        RateLimiter::hit($key, self::DECAY_SECONDS);

        $user->two_factor_code = (string) random_int(100000, 999999);
        $user->two_factor_expires_at = now()->addMinutes(15);
        $user->save();

        try {
            Mail::to($user->email)->send(new TwoFactorCodeMail($user->two_factor_code, $user));
        } catch (Throwable $exception) {
            Log::error('Gagal mengirim email OTP.', [
                'user_id' => $user->getKey(),
                'exception' => $exception,
            ]);

            return self::FAILED;
        }

        return self::SENT;
    }
}
