<?php

declare(strict_types=1);

use App\Certificado\CertificadoIndisponivel;
use App\Certificado\LocalCertificateStore;
use App\Models\ClienteApi;
use App\Models\Emitente;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Sanctum;
use Tests\Support\CertificadoDeTeste;

beforeEach(function () {
    $this->pasta = sys_get_temp_dir().'/certificado-'.bin2hex(random_bytes(4));
    File::makeDirectory($this->pasta);
    File::put("{$this->pasta}/c.p12", CertificadoDeTeste::p12());
    File::put("{$this->pasta}/c.senha", CertificadoDeTeste::SENHA."\n");
    config(['nfe.certificado' => ['arquivo' => "{$this->pasta}/c.p12", 'arquivo_da_senha' => "{$this->pasta}/c.senha"]]);
});

afterEach(fn () => File::deleteDirectory($this->pasta));

it('abre o certificado e lê o CNPJ', function () {
    expect(app(LocalCertificateStore::class)->abrir()->getCnpj())->toBe('11222333000181');
});

it('explica o problema sem revelar a senha', function (Closure $estragar, string $mensagem) {
    $estragar($this->pasta);

    try {
        app(LocalCertificateStore::class)->abrir();
        $this->fail('Deveria ter falhado.');
    } catch (CertificadoIndisponivel $erro) {
        expect($erro->getMessage())->toContain($mensagem)
            ->and((string) $erro)->not->toContain(CertificadoDeTeste::SENHA)
            ->and($erro->getPrevious())->toBeNull();
    }
})->with([
    'senha errada' => [fn (string $p) => File::put("{$p}/c.senha", 'outra'), 'senha errada ou arquivo corrompido'],
    'arquivo corrompido' => [fn (string $p) => File::put("{$p}/c.p12", 'lixo'), 'senha errada ou arquivo corrompido'],
    'sem o certificado' => [fn (string $p) => File::delete("{$p}/c.p12"), 'O arquivo do certificado'],
    'sem a senha' => [fn (string $p) => File::delete("{$p}/c.senha"), 'O arquivo da senha'],
    'vencido' => [function (string $p) {
        File::put("{$p}/c.p12", CertificadoDeTeste::p12(dias: 0));
        sleep(2); // o relógio aqui é o do OpenSSL: travel() não funciona
    }, 'venceu em'],
]);

it('não deixa a senha nem a chave aparecerem na resposta ou no log', function () {
    $log = "{$this->pasta}/teste.log";
    config(['app.debug' => true, 'logging.channels.teste' => ['driver' => 'single', 'path' => $log], 'logging.default' => 'teste']);
    Log::forgetChannel('teste');
    Sanctum::actingAs(ClienteApi::factory()->create());
    Route::get('/api/v1/quebra', function (LocalCertificateStore $store) {
        (fn (string $senha, string $chave) => throw new RuntimeException('falha no envio'))(
            CertificadoDeTeste::SENHA, $store->abrir()->privateKey->__toString(),
        );
    });

    $resposta = $this->get('/api/v1/quebra')->assertInternalServerError()->getContent();

    expect(File::get($log))->toContain('falha no envio') // o erro foi mesmo registrado
        ->and($resposta.File::get($log))
        ->not->toContain(substr(CertificadoDeTeste::SENHA, 0, 10))
        ->not->toContain('BEGIN PRIVATE KEY');
});

it('o comando confere se o certificado é do emitente', function (string $cnpj, int $saida) {
    Emitente::factory()->create(['cnpj' => $cnpj]);

    $this->artisan('certificado:conferir')->assertExitCode($saida);
})->with([
    'o próprio' => ['11222333000181', 0],
    'filial da mesma empresa' => ['11222333000262', 0],
    'outra empresa' => ['12ABC34501DE35', 1],
]);
