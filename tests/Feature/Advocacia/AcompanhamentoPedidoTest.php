<?php

use App\Models\CertidaoPedido;
use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\MonitoramentoPlano;
use App\Models\Participante;
use App\Models\User;
use App\Services\Consultas\ResultadoDetalhePresenter;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\actingAs;

/**
 * Linha do tempo do documento pago e ainda em fila.
 *
 * 🔴 O custo de não ter isto não é estético: sem horário à vista, quem pagou R$ 98,00 conclui que
 * travou e pede de novo — e o segundo pedido é outro emolumento de R$ 76,98 que o cartório não
 * devolve. Cada marco aqui responde uma pergunta que, sem resposta, vira um pedido duplicado ou um
 * chamado: quando abre, quando conferimos, quando vence, e a partir de quando o valor volta.
 */
uses(RefreshDatabase::class);

beforeEach(function () {
    config()->set('consultas.registradores.direta.protocolo.certidao', false);
    config()->set('consultas.registradores.expediente', [
        'timezone' => 'America/Sao_Paulo',
        'inicio' => '09:00',
        'fim' => '16:00',
        'dias' => [1, 2, 3, 4, 5],
        'feriados' => [],
    ]);

    // Quarta-feira 20h BRT: cartório fechado, o cenário do lote 303.
    $agora = \Carbon\CarbonImmutable::parse('2026-08-12 20:00', 'America/Sao_Paulo');
    \Illuminate\Support\Carbon::setTestNow($agora);
    \Carbon\Carbon::setTestNow($agora);
    \Carbon\CarbonImmutable::setTestNow($agora);
});

afterEach(function () {
    \Illuminate\Support\Carbon::setTestNow();
    \Carbon\Carbon::setTestNow();
    \Carbon\CarbonImmutable::setTestNow();
});

function pedidoEmFila(User $user, string $previsao = '2026-08-13T13:00:00-03:00'): array
{
    $lote = ConsultaLote::create([
        'user_id' => $user->id,
        'plano_id' => (MonitoramentoPlano::porCodigo('gratuito') ?? MonitoramentoPlano::firstOrFail())->id,
        'status' => ConsultaLote::STATUS_CONCLUIDO,
        'total_participantes' => 1,
        'creditos_cobrados' => 98,
        'tab_id' => 'tab-acomp',
        'fontes_selecionadas' => ['registradores_certidao'],
    ]);

    $participante = Participante::create([
        'cliente_id' => donoTeste($user->id),
        'user_id' => $user->id,
        'documento' => '19131243000197',
        'razao_social' => 'IMOVEL TESTE LTDA',
        'uf' => 'SP',
    ]);

    $resultado = ConsultaResultado::create([
        'consulta_lote_id' => $lote->id,
        'participante_id' => $participante->id,
        'status' => ConsultaResultado::STATUS_SUCESSO,
        'resultado_dados' => [
            'consultas_realizadas' => ['registradores_certidao'],
            'registradores_certidao' => [
                'status_consulta' => 'EM_EMISSAO',
                'identificadores' => ['numero_pedido' => 'P26080508027D'],
                'consultado_em' => '2026-08-12T18:36:36-03:00',
                // 4 h úteis a partir de quarta 18h36 = quinta 13h.
                'previsao_entrega_em' => $previsao,
                'mensagem' => 'Pedido protocolado.',
            ],
        ],
        'consultado_em' => now(),
    ]);

    CertidaoPedido::create([
        'user_id' => $user->id,
        'participante_id' => $participante->id,
        'alvo_tipo' => 'participante',
        'alvo_documento' => '19131243000197',
        'tipo' => 'registradores_certidao',
        'slug_obter' => 'registradores/certid/download',
        'estado' => CertidaoPedido::SOLICITADA,
        'correlacao' => ['numero_pedido' => 'P26080508027D'],
        'tentativas' => 0,
        'consulta_lote_id' => $lote->id,
        'solicitado_em' => '2026-08-12 21:36:36',
        // `->utc()` porque o Eloquent grava o Carbon COMO ESTÁ (`fromDateTime` não converte fuso):
        // gravar o horário de Brasília cru guardaria 09h30 numa coluna lida como UTC, que é 06h30
        // em Brasília — o mesmo erro que `ExpedienteCartorio` evita no código de produção.
        'proxima_verificacao_em' => \Carbon\CarbonImmutable::parse('2026-08-13 09:30', 'America/Sao_Paulo')->utc(),
    ]);

    return [$lote, acompanhamentoDe($resultado), $resultado];
}

