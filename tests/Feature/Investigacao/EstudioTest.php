<?php

use App\Models\AccountMember;
use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\Participante;
use App\Models\User;
use App\Services\Accounts\AccountService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);
const ESTUDIO = '/app/investigacao/estudio';
beforeEach(function () {
    Http::preventStrayRequests();
    config(['mapas.ativo' => false, 'rfb.enriquecimento_max' => 0]);
    $this->admin = User::factory()->create(['is_admin' => true]);
    $this->actingAs($this->admin);
});
it('mostra o mesmo uso da conta em Consultas, na ficha e no drawer sem reservar no GET', function () {
    config(['rpa.ativo' => true, 'rpa.token' => 'teste']);
    $user = usuarioNoPlano('corporativo');
    $user->forceFill(['is_admin' => true, 'credits' => 128.70])->save();
    $conta = \App\Models\Account::firstOrCreate(['owner_user_id' => $user->id], ['nome' => 'Comercial']);
    $this->actingAs($user->fresh());
    $id = DB::table('pessoas')->insertGetId(['user_id' => $user->id, 'documento' => '52998224725', 'nome' => 'Ana Teste']);
    foreach (['especiais' => [27, 'protestos'], 'consultas' => [12, 'certidao_stj'], 'cartorio' => [3, 'registradores_matricula']] as $eixo => [$n, $chave]) {
        \App\Models\FranquiaConsumoRegistro::create(['account_id' => $conta->id, 'eixo' => $eixo,
            'unidades' => $n, 'fonte_chave' => $chave, 'alvo_chave' => 'teste', 'created_at' => now()]);
    }
    $consumo = $this->getJson(ESTUDIO.'/consultas?modo=consumo')->assertOk()->assertJsonPath('saldo', 128.7)
        ->assertJsonPath('gratis', null)
        ->assertJsonStructure(['relogio' => ['agora', 'diaria', 'ciclo', 'trial']])
        ->assertJsonMissingPath('itens');
    expect($consumo->headers->get('Cache-Control'))->toContain('private', 'no-store');
    $livres = collect($consumo->json('cotas'))->keyBy('eixo');
    $itens = collect($this->getJson(ESTUDIO.'/consultas')->assertOk()->json('itens'))->keyBy('chave');
    $ficha = collect($this->getJson(ESTUDIO.'/catalogo/'.$id)->assertOk()->json())->keyBy('chave');
    foreach (['especiais' => [27, 150], 'consultas' => [12, 175], 'cartorio' => [3, 8]] as $eixo => [$usado, $limite]) {
        $oferta = $itens->first(fn ($i) => ($i['cota']['eixo'] ?? null) === $eixo && $ficha->has($i['chave']));
        expect($oferta)->not->toBeNull($itens['pesquisa_previa_bens']['estado']." · $eixo");
        expect($livres[$eixo])->toBe(['eixo' => $eixo, 'limite' => $limite, 'restante' => $limite - $usado]);
        $outra = $ficha[$oferta['chave']];
        expect($oferta['cota'])->toMatchArray(['usado' => $usado, 'restante' => $limite - $usado, 'cheia' => false])
            ->and($oferta['preco'])->toContain("$usado/$limite")->not->toContain('Fora da cota')
            ->and($outra['preco_label'])->toBe($oferta['preco'])
            ->and($outra['cota'])->toBe($oferta['cota']);
        if ($eixo === 'cartorio') {
            expect($oferta['preco'])->toContain('emolumentos');
        }
    }
    expect($itens['cadastro']['cota'])->toBeNull()
        ->and(\App\Models\FranquiaConsumoRegistro::count())->toBe(3);
});

it('reserva o consumo e o saldo do Estúdio ao titular mesmo se o membro for admin', function () {
    $membro = User::factory()->create(['is_admin' => true]);
    $conta = app(AccountService::class)->ensureForOwner($this->admin)->account_id;
    AccountMember::create(['user_id' => $membro->id, 'account_id' => $conta, 'papel' => AccountMember::PAPEL_ADMIN]);

    $this->actingAs($membro)->getJson(ESTUDIO.'/consultas?modo=consumo')->assertForbidden();
    $this->blade('<x-estudio.sidebar />')->assertDontSee('studioPlan', false)->assertDontSee('data-saldo', false);
    Http::assertNothingSent();
});

it('restringe o piloto ao admin titular', function () {
    $this->actingAs(User::factory()->create())->getJson(ESTUDIO.'/lista')->assertForbidden();
    $this->postJson(ESTUDIO.'/pessoas', ['documento' => '52998224725'])->assertForbidden();
    $this->assertDatabaseCount('pessoas', 0);
});

it('pagina as fichas uma vez e só consulta os casos quando a tela pede', function () {
    $conta = $this->admin->id;
    $agora = now();
    foreach (range(1, 6) as $i) {
        $caso = DB::table('investigacoes')->insertGetId(['user_id' => $conta, 'nome' => 'Dossiê '.$i, 'updated_at' => $agora]);
    }
    foreach (range(1, 41) as $i) {
        $id = DB::table('pessoas')->insertGetId(['user_id' => $conta, 'nome' => "Pessoa $i", 'documento' => sprintf('%011d', $i)]);
        DB::table('pessoa_origens')->insert([
            'user_id' => $conta, 'pessoa_id' => $id, 'tipo' => 'manual', 'referencia' => 'cadastro',
            'papel' => 'Pessoa física', 'fonte' => 'Cadastro manual', 'evento' => hash('sha256', $i), 'created_at' => $agora,
        ]);
    }
    $acervo = app(\App\Services\Investigacao\AcervoInvestigativo::class);
    $empresa = $acervo->registrar($conta, '00000000E08G12', 'Companhia', 'vinculo', '1', 'Fonte antiga', 'Sócia', $caso);
    $acervo->registrar($conta, '00000000E08G12', null, 'resultado', '2', 'Fonte nova', 'Consultado');
    DB::table('pessoa_origens')->where('pessoa_id', $empresa)->update(['created_at' => $agora->copy()->addMinute()]);
    DB::table('investigacao_pessoa')->insert(['user_id' => $conta, 'pessoa_id' => $empresa, 'investigacao_id' => $caso]);
    $acervo->registrar(User::factory()->create()->id, '00000000E08G12', 'Outra conta', 'manual', '1', 'Outra', 'Empresa');

    DB::enableQueryLog();
    $lista = $this->getJson(ESTUDIO.'/lista?modo=lista')->assertOk()->assertJsonMissingPath('casos')
        ->assertJsonCount(40, 'pessoas')->assertJsonPath('paginas', 2)->assertJsonPath('mais', true)
        ->assertJsonPath('pessoas.0.id', $empresa)->assertJsonPath('pessoas.0.origens', 2)
        ->assertJsonPath('pessoas.0.fonte', 'Fonte nova')->assertJsonPath('pessoas.0.casos', 1)
        ->assertJsonPath('pessoas.1.id', $id)->assertJsonMissingPath('pessoas.0.total');
    $sql = collect(DB::getQueryLog())->pluck('query');
    DB::disableQueryLog();
    expect($lista->headers->get('Cache-Control'))->toContain('private', 'no-store')
        ->and($sql->filter(fn ($q) => str_contains($q, '"pessoa_origens"')))->toHaveCount(1)
        // Os casos de cada pessoa vêm na própria consulta das fichas, sem uma por linha.
        ->and($sql->filter(fn ($q) => str_contains($q, '"investigacoes"')))->toHaveCount(1);

    $this->getJson(ESTUDIO.'/lista?modo=lista&page=2')->assertOk()->assertJsonCount(2, 'pessoas')->assertJsonPath('mais', false);
    $this->getJson(ESTUDIO.'/lista?modo=lista&page=3')->assertOk()->assertJsonCount(0, 'pessoas')->assertJsonPath('paginas', 2);
    $this->getJson(ESTUDIO.'/lista?modo=lista&tipo=PF')->assertOk()->assertJsonPath('pessoas.0.id', $id);
    $this->getJson(ESTUDIO.'/lista?modo=lista&tipo=rede')->assertOk()->assertJsonCount(1, 'pessoas')
        ->assertJsonPath('pessoas.0.origens', 1)->assertJsonPath('pessoas.0.papel', 'Sócia');
    foreach (['Dossiê 6', 'Fonte antiga', 'Sócia'] as $busca) {
        $this->getJson(ESTUDIO.'/lista?modo=lista&q='.urlencode($busca))->assertOk()->assertJsonCount(1, 'pessoas')
            ->assertJsonPath('pessoas.0.fonte', 'Fonte antiga');
    }
    $this->getJson(ESTUDIO.'/lista?modo=seletor')->assertOk()->assertJsonCount(5, 'pessoas')->assertJsonPath('paginas', 9)
        ->assertJsonMissingPath('casos')->assertJsonMissingPath('pessoas.0.casos');
    $this->getJson(ESTUDIO.'/lista?modo=seletor&tipo=PJ&q=00.000.000%2Fe08g-12')->assertOk()->assertExactJson([
        'pessoas' => [['id' => $empresa, 'nome' => 'Companhia', 'documento' => '00000000E08G12']], 'paginas' => 1, 'mais' => false,
    ]);
    $this->getJson(ESTUDIO.'/lista?modo=casos')->assertOk()->assertJsonCount(6, 'casos')->assertJsonMissingPath('pessoas');
});

it('sincroniza por bloco, pula o histórico inalterado e detecta conclusões e correções antigas', function () {
    $conta = $this->admin->id;
    $doc = '52998224725';
    $pessoa = $this->postJson(ESTUDIO.'/pessoas', ['documento' => $doc, 'nome' => 'Nome manual'])->assertCreated()->json('id');
    $lote = ConsultaLote::create(['user_id' => $conta, 'status' => 'concluido', 'total_participantes' => 102]);
    $pendente = ConsultaResultado::create(['consulta_lote_id' => $lote->id, 'alvo_documento' => '00000000E08G12', 'status' => 'pendente']);
    $entrada = ['consulta_lote_id' => $lote->id, 'alvo_documento' => $doc, 'status' => 'sucesso',
        'resultado_dados' => json_encode(['cadastro_pf' => ['cpf' => $doc, 'nome_civil' => 'Nome diferente']])];
    DB::table('consulta_resultados')->insert(array_fill(0, 100, $entrada));
    $ultimo = DB::table('consulta_resultados')->max('id');
    $fim = DB::table('consulta_resultados')->insertGetId($entrada);
    $url = ESTUDIO.'/sincronizar';
    DB::enableQueryLog();
    $this->postJson($url, ['apos' => 0])->assertOk()->assertExactJson(['apos' => $ultimo, 'mais' => true, 'alterado' => true]);
    $gravacoes = collect(DB::getQueryLog())->filter(fn ($q) => str_contains($q['query'], 'insert into "pessoa_origens"'));
    DB::disableQueryLog();
    expect($gravacoes)->toHaveCount(1);
    $this->postJson($url, ['apos' => $ultimo])->assertOk()->assertExactJson(['apos' => $fim, 'mais' => false, 'alterado' => true]);
    $this->assertDatabaseCount('pessoa_origens', 102);
    $this->assertDatabaseHas('pessoas', ['id' => $pessoa, 'nome' => 'Nome manual']);

    DB::flushQueryLog();
    DB::enableQueryLog();
    $this->postJson($url, ['apos' => 0])->assertOk()->assertExactJson(['apos' => $fim, 'mais' => false, 'alterado' => false]);
    $sql = collect(DB::getQueryLog())->pluck('query')->implode(' ');
    DB::disableQueryLog();
    expect($sql)->not->toContain('resultado_dados', 'pessoa_origens', 'insert into pessoas');

    DB::table('consulta_resultados')->where('id', $fim)->update(['resultado_dados' => json_encode([
        'investigativa_cpf' => ['parentes' => [['cpf' => '111.444.777-35', 'nome' => 'Parente']]],
    ])]);
    $this->postJson($url, ['apos' => 0])->assertOk()->assertExactJson(['apos' => $fim, 'mais' => false, 'alterado' => true]);
    $this->assertDatabaseHas('pessoa_origens', ['partida' => $pessoa, 'tipo' => 'vinculo', 'referencia' => (string) $fim]);
    $pendente->update(['status' => 'sucesso', 'resultado_dados' => ['razao_social' => 'Empresa']]);
    $cursor = $this->postJson($url, ['apos' => 0])->assertOk()->assertJsonPath('alterado', true)->json('apos');
    $this->postJson($url, ['apos' => $cursor])->assertOk()->assertJsonPath('mais', false);
    $this->assertDatabaseHas('pessoas', ['user_id' => $conta, 'documento' => '00000000E08G12', 'nome' => 'Empresa']);
    $this->assertDatabaseCount('pessoa_origens', 104);
    $this->actingAs(User::factory()->create(['is_admin' => true]))->postJson($url, ['apos' => 0])
        ->assertOk()->assertExactJson(['apos' => 0, 'mais' => false, 'alterado' => false]);
    $this->actingAs(User::factory()->create())->postJson($url, ['apos' => 0])->assertForbidden();
    Http::assertNothingSent();
});

