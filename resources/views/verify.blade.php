{{-- The public page that says whether a certificate's verification code is valid. It is given the code, whether it is valid, and for a valid one the course title and completion date: never the learner's name or anything else about them. A site overrides it at resources/views/vendor/aether-lms/verify.blade.php. --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>Certificate verification</title>
</head>
<body>
    <main class="lms-certificate-verify">
        <h1>Certificate verification</h1>
        @if ($valid)
            <p>The certificate with code <code>{{ $code }}</code> is valid.</p>
            <dl>
                <dt>Course</dt>
                <dd>{{ $course_title }}</dd>
                <dt>Completed on</dt>
                <dd lang="{{ $completed_lang }}">{{ $completed_on }}</dd>
            </dl>
        @else
            <p>No certificate has the code <code>{{ $code }}</code>. Check that it was typed as printed on the certificate.</p>
        @endif
    </main>
</body>
</html>
