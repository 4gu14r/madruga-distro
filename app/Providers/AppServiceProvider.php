<?php

namespace App\Providers;

use Illuminate\Support\Facades\Vite;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Event;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Logout;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use App\Listeners\LogAuthenticationAttempts;
use App\Support\EmailBranding;
use App\Traits\ResolvesClientIp;
use Spatie\Activitylog\Models\Activity;
use Illuminate\Database\Eloquent\Relations\Relation;
use App\Models\Product;
use App\Models\TransitionItem;
use App\Models\Stock;
use App\Observers\ProductObserver;
use App\Observers\TransitionItemObserver;
use App\Observers\StockObserver;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
    }

    use ResolvesClientIp;

    public function boot(): void
    {
        VerifyEmail::toMailUsing(static function ($notifiable, string $verificationUrl): MailMessage {
            return EmailBranding::withInlineLogo(
                (new MailMessage)
                    ->subject('Verifique seu endereço de e-mail')
                    ->greeting('Olá!')
                    ->line('Por favor, clique no botão abaixo para verificar seu endereço de e-mail.')
                    ->action('Verifique o endereço de e-mail', $verificationUrl)
                    ->line('Se não criou uma conta, ignore este e-mail.')
                    ->salutation('Atenciosamente, '.config('mail.brand.name'))
            );
        });

        ResetPassword::toMailUsing(static function ($notifiable, string $token): MailMessage {
            $resetUrl = url(route('password.reset', [
                'token' => $token,
                'email' => $notifiable->getEmailForPasswordReset(),
            ], false));

            $expire = (int) config('auth.passwords.'.config('auth.defaults.passwords').'.expire');

            return EmailBranding::withInlineLogo(
                (new MailMessage)
                    ->subject('Redefina sua senha')
                    ->greeting('Olá!')
                    ->line('Recebemos uma solicitação para redefinir a senha da sua conta.')
                    ->action('Redefinir senha', $resetUrl)
                    ->line("Este link para redefinir sua senha expira em {$expire} minutos.")
                    ->line('Se você não solicitou a redefinição, ignore este e-mail.')
                    ->salutation('Atenciosamente, '.config('mail.brand.name'))
            );
        });

        Product::observe(ProductObserver::class);
        TransitionItem::observe(TransitionItemObserver::class);
        Stock::observe(StockObserver::class);

        Vite::prefetch(concurrency: 3);

        if (str_contains(request()->getHost(), 'ngrok-free.dev')) {
            \URL::forceScheme('https');
            $mainUrl = 'https://' . request()->getHost();
            config(['app.asset_url' => $mainUrl]);
            $hotPath = public_path('hot');
            @file_put_contents($hotPath, $mainUrl);
        } else {
            config(['app.asset_url' => null]);
            $hotPath = public_path('hot');
            if (file_exists($hotPath)) {
                @file_put_contents($hotPath, 'http://localhost:5173');
            }
        }

        Gate::before(function ($user, $ability) {
            if (data_get($user, 'is_super_admin') == true || $user->hasRole('Super Admin')) {
                return true;
            }
            return null;
        });

        Event::listen([Login::class, Failed::class, Logout::class], LogAuthenticationAttempts::class);

        Activity::saving(function (Activity $activity) {
            // =========================================================================
            // IP ADDRESS PROPERTY (Uses the original client IP whenever possible)
            // =========================================================================
            $ipAddress = $this->resolveClientIp(request());

            $properties = $activity->properties ? $activity->properties->toArray() : [];
            $properties['ip_address'] = $ipAddress;
            $activity->properties = $properties;

            // =========================================================================
            // FOREIGN KEY DISPLAY ATTRIBUTES CHANGES
            // =========================================================================
            $subjectType = $activity->subject_type;

            if (!empty($subjectType)) {
                if (!class_exists($subjectType)) {
                    $subjectType = Relation::getMorphedModel($subjectType) ?? $subjectType;
                }

                if (class_exists($subjectType)) {
                    $schemaClass = str_replace('Models\\', 'Schemas\\', $subjectType) . 'Schema';

                    if (class_exists($schemaClass) && method_exists($schemaClass, 'fields')) {
                        $attributeChanges = is_array($activity->attribute_changes)
                            ? $activity->attribute_changes
                            : (json_decode($activity->attribute_changes, true) ?? []);

                        $schemaFields = $schemaClass::fields();
                        $foreignFields = collect($schemaFields)->filter(function ($field) {
                            return !empty(data_get($field, 'is_foreign')) && !empty(data_get($field, 'relation'));
                        });

                        foreach (['old', 'attributes'] as $changeKey) {
                            if (isset($attributeChanges[$changeKey]) && is_array($attributeChanges[$changeKey])) {
                                foreach ($attributeChanges[$changeKey] as $key => $value) {
                                    if (!is_numeric($value))
                                        continue;

                                    $fieldDef = $foreignFields->first(function ($field) use ($key) {
                                        $fieldName = strtolower(data_get($field, 'name'));
                                        $searchKey = strtolower($key);
                                        return $fieldName === $searchKey || $fieldName === str_replace('_id', '', $searchKey);
                                    });

                                    if ($fieldDef) {
                                        $displayColumn = data_get($fieldDef, 'relation_display_index')
                                            ?? data_get($fieldDef, 'relation_display_form')
                                            ?? 'name';

                                        $relationName = data_get($fieldDef, 'relation');

                                        if (!empty($relationName) && $activity->subject) {
                                            try {
                                                $relatedModel = $activity->subject->$relationName()->getRelated()->find($value);

                                                if ($relatedModel && isset($relatedModel->$displayColumn)) {
                                                    $attributeChanges[$changeKey][$key] = $relatedModel->$displayColumn;
                                                }
                                            } catch (\Throwable $e) {
                                            }
                                        }
                                    }
                                }
                            }
                        }
                        $activity->attribute_changes = $attributeChanges;
                    }
                }
            }
        });
    }
}