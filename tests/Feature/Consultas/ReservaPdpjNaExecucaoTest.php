<?php

use App\Jobs\ProcessarConsultaJob;
use App\Models\ConsultaResultado;
use App\Services\Consultas\Pdpj\PdpjTransporte;
use Illuminate\Support\Facades\Cache;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * PDPJ de reserva NA EXECUÇÃO (18/11/2026): fonte processual própria fora do ar (breaker ou pausa)
 * no momento em que o job roda não vira INDISPONIVEL se o PDPJ cobre o mesmo tribunal e grau — a
 * reserva roda no lugar e entrega sob a chave vendida. Sem reserva pronta, segue o caminho antigo.
 */
function reservaTransporte(array $respostas, bool $vivo = true): object
{
    $falso = new class($respostas, $vivo) extends PdpjTransporte
    {
        public array $chamadas = [];

        public function __construct(private array $respostas, private bool $vivo) {}

        public function disponivel(): bool
        {
            return $this->vivo;
        }

        // O plano pergunta pela sessão desde 20/11/2026 (`PdpjProcessosFonte::pronta`).
        public function sessaoValida(): bool
        {
            return $this->vivo;
        }

        public function buscar(string $documento, string $jtr, ?string $searchAfter = null): ?array
        {
            $this->chamadas[] = [$documento, $jtr, $searchAfter];

            return array_shift($this->respostas);
        }
    };
    app()->instance(PdpjTransporte::class, $falso);

    return $falso;
}

function reservaItemTjsp(int $grau): array
{
    return [
        'numeroProcesso' => '1000001-11.2025.8.26.0100', 'nivelSigilo' => 0, 'siglaTribunal' => 'TJSP',
        'tramitacoes' => [[
            'ativo' => true, 'tribunal' => ['sigla' => 'TJSP'], 'grau' => ['sigla' => 'G'.$grau, 'numero' => $grau],
            'classe' => [['descricao' => 'PROCEDIMENTO COMUM CÍVEL']], 'orgaoJulgador' => ['nome' => '1ª Vara Cível'],
            'partes' => [['polo' => 'PASSIVO', 'tipoParte' => 'RÉU', 'nome' => 'EMPRESA ALVO LTDA',
                'documentosPrincipais' => [['numero' => '19131243000197']], 'representantes' => []]],
        ]],
    ];
}

beforeEach(function () {
    config()->set('consultas.providers.pdpj.habilitado', true);
    config()->set('advocacia.fontes_publicas_liberadas', array_values(array_unique([
        ...(array) config('advocacia.fontes_publicas_liberadas'), 'tjsp_esaj_primeiro_grau', 'pdpj_processos_tjsp_g1',
    ])));
    config()->set('consultas.fontes_pausadas', ['tjsp_esaj_primeiro_grau']);
});

function rodarTjspPausado(): array
{
    [$loteId, $participanteId, $userId] = montarLoteParticipante();
    ProcessarConsultaJob::dispatchSync(
        loteId: $loteId,
        alvoTipo: 'participante',
        alvoId: $participanteId,
        userId: $userId,
        tabId: 'tab-test',
        consultasIncluidas: ['tjsp_esaj_primeiro_grau'],
        alvo: ['cnpj' => '19131243000197', 'tipo_pessoa' => 'PJ'],
        etapas: ['Preparando consulta'],
        precosVenda: ['tjsp_esaj_primeiro_grau' => 1.0],
    );

    return [ConsultaResultado::where('consulta_lote_id', $loteId)->first(), $loteId, $participanteId];
}

it('fonte própria fora do ar: a reserva PDPJ do mesmo grau entrega sob a chave vendida', function () {
    $t = reservaTransporte([['http' => 200, 'corpo' => ['total' => 1, 'content' => [reservaItemTjsp(1)]]]]);

    [$r, $loteId, $participanteId] = rodarTjspPausado();
    $bloco = $r->resultado_dados['tjsp_esaj_primeiro_grau'] ?? null;

    expect($t->chamadas[0][1] ?? null)->toBe('826')
        ->and($bloco)->not->toBeNull()
        ->and($bloco['status'])->not->toBe('INDISPONIVEL')
        ->and(json_encode($bloco, JSON_UNESCAPED_UNICODE))->toContain('1000001-11.2025.8.26.0100')
        ->and($bloco['mensagem'])->toContain('PDPJ')
        ->and($r->resultado_dados)->not->toHaveKey('pdpj_processos_tjsp_g1')
        ->and((float) Cache::get("consulta_estorno:{$loteId}:participante:{$participanteId}"))->toBe(0.0);
});

it('sem sessão PDPJ, a fonte própria fora do ar segue INDISPONIVEL e estorna', function () {
    reservaTransporte([], false);

    [$r, $loteId, $participanteId] = rodarTjspPausado();

    expect($r->resultado_dados['tjsp_esaj_primeiro_grau']['status'])->toBe('INDISPONIVEL')
        ->and((float) Cache::get("consulta_estorno:{$loteId}:participante:{$participanteId}"))->toBe(1.0);
});
