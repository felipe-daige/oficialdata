<?php

use App\Models\Account;
use App\Models\Cliente;
use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\User;
use App\Services\Investigacao\FichaPessoa;
use App\Support\Consultas\PrecoOnr;
use App\Support\Monitoramento\LeituraProcessos;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

const VITRINE_ESTUDIO = '/app/investigacao/estudio/consultas';

beforeEach(function () {
    Http::preventStrayRequests();
    Storage::fake('local');
    $this->titular = User::factory()->create(['is_admin' => true]);
    $this->actingAs($this->titular);
});

it('reproduz as prévias de um resultado sem hidratar o conteúdo original nas listas', function () {
    $u = $this->titular->id;
    $arquivo = "comprovantes/$u/2026/12/exemplo.pdf";
    Storage::disk('local')->put($arquivo, 'sintético');
    $lote = ConsultaLote::create(['user_id' => $u, 'status' => 'concluido', 'total_participantes' => 1]);
    $id = ConsultaResultado::create([
        'consulta_lote_id' => $lote->id, 'alvo_documento' => '73000000100', 'status' => 'sucesso', 'consultado_em' => now(),
        'resultado_dados' => [
            '_fontes_meta' => ['fgts' => ['status' => 'ERRO'], 'cadastro_pf' => ['status' => 'SUCESSO']],
            'cadastro_pf' => ['situacao_cadastral' => 'Regular', 'comprovante_arquivo' => $arquivo],
            'cadastro_quod' => ['registros' => [['tipo' => 'Endereço', 'contato' => 'Rua Oculta'], ['tipo' => 'Telefone'], ['tipo' => 'TELEFONE']]],
            'renda_presumida' => ['renda_presumida' => 'Faixa de teste', 'comprovante_arquivo' => 'comprovantes/9999999/arquivo.pdf'],
            'protestos' => ['protestos' => [['cartorio' => 'A'], ['cartorio' => 'B']], 'comprovante' => 'https://example.org/oculto.pdf'],
            'cndt' => ['status' => 'Negativa', 'comprovante_excluido_em' => '2026-12-01', 'comprovante' => 'https://example.org/removido.pdf'],
            'fgts' => ['status' => 'Negativa'], 'pendente' => ['status_consulta' => 'PENDENTE'],
            'outra' => ['status' => 'ERRO'], 'vazio' => [], 'lista' => ['elemento'], 'texto' => 'informação',
            'investigativa_cpf' => ['detalhe' => str_repeat('Conteúdo reservado', 2000)],
        ],
    ])->id;
    $previas = app(FichaPessoa::class);
    $inteiro = ConsultaResultado::findOrFail($id);
    $leve = ConsultaResultado::from('consulta_resultados as r')->where('r.id', $id)
        ->select(['r.id', 'r.consulta_lote_id', 'r.status', 'r.consultado_em'])->selectRaw(FichaPessoa::PREVIAS_ESTUDIO)->firstOrFail();
    $itens = $previas->previasConsulta($u, $leve);
    expect($leve->getAttributes())->not->toHaveKey('resultado_dados')
        ->and($leve->previas_estudio)->not->toContain('Rua Oculta', 'Conteúdo reservado', 'cartorio')
        ->and(array_map(fn ($i) => ['selo' => null] + $i, $itens))->toEqual($previas->previasConsulta($u, $inteiro));
    $porFonte = collect($itens)->keyBy('chave');
    expect($porFonte->get('cadastro_quod')['resumo'])->toBe('1 endereço e 2 telefones')
        ->and($porFonte->get('cadastro_quod')['selo'])->toMatchArray(['estado' => 'achou', 'numero' => '3', 'texto' => 'Contatos'])
        ->and($porFonte->get('protestos')['selo'])->toMatchArray(['estado' => 'at', 'numero' => '2', 'texto' => 'Protestos'])
        ->and($porFonte->get('cndt')['selo'])->toMatchArray(['estado' => 'ok'])
        ->and($porFonte->get('protestos')['resumo'])->toBe('2 Protestos')
        ->and($porFonte->filter(fn ($f) => $f['comprovante'])->keys()->sort()->values()->all())->toBe(['cadastro_pf', 'protestos'])
        ->and($porFonte->keys()->all())->not->toContain('fgts', 'pendente', 'vazio', 'outra', 'texto');

    DB::table('pessoas')->insert(['user_id' => $u, 'documento' => '73000000100', 'nome' => 'Exemplo']);
    // Sem plano e sem fontes, o lote pertence ao Clearance e não aparece em Consultas.
    $this->getJson(VITRINE_ESTUDIO.'/fichas')->assertOk()->assertJsonCount(0, 'pessoas.0.historico');
    $lote->update(['fontes_selecionadas' => ['cadastro_quod', 'protestos']]);
    DB::flushQueryLog();
    DB::enableQueryLog();
    $lista = $this->getJson(VITRINE_ESTUDIO.'/fichas')->assertOk()->assertJsonPath('pessoas.0.historico', $itens);
    $historico = $this->postJson(VITRINE_ESTUDIO.'/historico')->assertOk()->assertJsonMissingPath('indice');
    $consultas = collect(DB::getQueryLog())->pluck('query');
    DB::disableQueryLog();
    expect($consultas->filter(fn ($q) => str_contains($q, 'as previas_estudio')))->toHaveCount(2)
        ->and($consultas->implode(' '))->not->toContain('r.*', '"r".*', 'franquia_consumo_registros')
        ->and($lista->getContent().$historico->getContent())->not->toContain('Rua Oculta', 'Conteúdo reservado', 'oculto.pdf', 'removido.pdf', 'comprovantes/');
    $direto = $this->postJson(VITRINE_ESTUDIO.'/historico', ['indice' => true])->assertOk()->json();
    expect(collect($direto['indice'])->pluck('chave')->all())
        ->toBe(collect($direto['itens'])->pluck('fontes')->collapse()->pluck('chave')->unique()->values()->all());
    expect($direto['indice'][0])->toHaveKeys(['nome', 'marca'])->not->toHaveKeys(['cota', 'preco', 'grupo']);
    Http::assertNothingSent();
});

