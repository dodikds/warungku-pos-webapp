<?php

namespace App\Providers;

use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        // Tautan memakai APP_URL, bukan header Host dari permintaan, agar tidak bisa dibelokkan.
        VerifyEmail::createUrlUsing(fn ($user) => rtrim(config('app.url'), '/').URL::temporarySignedRoute(
            'verification.verify',
            now()->addMinutes(60),
            ['id' => $user->getKey(), 'hash' => sha1($user->getEmailForVerification())],
            absolute: false,
        ));

        VerifyEmail::toMailUsing(fn ($user, string $url) => (new MailMessage)
            ->subject('Verifikasi email '.config('pos.brand'))
            ->greeting('Halo '.$user->name.',')
            ->line('Klik tombol di bawah untuk mengaktifkan akun toko Anda.')
            ->action('Verifikasi email', $url)
            ->line('Tautan berlaku 60 menit. Abaikan email ini jika Anda tidak mendaftar.')
            ->salutation('Terima kasih, '.config('pos.brand')));
    }
}
