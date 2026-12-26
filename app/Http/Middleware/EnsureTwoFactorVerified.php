<?php

namespace App\Http\Middleware;

use App\Models\ActivityLog;
use App\Services\TwoFactorCodeSender;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureTwoFactorVerified
{
    public function __construct(private TwoFactorCodeSender $codeSender) {}

    /**
     * Handle an incoming request.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (Auth::check()) {
            // Exclude OTP verification routes & logout
            if ($request->routeIs('2fa.*') || $request->routeIs('logout')) {
                return $next($request);
            }

            $user = Auth::user();

            if (is_null($user->two_factor_verified_at) || $user->two_factor_verified_at->addHours(24)->isPast()) {
                // Logout active web guard
                Auth::guard('web')->logout();

                $sendResult = $this->codeSender->send($user);
                if ($sendResult !== TwoFactorCodeSender::SENT) {
                    $message = $sendResult === TwoFactorCodeSender::RATE_LIMITED
                        ? 'Batas permintaan OTP tercapai. Silakan coba lagi sekitar satu jam lagi.'
                        : 'Email OTP gagal dikirim. Silakan hubungi admin atau coba lagi nanti.';

                    return redirect()->route('login')->withErrors(['email' => $message]);
                }

                // Log Activity
                ActivityLog::create([
                    'user_id' => $user->id,
                    'action' => 'REQUEST_OTP',
                    'module' => 'Auth',
                    'description' => 'Masa verifikasi OTP 24 jam telah berakhir. Meminta kode OTP baru.'
                ]);

                // Store session info needed by 2FA form
                $request->session()->put('2fa_user_id', $user->id);

                return redirect()->route('2fa.index')->with('status', 'Masa verifikasi 24 jam (1 hari) Anda telah berakhir. Silakan masukkan kode OTP baru yang dikirim ke email Anda.');
            }
        }

        return $next($request);
    }
}
