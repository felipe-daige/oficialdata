<?php

use App\Models\BemEncontrado;
use App\Models\Certidao;
use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\Processo;
use App\Models\ProcessoMovimentacao;
use App\Models\User;
use App\Services\Investigacao\ProcessosDaPessoa;
use App\Services\Investigacao\ResultadoPorPessoa;
use App\Support\Bem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

beforeEach(function () {
    Http::preventStrayRequests();
    $this->titular = User::factory()->create(['perfil' => User::PERFIL_ESTUDIO, 'is_admin' => false]);
    $this->actingAs($this->titular);
});

function pessoaParaLeitura(User $conta, string $documento = '52998224725', string $nome = 'Marina Prado'): int
{
    return DB::table('pessoas')->insertGetId(['user_id' => $conta->id, 'documento' => $documento, 'nome' => $nome]);
}

function guardarParaLeitura(User $conta, string $fonte, array $dados, string $documento = '52998224725'): ConsultaLote
{
    $lote = ConsultaLote::create([
        'user_id' => $conta->id, 'status' => 'concluido', 'total_participantes' => 1, 'fontes_selecionadas' => [$fonte],
    ]);
    ConsultaResultado::create([
        'consulta_lote_id' => $lote->id, 'alvo_documento' => $documento, 'status' => ConsultaResultado::STATUS_SUCESSO,
        'consultado_em' => now(), 'resultado_dados' => $dados,
    ]);

    return $lote;
}

it('devolve a ficha vazia sem transformar ausência de consulta em nada consta', function () {
    $id = pessoaParaLeitura($this->titular);

    $this->getJson('/app/investigacao/estudio/ficha/'.$id)->assertOk()
        ->assertJsonPath('dados.leitura.menu.resumo.texto', 'Comece por Aqui')
        ->assertJsonPath('dados.leitura.respostas.resumo', null)
        ->assertJsonPath('dados.leitura.respostas.processos', null)
        ->assertJsonPath('dados.leitura.perguntas.deve', null)
        ->assertJsonPath('dados.leitura.fontes', null)
        ->assertJsonPath('dados.leitura.certidoes', null)
        ->assertJsonPath('dados.leitura.credito', null);
});

it('restringe resultados, certidões e fichas à conta titular', function () {
    $id = pessoaParaLeitura($this->titular);
    $outra = User::factory()->create(['perfil' => User::PERFIL_ESTUDIO]);
    $outraId = pessoaParaLeitura($outra);
    guardarParaLeitura($outra, 'pgfn_devedores', ['pgfn_devedores' => ['status' => 'Positiva', 'total_divida' => 200]]);
    Certidao::create(['user_id' => $outra->id, 'alvo_tipo' => 'participante', 'alvo_documento' => '52998224725',
        'tipo' => 'cnd_federal', 'status' => 'Negativa', 'emitida_em' => today()]);

    $this->getJson('/app/investigacao/estudio/ficha/'.$id)->assertOk()
        ->assertJsonPath('dados.leitura.dividas', null)->assertJsonPath('dados.leitura.certidoes', null);
    $this->getJson('/app/investigacao/estudio/ficha/'.$outraId)->assertNotFound();
});

it('omite a fonte sensível da leitura e dos seus desdobramentos', function () {
    $id = pessoaParaLeitura($this->titular);
    guardarParaLeitura($this->titular, 'serasa', ['serasa' => ['score' => 111, 'status' => 'Positiva']]);
    guardarParaLeitura($this->titular, 'quod_restritivo_acoes', ['quod_restritivo_acoes' => ['negativacoes' => ['quantidade' => 8]]]);
    guardarParaLeitura($this->titular, 'credito_score_pf', ['credito_score_pf' => ['score' => 777, 'score_faixa' => 'Alto']]);

    $this->getJson('/app/investigacao/estudio/ficha/'.$id)->assertOk()
        ->assertJsonPath('dados.leitura.credito.score', 777)->assertJsonCount(1, 'dados.leitura.fontes.credito')
        ->assertJsonCount(1, 'dados.leitura.credito.bases')->assertJsonPath('dados.leitura.credito.bases.0.base', 'boavista')
        ->assertJsonCount(1, 'dados.leitura.credito.scores')->assertJsonPath('dados.leitura.credito.negativacoes', null)
        ->assertJsonPath('dados.leitura.fontes.credito.0.chave', 'credito_score_pf')
        ->assertJsonMissing(['score' => 111]);
});

it('separa o alerta do score da negativação e dá o valor negativado em reais', function () {
    $id = pessoaParaLeitura($this->titular);
    guardarParaLeitura($this->titular, 'credito_score_pf', ['credito_score_pf' => ['score' => 820, 'score_faixa' => 'Bom',
        'status' => 'Positiva', 'total_registros' => 1, 'valor_total' => 'R$ 1.250,00', 'registros' => [['credor' => 'Loja Exemplo', 'valor' => 'R$ 1.250,00']]]]);

    $credito = $this->getJson('/app/investigacao/estudio/ficha/'.$id)->assertOk()
        ->assertJsonPath('dados.leitura.menu.credito.atencao', true)->json('dados.leitura.credito');
    expect($credito['atencao'])->toBeFalse()->and($credito['negativacoes'])->toBe(1)->and((float) $credito['negativado'])->toBe(1250.0);
});

it('usa os cortes do parecer de locação e conserva a faixa publicada no score', function (int $valor, array $escala, ?string $zona) {
    $id = pessoaParaLeitura($this->titular);
    $fonte = 'credito_score_pf';
    $lote = guardarParaLeitura($this->titular, $fonte, [
        $fonte => ['score' => $valor, 'score_faixa' => 'Regular', 'score_motivo' => 'Motivo da base'] + $escala,
        '_fontes_meta' => [$fonte => ['status' => 'SUCESSO', 'em' => '2026-12-30T15:00:00Z']],
    ]);
    $url = route('app.consulta.lote.show', ['id' => $lote->id]).'?fonte='.$fonte;

    $credito = leituraDaPessoa($id)['credito'];
    expect($credito)->toMatchArray(['score' => $valor, 'faixa' => 'Regular', 'zona' => $zona])
        ->and($credito['scores'])->toBe([[
            'base' => 'boavista', 'nome' => 'Boa Vista', 'fonte' => $fonte, 'valor' => $valor,
            'minimo' => $escala['score_minimo'] ?? ($zona ? 0 : null), 'maximo' => $escala['score_maximo'] ?? ($zona ? 1000 : null),
            'faixa' => 'Regular', 'motivo' => 'Motivo da base', 'zona' => $zona, 'data' => '30/12/2026', 'url' => $url,
        ]]);
})->with([
    [300, ['score_minimo' => 0, 'score_maximo' => 1000], 'baixo'],
    [301, ['score_minimo' => 0, 'score_maximo' => 1000], 'medio'],
    [500, ['score_minimo' => 0, 'score_maximo' => 1000], 'medio'],
    [501, ['score_minimo' => 0, 'score_maximo' => 1000], 'bom'],
    [245, [], 'baixo'],
    [412, [], 'medio'],
    [1200, [], null],
    [412, ['score_minimo' => 0, 'score_maximo' => 800], null],
]);