it('entrega o primeiro bloco cedo e consolida a continuação sem pular a última página', function () {
    $lote = ConsultaLote::create(['user_id' => $this->admin->id, 'status' => 'concluido', 'total_participantes' => 601]);
    DB::table('consulta_resultados')->insert(array_fill(0, 601, [
        'consulta_lote_id' => $lote->id, 'alvo_documento' => '52998224725', 'status' => 'sucesso',
    ]));
    $ids = DB::table('consulta_resultados')->orderBy('id')->pluck('id');
    $url = ESTUDIO.'/sincronizar';
    $this->postJson($url, ['apos' => 0])->assertOk()->assertExactJson(['apos' => $ids[99], 'mais' => true, 'alterado' => true]);
    $this->assertDatabaseCount('pessoa_origens', 100);
    $this->postJson($url, ['apos' => $ids[99]])->assertOk()->assertExactJson(['apos' => $ids[599], 'mais' => true, 'alterado' => true]);
    $this->assertDatabaseCount('pessoa_origens', 600);
    $this->postJson($url, ['apos' => $ids[599]])->assertOk()->assertExactJson(['apos' => $ids[600], 'mais' => false, 'alterado' => true]);
    $this->assertDatabaseCount('pessoa_origens', 601);
    $this->assertDatabaseCount('pessoas', 1);
    $this->postJson($url, ['apos' => 0])->assertOk()->assertExactJson(['apos' => $ids[600], 'mais' => false, 'alterado' => false]);
    Http::assertNothingSent();
});

it('fixa a ficha do CPF do titular, sem duplicar no acervo ou misturar contas', function () {
    $this->admin->forceFill(['cpf' => '52998224725', 'cnpj' => null])->save();
    $acervo = app(\App\Services\Investigacao\AcervoInvestigativo::class);
    $propria = $acervo->registrar($this->admin->id, '52998224725', 'Titular', 'manual', '1', 'Cadastro', 'Pessoa');
    $outra = $acervo->registrar($this->admin->id, '19131243000197', 'Atlas', 'manual', '2', 'Cadastro', 'Empresa');
    $acervo->registrar(User::factory()->create()->id, '52998224725', 'Outra conta', 'manual', '3', 'Cadastro', 'Pessoa');

    $this->getJson(ESTUDIO.'/lista?modo=lista&cartoes=1')
        ->assertOk()->assertJsonCount(1, 'pessoas')
        ->assertJsonPath('pessoas.0.id', $outra)->assertJsonPath('pessoas.0.novidades', 0)
        ->assertJsonPath('sua_empresa.id', $propria)->assertJsonPath('sua_empresa.nome', 'Titular')->assertJsonPath('sua_empresa.ligados', 0)->assertJsonPath('sua_empresa.investigada', true)
        ->assertJsonPath('sua_empresa.receita', null)->assertJsonPath('total_pessoas', 2)
        ->assertJsonPath('contagens', ['todas' => 2, 'PF' => 1, 'PJ' => 1, 'novidades' => 0, 'ligadas' => 0]);
    // Como as outras fichas, Sua Empresa segue a busca e o filtro, e o CPF dela abre a ficha.
    $this->getJson(ESTUDIO.'/lista?modo=lista&cartoes=1&tipo=novidades&q=529.982.247-25')
        ->assertOk()->assertJsonCount(0, 'pessoas')->assertJsonPath('ficha_exata', $propria)
        ->assertJsonPath('sua_empresa', null)->assertJsonPath('contagens.todas', 1);
    $this->getJson(ESTUDIO.'/lista?modo=lista&cartoes=1&q=Atlas')
        ->assertOk()->assertJsonCount(1, 'pessoas')->assertJsonPath('sua_empresa', null)
        ->assertJsonPath('total_pessoas', 1)->assertJsonPath('contagens.todas', 1);
    $this->getJson(ESTUDIO.'/lista?modo=lista&cartoes=1&tipo=PF')
        ->assertOk()->assertJsonCount(0, 'pessoas')->assertJsonPath('sua_empresa.id', $propria);
    $this->getJson(ESTUDIO.'/ficha/'.$propria)->assertJsonPath('procedencia', null);
});

it('resume os achados do cartão em texto curto, sem inventar número e com o alerta primeiro', function () {
    $doc = '04252011000110';
    $lote = ConsultaLote::create(['user_id' => $this->admin->id, 'status' => 'concluido', 'total_participantes' => 1,
        'fontes_selecionadas' => ['protestos', 'busca_processual_nacional', 'cnd_federal', 'pgfn_devedores']]);
    ConsultaResultado::create(['consulta_lote_id' => $lote->id, 'alvo_documento' => $doc, 'status' => ConsultaResultado::STATUS_SUCESSO,
        'consultado_em' => now(), 'resultado_dados' => [
            'razao_social' => 'Atlas Teste',
            'protestos' => ['status' => 'Positiva', 'protestos' => [['cartorio' => '1º Tabelionato', 'valor_protestado' => 1200], ['cartorio' => '2º Tabelionato']]],
            'busca_processual_nacional' => ['status' => 'Positiva', 'total_processos' => 3, 'processos' => [['numero_cnj' => '0000001-00.2026.8.26.0100', 'classe' => 'Execução Fiscal']]],
            'cnd_federal' => ['status' => 'Negativa', 'data_validade' => '2027-01-10'],
            'pgfn_devedores' => ['status' => 'Negativa', 'nada_consta' => true],
        ]]);
    $this->postJson(ESTUDIO.'/sincronizar', ['apos' => 0])->assertOk();
    $pessoa = collect($this->getJson(ESTUDIO.'/lista?modo=lista&cartoes=1')->assertOk()->json('pessoas'))->firstWhere('documento', $doc);
    expect(collect($pessoa['achados'])->map(fn ($a) => [$a['estado'], $a['numero'], $a['texto']])->all())
        ->toBe([['at', '2', 'Protestos'], ['achou', '3', 'Processos'], ['ok', null, 'Certidões em Dia']])
        ->and($pessoa['achados'][1]['icone'])->toBe('balanca');
    // A Lista de Casos continua sem o rótulo e o total, que só o cartão usa.
    $this->getJson(ESTUDIO.'/lista')->assertOk()->assertJsonMissingPath('pessoas.0.achados');

    $this->admin->forceFill(['cnpj' => $doc])->save();
    $this->getJson(ESTUDIO.'/lista?modo=lista&cartoes=1')->assertOk()
        ->assertJsonPath('sua_empresa.documento', $doc)->assertJsonPath('sua_empresa.certidoes', 'Em Dia')
        ->assertJsonPath('sua_empresa.processos', '3 Processos')->assertJsonPath('sua_empresa.receita', null)
        ->assertJsonPath('sua_empresa.acompanhando_desde', null);
    Http::assertNothingSent();
});

it('leva ao cartão o total da dívida que a fonte informou, de quem a ficha foi achada e o Completar Ficha', function () {
    $acervo = app(\App\Services\Investigacao\AcervoInvestigativo::class);
    $u = $this->admin->id;
    $this->admin->forceFill(['cnpj' => '19131243000197', 'cpf' => null])->save();
    $propria = $acervo->registrar($u, '19131243000197', 'Costa e Lima Advogados', 'manual', '1', 'Cadastro', 'Empresa');
    $atlas = $acervo->registrar($u, '04252011000110', 'Atlas Logística LTDA', 'manual', '2', 'Cadastro', 'Empresa');
    // Achada como sócia da Atlas e nunca consultada.
    $acervo->registrar($u, '52998224725', 'Luísa Ramos', 'vinculo', 'a1', 'cadastro', 'Sócia', partida: $atlas);
    // Sócio da empresa da conta, consultado depois: o vínculo com Sua Empresa continua no rodapé.
    $acervo->registrar($u, '11144477735', 'Pedro Lima', 'vinculo', 'a2', 'cadastro', 'Sócio', partida: $propria);
    $lote = ConsultaLote::create(['user_id' => $u, 'status' => 'concluido', 'total_participantes' => 2,
        'fontes_selecionadas' => ['pgfn_devedores', 'cadastro_pf']]);
    ConsultaResultado::create(['consulta_lote_id' => $lote->id, 'alvo_documento' => '04252011000110', 'status' => ConsultaResultado::STATUS_SUCESSO,
        'consultado_em' => now(), 'resultado_dados' => ['razao_social' => 'Atlas Logística LTDA', 'pgfn_devedores' => [
            'status' => 'Positiva', 'total_divida' => 48312.55, 'total_registros' => 1, 'registros' => [['descricao' => 'Tributário', 'total' => 40000]],
        ]]]);
    ConsultaResultado::create(['consulta_lote_id' => $lote->id, 'alvo_documento' => '11144477735', 'status' => ConsultaResultado::STATUS_SUCESSO,
        'consultado_em' => now(), 'resultado_dados' => ['cadastro_pf' => ['cpf' => '11144477735', 'nome' => 'PEDRO LIMA', 'situacao_cadastral' => 'REGULAR']]]);
    $this->postJson(ESTUDIO.'/sincronizar', ['apos' => 0])->assertOk();

    $pessoas = collect($this->getJson(ESTUDIO.'/lista?modo=lista&cartoes=1')->assertOk()->json('pessoas'))->keyBy('documento');
    expect($pessoas->has('52998224725'))->toBeFalse();
    $pessoas = $pessoas->union(collect($this->getJson(CARTOES_ESTUDIO.'&tipo=ligadas')->json('pessoas'))->keyBy('documento'));
    expect($pessoas['04252011000110']['achados'][0])->toMatchArray(['estado' => 'at', 'numero' => 'R$ 48 mil', 'texto' => 'em Dívida'])
        ->and($pessoas['04252011000110'])->toMatchArray(['completar' => false, 'vinculo' => null])
        ->and($pessoas['52998224725']['vinculo'])->toMatchArray(['papel' => 'Sócia', 'nome' => 'Atlas Logística LTDA',
            'documento' => '04252011000110', 'propria' => false])
        ->and($pessoas['52998224725']['completar'])->toBeTrue()
        ->and($pessoas['11144477735']['achados'][0]['texto'])->toBe('Só o Cadastro')
        ->and($pessoas['11144477735']['completar'])->toBeTrue()
        ->and($pessoas['11144477735']['vinculo'])->toMatchArray(['papel' => 'Sócio', 'documento' => '19131243000197', 'propria' => true]);
    $this->getJson(CARTOES_ESTUDIO)->assertOk()->assertJsonMissingPath('sua_empresa.completar');

    $loteContatos = ConsultaLote::create(['user_id' => $u, 'status' => 'concluido', 'total_participantes' => 1,
        'fontes_selecionadas' => ['cadastro_quod']]);
    ConsultaResultado::create(['consulta_lote_id' => $loteContatos->id, 'alvo_documento' => '52998224725', 'status' => ConsultaResultado::STATUS_SUCESSO,
        'consultado_em' => now(), 'resultado_dados' => ['cadastro_quod' => [
            'status' => 'Positiva', 'registros' => [['tipo' => 'Telefone', 'contato' => '11987654321']],
        ]]]);
    $cartao = fn () => collect($this->getJson(CARTOES_ESTUDIO.'&q=52998224725')->assertOk()->json('pessoas'))->firstWhere('documento', '52998224725');
    expect($cartao())->toMatchArray(['achados' => [], 'completar' => true]);

    $loteContatos->update(['status' => ConsultaLote::STATUS_PROCESSANDO]);
    expect($cartao())->toMatchArray(['achados' => [], 'completar' => false]);
    Http::assertNothingSent();
});

