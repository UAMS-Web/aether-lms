@extends('statamic::layout')
@section('title', $title)

@section('content')
    <div class="lms-reports">
        <h1>{{ $title }}</h1>
        <p><a href="{{ $index_url }}">LMS reports</a></p>

        @if (session('success'))
            <p role="status">{{ session('success') }}</p>
        @endif

        @if ($reviews === [])
            <p>No quiz attempt is waiting for a mark.</p>
        @else
            @foreach ($reviews as $review)
                <section aria-labelledby="lms-review-{{ $review['id'] }}">
                    <h2 id="lms-review-{{ $review['id'] }}">{{ $review['quiz_title'] }}: {{ $review['learner'] }}</h2>
                    <p>{{ $review['email'] }} submitted {{ $review['submitted_at'] }}. Choice questions scored {{ $review['percentage'] }}%.@if ($review['pass_percent'] !== null) The pass mark is {{ $review['pass_percent'] }}%.@endif</p>
                    <dl>
                        @foreach ($review['answers'] as $question => $answer)
                            <dt>{{ $question }}</dt>
                            <dd>{{ $answer }}</dd>
                        @endforeach
                    </dl>
                    <form method="post" action="{{ $review['mark_url'] }}">
                        @csrf
                        <label for="lms-mark-{{ $review['id'] }}">Mark (%)</label>
                        <input id="lms-mark-{{ $review['id'] }}" name="percentage" type="number" min="0" max="100" step="0.01" required>
                        <button type="submit">Record mark</button>
                    </form>
                </section>
            @endforeach
        @endif
    </div>
@stop
