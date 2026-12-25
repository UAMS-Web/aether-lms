<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Lms;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Console\Command;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Statamic\CP\Navigation\Nav as Navigation;
use Statamic\Events\EntryBlueprintFound;
use Statamic\Events\EntryDeleted;
use Statamic\Events\EntrySaved;
use Statamic\Facades\CP\Nav;
use Statamic\Facades\Permission;
use Statamic\Facades\User;
use Statamic\Providers\AddonServiceProvider;
use Statamic\Tags\Tags;
use UAMSWeb\Aether\Lms\Blocks\CourseBlocks;
use UAMSWeb\Aether\Lms\Certificates\BrowsershotRenderer;
use UAMSWeb\Aether\Lms\Certificates\CertificateLogoField;
use UAMSWeb\Aether\Lms\Certificates\CertificateRenderer;
use UAMSWeb\Aether\Lms\Certificates\Certificates;
use UAMSWeb\Aether\Lms\Certificates\IssueCertificate;
use UAMSWeb\Aether\Lms\Certificates\VerifyController;
use UAMSWeb\Aether\Lms\Console\EnrollGroups;
use UAMSWeb\Aether\Lms\Console\InstallCollections;
use UAMSWeb\Aether\Lms\Enrollment\CourseAccess;
use UAMSWeb\Aether\Lms\Enrollment\EnrollController;
use UAMSWeb\Aether\Lms\Enrollment\EnrollmentGuard;
use UAMSWeb\Aether\Lms\Enrollment\ForgetCachedCourseContent;
use UAMSWeb\Aether\Lms\Events\CourseCompleted;
use UAMSWeb\Aether\Lms\Events\QuizPassed;
use UAMSWeb\Aether\Lms\Progress\CompleteController;
use UAMSWeb\Aether\Lms\Progress\CompleteOnPassedQuiz;
use UAMSWeb\Aether\Lms\Progress\ProgressMemo;
use UAMSWeb\Aether\Lms\Quizzes\QuizController;
use UAMSWeb\Aether\Lms\Quizzes\Quizzes;
use UAMSWeb\Aether\Lms\Reporting\Reports;
use UAMSWeb\Aether\Lms\Reporting\ReportsController;
use UAMSWeb\Aether\Lms\Structure\Structure;
use UAMSWeb\Aether\Lms\Tags\LmsCertificate;
use UAMSWeb\Aether\Lms\Tags\LmsComplete;
use UAMSWeb\Aether\Lms\Tags\LmsCourseList;
use UAMSWeb\Aether\Lms\Tags\LmsCourseProgress;
use UAMSWeb\Aether\Lms\Tags\LmsDashboard;
use UAMSWeb\Aether\Lms\Tags\LmsEnroll;
use UAMSWeb\Aether\Lms\Tags\LmsOutline;
use UAMSWeb\Aether\Lms\Tags\LmsProgress;
use UAMSWeb\Aether\Lms\Tags\LmsQuiz;
use UAMSWeb\Aether\Lms\Tags\LmsStyles;
use UAMSWeb\Aether\PageBuilder\BlockRegistry;

/**
 * Service provider for the add-on.
 *
 * The host application discovers it through `extra.laravel.providers` in
 * `composer.json`. Register the add-on's tags, fieldtypes, listeners, routes and
 * the like here, using the properties `AddonServiceProvider` documents, or in
 * `bootAddon()` for anything that needs Statamic booted first.
 */
class ServiceProvider extends AddonServiceProvider
{
    /**
     * The Vite build of the Control Panel assets. `input` and `publicDirectory`
     * must match `vite.config.js`; the built files are committed under
     * `resources/dist`.
     *
     * @var array{input: list<string>, publicDirectory: string}
     */
    // A property default holds no executable line, so coverage reports each item as uncovered
    // although tests/Unit/ViteBuildTest.php pins the whole array against vite.config.js.
    // The one marker below removes all four item mutants, for that one reason.
    // check-mutate-ignore-breadth reports a marker that removes more than one, so it is recorded
    // in tests/mutate-ignore-breadth.baseline.json; remove that entry when the marker goes.
    // @pest-mutate-ignore: RemoveArrayItem
    protected $vite = [
        'input' => [
            'resources/js/cp.js',
            'resources/css/cp.css',
        ],
        'publicDirectory' => 'resources/dist',
    ];

    /**
     * The Artisan commands the add-on registers.
     *
     * @var list<class-string<Command>>
     */
    protected $commands = [
        EnrollGroups::class,
        InstallCollections::class,
    ];

    /**
     * The Antlers tags.
     *
     * @var list<class-string<Tags>>
     */
    protected $tags = [
        LmsCertificate::class,
        LmsComplete::class,
        LmsCourseList::class,
        LmsCourseProgress::class,
        LmsDashboard::class,
        LmsEnroll::class,
        LmsOutline::class,
        LmsProgress::class,
        LmsQuiz::class,
        LmsStyles::class,
    ];