it('cadastra uma ficha independente, com origem manual, sem caso ou consulta', function ($entrada, $documento, $tipo, $nome) {
    $resposta = $this->postJson(ESTUDIO.'/pessoas', ['documento' => $entrada, 'nome' => $nome])->assertCreated()
        ->assertJsonPath('criada', true);
    $id = $resposta->json('id');
    expect($resposta->headers->get('Cache-Control'))->toContain('no-store');
    $this->assertDatabaseHas('pessoas', ['user_id' => $this->admin->id, 'id' => $id, 'documento' => $documento, 'nome' => $nome]);
    $this->assertDatabaseHas('pessoa_origens', [
        'user_id' => $this->admin->id, 'pessoa_id' => $id, 'tipo' => 'manual',
        'fonte' => 'Cadastro manual', 'investigacao_id' => null, 'partida' => null,
    ]);
    $this->getJson(ESTUDIO.'/lista?tipo='.$tipo)->assertOk()
        ->assertJsonPath('pessoas.0.id', $id)->assertJsonPath('pessoas.0.casos', 0)
        ->assertJsonCount(0, 'casos');
    $this->getJson(ESTUDIO.'/lista?tipo=rede')->assertOk()->assertJsonCount(0, 'pessoas');
    $this->getJson(ESTUDIO.'/ficha/'.$id)->assertOk()->assertJsonPath('p.documento', $documento)
        ->assertJsonPath('origens.0.lote', null)->assertJsonPath('origens.0.fonte', 'Cadastro manual');
    $this->postJson(ESTUDIO.'/perfil/'.$id)->assertOk()->assertJsonPath('caso', null);
    $this->assertDatabaseCount('investigacoes', 0);
    $this->assertDatabaseCount('investigacao_pessoa', 0);
    $this->assertDatabaseCount('consulta_lotes', 0);
    Http::assertNothingSent();
})->with([
    ['529.982.247-25', '52998224725', 'PF', 'Ana Souza'],
    ['04.252.011/0001-10', '04252011000110', 'PJ', 'Empresa Exemplo Ltda'],
    ['00.000.000/e08g-12', '00000000E08G12', 'PJ', null],
]);

it('mede em Server-Timing só a duração das leituras da gaveta e da cotação', function () {
    $id = $this->postJson(ESTUDIO.'/pessoas', ['documento' => '52998224725', 'nome' => 'Ana Souza'])->assertCreated()->json('id');
    $respostas = [
        $this->getJson(ESTUDIO.'/ficha/'.$id)->assertOk(),
        $this->getJson(ESTUDIO.'/catalogo/'.$id.'?familias=1')->assertOk(),
        $this->postJson(ESTUDIO.'/perfil/'.$id, ['somente_locais' => true])->assertOk(),
        // A gaveta da ficha cota o cadastro só pelo id, antes de a ficha chegar.
        $this->postJson(ESTUDIO.'/consultas/alvos', ['previa' => true, 'pessoas' => [['id' => $id]]])->assertOk()
            ->assertJsonPath('nao_encontrados.0.documento', '52998224725'),
        $this->postJson('/app/consulta/nova/fontes/calcular-custo', ['fontes' => []])->assertUnprocessable(),
    ];
    foreach ($respostas as $resposta) {
        expect($resposta->headers->get('Server-Timing'))->toMatch('/^app;dur=\d+\.\d, db;dur=\d+\.\d$/');
    }
    expect($this->getJson(ESTUDIO.'/lista')->assertOk()->headers->has('Server-Timing'))->toBeFalse();
    Http::assertNothingSent();
});

it('reabre o documento da conta sem sobrescrever o nome, a nota ou a origem', function () {
    $id = $this->postJson(ESTUDIO.'/pessoas', ['documento' => '52998224725', 'nome' => 'Nome original'])->assertCreated()->json('id');
    DB::table('pessoas')->where('id', $id)->update(['perfil' => json_encode(['nota' => 'Anotação original'])]);
    $this->postJson(ESTUDIO.'/pessoas', ['documento' => '529.982.247-25', 'nome' => 'Outro nome'])
        ->assertOk()->assertExactJson(['id' => $id, 'criada' => false]);
    $this->assertDatabaseCount('pessoas', 1);
    $this->assertDatabaseCount('pessoa_origens', 1);
    $this->getJson(ESTUDIO.'/ficha/'.$id)->assertOk()->assertJsonPath('p.nome', 'Nome original');
    $this->postJson(ESTUDIO.'/perfil/'.$id)->assertOk()->assertJsonPath('estado.nota', 'Anotação original');

    $outra = User::factory()->create(['is_admin' => true]);
    $novo = $this->actingAs($outra)->postJson(ESTUDIO.'/pessoas', ['documento' => '52998224725', 'user_id' => $this->admin->id])
        ->assertCreated()->json('id');
    expect($novo)->not->toBe($id);
    $this->assertDatabaseHas('pessoas', ['user_id' => $outra->id, 'id' => $novo, 'nome' => null]);
    $this->getJson(ESTUDIO.'/ficha/'.$id)->assertNotFound();
    Http::assertNothingSent();
});

it('recusa documento incompleto, inválido ou ambíguo e nome grande demais', function () {
    foreach (['', '123', '11111111111', '52998224726', '00.000.000/e08g-13', 'CPF 52998224725'] as $doc) {
        $this->postJson(ESTUDIO.'/pessoas', ['documento' => $doc])->assertUnprocessable()->assertJsonValidationErrors('documento');
    }
    $this->postJson(ESTUDIO.'/pessoas', ['documento' => '52998224725', 'nome' => str_repeat('A', 121)])
        ->assertUnprocessable()->assertJsonValidationErrors('nome');
    $this->assertDatabaseCount('pessoas', 0);
    $this->assertDatabaseCount('pessoa_origens', 0);
    Http::assertNothingSent();
});

it('entrega as partes do endereço na ficha e preserva o texto que não pôde separar', function () {
    $cpf = '52998224725';
    $id = $this->postJson(ESTUDIO.'/pessoas', ['documento' => $cpf])->assertCreated()->json('id');
    $participante = Participante::create([
        'user_id' => $this->admin->id, 'cliente_id' => donoTeste($this->admin->id),
        'documento' => $cpf, 'tipo_documento' => 'PF', 'razao_social' => 'Marina',
    ]);
    $lote = ConsultaLote::create(['user_id' => $this->admin->id, 'status' => 'concluido', 'total_participantes' => 1]);
    ConsultaResultado::create([
        'consulta_lote_id' => $lote->id, 'participante_id' => $participante->id,
        'status' => ConsultaResultado::STATUS_SUCESSO, 'consultado_em' => now(),
        'resultado_dados' => ['investigativa_cpf' => ['status' => 'Positiva', 'enderecos' => [
            'RUA DAS FLORES, 17 - Apto. 104 - JARDIM DAS PALMEIRAS, CAMPINAS-SP 13000000',
            'Estrada do Lago, km 15',
        ]]],
    ]);
    $url = ESTUDIO.'/perfil/'.$id;
    $locais = collect($this->postJson($url)->assertOk()->json('rede.nos'))->where('tipo_informacao', 'localizacao');
    expect($locais)->toHaveCount(2)
        ->and($locais->firstWhere('uf', 'SP'))->toMatchArray([
            'logradouro' => 'Rua das Flores', 'numero' => '17', 'complemento' => 'Apto. 104',
            'bairro' => 'Jardim das Palmeiras', 'cidade' => 'Campinas', 'cep' => '13000000',
        ])
        ->and($locais->firstWhere('sub', 'Estrada do Lago, km 15'))->toMatchArray([
            'logradouro' => null, 'cidade' => null, 'uf' => null, 'cep' => null,
        ]);
    config(['consultas.cnd_estadual.ufs_cobertas' => ['SP'], 'consultas.cnd_estadual.ufs_govbr' => [], 'consultas.janelas_portal' => []]);
    // A linha da CND mostra o estado por extenso, com o brasão dele.
    $estado = collect($this->postJson($url)->json('locais'))->firstWhere('chave', 'cnd_estadual');
    expect($estado)->toMatchArray(['uf' => 'SP', 'nome' => 'São Paulo'])
        ->and($estado['marca']['logo'])->toContain('estado-sp');
    $this->postJson($url, ['somente_locais' => true])->assertOk()
        ->assertJsonCount(2, 'rede.nos')->assertJsonMissingPath('rede.nos.0.logradouro')
        ->assertJsonMissingPath('rede.nos.0.cep');
    Http::assertNothingSent();
});

it('mostra a situação do CNPJ na prévia sem abrir o grafo ou usar o cadastro de outra conta', function () {
    $doc = '04252011000110';
    $id = $this->postJson(ESTUDIO.'/pessoas', ['documento' => $doc])->assertCreated()->json('id');
    $outra = User::factory()->create();
    foreach ([[$this->admin, 'Baixada'], [$this->admin, 'Ativa'], [$outra, 'Suspensa']] as [$usuario, $situacao]) {
        $lote = ConsultaLote::create(['user_id' => $usuario->id, 'status' => 'concluido', 'total_participantes' => 1]);
        ConsultaResultado::create([
            'consulta_lote_id' => $lote->id, 'alvo_documento' => $doc,
            'status' => ConsultaResultado::STATUS_SUCESSO, 'consultado_em' => now(),
            'resultado_dados' => ['razao_social' => 'Empresa Exemplo', 'situacao_cadastral' => $situacao],
        ]);
    }

    $this->getJson(ESTUDIO.'/ficha/'.$id)->assertOk()
        ->assertJsonPath('dados.resumo.nome', 'Empresa Exemplo')
        ->assertJsonPath('dados.situacao', 'Ativa');
    $this->assertDatabaseCount('pessoa_origens', 1);
    $this->assertDatabaseCount('investigacoes', 0);
    Http::assertNothingSent();
});

it('reúne campos idênticos da Receita e da ficha investigativa sem apagar divergências', function () {
    $cpf = '52998224725';
    $this->postJson(ESTUDIO.'/novo', ['documento' => $cpf, 'finalidade' => 'Conferência de dados cadastrais'])->assertOk();
    $id = DB::table('pessoas')->where('documento', $cpf)->value('id');
    $lote = ConsultaLote::create(['user_id' => $this->admin->id, 'status' => 'concluido', 'total_participantes' => 1]);
    ConsultaResultado::create([
        'consulta_lote_id' => $lote->id,
        'alvo_documento' => $cpf,
        'status' => ConsultaResultado::STATUS_SUCESSO,
        'consultado_em' => now(),
        'resultado_dados' => [
            'cadastro_pf' => ['nome_mae' => 'Nome Teste', 'data_nascimento' => '01/01/1980'],
            'investigativa_cpf' => ['mae' => 'NOME TESTE', 'nascimento' => '02/01/1980', 'profissao' => 'SEM DESCRIÇÃO.'],
            'cadastro_quod' => ['data_nascimento' => '1980-01-01', 'nome' => 'Nome da Quod', 'situacao_origem' => 'Regular'],
            'renda_presumida' => ['fonte_renda' => 'SALÁRIO', 'profissao' => 'ANALISTA'],
        ],
    ]);

    $campos = $this->getJson(ESTUDIO.'/ficha/'.$id)->assertOk()->assertJsonPath('dados.situacao', null)->json('dados.identidade');
    $nascimento = collect($campos)->firstWhere('label', 'Nascimento');
    expect(array_column($nascimento['fontes'], 'origem'))->toBe(['Receita Federal', 'Quod'])
        ->and($nascimento['fontes'][1]['consultado_em'])->toContain('Brasília')
        ->and($nascimento['fontes'][1]['detalhes_url'])->toContain('fonte=cadastro_quod')
        ->and(collect($campos)->firstWhere('label', 'Nome')['valor'])->toBe('Nome da Quod')
        ->and(collect($campos)->firstWhere('label', 'Fonte de renda')['valor'])->toBe('SALÁRIO')
        ->and(collect($campos)->where('label', 'Profissão')->pluck('valor')->all())->toBe(['ANALISTA'])
        ->and(collect($campos)->firstWhere('label', 'Mãe')['fontes'])->toHaveCount(2);
    Http::assertNothingSent();
    expect(collect($campos)->where('label', 'Mãe')->pluck('valor')->all())->toBe(['Nome Teste'])
        ->and(collect($campos)->where('label', 'Nascimento')->pluck('valor')->all())->toBe(['01/01/1980', '02/01/1980']);
});

