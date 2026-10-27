<?php

use App\Models\Processo;
use App\Models\ProcessoColagem;
use App\Models\ProcessoMovimentacao;
use App\Models\ProcessoPasta;
use App\Models\User;
use App\Services\Monitoramento\AcompanhamentoColagem;
use App\Services\Monitoramento\ProgressoVarredura;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

// Retrato da tela de acompanhamento do lote colado.
// Spec: docs/produtos/monitoramento-processos/colar-varios-cnj-acompanhamento.md

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->freezeTime();
    $this->user = User::factory()->create();
    $this->pasta = ProcessoPasta::create(['user_id' => $this->user->id, 'nome' => 'Lista A']);
    $this->confirmada = now()->subMinutes(10)->startOfSecond();
});

function acProcesso(User $user, string $numero, array $extra = []): Processo
{
    return Processo::create(['user_id' => $user->id, 'numero_cnj' => $numero,
        'numero_formatado' => Processo::formatarNumero($numero), 'monitorado' => true] + $extra);
}

function acItem(string $numero, string $situacao, ?int $processoId, ?string $tribunal = 'TJSP', array $extra = []): array
{
    return $extra + ['numero' => $numero, 'numero_formatado' => Processo::formatarNumero($numero), 'tribunal' => $tribunal,
        'grupo' => 'buscar', 'motivo' => null, 'preco' => 1.2, 'situacao' => $situacao, 'processo_id' => $processoId, 'erro' => null];
}

function acColagem(object $t, array $itens): ProcessoColagem
{
    return ProcessoColagem::create(['user_id' => $t->user->id, 'pasta_id' => $t->pasta->id, 'pasta_nome' => $t->pasta->nome,
        'itens' => $itens, 'cobrado' => 2.4, 'confirmada_em' => $t->confirmada]);
}

function acExecucao(Processo $p, string $desfecho, DateTimeInterface $em, float $estornado = 0, ?array $detalhes = null): void
{
    DB::table('monitoramento_execucoes')->insert(['user_id' => $p->user_id, 'tipo' => 'processo', 'alvo_id' => $p->id,
        'alvo_rotulo' => $p->numero_formatado, 'desfecho' => $desfecho, 'novidades' => 0,
        'valor_estornado' => $estornado, 'created_at' => $em, 'detalhes' => $detalhes === null ? null : json_encode($detalhes)]);
}

function acSnapshot(ProcessoColagem $c): array
{
    return app(AcompanhamentoColagem::class)->snapshot($c->fresh());
}

test('buscando com execução sem_novidade fica pronto com classe e movimentações', function () {
    $p = acProcesso($this->user, '10123456720238260100', ['classe' => 'Procedimento Comum Cível',
        'polos' => ['autor' => 'Empresa Exemplo Ltda.', 'reu' => 'Banco Alfa S.A.']]);
    ProcessoMovimentacao::create(['processo_id' => $p->id, 'data' => '2026-10-01', 'texto' => 'Juntada',
        'hash' => ProcessoMovimentacao::hashDe('2026-10-01', 'Juntada'.$p->id), 'tier' => ProcessoMovimentacao::TIER_RELEVANTE]);
    acExecucao($p, 'sem_novidade', $this->confirmada->copy()->addMinutes(2));

    $s = acSnapshot(acColagem($this, [acItem('10123456720238260100', ProcessoColagem::BUSCANDO, $p->id)]));

    $item = $s['itens'][0];
    expect($s['estado'])->toBe('concluida')
        ->and($item['grupo'])->toBe('prontos')
        ->and($item['classe'])->toBe('Procedimento Comum Cível')
        ->and($item['polos'])->toBe('Empresa Exemplo Ltda. × Banco Alfa S.A.')
        ->and($item['movimentacoes'])->toBe(1)
        ->and($item['url'])->toBe(route('app.processos.show', $p->id))
        ->and($s['movimentacoes'])->toBe(1)
        ->and($s['encerrada_em'])->toBe($this->confirmada->copy()->addMinutes(2)->toIso8601String());
});