it('encontra uma fonte retirada só no histórico de quem consultou, sem repor a oferta', function (string $chave, string $nome, string $busca) {
    $lote = ConsultaLote::create([
        'user_id' => $this->titular->id, 'status' => 'concluido', 'total_participantes' => 1, 'fontes_selecionadas' => [$chave],
    ]);
    ConsultaResultado::create([
        'consulta_lote_id' => $lote->id, 'alvo_documento' => '73000000100', 'status' => 'sucesso', 'consultado_em' => now(),
        'resultado_dados' => [$chave => ['status' => 'Positiva', 'total_titulos' => 1], 'inexistente' => ['status' => 'Negativa']],
    ]);

    foreach (['lista', 'indice'] as $modo) {
        $itens = $this->getJson(VITRINE_ESTUDIO.'?modo='.$modo)->assertOk()->json('itens');
        expect(array_column($itens, 'chave'))->not->toContain($chave);
    }
    $this->postJson(VITRINE_ESTUDIO.'/historico', ['indice' => true])->assertOk()
        ->assertJsonCount(1, 'itens.0.fontes')->assertJsonPath('itens.0.fontes.0.chave', $chave)
        ->assertJsonPath('itens.0.fontes.0.nome_historico', $nome)->assertJsonCount(0, 'indice');
    $this->postJson(VITRINE_ESTUDIO.'/historico', ['q' => $busca])->assertOk()
        ->assertJsonPath('itens.0.lote', $lote->id)->assertJsonPath('itens.0.fontes.0.nome_historico', $nome);
    $this->actingAs(User::factory()->create(['is_admin' => true]))
        ->postJson(VITRINE_ESTUDIO.'/historico', ['q' => $busca, 'fontes' => [$chave]])->assertOk()->assertJsonCount(0, 'itens');
    Http::assertNothingSent();
})->with([
    ['cenprot_sp_protestos', 'Protestos em Cartório de São Paulo (CENPROT-SP)', 'cenprot sp'],
    ['protestos_resumo', 'Protestos Nacionais: resumo, sem datas', 'resumo sem datas'],
]);

