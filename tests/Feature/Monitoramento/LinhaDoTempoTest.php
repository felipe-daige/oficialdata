<?php

use App\Models\Processo;
use App\Models\ProcessoAlteracao;
use App\Models\ProcessoMovimentacao;
use App\Models\User;
use App\Services\Consultas\Fontes\Advocacia\TjspPrimeiroGrauFonte;
use App\Services\Consultas\Persistencia\PersistenciaProcessos;
use App\Services\Monitoramento\LinhaDoTempoProcesso;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * Trilha de alterações cadastrais + linha do tempo unificada do processo.
 *
 * Spec: docs/produtos/monitoramento-processos/linha-do-tempo.md
 */
beforeEach(function () {
    $this->user = User::factory()->create();
    $this->fonte = new TjspPrimeiroGrauFonte;
    $this->persistencia = app(PersistenciaProcessos::class);
});

function rawPorProcesso(): array
{
    return json_decode(
        file_get_contents(base_path('tests/Fixtures/Consultas/tjsp_primeiro_grau_por_processo.json')),
        true,
    );
}

test('mudanca de vara e de juiz vira trilha — o UPDATE sozinho apagaria a evidencia', function () {
    $raw = rawPorProcesso();
    $this->persistencia->gravar($this->fonte, $raw, $this->user->id);

    $processo = Processo::firstOrFail();
    // Estado anterior: o que o tribunal dizia antes desta varredura.
    $processo->forceFill(['vara' => 'Vara Antiga', 'juiz' => 'Juiz Antigo'])->save();

    $this->persistencia->gravar($this->fonte, $raw, $this->user->id);

    $alteracoes = ProcessoAlteracao::where('processo_id', $processo->id)->get();

    expect($alteracoes)->toHaveCount(2)
        ->and($alteracoes->pluck('campo')->sort()->values()->all())->toBe(['juiz', 'vara']);

    $vara = $alteracoes->firstWhere('campo', 'vara');
    expect($vara->de)->toBe('Vara Antiga')
        ->and($vara->para)->toBe($processo->fresh()->vara)
        ->and($vara->detectada_em)->not->toBeNull();
});

test('primeira captura NAO gera alteracao — ficha nascendo nao e mudanca', function () {
    $this->persistencia->gravar($this->fonte, rawPorProcesso(), $this->user->id);

    expect(ProcessoAlteracao::count())->toBe(0);
});

test('revarredura sem novidade nao gera alteracao — decimal e jsonb nao contam como dirty', function () {
    $raw = rawPorProcesso();
    $this->persistencia->gravar($this->fonte, $raw, $this->user->id);

    // `valor_acao` volta do banco como string do decimal e `polos` como jsonb com ordem própria:
    // sem normalizar, o getDirty() acusaria mudança a cada varredura e a trilha viraria ruído.
    $this->persistencia->gravar($this->fonte, $raw, $this->user->id);
    $this->persistencia->gravar($this->fonte, $raw, $this->user->id);

    expect(ProcessoAlteracao::count())->toBe(0);
});

test('campo que a fonte omitiu nao vira alteracao — omissao nao prova remocao', function () {
    $raw = rawPorProcesso();
    $this->persistencia->gravar($this->fonte, $raw, $this->user->id);
    $processo = Processo::firstOrFail();

    // A fonte para de mandar o juiz nesta varredura. A paginação instável do e-SAJ já provou que
    // ausência ≠ inexistência — anunciar "Juiz mudou para —" seria inventar um fato.
    $registro = &$raw['data'][0]['processos'][0];
    $registro['juiz'] = null;

    $this->persistencia->gravar($this->fonte, $raw, $this->user->id);

    expect(ProcessoAlteracao::where('processo_id', $processo->id)->count())->toBe(0);
});

test('campo que estava vazio e foi preenchido nao vira alteracao', function () {
    $raw = rawPorProcesso();
    $this->persistencia->gravar($this->fonte, $raw, $this->user->id);
    $processo = Processo::firstOrFail();
    $processo->forceFill(['juiz' => null])->save();

    $this->persistencia->gravar($this->fonte, $raw, $this->user->id);

    // Ficha sendo COMPLETADA (campo que a fonte não trazia antes) não é ato do tribunal.
    expect(ProcessoAlteracao::where('campo', 'juiz')->count())->toBe(0);
});

test('valor da acao retificado entra na trilha ja formatado em reais', function () {
    $raw = rawPorProcesso();
    $this->persistencia->gravar($this->fonte, $raw, $this->user->id);
    $processo = Processo::firstOrFail();
    $processo->forceFill(['valor_acao' => 1000.00])->save();

    $this->persistencia->gravar($this->fonte, $raw, $this->user->id);

    $alteracao = ProcessoAlteracao::where('campo', 'valor_acao')->firstOrFail();

    expect($alteracao->de)->toBe('1000.00')
        ->and($alteracao->formatar($alteracao->de))->toBe('R$ 1.000,00')
        ->and($alteracao->rotulo())->toBe('Valor da ação');
});

test('a linha do tempo funde movimentacao, alteracao, peticao, audiencia e marcos em ordem', function () {
    $processo = Processo::create([
        'user_id' => $this->user->id,
        'numero_cnj' => '00419136220068260224',
        'numero_formatado' => '0041913-62.2006.8.26.0224',
        'tribunal' => '8.26',
        'primeira_vez_em' => '2026-01-10 09:00:00',
        // Monitorado: é o cenário em que o marco do acompanhamento existe. Sem assinatura ele não
        // aparece — quem cobre isso é o teste da trava.
        'monitorado' => true,
        'monitorado_desde' => '2026-01-10 09:00:00',
        'distribuicao_em' => '2006-05-02 00:00:00',
        'extras' => [
            'peticoes_diversas' => [['data' => '14/12/2015', 'tipo' => 'Pedido de Suspensão do Processo']],
            'audiencias' => [['data' => '20/03/2026', 'audiencia' => 'Conciliação', 'situacao' => 'Realizada']],
            'historico_classes' => [['data' => '03/05/2012', 'tipo' => 'Correção', 'classe' => 'Execução Fiscal', 'motivo' => '-']],
        ],
    ]);

    ProcessoMovimentacao::create([
        'processo_id' => $processo->id,
        'data' => '2026-05-10',
        'texto' => 'Conclusos para Sentença',
        'hash' => ProcessoMovimentacao::hashDe('2026-05-10', 'Conclusos para Sentença'),
        'tier' => 'CRITICO',
        'detectada_em' => now(),
    ]);

    ProcessoAlteracao::create([
        'processo_id' => $processo->id,
        'campo' => 'vara',
        'de' => 'Vara Antiga',
        'para' => 'Vara Nova',
        'detectada_em' => '2026-04-01 10:00:00',
    ]);

    $linha = app(LinhaDoTempoProcesso::class)->montar($processo->fresh());

    expect($linha->pluck('tipo')->all())->toBe([
        'movimentacao',  // 10/05/2026
        'alteracao',     // 01/04/2026
        'audiencia',     // 20/03/2026
        'marco',         // 10/01/2026 — começamos a acompanhar
        'marco',         // 10/01/2026 — descoberta
        'peticao',       // 14/12/2015
        'classe',        // 03/05/2012
        'marco',         // 02/05/2006 — distribuição
    ]);

    // A ordem dos dois marcos do mesmo dia não é acidente: descobrir vem antes de assinar, então
    // o acompanhamento fica ACIMA da descoberta. Quem decide isso é `posicionarAcompanhamento()`,
    // e não o peso — dentro do dia a data do ato não compara com o instante da assinatura.
    expect($linha->slice(3, 2)->pluck('titulo')->all())->toBe([
        'Começamos a acompanhar este processo',
        'Encontramos este processo',
    ]);

    // O marco do acompanhamento é o único evento NOSSO da trilha — a fronteira entre o histórico
    // herdado da fonte e o que passamos a garantir. Ganha a cor do badge "Monitorado", não o cinza
    // dos demais marcos (a distribuição segue cinza).
    $acompanhamento = $linha->firstWhere('titulo', 'Começamos a acompanhar este processo');
    $distribuicao = $linha->firstWhere('titulo', 'Distribuição do processo');

    expect($acompanhamento['cor'])->toBe(LinhaDoTempoProcesso::COR_ACOMPANHAMENTO)
        ->and($acompanhamento['destaque'])->toBeTrue()
        ->and($acompanhamento['badge'])->toBe('Início do acompanhamento')
        ->and($distribuicao['cor'])->toBe(LinhaDoTempoProcesso::GRUPOS['marco']['cor'])
        ->and($distribuicao)->not->toHaveKey('destaque');

    $contagens = app(LinhaDoTempoProcesso::class)->contagens($linha);
    expect($contagens['prazo'])->toBe(1)
        // Reclassificação do tribunal entra no MESMO grupo do diff cadastral: é a mesma natureza,
        // só que já datada pela fonte.
        ->and($contagens['alteracao'])->toBe(2)
        ->and($contagens['peticao'])->toBe(1)
        ->and($contagens['marco'])->toBe(3);
});

