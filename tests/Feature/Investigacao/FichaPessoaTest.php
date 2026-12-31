<?php

use App\Models\BemEncontrado;
use App\Models\Cliente;
use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\Investigacao;
use App\Models\User;
use App\Services\Investigacao\FichaPessoa;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    Http::preventStrayRequests();
    Storage::fake('local');
    $this->user = User::factory()->create(['is_admin' => true]);
    $this->cliente = Cliente::create(['user_id' => $this->user->id, 'tipo_pessoa' => 'PF',
        'documento' => '52998224725', 'nome' => 'Pessoa Teste']);
});

function respostaFichaPessoa(User $user, ?Cliente $cliente, string $chave, array $bloco, string $quando, string $status = 'sucesso'): ConsultaResultado
{
    $lote = ConsultaLote::create(['user_id' => $user->id, 'status' => 'concluido',
        'total_participantes' => 1, 'fontes_selecionadas' => [$chave], 'creditos_cobrados' => 0]);

    return ConsultaResultado::create(['consulta_lote_id' => $lote->id, 'cliente_id' => $cliente?->id,
        'alvo_documento' => $cliente?->documento ?? '52998224725', 'status' => $status,
        'consultado_em' => $quando, 'resultado_dados' => $bloco === [] ? [] : [$chave => $bloco,
            '_fontes_meta' => [$chave => ['em' => $quando, 'status' => $status]]]]);
}

it('preserva o caso 81 com situação exclusiva da Receita, datas, identidade, estimativa e comprovantes', function () {
    $this->travelTo(now()->setDate(2026, 10, 11));
    $path = 'comprovantes/'.$this->user->id.'/teste.pdf';
    Storage::disk('local')->put($path, '%PDF-teste');
    respostaFichaPessoa($this->user, $this->cliente, 'investigativa_cpf', [
        'nome' => 'Pessoa Teste', 'status' => 'Positiva', 'status_receita' => 'SUSPENSA', 'nascimento' => '03/01/1952',
        'mae' => 'Mãe Teste', 'nacionalidade' => 'BRASILEIRA', 'parentes' => [['nome' => 'Mãe Teste', 'cpf' => null]],
    ], '2026-10-11T20:12:15+00:00');
    $oficial = respostaFichaPessoa($this->user, $this->cliente, 'cadastro_pf', [
        'cpf' => '52998224725',
        'nome' => 'Pessoa Teste', 'situacao_cadastral' => 'CANCELADA', 'data_nascimento' => '03/01/1952',
        'falecido' => false, 'comprovante_arquivo' => $path,
    ], '2026-10-11T20:13:11+00:00');
    respostaFichaPessoa($this->user, $this->cliente, 'renda_presumida', ['status' => 'Positiva',
        'renda_presumida' => 'R$ 2.784,00', 'classe_economica' => 'D', 'fonte_renda' => 'AUTÔNOMO'], '2026-10-11T20:15:45+00:00');

    $ficha = app(FichaPessoa::class)->paraDocumento($this->user->id, $this->cliente->documento);
    expect($ficha['documento'])->toBe('529.982.247-25')
        ->and($ficha['cpf']['situacao'])->toBe('Cancelado')
        ->and($ficha['cpf']['resultado_rotulo'])->toBe('CPF cancelado')
        ->and($ficha['cpf_investigativo']['resultado_rotulo'])->toBeNull()
        ->and($ficha['identidade'][1]['resultado_rotulo'])->toBeNull()
        ->and($ficha['renda']['resultado_rotulo'])->toBe('Renda presumida: R$ 2.784,00')
        ->and($ficha['cpf_investigativo'])->not->toHaveKey('situacao')
        ->and($ficha['cpf']['cpf_consultado'])->toBe('529.982.247-25')
        ->and($ficha['cpf']['cpf_retornado'])->toBe('529.982.247-25')
        ->and($ficha['cpf_investigativo']['cpf_retornado'])->toBeNull()
        ->and($ficha['cpf']['situacao_publicada'])->toBe('CANCELADA')
        ->and($ficha['cpf_investigativo']['situacao_publicada'])->toBeNull()
        ->and($ficha['cpf']['consultado_em'])->toBe('11/10/2026 17:13 (Brasília)')
        ->and($ficha['cpf_investigativo']['consultado_em'])->toBe('11/10/2026 17:12 (Brasília)')
        ->and($ficha['resumo']['idade'])->toBe(74)
        ->and($ficha['renda']['dados']['renda_presumida'])->toBe('R$ 2.784,00')
        ->and($ficha['obitos'])->toBe([])
        ->and($ficha['cpf']['comprovante_url'])->toContain('/resultado/'.$oficial->id.'/comprovante/cadastro_pf')
        ->and($ficha['historico'])->toHaveCount(3)
        ->and($ficha['identidade'][1]['itens'])->toContain(['label' => 'Nacionalidade', 'valor' => 'BRASILEIRA']);
});

