<?php

namespace App\Providers;

use App\Models\Activity;
use App\Models\ActivityClass;
use App\Models\Application;
use App\Models\Assessment;
use App\Models\AssessmentQuestion;
use App\Models\ClassSession;
use App\Models\EvaluationTask;
use App\Models\GraduationResult;
use App\Models\LearningMaterial;
use App\Models\TaskDefinition;
use App\Models\User;
use App\Policies\ActivityClassPolicy;
use App\Policies\ActivityPolicy;
use App\Policies\ApplicationPolicy;
use App\Policies\AssessmentPolicy;
use App\Policies\AssessmentQuestionPolicy;
use App\Policies\ClassSessionPolicy;
use App\Policies\EvaluationTaskPolicy;
use App\Policies\GraduationPolicy;
use App\Policies\LearningMaterialPolicy;
use App\Policies\TaskDefinitionPolicy;
use App\Services\DapodikService;
use App\Services\MockDapodikService;
use App\Services\MockOcrService;
use App\Services\OcrService;
use App\Services\Otp\LogOtpChannel;
use App\Services\Otp\MailOtpChannel;
use App\Services\Otp\OtpChannel;
use App\Services\UnavailableDapodikService;
use App\Services\UnavailableOcrService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(DapodikService::class, fn () => $this->app->environment(['local', 'testing'])
            ? new MockDapodikService
            : new UnavailableDapodikService);
        $this->app->bind(OcrService::class, fn () => $this->app->environment(['local', 'testing'])
            ? new MockOcrService
            : new UnavailableOcrService);
        $this->app->bind(OtpChannel::class, fn () => $this->app->environment(['local', 'testing'])
            ? new LogOtpChannel
            : new MailOtpChannel);
    }

    public function boot(): void
    {
        Model::preventLazyLoading(! $this->app->isProduction());

        Gate::policy(Activity::class, ActivityPolicy::class);
        Gate::policy(Application::class, ApplicationPolicy::class);
        Gate::policy(ActivityClass::class, ActivityClassPolicy::class);
        Gate::policy(ClassSession::class, ClassSessionPolicy::class);
        Gate::policy(LearningMaterial::class, LearningMaterialPolicy::class);
        Gate::policy(Assessment::class, AssessmentPolicy::class);
        Gate::policy(AssessmentQuestion::class, AssessmentQuestionPolicy::class);
        Gate::policy(TaskDefinition::class, TaskDefinitionPolicy::class);
        Gate::policy(EvaluationTask::class, EvaluationTaskPolicy::class);
        Gate::policy(GraduationResult::class, GraduationPolicy::class);

        Gate::define('manage-master', fn (User $user) => $user->hasRole('super_admin'));
    }
}
