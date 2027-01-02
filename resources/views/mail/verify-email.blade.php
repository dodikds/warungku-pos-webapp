<!DOCTYPE html>
<html lang="id">
<body style="margin:0;padding:24px;background:#edf3f3;color:#14211f;font:16px/1.6 Arial,sans-serif">
    <div style="max-width:460px;margin:0 auto;padding:28px;background:#ffffff;border:1px solid #e0e7e6;border-radius:16px">
        @include('mail.logo')
        <h1 style="margin:0 0 12px;font-size:20px;color:#00695c">Verifikasi email Anda</h1>
        <p>Halo, terima kasih sudah mendaftar di {{ config('pos.brand') }}. Tekan tombol di bawah untuk mengaktifkan akun.</p>
        <p style="margin:24px 0"><a href="{{ $url }}" style="display:inline-block;padding:12px 22px;background:#047857;color:#ffffff;font-weight:bold;text-decoration:none;border-radius:10px">Verifikasi email</a></p>
        <p style="font-size:14px;color:#475569">Tautan berlaku {{ $hours }} jam. Jika tombol tidak bisa ditekan, buka alamat ini:<br><a href="{{ $url }}" style="color:#00695c;word-break:break-all">{{ $url }}</a></p>
        <p style="font-size:14px;color:#475569">Abaikan email ini jika Anda tidak merasa mendaftar.</p>
    </div>
</body>
</html>
