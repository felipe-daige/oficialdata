<?php

use App\Models\Cliente;
use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\Participante;
use App\Models\User;
use App\Services\Consultas\ConcluirTelefoneDireto;
use App\Services\Consultas\Dto\ResultadoFonte;
use App\Services\Consultas\TitularAutomatico;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);
beforeEach(fn () => Http::preventStrayRequests());

function telefoneDiretoResultado(array $bloco = [], array $loteExtra = [], array $dadosExtra = []): ConsultaResultado
{
    $user = User::factory()->create();
    $propria = Cliente::forceCreate(['user_id' => $user->id, 'nome' => 'Solicitante', 'documento' => '39053344705', 'tipo_pessoa' => 'PF', 'is_empresa_propria' => true]);
    $lote = ConsultaLote::forceCreate(array_replace(['user_id' => $user->id, 'status' => 'concluido',
        'fontes_selecionadas' => ['titular_telefone'], 'resultado_resumo' => ['telefone_direto' => true],
        'total_participantes' => 1, 'creditos_cobrados' => 1, 'sensivel_finalidade' => 'Verificação de contrato do titular'], $loteExtra));

    return ConsultaResultado::forceCreate(['consulta_lote_id' => $lote->id, 'cliente_id' => $propria->id,
        'alvo_tipo' => 'cliente', 'alvo_documento' => $propria->documento, 'status' => 'sucesso', 'consultado_em' => now(),
        'resultado_dados' => array_replace(['_alvo_contexto' => ['documento' => $propria->documento, 'nome' => 'Solicitante', 'telefone' => '11987654321'],
            'titular_telefone' => array_replace(['titular_documento' => '52998224725', 'titular_nome' => 'Maria Titular', 'telefone' => '11987654321',
                'logradouro' => 'Rua das Flores', 'numero' => '15', 'complemento' => 'Casa', 'bairro' => 'Centro', 'municipio' => 'Campinas', 'uf' => 'SP', 'cep' => '13010000'], $bloco)], $dadosExtra)]);
}

/** O cadastro grátis que roda no SOLICITANTE antes de o telefone revelar o titular. */
function cadastroDoSolicitante(): array
{
    return [
        'razao_social' => 'ESCRITORIO SOLICITANTE LTDA',
        'nome_fantasia' => 'ESCRITORIO',
        'situacao_cadastral' => 'ATIVA',
        'motivo_situacao_cadastral' => 'SEM MOTIVO',
        'natureza_juridica' => 'Sociedade Simples Pura',
        'regime_tributario' => 'Lucro Real',
        'capital_social' => 1607708,
        'porte' => 'DEMAIS',
        'telefone_1' => '1636034400',
        'qsa' => [['nome' => 'Socio Um', 'tipo' => 'PF']],
        'cnaes' => [['codigo' => '6911701', 'descricao' => 'Advocacia', 'principal' => true]],
        'endereco' => ['uf' => 'SP', 'municipio' => 'RIBEIRAO PRETO', 'logradouro' => 'AVENIDA COSTABILE ROMANO'],
        'simples_nacional' => false,
        'mei' => false,
        'consultas_realizadas' => ['situacao_cadastral', 'dados_cadastrais', 'endereco', 'cnaes', 'qsa', 'regime_tributario', 'titular_telefone'],
        '_fontes_meta' => [
            'cadastro' => ['status' => 'sucesso', 'codigo' => 200, 'custo' => 0, 'billable' => false],
            'titular_telefone' => ['status' => 'sucesso', 'codigo' => 200, 'custo' => 1, 'billable' => true],
        ],
        '_rede_execucao' => ['ativa' => 'titular_telefone', 'fontes' => [
            ['chave' => 'cadastro', 'nome' => 'Situação Cadastral e Análise Fiscal (grátis)', 'atributos' => ['situacao_cadastral', 'qsa'], 'executada' => 'cadastro'],
            ['chave' => 'titular_telefone', 'nome' => 'Titular e endereço pelo telefone', 'atributos' => ['titular_telefone'], 'executada' => 'titular_telefone'],
        ]],
    ];
}

