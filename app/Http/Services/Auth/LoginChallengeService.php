<?php

namespace App\Http\Services\Auth;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Redis;

class LoginChallengeService
{
    private const TTL=120;

    public function challenge():array
    {
        $publicKey=config('login.public_key')
            ?? File::get(storage_path('app/private/login/public.pem'));
       $challenge = bin2hex(random_bytes(32));
       Redis::setex("login:challenge:$challenge",self::TTL,'issued');
        return [
            'challenge' => $challenge,
            'expires_in' => self::TTL,
            'kid'=>'login-1',
            'public_key'=>$publicKey,
        ];
    }

    public function consume(string $challenge): bool
    {
        return Redis::getdel("login:challenge:$challenge") === 'issued';
    }


}
