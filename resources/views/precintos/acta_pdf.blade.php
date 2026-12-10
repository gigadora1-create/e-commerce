<!doctype html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <style>
        @page { margin: 24mm 15mm 22mm; }
        body { font-family: DejaVu Sans, sans-serif; color: #202124; font-size: 10px; }
        .header { border-bottom: 1px solid #1d3557; padding-bottom: 8px; margin-bottom: 16px; }
        .logo { float: right; width: 110px; height: auto; }
        h1 { color: #1d3557; font-size: 17px; margin: 0 0 8px; }
        .meta { line-height: 1.65; }
        table { width: 100%; border-collapse: collapse; margin-top: 16px; }
        th { background: #1d3557; color: #fff; font-weight: bold; }
        th, td { border: 1px solid #9aa4b2; padding: 6px; text-align: left; }
        .total { text-align: right; font-weight: bold; margin-top: 10px; }
        .signatures { margin-top: 32px; page-break-inside: avoid; line-height: 1.9; }
        .signature-line { display: inline-block; width: 250px; border-bottom: 1px solid #333; }
    </style>
</head>
<body>
    <div class="header">
        @if(is_file(public_path('images/logogle.png')))
            <img class="logo" src="{{ public_path('images/logogle.png') }}" alt="Logo">
        @endif
        <h1>Acta de entrega de precintos</h1>
        <div class="meta"><strong>Destinatario:</strong> {{ $recipient }}<br>
            <strong>Solicitante:</strong> {{ $requester }}<br>
            <strong>Fecha:</strong> {{ $date }}</div>
    </div>
    <p>Por medio de la presente se deja constancia de la entrega de sellos de seguridad (precintos).</p>
    <table>
        <thead><tr><th>Destinatario</th><th>Referencia de precinto</th><th>Código de precinto</th></tr></thead>
        <tbody>
        @foreach($movements as $movement)
            <tr>
                <td>{{ $movement->role === \App\Models\PrecintoMovement::ROLE_REGIONAL ? ($movement->destinationCity?->city_name ?: '-') : ($movement->customer?->name ?: $movement->vehicle_plate ?: '-') }}</td>
                <td>{{ $movement->precinto?->product?->description ?: $movement->precinto?->product?->code ?: '-' }}</td>
                <td>{{ $movement->precinto?->serial ?: '-' }}</td>
            </tr>
        @endforeach
        </tbody>
    </table>
    <div class="total">Total precintos: {{ $movements->count() }}</div>
    <div class="signatures">
        <strong>Firma responsable</strong><br><br>
        Nombre: <span class="signature-line"></span><br>
        Cedula: <span class="signature-line"></span><br>
        Teléfono: <span class="signature-line"></span>
    </div>
</body>
</html>
