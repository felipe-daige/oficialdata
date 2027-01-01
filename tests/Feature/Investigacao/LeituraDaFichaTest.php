<?php

use App\Models\BemEncontrado;
use App\Models\Certidao;
use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\User;
use App\Support\Bem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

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
        ->assertJsonPath('dados.leitura.certidoes', null);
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
    guardarParaLeitura($this->titular, 'credito_score_pf', ['credito_score_pf' => ['score' => 777, 'score_faixa' => 'Alto']]);

    $this->getJson('/app/investigacao/estudio/ficha/'.$id)->assertOk()
        ->assertJsonPath('dados.leitura.credito.score', 777)->assertJsonCount(1, 'dados.leitura.fontes.credito')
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
            'onus' => ['Penhora'], 'onus_conhecidos' => true,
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
        ->assertJsonPath("dados.leitura.bens.{$vendeu->id}.etapa", 'vendeu')
        ->assertJsonCount(2, 'dados.leitura.dividas.efeitos')
        ->assertJsonPath('dados.leitura.dividas.efeitos.1.texto', 'Se vender o apartamento agora, a União pode contestar a venda.');
});
