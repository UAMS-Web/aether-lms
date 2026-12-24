{{-- What a lesson, topic or course action shows a user who may not view its course. A site overrides it at resources/views/vendor/aether-lms/not-enrolled.blade.php. --}}
@isset($page_title)
    <h1>{{ $page_title }} is part of {{ $course_title }}</h1>
@else
    <h1>Enrolling in {{ $course_title }}</h1>
@endisset
@if ($access_mode === 'closed')
    <p>Only learners enrolled by staff can view this course. Contact the course's staff if you need access.</p>
@elseif ($signed_in)
    <p>Enroll in the course to view its lessons and topics.</p>
@else
    <p>Sign in and enroll in the course to view its lessons and topics.</p>
@endif
@include('aether-lms::enroll')
@if ($course_url)
    <p><a href="{{ $course_url }}">Go to {{ $course_title }}</a></p>
@endif
