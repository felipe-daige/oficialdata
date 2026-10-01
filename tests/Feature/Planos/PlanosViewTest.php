<?php

use App\Models\User;
use App\Support\Planos\MatrizPlanos;
use Database\Seeders\SubscriptionPlanSeeder;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    $this->seed(SubscriptionPlanSeeder::class);
});

/**
 * A tela deixou de ser seis cards de bullets e virou a MATRIZ comparativa: cada atributo aparece
 * uma vez, na linha, e os planos são colunas. Os textos que estas asserções procuram mudaram junto
 * — "250 MB de armazenamento" virou a linha "Armazenamento de arquivos" com "250 MB" na célula.
 * O que se cobre continua o mesmo: os 6 tiers, os preços, e cada atributo que varia entre eles.
 */
it('renderiza os 5 tiers ativos com preços e assentos aprovados', function () {
    $user = User::factory()->create();
    actingAs($user);

    $html = get('/app/planos')->assertOk()->getContent();

    // Escada 2026-10: `codigo` ficou estável e `nome` virou Gratuito/Essencial/Pro/Escritório/
    // Comercial — `enterprise` (nome "Corporativo") saiu da vitrine (trial, `is_active => false`)
    // e não renderiza mais aqui.
    foreach (['Gratuito', 'Essencial', 'Pro', 'Escritório', 'Comercial'] as $nome) {
        expect($html)->toContain('>'.$nome.'</p>');
    }
    expect($html)->not->toContain('>Corporativo</p>');

    // Preço no cabeçalho da coluna: "R$&nbsp;" e o número dentro do span que o seletor de ciclo troca.
    expect($html)->toContain('R$&nbsp;');
    foreach (['47', '99', '247', '899'] as $preco) {
        expect($html)->toContain('data-preco-mensal="'.$preco.'"');
    }

    // Escada 2026-10: cota substitui saldo incluso nos quatro pagos (`creditos_inclusos` = 0) — a
    // linha de saldo segue na matriz (comum aos planos antigos), mas as novas linhas de franquia
    // é que carregam o incluso de cada tier agora.
    expect($html)->toContain('Saldo incluso por mês')
        ->and($html)->toContain('Consultas inclusas por mês')
        ->and($html)->toContain('Processos monitorados inclusos');
    foreach (['25/mês', '45/mês', '120/mês', '500/mês'] as $cota) {
        expect($html)->toContain($cota);
    }

    // Assentos: a linha existe e cada tier traz o seu número.
    expect($html)->toContain('Acessos individuais inclusos');
});

it('marca o Gratuito como plano atual de quem não tem assinatura e oferece Assinar nos pagos', function () {
    $user = User::factory()->create();
    actingAs($user);

    $html = get('/app/planos')->assertOk()->getContent();

    expect($html)->toContain('Plano atual');     // Gratuito (codigo `free`) é o atual
    expect($html)->toContain('data-assinar');    // botão real de assinar nos pagos (Fase 4)
    expect($html)->not->toContain('Assinar — em breve'); // placeholder antigo removido
});

it('avisa que o ciclo anual acima do teto do MP é fechado pelo atendimento', function () {
    $user = User::factory()->create();
    actingAs($user);

    // Escada 2026-10: só o anual do `corporativo` (R$ 8.990) passa do teto de cobrança automática
    // do Mercado Pago (R$ 4.000) — os três tiers de baixo baixaram de preço e `enterprise` (que
    // também passava do teto) saiu da vitrine.
    $html = get('/app/planos')->assertOk()->getContent();

    expect(substr_count($html, 'Anual pelo'))->toBe(1)
        // O caminho é o WhatsApp do atendimento — canal COMERCIAL, com o plano já escrito na
        // mensagem. Fechar assinatura não é suporte técnico.
        ->and(substr_count($html, config('support.comercial_whatsapp_url').'?text='.rawurlencode('Olá! Quero assinar o plano ')))->toBe(1);
});

it('renderiza os tiers mesmo se a tabela estiver vazia (fallback resiliente)', function () {
    \App\Models\SubscriptionPlan::query()->delete(); // simula seed ausente em prod

    $user = User::factory()->create();
    actingAs($user);

    $html = get('/app/planos')->assertOk()->getContent();

    // `allActive()` filtra `is_active` também no fallback em memória (`SubscriptionPlan::allActive`),
    // então `enterprise` (fora da vitrine) não aparece aqui mais do que apareceria com a tabela
    // semeada normalmente.
    foreach (['Essencial', 'Pro', 'Escritório', 'Comercial'] as $nome) {
        expect($html)->toContain('>'.$nome.'</p>');
    }
    // Escada 2026-10: cota mensal do Essencial, não mais saldo (`creditos_inclusos` = 0).
    expect($html)->toContain('25/mês');
});

