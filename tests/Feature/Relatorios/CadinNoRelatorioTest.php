<?php

use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\RelatorioPedido;
use App\Models\User;
use App\Services\Consultas\Fontes\Advocacia\CadinNacionalFonte;
use App\Services\Relatorios\AlvoRelatorio;
use App\Services\Relatorios\MontarRelatorio;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * CADIN Nacional no R1 (2026-10-07): entra em "Dívidas e protestos", acende amarelo pelo grupo
 * `divida` e, quando a lista da PGFN (dados abertos) diz Negativa mas o CADIN traz dívida da União,
 * o PDF avisa — a Fase A achou exatamente isso (R$ 1,1 mi parcelado no SISPAR).
 */
function relCadinPedido(array $dados): RelatorioPedido
{
    $user = User::factory()->create(['is_admin' => true, 'cnpj' => '11222333000181', 'empresa' => 'Escritório Teste']);
    $alvo = app(AlvoRelatorio::class)->resolver($user, '06007841000107', 'PJ', null, 'Análise de risco de contrato.');
    $lote = ConsultaLote::create(['user_id' => $user->id, 'status' => 'concluido', 'total_participantes' => 1, 'creditos_cobrados' => 0, 'origem' => 'relatorio', 'fontes_selecionadas' => []]);
    ConsultaResultado::create([
        'consulta_lote_id' => $lote->id,
        'participante_id' => $alvo['tipo'] === 'participante' ? $alvo['id'] : null,
        'cliente_id' => $alvo['tipo'] === 'cliente' ? $alvo['id'] : null,
        'resultado_dados' => $dados + ['razao_social' => 'EMPRESA TESTE', 'situacao_cadastral' => 'ATIVA'],
        'status' => 'sucesso', 'consultado_em' => now(),
    ]);

    return RelatorioPedido::create([
        'user_id' => $user->id, 'documento' => '06007841000107', 'tipo_pessoa' => 'PJ', 'ufs' => ['AL'],
        'finalidade' => 'Análise de risco de contrato.', 'status' => RelatorioPedido::STATUS_PROCESSANDO,
        'etapa' => RelatorioPedido::ETAPA_MONTAGEM, 'preco_cobrado' => 39,
        'alvo_tipo' => $alvo['tipo'], 'alvo_id' => $alvo['id'],
        'dados_identificacao' => ['nome' => 'EMPRESA TESTE', 'uf' => 'AL', 'situacao' => 'ATIVA'],
        'composicao' => ['principal' => ['AL' => ['pgfn_devedores', 'cadin_nacional']], 'processos' => []],
        'lotes' => ['principal' => [$lote->id]],
    ]);
}

function relCadinPositivo(): array
{
    $raw = json_decode((string) file_get_contents(base_path('tests/Fixtures/Sollos/cadin_59_pj_positivo.json')), true);

    return ['cadin_nacional' => (new CadinNacionalFonte)->normalizar($raw)['cadin_nacional']];
}

beforeEach(fn () => config()->set('services.gemini.key', ''));

it('CADIN positivo acende amarelo e mostra total, origem e o aviso de divergência com a PGFN', function () {
    $pedido = relCadinPedido(relCadinPositivo() + [
        'pgfn_devedores' => ['status' => 'Negativa', 'nada_consta' => true],
    ]);

    $dados = app(MontarRelatorio::class)->dados($pedido);
    $html = view('reports.relatorio.essencial', $dados)->render();

    expect(array_column($dados['dividas'], 'chave'))->toContain('cadin_nacional', 'pgfn_devedores')
        ->and($dados['semaforo']['cor'])->toBe(RelatorioPedido::SEMAFORO_AMARELO)
        ->and(collect($dados['semaforo']['gatilhos'])->pluck('chave'))->toContain('cadin_nacional')
        ->and($html)->toContain('R$ 1.108.735,45')
        ->and($html)->toContain('Dívida ativa da União (PGFN)')
        ->and($html)->toContain('Esta inscrição consta no CADIN Nacional e não consta na lista de dados abertos da PGFN; as bases têm cobertura e atualização diferentes');
});

it('sem dívida da União no CADIN, ou com a PGFN também positiva, não há aviso', function (array $pgfn) {
    $pedido = relCadinPedido(relCadinPositivo() + ['pgfn_devedores' => $pgfn]);

    $html = view('reports.relatorio.essencial', app(MontarRelatorio::class)->dados($pedido))->render();

    expect($html)->not->toContain('Esta inscrição consta no CADIN Nacional e não consta na lista de dados abertos da PGFN; as bases têm cobertura e atualização diferentes');
})->with([
    'PGFN positiva' => [['status' => 'Positiva', 'nada_consta' => false, 'total_divida' => 1000]],
]);

it('CADIN nada consta: linha negativa, sem aviso', function () {
    $raw = json_decode((string) file_get_contents(base_path('tests/Fixtures/Sollos/cadin_52_pf_nada_consta.json')), true);
    $pedido = relCadinPedido(['cadin_nacional' => (new CadinNacionalFonte)->normalizar($raw)['cadin_nacional'],
        'pgfn_devedores' => ['status' => 'Negativa', 'nada_consta' => true]]);

    $dados = app(MontarRelatorio::class)->dados($pedido);
    $html = view('reports.relatorio.essencial', $dados)->render();

    expect(collect($dados['dividas'])->firstWhere('chave', 'cadin_nacional')['situacao'])->toBe('negativa')
        ->and($html)->not->toContain('Esta inscrição consta no CADIN Nacional e não consta na lista de dados abertos da PGFN; as bases têm cobertura e atualização diferentes');
});
