{{-- The enroll control the `lms_enroll` tag renders. A site overrides it at resources/views/vendor/aether-lms/enroll.blade.php. --}}
<div class="lms-enroll" data-access-mode="{{ $access_mode }}">
    {{-- An open course reads the same for everyone, so its page can be cached --}}
    @if ($access_mode === 'open')
        <p class="lms-enroll__status">{{ $course_title }} is open to everyone; no enrollment is needed.</p>
    @elseif ($enrolled)
        <p class="lms-enroll__status">You are enrolled in {{ $course_title }}.</p>
    @elseif ($access_mode === 'closed')
        <p class="lms-enroll__status">Enrollment in {{ $course_title }} is managed by staff.</p>
    @elseif ($can_enroll)
        <form method="POST" action="{{ $enroll_url }}" class="lms-enroll__form">
            @csrf
            <button type="submit">Enroll in {{ $course_title }}</button>
        </form>
    @else
        <p class="lms-enroll__status"><a href="{{ $login_url }}">Sign in</a> to enroll in {{ $course_title }}.</p>
    @endif
</div>