/** Re-renderiza o painel a partir do MESMO resultado — sem recriar participante (documento único). */
function acompanhamentoDe(ConsultaResultado $resultado): ?array
{
    $blocos = app(ResultadoDetalhePresenter::class)->blocos($resultado, ['registradores_certidao']);

    return collect($blocos)->firstWhere('chave', 'registradores_certidao')['acompanhamento'] ?? null;
}

it('monta a linha do tempo com os horários que o cliente precisa', function () {
    [, $a] = pedidoEmFila(User::factory()->create());

    expect($a)->not->toBeNull()
        ->and($a['protocolo'])->toBe('P26080508027D')
        ->and($a['aberto_agora'])->toBeFalse()
        ->and($a['expediente_label'])->toBe('seg a sex, 9h às 16h');

    $linha = collect($a['linha'])->pluck('quando', 'label');

    // "hoje/amanhã" em vez de data crua: quem olha a trilha quer saber se é hoje.
    expect($linha['Pedido protocolado'])->toBe('hoje, 18h36')
        ->and($linha['Cartório abre'])->toBe('amanhã, 09h00')
        ->and($linha['Conferência automática nº 1'])->toBe('amanhã, 09h30')
        ->and($linha['Prazo do cartório'])->toBe('amanhã, 13h00')
        // A pergunta que ninguém responde numa espera: "e se não chegar?".
        ->and($linha)->toHaveKey('Devolvemos o valor');

    // Mais adiante o dia da semana entra — "17/08" sozinho não diz que é segunda, e é o fim de
    // semana no meio que explica a data estar tão longe. Em português: o locale da app é `en`.
    expect($linha['Devolvemos o valor'])->toMatch('~^(seg|ter|qua|qui|sex|sáb|dom) \d{2}/\d{2}, \d{2}h\d{2}$~');

    // E cada etapa futura explica a REGRA que a produziu, não só o horário.
    $notas = collect($a['linha'])->pluck('nota', 'label');

    expect($notas['Cartório abre'])->toContain('só corre com ele aberto')
        ->and($notas['Prazo do cartório'])->toContain('4 horas úteis')
        ->and($notas['Devolvemos o valor'])->toContain('volta ao seu saldo');
});

it('a linha do tempo está em ordem cronológica', function () {
    [, $a] = pedidoEmFila(User::factory()->create());

    $isos = collect($a['linha'])->pluck('iso')->map(fn ($i) => strtotime($i))->all();

    expect($isos)->toBe(collect($isos)->sort()->values()->all());
});

it('o contador mira o próximo marco futuro, não um que já passou', function () {
    [, $a] = pedidoEmFila(User::factory()->create());

    // 20h de quarta: o próximo marco é a abertura do cartório, não a conferência das 9h30.
    expect($a['eventos'][0]['rotulo'])->toBe('Cartório abre em')
        ->and(\Carbon\CarbonImmutable::parse($a['eventos'][0]['em'])->isFuture())->toBeTrue();

    // E todos os eventos entregues ao navegador são futuros e ordenados.
    $ts = collect($a['eventos'])->pluck('em')->map(fn ($i) => strtotime($i))->all();

    expect($ts)->toBe(collect($ts)->sort()->values()->all())
        ->and(collect($ts)->every(fn ($t) => $t > now()->getTimestamp()))->toBeTrue();
});

it('com o cartório aberto, o contador mira o fechamento antes de mirar um prazo de amanhã', function () {
    // 🔴 15h de quinta com previsão para amanhã: sem o marco de fechamento o contador diria
    // "vence em 20h" — 20 horas de relógio das quais 16 são de cartório fechado. É exatamente o
    // número que já tinha confundido na primeira versão da tela.
    $agora = \Carbon\CarbonImmutable::parse('2026-08-13 15:00', 'America/Sao_Paulo');
    \Illuminate\Support\Carbon::setTestNow($agora);
    \Carbon\CarbonImmutable::setTestNow($agora);

    $user = User::factory()->create();
    [, $a] = pedidoEmFila($user, '2026-08-14T11:00:00-03:00');

    expect($a['aberto_agora'])->toBeTrue()
        ->and($a['eventos'][0]['rotulo'])->toBe('Cartório fecha em')
        ->and(\Carbon\CarbonImmutable::parse($a['eventos'][0]['em'])->setTimezone('America/Sao_Paulo')->format('H:i'))
        ->toBe('16:00');
});

