<?php

use App\Models\Processo;
use App\Models\ProcessoMovimentacao;
use App\Models\User;
use App\Services\Monitoramento\AgendaPrazos;
use App\Support\IcsFeed;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;

uses(RefreshDatabase::class);

/**
 * Agenda de prazos + feed .ics.
 *
 * Spec: docs/verticais/advocacia/feats/agenda-de-prazos.md
 */
beforeEach(function () {
    $this->user = User::factory()->create();
    $this->agenda = app(AgendaPrazos::class);

    // Publicar a agenda num calendário externo é entitlement de tier (`agenda_ics`, Profissional
    // pra cima desde 2026-08-17). A COLETA e a tela não dependem disso; o feed .ics sim, então os
    // testes de feed precisam de uma assinatura ativa para não bater no 404 do gate.
    (new Database\Seeders\SubscriptionPlanSeeder)->run();
    App\Models\AccountSubscription::create([
        'user_id' => $this->user->id,
        'subscription_plan_id' => App\Models\SubscriptionPlan::where('codigo', 'profissional')->value('id'),
        'status' => 'ativa',
        'ciclo' => 'mensal',
    ]);
});

function processoDaAgenda(int $userId, string $numero = '00419136220068260224', array $extra = []): Processo
{
    return Processo::create(array_merge([
        'user_id' => $userId,
        'numero_cnj' => $numero,
        'numero_formatado' => Processo::formatarNumero($numero),
        'tribunal' => '8.26',
        'classe' => 'Execução Fiscal',
    ], $extra));
}

function movComPrazo(Processo $p, string $prazo, string $texto = 'Certidão de Publicação Expedida'): ProcessoMovimentacao
{
    return ProcessoMovimentacao::create([
        'processo_id' => $p->id,
        'data' => now()->subDays(3)->toDateString(),
        'texto' => $texto,
        'hash' => ProcessoMovimentacao::hashDe($prazo, $texto.$p->id),
        'tier' => ProcessoMovimentacao::TIER_CRITICO,
        'rotulo' => 'certidao de publicacao expedida',
        'prazo_inicio_em' => $prazo,
        'detectada_em' => now(),
    ]);
}

// ── Coleta ──────────────────────────────────────────────────────────────────────

test('prazo futuro entra na agenda; prazo muito antigo sai', function () {
    $processo = processoDaAgenda($this->user->id);
    movComPrazo($processo, now()->addDays(5)->toDateString(), 'Publicação futura');
    movComPrazo($processo, now()->subDays(60)->toDateString(), 'Publicação velha');

    $itens = $this->agenda->montar($this->user->id);

    expect($itens)->toHaveCount(1)
        ->and($itens[0]['tipo'])->toBe(AgendaPrazos::TIPO_PRAZO)
        // "começa a correr", nunca "vence" — nomear como vencimento seria erro material.
        ->and($itens[0]['titulo'])->toContain('Prazo começa a correr');
});

test('prazo que comecou ha poucos dias CONTINUA na agenda', function () {
    // Prazo iniciado anteontem ainda está correndo — é exatamente o que não se pode perder de
    // vista. Some só depois de duas semanas.
    $processo = processoDaAgenda($this->user->id);
    movComPrazo($processo, now()->subDays(2)->toDateString());

    expect($this->agenda->montar($this->user->id))->toHaveCount(1);
});

test('audiencia marcada entra; realizada e cancelada nao', function () {
    processoDaAgenda($this->user->id, '00419136220068260224', [
        'extras' => ['audiencias' => [
            ['data' => now()->addDays(10)->format('d/m/Y'), 'situacao' => 'Designada', 'audiencia' => 'Conciliação'],
            ['data' => now()->addDays(11)->format('d/m/Y'), 'situacao' => 'Realizada', 'audiencia' => 'Instrução'],
            ['data' => now()->addDays(12)->format('d/m/Y'), 'situacao' => 'Cancelada', 'audiencia' => 'Instrução'],
        ]],
    ]);

    $itens = $this->agenda->montar($this->user->id);

    expect($itens)->toHaveCount(1)
        ->and($itens[0]['tipo'])->toBe(AgendaPrazos::TIPO_AUDIENCIA)
        ->and($itens[0]['titulo'])->toContain('Audiência de Conciliação');
});

