<?php

use App\Jobs\VarrerProcessosJob;
use App\Models\Cliente;
use App\Models\ConsultaLote;
use App\Models\Participante;
use App\Models\Processo;
use App\Models\User;
use App\Services\Monitoramento\MonitorarProcessoService;
use App\Services\SaldoService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;

uses(RefreshDatabase::class);

/**
 * Busca de processos por CPF/CNPJ e ativação em lote.
 *
 * Spec: docs/produtos/monitoramento-processos/busca-por-documento.md
 */
beforeEach(function () {
    // Motor de cobrança POR VERIFICAÇÃO: o Gratuito virou mensal em 2026-10-08 (ver o helper).
    gratuitoPorVerificacao();
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'test-token');
    // `tjsp_primeiro_grau` / `tjsp_segundo_grau` (revenda InfoSimples) saíram da prateleira e
    // viraram `tjsp_esaj_*_grau` (RPA nosso) — mapa de equivalência em `config/advocacia.php`.
    // Enquanto a chave morta ficou aqui, aquele grau do TJSP simplesmente não renderizava e as
    // asserções do modal batiam num HTML sem ele. O 2º grau trocou depois do 1º e ficou para trás.
    config()->set('advocacia.fontes_publicas_liberadas', ['tjsp_esaj_primeiro_grau', 'tjsp_esaj_segundo_grau']);

    // Só ESTE job é falsificado: a fila de teste é `sync`, então a varredura imediata que `ativar()`
    // despacha rodaria inline e faria a chamada paga dentro de um teste de ativação. O resto do
    // barramento (o `Bus::batch` da consulta) continua real.
    Bus::fake([VarrerProcessosJob::class]);

    $this->user = User::factory()->create();
    // A pasta virou obrigatória: processo não nasce sem cliente/participante
    // (`ParteDoProcesso`). O helper dá um dono válido sem inflar a carteira — quem TESTA o
    // vínculo passa o id explícito.
    donoTeste($this->user->id);
    $this->service = app(MonitorarProcessoService::class);
});

function processoNoAcervo(User $user, string $numero, array $attrs = []): Processo
{
    return Processo::create(array_merge([
        'user_id' => $user->id,
        'numero_cnj' => $numero,
        'numero_formatado' => Processo::formatarNumero($numero),
        'tribunal' => Processo::tribunalDoNumero($numero),
        'monitorado' => false,
    ], $attrs));
}

test('ativarVarios liga o lote inteiro e devolve o custo imediato e a projecao', function () {
    app(SaldoService::class)->add($this->user, 100, 'manual_add');

    $r = $this->service->ativarVarios($this->user, [
        '0041913-62.2006.8.26.0224',
        '1003643-47.2024.8.26.0344',
        '1005214-53.2024.8.26.0344',
    ]);

    expect($r['ok'])->toBeTrue()
        ->and($r['ativados'])->toBe(3)
        ->and($r['unitario'])->toBe(1.0)
        // O que sai do saldo AGORA: 3 × R$ 1,00 (piso Free da escada fixa de 2026-08-22). A
        // projeção do mês (3 × 30 × 1,00) vem separada porque é estimativa — a cadência adaptativa
        // faz o número real ficar abaixo dela.
        ->and($r['custo_imediato'])->toBe(3.0)
        ->and($r['custo_mensal_estimado'])->toBe(90.0)
        ->and($r['falhas'])->toBe([])
        ->and(Processo::where('user_id', $this->user->id)->where('monitorado', true)->count())->toBe(3);
});

test('saldo insuficiente para o TOTAL nao liga NENHUM', function () {
    // A conferência unitária de `ativar()` deixaria ligar 1 e recusar os outros 2, entregando ao
    // usuário uma carteira que ele não escolheu — num produto de prazo, é ele descobrir depois
    // que metade dos processos não está sendo acompanhada.
    //
    // A régua é o débito IMEDIATO (3 × R$ 1,00 = R$ 3,00), não a projeção do mês: recusar quem tem
    // saldo para a compra porque o mês projetado é maior seria barrar uma venda que o saldo cobre.
    app(SaldoService::class)->add($this->user, 1, 'manual_add');

    $r = $this->service->ativarVarios($this->user, [
        '0041913-62.2006.8.26.0224',
        '1003643-47.2024.8.26.0344',
        '1005214-53.2024.8.26.0344',
    ]);

    expect($r['ok'])->toBeFalse()
        ->and($r['ativados'])->toBe(0)
        ->and($r['erro'])->toContain('3,00')
        ->and(Processo::where('user_id', $this->user->id)->where('monitorado', true)->count())->toBe(0);
});

