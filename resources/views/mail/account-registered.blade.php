<!DOCTYPE html>
<html lang="id">
<body style="margin:0;padding:24px;background:#edf3f3;color:#14211f;font:16px/1.6 Arial,sans-serif">
    <div style="max-width:460px;margin:0 auto;padding:28px;background:#ffffff;border:1px solid #e0e7e6;border-radius:16px">
        @include('mail.logo')
        <h1 style="margin:0 0 12px;font-size:20px;color:#00695c">Akun kamu sudah terdaftar di DeePOS</h1>
        <p>Klik tombol di bawah untuk masuk dan lanjut ke DeePOS.</p>
        <p style="margin:24px 0 0"><a href="{{ $url }}" style="display:inline-block;padding:12px 22px;background:#047857;color:#ffffff;font-weight:bold;text-decoration:none;border-radius:10px">Masuk ke DeePOS</a></p>
    </div>
</body>
</html>