it('mostra o grau de parentesco legível, nunca o código da origem', function () {
    respostaFichaPessoa($this->user, $this->cliente, 'investigativa_cpf', [
        'nome' => 'Pessoa Teste', 'status' => 'Positiva',
        'parentes' => [
            ['nome' => 'Maria Mãe', 'cpf' => '11144477735', 'parentesco' => 'MAE'],
            ['nome' => 'João Irmão', 'cpf' => null, 'parentesco' => 'IRMA(O)'],
        ],
    ], '2026-10-11T20:00:00Z');

    $ficha = app(FichaPessoa::class)->paraDocumento($this->user->id, $this->cliente->documento);
    $parentes = $ficha['cpf_investigativo']['dados']['parentes'];

    // A ficha imprimia "MAE" e "IRMA(O)" no lugar do grau (2026-10-26).
    expect($parentes[0])->toMatchArray(['nome' => 'Maria Mãe', 'cpf' => '11144477735', 'parentesco' => 'Mãe'])
        ->and($parentes[1]['parentesco'])->toBe('Irmã(o)')
        ->and($parentes[1]['nome'])->toBe('João Irmão');
});

it('conserva o CPF retornado diferente do alvo para auditoria sem substituir a identidade', function () {
    respostaFichaPessoa($this->user, $this->cliente, 'investigativa_cpf', [
        'cpf' => '11144477735', 'nome' => 'Nome privado', 'status_receita' => 'SUSPENSA',
    ], '2026-10-11T20:00:00Z');
    $ficha = app(FichaPessoa::class)->paraDocumento($this->user->id, $this->cliente->documento);
    expect($ficha['cpf_investigativo']['cpf_consultado'])->toBe('529.982.247-25')
        ->and($ficha['cpf_investigativo']['cpf_retornado'])->toBe('111.444.777-35')
        ->and($ficha['documento'])->toBe('529.982.247-25')
        ->and($this->cliente->fresh()->documento)->toBe('52998224725');
});

it('relê as UFs dos endereços arquivados com origem sem transformar endereço em nascimento', function () {
    $enderecos = ['SIT DOMINGOS,  - GL 9 - S DOMINGOS, JANIOPOLIS-PR 87380000',
        'R EXEMPLO, 10 -  - CENTRO, SAO PAULO-SP 01001000',
        'Sem localidade', 'R TESTE, 5 -  - CENTRO, CIDADE-XX 01001000'];
    $resultado = respostaFichaPessoa($this->user, $this->cliente, 'investigativa_cpf', [
        'nome' => 'Pessoa Teste', 'enderecos' => $enderecos,
    ], '2026-10-11T20:12:15Z');
    $service = app(FichaPessoa::class);
    $ficha = $service->paraDocumento($this->user->id, $this->cliente->documento);
    expect(array_column($ficha['localizacao'], 'uf'))->toBe(['PR', 'SP'])
        ->and($ficha['localizacao'][0]['municipio'])->toBe('Janiopolis')
        ->and($ficha['localizacao'][0]['origem'])->toBe('Fonte privada')
        ->and($ficha['localizacao'][0]['consultado_em'])->toBe('11/10/2026 17:12 (Brasília)')
        ->and($ficha['cpf']['dados'])->toBe([])
        ->and($resultado->fresh()->resultado_dados['investigativa_cpf']['enderecos'])->toBe($enderecos);
    expect($service->paraDocumento($this->user->id, $this->cliente->documento)['localizacao'])->toBe($ficha['localizacao']);
    respostaFichaPessoa($this->user, $this->cliente, 'investigativa_cpf', [], '2026-10-12T20:00:00Z', 'timeout');
    expect($service->paraDocumento($this->user->id, $this->cliente->documento)['localizacao'])->toBe([]);
});