it('usa no histórico o mesmo índice de busca da vitrine sem cotar fontes nem expor preços', function () {
    $campos = array_flip(['chave', 'nome', 'grupo', 'esfera', 'tipos', 'marca']);
    $esperado = collect($this->getJson(VITRINE_ESTUDIO)->assertOk()->json('itens'))
        ->mapWithKeys(fn ($f) => [$f['chave'] => array_intersect_key($f, $campos)])->all();
    DB::flushQueryLog();
    DB::enableQueryLog();
    $resp = $this->getJson(VITRINE_ESTUDIO.'?modo=indice')->assertOk();
    $consultas = collect(DB::getQueryLog())->pluck('query');
    DB::disableQueryLog();
    expect(collect($resp->json('itens'))->keyBy('chave')->all())->toEqual($esperado)
        ->and($resp->headers->get('Cache-Control'))->toContain('private', 'no-store')
        ->and($consultas->filter(fn ($sql) => str_contains($sql, 'from "users"'))->count())->toBeLessThan(6)
        ->and($consultas->count())->toBeLessThan(35);
    $this->postJson(VITRINE_ESTUDIO.'/historico', ['indice' => 'invalido'])->assertUnprocessable();
    $this->actingAs(User::factory()->create())->postJson(VITRINE_ESTUDIO.'/historico', ['indice' => true])->assertForbidden();
    Http::assertNothingSent();
});

it('preserva a oferta da conta nos atalhos e na lista compacta', function () {
    $vitrine = $this->getJson(VITRINE_ESTUDIO)->assertOk()->json();
    $atalhos = $this->getJson(VITRINE_ESTUDIO.'?modo=atalhos')->assertOk()->json();
    $esperado = collect($vitrine['itens'])->whereIn('chave', [
        'registradores_matricula', 'confirmacao_veicular', 'titular_telefone', 'titular_email', 'busca_cpf_por_nome',
        'registradores_certidao',
    ])->values()->all();
    expect($esperado)->not->toBeEmpty();
    expect($atalhos)->toEqual(array_replace($vitrine, ['itens' => $esperado]));

    // O mesmo recorte de chaves serve a dois contratos. Só a saúde dispensa a oferta.
    $catalogo = app(\App\Services\Advocacia\CatalogoFontesAvulsas::class);
    $chaves = array_column($esperado, 'chave');
    $estados = collect($catalogo->gruposParaStatus($chaves))->pluck('fontes')->flatten(1);
    $cartoes = collect($catalogo->gruposPorChave(auth()->id(), $chaves))->pluck('fontes')->flatten(1);
    expect($estados->pluck('chave')->all())->toEqualCanonicalizing($chaves)
        ->and($estados->first())->not->toHaveKey('preco_cheio')
        ->and($cartoes->first())->toHaveKeys(['estado', 'preco_cheio', 'incluso_no_plano'])
        ->and($catalogo->gruposPorChave(auth()->id(), []))->toBe([]);

    DB::flushQueryLog();
    DB::enableQueryLog();
    $lista = $this->getJson(VITRINE_ESTUDIO.'?modo=lista')->assertOk()->assertJsonMissingPath('referencia')->json('itens');
    $leituras = collect(DB::getQueryLog())->pluck('query');
    DB::disableQueryLog();
    expect($leituras->filter(fn ($sql) => str_contains($sql, 'from "users"'))->count())->toBeLessThan(20);
    $ofertas = static fn ($itens) => collect($itens)->map(fn ($f) => [
        $f['chave'], $f['estado'], $f['preco'], $f['valor'] ?? null, $f['minimo'] ?? false, $f['cota'] ?? null,
        $f['requisitos'] ?? [], $f['pf'] ?? [], $f['tipos'] ?? [],
    ])->all();
    expect($ofertas($lista))->toBe($ofertas($vitrine['itens']));
    $this->getJson(VITRINE_ESTUDIO.'?modo=inexistente')->assertUnprocessable();
    $this->actingAs(User::factory()->create())->getJson(VITRINE_ESTUDIO.'?modo=indice')->assertForbidden();
    Http::assertNothingSent();
});

