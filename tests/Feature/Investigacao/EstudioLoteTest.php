<?php

use App\Models\CartorioServentia;
use App\Models\ConsultaLote;
use App\Models\ConsultaPendencia;
use App\Models\ConsultaResultado;
use App\Models\MatriculaLeitura;
use App\Models\Participante;
use App\Models\User;
use App\Services\Accounts\AccountService;
use App\Services\Api\BuscaNacional\ResultadoBuscaNacional;
use App\Services\Cartorio\LeituraMatriculaService;
use App\Services\Consultas\Cartorio\CotacaoRiDigital;
use App\Services\Consultas\Fontes\Advocacia\CafirImovelFonte;
use App\Services\Consultas\Fontes\Advocacia\CarDemonstrativoFonte;
use App\Services\Consultas\Fontes\Advocacia\CarImovelFonte;
use App\Services\Consultas\Fontes\Advocacia\CreditoScorePfFonte;
use App\Services\Consultas\Fontes\Advocacia\CreditoScorePjFonte;
use App\Services\Consultas\Fontes\Advocacia\RendaPresumidaFonte;
use App\Services\Consultas\Fontes\Advocacia\SigefDetalhesParcelaFonte;
use App\Services\Consultas\Fontes\Advocacia\SigefParcelasFonte;
use App\Services\Consultas\Fontes\Advocacia\SncrCcirFonte;
use App\Services\Consultas\Fontes\CadastroFonte;
use App\Services\Consultas\FranquiaCota;
use App\Services\Investigacao\CadastroPessoaEstudio;
use App\Support\Consultas\EscopoUfFonte;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

const ESTUDIO_LOTE = '/app/investigacao/estudio';

beforeEach(function () {
    Http::preventStrayRequests();
    config(['mapas.ativo' => false, 'rfb.enriquecimento_max' => 0, 'rpa.ativo' => true, 'rpa.token' => 'teste']);
    $this->admin = User::factory()->create(['is_admin' => true]);
    $this->actingAs($this->admin);
});

afterEach(fn () => Http::assertNothingSent());

function loteDoEstudio(User $user, array $dados, array $fontes, bool $nacional = false, string $status = 'concluido', string $cpf = '52998224725'): ConsultaLote
{
    $pj = strlen($cpf) === 14;
    $participante = Participante::firstOrCreate(['user_id' => $user->id, 'documento' => $cpf],
        ['cliente_id' => donoTeste($user->id), 'tipo_documento' => $pj ? 'PJ' : 'PF', 'razao_social' => $pj ? 'Horizonte Serviços Ltda.' : 'Marina Teles Andrade']);
    $lote = ConsultaLote::create([
        'user_id' => $user->id, 'tab_id' => (string) Str::uuid(), 'status' => $status, 'origem' => 'consulta',
        'total_participantes' => 1, 'creditos_cobrados' => 0, 'fontes_selecionadas' => $fontes,
        'resultado_resumo' => $nacional ? ['api_slug' => 'busca-processual-nacional', 'busca_nacional' => [
            'documento' => $cpf, 'fontes' => $fontes, 'precos' => [], 'fatias' => 1,
        ]] : [],
    ]);
    ConsultaResultado::create([
        'consulta_lote_id' => $lote->id, 'participante_id' => $participante->id,
        'status' => ConsultaResultado::STATUS_SUCESSO, 'consultado_em' => now(), 'resultado_dados' => $dados,
    ]);

    return $lote->refresh();
}

it('informa a quantidade da fonte no status mesmo quando o lote tem uma única ficha', function ($chave, $bloco, $esperado, $erro = false) {
    $dados = [$chave => $bloco];
    if ($erro) {
        $dados['_fontes_erro'][$chave] = ['status' => 'fatal'];
    }
    $lote = loteDoEstudio($this->admin, $dados, [$chave]);
    $this->getJson("/app/consulta/lote/{$lote->id}/status")->assertOk()
        ->assertJsonPath('total_resultados', 1)
        ->assertJsonPath('rede.alvos.0.fontes.0.chave', $chave)
        ->assertJsonStructure(['rede' => ['alvos' => [['fontes' => [['quantidade']]]]]])
        ->assertJsonPath('rede.alvos.0.fontes.0.quantidade', $esperado);
})->with([
    'Quod' => ['cadastro_quod', ['status' => 'Positiva', 'registros' => [[], []]], 2],
    'Quod sem cadastro' => ['cadastro_quod', ['status' => 'Negativa', 'nada_consta' => true, 'registros' => []], 0],
    'lista vazia' => ['cadastro_quod', ['registros' => []], 0],
    'base privada' => ['investigativa_cpf', ['enderecos' => ['A'], 'telefones' => ['B', 'C'], 'emails' => ['D'], 'parentes' => [[]]], 5],
    'tribunal paginado' => ['tjsp_esaj_primeiro_grau', ['total_registros' => 80, 'registros' => [[]]], 80],
    'processos' => ['tjsp_esaj_primeiro_grau', ['total_processos' => 9], 9],
    'total encontrado' => ['protestos', ['total_encontrado' => 4], 4],
    'sem total' => ['protestos', ['status' => 'SUCESSO'], null],
    'total textual' => ['protestos', ['total_registros' => '8'], null],
    'veredito' => ['protestos', ['status_consulta' => 'NAO_ENCONTRADO'], 0],
    'falha' => ['cadastro_quod', ['registros' => [[]]], null, true],
    'indeterminado' => ['cadastro_quod', ['status' => 'INDETERMINADO', 'total_registros' => 9], null],
]);

it('oferece a mesma escolha antes do cadastro e com a ficha do titular', function () {
    $semFicha = $this->getJson(ESTUDIO_LOTE.'/consultas?modo=familias&tipo_pessoa=PF')->assertOk()->json();
    $this->assertDatabaseCount('pessoas', 0);
    $id = $this->postJson(ESTUDIO_LOTE.'/pessoas', ['documento' => '52998224725'])->assertCreated()->json('id');
    $ficha = $this->getJson(ESTUDIO_LOTE."/catalogo/$id?familias=1")->assertOk()
        ->assertJsonStructure(['*' => ['descricao', 'valor', 'minimo', 'requisitos', 'pf', 'tipos', 'ufs', 'preco_label', 'cota', 'url']])->json();
    expect(array_column($semFicha, 'chave'))->toBe(array_column($ficha, 'chave'));
    $itens = collect($ficha)->keyBy('chave');
    expect($itens->has('busca_processual_nacional'))->toBeTrue()
        ->and($itens['busca_processual_nacional']['tipos'])->toBe(['PF', 'PJ'])
        ->and($itens['busca_processual_nacional']['ufs'])->toBeNull();
    foreach ($itens as $chave => $item) {
        expect($item['ufs'])->toBe(EscopoUfFonte::ufsDe($chave));
    }
    $this->getJson(ESTUDIO_LOTE.'/consultas?modo=familias')->assertUnprocessable();
    $this->actingAs(User::factory()->create(['is_admin' => true]))->getJson(ESTUDIO_LOTE."/catalogo/$id")->assertNotFound();
});

it('restringe os contatos a um lote da conta, sem enviar o bloco bruto', function () {
    loteDoEstudio($this->admin, ['investigativa_cpf' => ['emails' => ['antigo@example.org']]], ['investigativa_cpf']);
    $lote = loteDoEstudio($this->admin, [
        'cadastro_quod' => ['status' => 'Positiva', 'registros' => [
            ['tipo' => 'Endereço', 'contato' => 'Rua dos Jacarandás, 51 - Centro - Campinas/SP - 13000-000', 'visto_em' => '03/12/2026'],
            ['tipo' => 'Telefone', 'contato' => '(11) 91234-5678', 'visto_em' => '05/10/2025'],
        ]],
        'investigativa_cpf' => ['nome' => 'Nome reservado', 'enderecos' => ['Estrada do Lago'], 'emails' => ['teste@example.org']],
    ], ['cadastro_quod', 'investigativa_cpf']);
    $url = route('app.investigacao.estudio.consultas.lote', $lote->id);
    $r = $this->getJson($url)->assertOk()->assertJsonCount(4, 'contatos')
        ->assertJsonPath('contatos.0.cidade', 'CAMPINAS')->assertJsonPath('contatos.0.uf', 'SP')
        ->assertJsonPath('contatos.0.rua', 'Rua dos Jacarandás, 51')->assertJsonPath('contatos.0.bairro', 'Centro')->assertJsonPath('contatos.0.cep', '13000-000')
        ->assertJsonPath('contatos.2.rua', null)
        ->assertJsonPath('contatos.0.visto_em', '2026-12-03')->assertJsonPath('contatos.1.tipo', 'telefone')
        ->assertJsonPath('contatos.2.valor', 'Estrada do Lago')->assertJsonPath('contatos.2.visto_em', null)
        ->assertJsonPath('contatos.3.valor', 'teste@example.org')->assertJsonPath('resumo.enderecos', 2);
    expect($r->headers->get('Cache-Control'))->toContain('private', 'no-store')
        ->and($r->getContent())->not->toContain('antigo@example.org', 'Nome reservado');
    $this->actingAs(User::factory()->create(['is_admin' => true]))->getJson($url)->assertNotFound();
    $this->actingAs(User::factory()->create())->getJson($url)->assertForbidden();
});

it('consolida dois graus pelo CNJ, separa falhas e respeita o total da página', function (bool $nacional) {
    $fontes = ['tjba_pje_primeiro_grau', 'tjba_pje_segundo_grau', 'tjsp_esaj_primeiro_grau'];
    $processo = ['processo' => '8000001-00.2024.8.05.0001', 'classe' => 'Procedimento Comum', 'vara' => '1ª Vara'];
    $lote = loteDoEstudio($this->admin, [
        $fontes[0] => ['status' => 'Positiva', 'total_registros' => 12, 'relacao_limitada' => true, 'registros' => [$processo]],
        $fontes[1] => ['status' => 'Positiva', 'total_registros' => 1, 'registros' => [$processo]],
        '_fontes_erro' => [$fontes[2] => ['status' => 'retry']],
    ], $fontes, $nacional);
    $resposta = $this->getJson(ESTUDIO_LOTE."/consultas/lote/{$lote->id}")->assertOk()
        ->assertJsonPath('resumo.processos', 12)->assertJsonPath('resumo.tribunais_com_processo', 1)
        ->assertJsonPath('resumo.feitas', 3)->assertJsonPath('resumo.previstas', 3)
        ->assertJsonPath('resumo.falhas.0.sigla', 'TJSP')->assertJsonCount(1, 'processos')
        ->assertJsonPath('processos.0.grau', null)->assertJsonPath('processos.0.tribunal', 'TJBA')
        ->assertJsonPath('processos.0.ano', 2024)->assertJsonPath('processos.0.orgao', '1ª Vara');
    $pesquisas = $resposta->json('resumo.pesquisas');
    expect($pesquisas)->toHaveCount(3)
        ->and(array_keys($pesquisas[0]))->toEqualCanonicalizing(['fonte', 'sigla', 'grau', 'estado', 'n', 'logo', 'limitada'])
        ->and($pesquisas[0])->toMatchArray(['fonte' => $fontes[0], 'sigla' => 'TJBA', 'grau' => 1, 'estado' => 'processo', 'n' => 12, 'limitada' => true])
        ->and($pesquisas[1])->toMatchArray(['grau' => 2, 'n' => 1, 'limitada' => false])
        ->and($pesquisas[2])->toMatchArray(['sigla' => 'TJSP', 'estado' => 'falhou', 'n' => 0]);
    if ($nacional) {
        expect($resposta->json('resumo.processos'))->toBe(app(ResultadoBuscaNacional::class)->montar($lote)['total']);
    }
})->with(['Busca Nacional' => true, 'avulsos' => false]);

