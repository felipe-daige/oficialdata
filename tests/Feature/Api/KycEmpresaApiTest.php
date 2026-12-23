<?php

use App\Models\Cliente;
use App\Models\ConsultaLote;
use App\Models\SaldoTransacao;
use App\Models\User;
use App\Services\Accounts\AccountService;
use App\Services\Api\TokenApiService;
use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\Fontes\Advocacia\PdpjProcessosFonte;
use App\Services\Consultas\Fontes\CndtFonte;
use App\Services\Consultas\ThrottleProvider;
use App\Services\SaldoService;
use App\Support\Kyc\ComposicaoKycEmpresa;
use Illuminate\Bus\PendingBatch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

/** `POST /v1/consultas/kyc-empresa` e o acompanhamento (docs/plataforma/api/kyc-empresa.md). */
const CNPJ_KYC = '19131243000197';

/** Fonte de mentira do KYC: a chave da composição, respondendo pela InfoSimples falsa. */
function fonteKyc(string $chave, bool $pronta = true): CndtFonte
{
    return new class($chave, $pronta) extends CndtFonte
    {
        public function __construct(private string $nome, private bool $no_ar) {}

        public function chave(): string
        {
            return $this->nome;
        }

        public function fornece(): array
        {
            return [$this->nome];
        }

        public function pronta(): bool
        {
            return $this->no_ar;
        }

        public function provider(): string
        {
            return 'infosimples';
        }

        public function aplicavelPara(array $alvo): bool
        {
            return true;
        }

        public function custoCreditos(): float
        {
            return 0.0;
        }

        public function aceitaPessoa(): array
        {
            return ['PJ'];
        }

        public function params(array $alvo): array
        {
            // `fonte` separa as chamadas no cache de dedup, que é por slug e parâmetros.
            return ['cnpj' => $alvo['cnpj'] ?? $alvo['documento'], 'fonte' => $this->nome];
        }

        public function normalizar(array $raw, string $status = 'sucesso'): array
        {
            $bloco = $this->nome === 'cadastro'
                ? ['razao_social' => 'ALVO LTDA', 'situacao_cadastral' => 'ATIVA']
                : [$this->nome => ['status' => 'Negativa', 'registros' => []]];

            return $bloco + ['consultas_realizadas' => [$this->nome]];
        }
    };
}

/** @param  list<string>  $foraDoAr */
function registrarFontesKyc(array $foraDoAr = []): void
{
    app()->instance(FonteRegistry::class, new FonteRegistry(array_map(
        fn (string $chave) => fonteKyc($chave, ! in_array($chave, $foraDoAr, true)),
        ComposicaoKycEmpresa::fontes(),
    )));
}

/** @return array{0: User, 1: string} */
function contaKyc(bool $admin = true, float $saldo = 100.0, string $escopo = 'consultas:todas', string $tipoSaldo = 'purchase'): array
{
    $owner = User::factory()->create(['is_admin' => $admin]);
    $conta = app(AccountService::class)->ensureForOwner($owner)->account;
    liberarApiTeste($owner);
    Cliente::create([
        'user_id' => $owner->id, 'tipo_pessoa' => 'PJ', 'documento' => '11222333000181',
        'nome' => 'Integrador', 'razao_social' => 'Integrador', 'is_empresa_propria' => true, 'ativo' => true,
    ]);
    // Token novo é sempre `consultas:todas`; o de uma fonte só é o legado.
    $texto = $escopo === 'consultas:todas'
        ? app(TokenApiService::class)->emitir($conta->refresh(), $owner, 'ERP', [$escopo])['texto']
        : $conta->createToken('ERP', [$escopo])->plainTextToken;
    if ($saldo > 0) {
        app(SaldoService::class)->add($owner, $saldo, type: $tipoSaldo, description: 'Teste');
    }

    return [$owner->refresh(), $texto];
}

function postarKyc(string $texto, array $corpo = []): Illuminate\Testing\TestResponse
{
    Auth::forgetGuards();

    return test()->withHeaders(['Authorization' => "Bearer {$texto}"])
        ->postJson('/v1/consultas/kyc-empresa', array_merge(['cpf_cnpj' => CNPJ_KYC], $corpo));
}

function lerKyc(string $texto, string $protocolo): Illuminate\Testing\TestResponse
{
    Auth::forgetGuards();

    return test()->withHeaders(['Authorization' => "Bearer {$texto}"])->getJson("/v1/consultas/{$protocolo}");
}

function debitadoKyc(User $owner): float
{
    return round(abs((float) SaldoTransacao::where('user_id', $owner->id)->where('type', 'consulta_lote')->sum('amount')), 2);
}