test('duas audiencias do mesmo processo tem uid distinto', function () {
    processoDaAgenda($this->user->id, '00419136220068260224', [
        'extras' => ['audiencias' => [
            ['data' => now()->addDays(10)->format('d/m/Y'), 'situacao' => 'Designada', 'audiencia' => 'Conciliação'],
            ['data' => now()->addDays(20)->format('d/m/Y'), 'situacao' => 'Designada', 'audiencia' => 'Instrução'],
        ]],
    ]);

    $uids = $this->agenda->montar($this->user->id)->pluck('uid');

    // Sem o índice no UID o segundo evento sobrescreveria o primeiro no calendário.
    expect($uids)->toHaveCount(2)
        ->and($uids->unique())->toHaveCount(2);
});

test('a agenda nunca mistura processo de outro usuario', function () {
    $outro = User::factory()->create();
    movComPrazo(processoDaAgenda($outro->id), now()->addDays(5)->toDateString());

    expect($this->agenda->montar($this->user->id))->toBeEmpty();
});

test('audiencia com data ilegivel nao quebra a agenda', function () {
    processoDaAgenda($this->user->id, '00419136220068260224', [
        'extras' => ['audiencias' => [
            ['data' => 'a definir', 'situacao' => 'Designada', 'audiencia' => 'Conciliação'],
            ['data' => null, 'situacao' => 'Designada', 'audiencia' => 'Instrução'],
            'lixo',
        ]],
    ]);

    expect($this->agenda->montar($this->user->id))->toBeEmpty();
});

test('agrupa por semana', function () {
    $processo = processoDaAgenda($this->user->id);
    $segunda = now()->addWeek()->startOfWeek();
    movComPrazo($processo, $segunda->toDateString(), 'A');
    movComPrazo($processo, $segunda->copy()->addDays(2)->toDateString(), 'B');
    movComPrazo($processo, $segunda->copy()->addWeek()->toDateString(), 'C');

    $semanas = $this->agenda->porSemana($this->agenda->montar($this->user->id));

    expect($semanas)->toHaveCount(2)
        ->and($semanas[0]['itens'])->toHaveCount(2)
        ->and($semanas[1]['itens'])->toHaveCount(1);
});

test('a agenda diz por qual via a parte foi intimada, e nao o rotulo cru', function () {
    // O `rotulo` é chave de classificação (minúsculo, sem acento, até 150 caracteres): na certidão
    // de não leitura ele é um blob que ocupa a linha inteira e não explica a data a ninguém.
    $processo = processoDaAgenda($this->user->id);

    movComPrazo(
        $processo,
        now()->addDays(3)->toDateString(),
        'Certidão de Publicação Expedida Relação: 0567/2026 Data da Publicação: 05/08/2026',
    );
    movComPrazo(
        $processo,
        now()->addDays(4)->toDateString(),
        'Certidão de Não Consulta ao Teor da Informação - Contagem de Prazo do Ato - Expedida '
        .'Certidão de Não Leitura - INTIMAÇÃO - Contagem de Prazo do Ato',
    );

    $detalhes = $this->agenda->montar($this->user->id)->pluck('detalhe')->all();

    expect($detalhes)->toContain('Publicação no DJE')
        ->and($detalhes)->toContain('Decurso da leitura no portal eletrônico');
});

// ── .ics ────────────────────────────────────────────────────────────────────────

test('o ics gerado tem a estrutura minima e usa CRLF', function () {
    $ics = IcsFeed::montar([[
        'uid' => 'prazo-1',
        'data' => Carbon::parse('2026-08-15'),
        'titulo' => 'Prazo começa a correr',
        'detalhe' => 'Publicação',
    ]], 'Agenda', 'oficialdata.com.br');

    expect($ics)->toStartWith("BEGIN:VCALENDAR\r\n")
        ->and($ics)->toContain('VERSION:2.0')
        ->and($ics)->toContain('UID:prazo-1@oficialdata.com.br')
        // Dia inteiro: a fonte dá a data, nunca a hora. DTEND é exclusivo no RFC.
        ->and($ics)->toContain('DTSTART;VALUE=DATE:20260815')
        ->and($ics)->toContain('DTEND;VALUE=DATE:20260816')
        ->and($ics)->toContain('END:VCALENDAR')
        // CRLF é obrigatório (RFC 5545 §3.1); LF sozinho faz parser estrito recusar o arquivo.
        ->and(substr_count($ics, "\r\n"))->toBeGreaterThan(5);
});

