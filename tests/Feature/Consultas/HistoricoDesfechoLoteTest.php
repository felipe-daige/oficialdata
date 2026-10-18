<?php

use App\Models\Cliente;
use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\User;
use App\Services\Consultas\DesfechoLoteResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\actingAs;

uses(RefreshDatabase::class);

/**
 * O histórico dizia "disponível" sobre consulta que falhou, deixava lote travado em
 * "Aguardando resultados" para sempre e rotulava alvo PF de "Consulta de 1 alvo".
 * As três causas eram a mesma: a tela lia coluna `status` em vez do desfecho por fonte.
 */
function desfechoLote(User $user, array $fontes, string $status = ConsultaLote::STATUS_CONCLUIDO): ConsultaLote
{
    return ConsultaLote::create([
        'user_id' => $user->id,
        'plano_id' => null,
        'fontes_selecionadas' => $fontes,
        'status' => $status,
        'total_participantes' => 1,
        'creditos_cobrados' => 1,
        'tab_id' => 'tab-desf-'.uniqid(),
        'processado_em' => $status === ConsultaLote::STATUS_CONCLUIDO ? now() : null,
    ]);
}

function desfechoResultado(ConsultaLote $lote, ?Cliente $cliente, string $status, array $dados): ConsultaResultado
{
    return ConsultaResultado::create([
        'consulta_lote_id' => $lote->id,
        'cliente_id' => $cliente?->id,
        'status' => $status,
        'resultado_dados' => $dados,
        'consultado_em' => now(),
    ]);
}

function desfechoPreview(User $user, ConsultaLote $lote): array
{
    return actingAs($user)->get('/app/consulta/historico')->assertOk()
        ->viewData('previewsLotes')[$lote->id];
}

it('fonte única que falhou marca ERRO, mesmo com a linha gravada como sucesso', function () {
    $user = User::factory()->create();
    $lote = desfechoLote($user, ['cnd_estadual']);

    // A linha fica 'sucesso' de propósito: é o estado real do lote #433 em produção —
    // `PersistenciaCnpj::statusResolvido()` não deixa 'sucesso' ceder para 'erro'.
    desfechoResultado($lote, null, 'sucesso', [
        '_fontes_erro' => ['cnd_estadual' => ['origem' => 'integracao', 'status' => 'fatal', 'codigo' => 606]],
    ]);

    $preview = desfechoPreview($user, $lote);

    expect($preview['desfecho'])->toBe(DesfechoLoteResolver::ERRO)
        ->and($preview['status']['label'])->toBe('Erro')
        ->and($preview['resultado']['titulo'])->toBe('Não concluída')
        ->and($preview['resultado']['detalhe'])->toBe('1 fonte com falha');
});

it('fonte que voltou retry em _fontes_meta conta como falha, não como entrega', function () {
    $user = User::factory()->create();
    $lote = desfechoLote($user, ['titular_telefone']);

    desfechoResultado($lote, null, 'erro', [
        // `consultas_realizadas` lista a fonte que RODOU — inclusive a que não entregou.
        'consultas_realizadas' => ['titular_telefone'],
        '_fontes_meta' => ['titular_telefone' => ['status' => 'retry', 'codigo' => 200, 'billable' => false]],
    ]);

    $preview = desfechoPreview($user, $lote);

    expect($preview['desfecho'])->toBe(DesfechoLoteResolver::ERRO)
        ->and($preview['resultado']['falhas'])->toBe(1)
        ->and($preview['resultado']['sucessos'])->toBe(0);
});

it('lote com fonte boa e fonte ruim vira PARCIAL e conta as duas', function () {
    $user = User::factory()->create();
    $lote = desfechoLote($user, ['cnd_federal', 'cnd_estadual']);

    desfechoResultado($lote, null, 'sucesso', [
        '_fontes_meta' => ['cnd_federal' => ['status' => 'sucesso', 'codigo' => 200]],
        '_fontes_erro' => ['cnd_estadual' => ['origem' => 'integracao', 'status' => 'fatal', 'codigo' => 606]],
    ]);

    $preview = desfechoPreview($user, $lote);

    expect($preview['desfecho'])->toBe(DesfechoLoteResolver::PARCIAL)
        ->and($preview['status']['label'])->toBe('Parcial')
        ->and($preview['resultado']['titulo'])->toBe('2 fontes analisadas');
});

it('lote sem fonte alguma registrada é ERRO — cobrou e não entregou', function () {
    $user = User::factory()->create();
    $lote = desfechoLote($user, ['cadastro']);

    $preview = desfechoPreview($user, $lote);

    expect($preview['desfecho'])->toBe(DesfechoLoteResolver::ERRO);
});