it('expõe a falha da base sem transformar a falta de resposta em ausência de negativação', function () {
    $id = pessoaParaLeitura($this->titular);
    $fonte = 'credito_score_pf';
    $lote = guardarParaLeitura($this->titular, $fonte, ['_fontes_meta' => [$fonte => ['status' => 'TIMEOUT']]]);

    expect(leituraDaPessoa($id)['credito'])->toMatchArray([
        'score' => null, 'negativacoes' => null, 'renda' => null, 'zona' => null, 'scores' => [], 'itens' => [], 'protestos' => 'falta',
        'bases' => [['base' => 'boavista', 'nome' => 'Boa Vista', 'fonte' => $fonte, 'estado' => 'falha', 'quantidade' => null,
            'url' => route('app.consulta.lote.show', ['id' => $lote->id]).'?fonte='.$fonte]],
    ]);
});

it('mantém o score arquivado com o link da resposta e marca a tentativa mais recente que falhou', function () {
    $id = pessoaParaLeitura($this->titular);
    $fonte = 'credito_score_pf';
    $anterior = guardarParaLeitura($this->titular, $fonte, [$fonte => [
        'score' => 600, 'escala' => ['minimo' => 0, 'maximo' => 1000], 'status' => 'Negativa', 'nada_consta' => true,
    ]]);
    $anterior->resultados()->firstOrFail()->update(['consultado_em' => now()->subDay()]);
    $recente = guardarParaLeitura($this->titular, $fonte, ['_fontes_meta' => [$fonte => ['status' => 'TIMEOUT']]]);
    $url = fn ($lote) => route('app.consulta.lote.show', ['id' => $lote->id]).'?fonte='.$fonte;

    $this->getJson('/app/investigacao/estudio/ficha/'.$id)->assertOk()
        ->assertJsonPath('dados.leitura.credito.zona', 'bom')
        ->assertJsonPath('dados.leitura.credito.scores.0.url', $url($anterior))
        ->assertJsonPath('dados.leitura.credito.bases.0.estado', 'falha')
        ->assertJsonPath('dados.leitura.credito.bases.0.url', $url($recente))
        ->assertJsonPath('dados.leitura.credito.negativacoes', null);
});

it('ordena as negativações com credor e cruza apenas processos como ré com o nome completo', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    $this->actingAs($admin);
    $id = pessoaParaLeitura($admin);
    $credor = 'BCO MODELO S/A';
    $boaVista = 'credito_score_pf';
    guardarParaLeitura($admin, $boaVista, [$boaVista => ['status' => 'Positiva', 'score' => 300, 'score_minimo' => 0, 'score_maximo' => 1000,
        'total_registros' => 3, 'registros' => [
            ['informante' => 'Editora "Modelo" <teste>', 'data_debito' => '31/02/2025'],
            ['informante' => $credor, 'valor' => '1.840,20', 'data_debito' => '12/08/2020', 'data_disponibilizacao' => '20/08/2020'],
            ['valor' => '5.000,00', 'data_debito' => '10/08/2020'],
        ]]]);
    guardarParaLeitura($admin, 'serasa', ['serasa' => ['status' => 'Positiva', 'score' => 412, 'total_registros' => 1,
        'registros' => [['informante' => $credor, 'valor' => 1840.20, 'data_debito' => '2020-08-12']]]]);
    guardarParaLeitura($admin, 'quod_restritivo_acoes', ['quod_restritivo_acoes' => ['status' => 'Positiva', 'negativacoes' => ['quantidade' => 7]]]);
    $fonte = 'tjsp_processos';
    $lote = guardarParaLeitura($admin, $fonte, [$fonte => ['status' => 'Positiva', 'registros' => [
        ['processo' => 'A1', 'parte_consultada' => 'Ré: Marina Prado', 'partes' => 'Autor: Banco Modelo S.A.; Ré: Marina Prado'],
        ['processo' => 'A2', 'parte_consultada' => 'Autor: Marina Prado', 'partes' => 'Autor: Marina Prado; Ré: Banco Modelo S.A.'],
        ['processo' => 'A3', 'parte_consultada' => 'Ré: Marina Prado', 'partes' => 'Autor: Banco Modelo Leasing; Ré: Marina Prado'],
    ]]]);

    $credito = leituraDaPessoa($id)['credito'];
    expect($credito)->toMatchArray(['score' => 300, 'zona' => 'baixo', 'negativacoes' => 7, 'desde' => '20/08/2020', 'protestos' => 'falta'])
        ->and(array_column($credito['scores'], 'valor', 'base'))->toBe(['boavista' => 300, 'serasa' => 412])
        ->and(array_column($credito['bases'], 'estado', 'base'))->toBe(['boavista' => 'respondeu', 'serasa' => 'respondeu', 'quod' => 'respondeu'])
        ->and($credito['itens'])->toBe([
            ['id' => 'neg-0', 'credor' => $credor, 'valor' => 1840.2, 'data' => '12/08/2020', 'sai_em' => '12/08/2025',
                'bases' => ['boavista', 'serasa'], 'processos' => 1],
            ['id' => 'neg-1', 'credor' => 'Editora "Modelo" <teste>', 'valor' => null, 'data' => null, 'sai_em' => null,
                'bases' => ['boavista'], 'processos' => 0],
        ]);
    $chave = array_key_first(app(ResultadoPorPessoa::class)->agrupar($lote));
    foreach (["perfil/{$id}/processos", "consultas/lote/{$lote->id}/pessoa/{$chave}/processos"] as $caminho) {
        $this->postJson('/app/investigacao/estudio/'.$caminho, ['lado' => 're', 'contra' => $credor])->assertOk()
            ->assertJsonPath('total', $credito['itens'][0]['processos'])->assertJsonPath('itens.0.numero', 'A1');
    }
});

it('informa a consulta de protestos mesmo sem dados de bureau', function (array $dados, string $estado) {
    $id = pessoaParaLeitura($this->titular);
    guardarParaLeitura($this->titular, 'protestos', $dados);

    expect(leituraDaPessoa($id)['credito'])->toMatchArray(['protestos' => $estado, 'negativacoes' => null,
        'bases' => [['base' => 'boavista', 'nome' => 'Boa Vista', 'fonte' => 'credito_score_pf', 'estado' => 'falta', 'quantidade' => null, 'url' => null]],
    ]);
})->with([
    [['protestos' => ['status' => 'Negativa', 'nada_consta' => true, 'total_registros' => 0]], 'respondeu'],
    [['_fontes_meta' => ['protestos' => ['status' => 'TIMEOUT']]], 'falha'],
]);

