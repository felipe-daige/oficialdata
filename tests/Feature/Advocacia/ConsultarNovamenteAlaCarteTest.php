<?php

use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\MonitoramentoPlano;
use App\Models\Participante;
use App\Models\User;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * "Consultar novamente" no lote À LA CARTE.
 *
 * O modal só sabia vender PLANO. Num lote de fontes (`plano_id` null) nenhuma opção casava com o
 * lote, o `<select>` caía na primeira — a mais barata, **Gratuito R$ 0,00** — e o botão prometia
 * refazer a consulta entregando só o cadastral. Agora o lote à la carte refaz a MESMA seleção.
 */

/**
 * Liga os gates que fazem `chavesDisponiveis()` devolver as fontes pagas — o container de teste
 * neutraliza os toggles de produção, e sem isso TODA fonte cai como `indisponivel` e os cenários
 * de remoção por outro motivo (incompatível/sem entrada) ficariam indistinguíveis.
 *
 * @param  list<string>  $publicas  chaves a liberar em `fontes_publicas_liberadas`
 * @param  list<string>  $pf  chaves a liberar para alvo PF
 */
function ligarFontesPagas(array $publicas = [], array $pf = []): void
{
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'tok-teste');
    config()->set('advocacia.preco_fonte_default', 1.00);
    if ($publicas !== []) {
        config()->set('advocacia.fontes_publicas_liberadas', array_values(array_unique(array_merge(
            (array) config('advocacia.fontes_publicas_liberadas', []), $publicas,
        ))));
    }
    if ($pf !== []) {
        config()->set('advocacia.fontes_pf_liberadas', array_values(array_unique(array_merge(
            (array) config('advocacia.fontes_pf_liberadas', []), $pf,
        ))));
    }
}

/** @return array{0: ConsultaLote, 1: Participante, 2: User} */
function montarLoteFontes(array $fontes, string $documento = '19131243000197', array $contexto = []): array
{
    $user = User::factory()->create();
    $participante = Participante::create([
        'cliente_id' => donoTeste($user->id),
        'user_id' => $user->id, 'documento' => $documento, 'razao_social' => 'PART', 'uf' => 'SP',
    ]);
    $lote = ConsultaLote::create([
        'user_id' => $user->id, 'plano_id' => null,
        'fontes_selecionadas' => $fontes,
        'status' => ConsultaLote::STATUS_CONCLUIDO,
        'total_participantes' => 1, 'creditos_cobrados' => count($fontes), 'tab_id' => 't',
    ]);
    ConsultaResultado::create([
        'consulta_lote_id' => $lote->id,
        'participante_id' => $participante->id,
        'user_id' => $user->id,
        'status' => 'sucesso',
        'consultado_em' => now(),
        'resultado_dados' => array_filter([
            'razao_social' => 'PART',
            '_alvo_contexto' => $contexto ?: null,
        ]),
    ]);

    return [$lote, $participante, $user];
}

/** Abre a tela do lote e devolve o array `reconsultaTudo` que o modal consome. */
function reconsultaTudoDoLote(User $user, ConsultaLote $lote): ?array
{
    $capturado = null;
    test()->actingAs($user)->get("/app/consulta/lote/{$lote->id}")
        ->assertOk()
        ->assertViewHas('reconsultaTudo', function ($r) use (&$capturado) {
            $capturado = $r;

            return true;
        });

    return $capturado;
}

it('lote à la carte refaz a MESMA seleção, não o plano Gratuito de R$ 0,00', function () {
    ligarFontesPagas();
    [$lote, , $user] = montarLoteFontes(['cnd_federal', 'crf_fgts']);

    $r = reconsultaTudoDoLote($user, $lote);

    expect($r['modo'])->toBe('fontes');
    expect($r['fontes'])->toBe(['cnd_federal', 'crf_fgts']);
    expect($r['total_alvos'])->toBe(1);
    // R$ 1,00 × 2 fontes × 1 alvo. O bug entregava R$ 0,00 (primeira opção do <select> de planos).
    expect($r['custo_total_reais'])->toBe(2.0);
    expect($r['preco_por_alvo_reais'])->toBe(2.0);
    // Sem escada de planos no modo fontes — era ela que dava o R$ 0,00.
    expect($r)->not->toHaveKey('planos');
});

