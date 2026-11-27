<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use phpseclib3\Crypt\RSA;
Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');
Artisan::command('login:generate-keys', function () {
    $directory=storage_path('app/private/login');
    File::ensureDirectoryExists($directory, 0700);

    $privatePath = $directory.'/private.pem';
    $publicPath = $directory.'/public.pem';

    if (File::exists($privatePath) || File::exists($publicPath)) {
        $this->error('A login key file already exists. Check the directory first.');
        return 1;
    }
    $privateKey=RSA::createKey(3072);
    $publicKey=$privateKey->getPublicKey();
    File::put($privatePath, $privateKey->toString('PKCS8'));
    chmod($privatePath, 0600);

    File::put($publicPath, $publicKey->toString('PKCS8'));

    $this->info('Login keys created in storage/app/private/login.');
    return 0;
});