it('o contador mira o prazo do cartório, nunca a próxima conferência', function () {
    // 🔴 Lote 888 (2026-10-08): protocolado 11h35 com previsão 15h35, e o número grande dizia
    // "29m" — era a conferência das 12h05. A cliente leu como prazo de entrega. A conferência é
    // nossa rotina, não marco dela: fica na trilha, fora do contador.
    $agora = \Carbon\CarbonImmutable::parse('2026-08-13 09:10', 'America/Sao_Paulo');
    \Illuminate\Support\Carbon::setTestNow($agora);
    \Carbon\CarbonImmutable::setTestNow($agora);

    [, $a] = pedidoEmFila(User::factory()->create());

    expect($a['eventos'][0]['rotulo'])->toBe('Prazo do cartório vence em')
        ->and(collect($a['eventos'])->pluck('rotulo'))->not->toContain('Próxima conferência automática em')
        ->and($a['contador_inicial'])->toBe('3h 50m 00s')
        ->and(collect($a['linha'])->pluck('label')->implode('|'))->toContain('Conferência automática');
});

it('mostra as conferências JÁ feitas — a prova de que alguém está olhando', function () {
    $user = User::factory()->create();

    // Sem conferência nenhuma, a etapa não existe: "já conferimos 0×" é ruído.
    [, $a, $resultado] = pedidoEmFila($user);
    expect(collect($a['linha'])->pluck('label'))->not->toContain('Já conferimos 1× de até 24');

    // Depois de duas conferências que voltaram "em fila", ela aparece — com o que o cartório disse.
    CertidaoPedido::latest('id')->first()->update([
        'tentativas' => 2,
        'erro' => "A consulta não retornou dados. O pedido ainda está com o status 'Em Aberto'.",
    ]);

    $trilha = acompanhamentoDe($resultado)['linha'];
    $etapa = collect($trilha)->firstWhere('label', 'Já conferimos 2× de até 24');

    // E a PRÓXIMA passa a ser numerada: "estão olhando?" e "até quando?" numa linha só.
    expect(collect($trilha)->pluck('label'))->toContain('Conferência automática nº 3');

    expect($etapa)->not->toBeNull()
        ->and($etapa['estado'])->toBe('feito')
        ->and($etapa['nota'])->toContain('ainda está em fila')
        // Quantas faltam é a outra metade da resposta: sem o fim à vista, ver trabalho acontecendo
        // ainda deixa a pergunta "e isso vai até quando?".
        ->and($etapa['nota'])->toContain('Restam até 22 conferências')
        // A nota de etapa passada normalmente some; nesta ela É a informação.
        ->and($etapa['nota_em_feito'] ?? false)->toBeTrue();
});

it('conferência que trouxe só documento provisório diz isso ao cliente', function () {
    // Pedido #85 (2026-10-08): o cartório anexou o recibo do pedido antes da certidão. O motor
    // retém e segue conferindo; a trilha não pode dizer "a origem não respondeu" — respondeu, com
    // um papel que não é a certidão, e é isso que explica a espera.
    [, , $resultado] = pedidoEmFila(User::factory()->create());

    CertidaoPedido::latest('id')->first()->update([
        'tentativas' => 1,
        'erro' => \App\Services\Consultas\CertidaoPedidoService::ERRO_DOCUMENTO_PROVISORIO,
    ]);

    $etapa = collect(acompanhamentoDe($resultado)['linha'])->firstWhere('label', 'Já conferimos 1× de até 24');

    expect($etapa['nota'])->toContain('recibo do pedido')
        ->and($etapa['nota'])->toContain('a certidão ainda não saiu');
});

it('busca os pedidos do lote de uma vez — não uma consulta por linha', function () {
    // 🔴 `blocos()` roda uma vez por documento da página. Buscando o pedido por linha, um lote de
    // 20 alvos com certidão em fila fazia 20 SELECT em `certidao_pedidos` — N+1 que cresce com a
    // paginação, não com o dado.
    $user = User::factory()->create();
    [, , $resultado] = pedidoEmFila($user);

    $consultas = 0;
    \Illuminate\Support\Facades\DB::listen(function ($q) use (&$consultas) {
        if (str_contains($q->sql, 'certidao_pedidos')) {
            $consultas++;
        }
    });

    $presenter = app(ResultadoDetalhePresenter::class);

    // Três renderizações do MESMO lote — é o que a página faz ao montar várias linhas.
    foreach (range(1, 3) as $_) {
        $presenter->blocos($resultado, ['registradores_certidao']);
    }

    expect($consultas)->toBe(1);
});