it('reutiliza cadastros somente dentro da leitura sem transportar a taxa entre contas ou vitrines', function () {
    $outro = User::factory()->create();
    $a = Account::firstOrCreate(['owner_user_id' => $this->titular->id], ['nome' => 'Primeira']);
    $b = Account::firstOrCreate(['owner_user_id' => $outro->id], ['nome' => 'Segunda']);
    $fonte = 'registradores_matricula';
    $taxas = [$a->id => [$fonte => 2.0], $b->id => [$fonte => 3.0]];
    config(['planos.onr.taxas_por_conta' => $taxas]);
    $ler = fn (User $user) => PrecoOnr::condicao($fonte, ['user_id' => $user->id])['taxa'];
    DB::flushQueryLog();
    DB::enableQueryLog();
    LeituraProcessos::durante(function () use ($ler, $outro) {
        expect($ler($this->titular))->toBe(2.0)->and($ler($outro))->toBe(3.0);
        $quantidade = count(DB::getQueryLog());
        expect($ler($this->titular))->toBe(2.0)->and(DB::getQueryLog())->toHaveCount($quantidade);
    });
    $antes = count(DB::getQueryLog());
    config(['planos.onr.taxas_por_conta' => [$a->id => [$fonte => 1.5]]]);
    expect(LeituraProcessos::durante(fn () => $ler($this->titular)))->toBe(1.5)
        ->and(count(DB::getQueryLog()))->toBeGreaterThan($antes);
    DB::disableQueryLog();
    Http::assertNothingSent();
});

it('fichas da consulta vêm das pessoas, sem a empresa própria, a com consulta mais recente primeiro', function () {
    $u = $this->titular->id;
    $pessoa = fn (string $doc, array $extra = []) => DB::table('pessoas')->insertGetId(
        ['user_id' => $u, 'documento' => $doc, 'nome' => $doc, 'created_at' => now()->subDays(10)] + $extra);
    $consultada = $pessoa('52998224725');
    $pessoa('11144477735', ['created_at' => now()->subDay()]);
    $pessoa('11222333000181', ['propria' => true]);
    // Cadastro antigo sem pessoa não entra mais na lista.
    $semPessoa = Cliente::create(['user_id' => $u, 'tipo_pessoa' => 'PF', 'documento' => '123', 'nome' => 'Sem pessoa']);
    $lote = ConsultaLote::create(['user_id' => $u, 'status' => 'concluido', 'total_participantes' => 1,
        'fontes_selecionadas' => ['protestos']]);
    ConsultaResultado::forceCreate(['consulta_lote_id' => $lote->id, 'pessoa_id' => $consultada, 'status' => 'sucesso',
        'consultado_em' => now(), 'resultado_dados' => ['protestos' => ['protestos' => [['cartorio' => 'A']]]]]);

    $lista = $this->getJson(VITRINE_ESTUDIO.'/fichas')->assertOk()->json('pessoas');

    expect(array_column($lista, 'documento'))->toBe(['52998224725', '11144477735'])
        ->and($lista[0]['id'])->toBe($consultada)
        ->and(array_column($lista[0]['historico'], 'chave'))->toBe(['protestos'])
        ->and($lista[1]['historico'])->toBe([]);
});

it('renomear o cliente muda o nome e a busca da ficha', function () {
    $cliente = Cliente::create(['user_id' => $this->titular->id, 'tipo_pessoa' => 'PF',
        'documento' => '52998224725', 'nome' => 'Marina Antiga']);
    $cliente->update(['nome' => 'Helena Nova']);
    $fichas = fn (string $busca) => $this->getJson(VITRINE_ESTUDIO.'/fichas?q='.urlencode($busca))->assertOk()->json('pessoas');

    expect(array_column($fichas('Helena'), 'nome'))->toBe(['Helena Nova'])
        ->and($fichas('Marina'))->toBe([]);
});

it('resultado sem cliente, participante nem pessoa entra na ficha pelo documento consultado', function () {
    $u = $this->titular->id;
    DB::table('pessoas')->insert(['user_id' => $u, 'documento' => '52998224725', 'nome' => 'Exemplo']);
    $lote = ConsultaLote::create(['user_id' => $u, 'status' => 'concluido', 'total_participantes' => 1,
        'fontes_selecionadas' => ['protestos']]);
    $resultado = ConsultaResultado::create(['consulta_lote_id' => $lote->id, 'alvo_documento' => '529.982.247-25',
        'status' => 'sucesso', 'consultado_em' => now(),
        'resultado_dados' => ['protestos' => ['protestos' => [['cartorio' => 'A']]]]]);

    expect($resultado->fresh()->pessoa_id)->toBeNull();
    $lista = $this->getJson(VITRINE_ESTUDIO.'/fichas')->assertOk()->json('pessoas');
    expect(array_column($lista[0]['historico'], 'chave'))->toBe(['protestos']);
});