test('o unitario NAO depende do tamanho da carteira', function () {
    // ⚠️ Este teste era o inverso até 2026-08-18: cotava a faixa de volume RESULTANTE (8 + 5 = 13
    // processos caíam na faixa de R$ 14). Não há mais escada — carteira grande e carteira vazia
    // pagam o mesmo por verificação, e é isso que a asserção trava.
    app(SaldoService::class)->add($this->user, 1000, 'manual_add');

    foreach (range(1, 8) as $i) {
        processoNoAcervo($this->user, '000000'.$i.'6220068260224', ['monitorado' => true]);
    }

    $numeros = array_map(fn ($i) => '000001'.$i.'6220068260224', range(1, 5));
    $r = $this->service->ativarVarios($this->user, $numeros);

    expect($r['unitario'])->toBe(1.0)
        ->and($r['custo_imediato'])->toBe(5.0);
});

test('ja monitorado nao e recobrado e nao vira falha', function () {
    app(SaldoService::class)->add($this->user, 100, 'manual_add');
    processoNoAcervo($this->user, '00419136220068260224', ['monitorado' => true, 'frequencia_dias' => 1]);

    $r = $this->service->ativarVarios($this->user, [
        '0041913-62.2006.8.26.0224',
        '1003643-47.2024.8.26.0344',
    ]);

    expect($r['ativados'])->toBe(1)
        ->and($r['ja_monitorados'])->toBe(1)
        ->and($r['custo_imediato'])->toBe(1.0)
        ->and($r['falhas'])->toBe([]);
});

test('processo de tribunal descoberto vira falha SEM abortar o lote', function () {
    app(SaldoService::class)->add($this->user, 100, 'manual_add');

    // 8.13 = TJMG, sem fonte processual. Numa relação de 25 processos da mesma parte, um fora da
    // cobertura não pode impedir os outros 24 — mas o usuário precisa saber qual ficou de fora.
    $r = $this->service->ativarVarios($this->user, [
        '0041913-62.2006.8.26.0224',
        '1005214-53.2024.8.13.0344',
    ]);

    expect($r['ok'])->toBeTrue()
        ->and($r['ativados'])->toBe(1)
        ->and($r['falhas'])->toHaveCount(1)
        ->and($r['falhas'][0]['numero'])->toBe('1005214-53.2024.8.13.0344')
        ->and($r['falhas'][0]['erro'])->toContain('tribunal');
});

/** Busca paga desta parte, do jeito que o motor à la carte a registra. */
function buscaPagaDe(User $user, Cliente|Participante $alvo, float $cobrado = 2.0, array $fontes = ['tjsp_primeiro_grau', 'tjsp_segundo_grau']): ConsultaLote
{
    $lote = ConsultaLote::create([
        'user_id' => $user->id,
        'status' => ConsultaLote::STATUS_CONCLUIDO,
        'total_participantes' => 1,
        'creditos_cobrados' => $cobrado,
        'tab_id' => 'proc-'.uniqid(),
        'fontes_selecionadas' => $fontes,
    ]);

    \App\Models\ConsultaResultado::create([
        'consulta_lote_id' => $lote->id,
        'participante_id' => $alvo instanceof Participante ? $alvo->id : null,
        'cliente_id' => $alvo instanceof Cliente ? $alvo->id : null,
        'resultado_dados' => [],
        'status' => \App\Models\ConsultaResultado::STATUS_SUCESSO,
    ]);

    return $lote;
}

test('a busca e abatida na primeira ativacao da parte — e so nela', function () {
    app(SaldoService::class)->add($this->user, 100, 'manual_add');

    $cliente = Cliente::create([
        'user_id' => $this->user->id, 'documento' => '02558157000162',
        'razao_social' => 'Vivo', 'ativo' => true,
    ]);
    buscaPagaDe($this->user, $cliente);

    $saldoAntes = app(SaldoService::class)->getBalance($this->user->fresh());

    $r = $this->service->ativarVarios($this->user, [
        '0041913-62.2006.8.26.0224',
        '1003643-47.2024.8.26.0344',
    ], clienteId: $cliente->id);

    // A busca cobrou R$ 2,00 (duas fontes processuais a R$ 1,00) e volta inteira.
    expect($r['abatido'])->toBe(2.0)
        ->and(app(SaldoService::class)->getBalance($this->user->fresh()))->toBe($saldoAntes + 2.0);

    // Segunda leva de processos da MESMA parte não abate de novo — senão bastaria ligar em duas
    // etapas para receber duas vezes pela mesma descoberta.
    $r2 = $this->service->ativarVarios($this->user, ['1005214-53.2024.8.26.0344'], clienteId: $cliente->id);
    expect($r2['abatido'])->toBe(0.0);
});