test('execução anterior à confirmação é ignorada', function () {
    $p = acProcesso($this->user, '20123456720238260100');
    acExecucao($p, 'sem_novidade', $this->confirmada->copy()->subDay());

    $s = acSnapshot(acColagem($this, [acItem('20123456720238260100', ProcessoColagem::BUSCANDO, $p->id)]));

    expect($s['itens'][0]['grupo'])->toBe('na_fila')->and($s['estado'])->toBe('andamento')->and($s['encerrada_em'])->toBeNull();
});

test('nao_localizado vai para atenção com o valor devolvido', function () {
    $p = acProcesso($this->user, '30123456720238260100');
    acExecucao($p, 'nao_localizado', $this->confirmada->copy()->addMinutes(3), 1.2);

    $s = acSnapshot(acColagem($this, [acItem('30123456720238260100', ProcessoColagem::BUSCANDO, $p->id)]));

    expect($s['itens'][0]['grupo'])->toBe('atencao')
        ->and($s['itens'][0]['motivo'])->toBe('Não localizado')
        ->and($s['itens'][0]['valor_devolvido'])->toBe(1.2)
        ->and($s['devolvido'])->toBe(1.2);
});

test('tribunal sem resposta vai para atenção com a promessa da próxima verificação', function () {
    $p = acProcesso($this->user, '31123456720238260100');
    acExecucao($p, 'sem_resposta', $this->confirmada->copy()->addMinutes(3));

    $s = acSnapshot(acColagem($this, [acItem('31123456720238260100', ProcessoColagem::BUSCANDO, $p->id)]));

    // "Fora do ar" é só a fonte desligada (`indisponivel`); sem resposta não prova queda do tribunal.
    expect($s['itens'][0]['grupo'])->toBe('atencao')
        ->and($s['itens'][0]['motivo'])->toBe('Tribunal sem resposta · tentamos de novo na próxima verificação');
});

test('tribunal que respondeu mas não abriu o processo não aparece como fora do ar', function () {
    $p = acProcesso($this->user, '31223456720238260100');
    acExecucao($p, 'sem_resposta', $this->confirmada->copy()->addMinutes(3), 0, ['tribunal_respondeu' => true]);
    $q = acProcesso($this->user, '31323456720238260100');
    acExecucao($q, 'indisponivel', $this->confirmada->copy()->addMinutes(3));

    $s = acSnapshot(acColagem($this, [
        acItem($p->numero_cnj, ProcessoColagem::BUSCANDO, $p->id),
        acItem($q->numero_cnj, ProcessoColagem::BUSCANDO, $q->id),
    ]));
    $motivos = collect($s['itens'])->pluck('motivo', 'numero_formatado');

    expect($motivos[$p->numero_formatado])->toBe('Tribunal não abriu o processo · pode estar em outro sistema do tribunal')
        ->and($motivos[$q->numero_formatado])->toBe('Tribunal fora do ar · tentamos de novo na próxima verificação')
        ->and($s['tribunais'][0]['resumo'])->toBe('0 de 2 · 1 não aberto, 1 fora do ar');
});

test('sem execução e cache na etapa 2 fica em busca com o rótulo da etapa', function () {
    $p = acProcesso($this->user, '40123456720238260100');
    app(ProgressoVarredura::class)->consultando(collect([$p]), 'TJSP');

    $s = acSnapshot(acColagem($this, [acItem('40123456720238260100', ProcessoColagem::BUSCANDO, $p->id)]));

    expect($s['itens'][0]['grupo'])->toBe('em_busca')->and($s['itens'][0]['etapa'])->toBe('Consultando TJSP');
});

test('sem execução e sem cache fica na fila', function () {
    $p = acProcesso($this->user, '41123456720238260100');

    $s = acSnapshot(acColagem($this, [acItem('41123456720238260100', ProcessoColagem::BUSCANDO, $p->id)]));

    expect($s['itens'][0]['grupo'])->toBe('na_fila')->and($s['contagem']['na_fila'])->toBe(1);
});

