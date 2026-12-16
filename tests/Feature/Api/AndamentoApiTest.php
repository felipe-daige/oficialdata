<?php

use App\Models\Cliente;
use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\RelatorioPedido;
use App\Models\User;
use App\Services\Api\AndamentoApi;
use App\Services\Api\LeituraDocumentoApi;
use App\Support\Reports\LaudoImovel;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/* O que a Ficha mostra ao vivo e depois de pronto (16/12/2026): só o que de fato rodou, sem lote nem documento de terceiro. */

it('a história da matrícula sai na ordem do cartório, com a baixa e sem CPF nem CNPJ no trecho', function () {
    $atos = LeituraDocumentoApi::atos([
        'cadeia' => [
            ['ato' => 'R.-5/28.651', 'data' => '01/11/2024', 'forma' => 'compra_e_venda', 'valor' => 'R$135.000,00', 'trecho' => 'VENDEU a VITORIA, CPF 529.982.247-25, pelo preço',
                'transmitentes' => [['nome' => 'MARILENE SOUZA']], 'adquirentes' => [['nome' => 'VITORIA LIMA', 'documento' => '52998224725']]],
            ['ato' => 'R.-1/28.651', 'data' => '26/10/2012', 'forma' => 'compra_e_venda', 'valor' => 'R$ 45.650,57', 'trecho' => 'Pelo contrato', 'transmitentes' => [['nome' => 'FUNDO X']], 'adquirentes' => [['nome' => 'MARILENE SOUZA']]],
        ],
        'proprietarios_atuais' => [['nome' => 'CAIXA ECONÔMICA FEDERAL', 'ato' => 'R.-7/28.651', 'data_aquisicao' => '04/08/2026', 'forma_aquisicao' => 'Consolidação da propriedade fiduciária', 'trecho' => 'CNPJ 00.360.305/0001-04 consolida']],
        'onus_cancelados' => [
            ['ato' => 'R.-2/28.651', 'data' => '17/01/2013', 'tipo' => 'alienacao_fiduciaria', 'credor' => 'FAR', 'ato_cancelamento' => 'AV.-4/28.651', 'data_cancelamento' => '14/11/2024'],
            ['ato' => 'R.-6/28.651', 'data' => '14/11/2024', 'tipo' => 'alienacao_fiduciaria', 'credor' => 'CAIXA ECONÔMICA FEDERAL', 'ato_cancelamento' => 'R.-7/28.651', 'data_cancelamento' => '04/08/2026'],
        ],
        'onus_vigentes' => [['ato' => 'R.-7/28.651', 'data' => '04/08/2026', 'tipo' => 'outro', 'credor' => 'CAIXA ECONÔMICA FEDERAL', 'trecho' => 'incide a restrição']],
    ]);

    expect(array_map(fn ($a) => [$a['ato'], $a['tipo']], $atos))->toBe([
        ['R.-1/28.651', 'transmissao'], ['R.-2/28.651', 'onus'], ['AV.-4/28.651', 'baixa'], ['R.-5/28.651', 'transmissao'],
        ['R.-6/28.651', 'onus'], ['R.-7/28.651', 'transmissao'], ['R.-7/28.651', 'onus'],
    ])
        // A consolidação já é um ato da cadeia: não vira uma segunda baixa.
        ->and($atos[4]['baixa_em'])->toBe('04/08/2026')
        ->and($atos[3]['para'])->toBe(['Vitoria Lima'])
        // "outro" com a palavra restrição no texto vira Restrição, nunca "Outro".
        ->and($atos[6]['titulo'])->toBe('Restrição')
        ->and(json_encode($atos, JSON_UNESCAPED_UNICODE))->not->toContain('529.982')->not->toContain('00.360.305')->toContain('(CPF)')->toContain('(CNPJ)');
});

it('consulta de pessoa aberta diz o que cada órgão já respondeu', function () {
    $u = User::factory()->create();
    $lote = ConsultaLote::create(['user_id' => $u->id, 'status' => ConsultaLote::STATUS_PROCESSANDO, 'total_participantes' => 1, 'creditos_cobrados' => 0,
        'origem' => ConsultaLote::ORIGEM_PARCEIRO, 'tab_id' => 'doc-andamento-1', 'fontes_selecionadas' => ['cndt', 'certidao_trf'],
        'resultado_resumo' => ['documento_parceiro' => ['doc' => 'certidao-trabalhista', 'pessoa' => true, 'chaves' => ['cndt', 'certidao_trf']]]]);
    $cliente = Cliente::create(['user_id' => $u->id, 'tipo_pessoa' => 'PF', 'documento' => '11144477735', 'nome' => 'MARIA DA SILVA', 'ativo' => true]);
    ConsultaResultado::create(['consulta_lote_id' => $lote->id, 'cliente_id' => $cliente->id, 'alvo_tipo' => 'cliente', 'status' => ConsultaResultado::STATUS_PENDENTE,
        'resultado_dados' => ['cndt' => ['status' => 'Negativa']]]);

    $a = app(AndamentoApi::class)->documento($lote);
    expect(array_column($a['tribunais'], 'estado'))->toBe(['nada', 'fila'])
        ->and($lote->fresh()->resultado_resumo)->not->toHaveKey('busca_nacional');
});