it('alvo PF entra na reconsulta e leva a identidade do _alvo_contexto (não re-pede ao usuário)', function () {
    ligarFontesPagas(['certidao_stj'], ['certidao_stj']);
    [$lote, $p, $user] = montarLoteFontes(
        ['certidao_stj'],
        '11144477735',
        ['documento' => '11144477735', 'tipo_pessoa' => 'PF', 'nome' => 'FULANO DE TAL',
            'birthdate' => '1980-05-02', 'nome_mae' => 'MARIA DE TAL', 'uf' => 'SP'],
    );

    $r = reconsultaTudoDoLote($user, $lote);

    // O caminho de plano filtrava `somenteCnpj` e este alvo sumia — o botão nem aparecia.
    expect($r['participante_ids'])->toBe([$p->id]);
    expect($r['dados_pf'])->toHaveCount(1);
    expect($r['dados_pf'][0])->toMatchArray([
        'tipo' => 'participante', 'id' => $p->id,
        'nome' => 'FULANO DE TAL', 'birthdate' => '1980-05-02', 'nome_mae' => 'MARIA DE TAL',
    ]);
});

it('fonte que saiu do catálogo/está pausada é removida e explicada, não reofertada', function () {
    ligarFontesPagas();
    config()->set('consultas.fontes_pausadas', ['crf_fgts']);
    [$lote, , $user] = montarLoteFontes(['cnd_federal', 'crf_fgts']);

    $r = reconsultaTudoDoLote($user, $lote);

    expect($r['fontes'])->toBe(['cnd_federal']);
    expect(collect($r['fontes_removidas'])->firstWhere('chave', 'crf_fgts')['motivo'])->toBe('indisponivel');
    expect($r['custo_total_reais'])->toBe(1.0); // não cobra a que não vai rodar
});

it('fonte que exige entrada extra ausente no contexto sai da lista (voltaria INDISPONÍVEL)', function () {
    ligarFontesPagas(['ibama_autuacoes']);
    // `ibama_autuacoes` exige `ano` (advocacia.requisitos_alvo) e o lote não persistiu esse campo.
    [$lote, , $user] = montarLoteFontes(['cnd_federal', 'ibama_autuacoes']);

    $r = reconsultaTudoDoLote($user, $lote);

    expect($r['fontes'])->toBe(['cnd_federal']);
    // Vocabulário da matriz de aplicabilidade (era `sem_entrada`, regra própria desta tela).
    expect(collect($r['fontes_removidas'])->firstWhere('chave', 'ibama_autuacoes')['motivo'])->toBe('falta_dado');

    // O motivo tem que estar MAPEADO na tela: sem isto o blade cai no fallback e imprime a chave
    // crua ("falta_dado") para o usuário — falha silenciosa que só aparece em produção.
    test()->actingAs($user)->get("/app/consulta/lote/{$lote->id}")
        ->assertSee('precisa de dados extras');
});

