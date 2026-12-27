The Antlers tags that put the add-on on a page. `lms_complete`, `lms_progress`, `lms_quiz`, `lms_course_progress`, `lms_outline`, `lms_certificate` and `lms_dashboard` draw something different for each user, so a page that renders any of them is sent with `X-Statamic-Uncacheable` and `Cache-Control: private, no-store`, and the static cache never stores it. `lms_course_list` marks its page only when it lists a `free` or `closed` course, and `lms_enroll` does not mark its page itself: a `free` or `closed` course's own page is kept out of the cache in any case, and the add-on's `course` template keeps every course page out, because it draws `lms_progress` and `lms_outline`. To restyle `lms_enroll`, `lms_complete`, `lms_quiz` or `lms_dashboard`, copy its view from the add-on's `resources/views/` to the site's `resources/views/vendor/aether-lms/`.

## lms_enroll

The enroll control, for a course page. A signed-in user sees an enroll button on a `free` course, a visitor a sign-in link that comes back to the course, and a `closed` course says staff manage its enrollment.

```antlers
{{ lms_enroll }}
```

As a pair it gives: `access_mode`, `signed_in`, `enrolled`, `can_enroll`, `enroll_url`, `login_url`, `course_id`, `course_title` and `course_url`. View: `enroll.blade.php`.

On any page other than the course's own, such as a course catalog, wrap it in `{{ nocache }}...{{ /nocache }}`.

## lms_complete

The completion control, for a lesson or topic page. It takes the page's entry, or `entry="<id>"`.

```antlers
{{ lms_complete }}
{{ lms_complete entry="<lesson id>" }}
```

| Value | Meaning |
| --- | --- |
| `completed` | The user has completed the entry. |
| `signed_in` | Someone is signed in. |
| `can_view` | The user may view the course. |
| `has_quiz` | The entry owns a live quiz, so passing it completes the entry and the button is not offered. |
| `locked`, `locked_by_title`, `locked_by_url` | Linear progression locks the entry, and the lesson to finish first. |
| `entry_type` | `lesson` or `topic`. |
| `submit_url`, `login_url` | Where the button posts, and where to sign in. |
| `refusal` | `locked` or `has-quiz` when the last request to complete it was refused for that reason. |

View: `complete.blade.php`.

## lms_progress

How much of a course the user has completed. It takes the page's course (a course, or a lesson or topic of one), or `course="<id>"`.

```antlers
{{ lms_progress }}%
{{ lms_progress course="<course id>" }}{{ completed }} of {{ total }} lessons{{ /lms_progress }}
```

Alone, it renders the whole percentage. As a pair it gives `percent` (to two decimal places), `completed` and `total`. A course's lessons are the published lessons its *Lessons* field lists that name it as their course. Topics do not count.

## lms_quiz

A quiz form and the learner's result.

```antlers
{{ lms_quiz quiz="<quiz id>" }}
```

A signed-in user who may view the course, and has attempts left, gets the form. A visitor gets a sign-in link, a user who is not enrolled the way to enroll, and a user at the attempt limit a note that none remain. After a submission the tag shows the percentage, pass or fail, the grade and each question's explanation. It has no pair form. View: `quiz.blade.php`.

## lms_course_list

The courses the **Course List** block shows. A pair, drawn once, giving `courses` and `total`. It lists the current site's published courses by title.

```antlers
{{ lms_course_list access_mode="free|closed" limit="6" }}
    {{ courses }}{{ if url }}<a href="{{ url | sanitize }}">{{ title | sanitize }}</a>{{ else }}{{ title | sanitize }}{{ /if }} {{ action }}{{ /courses }}
{{ /lms_course_list }}
```

| Parameter | Meaning |
| --- | --- |
| `access_mode` | One mode, several separated by `\|`, or a list, such as a checkboxes field gives. Unknown modes are ignored; none lists every mode. |
| `limit` | The most courses to list. |

Each course gives `id`, `title`, `url`, `summary`, `access_mode`, `enrolled`, and `action`: `continue` for a `free` or `closed` course the user is enrolled in, `enroll` for a `free` course they are not while enrollment is on, and `view` otherwise. An `open` course takes no enrollment, so it always gives `enrolled` false and `view`. A course published in this site but a draft where it was written is left out. Since v0.3.0, `url` is empty for a course whose address is not relative, `http` or `https`, so the markup above prints the title alone; print every title and address through `sanitize`, since Antlers does not escape on its own. It draws nothing while the `blocks` or `structure` switch is off, or when no course matches.

## lms_course_progress

The signed-in learner's progress in one course, which the **Course Progress** block shows. A pair, drawn once.

```antlers
{{ lms_course_progress course="<course id>" }}{{ course_title }}: {{ completed }} of {{ total }}{{ /lms_course_progress }}
```

`course` takes an id, an entry or an entries field's value. It gives `course_id`, `course_title`, `course_url`, `percent`, `completed` and `total`. It draws nothing for a visitor, while the `blocks`, `structure` or `progress` switch is off, or when the course is not published in its site and where it was written. Unlike `lms_progress`, it never takes the course from the page.

## lms_certificate

The signed-in learner's certificate for a course. Alone it renders the download address, or nothing when they have no certificate for the course; as a pair it gives the values below.

```antlers
{{ lms_certificate }}
    {{ if issued }}<a href="{{ download_url | sanitize }}">Download your certificate</a> (code {{ code | sanitize }}){{ /if }}
{{ /lms_certificate }}
```

