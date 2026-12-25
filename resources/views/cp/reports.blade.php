@extends('statamic::layout')
@section('title', $title)

@section('content')
    <div class="lms-reports">
        <h1>{{ $title }}</h1>
        <p><a href="{{ $reviews_url }}">Quiz attempts to review</a></p>

        <form method="get" action="{{ $index_url }}">
            <label for="lms-reports-course">Course</label>
            <select id="lms-reports-course" name="course">
                <option value="">Choose a course</option>
                @foreach ($courses as $course)
                    <option value="{{ $course['id'] }}" @selected($course['id'] === $course_id)>{{ $course['title'] }}</option>
                @endforeach
            </select>
            <button type="submit">Show</button>
        </form>

        @if ($course_id !== null)
            <h2>{{ $course_title }}</h2>
            <p>{{ $total }} {{ $total === 1 ? 'learner' : 'learners' }}. <a href="{{ $export_url }}">Download as CSV</a></p>
            @if ($rows === [])
                <p>No one is enrolled in this course.</p>
            @else
                <table>
                    <thead>
                        <tr>
                            <th scope="col">Learner</th>
                            <th scope="col">Email</th>
                            <th scope="col">Enrolled</th>
                            <th scope="col">Progress</th>
                            <th scope="col">Best quiz</th>
                            <th scope="col">Completed</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($rows as $row)
                            <tr>
                                <td>{{ $row['learner'] }}</td>
                                <td>{{ $row['email'] }}</td>
                                <td>{{ $row['enrolled_at'] }}</td>
                                <td>{{ $row['progress'] }}%</td>
                                <td>{{ $row['best_quiz'] !== null ? $row['best_quiz'].'%' : '' }}</td>
                                <td>{{ $row['completed_at'] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                @if ($pages > 1)
                    <nav aria-label="Report pages">
                        @if ($page > 1)<a href="{{ $index_url }}?course={{ urlencode($course_id) }}&amp;page={{ $page - 1 }}">Previous page</a>@endif
                        <span>Page {{ $page }} of {{ $pages }}</span>
                        @if ($page < $pages)<a href="{{ $index_url }}?course={{ urlencode($course_id) }}&amp;page={{ $page + 1 }}">Next page</a>@endif
                    </nav>
                @endif
            @endif
        @endif
    </div>
@stop