test('titulo da movimentacao corta o teor — a trilha nao pode virar paredao de texto', function () {
    $processo = Processo::create([
        'user_id' => $this->user->id,
        'numero_cnj' => '00419136220068260224',
        'tribunal' => '8.26',
    ]);

    ProcessoMovimentacao::create([
        'processo_id' => $processo->id,
        'data' => '2026-05-10',
        'texto' => 'Remetido ao DJE Relação: 0246/2026 Teor do ato: Vistos. '.str_repeat('lorem ipsum ', 40),
        'hash' => 'h1',
        'tier' => 'RELEVANTE',
        'detectada_em' => now(),
    ]);

    $evento = app(LinhaDoTempoProcesso::class)->montar($processo->fresh())->first();

    expect($evento['titulo'])->toBe('Remetido ao DJE')
        // O teor completo continua disponível — o corte é do TÍTULO, não do dado.
        ->and($evento['texto'])->toContain('Teor do ato');
});

test('a tela desenha a trilha unica com filtro por tipo', function () {
    $processo = Processo::create([
        'user_id' => $this->user->id,
        'numero_cnj' => '00419136220068260224',
        'numero_formatado' => '0041913-62.2006.8.26.0224',
        'tribunal' => '8.26',
        'primeira_vez_em' => now(),
        'extras' => ['peticoes_diversas' => [['data' => '11/03/2015', 'tipo' => 'Pedido de Substituição de CDA']]],
    ]);

    ProcessoAlteracao::create([
        'processo_id' => $processo->id,
        'campo' => 'vara',
        'de' => '1ª Vara de Execuções Fiscais',
        'para' => '2ª Vara de Execuções Fiscais',
        'detectada_em' => now(),
    ]);

    $this->actingAs($this->user)->get("/app/processos/{$processo->id}")
        ->assertOk()
        ->assertSee('Linha do tempo')
        // Petição segue visível — agora dentro da trilha, não num bloco à parte.
        ->assertSee('Pedido de Substituição de CDA')
        ->assertSee('Vara mudou')
        ->assertSee('2ª Vara de Execuções Fiscais')
        // Chips do filtro, com a contagem de cada grupo.
        ->assertSee('Alterações (1)')
        ->assertSee('Petições (1)')
        ->assertSee('filtrarLinhaTempo', false);
});

test('chip de grupo vazio nao aparece — contagem zero promete conteudo inexistente', function () {
    $processo = Processo::create([
        'user_id' => $this->user->id,
        'numero_cnj' => '00419136220068260224',
        'tribunal' => '8.26',
        'primeira_vez_em' => now(),
    ]);

    $this->actingAs($this->user)->get("/app/processos/{$processo->id}")
        ->assertOk()
        ->assertDontSee('Audiências (0)')
        ->assertDontSee('Petições (0)');
});

// ── Descoberta × acompanhamento × trava ─────────────────────────────────────────

/**
 * `primeira_vez_em` é DESCOBERTA (a busca paga achou o processo) e `monitorado_desde` é
 * ACOMPANHAMENTO (o usuário assinou). Eram a mesma linha até 2026-08-03, e por isso todo processo
 * do acervo — inclusive os nunca assinados — exibia "Começamos a acompanhar este processo".
 */
function processoDaTrilha(int $userId, array $extra = []): Processo
{
    return Processo::create(array_merge([
        'user_id' => $userId,
        'numero_cnj' => '00419136220068260224',
        'numero_formatado' => '0041913-62.2006.8.26.0224',
        'tribunal' => '8.26',
        'primeira_vez_em' => '2026-01-10 09:00:00',
        'ultima_verificacao_em' => '2026-06-20 08:00:00',
    ], $extra));
}

test('processo NAO monitorado tem descoberta e trava, nunca acompanhamento', function () {
    $linha = app(LinhaDoTempoProcesso::class)->montar(processoDaTrilha($this->user->id));

    $descoberta = $linha->firstWhere('badge', 'Descoberta');
    $trava = $linha->firstWhere('tipo', 'trava');

    expect($descoberta)->not->toBeNull()
        ->and($descoberta['data']->format('Y-m-d'))->toBe('2026-01-10')
        // A mentira que este teste existe para impedir.
        ->and($linha->firstWhere('badge', 'Início do acompanhamento'))->toBeNull()
        ->and($trava)->not->toBeNull()
        ->and($trava['badge'])->toBe('Sem monitoramento')
        // Ancorada na ÚLTIMA LEITURA, não em `now()`: a trava marca até onde se sabe, e `now()`
        // faria a fronteira andar sozinha todo dia fingindo leitura que não houve.
        ->and($trava['data']->format('Y-m-d'))->toBe('2026-06-20')
        ->and($trava['numero_cnj'])->toBe('00419136220068260224');
});

test('processo monitorado tem acompanhamento na data da ASSINATURA, e nenhuma trava', function () {
    $linha = app(LinhaDoTempoProcesso::class)->montar(processoDaTrilha($this->user->id, [
        'monitorado' => true,
        // Assinado meses DEPOIS de descoberto — é o caso que prova que as duas datas são
        // independentes. Datar o acompanhamento pela descoberta creditaria meses de vigilância
        // que ninguém prestou.
        'monitorado_desde' => '2026-05-03 14:00:00',
    ]));

    $acompanhamento = $linha->firstWhere('badge', 'Início do acompanhamento');

    expect($acompanhamento['data']->format('Y-m-d'))->toBe('2026-05-03')
        ->and($acompanhamento['cor'])->toBe(LinhaDoTempoProcesso::COR_ACOMPANHAMENTO)
        ->and($linha->firstWhere('badge', 'Descoberta')['data']->format('Y-m-d'))->toBe('2026-01-10')
        // Assinou: a trilha continua, então não há fronteira a declarar.
        ->and($linha->firstWhere('tipo', 'trava'))->toBeNull();
});

test('parar de monitorar NAO retoma a trilha que a assinatura ja entregou', function () {
    // O que a assinatura trouxe foi comprado E exibido. Enquanto a trava só conhecia a borda da
    // descoberta, desligar o monitoramento engolia meses de trilha já lida de volta para dentro do
    // cartão "Assine para ver" — vender de novo o que já tinha sido entregue.
    $processo = processoDaTrilha($this->user->id, [
        'monitorado' => false,
        'monitorado_desde' => '2026-02-01 10:00:00',
        'monitorado_ate' => '2026-06-01 10:00:00',
    ]);

    // Dentro da janela paga: continua aberta, com teor.
    ProcessoMovimentacao::create([
        'processo_id' => $processo->id, 'data' => '2026-03-15', 'texto' => 'Decisão proferida na vigência',
        'hash' => ProcessoMovimentacao::hashDe('2026-03-15', 'paga'),
        'tier' => ProcessoMovimentacao::TIER_CRITICO, 'detectada_em' => '2026-03-15 06:00:00',
    ]);
    // Chegou DEPOIS do fim (de carona): esta sim é a que o usuário ainda não comprou.
    ProcessoMovimentacao::create([
        'processo_id' => $processo->id, 'data' => '2026-06-10', 'texto' => 'Sentença publicada',
        'hash' => ProcessoMovimentacao::hashDe('2026-06-10', 'posterior'),
        'tier' => ProcessoMovimentacao::TIER_CRITICO, 'detectada_em' => '2026-06-10 06:00:00',
    ]);

    $linha = app(LinhaDoTempoProcesso::class)->montar($processo->fresh());
    $cartao = $linha->firstWhere('tipo', 'travado');

    expect($linha->firstWhere('titulo', 'Decisão proferida na vigência'))->not->toBeNull()
        ->and($linha->firstWhere('titulo', 'Sentença publicada'))->toBeNull()
        ->and($cartao['quantas'])->toBe(1);

    // O teor da travada não vai para o DOM, e o da paga vai — a trava é ausência de dado, não
    // dado escondido.
    $this->actingAs($this->user)->get("/app/processos/{$processo->id}")
        ->assertSee('Decisão proferida na vigência')
        ->assertDontSee('Sentença publicada');
});

test('alteracao cadastral da vigencia tambem fica aberta depois de parar', function () {
    $processo = processoDaTrilha($this->user->id, [
        'monitorado' => false,
        'monitorado_desde' => '2026-02-01 10:00:00',
        'monitorado_ate' => '2026-06-01 10:00:00',
    ]);

    ProcessoAlteracao::create([
        'processo_id' => $processo->id, 'campo' => 'vara', 'de' => '1ª Cível', 'para' => '3ª Cível',
        'detectada_em' => '2026-03-15 06:00:00',
    ]);

    $evento = app(LinhaDoTempoProcesso::class)->montar($processo->fresh())
        ->firstWhere('titulo', 'Vara mudou');

    // O `de → para` é justamente o que o cartão travado existe para esconder: se ele aparece, a
    // alteração ficou aberta.
    expect($evento)->not->toBeNull()
        ->and($evento['para'])->toBe('3ª Cível');
});

