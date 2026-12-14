<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Bukti Jurnal Ledger #{{ $mutation->id }} — Fill Bill</title>
    <style>
        body { font-family: system-ui, -apple-system, sans-serif; color: #0f172a; background: #f8fafc; margin: 0; padding: 24px; }
        .sheet { max-width: 720px; margin: 0 auto; background: #fff; border: 1px solid #e2e8f0; border-radius: 12px; padding: 32px; }
        .header { display: flex; justify-content: space-between; align-items: flex-start; border-bottom: 2px solid #e2e8f0; padding-bottom: 16px; margin-bottom: 24px; }
        .title { font-size: 20px; font-weight: 700; margin: 0; }
        .subtitle { font-size: 13px; color: #64748b; margin-top: 4px; }
        .badge { display: inline-block; padding: 4px 10px; border-radius: 999px; font-size: 12px; font-weight: 600; }
        .badge-credit { background: #dcfce7; color: #166534; }
        .badge-debit { background: #fee2e2; color: #991b1b; }
        .amount-box { background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px; padding: 16px; margin-bottom: 24px; display: flex; justify-content: space-between; align-items: center; }
        .amount-val { font-size: 24px; font-weight: 700; }
        table { width: 100%; border-collapse: collapse; font-size: 14px; }
        th, td { padding: 10px 0; border-bottom: 1px solid #f1f5f9; text-align: left; }
        th { color: #64748b; font-weight: 500; width: 40%; }
        td { font-weight: 600; text-align: right; }
        .actions { max-width: 720px; margin: 0 auto 16px; display: flex; justify-content: space-between; }
        .btn { padding: 8px 16px; border-radius: 8px; font-size: 13px; font-weight: 600; cursor: pointer; text-decoration: none; border: 1px solid #cbd5e1; background: #fff; color: #0f172a; }
        .btn-primary { background: #0f172a; color: #fff; border-color: #0f172a; }
        @media print {
            body { background: #fff; padding: 0; }
            .actions { display: none; }
            .sheet { border: none; padding: 0; }
        }
    </style>
</head>
<body>
    <div class="actions">
        <a href="{{ route('admin.v2.finance.ledger.show', $mutation) }}" class="btn">Kembali</a>
        <button type="button" id="print-ledger-btn" class="btn btn-primary">Cetak / Simpan PDF</button>
    </div>

    <div class="sheet">
        <div class="header">
            <div>
                <h1 class="title">Bukti Jurnal Ledger & Mutasi Saldo</h1>
                <div class="subtitle">Fill Bill Back-Office &bull; ID Mutasi #{{ $mutation->id }}</div>
            </div>
            <span class="badge {{ $mutation->type === 'credit' ? 'badge-credit' : 'badge-debit' }}">
                {{ $mutation->type === 'credit' ? 'CREDIT (MASUK)' : 'DEBIT (KELUAR)' }}
            </span>
        </div>

        <div class="amount-box">
            <span style="font-size: 13px; color: #64748b; font-weight: 600;">Nominal Mutasi</span>
            <span class="amount-val">
                {{ $mutation->type === 'credit' ? '+' : '-' }}{{ $mutation->amount_cents instanceof \App\Domain\Shared\ValueObjects\Money ? $mutation->amount_cents->format() : 'Rp '.number_format(($mutation->amount_cents ?? 0) / 100, 0, ',', '.') }}
            </span>
        </div>

        <table>
            <tr>
                <th>Pemilik Dompet</th>
                <td>{{ $mutation->wallet?->user?->name ?? '-' }}</td>
            </tr>
            <tr>
                <th>Saldo Sebelum</th>
                <td>{{ $mutation->balance_before_cents instanceof \App\Domain\Shared\ValueObjects\Money ? $mutation->balance_before_cents->format() : 'Rp '.number_format(($mutation->balance_before_cents ?? 0) / 100, 0, ',', '.') }}</td>
            </tr>
            <tr>
                <th>Saldo Sesudah</th>
                <td>{{ $mutation->balance_after_cents instanceof \App\Domain\Shared\ValueObjects\Money ? $mutation->balance_after_cents->format() : 'Rp '.number_format(($mutation->balance_after_cents ?? 0) / 100, 0, ',', '.') }}</td>
            </tr>
            <tr>
                <th>Tipe Referensi</th>
                <td>{{ strtoupper((string) ($mutation->reference_type ?? '-')) }}</td>
            </tr>
            <tr>
                <th>ID Referensi</th>
                <td>{{ $mutation->reference_id ?? '-' }}</td>
            </tr>
            <tr>
                <th>Deskripsi</th>
                <td>{{ $mutation->description ?? '-' }}</td>
            </tr>
            <tr>
                <th>Waktu Tercatat</th>
                <td>{{ $mutation->created_at ? $mutation->created_at->timezone('Asia/Jakarta')->format('d M Y H:i:s').' WIB' : '-' }}</td>
            </tr>
        </table>
    </div>
    <script nonce="{{ request()->attributes->get('csp_nonce') }}">
        document.getElementById('print-ledger-btn')?.addEventListener('click', function () {
            window.print();
        });
    </script>
</body>
</html>