beforeEach(function () {
    Storage::fake('local');
    config([
        'consultas.infosimples_ativo' => true,
        'consultas.providers.infosimples.token' => 'fixture',
        'consultas.retry.auto.max_tentativas' => 0,
        'consultas.retry.auto.por_fonte' => [],
    ]);
    registrarFontesKyc();
    // Sem a janela de 1 chamada por segundo: são 42 fontes por lote.
    app()->instance(ThrottleProvider::class, Mockery::mock(ThrottleProvider::class)->shouldIgnoreMissing());
    Http::fake(['*' => Http::response(['code' => 200, 'header' => ['billable' => true], 'data' => [[]]], 200)]);
});

it('CNPJ válido: 202, débito do pacote e um job na fila da API com todas as fontes', function () {
    Bus::fake();
    [$owner, $texto] = contaKyc();

    $r = postarKyc($texto)->assertStatus(202);

    $lote = ConsultaLote::findOrFail((int) $r->json('data.0.protocolo'));
    expect((float) $r->json('header.price'))->toBe(2.90)
        ->and(debitadoKyc($owner))->toBe(2.90)
        ->and($lote->origem)->toBe(ConsultaLote::ORIGEM_API)
        ->and($lote->resultado_resumo)->toEqual([
            'api_slug' => 'kyc-empresa',
            'kyc' => ['partes' => ['dividas', 'cobrancas', 'trabalhista', 'processos']],
            'prazo_segundos' => 300,
        ])
        ->and($lote->sensivel_finalidade)->toBe('KYC de cliente (prevenção à lavagem de dinheiro)');
    Bus::assertBatched(function (PendingBatch $batch) {
        $job = $batch->jobs->first();

        return $batch->queue() === 'api' && $batch->jobs->count() === 1
            && count($job->somenteFontes) === count(ComposicaoKycEmpresa::fontes())
            && array_diff(ComposicaoKycEmpresa::fontes(), $job->somenteFontes) === []
            && round(array_sum($job->precosVenda), 4) === 2.90;
    });
});

it('CPF, CNPJ inválido e blocos inválidos: 422 sem lote nem débito', function (array $corpo, string $mensagem) {
    [$owner, $texto] = contaKyc();

    $r = postarKyc($texto, $corpo)->assertStatus(422);

    expect(json_encode($r->json(), JSON_UNESCAPED_UNICODE))->toContain($mensagem)
        ->and(ConsultaLote::count())->toBe(0)
        ->and(debitadoKyc($owner))->toBe(0.0);
})->with([
    'CPF' => [['cpf_cnpj' => '52998224725'], 'Só CNPJ'],
    'CNPJ errado' => [['cpf_cnpj' => '19131243000100'], 'Documento inválido'],
    'lista vazia' => [['blocos' => []], 'Blocos inválidos'],
    'só cadastro' => [['blocos' => ['cadastro']], 'Blocos inválidos'],
    'parte desconhecida' => [['blocos' => ['processos', 'socios']], 'Blocos inválidos'],
]);

it('sem escopo 403, saldo insuficiente 402 e conta que não é admin 404, sempre sem lote', function () {
    [, $semEscopo] = contaKyc(escopo: 'consultas:cndt');
    postarKyc($semEscopo)->assertStatus(403);

    [, $semSaldo] = contaKyc(saldo: 1.0);
    postarKyc($semSaldo)->assertStatus(402);

    [, $cliente] = contaKyc(admin: false);
    postarKyc($cliente)->assertStatus(404);

    expect(ConsultaLote::count())->toBe(0);
});

it('cobranças sem o primeiro depósito recusa na porta; sem elas o KYC sai', function () {
    config(['advocacia.fontes_exigem_deposito' => ['quod_restritivo_acoes']]);
    [$owner, $texto] = contaKyc(tipoSaldo: 'manual_add');

    $r = postarKyc($texto)->assertStatus(402);
    expect(json_encode($r->json(), JSON_UNESCAPED_UNICODE))->toContain('primeiro depósito')
        ->and(ConsultaLote::count())->toBe(0);

    postarKyc($texto, ['blocos' => ['processos']])->assertStatus(202);
    expect(debitadoKyc($owner))->toBe(1.90);
});

it('só processos: cobra a parte e roda cadastro mais os tribunais', function () {
    Bus::fake();
    [$owner, $texto] = contaKyc();

    $r = postarKyc($texto, ['blocos' => ['processos']])->assertStatus(202);

    expect(debitadoKyc($owner))->toBe(1.90)
        ->and($r->json('data.0.partes'))->toBe(['processos'])
        ->and(ConsultaLote::sole()->sensivel_finalidade)->toBeNull();
    Bus::assertBatched(fn (PendingBatch $batch) => collect($batch->jobs->first()->somenteFontes)->sort()->values()->all()
        === collect(['cadastro', ...PdpjProcessosFonte::chaves()])->sort()->values()->all());
});