it('diferencia não consultado, sem informação e consulta indisponível sem recuperar renda antiga', function () {
    $service = app(FichaPessoa::class);
    expect($service->paraDocumento($this->user->id, $this->cliente->documento)['renda']['estado'])->toBe('Não consultado');
    respostaFichaPessoa($this->user, $this->cliente, 'renda_presumida', ['status' => 'Positiva', 'renda_presumida' => 'R$ 9.000,00'], '2026-10-09T20:00:00Z');
    respostaFichaPessoa($this->user, $this->cliente, 'renda_presumida', [], '2026-10-10T20:00:00Z');
    $ficha = $service->paraDocumento($this->user->id, $this->cliente->documento);
    expect($ficha['renda']['estado'])->toBe('Sem informação')->and($ficha['renda']['dados'])->toBe([]);
    respostaFichaPessoa($this->user, $this->cliente, 'renda_presumida', [], '2026-10-11T20:00:00Z', 'timeout');
    $ficha = $service->paraDocumento($this->user->id, $this->cliente->documento);
    expect($ficha['renda']['estado'])->toBe('Consulta indisponível')
        ->and($ficha['renda']['dados'])->toBe([])->and($ficha['historico'])->toHaveCount(3);
});

it('não mistura respostas de outro documento ou conta e mantém o resultado órfão acessível', function () {
    respostaFichaPessoa($this->user, null, 'cadastro_pf', ['status' => 'REGULAR'], '2026-10-09T20:00:00Z');
    $outro = User::factory()->create();
    $outroCliente = Cliente::create(['user_id' => $outro->id, 'tipo_pessoa' => 'PF', 'documento' => $this->cliente->documento, 'nome' => 'Outra conta']);
    respostaFichaPessoa($outro, $outroCliente, 'cadastro_pf', ['status' => 'CANCELADA'], '2026-10-11T20:00:00Z');
    $ficha = app(FichaPessoa::class)->paraDocumento($this->user->id, $this->cliente->documento);
    expect($ficha['cpf']['situacao'])->toBe('Regular')->and($ficha['historico'])->toHaveCount(1);
    expect(app(FichaPessoa::class)->paraDocumento($this->user->id, '11144477735')['historico'])->toBe([]);
});

it('atualiza cada fonte com sua própria última resposta e mantém histórico além de oito consultas', function () {
    respostaFichaPessoa($this->user, $this->cliente, 'cadastro_pf', ['status' => 'CANCELADA'], '2026-10-01T20:00:00Z');
    for ($dia = 2; $dia <= 11; $dia++) {
        respostaFichaPessoa($this->user, $this->cliente, 'renda_presumida', ['renda_presumida' => 'R$ '.$dia.',00'], sprintf('2026-10-%02dT20:00:00Z', $dia));
    }
    $service = app(FichaPessoa::class);
    $antes = $service->paraDocumento($this->user->id, $this->cliente->documento);
    expect($antes['cpf']['situacao'])->toBe('Cancelado')->and($antes['historico'])->toHaveCount(11);
    respostaFichaPessoa($this->user, $this->cliente, 'cadastro_pf', ['status' => 'REGULAR'], '2026-10-12T20:00:00Z');
    $depois = $service->paraDocumento($this->user->id, $this->cliente->documento);
    expect($depois['cpf']['situacao'])->toBe('Regular')->and($depois['renda']['dados']['renda_presumida'])->toBe('R$ 11,00')
        ->and($depois['historico'])->toHaveCount(12);
});

