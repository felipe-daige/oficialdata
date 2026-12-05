<?php

use App\Jobs\AndarCertidaoRiTipoJob;
use App\Models\CertidaoPedido;
use App\Models\User;
use App\Services\Accounts\AccountService;
use App\Services\Api\CatalogoApisProprias;
use App\Services\Api\Contracts\EspecificacaoApi;
use App\Services\Api\EspecificacaoCertidaoRiTipo;
use App\Services\Api\TokenApiService;
use App\Services\SaldoService;
use App\Support\Consultas\MargemOnrResolver;
use App\Support\Onr\AnexosOnr;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

/*
 * Certidão para fins de usucapião pela API pública (05/12/2026): cada documento sobe em `POST /v1/anexos` e volta
 * um código; a cotação leva os códigos em `campos.anexos`, por caixa, e segue o fluxo das outras certidões.
 */

function usApiAbrir(array $fechadas = []): void
{
    config(['consultas.registradores.certidoes_tipo.habilitado' => true, 'consultas.registradores.certidoes_tipo.somente_admin' => false,
        'consultas.registradores.certidoes_tipo.limite_pedidos' => -1, 'consultas.registradores.certidoes_tipo.fechadas' => $fechadas]);
    Route::middleware('api')->group(base_path('routes/api_publica.php'));
    app('router')->getRoutes()->refreshNameLookups();
}

/** @return array{0: \App\Models\Account, 1: User, 2: string} */
function usApiConta(array $escopos = ['consultas:todas']): array
{
    $owner = User::factory()->create(['empresa' => 'Conta API', 'cnpj' => '11222333000181', 'cpf' => null]);
    $conta = app(AccountService::class)->ensureForOwner($owner)->account;
    liberarApiTeste($owner);
    $texto = app(TokenApiService::class)->emitir($conta->fresh(), $owner, 'ERP', $escopos)['texto'];
    app(SaldoService::class)->add($owner, 500.0, type: 'purchase', description: 'Teste');

    return [$conta->fresh(), $owner, $texto];
}

function usApiH(string $t): array
{
    return ['Authorization' => 'Bearer '.$t, 'Accept' => 'application/json'];
}

function usApiPdf(string $nome = 'requerimento.pdf'): UploadedFile
{
    return UploadedFile::fake()->createWithContent($nome, "%PDF-1.4\n1 0 obj << >> endobj\ntrailer << >>\n%%EOF\n");
}

function usApiCorpo(array $anexos): array
{
    return ['imovel_uf' => 'SC', 'imovel_municipio' => 'Florianópolis', 'imovel_cartorio' => 1, 'campos' => ['anexos' => $anexos]];
}

beforeEach(function () {
    Http::preventStrayRequests();
    Queue::fake();
    Storage::fake('local');
    usApiAbrir();
});

it('usucapião abre na API junto com a tela e fecha com a trava por produto', function () {
    $spec = app(CatalogoApisProprias::class)->porSlug('certidao-usucapiao');
    expect($spec)->toBeInstanceOf(EspecificacaoCertidaoRiTipo::class)
        ->and($spec->integravel())->toBeTrue()
        ->and($spec->estado())->toBe(EspecificacaoApi::BETA)
        ->and($spec->formasDePedir())->toBe(['13' => 'Com os documentos da usucapião']);

    config(['consultas.registradores.certidoes_tipo.fechadas' => ['registradores_certidao_usucapiao']]);
    expect($spec->integravel())->toBeFalse();
});

