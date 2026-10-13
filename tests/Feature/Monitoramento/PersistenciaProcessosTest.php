<?php

use App\Models\Cliente;
use App\Models\Processo;
use App\Models\ProcessoMovimentacao;
use App\Models\User;
use App\Services\Consultas\Fontes\Advocacia\TjspPrimeiroGrauFonte;
use App\Services\Consultas\Persistencia\PersistenciaProcessos;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * F1 do monitoramento de movimentações. Os corpos vêm das FIXTURES PAGAS de 2026-07-31 (alvo
 * 02558157000162) — corpo real da origem, não sintético: é a única forma de garantir que a
 * captura sobrevive ao que o e-SAJ manda de verdade.
 *
 * Spec: docs/produtos/monitoramento-processos/README.md
 */
function rawTjsp(string $arquivo): array
{
    return json_decode(file_get_contents(base_path("tests/Fixtures/Consultas/{$arquivo}")), true);
}

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->fonte = new TjspPrimeiroGrauFonte;
    $this->persistencia = app(PersistenciaProcessos::class);
});

test('completar candidato nominal por CNJ não confirma identidade e busca documental pode confirmar', function () {
    Illuminate\Support\Facades\Bus::fake();
    $fonte = new App\Services\Consultas\Fontes\Advocacia\TjbaProjudiPrimeiroGrauFonte;
    $numero = '0011261-07.2024.8.05.0001';
    $raw = fn ($extras) => ['data' => [['processos' => [array_merge([
        'processo' => $numero, 'grau' => 1, 'sistema_origem' => 'projudi',
        'leitura_rasa' => false, 'ultimas_movimentacoes' => [],
    ], $extras)]]]];
    $this->persistencia->gravar($fonte, $raw(['busca_nominal' => true, 'identidade_confirmada' => false]), $this->user->id);
    $this->persistencia->gravar($fonte, $raw(['busca_nominal' => false, 'identidade_confirmada' => true]), $this->user->id, numeroConsultado: '00112610720248050001');
    $p = Processo::where('numero_cnj', '00112610720248050001')->firstOrFail();
    expect($p->extras['busca_nominal'])->toBeTrue()->and($p->extras['identidade_confirmada'])->toBeFalse();
    $this->persistencia->gravar($fonte, $raw(['busca_nominal' => false, 'identidade_confirmada' => true]), $this->user->id);
    expect($p->fresh()->extras['identidade_confirmada'])->toBeTrue();
});

test('grava o acervo e a trilha a partir do corpo real da pagina 1', function () {
    $resumo = $this->persistencia->gravar($this->fonte, rawTjsp('tjsp_primeiro_grau_p1.json'), $this->user->id);

    expect($resumo['processos'])->toBe(25)
        ->and($resumo['novos'])->toBe(25)
        // 25 × 5 = 125 movimentações brutas, mas 123 distintas: DOIS processos desta página
        // trazem movimentações genuinamente idênticas (mesma data, mesmo texto), e o hash as
        // colapsa. É o trade-off documentado — perde-se a duplicata real, ganha-se nunca
        // alertar duas vezes a mesma coisa.
        ->and($resumo['movimentacoes_novas'])->toBe(0)
        ->and($resumo['movimentacoes_historicas'])->toBe(123)
        // Primeira captura NUNCA é lacuna: as 5 são inéditas por definição, é linha de base.
        ->and($resumo['lacunas'])->toBe([]);

    expect(Processo::count())->toBe(25)
        ->and(ProcessoMovimentacao::count())->toBe(123);
});

test('numero CNJ vira chave natural, tribunal e mascara', function () {
    $this->persistencia->gravar($this->fonte, rawTjsp('tjsp_primeiro_grau_p1.json'), $this->user->id);

    $p = Processo::where('numero_cnj', '00419136220068260224')->firstOrFail();

    expect($p->numero_formatado)->toBe('0041913-62.2006.8.26.0224')
        // 8 = Justiça Estadual, 26 = São Paulo. É por aqui que o TribunalRouter acha a fonte.
        ->and($p->tribunal)->toBe('8.26')
        ->and($p->grau)->toBe(1)
        ->and($p->fonte_chave)->toBe('tjsp_primeiro_grau')
        ->and($p->classe)->toBe('Execução Fiscal')
        ->and($p->valor_acao)->toEqual('724808.06')
        ->and($p->distribuicao_em->format('Y-m-d H:i'))->toBe('2025-07-31 01:09');
});

test('Projudi preserva eventos distintos de mesmo texto e data sem duplicar na revarredura', function () {
    Illuminate\Support\Facades\Bus::fake();
    $fonte = new App\Services\Consultas\Fontes\Advocacia\TjbaProjudiPrimeiroGrauFonte;
    $raw = fn ($eventos) => ['data' => [['processos' => [[
        'processo' => '0011261-07.2024.8.05.0001', 'grau' => 1,
        'ultimas_movimentacoes' => array_map(fn ($evento) => [
            'evento' => $evento, 'data' => '25/08/2026', 'movimento' => 'Intimação expedida',
        ], $eventos),
    ]]]]];
    $this->persistencia->gravar($fonte, $raw([2, 1]), $this->user->id);
    expect(ProcessoMovimentacao::count())->toBe(2);
    $this->persistencia->gravar($fonte, $raw([2, 1]), $this->user->id);
    expect(ProcessoMovimentacao::count())->toBe(2);
    $this->persistencia->gravar($fonte, $raw([3, 2, 1]), $this->user->id);
    expect(ProcessoMovimentacao::count())->toBe(3);
});