it('linha legada sem _fontes_meta herda o veredito da própria linha', function () {
    $user = User::factory()->create();

    // Entregou: `consultas_realizadas` traz os SUB-ATRIBUTOS da CadastroFonte, não a chave dela.
    $ok = desfechoLote($user, ['cadastro']);
    desfechoResultado($ok, null, 'sucesso', [
        'consultas_realizadas' => ['situacao_cadastral', 'endereco', 'cnaes', 'qsa'],
    ]);

    // Não entregou: a mesma lista, com a linha em erro (recusa pré-voo da origem).
    $ruim = desfechoLote($user, ['certidao_tjsp_criminal']);
    desfechoResultado($ruim, null, 'erro', [
        'consultas_realizadas' => ['certidao_tjsp_criminal'],
    ]);

    $previews = actingAs($user)->get('/app/consulta/historico')->assertOk()->viewData('previewsLotes');

    expect($previews[$ok->id]['desfecho'])->toBe(DesfechoLoteResolver::FINALIZADO)
        ->and($previews[$ok->id]['resultado']['sucessos'])->toBe(1)
        ->and($previews[$ruim->id]['desfecho'])->toBe(DesfechoLoteResolver::ERRO);
});

it('lote preso além da janela vira ERRO por expiração, sem tocar no banco', function () {
    config(['consultas.lote.stale_minutos' => 20]);

    $user = User::factory()->create();
    $lote = desfechoLote($user, ['cnd_federal'], ConsultaLote::STATUS_PROCESSANDO);
    $lote->forceFill(['created_at' => now()->subMinutes(45)])->save();

    $preview = desfechoPreview($user, $lote);

    expect($preview['desfecho'])->toBe(DesfechoLoteResolver::ERRO)
        ->and($preview['resultado']['titulo'])->toBe('Expirou sem resposta')
        ->and($preview['resultado']['detalhe'])->toBe('Sem retorno em 20 min')
        // A leitura é derivada: a coluna só muda pelo comando de expiração.
        ->and($lote->fresh()->status)->toBe(ConsultaLote::STATUS_PROCESSANDO);
});

it('lote dentro da janela continua Processando', function () {
    config(['consultas.lote.stale_minutos' => 20]);

    $user = User::factory()->create();
    $lote = desfechoLote($user, ['cnd_federal'], ConsultaLote::STATUS_PROCESSANDO);
    $lote->forceFill(['created_at' => now()->subMinutes(2)])->save();

    $preview = desfechoPreview($user, $lote);

    expect($preview['desfecho'])->toBe(DesfechoLoteResolver::PROCESSANDO)
        ->and($preview['resultado']['titulo'])->toBe('Aguardando resultados');
});

it('alvo pessoa física usa clientes.nome no lugar de "Consulta de 1 alvo"', function () {
    $user = User::factory()->create();

    // PF guarda o nome em `nome`; `razao_social` fica nulo — era o que derrubava o rótulo.
    $cliente = Cliente::create([
        'user_id' => $user->id,
        'tipo_pessoa' => 'PF',
        'documento' => '00801432294',
        'nome' => 'LUCAS DA SILVA SOUZA',
    ]);

    $lote = desfechoLote($user, ['investigativa_cpf']);
    desfechoResultado($lote, $cliente, 'sucesso', [
        '_fontes_meta' => ['investigativa_cpf' => ['status' => 'sucesso', 'codigo' => 200]],
    ]);

    $preview = desfechoPreview($user, $lote);

    expect($preview['alvo']['nome'])->toBe('LUCAS DA SILVA SOUZA')
        ->and($preview['alvo']['tipo'])->toBe('PF');
});

it('sem cadastro do alvo, o nome cai no contexto gravado pelo job e depois no documento', function () {
    $user = User::factory()->create();

    $lote = desfechoLote($user, ['investigativa_cpf']);
    desfechoResultado($lote, null, 'sucesso', [
        '_alvo_contexto' => ['nome' => 'JOAO VICTOR MARTINS MOBILIA', 'documento' => '40015762874'],
        '_fontes_meta' => ['investigativa_cpf' => ['status' => 'sucesso', 'codigo' => 200]],
    ]);

    $semNome = desfechoLote($user, ['investigativa_cpf']);
    desfechoResultado($semNome, null, 'sucesso', [
        '_alvo_contexto' => ['documento' => '40015762874'],
        '_fontes_meta' => ['investigativa_cpf' => ['status' => 'sucesso', 'codigo' => 200]],
    ]);

    $previews = actingAs($user)->get('/app/consulta/historico')->assertOk()->viewData('previewsLotes');

    expect($previews[$lote->id]['alvo']['nome'])->toBe('JOAO VICTOR MARTINS MOBILIA')
        // Documento formatado identifica melhor que uma contagem.
        ->and($previews[$semNome->id]['alvo']['nome'])->toBe('400.157.628-74');
});