it('os filtros de Casos alcançam outras páginas e só leem casos da conta', function () {
    $u = $this->admin->id;
    $agora = now();
    foreach (range(1, 42) as $i) {
        $id = DB::table('investigacoes')->insertGetId(['user_id' => $u, 'nome' => $i === 1 ? 'Ação 100%' : 'Caso '.$i,
            'alvo_tipo' => 'documento', 'alvo_documento' => $i === 1 ? '52998224725' : null,
            'alvo_semente' => match ($i) {
                1 => 'ABC1D23',
                2 => '11987654321',
                3 => 'oculto@example.org',
                default => null,
            }, 'updated_at' => $agora]);
        if ($i === 1) {
            $primeiro = $id;
            DB::table('investigacao_painel')->insert(['user_id' => $u, 'investigacao_id' => $id,
                'layout' => json_encode(['tarefa' => 'Apurar quitação', 'situacao' => 'revisar', 'nota' => 'privado'])]);
        }
    }
    DB::table('investigacoes')->insert(['user_id' => User::factory()->create()->id, 'nome' => 'Ação 100% alheia']);

    $url = ESTUDIO.'/lista?modo=casos&page=';
    $this->getJson($url.'1')->assertJsonCount(20, 'casos')->assertJsonPath('total', 42)->assertJsonPath('paginas', 3)
        ->assertJsonMissingPath('casos.0.fichas')->assertJsonMissingPath('casos.0.alvo_semente');
    $this->getJson($url.'3')->assertJsonCount(2, 'casos')->assertJsonPath('casos.1.id', $primeiro)
        ->assertJsonPath('casos.1.placa', 'ABC1D23')->assertJsonMissingPath('casos.1.nota');
    foreach (['acao', '%', 'ABC-1D23', '529.982.247-25', '#'.$primeiro, 'quitacao', '(11) 98765-4321'] as $q) {
        $this->getJson($url.'1&q='.urlencode($q))->assertOk()->assertJsonPath('total', 1);
    }
    $this->getJson($url.'1&q=oculto')->assertOk()->assertJsonPath('total', 0);
    $this->getJson($url.'1&q='.urlencode('📁'))->assertOk()->assertJsonPath('total', 0);
    // A situação "revisar" antiga não esconde o caso nem cria um filtro na lista nova.
    $this->getJson($url.'1&situacao=todos')->assertOk()->assertJsonPath('contagens.todos', 42);
    $this->getJson($url.'1&q=quitacao')->assertJsonPath('casos.0.situacao', 'andamento')
        ->assertJsonPath('casos.0.tarefa', 'Apurar quitação')->assertJsonMissingPath('casos.0.nota');
});

it('lê o resumo sem materializar a rede e edita notas sem perder o quadro', function () {
    $u = $this->admin->id;
    $id = DB::table('investigacoes')->insertGetId(['user_id' => $u, 'nome' => 'Caso de teste',
        'alvo_tipo' => 'documento', 'alvo_documento' => '52998224725']);
    $url = ESTUDIO.'/resumo/'.$id;
    $quadro = ESTUDIO.'/caso/'.$id;
    DB::enableQueryLog();
    // Sem pedir a leitura, a resposta é leve e nada é gravado.
    $response = $this->getJson($url)->assertOk()->assertJsonPath('revisao', 0)
        ->assertJsonMissingPath('rede')->assertJsonMissingPath('historico')->assertJsonCount(0, 'fichas');
    expect($response->headers->get('Cache-Control'))->toContain('private', 'no-store')
        ->and(collect(DB::getQueryLog())->pluck('query')->implode(' '))->not->toContain(
            'for update', 'pessoa_origens', 'investigacao_relacoes', 'consulta_resultados', 'bens_encontrados'
        );
    DB::disableQueryLog();
    // A tela do caso pede a leitura. A marca cria o painel sem mudar a revisão.
    $this->assertDatabaseCount('investigacao_painel', 0);
    $this->getJson($url.'?leitura=1')->assertOk()->assertJsonPath('revisao', 0)->assertJsonPath('leitura.raiz.tipo', 'PF');
    $this->assertDatabaseCount('investigacao_painel', 1);
    $this->assertDatabaseHas('investigacao_painel', ['investigacao_id' => $id, 'user_id' => $u, 'revisao' => 0]);
    $this->putJson($quadro, ['resumo' => true, 'layout' => ['tarefa' => 'Ligar'], 'revisao' => 0])->assertOk();
    $this->postJson($url.'/ligacoes')->assertOk()->assertJsonCount(1, 'fichas')
        ->assertJsonMissingPath('layout')->assertJsonMissingPath('historico');
    $layout = ['tarefa' => 'Ligar', 'posicoes' => ['alvo' => ['x' => 12, 'y' => -10]], 'marcas' => ['a' => 'confirmado']];
    $this->putJson($quadro, ['layout' => $layout, 'revisao' => 1])->assertOk();
    $this->getJson($url)->assertOk()->assertJsonPath('layout.tarefa', 'Ligar')
        ->assertJsonMissingPath('layout.posicoes')->assertJsonMissingPath('layout.marcas');
    $this->putJson($quadro, ['resumo' => true, 'layout' => $layout, 'revisao' => 2])->assertUnprocessable();
    $nota = ['resumo' => true, 'layout' => ['nota' => 'Conferir contrato'], 'revisao' => 2];
    $this->putJson($quadro, $nota)->assertOk();
    $this->putJson($quadro, $nota)->assertConflict();
    $this->postJson($quadro)->assertOk()->assertJsonPath('layout.nota', 'Conferir contrato')
        ->assertJsonPath('layout.tarefa', 'Ligar')->assertJsonPath('layout.posicoes.alvo.y', -10)
        ->assertJsonPath('layout.marcas.a', 'confirmado');
    $this->actingAs(User::factory()->create(['is_admin' => true]));
    $this->getJson($url)->assertNotFound();
    $this->postJson($url.'/ligacoes')->assertNotFound();
    $this->putJson($quadro, $nota)->assertNotFound();
    $this->actingAs(User::factory()->create());
    $this->getJson($url)->assertForbidden();
    $this->postJson($url.'/ligacoes')->assertForbidden();
    Http::assertNothingSent();
});