it('lote misto reoferece a fonte que roda em PARTE dos alvos, em vez de tirá-la de todos', function () {
    ligarFontesPagas(['quitacao_eleitoral'], ['quitacao_eleitoral']);
    [$lote, , $user] = montarLoteFontes(['cndt', 'quitacao_eleitoral']);

    // Segundo alvo, CPF, no MESMO lote — com a identidade que a fonte PF exige.
    $cpf = Participante::create([
        'cliente_id' => donoTeste($user->id), 'user_id' => $user->id,
        'documento' => '11144477735', 'tipo_documento' => 'PF', 'razao_social' => 'FULANO', 'uf' => 'SP',
    ]);
    ConsultaResultado::create([
        'consulta_lote_id' => $lote->id, 'participante_id' => $cpf->id, 'user_id' => $user->id,
        'status' => 'sucesso', 'consultado_em' => now(),
        'resultado_dados' => ['_alvo_contexto' => [
            'documento' => '11144477735', 'tipo_pessoa' => 'PF',
            'nome' => 'FULANO DE TAL', 'birthdate' => '1980-05-02',
        ]],
    ]);
    $lote->update(['total_participantes' => 2]);

    $r = reconsultaTudoDoLote($user, $lote->fresh());

    // Antes da matriz esta oferta ficava VAZIA: a interseção tirava `cndt` por causa do CPF e
    // `quitacao_eleitoral` por causa do CNPJ, e o botão "Consultar novamente" sumia do lote.
    expect($r['fontes'])->toBe(['cndt', 'quitacao_eleitoral'])
        ->and($r['fontes_removidas'])->toBe([])
        ->and($r['total_alvos'])->toBe(2)
        // Uma célula por alvo, não quatro.
        ->and($r['custo_total_reais'])->toEqual(2.0);
});

it('a mesma fonte VOLTA quando o contexto tem a entrada que ela exige', function () {
    ligarFontesPagas(['ibama_autuacoes']);
    [$lote, , $user] = montarLoteFontes(
        ['ibama_autuacoes'],
        '19131243000197',
        ['documento' => '19131243000197', 'tipo_pessoa' => 'PJ', 'ano' => '2025'],
    );

    $r = reconsultaTudoDoLote($user, $lote);

    expect($r['fontes'])->toBe(['ibama_autuacoes']);
    expect($r['fontes_removidas'])->toBe([]);
});

it('seleção sensível exige declaração NOVA, com a anterior só como sugestão', function () {
    ligarFontesPagas(['antecedentes_pf'], ['antecedentes_pf']);
    // Fonte sensível tem gate próprio (LGPD), além do gate público/PF.
    config()->set('advocacia.fontes_sensiveis.antecedentes_pf', true);
    // Contexto COMPLETO: `antecedentes_pf` exige nome, nascimento, filiação e UF de nascimento
    // (advocacia.requisitos_pf). A oferta passou a julgar também os requisitos PF — antes só
    // olhava `requisitos_alvo`, e reofertava uma fonte PF que voltaria INDISPONÍVEL.
    [$lote, , $user] = montarLoteFontes(
        ['antecedentes_pf'],
        '11144477735',
        [
            'documento' => '11144477735', 'tipo_pessoa' => 'PF', 'nome' => 'FULANO DE TAL',
            'birthdate' => '1980-05-02', 'nome_mae' => 'MARIA DE TAL', 'nome_pai' => 'JOSE DE TAL',
            'uf_nascimento' => 'SP',
        ],
    );
    $lote->update(['sensivel_finalidade' => 'instrucao de defesa no processo 123']);

    $r = reconsultaTudoDoLote($user, $lote->fresh());

    expect($r['requer_finalidade_sensivel'])->toBeTrue();
    expect($r['finalidade_anterior'])->toBe('instrucao de defesa no processo 123');
});