it('só expõe o papel do alvo e o valor inequívoco do mesmo CNJ, sem identificar as partes', function () {
    $fonte = 'tjsp_esaj_primeiro_grau';
    $registros = [
        ['processo' => '8000001-00.2024.8.26.0001', 'classe' => 'Ação de Cobrança', 'parte_consultada' => 'Ré: Nome Reservado', 'valor_acao' => 'R$ 18.400,00'],
        ['processo' => '8000002-00.2024.8.26.0001', 'reu' => 'Nome Reservado', 'valor_acao' => 'sigiloso'],
        ['processo' => '8000003-00.2024.8.26.0001', 'parte_consultada_polo' => 'Passivo', 'valor_acao' => 40],
        ['processo' => '80000030020248260001', 'parte_consultada_polo' => 'Ativo', 'valor_acao' => 50],
        ['processo' => '8000004-00.2024.8.26.0001', 'parte_consultada' => 'Réu: Nome Reservado', 'parte_consultada_polo' => 'Passivo'],
    ];
    $lote = loteDoEstudio($this->admin, [$fonte => ['status' => 'Positiva', 'registros' => $registros]], [$fonte]);
    $resposta = $this->getJson(ESTUDIO_LOTE."/consultas/lote/{$lote->id}")->assertOk()->assertDontSee('Reservado');
    $porNumero = collect($resposta->json('processos'))->keyBy('numero');
    expect($porNumero[$registros[0]['processo']])->toMatchArray(['papel' => 'Polo Passivo', 'valor' => \App\Support\Dinheiro::brl(18400)])
        ->and($porNumero[$registros[1]['processo']])->not->toHaveKeys(['papel', 'valor'])
        ->and($porNumero[$registros[2]['processo']])->not->toHaveKeys(['papel', 'valor'])
        ->and($porNumero[$registros[4]['processo']]['papel'])->toBe('Polo Passivo');
});

it('distingue a fila dos tribunais que falharam enquanto a busca ainda está em andamento', function () {
    $lote = loteDoEstudio($this->admin, ['tjsp_esaj_primeiro_grau' => ['status' => 'Negativa']],
        ['tjsp_esaj_primeiro_grau', 'tjba_pje_primeiro_grau'], true, 'processando');
    $this->getJson(ESTUDIO_LOTE."/consultas/lote/{$lote->id}")->assertOk()
        ->assertJsonPath('resumo.feitas', 1)->assertJsonPath('resumo.previstas', 2)->assertJsonCount(0, 'resumo.falhas');
});

it('lê os locais da ficha sem cadastrar parentes nem transportar o vínculo pessoal', function () {
    $id = $this->postJson(ESTUDIO_LOTE.'/pessoas', ['documento' => '52998224725'])->assertCreated()->json('id');
    loteDoEstudio($this->admin, ['investigativa_cpf' => [
        'status' => 'Positiva', 'parentes' => [['nome' => 'Parente Exemplo', 'cpf' => '11144477735', 'parentesco' => 'IRMAO']],
    ]], ['investigativa_cpf']);
    $this->postJson(ESTUDIO_LOTE."/perfil/$id", ['somente_locais' => true])->assertOk()
        ->assertJsonCount(0, 'rede.nos')->assertJsonMissingPath('pessoas')->assertDontSee('11144477735');
    // A ficha e a empresa própria do dono do participante, espelhada pelo gatilho. O parente não.
    $this->assertDatabaseCount('pessoas', 2);
    $this->assertDatabaseMissing('pessoas', ['documento' => '11144477735']);
});

function certidoesDoEstudio(): array
{
    return [
        'cnd_federal' => ['status' => 'Negativa', 'data_validade' => '2027-03-19', 'comprovante' => 'https://example.org/federal.pdf'],
        'cndt' => ['status' => 'Positiva', 'motivo' => 'Débito trabalhista', 'processo' => '0000421-31.2025.5.15.0001',
            'valor' => 'R$ 2.450,90', 'comprovante' => 'https://example.org/trabalho.pdf'],
        'certidao_tjsp_civel' => ['status' => 'Negativa', 'data_validade' => '07/02/2027', 'comprovante' => 'https://example.org/civel.pdf'],
    ];
}

function dividasDoEstudio(): array
{
    return [
        'protestos' => ['status' => 'Positiva', 'registros' => [
            ['cartorio' => '2º Tabelionato de Protesto', 'cidade' => 'Campinas', 'uf' => 'SP', 'valor_protestado' => 'R$ 1.234,56', 'data_protesto' => '2025-08-20'],
            ['cartorio' => '1º Tabelionato de Protesto', 'cidade' => 'Santos', 'uf' => 'SP', 'valor_protestado' => 412.50, 'data_protesto' => '14/11/2026'],
        ]],
        'pgfn_devedores' => ['status' => 'Negativa', 'nada_consta' => true, 'registros' => []],
        'pge_sp_divida_ativa' => ['status' => 'Positiva', 'registros' => [
            ['origem' => 'IPVA', 'valor_atualizado' => '845,80', 'data_inscricao' => '12/05/2025'],
        ]],
    ];
}

function bensDoEstudio(): array
{
    CartorioServentia::create([
        'servico' => 'matricula', 'uf' => 'SP', 'municipio' => 'CAMPINAS', 'municipio_slug' => 'campinas',
        'opcao_cidade' => 'CAMPINAS', 'cidade_base_slug' => 'campinas', 'ordinal' => 2, 'nome' => '2º Registro de Imóveis de Campinas',
        'enderecavel' => true, 'id_cidade_portal' => 3509502, 'id_portal' => 11, 'atende' => true, 'cns' => '123456', 'medido_em' => '2026-10-29',
    ]);

    return [
        'pesquisa_previa_bens' => ['status' => 'Positiva', 'imoveis' => [
            ['cartorio' => '2º Registro de Imóveis de Campinas', 'uf' => 'SP', 'cns' => '123456', 'matricula' => '002548'],
            ['cartorio' => '1º Registro de Imóveis de Curitiba', 'uf' => 'PR', 'cidade' => 'Curitiba', 'cartorio_numero' => '1', 'matricula' => '13851'],
        ]],
        'participacao_societaria' => ['status' => 'Positiva', 'participacoes' => [
            ['razao_social' => 'Horizonte Serviços Ltda.', 'cnpj' => '19131243000197', 'qualificacao_descricao' => 'Sócia-administradora',
                'participacao' => '40%', 'situacao_cadastral' => 'Ativa'],
            ['razao_social' => 'Casa das Flores Ltda.', 'qualificacao_descricao' => 'Sócia', 'situacao_cadastral' => 'Ativa'],
        ]],
    ];
}

it('usa o veredito da certidão e só entrega links autenticados da própria conta', function () {
    $dados = certidoesDoEstudio();
    $dados['certidao_tjsp_civel'] = ['status' => 'Positiva', 'conseguiu_emitir' => false];
    $lote = loteDoEstudio($this->admin, $dados, array_keys($dados));
    $url = ESTUDIO_LOTE."/consultas/lote/$lote->id";
    $json = $this->getJson($url)->assertOk()->assertDontSee('example.org')
        ->assertJsonPath('resumo.certidoes', 3)->assertJsonPath('resumo.negativas', 1)
        ->assertJsonPath('resumo.positivas', 1)->assertJsonPath('resumo.indeterminadas', 1)->json();
    $linhas = array_column($json['certidoes'], null, 'fonte');
    expect($linhas['cnd_federal'])->toMatchArray(['estado' => 'negativa', 'validade' => '19/03/2027', 'motivo' => null,
        'comprovante_url' => route('app.consulta.comprovante', ['resultado' => $lote->resultados()->first()->id, 'fonte' => 'cnd_federal', 'preview' => 1])])
        ->and($linhas['cndt'])->toMatchArray(['estado' => 'positiva', 'motivo' => 'Débito trabalhista', 'valor' => 2450.90, 'processo' => '0000421-31.2025.5.15.0001'])
        ->and($linhas['certidao_tjsp_civel'])->toMatchArray(['estado' => 'indeterminada', 'comprovante_url' => null]);
    $this->actingAs(User::factory()->create(['is_admin' => true]))->getJson($url)->assertNotFound();
});

it('soma em centavos só os valores recebidos e identifica a fonte sem dívida', function () {
    $dados = dividasDoEstudio();
    $dados['protestos']['registros'][] = ['cartorio' => 'Cartório sem valor'];
    $lote = loteDoEstudio($this->admin, $dados, array_keys($dados));
    $json = $this->getJson(ESTUDIO_LOTE."/consultas/lote/$lote->id")->assertOk()
        ->assertJsonPath('resumo.total_aberto', 2492.86)->assertJsonPath('resumo.dividas', 4)
        ->assertJsonCount(5, 'dividas')->json('dividas');
    $linhas = array_column($json, null, 'credor');
    expect($linhas['2º Tabelionato de Protesto'])->toMatchArray(['valor' => 1234.56, 'desde' => '20/08/2025', 'cidade' => 'Campinas', 'uf' => 'SP'])
        ->and($linhas['Cartório sem valor']['valor'])->toBeNull()
        ->and(collect($json)->firstWhere('nada', true))->toMatchArray(['fonte' => 'pgfn_devedores', 'data' => $lote->resultados()->first()->consultado_em->toIso8601String()]);
});

it('não duplica subtotais nem insere dívidas suspensas ou sem resposta', function () {
    $dados = [
        'pgfn_devedores' => ['status' => 'Positiva', 'registros' => [['total' => 0.30, 'debitos' => [
            ['valor_divida' => 0.10], ['valor_divida' => '0,20'],
        ]]], 'outras_inscricoes' => [['valor_divida' => 200]]],
        'protestos' => ['status' => 'SUCESSO'], 'pge_sp_divida_ativa' => ['status_consulta' => 'PROCESSANDO'],
    ];
    $lote = loteDoEstudio($this->admin, $dados, array_keys($dados));
    $this->getJson(ESTUDIO_LOTE."/consultas/lote/$lote->id")->assertOk()
        ->assertJsonPath('resumo.total_aberto', 0.30)->assertJsonPath('resumo.credores', 1)->assertJsonCount(2, 'dividas');
});

it('projeta matrículas e participações preservando o que a origem omitiu e a manutenção', function () {
    $dados = bensDoEstudio();
    $lote = loteDoEstudio($this->admin, $dados, array_keys($dados));
    $this->getJson(ESTUDIO_LOTE."/consultas/lote/$lote->id")->assertOk()
        ->assertJsonPath('resumo.imoveis', 2)->assertJsonPath('resumo.empresas', 2)->assertJsonPath('resumo.veiculos', 0)
        ->assertJsonPath('bens.imoveis.0.matricula', '002548')->assertJsonPath('bens.imoveis.0.cidade', null)
        ->assertJsonPath('bens.imoveis.0.pedido.cartorio', '2')->assertJsonPath('bens.imoveis.0.pedido.municipio', 'CAMPINAS')
        ->assertJsonPath('bens.empresas.0.participacao', '40%')->assertJsonPath('bens.empresas.1.participacao', null)
        ->assertJsonPath('bens.veiculos_manutencao', true)->assertJsonPath('resumo.total_aberto', null);
});

it('não deduz o município ou número do cartório pelo nome de uma serventia sem CNS', function () {
    $dados = ['pesquisa_previa_bens' => ['status' => 'Positiva', 'imoveis' => [
        ['cartorio' => '2º Registro de Imóveis de Campinas', 'uf' => 'SP', 'matricula' => '000017'],
    ]]];
    $lote = loteDoEstudio($this->admin, $dados, array_keys($dados));
    $this->getJson(ESTUDIO_LOTE."/consultas/lote/$lote->id")->assertOk()
        ->assertJsonPath('bens.imoveis.0.matricula', '000017')
        ->assertJsonPath('bens.imoveis.0.pedido', ['uf' => 'SP', 'municipio' => null, 'cartorio' => null]);
});

it('mantém as famílias separadas em lotes mistos e ignora comprovante excluído', function () {
    $dados = certidoesDoEstudio() + dividasDoEstudio() + [
        'historico_veicular' => ['status' => 'Positiva', 'registros' => [['placa' => 'ABC1D23', 'marca_modelo' => 'Modelo', 'extra' => 'interno']]],
    ];
    $dados['cnd_federal']['comprovante_excluido_em'] = '2026-12-15';
    $lote = loteDoEstudio($this->admin, $dados, array_keys($dados));
    $resultado = $this->getJson(ESTUDIO_LOTE."/consultas/lote/$lote->id")->assertOk()
        ->assertJsonCount(3, 'certidoes')->assertJsonCount(4, 'dividas')
        ->assertJsonPath('bens.veiculos.0.placa', 'ABC1D23')->assertJsonMissingPath('bens.veiculos.0.extra');
    expect(collect($resultado->json('certidoes'))->firstWhere('fonte', 'cnd_federal')['comprovante_url'])->toBeNull();
});