it('telefone direto nao cria participante antes do fechamento', function () {
    $r = telefoneDiretoResultado();
    app(TitularAutomatico::class)->aposResultado($r->consulta_lote_id, 'cliente', $r->cliente_id,
        new ResultadoFonte('titular_telefone', ['titular_telefone' => $r->resultado_dados['titular_telefone']], 'sucesso'));
    expect(Participante::count())->toBe(0)->and(Cliente::count())->toBe(1);
});

it('cadastra titular por CPF com todos os dados retornados e associa o resultado sem nova chamada', function () {
    $r = telefoneDiretoResultado();
    $solicitanteId = $r->cliente_id;
    app(ConcluirTelefoneDireto::class)->execute($r->consulta_lote_id);
    $cliente = Cliente::where('documento', '52998224725')->sole();
    expect($cliente->nome)->toBe('Maria Titular')->and($cliente->endereco)->toBe('Rua das Flores')
        ->and($cliente->numero)->toBe('15')->and($cliente->complemento)->toBe('Casa')->and($cliente->bairro)->toBe('Centro')
        ->and($cliente->municipio)->toBe('Campinas')->and($cliente->uf)->toBe('SP')->and($cliente->cep)->toBe('13010000')
        ->and($cliente->telefone)->toBe('11987654321')
        ->and($cliente->origem_ref['lgpd']['finalidade'])->toBe('Verificação de contrato do titular');
    $r->refresh();
    expect($r->cliente_id)->toBe($cliente->id)->not->toBe($solicitanteId)
        ->and($r->alvo_documento)->toBe('52998224725')->and($r->resultado_dados['_alvo_contexto']['documento'])->toBe('52998224725')
        ->and($r->resultado_dados['_solicitacao_telefone']['nome'])->toBe('Solicitante')
        ->and(Participante::count())->toBe(0);
    app(ConcluirTelefoneDireto::class)->execute($r->consulta_lote_id);
    expect(Cliente::where('documento', '52998224725')->count())->toBe(1)->and(ConsultaResultado::count())->toBe(1)
        ->and(ConsultaLote::count())->toBe(1);
});

it('reusa cliente da conta, completa lacunas e preserva cadastro manual', function () {
    $r = telefoneDiretoResultado();
    $cliente = Cliente::forceCreate(['user_id' => $r->lote->user_id, 'tipo_pessoa' => 'PF', 'documento' => '52998224725',
        'nome' => 'Nome mantido', 'endereco' => 'Endereço manual']);
    app(ConcluirTelefoneDireto::class)->execute($r->consulta_lote_id);
    expect($r->fresh()->cliente_id)->toBe($cliente->id)->and($cliente->fresh()->nome)->toBe('Nome mantido')
        ->and($cliente->fresh()->endereco)->toBe('Endereço manual')->and($cliente->fresh()->telefone)->toBe('11987654321')
        ->and(Cliente::count())->toBe(2);
});

it('CPF igual em outra conta nao cruza dono nem dados', function () {
    $r = telefoneDiretoResultado();
    $outro = Cliente::forceCreate(['user_id' => User::factory()->create()->id, 'nome' => 'Conta alheia', 'documento' => '52998224725']);
    app(ConcluirTelefoneDireto::class)->execute($r->consulta_lote_id);
    expect($r->fresh()->cliente_id)->not->toBe($outro->id)->and($r->fresh()->cliente->user_id)->toBe($r->lote->user_id)
        ->and($outro->fresh()->telefone)->toBeNull();
});

it('sem CPF valido ou nome preserva resultado e informa pendencia', function (array $bloco) {
    $r = telefoneDiretoResultado($bloco);
    app(ConcluirTelefoneDireto::class)->execute($r->consulta_lote_id);
    expect(Cliente::count())->toBe(1)->and($r->fresh()->resultado_dados['titular_telefone']['cadastro_titular'])->toContain('não devolveu');
    expect($r->fresh()->cliente_id)->toBeNull()->and($r->fresh()->alvo_documento)->toBeNull();
})->with([[['titular_documento' => '***982247**']], [['titular_documento' => '11111111111']], [['titular_nome' => '']]]);