test('sem busca paga, nao ha o que abater', function () {
    app(SaldoService::class)->add($this->user, 100, 'manual_add');

    $cliente = Cliente::create([
        'user_id' => $this->user->id, 'documento' => '02558157000162',
        'razao_social' => 'Vivo', 'ativo' => true,
    ]);

    $r = $this->service->ativarVarios($this->user, ['0041913-62.2006.8.26.0224'], clienteId: $cliente->id);

    expect($r['abatido'])->toBe(0.0);
});

test('so a parte PROCESSUAL do lote e abatida', function () {
    app(SaldoService::class)->add($this->user, 100, 'manual_add');

    $cliente = Cliente::create([
        'user_id' => $this->user->id, 'documento' => '02558157000162',
        'razao_social' => 'Vivo', 'ativo' => true,
    ]);

    // Lote misto: uma certidão + uma relação de processos, R$ 10,00 no total. Devolver os R$ 10
    // abateria também o que não tem nada a ver com descobrir processo.
    buscaPagaDe($this->user, $cliente, cobrado: 10.0, fontes: ['cndt', 'tjsp_primeiro_grau']);
    // Preço da relação fixado no catálogo: o assunto é QUAL parte do lote se abate, não a tabela.
    \App\Models\FontePreco::updateOrCreate(['chave' => 'tjsp_primeiro_grau'], ['preco' => 1.00, 'ativo' => true]);

    $r = $this->service->ativarVarios($this->user, ['0041913-62.2006.8.26.0224'], clienteId: $cliente->id);

    expect($r['abatido'])->toBe(1.0);
});

test('o abatimento nunca devolve mais do que o compromisso assumido', function () {
    app(SaldoService::class)->add($this->user, 100, 'manual_add');

    $cliente = Cliente::create([
        'user_id' => $this->user->id, 'documento' => '02558157000162',
        'razao_social' => 'Vivo', 'ativo' => true,
    ]);

    // Busca cara (muitas páginas) e uma única ativação: devolver R$ 40 por um compromisso muito
    // menor transformaria a busca em torneira de saldo.
    //
    // O teto é o compromisso MENSAL estimado (30 × R$ 1,00, piso Free da escada fixa = R$ 30), não
    // a verificação única que acabou de ser assumida: limitar a devolução ao débito imediato faria
    // a caução voltar em migalhas, que é o oposto de "quem converte não paga pela descoberta".
    $lote = buscaPagaDe($this->user, $cliente, cobrado: 40.0);

    // 🔴 O override precisa das DUAS linhas desde 2026-09-02, e o motivo é uma correção de cobrança:
    // `valorProcessualDe()` passou a precificar COM o comprador (antes somava o preço cheio, e por
    // isso devolvia R$ 1,00 por fonte a quem a tem inclusa no plano — crédito do nada). Com
    // comprador, o preço FIXO por plano vence `advocacia.precos`, e sozinho o override abaixo
    // deixaria de valer: a busca "cara" cairia para R$ 1,00 por fonte e o teto nunca seria
    // exercido. `preco_plano_excecoes` é o que tira a fonte do preço fixo — é para isso que ele
    // existe — e devolve a palavra a `advocacia.precos`.
    config()->set('advocacia.preco_plano_excecoes', ['tjsp_primeiro_grau', 'tjsp_segundo_grau']);
    config()->set('advocacia.precos.tjsp_primeiro_grau', 20.00);
    config()->set('advocacia.precos.tjsp_segundo_grau', 20.00);

    $r = $this->service->ativarVarios($this->user, ['0041913-62.2006.8.26.0224'], clienteId: $cliente->id);

    expect($r['abatido'])->toBe(30.0)
        ->and($lote->fresh()->creditos_cobrados)->toEqual(40.0);
});