it('separa ausência confirmada de falha, manutenção e leitura ainda incompleta', function () {
    $dados = [
        'cndt' => ['status' => 'NAO_ENCONTRADO'],
        'cnd_federal' => ['status_consulta' => 'INDETERMINADO'],
        'protestos' => ['status' => 'Negativa'], '_fontes_erro' => ['protestos' => ['status' => 'retry']],
        'pesquisa_previa_bens' => ['status' => 'Negativa', 'cobertura' => ['retries_pendentes' => ['AC']]],
    ];
    $lote = loteDoEstudio($this->admin, $dados, ['cndt', 'cnd_federal', 'protestos', 'pesquisa_previa_bens']);
    $this->getJson(ESTUDIO_LOTE."/consultas/lote/$lote->id")->assertOk()
        ->assertJsonPath('resumo.indeterminadas', 1)->assertJsonCount(0, 'dividas')
        ->assertJsonCount(1, 'resumo.sem_resultados')->assertJsonPath('resumo.sem_resultados.0.fonte', 'cndt')
        ->assertJsonPath('resumo.sem_resultados.0.familia', 'certidoes');
});

it('reabre o motivo, o score e a faixa de renda só do lote da conta', function () {
    $dados = [
        'credito_score_pf' => ['status' => 'Negativa', 'total_registros' => 0, 'score' => 612, 'score_faixa' => 'Médio'],
        'renda_presumida' => ['status' => 'Positiva', 'renda_presumida' => 'R$ 6.800 a R$ 8.400', 'renda_familiar' => 'Reservado'],
    ];
    $lote = loteDoEstudio($this->admin, $dados, array_keys($dados));
    $lote->update(['sensivel_finalidade' => 'Cobrança de Dívida']);
    $this->getJson(ESTUDIO_LOTE."/consultas/lote/{$lote->id}")->assertOk()
        ->assertJsonPath('motivo', 'Cobrança de Dívida')->assertJsonPath('credito.score.valor', 612)
        ->assertJsonPath('credito.renda.faixa', 'R$ 6.800 a R$ 8.400')->assertDontSee('Reservado');

    $dados['_fontes_erro'] = ['credito_score_pf' => ['status' => 'fatal']];
    unset($dados['renda_presumida']);
    $lote->resultados()->first()->update(['resultado_dados' => $dados]);
    $this->getJson(ESTUDIO_LOTE."/consultas/lote/{$lote->id}")->assertOk()
        ->assertJsonPath('credito.score', null)->assertJsonPath('credito.renda', null);
});

function matriculaDoEstudio(User $user, string $fonte = 'registradores_matricula'): array
{
    $arquivo = "comprovantes/{$user->id}/matricula-45210.pdf";
    Storage::disk('local')->put($arquivo, 'Documento fictício do Estúdio');

    return [$fonte => [
        'status_consulta' => 'SUCESSO', 'comprovante_arquivo' => $arquivo,
        'identificadores' => ['matricula' => '45.210'],
        'dados' => ['cartorio' => '1º RI de Campinas', 'municipio' => 'Campinas', 'uf' => 'SP', 'conteudo' => 'Texto privado'],
    ]];
}

function leituraDoEstudio(User $user, string $arquivo): MatriculaLeitura
{
    return MatriculaLeitura::create([
        'user_id' => $user->id, 'account_id' => app(AccountService::class)->ensureForOwner($user)->account_id,
        'arquivo_path' => $arquivo, 'arquivo_sha256' => hash('sha256', Storage::disk('local')->get($arquivo)),
        'status' => 'processando', 'valor_cobrado' => 0,
    ]);
}

it('só oferece uma leitura do PDF final da própria conta, inclusive na chave direta', function () {
    Storage::fake('local');
    $fonte = 'registradores_matricula_direta';
    $outro = User::factory()->create();
    $alheio = matriculaDoEstudio($outro, $fonte);
    leituraDoEstudio($outro, $alheio[$fonte]['comprovante_arquivo'])->update(['status' => 'concluida']);
    $dados = matriculaDoEstudio($this->admin, $fonte);
    $lote = loteDoEstudio($this->admin, $dados, [$fonte]);
    $url = ESTUDIO_LOTE."/consultas/lote/{$lote->id}";
    $linha = $lote->resultados()->firstOrFail();
    config(['cartorio.leitura_matricula.preco' => 17.35]);
    $this->getJson($url)->assertOk()->assertJsonPath('matricula.preco', 17.35)
        ->assertJsonPath('matricula.leitura_id', null)
        ->assertJsonPath('matricula.pdf', "/app/consulta/resultado/{$linha->id}/comprovante/$fonte");
    expect(MatriculaLeitura::count())->toBe(1);
    $this->postJson(ESTUDIO_LOTE.'/sincronizar', ['apos' => 0])->assertOk();
    $this->getJson($url)->assertJsonPath('matricula.pessoa_id', fn ($id) => is_int($id) && $id > 0);

    foreach ([$alheio[$fonte], ['status_consulta' => 'EM_EMISSAO'], ['comprovante_excluido_em' => now()], ['comprovante_arquivo' => '']] as $troca) {
        $linha->update(['resultado_dados' => [$fonte => $troca + $dados[$fonte]]]);
        $this->getJson($url)->assertOk()->assertJsonMissingPath('matricula');
    }
    $linha->update(['resultado_dados' => $dados]);
    Storage::disk('local')->delete($dados[$fonte]['comprovante_arquivo']);
    $this->getJson($url)->assertOk()->assertJsonMissingPath('matricula');
});

it('devolve o endereço do cartório para pedir a certidão só enquanto a conta não a tem', function () {
    Storage::fake('local');
    $alvo = ['imovel_uf' => 'SP', 'imovel_municipio' => 'campinas', 'imovel_cartorio' => '2', 'imovel_matricula' => '45210'];
    $fonte = 'registradores_matricula';
    $lote = loteDoEstudio($this->admin, matriculaDoEstudio($this->admin) + ['_alvo_contexto' => $alvo], [$fonte]);
    $url = ESTUDIO_LOTE."/consultas/lote/{$lote->id}";
    $pedido = ['uf' => 'SP', 'municipio' => 'campinas', 'cartorio' => '2', 'matricula' => '45210'];
    $this->getJson($url)->assertOk()->assertJsonPath('matricula.pedido', $pedido);

    // Nem a certidão de outra matrícula nem a de outra conta contam como já pedida.
    $certidao = ['registradores_certidao' => ['status_consulta' => 'EM_EMISSAO']];
    loteDoEstudio($this->admin, $certidao + ['_alvo_contexto' => ['imovel_matricula' => '99'] + $alvo], ['registradores_certidao']);
    loteDoEstudio(User::factory()->create(), $certidao + ['_alvo_contexto' => $alvo], ['registradores_certidao']);
    $this->getJson($url)->assertJsonPath('matricula.pedido', $pedido);

    loteDoEstudio($this->admin, $certidao + ['_alvo_contexto' => $alvo], ['registradores_certidao']);
    $this->getJson($url)->assertJsonPath('matricula.pedido', null);

    // Pedido antigo, sem o endereço completo, não oferece a certidão.
    $lote->resultados()->first()->update(['resultado_dados' => matriculaDoEstudio($this->admin) + ['_alvo_contexto' => ['imovel_uf' => 'SP']]]);
    $this->getJson($url)->assertJsonPath('matricula.pedido', null);
});

it('liga titulares apenas a fichas da conta pelo documento completo e não expõe os documentos', function () {
    Storage::fake('local');
    $cadastro = app(CadastroPessoaEstudio::class);
    $cadastro->cadastrar(User::factory()->create()->id, '11144477735', 'Ana Lima');
    $pedro = $cadastro->cadastrar($this->admin->id, '12345678909', 'Pedro Lima');
    $dados = matriculaDoEstudio($this->admin);
    $lote = loteDoEstudio($this->admin, $dados, ['registradores_matricula']);
    leituraDoEstudio($this->admin, $dados['registradores_matricula']['comprovante_arquivo'])->update([
        'status' => 'concluida',
        'leitura' => ['proprietarios_atuais' => [
            ['nome' => 'Ana Lima', 'documento' => '11144477735'],
            ['nome' => 'Pedro Lima', 'documento' => '***.456.789-**'],
            ['nome' => 'Pedro Lima', 'documento' => '123.456.789-09'],
        ]],
    ]);

    $this->getJson(ESTUDIO_LOTE."/consultas/lote/{$lote->id}")->assertOk()
        ->assertJsonPath('matricula.donos.0.pessoa_id', null)
        ->assertJsonPath('matricula.donos.1.pessoa_id', null)
        ->assertJsonPath('matricula.donos.2.pessoa_id', $pedro['id'])
        ->assertDontSee('11144477735')->assertDontSee('456.789')->assertDontSee('12345678909');
});

function amostrasMatricula(User $user, Closure $get, Closure $cenario): array
{
    $fonte = 'registradores_matricula';
    $dados = matriculaDoEstudio($user);
    $lote = $cenario('matricula', [$fonte], $dados);
    $url = ESTUDIO_LOTE."/consultas/lote/{$lote->id}";
    $leitura = leituraDoEstudio($user, $dados[$fonte]['comprovante_arquivo']);
    $ver = route('app.matricula.leituras.show', $leitura, false);
    // O mesmo JSON que store devolve. A amostra nunca compra nem despacha uma leitura.
    $pedido = $get($ver);
    $andamento = $get($url);
    $dados = [
        'imovel' => ['matricula' => '45.210', 'area' => '72 m²'],
        'proprietarios_atuais' => [
            ['nome' => 'Marina Teles Andrade', 'estado_civil' => 'solteira', 'fracao' => '50%', 'documento' => '52998224725'],
            ['nome' => 'Helena Teles', 'estado_civil' => 'casada', 'fracao' => '50%'],
        ],
        'onus_cancelados' => [['tipo' => 'penhora', 'ato' => 'R-1']],
        'onus_vigentes' => [],
    ];
    $leitura->update(['status' => 'concluida', 'leitura' => $dados]);
    $semOnus = $get($url);
    $dados['onus_vigentes'][] = ['tipo' => 'hipoteca', 'ato' => 'R-3', 'valor' => 'R$ 180.000,00', 'data' => '12/06/2021', 'trecho' => 'Trecho privado'];
    $leitura->update(['leitura' => $dados]);
    $pronta = $get($ver);
    $resultado = $get($url);
    expect($resultado['matricula']['donas'])->toBeTrue()
        ->and($resultado['matricula']['donos'][0]['pessoa_id'])->toBeInt()
        ->and($resultado['matricula']['donos'][1]['pessoa_id'])->toBeNull()
        ->and($resultado['matricula']['onus'])->toHaveCount(1)
        ->and(json_encode($resultado))->not->toContain('privado', '52998224725', 'comprovantes', 'R-1');
    $dados['proprietarios_atuais'][1] = ['nome' => 'Pedro Lima', 'documento' => '123.456.789-09', 'fracao' => '50%'];
    $leitura->update(['leitura' => $dados]);
    $comFicha = $get($url);
    expect($comFicha['matricula']['donos'][1]['pessoa_id'])->toBeInt()
        ->not->toBe($comFicha['matricula']['donos'][0]['pessoa_id'])
        ->and(json_encode($comFicha))->not->toContain('12345678909', '123.456.789-09');
    $leitura->update(['status' => 'ilegivel']);
    $ilegivel = $get($url);
    expect($ilegivel['matricula']['preco'])->toBe(LeituraMatriculaService::preco())
        ->and($ilegivel['matricula']['donos'])->toBeEmpty();

    return compact('pedido', 'andamento', 'semOnus', 'pronta', 'resultado', 'comFicha', 'ilegivel');
}

