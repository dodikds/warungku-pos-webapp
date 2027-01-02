<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Pemberitahuan bahwa akun sudah terdaftar; tidak perlu verifikasi. */
class AccountRegistered extends Mailable
{
    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Akun kamu sudah terdaftar di DeePOS');
    }

    public function content(): Content
    {
        // /app membuka dasbor, atau halaman masuk bila belum ada sesi di perangkat itu.
        return new Content(view: 'mail.account-registered', text: 'mail.account-registered-text', with: [
            'url' => rtrim(config('app.url'), '/').'/app',
        ]);
    }
}
