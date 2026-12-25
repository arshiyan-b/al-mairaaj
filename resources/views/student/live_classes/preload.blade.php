{{--
    Ask for the page's code and data straight away, side by side. Without this
    the browser only asks for the data after the code has arrived and started.
    Expects $page (file in React-student/pages) and $url (its API address).
--}}
@push('head')
    <link rel="modulepreload" href="{{ Vite::asset("resources/js/React-student/pages/{$page}.jsx") }}">
    <script>
        window.__early = { url: @json($url), response: fetch(@json($url), { headers: { Accept: 'application/json' }, credentials: 'same-origin' }) };
        window.__early.response.catch(function () {}); // the page reports it
        window.__flash = { success: @json(session('success')), error: @json(session('error')) };
    </script>
@endpush
