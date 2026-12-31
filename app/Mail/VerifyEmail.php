<?php

namespace App\Mail;

use App\Models\User;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Support\Facades\URL;

/** Tautan aktivasi untuk akun yang baru mendaftar. */
class VerifyEmail extends Mailable
{
    public const HOURS = 24;

    public function __construct(public User $user) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Verifikasi email akun '.config('pos.brand'));
    }

    public function content(): Content
    {
        // Alamatnya dari APP_URL, bukan dari header Host yang bisa dipalsukan pendaftar.
        $path = URL::temporarySignedRoute('verify-email', now()->addHours(self::HOURS), ['user' => $this->user->id], absolute: false);

        return new Content(view: 'mail.verify-email', text: 'mail.verify-email-text', with: [
            'url' => rtrim(config('app.url'), '/').$path,
            'hours' => self::HOURS,
        ]);
    }
}