it('não pinta de regular a certidão que a origem não conseguiu emitir', function (string $status, string $estado, ?string $rotulo = null) {
    $id = pessoaParaLeitura($this->titular);
    Certidao::create(['user_id' => $this->titular->id, 'alvo_tipo' => 'participante', 'alvo_documento' => '52998224725',
        'tipo' => 'cnd_federal', 'status' => $status, 'emitida_em' => today(), 'valida_ate' => today()->addDays(90)]);

    $this->getJson('/app/investigacao/estudio/ficha/'.$id)->assertOk()->assertJsonPath('dados.leitura.certidoes.0.estado', $estado)
        ->assertJsonPath('dados.leitura.certidoes.0.rotulo', $rotulo ?? $status);
})->with([['INDETERMINADO', 'nao', 'Indeterminada'], ['Positiva', 'at'], ['Negativa', 'ok'], ['Positiva com Efeitos de Negativa', 'ok'], ['Nada Consta', 'ok']]);

it('mostra uma certidão por estado e guarda a emitida quando a nova tentativa falha', function () {
    $id = pessoaParaLeitura($this->titular);
    $validade = today()->addDays(60)->format('d/m/Y');
    guardarParaLeitura($this->titular, 'cnd_estadual', ['cnd_estadual' => ['status' => 'Negativa', 'uf' => 'SP', 'data_validade' => $validade]]);
    guardarParaLeitura($this->titular, 'cnd_estadual', ['cnd_estadual' => ['status' => 'Positiva', 'uf' => 'MG']]);
    guardarParaLeitura($this->titular, 'cnd_estadual', ['cnd_estadual' => ['uf' => 'SP']]);
    Certidao::create(['user_id' => $this->titular->id, 'alvo_tipo' => 'participante', 'alvo_documento' => '52998224725',
        'tipo' => 'cnd_estadual', 'status' => 'Positiva', 'emitida_em' => today()]);

    $certidoes = collect($this->getJson('/app/investigacao/estudio/ficha/'.$id)->assertOk()->json('dados.leitura.certidoes'));
    expect($certidoes->map(fn ($c) => [$c['uf'], $c['estado'], $c['rotulo'], $c['dias']])->all())
        ->toBe([['MG', 'at', 'Positiva', $certidoes[0]['dias']], ['SP', 'ok', 'Negativa', 60]])
        ->and($certidoes[1]['titulo'])->toEndWith(', SP')->and($certidoes[1]['valida_ate'])->toBe($validade);
});

it('deduplica números CNJ, mantém o polo publicado e agrupa pela UF do tribunal', function () {
    $id = pessoaParaLeitura($this->titular);
    foreach (['tjsp_esaj_primeiro_grau' => '1001000-11.2026.8.26.0001', 'tjsp_eproc_primeiro_grau' => '10010001120268260001'] as $fonte => $cnj) {
        guardarParaLeitura($this->titular, $fonte, [$fonte => ['status' => 'Positiva', 'total_registros' => 1,
            'registros' => [['processo' => $cnj, 'parte_consultada' => 'Ré: Marina Prado', 'situacao' => 'Ativo', 'valor_causa' => '100,50', 'uf' => 'RJ']]]]);
    }
    guardarParaLeitura($this->titular, 'trt2_processos', ['_fontes_meta' => ['trt2_processos' => ['status' => 'TIMEOUT']]]);

    $this->getJson('/app/investigacao/estudio/ficha/'.$id)->assertOk()
        ->assertJsonPath('dados.leitura.processos.total', 1)->assertJsonPath('dados.leitura.processos.re', 1)
        ->assertJsonPath('dados.leitura.processos.valor_re_ativos', 100.5)
        ->assertJsonPath('dados.leitura.processos.ufs.SP.total', 1)->assertJsonPath('dados.leitura.processos.ufs.SP.estado', 'tem')
        ->assertJsonPath('dados.leitura.processos.ufs.RJ.estado', 'nao')
        ->assertJsonPath('dados.leitura.respostas.processos', 'É parte ré no único processo encontrado. 1 segue em andamento. Uma fonte ficou sem resposta.');
});

it('mantém sem resposta quando há vazio e falha na mesma UF', function () {
    $id = pessoaParaLeitura($this->titular);
    guardarParaLeitura($this->titular, 'tjsp_processos', ['tjsp_processos' => ['status' => 'Negativa', 'nada_consta' => true, 'registros' => []]]);
    guardarParaLeitura($this->titular, 'trt2_processos', ['_fontes_meta' => ['trt2_processos' => ['status' => 'TIMEOUT']]]);
    guardarParaLeitura($this->titular, 'tjmg_processos', ['tjmg_processos' => ['status' => 'Negativa', 'nada_consta' => true, 'registros' => []]]);

    $this->getJson('/app/investigacao/estudio/ficha/'.$id)->assertOk()
        ->assertJsonPath('dados.leitura.processos.ufs.SP.estado', 'sem')
        ->assertJsonPath('dados.leitura.processos.ufs.MG.estado', 'nada')
        ->assertJsonPath('dados.leitura.respostas.processos', 'Uma fonte ficou sem resposta.');
});

it('mantém os valores por fonte e exclui protestos repetidos e títulos cancelados da soma da própria fonte', function () {
    $id = pessoaParaLeitura($this->titular);
    guardarParaLeitura($this->titular, 'pgfn_devedores', ['pgfn_devedores' => ['status' => 'Positiva',
        'registros' => [['descricao' => 'Tributário', 'debitos' => [['inscricao' => '12345', 'valor_divida' => '200,00', 'tipo_situacao' => 'Em cobrança']]]]]]);
    guardarParaLeitura($this->titular, 'protestos', ['protestos' => ['status' => 'Positiva',
        'registros' => [
            ['credor' => 'Fazenda Nacional', 'cartorio' => 'Cartório A', 'valor_protestado' => '100,00'],
            ['cartorio' => 'Fazenda Nacional', 'valor_protestado' => '30,00', 'data_protesto' => '12/01/2026'],
            ['credor' => 'Outro', 'valor_protestado' => '55,00', 'situacao' => 'Cancelado'],
        ]]]);
    $this->getJson('/app/investigacao/estudio/ficha/'.$id)->assertOk()
        ->assertJsonPath('dados.leitura.dividas.total', null)->assertJsonPath('dados.leitura.dividas.uniao', 200)
        ->assertJsonPath('dados.leitura.dividas.itens.0.fonte', 'pgfn_devedores')
        ->assertJsonPath('dados.leitura.dividas.itens.2.fonte', 'protestos')
        ->assertJsonPath('dados.leitura.dividas.itens.1.soma', false)->assertJsonPath('dados.leitura.dividas.itens.1.fora', 'repetido')
        ->assertJsonPath('dados.leitura.dividas.itens.2.soma', true)->assertJsonPath('dados.leitura.dividas.itens.2.data', '2026-01')
        ->assertJsonPath('dados.leitura.dividas.itens.3.fora', 'pago')
        ->assertJsonCount(1, 'dados.leitura.dividas.efeitos')
        ->assertJsonPath('dados.leitura.dividas.efeitos.0.categoria', 'certidoes');
});

