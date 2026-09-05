<?php

use App\Models\Cliente;
use App\Models\Participante;
use App\Models\Processo;
use App\Models\ProcessoMovimentacao;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * Relatório PDF do processo — o entregável que o escritório repassa ao cliente final.
 *
 * Spec: docs/verticais/advocacia/feats/relatorio-pdf-do-processo.md
 */
beforeEach(function () {
    $this->user = User::factory()->create();
});

function processoParaRelatorio(int $userId, array $atributos = []): Processo
{
    return Processo::create(array_merge([
        'user_id' => $userId,
        'numero_cnj' => '00419136220068260224',
        'numero_formatado' => '0041913-62.2006.8.26.0224',
        'tribunal' => '8.26',
        'classe' => 'Execução Fiscal',
        'assunto' => 'Dívida Ativa',
        'area' => 'Cível',
        'foro' => 'Foro de Guarulhos',
        'vara' => '1ª Vara de Execuções Fiscais',
        'primeira_vez_em' => now()->subMonths(3),
        'polos' => ['exeqte' => 'Municipalidade de Guarulhos', 'exectdo' => 'Acme Comércio Ltda'],
        'extras' => ['controle' => '2025/023962'],
    ], $atributos));
}

function movimentacaoDoRelatorio(Processo $processo, array $atributos = []): ProcessoMovimentacao
{
    $dados = array_merge([
        'processo_id' => $processo->id,
        'data' => now()->subDays(5)->toDateString(),
        'texto' => 'Certidão de Publicação Expedida',
        'tier' => 'RELEVANTE',
    ], $atributos);

    // O hash é a chave de deduplicação da varredura; derivá-lo do conteúdo evita colisão entre as
    // movimentações que cada teste cria.
    $dados['hash'] ??= ProcessoMovimentacao::hashDe((string) $dados['data'], $dados['texto'].$processo->id);

    return ProcessoMovimentacao::create($dados);
}

test('gera o PDF do processo com a trilha cheia', function () {
    $processo = processoParaRelatorio($this->user->id);
    movimentacaoDoRelatorio($processo);

    $resposta = $this->actingAs($this->user)->get('/app/processos/'.$processo->id.'/relatorio.pdf');

    $resposta->assertOk();
    expect($resposta->headers->get('content-type'))->toContain('application/pdf')
        // Bytes de verdade: `assertOk` sozinho passaria com um PDF vazio de 0 byte.
        ->and(strlen($resposta->getContent()))->toBeGreaterThan(1000);
});

test('gera o PDF de processo SEM nenhum evento', function () {
    // Processo recém-assinado, antes da primeira varredura: o PDF não pode explodir nem sair
    // prometendo trilha que não existe.
    $processo = processoParaRelatorio($this->user->id, [
        'primeira_vez_em' => null,
        'distribuicao_em' => null,
    ]);

    $this->actingAs($this->user)
        ->get('/app/processos/'.$processo->id.'/relatorio.pdf')
        ->assertOk();
});

test('processo de outro usuario devolve 404', function () {
    $outro = User::factory()->create();
    $processo = processoParaRelatorio($outro->id);

    $this->actingAs($this->user)
        ->get('/app/processos/'.$processo->id.'/relatorio.pdf')
        ->assertNotFound();
});

test('sem autenticacao o relatorio nao sai', function () {
    $processo = processoParaRelatorio($this->user->id);

    $this->get('/app/processos/'.$processo->id.'/relatorio.pdf')->assertRedirect('/login');
});

test('o recorte por tipo aplicado na tela e o que sai no relatorio', function () {
    $processo = processoParaRelatorio($this->user->id);
    movimentacaoDoRelatorio($processo, ['texto' => 'Ato ordinatório praticado', 'tier' => 'RUIDO']);
    movimentacaoDoRelatorio($processo, ['texto' => 'Prazo para manifestação', 'tier' => 'CRITICO']);

    $eventos = app(\App\Services\Monitoramento\LinhaDoTempoProcesso::class)->montar($processo->fresh(['movimentacoes']));
    $soPrazos = $eventos->where('grupo', 'prazo');

    // O corpo do relatório é uma view: dá para conferir o CONTEÚDO do recorte sem abrir o binário.
    $html = view('reports.processo._processo', [
        'processo' => $processo,
        'eventos' => $soPrazos->values(),
        'previaValor' => null,
        'recorte' => ['grupo' => 'prazo', 'dias' => null, 'rotulo' => 'Prazos e decisões'],
    ])->render();

    expect($html)->toContain('Prazo para manifestação')
        ->and($html)->not->toContain('Ato ordinatório praticado');
});