it('o filtro de status casa com o badge — erro, parcial e finalizado', function () {
    $user = User::factory()->create();

    $bom = desfechoLote($user, ['cnd_federal']);
    desfechoResultado($bom, null, 'sucesso', [
        '_fontes_meta' => ['cnd_federal' => ['status' => 'sucesso', 'codigo' => 200]],
    ]);

    $parcial = desfechoLote($user, ['cnd_federal', 'cnd_estadual']);
    desfechoResultado($parcial, null, 'sucesso', [
        '_fontes_meta' => ['cnd_federal' => ['status' => 'sucesso', 'codigo' => 200]],
        '_fontes_erro' => ['cnd_estadual' => ['origem' => 'integracao', 'status' => 'fatal', 'codigo' => 606]],
    ]);

    $ruim = desfechoLote($user, ['cnd_estadual']);
    desfechoResultado($ruim, null, 'sucesso', [
        '_fontes_erro' => ['cnd_estadual' => ['origem' => 'integracao', 'status' => 'fatal', 'codigo' => 606]],
    ]);

    $ids = fn (string $status) => collect(
        actingAs($user)->get('/app/consulta/historico?status='.$status)->assertOk()
            ->viewData('lotes')->items()
    )->pluck('id')->all();

    expect($ids('finalizado'))->toBe([$bom->id])
        ->and($ids('parcial'))->toBe([$parcial->id])
        ->and($ids('erro'))->toBe([$ruim->id]);
});

it('o comando de expiração fecha, estorna e marca o lote como erro', function () {
    config(['consultas.lote.stale_minutos' => 20]);

    $user = User::factory()->create();
    $lote = desfechoLote($user, ['cnd_federal'], ConsultaLote::STATUS_PROCESSANDO);
    $lote->forceFill(['created_at' => now()->subMinutes(45)])->save();

    // Alvo registrado sem `consultado_em`: é o que caracteriza "cobrou e não entregou nada".
    ConsultaResultado::create([
        'consulta_lote_id' => $lote->id,
        'cliente_id' => null,
        'participante_id' => null,
        'status' => 'pendente',
        'resultado_dados' => [],
    ]);

    $saldoAntes = app(App\Services\SaldoService::class)->getBalance($user->fresh());

    $this->artisan('consultas:expirar-travados')->assertSuccessful();

    $lote->refresh();

    expect($lote->status)->toBe(ConsultaLote::STATUS_ERRO)
        ->and($lote->error_code)->toBe('lote_expirado')
        ->and($lote->processado_em)->not->toBeNull()
        ->and(app(App\Services\SaldoService::class)->getBalance($user->fresh()))
        ->toBe(round($saldoAntes + 1, 2));
});

it('reexecutar o fechamento de um lote já expirado não estorna de novo', function () {
    config(['consultas.lote.stale_minutos' => 20]);

    $user = User::factory()->create();
    $lote = desfechoLote($user, ['cnd_federal'], ConsultaLote::STATUS_PROCESSANDO);
    $lote->forceFill(['created_at' => now()->subMinutes(45)])->save();

    ConsultaResultado::create([
        'consulta_lote_id' => $lote->id,
        'status' => 'pendente',
        'resultado_dados' => [],
    ]);

    $this->artisan('consultas:expirar-travados')->assertSuccessful();

    $saldoDepoisDoEstorno = app(App\Services\SaldoService::class)->getBalance($user->fresh());

    // O `finally` do batch chegando atrasado: não pode devolver o valor uma segunda vez.
    app(App\Services\Consultas\FecharLoteService::class)->fechar($lote->id);

    expect(app(App\Services\SaldoService::class)->getBalance($user->fresh()))
        ->toBe($saldoDepoisDoEstorno);
});