    /**
     * The routes: the front end's, served under Statamic's action prefix, and the Control Panel's reports.
     *
     * @var array<string, string>
     */
    protected $routes = [
        'actions' => __DIR__.'/../routes/actions.php',
        'cp' => __DIR__.'/../routes/cp.php',
    ];

    /**
     * The container singletons: the memo of what progress this request has worked out, so every tag shares it.
     *
     * @var array<class-string, class-string>
     */
    public $singletons = [
        ProgressMemo::class => ProgressMemo::class,
    ];

    /**
     * The container bindings: the renderer that turns a certificate into a PDF, which a site may rebind.
     *
     * @var array<class-string, class-string>
     */
    public $bindings = [
        CertificateRenderer::class => BrowsershotRenderer::class,
    ];

    /**
     * The event listeners.
     *
     * @var array<class-string, list<class-string>>
     */
    protected $listen = [
        EntrySaved::class => [
            ForgetCachedCourseContent::class,
            ProgressMemo::class,
        ],
        EntryDeleted::class => [
            ProgressMemo::class,
        ],
        EntryBlueprintFound::class => [
            CertificateLogoField::class,
        ],
        CourseCompleted::class => [
            IssueCertificate::class,
        ],
        QuizPassed::class => [
            CompleteOnPassedQuiz::class,
        ],
    ];

    /**
     * The middleware added to Statamic's groups: the guard on lesson and topic pages.
     *
     * @var array<string, list<class-string>>
     */
    protected $middlewareGroups = [
        'statamic.web' => [
            EnrollmentGuard::class,
        ],
    ];

    /**
     * Boot the add-on once Statamic has booted.
     */
    public function bootAddon(): void
    {
        // Serve the course, lesson and topic blueprints, unless the structure feature is off
        Structure::registerBlueprints();

        // Serve the quiz blueprint, unless the quizzes or structure feature is off
        Quizzes::registerBlueprints();

        // Serve the certificate blueprint, unless the certificates or structure feature is off
        Certificates::registerBlueprints();

        // Offer the course list and course progress blocks to the page builder, unless the blocks or structure feature is off or the course collection is not installed yet
        CourseBlocks::register($this->app->make(BlockRegistry::class));

        // Give staff the reports permission and a Control Panel link, unless the reporting or structure feature is off
        if (Reports::enabled()) {
            Permission::extend(function (): void {
                Permission::group('aether-lms', 'Aether LMS', function (): void {
                    Permission::register(Reports::PERMISSION)->label('View LMS reports');
                });
            });
            Nav::extend(function (Navigation $nav): void {
                $item = $nav->create('LMS reports');
                $item->section('Tools');
                $item->route(ReportsController::INDEX);
                $item->can(Reports::PERMISSION);
            });
        }

        // Let `php artisan vendor:publish --tag=aether-lms-views` copy the views to where a site's copy replaces the add-on's
        $this->publishes([__DIR__.'/../resources/views' => resource_path('views/vendor/aether-lms')], 'aether-lms-views');

        // Offer the learner record tables to the host's `php artisan migrate`, whatever the feature switches say,
        // so turning a feature off never leaves its data without a schema
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');

        // Limit enroll requests per signed-in user, or per address for a visitor
        RateLimiter::for(EnrollController::RATE_LIMITER, function (Request $request): Limit {
            $attempts = config('aether-lms.enrollment.attempts_per_minute');
            $user = User::current();

            return Limit::perMinute(is_int($attempts) && $attempts > 0 ? $attempts : 10)
                ->by($user !== null ? 'user:'.CourseAccess::userId($user) : 'ip:'.$request->ip());
        });

        // Limit requests to mark a lesson or topic complete the same way, from the progress setting
        RateLimiter::for(CompleteController::RATE_LIMITER, function (Request $request): Limit {
            $attempts = config('aether-lms.progress.completions_per_minute');
            $user = User::current();

            return Limit::perMinute(is_int($attempts) && $attempts > 0 ? $attempts : 30)
                ->by($user !== null ? 'user:'.CourseAccess::userId($user) : 'ip:'.$request->ip());
        });

        // Limit quiz submissions the same way, from the quizzes setting
        RateLimiter::for(QuizController::RATE_LIMITER, function (Request $request): Limit {
            $attempts = config('aether-lms.quizzes.submissions_per_minute');
            $user = User::current();

            return Limit::perMinute(is_int($attempts) && $attempts > 0 ? $attempts : 10)
                ->by($user !== null ? 'user:'.CourseAccess::userId($user) : 'ip:'.$request->ip());
        });

        // Limit certificate verifications and downloads per signed-in user, or per address for a visitor
        RateLimiter::for(VerifyController::RATE_LIMITER, function (Request $request): Limit {
            $attempts = config('aether-lms.certificates.requests_per_minute');
            $user = User::current();

            return Limit::perMinute(is_int($attempts) && $attempts > 0 ? $attempts : 30)
                ->by($user !== null ? 'user:'.CourseAccess::userId($user) : 'ip:'.$request->ip());
        });
    }
}
