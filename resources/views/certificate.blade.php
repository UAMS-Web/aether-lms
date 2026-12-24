{{-- An issued certificate, rendered to PDF on US Letter, landscape. A site overrides it at resources/views/vendor/aether-lms/certificate.blade.php; keep the lang attribute, the title and the headings, which make the PDF accessible. --}}
<!DOCTYPE html>
<html lang="{{ $lang }}">
<head>
    <meta charset="utf-8">
    <title>{{ $heading }}: {{ $course_title }}</title>
    <style>
        @page { size: letter landscape; margin: 0; }
        html, body { margin: 0; padding: 0; }
        body { font-family: Arial, Helvetica, sans-serif; color: #1a1a1a; }
        .lms-certificate { box-sizing: border-box; width: 11in; height: 8.5in; padding: 0.5in; }
        .lms-certificate-frame { box-sizing: border-box; height: 100%; border: 3px double #9d2235; padding: 0.5in 0.75in; text-align: center; display: flex; flex-direction: column; justify-content: center; }
        .lms-certificate-logo { max-height: 0.9in; max-width: 3in; margin: 0 auto 0.2in; }
        h1 { color: #9d2235; font-size: 34pt; margin: 0 0 0.25in; }
        p { font-size: 14pt; margin: 0 0 0.12in; }
        .lms-certificate-learner { display: inline-block; font-size: 26pt; font-weight: bold; margin: 0.05in 0; }
        .lms-certificate-course { font-style: italic; font-size: 17pt; }
        .lms-certificate-code { margin-top: auto; font-size: 9pt; color: #555; }
    </style>
</head>
<body>
    <main class="lms-certificate">
        <div class="lms-certificate-frame">
            @if ($logo)
                <img class="lms-certificate-logo" src="{{ $logo }}" alt="">
            @endif
            <h1>{{ $heading }}</h1>
            @foreach ($paragraphs as $paragraph)
                <p>{!! $paragraph !!}</p>
            @endforeach
            <p class="lms-certificate-code">Verification code {{ $code }}, checked at {{ $verify_url }}</p>
        </div>
    </main>
</body>
</html>
