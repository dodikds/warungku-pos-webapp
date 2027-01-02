{{-- Gambar dilampirkan di email (cid), dan nama merek tetap teks supaya terbaca walau gambar diblokir. --}}
<table role="presentation" cellpadding="0" cellspacing="0" border="0" style="margin:0 0 24px">
    <tr>
        <td bgcolor="#00695c" style="padding:10px 0 10px 14px;background:#00695c;border-radius:10px 0 0 10px;line-height:0"><img src="{{ $message->embed(resource_path('images/mail-logo.png')) }}" width="28" height="28" alt="" style="display:block;border:0"></td>
        <td bgcolor="#00695c" style="padding:10px 16px 10px 8px;background:#00695c;border-radius:0 10px 10px 0;color:#ffffff;font:bold 22px/28px Arial,sans-serif">{{ config('pos.brand') }}</td>
    </tr>
</table>