it('respeita limite de clientes sem perder resultado pago', function () {
    $r = telefoneDiretoResultado();
    $entitlements = Mockery::mock(\App\Services\Entitlements\EntitlementService::class);
    $entitlements->shouldReceive('firstOrCreateClienteComCap')->once()->andReturnNull();
    app()->instance(\App\Services\Entitlements\EntitlementService::class, $entitlements);
    app(ConcluirTelefoneDireto::class)->execute($r->consulta_lote_id);
    expect(Cliente::count())->toBe(1)->and($r->fresh()->resultado_dados['titular_telefone']['cadastro_titular'])->toContain('limite de clientes');
});

it('API e consultas combinadas conservam contrato existente sem cadastro automatico como cliente', function (array $extra) {
    $r = telefoneDiretoResultado([], $extra);
    app(ConcluirTelefoneDireto::class)->execute($r->consulta_lote_id);
    expect(Cliente::count())->toBe(1)->and($r->fresh()->resultado_dados)->not->toHaveKey('_titular_cliente');
})->with([[['origem' => ConsultaLote::ORIGEM_API]], [['fontes_selecionadas' => ['titular_telefone', 'cndt']]]]);

it('fechamento preserva marcador, settle estorno e somente depois associa titular', function () {
    \Illuminate\Support\Facades\Bus::fake();
    \Illuminate\Support\Facades\Notification::fake();
    // Lote ainda aberto: fechar um lote já `concluido` não estorna de novo (guarda de estorno duplo).
    $r = telefoneDiretoResultado([], ['status' => ConsultaLote::STATUS_PROCESSANDO]);
    $original = $r->cliente_id;
    \Illuminate\Support\Facades\Cache::put('consulta_estorno:'.$r->consulta_lote_id.':cliente:'.$original, 0.5);
    $webhook = Mockery::mock(\App\Services\Api\WebhookApiService::class);
    $webhook->shouldReceive('notificarConclusao')->once();
    app()->instance(\App\Services\Api\WebhookApiService::class, $webhook);
    $aviso = Mockery::mock(\App\Services\Consultas\AvisoConsultaConcluidaService::class);
    $aviso->shouldReceive('avisar')->once();
    app()->instance(\App\Services\Consultas\AvisoConsultaConcluidaService::class, $aviso);
    $antes = app(\App\Services\SaldoService::class)->getBalance($r->lote->user);
    app(\App\Services\Consultas\FecharLoteService::class)->fechar($r->consulta_lote_id, ['engine' => 'laravel']);
    expect($r->fresh()->cliente_id)->not->toBe($original)
        ->and($r->lote->fresh()->resultado_resumo['telefone_direto'])->toBeTrue()
        ->and((float) app(\App\Services\SaldoService::class)->getBalance($r->lote->user->fresh()))->toBe((float) $antes + 0.5);
});

it('cadastro do solicitante sai da linha quando ela passa a ser do titular', function () {
    $r = telefoneDiretoResultado([], [], cadastroDoSolicitante());
    app(ConcluirTelefoneDireto::class)->execute($r->consulta_lote_id);
    $dados = $r->fresh()->resultado_dados;

    // Nada do CNPJ do solicitante no nível de cima: é dali que `blocoCadastro()` monta o card.
    foreach (['razao_social', 'nome_fantasia', 'situacao_cadastral', 'natureza_juridica', 'regime_tributario',
        'capital_social', 'porte', 'qsa', 'cnaes', 'endereco', 'simples_nacional', 'mei', 'telefone_1'] as $chave) {
        expect($dados)->not->toHaveKey($chave);
    }

    expect($dados['_solicitacao_telefone']['nome'])->toBe('Solicitante')
        ->and($dados['_solicitacao_telefone']['cadastro']['razao_social'])->toBe('ESCRITORIO SOLICITANTE LTDA')
        ->and($dados['_solicitacao_telefone']['cadastro']['situacao_cadastral'])->toBe('ATIVA')
        ->and($dados['_solicitacao_telefone']['cadastro']['qsa'])->toHaveCount(1)
        ->and($dados['_solicitacao_telefone']['fontes_meta']['cadastro']['status'])->toBe('sucesso')
        ->and($dados['consultas_realizadas'])->toBe(['titular_telefone'])
        ->and(array_keys($dados['_fontes_meta']))->toBe(['titular_telefone'])
        ->and(array_column($dados['_rede_execucao']['fontes'], 'chave'))->toBe(['titular_telefone'])
        // O que a linha realmente entregou continua intacto.
        ->and($dados['titular_telefone']['titular_nome'])->toBe('Maria Titular')
        ->and($dados['_alvo_contexto']['documento'])->toBe('52998224725');
});