test('processo excluído vira atenção', function () {
    $p = acProcesso($this->user, '50123456720238260100', ['excluido_em' => now(), 'arquivado_em' => now(), 'monitorado' => false]);

    $s = acSnapshot(acColagem($this, [
        acItem('50123456720238260100', ProcessoColagem::BUSCANDO, $p->id),
        acItem('51123456720238260100', ProcessoColagem::BUSCANDO, 999999),
    ]));

    expect(array_column($s['itens'], 'grupo'))->toBe(['atencao', 'atencao'])
        ->and($s['itens'][0]['motivo'])->toBe('Processo excluído do acervo')
        ->and($s['itens'][0]['url'])->toBeNull();
});

test('só religados e já monitorados: concluída na hora, encerrada_em = confirmada_em, restam nulo', function () {
    $religado = acProcesso($this->user, '60123456720238260100');
    $jaMon = acProcesso($this->user, '61123456720238260100');

    $s = acSnapshot(acColagem($this, [
        acItem('60123456720238260100', ProcessoColagem::RELIGADO, $religado->id, 'TJSP', ['grupo' => 'religar']),
        acItem('61123456720238260100', ProcessoColagem::JA_MONITORADO, $jaMon->id, 'TJSP', ['grupo' => 'monitorado']),
    ]));

    expect($s['estado'])->toBe('concluida')
        ->and($s['encerrada_em'])->toBe($this->confirmada->toIso8601String())
        ->and($s['restam_segundos'])->toBeNull()
        ->and($s['contagem']['acompanhados'])->toBe(1)
        ->and($s['contagem']['prontos'])->toBe(1)
        ->and($s['contagem']['ja_no_acervo'])->toBe(1)
        ->and($s['itens'][0]['etapa'])->toBe('já tinha histórico · monitoramento religado');
});

test('restam só aparece com três execuções', function () {
    $ps = collect(range(1, 5))->map(fn ($i) => acProcesso($this->user, "7{$i}123456720238260100"));
    $itens = $ps->map(fn ($p) => acItem($p->numero_cnj, ProcessoColagem::BUSCANDO, $p->id))->all();
    acExecucao($ps[0], 'sem_novidade', $this->confirmada->copy()->addMinutes(1));
    acExecucao($ps[1], 'sem_novidade', $this->confirmada->copy()->addMinutes(2));
    $colagem = acColagem($this, $itens);

    $antes = acSnapshot($colagem)['restam_segundos'];
    acExecucao($ps[2], 'novidade', $this->confirmada->copy()->addMinutes(3));
    $depois = acSnapshot($colagem)['restam_segundos'];

    // 2 pendentes × 600 s decorridos ÷ 3 com execução
    expect($antes)->toBeNull()->and($depois)->toBe(400);
});

test('estado do tribunal segue a precedência consultando > fila > atencao > pronto', function () {
    $mk = fn (string $n) => acProcesso($this->user, $n);
    $spBusca = $mk('81123456720238260100');
    $spPronto = $mk('82123456720238260100');
    $mgFila = $mk('83123456720238130024');
    $mgAtencao = $mk('84123456720238130024');
    $trtAtencao = $mk('85123456720235020034');
    $trtPronto = $mk('86123456720235020034');
    $trfPronto = $mk('87123456720224036100');
    app(ProgressoVarredura::class)->consultando(collect([$spBusca]), 'TJSP');
    foreach ([$spPronto, $trtPronto, $trfPronto] as $p) {
        acExecucao($p, 'sem_novidade', $this->confirmada->copy()->addMinute());
    }
    foreach ([$mgAtencao, $trtAtencao] as $p) {
        acExecucao($p, 'nao_localizado', $this->confirmada->copy()->addMinute());
    }

    $s = acSnapshot(acColagem($this, [
        acItem($spBusca->numero_cnj, ProcessoColagem::BUSCANDO, $spBusca->id, 'TJSP'),
        acItem($spPronto->numero_cnj, ProcessoColagem::BUSCANDO, $spPronto->id, 'TJSP'),
        acItem($mgFila->numero_cnj, ProcessoColagem::BUSCANDO, $mgFila->id, 'TJMG'),
        acItem($mgAtencao->numero_cnj, ProcessoColagem::BUSCANDO, $mgAtencao->id, 'TJMG'),
        acItem($trtAtencao->numero_cnj, ProcessoColagem::BUSCANDO, $trtAtencao->id, 'TRT2'),
        acItem($trtPronto->numero_cnj, ProcessoColagem::BUSCANDO, $trtPronto->id, 'TRT2'),
        acItem($trfPronto->numero_cnj, ProcessoColagem::BUSCANDO, $trfPronto->id, 'TRF3'),
    ]));

    $por = collect($s['tribunais'])->keyBy('sigla');
    expect($por['TJSP']['nome'])->toBe('São Paulo')->and($por['TRT2']['nome'])->toBe('Trabalho — São Paulo (capital e Grande SP)')
        ->and($por['TJSP']['estado'])->toBe('consultando')->and($por['TJSP']['resumo'])->toBe('1 de 2 · consultando')
        ->and($por['TJMG']['estado'])->toBe('fila')->and($por['TJMG']['resumo'])->toBe('0 de 2 · aguardando a vez')
        ->and($por['TRT2']['estado'])->toBe('atencao')->and($por['TRT2']['resumo'])->toBe('1 de 2 · 1 não localizado')
        ->and($por['TRF3']['estado'])->toBe('pronto')->and($por['TRF3']['resumo'])->toBe('1 de 1 pronto');
});