function pacotesDoEstudio(User $usuario, array $participante, callable $get, callable $post): array
{
    // O navegador recebe as respostas inteiras do orçamento, inclusive o subtotal da Busca Nacional.
    $alvo = array_intersect_key($participante, array_flip(['tipo', 'id', 'documento', 'tipo_pessoa']));
    $cotar = function (array $fontes, string $motivo, string $uf = 'SP', ?array $empresa = null) use ($post, $alvo) {
        $campos = $empresa ?? $alvo;
        if (in_array('pesquisa_previa_bens', $fontes, true)) {
            $campos['uf'] = $uf;
        }
        if ($campos['tipo_pessoa'] === 'PF' && in_array('cnd_federal', $fontes, true)) {
            $campos['birthdate'] = '1985-10-10';
        }
        $resposta = $post('/app/consulta/nova/fontes/calcular-custo', [
            'fontes' => $fontes, 'quantidade' => 1, 'tipos_pessoa' => [$campos['tipo_pessoa']],
            'dados_pf' => [$campos],
            'finalidade_sensivel' => $motivo,
        ]);
        expect($resposta['preco_estimado'])->toBeFalse()
            ->and($resposta['precos_por_fonte_reais'])->toHaveKeys($fontes)
            ->and(round(array_sum($resposta['precos_por_fonte_reais']), 2))->toBe((float) $resposta['custo_total_reais']);

        return $resposta;
    };
    $quod = 'cadastro_quod';
    $imoveis = ['pesquisa_previa_bens', 'participacao_societaria'];
    $dividas = ['protestos', 'pgfn_devedores', 'pge_sp_divida_ativa'];
    $credito = 'credito_score_pf';
    $nacional = 'busca_processual_nacional';
    $faltantes = [...$imoveis, ...$dividas, $credito];
    $cobranca = 'Cobrança de Dívida';
    $empresa = ['documento' => '19131243000197', 'tipo_pessoa' => 'PJ'];
    $alvosEmpresa = $post(ESTUDIO_LOTE.'/consultas/alvos', ['previa' => true, 'pessoas' => [['documento' => $empresa['documento']]]]);
    $pacotes = [
        'cobranca' => $cotar([$quod, ...$faltantes], $cobranca),
        'bens' => $cotar($imoveis, $cobranca),
        'tribunais' => $cotar(['tjsp_esaj_primeiro_grau', 'tjsp_esaj_segundo_grau'], $cobranca),
        'dividas' => $cotar($dividas, $cobranca),
        'certidoes' => $cotar(['cnd_federal', 'cndt'], 'Análise de Risco'),
        'jaTem' => $cotar($faltantes, $cobranca),
        'comProcessos' => $cotar([...$faltantes, $nacional], $cobranca),
        'parana' => $cotar([...$imoveis, 'protestos', 'pgfn_devedores', $credito], $cobranca, 'PR'),
        'localizar' => $cotar([$quod, $nacional], 'Localizar Parte de Processo'),
        'risco' => $cotar(['cnd_federal', 'cndt', $nacional, ...$dividas, $credito], 'Análise de Risco'),
        'riscoEmpresa' => $cotar(['cnd_federal', 'cndt', $nacional, 'protestos', 'pgfn_devedores', 'credito_score_pj'],
            'Análise de risco', empresa: $empresa),
        'bensVinculos' => $cotar([...$imoveis, 'investigativa_cpf'], 'Auditoria do contrato'),
    ];
    $usuario->forceFill(['credits' => 30])->save();
    $pacotes['saldo'] = $cotar($faltantes, $cobranca);
    $pacotes['semBens'] = $cotar([...$dividas, $credito], $cobranca);
    expect($pacotes['saldo']['saldo_suficiente'])->toBeFalse()
        ->and($pacotes['semBens']['saldo_suficiente'])->toBeTrue();

    $usuario->forceFill(['credits' => 150])->save();
    assinarPlanoTeste($usuario);
    $catalogo = fn () => array_values(array_filter(
        $get(ESTUDIO_LOTE.'/consultas?modo=familias&tipo_pessoa=PF'),
        fn ($f) => in_array($f['chave'], [...$faltantes, $quod, $nacional], true),
    ));
    $catalogosPacote['plano'] = $catalogo();
    $pacotes['plano'] = $cotar($faltantes, $cobranca);
    expect($pacotes['plano']['franquia_por_eixo']['consultas'])->toBeGreaterThan(0);
    // Completar Ficha com a Quod já consultada: o que falta, só a cota e com o cartório de SP.
    $completar = ['participacao_societaria', $nacional, ...$dividas, $credito];
    $pacotes['completar'] = $cotar($completar, $cobranca);
    $pacotes['completarCota'] = $cotar(array_values(array_diff($completar, [$nacional])), $cobranca);
    $pacotes['completarCartorio'] = $cotar([...$completar, 'pesquisa_previa_bens'], $cobranca);
    expect($pacotes['completarCota']['custo_total_reais'])->toEqual(0);

    // Preencher só a cota diária do banco de exemplos. As especiais continuam disponíveis.
    $cota = app(FranquiaCota::class);
    $restante = $cota->restante($usuario, 'consultas');
    $cota->reservar($usuario, 0, array_map(fn ($i) => [
        'fonte' => 'pge_sp_divida_ativa', 'alvo' => "exemplo-$i",
    ], range(1, $restante)));
    $catalogosPacote['esgotada'] = $catalogo();
    $pacotes['esgotada'] = $cotar($faltantes, $cobranca);
    expect($pacotes['esgotada']['custo_total_reais'])->toBeGreaterThan($pacotes['plano']['custo_total_reais']);

    return compact('pacotes', 'catalogosPacote', 'alvosEmpresa');
}

function vinculosDoEstudio(): array
{
    $cadastro = app(CadastroFonte::class)->normalizar([
        'razao_social' => 'Horizonte Serviços Ltda.', 'descricao_situacao_cadastral' => 'Ativa',
        'data_inicio_atividade' => '2018-03-27', 'capital_social' => '182000.00', 'municipio' => 'Campinas', 'uf' => 'SP',
        'qsa' => [
            ['nome_socio' => 'Marina Teles Andrade', 'cnpj_cpf_do_socio' => '***.982.247-**', 'qualificacao_socio' => 'Sócio-Administrador'],
            ['nome_socio' => 'Pedro Lima', 'cnpj_cpf_do_socio' => '12345678909', 'qualificacao_socio' => 'Sócio'],
        ],
    ]);
    $outra = ['razao_social' => 'PONTE PROJETOS LTDA', 'cnpj' => '11222333000181', 'situacao_cadastral' => 'Ativa',
        'socios' => [
            ['nome' => 'MARINA TELES ANDRADE', 'cpf_cnpj' => '***982247**'],
            ['nome' => 'Pedro Lima', 'cpf_cnpj' => '123.456.789-09'],
            ['nome' => 'Terceiro omitido', 'cpf_cnpj' => '11144477735'],
        ]];

    return $cadastro + [
        'participacao_societaria' => ['status' => 'Positiva', 'participacoes' => [
            ['cnpj' => '04252011000110', 'razao_social' => 'Vale Azul Ltda.', 'situacao_cadastral' => 'Ativa', 'socios' => [$outra['socios'][0]]],
            $outra,
            ['cnpj' => '00000000000191', 'razao_social' => 'Sol Norte Ltda.', 'situacao_cadastral' => 'Baixada', 'socios' => [$outra['socios'][1]]],
        ]],
        'vinculos_societarios' => ['status' => 'Positiva', 'relacionamentos' => [
            ['nivel' => 1, 'nome' => 'Pedro Lima', 'documento' => '12345678909'],
            ['nivel' => 2, 'nome' => 'PONTE PROJETOS LTDA', 'documento' => '11222333000181'],
        ]],
    ];
}

function creditoDoEstudio(): array
{
    $score = app(CreditoScorePfFonte::class)->normalizar(['resultados' => [
        'score' => ['valor' => '637', 'mensagem' => 'MEDIO'], 'credito' => ['NET-300-TOT-DEBITOS' => []],
    ]]);
    $renda = app(RendaPresumidaFonte::class)->normalizar(['resultados' => [
        'classe_economica' => 'B2', 'renda' => ['renda_presumida' => '7350'],
    ]]);

    return ['credito_score_pf' => $score['credito_score_pf'], 'renda_presumida' => $renda['renda_presumida']];
}

it('cruza os dois quadros do CNPJ sem expor os demais sócios nem cadastrar fichas', function () {
    $dados = vinculosDoEstudio();
    $dados['qsa'][0]['participacao'] = '35%';
    $lote = loteDoEstudio($this->admin, $dados, ['cadastro', 'participacao_societaria', 'vinculos_societarios'], cpf: '19131243000197');
    $this->getJson(ESTUDIO_LOTE."/consultas/lote/$lote->id")->assertOk()
        ->assertJsonPath('vinculos.tipo_pessoa', 'PJ')->assertJsonPath('vinculos.empresa.capital', 182000)
        ->assertJsonPath('vinculos.empresa.abertura', '27/03/2018')->assertJsonPath('vinculos.empresa.cidade', 'Campinas')
        ->assertJsonPath('vinculos.socios.0.documento', '***.982.247-**')->assertJsonPath('vinculos.socios.0.participacao', '35%')
        ->assertJsonPath('vinculos.socios.1.cargo', 'Sócio')->assertJsonPath('vinculos.socios.1.participacao', null)
        ->assertJsonPath('resumo.socios', 2)->assertJsonPath('resumo.empresas_vinculos', 3)->assertJsonPath('resumo.pistas', 1)
        ->assertJsonPath('vinculos.pistas.0.socios', ['Marina Teles Andrade', 'Pedro Lima'])
        ->assertJsonPath('vinculos.pistas.0.empresa', 'PONTE PROJETOS LTDA')->assertDontSee('Terceiro omitido');
    // Só as pessoas espelhadas dos cadastros (o alvo e a empresa do teste), nenhuma ficha de sócio.
    expect(DB::table('pessoas')->orderBy('documento')->pluck('documento')->all())->toBe(['00000000000191', '19131243000197']);
    $this->actingAs(User::factory()->create(['is_admin' => true]))
        ->getJson(ESTUDIO_LOTE."/consultas/lote/$lote->id")->assertNotFound();
});

it('não cria pista por máscara isolada, homônimo, sócio duplicado ou proximidade no grafo', function () {
    $dados = vinculosDoEstudio();
    $dados['participacao_societaria']['participacoes'][1]['socios'] = [
        ['nome' => 'Outra Pessoa', 'cpf_cnpj' => '***982247**'],
        ['nome' => 'Marina Teles Andrade', 'cpf_cnpj' => '***000111**'],
        ['nome' => 'Pedro Lima', 'cpf_cnpj' => '12345678909'],
        ['nome' => 'Pedro Lima', 'cpf_cnpj' => '12345678909'],
    ];
    $lote = loteDoEstudio($this->admin, $dados, ['cadastro', 'participacao_societaria', 'vinculos_societarios'], cpf: '19131243000197');
    $this->getJson(ESTUDIO_LOTE."/consultas/lote/$lote->id")->assertOk()
        ->assertJsonPath('vinculos.pistas', [])->assertJsonPath('resumo.pistas', 0)
        ->assertJsonCount(1, 'vinculos.empresas.0.socios');
});

it('não conta uma filial nem atribui cota a quem apenas administra outra empresa', function () {
    $dados = vinculosDoEstudio();
    $participacoes = &$dados['participacao_societaria']['participacoes'];
    $participacoes[] = ['cnpj' => '19131243000278'] + $participacoes[1];
    $participacoes[1]['socios'][1]['qualificacao'] = 'Diretor';
    $lote = loteDoEstudio($this->admin, $dados, ['cadastro', 'participacao_societaria', 'vinculos_societarios'], cpf: '19131243000197');
    $this->getJson(ESTUDIO_LOTE."/consultas/lote/$lote->id")->assertOk()
        ->assertJsonCount(3, 'vinculos.empresas')->assertJsonPath('vinculos.pistas', []);
});

it('separa os parentes da Base Privada das empresas da pessoa e de outros blocos', function () {
    $dados = [
        'investigativa_cpf' => ['status' => 'Positiva', 'parentes' => [['nome' => 'Ana Lima', 'cpf' => '***444777**', 'parentesco' => 'MAE']]],
        'obito_parentescos' => ['parentes' => [['nome' => 'Não incluir']]],
        'participacao_societaria' => ['participacoes' => [['cnpj' => '19131243000197', 'razao_social' => 'Horizonte Serviços Ltda.']]],
        'vinculos_societarios' => ['relacionamentos' => [['nivel' => 1, 'documento' => '11222333000181', 'nome' => 'PONTE PROJETOS LTDA']]],
    ];
    $lote = loteDoEstudio($this->admin, $dados, array_keys($dados));
    $this->getJson(ESTUDIO_LOTE."/consultas/lote/$lote->id")->assertOk()
        ->assertJsonPath('vinculos.tipo_pessoa', 'PF')->assertJsonPath('vinculos.empresa', null)
        ->assertJsonPath('resumo.empresas', 1)->assertJsonPath('resumo.empresas_vinculos', 2)
        ->assertJsonPath('resumo.parentes', 1)->assertJsonPath('vinculos.parentes.0.parentesco', 'Mãe')
        ->assertJsonPath('vinculos.parentes.0.documento', '***444777**')->assertJsonPath('vinculos.pistas', []);
});

