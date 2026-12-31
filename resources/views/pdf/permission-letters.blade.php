<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Surat Keterangan - {{ $institution->name }}</title>
    <style>
        @page {
            size: A4;
            margin: 18mm 20mm 16mm 20mm;
        }
        * {
            box-sizing: border-box;
        }
        body {
            font-family: "Book Antiqua", Palatino, "Palatino Linotype", Georgia, serif;
            font-size: 11pt;
            color: #1e293b;
            line-height: 1.55;
            margin: 0;
            padding: 0;
        }
        .page {
            width: 100%;
            max-height: 260mm;
            overflow: hidden;
            page-break-inside: avoid;
            break-inside: avoid;
        }

        /* ===== KOP SURAT ===== */
        .letterhead {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 16px;
            padding-bottom: 12px;
            border-bottom: 3px double #0f172a;
            margin-bottom: 20px;
        }
        .letterhead-logo {
            width: 56px;
            height: 56px;
            object-fit: contain;
            flex-shrink: 0;
        }
        .letterhead-text {
            flex: 1;
            text-align: center;
        }
        .letterhead-text h1 {
            margin: 0;
            font-size: 13.5pt;
            font-weight: bold;
            letter-spacing: 0.04em;
            text-transform: uppercase;
            color: #0f172a;
            line-height: 1.25;
        }
        .letterhead-text p {
            margin: 2px 0 0;
            font-size: 9.5pt;
            color: #475569;
            line-height: 1.3;
        }

        /* ===== JUDUL & BASMALAH ===== */
        .title-block {
            text-align: center;
            margin: 16px 0 18px;
        }
        .title-block h2 {
            margin: 0;
            font-size: 12.5pt;
            font-weight: bold;
            letter-spacing: 0.05em;
            text-transform: uppercase;
            text-decoration: underline;
            text-underline-offset: 4px;
            color: #0f172a;
        }
        .bismillah {
            text-align: center;
            font-style: italic;
            font-size: 11pt;
            margin: 14px 0 18px;
            color: #0f172a;
        }

        /* ===== ISI SURAT ===== */
        .body-text {
            margin: 0 0 12px;
            text-align: justify;
        }

        /* ===== DATA SANTRI (SEDERHANA & RAPI) ===== */
        table.info {
            width: 100%;
            border-collapse: collapse;
            margin: 12px 0 16px 18px;
        }
        table.info td {
            padding: 3.5px 0;
            vertical-align: top;
            font-size: 11pt;
            color: #0f172a;
        }
        table.info td.label {
            width: 110px;
            color: #1e293b;
        }
        table.info td.sep {
            width: 14px;
            text-align: center;
        }
        .room-inline {
            display: inline-block;
            margin-left: 28px;
        }

        /* ===== BAGIAN TANGGAL & QR CODE ===== */
        .footer-section {
            margin-top: 26px;
            display: flex;
            justify-content: flex-end;
        }
        .signature-area {
            text-align: center;
            width: 220px;
        }
        .issue-date {
            margin: 0 0 10px;
            font-size: 11pt;
            color: #0f172a;
        }
        .qr-card {
            display: inline-block;
            padding: 8px 8px 6px;
            border-radius: 14px;
            border: 1px solid #cbd5e1;
            background: linear-gradient(180deg, #ffffff 0%, #f8fafc 100%);
            box-shadow: 0 3px 10px rgba(15, 23, 42, 0.06);
        }
        .qr-frame {
            width: 138px;
            height: 138px;
            margin: 0 auto;
            border-radius: 8px;
            overflow: hidden;
            background: #ffffff;
        }
        .qr-frame svg,
        .qr-frame img {
            width: 100%;
            height: 100%;
            display: block;
        }
        .qr-caption {
            margin-top: 5px;
            font-size: 8pt;
            font-weight: bold;
            letter-spacing: 0.06em;
            text-transform: uppercase;
            color: #1e3a8a;
        }
    </style>
</head>
<body>
    @php
        use DefectiveCode\QrCode\Encoder\EncodeOptions;
        use DefectiveCode\QrCode\Encoder\Encoders;
        use DefectiveCode\QrCode\Encoder\Render\CircleBall;
        use DefectiveCode\QrCode\Encoder\Render\Color;
        use DefectiveCode\QrCode\Encoder\Render\Eye;
        use DefectiveCode\QrCode\Encoder\Render\EyeFill;
        use DefectiveCode\QrCode\Encoder\Render\Fill;
        use DefectiveCode\QrCode\Encoder\Render\LeafModule;
        use DefectiveCode\QrCode\Encoder\Render\LinearGradient;
        use DefectiveCode\QrCode\Encoder\Render\Logo;
        use DefectiveCode\QrCode\Encoder\Render\Renderers;
        use DefectiveCode\QrCode\Encoder\Render\RoundedFrame;
        use DefectiveCode\QrCode\Encoder\Render\Stop;
        use DefectiveCode\QrCode\Encoder\Render\Style;
        use DefectiveCode\QrCode\Shared\ErrorCorrection;

        $logoPath = public_path('images/logo.png');
        $hasLogo = is_file($logoPath);
        $logoBase64 = $hasLogo ? base64_encode(file_get_contents($logoPath)) : null;

        // QR Code Modern: Linear Gradient + LeafModule + RoundedFrame/CircleBall + Logo
        $qrStyle = new Style(
            size: 360,
            margin: 4,
            module: new LeafModule(0.85),
            eye: new Eye(new RoundedFrame, new CircleBall),
            fill: new Fill(
                foreground: new LinearGradient(
                    [
                        new Stop(0, Color::hex('#0f172a')),
                        new Stop(0.55, Color::hex('#1e3a8a')),
                        new Stop(1, Color::hex('#0284c7')),
                    ],
                    45,
                ),
                background: Color::hex('#ffffff'),
                eye: new EyeFill(
                    frame: Color::hex('#0f172a'),
                    ball: Color::hex('#0369a1'),
                ),
            ),
            logo: $hasLogo
                ? Logo::fromPath($logoPath, scale: 0.22, padding: 0)
                : null,
        );

        $qrEncoder = Encoders::make();
        $qrRenderer = Renderers::for('svg');
        $qrOptions = new EncodeOptions(ErrorCorrection::High);
    @endphp

    @foreach ($letters as $letter)
        @php
            $p = $letter->permission;
            $santri = $p?->santri;
            $isSick = (bool) $p?->is_sick;

            $jenisSurat = $isSick ? 'SAKIT' : 'IZIN';
            $jenisTeks = $isSick ? 'sakit' : 'izin';

            // Detail alasan (disesuaikan dengan data yang tersedia)
            $detailAlasan = $isSick
                ? ($p?->serviceType?->name ?? $p?->note_necessity ?? null)
                : ($p?->permissionType?->name ?? $p?->note_necessity ?? null);

            $effectiveDateLabel = $letter->effective_date?->locale('id')->translatedFormat('d F Y')
                ?? $letter->effective_date?->format('d/m/Y')
                ?? '—';

            $issueDateLabel = ($letter->created_at ?? now())->locale('id')->translatedFormat('d F Y');

            $verifyUrl = $service->verificationUrl($letter);
            $matrix = $qrEncoder->encode($verifyUrl, $qrOptions);
            $qrSvg = $qrRenderer->render($matrix, $qrStyle);
        @endphp

        <div class="page">
            {{-- KOP SURAT --}}
            <div class="letterhead">
                @if ($logoBase64)
                    <img src="data:image/png;base64,{{ $logoBase64 }}" alt="Logo" class="letterhead-logo">
                @endif
                <div class="letterhead-text">
                    <h1>Pondok Pesantren Annuqayah Latee</h1>
                    <p>Guluk-Guluk, Sumenep, Jawa Timur · Tujuan: {{ $letter->formalInstitution?->name ?? $institution->name }}</p>
                </div>
            </div>

            {{-- JUDUL --}}
            <div class="title-block">
                <h2>SURAT KETERANGAN {{ $jenisSurat }}</h2>
            </div>

            <div class="bismillah">
                Bismillāhiarraḥmāniarraḥīm
            </div>

            <p class="body-text">
                Yang bertandatangan dibawah ini Pengurus Pondok Pesantren Annuqayah Latee menerangkan bahwa:
            </p>

            {{-- DATA SANTRI --}}
            <table class="info">
                <tr>
                    <td class="label">Nama</td>
                    <td class="sep">:</td>
                    <td><strong>{{ $santri?->name ?? '—' }}</strong></td>
                </tr>
                <tr>
                    <td class="label">Alamat</td>
                    <td class="sep">:</td>
                    <td>{{ $santri?->address ?? '—' }}</td>
                </tr>
                <tr>
                    <td class="label">Kelas</td>
                    <td class="sep">:</td>
                    <td>{{ $santri?->formalInstitutionClass?->name ?? '—' }}</td>
                </tr>
                <tr>
                    <td class="label">Rayon</td>
                    <td class="sep">:</td>
                    <td>
                        {{ $santri?->area?->name ?? '—' }}
                        <span class="room-inline">Nomor : {{ $santri?->room_number ?? '—' }}</span>
                    </td>
                </tr>
                <tr>
                    <td class="label">Terhitung</td>
                    <td class="sep">:</td>
                    <td>{{ $effectiveDateLabel }}</td>
                </tr>
            </table>

            <p class="body-text">
                tidak dapat mengikuti kegiatan belajar mengajar (KBM) disebabkan {{ $jenisTeks }}@if ($detailAlasan) <strong>({{ $detailAlasan }})</strong>@endif. Oleh karena itu, kami memohon kesudian Bapak untuk memberikan izin kepada siswa tersebut di atas.
            </p>

            <p class="body-text">
                Demikian surat keterangan ini, atas perhatian dan kebijaksanaannya kami sampaikan terima kasih.
            </p>

            {{-- TANGGAL & QR CODE DI SEBELAH KANAN --}}
            <div class="footer-section">
                <div class="signature-area">
                    <p class="issue-date">Guluk-guluk, {{ $issueDateLabel }}</p>
                    <div class="qr-card">
                        <div class="qr-frame">
                            {!! $qrSvg !!}
                        </div>
                        <div class="qr-caption">Pindai Verifikasi</div>
                    </div>
                </div>
            </div>
        </div>

        @if (! $loop->last)
            @pageBreak
        @endif
    @endforeach
</body>
</html>