test('busca de OUTRA parte nao abate esta', function () {
    app(SaldoService::class)->add($this->user, 100, 'manual_add');

    $vivo = Cliente::create([
        'user_id' => $this->user->id, 'documento' => '02558157000162',
        'razao_social' => 'Vivo', 'ativo' => true,
    ]);
    $outra = Cliente::create([
        'user_id' => $this->user->id, 'documento' => '11222333000181',
        'razao_social' => 'Outra', 'ativo' => true,
    ]);
    buscaPagaDe($this->user, $outra);

    $r = $this->service->ativarVarios($this->user, ['0041913-62.2006.8.26.0224'], clienteId: $vivo->id);

    expect($r['abatido'])->toBe(0.0);
});

test('processo avulso (sem parte) nao abate nada', function () {
    app(SaldoService::class)->add($this->user, 100, 'manual_add');

    $cliente = Cliente::create([
        'user_id' => $this->user->id, 'documento' => '02558157000162',
        'razao_social' => 'Vivo', 'ativo' => true,
    ]);
    buscaPagaDe($this->user, $cliente);

    // Sem vínculo, não há como saber de qual busca este processo veio — e chutar devolveria
    // dinheiro pela descoberta errada.
    $r = $this->service->ativarVarios($this->user, ['0041913-62.2006.8.26.0224']);

    expect($r['abatido'])->toBe(0.0);
});

test('a tela promete o abatimento no ponto da decisao', function () {
    $this->actingAs($this->user)->get('/app/processos')
        ->assertOk()
        ->assertSee('abatida do primeiro processo que você monitorar');
});

test('a rota de lote recusa o vinculo de outra conta em vez de descartar', function () {
    app(SaldoService::class)->add($this->user, 100, 'manual_add');

    $outro = User::factory()->create();
    $clienteAlheio = Cliente::create([
        'user_id' => $outro->id, 'documento' => '02558157000162',
        'razao_social' => 'De outra conta', 'ativo' => true,
    ]);

    $this->actingAs($this->user)
        ->postJson('/app/processos/monitorar-lote', [
            'numeros' => ['0041913-62.2006.8.26.0224'],
            'cliente_id' => $clienteAlheio->id,
        ])
        ->assertStatus(422)
        ->assertJsonPath('codigo', 'parte_de_outra_conta')
        ->assertJsonPath('ativados', 0);

    // O vínculo de outra conta decidiria com qual documento a varredura consulta o processo, então
    // não pode ser aceito — mas desde 2026-09-16 também não é DESCARTADO em silêncio: descartar
    // fazia o processo nascer sem pasta, custando uma chamada paga por processo em vez de por
    // parte. O lote inteiro é recusado, e nada é gravado.
    expect(Processo::where('user_id', $this->user->id)->count())->toBe(0);
});

test('a rota de lote devolve 422 quando o saldo nao cobre o total', function () {
    // R$ 0,60 cobre uma verificação, não as duas do lote.
    app(SaldoService::class)->add($this->user, 0.60, 'manual_add');

    $this->actingAs($this->user)
        ->postJson('/app/processos/monitorar-lote', [
            'numeros' => ['0041913-62.2006.8.26.0224', '1003643-47.2024.8.26.0344'],
        ])
        ->assertStatus(422)
        ->assertJson(['ok' => false]);
});

test('o filtro por alvo recorta o acervo e nao alcanca outra conta', function () {
    $cliente = Cliente::create([
        'user_id' => $this->user->id, 'documento' => '02558157000162',
        'razao_social' => 'Vivo', 'ativo' => true,
    ]);

    processoNoAcervo($this->user, '00419136220068260224', ['cliente_id' => $cliente->id]);
    processoNoAcervo($this->user, '10036434720248260344');

    // `modo=lista` também aqui: o acervo passou a abrir por pastas, e o número só aparece na lista.
    $this->actingAs($this->user)->get('/app/processos/acervo?modo=lista&alvo=cliente:'.$cliente->id)
        ->assertOk()
        ->assertSee('0041913-62.2006.8.26.0224')
        ->assertDontSee('1003643-47.2024.8.26.0344')
        ->assertSee('Vivo');

    // Alvo de outra conta não filtra nada — e, sobretudo, não vaza o nome dela.
    // `modo=lista` explícito: alvo inválido cai para `null`, e sem alvo o acervo abre agrupado
    // por cliente, onde o número do processo só aparece depois de expandir o grupo.
    $outro = User::factory()->create();
    $alheio = Cliente::create([
        'user_id' => $outro->id, 'documento' => '11222333000181',
        'razao_social' => 'Segredo Alheio', 'ativo' => true,
    ]);

    $this->actingAs($this->user)->get('/app/processos/acervo?modo=lista&alvo=cliente:'.$alheio->id)
        ->assertOk()
        ->assertDontSee('Segredo Alheio')
        ->assertSee('1003643-47.2024.8.26.0344');
});