it('soma o CADIN só quando a dívida ativa deu Nada Consta', function (?array $pgfn, float $total, bool $fora) {
    $id = pessoaParaLeitura($this->titular);
    if ($pgfn !== null) {
        guardarParaLeitura($this->titular, 'pgfn_devedores', ['pgfn_devedores' => $pgfn]);
    }
    guardarParaLeitura($this->titular, 'protestos', ['protestos' => ['status' => 'Positiva', 'registros' => [['valor_protestado' => '100,00']]]]);
    guardarParaLeitura($this->titular, 'cadin_nacional', ['cadin_nacional' => ['status' => 'Positiva', 'registros' => [['valor' => '40,00']]]]);

    $dividas = $this->getJson('/app/investigacao/estudio/ficha/'.$id)->assertOk()->json('dados.leitura.dividas');
    $cadin = collect($dividas['itens'])->firstWhere('fonte', 'cadin_nacional');
    expect($dividas['total'])->toEqual($total)->and($cadin['fora_do_total'])->toBe($fora)->and($cadin['soma'])->toBe(! $fora);
})->with([
    'nada consta na PGFN' => [['status' => 'Negativa', 'nada_consta' => true, 'registros' => []], 140.0, false],
    'PGFN não consultada' => [null, 100.0, true],
]);

it('lê identidade, sócios e certidão arquivada de uma empresa', function () {
    $documento = '19131243000197';
    $id = pessoaParaLeitura($this->titular, $documento, 'Atlas Ltda');
    $lote = guardarParaLeitura($this->titular, 'cadastro', [
        'razao_social' => 'Atlas Ltda', 'situacao_cadastral' => 'Ativa',
        'qsa' => [['nome' => 'Marina Prado', 'cpf_cnpj' => '***982247**', 'data_entrada' => '2023-01-31', 'qualificacao' => 'Sócia']],
    ], $documento);
    Certidao::create(['user_id' => $this->titular->id, 'alvo_tipo' => 'participante', 'alvo_documento' => $documento,
        'tipo' => 'cnd_federal', 'status' => 'Negativa', 'emitida_em' => today(), 'valida_ate' => today()->addDays(30),
        'arquivo_path' => 'comprovantes/'.$this->titular->id.'/cnd.pdf', 'consulta_lote_id' => $lote->id]);

    $r = $this->getJson('/app/investigacao/estudio/ficha/'.$id)->assertOk()
        ->assertJsonPath('dados.leitura.respostas.identidade', 'Empresa com situação ativa.')
        ->assertJsonPath('dados.leitura.perguntas.quem.valor', 'Atlas Ltda')
        ->assertJsonPath('dados.leitura.perguntas.onde.valor', '1 vínculo societário')
        ->assertJsonPath('dados.leitura.certidoes.0.dias', 30)
        ->assertJsonPath('dados.leitura.certidoes.0.estado', 'ok');
    expect($r->json('dados.leitura.certidoes.0.pdf'))->toContain('/arquivos/');
    Http::assertNothingSent();
});

it('avisa sobre a venda só para o imóvel confirmado e com dívida ativa em aberto', function () {
    $id = pessoaParaLeitura($this->titular);
    $criar = fn (string $situacao, string $titulo) => BemEncontrado::create([
        'user_id' => $this->titular->id, 'alvo_tipo' => 'participante', 'alvo_documento' => '52998224725',
        'tipo' => Bem::TIPO_IMOVEL_MATRICULADO, 'identificador' => $situacao, 'descricao' => $titulo,
        'fonte' => 'registradores_matricula', 'confianca' => Bem::CONFIANCA_CONFIRMADO, 'detalhes' => ['matricula_explicada' => [
            'situacao' => $situacao, 'titulo' => $titulo, 'leitura_id' => 1, 'emitido_em' => '2026-12-01',
            'onus' => ['penhora', 'alienacao_fiduciaria'], 'divida' => 'R$ 90.000,00', 'onus_conhecidos' => true,
        ]],
    ]);
    $dona = $criar('confirmado', 'o apartamento');
    $vendeu = $criar('foi', 'o sítio');
    guardarParaLeitura($this->titular, 'pgfn_devedores', [
        'pgfn_devedores' => ['status' => 'Positiva', 'registros' => [['valor_divida' => 500, 'situacao' => 'Pago']]],
    ]);
    $url = '/app/investigacao/estudio/ficha/'.$id;
    $this->getJson($url)->assertOk()->assertJsonCount(0, 'dados.leitura.dividas.efeitos');
    guardarParaLeitura($this->titular, 'pgfn_devedores', [
        'pgfn_devedores' => ['status' => 'Positiva', 'registros' => [['valor_divida' => 500, 'tipo_situacao' => 'Em cobrança']]],
    ]);

    $this->getJson($url)->assertOk()
        ->assertJsonPath("dados.leitura.bens.{$dona->id}.etapa", 'dona')
        ->assertJsonPath("dados.leitura.bens.{$dona->id}.penhora", true)
        ->assertJsonPath("dados.leitura.bens.{$dona->id}.onus", ['Penhora', 'Alienação fiduciária'])
        ->assertJsonPath("dados.leitura.bens.{$dona->id}.divida", 'R$ 90.000,00')
        ->assertJsonPath("dados.leitura.bens.{$vendeu->id}.etapa", 'vendeu')
        ->assertJsonCount(2, 'dados.leitura.dividas.efeitos')
        ->assertJsonPath('dados.leitura.dividas.efeitos.1.texto', 'Se vender o apartamento agora, a União pode contestar a venda.');
});

function leituraDaPessoa(int $id): array
{
    return test()->getJson('/app/investigacao/estudio/ficha/'.$id)->assertOk()->json('dados.leitura');
}