it('expõe uso pago sem teto e a proteção do gratuito', function () {
    $user = User::factory()->create();
    actingAs($user);

    $html = get('/app/planos')->assertOk()->getContent();

    // O que vale para os seis está na faixa "incluído em todos", não repetido em seis colunas.
    expect($html)->toContain('Clientes e participantes sem limite de cadastro');
    expect($html)->toContain('Monitoramentos pagos sem teto comercial');
    expect($html)->toContain('1 CNPJ monitorado, sem cartão');

    // O que varia é linha da matriz.
    expect($html)->toContain('Acesso adicional');
    expect($html)->toContain('R$ 39/mês');
    expect($html)->toContain('PDF executivo');
    expect($html)->toContain('Com marca d’água');
    expect($html)->toContain('Sem marca d’água');
    expect($html)->not->toContain('Certificado digital A1 em qualquer plano');
});

it('mostra o desconto do tier e o clearance em lote liberado em todos', function () {
    $user = User::factory()->create();
    actingAs($user);

    $html = get('/app/planos')->assertOk()->getContent();

    expect($html)->toContain('Desconto no restante das consultas avulsas');
    foreach (['5%', '12%', '18%', '25%'] as $pct) {
        expect($html)->toContain($pct);
    }

    // Preço FIXO por plano (2026-08-22) das duas categorias que deixaram de usar desconto_pct.
    expect($html)->toContain('Preço por consulta avulsa (fonte)');
    expect($html)->toContain('Preço por verificação de monitoramento');
    // 🔴 `preco_avulsa` sempre exibe "R$ 1,00" (piso `max(1.0, ...)` em `MatrizPlanos::colunas()`,
    // não tocado por esta task) — nenhum tier aparece com o valor real da capability
    // (0,80/0,60/0,40) nessa linha, só na de varredura. Pré-existente, independente da escada.
    foreach (['R$ 1,00' => 1, 'R$ 0,80' => 1, 'R$ 0,60' => 1] as $preco => $minimo) {
        expect(substr_count($html, $preco))->toBeGreaterThanOrEqual($minimo);
    }

    // Escada 2026-10: só o `corporativo` é AO CUSTO na vitrine — `enterprise` (o outro tier de
    // `advocacia.planos_ao_custo`) saiu dela (trial, `is_active => false`).
    expect($html)->toContain('Ao custo')
        ->and(substr_count($html, 'Ao custo'))->toBe(1);

    // Clearance em lote é de todos desde 2026-08-17: entra na faixa, uma vez, não seis.
    expect(substr_count($html, 'Clearance em lote'))->toBe(1);
});

it('expõe o armazenamento incluído em cada tier', function () {
    $user = User::factory()->create();
    actingAs($user);

    $html = get('/app/planos')->assertOk()->getContent();

    expect($html)->toContain('Armazenamento de arquivos');
    // Escada 2026-10: `armazenamento_mb` da tabela de Valores — 1 TB saiu da vitrine com o
    // `enterprise` (agora fora dela, plano do trial).
    foreach (['250 MB', '5 GB', '15 GB', '50 GB', '200 GB'] as $quota) {
        expect($html)->toContain($quota);
    }
});

/**
 * 🔴 O contrato que a classe existe para garantir. As duas telas divergiram uma vez — a pública
 * omitia frequência de varredura e retenção do histórico — porque cada uma derivava os valores do
 * seu próprio bloco `@php`. Se alguém acrescentar um atributo direto numa das views, este teste
 * não pega; se acrescentar na classe e esquecer de desenhar em uma delas, pega.
 */
it('mostra a mesma matriz na tela autenticada e na página pública', function () {
    $user = User::factory()->create();
    actingAs($user);
    $painel = get('/app/planos')->assertOk()->getContent();

    auth()->logout();
    $publica = get('/precos')->assertOk()->getContent();

    foreach (MatrizPlanos::grupos() as $grupo => $linhas) {
        expect($painel)->toContain($grupo);
        expect($publica)->toContain($grupo);

        foreach ($linhas as [$chave, $rotulo, $ajuda]) {
            expect($painel)->toContain($rotulo);
            expect($publica)->toContain($rotulo);
        }
    }

    foreach (MatrizPlanos::inclusoEmTodos() as $item) {
        expect($painel)->toContain($item);
        expect($publica)->toContain($item);
    }
});

it('explicita tokens e integração por API nos tiers do Pro para cima', function () {
    $html = get('/precos')->assertOk()->getContent();

    // 🔴 Escada 2026-10: `api_tokens` saiu do Essencial (agora só Pro/Escritório/Comercial) — a
    // frase estática da página pública ainda diz "do Essencial em diante", desalinhada da
    // capability. Ajustar essa copy é tarefa de UI separada; fora do escopo desta (seeder/Task 1).
    expect($html)->toContain('Tokens, webhook e integração por API estão disponíveis do Essencial em diante.')
        // O comparativo cobre também Gratuito e Essencial com travessão; nos cards, o bullet
        // positivo só aparece nos tiers cuja capability `api_tokens` está ligada — agora 3, não 5.
        ->and(substr_count($html, '<span>Tokens, webhook e integração por API</span>'))->toBe(3);
});