it('lê o score até com negativa de débitos e conserva os campos da renda publicada', function () {
    $dados = creditoDoEstudio();
    $lote = loteDoEstudio($this->admin, $dados, array_keys($dados));
    $this->getJson(ESTUDIO_LOTE."/consultas/lote/$lote->id")->assertOk()
        ->assertJsonPath('credito.score.valor', 637)->assertJsonPath('credito.score.faixa', 'Médio')
        ->assertJsonPath('credito.score.escala', null)->assertJsonPath('credito.renda.faixa', 'R$ 7.350,00')
        ->assertJsonPath('credito.renda.classe', 'B2')->assertJsonPath('credito.cpf_situacao', null)
        ->assertJsonPath('credito.obito', null)->assertJsonPath('resumo.sem_resultados', []);
    $this->actingAs(User::factory()->create(['is_admin' => true]))
        ->getJson(ESTUDIO_LOTE."/consultas/lote/$lote->id")->assertNotFound();
});

function negativacoesDoEstudio(): array
{
    return app(CreditoScorePjFonte::class)->normalizar(['resultados' => [
        'score' => ['valor' => '138'],
        'registroCredito' => [
            'NET-300-TOT-DEBITOS' => ['NET-300-QUANT' => '4', 'NET-300-VALORN' => '63031,94'],
            'NET-146-TIT-PROT' => [[], [], []],
            'NET-301-RELACAO-DEB' => array_map(fn ($d) => array_combine(
                ['NET-301-INFORMANTE', 'NET-301-DT-DEBITO', 'NET-301-DT-DISP', 'NET-301-CIDADE', 'NET-301-UF', 'NET-301-VALORN'], $d,
            ), [
                ['BANCO EXEMPLO', '20251121', '20260117', 'SCPC SAO PAULO', 'SP', '884,40'],
                ['BANCO EXEMPLO', '20251113', '20261212', 'SCPC SAO PAULO', 'SP', '50207,46'],
                ['MG-PSA/FORNECEDOR MODELO LTDA', '20241031', '20260417', 'POUSO ALEGRE', 'MG', '10322,00'],
                ['MG-PSA/LOJA DE FERRAMENTAS', '20240401', '20250922', 'POUSO ALEGRE', 'MG', '1618,08'],
            ]),
        ],
    ]]);
}

it('entrega as negativações do bureau com credor, valor e datas', function () {
    $dados = negativacoesDoEstudio();
    $lote = loteDoEstudio($this->admin, $dados, array_keys($dados), cpf: '19131243000197');
    $url = ESTUDIO_LOTE."/consultas/lote/$lote->id";
    $this->getJson($url)->assertOk()->assertJsonPath('credito.score.valor', 138)
        ->assertJsonPath('credito.negativacoes.total', 4)->assertJsonPath('credito.negativacoes.valor', 63031.94)
        ->assertJsonPath('credito.destaque', 'R$ 63.031,94')->assertJsonPath('credito.apoio', '4 Negativações, Score 138')
        ->assertJsonPath('credito.negativacoes.protestos', 3)->assertJsonPath('credito.negativacoes.nada', false)
        ->assertJsonPath('credito.negativacoes.registros.0.valor', 50207.46)
        ->assertJsonPath('credito.negativacoes.registros.1.credor', 'FORNECEDOR MODELO LTDA')
        ->assertJsonPath('credito.negativacoes.registros.1.debito', '31/10/2024');

    // Sem score, a negativação continua e a fonte não vira "Nada Consta".
    unset($dados['credito_score_pj']['score']);
    $lote->resultados()->first()->update(['resultado_dados' => $dados]);
    $this->getJson($url)->assertOk()->assertJsonPath('credito.score', null)
        ->assertJsonPath('credito.negativacoes.total', 4)->assertJsonPath('resumo.sem_resultados', []);

    // Resposta que não fala de negativação não afirma nada.
    $lote->resultados()->first()->update(['resultado_dados' => ['credito_score_pj' => ['status' => 'INDETERMINADO', 'score' => 138]]]);
    $this->getJson($url)->assertOk()->assertJsonPath('credito.negativacoes', null)
        ->assertJsonPath('credito.destaque', 'Não Informado')->assertJsonPath('credito.apoio', 'Score 138');
});

it('mantém a Boa Vista no quadro e reúne as respostas mais recentes no lote e na ficha', function () {
    $doc = str_repeat('0', 14);
    $boaVista = ['status' => 'Positiva', 'score' => 512, 'nada_consta' => false, 'total_registros' => 1,
        'registros' => [['informante' => 'BANCO MODELO', 'data_debito' => '21/11/2025', 'valor' => 'R$ 884,40']]];
    $serasa = ['status' => 'Positiva', 'score' => 2, 'nada_consta' => false, 'total_registros' => 1,
        'registros' => [['informante' => 'BM', 'data_debito' => '21/11/2025', 'valor' => 'R$ 884,00']]];
    $dados = ['serasa' => $serasa, 'credito_score_pj' => $boaVista];
    $lote = loteDoEstudio($this->admin, $dados, array_keys($dados), cpf: $doc);
    $url = ESTUDIO_LOTE."/consultas/lote/$lote->id";

    $this->getJson($url)->assertOk()->assertJsonPath('credito.score.valor', 512)
        ->assertJsonPath('credito.negativacoes.fonte', 'credito_score_pj')
        ->assertJsonPath('credito_reunido.total', 884.4)
        ->assertJsonPath('credito_reunido.dividas.0.bases', ['boavista', 'serasa'])
        ->assertJsonPath('credito_reunido.bases.1.score.valor', 2);

    $registro = $lote->resultados()->firstOrFail();
    $pessoa = \App\Models\Pessoa::unguarded(fn () => \App\Models\Pessoa::firstOrCreate(
        ['user_id' => $this->admin->id, 'documento' => $doc], ['nome' => 'Alvo sintético'],
    ));
    $registro->forceFill(['pessoa_id' => $pessoa->id])->save();
    $loteAntigo = loteDoEstudio($this->admin, ['serasa' => array_replace($serasa, ['score' => 400])], ['serasa'], cpf: $doc);
    $loteAntigo->resultados()->firstOrFail()->forceFill(['pessoa_id' => $pessoa->id, 'consultado_em' => now()->subDay()])->save();
    $this->getJson(ESTUDIO_LOTE."/ficha/$pessoa->id")->assertOk()
        ->assertJsonPath('dados.credito_reunido.bases.1.score.valor', 2);

    $registro->update(['resultado_dados' => ['credito_score_pj' => $boaVista]]);
    $this->getJson($url)->assertOk()->assertJsonMissingPath('credito_reunido');
    $registro->update(['resultado_dados' => ['serasa' => $serasa]]);
    $this->getJson($url)->assertOk()->assertJsonPath('credito.score.valor', 2);
});

it('distingue o score zero real de ausência e usa a escala somente se fornecida', function () {
    $dados = ['credito_score_pj' => ['score' => 0, 'score_minimo' => 0, 'score_maximo' => 800]];
    $lote = loteDoEstudio($this->admin, $dados, array_keys($dados), cpf: '19131243000197');
    $this->getJson(ESTUDIO_LOTE."/consultas/lote/$lote->id")->assertOk()
        ->assertJsonPath('credito.score.valor', 0)->assertJsonPath('credito.score.escala.maximo', 800)
        ->assertJsonPath('credito.score.faixa', null)->assertJsonPath('credito.renda', null)
        ->assertJsonPath('resumo.sem_resultados', []);
});

it('só usa CPF e óbito das fontes próprias e não deduz vida de uma negativa', function () {
    $dados = creditoDoEstudio() + [
        'cadastro_pf' => ['situacao_cadastral' => 'REGULAR', 'falecido' => false],
        'obito' => ['status' => 'Negativa', 'consta_obito' => false],
    ];
    $lote = loteDoEstudio($this->admin, $dados, array_keys($dados));
    $this->getJson(ESTUDIO_LOTE."/consultas/lote/$lote->id")->assertOk()
        ->assertJsonPath('credito.cpf_situacao.situacao', 'REGULAR')
        ->assertJsonPath('credito.obito.consta', false)->assertJsonPath('credito.obito.situacao', null);
    unset($dados['obito']);
    $lote->resultados()->first()->update(['resultado_dados' => $dados]);
    $this->getJson(ESTUDIO_LOTE."/consultas/lote/$lote->id")->assertOk()->assertJsonPath('credito.obito', null);
});

it('não mistura score com renda ou sócios de outros alvos da mesma conta', function () {
    $dados = creditoDoEstudio();
    $lote = loteDoEstudio($this->admin, ['credito_score_pf' => $dados['credito_score_pf']], array_keys($dados));
    $lote->update(['total_participantes' => 2]);
    $lote->resultados()->create(['status' => ConsultaResultado::STATUS_SUCESSO, 'alvo_documento' => '12345678909',
        'resultado_dados' => ['renda_presumida' => $dados['renda_presumida']]]);
    $this->getJson(ESTUDIO_LOTE."/consultas/lote/$lote->id")->assertOk()
        ->assertJsonPath('credito.score', null)->assertJsonPath('credito.renda', null)
        ->assertJsonPath('vinculos.pistas', []);
});

it('informa as fontes vazias com data e ignora erros e respostas pendentes', function () {
    $dados = ['credito_score_pf' => ['status' => 'Negativa'], 'renda_presumida' => ['status' => 'Negativa'],
        'cadastro_pf' => ['situacao_cadastral' => 'REGULAR', 'status_consulta' => 'PENDENTE'],
        'obito' => ['consta_obito' => false], '_fontes_erro' => ['obito' => ['status' => 'retry']],
        '_fontes_meta' => ['renda_presumida' => ['em' => '2026-12-15T19:00:00Z']]];
    $lote = loteDoEstudio($this->admin, $dados, ['credito_score_pf', 'renda_presumida', 'cadastro_pf', 'obito']);
    $resposta = $this->getJson(ESTUDIO_LOTE."/consultas/lote/$lote->id")->assertOk()
        ->assertJsonPath('credito.score', null)->assertJsonPath('credito.renda', null)
        ->assertJsonPath('credito.cpf_situacao', null)->assertJsonPath('credito.obito', null)
        ->assertJsonCount(2, 'resumo.sem_resultados');
    expect(array_column($resposta->json('resumo.sem_resultados'), 'data', 'fonte')['renda_presumida'])->toBe('2026-12-15T19:00:00Z');
});