it('reabre a mesma ficha em dois casos e protege edição concorrente', function () {
    $this->get(ESTUDIO)->assertOk()->assertSee('estudio.js')->assertSee('estudio-particulas.js');
    $this->postJson(ESTUDIO.'/novo', ['documento' => '***982247**'])->assertUnprocessable();
    $this->postJson(ESTUDIO.'/novo', ['documento' => '52998224725'])->assertUnprocessable();
    $dados = ['documento' => '529.982.247-25', 'finalidade' => 'Teste de acesso do titular'];
    $res = $this->postJson(ESTUDIO.'/novo', $dados)->assertOk()->json();
    $url = ESTUDIO.'/caso/'.$res['id'];
    $this->postJson($url)->assertOk();
    $this->postJson(ESTUDIO.'/novo', $dados + ['nome' => 'Segundo caso'])->assertOk();
    $this->assertDatabaseCount('pessoas', 1);
    $this->assertDatabaseCount('investigacao_pessoa', 2);
    $this->assertDatabaseCount('clientes', 0);
    $this->assertDatabaseCount('participantes', 0);
    expect(DB::table('investigacao_pessoa')->where('raiz', true)->count())->toBe(2);
    $this->getJson(ESTUDIO.'/lista?q=982')->assertOk()->assertJsonCount(1, 'pessoas')
        ->assertJsonPath('casos.0.nome', 'Segundo caso')
        ->assertJsonPath('casos.0.fichas', 1)
        ->assertJsonStructure(['casos' => [['updated_at']]]);
    $id = DB::table('pessoas')->value('id');
    $this->getJson(ESTUDIO.'/ficha/'.$id)->assertOk()->assertJsonCount(2, 'origens');
    $this->getJson(ESTUDIO.'/catalogo/'.$id)->assertOk()->assertJsonStructure(['*' => ['chave', 'grupo', 'esfera', 'preco_label', 'marca' => ['nome', 'logo', 'fundo']]]);
    $payload = ['layout' => ['nota' => 'Anotação interna'], 'revisao' => 0];
    $this->putJson($url, $payload)->assertOk();
    $this->putJson($url, $payload)->assertConflict();
    $this->postJson($url)->assertJsonPath('layout.nota', 'Anotação interna');
    $this->actingAs(User::factory()->create(['is_admin' => true]));
    $this->postJson($url)->assertNotFound();
    $this->getJson(ESTUDIO.'/ficha/'.$id)->assertNotFound();
    Http::assertNothingSent();
});
it('liga a ficha do alvo ao caso já na abertura, por qualquer tela', function () {
    // Casos 155 e 156 (23/12/2026) nasceram em POST /app/investigacao e só ganhariam a ficha se
    // alguém os abrisse no Estúdio. Até lá, a pessoa não aparecia no caso nem contava casos.
    app()->instance(\App\Services\Investigacao\FichaCadastralPublica::class, new class extends \App\Services\Investigacao\FichaCadastralPublica
    {
        public function __construct() {}

        public function consultar(string $cnpj): array
        {
            return ['status' => 'indisponivel', 'cnpj' => $cnpj, 'dados' => [], 'consultado_em' => null, 'do_cache' => false];
        }

        public function emCache(string $cnpj): bool
        {
            return false;
        }
    });
    $casos = [
        '52998224725' => $this->postJson('/app/investigacao', ['documento' => '529.982.247-25'])->assertOk()->json('id'),
        '11222333000181' => $this->postJson('/app/investigacao', ['documento' => '11.222.333/0001-81'])->assertOk()->json('id'),
        '19131243000197' => $this->postJson(ESTUDIO.'/novo', ['documento' => '19131243000197'])->assertOk()->json('id'),
    ];
    $porNome = \App\Models\Investigacao::create(['user_id' => $this->admin->id, 'nome' => 'Fulano de Tal',
        'alvo_tipo' => \App\Models\Investigacao::ALVO_NOME, 'alvo_nome' => 'Fulano de Tal']);
    $this->postJson("/app/investigacao/$porNome->id/alvo/definir", ['documento' => '11144477735'])->assertOk();
    $casos['11144477735'] = $porNome->id;

    foreach ($casos as $doc => $caso) {
        $this->getJson(ESTUDIO.'/resumo/'.$caso)->assertOk()->assertJsonCount(1, 'fichas')
            ->assertJsonPath('fichas.0.documento', (string) $doc)->assertJsonPath('fichas.0.raiz', true);
        $this->getJson(ESTUDIO.'/lista?modo=lista&q='.$doc)->assertOk()->assertJsonCount(1, 'pessoas')
            ->assertJsonPath('pessoas.0.casos', 1);
    }
    $this->postJson('/app/investigacao', ['documento' => '52998224725'])->assertOk()->assertJsonPath('id', $casos['52998224725']);
    $this->postJson(ESTUDIO.'/caso/'.$casos['52998224725'])->assertOk();
    $this->assertDatabaseCount('pessoas', 4);
    expect(DB::table('investigacao_pessoa')->where('raiz', true)->count())->toBe(4)
        ->and(DB::table('pessoa_origens')->where(['tipo' => 'caso', 'papel' => 'Alvo'])->count())->toBe(4);
    Http::assertNothingSent();
});
it('só pede a cotação do cartório depois que a abertura do caso grava', function () {
    // Caso 6 (22/12/2026): a trava do job único mora no cache do Postgres. Pedida dentro da
    // transação da abertura com a trava já tomada, o insert abortava a transação (25P02) e o
    // caso respondia 500 sem ligar a ficha.
    \Illuminate\Support\Facades\Queue::fake();
    $cpf = '08403652178';
    $participante = Participante::create(['user_id' => $this->admin->id, 'cliente_id' => donoTeste($this->admin->id), 'documento' => $cpf, 'razao_social' => 'FULANO DE TAL']);
    \App\Models\BemEncontrado::create([
        'user_id' => $this->admin->id, 'participante_id' => $participante->id, 'alvo_tipo' => \App\Models\BemEncontrado::ALVO_PARTICIPANTE,
        'alvo_documento' => $cpf, 'tipo' => \App\Support\Bem::TIPO_IMOVEL_RURAL, 'identificador' => '8f2c-441a',
        'vinculo' => \App\Support\Bem::VINCULO_DETENTOR, 'confianca' => \App\Support\Bem::CONFIANCA_REGISTRO_OFICIAL,
        'descricao' => 'Fazenda Santa Rita', 'uf' => 'MS', 'municipio' => 'CAMPO GRANDE', 'fonte' => 'sigef_detalhes_parcela',
        'consultado_em' => now(), 'detalhes' => ['cartorio' => '1º Registro de Imóveis de Campo Grande', 'matricula' => '45281'],
    ]);
    $caso = \App\Models\Investigacao::create(['user_id' => $this->admin->id, 'nome' => 'Fulano', 'alvo_tipo' => 'documento', 'alvo_documento' => $cpf]);

    DB::transaction(function () use ($caso) {
        $this->postJson(ESTUDIO.'/caso/'.$caso->id)->assertOk()->assertJsonPath('fichas.0.raiz', true);
        \Illuminate\Support\Facades\Queue::assertNotPushed(\App\Jobs\CotarCartoriosRiJob::class);
    });
    \Illuminate\Support\Facades\Queue::assertPushed(\App\Jobs\CotarCartoriosRiJob::class);
    expect(DB::table('investigacao_pessoa')->where(['investigacao_id' => $caso->id, 'raiz' => true])->count())->toBe(1);
});
it('guarda a origem e o cruzamento sem duplicar ao reabrir', function () {
    $cpf = '52998224725';
    $irmao = '11144477735';
    foreach ([$cpf, $irmao] as $doc) {
        $p = Participante::create(['user_id' => $this->admin->id, 'documento' => $doc, 'cliente_id' => donoTeste($this->admin->id), 'razao_social' => 'Teste '.$doc]);
        $dados = ['cadastro_quod' => ['status' => 'Positiva', 'registros' => [['tipo' => 'Telefone', 'contato' => '(11) 98765-4321', 'visto_em' => '03/12/2026']]]];
        if ($cpf === $doc) {
            $dados['investigativa_cpf'] = ['status' => 'Positiva', 'parentes' => [['nome' => 'Irmão Teste', 'cpf' => $irmao, 'parentesco' => 'IRMAO']]];
        } else {
            unset($dados['cadastro_quod']['registros'][0]['visto_em']);
        }
        $l = ConsultaLote::create(['user_id' => $this->admin->id, 'status' => 'concluido', 'total_participantes' => 1]);
        $cr = ConsultaResultado::create(['consulta_lote_id' => $l->id, 'participante_id' => $p->id, 'status' => ConsultaResultado::STATUS_SUCESSO, 'consultado_em' => '2026-12-05 01:20:00', 'resultado_dados' => $dados]);
    }
    $l->update(['fontes_selecionadas' => ['cadastro_quod']]);
    $this->postJson(ESTUDIO.'/sincronizar', ['apos' => 0])->assertOk()->assertJsonPath('mais', false);
    $itens = $this->getJson(ESTUDIO.'/consultas/fichas?q=111.444.777-35')->assertOk()
        ->assertJsonCount(1, 'pessoas')->assertJsonPath('pessoas.0.historico.0.resumo', '1 telefone');
    expect($itens->getContent())->not->toContain('98765-4321');
    $this->actingAs(User::factory()->create(['is_admin' => true]))->getJson(ESTUDIO.'/consultas/fichas?q=11144477735')->assertJsonCount(0, 'pessoas');
    $this->actingAs($this->admin);
    $this->postJson(ESTUDIO.'/sincronizar', ['apos' => 0])->assertOk();
    // Os dois participantes e a empresa própria do dono deles, espelhados pelo gatilho.
    $this->assertDatabaseCount('pessoas', 3);
    $this->assertDatabaseCount('pessoa_origens', 3);
    $res = $this->postJson(ESTUDIO.'/novo', ['documento' => $cpf, 'finalidade' => 'Teste de origem e vínculo'])->assertOk()->json();
    $url = ESTUDIO.'/caso/'.$res['id'];
    DB::flushQueryLog();
    DB::enableQueryLog();
    $this->postJson($url)->assertOk()->assertJsonCount(1, 'pistas')->assertJsonPath('rede.raiz', 'pf_'.$cpf);
    $sql = collect(DB::getQueryLog())->pluck('query');
    DB::disableQueryLog();
    expect($sql->filter(fn ($q) => str_contains($q, 'insert into pessoas (')))->toHaveCount(1)
        ->and($sql->filter(fn ($q) => str_contains($q, 'insert into investigacao_pessoa (')))->toHaveCount(1)
        ->and($sql->filter(fn ($q) => str_contains($q, 'insert into "pessoa_origens"')))->toHaveCount(2);
    $this->getJson(ESTUDIO.'/ficha/'.$res['pessoas']['pf_'.$cpf])->assertOk()->assertJsonPath('p.documento', $cpf)->assertJsonPath('marcas.cadastro_quod.logo', '/images/orgaos/quod-estudio.png');
    $perfil = ESTUDIO.'/perfil/'.$res['pessoas']['pf_'.$cpf];
    $this->postJson($perfil)->assertOk()->assertJsonPath('marcas.cadastro_quod.logo', '/images/orgaos/quod-estudio.png')->assertJsonPath('caso', $res['id'])->assertJsonPath('pessoas.pf_'.$irmao, $res['pessoas']['pf_'.$irmao]);
    $origens = DB::table('pessoa_origens')->count();
    $this->postJson($perfil)->assertOk();
    $this->assertDatabaseCount('pessoa_origens', $origens);
    $link = ['de' => $res['pessoas']['pf_'.$cpf], 'para' => $res['pessoas']['pf_'.$irmao], 'rotulo' => 'Participação a conferir'];
    $this->postJson($url.'/vinculo', $link)->assertOk();
    $this->postJson($url.'/vinculo', $link)->assertOk();
    $this->postJson($url.'/vinculo', array_replace($link, ['para' => 9999999]))->assertNotFound();
    expect(DB::table('investigacao_relacoes')->where('natureza', 'manual')->count())->toBe(1);
    $this->assertDatabaseCount('pessoas', 3);
    expect(DB::table('investigacao_relacoes')->where('natureza', 'cruzamento')->count())->toBe(2);
    $ligacoes = ESTUDIO.'/resumo/'.$res['id'].'/ligacoes';
    $this->postJson($ligacoes)->assertOk()->assertJsonCount(1, 'pistas')->assertJsonCount(2, 'fichas')
        ->assertJsonPath('pistas.0.indicio', true)
        ->assertJsonFragment(['fonte' => 'cadastro_quod', 'data' => '04/12/2026', 'lote' => $l->id])
        ->assertJsonMissingPath('rede.nos.0.meta')->assertJsonMissingPath('historico')
        ->assertJsonFragment(['rotulo' => 'Participação a conferir']);
    $cr->update(['resultado_dados' => ['cadastro_quod' => ['status' => 'Negativa', 'registros' => []]]]);
    $this->postJson($ligacoes)->assertOk()->assertJsonCount(0, 'pistas');
    $this->postJson($url)->assertOk()->assertJsonCount(0, 'pistas');
    expect(DB::table('investigacao_relacoes')->where('natureza', 'cruzamento')->whereNotNull('encerrada_em')->count())->toBe(2);
    Http::assertNothingSent();
});

it('cruza casos diferentes sem ligar o mesmo documento a si próprio no esquema inicial', function () {
    $casos = [];
    foreach (['52998224725', '11144477735'] as $doc) {
        $l = ConsultaLote::create(['user_id' => $this->admin->id, 'status' => 'concluido', 'total_participantes' => 1]);
        $p = Participante::create(['user_id' => $this->admin->id, 'documento' => $doc, 'cliente_id' => donoTeste($this->admin->id), 'razao_social' => 'Teste']);
        ConsultaResultado::create(['consulta_lote_id' => $l->id, 'participante_id' => $p->id, 'status' => ConsultaResultado::STATUS_SUCESSO, 'consultado_em' => now(), 'resultado_dados' => ['cadastro_quod' => ['status' => 'Positiva', 'registros' => [['tipo' => 'Telefone', 'contato' => '11987654321']]]]]);
        $casos[] = $this->postJson(ESTUDIO.'/novo', ['documento' => $doc, 'finalidade' => 'Teste de cruzamento entre casos'])->assertOk()->json();
    }
    expect($casos[0]['pistas'])->toBeEmpty()
        ->and($casos[1]['pistas'][0]['outros_casos'][0]['id'])->toBe($casos[0]['id']);
    DB::table('investigacao_relacoes')->where('investigacao_id', $casos[1]['id'])->where('natureza', 'origem')
        ->update(['evidencia' => DB::raw("jsonb_set(evidencia, '{fontes}', '[\"registradores_matricula\"]')")]);
    $this->postJson(ESTUDIO.'/caso/'.$casos[0]['id'])->assertJsonPath('pistas.0.outros_casos.0.id', $casos[1]['id'])
        ->assertJsonPath('pistas.0.indicio', true);
    Http::assertNothingSent();
});

it('abre perfil sem criar caso e mantém notas e marcas isoladas por conta e revisão', function () {
    $id = DB::table('pessoas')->insertGetId(['user_id' => $this->admin->id, 'documento' => '52998224725']);
    $url = ESTUDIO.'/perfil/'.$id;
    $this->postJson($url)->assertOk()->assertJsonPath('rede.raiz', 'pf_52998224725')->assertJsonPath('caso', null);
    $dados = ['nota' => 'Nota da ficha', 'marcas' => ['info_telefone_demo' => 'confirmado'], 'revisao' => 0];
    $this->putJson($url, $dados)->assertOk()->assertJsonPath('revisao', 1);
    $this->putJson($url, $dados)->assertConflict();
    $this->postJson($url)->assertJsonPath('estado.nota', 'Nota da ficha')->assertJsonPath('estado.marcas.info_telefone_demo', 'confirmado');
    $dados['revisao'] = 1;
    $dados['marcas']['info_telefone_demo'] = 'sem_resposta';
    $this->putJson($url, $dados)->assertOk()->assertJsonPath('tentativas.0.antes', 'confirmado');
    $dados['revisao'] = 2;
    $this->putJson($url, $dados)->assertOk()->assertJsonCount(2, 'tentativas');
    $dados['revisao'] = 3;
    $this->putJson($url, ['tentativa' => 'info_telefone_demo'] + $dados)->assertOk()->assertJsonCount(3, 'tentativas');
    $dados['revisao'] = 4;
    $this->putJson($url, ['desfazer' => true] + $dados)->assertOk()->assertJsonCount(2, 'tentativas');
    $this->postJson($url)->assertJsonPath('estado.tentativas.0.estado', 'sem_resposta');
    $this->putJson($url, ['marcas' => ['x' => 'invalido']] + $dados)->assertUnprocessable();
    $this->getJson(ESTUDIO.'/ficha/'.$id)->assertJsonMissingPath('p.perfil');
    $this->assertDatabaseCount('investigacoes', 0);
    $this->actingAs(User::factory()->create(['is_admin' => true]));
    $this->postJson($url)->assertNotFound();
    $this->putJson($url, $dados)->assertNotFound();
    Http::assertNothingSent();
});

it('entrega o catálogo do Estúdio só ao titular administrador e não executa consultas', function () {
    $this->get(ESTUDIO)->assertOk()->assertSee('estudio-consultas.js')->assertSee('ficha-mascaras.js');
    $r = $this->getJson(ESTUDIO.'/consultas')->assertOk()
        ->assertJsonStructure(['itens' => [['chave', 'nome', 'disponivel', 'preco', 'grupo']], 'minimo', 'precoNome', 'referencia']);
    expect(array_column($r->json('itens'), 'chave'))->toContain('registradores_matricula', 'registradores_certidao', 'confirmacao_veicular', 'titular_telefone', 'busca_cpf_por_nome');
    expect(ConsultaLote::count())->toBe(0);
    Http::assertNothingSent();
    $this->actingAs(User::factory()->create())->getJson(ESTUDIO.'/consultas')->assertForbidden();
});

it('protege a tela e os novos recursos com o mesmo acesso administrativo', function () {
    $this->getJson(ESTUDIO.'/emolumentos')->assertOk()->assertJsonStructure([
        'SP' => ['previa', 'medido_em', 'municipios' => ['CAMPINAS' => ['visualizacao', 'certidao']]],
    ]);
    $this->actingAs(User::factory()->create());
    $this->getJson(ESTUDIO)->assertForbidden();
    $this->getJson(ESTUDIO.'/emolumentos')->assertForbidden();
    $this->getJson(ESTUDIO.'/consultas/fichas')->assertForbidden();
    $this->getJson(ESTUDIO.'/consultas?modo=consumo')->assertForbidden();
    $this->postJson(ESTUDIO.'/caso/1/pessoas', ['pessoa' => 1])->assertForbidden();
});