test('fora da busca e falhas aparecem com o motivo', function () {
    $s = acSnapshot(acColagem($this, [
        acItem('0000000', ProcessoColagem::FORA, null, null, ['grupo' => 'invalido', 'numero_formatado' => '0000000-00.2024', 'motivo' => 'Número fora do padrão CNJ ou com dígito verificador errado.']),
        acItem('91123456720238260100', ProcessoColagem::FALHA, null, 'TJSP', ['erro' => 'Não foi possível monitorar.']),
        acItem('92123456720238260100', ProcessoColagem::PAUSADO_SALDO, acProcesso($this->user, '92123456720238260100')->id),
    ]));

    expect(array_column($s['itens'], 'grupo'))->toBe(['fora', 'atencao', 'atencao'])
        ->and($s['itens'][0]['motivo'])->toBe('Número fora do padrão CNJ ou com dígito verificador errado.')
        ->and($s['itens'][1]['motivo'])->toBe('Não foi possível monitorar.')
        ->and($s['itens'][2]['motivo'])->toBe('Pausado: saldo insuficiente')
        ->and($s['contagem']['fora'])->toBe(1)
        ->and($s['estado'])->toBe('concluida');
});

test('eventos contam a confirmação, cada desfecho e a conclusão, do mais recente ao mais antigo', function () {
    $a = acProcesso($this->user, '93123456720238260100');
    $b = acProcesso($this->user, '94123456720238260100');
    acExecucao($a, 'novidade', $this->confirmada->copy()->addMinutes(1));
    acExecucao($b, 'nao_localizado', $this->confirmada->copy()->addMinutes(2), 1.2);

    $s = acSnapshot(acColagem($this, [
        acItem($a->numero_cnj, ProcessoColagem::BUSCANDO, $a->id),
        acItem($b->numero_cnj, ProcessoColagem::BUSCANDO, $b->id),
    ]));

    expect(array_column($s['eventos'], 'texto'))->toBe([
        'Busca concluída: 1 pronto, 1 não entrou',
        $b->numero_formatado.' não localizado no TJSP; R$ 1,20 devolvido',
        $a->numero_formatado.' (TJSP) pronto, sem movimentações',
        'Lista confirmada: 2 processos, R$ 2,40',
    ])->and($s['eventos'][3]['em'])->toBe($this->confirmada->toIso8601String());
});

test('pasta excluída: nome gravado e url nula; renomeada: nome atual', function () {
    $colagem = acColagem($this, []);
    $this->pasta->update(['nome' => 'Lista renomeada']);
    expect(acSnapshot($colagem)['pasta']['nome'])->toBe('Lista renomeada')
        ->and(acSnapshot($colagem)['pasta']['url'])->toBe(route('app.processos.acervo', ['pasta' => $this->pasta->id, 'modo' => 'pastas']));

    $this->pasta->delete();
    $s = acSnapshot($colagem);

    expect($s['pasta']['id'])->toBeNull()->and($s['pasta']['nome'])->toBe('Lista A')->and($s['pasta']['url'])->toBeNull();
});

