This guide gives a course a certificate, so each learner who completes it can download a PDF and anyone can check that it is genuine.

## Prepare the server

Certificates are rendered to PDF by a headless Chromium. On every server that issues them, with Node 22 or later, run in the site's root:

```bash
npm install puppeteer
npx puppeteer browsers install chrome-headless-shell
php artisan migrate
php artisan aether-lms:install-collections
```

The migration creates `lms_certificate_issued`, and the command creates the **Certificates** collection beside the courses.

## Write the template

1. In the Control Panel, open **Certificates** and create an entry.
2. Set **Heading**, such as `Certificate of Completion`.
3. Pick the **Course** that issues it.
4. Write the **Body**. A blank line starts a paragraph, and `{learner_name}`, `{course_title}` and `{completion_date}` are replaced with the learner's name, the course title and the date they completed it. The default body uses all three.
5. Pick a **Logo**, if the field is there; it appears when the site has one asset container, or one named in `certificates.logo_container`.
6. Publish the entry.

**Note:** only a published template issues certificates. A learner who completed the course before the template was published is issued theirs the next time they open a page showing `{{ lms_certificate }}`.

## What a learner gets

When an enrolled learner completes the course's last lesson, a certificate is issued once, with their name as their user record has it then (their email address when it has none), the course title and the completion date. It carries a 12-character verification code. An `open` course enrolls nobody but the members of its user groups, so it is not marked complete and issues no certificate to anyone else: set the course to `free` or `closed` to issue one.

The date is printed in the timezone `certificates.timezone` names (the application's when it names none), so a learner who completes at 8 PM Central gets that day's date even when the application runs in UTC. Month names and the document's language follow the course localization the learner completed (the site of the page they finished the last lesson or passed the last quiz on), falling back to the origin course's. A certificate issued later, because certificates were off or issuing failed at completion, is in the origin course's language. Both are kept with the certificate when it is issued: the PDF, the verification page, the `lms_certificate` tag and the dashboard print the same date, and a later change to the setting alters new certificates only. A certificate issued before the language and zone were kept goes on printing as it did, in the application's timezone and its course's site language.

**Note:** run `php artisan migrate` after upgrading from v0.1.0. It creates the `lms_certificate_issued` table, with the columns that keep a new certificate's language and timezone, and until they exist no certificate is issued: each attempt is logged as an error.

Put the download link on the course page, or a lesson or topic of it, with the `lms_certificate` tag, which shows the signed-in learner their own certificate:

```antlers
{{ lms_certificate }}
    {{ if issued }}<a href="{{ download_url | sanitize }}">Download your certificate</a>{{ /if }}
{{ /lms_certificate }}
```

The link is `/!/aether-lms/certificates/<code>/download`. The first download renders the PDF and stores it on `certificates.disk`; every later one serves the stored file. Staff can download any learner's certificate, and anyone else is refused.

The PDF prints its code and the address where it can be checked: `/!/aether-lms/certificates/<code>` shows anyone that the code is valid, the course and the date, and nothing about the learner.

## Accessibility

Chromium writes a tagged PDF with the document's language and its title, so a screen reader can read the certificate in order. Keep the `lang` attribute, the `<title>` and the heading when overriding the template at `resources/views/vendor/aether-lms/certificate.blade.php`. The PDF is not validated against PDF/UA.

## Reference

- [Configuration](Configuration.md#certificates): the disk, the date format, the timezone, the logo container and where Browsershot finds Node and the browser.
- [Tags](Tags.md#lms_certificate): the `lms_certificate` tag's values.
- [Commands, routes and events](Commands-routes-and-events.md): the routes, the `lms_certificate_issued` table and the `CertificateIssued` event.
- [Troubleshooting](Troubleshooting.md#a-certificate-download-says-it-could-not-be-prepared): a download that answers 503.