it('lote sem nenhuma fonte reofertável manda o botão para a TELA de consulta, não some', function () {
    ligarFontesPagas();
    config()->set('consultas.fontes_pausadas', ['cnd_federal']);
    [$lote, $p, $user] = montarLoteFontes(['cnd_federal']);

    // 🔴 Antes isto era `toBeNull()` e o botão sumia da tela do lote sem uma linha de explicação,
    // ao lado de um "Comunicar com o suporte" que continuava lá (lote #354 em produção).
    $r = reconsultaTudoDoLote($user, $lote);

    expect($r['modo'])->toBe('tela')
        ->and($r['fontes'])->toBe(['cnd_federal'])
        // Sem preço e sem modal: não há o que cobrar sem a fonte rodar.
        ->and($r)->not->toHaveKey('custo_total_reais');
    expect($r['url'])->toContain('fonte=cnd_federal')
        ->and($r['url'])->toContain('participante%3A'.$p->id);
    expect(collect($r['fontes_removidas'])->firstWhere('chave', 'cnd_federal')['motivo'])->toBe('indisponivel');

    // E a tela renderiza o link, não o modal (que quebraria em `preco_por_alvo_reais`).
    test()->actingAs($user)->get("/app/consulta/lote/{$lote->id}")
        ->assertSee('Consultar novamente')
        ->assertDontSee("modal-reconsulta-{$lote->id}");
});

it('fonte que exige dado de imóvel ausente no contexto cai na TELA com a seleção marcada', function () {
    // Cenário exato do lote #354: `registradores_matricula` gravado antes de o `_alvo_contexto`
    // guardar os `imovel_*`. A matriz zera, e sem o fallback o botão desaparecia.
    ligarFontesPagas(['registradores_matricula'], ['registradores_matricula']);
    [$lote, , $user] = montarLoteFontes(
        ['registradores_matricula'],
        '11144477735',
        ['documento' => '11144477735', 'tipo_pessoa' => 'PF', 'nome' => 'LUCIA', 'uf' => 'MS'],
    );

    $r = reconsultaTudoDoLote($user, $lote);

    expect($r['modo'])->toBe('tela')
        ->and(collect($r['fontes_removidas'])->firstWhere('chave', 'registradores_matricula')['motivo'])
        ->toBe('falta_dado');

    test()->actingAs($user)->get("/app/consulta/lote/{$lote->id}")
        ->assertSee('precisa de dados que este lote não guardou', false);
});

it('lote de PLANO segue no modo plano, com a escada intacta', function () {
    ligarFontesPagas();
    $user = User::factory()->create();
    $participante = Participante::create([
        'cliente_id' => donoTeste($user->id),
        'user_id' => $user->id, 'documento' => '19131243000197', 'razao_social' => 'PART', 'uf' => 'SP',
    ]);
    $lote = ConsultaLote::create([
        'user_id' => $user->id,
        'plano_id' => MonitoramentoPlano::porCodigo('compliance')->id,
        'status' => ConsultaLote::STATUS_CONCLUIDO,
        'total_participantes' => 1, 'creditos_cobrados' => 5, 'tab_id' => 't',
    ]);
    ConsultaResultado::create([
        'consulta_lote_id' => $lote->id, 'participante_id' => $participante->id,
        'user_id' => $user->id, 'status' => 'sucesso', 'consultado_em' => now(),
        'resultado_dados' => ['razao_social' => 'PART'],
    ]);

    $r = reconsultaTudoDoLote($user, $lote);

    expect($r['modo'])->toBe('plano');
    expect($r['planos'])->not->toBeEmpty();
    expect($r)->not->toHaveKey('fontes');
});

it('POST da reconsulta à la carte cobra a seleção inteira e cria lote NOVO', function () {
    Illuminate\Support\Facades\Bus::fake();
    ligarFontesPagas();
    [$lote, $p, $user] = montarLoteFontes(['cnd_federal', 'crf_fgts']);
    app(App\Services\SaldoService::class)->add($user, 100);
    $saldoAntes = app(App\Services\SaldoService::class)->getBalance($user);

    $this->actingAs($user)->postJson(route('app.consulta.nova.fontes.executar'), [
        'participante_ids' => [$p->id],
        'fontes' => ['cnd_federal', 'crf_fgts'],
        'tab_id' => 'tab-reconsulta',
    ])->assertOk();

    expect(ConsultaLote::where('user_id', $user->id)->latest('id')->first()->creditos_cobrados)->toBe(2.0);

    // Lote NOVO: o original permanece no histórico.
    expect(ConsultaLote::where('user_id', $user->id)->count())->toBe(2);
    expect(app(App\Services\SaldoService::class)->getBalance($user->fresh()))->toBe($saldoAntes - 2.0);
});

