<?php

use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\RelatorioPedido;
use App\Models\User;
use App\Services\Relatorios\AlvoRelatorio;
use App\Services\Relatorios\MontarRelatorio;
use Illuminate\Support\Facades\Storage;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * A montagem: semáforo, seções e o PDF. O PDF é testado pelo que ele PROMETE: existe, tem tamanho
 * de documento, traz o documento formatado, o aviso do teto de páginas e a base privada separada.
 */
function relMontarPedido(string $tipo = 'PJ'): RelatorioPedido
{
    $user = User::factory()->create(['is_admin' => true, 'cnpj' => '11222333000181', 'empresa' => 'Escritório Teste']);
    $doc = $tipo === 'PJ' ? '00000000000191' : '52998224725';
    $alvo = app(AlvoRelatorio::class)->resolver($user, $doc, $tipo, null, 'Análise de risco de contrato.');

    $pedido = RelatorioPedido::create([
        'user_id' => $user->id, 'documento' => $doc, 'tipo_pessoa' => $tipo, 'ufs' => ['SP'],
        'finalidade' => 'Análise de risco de contrato.', 'status' => RelatorioPedido::STATUS_PROCESSANDO,
        'etapa' => RelatorioPedido::ETAPA_MONTAGEM, 'preco_cobrado' => 39,
        'alvo_tipo' => $alvo['tipo'], 'alvo_id' => $alvo['id'],
        'dados_identificacao' => ['nome' => $tipo === 'PJ' ? 'BANCO DO BRASIL SA' : 'FULANO DE TAL', 'uf' => 'DF', 'situacao' => 'ATIVA', 'nascimento_confirmado' => true],
        'composicao' => [
            'principal' => ['DF' => ['cnd_federal', 'ceis', 'cnep', 'pgfn_devedores'], 'SP' => ['certidao_tjsp_civel']],
            'processos' => ['SP' => ['tjsp_esaj_primeiro_grau']],
            'paginacao' => ['tjsp_esaj_primeiro_grau' => ['total_paginas' => 50, 'buscadas_ate' => 20, 'restantes' => 30]],
            'indisponiveis' => ['protestos'],
            'ufs_sem_cobertura' => [],
        ],
    ]);

    $registros = [];
    foreach (range(1, 40) as $i) {
        $registros[] = ['processo' => sprintf('%07d-11.2024.8.26.0100', $i), 'classe' => 'Execução', 'assunto' => 'Cobrança',
            'distribuicao' => sprintf('%02d/01/2024', ($i % 28) + 1), 'valor_acao' => 'R$ '.number_format($i * 1000, 2, ',', '.'), 'foro' => 'Foro Central'];
    }

    $dados = [
        'razao_social' => 'BANCO DO BRASIL SA', 'situacao_cadastral' => 'ATIVA', 'endereco' => ['uf' => 'DF', 'municipio' => 'BRASILIA'],
        'qsa' => [['nome' => 'UNIAO FEDERAL', 'cpf_cnpj' => '00394460000141', 'qualificacao' => 'Acionista', 'data_entrada' => '1966-08-01']],
        'cnd_federal' => ['status' => 'Positiva com efeitos de negativa', 'emissao_data' => '01/10/2026', 'comprovante_arquivo' => 'comprovantes/1/x.pdf'],
        'ceis' => ['status' => 'Negativa', 'nada_consta' => true],
        'pgfn_devedores' => ['status' => 'Negativa', 'nada_consta' => true],
        'certidao_tjsp_civel' => ['status' => 'Positiva'],
        'tjsp_esaj_primeiro_grau' => ['status' => 'Positiva', 'registros' => $registros, 'pagina_atual' => 1, 'total_paginas' => 50, 'paginas_coletadas' => range(2, 20)],
        '_fontes_erro' => ['cnep' => ['status' => 'fatal']],
    ];
    if ($tipo === 'PF') {
        $dados['investigativa_cpf'] = ['nome' => 'FULANO DE TAL', 'nascimento' => '07/08/1980', 'enderecos' => ['RUA X, 1, CAMPO GRANDE-MS 79040040'], 'telefones' => ['67999990000']];
        $dados['cadastro_pf'] = ['nome' => 'FULANO DE TAL', 'situacao_cadastral' => 'REGULAR'];
    }

    $lote = ConsultaLote::create(['user_id' => $user->id, 'status' => 'concluido', 'total_participantes' => 1, 'creditos_cobrados' => 0, 'origem' => 'relatorio', 'fontes_selecionadas' => []]);
    ConsultaResultado::create([
        'consulta_lote_id' => $lote->id,
        'participante_id' => $alvo['tipo'] === 'participante' ? $alvo['id'] : null,
        'cliente_id' => $alvo['tipo'] === 'cliente' ? $alvo['id'] : null,
        'resultado_dados' => $dados, 'status' => 'sucesso', 'consultado_em' => now(),
    ]);
    $pedido->update(['lotes' => ['principal' => [$lote->id]]]);

    return $pedido->fresh();
}