test('Projudi recupera duplicata colapsada no legado como histórica', function () {
    Illuminate\Support\Facades\Bus::fake();
    $fonte = new App\Services\Consultas\Fontes\Advocacia\TjbaProjudiPrimeiroGrauFonte;
    $raw = ['data' => [['processos' => [[
        'processo' => '0011261-07.2024.8.05.0001', 'grau' => 1,
        'ultimas_movimentacoes' => [['evento' => 1, 'data' => '25/08/2026', 'movimento' => 'Intimação expedida']],
    ]]]]];
    $this->persistencia->gravar($fonte, $raw, $this->user->id);
    $p = Processo::firstOrFail();
    $extras = (array) $p->extras;
    unset($extras['projudi_eventos_sequenciados']);
    $p->update(['extras' => $extras]);
    $raw['data'][0]['processos'][0]['ultimas_movimentacoes'][] = ['evento' => 2, 'data' => '25/08/2026', 'movimento' => 'Intimação expedida'];
    $r = $this->persistencia->gravar($fonte, $raw, $this->user->id);
    expect($r['movimentacoes_novas'])->toBe(0)->and($r['movimentacoes_historicas'])->toBe(1)
        ->and(ProcessoMovimentacao::count())->toBe(2);
});

test('coletas grandes ficam em extras, nao no jsonb da consulta', function () {
    $this->persistencia->gravar($this->fonte, rawTjsp('tjsp_primeiro_grau_p1.json'), $this->user->id);

    $p = Processo::where('numero_cnj', '00419136220068260224')->firstOrFail();

    // `peticoes_diversas` veio preenchida em 147/147 processos do corpus, ~53 itens cada. É o
    // histórico profundo que a janela de 5 movimentações não dá — e já está pago na chamada.
    expect($p->extras)->toHaveKey('peticoes_diversas')
        ->and($p->extras['peticoes_diversas'])->toHaveCount(14)
        ->and($p->extras['peticoes_diversas'][0])->toHaveKeys(['data', 'tipo'])
        // Coleção vazia não vira chave — `incidentes` e `apensos` vêm [] neste processo.
        ->and($p->extras)->not->toHaveKey('incidentes')
        ->and($p->polos)->toHaveKey('reqdo');
});

test('paginacao instavel do e-SAJ nao duplica processo nem movimentacao', function () {
    // Medido: 5 dos 25 processos da página 2 também vêm na página 1 (empate na chave de
    // ordenação). Sem idempotência o usuário receberia o mesmo alerta duas vezes.
    $this->persistencia->gravar($this->fonte, rawTjsp('tjsp_primeiro_grau_p1.json'), $this->user->id);
    $r2 = $this->persistencia->gravar($this->fonte, rawTjsp('tjsp_primeiro_grau_p2.json'), $this->user->id);

    expect($r2['processos'])->toBe(25)
        // 5 dos 25 já existiam da página 1.
        ->and($r2['novos'])->toBe(20)
        ->and($r2['movimentacoes_novas'])->toBe(0)
        ->and($r2['movimentacoes_historicas'])->toBe(100)
        // Repetido não é lacuna: nada mudou, todas as 5 já eram conhecidas.
        ->and($r2['lacunas'])->toBe([]);

    // União acumulada das duas páginas: 45 processos distintos (não 50) e 223 movimentações
    // (não 250) — a paginação instável e as duplicatas reais absorvidas pelo hash.
    expect(Processo::count())->toBe(45)
        ->and(ProcessoMovimentacao::count())->toBe(223);
});

test('revarredura sem novidade nao cria nada e nao marca lacuna', function () {
    $this->persistencia->gravar($this->fonte, rawTjsp('tjsp_primeiro_grau_p1.json'), $this->user->id);

    // Mesma página lida de novo ~40 min depois (fixture da repetição real). O conjunto mudou —
    // 5 processos entraram e 5 saíram, efeito do embaralhamento do bloco empatado.
    $r = $this->persistencia->gravar($this->fonte, rawTjsp('tjsp_primeiro_grau_p1_repeticao.json'), $this->user->id);

    expect($r['processos'])->toBe(25)
        ->and($r['novos'])->toBe(5)
        // Só os 5 entrantes trazem movimentação inédita; os 20 já conhecidos não repetem nada.
        ->and($r['movimentacoes_novas'])->toBe(0)
        ->and($r['movimentacoes_historicas'])->toBe(25)
        ->and($r['lacunas'])->toBe([]);

    // Processo omitido na segunda leitura NÃO é excluído — a verdade é a união acumulada.
    expect(Processo::count())->toBe(30);
});

test('lacuna so dispara quando as 5 sao todas ineditas, nunca em diff parcial', function () {
    $raw = rawTjsp('tjsp_primeiro_grau_por_processo.json');
    $numero = '00419136220068260224';

    // Estado inicial: o processo já existe e conhece 3 das 5 movimentações da janela.
    $this->persistencia->gravar($this->fonte, $raw, $this->user->id);
    $processo = Processo::where('numero_cnj', $numero)->firstOrFail();
    ProcessoMovimentacao::where('processo_id', $processo->id)
        ->orderByDesc('data')->limit(2)->get()->each->delete();

    // Diff PARCIAL: 2 novas, 3 âncoras conhecidas ⇒ continuidade provada, sem lacuna.
    $parcial = $this->persistencia->gravar($this->fonte, $raw, $this->user->id);

    expect($parcial['movimentacoes_novas'])->toBe(2)
        ->and($parcial['lacunas'])->toBe([]);
    expect($processo->fresh()->possivel_lacuna)->toBeFalse();

    // Agora troca TODAS as conhecidas por uma movimentação antiga: nenhuma âncora em comum.
    ProcessoMovimentacao::where('processo_id', $processo->id)->delete();
    ProcessoMovimentacao::create([
        'processo_id' => $processo->id,
        'data' => '2026-07-12',
        'texto' => 'Movimentação antiga',
        'hash' => ProcessoMovimentacao::hashDe('2026-07-12', 'Movimentação antiga'),
        'detectada_em' => now(),
    ]);

    $lacuna = $this->persistencia->gravar($this->fonte, $raw, $this->user->id);

    expect($lacuna['movimentacoes_novas'])->toBe(5)
        ->and($lacuna['lacunas'])->toBe([$numero]);

    $processo->refresh();
    // O buraco é DATÁVEL: entre a última conhecida e a mais antiga das novas.
    expect($processo->possivel_lacuna)->toBeTrue()
        ->and($processo->lacuna_de->toDateString())->toBe('2026-07-12')
        ->and($processo->lacuna_ate->toDateString())->toBe('2026-07-29');
});