// As suítes de navegador reaproveitam as respostas HTTP daqui. Os pedidos não chegam ao executor.
// Para exportar, use scripts/agente/container env ESTUDIO_EXEMPLOS=1 ./vendor/bin/pest ... --filter=exemplos
it('gera exemplos para o navegador a partir dos controllers, sem executar consultas', function () {
    config([
        'consultas.sollos_ativo' => true, 'consultas.providers.sollos.token' => 'teste',
        'consultas.infosimples_ativo' => true, 'consultas.providers.infosimples.token' => 'teste',
        'telegram.ponte.ativa' => true, 'telegram.skynet.comandos.cpf' => true,
        'consultas.registradores.login' => 'teste@example.org', 'consultas.registradores.senha' => 'teste',
        'advocacia.fontes_publicas_liberadas' => [...config('advocacia.fontes_publicas_liberadas'),
            'protestos', 'pgfn_devedores', 'pge_sp_divida_ativa', 'cnd_federal', 'cndt', 'registradores_matricula'],
        'advocacia.fontes_pf_liberadas' => [...config('advocacia.fontes_pf_liberadas'),
            'cnd_federal', 'cndt', 'pgfn_devedores', 'pge_sp_divida_ativa'],
        'consultas.cndt_provider' => 'infosimples', 'consultas.pgfn_devedores_provider' => 'infosimples',
    ]);
    // A base local de sócios não está instalada no banco efêmero.
    \Illuminate\Support\Facades\Cache::put('rfb:socios:disponivel', true, 300);
    $this->admin->forceFill(['credits' => 150])->save();
    donoTeste($this->admin->id);
    $this->travelTo(now()->setDate(2026, 12, 21)->setTime(14, 30));
    $cpf = '52998224725';
    $novo = '11144477735';
    $base = ESTUDIO_LOTE;
    $amostras = [];
    $get = fn ($url) => $this->getJson($url)->assertOk()->json();
    $post = function ($url, $dados = []) {
        $resposta = $this->postJson($url, $dados);
        expect($resposta->isSuccessful())->toBeTrue($url.' '.($resposta->json('error') ?? $resposta->json('message')));

        return $resposta->json();
    };
    foreach (['PF', 'PJ'] as $tipo) {
        $amostras['catalogo'][$tipo] = $get("$base/consultas?modo=familias&tipo_pessoa=$tipo");
    }
    $amostras['vazia'] = $get("$base/lista?modo=seletor&q=$novo");
    foreach (['19131243000197' => 'Horizonte Serviços Ltda.', '12345678909' => 'Pedro Lima', $cpf => 'Marina Teles Andrade'] as $doc => $nome) {
        $id = $post("$base/pessoas", ['nome' => $nome, 'documento' => (string) $doc])['id'];
        $amostras['ficha'][$id] = $get("$base/ficha/$id");
        $amostras['perfil'][$id] = $post("$base/perfil/$id", ['somente_locais' => true]);
    }
    $amostras['lista'] = $get("$base/lista?modo=seletor");
    $amostras['casos'] = $get("$base/lista?modo=casos");
    $amostras['busca'] = $get("$base/lista?modo=seletor&q=Marina");
    $alvos = fn (string $doc, bool $previa = true, ?string $nome = null) => $post("$base/consultas/alvos", [
        'previa' => $previa, 'pessoas' => [['documento' => $doc, 'nome' => $nome]], 'finalidade' => $previa ? null : 'Cobrança de Dívida',
    ]);
    $amostras['previaNova'] = $alvos($novo);
    $amostras['confirmadaNova'] = $alvos($novo, false, 'Ana Lima');
    $amostras['resolver'] = $amostras['confirmadaNova']['encontrados'][0];
    $amostras['novo'] = ['id' => $amostras['resolver']['pessoa_id'], 'criada' => true];
    $quod = 'cadastro_quod';
    $registros = [
        ['tipo' => 'Endereço', 'contato' => 'Rua das Acácias, 174 - Cambuí - Campinas/SP - 13025-040', 'visto_em' => '18/12/2026'],
        ['tipo' => 'Endereço', 'contato' => 'Rua das Flores, 20 - Centro - Curitiba/PR - 80010-000', 'visto_em' => '14/09/2018'],
        ['tipo' => 'Endereço', 'contato' => 'Avenida das Palmeiras, 816 - Centro - Santos/SP - 11010-020', 'visto_em' => '22/03/2022'],
        ['tipo' => 'Endereço', 'contato' => 'Rua do Lago, 120 - Cambuí - Campinas/SP - 13025-060', 'visto_em' => '10/04/2025'],
        ['tipo' => 'Telefone', 'contato' => '(19) 98888-0123', 'visto_em' => '16/12/2026'],
        ['tipo' => 'Telefone', 'contato' => '(19) 3222-0147', 'visto_em' => '15/10/2025'],
        ['tipo' => 'Telefone', 'contato' => '(41) 97777-1234', 'visto_em' => '03/07/2018'],
        ['tipo' => 'Telefone', 'contato' => '(13) 3222-0112', 'visto_em' => '21/06/2021'],
    ];
    $positiva = fn ($lista) => ['status' => 'Positiva', 'total_registros' => count($lista), 'registros' => $lista];
    $negativa = ['status' => 'Negativa', 'nada_consta' => true, 'registros' => []];
    $cenario = function ($chave, $fontes, $dados, $parcial = [], $nacional = false, $status = 'concluido', $doc = '52998224725') use (&$amostras, $get, $base) {
        $lote = loteDoEstudio($this->admin, $parcial, $fontes, $nacional, 'processando', $doc);
        if ($chave === 'pacote') {
            $lote->update(['sensivel_finalidade' => 'Cobrança de Dívida']);
        }
        $url = "/app/consulta/lote/{$lote->id}/status";
        $detalhe = "$base/consultas/lote/{$lote->id}";
        $emCurso = $get($url);
        $andamento = $get($detalhe);
        $lote->resultados()->first()->update(['resultado_dados' => $dados]);
        $lote->update(['status' => $status]);
        $final = $get($url);
        $resultado = $get($detalhe);
        $pagina = route('app.consulta.lote.show', $lote->id, false);
        // A tela em que a consulta termina: as pessoas do lote e o detalhe da primeira.
        $porPessoa = $get("$detalhe/resultado");
        $pessoa = $get("$detalhe/pessoa/".$porPessoa['pessoas'][0]['chave']);
        $amostras['lotes'][$chave] = compact('emCurso', 'andamento', 'final', 'resultado', 'pagina', 'porPessoa', 'pessoa');

        return $lote;
    };
    $cenario('localizar', [$quod], [$quod => $positiva($registros)]);
    $amostras['sincronizar'] = $post("$base/sincronizar", ['apos' => 0]);
    $amostras['jaTem'] = $get("$base/ficha/$id");
    $amostras['comEndereco'] = $post("$base/perfil/$id", ['somente_locais' => true]);
    $amostras['catalogoFicha'] = $get("$base/catalogo/$id?familias=1");
    $amostras['alvos'] = $alvos($cpf);
    $amostras['confirmada'] = $alvos($cpf, false);
    $amostras['semAlvos'] = $alvos('12345678909');
    $cenario('zero', [$quod], [$quod => $negativa]);
    $cenario('novo', [$quod], [$quod => $negativa], doc: $novo);
    $cenario('falha', [$quod], ['_fontes_erro' => [$quod => ['status' => 'fatal']], '_fontes_meta' => [$quod => ['status' => 'fatal']]], status: 'erro');
    $cenario('semTotal', ['protestos'], ['protestos' => ['status' => 'SUCESSO']]);
    $cenario('semProtestos', ['protestos'], ['protestos' => ['status' => 'NAO_ENCONTRADO']]);
    $amostras['comProtestos'] = $get("$base/ficha/$id");
    $cenario('muitos', [$quod, 'investigativa_cpf'], [
        $quod => $positiva($registros), 'investigativa_cpf' => ['status' => 'Positiva',
            'enderecos' => array_map(fn ($i) => "Rua do Sol, $i - Centro - Santos/SP", range(1, 36)),
            'emails' => ['marina@example.org']],
    ]);
    $tribunais = ['tjsp_esaj_primeiro_grau', 'tjba_pje_segundo_grau', 'tjsc_eproc_primeiro_grau',
        'trf4_processos_primeiro_grau', 'tjba_pje_primeiro_grau', 'tjsp_esaj_segundo_grau'];
    $processos = array_map(fn ($n) => [
        'processo' => sprintf('8%06d-00.%d.8.26.0001', $n, 2026 - $n % 6),
        'classe' => $n % 2 ? 'Procedimento Comum Cível' : 'Execução de Título Extrajudicial',
        'assunto' => $n % 2 ? 'Contratos Bancários' : 'Compra e Venda',
        'vara' => '2ª Vara Cível', 'distribuicao' => '18/05/'.(2026 - $n % 6),
    ], range(1, 59));
    $parcial = [
        $tribunais[0] => $positiva(array_slice($processos, 0, 5)),
        $tribunais[1] => $positiva([['processo' => '8000001-00.2024.8.05.0001', 'classe' => 'Apelação Cível']]),
        $tribunais[2] => $negativa,
    ];
    $completo = [
        $tribunais[0] => $positiva($processos), $tribunais[3] => $negativa, $tribunais[4] => $negativa,
        '_fontes_erro' => [$tribunais[5] => ['status' => 'retry']],
        '_fontes_meta' => [$tribunais[5] => ['status' => 'retry']],
    ] + $parcial;
    $cenario('processos', $tribunais, $completo, $parcial, true);
    $cenario('avulsos', [$tribunais[0]], [$tribunais[0] => $parcial[$tribunais[0]]]);
    $cenario('inconclusivo', [$tribunais[1]], [$tribunais[1] => ['status' => 'INDETERMINADO']]);
    $cenario('soFalhas', [$tribunais[5]], array_intersect_key($completo, ['_fontes_erro' => 1, '_fontes_meta' => 1]), [], true);
    $cenario('zeroProcessos', $tribunais, array_fill_keys($tribunais, $negativa), [], true);
    $disponiveis = array_column($amostras['catalogo']['PF'], 'chave');
    foreach (array_intersect([$quod, 'busca_processual_nacional', 'protestos', $tribunais[0], 'participacao_societaria'], $disponiveis) as $chave) {
        $amostras['precos'][$chave] = $post('/app/consulta/nova/fontes/calcular-custo', [
            'fontes' => [$chave], 'quantidade' => 1, 'tipos_pessoa' => ['PF'],
            'dados_pf' => [['documento' => $novo, 'tipo_pessoa' => 'PF']],
            'finalidade_sensivel' => 'Cobrança de Dívida',
        ]);
    }
    expect($disponiveis)->toContain('protestos', 'cadastro_quod', 'cnd_federal', 'cndt', 'participacao_societaria', 'busca_processual_nacional')
        ->and($amostras['comEndereco']['rede']['nos'][0]['uf'])->toBe('SP')
        ->and($amostras['comEndereco']['rede']['nos'][0]['cidade'])->toBe('Campinas')
        ->and($amostras['comEndereco']['rede']['arestas'][0]['visto_em'])->toBe('18/12/2026')
        ->and($amostras['lotes']['muitos']['resultado']['resumo']['enderecos'])->toBe(40)
        ->and($amostras['lotes']['processos']['resultado']['resumo']['processos'])->toBe(60);
    $docs = certidoesDoEstudio();
    $debitos = dividasDoEstudio();
    $bens = bensDoEstudio();
    $bensPacote = $bens;
    // A pílula da lista de Casos recebe os protestos e a PGFN antes da CND.
    $parcialCaso = array_intersect_key($debitos, array_flip(['protestos', 'pgfn_devedores']));
    $resultadoCaso = $parcialCaso + ['cnd_federal' => $docs['cnd_federal']];
    $cenario('casos', array_keys($resultadoCaso), $resultadoCaso, $parcialCaso, doc: '12345678909');

    // Só a origem externa de emolumentos é simulada. O catálogo, os selects,
    // a prévia e a cotação da conta passam pelos mesmos controllers do Escolher.
    config(['consulta_alvo.publico' => true]);
    $this->mock(CotacaoRiDigital::class)
        ->shouldReceive('municipios')->andReturnUsing(fn ($uf) => [$uf === 'SP' ? 'CAMPINAS' : 'Curitiba'])
        ->shouldReceive('cartorios', 'cartoriosEmCache')->andReturnUsing(fn ($uf) => $uf === 'SP'
            ? [['numero' => 1, 'rotulo' => '1º RI de Campinas'], ['numero' => 2, 'rotulo' => '2º RI de Campinas']]
            : [['numero' => 1, 'rotulo' => '1º RI de Curitiba']])
        ->shouldReceive('emolumento')->andReturnUsing(fn ($uf) => $uf === 'SP' ? 23.08 : 31.75)
        ->shouldReceive('jaCotado')->andReturn(true)
        ->shouldReceive('prazoTexto')->andReturnNull();
    $amostras['atalhos'] = $get("$base/consultas?modo=atalhos");
    $fonte = 'registradores_matricula';
    $url = '/app/consulta/nova/fontes/';
    foreach ($bens['pesquisa_previa_bens']['imoveis'] as $i) {
        $uf = $i['uf'];
        $municipio = $uf === 'SP' ? 'CAMPINAS' : 'Curitiba';
        $cartorio = $uf === 'SP' ? '2' : '1';
        $busca = http_build_query(compact('fonte', 'uf'));
        $amostras['onr'][$uf]['municipios'] = $get($url."municipios-cartorio?$busca");
        $busca .= "&municipio=$municipio";
        $amostras['onr'][$uf]['cartorios'] = $get($url."cartorios-cartorio?$busca");
        $amostras['onr'][$uf]['preco'] = $get($url."preco-cartorio?$busca&cartorio=$cartorio");
        $amostras['onr'][$uf]['cotacao'] = $post('/app/consultas/alvos/cotar', [
            'fonte' => $fonte, 'alvo_ref' => $amostras['atalhos']['referencia'], 'finalidade_sensivel' => 'Análise de Risco',
            'dados' => ['imovel_uf' => $uf, 'imovel_municipio' => $municipio, 'imovel_cartorio' => $cartorio, 'imovel_matricula' => $i['matricula']],
        ]);
        expect($amostras['onr'][$uf]['cotacao'])->toHaveKey('cotacao_token');
    }

    $cnpj = '19131243000197';
    $societarias = ['cadastro', 'participacao_societaria', 'vinculos_societarios'];
    $rede = vinculosDoEstudio();
    $qsa = array_diff_key($rede, array_flip(['participacao_societaria', 'vinculos_societarios']));
    $cenario('vinculos', $societarias, $rede, $qsa, doc: $cnpj);
    $privadas = ['participacao_societaria', 'investigativa_cpf'];
    $cenario('vinculosVazio', $privadas, array_fill_keys($privadas, $negativa));
    $rede['qsa'] = array_map(fn ($i) => [
        'nome' => "Sócio $i com Nome e Sobrenomes Longos para a Gaveta", 'cpf_cnpj' => sprintf('***%06d**', $i),
        'qualificacao' => 'Sócio-Administrador', 'participacao' => '5%',
    ], range(1, 15));
    unset($rede['vinculos_societarios']);
    $rede['participacao_societaria']['participacoes'] = array_map(fn ($i) => [
        'razao_social' => "Empresa $i de Transportes e Serviços de Consultoria Internacional Ltda.",
        'cnpj' => \App\Support\Cnpj::daRaiz(sprintf('%08d', $i)), 'situacao_cadastral' => 'Ativa',
        'socios' => [$rede['qsa'][$i % 15]],
    ], range(1, 25));
    $cenario('vinculosMuitos', ['cadastro', 'participacao_societaria'], $rede, doc: $cnpj);
    $cenario('vinculosCpf', $privadas, [
        'participacao_societaria' => $bens['participacao_societaria'],
        'investigativa_cpf' => ['status' => 'Positiva', 'parentes' => array_map(fn ($i) => [
            'nome' => "Parente $i da Família Andrade", 'cpf' => sprintf('***%06d**', $i), 'parentesco' => 'IRMA(O)',
        ], range(1, 10))],
    ]);
    $credito = creditoDoEstudio();
    $situacao = ['cadastro_pf' => ['situacao_cadastral' => 'REGULAR']];
    $obito = ['obito' => ['status' => 'Negativa', 'consta_obito' => false, 'situacao_origem' => 'Viva']];
    $cenario('credito', array_keys($credito + $situacao + $obito), $credito + $situacao + $obito, $situacao);
    $cenario('creditoSemRegistro', array_keys($credito + $situacao + $obito), $credito + $situacao + [
        'obito' => ['status' => 'Negativa', 'consta_obito' => false],
    ]);
    $cenario('creditoVazio', array_keys($credito), array_fill_keys(array_keys($credito), $negativa));
    $cenario('creditoNegativado', ['credito_score_pj'], negativacoesDoEstudio(), doc: '19131243000197');
    $cenario('creditoSoScore', ['credito_score_pf'], ['credito_score_pf' => $credito['credito_score_pf']]);
    $cenario('creditoSemRenda', array_keys($credito), ['renda_presumida' => $negativa] + $credito);
    $cenario('creditoSoRenda', array_keys($credito), ['credito_score_pf' => $negativa] + $credito);
    $credito['credito_score_pf'] += ['score_minimo' => 0, 'score_maximo' => 900];
    $cenario('creditoEscala', array_keys($credito + $situacao), $credito + $situacao, ['credito_score_pf' => $credito['credito_score_pf']]);
    $cenario('creditoClasse', array_keys($credito + $situacao), $credito + $situacao, ['renda_presumida' => $credito['renda_presumida']]);
    foreach (['12345678909' => 'Pedro Lima', '11222333000181' => 'PONTE PROJETOS LTDA'] as $doc => $nome) {
        $pessoa = $post("$base/pessoas", ['documento' => (string) $doc, 'nome' => $nome]);
        $amostras['vinculadas'][$doc] = $pessoa;
        $amostras['ficha'][$pessoa['id']] = $get("$base/ficha/{$pessoa['id']}");
    }

    foreach (['certidoes' => $docs, 'dividas' => $debitos, 'bens' => $bens] as $familia => $dados) {
        $fontes = array_keys($dados);
        $cenario($familia, $fontes, $dados, array_slice($dados, $familia === 'certidoes' ? 1 : 0, 1));
        $cenario($familia.'Vazio', $fontes, array_fill_keys($fontes, $familia === 'certidoes' ? ['status' => 'NAO_ENCONTRADO'] : $negativa));
    }
    $docs += array_fill_keys(['cnd_estadual', 'cnd_municipal', 'certidao_stj', 'certidao_tjms', 'certidao_tjms_criminal',
        'certidao_tjrs_civel', 'certidao_tjrs_falencia', 'certidao_tjsp_criminal', 'certidao_tjsp_inventarios'], ['status' => 'Negativa']);
    $docs['certidao_stj'] = ['status' => 'INDETERMINADO'];
    $cenario('certidoesMuitos', array_keys($docs), $docs);
    $debitos['protestos']['registros'] = array_merge(...array_fill(0, 7, $debitos['protestos']['registros']));
    unset($debitos['protestos']['registros'][0]['valor_protestado']);
    $cenario('dividasMuitos', array_keys($debitos), $debitos);
    $manutencao = config('advocacia.fontes_em_manutencao');
    config(['advocacia.fontes_em_manutencao' => array_diff($manutencao, ['historico_veicular'])]);
    $comVeiculos = $bens + ['historico_veicular' => $positiva([['placa' => 'ABC1D23', 'marca_modelo' => 'Modelo']])];
    $cenario('bensVeiculos', array_keys($comVeiculos), $comVeiculos, ['participacao_societaria' => $bens['participacao_societaria']]);
    config(['advocacia.fontes_em_manutencao' => $manutencao]);
    $bens['pesquisa_previa_bens']['imoveis'] = array_map(fn ($i) => ['matricula' => (string) (25000 + $i)]
        + $bens['pesquisa_previa_bens']['imoveis'][$i % 2], range(1, 20));
    $cenario('bensMuitos', array_keys($bens), $bens);

    // O status e o detalhe da gaveta saem do mesmo lote antes e depois do reteste.
    $amostras['estados']['processos'] = filaDoEstudio($this->admin, $get, [
        $tribunais[0] => $positiva(array_slice($processos, 0, 2)), $tribunais[5] => $negativa,
        $tribunais[1] => $parcial[$tribunais[1]],
    ]);
    $amostras['estados']['certidoes'] = filaDoEstudio($this->admin, $get, certidoesDoEstudio());

    // O presenter calcula a previsão da certidão. A visualização da matrícula
    // não publica prazo. Em ambos os casos o lote já pode ter fechado.
    foreach (['registradores_certidao', 'registradores_matricula'] as $chave) {
        $dados = [$chave => ['status_consulta' => 'EM_EMISSAO', 'consultado_em' => now()->toIso8601String()]];
        $lote = loteDoEstudio($this->admin, $dados, [$chave]);
        $pagina = route('app.consulta.lote.show', $lote->id, false);
        $emCurso = $get("$pagina/status");
        $espera = $get("$pagina/status?espera_documentos=1");
        $lote->resultados()->firstOrFail()->update(['resultado_dados' => [$chave => ['status_consulta' => 'SUCESSO']]]);
        $final = $get("$pagina/status");
        expect($emCurso['rede']['alvos'][0]['fontes'][0]['estado'])->toBe('em_emissao')
            ->and($espera['espera_documentos']['itens'][0]['previsao_iso'] !== null)->toBe($chave === 'registradores_certidao');
        $amostras['estados'][$chave] = compact('pagina', 'emCurso', 'espera', 'final');
    }

    // Resultado vazio do catálogo. O comprovante está no disco de teste e o
    // vínculo da pessoa com o caso vem das mesmas leituras do Estúdio.
    Storage::fake('local');
    $arquivo = "comprovantes/{$this->admin->id}/nada-consta.pdf";
    Storage::disk('local')->put($arquivo, '%PDF-1.4 teste');
    $titular = $amostras['busca']['pessoas'][0]['id'];
    $chaves = [$tribunais[0], $tribunais[5]];
    $dados = array_fill_keys($chaves, $negativa);
    $lote = loteDoEstudio($this->admin, $dados, $chaves);
    $pagina = route('app.consulta.lote.show', $lote->id, false);
    $semArquivo = $get("$pagina/status");
    $dados[$tribunais[0]]['comprovante_arquivo'] = $arquivo;
    $resultado = $lote->resultados()->firstOrFail();
    $resultado->update(['resultado_dados' => $dados]);
    $final = $get("$pagina/status");
    $download = route('app.consulta.comprovante', ['resultado' => $resultado->id, 'fonte' => $tribunais[0]], false);
    $this->get($download)->assertDownload();
    $semCaso = $get("$base/ficha/$titular");
    $caso = $post("$base/novo", ['nome' => 'Revisão de Contrato', 'documento' => $cpf, 'finalidade' => 'Análise de Risco']);
    $destino = "$base/caso/{$caso['id']}";
    $this->putJson($destino, ['layout' => ['nota' => 'Verificar contrato.'], 'revisao' => $caso['revisao']])->assertOk();
    $comCaso = $get("$base/ficha/$titular");
    $caso = $post($destino);
    $salvo = $this->putJson($destino, ['layout' => ['nota' => 'Anotação de teste'], 'revisao' => $caso['revisao']])->assertOk()->json();
    $amostras['estados']['vazio'] = compact('pagina', 'semArquivo', 'final', 'download', 'semCaso', 'comCaso', 'caso', 'salvo');

    // A barra usa a porcentagem salva pelo executor, inclusive quando a
    // rede ainda não tem uma resposta da fonte.
    $lote = loteDoEstudio($this->admin, [], [$quod], status: 'processando', cpf: '12345678909');
    $row = $lote->resultados()->firstOrFail();
    $row->participante->update(['razao_social' => 'Pedro Lima']);
    $pagina = route('app.consulta.lote.show', $lote->id, false);
    $cache = "progresso:{$lote->user_id}:{$lote->tab_id}";
    \Illuminate\Support\Facades\Cache::put($cache, ['status' => 'processando', 'progresso' => 60], 600);
    $emCurso = $get("$pagina/status");
    $row->update(['resultado_dados' => [$quod => $positiva($registros)]]);
    $lote->update(['status' => 'concluido']);
    $final = $get("$pagina/status");
    $resultado = $get("$base/consultas/lote/{$lote->id}");
    expect($emCurso['progresso'])->toBe(60)->and($final['progresso'])->toBe(100);
    $amostras['estados']['progresso'] = compact('pagina', 'emCurso', 'final', 'resultado');

    $amostras += pacotesDoEstudio($this->admin, $amostras['alvos']['encontrados'][0], $get, $post);
    $amostras['confirmadaEmpresa'] = $alvos('19131243000197', false);
    $dividasPacote = dividasDoEstudio();
    $dividasPacote['protestos']['registros'][0]['valor_protestado'] = 8300;
    $dividasPacote['protestos']['registros'][1]['valor_protestado'] = 4180;
    $dividasPacote['pge_sp_divida_ativa'] = $negativa;
    $pacote = $bensPacote + $dividasPacote + [
        'credito_score_pf' => ['status' => 'Negativa', 'total_registros' => 0, 'score' => 612, 'score_faixa' => 'Médio'],
    ];
    $cenario('pacote', array_keys($pacote), $pacote, $bensPacote + ['protestos' => $dividasPacote['protestos']]);
    expect($amostras['lotes']['pacote']['resultado']['credito']['score']['valor'])->toBe(612);

    $amostras['imoveis']['matricula'] = amostrasMatricula($this->admin, $get, $cenario);
    $amostras['imoveis']['rural'] = amostrasRurais($this->admin, $amostras['alvos']['encontrados'][0],
        $amostras['busca']['pessoas'][0]['id'], $get, $post, $cenario);
    if (getenv('ESTUDIO_EXEMPLOS')) {
        fwrite(STDOUT, "\nESTUDIO_JSON ".json_encode($amostras, JSON_THROW_ON_ERROR)."\n");
    }
});