beforeEach(fn () => config()->set('services.gemini.key', ''));

it('monta semáforo amarelo com os gatilhos certos', function () {
    $dados = app(MontarRelatorio::class)->dados(relMontarPedido());

    $chaves = array_column($dados['semaforo']['gatilhos'], 'chave');
    expect($dados['semaforo']['cor'])->toBe('amarelo')
        ->and($chaves)->toContain('certidao_tjsp_civel', 'tjsp_esaj_primeiro_grau', 'cnep')
        ->and($chaves)->not->toContain('cnd_federal', 'protestos')
        ->and($dados['leitura']['origem'])->toBe('regra');
});

it('declara o teto de páginas e mostra no máximo 30 processos', function () {
    $dados = app(MontarRelatorio::class)->dados(relMontarPedido());
    $proc = $dados['processos'][0];

    expect($proc['aviso'])->toContain('Há mais 30 páginas')
        ->and($proc['mostrados'])->toHaveCount(30)
        ->and($proc['total'])->toBe(40);
});

it('o HTML do PDF traz documento formatado, fontes sem resposta e indisponíveis', function () {
    $dados = app(MontarRelatorio::class)->dados(relMontarPedido());
    $html = view('reports.relatorio.essencial', $dados)->render();

    expect($html)->toContain('00.000.000/0001-91')
        ->and($html)->toContain('Não responderam a tempo')
        ->and($html)->toContain('Fonte fora do ar ou pausada')
        ->and($html)->toContain('Há mais 30 páginas')
        ->and($html)->not->toContain('Base privada ·');
});

it('CPF traz a base privada em seção separada, sem telefone', function () {
    $dados = app(MontarRelatorio::class)->dados(relMontarPedido('PF'));
    $html = view('reports.relatorio.essencial', $dados)->render();

    expect($html)->toContain('Base privada · indício')
        ->and($html)->toContain('CAMPO GRANDE-MS')
        ->and($html)->not->toContain('67999990000')
        ->and($html)->toContain('529.982.247-25');
});

it('gera o PDF, grava em Meus Arquivos e fecha o pedido', function () {
    Storage::fake('local');
    $pedido = relMontarPedido();

    app(MontarRelatorio::class)->gerar($pedido);
    $pedido->refresh();

    expect($pedido->status)->toBe(RelatorioPedido::STATUS_PRONTO)
        ->and($pedido->semaforo)->toBe('amarelo')
        ->and($pedido->arquivo_path)->toStartWith("arquivos/{$pedido->user_id}/")
        ->and(Storage::disk('local')->size($pedido->arquivo_path))->toBeGreaterThan(1024)
        ->and($pedido->paginas)->toBeGreaterThan(1)
        ->and($pedido->hash_doc)->not->toBeEmpty();
});