test('diff parcial posterior LIMPA a lacuna — ela nao pode ser permanente', function () {
    // Achado do code review: a flag era write-once. Uma vez marcada, o processo ficava preso a
    // varredura diária para sempre (ignorando o período escolhido e pago pelo cliente) e todo
    // alerta futuro repetia as MESMAS datas de um buraco havia muito fechado.
    $raw = rawTjsp('tjsp_primeiro_grau_por_processo.json');
    $numero = '00419136220068260224';

    $this->persistencia->gravar($this->fonte, $raw, $this->user->id);
    $processo = Processo::where('numero_cnj', $numero)->firstOrFail();

    // Provoca a lacuna: nenhuma âncora em comum com a janela que vai chegar.
    ProcessoMovimentacao::where('processo_id', $processo->id)->delete();
    ProcessoMovimentacao::create([
        'processo_id' => $processo->id,
        'data' => '2026-07-12',
        'texto' => 'Movimentação antiga',
        'hash' => ProcessoMovimentacao::hashDe('2026-07-12', 'Movimentação antiga'),
        'detectada_em' => now(),
    ]);
    $this->persistencia->gravar($this->fonte, $raw, $this->user->id);
    expect($processo->fresh()->possivel_lacuna)->toBeTrue();

    // Varredura seguinte com diff PARCIAL: sobra movimentação em comum, logo há continuidade
    // provada e nada caiu pela janela desta vez.
    ProcessoMovimentacao::where('processo_id', $processo->id)
        ->orderByDesc('data')->limit(2)->get()->each->delete();

    $this->persistencia->gravar($this->fonte, $raw, $this->user->id);

    $processo->refresh();
    expect($processo->possivel_lacuna)->toBeFalse()
        ->and($processo->lacuna_de)->toBeNull()
        ->and($processo->lacuna_ate)->toBeNull();
});

test('varredura sem novidade NAO limpa a lacuna — nada foi provado', function () {
    $raw = rawTjsp('tjsp_primeiro_grau_por_processo.json');

    $this->persistencia->gravar($this->fonte, $raw, $this->user->id);
    $processo = Processo::where('numero_cnj', '00419136220068260224')->firstOrFail();
    $processo->update(['possivel_lacuna' => true, 'lacuna_de' => '2026-07-12', 'lacuna_ate' => '2026-07-29']);

    // Zero movimentações novas: não há diff parcial, então não há prova de continuidade.
    $this->persistencia->gravar($this->fonte, $raw, $this->user->id);

    expect($processo->fresh()->possivel_lacuna)->toBeTrue();
});

test('vinculo com a parte so preenche, nunca sobrescreve', function () {
    $raw = rawTjsp('tjsp_primeiro_grau_por_processo.json');
    $primeiro = Cliente::create([
        'user_id' => $this->user->id, 'tipo_pessoa' => 'PJ',
        'documento' => '02558157000162', 'nome' => 'Primeiro',
    ]);
    $segundo = Cliente::create([
        'user_id' => $this->user->id, 'tipo_pessoa' => 'PJ',
        'documento' => '02558157000243', 'nome' => 'Segundo',
    ]);

    $this->persistencia->gravar($this->fonte, $raw, $this->user->id, clienteId: $primeiro->id);
    $this->persistencia->gravar($this->fonte, $raw, $this->user->id, clienteId: $segundo->id);

    // O mesmo processo é alcançável por consultas de alvos diferentes; trocar o vínculo em
    // silêncio moveria o processo de dono na tela do usuário.
    expect(Processo::first()->cliente_id)->toBe($primeiro->id);
});

test('acervo e por usuario — o mesmo processo convive em contas diferentes', function () {
    $outro = User::factory()->create();
    $raw = rawTjsp('tjsp_primeiro_grau_por_processo.json');

    $this->persistencia->gravar($this->fonte, $raw, $this->user->id);
    $this->persistencia->gravar($this->fonte, $raw, $outro->id);

    expect(Processo::count())->toBe(2)
        ->and(ProcessoMovimentacao::count())->toBe(10);
});

// ── Advogado não é parte ────────────────────────────────────────────────────────

test('troca de advogado NAO vira alteracao de partes — substabelecimento e rotina', function () {
    $raw = rawTjsp('tjsp_primeiro_grau_por_processo.json');
    $this->persistencia->gravar($this->fonte, $raw, $this->user->id);

    $processo = Processo::firstOrFail();
    $papel = array_key_first($processo->polos);

    // Estado anterior: a MESMA parte, com um advogado a mais. É o caso real do processo
    // 1044270-58.2025.8.26.0506, que gerou digest porque um dos três advogados saiu do polo.
    $processo->forceFill([
        'polos' => [$papel => $processo->polos[$papel].' Advogado: Fulano de Tal Renunciante'],
    ])->save();

    $this->persistencia->gravar($this->fonte, $raw, $this->user->id);

    expect(\App\Models\ProcessoAlteracao::where('campo', 'polos')->count())->toBe(0);
});

test('mudanca da PARTE continua virando alteracao — o filtro tira o advogado, nao o polo', function () {
    $raw = rawTjsp('tjsp_primeiro_grau_por_processo.json');
    $this->persistencia->gravar($this->fonte, $raw, $this->user->id);

    $processo = Processo::firstOrFail();
    $papel = array_key_first($processo->polos);

    $processo->forceFill(['polos' => [$papel => 'Outra Parte S/A Advogado: Fulano de Tal']])->save();

    $this->persistencia->gravar($this->fonte, $raw, $this->user->id);

    $alteracao = \App\Models\ProcessoAlteracao::where('campo', 'polos')->firstOrFail();

    expect($alteracao->de)->toBe($papel.': Outra Parte S/A')
        // Nem o `de` nem o `para` carregam advogado: o que a trilha guarda é a parte.
        ->and($alteracao->para)->not->toContain('Advogado');
});