it('oferece as quatro bases de Crédito Completo só no Estúdio administrativo', function () {
    config([
        'consultas.sollos_ativo' => true,
        'consultas.providers.sollos.token' => 'teste-sintetico',
        'advocacia.fontes_exigem_deposito' => [],
        'advocacia.fontes_publicas_liberadas' => [...config('advocacia.fontes_publicas_liberadas'), 'protestos'],
    ]);
    $catalogo = app(\App\Services\Advocacia\CatalogoFontesAvulsas::class);
    foreach (['PF' => 'credito_score_pf', 'PJ' => 'credito_score_pj'] as $tipo => $score) {
        $itens = collect($this->getJson(VITRINE_ESTUDIO.'?modo=familias&tipo_pessoa='.$tipo)->assertOk()->json())->keyBy('chave');
        expect($itens->only([$score, 'serasa', 'quod_restritivo_acoes', 'protestos']))->toHaveCount(4)
            ->and($itens[$score]['marca']['nome'])->toBe('Boa Vista')
            ->and($itens['serasa']['valor'])->toEqual(9.90)
            ->and($itens->only([$score, 'serasa', 'quod_restritivo_acoes'])->pluck('motivo')->unique()->all())->toBe([true])
            ->and($itens['protestos']['motivo'])->toBeFalse()
            ->and($itens['quod_restritivo_acoes']['valor'])->toEqual(2.99)
            ->and($itens['quod_restritivo_acoes']['cota'])->toBeNull();
    }
    expect($catalogo->chavesDisponiveis())->not->toContain('quod_restritivo_acoes')
        ->and($catalogo->precoDe('quod_restritivo_acoes'))->toBe(2.99);

    $pessoa = User::factory()->create(['is_admin' => false]);
    $this->actingAs($pessoa)->getJson(VITRINE_ESTUDIO.'?modo=familias&tipo_pessoa=PJ')->assertForbidden();
    expect($catalogo->quodAvulsaEstudio($pessoa->id))->toMatchArray(['estado' => 'restrita', 'selecionavel' => false])
        ->and(\App\Support\FonteSensivel::liberada('quod_restritivo_acoes'))->toBeTrue()
        ->and(\App\Support\Kyc\ComposicaoKycEmpresa::fontes(['cobrancas']))->toContain('quod_restritivo_acoes');

    $conta = app(\App\Services\Accounts\AccountService::class)->ensureForOwner($pessoa)->account;
    expect(app(\App\Support\Kyc\PrecoKyc::class)->cotar($conta, ['cobrancas']))->toBe(1.50);
    Http::assertNothingSent();
});

it('agrupa no histórico as bases do pedido pelo total deduplicado no servidor', function () {
    $lote = ConsultaLote::create([
        'user_id' => $this->titular->id, 'status' => 'concluido', 'total_participantes' => 1,
        'fontes_selecionadas' => ['credito_score_pj', 'serasa'],
    ]);
    $divida = ['status' => 'Positiva', 'score' => 12, 'total_registros' => 1,
        'registros' => [['informante' => 'CREDOR MODELO', 'data_debito' => '21/11/2025', 'valor' => 'R$ 884,40']]];
    ConsultaResultado::create([
        'consulta_lote_id' => $lote->id, 'alvo_documento' => '11222333000181', 'status' => 'sucesso', 'consultado_em' => now(),
        'resultado_dados' => ['credito_score_pj' => $divida, 'serasa' => $divida],
    ]);
    $this->postJson(VITRINE_ESTUDIO.'/historico')->assertOk()
        ->assertJsonPath('itens.0.credito_reunido.total', 884.4)
        ->assertJsonPath('itens.0.credito_reunido.quantidade', 1)
        ->assertJsonMissingPath('itens.0.credito_reunido.dividas');
    Http::assertNothingSent();
});
