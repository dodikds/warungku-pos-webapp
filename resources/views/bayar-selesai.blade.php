<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Pembayaran — {{ config('pos.brand') }}</title>
    <style>
        body { margin: 0; min-height: 100vh; display: grid; place-items: center; background: #edf3f3; color: #14211f; font: 16px/1.6 system-ui, sans-serif; }
        main { margin: 24px; max-width: 380px; padding: 28px; text-align: center; background: #fff; border: 1px solid #e0e7e6; border-radius: 16px; }
        h1 { margin: 0 0 8px; font-size: 20px; color: #00695c; }
        p { margin: 0 0 12px; }
        a { color: #00695c; font-weight: 600; }
    </style>
</head>
<body>
    <main>
        <h1>Terima kasih</h1>
        <p>Buka kembali aplikasi WarungKu Kasir. Status tagihan diperbarui di halaman Tagihan Sistem setelah pembayaran diterima.</p>
        <p>Membayar lewat website? <a href="/app/langganan">Kembali ke Langganan</a></p>
    </main>
</body>
</html>