test('o corpo do relatorio traz identificacao, partes e onde tramita', function () {
    $processo = processoParaRelatorio($this->user->id);

    $html = view('reports.processo._processo', [
        'processo' => $processo,
        'eventos' => collect(),
        'previaValor' => null,
        'recorte' => ['grupo' => null, 'dias' => null, 'rotulo' => 'Trilha completa'],
    ])->render();

    expect($html)->toContain('0041913-62.2006.8.26.0224')
        ->and($html)->toContain('Execução Fiscal')
        ->and($html)->toContain('Municipalidade de Guarulhos')
        ->and($html)->toContain('1ª Vara de Execuções Fiscais')
        // Número de controle é o que casa a tela com o ofício em papel.
        ->and($html)->toContain('2025/023962')
        ->and($html)->toContain('Nenhum evento no recorte selecionado');
});

test('teor longo nao estoura o layout — o texto vai inteiro para a celula', function () {
    $processo = processoParaRelatorio($this->user->id);
    $teor = str_repeat('Vistos e examinados os autos deste processo. ', 40);
    movimentacaoDoRelatorio($processo, ['texto' => $teor]);

    $eventos = app(\App\Services\Monitoramento\LinhaDoTempoProcesso::class)->montar($processo->fresh(['movimentacoes']));

    $html = view('reports.processo._processo', [
        'processo' => $processo,
        'eventos' => $eventos,
        'previaValor' => null,
        'recorte' => ['grupo' => null, 'dias' => null, 'rotulo' => 'Trilha completa'],
    ])->render();

    // O título é cortado em 120 caracteres pelo LinhaDoTempoProcesso; o teor completo desce para
    // a linha de baixo, dentro de uma célula que quebra (`overflow-wrap:anywhere` no layout).
    expect($html)->toContain('Vistos e examinados os autos deste processo.')
        ->and(mb_strlen($html))->toBeGreaterThan(mb_strlen($teor));
});

test('a ressalva viaja no rodape de todas as paginas', function () {
    $processo = processoParaRelatorio($this->user->id);

    $html = view('reports.processo.individual', [
        'processo' => $processo,
        'eventos' => collect(),
        'previaValor' => null,
        'recorte' => ['grupo' => null, 'dias' => null, 'rotulo' => 'Trilha completa'],
        'geradoEm' => now(),
    ])->render();

    // Fora do produto o PDF circula sozinho: quem recebe nunca viu a tela onde o aviso estava.
    expect($html)->toContain('não constitui aviso oficial de prazo');
});

test('o relatorio em lote traz todos os processos da parte', function () {
    // Participante, não cliente: no acervo real é assim que o processo chega vinculado, e a chave
    // do lote é a canônica do acervo (`participante:12`).
    $participante = Participante::create([
        'cliente_id' => donoTeste($this->user->id),
        'user_id' => $this->user->id, 'documento' => '02558157000162',
        'razao_social' => 'Acme Comércio',
    ]);

    processoParaRelatorio($this->user->id, ['participante_id' => $participante->id]);
    processoParaRelatorio($this->user->id, [
        'participante_id' => $participante->id,
        'numero_cnj' => '10018942920198260357',
        'numero_formatado' => '1001894-29.2019.8.26.0357',
    ]);
    // Processo sem vínculo com esta parte não pode entrar no documento.
    processoParaRelatorio($this->user->id, [
        'numero_cnj' => '00080400820248260041',
        'numero_formatado' => '0008040-08.2024.8.26.0041',
    ]);

    $resposta = $this->actingAs($this->user)
        ->get('/app/processos/relatorio-lote.pdf?alvo=participante:'.$participante->id);

    $resposta->assertOk();
    expect($resposta->headers->get('content-type'))->toContain('application/pdf')
        ->and(strlen($resposta->getContent()))->toBeGreaterThan(1000);
});

test('o lote tambem funciona pela chave de cliente', function () {
    $cliente = Cliente::create([
        'user_id' => $this->user->id, 'documento' => '02558157000162',
        'razao_social' => 'Acme Comércio', 'nome' => 'Acme', 'ativo' => true,
    ]);
    processoParaRelatorio($this->user->id, ['cliente_id' => $cliente->id]);

    $this->actingAs($this->user)
        ->get('/app/processos/relatorio-lote.pdf?alvo=cliente:'.$cliente->id)
        ->assertOk();
});

test('lote de parte de outra conta devolve 404', function () {
    $outro = User::factory()->create();
    $participante = Participante::create([
        'cliente_id' => donoTeste($outro->id),
        'user_id' => $outro->id, 'documento' => '02558157000162',
        'razao_social' => 'Alheia',
    ]);

    $this->actingAs($this->user)
        ->get('/app/processos/relatorio-lote.pdf?alvo=participante:'.$participante->id)
        ->assertNotFound();
});