it('mantém datas de nascimento e nomes divergentes por fonte sem uma identidade global', function () {
    respostaFichaPessoa($this->user, $this->cliente, 'investigativa_cpf', ['nome' => 'Outro Nome', 'nascimento' => '01/01/1980'], '2026-10-10T20:00:00Z');
    respostaFichaPessoa($this->user, $this->cliente, 'cadastro_pf', ['nome' => 'Nome Oficial', 'data_nascimento' => '03/01/1952', 'status' => 'REGULAR'], '2026-10-11T20:00:00Z');
    $ficha = app(FichaPessoa::class)->paraDocumento($this->user->id, $this->cliente->documento);
    expect($ficha['resumo']['nome'])->toBe('Nome Oficial')
        ->and($ficha['identidade'][0]['itens'])->toContain(['label' => 'Nascimento', 'valor' => '03/01/1952'])
        ->and($ficha['identidade'][1]['itens'])->toContain(['label' => 'Nascimento', 'valor' => '01/01/1980'])
        ->and($this->cliente->fresh()->nome)->toBe('Pessoa Teste');
});

it('não calcula idade de uma data impossível e conserva o registro explícito de óbito', function () {
    respostaFichaPessoa($this->user, $this->cliente, 'cadastro_pf', ['nome' => 'Pessoa Teste', 'data_nascimento' => '31/02/1980', 'falecido' => true, 'ano_obito' => 2019], '2026-10-11T20:00:00Z');
    $ficha = app(FichaPessoa::class)->paraDocumento($this->user->id, $this->cliente->documento);
    expect($ficha['resumo']['idade'])->toBeNull()->and($ficha['obitos'])->toHaveCount(1);
});

it('expõe a ficha pelo endpoint sem consultar origens e mantém todos os bens da PF', function () {
    $quadro = Investigacao::create(['user_id' => $this->user->id, 'nome' => 'Teste', 'alvo_documento' => $this->cliente->documento]);
    respostaFichaPessoa($this->user, $this->cliente, 'cadastro_pf', ['status' => 'REGULAR'], '2026-10-11T20:00:00Z');
    for ($id = 0; $id < 25; $id++) {
        BemEncontrado::create(['user_id' => $this->user->id, 'cliente_id' => $this->cliente->id,
            'alvo_documento' => $this->cliente->documento, 'alvo_tipo' => 'cliente', 'tipo' => 'empresa',
            'identificador' => (string) $id, 'confianca' => 'INDICIO', 'fonte' => 'participacao_societaria', 'consultado_em' => now()]);
    }
    $this->actingAs($this->user)->getJson('/app/investigacao/'.$quadro->id.'/informacoes?documento='.$this->cliente->documento)
        ->assertOk()->assertJsonPath('ficha_pessoa.cpf.situacao', 'Regular')->assertJsonCount(25, 'bens');
    Http::assertNothingSent();
    expect(ConsultaResultado::count())->toBe(1);
    $this->actingAs(User::factory()->create(['is_admin' => true]))
        ->getJson('/app/investigacao/'.$quadro->id.'/informacoes?documento='.$this->cliente->documento)->assertNotFound();
});

it('preserva sucesso e falha independentes no mesmo lote parcialmente concluído', function () {
    $resultado = respostaFichaPessoa($this->user, $this->cliente, 'cadastro_pf', [], '2026-10-11T20:00:00Z', 'erro');
    $resultado->lote->update(['fontes_selecionadas' => ['cadastro_pf', 'renda_presumida']]);
    $resultado->update(['resultado_dados' => [
        'cadastro_pf' => ['status' => 'REGULAR', 'status_consulta' => 'SUCESSO'],
        'renda_presumida' => ['status_consulta' => 'INDISPONIVEL'],
        '_fontes_meta' => ['cadastro_pf' => ['status' => 'sucesso'], 'renda_presumida' => ['status' => 'fatal']],
    ]]);
    $ficha = app(FichaPessoa::class)->paraDocumento($this->user->id, $this->cliente->documento);
    expect($ficha['cpf']['situacao'])->toBe('Regular')->and($ficha['renda']['estado'])->toBe('Consulta indisponível')
        ->and($ficha['historico'])->toHaveCount(2);
});

