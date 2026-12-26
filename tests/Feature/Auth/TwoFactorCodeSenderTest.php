<?php

namespace Tests\Feature\Auth;

use App\Mail\TwoFactorCodeMail;
use App\Models\User;
use App\Services\TwoFactorCodeSender;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Mockery;
use Tests\TestCase;

class TwoFactorCodeSenderTest extends TestCase
{
    public function test_otp_sends_are_limited_per_user_each_hour(): void
    {
        Mail::fake();
        $user = Mockery::mock(User::class)->makePartial();
        $userId = random_int(1, 1000000);
        $user->setAttribute('id', $userId);
        $user->setAttribute('email', 'member@example.test');
        $user->shouldReceive('save')->times(5);

        $key = 'two-factor-code:send:'.$user->getKey();
        RateLimiter::clear($key);

        $sender = app(TwoFactorCodeSender::class);

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->assertSame(TwoFactorCodeSender::SENT, $sender->send($user));
        }

        $this->assertSame(TwoFactorCodeSender::RATE_LIMITED, $sender->send($user));

        $otherUser = Mockery::mock(User::class)->makePartial();
        $otherUser->setAttribute('id', $userId + 1);
        $otherUser->setAttribute('email', 'other@example.test');
        $otherUser->shouldReceive('save')->once();

        $this->assertSame(TwoFactorCodeSender::SENT, $sender->send($otherUser));
        Mail::assertSent(TwoFactorCodeMail::class, 6);
    }
}
