The Antlers tags that put the add-on on a page. `lms_complete`, `lms_progress`, `lms_quiz`, `lms_course_progress` and `lms_certificate` draw something different for each user, so a page that renders any of them is sent with `X-Statamic-Uncacheable` and `Cache-Control: private, no-store`, and the static cache never stores it. `lms_course_list` marks its page only when it lists a `free` or `closed` course, and `lms_enroll` does not mark its page itself: the course's own page is kept out of the cache only when the course is `free` or `closed` (see below). To restyle `lms_enroll`, `lms_complete` or `lms_quiz`, copy its view from the add-on's `resources/views/` to the site's `resources/views/vendor/aether-lms/`.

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
    {{ courses }}<a href="{{ url }}">{{ title }}</a> {{ action }}{{ /courses }}
{{ /lms_course_list }}
```

| Parameter | Meaning |
| --- | --- |
| `access_mode` | One mode, several separated by `\|`, or a list, such as a checkboxes field gives. Unknown modes are ignored; none lists every mode. |
| `limit` | The most courses to list. |

Each course gives `id`, `title`, `url`, `summary`, `access_mode`, `enrolled`, and `action`: `continue` for a `free` or `closed` course the user is enrolled in, `enroll` for a `free` course they are not while enrollment is on, and `view` otherwise. An `open` course takes no enrollment, so it always gives `enrolled` false and `view`. A course published in this site but a draft where it was written is left out. It draws nothing while the `blocks` or `structure` switch is off, or when no course matches.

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
    {{ if issued }}<a href="{{ download_url }}">Download your certificate</a> (code {{ code }}){{ /if }}
{{ /lms_certificate }}
```

Without a `course` parameter it takes the course of the page it is on: a course, or a lesson or topic of one. It gives `issued`, `code`, `completed_on` (the completion date as the certificate prints it), `download_url` and `verify_url`; all but `issued` are empty when the user has no certificate. A learner who completed the course and has no certificate, because issuing it failed or the template was published later, is issued one when the tag is drawn. It draws nothing while the `certificates` or `structure` switch is off, or when there is no live course. On a lesson or topic page it finds the course through progress, so with the `progress` switch off it needs `course`. See [Issuing certificates](Issuing-certificates.md).