it('não ressuscita comprovante excluído nem oferece arquivo ausente ou código como URL', function () {
    respostaFichaPessoa($this->user, $this->cliente, 'cadastro_pf', ['status' => 'REGULAR',
        'comprovante' => 'codigo-de-controle', 'comprovante_arquivo' => 'comprovantes/'.$this->user->id.'/ausente.pdf'], '2026-10-10T20:00:00Z');
    $service = app(FichaPessoa::class);
    expect($service->paraDocumento($this->user->id, $this->cliente->documento)['cpf']['comprovante_url'])->toBeNull();
    respostaFichaPessoa($this->user, $this->cliente, 'cadastro_pf', ['status' => 'REGULAR',
        'comprovante' => 'https://example.test/prova.pdf', 'comprovante_excluido_em' => '2026-10-11T20:00:00Z'], '2026-10-11T20:00:00Z');
    $ficha = $service->paraDocumento($this->user->id, $this->cliente->documento);
    expect($ficha['cpf']['comprovante_url'])->toBeNull()->and($ficha['cpf']['comprovante_estado'])->toBe('Comprovante excluído do acervo');
});

it('não substitui uma situação ausente do CPF pelo indicador positivo ou negativo', function (string $status) {
    respostaFichaPessoa($this->user, $this->cliente, 'cadastro_pf', ['status' => $status], '2026-10-11T20:00:00Z');
    $ficha = app(FichaPessoa::class)->paraDocumento($this->user->id, $this->cliente->documento);
    expect($ficha['cpf']['resultado_rotulo'])->toBe('Situação do CPF não informada')
        ->and($ficha['cpf']['situacao'])->toBeNull()
        ->and($ficha['historico'][0]['resultado_rotulo'])->toBe('Situação do CPF não informada');
})->with([
    ['Positiva'], ['Positivo'], ['Negativa'], ['Negativo'],
]);

it('usa o resultado da Receita mesmo com resposta privada posterior', function () {
    respostaFichaPessoa($this->user, $this->cliente, 'cadastro_pf', ['situacao_cadastral' => 'IRREGULAR'], '2026-10-11T20:12:15+00:00');
    respostaFichaPessoa($this->user, $this->cliente, 'investigativa_cpf', ['status_receita' => 'REGULAR'], '2026-10-11T20:15:15+00:00');

    $ficha = app(FichaPessoa::class)->paraDocumento($this->user->id, $this->cliente->documento);
    expect($ficha['cpf']['situacao'])->toBe('Irregular')
        ->and($ficha['historico'][0]['resultado_rotulo'])->toBeNull();
});

it('não atribui situação ao CPF no Estúdio sem resposta da Receita', function (string $chave, string $status) {
    respostaFichaPessoa($this->user, $this->cliente, $chave, [
        'status_receita' => $status, 'situacao_cadastral' => $status, 'status' => $status,
    ], '2026-10-11T20:12:15+00:00');
    $id = app(\App\Services\Investigacao\AcervoInvestigativo::class)->registrar(
        $this->user->id, $this->cliente->documento, 'Pessoa Teste', 'vinculo', '1', $chave, 'Alvo'
    );
    $this->actingAs($this->user)->getJson('/app/investigacao/estudio/ficha/'.$id)
        ->assertOk()->assertJsonPath('dados.situacao', null)
        ->assertJsonPath('dados.historico.0.chave', $chave)
        ->assertJsonPath('dados.historico.0.resultado_rotulo', null)
        ->assertJsonStructure(['dados' => ['historico' => [['indicador' => ['estado', 'label', 'hex']]]]]);
})->with([['investigativa_cpf', 'REGULAR'], ['cadastro_quod', 'IRREGULAR']]);

