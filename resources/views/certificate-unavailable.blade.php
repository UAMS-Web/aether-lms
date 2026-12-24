{{-- The page shown when a certificate's PDF could not be rendered, such as when the server's browser is missing. It is given the course title. A site overrides it at resources/views/vendor/aether-lms/certificate-unavailable.blade.php. --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>Certificate unavailable</title>
</head>
<body>
    <main class="lms-certificate-unavailable">
        <h1>Your certificate for {{ $course_title }} could not be prepared</h1>
        <p>Your certificate is issued and safe, but its PDF could not be made just now. Try again in a minute, and tell the site's staff if it keeps failing.</p>
    </main>
</body>
</html>