it('guarda próxima ação e situação sem misturar as fichas de contas distintas', function () {
    $caso = $this->postJson(ESTUDIO.'/novo', ['documento' => '52998224725', 'finalidade' => 'Revisão de contatos', 'tarefa' => 'Conferir endereço'])->assertOk()->json();
    $url = ESTUDIO.'/caso/'.$caso['id'];
    expect($caso['layout']['tarefa'])->toBe('Conferir endereço');
    $outro = User::factory()->create(['is_admin' => true]);
    $externa = $this->actingAs($outro)->postJson(ESTUDIO.'/novo', ['documento' => '11144477735', 'finalidade' => 'Revisão de contatos'])->assertOk()->json();
    $this->actingAs($this->admin)->postJson($url.'/pessoas', ['pessoa' => $externa['fichas'][0]['id']])->assertNotFound();
    $p = $this->postJson(ESTUDIO.'/novo', ['documento' => '11144477735', 'finalidade' => 'Revisão de contatos'])->assertOk()->json('fichas.0.id');
    foreach ([1, 2] as $_) {
        $this->postJson($url.'/pessoas', ['pessoa' => $p])->assertOk()->assertJsonCount(2, 'fichas');
    }
    $payload = ['layout' => ['tarefa' => 'Ligar', 'situacao' => 'revisar', 'nota' => 'Revisar dados'], 'revisao' => $caso['revisao']];
    $this->putJson($url, $payload)->assertOk();
    $this->putJson($url, $payload)->assertConflict();
    $this->postJson($url)->assertJsonPath('layout.nota', 'Revisar dados');
    $lista = $this->getJson(ESTUDIO.'/lista')->assertOk()->json();
    expect(collect($lista['casos'])->firstWhere('id', $caso['id']))->toMatchArray(['tarefa' => 'Ligar', 'situacao' => 'revisar', 'fichas' => 2]);
    expect(collect($lista['pessoas'])->firstWhere('id', $p)['casos'])->toBe(2);
    Http::assertNothingSent();
});

it('oferece as quatro entradas do Estúdio apenas na sidebar do administrador titular', function () {
    $menu = view('autenticado.partials.sidebar')->render();
    $this->actingAs(User::factory()->create());
    $comum = view('autenticado.partials.sidebar')->render();
    foreach (['inicio', 'casos', 'pessoas', 'consultas'] as $aba) {
        $href = 'href="'.ESTUDIO.'#'.$aba.'"';
        expect($menu)->toContain($href);
        expect($comum)->not->toContain($href);
    }
});

it('identifica pessoas por documento sem trocar o nome pela placa ou telefone', function () {
    $lote = ConsultaLote::create(['user_id' => $this->admin->id, 'status' => 'concluido', 'total_participantes' => 4]);
    foreach ([
        ['52998224725', ['cadastro_pf' => ['cpf' => '52998224725', 'nome_civil' => 'Ana Teste']]],
        ['04252011000110', ['razao_social' => 'Empresa Teste', 'confirmacao_veicular' => ['placa' => 'ABC1D23', 'proprietario_documento' => '11144477735', 'proprietario_nome' => 'Bia Teste']]],
        [null, ['titular_telefone' => ['telefone' => '(11) 98765-4321', 'titular_documento' => '12345678909', 'titular_nome' => 'Caio Teste']]],
        ['52998224725', ['titular_telefone' => ['telefone' => '1133334444', 'titular_documento' => '52998224725']]],
    ] as [$doc, $dados]) {
        ConsultaResultado::create(['consulta_lote_id' => $lote->id, 'alvo_documento' => $doc, 'status' => ConsultaResultado::STATUS_SUCESSO, 'consultado_em' => now(), 'resultado_dados' => $dados]);
    }
    $this->postJson(ESTUDIO.'/sincronizar', ['apos' => 0])->assertOk();
    $lista = collect($this->getJson(ESTUDIO.'/lista')->assertOk()->json('pessoas'))->keyBy('documento');
    expect($lista)->toHaveCount(4)
        ->and($lista['52998224725'])->toMatchArray(['nome' => 'Ana Teste'])->not->toHaveKey('telefone')
        ->and($lista['04252011000110'])->toMatchArray(['nome' => 'Empresa Teste'])->not->toHaveKey('placa')
        ->and($lista['11144477735'])->toMatchArray(['nome' => 'Bia Teste'])->not->toHaveKey('placa')
        ->and($lista['12345678909'])->toMatchArray(['nome' => 'Caio Teste'])->not->toHaveKey('telefone');
    Http::assertNothingSent();
});

it('mantém o identificador inicial do caso após descobrir o CPF', function ($tipo, $valor) {
    $caso = $this->postJson(ESTUDIO.'/novo', ['documento' => '52998224725', 'finalidade' => 'Teste de acesso do titular'])->assertOk()->json('id');
    DB::table('investigacoes')->where('id', $caso)->update(['alvo_semente' => $valor]);
    $this->getJson(ESTUDIO.'/lista')->assertOk()->assertJsonPath('casos.0.'.$tipo, $valor)
        ->assertJsonMissingPath('pessoas.0.'.$tipo)
        ->assertJsonMissingPath('casos.0.alvo_semente');
})->with([['placa', 'ABC1D23'], ['telefone', '1133334444']]);

it('lista a identidade do caso mesmo sem documento, sem criar fichas provisórias', function () {
    foreach ([
        ['email', null, 'teste@example.org'],
        ['nome', 'Marina Almeida', null],
        ['razao_social', 'Empresa Exemplo Ltda', null],
        ['placa', null, 'ABC1D23'],
        ['telefone', null, '1133334444'],
    ] as [$tipo, $nome, $semente]) {
        App\Models\Investigacao::create([
            'user_id' => $this->admin->id, 'nome' => 'Caso de teste', 'alvo_tipo' => $tipo,
            'alvo_nome' => $nome, 'alvo_semente' => $semente,
        ]);
    }
    $casos = collect($this->getJson(ESTUDIO.'/lista')->assertOk()->assertJsonCount(0, 'pessoas')->json('casos'))->keyBy('alvo_tipo');
    foreach ($casos as $caso) {
        expect($caso['ficha_id'])->toBeNull();
        $this->postJson(ESTUDIO.'/caso/'.$caso['id'])->assertOk()
            ->assertJsonPath('rede.nos.0.raiz_provisoria', true)->assertJsonCount(0, 'pessoas')->assertJsonCount(0, 'fichas');
    }
    Http::assertNothingSent();
    expect($casos['nome']['alvo_nome'])->toBe('Marina Almeida')
        ->and($casos['razao_social']['alvo_nome'])->toBe('Empresa Exemplo Ltda')
        ->and($casos['placa']['placa'])->toBe('ABC1D23')
        ->and($casos['telefone']['telefone'])->toBe('1133334444');
});

it('abre o quadro local de CPF parcial sem criar a ficha do alvo', function () {
    $caso = App\Models\Investigacao::create([
        'user_id' => $this->admin->id, 'nome' => 'Caso parcial', 'alvo_tipo' => 'cpf_mascarado',
        'alvo_nome' => 'Marina Almeida', 'alvo_documento' => '***009918**',
    ]);
    $this->postJson(ESTUDIO.'/caso/'.$caso->id)->assertOk()
        ->assertJsonPath('rede.nos.0.raiz_provisoria', true)->assertJsonPath('rede.nos.0.documento', null);
    Http::assertNothingSent();
});

it('retorna o nome da ficha da conta sem substituir o título nem a tarefa', function () {
    $this->postJson(ESTUDIO.'/novo', ['documento' => '52998224725', 'nome' => 'Cobrança', 'tarefa' => 'Verificar contrato', 'finalidade' => 'Teste de acesso do titular'])->assertOk();
    DB::table('pessoas')->where('user_id', $this->admin->id)->update(['nome' => 'Maria Almeida']);
    DB::table('pessoas')->insert(['user_id' => User::factory()->create()->id, 'documento' => '52998224725', 'nome' => 'Outra conta']);
    $this->getJson(ESTUDIO.'/lista')->assertOk()->assertJsonPath('casos.0.nome_ficha', 'Maria Almeida')
        ->assertJsonPath('casos.0.ficha_id', DB::table('pessoas')->where('user_id', $this->admin->id)->value('id'))
        ->assertJsonPath('casos.0.nome', 'Cobrança')->assertJsonPath('casos.0.tarefa', 'Verificar contrato');
});

it('mostra no nó principal o nome da ficha da conta, com o documento embaixo', function () {
    // Caso novo pela gaveta: o nome da pessoa vai na abertura e fica só na ficha (`pessoas`).
    $novo = $this->postJson(ESTUDIO.'/novo', ['documento' => '52998224725', 'nome_pessoa' => 'Marina Teles', 'finalidade' => 'Teste do nome no quadro'])
        ->assertOk()->json();
    $raiz = collect($novo['rede']['nos'])->firstWhere('id', 'pf_52998224725');
    expect($raiz['rotulo'])->toBe('Marina Teles')->and($raiz['sub'])->toBe('529.982.247-25');

    // Caso antigo: a ficha ligada já tem o nome, sem migração nenhuma. A ficha de outra conta não vaza.
    $antigo = App\Models\Investigacao::create(['user_id' => $this->admin->id, 'nome' => '111.444.777-35', 'alvo_tipo' => 'documento', 'alvo_documento' => '11144477735']);
    DB::table('pessoas')->insert(['user_id' => User::factory()->create()->id, 'documento' => '11144477735', 'nome' => 'Outra conta']);
    DB::table('pessoas')->insert(['user_id' => $this->admin->id, 'documento' => '11144477735', 'nome' => 'Ana Souza']);
    $raiz = collect($this->postJson(ESTUDIO.'/caso/'.$antigo->id)->assertOk()->json('rede.nos'))->firstWhere('id', 'pf_11144477735');
    expect($raiz['rotulo'])->toBe('Ana Souza')->and($raiz['sub'])->toBe('111.444.777-35');

    // O nome do cadastro da conta continua valendo sobre o da ficha.
    Participante::create(['user_id' => $this->admin->id, 'cliente_id' => donoTeste($this->admin->id), 'documento' => '11144477735', 'razao_social' => 'ANA SOUZA LIMA']);
    $raiz = collect($this->postJson(ESTUDIO.'/caso/'.$antigo->id)->assertOk()->json('rede.nos'))->firstWhere('id', 'pf_11144477735');
    expect($raiz['rotulo'])->toBe('ANA SOUZA LIMA');
    Http::assertNothingSent();
});

it('preserva repetições no histórico, filtra comprovantes e restringe a conta', function () {
    $url = ESTUDIO.'/consultas/historico';
    foreach ([1, 9] as $dias) {
        $lote = ConsultaLote::create(['user_id' => $this->admin->id, 'status' => 'concluido', 'total_participantes' => 1, 'fontes_selecionadas' => ['cadastro_quod']]);
        ConsultaResultado::create([
            'consulta_lote_id' => $lote->id, 'alvo_documento' => '52998224725',
            'status' => 'sucesso', 'consultado_em' => now()->subDays($dias),
            'resultado_dados' => [
                '_alvo_contexto' => ['nome' => 'Marina Exemplo'],
                'protestos' => ['protestos' => [['valor' => 100]]],
                'cadastro_quod' => ['registros' => [['tipo' => 'Telefone', 'contato' => '99999-4567']],
                    'comprovante' => $dias === 9 ? 'https://example.org/privado.pdf' : null],
            ],
        ]);
    }
    $resp = $this->postJson($url)->assertOk()->assertJsonPath('paginas', 1)->assertJsonCount(2, 'itens')
        ->assertJsonCount(2, 'itens.0.fontes')->assertJsonPath('itens.0.total', 2)
        ->assertJsonPath('itens.0.fontes.1.comprovante', null)->assertJsonPath('itens.1.fontes.1.resumo', '1 telefone');
    expect($resp->getContent())->not->toContain('99999-4567', 'privado.pdf');
    expect($resp->json('itens.0.data'))->toBeGreaterThan($resp->json('itens.1.data'));
    $this->postJson($url, ['dias' => 7])->assertJsonCount(1, 'itens');
    $this->postJson($url, ['q' => 'Marina'])->assertJsonCount(2, 'itens');
    $this->postJson($url, ['q' => '529.982.247-25'])->assertJsonCount(2, 'itens');
    $this->postJson($url, ['q' => 'Quod', 'fontes' => ['cadastro_quod'], 'comprovantes' => true])->assertJsonCount(1, 'itens')
        ->assertJsonCount(1, 'itens.0.fontes')->assertJsonPath('itens.0.total', 2)->assertJsonPath('itens.0.fontes.0.chave', 'cadastro_quod');
    $this->postJson($url, ['q' => 'inexistente'])->assertJsonCount(0, 'itens');
    $this->postJson($url, ['dias' => -1])->assertUnprocessable();
    $this->actingAs(User::factory()->create(['is_admin' => true]))->postJson($url)->assertJsonCount(0, 'itens');
    $this->actingAs(User::factory()->create())->postJson($url)->assertForbidden();
    Http::assertNothingSent();
});