it('a documentação ensina a subir os documentos e lista as caixas, sem travessão', function () {
    $spec = app(CatalogoApisProprias::class)->porSlug('certidao-usucapiao');
    $doc = json_encode([$spec->descricao(), $spec->notas(), $spec->parametros(), $spec->exemploRequisicao()], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    expect($doc)->toContain('POST /v1/anexos')->toContain('campos.anexos')->toContain('requerimento')->toContain('Memorial descritivo')
        ->toContain('20 MB')->not->toContain('—')->not->toContain('Idempotency');
    expect($spec->exemploRequisicao()['campos']['anexos'])->toHaveKey('requerimento');
});

it('o documento sobe por POST /v1/anexos e volta um código, sem cobrar', function () {
    [, $owner, $t] = usApiConta();

    $r = $this->post('/v1/anexos', ['arquivo' => usApiPdf()], usApiH($t))
        ->assertOk()->assertJsonPath('header.billable', false)->assertJsonPath('header.price', 0.0)
        ->assertJsonPath('data.0.nome', 'requerimento.pdf');
    $codigo = (string) $r->json('data.0.anexo');

    expect($codigo)->toMatch('/^[0-9a-f-]{36}$/')->and($r->json('data.0.tamanho'))->toBeGreaterThan(0);
    Storage::disk('local')->assertExists('anexos-onr/'.$owner->id.'/'.$codigo.'.pdf');
    expect(round((float) $owner->fresh()->credits, 2))->toBe(500.0);
});

it('documento que não é PDF nem JPG é recusado e nada fica guardado', function () {
    [, $owner, $t] = usApiConta();

    $this->post('/v1/anexos', ['arquivo' => UploadedFile::fake()->createWithContent('requerimento.pdf', '<html>não é pdf</html>')], usApiH($t))
        ->assertStatus(422);
    $this->post('/v1/anexos', [], usApiH($t))->assertStatus(422);

    expect(Storage::disk('local')->allFiles('anexos-onr'))->toBe([]);
});

it('token sem o escopo da usucapião não envia documento', function () {
    // Token antigo, de escopo por fonte (o emissor de hoje só dá `consultas:todas`).
    [$conta] = usApiConta();
    $t = $conta->createToken('Antigo', ['consultas:certidao-onus-reais'])->plainTextToken;

    $this->post('/v1/anexos', ['arquivo' => usApiPdf()], usApiH($t))->assertStatus(403);
    expect(Storage::disk('local')->allFiles('anexos-onr'))->toBe([]);
});

it('usucapião fechada depois do cache de rotas: o envio responde 404 e nada fica guardado', function () {
    [, , $t] = usApiConta();
    config(['consultas.registradores.certidoes_tipo.fechadas' => ['registradores_certidao_usucapiao']]);

    $this->post('/v1/anexos', ['arquivo' => usApiPdf()], usApiH($t))->assertStatus(404);
    expect(Storage::disk('local')->allFiles('anexos-onr'))->toBe([]);
});

it('a cotação leva os códigos dos documentos e o robô recebe o arquivo e o hash', function () {
    [, $owner, $t] = usApiConta();
    $requerimento = (string) $this->post('/v1/anexos', ['arquivo' => usApiPdf()], usApiH($t))->json('data.0.anexo');
    $planta = (string) $this->post('/v1/anexos', ['arquivo' => usApiPdf('planta.pdf')], usApiH($t))->json('data.0.anexo');

    $r = $this->postJson('/v1/orcamento/certidao-usucapiao', usApiCorpo(['requerimento' => $requerimento, 'planta' => $planta]), usApiH($t))
        ->assertStatus(202)->assertJsonPath('header.billable', false)->assertJsonPath('data.0.status', 'cotando')
        ->assertJsonPath('data.0.certidao', 'certidao-usucapiao');

    $p = CertidaoPedido::findOrFail((int) $r->json('data.0.cotacao'));
    $anexo = $p->alvo_contexto['campos']['anexos']['requerimento'];
    expect($p->tipo)->toBe('registradores_certidao_usucapiao')
        ->and($p->correlacao['canal'] ?? null)->toBe(MargemOnrResolver::CANAL_API)
        ->and($anexo['arquivo'])->toBe('anexos-onr/'.$owner->id.'/'.$requerimento.'.pdf')
        ->and($anexo['sha256'])->toBe(hash('sha256', Storage::disk('local')->get($anexo['arquivo'])))
        ->and(array_keys($p->alvo_contexto['campos']['anexos']))->toBe(['requerimento', 'planta']);
    Queue::assertPushed(AndarCertidaoRiTipoJob::class);
});

it('código de outra conta, caixa inventada ou anexos vazios são recusados sem abrir cotação', function () {
    [, , $t] = usApiConta();
    [, $outro] = usApiConta();
    $alheio = AnexosOnr::guardar($outro, usApiPdf())['token'];
    $meu = (string) $this->post('/v1/anexos', ['arquivo' => usApiPdf()], usApiH($t))->json('data.0.anexo');

    foreach ([['requerimento' => $alheio], ['inventada' => $meu], [], ['requerimento' => 'nao-e-codigo']] as $anexos) {
        $this->postJson('/v1/orcamento/certidao-usucapiao', usApiCorpo($anexos), usApiH($t))->assertStatus(422);
    }
    expect(CertidaoPedido::count())->toBe(0);
});