it('o contador e a barra já vêm prontos do servidor — a tela não abre vazia', function () {
    [, $a] = pedidoEmFila(User::factory()->create());

    // 20h de quarta, cartório abre 9h de quinta: faltam 13h. Mesmo formato do JS (`HhMMmSSs`),
    // senão o primeiro quadro é servidor e o segundo é navegador, e a troca lê como defeito.
    expect($a['contador_inicial'])->toBe('13h 00m 00s');

    // Barra entre o piso (3%, para não parecer quebrada) e o teto.
    expect($a['barra_inicial'])->toBeGreaterThanOrEqual(3)
        ->and($a['barra_inicial'])->toBeLessThanOrEqual(100);
});

it('o progresso é medido em hora útil — de madrugada o prazo não anda', function () {
    [, $a] = pedidoEmFila(User::factory()->create());

    // Protocolo às 18h36, agora 20h: 1h24 de relógio passou, 0 minuto de expediente.
    expect($a['progresso'])->toBe(0);
});

it('a tela renderiza espera com foco e mantém o cálculo de expediente no servidor', function () {
    $user = User::factory()->create();
    [$lote] = pedidoEmFila($user);

    $html = actingAs($user)->get("/app/consulta/lote/{$lote->id}")->assertOk()->getContent();

    expect($html)->toContain('id="espera-documentos"')
        ->toContain('Seu documento está sendo emitido')
        ->toContain('4 horas úteis')
        ->toContain('13/08/2026 às 13h00')
        ->toContain('Próxima abertura:')
        ->not->toContain('data-pedido-acompanhamento');
});

it('no histórico, lote com documento em emissão não aparece como finalizado', function () {
    // 🔴 Lote 888 (2026-10-08): o lote fecha na etapa 1, e a linha dizia "Finalizado · Concluída
    // às 11h35" com o cartório ainda emitindo o inteiro teor.
    $user = User::factory()->create();
    [$lote] = pedidoEmFila($user);

    $html = actingAs($user)->get('/app/consulta/historico')->assertOk()->getContent();

    expect($html)->toContain('Em emissão')
        ->toContain('Aguardando a origem')
        ->not->toContain('Concluída às');
    $preview = app(\App\Services\Consultas\HistoricoConsultaPresenter::class)->paraLote($lote->load('resultados'));
    expect($preview['resultado']['detalhe'])->toBe('Previsão: 13/08 às 13h00');
});

it('o card do documento em emissão abre com o painel à vista', function () {
    [$lote] = pedidoEmFila($user = User::factory()->create());

    $html = actingAs($user)->get('/app/consulta/lote/'.$lote->id)->assertOk()->getContent();

    expect($html)->toContain('class="espera-foco"')
        ->toContain('aria-current="step"')
        ->toContain('Emissão pela origem')
        ->not->toContain('class="espera-foco" hidden');
});

it('com outras fontes no lote, a espera vira faixa compacta e a mesa nasce aberta', function () {
    $user = User::factory()->create();
    [$lote, , $resultado] = pedidoEmFila($user);
    $dados = $resultado->resultado_dados;
    $dados['consultas_realizadas'][] = 'cndt';
    $dados['cndt'] = ['status_consulta' => 'SUCESSO', 'status' => 'NEGATIVA', 'mensagem' => 'Nada consta.'];
    $dados['_fontes_meta'] = ['registradores_certidao' => ['status' => 'sucesso'], 'cndt' => ['status' => 'sucesso']];
    $resultado->update(['resultado_dados' => $dados]);

    $html = actingAs($user)->get("/app/consulta/lote/{$lote->id}")->assertOk()->getContent();

    expect($html)->toContain('class="espera-faixa"')
        ->toContain('1 documento em emissão')
        ->toContain('13/08/2026 às 13h00')
        ->toContain('data-compacta="1"')
        ->toContain('id="consulta-lote-resultados"')
        ->toContain('consulta-resultado__nova')
        ->not->toContain('class="espera-foco"')
        ->not->toContain('espera-foco__resultados');
});