it('mostra a certidão negativa vencida sem pedir atenção', function () {
    $id = pessoaParaLeitura($this->titular);
    foreach ([['cndt', 'Negativa', -5], ['crf_fgts', 'Negativa', 60], ['cnd_federal', 'Positiva', -3]] as [$tipo, $status, $dias]) {
        Certidao::create(['user_id' => $this->titular->id, 'alvo_tipo' => 'participante', 'alvo_documento' => '52998224725',
            'tipo' => $tipo, 'status' => $status, 'emitida_em' => today()->subDays(30), 'valida_ate' => today()->addDays($dias)]);
    }
    $leitura = leituraDaPessoa($id);
    expect(array_column($leitura['certidoes'], 'situacao', 'chave'))->toBe(['cnd_federal' => 'positiva', 'cndt' => 'vencida', 'crf_fgts' => 'em_dia'])
        ->and($leitura['menu']['certidoes'])->toBe(['texto' => '1 Positiva, 1 Vencida', 'atencao' => true]);

    Certidao::where('tipo', 'cnd_federal')->delete();
    expect(leituraDaPessoa($id)['menu']['certidoes'])->toBe(['texto' => '1 Vencida, 1 em Dia', 'atencao' => false]);
});

it('não compara o réu com o total quando a maioria não informa o lado', function () {
    $id = pessoaParaLeitura($this->titular);
    guardarParaLeitura($this->titular, 'tjsp_processos', ['tjsp_processos' => ['status' => 'Positiva', 'total_registros' => 1200,
        'registros' => [['processo' => '10010001120268260001', 'parte_consultada' => 'Ré: Marina Prado']]]]);

    $leitura = leituraDaPessoa($id);
    expect($leitura['respostas']['processos'])->toBe('É parte ré em 1 processo. 1.199 processos não informam o lado.')
        ->and($leitura['processos']['sem_lado'])->toBe(1199)->and($leitura['menu']['processos']['texto'])->toBe('Parte Ré em 1 Processo');
});

it('separa marcas e valores a receber dos imóveis, em textos curtos', function () {
    $id = pessoaParaLeitura($this->titular);
    $bem = fn (string $tipo, string $identificador, string $fonte, array $detalhes = []) => BemEncontrado::create([
        'user_id' => $this->titular->id, 'alvo_tipo' => 'participante', 'alvo_documento' => '52998224725', 'tipo' => $tipo,
        'identificador' => $identificador, 'descricao' => 'Texto comprido · da origem', 'fonte' => $fonte,
        'confianca' => Bem::CONFIANCA_REGISTRO_OFICIAL, 'detalhes' => $detalhes]);
    $bem(Bem::TIPO_CREDITO, '', 'bcb_valores_receber');
    expect(leituraDaPessoa($id)['menu']['bens']['texto'])->toBe('Valores a Receber');
    $bem(Bem::TIPO_MARCA, '900', 'inpi_marcas_titular', ['marca' => 'Marca Exemplo', 'classe' => '35']);
    $bem(Bem::TIPO_IMOVEL_MATRICULADO, '1', 'pesquisa_previa_bens');

    $leitura = leituraDaPessoa($id);
    expect($leitura['menu']['bens']['texto'])->toBe('1 Imóvel e 1 Marca')->and($leitura['bens'])->toHaveCount(1)
        ->and($leitura['respostas']['bens'])->toBe('1 imóvel encontrado.')
        ->and(array_column($leitura['outros_bens'], 'rotulo'))->toBe(['1 Marca', 'Valores a Receber'])
        ->and($leitura['outros_bens'][0]['itens'][0])->toMatchArray(['titulo' => 'Marca Exemplo', 'apoio' => 'Classe 35'])
        ->and($leitura['outros_bens'][1]['itens'][0])->toMatchArray(['titulo' => 'Banco Central', 'apoio' => 'Valor Não Informado']);
});

it('resume cada assunto em uma frase curta e não chama de conferido o que tem uma fonte só', function () {
    $id = pessoaParaLeitura($this->titular);
    expect(array_unique(array_column(array_slice(leituraDaPessoa($id)['menu'], 1), 'texto')))->toBe(['Ainda Não Consultado']);

    guardarParaLeitura($this->titular, 'cadastro_pf', ['cadastro_pf' => ['nome' => 'Marina Prado', 'situacao_cadastral' => 'REGULAR', 'falecido' => false]]);
    guardarParaLeitura($this->titular, 'pgfn_devedores', ['pgfn_devedores' => ['status' => 'Positiva', 'registros' => [['valor_divida' => '2138,85']]]]);
    guardarParaLeitura($this->titular, 'credito_score_pf', ['credito_score_pf' => ['score' => 187, 'score_faixa' => 'baixo']]);
    guardarParaLeitura($this->titular, 'tjsp_processos', ['tjsp_processos' => ['status' => 'Negativa', 'nada_consta' => true, 'registros' => []]]);
    $menu = array_map(fn ($m) => str_replace("\u{A0}", ' ', $m['texto']), leituraDaPessoa($id)['menu']);
    expect($menu)->toMatchArray(['identidade' => 'CPF Regular', 'dividas' => 'R$ 2.138,85', 'credito' => 'Score 187, Baixo', 'processos' => 'Nada Consta']);

    guardarParaLeitura($this->titular, 'investigativa_cpf', ['investigativa_cpf' => ['nome' => 'MARINA PRADO',
        'parentes' => [['nome' => 'Lia Campos', 'cpf' => '11144477735', 'parentesco' => 'MAE']]]]);
    $leitura = leituraDaPessoa($id);
    expect($leitura['menu']['identidade']['texto'])->toBe('Dados Conferem')->and($leitura['menu']['vinculos']['texto'])->toBe('1 Pessoa')
        ->and($leitura['vinculos']['nos']['pf_11144477735']['nome'])->toBe('Lia Campos');
});

it('não diz nada consta quando parte das fontes de dívida falhou', function () {
    $id = pessoaParaLeitura($this->titular);
    guardarParaLeitura($this->titular, 'pgfn_devedores', ['pgfn_devedores' => ['status' => 'Negativa', 'nada_consta' => true]]);
    expect(leituraDaPessoa($id)['menu']['dividas']['texto'])->toBe('Nada Consta');
    guardarParaLeitura($this->titular, 'cadin_nacional', ['_fontes_meta' => ['cadin_nacional' => ['status' => 'TIMEOUT']]]);
    expect(leituraDaPessoa($id)['menu']['dividas']['texto'])->toBe('1 Fonte sem Resposta');
});

it('mostra as pendências do CADIN paulistano e onde regularizar', function () {
    $id = pessoaParaLeitura($this->titular);
    guardarParaLeitura($this->titular, 'pref_sp_cadin', ['pref_sp_cadin' => ['status' => 'Positiva', 'nada_consta' => false, 'registros' => [
        ['orgao_responsavel' => 'Órgão Modelo - Órgão Modelo', 'pendencias' => 20, 'local_para_regularizacao' => 'Rua Exemplo, 1'],
        ['orgao_responsavel' => 'Procuradoria - Departamento Fiscal', 'pendencias' => 6]]]]);

    $itens = leituraDaPessoa($id)['dividas']['itens'];
    expect($itens[0])->toMatchArray(['titulo' => 'Órgão Modelo', 'pendencias' => 20, 'regularizar' => 'Rua Exemplo, 1', 'valor' => null, 'soma' => false])
        ->and($itens[1])->toMatchArray(['titulo' => 'Procuradoria - Departamento Fiscal', 'pendencias' => 6])->not->toHaveKey('regularizar');
});