// ---------------------------------------------------------------------------
// Correções do 2º code review (2026-08-11).
// ---------------------------------------------------------------------------

it('alvo PJ também leva o contexto: fonte com requisito exigido não estoura 422 no Confirmar', function () {
    ligarFontesPagas(['ibama_autuacoes']);
    // `ibama_autuacoes` aceita PF e PJ e exige `ano`. Enquanto `dadosPfDoContexto` pulava alvo PJ,
    // a fonte era oferecida e o executar devolvia 422 "Complete os dados do alvo: ano." em TODO
    // clique em Confirmar — botão que só sabia falhar.
    [$lote, $p, $user] = montarLoteFontes(
        ['ibama_autuacoes'],
        '19131243000197',
        ['documento' => '19131243000197', 'tipo_pessoa' => 'PJ', 'ano' => '2025'],
    );
    app(App\Services\SaldoService::class)->add($user, 100);

    $r = reconsultaTudoDoLote($user, $lote);
    expect($r['dados_pf'])->toHaveCount(1);
    expect($r['dados_pf'][0])->toMatchArray(['tipo' => 'participante', 'id' => $p->id, 'ano' => '2025']);

    Illuminate\Support\Facades\Bus::fake();
    $this->actingAs($user)->postJson(route('app.consulta.nova.fontes.executar'), [
        'participante_ids' => $r['participante_ids'],
        'cliente_ids' => $r['cliente_ids'],
        'fontes' => $r['fontes'],
        'dados_pf' => $r['dados_pf'],
        'cliente_id' => $r['cliente_id'],
        'tab_id' => 'tab-x',
    ])->assertOk();
});

it('o lote refeito herda o cliente do original (não nasce órfão de filtro/rótulo)', function () {
    ligarFontesPagas();
    [$lote, , $user] = montarLoteFontes(['cnd_federal']);
    $lote->update(['cliente_id' => donoTeste($user->id)]);

    $r = reconsultaTudoDoLote($user, $lote->fresh());

    expect($r['cliente_id'])->toBe(donoTeste($user->id));
});

it('preço do modal é somado POR ALVO, não unitário × N', function () {
    ligarFontesPagas();
    [$lote, , $user] = montarLoteFontes(['cnd_federal', 'crf_fgts']);
    // 2º alvo no mesmo lote.
    $outro = Participante::create([
        'cliente_id' => donoTeste($user->id),
        'user_id' => $user->id, 'documento' => '11222333000181', 'razao_social' => 'PART2', 'uf' => 'SP',
    ]);
    ConsultaResultado::create([
        'consulta_lote_id' => $lote->id, 'participante_id' => $outro->id, 'user_id' => $user->id,
        'status' => 'sucesso', 'consultado_em' => now(), 'resultado_dados' => ['razao_social' => 'PART2'],
    ]);

    $r = reconsultaTudoDoLote($user, $lote->fresh());

    expect($r['total_alvos'])->toBe(2);
    expect($r['custo_total_reais'])->toBe(4.0); // 2 fontes × R$ 1,00 × 2 alvos
    expect($r['preco_uniforme'])->toBeTrue();   // sem fonte de preço dinâmico
});

/**
 * "CONSULTADO COM" NO MODAL.
 *
 * A reconsulta reaproveita em SILÊNCIO o `_alvo_contexto` guardado do lote: matrícula, cartório,
 * nascimento, filiação. O usuário confirmava a compra sem ver com que dados ela ia sair — e numa
 * fonte de cartório o emolumento não estorna. O modal é o último ponto em que dá para notar que a
 * matrícula guardada é a errada.
 *
 * A lista sai da MESMA fonte única do card de resultado (App\Support\ParametrosConsulta), para as
 * duas telas não divergirem sobre o mesmo pedido.
 */