it('relatório aberto devolve cada consulta; fechado, nada', function () {
    $u = User::factory()->create();
    $p = RelatorioPedido::create(['user_id' => $u->id, 'tipo' => 'imovel', 'tipo_pessoa' => 'PF', 'documento' => '52998224725', 'status' => RelatorioPedido::STATUS_PROCESSANDO,
        'finalidade' => 'Compra de imóvel', 'preco_cobrado' => 0, 'composicao' => []]);
    $a = app(AndamentoApi::class)->relatorio($p);
    expect($a)->toHaveKeys(['iniciado_em', 'totais', 'etapas', 'consultas'])->and($a['etapas'])->not->toBeEmpty();
    $p->update(['status' => RelatorioPedido::STATUS_PRONTO]);
    expect(app(AndamentoApi::class)->relatorio($p->fresh()))->toBeNull();
});

it('o laudo da tela tem o mesmo sinal e os mesmos pontos do PDF', function () {
    $d = ['conferencia' => ['vendedores' => [['nome' => 'MARIA', 'resultado' => 'confere']]], 'vendedores' => [], 'achadosMatricula' => [], 'donos' => [], 'donosSemDocumento' => [], 'prefeitura' => [],
        'processosOnus' => [], 'semResposta' => [], 'semaforo' => ['cor' => 'amarelo', 'gatilhos' => []], 'checklist' => \App\Services\Relatorios\MontarRelatorioImovel::CHECKLIST,
        'leituraDados' => ['imovel' => ['matricula' => '28.651', 'cartorio' => '1º Ofício'], 'onus_vigentes' => [['tipo' => 'alienacao_fiduciaria', 'credor' => 'BANCO X', 'ato' => 'R.6', 'valor' => 'R$ 100.000,00']]]];
    $t = LaudoImovel::tela($d);
    expect($t['sinal'])->toBe(LaudoImovel::sinal($d['semaforo'], LaudoImovel::pontos($d)))
        ->and($t['pontos'][0]['titulo'])->toBe('Alienação fiduciária na matrícula')->and($t['pontos'][0]['detalhe'])->toBeArray()
        ->and($t['imovel'])->toMatchArray(['matricula' => '28.651', 'cartorio' => '1º Ofício', 'endereco' => null])
        ->and($t['lista'][0])->toHaveKeys(['titulo', 'apoio', 'quem']);
});

it('pesquisa prévia pronta devolve os imóveis em campos, sem vínculo que a fonte não disse', function () {
    $u = User::factory()->create();
    $lote = ConsultaLote::create(['user_id' => $u->id, 'status' => ConsultaLote::STATUS_CONCLUIDO, 'total_participantes' => 1, 'creditos_cobrados' => 0,
        'origem' => ConsultaLote::ORIGEM_PARCEIRO, 'tab_id' => 'doc-andamento-2', 'fontes_selecionadas' => ['pesquisa_previa_bens'],
        'resultado_resumo' => ['documento_parceiro' => ['doc' => 'pesquisa-previa', 'chave' => 'pesquisa_previa_bens']]]);
    $cliente = Cliente::create(['user_id' => $u->id, 'tipo_pessoa' => 'PF', 'documento' => '11144477735', 'nome' => 'MARIA DA SILVA', 'ativo' => true]);
    ConsultaResultado::create(['consulta_lote_id' => $lote->id, 'cliente_id' => $cliente->id, 'alvo_tipo' => 'cliente', 'status' => ConsultaResultado::STATUS_SUCESSO, 'consultado_em' => now(),
        'resultado_dados' => ['pesquisa_previa_bens' => ['status' => 'Positiva', 'uf' => 'SP', 'cobertura' => ['cartorios_consultados' => 320],
            'imoveis' => [['matricula' => '12.340', 'cartorio' => '1º Oficial de Registro de Imóveis', 'cidade' => 'Jundiaí', 'uf' => 'SP']]]]]);

    $r = app(AndamentoApi::class)->resultado($lote);
    expect($r['ufs']['SP']['cartorios'])->toBe(320)->and($r['bens'])->toHaveCount(1)
        ->and($r['bens'][0])->toMatchArray(['tipo' => 'imovel_matriculado', 'matricula' => '12.340', 'uf' => 'SP', 'vinculo' => null])
        ->and(json_encode($r))->not->toContain('11144477735');
});