it('usa somente geometrias do CAR e não deduz a ausência de sobreposição de dados incompletos', function () {
    $anel = [[-47, -23], [-46, -23], [-46, -22], [-47, -23]];
    $geo = ['type' => 'MultiPolygon', 'coordinates' => [[$anel], [$anel]]];
    $dados = [
        'car_imovel' => ['status_consulta' => 'SUCESSO', 'geometria' => $geo + ['privado' => 'ignorar']],
        'car_demonstrativo' => ['dados' => ['sobreposicao_outros_imoveis' => 0]],
    ];
    $lote = loteDoEstudio($this->admin, $dados, array_keys($dados));
    $url = ESTUDIO_LOTE."/consultas/lote/{$lote->id}";
    $this->getJson($url)->assertOk()->assertJsonPath('rural.imoveis.0.geometria', $geo)
        ->assertJsonPath('rural.imoveis.0.sem_sobreposicao', false)
        ->assertJsonPath('rural.imoveis.0.titulares', []);
    $dados['car_imovel']['geometria']['coordinates'][0][0][1] = ['texto', 5];
    $dados['car_demonstrativo']['dados'] += [
        'sobreposicao_unidade_conservacao' => 0, 'sobreposicao_assentamento' => 0, 'sobreposicao_terra_indigena' => 0.01,
    ];
    $lote->resultados()->first()->update(['resultado_dados' => $dados]);
    $this->getJson($url)->assertJsonPath('rural.imoveis.0.geometria', null)
        ->assertJsonPath('rural.imoveis.0.sem_sobreposicao', false);
});