it('identifica o protesto sem credor pelo dia e pela cidade', function () {
    $id = pessoaParaLeitura($this->titular);
    guardarParaLeitura($this->titular, 'protestos', ['protestos' => ['status' => 'Positiva', 'nada_consta' => false, 'total_registros' => 2, 'registros' => [
        ['data_protesto' => '2026-06-12', 'cidade' => 'SAO PAULO', 'uf' => 'SP', 'valor_protestado' => 'R$ 870,00'],
        ['credor' => 'Credor Modelo', 'valor_protestado' => 'R$ 10,00']]]]);

    $itens = leituraDaPessoa($id)['dividas']['itens'];
    expect($itens[0])->toMatchArray(['sem_nome' => true, 'dia' => '12/06/2026', 'data' => '2026-06', 'lugar' => 'São Paulo, SP', 'valor' => 870.0])
        ->and($itens[1])->toMatchArray(['titulo' => 'Credor Modelo', 'sem_nome' => false, 'dia' => null, 'lugar' => null]);
});

it('esconde a falha da fonte fora de venda e conserva a resposta guardada', function () {
    $id = pessoaParaLeitura($this->titular);
    guardarParaLeitura($this->titular, 'pgfn_devedores', ['pgfn_devedores' => ['status' => 'Negativa', 'nada_consta' => true]]);
    guardarParaLeitura($this->titular, 'sefaz_sp_cadin', ['_fontes_meta' => ['sefaz_sp_cadin' => ['status' => 'FATAL']]]);
    expect(leituraDaPessoa($id)['menu']['dividas']['texto'])->toBe('Nada Consta');

    guardarParaLeitura($this->titular, 'sefaz_sp_cadin', ['sefaz_sp_cadin' => ['status' => 'Positiva', 'nada_consta' => false,
        'registros' => [['origem' => 'Fazenda Estadual', 'valor' => 'R$ 100,00']]]]);
    expect(leituraDaPessoa($id)['dividas']['itens'][0])->toMatchArray(['fonte' => 'sefaz_sp_cadin', 'valor' => 100.0]);
});

it('só afirma a falta de óbito depois de consulta de óbito', function () {
    $id = pessoaParaLeitura($this->titular);
    guardarParaLeitura($this->titular, 'cadastro_pf', ['cadastro_pf' => ['nome' => 'Marina Prado', 'situacao_cadastral' => 'REGULAR', 'falecido' => false]]);
    $leitura = leituraDaPessoa($id);
    expect($leitura['obito'])->toBeNull()->and($leitura['situacao_cpf'])->toMatchArray(['estado' => 'ok', 'rotulo' => 'CPF Regular'])
        ->and($leitura['situacao_cpf']['url'])->toContain('fonte=cadastro_pf');

    guardarParaLeitura($this->titular, 'obito', ['obito' => ['status' => 'Negativa', 'consta_obito' => false]]);
    expect(leituraDaPessoa($id)['obito'])->toMatchArray(['estado' => 'ok', 'rotulo' => 'Sem Óbito Registrado']);

    guardarParaLeitura($this->titular, 'obito', ['obito' => ['status' => 'Positiva', 'consta_obito' => true, 'data_obito' => '2024-03-14']]);
    $leitura = leituraDaPessoa($id);
    expect($leitura['obito'])->toMatchArray(['estado' => 'at', 'rotulo' => 'Óbito em 14/03/2024'])
        ->and($leitura['menu']['identidade'])->toBe(['texto' => 'Óbito em 14/03/2024', 'atencao' => true]);
});

it('mostra a situação irregular do CPF e da empresa', function () {
    $id = pessoaParaLeitura($this->titular);
    guardarParaLeitura($this->titular, 'cadastro_pf', ['cadastro_pf' => ['situacao_cadastral' => 'PENDENTE DE REGULARIZAÇÃO', 'falecido' => false]]);
    expect(leituraDaPessoa($id)['situacao_cpf'])->toMatchArray(['estado' => 'at', 'rotulo' => 'CPF Pendente de Regularização']);

    $empresa = pessoaParaLeitura($this->titular, '19131243000197', 'Atlas Ltda');
    guardarParaLeitura($this->titular, 'cadastro', ['razao_social' => 'Atlas Ltda', 'situacao_cadastral' => 'BAIXADA',
        'qsa' => [['nome' => 'Marina Prado', 'cpf_cnpj' => '***982247**']]], '19131243000197');
    $leitura = leituraDaPessoa($empresa);
    expect($leitura['situacao_cpf'])->toMatchArray(['estado' => 'at', 'rotulo' => 'Empresa Baixada'])
        ->and($leitura['menu']['vinculos']['texto'])->toBe('1 Sócio')->and($leitura['vinculos']['sem_documento'])->toBe(1);
});

it('mostra a sede da empresa com uma linha para cada parte do endereço', function () {
    $empresa = pessoaParaLeitura($this->titular, '19131243000197', 'Atlas Ltda');
    guardarParaLeitura($this->titular, 'cadastro', ['razao_social' => 'Atlas Ltda', 'endereco' => ['tipo_logradouro' => 'Rua',
        'logradouro' => 'das Palmeiras', 'numero' => '55', 'complemento' => 'Sala 2', 'bairro' => 'Centro', 'municipio' => 'Sorocaba',
        'uf' => 'SP', 'cep' => '18010000']], '19131243000197');
    $sede = collect(leituraDaPessoa($empresa)['identidade']['grupos'])->firstWhere('titulo', 'Sede');
    expect(array_column($sede['campos'], 'valor', 'rotulo'))->toBe(['Endereço' => 'Rua das Palmeiras, 55', 'Complemento' => 'Sala 2',
        'Bairro' => 'Centro', 'Cidade' => 'Sorocaba/SP', 'CEP' => '18010-000'])
        ->and(array_unique(array_column($sede['campos'], 'diverge')))->toBe([false]);
});