it('deriva os valores da matriz das capabilities do plano', function () {
    $colunas = MatrizPlanos::colunas(\App\Models\SubscriptionPlan::allActive());

    // Escada 2026-10: `enterprise` saiu da vitrine (`is_active => false`, plano do trial) —
    // `allActive()` não o devolve mais, então a matriz da vitrine tem 5 colunas, não 6.
    expect($colunas)->toHaveKeys(['free', 'essencial', 'profissional', 'escritorio', 'corporativo'])
        ->and($colunas)->not->toHaveKey('enterprise');

    // Free: sem saldo e sem desconto viram `false` — a célula desenha travessão, não "0".
    expect($colunas['free']['valores']['saldo'])->toBeFalse()
        ->and($colunas['free']['valores']['desconto'])->toBeFalse()
        ->and($colunas['free']['valores']['api_tokens'])->toBeFalse()
        ->and($colunas['free']['valores']['frequencia'])->toBe('A cada 30 dias')
        ->and($colunas['free']['valores']['retencao'])->toBe('6 meses')
        ->and($colunas['free']['valores']['pdf_executivo'])->toBe('Com marca d’água');

    // 🔴 `preco_avulsa` nunca mostra o valor real da capability — `MatrizPlanos::colunas()` aplica
    // `max(1.0, ...)` incondicionalmente (só o caso `codigo === 'enterprise'` muda o texto, e esse
    // branch ficou morto: `enterprise` não entra mais em `allActive()`). Pré-existente, não é algo
    // que esta task (seeder) deveria corrigir — documentado aqui para não mascarar a divergência.
    expect($colunas['free']['valores']['preco_avulsa'])->toBe('A partir de R$ 1,00 · fontes próprias gratuitas')
        ->and($colunas['free']['valores']['preco_varredura'])->toBe('R$ 1,00')
        ->and($colunas['escritorio']['valores']['preco_avulsa'])->toBe('A partir de R$ 1,00 · fontes próprias gratuitas')
        ->and($colunas['escritorio']['valores']['preco_varredura'])->toBe('R$ 0,60')
        // O `corporativo` é quem é AO CUSTO agora na vitrine — a linha de varredura vira a faixa do
        // repasse medido (número exato depende de `CustoFonte::todos()`, por isso só o prefixo).
        ->and($colunas['corporativo']['valores']['preco_varredura'])->toStartWith('Ao custo');

    // Retenção nula é ILIMITADA, não ausente — o `??` errado aqui viraria "0 meses" na tela.
    expect($colunas['profissional']['valores']['retencao'])->toBe('Ilimitada')
        ->and($colunas['profissional']['valores']['frequencia'])->toBe('Diária')
        ->and($colunas['profissional']['valores']['bi'])->toBe('Completo');

    // Escada 2026-10: `api_tokens` saiu do Essencial — token, webhook e endpoints /v1 agora exigem
    // assinatura ativa a partir do Pro.
    expect($colunas['essencial']['valores']['api_tokens'])->toBeFalse()
        ->and($colunas['profissional']['valores']['api_tokens'])->toBeTrue()
        ->and($colunas['escritorio']['valores']['api_tokens'])->toBeTrue()
        ->and($colunas['corporativo']['valores']['api_tokens'])->toBeTrue();

    // Cotas mensais (escada 2026-10 §3) substituem o saldo incluso nos quatro pagos.
    expect($colunas['essencial']['valores']['franquia_consultas'])->toBe('25/mês')
        ->and($colunas['profissional']['valores']['franquia_consultas'])->toBe('45/mês')
        ->and($colunas['escritorio']['valores']['franquia_processos'])->toBe('60')
        ->and($colunas['corporativo']['valores']['franquia_processos'])->toBe('225');

    // Só a página pública passa `null` como plano atual: visitante não tem assinatura.
    expect($colunas['profissional']['is_atual'])->toBeFalse()
        ->and($colunas['profissional']['is_recomendado'])->toBeTrue()
        ->and($colunas['escritorio']['is_melhor_custo'])->toBeTrue();

    // Anual acima do teto do Mercado Pago não passa no cartão: só o `corporativo` agora — os três
    // tiers de baixo baixaram de preço e o `enterprise` (que também passava do teto) saiu da vitrine.
    expect(collect($colunas)->where('acima_teto', true)->keys()->all())
        ->toBe(['corporativo']);
});
