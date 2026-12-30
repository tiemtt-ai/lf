<?php

namespace App\Providers;

use App\Contracts\Ai\AuthoringProposalProvider;
use App\Contracts\Ai\CommercialEntitlements;
use App\Contracts\Ai\EmbeddingProvider;
use App\Contracts\Ai\ExternalProcessingApprovals;
use App\Contracts\Ai\QuestionCaptureProvider;
use App\Contracts\Ai\TenantSettingSource;
use App\Contracts\Ai\UsageQuotaReserver;
use App\Contracts\Ai\UsageReconciliationEvidenceReader;
use App\Contracts\Ai\VectorStore;
use App\Contracts\Ai\VisionInterpretationProvider;
use App\Services\Ai\DatabaseCommercialEntitlements;
use App\Services\Ai\DatabaseTenantSettings;
use App\Services\Ai\DatabaseUsageQuotaReserver;
use App\Services\Ai\OpenAiQuestionCaptureProvider;
use App\Services\Ai\QdrantVectorStore;
use App\Services\Ai\SettingBackedExternalProcessingApprovals;
use App\Services\Ai\UnavailableAuthoringProposalProvider;
use App\Services\Ai\UnavailableEmbeddingProvider;
use App\Services\Ai\UnavailableQuestionCaptureProvider;
use App\Services\Ai\UnavailableVectorStore;
use App\Services\Ai\UnavailableVisionInterpretationProvider;
use App\Services\Assessment\Capture\CaptureUsageEvidence;
use App\Services\TeacherPermissions;
use App\Services\TenantLogoService;
use App\Services\UserAvatarService;
use App\Support\AccountMail;
use App\Support\LoginDoor;
use App\Support\TenantAddress;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Routing\UrlGenerator;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // One per request: the header and the profile page ask for the same avatar link (ADR-0044).
        $this->app->scoped(UserAvatarService::class);
        // One per request: a page shows the tenant's logo in several places (ADR-0045).
        $this->app->scoped(TenantLogoService::class);

        // AI provider execution gate — LF-AI § "Provider execution gate".
        //
        // These read Commercial and Tenant state that is still documented but
        // not migrated. Each implementation checks its table and degrades to the
        // fail-closed answer while it is absent, so the gate keeps producing a
        // clean `blocked` run instead of a QueryException. The `Unavailable*`
        // classes remain as the explicit fail-closed reference and are what
        // tests bind when they need a hard "no".
        $this->app->bind(TenantSettingSource::class, DatabaseTenantSettings::class);
        $this->app->bind(ExternalProcessingApprovals::class, SettingBackedExternalProcessingApprovals::class);
        $this->app->bind(CommercialEntitlements::class, DatabaseCommercialEntitlements::class);
        $this->app->bind(UsageQuotaReserver::class, DatabaseUsageQuotaReserver::class);

        // Embedding + vector store — ADR-0006 v1.0.2.
        //
        // No embedding provider is bound to a real vendor. Activating one is a
        // separate decision under ADR-0018, and shipping a default here would
        // make that decision by omission. The bound provider throws, so an
        // unapproved deployment cannot produce vectors rather than producing
        // wrong ones.
        $this->app->bind(EmbeddingProvider::class, UnavailableEmbeddingProvider::class);

        // Vision Interpretation — ADR-0020. No vision provider is approved
        // (ADR-0018, ADR-0020 D6). The bound provider supports no model, so the
        // gate refuses it before any call and no interpretation can be produced
        // by a deployment that merely published the config.
        $this->app->bind(VisionInterpretationProvider::class, UnavailableVisionInterpretationProvider::class);

        // The receipts Commercial reconciles held pages with (ADR-0046 D5.5); the reader answers for capture calls only.
        $this->app->bind(UsageReconciliationEvidenceReader::class, CaptureUsageEvidence::class);

        // Question capture — ADR-0046. OpenAI is approved for the purposes in config/ai.php only; without a configured provider
        // the bound one supports no model, so the gate refuses it.
        $this->app->bind(QuestionCaptureProvider::class, fn ($app) => config('ai.question_capture.provider') === 'openai'
            ? $app->make(OpenAiQuestionCaptureProvider::class)
            : $app->make(UnavailableQuestionCaptureProvider::class));

        // Authoring Proposal — Step 7. Same rule: no authoring provider is
        // approved, so the bound provider supports no model and the gate refuses
        // generation before any call. Human review paths need no provider.
        $this->app->bind(AuthoringProposalProvider::class, UnavailableAuthoringProposalProvider::class);

        // The store is different: Qdrant is self-hosted inside the LF boundary,
        // so the adapter itself is safe to bind. It is the *configuration* that
        // gates it — `ai.vector_store.host` ships empty, and an unconfigured
        // deployment falls back to the store that refuses every operation.
        $this->app->bind(VectorStore::class, static fn (): VectorStore => config('ai.vector_store.host')
            ? new QdrantVectorStore
            : new UnavailableVectorStore);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // ADR-0033 D6: buttons and menu entries ask the same check point as the routes (`teacher.may`).
        Blade::if('teacherMay', fn (string ...$keys): bool => app(TeacherPermissions::class)->may(auth()->user(), ...$keys));

        // Per account and address, per account from anywhere, and per address (a school shares one, so it is wide).
        RateLimiter::for('password-reset', function (Request $request) {
            $account = Str::lower($request->getHost().'|'.(string) $request->input('email'));
            $answer = fn () => back()->withInput($request->only('email'))->withErrors(['email' => __('passwords.throttled')]);

            return [
                Limit::perMinute(5)->by(hash('sha256', $account.'|'.$request->ip()))->response($answer),
                Limit::perHour(10)->by(hash('sha256', $account))->response($answer),
                Limit::perMinute(30)->by('ip|'.$request->ip())->response($answer),
            ];
        });

        ResetPassword::toMailUsing(function (object $notifiable, string $token) {
            // The reset page opens in the door of the account's role (ADR-0043 D5).
            $route = LoginDoor::isBackofficeRole($notifiable->role) ? 'admin.password.reset' : 'password.reset';

            return AccountMail::resetPassword($notifiable, url(route($route, [
                'token' => $token,
                'email' => $notifiable->getEmailForPasswordReset(),
            ], false)));
        });

        VerifyEmail::toMailUsing(fn (object $notifiable, string $url) => AccountMail::verify($notifiable, $url));

        VerifyEmail::createUrlUsing(function (object $notifiable): string {
            $customer = DB::table('saas_customers')
                ->where('id', $notifiable->customer_id)
                ->first(['subdomain', 'custom_domain']);

            abort_if(! $customer, 404);

            // A generator of its own: the shared one keeps the host of the page once it has made a link, and a registration
            // is made on the root domain while its link belongs to the tenant.
            $url = new UrlGenerator(app('router')->getRoutes(), Request::create(TenantAddress::url($customer)));
            $url->setKeyResolver(fn (): array => [config('app.key'), ...(config('app.previous_keys') ?? [])]);

            return $url->temporarySignedRoute(
                'verification.verify',
                now()->addMinutes(config('auth.verification.expire', 60)),
                [
                    'id' => $notifiable->getKey(),
                    'hash' => sha1($notifiable->getEmailForVerification()),
                ]
            );
        });
    }
}
