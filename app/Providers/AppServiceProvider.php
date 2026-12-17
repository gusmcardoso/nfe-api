<?php

declare(strict_types=1);

namespace App\Providers;

use App\Certificado\CertificadoFicticioStore;
use App\Certificado\CertificateStore;
use App\Certificado\LocalCertificateStore;
use App\Sefaz\FakeSefazGateway;
use App\Sefaz\NfephpSefazGateway;
use App\Sefaz\SefazGateway;
use App\Webhooks\DestinoSeguro;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use LogicException;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(LocalCertificateStore::class, fn () => new LocalCertificateStore(
            config()->string('nfe.certificado.arquivo'),
            config()->string('nfe.certificado.arquivo_da_senha'),
        ));

        // A SEFAZ simulada usa um certificado fictício; a de homologação, o verdadeiro.
        $this->app->singleton(CertificateStore::class, fn (Application $app) => match (config('nfe.sefaz')) {
            'simulada' => new CertificadoFicticioStore,
            'homologacao' => $app->make(LocalCertificateStore::class),
            default => throw new LogicException('SEFAZ deve ser "simulada" ou "homologacao".'),
        });

        $this->app->singleton(SefazGateway::class, fn (Application $app) => match (config('nfe.sefaz')) {
            'simulada' => new FakeSefazGateway,
            'homologacao' => $app->make(NfephpSefazGateway::class),
            default => throw new LogicException('SEFAZ deve ser "simulada" ou "homologacao".'),
        });

        $this->app->bind(DestinoSeguro::class, fn () => new DestinoSeguro(config()->boolean('nfe.webhook_rede_interna')));

        // Quem fala com a SEFAZ de verdade usa sempre o certificado verdadeiro.
        $this->app->when(NfephpSefazGateway::class)
            ->needs(CertificateStore::class)
            ->give(LocalCertificateStore::class);
    }

    public function boot(): void
    {
        // Fora de produção, consulta N+1, campo não preenchível e atributo inexistente viram erro.
        Model::shouldBeStrict(! $this->app->isProduction());

        RateLimiter::for('api', fn (Request $request) => Limit::perMinute(120)->by($request->user('sanctum')?->getAuthIdentifier() ?: $request->ip()));
    }
}
