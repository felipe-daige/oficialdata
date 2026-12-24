<?php

use App\Jobs\ProcessarConsultaJob;
use App\Models\ConsultaLote;
use App\Models\ConsultaPendencia;
use App\Models\ConsultaResultado;
use App\Models\User;
use App\Services\Consultas\FecharLoteService;
use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\Fontes\Advocacia\PdpjProcessosFonte;
use App\Services\Consultas\Fontes\CndtFonte;
use App\Services\SaldoService;
use App\Support\Kyc\ComposicaoKycEmpresa;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

require_once __DIR__.'/../../Support/KycFontesFalsas.php';

uses(RefreshDatabase::class);

const MENSAGEM_PRAZO = 'Não consultado dentro do prazo de 5 minutos. O valor desta parte foi devolvido.';

/** Fonte paga de mentira: responde pela InfoSimples falsa e gasta `$demora` segundos do relógio. */
function fonteComDemora(string $chave, int $demora = 0): CndtFonte
{
    return new class($chave, $demora) extends CndtFonte
    {
        public function __construct(private string $nome, private int $demora) {}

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
            return true;
        }

        public function params(array $alvo): array
        {
            test()->travel($this->demora)->seconds();

            // `fonte` separa as chamadas no cache de dedup, que é por slug e parâmetros.
            return ['cnpj' => $alvo['cnpj'], 'fonte' => $this->nome];
        }

        public function normalizar(array $raw, string $status = 'sucesso'): array
        {
            return [$this->nome => ['status' => $status], 'consultas_realizadas' => [$this->nome]];
        }
    };
}

/** @return array{int, int, int} */
function loteComPrazo(?int $segundos, float $cobrado = 2.90): array
{
    $ids = montarLoteParticipante();
    ConsultaLote::findOrFail($ids[0])->forceFill([
        'creditos_cobrados' => $cobrado,
        'resultado_resumo' => $segundos === null ? null : ['prazo_segundos' => $segundos],
    ])->save();

    return $ids;
}

function rodarComPrazo(array $ids, array $fontes, array $precos): void
{
    [$loteId, $participanteId, $userId] = $ids;

    ProcessarConsultaJob::dispatchSync(
        loteId: $loteId, alvoTipo: 'participante', alvoId: $participanteId, userId: $userId,
        tabId: 'tab-test', consultasIncluidas: $fontes,
        alvo: ['cnpj' => '00000000000191', 'documento' => '00000000000191', 'tipo_pessoa' => 'PJ'],
        etapas: ['Preparando consulta'], somenteFontes: $fontes, precosVenda: $precos,
    );
}

function estornoDoAlvo(array $ids): float
{
    return (float) Cache::get("consulta_estorno:{$ids[0]}:participante:{$ids[1]}");
}

beforeEach(function () {
    config([
        'consultas.infosimples_ativo' => true,
        'consultas.providers.infosimples.token' => 'fixture',
        'consultas.retry.auto.cooldown_segundos' => 0,
    ]);
});

it('fonte que não começou dentro do prazo sai como não consultada e volta para o saldo pelo rateio', function () {
    Http::fake(['*' => Http::response(['code' => 200, 'header' => ['billable' => true], 'data' => [[]]], 200)]);
    $fontes = ['pgfn_devedores', 'quod_restritivo_acoes', 'cndt'];
    app()->instance(FonteRegistry::class, new FonteRegistry([
        fonteComDemora($fontes[0], 301), fonteComDemora($fontes[1]), fonteComDemora($fontes[2]),
    ]));
    $ids = loteComPrazo(300);
    $precos = ComposicaoKycEmpresa::ratear(2.90, $fontes);
    $saldo = app(SaldoService::class)->getBalance(User::findOrFail($ids[2]));

    rodarComPrazo($ids, $fontes, $precos);

    $dados = ConsultaResultado::where('consulta_lote_id', $ids[0])->first()->resultado_dados;
    $devolvido = $precos['quod_restritivo_acoes'] + $precos['cndt'];
    expect($dados['pgfn_devedores']['status'])->toBe('sucesso')
        ->and($dados['_fontes_erro'])->not->toHaveKey('pgfn_devedores')
        ->and($dados['_fontes_erro']['quod_restritivo_acoes']['status'])->toBe('nao_consultado')
        ->and($dados['_fontes_erro']['quod_restritivo_acoes']['mensagem'])->toBe(MENSAGEM_PRAZO)
        ->and($dados['_fontes_erro']['cndt']['status'])->toBe('nao_consultado')
        ->and(estornoDoAlvo($ids))->toEqualWithDelta($devolvido, 0.00001);
    Http::assertSentCount(1);

    app(FecharLoteService::class)->fechar($ids[0]);

    expect(app(SaldoService::class)->getBalance(User::findOrFail($ids[2])))->toBe(round($saldo + round($devolvido, 2), 2));
});