test('desligar o monitoramento carimba ate onde a cobertura foi paga', function () {
    $processo = processoDaTrilha($this->user->id, [
        'monitorado' => true,
        'monitorado_desde' => '2026-02-01 10:00:00',
    ]);

    app(\App\Services\Monitoramento\MonitorarProcessoService::class)->desativar($processo);

    // Sem o carimbo a regra acima não tem em que se apoiar — o marco d'água é o que sustenta a
    // frase "o acervo e a timeline ficam, o usuário pagou por eles".
    expect($processo->fresh()->monitorado_ate)->not->toBeNull()
        ->and($processo->fresh()->monitorado)->toBeFalse();
});

test('a fronteira do acompanhamento fica ACIMA do ato do MESMO dia que ja estava lido', function () {
    // O caso real do processo 155: certidão do dia 19 lida às 20h (de carona), assinatura às
    // 23h26 do mesmo dia. A trilha ordena por DATA DO ATO e desempata o dia por relevância, então
    // a certidão (grupo `prazo`, peso 0) caía acima do marco (`marco`, peso 6) — e a tela dizia
    // que o monitoramento pegou uma certidão que já estava aqui antes de o usuário pagar.
    $processo = processoDaTrilha($this->user->id, [
        'monitorado' => true,
        'monitorado_desde' => '2026-06-20 23:26:00',
    ]);

    ProcessoMovimentacao::create([
        'processo_id' => $processo->id,
        'data' => '2026-06-20',
        'texto' => 'Certidão de Publicação Expedida',
        'hash' => ProcessoMovimentacao::hashDe('2026-06-20', 'certidao'),
        'tier' => ProcessoMovimentacao::TIER_CRITICO,
        'detectada_em' => '2026-06-20 20:00:00',
    ]);

    // Chegou DEPOIS da assinatura, no mesmo dia: esta o monitoramento entregou de fato, e por isso
    // fica acima do marco.
    ProcessoMovimentacao::create([
        'processo_id' => $processo->id,
        'data' => '2026-06-20',
        'texto' => 'Conclusos para Despacho',
        'hash' => ProcessoMovimentacao::hashDe('2026-06-20', 'conclusos'),
        'tier' => ProcessoMovimentacao::TIER_CRITICO,
        'detectada_em' => '2026-06-21 06:00:00',
    ]);

    $titulos = app(LinhaDoTempoProcesso::class)->montar($processo->fresh())->pluck('titulo')->all();

    expect(array_slice($titulos, 0, 3))->toBe([
        'Conclusos para Despacho',
        'Começamos a acompanhar este processo',
        'Certidão de Publicação Expedida',
    ]);
});

test('o que a assinatura destravou entra marcado como novo, mesmo detectado antes da ultima visita', function () {
    // Sem assinatura o teor destas duas vivia dentro do cartão travado — o usuário ESTEVE na tela
    // e não leu nenhuma. Pelo critério de `visto_em` sozinho elas voltavam cinzas, indistinguíveis
    // do histórico, justamente na volta que a compra pagou.
    $processo = processoDaTrilha($this->user->id, [
        'monitorado' => true,
        'monitorado_desde' => '2026-06-20 23:26:00',
        'visto_em' => '2026-06-20 22:00:00',
    ]);

    ProcessoMovimentacao::create([
        'processo_id' => $processo->id, 'data' => '2026-06-19', 'texto' => 'Decisão proferida',
        'hash' => ProcessoMovimentacao::hashDe('2026-06-19', 'destravada'),
        'tier' => ProcessoMovimentacao::TIER_CRITICO, 'detectada_em' => '2026-06-19 06:00:00',
    ]);
    // RUÍDO nunca travou, então nunca esteve escondido: marcá-lo seria destaque falso.
    ProcessoMovimentacao::create([
        'processo_id' => $processo->id, 'data' => '2026-06-18', 'texto' => 'Certidão de Remessa',
        'hash' => ProcessoMovimentacao::hashDe('2026-06-18', 'ruido'),
        'tier' => ProcessoMovimentacao::TIER_RUIDO, 'detectada_em' => '2026-06-18 06:00:00',
    ]);
    // Veio NA descoberta: foi entregue pela busca, sempre esteve aberta e já foi lida.
    ProcessoMovimentacao::create([
        'processo_id' => $processo->id, 'data' => '2026-01-09', 'texto' => 'Juntada de petição',
        'hash' => ProcessoMovimentacao::hashDe('2026-01-09', 'base'),
        'tier' => ProcessoMovimentacao::TIER_RELEVANTE, 'detectada_em' => '2026-01-10 09:00:00',
    ]);

    $eventos = app(LinhaDoTempoProcesso::class)
        ->montar($processo->fresh(), vistoEm: $processo->visto_em)
        ->keyBy('titulo');

    expect($eventos['Decisão proferida']['nova'])->toBeTrue()
        ->and($eventos['Decisão proferida']['nova_por_assinatura'])->toBeTrue()
        ->and($eventos['Certidão de Remessa']['nova'])->toBeFalse()
        ->and($eventos['Juntada de petição']['nova'])->toBeFalse();

    // Vale UMA volta: `show()` carimba `visto_em` a cada render, e no próximo o destaque some —
    // como some qualquer "novo" depois de lido. Destaque que não apaga vira decoração.
    $depois = app(LinhaDoTempoProcesso::class)
        ->montar($processo->fresh(), vistoEm: \Illuminate\Support\Carbon::parse('2026-06-20 23:30:00'))
        ->keyBy('titulo');

    expect($depois['Decisão proferida']['nova'])->toBeFalse();
});

test('a trava fica no TOPO do proprio dia — fronteira que vem depois nao delimita nada', function () {
    $processo = processoDaTrilha($this->user->id, ['ultima_verificacao_em' => '2026-06-20 08:00:00']);

    // Movimentação CRÍTICA no mesmo dia da leitura: é o grupo de maior peso da trilha, e sem o
    // peso explícito da trava ela apareceria acima da fronteira.
    //
    // `detectada_em` = a descoberta: assim ela é linha de base e NÃO entra na trava comercial —
    // este teste mede a ordenação da fronteira, não a da oferta (que tem teste próprio abaixo).
    ProcessoMovimentacao::create([
        'processo_id' => $processo->id,
        'data' => '2026-06-20',
        'texto' => 'Conclusos para Sentença',
        'hash' => ProcessoMovimentacao::hashDe('2026-06-20', 'Conclusos para Sentença'),
        'tier' => 'CRITICO',
        'detectada_em' => '2026-01-10 09:00:00',
    ]);

    expect(app(LinhaDoTempoProcesso::class)->montar($processo->fresh())->first()['tipo'])->toBe('trava');
});

// ── Trava comercial: novidade que existe e não foi comprada ─────────────────────
//
// O produto é UM processo. A consulta é por parte e devolve até 25 pelo mesmo preço, então sem esta
// trava quem assina 3 lê a movimentação de 29 e não tem motivo para assinar o resto.

test('movimentacao que chegou DEPOIS da descoberta em processo sem assinatura tem o teor escondido', function () {
    $processo = processoDaTrilha($this->user->id);

    ProcessoMovimentacao::create([
        'processo_id' => $processo->id,
        'data' => '2026-06-19',
        'texto' => 'Sentença de procedência publicada — prazo de 15 dias',
        'hash' => ProcessoMovimentacao::hashDe('2026-06-19', 'Sentença publicada'),
        'tier' => 'CRITICO',
        'prazo_inicio_em' => '2026-06-23',
        // Meses depois da descoberta (2026-01-10) ⇒ veio de varredura, não da busca paga.
        'detectada_em' => '2026-06-20 06:00:00',
    ]);

    $linha = app(LinhaDoTempoProcesso::class)->montar($processo->fresh());
    $cartao = $linha->firstWhere('tipo', 'travado');

    expect($cartao)->not->toBeNull()
        ->and($cartao['quantas'])->toBe(1)
        ->and($cartao['titulo'])->toBe('1 movimentação nova neste processo')
        // A EXISTÊNCIA do prazo é dita (é o que converte e o que evita perda); a data, não.
        ->and($cartao['tem_prazo'])->toBeTrue()
        ->and($cartao['texto'])->toContain('abre PRAZO')
        ->and($cartao['texto'])->not->toContain('23/06')
        // Datado no ATO, não na detecção: "andou quando?" é a pergunta que faz assinar.
        ->and($cartao['data']->format('Y-m-d'))->toBe('2026-06-19')
        // É a MANCHETE e a ÚNICA oferta: a trava não é emitida quando existe cartão travado.
        // Dois cards vermelhos em sequência com dois botões para a mesma compra era o defeito que
        // o render de verificação expôs — o usuário para de ler e vai procurar a diferença.
        ->and($linha->first()['tipo'])->toBe('travado')
        ->and($linha->where('tipo', 'trava'))->toHaveCount(0);

    // O teor NUNCA sai pelo lado: nenhum evento da trilha carrega o texto da movimentação travada.
    expect($linha->pluck('texto')->filter()->implode(' '))->not->toContain('procedência');
});