it('guarda a escolha de um campo que diverge só entre os valores das fontes', function () {
    $id = pessoaParaLeitura($this->titular);
    guardarParaLeitura($this->titular, 'cadastro_pf', ['cadastro_pf' => ['nome' => 'Marina Prado', 'nome_mae' => 'Lúcia Prado', 'situacao_cadastral' => 'REGULAR']]);
    guardarParaLeitura($this->titular, 'investigativa_cpf', ['investigativa_cpf' => ['nome' => 'Marina P. Prado', 'mae' => 'Lúcia Campos']]);
    expect(leituraDaPessoa($id)['menu']['identidade'])->toBe(['texto' => '2 Dados Divergem', 'atencao' => true]);

    $url = '/app/investigacao/estudio/perfil/'.$id;
    $salvar = fn (int $revisao, array $escolhas) => $this->putJson($url, ['revisao' => $revisao, 'marcas' => [], 'campos_escolhidos' => $escolhas]);
    $salvar(0, ['mae' => 'Outro Nome'])->assertUnprocessable();
    $salvar(0, ['inventado' => 'Lúcia Campos'])->assertUnprocessable();
    $salvar(0, ['mae' => 'Lúcia Campos'])->assertOk();
    $leitura = leituraDaPessoa($id);
    $mae = collect($leitura['identidade']['grupos'])->flatMap(fn ($g) => $g['campos'])->firstWhere('chave', 'mae');
    expect($leitura['menu']['identidade']['texto'])->toBe('1 Dado Diverge')
        ->and($mae)->toMatchArray(['diverge' => true, 'escolhido' => 'Lúcia Campos', 'conferir' => false]);

    // O nome continua no lugar de sempre, e uma anotação não apaga as escolhas.
    $salvar(1, ['nome' => 'Marina Prado'])->assertOk();
    $this->putJson($url, ['revisao' => 2, 'marcas' => [], 'nota' => 'Ligar'])->assertOk();
    $this->postJson($url)->assertJsonPath('estado.nome_escolhido', 'Marina Prado')->assertJsonPath('estado.campos_escolhidos', ['mae' => 'Lúcia Campos']);
    expect(leituraDaPessoa($id)['menu']['identidade'])->toBe(['texto' => 'Dados Conferem', 'atencao' => false]);

    $salvar(3, ['mae' => null])->assertOk();
    expect(leituraDaPessoa($id)['menu']['identidade']['texto'])->toBe('1 Dado Diverge');
});

it('conta como divergência o que a pessoa digitou diferente da fonte', function () {
    $id = pessoaParaLeitura($this->titular);
    guardarParaLeitura($this->titular, 'cadastro_pf', ['cadastro_pf' => ['nome' => 'Marina Prado', 'nome_mae' => 'Lúcia Prado', 'situacao_cadastral' => 'REGULAR']]);
    app(App\Services\Investigacao\IdentificacaoDaPessoa::class)->lembrar($this->titular->id, '52998224725', ['nome_mae' => 'Lúcia Campos']);
    expect(leituraDaPessoa($id)['menu']['identidade']['texto'])->toBe('1 Dado Diverge');
    $this->putJson('/app/investigacao/estudio/perfil/'.$id, ['revisao' => 0, 'marcas' => [], 'campos_escolhidos' => ['mae' => 'Lúcia Campos']])->assertOk();
    expect(leituraDaPessoa($id)['menu']['identidade']['atencao'])->toBeFalse();
});

it('confirma, descarta e desfaz a pista de vínculo com a mesma marca dos contatos', function () {
    $id = pessoaParaLeitura($this->titular);
    $url = '/app/investigacao/estudio/perfil/'.$id;
    $this->putJson($url, ['revisao' => 0, 'marcas' => ['pf_11144477735' => 'confirmado', 'masc_1234567890abcdef' => 'descartado']])->assertOk();
    $this->postJson($url)->assertJsonPath('estado.marcas.pf_11144477735', 'confirmado')->assertJsonPath('estado.marcas.masc_1234567890abcdef', 'descartado');
    $this->putJson($url, ['revisao' => 1, 'marcas' => ['pf_11144477735' => 'confirmado'], 'desfazer' => true])->assertOk()->assertJsonCount(1, 'tentativas');
});