// ── Gate de cobertura: aviso é só de quem assinou ───────────────────────────────
//
// A varredura consulta por DOCUMENTO da parte e a resposta traz até 25 processos dela — um pago
// arrasta os irmãos pelo mesmo preço. Persistir todos é certo (o dado já foi pago); avisar sobre
// todos não, porque aviso é exatamente o que a assinatura vende.

test('alteracao cadastral em processo SEM assinatura nao gera alerta', function () {
    // Reprodução do e-mail de produção: 1044270-58.2025.8.26.0506, `monitorado = false`, sem
    // `cobrado_ate`, recebeu "Dados do processo mudaram" na varredura das 6h porque um irmão do
    // mesmo cliente estava monitorado e caiu na mesma chamada.
    $raw = rawTjsp('tjsp_primeiro_grau_por_processo.json');
    $this->persistencia->gravar($this->fonte, $raw, $this->user->id);

    $processo = Processo::firstOrFail();
    $papel = array_key_first($processo->polos);
    $processo->forceFill(['polos' => [$papel => 'Outra Parte S/A']])->save();

    $resumo = $this->persistencia->gravar($this->fonte, $raw, $this->user->id);

    // A trilha REGISTRA o diff (é o acervo do usuário e a fonte devolve só o estado atual)…
    expect(\App\Models\ProcessoAlteracao::where('campo', 'polos')->count())->toBe(1)
        // …e o aviso não sai.
        ->and($resumo['alteracoes_notificadas'])->toBe(0)
        ->and(\App\Models\Alerta::count())->toBe(0)
        // Drenado: assinar amanhã não pode despejar o diff de hoje como novidade.
        ->and(\App\Models\ProcessoAlteracao::whereNull('notificada_em')->count())->toBe(0);
});

test('a MESMA alteracao gera alerta quando o processo tem assinatura', function () {
    $raw = rawTjsp('tjsp_primeiro_grau_por_processo.json');
    $this->persistencia->gravar($this->fonte, $raw, $this->user->id);

    $processo = Processo::firstOrFail();
    $papel = array_key_first($processo->polos);
    $processo->forceFill([
        'polos' => [$papel => 'Outra Parte S/A'],
        'monitorado' => true,
        'monitorado_desde' => now(),
    ])->save();

    $resumo = $this->persistencia->gravar($this->fonte, $raw, $this->user->id);

    expect($resumo['alteracoes_notificadas'])->toBe(1)
        ->and(\App\Models\Alerta::count())->toBe(1);
});

test('irmao monitorado na mesma chamada nao contamina o vizinho sem assinatura', function () {
    // O agrupamento da varredura é (usuário, parte, tribunal): um processo assinado do cliente faz
    // a chamada, e a resposta cobre os 25 do mesmo documento. É este o caminho do bug.
    $cliente = Cliente::create([
        'user_id' => $this->user->id, 'documento' => '02558157000162',
        'razao_social' => 'Acme Comércio', 'ativo' => true,
    ]);
    $raw = rawTjsp('tjsp_primeiro_grau_p1.json');

    $this->persistencia->gravar($this->fonte, $raw, $this->user->id, null, $cliente->id);

    // Dois processos que têm movimentação NÃO-RUÍDO e mais de uma no total: ruído nunca notifica
    // (47% do corpus) e captura sem histórico cai em linha de base — em qualquer um dos dois casos
    // o teste mediria um silêncio que não é o do gate.
    $processos = Processo::where('cliente_id', $cliente->id)
        ->has('movimentacoes', '>=', 2)
        ->whereHas('movimentacoes', fn ($q) => $q->where('tier', '!=', ProcessoMovimentacao::TIER_RUIDO))
        ->orderBy('id')
        ->get();
    $assinado = $processos->first();
    $carona = $processos->last();

    expect($assinado->id)->not->toBe($carona->id);

    $assinado->update(['monitorado' => true, 'monitorado_desde' => now()]);

    // Apaga uma movimentação NÃO-RUÍDO de cada: a próxima captura as devolve como novidade real
    // nos dois, e a diferença no resultado passa a ser só a assinatura.
    foreach ([$assinado, $carona] as $p) {
        $p->movimentacoes()
            ->where('tier', '!=', ProcessoMovimentacao::TIER_RUIDO)
            ->orderByDesc('data')->limit(1)->get()->each->delete();
    }

    $this->persistencia->gravar($this->fonte, $raw, $this->user->id, null, $cliente->id);

    $alertas = \App\Models\Alerta::all();

    expect($alertas)->toHaveCount(1)
        ->and($alertas->first()->detalhes['processo_id'])->toBe($assinado->id);
});

test('carona e reconhecida como carona, e cobertura propria nao e carona', function () {
    $cliente = Cliente::create([
        'user_id' => $this->user->id, 'documento' => '02558157000162',
        'razao_social' => 'Acme Comércio', 'ativo' => true,
    ]);
    $raw = rawTjsp('tjsp_primeiro_grau_p1.json');

    $this->persistencia->gravar($this->fonte, $raw, $this->user->id, null, $cliente->id);

    $processos = Processo::where('cliente_id', $cliente->id)->orderBy('id')->get();
    $assinado = $processos->first();
    $carona = $processos->last();

    // Antes de qualquer assinatura ninguém pega carona: sem irmão monitorado a chamada não existe.
    expect($carona->fresh()->lidoDeCarona())->toBeFalse();

    $assinado->update(['monitorado' => true, 'monitorado_desde' => now()]);

    expect($carona->fresh()->lidoDeCarona())->toBeTrue()
        // Quem tem assinatura própria nunca é carona — a leitura dele é garantida.
        ->and($assinado->fresh()->lidoDeCarona())->toBeFalse();

    // Tribunal diferente é OUTRA chamada: o agrupamento inclui o tribunal, então o irmão do 8.26
    // não cobre um processo do 8.19.
    $carona->update(['tribunal' => '8.19']);
    expect($carona->fresh()->lidoDeCarona())->toBeFalse();

    // Grau também: 1º e 2º grau são acervos (e slugs) separados na origem.
    $carona->update(['tribunal' => '8.26', 'grau' => 2]);
    expect($carona->fresh()->lidoDeCarona())->toBeFalse();
});