test('o que veio NA descoberta continua aberto — foi entregue pela busca que ele pagou', function () {
    $processo = processoDaTrilha($this->user->id);

    ProcessoMovimentacao::create([
        'processo_id' => $processo->id,
        'data' => '2026-01-05',
        'texto' => 'Petição inicial protocolada',
        'hash' => ProcessoMovimentacao::hashDe('2026-01-05', 'Petição inicial protocolada'),
        'tier' => 'RELEVANTE',
        'detectada_em' => '2026-01-10 09:00:30',
    ]);

    $linha = app(LinhaDoTempoProcesso::class)->montar($processo->fresh());

    expect($linha->firstWhere('tipo', 'travado'))->toBeNull()
        ->and($linha->pluck('texto')->filter()->implode(' '))->toContain('Petição inicial protocolada');
});

test('processo COM assinatura nunca trava nada — ele comprou a varredura', function () {
    $processo = processoDaTrilha($this->user->id, [
        'monitorado' => true,
        'monitorado_desde' => '2026-05-03 14:00:00',
    ]);

    ProcessoMovimentacao::create([
        'processo_id' => $processo->id,
        'data' => '2026-06-19',
        'texto' => 'Sentença de procedência publicada',
        'hash' => ProcessoMovimentacao::hashDe('2026-06-19', 'Sentença publicada'),
        'tier' => 'CRITICO',
        'detectada_em' => '2026-06-20 06:00:00',
    ]);

    $linha = app(LinhaDoTempoProcesso::class)->montar($processo->fresh());

    expect($linha->firstWhere('tipo', 'travado'))->toBeNull()
        ->and($linha->pluck('texto')->filter()->implode(' '))->toContain('procedência');
});

test('RUIDO nao trava — a oferta nao pode prometer ato administrativo interno', function () {
    $processo = processoDaTrilha($this->user->id);

    ProcessoMovimentacao::create([
        'processo_id' => $processo->id,
        'data' => '2026-06-19',
        'texto' => 'Remetidos os Autos para o Cartório Distribuidor',
        'hash' => ProcessoMovimentacao::hashDe('2026-06-19', 'Remetidos os Autos'),
        'tier' => ProcessoMovimentacao::TIER_RUIDO,
        'detectada_em' => '2026-06-20 06:00:00',
    ]);

    expect(app(LinhaDoTempoProcesso::class)->montar($processo->fresh())->firstWhere('tipo', 'travado'))
        ->toBeNull();
});

test('alteracao cadastral posterior entra no MESMO cartao e esconde o de para', function () {
    $processo = processoDaTrilha($this->user->id);

    ProcessoAlteracao::create([
        'processo_id' => $processo->id,
        'campo' => 'vara',
        'de' => '1ª Vara Cível',
        'para' => '3ª Vara Cível',
        'detectada_em' => '2026-06-20 06:00:00',
    ]);

    ProcessoMovimentacao::create([
        'processo_id' => $processo->id,
        'data' => '2026-06-19',
        'texto' => 'Decisão proferida',
        'hash' => ProcessoMovimentacao::hashDe('2026-06-19', 'Decisão proferida'),
        'tier' => 'RELEVANTE',
        'detectada_em' => '2026-06-20 06:00:00',
    ]);

    $linha = app(LinhaDoTempoProcesso::class)->montar($processo->fresh());
    $cartao = $linha->firstWhere('tipo', 'travado');

    // Duas novidades num cartão só, e a palavra muda para não chamar alteração de movimentação.
    expect($cartao['quantas'])->toBe(2)
        ->and($cartao['titulo'])->toBe('2 novidades neste processo')
        // A redistribuição não pode aparecer como evento próprio: seria a janela aberta ao lado da
        // porta fechada.
        ->and($linha->where('tipo', 'alteracao'))->toHaveCount(0)
        ->and($linha->pluck('para')->filter()->implode(' '))->not->toContain('3ª Vara');
});

test('a tela mostra a trava com a oferta, e o processo monitorado nao ve nada disso', function () {
    $processo = processoDaTrilha($this->user->id);

    $this->actingAs($this->user)->get("/app/processos/{$processo->id}")
        ->assertOk()
        ->assertSee('A trilha para aqui')
        ->assertSee('Sem monitoramento')
        ->assertSee('Monitorar este processo')
        // `data-trava` é o que isenta a fronteira dos chips do filtro. Sem ele, filtrar
        // "Prazos e decisões" num processo descoberto esconderia a trava e devolveria a leitura
        // "só tem esses prazos, nada mais aconteceu" — a que a trava existe para impedir.
        ->assertSee('data-trava', false)
        ->assertSee("item.hasAttribute('data-trava')", false)
        // O rodapé não pode reivindicar acompanhamento que não houve.
        ->assertDontSee('desde que começamos a acompanhar');

    $processo->forceFill(['monitorado' => true, 'monitorado_desde' => now()])->save();

    $this->actingAs($this->user)->get("/app/processos/{$processo->id}")
        ->assertOk()
        ->assertDontSee('A trilha para aqui')
        ->assertSee('Início do acompanhamento');
});

// ─────────────────────────────────────────────────────────────────────────────────────────────
// O que é NOVO na trilha — e o diff legível de `polos`
// ─────────────────────────────────────────────────────────────────────────────────────────────

test('novo na trilha e o que chegou depois da ULTIMA VISITA, nao depois do ultimo aviso', function () {
    $processo = Processo::create([
        'user_id' => $this->user->id,
        'numero_cnj' => '10442705820258260506',
        'numero_formatado' => Processo::formatarNumero('10442705820258260506'),
        'tribunal' => 'TJSP',
        'monitorado' => true,
        'visto_em' => '2026-08-05 09:00:00',
    ]);

    // Ambas já foram AVISADAS pelo notificador na varredura das 6h — era exatamente isso que
    // apagava o destaque antes de o e-mail das 18h trazer o usuário até aqui.
    $depois = ProcessoMovimentacao::create([
        'processo_id' => $processo->id, 'data' => '2026-08-06', 'texto' => 'Decisão proferida',
        'hash' => ProcessoMovimentacao::hashDe('2026-08-06', 'depois'),
        'tier' => ProcessoMovimentacao::TIER_CRITICO,
        'detectada_em' => '2026-08-06 06:00:00', 'notificada_em' => '2026-08-06 06:00:01',
    ]);
    ProcessoMovimentacao::create([
        'processo_id' => $processo->id, 'data' => '2026-08-04', 'texto' => 'Juntada de petição',
        'hash' => ProcessoMovimentacao::hashDe('2026-08-04', 'antes'),
        'tier' => ProcessoMovimentacao::TIER_RELEVANTE,
        'detectada_em' => '2026-08-04 06:00:00', 'notificada_em' => '2026-08-04 06:00:01',
    ]);

    $alteracao = ProcessoAlteracao::create([
        'processo_id' => $processo->id, 'campo' => 'vara', 'de' => '1ª Cível', 'para' => '3ª Cível',
        'detectada_em' => '2026-08-06 06:00:00', 'notificada_em' => '2026-08-06 06:00:01',
    ]);

    $eventos = app(LinhaDoTempoProcesso::class)
        ->montar($processo->fresh(), vistoEm: $processo->visto_em)
        ->keyBy('titulo');

    expect($eventos['Decisão proferida']['nova'])->toBeTrue()
        ->and($eventos['Juntada de petição']['nova'])->toBeFalse()
        // Alteração cadastral participa da mesma regra: antes ela era `nova => false` fixo.
        ->and($eventos['Vara mudou']['nova'])->toBeTrue();

    // Sem `visto_em` (processo nunca aberto) nada se destaca: destacar TUDO é o mesmo que não
    // destacar nada.
    $semVisita = app(LinhaDoTempoProcesso::class)->montar($processo->fresh())->keyBy('titulo');

    expect($semVisita['Decisão proferida']['nova'])->toBeFalse();

    unset($depois, $alteracao);
});

test('abrir o processo carimba a visita — o destaque some na leitura, nao no aviso', function () {
    $processo = Processo::create([
        'user_id' => $this->user->id,
        'numero_cnj' => '10442705820258260506',
        'numero_formatado' => Processo::formatarNumero('10442705820258260506'),
        'tribunal' => 'TJSP',
        'visto_em' => '2026-08-05 09:00:00',
    ]);

    $this->actingAs($this->user)->get("/app/processos/{$processo->id}")->assertOk();

    expect($processo->fresh()->visto_em->greaterThan('2026-08-05 09:00:00'))->toBeTrue();
});

test('diff de polos mostra so o papel que mudou — o resto era parede de texto identica', function () {
    $processo = Processo::create([
        'user_id' => $this->user->id,
        'numero_cnj' => '10442705820258260506',
        'numero_formatado' => Processo::formatarNumero('10442705820258260506'),
        'tribunal' => 'TJSP',
    ]);

    $alteracao = ProcessoAlteracao::create([
        'processo_id' => $processo->id,
        'campo' => 'polos',
        'de' => 'reqdo: Brasil do Pinhal Pereira Salomao · reqte: Lúcia Helena Viana Salomão',
        'para' => 'reqdo: Brasil do Pinhal Pereira Salomao · reqte: Maria Aparecida Souza',
        'detectada_em' => '2026-08-06 06:00:00',
    ]);

    // `reqdo` não mudou e sai do par: a tela corta em 120 caracteres e a diferença real caía
    // depois do corte.
    expect($alteracao->exibicao())->toBe([
        'de' => 'reqte: Lúcia Helena Viana Salomão',
        'para' => 'reqte: Maria Aparecida Souza',
    ])
        ->and($alteracao->resumo())
        ->toBe('Partes: reqte: Lúcia Helena Viana Salomão → reqte: Maria Aparecida Souza');
});