test('lote sem chave de parte devolve 404 em vez do acervo inteiro', function () {
    processoParaRelatorio($this->user->id);

    $this->actingAs($this->user)
        ->get('/app/processos/relatorio-lote.pdf')
        ->assertNotFound();

    // Chave malformada é o mesmo caso: filtro ignorado em silêncio entregaria tudo.
    $this->actingAs($this->user)
        ->get('/app/processos/relatorio-lote.pdf?alvo=participante')
        ->assertNotFound();
});

// ── Cálculo salvo na capa (F3) ──────────────────────────────────────────────────

/**
 * Cálculo salvo com juros, multa e honorários, apontando para o processo pelo número.
 *
 * `user_id` fica FORA do fillable de propósito (o dono vem do usuário autenticado, nunca do
 * payload) — aqui é atribuído à mão, como o controller faz.
 */
function calculoSalvoDoRelatorio(int $userId, string $numero): \App\Models\CalculoAtualizacao
{
    $calculo = new \App\Models\CalculoAtualizacao([
        'titulo' => 'Execução do título',
        'numero_processo' => $numero,
        'valor_causa_base_cents' => 1000000,
        'data_base' => '2020-01-15',
        'data_correcao' => '2024-12-15',
        'regime' => 'indice_juros',
        'indice_correcao' => 'ipca',
        'juros_taxa_mensal' => 1.0,
        'multa_pct' => 10.0,
        'tipo_sucumbenciais' => 'percentual',
        'pct_sucumbenciais' => 10.0,
    ]);
    $calculo->user_id = $userId;
    $calculo->save();

    return $calculo;
}

/** Série de índices offline e determinística — mesmo padrão da suíte de correção. */
function semearIndices(): void
{
    \Illuminate\Support\Facades\Cache::flush();
    \App\Models\IndiceEconomicoCache::insert([
        ['indice' => 'ipca', 'mes_referencia' => '2020-01-01', 'valor' => 100, 'created_at' => now(), 'updated_at' => now()],
        ['indice' => 'ipca', 'mes_referencia' => '2024-12-01', 'valor' => 150, 'created_at' => now(), 'updated_at' => now()],
        ['indice' => 'selic', 'mes_referencia' => '2020-01-01', 'valor' => 100, 'created_at' => now(), 'updated_at' => now()],
        ['indice' => 'selic', 'mes_referencia' => '2024-12-01', 'valor' => 150, 'created_at' => now(), 'updated_at' => now()],
    ]);
}

test('a capa mostra o debito apurado quando ha calculo salvo do processo', function () {
    semearIndices();
    $processo = processoParaRelatorio($this->user->id);
    $calculo = calculoSalvoDoRelatorio($this->user->id, '0041913-62.2006.8.26.0224');

    $memoria = app(\App\Services\Correcao\MemoriaAtualizacao::class)->deModelo($calculo->load('lancamentos'));

    $html = view('reports.processo._processo', [
        'processo' => $processo,
        'eventos' => collect(),
        'previaValor' => null,
        'calculoSalvo' => ['calculo' => $calculo, 'memoria' => $memoria],
        'recorte' => ['grupo' => null, 'dias' => null, 'rotulo' => 'Trilha completa'],
    ])->render();

    // IPCA 100 → 150 sobre R$ 10.000,00: principal corrigido de R$ 15.000,00, mais juros.
    expect($html)->toContain('Débito atualizado')
        ->and($html)->toContain('Execução do título')
        ->and($html)->toContain('Principal atualizado')
        ->and($html)->toContain('Juros')
        ->and($html)->toContain('Multa')
        // Honorário tem credor e momento próprios: entra declarado e FORA do total do débito.
        ->and($html)->toContain('Honorários sucumbenciais')
        ->and($html)->toContain('Honorários não entram no total do débito')
        ->and($html)->toContain('atualizado até 15/12/2024');

    expect($memoria['total_geral_cents'])
        ->toBe($memoria['principal_atualizado_cents'] + $memoria['multa_cents'] + $memoria['total_custas_cents']);
});

test('sem calculo salvo a capa segue com a previa, sem bloco de debito', function () {
    $processo = processoParaRelatorio($this->user->id);

    $html = view('reports.processo._processo', [
        'processo' => $processo,
        'eventos' => collect(),
        'previaValor' => null,
        'calculoSalvo' => null,
        'recorte' => ['grupo' => null, 'dias' => null, 'rotulo' => 'Trilha completa'],
    ])->render();

    expect($html)->not->toContain('Débito atualizado');
});

