<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $name }}</title>
    <style>
        body {
            font-family: system-ui, -apple-system, "Segoe UI", Roboto, Arial, sans-serif;
            background: #eef3f8;
            color: #0f172a;
            margin: 0;
            display: grid;
            place-items: center;
            min-height: 100vh;
        }

        main {
            text-align: center;
            padding: 2rem;
        }

        h1 {
            margin: 0 0 .5rem;
        }

        p {
            color: #6b7280;
        }

        a {
            color: #2b63b7;
        }
    </style>
</head>

<body>
    <main>
        <h1>{{ $name }}</h1>
        <p>Click the chat button in the corner to talk to our assistant.</p>
        <p><a href="{{ url('admin/login') }}">Admin panel</a></p>
    </main>

    <script src="{{ asset('assets/js/chatbot.js') }}" @if(!empty($key)) data-bot-key="{{ $key }}" @endif defer>
    </script>
</body>

</html>
