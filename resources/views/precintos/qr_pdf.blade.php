<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Marcacion QR</title>
    <style>
        @page { margin: 16px; }
        * { box-sizing: border-box; }
        body { color: #111827; font-family: DejaVu Sans, sans-serif; margin: 0; }
        .sheet { page-break-after: always; width: 100%; }
        .sheet:last-child { page-break-after: auto; }
        table.grid { border-collapse: collapse; table-layout: fixed; width: 100%; }
        table.grid td { padding: 6px; vertical-align: top; width: 50%; }
        .label { border: 1px solid #9ca3af; border-radius: 8px; display: block; height: 400px; overflow: hidden; padding: 14px; page-break-inside: avoid; text-align: center; }
        .brand { height: 52px; position: relative; }
        .brand img { height: 38px; object-fit: contain; position: absolute; right: 0; top: 0; width: 88px; }
        .brand-name { font-size: 8px; font-weight: bold; line-height: 1.15; margin-right: 94px; padding-top: 8px; text-align: right; }
        .qr-wrap { margin-top: 20px; text-align: center; }
        .qr { height: 220px; width: 220px; }
        .marking { border-top: 2px solid #111827; font-size: 18px; font-weight: bold; letter-spacing: .04em; margin: 14px auto 0; padding-top: 8px; word-break: break-word; }
    </style>
</head>
<body>
@php
    $logoPath = public_path('images/logogle.png');
    $logoData = is_file($logoPath) ? base64_encode(file_get_contents($logoPath)) : null;
    // Cuatro etiquetas por hoja en cuadricula de 2 filas x 2 columnas.
    $sheets = array_chunk($labels->values()->all(), 4);
@endphp

@foreach($sheets as $sheet)
    <div class="sheet">
        <table class="grid">
            @foreach(array_chunk($sheet, 2) as $row)
                <tr>
                    @foreach($row as $label)
                        <td>
                            <div class="label">
                                <div class="brand">
                                    @if($logoData)
                                        <img src="data:image/png;base64,{{ $logoData }}" alt="Logo">
                                    @endif
                                    <div class="brand-name">Grupo Logistico<br>Especializado</div>
                                </div>
                                <div class="qr-wrap">
                                    <img class="qr" src="{{ $label['data_uri'] }}" alt="Codigo QR">
                                </div>
                                <div class="marking">{{ $label['serial'] }}</div>
                            </div>
                        </td>
                    @endforeach
                </tr>
            @endforeach
        </table>
    </div>
@endforeach
</body>
</html>
