{{-- Shared frame for every email. Tables and inline styles, because mail apps ignore most CSS. --}}
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="color-scheme" content="light">
<meta name="supported-color-schemes" content="light">
<title>@yield('title')</title>
</head>
<body style="margin:0; padding:0; background-color:#eaf3f1; font-family:'Segoe UI', Roboto, Helvetica, Arial, sans-serif;">
    {{-- The line shown after the subject in the inbox. --}}
    <div style="display:none; max-height:0; overflow:hidden; opacity:0;">@yield('preview')</div>
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background-color:#eaf3f1;">
        <tr>
            <td align="center" style="padding:32px 12px;">
                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:520px;">
                    <tr>
                        <td style="padding:0 8px 20px;">
                            <a href="{{ url('/') }}" style="color:#0f766e; font-size:22px; font-weight:700; text-decoration:none;">
                                <img src="{{ asset('images/book_logo.png') }}" width="61" height="44" alt="" style="display:inline-block; vertical-align:middle; border:0; margin-right:10px;"><img src="{{ asset('images/AlMairaaj_logo.png') }}" width="154" height="44" alt="Al Mairaaj" style="display:inline-block; vertical-align:middle; border:0;">
                            </a>
                        </td>
                    </tr>
                    <tr>
                        <td style="background-color:#ffffff; border-radius:12px; padding:32px 28px; color:#12302f; font-size:16px; line-height:1.6;">
                            @yield('content')
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:20px 8px 0; color:#4a6664; font-size:13px; line-height:1.6;">
                            @yield('footer')
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
