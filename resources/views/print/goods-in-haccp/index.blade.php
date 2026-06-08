<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8"/>
    <title>HACCP Wareneingang</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #1a1a1a; padding: 40px; }
        h2 { font-size: 15px; font-weight: bold; border-bottom: 2px solid #333; padding-bottom: 6px; margin-bottom: 16px; }
        h4 { font-size: 11px; font-weight: bold; margin: 14px 0 5px; }
        .tbl { width: 100%; border-collapse: collapse; margin-bottom: 10px; }
        .tbl td, .tbl th { padding: 4px 8px; border: 1px solid #ddd; font-size: 10px; }
        .tbl th { text-align: left; background: #f0f0f0; font-weight: 600; width: 220px; }
        .warning { text-align: center; font-weight: bold; font-size: 10px; border: 1px solid #999; padding: 8px; margin-top: 16px; line-height: 1.6; }
        .footer-tbl { width: 100%; border-collapse: collapse; margin-top: 24px; }
        .footer-tbl td { padding: 3px 0; font-size: 10px; width: 33%; }
    </style>
</head>
<body>

<h2>HACCP Wareneingang — Goods In #{{ $goodsIn->id }}</h2>

@php
    $yn = fn($v) => $v === true ? 'Ja' : ($v === false ? 'Nein' : '—');
    $vc = $haccp->view_control ?? [];
@endphp

<table class="tbl">
    <tr><th>Lieferant</th><td>{{ $haccp->supplier?->name ?? $goodsIn->supplier?->name ?? '—' }}</td></tr>
    <tr><th>Lieferschein</th><td>{{ $haccp->delivery_slip ?? '—' }}</td></tr>
    <tr><th>Lieferdatum</th><td>{{ $goodsIn->delivery_date?->format('d.m.Y') ?? '—' }}</td></tr>
</table>

<h4>Gelieferte Artikel</h4>
<table class="tbl">
    <thead>
        <tr>
            <th style="width:30px">#</th>
            <th>Artikel</th>
            <th style="width:130px">Menge</th>
        </tr>
    </thead>
    <tbody>
        @foreach($goodsIn->articles as $i => $article)
        <tr>
            <td>{{ $i + 1 }}</td>
            <td>{{ $article->article->articleName?->name ?? '—' }}</td>
            <td>
                {{ $article->delivered_quantity }} {{ $article->article->weight_unit }}
                @if($article->article->packagingName)
                    ({{ $article->amount_of_units }} {{ $article->article->packagingName->name }})
                @endif
            </td>
        </tr>
        @endforeach
    </tbody>
</table>

<h4>Sichtkontrolle</h4>
<table class="tbl">
    <tr><th>1. Ist der Fremd-LKW sauber?</th><td>{{ $yn($vc['is_truck_clean'] ?? null) }}</td></tr>
    <tr><th>2. Ware und Verpackungen frei von Verunreinigungen?</th><td>{{ $yn($vc['is_packaging_clean'] ?? null) }}</td></tr>
    <tr><th>3. Ware und Verpackung unbeschädigt?</th><td>{{ $yn($vc['is_damaged'] ?? null) }}</td></tr>
    <tr><th>4. Kennzeichnung der Ware richtig?</th><td>{{ $yn($vc['is_labeled_correctly'] ?? null) }}</td></tr>
    <tr><th>5. MHD stimmt mit Lieferschein überein?</th><td>{{ $yn($vc['is_mhd_correct'] ?? null) }}</td></tr>
    <tr><th>6. Ware sieht produkttypisch aus (Geruch, Farbe)?</th><td>{{ $yn($vc['is_looking_typically'] ?? null) }}</td></tr>
</table>

<h4>Temperaturkontrolle <span style="font-weight:400">(max. +7 °C kühlpflichtig / max. -18 °C tiefkühlpflichtig)</span></h4>
<table class="tbl">
    <tr><th>Temperatur Laderaum (°C)</th><td>{{ $haccp->temperature_cargo ?? '—' }}</td></tr>
    <tr><th>Temperatur zwischen der Ware (°C)</th><td>{{ $haccp->temperature_between_goods ?? '—' }}</td></tr>
</table>

@if($haccp->bio !== null)
@php $bio = $haccp->bio; @endphp
<h4>BIO-Kontrolle</h4>
<table class="tbl">
    <tr><th>1. Kennzeichnung BIO/Organic am Produkt vorhanden?</th><td>{{ $yn($bio['bio_labeling_correct'] ?? null) }}</td></tr>
    <tr><th>2. Mengenabgleich richtig?</th><td>{{ $yn($bio['bio_amounts_correct'] ?? null) }}</td></tr>
</table>
@endif

<div class="warning">
    Bei Abweichungen z.B. Verpackungen offen, Temperaturabweichungen, Verschmutzte Verpackungen, unvollständig etc.<br>
    WARE SPERREN, DOKUMENTIEREN UND INFO AN PL/QS
</div>

<table class="footer-tbl">
    <tr>
        <td>Datum: <u>{{ $haccp->updated_at?->format('d.m.Y') ?? '—' }}</u></td>
        <td>Uhrzeit: <u>{{ $haccp->updated_at?->format('H:i') ?? '—' }}</u></td>
        <td>Mitarbeiter: <u>{{ $haccp->user?->name ?? '—' }}</u></td>
    </tr>
</table>

</body>
</html>