// ── Revisão final (24/10/2026) ───────────────────────────────────────────────────────────────────

test('linha do tempo longa guarda sempre a confirmação (com o valor cobrado) e a conclusão', function () {
    $itens = [];
    foreach (range(1, 55) as $i) {
        $p = acProcesso($this->user, str_pad((string) $i, 7, '0', STR_PAD_LEFT).'1220238260100');
        acExecucao($p, 'sem_novidade', $this->confirmada->copy()->addSeconds($i));
        $itens[] = acItem($p->numero_cnj, ProcessoColagem::BUSCANDO, $p->id);
    }

    $eventos = acSnapshot(acColagem($this, $itens))['eventos'];

    expect(count($eventos))->toBeLessThanOrEqual(50)
        ->and($eventos[0]['texto'])->toStartWith('Busca concluída')
        ->and(end($eventos)['texto'])->toBe('Lista confirmada: 55 processos, R$ 2,40');
});

test('conclusão conta os que ficaram fora da busca entre os que não entraram', function () {
    $p = acProcesso($this->user, '95123456720238260100');
    acExecucao($p, 'sem_novidade', $this->confirmada->copy()->addMinute());

    $s = acSnapshot(acColagem($this, [
        acItem($p->numero_cnj, ProcessoColagem::BUSCANDO, $p->id),
        acItem('0000000', ProcessoColagem::FORA, null, null, ['grupo' => 'invalido', 'motivo' => 'Número fora do padrão CNJ ou com dígito verificador errado.']),
    ]));

    expect($s['eventos'][0]['texto'])->toBe('Busca concluída: 1 pronto, 1 não entrou');
});

test('tribunal na fila depois de algum desfecho mantém o N de M', function () {
    $pronto = acProcesso($this->user, '96123456720238260100');
    $fila = acProcesso($this->user, '97123456720238260100');
    acExecucao($pronto, 'sem_novidade', $this->confirmada->copy()->addMinute());

    $s = acSnapshot(acColagem($this, [
        acItem($pronto->numero_cnj, ProcessoColagem::BUSCANDO, $pronto->id),
        acItem($fila->numero_cnj, ProcessoColagem::BUSCANDO, $fila->id),
    ]));

    expect($s['tribunais'][0]['resumo'])->toBe('1 de 2 · aguardando a vez');
});

test('atenção no tribunal diz o motivo: não localizado e sem resposta', function () {
    $a = acProcesso($this->user, '98123456720238260100');
    $b = acProcesso($this->user, '99123456720238260100');
    $c = acProcesso($this->user, '99223456720238260100');
    acExecucao($a, 'nao_localizado', $this->confirmada->copy()->addMinute());
    acExecucao($b, 'nao_localizado', $this->confirmada->copy()->addMinute());
    acExecucao($c, 'sem_resposta', $this->confirmada->copy()->addMinute());

    $s = acSnapshot(acColagem($this, [
        acItem($a->numero_cnj, ProcessoColagem::BUSCANDO, $a->id),
        acItem($b->numero_cnj, ProcessoColagem::BUSCANDO, $b->id),
        acItem($c->numero_cnj, ProcessoColagem::BUSCANDO, $c->id),
    ]));

    expect($s['tribunais'][0]['resumo'])->toBe('0 de 3 · 2 não localizados, 1 sem resposta');
});

test('lista só de já monitorados: a confirmação conta os processos que entraram na pasta', function () {
    $jaMon = acProcesso($this->user, '99323456720238260100');

    $s = acSnapshot(acColagem($this, [acItem($jaMon->numero_cnj, ProcessoColagem::JA_MONITORADO, $jaMon->id, 'TJSP', ['grupo' => 'monitorado'])]));

    expect($s['estado'])->toBe('concluida')->and(end($s['eventos'])['texto'])->toBe('Lista confirmada: 1 processo, R$ 2,40');
});

// ── Pendências (24/10/2026) ──────────────────────────────────────────────────────────────────────