Without a `course` parameter it takes the course of the page it is on: a course, or a lesson or topic of one. It gives `issued`, `code`, `completed_on` (the completion date as the certificate prints it), `download_url` and `verify_url`; all but `issued` are empty when the user has no certificate. A learner who completed the course and has no certificate, because issuing it failed or the template was published later, is issued one when the tag is drawn. It draws nothing while the `certificates` or `structure` switch is off, or when there is no live course. On a lesson or topic page it finds the course through progress, so with the `progress` switch off it needs `course`. See [Issuing certificates](Issuing-certificates.md).

## lms_outline

A course's lessons and topics with the signed-in learner's marks, for a course page. The add-on's `course` template draws it through its `outline` view.

```antlers
{{ lms_outline }}
    <ol>
        {{ lessons }}
            <li><a href="{{ url | sanitize }}">{{ title | sanitize }}</a>{{ if completed }} (complete){{ elseif locked }} (locked){{ /if }}</li>
        {{ /lessons }}
    </ol>
{{ /lms_outline }}
```

It takes the course from its `course` parameter, or from the page it is on: a course, or a lesson or topic of one. It gives `course_id`, `course_title`, `course_url`, `lessons` and `quizzes`. Each lesson has `id`, `title`, `url`, `completed`, `locked` (linear progression keeps it closed to this learner), `current` (it is the page being drawn; always false when `course` is given) and `topics`, each topic `id`, `title`, `url`, `completed`, `locked` (as its lesson is) and `current`. `quizzes` lists the live quizzes the course owns as `quiz_id`, for `{{ lms_quiz :quiz="quiz_id" }}`. Entries are shown in the page's site where they are live there. A page that renders it is sent uncacheable. It draws nothing while the `structure` switch is off or there is no live course. Print every title and address through `sanitize`: Antlers does not escape on its own.

### lms_outline:nav

The steps around a lesson or topic, for a lesson or topic page: `previous_title`, `previous_url`, `next_title` and `next_url` (the neighboring lessons, or for a topic the neighboring topics of its lesson), `up_title` and `up_url` (the course, or for a topic its lesson), `course_title`, `course_url`, and `quizzes`, the live quizzes the lesson or topic owns. It takes the entry from `entry`, or from the page. It reads only the course structure, so it does not make the page uncacheable.

## lms_styles

A `<link>` to the add-on's stylesheet, served at `/!/aether-lms/assets/lms.css`, written once a page however many of the add-on's views call it. Each of the add-on's page templates calls it. Set `views.stylesheet` to `false` to leave it out, when the site builds `resources/css/lms.css` from the add-on into its own styles. The stylesheet reads the site's `--primary`, `--success`, `--danger`, `--gray` and `--uams-focus-ring` variables, and ends with the rule that draws a 2px focus ring on every link, button and field in them. Its rules apply inside an element with the class `lms`, which the add-on's course, lesson, topic, locked and not-enrolled pages carry. To style `lms_dashboard`, the page builder blocks or another tag in the site's own template, call `{{ lms_styles }}` there and wrap them in an element with that class.

## lms_dashboard

The signed-in learner's dashboard: the courses they are enrolled in with their progress, the certificates they have earned and their latest quiz attempts. Alone it renders the add-on's view, which a site overrides at `resources/views/vendor/aether-lms/dashboard.antlers.html`; as a pair it gives the values below to the site's own markup.

```antlers
{{ lms_dashboard }}
{{ lms_dashboard attempts="10" }}
    {{ courses }}
        {{ if course_url }}<a href="{{ course_url | sanitize }}">{{ course_title | sanitize }}</a>{{ else }}{{ course_title | sanitize }}{{ /if }}: {{ percent }}%
        {{ if is_complete }}completed {{ completed_at format="F j, Y" }}{{ elseif next_lesson_url }}<a href="{{ next_lesson_url | sanitize }}">Continue</a>{{ /if }}
    {{ /courses }}
{{ /lms_dashboard }}
```

- `courses`: one row per enrollment in a live course, the latest enrollment first, leaving out a course in progress the learner may no longer open (as when they left the user group that enrolled them), with `course_id`, `course_title`, `course_url`, `percent`, `completed_lessons`, `total_lessons`, `is_complete`, `enrolled_at`, `completed_at`, `next_lesson_title` and `next_lesson_url` (the first lesson not yet completed, empty once the course is), and `certificate_url` (the download address once a certificate is issued). The course and its next lesson are shown as the current site's localization where that is live, and as written otherwise. `course_count` is how many there are.
- `certificates`: every certificate issued to the learner, newest first, with `code`, `course_title` (as the certificate was issued), `completed_at`, `completed_on` (the completion date as the certificate prints it, in the timezone and language it was issued in), `completed_date` (that date as `Y-m-d`, for a `<time datetime>`), `issued_at`, `download_url` and `verify_url`. Empty, and `certificates_enabled` false, while the `certificates` switch is off.
- `attempts`: the learner's latest attempts at quizzes that still exist, newest first, up to `attempts` (5 by default), with `quiz_title`, `quiz_url` and `quiz_page_title` (the lesson, topic or course the quiz is taken on), `percentage`, `passed`, `pending_review` and `submitted_at`. Empty, and `quizzes_enabled` false, while the `quizzes` switch is off or `attempts` is `0`.

Since v0.3.0, `course_url` and `next_lesson_url` are empty for an entry whose address is not relative, `http` or `https`, so guard a link on them as above, and print them through `sanitize`. Dates are given as dates, for the view to format with `format`. The add-on's view prints each section under a second-level heading, so place the tag below the page's own `h1`, and shows a short sentence for a section with nothing in it. Like `lms_course_progress`, the tag completes an enrollment whose lessons are all done, and like `lms_certificate` it issues a completed course's missing certificate. It draws nothing for a visitor, or while the `dashboard` or `structure` switch is off. Do not wrap it in `{{ cache }}`, which would store one learner's dashboard for everyone. With `progress` off, it completes nothing and its counts read only the completions already recorded.