test('o ics escapa virgula, ponto-e-virgula e barra invertida', function () {
    $ics = IcsFeed::montar([[
        'uid' => 'x-1',
        'data' => Carbon::parse('2026-08-15'),
        // Vírgula sem escape faz o SUMMARY virar lista de valores e o resto do título sumir —
        // no nosso caso, o número do processo.
        'titulo' => 'Prazo, processo 0041913-62; classe C\\D',
    ]], 'Agenda', 'x.test');

    expect($ics)->toContain('SUMMARY:Prazo\, processo 0041913-62\; classe C\\\\D');
});

test('linha longa e dobrada em 75 octetos sem partir caractere multibyte', function () {
    $ics = IcsFeed::montar([[
        'uid' => 'x-1',
        'data' => Carbon::parse('2026-08-15'),
        'titulo' => str_repeat('Ação de execução fiscal ', 12),
    ]], 'Agenda', 'x.test');

    foreach (explode("\r\n", $ics) as $linha) {
        expect(strlen($linha))->toBeLessThanOrEqual(75);
    }

    // Dobrar mal produz UTF-8 inválido e o cliente descarta o calendário inteiro.
    expect(mb_check_encoding($ics, 'UTF-8'))->toBeTrue();
});

test('calendario vazio ainda e um ics valido', function () {
    $ics = IcsFeed::montar([], 'Agenda', 'x.test');

    expect($ics)->toContain('BEGIN:VCALENDAR')
        ->and($ics)->toContain('END:VCALENDAR')
        ->and($ics)->not->toContain('BEGIN:VEVENT');
});

// ── Feed HTTP ───────────────────────────────────────────────────────────────────

test('o feed nao exige sessao e serve o calendario do dono do token', function () {
    $processo = processoDaAgenda($this->user->id);
    movComPrazo($processo, now()->addDays(5)->toDateString());

    $this->actingAs($this->user)->post('/app/prazos/token')->assertOk();
    $token = $this->user->fresh()->agenda_token;

    // Sem `actingAs`: é o robô do Google que busca.
    $resposta = $this->get("/agenda/{$token}.ics");

    $resposta->assertOk();
    expect($resposta->headers->get('content-type'))->toContain('text/calendar')
        ->and($resposta->headers->get('x-robots-tag'))->toContain('noindex')
        ->and($resposta->getContent())->toContain('BEGIN:VEVENT')
        ->and($resposta->getContent())->toContain('Prazo começa a correr');
});

test('o uid e ESTAVEL entre duas requisicoes — o calendario nao duplica no sync', function () {
    $processo = processoDaAgenda($this->user->id);
    movComPrazo($processo, now()->addDays(5)->toDateString());

    $this->actingAs($this->user)->post('/app/prazos/token');
    $token = $this->user->fresh()->agenda_token;

    $extrairUid = fn (string $ics) => preg_match('/UID:(.+)/', $ics, $m) ? trim($m[1]) : null;

    $primeiro = $extrairUid($this->get("/agenda/{$token}.ics")->getContent());
    $segundo = $extrairUid($this->get("/agenda/{$token}.ics")->getContent());

    expect($primeiro)->not->toBeNull()->and($segundo)->toBe($primeiro);
});

test('o feed nao vaza teor completo do ato nem valor da causa', function () {
    $processo = processoDaAgenda($this->user->id, '00419136220068260224', ['valor_acao' => 987654.32]);
    movComPrazo(
        $processo,
        now()->addDays(5)->toDateString(),
        'Certidão de Publicação Expedida Teor do ato: SEGREDO DE JUSTIÇA CONTEUDO INTEGRAL DO DESPACHO',
    );

    $this->actingAs($this->user)->post('/app/prazos/token');
    $conteudo = $this->get('/agenda/'.$this->user->fresh()->agenda_token.'.ics')->getContent();

    // Escopo mínimo: o feed atravessa serviços de terceiro.
    expect($conteudo)->not->toContain('SEGREDO DE JUSTIÇA')
        ->not->toContain('CONTEUDO INTEGRAL')
        ->not->toContain('987654');

    // DESDOBRAR antes de procurar frase: o RFC 5545 quebra a linha em 75 octetos e continua com
    // `CRLF + espaço`, então qualquer frase longa o bastante aparece partida no meio. Procurar no
    // conteúdo cru dava falso negativo assim que a DESCRIPTION cresceu.
    $desdobrado = str_replace("\r\n ", '', $conteudo);

    // A ressalva viaja DENTRO do evento: fora do produto ninguém viu a tela.
    expect($desdobrado)->toContain('não constitui aviso oficial de prazo');
});