test('o alvo aceita participante e sobrevive a paginacao e ao Filtrar', function () {
    $participante = Participante::create([
        'cliente_id' => donoTeste($this->user->id),
        'user_id' => $this->user->id, 'documento' => '02558157000162',
        'razao_social' => 'Parte X', 'tipo_documento' => 'PJ',
    ]);

    // 26 para forçar a 2ª página (25 por página). Perder o recorte na página 2 devolveria o
    // acervo inteiro com cara de filtrado — o usuário concluiria que aqueles processos são todos
    // da parte que ele está olhando.
    foreach (range(10, 35) as $i) {
        processoNoAcervo($this->user, '00419'.$i.'6220068260224', ['participante_id' => $participante->id]);
    }

    $this->actingAs($this->user)->get('/app/processos/acervo?alvo=participante:'.$participante->id)
        ->assertOk()
        ->assertSee('Parte X')
        // O recorte viaja no link de paginação…
        ->assertSee('alvo=participante%3A'.$participante->id, false)
        // …e no submit do formulário de filtros, que é GET e recomeça a query do zero.
        ->assertSee('name="alvo" value="participante:'.$participante->id.'"', false);
});

test('a tela oferece a busca por documento com o preco de cada tribunal', function () {
    $this->actingAs($this->user)->get('/app/processos')
        ->assertOk()
        ->assertSee('Buscar por CPF/CNPJ')
        ->assertSee('Onde procurar')
        // Preço da CHAMADA (à la carte), não o do monitoramento: são compromissos diferentes, em
        // momentos diferentes, e misturá-los faria o usuário achar que buscar já assina.
        // ⚠️ `tjsp_esaj_primeiro_grau` (RPA nosso), não `tjsp_primeiro_grau` (a revendida da
        // InfoSimples, que saiu da prateleira) — ver o mapa de equivalência em `config/advocacia.php`.
        ->assertSee('data-fonte-busca="tjsp_esaj_primeiro_grau"', false)
        ->assertSee('abatida do primeiro processo');
});

test('a lista de tribunais tem o comando de marcar e desmarcar todos', function () {
    // A lista nasce inteira marcada e hoje tem 17 tribunais: sem o comando, quem quer UM tribunal
    // desmarca 16 na mão, e quem desmarcou demais não tem volta em um clique. O `id` é contrato com
    // `ligarBuscaPorDocumento` no `public/js/processos.js`.
    $this->actingAs($this->user)->get('/app/processos')
        ->assertOk()
        ->assertSee('id="check-todas-fontes"', false)
        ->assertSee('Todas as fontes compatíveis')
        ->assertSee('id="contagem-fontes"', false);
});

test('a tela identifica a parte pelo documento antes de gastar a consulta', function () {
    // A busca é chamada PAGA: sem a ficha, ela saía sabendo só 14 dígitos e um dígito trocado só
    // aparecia na tela de resultado vazia, com o dinheiro gasto. Os `id` são lidos pelo JS, que
    // chama o peek do `resolverAlvo` e o prefill gratuito da razão social — os mesmos de
    // /app/consultas.
    $this->actingAs($this->user)->get('/app/processos')
        ->assertOk()
        ->assertSee('id="identidade-busca"', false)
        ->assertSee('id="identidade-nome"', false)
        ->assertSee('id="status-nome-busca"', false);
});

test('a busca ja nasce com TODOS os tribunais marcados', function () {
    // Buscar uma parte é perguntar pelo acervo dela: um tribunal marcado de saída entregava
    // relação parcial com cara de completa. O custo somado fica visível no rodapé do modal.
    $html = $this->actingAs($this->user)->get('/app/processos')->assertOk()->getContent();

    preg_match_all('/<input[^>]*data-fonte-busca="([a-z0-9_]+)"[^>]*>/', $html, $m, PREG_SET_ORDER);

    expect($m)->not->toBeEmpty();

    // Acumula em vez de assertar dentro do laço: `toContain` recebe vários needles, então uma
    // mensagem no 2º argumento vira busca por essa mensagem no HTML (falso negativo).
    $desmarcadas = [];

    foreach ($m as [$tag, $chave]) {
        if (! str_contains($tag, 'checked')) {
            $desmarcadas[] = $chave;
        }
    }

    expect($desmarcadas)->toBe([]);
});