test('troca de rotulos preserva os retratos sem inventar polos vazios', function () {
    $alteracao = new ProcessoAlteracao([
        'campo' => 'polos',
        'de' => 'ativo: Antonio de Freitas · passivo: Estado de Minas Gerais',
        'para' => 'embargado: Estado de Minas Gerais · embargante: Antonio de Freitas',
    ]);

    expect($alteracao->exibicao())->toBe([
        'de' => $alteracao->de,
        'para' => $alteracao->para,
    ])->and($alteracao->resumo())->not->toContain('ativo: —', 'passivo: —');
});

test('papel que some de um dos lados aparece como vazio, nao desaparece do diff', function () {
    $processo = Processo::create([
        'user_id' => $this->user->id,
        'numero_cnj' => '10442705820258260506',
        'numero_formatado' => Processo::formatarNumero('10442705820258260506'),
        'tribunal' => 'TJSP',
    ]);

    $alteracao = ProcessoAlteracao::create([
        'processo_id' => $processo->id,
        'campo' => 'polos',
        'de' => 'reqdo: Acme S/A',
        'para' => 'reqdo: Acme S/A · litisconsorte: Beltrano de Tal',
        'detectada_em' => '2026-08-06 06:00:00',
    ]);

    expect($alteracao->exibicao())->toBe([
        'de' => 'litisconsorte: -',
        'para' => 'litisconsorte: Beltrano de Tal',
    ]);
});

test('polos em formato inesperado devolve os dois lados inteiros — diff parcial esconderia mudanca', function () {
    $processo = Processo::create([
        'user_id' => $this->user->id,
        'numero_cnj' => '10442705820258260506',
        'numero_formatado' => Processo::formatarNumero('10442705820258260506'),
        'tribunal' => 'TJSP',
    ]);

    $alteracao = ProcessoAlteracao::create([
        'processo_id' => $processo->id,
        'campo' => 'polos',
        'de' => 'Fulano de Tal',
        'para' => 'reqte: Beltrano de Tal',
        'detectada_em' => '2026-08-06 06:00:00',
    ]);

    expect($alteracao->exibicao())->toBe([
        'de' => 'Fulano de Tal',
        'para' => 'reqte: Beltrano de Tal',
    ]);
});

test('processo lido de CARONA nao diz que a trilha parou — ele segue sendo relido', function () {
    // Sem assinatura própria, mas com um irmão monitorado da mesma parte no mesmo tribunal: a
    // consulta por documento da varredura devolve os dois pelo preço de um, então este processo
    // continua sendo relido — e o texto padrão da trava ("o tribunal não é reconsultado desde esta
    // leitura") passaria a ser mentira. Era o que fazia o usuário ler carona como cobertura.
    $cliente = \App\Models\Cliente::create([
        'user_id' => $this->user->id, 'documento' => '02558157000162',
        'razao_social' => 'Acme Comércio', 'ativo' => true,
    ]);

    $carona = processoDaTrilha($this->user->id, ['cliente_id' => $cliente->id]);

    Processo::create([
        'user_id' => $this->user->id,
        'cliente_id' => $cliente->id,
        'numero_cnj' => '10442705820258260506',
        'numero_formatado' => '1044270-58.2025.8.26.0506',
        'tribunal' => '8.26',
        'monitorado' => true,
        'monitorado_desde' => now(),
    ]);

    $trava = app(LinhaDoTempoProcesso::class)->montar($carona->fresh())->firstWhere('tipo', 'trava');

    expect($trava)->not->toBeNull()
        ->and($trava['badge'])->toBe('Sem alerta próprio')
        ->and($trava['texto'])->toContain('carona')
        // A promessa que o gate de cobertura cumpre no backend, dita na tela: dado sim, aviso não.
        ->and($trava['texto'])->toContain('não emitimos alerta')
        // A trava continua oferecendo a assinatura — é a única saída para ter cobertura própria.
        ->and($trava['numero_cnj'])->toBe('00419136220068260224');
});

test('sem irmao monitorado a trava volta a ser a trava normal', function () {
    $cliente = \App\Models\Cliente::create([
        'user_id' => $this->user->id, 'documento' => '02558157000162',
        'razao_social' => 'Acme Comércio', 'ativo' => true,
    ]);

    $processo = processoDaTrilha($this->user->id, ['cliente_id' => $cliente->id]);

    $trava = app(LinhaDoTempoProcesso::class)->montar($processo)->firstWhere('tipo', 'trava');

    expect($trava['badge'])->toBe('Sem monitoramento')
        ->and($trava['texto'])->not->toContain('carona');
});

test('a TELA do processo em carona nao afirma que nada foi acrescentado', function () {
    // Ponta a ponta do bug de leitura: o rodapé da trilha dizia "Este processo não está sendo
    // monitorado, então nada foi acrescentado depois dessa data" — falso na carona, onde a data
    // avança sozinha e movimentação nova entra a cada varredura do irmão.
    $cliente = \App\Models\Cliente::create([
        'user_id' => $this->user->id, 'documento' => '02558157000162',
        'razao_social' => 'Acme Comércio', 'ativo' => true,
    ]);

    $carona = processoDaTrilha($this->user->id, ['cliente_id' => $cliente->id]);
    ProcessoMovimentacao::create([
        'processo_id' => $carona->id,
        'data' => '2026-06-19',
        'texto' => 'Certidão de Publicação Expedida',
        'hash' => ProcessoMovimentacao::hashDe('2026-06-19', 'Certidão de Publicação Expedida'),
        'tier' => ProcessoMovimentacao::TIER_RELEVANTE,
        'detectada_em' => '2026-06-20 08:00:00',
    ]);

    Processo::create([
        'user_id' => $this->user->id,
        'cliente_id' => $cliente->id,
        'numero_cnj' => '10442705820258260506',
        'numero_formatado' => '1044270-58.2025.8.26.0506',
        'tribunal' => '8.26',
        'monitorado' => true,
        'monitorado_desde' => now(),
    ]);

    $this->actingAs($this->user)->get('/app/processos/'.$carona->id)
        ->assertOk()
        ->assertSee('não tem monitoramento próprio', false)
        ->assertDontSee('nada foi acrescentado', false);
});

test('o cartao travado absorve a ressalva da carona, que perderia o lugar com a trava suprimida', function () {
    // A trava era o único lugar que explicava por que a trilha continua andando num processo sem
    // assinatura. Suprimi-la para não duplicar a oferta não pode apagar essa explicação.
    $cliente = \App\Models\Cliente::create([
        'user_id' => $this->user->id, 'documento' => '02558157000162',
        'razao_social' => 'Acme Comércio', 'ativo' => true,
    ]);

    $carona = processoDaTrilha($this->user->id, ['cliente_id' => $cliente->id]);

    ProcessoMovimentacao::create([
        'processo_id' => $carona->id,
        'data' => '2026-06-19',
        'texto' => 'Decisão proferida',
        'hash' => ProcessoMovimentacao::hashDe('2026-06-19', 'Decisão proferida'),
        'tier' => 'RELEVANTE',
        'detectada_em' => '2026-06-20 06:00:00',
    ]);

    Processo::create([
        'user_id' => $this->user->id,
        'cliente_id' => $cliente->id,
        'numero_cnj' => '10442705820258260506',
        'numero_formatado' => '1044270-58.2025.8.26.0506',
        'tribunal' => '8.26',
        'monitorado' => true,
        'monitorado_desde' => now(),
    ]);

    $linha = app(LinhaDoTempoProcesso::class)->montar($carona->fresh());
    $cartao = $linha->firstWhere('tipo', 'travado');

    // Vive em `ressalva` (texto pequeno, depois do botão) e não na manchete: com as tarjas
    // carregando o peso visual, três frases no parágrafo empurravam o botão para fora da leitura.
    expect($linha->where('tipo', 'trava'))->toHaveCount(0)
        ->and($cartao['ressalva'])->toContain('carona')
        ->and($cartao['ressalva'])->toContain('para sem aviso');
});

test('sem novidade travada a trava continua existindo — ela nao foi removida, foi absorvida', function () {
    $linha = app(LinhaDoTempoProcesso::class)->montar(processoDaTrilha($this->user->id));

    expect($linha->firstWhere('tipo', 'trava'))->not->toBeNull()
        ->and($linha->firstWhere('tipo', 'travado'))->toBeNull();
});