test('token invalido, curto ou revogado devolve 404 e nunca dado alheio', function () {
    $processo = processoDaAgenda($this->user->id);
    movComPrazo($processo, now()->addDays(5)->toDateString());

    $this->actingAs($this->user)->post('/app/prazos/token');
    $token = $this->user->fresh()->agenda_token;

    $this->get('/agenda/'.str_repeat('z', 48).'.ics')->assertNotFound();
    $this->get('/agenda/curto.ics')->assertNotFound();

    $this->actingAs($this->user)->delete('/app/prazos/token')->assertOk();

    $this->get("/agenda/{$token}.ics")->assertNotFound();
    expect($this->user->fresh()->agenda_token)->toBeNull();
});

test('rotacionar o token invalida o anterior', function () {
    $this->actingAs($this->user)->post('/app/prazos/token');
    $antigo = $this->user->fresh()->agenda_token;

    $this->actingAs($this->user)->post('/app/prazos/token');
    $novo = $this->user->fresh()->agenda_token;

    expect($novo)->not->toBe($antigo);
    $this->get("/agenda/{$antigo}.ics")->assertNotFound();
    $this->get("/agenda/{$novo}.ics")->assertOk();
});

test('o token e opaco: nao contem o id do usuario nem e previsivel', function () {
    $this->actingAs($this->user)->post('/app/prazos/token');
    $token = $this->user->fresh()->agenda_token;

    // A propriedade real é o token não ser DERIVADO do id — não que os dígitos do id nunca
    // apareçam nele. `not->toContain('63')` numa string aleatória de 48 caracteres falha ~2 em 3
    // execuções por puro acaso (medido em 2026-08-06), e teste que falha sozinho treina a equipe a
    // ignorar a suíte. O que se afirma agora é que o id não é a semente: nem o token inteiro, nem
    // prefixo, nem sufixo.
    expect(strlen($token))->toBe(48)
        ->and($token)->not->toBe((string) $this->user->id)
        ->and(str_starts_with($token, (string) $this->user->id))->toBeFalse()
        ->and(str_ends_with($token, (string) $this->user->id))->toBeFalse();

    // Dois usuários nunca recebem o mesmo token.
    $outro = User::factory()->create();
    $this->actingAs($outro)->post('/app/prazos/token');

    expect($outro->fresh()->agenda_token)->not->toBe($token);
});

test('usuario sem prazo recebe calendario vazio valido, nao erro', function () {
    $this->actingAs($this->user)->post('/app/prazos/token');

    $resposta = $this->get('/agenda/'.$this->user->fresh()->agenda_token.'.ics');

    $resposta->assertOk();
    expect($resposta->getContent())->toContain('BEGIN:VCALENDAR')
        ->and($resposta->getContent())->not->toContain('BEGIN:VEVENT');
});

// ── Tela ────────────────────────────────────────────────────────────────────────

test('a tela lista os compromissos e exige autenticacao', function () {
    $this->get('/app/prazos')->assertRedirect('/login');

    $processo = processoDaAgenda($this->user->id);
    movComPrazo($processo, now()->addDays(5)->toDateString());

    $this->actingAs($this->user)->get('/app/prazos')
        ->assertOk()
        // Título da PRÓPRIA tela. Antes aqui estava 'Prazos e audiências', que só existia no
        // rótulo da sidebar: um teste de tela passava a depender do nome do item de menu.
        ->assertSee('Agenda de prazos')
        ->assertSee('Prazo começa a correr')
        // A ressalva também na tela.
        ->assertSee('não constitui aviso oficial de prazo', false);
});

/**
 * A tela abre pelo que vem, não pelo que passou.
 *
 * A janela guarda 14 dias de passado de propósito (prazo iniciado anteontem ainda corre), mas em
 * ordem crescente isso fazia a página abrir pelo que já começou — o próximo compromisso só
 * aparecia depois de rolar tudo. O passado continua na tela, num bloco retrátil próprio.
 */