it('usa o mesmo selo do detalhe da consulta no Estúdio', function (string $chave, array $bloco) {
    $resultado = respostaFichaPessoa($this->user, $this->cliente, $chave, $bloco, '2026-10-11T20:12:15+00:00');
    $cards = app(\App\Services\Consultas\ResultadoDetalhePresenter::class)->blocos($resultado, [$chave], somenteClassificacao: true);
    $card = collect($cards)->firstWhere('chave', $chave);
    expect($card)->not->toBeNull();
    $ficha = app(FichaPessoa::class)->paraDocumento($this->user->id, $this->cliente->documento, comIndicadores: true);
    $esperado = \App\Support\EstadoFonteConsulta::resultado($card);
    if ($chave === 'pgfn_devedores' && $bloco['status'] === 'Positiva') {
        $esperado['label'] = 'Dívida Ativa';
    }
    expect($ficha['historico'][0]['indicador'])->toBe($esperado);
})->with([
    ['pgfn_devedores', ['status' => 'Positiva']],
    ['pgfn_devedores', ['status' => 'Negativa']],
    ['cadin_nacional', ['status' => 'Positiva']],
    ['cadin_nacional', ['status' => 'Negativa']],
    ['protestos', ['status' => 'Positiva']],
    ['protestos', ['status' => 'Negativa']],
    ['cadastro_quod', ['status' => 'Positiva']],
    ['participacao_societaria', ['status' => 'Negativa']],
    ['pesquisa_previa_bens', ['status' => 'Negativa', 'provisorio' => true]],
    ['cadastro_pf', ['situacao_cadastral' => 'REGULAR']],
    ['cnd_federal', ['status' => 'Positiva']],
    ['cnd_federal', ['status' => 'Negativa']],
    ['cnd_federal', ['status' => 'Positiva', 'conseguiu_emitir' => false]],
    ['cnd_federal', ['status' => 'Positiva com efeitos de negativa']],
]);

it('não exibe regularidade de uma resposta que falhou', function () {
    respostaFichaPessoa($this->user, $this->cliente, 'protestos', [
        'status' => 'Negativa', 'status_consulta' => 'TIMEOUT',
    ], '2026-10-11T20:12:15+00:00');
    $ficha = app(FichaPessoa::class)->paraDocumento($this->user->id, $this->cliente->documento, comIndicadores: true);
    expect($ficha['historico'][0]['indicador']['estado'])->toBe('atencao');
});

it('no Estúdio conserva a última resposta válida sem usar CPF diferente ou fonte de outra conta', function () {
    respostaFichaPessoa($this->user, $this->cliente, 'cadastro_quod', ['nome' => 'Pessoa Teste'], '2026-10-11T20:00:00Z');
    respostaFichaPessoa($this->user, $this->cliente, 'cadastro_quod', ['status_consulta' => 'ERRO', 'nome' => 'Erro'], '2026-10-12T20:00:00Z');
    respostaFichaPessoa($this->user, $this->cliente, 'investigativa_cpf', ['cpf' => '11144477735', 'nome' => 'Outra pessoa'], '2026-10-13T20:00:00Z');
    respostaFichaPessoa(User::factory()->create(), null, 'cadastro_quod', ['nome' => 'Outra conta'], '2026-10-14T20:00:00Z');

    $campos = app(FichaPessoa::class)->paraDocumento($this->user->id, $this->cliente->documento, true)['campos_estudio'];
    expect(array_column($campos, 'valor'))->toBe(['Pessoa Teste'])
        ->and($campos[0]['fontes'][0]['consultado_em'])->toContain('11/10/2026');
    Http::assertNothingSent();
});

it('distingue negativa de protestos de ausência de resposta e falha', function (string $chave, array $campos, bool $verde) {
    respostaFichaPessoa($this->user, $this->cliente, $chave, $campos + [
        'status_consulta' => 'NAO_ENCONTRADO', 'status' => 'Negativa', 'nada_consta' => true,
        'total_titulos' => 0, 'total_registros' => 0, 'registros' => [],
    ], '2026-12-18T17:51:00+00:00');
    $historico = app(FichaPessoa::class)->paraDocumento($this->user->id, $this->cliente->documento, true)['historico'];
    $indicador = $historico[0]['indicador'];
    if ($verde) {
        expect($indicador)->toBe(['estado' => 'regular', 'label' => 'Sem protestos', 'hex' => '#047857']);
    } else {
        expect($indicador['estado'])->not->toBe('regular')
            ->and($indicador['label'])->not->toBe('Sem protestos');
    }
})->with([
    ['protestos', [], true],
    ['protestos_resumo', [], true],
    ['protestos', ['status' => null, 'nada_consta' => null], false],
    ['protestos', ['status_consulta' => 'INDETERMINADO'], false],
    ['protestos', ['total_titulos' => 1], false],
    ['protestos', ['status_consulta' => 'ERRO'], false],
]);