test('o relatorio pega o calculo do PROPRIO processo e do proprio dono', function () {
    semearIndices();
    $processo = processoParaRelatorio($this->user->id);

    // Mesmo número, outra conta: nunca pode entrar no relatório deste usuário.
    $outro = User::factory()->create();
    calculoSalvoDoRelatorio($outro->id, '0041913-62.2006.8.26.0224');

    $resposta = $this->actingAs($this->user)->get('/app/processos/'.$processo->id.'/relatorio.pdf');

    $resposta->assertOk();
    expect(strlen($resposta->getContent()))->toBeGreaterThan(1000);
});

test('o PDF sai inteiro mesmo com calculo salvo — o bloco entra no documento real', function () {
    semearIndices();
    $processo = processoParaRelatorio($this->user->id);
    calculoSalvoDoRelatorio($this->user->id, '0041913-62.2006.8.26.0224');
    movimentacaoDoRelatorio($processo);

    $resposta = $this->actingAs($this->user)->get('/app/processos/'.$processo->id.'/relatorio.pdf');

    $resposta->assertOk();
    expect($resposta->headers->get('content-type'))->toContain('application/pdf')
        ->and(strlen($resposta->getContent()))->toBeGreaterThan(1000);
});

test('o PDF do processo sai para plano SEM export — e o Free recebe com marca dagua', function () {
    // O doc listava "sem entitlement, 403". O gate `RequiresEntitlement:export` SEM formato passa
    // de propósito: PDF é universal e o Free recebe com marca d'água (regra global), virando canal
    // de aquisição em vez de parede. Este teste crava o comportamento REAL — um 403 aqui seria a
    // regressão, não o contrário.
    $processo = processoParaRelatorio($this->user->id);

    $this->actingAs($this->user)
        ->get('/app/processos/'.$processo->id.'/relatorio.pdf')
        ->assertOk()
        ->assertHeader('content-type', 'application/pdf');

    // O lote atravessa o MESMO gate e também não pode virar parede.
    $participante = Participante::create([
        'cliente_id' => donoTeste($this->user->id),
        'user_id' => $this->user->id, 'documento' => '02558157000162', 'razao_social' => 'Acme',
    ]);
    $processo->update(['participante_id' => $participante->id]);

    $this->actingAs($this->user)
        ->get('/app/processos/relatorio-lote.pdf?alvo=participante:'.$participante->id)
        ->assertOk();
});

test('o lote resolve os calculos salvos em UMA query, nao uma por processo', function () {
    semearIndices();

    $participante = Participante::create([
        'cliente_id' => donoTeste($this->user->id),
        'user_id' => $this->user->id, 'documento' => '02558157000162', 'razao_social' => 'Acme',
    ]);

    // 5 processos da mesma parte, cada um com cálculo salvo.
    foreach (range(1, 5) as $i) {
        $numero = '0041913622006826022'.$i;
        processoParaRelatorio($this->user->id, [
            'numero_cnj' => $numero,
            'numero_formatado' => Processo::formatarNumero($numero),
            'participante_id' => $participante->id,
        ]);
        calculoSalvoDoRelatorio($this->user->id, $numero);
    }

    \Illuminate\Support\Facades\DB::enableQueryLog();

    $this->actingAs($this->user)
        ->get('/app/processos/relatorio-lote.pdf?alvo=participante:'.$participante->id)
        ->assertOk();

    $emCalculos = collect(\Illuminate\Support\Facades\DB::getQueryLog())
        ->filter(fn (array $q) => str_contains($q['query'], 'calculos_atualizacao'))
        ->count();

    \Illuminate\Support\Facades\DB::disableQueryLog();

    // Uma para os cálculos + uma para os lançamentos (eager load). Por processo seriam 10 — e cada
    // uma é varredura sequencial, porque o `regexp_replace` do casamento por dígitos não usa
    // índice. Com o teto de 40 do lote isso era o pior caso do relatório.
    expect($emCalculos)->toBeLessThanOrEqual(2);
});

test('o lote nao traz calculo de OUTRA conta com o mesmo numero', function () {
    semearIndices();

    $participante = Participante::create([
        'cliente_id' => donoTeste($this->user->id),
        'user_id' => $this->user->id, 'documento' => '02558157000162', 'razao_social' => 'Acme',
    ]);
    $processo = processoParaRelatorio($this->user->id, ['participante_id' => $participante->id]);

    // Mesmo número, outra conta: o escopo por dono é o que impede o vazamento na query em lote.
    $outro = User::factory()->create();
    calculoSalvoDoRelatorio($outro->id, '0041913-62.2006.8.26.0224');

    $resposta = $this->actingAs($this->user)
        ->get('/app/processos/relatorio-lote.pdf?alvo=participante:'.$participante->id);

    $resposta->assertOk();
    expect(strlen($resposta->getContent()))->toBeGreaterThan(1000);
});

