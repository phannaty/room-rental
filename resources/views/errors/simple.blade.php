{{-- Both languages at once, and no files from the build: this must work when nothing else does. --}}
<!DOCTYPE html>
<html lang="km">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Serei Rooms</title>
    <style>
        body { margin: 0; min-height: 100vh; display: grid; place-items: center; background: #f3f6fa; color: #0f2854; font-family: 'Noto Sans Khmer', 'Khmer OS', system-ui, sans-serif; line-height: 1.75; }
        main { max-width: 26rem; margin: 1rem; padding: 1.5rem; background: #fff; border: 1px solid #d5dce7; border-radius: .75rem; }
        h1 { margin: 0; font-size: 1.5rem; }
        p { margin: .25rem 0 0; }
        section + section { margin-top: 1.25rem; padding-top: 1.25rem; border-top: 1px solid #d5dce7; }
    </style>
</head>
<body>
    <main>
        @foreach (['km', 'en'] as $language)
            <section lang="{{ $language }}">
                <h1>{{ __("messages.{$key}_title", [], $language) }}</h1>
                <p>{{ __("messages.{$key}_text", [], $language) }}</p>
            </section>
        @endforeach
    </main>
</body>
</html>
