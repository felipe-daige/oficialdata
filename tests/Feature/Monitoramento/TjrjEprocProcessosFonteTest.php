<?php

use App\Models\Processo;
use App\Services\Consultas\Fontes\Advocacia\TjrjEprocProcessosFonte;
use App\Services\Monitoramento\TribunalRouter;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * TJRJ no acervo eproc — a saída do bloqueio `600` da `tribunal/tjrj/processo`.
 *
 * Duas fixturas, dois smokes pagos de 2026-08-01 (R$ 0,24 cada), porque o endpoint tem DOIS modos
 * que devolvem coisas diferentes:
 *   · `..._relacao_200.json` — busca por `cnpj` (Light): 1000 processos, drill `null`;
 *   · `..._drill_200.json`   — busca por `numero_processo`: relação vazia, drill com 9 `eventos`.
 *
 * Reler é grátis; repetir cobra outra consulta.
 *
 * Spec: docs/produtos/monitoramento-processos/expansao-tribunais.md
 */
beforeEach(function () {
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'test-token');

    $this->relacao = json_decode(
        file_get_contents(base_path('tests/Fixtures/Consultas/tjrj_eproc_processos_relacao_200.json')),
        true,
    );
    $this->drill = json_decode(
        file_get_contents(base_path('tests/Fixtures/Consultas/tjrj_eproc_processos_drill_200.json')),
        true,
    );
});

test('a fonte nasce fechada — dois 200 nao bastam para vender', function () {
    config()->set('advocacia.fontes_publicas_liberadas', []);

    expect((new TjrjEprocProcessosFonte)->pronta())->toBeFalse();

    config()->set('advocacia.fontes_publicas_liberadas', ['tjrj_eproc_processos']);

    expect((new TjrjEprocProcessosFonte)->pronta())->toBeTrue();
});

test('busca por numero nao manda documento vazio junto — param invalido custa 607 pago', function () {
    $fonte = new TjrjEprocProcessosFonte;

    expect($fonte->params(['processo' => '3029472-36.2024.8.19.0038']))
        ->toBe(['numero_processo' => '30294723620248190038'])
        ->and($fonte->params(['tipo_pessoa' => 'PJ', 'cnpj' => '60444437000146']))
        ->toBe(['cnpj' => '60444437000146']);
});

test('modo RELACAO: 1000 processos com partes por extenso, e nenhuma movimentacao', function () {
    $fonte = new TjrjEprocProcessosFonte;
    $registros = $fonte->registrosDe($this->relacao);

    expect($registros)->toHaveCount(1000)
        ->and($registros[0]['numero_processo'])->toBe('3029472-36.2024.8.19.0038')
        ->and($registros[0]['reu'])->toBe('LIGHT SERVICOS DE ELETRICIDADE S A')
        // A relação NÃO carrega evento: monitorar por documento neste tribunal não detectaria nada.
        ->and($fonte->movimentacoesDe($registros[0]))->toBe([]);

    // Medido: `assunto` e `ultimo_evento` vêm vazios nos 1000 — a origem promete e não entrega.
    $comAssunto = array_filter($registros, fn ($r) => trim((string) ($r['assunto'] ?? '')) !== '');

    expect($comAssunto)->toBe([]);
});

test('modo DRILL: relacao vazia cai no processo, nao em "sumiu do acervo"', function () {
    $registros = (new TjrjEprocProcessosFonte)->registrosDe($this->drill);

    expect($registros)->toHaveCount(1)
        ->and($registros[0]['numero_processo'])->toBe('3029472-36.2024.8.19.0038')
        ->and(Processo::normalizarNumero($registros[0]['numero_processo']))
        ->toBe('30294723620248190038')
        ->and($registros[0]['eventos'])->toHaveCount(9);
});

test('movimentacoes saem de eventos, so a descricao, em ISO e da mais nova para a mais antiga', function () {
    $fonte = new TjrjEprocProcessosFonte;
    $movs = $fonte->movimentacoesDe($fonte->registrosDe($this->drill)[0]);

    expect($movs)->toHaveCount(9);

    // `28/07/2026 19:41:07` — com hora colada. Carbon leria 07/28 e quebraria; DataBr não.
    expect($movs[0]['data'])->toBe('2026-07-28')
        ->and($movs[0]['texto'])->toBe('PETIÇÃO')
        // `usuario` (matrícula do servidor) fora do texto: muda sem nada acontecer no processo e
        // faria o hash (data, texto) inventar movimentação nova a cada varredura.
        ->and($movs[0]['texto'])->not->toContain('RJ121095');

    $datas = array_column($movs, 'data');
    $ordenadas = $datas;
    rsort($ordenadas);

    expect($datas)->toBe($ordenadas);
});

test('dados do drill traduzem classe_acao, orgao_julgador OBJETO e assunto principal', function () {
    $fonte = new TjrjEprocProcessosFonte;
    $dados = $fonte->dadosProcessoDe($fonte->registrosDe($this->drill)[0]);

    expect($dados['classe'])->toBe('Execução Fiscal')
        // `orgao_julgador` é objeto — cru viraria array numa coluna de texto.
        ->and($dados['vara'])->toBe('Juízo da Central de Dívida Ativa da Comarca de Nova Iguaçu')
        ->and($dados['juiz'])->toBe('ADRIANA COSTA DOS SANTOS')
        // `principal` é a STRING "Sim", não booleano.
        ->and($dados['assunto'])->toContain('IPTU')
        ->and($dados['distribuicao_em'])->toStartWith('2024-12-28');
});

test('o roteador so oferece o TJRJ quando a fonte esta liberada', function () {
    config()->set('advocacia.fontes_publicas_liberadas', []);

    expect(app(TribunalRouter::class)->cobre('3029472-36.2024.8.19.0038'))->toBeFalse();

    // A revenda liberada sozinha NÃO devolve a cobertura: está fora de venda desde 2026-09-12
    // (`TjrjEprocForaDeVendaTest`), e o gate de lançamento não passa por cima disso.
    config()->set('advocacia.fontes_publicas_liberadas', ['tjrj_eproc_processos']);

    expect(app(TribunalRouter::class)->cobre('3029472-36.2024.8.19.0038'))->toBeFalse();

    // Desde 2026-09-17 quem atende o Rio é o eproc lido por nós (`EprocTjrjTest`), pelo número e
    // pelo documento da parte.
    config()->set('advocacia.fontes_publicas_liberadas', ['tjrj_eproc_primeiro_grau']);

    $fonte = app(TribunalRouter::class)->resolver('3029472-36.2024.8.19.0038');

    expect($fonte->chave())->toBe('tjrj_eproc_primeiro_grau')
        ->and($fonte->aceitaNumeroProcesso())->toBeTrue()
        ->and($fonte->aceitaBuscaPorDocumento())->toBeTrue();
});