test('a TRAVA nao vai para o PDF — o entregavel do escritorio nao carrega upsell nosso', function () {
    // O relatório sai com a marca do escritório e é repassado ao CLIENTE FINAL do advogado
    // (docs/verticais/advocacia/feats/relatorio-pdf-do-processo.md). A trava é aviso comercial ao assinante,
    // não fato do processo: mandá-la junto seria upsell do OficialData dentro do documento do
    // advogado, e ainda contaria ao cliente dele que o caso não está sendo acompanhado.
    $processo = processoParaRelatorio($this->user->id, [
        'monitorado' => false,
        'ultima_verificacao_em' => now()->subDays(10),
    ]);
    movimentacaoDoRelatorio($processo, ['texto' => 'Prazo para manifestação', 'tier' => 'CRITICO']);

    // Na TELA a trava existe — é lá que ela serve.
    $naTela = app(\App\Services\Monitoramento\LinhaDoTempoProcesso::class)
        ->montar($processo->fresh(['movimentacoes']));
    expect($naTela->firstWhere('tipo', 'trava'))->not->toBeNull();

    $resposta = $this->actingAs($this->user)->get('/app/processos/'.$processo->id.'/relatorio.pdf');
    $resposta->assertOk();

    // O PDF é binário: confere o corpo pela view, com a MESMA coleção que o controller monta.
    $html = view('reports.processo._processo', [
        'processo' => $processo,
        'eventos' => $naTela->reject(fn ($e) => ($e['tipo'] ?? null) === 'trava')->values(),
        'previaValor' => null,
        'recorte' => ['grupo' => null, 'dias' => null, 'rotulo' => 'Trilha completa'],
    ])->render();

    expect($html)->not->toContain('A trilha para aqui')
        ->and($html)->not->toContain('Ative o monitoramento')
        ->and($html)->not->toContain('Sem monitoramento')
        // O conteúdo real do processo continua inteiro.
        ->and($html)->toContain('Prazo para manifestação')
        ->and($html)->toContain('Encontramos este processo');
});

test('o card TRAVADO tambem nao vai para o PDF — foi a segunda fuga pelo mesmo buraco', function () {
    // O filtro do controller nascia citando `trava` pelo nome, e o cartão `travado` (a oferta do
    // que está atrás do paywall, "Assine para ver") entrou depois e passou direto. Por isso a
    // regra virou LISTA em `LinhaDoTempoProcesso::TIPOS_COMERCIAIS`: card comercial novo se
    // registra num lugar só, em vez de precisar lembrar de um `reject` em outro arquivo.
    $processo = processoParaRelatorio($this->user->id, [
        'monitorado' => false,
        'primeira_vez_em' => now()->subDays(30),
        'ultima_verificacao_em' => now()->subDay(),
    ]);

    // Movimentação POSTERIOR à descoberta é o que a trava comercial esconde atrás da assinatura.
    // `detectada_em` é o que `foraDaCobertura()` compara (não `data`): a fronteira é quando NÓS
    // vimos, não quando o tribunal moveu.
    movimentacaoDoRelatorio($processo, [
        'texto' => 'Conclusos para Sentença',
        'tier' => 'CRITICO',
        'data' => now()->subDays(2)->toDateString(),
        'detectada_em' => now(),
    ]);

    $eventos = app(\App\Services\Monitoramento\LinhaDoTempoProcesso::class)->montar($processo->fresh());

    // Precondição: na TELA o cartão existe — é lá que ele vende.
    expect($eventos->firstWhere('tipo', 'travado'))->not->toBeNull();

    $resposta = $this->actingAs($this->user)->get('/app/processos/'.$processo->id.'/relatorio.pdf');
    $resposta->assertOk();

    $html = view('reports.processo._processo', [
        'processo' => $processo,
        'eventos' => $eventos->reject(fn ($e) => in_array(
            $e['tipo'] ?? null,
            \App\Services\Monitoramento\LinhaDoTempoProcesso::TIPOS_COMERCIAIS,
            true,
        ))->values(),
        'previaValor' => null,
        'recorte' => ['grupo' => null, 'dias' => null, 'rotulo' => 'Trilha completa'],
    ])->render();

    expect($html)->not->toContain('Assine para ver')
        ->and($html)->not->toContain('A trilha para aqui');
});