it('concluído: o GET traz veredito e blocos, e o resumo do lote guarda as partes depois do fechamento', function () {
    [, $texto] = contaKyc();
    $protocolo = postarKyc($texto)->assertStatus(202)->json('data.0.protocolo');

    $lote = ConsultaLote::findOrFail((int) $protocolo);
    expect($lote->status)->toBe(ConsultaLote::STATUS_CONCLUIDO)
        ->and($lote->resultado_resumo['kyc']['partes'])->toBe(ComposicaoKycEmpresa::PARTES_PAGAS)
        ->and($lote->resultado_resumo['api_slug'])->toBe('kyc-empresa');

    $r = lerKyc($texto, $protocolo)->assertOk();

    expect($r->json('data.0.veredito'))->toBe('sem_apontamentos')
        ->and(array_keys($r->json('data.0.blocos')))->toBe(['cadastro', 'dividas', 'cobrancas', 'trabalhista', 'processos'])
        ->and($r->json('data.0.blocos.cadastro.razao_social'))->toBe('ALVO LTDA')
        ->and($r->json('data.0.documento'))->toBe('***0197')
        ->and((float) $r->json('data.0.devolvido'))->toBe(0.0)
        ->and((float) $r->json('header.price'))->toBe(2.90);
});

it('PDPJ falho: incompleto, e devolve a soma das partes dos tribunais no rateio', function () {
    Http::swap(new Illuminate\Http\Client\Factory);
    Http::fake(fn ($request) => Http::response(
        str_starts_with((string) ($request['fonte'] ?? ''), PdpjProcessosFonte::PREFIXO)
            ? ['code' => 600, 'header' => ['billable' => false]]
            : ['code' => 200, 'header' => ['billable' => true], 'data' => [[]]],
        200,
    ));
    [, $texto] = contaKyc();
    $protocolo = postarKyc($texto)->assertStatus(202)->json('data.0.protocolo');

    $doBloco = round(array_sum(array_intersect_key(
        ComposicaoKycEmpresa::ratear(2.90, ComposicaoKycEmpresa::fontes()),
        array_flip(PdpjProcessosFonte::chaves()),
    )), 2);
    $r = lerKyc($texto, $protocolo)->assertOk();

    expect($r->json('data.0.veredito'))->toBe('incompleto')
        ->and($r->json('data.0.blocos.processos.situacao'))->toBe('nao_consultado')
        ->and($r->json('data.0.blocos.processos.tribunais_nao_consultados'))->toHaveCount(count(PdpjProcessosFonte::chaves()))
        ->and((float) $r->json('data.0.devolvido'))->toBe($doBloco)
        ->and((float) $r->json('header.price'))->toBe(round(2.90 - $doBloco, 2));
});

it('fonte fora do ar no aceite não é cobrada e sai como não consultada', function () {
    registrarFontesKyc(foraDoAr: ['quod_restritivo_acoes']);
    [$owner, $texto] = contaKyc();

    $protocolo = postarKyc($texto)->assertStatus(202)->json('data.0.protocolo');
    $r = lerKyc($texto, $protocolo)->assertOk();

    expect(debitadoKyc($owner))->toBe(1.74)
        ->and($r->json('data.0.veredito'))->toBe('incompleto')
        ->and($r->json('data.0.blocos.cobrancas.situacao'))->toBe('nao_consultado')
        ->and((float) $r->json('data.0.devolvido'))->toBe(0.0);
});

it('nada no ar: 602 sem lote nem débito', function () {
    registrarFontesKyc(foraDoAr: array_values(array_diff(ComposicaoKycEmpresa::fontes(), ['cadastro'])));
    [$owner, $texto] = contaKyc();

    $r = postarKyc($texto);

    expect((int) $r->json('code'))->toBe(602)
        ->and(ConsultaLote::count())->toBe(0)
        ->and(debitadoKyc($owner))->toBe(0.0);
});

it('orçamento cota o mesmo valor do aceite, sem lote nem débito, e `cnpj` vale como alias', function () {
    [$owner, $texto] = contaKyc();

    $r = test()->withHeaders(['Authorization' => "Bearer {$texto}"])
        ->postJson('/v1/orcamento/kyc-empresa', ['cnpj' => CNPJ_KYC, 'blocos' => ['processos', 'trabalhista']])
        ->assertOk();

    expect((float) $r->json('data.0.preco.total'))->toBe(2.40)
        ->and($r->json('data.0.disponivel'))->toBeTrue()
        ->and(debitadoKyc($owner))->toBe(0.0)
        ->and(ConsultaLote::count())->toBe(0);
});