it('ficha mostra o resultado ligado só pela pessoa', function () {
    $lote = ConsultaLote::create(['user_id' => $this->user->id, 'status' => 'concluido',
        'total_participantes' => 1, 'fontes_selecionadas' => ['cadastro_pf']]);
    $pessoa = DB::table('pessoas')->where(['user_id' => $this->user->id, 'documento' => '52998224725'])->value('id');
    ConsultaResultado::forceCreate(['consulta_lote_id' => $lote->id, 'pessoa_id' => $pessoa, 'status' => 'sucesso',
        'consultado_em' => now(), 'resultado_dados' => ['cadastro_pf' => ['nome' => 'Pessoa Teste']]]);

    // Lote de outra conta com a pessoa desta conta: a FK simples aceita, a conta do lote barra.
    $outra = User::factory()->create();
    $loteAlheio = ConsultaLote::create(['user_id' => $outra->id, 'status' => 'concluido',
        'total_participantes' => 1, 'fontes_selecionadas' => ['protestos']]);
    $alheio = DB::table('consulta_resultados')->insertGetId(['consulta_lote_id' => $loteAlheio->id, 'status' => 'sucesso',
        'consultado_em' => now()->addMinute(), 'resultado_dados' => json_encode(['protestos' => ['status' => 'Positiva']])]);
    DB::table('consulta_resultados')->where('id', $alheio)->update(['pessoa_id' => $pessoa]);
    expect(DB::table('consulta_resultados')->where('id', $alheio)->value('pessoa_id'))->toBe($pessoa);

    $ficha = app(FichaPessoa::class)->paraDocumento($this->user->id, '52998224725');
    expect(array_column($ficha['historico'], 'chave'))->toBe(['cadastro_pf']);

    // A mesma ficha em outra conta não enxerga o resultado.
    DB::table('pessoas')->insert(['user_id' => $outra->id, 'documento' => '52998224725']);
    expect(app(FichaPessoa::class)->paraDocumento($outra->id, '52998224725')['historico'])->toBe([]);
});

it('preserva o resultado do bureau na ficha, no quadro e na prévia projetada', function (
    array $bloco, string $destaque, string $apoio, ?bool $nada, ?string $valorDoSelo,
) {
    $chave = 'credito_score_pf';
    $r = respostaFichaPessoa($this->user, $this->cliente, $chave, $bloco, '2026-10-11T20:12:15+00:00');
    $id = app(\App\Services\Investigacao\AcervoInvestigativo::class)->registrar(
        $this->user->id, $this->cliente->documento, 'Pessoa Teste', 'vinculo', '1', $chave, 'Alvo'
    );
    $this->actingAs($this->user)->getJson('/app/investigacao/estudio/ficha/'.$id)->assertOk()
        ->assertJsonPath('dados.historico.0.resumo', $destaque)
        ->assertJsonPath('dados.historico.0.resultado_rotulo', $destaque)
        ->assertJsonPath('dados.historico.0.apoio', $apoio)
        ->assertJsonPath('dados.historico.0.credito.negativacoes'.($nada === null ? '' : '.nada'), $nada);

    $leve = ConsultaResultado::from('consulta_resultados as r')->where('r.id', $r->id)
        ->select(['r.id', 'r.consulta_lote_id', 'r.status', 'r.consultado_em'])
        ->selectRaw(FichaPessoa::PREVIAS_ESTUDIO)->firstOrFail();
    $previa = app(FichaPessoa::class)->previasConsulta($this->user->id, $leve)[0];

    expect($leve->previas_estudio)->not->toContain('CREDOR FICTÍCIO LTDA')
        ->and($previa)->toMatchArray(['resumo' => $destaque, 'apoio' => $apoio])
        ->and($previa['selo']['numero'])->toBe($valorDoSelo)
        ->and($previa['selo']['texto'] === 'Nada Consta')->toBe($nada === true);
})->with([
    'com dívida' => [['status' => 'Positiva', 'total_registros' => 4, 'valor_total' => '63031,94', 'score' => 138,
        'registros' => [['informante' => 'CREDOR FICTÍCIO LTDA']]], 'R$ 63.031,94', '4 Negativações, Score 138', false, 'R$ 63.031,94'],
    'nada consta' => [['status' => 'Negativa', 'nada_consta' => true, 'total_registros' => 0, 'score' => 700],
        'Nada Consta', 'Score 700', true, null],
    'não informado' => [['status' => 'INDETERMINADO', 'score' => 138], 'Não Informado', 'Score 138', null, null],
    'só protestos' => [['status' => 'Positiva', 'total_registros' => 0, 'protestos_informados' => 3],
        '3 Protestos Informados', '3 Protestos Informados', false, null],
]);