it('card de cadastro nao aparece no detalhe do titular', function () {
    $r = telefoneDiretoResultado([], [], cadastroDoSolicitante());
    app(ConcluirTelefoneDireto::class)->execute($r->consulta_lote_id);
    $blocos = app(\App\Services\Consultas\ResultadoDetalhePresenter::class)->blocos($r->fresh());
    expect(collect($blocos)->pluck('chave')->all())->not->toContain('cadastro')
        ->and(json_encode($blocos, JSON_UNESCAPED_UNICODE))->not->toContain('ESCRITORIO SOLICITANTE')
        ->and(json_encode($blocos, JSON_UNESCAPED_UNICODE))->not->toContain('RIBEIRAO PRETO');
});

it('cadastro do solicitante tambem sai quando o titular nao pode ser cadastrado', function () {
    $r = telefoneDiretoResultado(['titular_documento' => '11111111111'], [], cadastroDoSolicitante());
    app(ConcluirTelefoneDireto::class)->execute($r->consulta_lote_id);
    $dados = $r->fresh()->resultado_dados;
    expect($dados)->not->toHaveKey('razao_social')->not->toHaveKey('qsa')
        ->and($dados['_solicitacao_telefone']['cadastro']['razao_social'])->toBe('ESCRITORIO SOLICITANTE LTDA')
        ->and($dados['titular_telefone']['cadastro_titular'])->toContain('não devolveu');
});

it('historico nao rotula o CPF do titular com a razao social do solicitante', function () {
    $r = telefoneDiretoResultado([], [], cadastroDoSolicitante());
    app(ConcluirTelefoneDireto::class)->execute($r->consulta_lote_id);
    $lote = ConsultaLote::with(['resultados.cliente', 'resultados.participante', 'plano'])->find($r->consulta_lote_id);
    $linha = app(\App\Services\Consultas\HistoricoConsultaPresenter::class)->paraLote($lote);
    expect($linha['alvo']['nome'])->toBe('Maria Titular')
        ->and($linha['alvo']['tipo'])->toBe('PF')
        ->and($linha['alvo']['documento'])->toBe('529.982.247-25');
});

it('historico de linha antiga ignora razao social de payload quando o alvo e CPF', function () {
    // Linha legada (anterior à quarentena): o payload do solicitante ainda está no nível de cima.
    $r = telefoneDiretoResultado([], [], cadastroDoSolicitante());
    $cliente = Cliente::forceCreate(['user_id' => $r->lote->user_id, 'tipo_pessoa' => 'PF',
        'documento' => '52998224725', 'nome' => 'Maria Titular']);
    $dados = $r->resultado_dados;
    $dados['_alvo_contexto'] = ['documento' => '52998224725', 'nome' => 'Maria Titular'];
    $r->forceFill(['cliente_id' => $cliente->id, 'alvo_documento' => '52998224725', 'resultado_dados' => $dados])->save();
    $lote = ConsultaLote::with(['resultados.cliente', 'resultados.participante', 'plano'])->find($r->consulta_lote_id);
    $linha = app(\App\Services\Consultas\HistoricoConsultaPresenter::class)->paraLote($lote);
    expect($linha['alvo']['nome'])->toBe('Maria Titular')->and($linha['alvo']['tipo'])->toBe('PF');
});