test('o passado sai da lista principal e vira bloco próprio, sem sumir da agenda', function () {
    $processo = processoDaAgenda($this->user->id);
    movComPrazo($processo, now()->subDays(3)->toDateString(), 'Publicação de três dias atrás');
    movComPrazo($processo, now()->addDays(5)->toDateString(), 'Publicação de daqui a cinco dias');

    $resposta = $this->actingAs($this->user)->get('/app/prazos')->assertOk();

    $naLista = collect($resposta->viewData('semanas'))->flatMap(fn (array $s) => $s['itens']);

    expect($naLista)->toHaveCount(1)
        ->and($naLista->first()['data']->toDateString())->toBe(now()->addDays(5)->toDateString())
        ->and($resposta->viewData('emCurso'))->toHaveCount(1)
        // O total da tela não muda: o item foi movido de lugar, não descartado.
        ->and($resposta->viewData('total'))->toBe(2);

    $resposta->assertSee('Eventos anteriores')
        ->assertDontSee('ainda correm')
        ->assertDontSee('prazo já em curso');
});

test('o resumo do topo responde qual é o próximo compromisso antes de qualquer rolagem', function () {
    $processo = processoDaAgenda($this->user->id);
    movComPrazo($processo, now()->subDays(2)->toDateString(), 'Já em curso');
    movComPrazo($processo, now()->addDay()->toDateString(), 'Começa amanhã');
    movComPrazo($processo, now()->addDays(40)->toDateString(), 'Começa em quarenta dias');

    $resposta = $this->actingAs($this->user)->get('/app/prazos')->assertOk();
    $resumo = $resposta->viewData('resumo');

    expect($resumo['proximo']['data']->toDateString())->toBe(now()->addDay()->toDateString())
        ->and($resumo['em_curso'])->toBe(1)
        // 40 dias está na janela de 90, mas fora dos 30 — a contagem de 30 dias não pode inflar.
        ->and($resumo['em_30_dias'])->toBe(1)
        ->and($resumo['audiencias'])->toBe(0);

    // A lista por dia mantém o próximo evento visível, sem os KPIs antigos.
    $resposta->assertSee('Amanhã ·')
        ->assertSee('Agenda de prazos')
        ->assertDontSee('Próximo compromisso');
});

/**
 * O calendário recebe a janela INTEIRA, incluindo o passado.
 *
 * A lista separa por leitura; o grid do mês não pode ter buraco — dia 21 vazio num mês em que
 * havia prazo é a tela mentindo sobre o que já foi lido do tribunal.
 */
test('o calendário recebe todos os compromissos e não carrega o teor do ato', function () {
    $processo = processoDaAgenda($this->user->id);
    movComPrazo($processo, now()->subDays(3)->toDateString(), 'Data da Publicação: teor longo do ato');
    movComPrazo($processo, now()->addDays(5)->toDateString(), 'Data da Publicação: outro teor longo');

    $resposta = $this->actingAs($this->user)->get('/app/prazos')->assertOk();
    $calendario = $resposta->viewData('calendario');

    expect($calendario)->toHaveCount(2)
        ->and($calendario[0])->toHaveKeys(['data', 'tipo', 'cor', 'acao', 'parte', 'processo', 'url', 'monitorado'])
        ->and($calendario[0]['data'])->toBe(now()->subDays(3)->toDateString())
        // A ilha de dados vai inteira para o HTML: teor do ato ali seria vazamento gratuito na
        // fonte da página.
        ->and($calendario[0])->not->toHaveKey('texto')
        ->and($calendario[0]['detalhe'])->toBe('Publicação no DJE');

    // O mês que abre e o dia já expandido são o PRÓXIMO compromisso, não hoje nem o passado.
    expect($resposta->viewData('janela')['foco'])->toBe(now()->addDays(5)->toDateString());
});

test('sem nada à frente, o calendário abre no último compromisso que começou', function () {
    $processo = processoDaAgenda($this->user->id);
    movComPrazo($processo, now()->subDays(9)->toDateString(), 'Antiga');
    movComPrazo($processo, now()->subDays(2)->toDateString(), 'Mais recente');

    $resposta = $this->actingAs($this->user)->get('/app/prazos')->assertOk();

    expect($resposta->viewData('janela')['foco'])->toBe(now()->subDays(2)->toDateString())
        ->and($resposta->viewData('semanas'))->toBeEmpty()
        ->and($resposta->viewData('emCurso'))->toHaveCount(2)
        // Do mais recente para o mais antigo: entre os que já começaram, o de ontem é o que ainda
        // tem prazo sobrando.
        ->and($resposta->viewData('emCurso')->first()['data']->toDateString())->toBe(now()->subDays(2)->toDateString());
});