it('não atribui titular ou sobreposições a outro imóvel da mesma ficha', function () {
    $dados = [
        'car_imovel' => ['identificadores' => ['car' => 'SP-123']],
        'car_demonstrativo' => ['identificadores' => ['car' => 'SP-456']],
        'sncr_ccir' => ['identificadores' => ['codigo_imovel' => '123.456.789012-3']],
        'cafir_imovel' => ['identificadores' => ['codigo_imovel_rural' => '1234567890123']],
    ];
    $lote = loteDoEstudio($this->admin, $dados, array_keys($dados));
    $url = ESTUDIO_LOTE."/consultas/lote/{$lote->id}";
    $this->getJson($url)->assertOk()->assertJsonMissingPath('rural');
    $dados['car_demonstrativo']['identificadores']['car'] = 'sp123';
    $lote->resultados()->first()->update(['resultado_dados' => $dados]);
    $this->getJson($url)->assertOk()->assertJsonCount(1, 'rural.imoveis');
    $dados['cafir_imovel']['identificadores']['codigo_imovel_rural'] = '1234567890124';
    $lote->resultados()->first()->update(['resultado_dados' => $dados]);
    $this->getJson($url)->assertOk()->assertJsonMissingPath('rural');
});

function amostrasRurais(User $usuario, array $alvo, int $id, Closure $get, Closure $post, Closure $cenario): array
{
    // Só esta ficha precisa das permissões rurais. O login do Gov.br também
    // habilita outros órgãos e alteraria os catálogos dos demais cenários.
    $fontesRurais = ['sigef_parcelas', 'sigef_detalhes_parcela', 'car_imovel', 'car_demonstrativo', 'sncr_ccir', 'cafir_imovel'];
    config([
        'consultas.govbr.login_cpf' => '52998224725', 'consultas.govbr.login_senha' => 'teste',
        'advocacia.fontes_publicas_liberadas' => [...config('advocacia.fontes_publicas_liberadas'), ...$fontesRurais],
        'advocacia.fontes_pf_liberadas' => [...config('advocacia.fontes_pf_liberadas'), 'sncr_ccir'],
    ]);
    $catalogo = $get(ESTUDIO_LOTE."/catalogo/$id?familias=1");
    expect(array_column($catalogo, 'chave'))->toContain(...$fontesRurais);

    // Formatos dos seis normalizadores. Nenhum pedido vai ao executor.
    $normalizar = fn ($fonte, $entrada) => [
        $fonte->chave() => $fonte->normalizar(['code' => 200, 'data' => [$entrada]])[$fonte->chave()],
    ];
    $numero = 'SP-3523404-00000000000000000000000000000001';
    $coordenadas = [[-46.82, -22.95], [-46.814, -22.948], [-46.807, -22.949], [-46.801, -22.948],
        [-46.797, -22.952], [-46.799, -22.957], [-46.806, -22.959], [-46.813, -22.958],
        [-46.818, -22.959], [-46.821, -22.956], [-46.82, -22.95]];
    $car = $normalizar(new CarImovelFonte, [
        'car' => $numero, 'municipio' => 'Itatiba', 'uf' => 'SP', 'area' => 24.3, 'status' => 'Ativo',
        'geometria' => ['type' => 'Polygon', 'coordinates' => [$coordenadas]],
    ]);
    $demo = $normalizar(new CarDemonstrativoFonte, [
        'car' => $numero, 'situacao' => 'Ativo', 'imovel' => ['area' => 24.3],
        'sobreposicoes' => ['outros_imoveis' => 0, 'terra_indigena' => 0, 'unidade_conservacao' => 0, 'assentamento' => 0],
    ]);
    $codigo = '123.456.789012-3';
    $ccir = $normalizar(new SncrCcirFonte, [
        'dados_imovel_rural' => ['denominacao_imovel' => 'Sítio Boa Vista', 'codigo_imovel' => $codigo, 'area_total' => '24,3000',
            'municipio_sede' => 'Itatiba', 'uf' => 'SP'],
        'dados_titulares' => [['nome' => 'Marina Teles Andrade', 'cpf_cnpj' => '52998224725']],
        'dados_controle' => ['numero_ccir' => '00000123'], 'situacao_ccir' => 'Emitido', 'situacao_pagamento' => 'Quitado',
    ]);
    $cafir = $normalizar(new CafirImovelFonte, [
        'nome_imovel' => 'Sítio Boa Vista', 'area' => 24.3, 'codigo_imovel_rural' => $codigo,
        'endereco_municipio' => 'Itatiba', 'endereco_uf' => 'SP', 'situacao_cadastral' => 'Ativo',
        'titular' => ['nome' => 'Marina Teles Andrade', 'cpf_cnpj' => '52998224725'],
    ]);
    $uuid = '12345678-0000-0000-0000-000000000001';
    $linhas = [
        ['nome' => 'Sítio Boa Vista', 'area_ha' => 24.3, 'detentor' => ['nome' => 'Marina Teles Andrade', 'cpf_cnpj' => '52998224725'], 'codigo_parcela' => $uuid, 'pagina' => 1],
        ['nome' => 'Fazenda do Lago', 'area_ha' => 78.5, 'detentor' => 'Marina Teles Andrade',
            'codigo_parcela' => '12345678-0000-0000-0000-000000000002', 'pagina' => 1],
    ];
    $sigef = $normalizar(new SigefParcelasFonte, ['parcelas' => [$linhas[0]], 'resultados' => 1]);
    $parcelas = $normalizar(new SigefParcelasFonte, ['parcelas' => $linhas, 'resultados' => 2]);
    $detalhe = $normalizar(new SigefDetalhesParcelaFonte, [
        'informacoes_parcela' => ['codigo' => $uuid, 'denominacao' => 'Sítio Boa Vista', 'situacao' => 'Certificada', 'area' => '24,3 ha'],
        'identificacao_detentor' => [['nome' => 'Marina Teles Andrade', 'cpf_cnpj' => '52998224725']],
        'registro' => ['municipio_uf' => 'Itatiba/SP', 'situacao' => 'Não confirmado'],
        'vertices' => $coordenadas,
    ]);
    foreach (compact('car', 'demo', 'cafir', 'ccir', 'sigef', 'parcelas', 'detalhe') as $chave => $bloco) {
        $cenario($chave, array_keys($bloco), $bloco);
    }
    $junto = $car + $demo + $ccir;
    $cenario('rural', array_keys($junto), $junto, $car);
    $fila = filaDoEstudio($usuario, $get, $junto);
    $alvo = array_intersect_key($alvo, array_flip(['tipo', 'id', 'documento', 'tipo_pessoa']));
    $entrada = ['car' => $numero, 'codigo_imovel' => $codigo, 'uf_sede' => 'SP', 'municipio_sede' => 'Itatiba',
        'cib' => '12345678', 'parcela_codigo' => $uuid];
    $cotacoes = $previas = [];
    foreach ([$car, $demo, $cafir, $ccir, $sigef, $detalhe, $car + $demo, $junto] as $dados) {
        $fontes = array_keys($dados);
        if (count($fontes) === 1) {
            $preview = $dados === $detalhe ? ['parcela_codigo' => $uuid] : [];
            $previas[$fontes[0]] = $post('/app/consulta/nova/fontes/calcular-custo', [
                'fontes' => $fontes, 'quantidade' => 1, 'tipos_pessoa' => ['PF'], 'dados_pf' => [$alvo + $preview],
            ]);
        }
        $cotacoes[implode(',', $fontes)] = $post('/app/consulta/nova/fontes/calcular-custo', [
            'fontes' => $fontes, 'quantidade' => 1, 'tipos_pessoa' => ['PF'],
            'dados_pf' => [$alvo + $entrada], 'finalidade_sensivel' => 'Análise de Risco',
        ]);
    }

    loteDoEstudio($usuario, ['investigativa_cpf' => ['status' => 'Positiva', 'nome' => 'Marina Teles Andrade', 'sexo' => 'Feminino']], ['investigativa_cpf']);
    $ficha = $get(ESTUDIO_LOTE."/ficha/$id");

    expect($fila['resultado']['rural']['imoveis'][0]['sem_sobreposicao'])->toBeTrue()
        ->and(json_encode($fila['resultado']['rural']))->not->toContain('52998224725');

    return compact('fila', 'cotacoes', 'previas', 'entrada', 'ficha', 'catalogo');
}

function filaDoEstudio(User $user, Closure $get, array $dados): array
{
    $fonte = array_key_last($dados);
    $lote = loteDoEstudio($user, array_slice($dados, 0, -1), array_keys($dados), status: 'processando');
    $row = $lote->resultados()->firstOrFail();
    $row->update(['alvo_tipo' => 'participante']);
    $pendencia = ConsultaPendencia::create([
        'user_id' => $user->id, 'referencia_id' => $lote->id, 'fonte' => $fonte,
        'alvo_tipo' => 'participante', 'alvo_id' => $row->participante_id, 'proximo_reteste_em' => now()->addMinutes(5),
    ]);
    $pagina = route('app.consulta.lote.show', $lote->id, false);
    $emCurso = $get("$pagina/status");
    $lote->update(['status' => 'concluido']);
    $parcial = $get("$pagina/status");
    $andamento = $get(ESTUDIO_LOTE."/consultas/lote/{$lote->id}");
    $row->update(['resultado_dados' => $dados]);
    $pendencia->update(['status' => ConsultaPendencia::STATUS_ENTREGUE]);
    $final = $get("$pagina/status");
    $resultado = $get(ESTUDIO_LOTE."/consultas/lote/{$lote->id}");

    expect($parcial['rede']['alvos'][0]['fontes'][2]['estado'])->toBe('aguardando_retorno')
        ->and($final['rede']['alvos'][0]['fontes'][2]['estado'])->toBe('recebida');

    return compact('pagina', 'emCurso', 'parcial', 'andamento', 'final', 'resultado');
}

it('mostra o CADIN nas dívidas, limpo ou com registro, sem somar de novo a dívida ativa', function () {
    $limpo = ['status' => 'Negativa', 'nada_consta' => true, 'total_registros' => 0, 'valor_total' => 'R$ 0,00', 'registros' => []];
    $consta = ['status' => 'Positiva', 'nada_consta' => false, 'total_registros' => 1, 'valor_total' => 'R$ 500,00',
        'registros' => [['origem' => 'Dívida ativa da União (PGFN)', 'valor' => 'R$ 500,00', 'inscricao' => '001']]];
    $pgfnLimpa = ['status' => 'Negativa', 'nada_consta' => true, 'registros' => []];
    $pgfnConsta = ['status' => 'Positiva', 'registros' => [['total' => 500, 'debitos' => [['inscricao' => '001', 'valor_divida' => 500]]]]];
    $ler = function (array $dados) {
        $lote = loteDoEstudio($this->admin, $dados, array_keys($dados));

        return $this->getJson(ESTUDIO_LOTE."/consultas/lote/$lote->id")->assertOk();
    };

    $ler(['pgfn_devedores' => $pgfnLimpa, 'cadin_nacional' => $limpo])
        ->assertJsonCount(2, 'dividas')->assertJsonPath('dividas.0.fonte', 'cadin_nacional')->assertJsonPath('dividas.0.nada', true);
    $ler(['pgfn_devedores' => $pgfnLimpa, 'cadin_nacional' => $consta])
        ->assertJsonPath('dividas.0.credor', 'Dívida ativa da União (PGFN)')->assertJsonPath('resumo.total_aberto', 500);
    $ler(['pgfn_devedores' => $pgfnConsta, 'cadin_nacional' => $consta])
        ->assertJsonPath('resumo.dividas', 2)->assertJsonPath('resumo.total_aberto', 500);
    $ler(['pref_sp_cadin' => ['status' => 'Positiva', 'registros' => [['orgao_responsavel' => 'Secretaria da Fazenda', 'pendencias' => 2, 'local_para_regularizacao' => 'Rua Exemplo, 1']]]])
        ->assertJsonPath('dividas.0.credor', 'Secretaria da Fazenda')
        ->assertJsonPath('dividas.0.pendencias', 2)->assertJsonPath('dividas.0.regularizar', 'Rua Exemplo, 1')->assertJsonPath('resumo.total_aberto', null);
    $ler(['sefaz_mg_cadin' => ['status' => 'Positiva', 'consta_pendencia' => true, 'registros' => []]])
        ->assertJsonPath('resumo.dividas', 1)->assertJsonPath('dividas.0.credor', null);
});