test('grau entra na chave de varredura — acervos separados nao viram uma chamada', function () {
    $base = ['user_id' => $this->user->id, 'tribunal' => '8.26', 'cliente_id' => 7];

    $primeiro = new Processo($base + ['grau' => 1]);
    $segundo = new Processo($base + ['grau' => 2]);

    // Antes, os dois caíam no MESMO grupo: o grau do primeiro escolhia a fonte de todos, e o de
    // 2º grau era reconsultado no acervo de 1º grau — chamada paga que não podia achar nada.
    expect($primeiro->chaveDeVarredura())->not->toBe($segundo->chaveDeVarredura());
});

/**
 * 🔴 Backfill histórico — a armadilha que a troca de origem de 2026-09-01 criou.
 *
 * O endpoint PAGO tem teto de 5 movimentações; o portal público (`tjsp_esaj_primeiro_grau`)
 * devolve o processo INTEIRO — 105 no primeiro medido. Num processo que JÁ era monitorado, a
 * primeira varredura pela origem nova traz dezenas de atos de anos atrás, todos inéditos para o
 * nosso banco e portanto todos "novos" pelo hash.
 *
 * Sem guarda, o `NotificadorMovimentacoes` dispararia um alerta por ato antigo não-ruído: o
 * cliente receberia dezenas de avisos sobre despachos de 2015 como se fossem de hoje. Num produto
 * de PRAZO, isso ensina o usuário a ignorar o alerta que um dia vai importar.
 */
function esajComHistorico(array $movimentacoes): array
{
    return ['data' => [['pagina_atual' => 1, 'paginas' => 1, 'processos' => [[
        'processo' => '0041913-62.2006.8.26.0224',
        'classe' => 'Execução Fiscal',
        'ultimas_movimentacoes' => $movimentacoes,
    ]]]]];
}

test('ato anterior ao que ja se conhecia entra na timeline SEM virar alerta', function () {
    $fonte = new \App\Services\Consultas\Fontes\Advocacia\TjspEsajPrimeiroGrauFonte;

    // Captura 1 — a janela rasa da fonte paga: duas movimentações recentes.
    $this->persistencia->gravar($fonte, esajComHistorico([
        ['data' => '10/08/2026', 'movimento' => 'Conclusos para despacho'],
        ['data' => '05/08/2026', 'movimento' => 'Petição protocolada'],
    ]), $this->user->id);

    ProcessoMovimentacao::query()->update(['notificada_em' => now()]);

    // Captura 2 — a janela funda do portal: as duas de cima, mais histórico antigo, mais UMA nova.
    $resumo = $this->persistencia->gravar($fonte, esajComHistorico([
        ['data' => '12/08/2026', 'movimento' => 'Certidão de publicação expedida'],
        ['data' => '10/08/2026', 'movimento' => 'Conclusos para despacho'],
        ['data' => '05/08/2026', 'movimento' => 'Petição protocolada'],
        ['data' => '03/03/2015', 'movimento' => 'Despacho antigo um'],
        ['data' => '01/01/2012', 'movimento' => 'Despacho antigo dois'],
    ]), $this->user->id);

    // Só o ato de 12/08 é novidade. Os dois de 2015/2012 são backfill.
    expect($resumo['movimentacoes_novas'])->toBe(1)
        ->and($resumo['movimentacoes_historicas'])->toBe(2);

    $processo = Processo::where('numero_cnj', '00419136220068260224')->firstOrFail();

    // O histórico ENTRA (é o ganho da origem nova) mas nasce já notificado — nunca vira alerta.
    expect($processo->movimentacoes()->count())->toBe(5);

    // Os dois atos antigos nascem com `notificada_em` preenchida — entram na timeline sem nunca
    // passar pela fila do notificador.
    foreach (['2012-01-01', '2015-03-03'] as $data) {
        expect($processo->movimentacoes()->where('data', $data)->firstOrFail()->notificada_em)
            ->not->toBeNull("O ato de {$data} é backfill e não podia ficar pendente de aviso.");
    }

    // ⚠️ O ato de 12/08 NÃO é conferido aqui: ele é novidade legítima e o pipeline de `gravar()`
    // pode notificá-lo na mesma passagem — que é exatamente o que deve acontecer. O que este
    // teste garante é a SEPARAÇÃO (1 novidade × 2 históricos), não o instante do aviso.
});

test('backfill NAO cria lacuna falsa', function () {
    $fonte = new \App\Services\Consultas\Fontes\Advocacia\TjspEsajPrimeiroGrauFonte;

    $this->persistencia->gravar($fonte, esajComHistorico([
        ['data' => '10/08/2026', 'movimento' => 'Conclusos para despacho'],
    ]), $this->user->id);

    // A janela funda traz muito histórico — e a movimentação conhecida continua ali. Isso é
    // continuidade provada, não buraco.
    $resumo = $this->persistencia->gravar($fonte, esajComHistorico([
        ['data' => '10/08/2026', 'movimento' => 'Conclusos para despacho'],
        ['data' => '03/03/2015', 'movimento' => 'Despacho antigo um'],
        ['data' => '01/01/2012', 'movimento' => 'Despacho antigo dois'],
    ]), $this->user->id);

    expect($resumo['lacunas'])->toBe([])
        ->and($resumo['movimentacoes_historicas'])->toBe(2);
});

