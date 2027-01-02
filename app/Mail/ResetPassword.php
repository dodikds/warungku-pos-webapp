<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Tautan untuk membuat kata sandi baru dari halaman "Lupa kata sandi?". */
class ResetPassword extends Mailable
{
    public function __construct(private string $email, private string $token) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Buat kata sandi baru '.config('pos.brand'));
    }

    public function content(): Content
    {
        // Alamatnya dari APP_URL, bukan dari header Host yang bisa dipalsukan peminta.
        $query = http_build_query(['token' => $this->token, 'email' => $this->email]);

        return new Content(view: 'mail.reset-password', text: 'mail.reset-password-text', with: [
            'url' => rtrim(config('app.url'), '/').'/sandi-baru?'.$query,
            'minutes' => config('auth.passwords.users.expire'),
        ]);
    }
}