it('usa a mesma contagem da ficha e pagina a carteira da conta no perfil e no lote', function () {
    Bus::fake();
    Queue::fake();
    $id = pessoaParaLeitura($this->titular, nome: 'Pessoa Fictícia');
    $fonte = 'tjsp_esaj_primeiro_grau';
    $registros = [];
    foreach (range(1, 15) as $n) {
        $registros[] = ['processo' => sprintf('%07d0020258260001', $n), 'parte_consultada' => $n === 15 ? 'Autor: Pessoa Fictícia' : 'Ré: Pessoa Fictícia'];
    }
    $registros[0] += ['classe' => 'Classe da consulta', 'ultima_movimentacao' => '2025-04-01: Ato da consulta'];
    guardarParaLeitura($this->titular, $fonte, [$fonte => ['status' => 'Positiva', 'registros' => [['processo' => 'Antigo']]]]);
    $lote = guardarParaLeitura($this->titular, $fonte, [$fonte => ['status' => 'Positiva', 'registros' => $registros]]);
    $cadastro = ['user_id' => $this->titular->id, 'tribunal' => 'TJSP'];
    $processo = Processo::create(['numero_cnj' => $registros[12]['processo'], 'monitorado' => false] + $cadastro);
    $lido = Processo::create([
        'numero_cnj' => $registros[0]['processo'], 'arquivado_em' => now(), 'classe' => 'Classe da carteira',
        'assunto' => 'Assunto do tribunal', 'vara' => 'Vara Fictícia', 'juiz' => 'Magistrado Fictício',
        'valor_acao' => 125.50, 'distribuicao_em' => '2025-03-01',
        'extras' => ['ficha_lida_em' => '2025-04-03', 'situacao_tribunal' => 'Em tramitação'],
    ] + $cadastro);
    foreach ([['2025-04-03', 'Ato mais recente do tribunal', null], ['2025-04-04', 'Publicação do diário', 'djen']] as [$dia, $texto, $rotulo]) {
        $lido->movimentacoes()->create([
            'data' => $dia, 'texto' => $texto, 'rotulo' => $rotulo, 'hash' => ProcessoMovimentacao::hashDe($dia, $texto),
            'tier' => ProcessoMovimentacao::TIER_RUIDO,
        ]);
    }
    $extras = ['ficha_lida_em' => '2025-04-03', 'situacao_tribunal' => 'Em andamento'];
    Processo::create(['numero_cnj' => $registros[13]['processo'], 'excluido_em' => now(), 'classe' => 'Excluída', 'extras' => $extras] + $cadastro);
    Processo::create(['numero_cnj' => $registros[1]['processo'], 'user_id' => User::factory()->create()->id,
        'classe' => 'Alheia', 'extras' => $extras] + $cadastro);
    $leitura = leituraDaPessoa($id)['processos'];
    expect($leitura['ativos'])->toBe(1)->and($leitura['valor_re_ativos'])->toBe(125.50);
    $base = '/app/investigacao/estudio/';
    $perfil = $base."perfil/{$id}/processos";
    $chave = array_key_first(app(ResultadoPorPessoa::class)->agrupar($lote));
    $pessoa = $base."consultas/lote/{$lote->id}/pessoa/{$chave}/processos";
    foreach ([$perfil, $pessoa] as $url) {
        $this->postJson($url)->assertOk()->assertJsonCount(12, 'itens')
            ->assertJsonPath('total', $leitura['total'])->assertJsonPath('contagens.ativos', $leitura['ativos'])
            ->assertJsonPath('contagens.re', $leitura['re'])->assertJsonPath('contagens.autora', $leitura['autora'])
            ->assertJsonPath('itens.0.carteira', ['id' => $lido->id, 'monitorado' => false, 'lido' => true])
            ->assertJsonPath('itens.0.classe', 'Classe da consulta')->assertJsonPath('itens.0.assunto', 'Assunto do tribunal')
            ->assertJsonPath('itens.0.vara', 'Vara Fictícia')->assertJsonPath('itens.0.juiz', 'Magistrado Fictício')
            ->assertJsonPath('itens.0.valor', 125.5)->assertJsonPath('itens.0.distribuido_em', '2025-03-01')
            ->assertJsonPath('itens.0.ato_em', '2025-04-03')->assertJsonPath('itens.0.ato', 'Ato mais recente do tribunal')
            ->assertJsonPath('itens.0.lado', 're')->assertJsonPath('itens.0.ativo', true)
            ->assertJsonPath('itens.1.classe', null)->assertJsonPath('itens.1.carteira', null);
        $this->postJson($url, ['filtro' => 'ativos'])->assertOk()->assertJsonPath('achados', $leitura['ativos']);
        $resposta = $this->postJson($url, ['inicio' => 12, 'lado' => 're', 'fontes' => [$fonte]])->assertOk()
            ->assertJsonPath('total', $leitura['re'])->assertJsonPath('inicio', 12)->assertJsonCount(2, 'itens')
            ->assertJsonPath('itens.0.carteira.id', $processo->id)->assertJsonPath('itens.0.carteira.monitorado', false)
            ->assertJsonPath('itens.0.carteira.lido', false)->assertJsonPath('itens.0.ativo', null)
            ->assertJsonPath('itens.1.carteira', null)->assertJsonPath('itens.1.classe', null)->assertJsonPath('achados', 14);
        expect($resposta->headers->get('Cache-Control'))->toContain('private', 'no-store');
        $this->postJson($url, ['inicio' => -1, 'ordem' => 'errada', 'lado' => 'outra', 'busca' => str_repeat('a', 81),
            'fontes' => [33], 'filtro' => 'tudo', 'filtro_lado' => 'todos', 'tribunal' => [], 'contra' => str_repeat('a', 161)])
            ->assertUnprocessable()->assertJsonValidationErrors(['inicio', 'ordem', 'lado', 'busca', 'fontes.0', 'filtro', 'filtro_lado', 'tribunal', 'contra']);
        $this->postJson($url, ['contra' => []])->assertUnprocessable()->assertJsonValidationErrors('contra');
    }
    $this->postJson($perfil)->assertJsonPath('total', $leitura['total']);
    config()->set('advocacia.fontes_credito_estudio', [$fonte]);
    foreach ([$perfil, $pessoa] as $url) {
        $this->postJson($url)->assertOk()->assertJsonPath('total', 0)->assertJsonCount(0, 'itens');
    }
    $this->postJson($base."consultas/lote/{$lote->id}/pessoa/r:999999/processos")->assertNotFound();
    $this->actingAs(User::factory()->create(['perfil' => User::PERFIL_ESTUDIO]));
    $this->postJson($perfil)->assertNotFound();
    $this->postJson($pessoa)->assertNotFound();
});

it('completa muitos números com uma consulta, sem promover o ativo padrão nem combinar atos de dias diferentes', function () {
    Bus::fake();
    Queue::fake();
    $fonte = 'tjsp_esaj_primeiro_grau';
    $registros = [];
    foreach (range(1, 25) as $n) {
        $cnj = sprintf('%07d0020258260001', $n);
        $registros[] = ['processo' => $cnj] + ($n === 1 ? ['data_ultima_movimentacao' => '2025-04-05'] : []);
        $processo = Processo::create([
            'user_id' => $this->titular->id, 'numero_cnj' => $cnj, 'classe' => 'Classe Fictícia',
            'extras' => ['ficha_lida_em' => '2025-04-04'],
        ]);
        $processo->movimentacoes()->create([
            'data' => '2025-04-04', 'texto' => 'Ato anterior', 'hash' => ProcessoMovimentacao::hashDe('2025-04-04', 'Ato anterior'),
            'tier' => ProcessoMovimentacao::TIER_RUIDO,
        ]);
    }
    expect($processo->fresh()->ativo)->toBeTrue();
    $historico = [[
        'chave' => $fonte, 'origem' => 'Tribunal de Exemplo', 'estado' => 'Consultado',
        'bloco' => ['status' => 'Positiva', 'registros' => $registros],
    ]];
    $leitor = app(ProcessosDaPessoa::class);

    DB::flushQueryLog();
    DB::enableQueryLog();
    try {
        $leitura = $leitor->ler($historico, 'Pessoa Fictícia', $this->titular->id);
        $pagina = $leitor->pagina($leitura, ['ate' => $cnj]);
        $consultas = DB::getQueryLog();
    } finally {
        DB::disableQueryLog();
    }

    expect($consultas)->toHaveCount(1)
        ->and($pagina['itens'])->toHaveCount(25)
        ->and($pagina['contagens']['ativos'])->toBe(0)
        ->and($pagina['detalhados'])->toBe(25)
        ->and($pagina['itens'][0])->toMatchArray(['ato_em' => '2025-04-05', 'ato' => null, 'ativo' => null])
        ->and($pagina['itens'][24])->toMatchArray(['ato_em' => '2025-04-04', 'ato' => 'Ato anterior', 'ativo' => null]);
});

it('pede atenção para a faixa Ruim e não presume a escala da Serasa', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    $this->actingAs($admin);
    $id = pessoaParaLeitura($admin);
    guardarParaLeitura($admin, 'credito_score_pf', ['credito_score_pf' => ['status' => 'Negativa', 'nada_consta' => true, 'score' => 245, 'score_faixa' => 'Ruim']]);
    guardarParaLeitura($admin, 'serasa', ['serasa' => ['status' => 'Negativa', 'nada_consta' => true, 'score' => 2]]);

    $credito = leituraDaPessoa($id)['credito'];
    expect($credito)->toMatchArray(['score' => 245, 'maximo' => 1000, 'faixa' => 'Ruim', 'zona' => 'baixo', 'atencao' => true])
        ->and(array_column($credito['scores'], 'zona', 'base'))->toBe(['boavista' => 'baixo', 'serasa' => null]);
});
