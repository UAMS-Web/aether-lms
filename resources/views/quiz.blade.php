{{-- The quiz the `lms_quiz` tag renders. A site overrides it at resources/views/vendor/aether-lms/quiz.blade.php. --}}
<div class="lms-quiz" data-quiz="{{ $quiz_id }}">
    <h2 class="lms-quiz__title">{{ $quiz_title }}</h2>

    {{-- The result of the submission just made --}}
    @if ($result && $result['status'] !== 'refused')
        <div class="lms-quiz__result" data-status="{{ $result['status'] }}">
            @if ($result['status'] === 'pending')
                <p>Your answers are waiting for review. Your score on the questions scored so far is {{ $result['percent'] }}%; your result is final once staff review your written answers.</p>
            @elseif ($result['status'] === 'passed')
                <p>You passed with {{ $result['percent'] }}%.</p>
            @else
                <p>You did not pass. You scored {{ $result['percent'] }}%.</p>
            @endif
            @if ($result['grade'] !== '')
                <p>Grade: {{ $result['grade'] }}</p>
            @endif
            <ol class="lms-quiz__answers">
                @foreach ($result['questions'] as $question)
                    <li data-correct="{{ $question['correct'] ? 'true' : 'false' }}">
                        <p>{{ $question['question'] }}: {{ $question['correct'] ? 'correct' : 'not correct' }}</p>
                        @if ($question['explanation'])
                            <p class="lms-quiz__explanation">{{ $question['explanation'] }}</p>
                        @endif
                    </li>
                @endforeach
            </ol>
        </div>
    @endif

    {{-- How many attempts are left, when the quiz limits them --}}
    @if ($signed_in && $attempt_limit !== null)
        <p class="lms-quiz__attempts">You have used {{ $attempts_used }} of {{ $attempt_limit }} {{ $attempt_limit === 1 ? 'attempt' : 'attempts' }}; {{ $attempts_remaining }} {{ $attempts_remaining === 1 ? 'remains' : 'remain' }}.</p>
    @endif

    {{-- The form, or why the user cannot submit it --}}
    @if ($refusal === 'sign-in')
        <p class="lms-quiz__status"><a href="{{ $login_url }}">Sign in</a> to take this quiz.</p>
    @elseif ($refusal === 'not-enrolled')
        <p class="lms-quiz__status">This quiz is part of {{ $course_title }}. Enroll in the course to take it.</p>
        @include('aether-lms::enroll')
    @elseif ($refusal === 'locked')
        <p class="lms-quiz__status">Finish the lessons before this one to take this quiz.</p>
    @elseif ($refusal === 'limit-reached')
        <p class="lms-quiz__status">You have used every attempt this quiz allows, so you cannot submit it again.</p>
    @else
        @if ($result && ($result['refusal'] ?? null) === 'busy')
            <p class="lms-quiz__status">Your answers were not taken because another submission of this quiz was still being scored. Submit them again.</p>
        @endif
        <form method="POST" action="{{ $submit_url }}" class="lms-quiz__form">
            @csrf
            @foreach ($questions as $question)
                {{-- A choice question groups its options under a legend; a written one labels its single field --}}
                @if ($question['type'] === 'choice')
                    <fieldset class="lms-quiz__question" data-type="{{ $question['type'] }}">
                        <legend class="lms-quiz__question-text">{{ $question['question'] }}</legend>
                        {!! $question['field'] !!}
                        @if ($question['error'])
                            <p class="lms-quiz__error" id="{{ $question['id'] }}-error" role="alert">{{ $question['error'] }}</p>
                        @endif
                    </fieldset>
                @else
                    <div class="lms-quiz__question" data-type="{{ $question['type'] }}">
                        <label class="lms-quiz__question-text" for="{{ $question['id'] }}">{{ $question['question'] }}</label>
                        {!! $question['field'] !!}
                        @if ($question['error'])
                            <p class="lms-quiz__error" id="{{ $question['id'] }}-error" role="alert">{{ $question['error'] }}</p>
                        @endif
                    </div>
                @endif
            @endforeach
            <button type="submit">Submit answers</button>
        </form>
    @endif
</div>
