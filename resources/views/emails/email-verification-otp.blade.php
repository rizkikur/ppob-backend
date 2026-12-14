<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Kode Verifikasi Email FillBill</title>
</head>
<body style="font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif; background-color: #f8fafc; margin: 0; padding: 24px; color: #0f172a;">
    <div style="max-width: 480px; margin: 0 auto; background: #ffffff; border-radius: 16px; padding: 28px; border: 1px solid #e2e8f0;">
        <h2 style="margin: 0 0 8px; font-size: 20px; color: #0f172a;">Verifikasi Email FillBill</h2>
        <p style="margin: 0 0 18px; font-size: 14px; color: #475569; line-height: 1.6;">
            Halo <strong>{{ $userName }}</strong>, masukkan kode verifikasi 6 digit di bawah ini pada aplikasi FillBill untuk mengonfirmasi alamat email Anda:
        </p>
        <div style="background: #f1f5f9; border: 1px dashed #cbd5e1; border-radius: 12px; padding: 18px; text-align: center; margin-bottom: 18px;">
            <span style="font-family: monospace; font-size: 32px; font-weight: 700; letter-spacing: 8px; color: #0f172a;">{{ $code }}</span>
        </div>
        <p style="margin: 0 0 8px; font-size: 13px; color: #64748b;">
            Kode ini berlaku selama <strong>{{ $expiresMinutes }} menit</strong>. Jangan bagikan kode ini kepada siapa pun.
        </p>
        <p style="margin: 0; font-size: 12px; color: #94a3b8;">
            Jika Anda tidak merasa menambahkan email di FillBill, abaikan email ini.
        </p>
    </div>
</body>
</html>
