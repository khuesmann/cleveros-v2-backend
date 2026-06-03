<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8"/>
    <title>Bestellung</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #1a1a1a; padding: 40px; }

        .letterhead { width: 100%; border-collapse: collapse; margin-bottom: 20px; }
        .letterhead td { vertical-align: top; }
        .logo { max-width: 180px; max-height: 60px; }
        .sender-line { font-size: 9px; color: #555; margin-bottom: 6px; border-bottom: 1px solid #ccc; padding-bottom: 4px; }
        .recipient { line-height: 1.6; }
        .right-col { text-align: right; font-size: 10px; line-height: 1.7; white-space: pre-wrap; }

        .doc-header { width: 100%; border-collapse: collapse; margin-bottom: 16px; border-top: 1px solid #ccc; border-bottom: 1px solid #ccc; padding: 8px 0; }
        .doc-title { font-size: 16px; font-weight: bold; }
        .doc-meta { text-align: right; font-size: 10px; line-height: 1.8; }

        .tbl { width: 100%; border-collapse: collapse; margin-bottom: 16px; font-size: 10px; }
        .tbl thead tr { background: #e8e8e8; }
        .tbl th { padding: 5px 8px; text-align: left; font-weight: bold; }
        .tbl td { padding: 5px 8px; border-bottom: 1px solid #eee; }

        .footer { font-size: 9px; color: #444; border-top: 1px solid #ccc; padding-top: 10px; line-height: 1.6; margin-top: 16px; }
    </style>
</head>
<body>

<table class="letterhead">
    <tr>
        <td width="55%">
            @if($template->sender_address_line)
                <div class="sender-line">{{ $template->sender_address_line }}</div>
            @endif
            <div class="recipient">
                <strong>{{ $goodsIn->supplier->name }}</strong>
            </div>
        </td>
        <td width="45%">
            @if($logoPath)
                <div style="text-align: right; margin-bottom: 8px;">
                    <img src="{{ $logoPath }}" class="logo" alt="Logo" />
                </div>
            @endif
            @if($template->right_column_content)
                <div class="right-col">{!! nl2br(e($template->right_column_content)) !!}</div>
            @endif
        </td>
    </tr>
</table>

<table class="doc-header">
    <tr>
        <td><div class="doc-title">Bestellung Nr. {{ $goodsIn->id }}</div></td>
        <td class="doc-meta">
            Datum: {{ $today }}<br>
            @if($goodsIn->planned_delivery_date)
                Gewünschtes Lieferdatum: {{ $goodsIn->planned_delivery_date->format('d.m.Y') }}
            @endif
        </td>
    </tr>
</table>

<table class="tbl">
    <thead>
        <tr>
            <th width="40px">Pos.</th>
            <th width="90px">Artikel-Nr.</th>
            <th>Artikel</th>
            <th width="100px">Menge</th>
        </tr>
    </thead>
    <tbody>
        @foreach($rows as $row)
        <tr>
            <td>{{ $row['pos'] }}</td>
            <td>{{ $row['article_number'] }}</td>
            <td>{{ $row['name'] }}</td>
            <td>{{ $row['amount'] }}</td>
        </tr>
        @endforeach
    </tbody>
</table>

@if($template->info_text)
<div class="footer">{!! nl2br(e($template->info_text)) !!}</div>
@endif

</body>
</html>
