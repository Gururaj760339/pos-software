<!DOCTYPE html>
<html>
    <head>
        <meta charset="utf-8">
        <style>
            body { font-family: sans-serif; margin: 0; }
            .labels { display: flex; flex-wrap: wrap; }
            .label { width: 33%; box-sizing: border-box; padding: 8px; text-align: center; border: 1px solid #ccc; }
            .label img { max-width: 100%; }
            .label .name { font-size: 11px; margin-top: 4px; }
            .label .code { font-size: 10px; color: #444; }
        </style>
    </head>
    <body>
        <div class="labels">
            @foreach ($labels as $label)
                <div class="label">
                    <img src="data:image/png;base64,{{ $label['image'] }}" alt="{{ $label['barcode'] }}">
                    <div class="name">{{ $label['name'] }}</div>
                    <div class="code">{{ $label['barcode'] }}</div>
                </div>
            @endforeach
        </div>
    </body>
</html>