test('lacuna REAL continua sendo detectada com a janela funda', function () {
    $fonte = new \App\Services\Consultas\Fontes\Advocacia\TjspEsajPrimeiroGrauFonte;

    $this->persistencia->gravar($fonte, esajComHistorico([
        ['data' => '10/08/2026', 'movimento' => 'Conclusos para despacho'],
    ]), $this->user->id);

    // Nenhuma âncora em comum na janela recente: tudo o que é >= a data mais antiga conhecida é
    // inédito. Se isto parar de acusar, a guarda de backfill terá cegado a detecção de lacuna —
    // o oposto do bug, e igualmente ruim.
    $resumo = $this->persistencia->gravar($fonte, esajComHistorico([
        ['data' => '20/08/2026', 'movimento' => 'Ato inedito A'],
        ['data' => '18/08/2026', 'movimento' => 'Ato inedito B'],
    ]), $this->user->id);

    expect($resumo['lacunas'])->not->toBe([]);
});

// ── Leituras que não são mudança ────────────────────────────────────────────────
//
// E2E de 2026-09-16 (CEMIG no TJMG): 78 dos 1.827 processos nasceram com "Dados alterados" na
// PRIMEIRA busca. Nada tinha mudado — eram duas leituras do mesmo processo que não se comparam.

function eprocTjmg(array $registro): array
{
    return ['data' => [['pagina_atual' => 1, 'paginas' => 1, 'processos' => [$registro]]]];
}

test('o mesmo numero lido no 1º e no 2º grau NAO vira alteracao de partes', function () {
    // O recurso mantém o número. No 2º grau quem recorre aparece como "autor" — a CEMIG, ré na
    // ação —, e a busca dos dois graus roda junta: a segunda achava o processo que a primeira
    // acabara de gravar e registrava a inversão como "Partes mudou".
    $numero = '5279244-57.2024.8.13.0024';

    $this->persistencia->gravar(new \App\Services\Consultas\Fontes\Advocacia\TjmgEprocPrimeiroGrauFonte, eprocTjmg([
        'processo' => $numero, 'autor' => 'ACRF SERVICOS DE INFORMATICA LTDA', 'reu' => 'CEMIG DISTRIBUICAO S.A',
        'partes_rotulos' => ['autor', 'reu'],
    ]), $this->user->id);

    $this->persistencia->gravar(new \App\Services\Consultas\Fontes\Advocacia\TjmgEprocSegundoGrauFonte, eprocTjmg([
        'processo' => $numero, 'autor' => 'CEMIG DISTRIBUICAO S.A', 'reu' => 'ACRF SERVICOS DE INFORMATICA LTDA',
        'partes_rotulos' => ['autor', 'reu'],
    ]), $this->user->id);

    expect(\App\Models\ProcessoAlteracao::count())->toBe(0);
});

test('leitura rasa da relacao NAO sobrescreve o que a ficha trouxe, nem acusa mudanca', function () {
    // A ficha nomeia o polo pela classe (`embargante`) e traz advogado; a linha da relação diz
    // `autor`/`reu` para tudo. Numa parte grande só as primeiras linhas ganham ficha: toda nova
    // busca regravaria a linha por cima da ficha e mandaria "Partes mudou" do processo monitorado.
    $numero = '1000088-72.2024.8.13.0024';
    $fonte = new \App\Services\Consultas\Fontes\Advocacia\TjmgEprocPrimeiroGrauFonte;

    $this->persistencia->gravar($fonte, eprocTjmg([
        'processo' => $numero,
        'classe' => 'EMBARGOS À EXECUÇÃO FISCAL',
        'embargante' => 'CEMIG DISTRIBUICAO S.A Advogado: LOYANNA DE ANDRADE MIRANDA MENEZES MG111202',
        'embargado' => 'MUNICIPIO DE BELO HORIZONTE',
        'partes_rotulos' => ['embargante', 'embargado'],
        'ultimas_movimentacoes' => [['data' => '10/09/2026', 'movimento' => 'Conclusos para decisão']],
    ]), $this->user->id);

    $this->persistencia->gravar($fonte, eprocTjmg([
        'processo' => $numero,
        'autor' => 'CEMIG DISTRIBUICAO S.A',
        'reu' => 'MUNICIPIO DE BELO HORIZONTE',
        'partes_rotulos' => ['autor', 'reu'],
        'leitura_rasa' => true,
    ]), $this->user->id);

    $p = Processo::where('numero_cnj', '10000887220248130024')->firstOrFail();

    expect(\App\Models\ProcessoAlteracao::count())->toBe(0)
        ->and($p->polos)->toHaveKey('embargante')
        ->and($p->polos)->not->toHaveKey('autor')
        ->and($p->classe)->toBe('EMBARGOS À EXECUÇÃO FISCAL');
});

test('leitura rasa PREENCHE o processo que ainda nao tinha nada', function () {
    // Rasa não é descartável: no processo que só existe pela linha, ela é tudo o que há.
    $numero = '1000433-04.2025.8.13.0024';
    $fonte = new \App\Services\Consultas\Fontes\Advocacia\TjmgEprocPrimeiroGrauFonte;

    $this->persistencia->gravar($fonte, eprocTjmg(['processo' => $numero, 'leitura_rasa' => true]), $this->user->id);
    $this->persistencia->gravar($fonte, eprocTjmg([
        'processo' => $numero, 'autor' => 'CENTURY TELECOM LTDA', 'reu' => 'CEMIG DISTRIBUICAO S.A',
        'partes_rotulos' => ['autor', 'reu'], 'leitura_rasa' => true,
    ]), $this->user->id);

    $p = Processo::where('numero_cnj', '10004330420258130024')->firstOrFail();

    expect($p->polos)->toEqualCanonicalizing(['autor' => 'CENTURY TELECOM LTDA', 'reu' => 'CEMIG DISTRIBUICAO S.A'])
        ->and(\App\Models\ProcessoAlteracao::count())->toBe(0);
});