it('o modal mostra com que parâmetros a reconsulta vai sair', function () {
    ligarFontesPagas(['ibama_autuacoes']);
    [$lote, , $user] = montarLoteFontes(
        ['ibama_autuacoes'],
        '19131243000197',
        ['documento' => '19131243000197', 'tipo_pessoa' => 'PJ', 'ano' => '2025'],
    );

    $r = reconsultaTudoDoLote($user, $lote);

    expect($r['parametros'])->toHaveCount(1)
        ->and($r['parametros'][0]['valor'])->toBe('2025')
        ->and($r['parametros'][0]['varia'])->toBeFalse();
});

/**
 * Lote endereça N alvos de uma vez. Escrever o valor de um deles como se valesse para o lote
 * inteiro mentiria sobre os outros N-1 — e listar todos viraria uma tabela dentro do modal.
 */
it('parâmetro que diverge entre alvos vira contagem, não o valor de um deles', function () {
    ligarFontesPagas(['ibama_autuacoes']);
    [$lote, , $user] = montarLoteFontes(
        ['ibama_autuacoes'],
        '19131243000197',
        ['documento' => '19131243000197', 'tipo_pessoa' => 'PJ', 'ano' => '2025'],
    );

    $outro = App\Models\Participante::create([
        'cliente_id' => donoTeste($user->id),
        'user_id' => $user->id, 'documento' => '11222333000181', 'razao_social' => 'OUTRO', 'uf' => 'SP',
    ]);
    App\Models\ConsultaResultado::create([
        'consulta_lote_id' => $lote->id,
        'participante_id' => $outro->id,
        'user_id' => $user->id,
        'status' => 'sucesso',
        'consultado_em' => now(),
        'resultado_dados' => ['razao_social' => 'OUTRO', '_alvo_contexto' => [
            'documento' => '11222333000181', 'tipo_pessoa' => 'PJ', 'ano' => '2024',
        ]],
    ]);

    $r = reconsultaTudoDoLote($user, $lote);

    expect($r['total_alvos'])->toBe(2)
        ->and($r['parametros'][0]['varia'])->toBeTrue()
        ->and($r['parametros'][0]['valor'])->toBe('2 valores — um por alvo');
});

/**
 * Fonte que consulta só pelo CPF/CNPJ não endereça por parâmetro nenhum. Caixa vazia com um título
 * não informa nada — o bloco some inteiro, como já faz no card.
 */
it('lote sem parâmetro de endereçamento não ganha o bloco', function () {
    ligarFontesPagas();
    [$lote, , $user] = montarLoteFontes(['cnd_federal', 'crf_fgts']);

    expect(reconsultaTudoDoLote($user, $lote)['parametros'])->toBe([]);
});

/**
 * 🔴 O bloco NUNCA pode carregar credencial. `params()` leva e-mail/senha do portal do ONR e
 * login/senha do GOV.BR; a fonte deste bloco é outra por construção (requisitos de ALVO), e este
 * teste trava isso mesmo que alguém troque a origem por engano — o modal também é tela que o
 * cliente fotografa e manda para o suporte.
 */
it('o bloco não vaza credencial mesmo com o contexto poluído', function () {
    ligarFontesPagas(['ibama_autuacoes']);
    [$lote, , $user] = montarLoteFontes(
        ['ibama_autuacoes'],
        '19131243000197',
        ['documento' => '19131243000197', 'tipo_pessoa' => 'PJ', 'ano' => '2025',
            'senha' => 'sup3r-secreta', 'email' => 'portal@empresa.com.br', 'login_cpf' => '11144477735'],
    );

    $serializado = json_encode(reconsultaTudoDoLote($user, $lote)['parametros']);

    expect($serializado)->not->toContain('sup3r-secreta')
        ->and($serializado)->not->toContain('portal@empresa.com.br')
        ->and($serializado)->not->toContain('11144477735');
});