test('a previa tarjada mostra data e tipo, e o TEOR nunca entra no DOM', function () {
    // Só a frase da oferta ficava pobre: "9 novidades" não dá ao advogado nada para julgar se vale
    // R$ 15. A prévia dá a silhueta — data real, tipo do ato, tarja no lugar do texto.
    //
    // ⚠️ Blur em CSS seria FALSO: o teor viajaria no HTML e qualquer um leria pelo código-fonte.
    // Este teste é o que garante que a tarja é a AUSÊNCIA do dado.
    $processo = processoDaTrilha($this->user->id);

    foreach ([
        ['2026-06-19', 'Sentença de procedência publicada', 'CRITICO'],
        ['2026-06-18', 'Documento juntado pela parte autora', 'RELEVANTE'],
    ] as [$data, $texto, $tier]) {
        ProcessoMovimentacao::create([
            'processo_id' => $processo->id,
            'data' => $data,
            'texto' => $texto,
            'hash' => ProcessoMovimentacao::hashDe($data, $texto),
            'tier' => $tier,
            'detectada_em' => '2026-06-20 06:00:00',
        ]);
    }

    $cartao = app(LinhaDoTempoProcesso::class)->montar($processo->fresh())
        ->firstWhere('tipo', 'travado');

    expect($cartao['previa']['linhas'])->toHaveCount(2)
        ->and($cartao['previa']['restantes'])->toBe(0)
        // Mais recente primeiro, como a trilha.
        ->and($cartao['previa']['linhas'][0]['data']->format('d/m'))->toBe('19/06')
        ->and($cartao['previa']['linhas'][0]['tipo'])->toBe('Prazos e decisões')
        // Largura é silhueta, não medida — mas tem de existir para a tarja aparecer.
        ->and($cartao['previa']['linhas'][0]['largura'])->toBeGreaterThan(0);

    // NENHUMA chave da prévia carrega texto de ato.
    $serializado = json_encode($cartao['previa']);
    expect($serializado)->not->toContain('procedência')
        ->and($serializado)->not->toContain('Documento juntado');
});

test('a previa tem teto de 4 linhas e declara o resto', function () {
    $processo = processoDaTrilha($this->user->id);

    foreach (range(1, 9) as $i) {
        $texto = 'Ato numero '.$i;
        ProcessoMovimentacao::create([
            'processo_id' => $processo->id,
            'data' => '2026-06-'.str_pad((string) (10 + $i), 2, '0', STR_PAD_LEFT),
            'texto' => $texto,
            'hash' => ProcessoMovimentacao::hashDe((string) $i, $texto),
            'tier' => 'RELEVANTE',
            'detectada_em' => '2026-06-20 06:00:00',
        ]);
    }

    $cartao = app(LinhaDoTempoProcesso::class)->montar($processo->fresh())
        ->firstWhere('tipo', 'travado');

    // Acima de 4 a oferta vira parede e o botão sai da primeira leitura.
    expect($cartao['previa']['linhas'])->toHaveCount(4)
        ->and($cartao['previa']['restantes'])->toBe(5)
        ->and($cartao['quantas'])->toBe(9);
});

test('a ressalva sai do paragrafo e vira texto proprio, sem se perder', function () {
    $processo = processoDaTrilha($this->user->id);

    ProcessoMovimentacao::create([
        'processo_id' => $processo->id,
        'data' => '2026-06-19',
        'texto' => 'Decisão proferida',
        'hash' => ProcessoMovimentacao::hashDe('2026-06-19', 'Decisão proferida'),
        'tier' => 'RELEVANTE',
        'detectada_em' => '2026-06-20 06:00:00',
    ]);

    $cartao = app(LinhaDoTempoProcesso::class)->montar($processo->fresh())
        ->firstWhere('tipo', 'travado');

    // A manchete fica curta; o porquê da trilha estar assim continua dito, em texto próprio.
    expect($cartao['texto'])->not->toContain('não tem monitoramento')
        ->and($cartao['ressalva'])->toContain('não tem monitoramento');
});

// ─────────────────────────────────────────────────────────────────────────────────────────────
// O cartão da trava é uma FAIXA, não um evento

/**
 * 🔴 Relatado na tela em 2026-09-02, no `1045383-47.2025.8.26.0506`: o cartão "Assine para ver"
 * aparecia na 8ª posição, com SEIS movimentações abertas acima dele. Elas eram legítimas — vieram
 * na descoberta, que o usuário pagou —, mas a leitura virava "a trava não segurou nada".
 *
 * A causa não era vazamento: o cartão era datado na mais recente das travadas e ordenado junto com
 * o resto, como se fosse um ato de um dia só. Ele representa uma faixa de meses.
 */
test('o cartao travado vai para o TOPO mesmo com movimentacao aberta mais recente', function () {
    $processo = processoDaTrilha($this->user->id);

    // Aberta: detectada na descoberta (paga), e a MAIS RECENTE de todas.
    ProcessoMovimentacao::create([
        'processo_id' => $processo->id,
        'data' => '2026-06-19',
        'texto' => 'Sentença publicada — veio na descoberta',
        'hash' => ProcessoMovimentacao::hashDe('2026-06-19', 'aberta'),
        'tier' => 'CRITICO',
        'detectada_em' => '2026-01-10 09:00:00',
    ]);

    // Travada: chegou depois, e é ANTERIOR à aberta — é o que punha o cartão no meio da lista.
    ProcessoMovimentacao::create([
        'processo_id' => $processo->id,
        'data' => '2026-03-05',
        'texto' => 'Despacho posterior à cobertura',
        'hash' => ProcessoMovimentacao::hashDe('2026-03-05', 'travada'),
        'tier' => 'CRITICO',
        'detectada_em' => '2026-06-20 06:00:00',
    ]);

    $linha = app(LinhaDoTempoProcesso::class)->montar($processo->fresh());

    expect($linha->first()['tipo'])->toBe('travado')
        // E a aberta continua aberta, com teor — ela foi paga.
        ->and($linha->firstWhere('titulo', 'Sentença publicada — veio na descoberta'))->not->toBeNull();
});

/** A faixa responde "andou quando?" sem entregar o que está à venda. */
test('o cartao travado declara o PERIODO que cobre, nao so a data mais recente', function () {
    $processo = processoDaTrilha($this->user->id);

    foreach ([['2025-11-03', 'mais antiga'], ['2026-03-05', 'do meio'], ['2026-05-20', 'mais recente']] as [$data, $texto]) {
        ProcessoMovimentacao::create([
            'processo_id' => $processo->id,
            'data' => $data,
            'texto' => $texto,
            'hash' => ProcessoMovimentacao::hashDe($data, $texto),
            'tier' => 'CRITICO',
            'detectada_em' => '2026-06-20 06:00:00',
        ]);
    }

    $cartao = app(LinhaDoTempoProcesso::class)->montar($processo->fresh())->firstWhere('tipo', 'travado');

    expect($cartao['faixa_de']->format('Y-m-d'))->toBe('2025-11-03')
        ->and($cartao['faixa_ate']->format('Y-m-d'))->toBe('2026-05-20')
        // ⚠️ `faixa_*` e não `de`/`para`: essas duas são do cartão de alteração cadastral, que a
        // view renderiza como string. Um Carbon ali quebraria aquela linha.
        ->and($cartao)->not->toHaveKey('de');
});

// ─────────────────────────────────────────────────────────────────────────────────────────────
// Petição de `extras` também fica atrás da trava

/**
 * 🔴 As petições nunca passaram por cobertura, e isso era defensável enquanto `extras` só era
 * escrito na descoberta. Com a fonte gratuita TODA varredura o reescreve — inclusive a de carona
 * num processo sem assinatura —, então petição nova apareceria aberta ao lado de um cartão que
 * trava a movimentação equivalente.
 */
test('peticao que chega depois da cobertura entra na trava, e nao aparece aberta', function () {
    $processo = processoDaTrilha($this->user->id, [
        'monitorado_ate' => '2026-02-01 00:00:00',
        'extras' => ['peticoes_diversas' => [
            ['data' => '10/01/2026', 'tipo' => 'Petição ANTERIOR ao corte'],
            ['data' => '15/05/2026', 'tipo' => 'Petição POSTERIOR ao corte'],
        ]],
    ]);

    $linha = app(LinhaDoTempoProcesso::class)->montar($processo);
    $cartao = $linha->firstWhere('tipo', 'travado');

    expect($cartao)->not->toBeNull()
        // Nasce o cartão mesmo SEM movimentação travada: sem ele a petição rejeitada sumiria em
        // silêncio, que é pior que mostrá-la de graça.
        ->and($cartao['quantas'])->toBe(1)
        ->and($linha->firstWhere('titulo', 'Petição POSTERIOR ao corte'))->toBeNull()
        // ⚠️ O critério é conservador de propósito: petição anterior ao corte pode ter vindo na
        // descoberta, que foi paga, e continua aberta.
        ->and($linha->firstWhere('titulo', 'Petição ANTERIOR ao corte'))->not->toBeNull();
});