test('"e outros" da linha virando a lista completa da ficha NAO e mudanca de partes', function () {
    // A linha da relação escreve `LUCIMARA DE OLIVEIRA FARINA e outros`; a ficha do mesmo processo
    // lista os três autores. É a leitura sendo completada — medido no 5163912-81.2020.8.13.0024.
    $numero = '5163912-81.2020.8.13.0024';
    $fonte = new \App\Services\Consultas\Fontes\Advocacia\TjmgEprocPrimeiroGrauFonte;

    $this->persistencia->gravar($fonte, eprocTjmg([
        'processo' => $numero,
        'autor' => 'LUCIMARA DE OLIVEIRA FARINA e outros',
        'reu' => 'COMPANHIA ENERGETICA DE MINAS GERAIS-CEMIG e outros',
        'partes_rotulos' => ['autor', 'reu'],
    ]), $this->user->id);

    $this->persistencia->gravar($fonte, eprocTjmg([
        'processo' => $numero,
        'autor' => 'DANIELA DE OLIVEIRA FARINA | FABIANA DE OLIVEIRA FARINA | LUCIMARA DE OLIVEIRA FARINA',
        'reu' => 'CEMIG DISTRIBUICAO S.A | CEMIG GERACAO E TRANSMISSAO S.A',
        'partes_rotulos' => ['autor', 'reu'],
        'ultimas_movimentacoes' => [['data' => '10/09/2026', 'movimento' => 'Conclusos para decisão']],
    ]), $this->user->id);

    expect(\App\Models\ProcessoAlteracao::where('campo', 'polos')->count())->toBe(0)
        ->and(Processo::firstOrFail()->polos['autor'])->toContain('FABIANA');
});

test('a ficha RERROTULANDO os mesmos nomes nao e mudanca de partes', function () {
    // Medido na reconsulta da CEMIG (2026-09-16): 1.145 "Dados alterados" numa noite. A linha da
    // relação chama todo mundo de `autor`/`reu`; a ficha nomeia o polo pela classe processual
    // (`exequente`/`executado`, `requerente`/`requerido`). As MESMAS pessoas, outro vocabulário.
    $numero = '6081518-73.2015.8.13.0024';
    $fonte = new \App\Services\Consultas\Fontes\Advocacia\TjmgEprocPrimeiroGrauFonte;

    $this->persistencia->gravar($fonte, eprocTjmg([
        'processo' => $numero,
        'autor' => 'CEMIG DISTRIBUICAO S.A',
        'reu' => 'CLETO ALBERTO DOS SANTOS',
        'partes_rotulos' => ['autor', 'reu'],
        'ultimas_movimentacoes' => [['data' => '01/09/2026', 'movimento' => 'Distribuído']],
    ]), $this->user->id);

    $this->persistencia->gravar($fonte, eprocTjmg([
        'processo' => $numero,
        'exequente' => 'CEMIG DISTRIBUICAO S.A Advogado: FULANO MG1',
        'executado' => 'CLETO ALBERTO DOS SANTOS',
        // Perito é gente que a ficha lista e a linha não tinha como listar.
        'perito' => 'JOAO FABRINO BAIAO FILHO',
        'partes_rotulos' => ['exequente', 'executado', 'perito'],
        'ultimas_movimentacoes' => [['data' => '02/09/2026', 'movimento' => 'Conclusos']],
    ]), $this->user->id);

    expect(\App\Models\ProcessoAlteracao::where('campo', 'polos')->count())->toBe(0);
});

test('parte que SAI continua virando alteracao — é o que o alerta promete', function () {
    $numero = '5122332-71.2020.8.13.0024';
    $fonte = new \App\Services\Consultas\Fontes\Advocacia\TjmgEprocPrimeiroGrauFonte;

    $this->persistencia->gravar($fonte, eprocTjmg([
        'processo' => $numero,
        'autor' => 'PORTO SEGURO COMPANHIA DE SEGUROS GERAIS',
        'reu' => 'CEMIG DISTRIBUICAO S.A',
        'partes_rotulos' => ['autor', 'reu'],
        'ultimas_movimentacoes' => [['data' => '01/09/2026', 'movimento' => 'Distribuído']],
    ]), $this->user->id);

    $this->persistencia->gravar($fonte, eprocTjmg([
        'processo' => $numero,
        'autor' => 'OUTRA SEGURADORA S/A',
        'reu' => 'CEMIG DISTRIBUICAO S.A',
        'partes_rotulos' => ['autor', 'reu'],
        'ultimas_movimentacoes' => [['data' => '02/09/2026', 'movimento' => 'Conclusos']],
    ]), $this->user->id);

    expect(\App\Models\ProcessoAlteracao::where('campo', 'polos')->count())->toBe(1);
});

test('a PRIMEIRA leitura com trilha nao gera alteracao cadastral — é linha de base, nao noticia', function () {
    // O processo entrou pelo índice (sem movimentação nenhuma) e a ficha chegou depois. Diferença
    // entre o índice e a ficha é a leitura terminando, não fato novo do tribunal.
    $numero = '5168102-53.2021.8.13.0024';
    $fonte = new \App\Services\Consultas\Fontes\Advocacia\TjmgEprocPrimeiroGrauFonte;

    $this->persistencia->gravar($fonte, eprocTjmg([
        'processo' => $numero, 'classe' => 'PROCEDIMENTO COMUM', 'vara' => '1ª Vara',
    ]), $this->user->id);

    $this->persistencia->gravar($fonte, eprocTjmg([
        'processo' => $numero,
        'classe' => 'CUMPRIMENTO DE SENTENÇA',
        'vara' => '2ª Vara da Fazenda Pública',
        'ultimas_movimentacoes' => [['data' => '02/09/2026', 'movimento' => 'Conclusos']],
    ]), $this->user->id);

    expect(\App\Models\ProcessoAlteracao::count())->toBe(0)
        ->and(Processo::firstOrFail()->classe)->toBe('CUMPRIMENTO DE SENTENÇA');
});