test('o andamento ao vivo vem do cache numa leitura só, não uma por número', function () {
    config()->set('cache.default', 'database');
    $itens = [];
    foreach (['60', '61', '62'] as $prefixo) {
        $numero = $prefixo.'123456720238260100';
        $p = acProcesso($this->user, $numero);
        app(ProgressoVarredura::class)->consultando(collect([$p]), 'TJSP');
        $itens[] = acItem($numero, ProcessoColagem::BUSCANDO, $p->id);
    }
    $colagem = acColagem($this, $itens);

    DB::flushQueryLog();
    DB::enableQueryLog();
    $s = acSnapshot($colagem);
    $leituras = collect(DB::getQueryLog())->filter(fn (array $q) => str_contains($q['query'], '"cache"'))->count();
    DB::disableQueryLog();

    expect(array_column($s['itens'], 'grupo'))->toBe(['em_busca', 'em_busca', 'em_busca'])
        ->and(array_column($s['itens'], 'etapa'))->toBe(['Consultando TJSP', 'Consultando TJSP', 'Consultando TJSP'])
        ->and($leituras)->toBe(1);
});

// Logos dos tribunais no mapa e na lista (24/10/2026, colar-varios-cnj-conferencia.md): o retrato
// traz o mapa sigla → logo de todo tribunal da lista, inclusive dos que ficaram fora da busca.
test('retrato traz a logo de cada tribunal da lista, também dos que ficaram de fora', function () {
    $p = acProcesso($this->user, '41123456720238260100');
    $s = acSnapshot(acColagem($this, [
        acItem('41123456720238260100', ProcessoColagem::BUSCANDO, $p->id),
        acItem('42123456720238130024', ProcessoColagem::FORA, null, 'TJMG', ['grupo' => 'nao_atendido', 'motivo' => 'x']),
        acItem('43123456720238990001', ProcessoColagem::FORA, null, null, ['grupo' => 'invalido', 'motivo' => 'x']),
    ]));

    expect($s['logos'])->toBe([
        'TJSP' => ['logo' => '/images/orgaos/tjsp.png', 'fundo' => '#ffffff', 'simbolo_largura' => null],
        'TJMG' => ['logo' => '/images/orgaos/tjmg.png', 'fundo' => '#ffffff', 'simbolo_largura' => null],
    ]);
});

test('processos saem do andamento mais recente para o mais antigo; sem andamento fica por último', function () {
    // Mesma data da linha do acervo (`RecenciaMovimentacao`): a do ato mais recente fora do ruído.
    $hoje = now('America/Sao_Paulo');
    $antigo = acProcesso($this->user, '95123456720238260100');
    $recente = acProcesso($this->user, '96123456720238260100');
    $semAto = acProcesso($this->user, '97123456720238260100');
    foreach ([[$antigo, 40], [$recente, 2]] as [$p, $dias]) {
        $data = $hoje->copy()->subDays($dias)->toDateString();
        ProcessoMovimentacao::create(['processo_id' => $p->id, 'data' => $data, 'texto' => 'Juntada',
            'hash' => ProcessoMovimentacao::hashDe($data, 'Juntada'.$p->id), 'tier' => ProcessoMovimentacao::TIER_RELEVANTE]);
    }
    foreach ([$antigo, $recente, $semAto] as $p) {
        acExecucao($p, 'sem_novidade', $this->confirmada->copy()->addMinute());
    }

    // Colados na ordem contrária à da recência.
    $s = acSnapshot(acColagem($this, [
        acItem($semAto->numero_cnj, ProcessoColagem::BUSCANDO, $semAto->id),
        acItem($antigo->numero_cnj, ProcessoColagem::BUSCANDO, $antigo->id),
        acItem($recente->numero_cnj, ProcessoColagem::BUSCANDO, $recente->id),
    ]));

    expect(array_column($s['itens'], 'numero_formatado'))
        ->toBe([$recente->numero_formatado, $antigo->numero_formatado, $semAto->numero_formatado])
        ->and(array_column($s['itens'], 'ultimo_andamento'))->toBe(['há 2 dias', 'há 1 mês', null]);
});
