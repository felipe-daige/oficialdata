<?php

use App\Jobs\ProcessarConsultaJob;
use App\Models\ConsultaResultado;
use App\Services\Api\BuscaNacional\FatiasBuscaNacional;
use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\Pdpj\PdpjTransporte;
use App\Services\Consultas\Pdpj\ReservaPdpj;
use App\Support\Consultas\ChavesEstornoLote;
use App\Support\NomeFonte;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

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

function reservaItemTribunal(int $grau, string $sigla = 'TJSP', string $segmento = '8.26'): array
{
    return [
        'numeroProcesso' => "100000{$grau}-11.2025.{$segmento}.0100", 'nivelSigilo' => 0, 'siglaTribunal' => $sigla,
        'tramitacoes' => [[
            'ativo' => true, 'tribunal' => ['sigla' => $sigla], 'grau' => ['sigla' => 'G'.$grau, 'numero' => $grau],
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
    $t = reservaTransporte([['http' => 200, 'corpo' => ['total' => 1, 'content' => [reservaItemTribunal(1)]]]]);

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

function rodarPlanoReserva(array $precos, bool $fatiado): array
{
    [$loteId, $participanteId, $userId] = montarLoteParticipante();
    $fatias = $fatiado ? FatiasBuscaNacional::de(array_keys($precos)) : [array_keys($precos)];
    expect($fatias)->toHaveCount($fatiado ? 2 : 1);
    $estornos = [];
    foreach ($fatias as $i => $somente) {
        $fatia = $fatiado ? $i : null;
        ProcessarConsultaJob::dispatchSync(
            loteId: $loteId, alvoTipo: 'participante', alvoId: $participanteId, userId: $userId, tabId: 'tab-test',
            consultasIncluidas: array_keys($precos), somenteFontes: $somente, fatia: $fatia,
            alvo: ['cnpj' => '19131243000197', 'tipo_pessoa' => 'PJ', 'somente_relacao' => true],
            etapas: ['Preparando consulta'], precosVenda: array_intersect_key($precos, array_flip($somente)),
        );
        $estornos[] = Cache::get(ChavesEstornoLote::valor($loteId, 'participante', $participanteId, $fatia));
    }

    return [ConsultaResultado::where('consulta_lote_id', $loteId)->firstOrFail()->resultado_dados, $estornos];
}

it('preserva os dois graus e o preço da chave vendida quando só o segundo já usava o PDPJ', function (string $tribunal, string $segmento, bool $fatiado) {
    $propria = "{$tribunal}_pje_primeiro_grau";
    $segundo = "pdpj_processos_{$tribunal}_g2";
    config(['consultas.fontes_pausadas' => [$propria]]);
    Http::preventStrayRequests();
    $itens = [
        reservaItemTribunal(1, strtoupper($tribunal), $segmento),
        reservaItemTribunal(2, strtoupper($tribunal), $segmento),
    ];
    $pagina = ['http' => 200, 'corpo' => ['total' => 2, 'content' => $itens]];
    $t = reservaTransporte([$pagina, $pagina]);
    [$dados, $estornos] = rodarPlanoReserva([$propria => 1.25, $segundo => 0.5], $fatiado);
    expect($estornos)->toEqual($fatiado ? [0.0, 0.0] : [0.0]);
    expect($dados[$propria]['status'])->toBe('Positiva')
        ->and($dados[$segundo]['status'])->toBe('Positiva')
        ->and($dados)->not->toHaveKey("pdpj_processos_{$tribunal}_g1")
        ->and($dados['_fontes_meta'])->toHaveCount(2)
        ->and($dados['_fontes_meta'][$propria]['preco'])->toBe(1.25)
        ->and($dados['_fontes_meta'][$segundo]['preco'])->toBe(0.5)
        ->and(array_column($t->chamadas, 1))->toBe(array_fill(0, 2, str_replace('.', '', $segmento)));
    foreach ([$propria, $segundo] as $i => $chave) {
        // A Ficha lê o rótulo real do bloco ou, na fonte original, o do catálogo.
        $origem = $dados[$chave]['origem_por_grau'] ?? NomeFonte::de($chave);
        expect(array_column($dados[$chave]['registros'], 'processo'))->toBe([$itens[$i]['numeroProcesso']])
            ->and($origem)->toContain(strtoupper($tribunal), 'PDPJ', ($i + 1).'º grau')
            ->and($dados[$chave]['mensagem'])->toContain('PDPJ')->not->toContain('pela fonte própria')
            ->and((float) $dados['_fontes_meta'][$chave]['custo'])->toBe(0.0);
    }
    expect($dados[$propria]['origem_por_grau'])->toBe(strtoupper($tribunal).', 1º grau pelo PDPJ (CNJ)')
        ->and($dados[$propria]['sistema_origem'])->toBe('PDPJ');
    Http::assertNothingSent();
})->with([
    'TJPB no mesmo job' => ['tjpb', '8.15', false],
    'TRF1 no mesmo job' => ['trf1', '4.01', false],
    'TJPB por sistema' => ['tjpb', '8.15', true],
    'TRF1 por sistema' => ['trf1', '4.01', true],
]);

it('só permite reserva do grau ausente e reconhece a substituta que já está no plano', function () {
    $t = reservaTransporte([]);
    $registro = app(FonteRegistry::class);
    $troca = app(ReservaPdpj::class);
    $alvo = ['cnpj' => '19131243000197', 'tipo_pessoa' => 'PJ'];
    $propria = $registro->get('trf1_pje_segundo_grau');
    $primeiro = $registro->get('pdpj_processos_trf1_g1');

    expect($troca->para($propria, $alvo, [$registro->get('pdpj_processos_trf1_g2')]))->toBeNull()
        ->and($troca->para($propria, $alvo, [$registro->get('pdpj_processos_trf1')]))->toBeNull();
    $reserva = $troca->para($propria, $alvo, [$primeiro]);
    expect($reserva?->chave())->toBe('trf1_pje_segundo_grau')
        ->and($reserva->slug())->toBe('pdpj/processos/trf1/g2')
        ->and($troca->para($propria, $alvo, [$primeiro, $reserva]))->toBeNull()
        ->and($t->chamadas)->toBeEmpty();
});

it('o PDPJ do outro grau não autoriza substituir com sessão inválida ou pessoa incompatível', function () {
    $registro = app(FonteRegistry::class);
    $troca = app(ReservaPdpj::class);
    $propria = $registro->get('tjpb_pje_primeiro_grau');
    $plano = [$registro->get('pdpj_processos_tjpb_g2')];
    $alvo = ['cnpj' => '19131243000197', 'tipo_pessoa' => 'PJ'];

    reservaTransporte([], false);
    expect($troca->para($propria, $alvo, $plano))->toBeNull();
    reservaTransporte([]);
    expect($troca->para($propria, ['tipo_pessoa' => 'PF'] + $alvo, $plano))->toBeNull()
        ->and($troca->para($propria, ['cpf' => '11111111111', 'tipo_pessoa' => 'PF'], $plano))->toBeNull();
    config(['consultas.providers.pdpj.pessoas' => ['PF']]);
    expect($troca->para($propria, $alvo, $plano))->toBeNull();
});

it('uma reserva substituta com leitura parcial vazia do primeiro grau não declara nada consta', function () {
    reservaTransporte([]);
    $registro = app(FonteRegistry::class);
    $chave = 'trf1_pje_primeiro_grau';
    $reserva = app(ReservaPdpj::class)->para($registro->get($chave), ['cnpj' => '19131243000197'], [
        $registro->get('pdpj_processos_trf1_g2'),
    ]);

    $bloco = $reserva->normalizar(['data' => [['processos' => [], 'relacao_parcial' => true]]])[$chave];
    expect($bloco)->toMatchArray([
        'status' => 'INDETERMINADO', 'nada_consta' => false, 'relacao_parcial' => true,
        'origem_por_grau' => 'TRF1, 1º grau pelo PDPJ (CNJ)',
    ]);
});

it('uma reserva combinada do TJCE já contratada em outra fatia evita uma segunda consulta ao PDPJ', function () {
    $propria = 'tjce_pje_primeiro_grau';
    $combinada = 'pdpj_processos_tjce';
    expect(config('advocacia.pdpj_ao_lado_da_propria'))->toContain('tjce');
    config(['consultas.fontes_pausadas' => [$propria]]);
    Http::preventStrayRequests();
    $pagina = ['http' => 200, 'corpo' => ['total' => 1, 'content' => [reservaItemTribunal(1, 'TJCE', '8.06')]]];
    $t = reservaTransporte([$pagina, $pagina]);
    [$dados, $estornos] = rodarPlanoReserva([$propria => 1.25, $combinada => 0.5], true);
    expect($t->chamadas)->toHaveCount(1)
        ->and($dados[$propria]['status'])->toBe('INDISPONIVEL')
        ->and($dados[$combinada]['status'])->toBe('Positiva')
        ->and($estornos)->toEqual([1.25, 0.0]);
});
