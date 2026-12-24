<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Lms\Certificates;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use League\Flysystem\FilesystemException;
use Statamic\Assets\Asset;
use Statamic\Entries\Entry;
use Statamic\Facades\Entry as Entries;
use Statamic\Facades\Site;
use Statamic\Fields\Value;
use Statamic\Sites\Site as SiteObject;
use UAMSWeb\Aether\Lms\Enrollment\CourseAccess;
use UAMSWeb\Aether\Lms\Records\IssuedCertificate;
use UAMSWeb\Aether\Lms\Structure\CourseOutline;
use UAMSWeb\Aether\Lms\Structure\Structure;

/**
 * Builds an issued certificate's HTML from its template, and its PDF, which is stored after the first render.
 *
 * The PDF is rendered the first time it is downloaded rather than when the
 * course is completed, so a slow or failing browser never holds up or breaks the
 * request that completed the course; every later download serves the stored
 * file. What the certificate says (name, course title, completion date, and
 * the language and timezone the date is printed in) was fixed when it was issued.
 */
final readonly class CertificateDocument
{
    /**
     * The heading used when the certificate's template has been deleted or has none.
     */
    public const string DEFAULT_HEADING = 'Certificate of Completion';

    /**
     * The request attribute naming the site whose page a completion was submitted from.
     */
    public const string COMPLETED_IN = 'aether-lms.completed-in-site';

    /**
     * The body used when the certificate's template has been deleted or has none.
     */
    public const string DEFAULT_BODY = "This certifies that\n\n{learner_name}\n\nhas successfully completed\n\n{course_title}\n\nCompleted on {completion_date}";

    /**
     * @param  CertificateRenderer  $renderer  Turns the HTML into a PDF.
     */
    public function __construct(private CertificateRenderer $renderer) {}

    /**
     * The disk certificates are stored on: `aether-lms.certificates.disk`, the private `local` disk by default.
     *
     * @return Filesystem The disk.
     */
    public static function disk(): Filesystem
    {
        $disk = config('aether-lms.certificates.disk');

        return Storage::disk(is_string($disk) && $disk !== '' ? $disk : 'local');
    }

    /**
     * Where a certificate's PDF is stored on the disk.
     *
     * @param  IssuedCertificate  $certificate  The certificate.
     * @return string The path.
     */
    public static function path(IssuedCertificate $certificate): string
    {
        return 'aether-lms/certificates/'.$certificate->code.'.pdf';
    }

    /**
     * The stored PDF's path on the disk, rendering and storing it first when it is not stored yet.
     *
     * @param  IssuedCertificate  $certificate  The certificate.
     * @return string The path on {@see self::disk()}.
     *
     * @throws CertificateRenderFailed When the PDF could not be rendered.
     */
    public function pdf(IssuedCertificate $certificate): string
    {
        // Serve the stored file when there is one
        $disk = self::disk();
        if ($certificate->path !== null && $disk->exists($certificate->path)) {
            return $certificate->path;
        }

        // Render each certificate once at a time, so parallel first downloads start one browser and the others wait for its file
        $seconds = Certificates::renderTimeout();
        $path = null;
        try {
            Cache::lock('aether-lms:certificate:'.$certificate->code, $seconds + 30)
                ->block($seconds + 5, function () use ($certificate, $disk, &$path): void {
                    $path = $this->store($certificate->refresh(), $disk);
                });
        } catch (LockTimeoutException $lockTimeoutException) {
            throw new CertificateRenderFailed("The certificate {$certificate->code} is still being prepared by another request.", 0, $lockTimeoutException);
        }

        return (string) $path;
    }

    /**
     * Render and store the PDF, unless the request that held the lock before stored it.
     *
     * @param  IssuedCertificate  $certificate  The certificate, read again under the lock.
     * @param  Filesystem  $disk  The certificate disk.
     * @return string The path on the disk.
     *
     * @throws CertificateRenderFailed When the PDF could not be rendered or stored.
     */
    private function store(IssuedCertificate $certificate, Filesystem $disk): string
    {
        // Serve the file another request stored while this one waited
        if ($certificate->path !== null && $disk->exists($certificate->path)) {
            return $certificate->path;
        }

        // Render it, store it, and remember where
        $path = self::path($certificate);
        $pdf = $this->renderer->render($this->html($certificate));
        try {
            $stored = $disk->put($path, $pdf);
        } catch (FilesystemException $filesystemException) {
            throw new CertificateRenderFailed("The certificate {$certificate->code} was rendered but could not be stored at {$path}: {$filesystemException->getMessage()}", 0, $filesystemException);
        }

        if (! $stored) {
            throw new CertificateRenderFailed("The certificate {$certificate->code} was rendered but could not be stored at {$path}.");
        }

        $certificate->path = $path;
        $certificate->save();

        return $path;
    }

    /**
     * The certificate as a complete HTML document.
     *
     * @param  IssuedCertificate  $certificate  The certificate.
     * @return string The HTML.
     */
    public function html(IssuedCertificate $certificate): string
    {
        // Read the template it was issued from, or the course's current one should that be gone
        $template = Entries::find($certificate->template_id) ?? Certificates::templateFor($certificate->course_id);
        $template = $template instanceof Entry ? $template : null;

        $lang = self::lang($certificate);
        $heading = $template instanceof Entry ? self::text($template, 'title') : '';
        $body = $template instanceof Entry ? self::text($template, 'body') : '';

        $html = response()->view('aether-lms::certificate', [
            'lang' => $lang,
            'heading' => $heading !== '' ? $heading : self::DEFAULT_HEADING,
            'paragraphs' => self::paragraphs($body !== '' ? $body : self::DEFAULT_BODY, $certificate, $lang),
            'course_title' => $certificate->course_title,
            'logo' => $template instanceof Entry ? self::logo($template) : null,
            'code' => $certificate->code,
            'verify_url' => route(VerifyController::ROUTE, ['code' => $certificate->code]),
        ])->getContent();

        return is_string($html) ? $html : '';
    }

    /**
     * A template's body as escaped HTML paragraphs, with its placeholders replaced.
     *
     * Each value is escaped and wrapped in a span a stylesheet can size. The
     * replacement is one pass, so a name that itself contains a placeholder is
     * printed as typed and not replaced again.
     *
     * @param  string  $body  The template's body, as typed.
     * @param  IssuedCertificate  $certificate  The certificate whose values replace the placeholders.
     * @param  string  $lang  The language the date's month is written in.
     * @return list<string> Each paragraph's HTML.
     */
    public static function paragraphs(string $body, IssuedCertificate $certificate, string $lang): array
    {
        $values = [
            '{learner_name}' => '<span class="lms-certificate-learner">'.e($certificate->learner_name).'</span>',
            '{course_title}' => '<span class="lms-certificate-course">'.e($certificate->course_title).'</span>',
            '{completion_date}' => '<span class="lms-certificate-date">'.e(self::date($certificate, $lang)).'</span>',
        ];

        $paragraphs = [];
        foreach (preg_split('/\R\s*\R/', $body) ?: [] as $paragraph) {
            $paragraph = trim($paragraph);
            if ($paragraph !== '') {
                $paragraphs[] = strtr(nl2br(e($paragraph), false), $values);
            }
        }

        return $paragraphs;
    }

    /**
     * The completion date as the certificate prints it: `aether-lms.certificates.date_format`, December 24, 2026 by default.
     *
     * The date is printed in the timezone kept when the certificate was issued, so
     * the PDF, the verification page and the learner's pages agree whatever the
     * setting says later; a certificate issued before the zone was kept prints in
     * the application's timezone, as it always did.
     *
     * @param  IssuedCertificate  $certificate  The certificate.
     * @param  string  $lang  The language the month is written in.
     * @return string The date.
     */
    public static function date(IssuedCertificate $certificate, string $lang): string
    {
        $format = config('aether-lms.certificates.date_format');

        return self::completedAt($certificate)->settings(['locale' => $lang])->translatedFormat(is_string($format) && $format !== '' ? $format : 'F j, Y');
    }

    /**
     * When the learner completed the course, in the timezone the certificate was issued in.
     *
     * A certificate issued before the zone was kept, or whose kept zone PHP no
     * longer knows, is in the application's timezone; the second is logged, since
     * the date it prints may then differ from its stored PDF.
     *
     * @param  IssuedCertificate  $certificate  The certificate.
     * @return CarbonImmutable The completion time.
     */
    public static function completedAt(IssuedCertificate $certificate): CarbonImmutable
    {
        $zone = $certificate->timezone;
        if (! is_string($zone) || $zone === '') {
            return $certificate->completed_at;
        }

        if (! Certificates::isTimezone($zone)) {
            Log::warning('Aether LMS printed a certificate date in the application timezone: the timezone it was issued in is not one PHP knows.', ['code' => $certificate->code, 'timezone' => $zone]);

            return $certificate->completed_at;
        }

        return $certificate->completed_at->setTimezone($zone);
    }

    /**
     * A template's logo as a data URL, so the browser rendering it needs no request to the site.
     *
     * @param  Entry  $template  The certificate template.
     * @return ?string The data URL, or null when the template has no image logo.
     */
    public static function logo(Entry $template): ?string
    {
        if (! $template->has('logo')) {
            return null;
        }

        $value = $template->augmentedValue('logo');
        $asset = $value instanceof Value ? $value->value() : null;
        if (is_iterable($asset)) {
            foreach ($asset as $first) {
                $asset = $first;
                break;
            }
        }

        if (! $asset instanceof Asset || ! $asset->isImage()) {
            return null;
        }

        $contents = $asset->contents();

        return is_string($contents) && $contents !== '' ? 'data:'.$asset->mimeType().';base64,'.base64_encode($contents) : null;
    }

    /**
     * The language a certificate is written in: the one kept when it was issued.
     *
     * A certificate issued before the language was kept is written in its course's
     * site language, as it always was, or the application's when the course is gone.
     *
     * @param  IssuedCertificate  $certificate  The certificate.
     * @return string The language, such as `en`.
     */
    public static function lang(IssuedCertificate $certificate): string
    {
        if (is_string($certificate->lang) && $certificate->lang !== '') {
            return $certificate->lang;
        }

        $course = Entries::find($certificate->course_id);

        return self::siteLang($course instanceof Entry ? $course->site() : null) ?? self::applicationLang();
    }

    /**
     * Remember, for this request, the site of the page a completion was submitted from.
     *
     * The complete and quiz forms post to action routes, which Statamic serves
     * in the default site whatever page they came from, so the controllers name
     * the site the way Statamic's own form controller does: by the address of
     * the page that sent the form.
     *
     * @param  string  $url  The page's address.
     */
    public static function completingFrom(string $url): void
    {
        $site = Site::findByUrl($url);
        if ($site instanceof SiteObject) {
            request()->attributes->set(self::COMPLETED_IN, $site->handle());
        }
    }

    /**
     * The language a certificate for a course is issued in now: that of the
     * course's localization in the site whose page completed it, or the origin
     * course's when no page named a site (a certificate issued later, from a
     * tag), or that localization is missing, not live, or its site names no
     * language.
     *
     * @param  Entry  $course  The course, as written.
     * @return string The language, such as `fr`.
     */
    public static function langFor(Entry $course): string
    {
        // Take the live localization in the site the completion was submitted from
        $handle = request()->attributes->get(self::COMPLETED_IN);
        $localized = is_string($handle) ? $course->in($handle) : null;
        $localized = $localized instanceof Entry ? CourseOutline::live($localized, Structure::COURSES) : null;

        $lang = $localized instanceof Entry ? self::siteLang($localized->site()) : null;

        // Fall back to the origin course's site, then the application's
        return $lang ?? self::siteLang(CourseAccess::origin($course)->site()) ?? self::applicationLang();
    }

    /**
     * A site's language.
     *
     * @param  mixed  $site  The site, or anything else when there is none.
     * @return ?string The language, or null when there is no site or it names none.
     */
    private static function siteLang(mixed $site): ?string
    {
        $lang = $site instanceof SiteObject ? $site->lang() : null;

        return is_string($lang) && $lang !== '' ? $lang : null;
    }

    /**
     * The application's language, as a language tag.
     *
     * @return string The language, such as `en`.
     */
    private static function applicationLang(): string
    {
        return str_replace('_', '-', app()->getLocale());
    }

    /**
     * A template field's text, trimmed.
     *
     * @param  Entry  $template  The certificate template.
     * @param  string  $field  The field's handle.
     * @return string The text, or an empty string when the field is empty or not text.
     */
    private static function text(Entry $template, string $field): string
    {
        $value = $template->value($field);

        return is_string($value) ? trim($value) : '';
    }
}