it('separa os pedidos em andamento e sem resposta no histórico, sem misturar contas', function () {
    $url = ESTUDIO.'/consultas/historico';
    $pedido = fn ($dono, $status) => ConsultaLote::create(['user_id' => $dono, 'status' => $status, 'total_participantes' => 1, 'fontes_selecionadas' => ['cadastro_quod']]);
    $corre = $pedido($this->admin->id, ConsultaLote::STATUS_PROCESSANDO);
    $vazio = $pedido($this->admin->id, ConsultaLote::STATUS_FINALIZADO);
    $pronto = $pedido($this->admin->id, ConsultaLote::STATUS_FINALIZADO);
    foreach ([[$vazio, 'erro'], [$pronto, 'sucesso']] as [$lote, $status]) {
        ConsultaResultado::create(['consulta_lote_id' => $lote->id, 'alvo_documento' => '52998224725', 'status' => $status, 'consultado_em' => now(),
            'resultado_dados' => ['_alvo_contexto' => ['nome' => 'Marina Exemplo'], 'cadastro_quod' => ['registros' => []]]]);
    }
    $outra = User::factory()->create(['is_admin' => true]);
    $pedido($outra->id, ConsultaLote::STATUS_PROCESSANDO);
    $contagens = ['andamento' => 1, 'prontas' => 1, 'sem_resposta' => 1];

    $geral = $this->postJson($url)->assertOk()->assertJsonPath('contagens', $contagens)->assertJsonCount(1, 'itens')->json('pedidos');
    expect(array_column($geral, 'estado', 'lote'))->toBe([$corre->id => 'andamento', $vazio->id => 'sem_resposta']);
    $this->postJson($url, ['estado' => 'andamento'])->assertJsonCount(0, 'itens')->assertJsonCount(1, 'pedidos')->assertJsonPath('pedidos.0.lote', $corre->id);
    $this->postJson($url, ['estado' => 'sem_resposta'])->assertJsonCount(1, 'pedidos')->assertJsonPath('pedidos.0.nome', 'Marina Exemplo');
    $this->postJson($url, ['estado' => 'prontas'])->assertJsonCount(1, 'itens')->assertJsonMissingPath('pedidos');
    $this->postJson($url, ['q' => 'Pedido '.$vazio->id])->assertJsonCount(0, 'itens')->assertJsonCount(1, 'pedidos');
    $this->postJson($url, ['q' => (string) $pronto->id])->assertJsonCount(1, 'itens');
    $this->postJson($url, ['estado' => 'outro'])->assertUnprocessable();
    $this->actingAs($outra)->postJson($url, ['estado' => 'sem_resposta'])->assertJsonCount(0, 'pedidos')->assertJsonPath('contagens.andamento', 1);
    Http::assertNothingSent();
});

it('leva o município escolhido à revisão da CND municipal e isola as outras fontes', function () {
    Participante::create(['user_id' => $this->admin->id, 'documento' => '19131243000197', 'cliente_id' => donoTeste($this->admin->id), 'razao_social' => 'Teste']);
    foreach (['cnd_municipal', 'cnd_estadual'] as $fonte) {
        $this->followingRedirects()->get("/app/consultas?fonte={$fonte}&documento=19131243000197&uf=SP&municipio=Campinas")
            ->assertOk()
            ->assertSee($fonte === 'cnd_municipal' ? '"imovel":{"uf":"SP","municipio":"Campinas"}' : '"imovel":{"uf":"SP"}', false);
    }
    Http::assertNothingSent();
});

it('sugere a UF apenas uma vez para endereços diretos da ficha', function () {
    $doc = '52998224725';
    $id = DB::table('pessoas')->insertGetId(['user_id' => $this->admin->id, 'documento' => $doc]);
    $p = Participante::create(['user_id' => $this->admin->id, 'documento' => $doc, 'cliente_id' => donoTeste($this->admin->id), 'razao_social' => 'Teste']);
    $lote = ConsultaLote::create(['user_id' => $this->admin->id, 'status' => 'concluido', 'total_participantes' => 1]);
    ConsultaResultado::create([
        'consulta_lote_id' => $lote->id, 'participante_id' => $p->id,
        'status' => ConsultaResultado::STATUS_SUCESSO, 'consultado_em' => now(),
        'resultado_dados' => ['cadastro_quod' => ['status' => 'Positiva', 'registros' => [
            ['tipo' => 'Endereço', 'contato' => 'Rua das Flores, 100 - Centro - Curitiba/PR - CEP 80000-000'],
            ['tipo' => 'Endereço', 'contato' => 'Rua das Palmeiras, 101 - Centro - Curitiba/PR - CEP 80001-000'],
        ]]],
    ]);
    $locais = $this->postJson(ESTUDIO.'/perfil/'.$id)->assertOk()->json('locais');
    expect(collect($locais)->where('chave', 'cnd_estadual')->pluck('uf')->all())->toBe(['PR']);
    Http::assertNothingSent();
});

it('separa o tema do cabeçalho e os acessos de conta e cotas da barra lateral', function () {
    $this->seed(Database\Seeders\SubscriptionPlanSeeder::class);
    $pagina = $this->get(ESTUDIO)->assertOk()
        ->assertSeeInOrder(['id="rail"', 'href="/app/tarefas?estudio=1"', 'href="/app/perfil/equipe?estudio=1"', 'href="/app/planos?estudio=1"',
            'studioPlanLink', 'class="studioBalance"', 'href="/app/investigacao/estudio#conta"', 'aria-label="Meu perfil"', '<span>Meu perfil</span>',
            'method="POST"', 'action="'.route('logout').'"', 'name="_token"', 'type="submit"', 'id="studioLogout"',
            'aria-label="Sair da conta"', '<span>Sair</span>', '</aside>', 'id="studioHeader"', 'id="theme"'], false);
    $pagina->assertSee('data-relogio-cota=', false)->assertSee('estudio-consumo.js');
    expect(str($pagina->getContent())->between('<aside id="rail"', '</aside>')->toString())->not->toContain('Alternar tema', 'studioMeter');
});

it('reserva o selo Indício para pistas sustentadas só por fontes comerciais', function (array $fontes, bool $indicio) {
    expect(App\Services\Investigacao\AcervoInvestigativo::indicio($fontes))->toBe($indicio);
})->with([
    'comercial' => [['cadastro_quod', 'investigativa_cpf'], true],
    'oficial' => [['matricula_inteiro_teor'], false],
    'mista' => [['cadastro_quod', 'matricula_inteiro_teor'], false],
]);

const CARTOES_ESTUDIO = ESTUDIO.'/lista?modo=lista&cartoes=1';

function pessoaAgrupada(int $u, string $doc, string $nome, string $papel, ?int $partida = null, string $fonte = 'investigativa_cpf', string $tipo = 'vinculo'): int
{
    return app(\App\Services\Investigacao\AcervoInvestigativo::class)->registrar($u, $doc, $nome, $tipo, $papel, $fonte, $papel, partida: $partida);
}

it('mostra na lista só quem foi investigado e conta as ligadas à parte', function () {
    $u = $this->admin->id;
    $joao = pessoaAgrupada($u, '52998224725', 'João', 'Consultado', tipo: 'resultado');
    pessoaAgrupada($u, '11144477735', 'Maria', 'Mãe', $joao);
    pessoaAgrupada($u, '19131243000197', 'Atlas', 'Descoberta', tipo: 'caso');
    $this->getJson(CARTOES_ESTUDIO)->assertOk()->assertJsonCount(1, 'pessoas')->assertJsonPath('contagens.todas', 1)
        ->assertJsonPath('contagens.ligadas', 2)->assertJsonPath('pessoas.0.ligados', 1)->assertJsonPath('pessoas.0.investigada', true);
    $this->getJson(ESTUDIO.'/lista?modo=seletor')->assertJsonCount(3, 'pessoas');
    $this->getJson(ESTUDIO.'/lista?modo=lista')->assertJsonCount(3, 'pessoas');
});

it('dá cartão próprio a quem foi consultado, cadastrado, incluído à mão, acompanhado ou é parte de processo', function ($tipo, $papel, $titulo) {
    if ($tipo === 'ativo') {
        $this->mock(\App\Services\Monitoramento\MonitoramentoEstudio::class)->shouldReceive('porDocumento')
            ->andReturn(['52998224725' => ['novidades' => 0, 'desde' => '2026-12-01']]);
    }
    $id = pessoaAgrupada($this->admin->id, '52998224725', 'Ana', $papel, tipo: $tipo);
    $this->getJson(CARTOES_ESTUDIO)->assertJsonPath('pessoas.0.investigada', true);
    $this->getJson(ESTUDIO.'/ficha/'.$id)->assertOk()->assertJsonPath('procedencia.titulo', $titulo);
})->with([
    ['resultado', 'Consultado', 'Consultada por Você'], ['manual', 'Pessoa', 'Cadastrada por Você'],
    ['caso', 'Incluída manualmente', 'Cadastrada por Você'], ['caso', 'Alvo', 'Alvo de Caso'],
    ['ativo', 'Descoberta', 'De Onde Veio'], ['processo', 'Parte', 'Na Sua Carteira de Processos'],
]);

it('leitura de matrícula não transforma o dono em investigado', function () {
    $id = pessoaAgrupada($this->admin->id, '52998224725', 'Ana', 'Proprietária', fonte: 'matricula', tipo: 'resultado');
    $this->getJson(CARTOES_ESTUDIO)->assertJsonCount(0, 'pessoas');
    $this->getJson(ESTUDIO.'/ficha/'.$id)->assertJsonPath('procedencia.titulo', 'De Onde Veio')->assertJsonPath('procedencia.partida', null);
});

it('a busca acha a ligada e diz de quem ela veio', function () {
    $u = $this->admin->id;
    $joao = pessoaAgrupada($u, '52998224725', 'João Silva', 'Consultado');
    $id = pessoaAgrupada($u, '11144477735', 'Maria', 'Mãe', $joao);
    pessoaAgrupada($u, '11144477735', 'Maria', 'Descoberta', tipo: 'caso');
    $this->getJson(CARTOES_ESTUDIO.'&q=Maria&tipo=PF')->assertJsonPath('pessoas.0.investigada', false)
        ->assertJsonPath('pessoas.0.vinculo.texto', 'Mãe de João')->assertJsonPath('contagens.todas', 1);
    $this->getJson(ESTUDIO.'/ficha/'.$id)->assertJsonPath('procedencia.partida.id', $joao)->assertJsonPath('origens.1.partida_id', $joao);
});

it('lista em Só Ligadas quem não tem partida e quem só tem partida ligada', function () {
    $u = $this->admin->id;
    $id = pessoaAgrupada($u, '52998224725', 'João', 'Descoberta', tipo: 'caso');
    pessoaAgrupada($u, '11144477735', 'Maria', 'Mãe', $id);
    $this->getJson(CARTOES_ESTUDIO.'&tipo=ligadas')->assertJsonCount(2, 'pessoas')->assertJsonPath('contagens.ligadas', 2);
});