/** Processo COM assinatura não trava nada — nem petição. */
test('processo monitorado mostra todas as peticoes, sem cartao nenhum', function () {
    $processo = processoDaTrilha($this->user->id, [
        'monitorado' => true,
        'monitorado_desde' => '2026-01-10 09:00:00',
        'extras' => ['peticoes_diversas' => [['data' => '15/05/2026', 'tipo' => 'Petição recente']]],
    ]);

    $linha = app(LinhaDoTempoProcesso::class)->montar($processo);

    expect($linha->firstWhere('tipo', 'travado'))->toBeNull()
        ->and($linha->firstWhere('titulo', 'Petição recente'))->not->toBeNull();
});

// ─────────────────────────────────────────────────────────────────────────────────────────────
// Horizonte — a fronteira INFERIOR, quando a origem declara janela

/**
 * 🔴 A porta do eproc devolve só os 10 eventos mais recentes, e o "listar todos" leva ao LOGIN.
 * Medido no `4001147-48.2025.8.26.0347`: distribuído 23/10/2025, evento mais antigo visível
 * 02/07/2026 — oito meses invisíveis. Sem o marco, a tela mostra a distribuição, um vão, e os
 * atos recentes: a leitura honesta dessa tela é "ficou parado", que é falso.
 */
test('origem que declara janela ganha o marco de horizonte entre a distribuicao e o ato mais antigo', function () {
    $processo = processoDaTrilha($this->user->id, [
        'distribuicao_em' => '2025-10-23 11:15:00',
        'extras' => ['janela_movimentacoes' => 'ultimos_10_eventos_publicos'],
    ]);

    ProcessoMovimentacao::create([
        'processo_id' => $processo->id,
        'data' => '2026-07-02',
        'texto' => 'APRESENTAÇÃO DE QUESITOS - Refer. ao Evento: 58',
        'hash' => ProcessoMovimentacao::hashDe('2026-07-02', 'quesitos'),
        'tier' => 'RELEVANTE',
        'detectada_em' => '2026-07-03 06:00:00',
    ]);

    $linha = app(LinhaDoTempoProcesso::class)->montar($processo->fresh());
    $horizonte = $linha->firstWhere('tipo', 'horizonte');

    expect($horizonte)->not->toBeNull()
        // Ancorado no ato mais antigo VISÍVEL, não na distribuição: é ali que a vista acaba.
        ->and($horizonte['data']->format('Y-m-d'))->toBe('2026-07-02')
        ->and($horizonte['texto'])->toContain('login')
        // Fica ACIMA da distribuição na trilha (mais recente primeiro).
        ->and($linha->search(fn ($e) => ($e['tipo'] ?? '') === 'horizonte'))
        ->toBeLessThan($linha->search(fn ($e) => ($e['titulo'] ?? '') === 'Distribuição do processo'));
});

/**
 * ⚠️ O contrapeso: o `cpopg` devolve o processo INTEIRO, e a movimentação mais antiga dele É a
 * distribuição. Marco de horizonte ali afirmaria um corte que não houve.
 */
test('origem sem janela declarada nao ganha horizonte, mesmo com historico curto', function () {
    $processo = processoDaTrilha($this->user->id, ['distribuicao_em' => '2025-10-23 11:15:00']);

    ProcessoMovimentacao::create([
        'processo_id' => $processo->id,
        'data' => '2026-07-02',
        'texto' => 'Conclusos para despacho',
        'hash' => ProcessoMovimentacao::hashDe('2026-07-02', 'conclusos'),
        'tier' => 'RELEVANTE',
        'detectada_em' => '2026-07-03 06:00:00',
    ]);

    expect(app(LinhaDoTempoProcesso::class)->montar($processo->fresh())->firstWhere('tipo', 'horizonte'))
        ->toBeNull();
});

/**
 * ⚠️ Processo NOVO cujos eventos cabem todos na janela não tem corte nenhum: o ato mais antigo é
 * a própria distribuição. Declarar horizonte aqui seria inventar buraco — o mesmo defeito, do
 * outro lado.
 */
test('janela declarada que alcanca a distribuicao nao vira horizonte', function () {
    $processo = processoDaTrilha($this->user->id, [
        'distribuicao_em' => '2026-07-02 09:00:00',
        'extras' => ['janela_movimentacoes' => 'ultimos_10_eventos_publicos'],
    ]);

    ProcessoMovimentacao::create([
        'processo_id' => $processo->id,
        'data' => '2026-07-02',
        'texto' => 'Distribuído por sorteio',
        'hash' => ProcessoMovimentacao::hashDe('2026-07-02', 'distribuido'),
        'tier' => 'RELEVANTE',
        'detectada_em' => '2026-07-03 06:00:00',
    ]);

    expect(app(LinhaDoTempoProcesso::class)->montar($processo->fresh())->firstWhere('tipo', 'horizonte'))
        ->toBeNull();
});

/**
 * 🔴 O horizonte VAI para o relatório em PDF — ele é fato do processo, não oferta comercial.
 * Omiti-lo faria o relatório com a marca do escritório afirmar um histórico que ele não tem.
 */
test('o horizonte nao entra na lista de tipos comerciais filtrados do PDF', function () {
    expect(LinhaDoTempoProcesso::TIPOS_COMERCIAIS)->not->toContain('horizonte');
});

/**
 * 🔴 Com os números do eproc o horizonte deixa de pedir fé: "10 de 71, faltam 61" é conferível na
 * tela do próprio tribunal.
 */
test('o horizonte usa os numeros de evento do eproc quando eles existem', function () {
    $processo = processoDaTrilha($this->user->id, [
        'distribuicao_em' => '2025-10-23 11:15:00',
        'extras' => [
            'janela_movimentacoes' => 'ultimos_10_eventos_publicos',
            'eventos_janela' => ['maior' => 71, 'menor' => 62, 'visiveis' => 10, 'total' => 71],
        ],
    ]);

    ProcessoMovimentacao::create([
        'processo_id' => $processo->id,
        'data' => '2026-07-02',
        'texto' => 'APRESENTAÇÃO DE QUESITOS',
        'hash' => ProcessoMovimentacao::hashDe('2026-07-02', 'quesitos'),
        'tier' => 'RELEVANTE',
        'detectada_em' => '2026-07-03 06:00:00',
    ]);

    $horizonte = app(LinhaDoTempoProcesso::class)->montar($processo->fresh())->firstWhere('tipo', 'horizonte');

    expect($horizonte['texto'])->toContain('71 atos')
        ->and($horizonte['texto'])->toContain('mostra 10')
        ->and($horizonte['texto'])->toContain('61 atos restantes');
});

// ─────────────────────────────────────────────────────────────────────────────────────────────
// Chave de acesso do eproc (BETA)

/** A chave é credencial: guardada `encrypted`, nunca em texto puro no banco. */
test('a chave do eproc é guardada criptografada e jamais devolvida na resposta', function () {
    $processo = processoDaTrilha($this->user->id, [
        'extras' => ['janela_movimentacoes' => 'ultimos_10_eventos_publicos'],
    ]);

    $this->actingAs($this->user)
        ->postJson("/app/processos/{$processo->id}/chave-eproc", ['chave' => 'CHAVE-SECRETA-123'])
        ->assertOk()
        ->assertJson(['ok' => true, 'tem_chave' => true])
        // 🔴 Eco de credencial num JSON é como ela vaza para log de proxy e histórico do navegador.
        ->assertJsonMissing(['chave' => 'CHAVE-SECRETA-123']);

    expect($processo->fresh()->eproc_chave)->toBe('CHAVE-SECRETA-123')
        // No banco, a coluna crua NÃO pode conter a chave legível.
        ->and(\Illuminate\Support\Facades\DB::table('processos')->where('id', $processo->id)->value('eproc_chave'))
        ->not->toContain('CHAVE-SECRETA-123');
});

/** Campo vazio APAGA — é como o cliente revoga sem precisar falar com ninguém. */
test('salvar a chave vazia remove a credencial guardada', function () {
    $processo = processoDaTrilha($this->user->id, ['eproc_chave' => 'CHAVE-ANTIGA']);

    $this->actingAs($this->user)
        ->postJson("/app/processos/{$processo->id}/chave-eproc", ['chave' => ''])
        ->assertOk()
        ->assertJson(['ok' => true, 'tem_chave' => false]);

    expect($processo->fresh()->eproc_chave)->toBeNull();
});

/** ⚠️ Escopo do dono: chave é credencial de processo alheio se o id não for do usuário. */
test('não deixa gravar chave em processo de outro usuario', function () {
    $outro = User::factory()->create();
    $processo = processoDaTrilha($outro->id);

    $this->actingAs($this->user)
        ->postJson("/app/processos/{$processo->id}/chave-eproc", ['chave' => 'X'])
        ->assertNotFound();

    expect($processo->fresh()->eproc_chave)->toBeNull();
});

/**
 * 🔴 A oferta da chave só existe onde há prova de que FALTA coisa.
 *
 * "A origem declara janela" não basta: a porta pública do eproc declara janela SEMPRE, inclusive
 * num processo novo cujos poucos eventos cabem todos nela. Ali nada está escondido, e pedir a
 * chave de acesso ao cliente seria cobrar uma credencial para comprar nada.
 */