test('nenhuma fonte processual do catalogo fica sem rotulo', function () {
    // `fonte_nome` faz fallback pro SLUG quando falta a entrada, e o modal chegou a exibir
    // `tjrj_eproc_processos` como se fosse nome de tribunal. O guard varre o catálogo inteiro, e
    // não o HTML: a tela só mostra o que está liberado no ambiente, então checar o render deixaria
    // passar exatamente a fonte que ainda não foi ligada — que é quando o buraco aparece.
    $semRotulo = array_values(array_filter(
        (array) config('advocacia.grupos.processual.fontes'),
        fn (string $chave) => config("consultas.fonte_nome.{$chave}") === null,
    ));

    expect($semRotulo)->toBe([]);
});

test('a lista ordena tribunais por sigla e mantem primeiro e segundo graus juntos', function (string $rota) {
    // O catálogo intercala graus de diferentes tribunais. A tela deve agrupar as instâncias
    // mesmo que o nome comercial mude; a ordem é pelo tribunal e grau declarados pela fonte.
    config()->set('advocacia.fontes_publicas_liberadas', [
        'tjsp_esaj_primeiro_grau', 'tjsp_esaj_segundo_grau',
        'tjal_esaj_primeiro_grau', 'tjal_esaj_segundo_grau',
        'tjac_esaj_primeiro_grau', 'tjac_esaj_segundo_grau',
    ]);
    config()->set('consultas.fonte_nome.tjac_esaj_segundo_grau', 'Recurso no TJAC');

    $html = $this->actingAs($this->user)->get($rota)->assertOk()->getContent();

    preg_match_all('/data-fonte-busca="([a-z0-9_]+)"/', $html, $m);

    expect($m[1])->toBe([
        'tjac_esaj_primeiro_grau', 'tjac_esaj_segundo_grau',
        'tjal_esaj_primeiro_grau', 'tjal_esaj_segundo_grau',
        'tjsp_esaj_primeiro_grau', 'tjsp_esaj_segundo_grau',
    ]);
})->with(['/app/processos', '/app/processos/acervo']);

test('o status da busca so responde ao dono do lote', function () {
    $lote = ConsultaLote::create([
        'user_id' => $this->user->id,
        'status' => ConsultaLote::STATUS_CONCLUIDO,
        'total_participantes' => 1,
        'creditos_cobrados' => 1,
        'tab_id' => 'proc-teste',
        'fontes_selecionadas' => ['tjsp_primeiro_grau'],
    ]);

    $this->actingAs($this->user)->getJson('/app/processos/busca/'.$lote->id.'/status')
        ->assertOk()
        ->assertJson(['concluido' => true, 'erro' => false, 'tem_mais_paginas' => false]);

    $outro = User::factory()->create();
    $this->actingAs($outro)->getJson('/app/processos/busca/'.$lote->id.'/status')->assertNotFound();
});

test('o status conta o recorte da consulta e nao o acervo anterior da parte', function () {
    $cliente = Cliente::create([
        'user_id' => $this->user->id, 'documento' => '02558157000162',
        'razao_social' => 'Vivo', 'ativo' => true,
    ]);
    $processo = processoNoAcervo($this->user, '00419136220068260224', ['cliente_id' => $cliente->id]);

    $lote = ConsultaLote::create([
        'user_id' => $this->user->id,
        'status' => ConsultaLote::STATUS_PROCESSANDO,
        'total_participantes' => 1,
        'creditos_cobrados' => 1,
        'tab_id' => 'proc-teste',
        'fontes_selecionadas' => ['tjsp_primeiro_grau'],
    ]);

    $this->actingAs($this->user)
        ->getJson('/app/processos/busca/'.$lote->id.'/status'.'?alvo=cliente:'.$cliente->id)
        ->assertOk()
        ->assertJson(['concluido' => false, 'encontrados' => 0]);

    $processo->update(['ultima_vez_visto_em' => now()]);
    $this->getJson('/app/processos/busca/'.$lote->id.'/status?alvo=cliente:'.$cliente->id)
        ->assertOk()->assertJson(['concluido' => false, 'encontrados' => 1]);
});