it('escreve João é Sócio quando a empresa foi achada pelo sócio', function () {
    $u = $this->admin->id;
    $joao = pessoaAgrupada($u, '52998224725', 'João Silva', 'Alvo');
    $id = pessoaAgrupada($u, '19131243000197', 'Atlas', 'Sócio', $joao, 'participacao_societaria');
    $this->getJson(CARTOES_ESTUDIO.'&tipo=ligadas')->assertJsonPath('pessoas.0.vinculo.texto', 'João é Sócio');
    $this->getJson(ESTUDIO.'/ficha/'.$joao.'/ligados')->assertJsonPath('grupos.0.itens.0.papel', 'João é Sócio');
    $this->getJson(ESTUDIO.'/ficha/'.$id)->assertJsonPath('procedencia.vinculo', 'João é Sócio');
});

it('não conta nem mostra ligado de outra conta', function () {
    $u = $this->admin->id;
    $id = pessoaAgrupada($u, '52998224725', 'João', 'Alvo');
    $outro = User::factory()->create()->id;
    $fora = pessoaAgrupada($outro, '52998224725', 'Sigilo', 'Consultado');
    pessoaAgrupada($outro, '11144477735', 'Maria', 'Mãe', $fora);
    $this->getJson(CARTOES_ESTUDIO)->assertJsonPath('pessoas.0.ligados', 0);
    $this->getJson(ESTUDIO.'/ficha/'.$fora.'/ligados')->assertNotFound();
    $this->getJson(ESTUDIO.'/ficha/'.$id.'/ligados')->assertOk()->assertJsonPath('total', 0)->assertJsonPath('grupos', []);
    $this->getJson(ESTUDIO.'/ficha/'.$id)->assertJsonMissing(['partida' => 'Sigilo'])->assertJsonPath('procedencia.partida', null);
});

it('agrupa papéis uma vez e mostra as outras três partidas na ficha', function () {
    $u = $this->admin->id;
    foreach (['52998224725', '19131243000197', '04252011000110', '12345678909'] as $doc) {
        $id = pessoaAgrupada($u, $doc, 'João', 'Alvo');
        $filha = pessoaAgrupada($u, '11144477735', 'Maria', 'Mãe', $id);
        pessoaAgrupada($u, '11144477735', 'Maria', 'Sócia', $id, 'cadastro');
    }
    pessoaAgrupada($u, '52998224725', 'João', 'Pai', $id);
    $r = $this->getJson(ESTUDIO.'/ficha/'.$id.'/ligados')->assertOk()->assertJsonPath('total', 2)
        ->assertJsonPath('grupos.0.chave', 'familia')->assertJsonPath('grupos.0.itens.0.papel', 'Mãe e Sócia')
        ->assertJsonPath('grupos.0.itens.0.outras', 3)->assertJsonPath('grupos.0.itens.1.investigada', true);
    expect(array_sum(array_column($r->json('grupos'), 'total')))->toBe(2);
    $this->getJson(ESTUDIO.'/ficha/'.$filha)->assertJsonPath('procedencia.outras', 3);
});

it('pagina 45 ligados sem repetir e busca documento pontuado e caracteres literais', function () {
    $u = $this->admin->id;
    $id = pessoaAgrupada($u, '52998224725', 'João', 'Consultado');
    for ($i = 1; $i <= 45; $i++) {
        $p = DB::table('pessoas')->insertGetId(['user_id' => $u, 'nome' => $i === 1 ? 'Ana %' : 'Ana', 'documento' => (string) (10000000000 + $i)]);
        DB::table('pessoa_origens')->insert(app(\App\Services\Investigacao\AcervoInvestigativo::class)->origem($u, $p, 'vinculo', '1', 'cadastro', 'Sócia', null, $id));
    }
    $url = ESTUDIO.'/ficha/'.$id.'/ligados';
    $this->getJson($url)->assertJsonCount(3, 'grupos.0.itens')->assertJsonPath('grupos.0.mais', true);
    $ids = [];
    foreach ([1 => 20, 2 => 20, 3 => 5] as $pagina => $n) {
        $r = $this->getJson($url.'?grupo=sociedade&page='.$pagina)->assertJsonCount($n, 'grupos.0.itens');
        array_push($ids, ...array_column($r->json('grupos.0.itens'), 'id'));
    }
    expect(array_unique($ids))->toHaveCount(45);
    foreach (['100.000.000-01', '%25', '_'] as $q) {
        $this->getJson($url.'?q='.$q)->assertJsonPath('total', $q === '_' ? 0 : 1);
    }
});

it('mantém primeira e última consulta, inclusive quando o vínculo chegou depois', function () {
    $u = $this->admin->id;
    $joao = pessoaAgrupada($u, '52998224725', 'João', 'Alvo');
    $id = pessoaAgrupada($u, '11144477735', 'Maria', 'Consultado', tipo: 'resultado');
    DB::table('pessoa_origens')->where(['user_id' => $u, 'pessoa_id' => $id])->update(['created_at' => '2026-11-01 00:30:00']);
    pessoaAgrupada($u, '11144477735', 'Maria', 'Consultado', fonte: 'Segunda', tipo: 'resultado');
    DB::table('pessoa_origens')->where(['user_id' => $u, 'pessoa_id' => $id, 'fonte' => 'Segunda'])->update(['created_at' => '2026-12-01 17:30:00']);
    pessoaAgrupada($u, '11144477735', 'Maria', 'Mãe', $joao);
    $this->getJson(ESTUDIO.'/ficha/'.$id)->assertJsonPath('procedencia.tipo', 'consulta')
        ->assertJsonPath('procedencia.primeira', '2026-11-01T00:30:00+00:00')
        ->assertJsonPath('procedencia.em', '2026-12-01T17:30:00+00:00')
        ->assertJsonPath('procedencia.vinculo', 'Mãe');
    $this->getJson(ESTUDIO.'/ficha/'.$joao.'/ligados')->assertJsonPath('grupos.0.itens.0.consultada', true);
});

it('a empresa da conta conta vinculadas e a busca não muda o grupo do nome pesquisado', function () {
    $this->admin->forceFill(['cpf' => '52998224725', 'cnpj' => null])->save();
    $u = $this->admin->id;
    $id = pessoaAgrupada($u, '52998224725', 'Titular', 'Descoberta', tipo: 'caso');
    pessoaAgrupada($u, '11144477735', 'Maria', 'Compatível', $id, 'nome_compativel');
    pessoaAgrupada($u, '11144477735', 'Maria', 'Proprietária', $id, 'confirmacao_veicular');
    pessoaAgrupada($u, '11144477735', 'Maria', 'Telefone', $id, 'titular_telefone');
    pessoaAgrupada($u, '19131243000197', 'Atlas', 'Empresa', $id, 'nome_compativel');
    pessoaAgrupada($u, '52998224725', 'Titular', 'Origem', $id);
    $this->getJson(CARTOES_ESTUDIO)->assertJsonPath('sua_empresa.ligados', 2)->assertJsonPath('contagens.ligadas', 2);
    $this->getJson(CARTOES_ESTUDIO.'&tipo=ligadas')->assertJsonPath('sua_empresa', null)->assertJsonCount(2, 'pessoas');
    $this->getJson(ESTUDIO.'/ficha/'.$id.'/ligados?q=Maria')->assertJsonPath('total', 1)->assertJsonPath('grupos.0.chave', 'bens_contatos')
        ->assertJsonPath('grupos.0.itens.0.papel', 'Compatível, Proprietária +1');
    $this->getJson(ESTUDIO.'/ficha/'.$id.'/ligados?grupo=outros')->assertJsonCount(1, 'grupos')->assertJsonPath('grupos.0.itens.0.nome', 'Atlas');
});

it('mantém o alvo com link de caso e a origem de vínculo, sem contar a própria pessoa', function () {
    $u = $this->admin->id;
    $caso = \App\Models\Investigacao::create(['user_id' => $u, 'nome' => 'Horizonte', 'alvo_tipo' => 'documento', 'alvo_documento' => '52998224725']);
    $empresa = pessoaAgrupada($u, '19131243000197', 'Atlas', 'Consultado');
    $id = app(\App\Services\Investigacao\AcervoInvestigativo::class)->registrar($u, '52998224725', 'João', 'caso', '1', 'Busca direta', 'Alvo', $caso->id);
    pessoaAgrupada($u, '52998224725', 'João', 'Sócio', $empresa, 'cadastro');
    $this->getJson(ESTUDIO.'/ficha/'.$id)->assertOk()->assertJsonPath('procedencia.caso.id', $caso->id)
        ->assertJsonPath('procedencia.partida.id', $empresa)->assertJsonPath('procedencia.vinculo', 'Sócio');
});

it('agrupa fontes por prioridade e mantém o rótulo da participação em busca por outra origem', function () {
    $u = $this->admin->id;
    $joao = pessoaAgrupada($u, '52998224725', 'João Silva', 'Consultado');
    $atlas = pessoaAgrupada($u, '19131243000197', 'Atlas', 'Sócio', $joao, 'cadastro');
    pessoaAgrupada($u, '19131243000197', 'Atlas', 'Descoberta', tipo: 'caso');
    $this->getJson(CARTOES_ESTUDIO.'&q=Descoberta&tipo=PJ')->assertJsonPath('pessoas.0.id', $atlas)
        ->assertJsonPath('pessoas.0.vinculo.texto', 'João é Sócio')->assertJsonPath('contagens.ligadas', 1);
    $this->getJson(CARTOES_ESTUDIO.'&q=Atlas&tipo=PF')->assertJsonCount(0, 'pessoas')->assertJsonPath('contagens.todas', 1)
        ->assertJsonPath('contagens.PJ', 1)->assertJsonPath('contagens.PF', 0);
});

it('cruza respostas guardadas da conta sem tratar o titular do telefone como identidade do alvo', function () {
    $cpf = '52998224725';
    $titular = User::factory()->create(['is_admin' => false, 'perfil' => User::PERFIL_ESTUDIO]);
    $this->actingAs($titular);
    $id = DB::table('pessoas')->insertGetId(['user_id' => $titular->id, 'documento' => $cpf, 'nome' => 'Marina Prado']);
    $guardar = function (User $conta, string $fonte, array $bloco) use ($cpf) {
        $lote = ConsultaLote::create([
            'user_id' => $conta->id, 'status' => 'concluido', 'total_participantes' => 1, 'fontes_selecionadas' => [$fonte],
        ]);
        ConsultaResultado::create([
            'consulta_lote_id' => $lote->id, 'alvo_documento' => $cpf, 'status' => ConsultaResultado::STATUS_SUCESSO,
            'consultado_em' => now(), 'resultado_dados' => [$fonte => $bloco],
        ]);
    };
    $guardar($titular, 'investigativa_cpf', ['nome' => 'Marina Prado', 'telefones' => [
        ['numero' => '11987654321'], ['numero' => '(11) 98765-4321'],
    ]]);
    $guardar($titular, 'cadastro_quod', ['nome' => 'Marina Prado', 'registros' => [
        ['tipo' => 'Telefone', 'contato' => '(11) 98765-4321'],
    ]]);
    $guardar($titular, 'titular_telefone', [
        'telefone' => '+55 (11) 98765-4321', 'titular_nome' => 'João Silva', 'endereco' => 'Rua das Flores, 17',
    ]);
    $guardar($this->admin, 'investigativa_cpf', ['nome' => 'Ana Teste']);

    $url = ESTUDIO.'/ficha/'.$id;
    $this->getJson($url)->assertOk()
        ->assertJsonCount(1, 'dados.cruzamentos.multi')
        ->assertJsonPath('dados.cruzamentos.multi.0.ocorrencias', 3)
        ->assertJsonCount(1, 'dados.cruzamentos.identidade')
        ->assertJsonPath('dados.cruzamentos.identidade.0.divergencia', false)
        ->assertJsonPath('dados.cruzamentos.identidade.0.valores.0.valor', 'Marina Prado')
        ->assertJsonCount(2, 'dados.cruzamentos.identidade.0.valores.0.fontes');

    // Exercita o mesmo gate da ficha com uma fonte que o extrator reconhece.
    config(['advocacia.fontes_credito_estudio' => ['cadastro_quod']]);
    $this->getJson($url)->assertOk()
        ->assertJsonPath('dados.cruzamentos.identidade', [])
        ->assertJsonPath('dados.cruzamentos.multi.0.ocorrencias', 2)
        ->assertJsonMissing(['fontes' => ['cadastro_quod']]);
    $this->actingAs($this->admin)->getJson($url)->assertNotFound();
    Http::assertNothingSent();
});