it('linha do histórico traz a marcação do card mobile compacto', function () {
    $user = User::factory()->create();
    $lote = desfechoLote($user, ['cnd_estadual']);
    desfechoResultado($lote, null, 'sucesso', ['consultas_realizadas' => ['cnd_estadual']]);

    $html = actingAs($user)->get('/app/consulta/historico')->assertOk()->getContent();

    // Grade do card (<1024px) depende das 6 áreas e da cor do filete no <tr>.
    expect($html)->toContain('historico-tabela historico-consultas')
        ->and($html)->toContain('--hc-status: #')
        ->and($html)->toContain('hc-alvo')
        ->and($html)->toContain('hc-produto')
        ->and($html)->toContain('hc-resultado')
        ->and($html)->toContain('hc-custo')
        ->and($html)->toContain('hc-status')
        ->and($html)->toContain('hc-acoes')
        // Data em coluna no desktop sem quebrar ("16/0 · 9"), e em linha com o lote no card.
        ->and($html)->toMatch('/hc-data w-14 shrink-0 whitespace-nowrap/')
        ->and($html)->toMatch('/hc-data-inline[^>]*>[^<]*· Lote #'.$lote->id.'<\/p>/')
        // Botão do cabeçalho não quebra "Nova / Consulta" no celular.
        ->and($html)->toMatch('/inline-flex shrink-0 items-center gap-2 whitespace-nowrap[^"]*"\s*data-link\s*>\s*<svg[^>]*>\s*<path[^>]*><\/path>\s*<\/svg>\s*Nova Consulta/');
});

it('separa estados de todas as fontes e de mais de tres alvos', function () {
    $user = User::factory()->create();
    $fontes = ['cadastro', 'cnd_federal', 'cndt', 'sintegra', 'crf_fgts', 'cnd_estadual'];
    $lote = desfechoLote($user, $fontes);
    for ($i = 0; $i < 4; $i++) {
        desfechoResultado($lote, null, 'sucesso', [
            'consultas_realizadas' => $fontes, '_fontes_meta' => array_fill_keys($fontes, ['status' => 'sucesso']),
            'situacao_cadastral' => 'ATIVA', 'cnd_federal' => ['status' => 'INDETERMINADO', 'conseguiu_emitir' => false],
            'cndt' => ['status' => 'Positiva', 'emissao_data' => '2026-10-14'],
            'sintegra' => ['status_consulta' => 'NAO_ENCONTRADO', 'situacao' => 'Não encontrado'],
            'crf_fgts' => ['status' => 'Regular'], 'cnd_estadual' => ['status' => 'Negativa'],
        ]);
    }
    $preview = desfechoPreview($user, $lote);
    expect($preview['resultado']['titulo'])->toBe('24 fontes analisadas')
        ->and($preview['resultado']['detalhe'])->toBe('12 regulares · 4 irregulares · 4 indeterminadas · 4 não encontrados')
        ->and($preview['resultado']['hex'])->toBe('#dc2626');
});

it('usa o desfecho de certidões fora da escada fiscal e distingue falhas', function () {
    $user = User::factory()->create();
    $fontes = ['certidao_tcu', 'cnd_estadual', 'cnd_municipal', 'sintegra'];
    $lote = desfechoLote($user, $fontes);
    desfechoResultado($lote, null, 'sucesso', [
        '_fontes_meta' => array_fill_keys($fontes, ['status' => 'sucesso']),
        'certidao_tcu' => ['status' => 'Positiva'],
        'cnd_estadual' => ['status' => 'Regular', 'status_consulta' => 'INDISPONIVEL'],
        'cnd_municipal' => ['status_consulta' => 'ERRO'],
        'sintegra' => ['situacao' => 'Não encontrado'],
    ]);
    $preview = desfechoPreview($user, $lote);
    expect($preview['resultado']['titulo'])->toBe('4 fontes analisadas')
        ->and($preview['resultado']['detalhe'])->toBe('1 irregular · 1 indisponível · 1 falha de integração · 1 não encontrado');
});

it('deduplica o mesmo alvo e o caminho direto da fonte comercial', function () {
    $user = User::factory()->create();
    $lote = desfechoLote($user, ['cnd_federal']);
    for ($i = 0; $i < 2; $i++) {
        desfechoResultado($lote, null, 'sucesso', [
            '_alvo_contexto' => ['documento' => $i === 0 ? '12.345.678/0001-90' : '12345678000190'],
            '_fontes_meta' => ['cnd_federal' => ['status' => 'sucesso'], 'cnd_federal_direta' => ['status' => 'retry']],
            'cnd_federal' => ['status' => 'Positiva com efeitos de negativa'],
            'cnd_federal_direta' => ['status_consulta' => 'INDISPONIVEL'],
        ]);
    }
    $preview = desfechoPreview($user, $lote);
    expect($preview['resultado']['titulo'])->toBe('1 fonte analisada')
        ->and($preview['resultado']['detalhe'])->toBe('1 regular');
});