it('nova tentativa que não cabe no prazo não começa', function () {
    config(['consultas.retry.auto.cooldown_segundos' => 15]);
    Http::fake(['*' => Http::response(['code' => 600, 'header' => ['billable' => true]], 200)]);
    app()->instance(FonteRegistry::class, new FonteRegistry([fonteComDemora('cndt')]));
    $ids = loteComPrazo(10);

    rodarComPrazo($ids, ['cndt'], ['cndt' => 0.435]);

    Http::assertSentCount(1);
    expect(estornoDoAlvo($ids))->toBe(0.435);
});

it('PDPJ fora do ar: os tribunais saem sem consulta e o peso dos processos volta na hora', function () {
    Http::preventStrayRequests();
    $tribunais = PdpjProcessosFonte::chaves();
    config([
        'consultas.providers.pdpj.habilitado' => true,
        'consultas.fontes_pausadas' => [],
        'advocacia.fontes_publicas_liberadas' => $tribunais,
    ]);
    $ids = loteComPrazo(300);
    $precos = array_intersect_key(
        ComposicaoKycEmpresa::ratear(2.90, ComposicaoKycEmpresa::fontes()),
        array_flip($tribunais),
    );

    rodarComPrazo($ids, $tribunais, $precos);

    $dados = ConsultaResultado::where('consulta_lote_id', $ids[0])->first()->resultado_dados;
    expect(array_keys($dados['_fontes_erro']))->toEqualCanonicalizing($tribunais)
        ->and(estornoDoAlvo($ids))->toEqualWithDelta(array_sum($precos), 0.00001)
        ->and(estornoDoAlvo($ids))->toEqualWithDelta(2.90 * 0.35, 0.001)
        ->and(ConsultaPendencia::count())->toBe(0);
    Http::assertNothingSent();
});

it('lote sem prazo roda todas as fontes, por mais que demorem', function () {
    Http::fake(['*' => Http::response(['code' => 200, 'header' => ['billable' => true], 'data' => [[]]], 200)]);
    app()->instance(FonteRegistry::class, new FonteRegistry([
        fonteComDemora('pgfn_devedores', 301), fonteComDemora('cndt'),
    ]));
    $ids = loteComPrazo(null);

    rodarComPrazo($ids, ['pgfn_devedores', 'cndt'], ['pgfn_devedores' => 0.29, 'cndt' => 0.435]);

    $dados = ConsultaResultado::where('consulta_lote_id', $ids[0])->first()->resultado_dados;
    expect($dados['cndt']['status'])->toBe('sucesso')
        ->and($dados)->not->toHaveKey('_fontes_erro')
        ->and(estornoDoAlvo($ids))->toBe(0.0);
    Http::assertSentCount(2);
});

it('resposta INDETERMINADO volta ao saldo só no lote de KYC; nos outros segue cobrada', function (?array $resumo, float $estorno) {
    Http::fake(['*' => Http::response(['code' => 200, 'header' => ['billable' => true], 'data' => [[]]], 200)]);
    app()->instance(FonteRegistry::class, new FonteRegistry([
        fonteKyc('quod_restritivo_acoes', status: 'INDETERMINADO'), fonteKyc('cndt'),
    ]));
    $ids = loteComPrazo(null);
    ConsultaLote::findOrFail($ids[0])->forceFill(['resultado_resumo' => $resumo])->save();

    rodarComPrazo($ids, ['quod_restritivo_acoes', 'cndt'], ['quod_restritivo_acoes' => 1.16, 'cndt' => 0.435]);

    expect(estornoDoAlvo($ids))->toBe($estorno);
    Http::assertSentCount(2);
})->with([
    'lote de KYC' => [['kyc' => ['partes' => ['cobrancas', 'trabalhista'], 'pacotes' => 0], 'prazo_segundos' => 300], 1.16],
    'lote sem KYC' => [null, 0.0],
    'lote com prazo, sem KYC' => [['prazo_segundos' => 300], 0.0],
]);
