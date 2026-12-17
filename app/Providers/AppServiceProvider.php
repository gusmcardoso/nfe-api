<?php

declare(strict_types=1);

namespace App\Providers;

use App\Certificado\CertificateStore;
use App\Certificado\LocalCertificateStore;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(CertificateStore::class, fn () => new LocalCertificateStore(
            config()->string('nfe.certificado.arquivo'),
            config()->string('nfe.certificado.arquivo_da_senha'),
        ));
    }

    public function boot(): void
    {
        // Fora de produção, consulta N+1, campo não preenchível e atributo inexistente viram erro.
        Model::shouldBeStrict(! $this->app->isProduction());

        RateLimiter::for('api', fn (Request $request) => Limit::perMinute(120)->by($request->user('sanctum')?->getAuthIdentifier() ?: $request->ip()));
    }
}
