{{-- What {{ lms_complete }} renders. A site overrides it at resources/views/vendor/aether-lms/complete.blade.php. --}}
<div class="lms-complete" data-entry="{{ $entry_id }}">
    @if ($completed)
        <p class="lms-complete__status">You have completed this {{ $entry_type }}.</p>
    @elseif (! $signed_in)
        <p class="lms-complete__status"><a href="{{ $login_url }}">Sign in</a> to track your progress.</p>
    @elseif (! $can_view)
        <p class="lms-complete__status">Enroll in the course to track your progress.</p>
    @elseif ($locked)
        <p class="lms-complete__status">Finish @if ($locked_by_url)<a href="{{ $locked_by_url }}">{{ $locked_by_title }}</a>@else{{ $locked_by_title }}@endif first.</p>
    @elseif ($has_quiz)
        <p class="lms-complete__status">Pass the quiz to complete this {{ $entry_type }}.</p>
    @else
        <form method="POST" action="{{ $submit_url }}" class="lms-complete__form">
            @csrf
            <button type="submit">Mark this {{ $entry_type }} complete</button>
        </form>
    @endif
</div>
