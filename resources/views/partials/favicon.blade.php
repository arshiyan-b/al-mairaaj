{{-- Square versions of the book logo: browsers squeeze an icon that isn't square. The ?v= makes them fetch a changed icon. --}}
<link rel="icon" type="image/png" sizes="96x96" href="{{ asset('images/favicon-96.png') }}?v={{ @filemtime(public_path('images/favicon-96.png')) }}">
<link rel="apple-touch-icon" href="{{ asset('images/apple-touch-icon.png') }}?v={{ @filemtime(public_path('images/apple-touch-icon.png')) }}">
