{{-- The document a page the add-on draws by itself is placed in when the site has no layout. A site overrides it at resources/views/vendor/aether-lms/standalone.blade.php. --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ $title }}</title>
    @if (config('aether-lms.views.stylesheet', true) !== false)
        <link rel="stylesheet" href="{{ \UAMSWeb\Aether\Lms\Views\Stylesheet::url() }}">
    @endif
</head>
<body>
    <main class="lms lms-page lms-{{ $lms_view }}">
        {!! $lms_content !!}
    </main>
</body>
</html>