test('a tela sem token nao mostra endereco de feed nenhum', function () {
    $html = $this->actingAs($this->user)->get('/app/prazos')->assertOk()->getContent();

    expect($html)->toContain('Gerar endereço')
        ->and($html)->not->toContain('/agenda/');
});

// ── Destravamento: pagar o monitoramento apaga os dois avisos ───────────────────

/**
 * A lacuna de cobertura é relatada em DOIS lugares — o banner de `/app/prazos` (com contagem por
 * processo) e a trava na linha do tempo de cada processo. Assinar tem que apagar os dois; um aviso
 * que sobrevive ao pagamento é pior que aviso nenhum, porque o usuário pagou para removê-lo.
 */
test('assinar UM processo desconta do banner sem apagá-lo — os outros continuam descobertos', function () {
    $a = processoDaAgenda($this->user->id, '00419136220068260224');
    $b = processoDaAgenda($this->user->id, '10036434720248260344');
    $c = processoDaAgenda($this->user->id, '10009261020268260053');

    // Dois compromissos no MESMO processo: o banner conta PROCESSO, não item — duas datas do
    // mesmo feito são uma lacuna de cobertura só.
    movComPrazo($a, now()->addDays(3)->toDateString(), 'Publicação A1');
    movComPrazo($a, now()->addDays(4)->toDateString(), 'Publicação A2');
    movComPrazo($b, now()->addDays(5)->toDateString(), 'Publicação B');
    movComPrazo($c, now()->addDays(6)->toDateString(), 'Publicação C');

    $this->actingAs($this->user)->get('/app/prazos')
        ->assertOk()
        ->assertSee('3 processos desta agenda não estão sendo monitorados.');

    // Assina só um.
    $b->forceFill(['monitorado' => true, 'monitorado_desde' => now()])->save();

    $this->actingAs($this->user)->get('/app/prazos')
        ->assertOk()
        ->assertSee('2 processos desta agenda não estão sendo monitorados.')
        ->assertDontSee('3 processos desta agenda');

    // Sobrou um: o texto vira singular em vez de dizer "1 processos".
    $a->forceFill(['monitorado' => true, 'monitorado_desde' => now()])->save();

    $this->actingAs($this->user)->get('/app/prazos')
        ->assertOk()
        ->assertSee('1 processo desta agenda não está sendo monitorado.');
});

test('assinar TODOS apaga o banner e o selo de cada linha, sem mexer nos compromissos', function () {
    $a = processoDaAgenda($this->user->id, '00419136220068260224');
    $b = processoDaAgenda($this->user->id, '10036434720248260344');
    movComPrazo($a, now()->addDays(3)->toDateString(), 'Publicação A');
    movComPrazo($b, now()->addDays(5)->toDateString(), 'Publicação B');

    Processo::where('user_id', $this->user->id)
        ->update(['monitorado' => true, 'monitorado_desde' => now()]);

    $this->actingAs($this->user)->get('/app/prazos')
        ->assertOk()
        ->assertDontSee('não estão sendo monitorados')
        ->assertDontSee('Sem monitoramento')
        ->assertDontSee('não reconsultado desde então')
        // Os prazos em si não dependem de assinatura — some o aviso, não o conteúdo.
        ->assertSee('Prazo começa a correr');

    expect($this->agenda->montar($this->user->id))->toHaveCount(2)
        ->and($this->agenda->montar($this->user->id)->pluck('ressalva')->filter())->toBeEmpty();
});

test('o feed .ics perde a ressalva de cobertura assim que o processo passa a ser monitorado', function () {
    $processo = processoDaAgenda($this->user->id);
    movComPrazo($processo, now()->addDays(5)->toDateString());
    $this->actingAs($this->user)->post('/app/prazos/token');
    $token = $this->user->fresh()->agenda_token;

    // Desdobra: o RFC 5545 quebra em 75 octetos e a frase apareceria partida.
    $semAssinatura = str_replace("\r\n ", '', $this->get('/agenda/'.$token.'.ics')->getContent());
    expect($semAssinatura)->toContain('Processo fora do monitoramento');

    $processo->forceFill(['monitorado' => true, 'monitorado_desde' => now()])->save();

    $comAssinatura = str_replace("\r\n ", '', $this->get('/agenda/'.$token.'.ics')->getContent());
    expect($comAssinatura)->not->toContain('Processo fora do monitoramento')
        // O evento continua lá — só a ressalva sai.
        ->and($comAssinatura)->toContain('Prazo começa a correr');
});