test('assunto gigante do eproc nao derruba a gravacao inteira do processo', function () {
    // 🔴 Medido no 5253996-89.2024.8.13.0024: o eproc empilha a taxonomia inteira (190 caracteres)
    // e `assunto` é varchar(180). O QueryException abortava a transação — perdia-se o processo,
    // não o assunto: classe, partes, valor e as 80 movimentações da mesma leitura.
    $fonte = new \App\Services\Consultas\Fontes\Advocacia\TjmgEprocPrimeiroGrauFonte;

    $this->persistencia->gravar($fonte, eprocTjmg([
        'processo' => '5253996-89.2024.8.13.0024',
        'classe' => 'PROCEDIMENTO COMUM CÍVEL',
        'assunto' => str_repeat('Apuração de Irregularidade no Serviço Público, ', 6),
        'ultimas_movimentacoes' => [['data' => '08/09/2026', 'movimento' => 'Conclusos para decisão']],
    ]), $this->user->id);

    $p = Processo::where('numero_cnj', '52539968920248130024')->firstOrFail();

    expect(mb_strlen($p->assunto))->toBeLessThanOrEqual(180)
        ->and($p->assunto)->toEndWith('…')
        ->and($p->classe)->toBe('PROCEDIMENTO COMUM CÍVEL')
        ->and($p->movimentacoes()->count())->toBe(1);
});

test('movimentação vinda do DJEN não tira a primeira captura do tribunal da linha de base', function () {
    // Monitoramento por OAB: o processo nasce pela publicação do DJEN, com hash que nunca casa com
    // o do tribunal. Sem excluí-la da âncora, "Acompanhar completo" alertaria anos de atos velhos.
    $p = Processo::create(['user_id' => $this->user->id, 'numero_cnj' => '00419136220068260224', 'numero_formatado' => '0041913-62.2006.8.26.0224',
        'tribunal' => '8.26', 'monitorado' => true]);
    ProcessoMovimentacao::create(['processo_id' => $p->id, 'data' => '2000-01-01', 'texto' => 'Intimação publicada no DJEN', 'rotulo' => 'djen',
        'hash' => ProcessoMovimentacao::hashDe('2000-01-01', 'Intimação publicada no DJEN #1'), 'historica' => true, 'tier' => ProcessoMovimentacao::TIER_CRITICO]);

    $this->persistencia->gravar($this->fonte, rawTjsp('tjsp_primeiro_grau_p1.json'), $this->user->id);

    expect(ProcessoMovimentacao::where('processo_id', $p->id)->where('rotulo', '!=', 'djen')->where('historica', false)->count())->toBe(0);
});

test('teor público recebido depois enriquece evento conhecido sem duplicar ou alertar', function () {
    Illuminate\Support\Facades\Bus::fake();
    $fonte = new App\Services\Consultas\Fontes\Advocacia\TjbaProjudiPrimeiroGrauFonte;
    $mov = ['numero' => 1, 'evento' => 1, 'data' => '27/07/2026', 'movimento' => 'Ato ordinatório praticado'];
    $raw = fn ($m) => ['data' => [['processos' => [['processo' => '00112610720248050001',
        'grau' => 1, 'sistema_origem' => 'projudi', 'ultimas_movimentacoes' => [$m]]]]]];
    $this->persistencia->gravar($fonte, $raw($mov), $this->user->id);
    $antes = ProcessoMovimentacao::firstOrFail();
    $r = $this->persistencia->gravar($fonte, $raw($mov + ['teor' => 'Intime-se o INSS. Prazo de 10 dias.']), $this->user->id);
    expect(ProcessoMovimentacao::count())->toBe(1)->and($antes->fresh()->teor)->toBe('Intime-se o INSS. Prazo de 10 dias.')
        ->and($antes->fresh()->hash)->toBe($antes->hash)->and($r['movimentacoes_novas'])->toBe(0)
        ->and($r['movimentacoes_historicas'])->toBe(0);
    $this->persistencia->gravar($fonte, $raw($mov), $this->user->id);
    expect($antes->fresh()->teor)->toBe('Intime-se o INSS. Prazo de 10 dias.');
    $comDocumento = 'Intime-se o INSS. Prazo de 10 dias.'."\n\nDocumento público: online.html\nDespacho completo.";
    $this->persistencia->gravar($fonte, $raw($mov + ['teor' => $comDocumento]), $this->user->id);
    expect($antes->fresh()->teor)->toBe($comDocumento)->and(ProcessoMovimentacao::count())->toBe(1);
});

test('captura pública real enriquece 16 observações mantendo os 112 eventos existentes', function () {
    Illuminate\Support\Facades\Bus::fake();
    $fonte = new App\Services\Consultas\Fontes\Advocacia\TjbaProjudiPrimeiroGrauFonte;
    $p = (new App\Services\Consultas\Providers\TjbaProjudiProvider)->ficha(
        file_get_contents(getenv('TJBA_SMOKE_PROJUDI_OBSERVACOES_FILE')), '00112610720248050001');
    $comTeor = $p;
    foreach ($p['ultimas_movimentacoes'] as &$m) {
        unset($m['teor']);
    }
    unset($m);
    $this->persistencia->gravar($fonte, ['data' => [['processos' => [$p]]]], $this->user->id);
    $hashes = ProcessoMovimentacao::orderBy('id')->pluck('hash')->all();
    $r = $this->persistencia->gravar($fonte, ['data' => [['processos' => [$comTeor]]]], $this->user->id);
    expect(ProcessoMovimentacao::count())->toBe(112)->and(ProcessoMovimentacao::whereNotNull('teor')->count())->toBe(16)
        ->and(ProcessoMovimentacao::orderBy('id')->pluck('hash')->all())->toBe($hashes)
        ->and($r['movimentacoes_novas'])->toBe(0)->and($r['movimentacoes_historicas'])->toBe(0);
})->skip(! getenv('TJBA_SMOKE_PROJUDI_OBSERVACOES_FILE'), 'Captura pública real fornecida apenas na homologação privada.');
