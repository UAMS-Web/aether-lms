{{-- What a lesson or topic that linear progression still locks shows in its place. A site overrides it at resources/views/vendor/aether-lms/locked.blade.php. --}}
<h1>{{ $page_title }} is not open yet</h1>
<p>{{ $course_title }} opens its lessons in order. Finish
    @if ($locked_by_url)<a href="{{ $locked_by_url }}">{{ $locked_by_title }}</a>@else{{ $locked_by_title }}@endif
    first, then come back to this one.</p>
@unless ($signed_in)
    <p><a href="{{ $login_url }}">Sign in</a> to pick up where you left off.</p>
@endunless
@if ($course_url)
    <p><a href="{{ $course_url }}">Go to {{ $course_title }}</a></p>
@endif