test('historico truncado exige PROVA de corte, nao apenas janela declarada', function () {
    // 1. Janela declarada e a contagem prova o corte: 10 de 71.
    $cortado = processoDaTrilha($this->user->id, ['extras' => [
        'janela_movimentacoes' => 'ultimos_10_eventos_publicos',
        'eventos_janela' => ['total' => 71, 'visiveis' => 10],
    ]]);

    // 2. Janela declarada, mas o processo INTEIRO coube nela — nada escondido.
    $completo = processoDaTrilha($this->user->id, [
        'numero_cnj' => '40011474820258260348',
        'extras' => [
            'janela_movimentacoes' => 'ultimos_10_eventos_publicos',
            'eventos_janela' => ['total' => 6, 'visiveis' => 6],
        ],
    ]);

    // 3. Origem sem janela (e-SAJ): a captura já traz o processo inteiro.
    $esaj = processoDaTrilha($this->user->id, ['numero_cnj' => '00419136220068260225']);

    expect($cortado->historicoTruncado())->toBeTrue()
        ->and($completo->historicoTruncado())->toBeFalse()
        ->and($esaj->historicoTruncado())->toBeFalse();
});

/** Sem numeração, a prova é a data: ato mais antigo POSTERIOR à distribuição. */
test('sem contagem de eventos, o corte é provado pela data da distribuicao', function () {
    $processo = processoDaTrilha($this->user->id, [
        'distribuicao_em' => '2025-10-23 11:15:00',
        'extras' => ['janela_movimentacoes' => 'ultimos_10_eventos_publicos'],
    ]);

    ProcessoMovimentacao::create([
        'processo_id' => $processo->id,
        'data' => '2026-07-02',
        'texto' => 'Ato bem posterior à distribuição',
        'hash' => ProcessoMovimentacao::hashDe('2026-07-02', 'posterior'),
        'tier' => 'RELEVANTE',
        'detectada_em' => '2026-07-03 06:00:00',
    ]);

    expect($processo->fresh()->historicoTruncado())->toBeTrue();

    // O mesmo processo, mas cujo ato mais antigo É a distribuição: nada foi cortado.
    $inteiro = processoDaTrilha($this->user->id, [
        'numero_cnj' => '40011474820258260349',
        'distribuicao_em' => '2026-07-02 09:00:00',
        'extras' => ['janela_movimentacoes' => 'ultimos_10_eventos_publicos'],
    ]);

    ProcessoMovimentacao::create([
        'processo_id' => $inteiro->id,
        'data' => '2026-07-02',
        'texto' => 'Distribuído por sorteio',
        'hash' => ProcessoMovimentacao::hashDe('2026-07-02', 'distribuido'),
        'tier' => 'RELEVANTE',
        'detectada_em' => '2026-07-03 06:00:00',
    ]);

    expect($inteiro->fresh()->historicoTruncado())->toBeFalse();
});

/**
 * 🔴 As garantias escritas na tela têm de ser VERDADE verificável, não texto de marketing.
 *
 * Este teste existe porque o modal afirma coisas concretas ao usuário — "cifrada antes de entrar
 * no banco", "um dump não abre nada", "a resposta nunca devolve o valor". Se alguém trocar o cast
 * do modelo ou passar a ecoar a chave, a tela vira promessa falsa sobre uma credencial, que é a
 * pior classe de mentira que um produto pode contar.
 */
test('as promessas de seguranca da chave sao verdade no banco e na resposta', function () {
    $processo = processoDaTrilha($this->user->id);

    $resposta = $this->actingAs($this->user)
        ->postJson("/app/processos/{$processo->id}/chave-eproc", ['chave' => 'SEGREDO-DO-CLIENTE-99']);

    $cru = (string) \Illuminate\Support\Facades\DB::table('processos')
        ->where('id', $processo->id)
        ->value('eproc_chave');

    // "Cifrada antes de entrar no banco": o texto em claro não está lá.
    expect($cru)->not->toContain('SEGREDO-DO-CLIENTE-99')
        // "Selo de integridade": o envelope do framework carrega iv + mac.
        ->and(json_decode(base64_decode($cru), true))->toHaveKeys(['iv', 'value', 'mac'])
        // "A resposta nunca devolve o valor."
        ->and($resposta->getContent())->not->toContain('SEGREDO-DO-CLIENTE-99')
        // E continua utilizável pela aplicação — a garantia é sobre repouso, não conhecimento-zero.
        ->and($processo->fresh()->eproc_chave)->toBe('SEGREDO-DO-CLIENTE-99');
});

/**
 * 🔴 O campo do e-SAJ NÃO pode ligar a oferta da chave do EPROC.
 *
 * `movimentacoes_nao_servidas` (e-SAJ: nesta captura a origem não serviu a lista) e
 * `janela_movimentacoes` (eproc: a janela é estruturalmente de 10 eventos) descrevem cegueiras
 * parecidas e consequências opostas. Só a segunda é comprável: `historicoTruncado()` liga o bloco
 * "Histórico completo", cuja única ação é **informar a chave de acesso do eproc**. Num processo do
 * TJSP e-SAJ essa chave não abre nada — seria pedir credencial para comprar coisa nenhuma.
 *
 * O caso perigoso é o do meio, e é o que este teste crava: processo que JÁ tinha movimentações de
 * uma captura boa e depois recebe uma captura decepada. Aí os dois guardas de `historicoTruncado()`
 * (`eventos_janela` e "ato mais antigo posterior à distribuição") passam a ter insumo, e reusar o
 * campo do eproc faria a oferta aparecer.
 */
test('captura do e-SAJ sem trilha nao liga a oferta da chave do eproc', function () {
    $processo = processoDaTrilha($this->user->id, [
        'numero_cnj' => '10083157920198260019',
        'distribuicao_em' => '2019-08-05',
        'extras' => ['movimentacoes_nao_servidas' => true],
    ]);

    // Movimentação de uma captura ANTERIOR, bem posterior à distribuição: é exatamente o insumo
    // que faria a prova de corte do eproc passar, se o campo fosse compartilhado.
    ProcessoMovimentacao::create([
        'processo_id' => $processo->id,
        'data' => '2025-03-11',
        'texto' => 'Remetidos os Autos para o Arquivo Geral',
        'hash' => ProcessoMovimentacao::hashDe('2025-03-11', 'arquivo geral'),
        'tier' => 'RELEVANTE',
        'detectada_em' => '2026-09-09 06:00:00',
    ]);

    expect($processo->fresh()->historicoTruncado())->toBeFalse();
});

test('auto migrado para outro sistema declara o corte na trilha em vez de parecer parado', function () {
    // 🔴 Medido no TJAM `0635409-07.2017.8.04.0001` em 06/11/2026: o e-SAJ para no próprio ato de
    // transferência (31/10/2025) e o DataJud tem o mesmo auto até 29/10/2026. Sem o marco, a tela
    // mostra um processo imóvel há 12 meses e a leitura honesta dela é "nada aconteceu".
    $processo = Processo::create([
        'user_id' => $this->user->id,
        'numero_cnj' => '06354090720178040001',
        'tribunal' => '8.04',
        'grau' => 1,
        'distribuicao_em' => '2020-06-16',
        'fonte_chave' => 'tjam_esaj_primeiro_grau',
        'extras' => ['sistema_migrado' => ['sistema' => 'PROJUDI', 'data' => '31/10/2025']],
    ]);
    ProcessoMovimentacao::create(['processo_id' => $processo->id, 'data' => '2025-10-31',
        'texto' => 'Processo transferido para o PROJUDI', 'hash' => 'hash-migracao']);

    $linha = app(LinhaDoTempoProcesso::class)->montar($processo->fresh());
    $marco = collect($linha)->firstWhere('tipo', 'migracao');

    expect($marco)->not->toBeNull()
        ->and($marco['titulo'])->toContain('PROJUDI')
        ->and($marco['texto'])->toContain('não cresce mais')
        ->and($marco['data']->format('Y-m-d'))->toBe('2025-10-31')
        // 🔴 Conferido no render dos dois temas em 06/11/2026: sem `trava` o cartão cai no
        // `<details>` de `_evento-linha` (texto > 220 caracteres) e a frase inteira do corte some
        // atrás de "Ler o teor completo" — o defeito que aquele partial proíbe por escrito para
        // card de fronteira. `trava` também é o que põe `data-trava` no `<li>`, e sem ele o marco
        // desaparece ao filtrar por "Prazos e decisões", justo no recorte em que a ausência mais
        // engana. O botão de assinatura NÃO nasce junto: ele exige `numero_cnj` no evento.
        ->and($marco['trava'])->toBeTrue()
        ->and($marco)->not->toHaveKey('numero_cnj');
});

test('processo sem migração declarada não ganha o marco', function () {
    $this->persistencia->gravar($this->fonte, rawPorProcesso(), $this->user->id);
    $linha = app(LinhaDoTempoProcesso::class)->montar(Processo::firstOrFail());

    expect(collect($linha)->firstWhere('tipo', 'migracao'))->toBeNull();
});