it('usa contagem de protestos e total informado pela PGFN no histórico', function (string $fonte, array $bloco, string $resumo) {
    respostaFichaPessoa($this->user, $this->cliente, $fonte, $bloco, '2026-10-11T20:12:15+00:00');

    $linha = app(FichaPessoa::class)->paraDocumento($this->user->id, $this->cliente->documento, comIndicadores: true)['historico'][0];

    expect($linha)->toMatchArray(['resumo' => $resumo, 'resultado_rotulo' => $resumo])
        ->and($linha['indicador']['label'])->toBe($resumo);
})->with([
    ['protestos', ['protestos' => array_fill(0, 4, ['cartorio' => 'Cartório Fictício'])], '4 Protestos'],
    ['pgfn_devedores', ['registros' => [['descricao' => 'Tributário']], 'total_divida' => '1240,08'], 'R$ 1.240,08'],
    ['pgfn_devedores', ['registros' => [['valor' => '100,00']]], 'R$ 100,00'],
]);

it('inclui os detalhes das dívidas somente para fontes consultadas no histórico da ficha', function () {
    $resultado = respostaFichaPessoa($this->user, $this->cliente, 'protestos', [
        'total_registros' => 4, 'valor_total' => 1647.06,
        'cartorios' => [['cartorio' => 'Cartório Modelo'], ['cartorio' => 'Cartório Exemplo'], ['cartorio' => 'Cartório Teste']],
        'registros' => [['cartorio' => 'Cartório Modelo', 'valor_protestado' => 800.10, 'data_protesto' => '2025-03-01']],
    ], '2026-10-10T20:12:15+00:00');
    respostaFichaPessoa($this->user, $this->cliente, 'pgfn_devedores', [
        'total_registros' => 1, 'registros' => [['descricao' => 'Tributário', 'debitos' => [
            ['valor_divida' => 20], ['valor_divida' => 30],
        ]]],
    ], '2026-10-11T20:12:15+00:00');
    respostaFichaPessoa($this->user, $this->cliente, 'pge_sp_divida_ativa', [
        'status' => 'INDETERMINADO',
    ], '2026-10-12T20:12:15+00:00');

    $ficha = app(FichaPessoa::class);
    $historico = array_column($ficha->paraDocumento($this->user->id, $this->cliente->documento)['historico'], null, 'chave');
    expect($historico['protestos'])->toMatchArray(['estado' => 'Consultado', 'resumo' => 'R$ 1.647,06', 'apoio' => '4 Protestos em 3 Cartórios'])
        ->and($historico['protestos']['divida'])->toBe([
            'nada' => false, 'total' => 4, 'valor' => 1647.06, 'registros' => [[
                'credor' => 'Cartório Modelo', 'origem' => null, 'valor' => 800.10, 'desde' => '01/03/2025', 'cidade' => null, 'uf' => null,
            ]],
        ])
        ->and($historico['pgfn_devedores'])->toMatchArray(['resumo' => 'R$ 50,00', 'apoio' => '2 Inscrições'])
        ->and($historico['pge_sp_divida_ativa'])->toHaveKey('divida', null);

    $leve = ConsultaResultado::from('consulta_resultados as r')->where('r.id', $resultado->id)
        ->select(['r.id', 'r.consulta_lote_id', 'r.status', 'r.consultado_em'])
        ->selectRaw(FichaPessoa::PREVIAS_ESTUDIO)->firstOrFail();

    expect($ficha->previasConsulta($this->user->id, $leve)[0]['resumo'])->toBe('R$ 1.647,06');
});
