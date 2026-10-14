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
it('renderiza os 4 tiers pagos ativos com preços e assentos aprovados', function () {
    $user = User::factory()->create();
    actingAs($user);

    $html = get('/app/planos')->assertOk()->getContent();

    // Escada 2026-10: `codigo` ficou estável e `nome` virou Gratuito/Essencial/Pro/Escritório/
    // Comercial — `enterprise` (nome "Corporativo") saiu da vitrine (trial, `is_active => false`)
    // e não renderiza mais aqui. Gratuito permanece visível, com consumo avulso sem franquia.
    foreach (['Essencial', 'Profissional', 'Escritório', 'Comercial'] as $nome) {
        expect($html)->toContain('>'.$nome.'</p>');
    }
    expect($html)->not->toContain('>Corporativo</p>')
        ->and($html)->toContain('>Gratuito</p>');

    // Preço no cabeçalho da coluna: "R$&nbsp;" e o número dentro do span que o seletor de ciclo troca.
    expect($html)->toContain('R$&nbsp;');
    foreach (['49', '109', '297', '899'] as $preco) {
        expect($html)->toContain('data-preco-mensal="'.$preco.'"');
    }

    // Escada 2026-10 (task-2 "planos no ar"): a linha `saldo` saiu da matriz — cota por mês
    // substitui saldo em reais nos quatro pagos (`creditos_inclusos` = 0). O grupo `Comercial`
    // virou `O que o plano inclui`, com OAB/certidões à frente das consultas/processos (ordem do
    // vertical advogado, que lidera a copy).
    expect($html)->toContain('Monitoramento por OAB')
        ->and($html)->toContain('Consultas ordinárias por mês (inclui certidões)')
        ->and($html)->toContain('Consultas extraordinárias')
        ->and($html)->toContain('em extras e relatórios');
    foreach (['15/mês', '35/mês', '100/mês', '320/mês'] as $cota) {
        expect($html)->toContain($cota);
    }

    // Assentos: a linha existe e cada tier traz o seu número.
    expect($html)->toContain('Acessos individuais inclusos');
});

it('quem está no Gratuito lê o status no topo e vê o CTA de assinar nos 4 cards pagos com preapproval sincronizado', function () {
    // Task 2b (2026-09-30): sem preapproval_plan sincronizado o botão nasce desabilitado (ver
    // teste abaixo) — este cenário cobre o pós-Task 5, com os 4 pagos já sincronizados.
    \App\Models\SubscriptionPlan::whereIn('codigo', ['essencial', 'profissional', 'escritorio', 'corporativo'])
        ->update(['mp_preapproval_plan_id_mensal' => 'PLAN-MES-X', 'mp_preapproval_plan_id_anual' => 'PLAN-ANO-X']);

    $user = User::factory()->create();
    actingAs($user);

    $html = get('/app/planos')->assertOk()->getContent();

    // copy sedutora 2026-10 (task-8): o Gratuito não é mais card — quem está nele lê a linha de
    // status no topo ("Você está no Gratuito"), não um "Seu plano" ao lado dos pagos.
    expect($html)->toContain('Você está no Gratuito');
    expect($html)->toContain('data-assinar');    // botão real de assinar nos pagos (Fase 4)
    expect($html)->not->toContain('Assinar — em breve'); // placeholder antigo removido
});

it('sem preapproval sincronizado, os 4 pagos mostram "Assinatura em breve" em vez de botão ativo', function () {
    // Task 2b (2026-09-30): os IDs de preapproval dos 4 pagos foram ZERADOS em produção de
    // propósito (eram da escada antiga de preços) — o checkout self-service fica fechado até a
    // Task 5 ressincronizar. `data-assinar` ativo levaria o cliente a um erro no Brick do MP.
    $user = User::factory()->create();
    actingAs($user);

    $html = get('/app/planos')->assertOk()->getContent();

    expect($html)->not->toContain('data-assinar')
        // 4 jurídicos + 3 investigativos (2026-10-14), todos sem preapproval no teste.
        ->and(substr_count($html, 'Assinatura em breve'))->toBe(7)
        ->and($html)->toContain('Fale conosco');
});

it('avisa que o ciclo anual acima do teto do MP é fechado pelo atendimento', function () {
    $user = User::factory()->create();
    actingAs($user);

    // Escada 2026-10: só o anual do `corporativo` (R$ 10.788) passa do teto de cobrança automática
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
    foreach (['Essencial', 'Profissional', 'Escritório', 'Comercial'] as $nome) {
        expect($html)->toContain('>'.$nome.'</p>');
    }
    // Escada 2026-10: cota mensal do Essencial, não mais saldo (`creditos_inclusos` = 0).
    expect($html)->toContain('15/mês');
});

it('expõe uso pago sem teto e a proteção do gratuito', function () {
    $user = User::factory()->create();
    actingAs($user);

    $html = get('/app/planos')->assertOk()->getContent();

    // O que vale para os seis está na faixa "incluído em todos", não repetido em seis colunas.
    // Escada 2026-10: `inclusoEmTodos()` trocou 'Monitoramentos pagos sem teto comercial' por
    // itens da nova vitrine (cálculos ilimitados nos pagos e o gancho "comece sem pagar").
    expect($html)->toContain('Clientes e participantes sem limite de cadastro');
    expect($html)->toContain('Comece sem pagar: o Gratuito cobra só o que você usar');
    // copy sedutora 2026-10 (task-8): "1 CNPJ monitorado, sem cartão" era o sub-rótulo da coluna
    // Gratuito na matriz — some junto com a coluna, que não é mais exibida em /app/planos.
    expect($html)->not->toContain('1 CNPJ monitorado, sem cartão');

    // O que varia é linha da matriz.
    expect($html)->toContain('Acesso adicional');
    expect($html)->toContain('R$ 39/mês');
    expect($html)->toContain('PDF executivo');
    expect($html)->toContain('Com marca d’água');
    expect($html)->toContain('Sem marca d’água');
    expect($html)->not->toContain('Certificado digital A1 em qualquer plano');
});

/**
 * Escada 2026-10 (task-2 "planos no ar"): sucede o teste antigo "mostra o desconto do tier e o
 * clearance em lote liberado em todos". `desconto`, `preco_avulsa` e `preco_varredura` saíram da
 * matriz (spec §5.4 — preço da consulta extra e peso de fonte cara ficam fora do card de anúncio),
 * e nenhum tier da vitrine é mais "ao custo" (`is_ao_custo` sempre `false` em `MatrizPlanos`, o
 * excedente agora é custo + `margem_avulsa`). O que sobra de cobertura real: as cotas novas por
 * tier e o selo "Ao custo" realmente ausente da vitrine.
 */
it('mostra as cotas por tier e nenhum selo de ao custo na vitrine', function () {
    $user = User::factory()->create();
    actingAs($user);

    $html = get('/app/planos')->assertOk()->getContent();

    expect($html)->not->toContain('Desconto no restante das consultas avulsas')
        ->and($html)->not->toContain('Preço por consulta avulsa (fonte)')
        ->and($html)->not->toContain('Preço por verificação de monitoramento')
        ->and($html)->not->toContain('Ao custo')
        ->and($html)->not->toContain('Consultas ao custo');

    // OAB: só aparece junto da palavra OAB (CDC art. 37) — "Ilimitado · N OAB(s)" por tier pago.
    foreach (['Ilimitado · 1 OAB', 'Ilimitado · 3 OABs', 'Ilimitado · 5 OABs', 'Ilimitado · 10 OABs'] as $oab) {
        expect($html)->toContain($oab);
    }
    // Certidões: cota por tier, igual à de consultas/processos já cobertas no teste acima.
    foreach (['15/mês', '35/mês', '100/mês', '320/mês'] as $certidoes) {
        expect($html)->toContain($certidoes);
    }

    // Clearance em lote é de todos desde 2026-08-17: entra na faixa, uma vez, não seis.
    expect(substr_count($html, 'Clearance em lote'))->toBe(1);
});

it('expõe o armazenamento incluído em cada tier', function () {
    $user = User::factory()->create();
    actingAs($user);

    $html = get('/app/planos')->assertOk()->getContent();

    expect($html)->toContain('Armazenamento de arquivos');
    // Escada 2026-10: `armazenamento_mb` da tabela de Valores — 1 TB saiu da vitrine com o
    // `enterprise` (agora fora dela, plano do trial). copy sedutora 2026-10 (task-8): 250 MB era
    // a cota do Gratuito, que não é mais coluna da matriz em /app/planos.
    foreach (['5 GB', '15 GB', '50 GB', '200 GB'] as $quota) {
        expect($html)->toContain($quota);
    }
    expect($html)->not->toContain('250 MB');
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
        // escada 2026-10 (commit c320449a): a vitrine pública renomeia só o grupo "Equipe" para
        // "Usuários" (a palavra que os cards já usam) — o painel autenticado continua com o nome
        // original da matriz. Não é divergência de dado, é rótulo de apresentação por tela, do
        // mesmo jeito que o restante desta classe já documenta (ex. "Ilimitado" por contexto).
        expect($publica)->toContain($grupo === 'Equipe' ? 'Usuários' : $grupo);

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

it('explicita integração por API a partir do Pro no cabeçalho da seção', function () {
    $html = get('/precos')->assertOk()->getContent();

    // escada 2026-10 (commit c320449a redesenhou /precos por completo): a frase estática do
    // cabeçalho da seção 01 diz "Integração por API a partir do Profissional." `api_tokens` segue fora do
    // Essencial (só Pro/Escritório/Comercial) — a matriz comparativa cobre isso linha a linha.
    // copy sedutora 2026-10 (task-8): o bullet "Integração por API, com tokens e webhook" SAIU dos
    // cards — a lista de benefícios do cartão ficou só com a ordem fixa do brief (OAB, intimações,
    // certidões, consultas, processos de terceiros, cálculos, usuários [+ reuniões/sob demanda no
    // Comercial]); armazenamento e API continuam só na matriz comparativa completa.
    expect($html)->toContain('Integração por API a partir do Profissional.')
        ->and($html)->not->toContain('Integração por API, com tokens e webhook');
});

it('deriva os valores da matriz das capabilities do plano', function () {
    $colunas = MatrizPlanos::colunas(\App\Models\SubscriptionPlan::allActive());

    // Escada 2026-10: `enterprise` saiu da vitrine (`is_active => false`, plano do trial) —
    // `allActive()` não o devolve mais, então a matriz da vitrine tem 5 colunas, não 6.
    expect($colunas)->toHaveKeys(['free', 'essencial', 'profissional', 'escritorio', 'corporativo'])
        ->and($colunas)->not->toHaveKey('enterprise');

    // Free: 1 OAB só de alertas desde 2026-10-08 (era zerada); sem reunião vira `false` — a célula
    // desenha travessão, não "0". `saldo`/`desconto`/`preco_avulsa`/`preco_varredura` saíram da matriz
    // (escada 2026-10, task-2 "planos no ar" — spec §5.4) e não existem mais em `valores`.
    expect($colunas['free']['valores']['oabs'])->toBe('Só alertas · 1 OAB')
        ->and($colunas['free']['valores']['reunioes'])->toBeFalse()
        ->and($colunas['free']['valores']['calculos'])->toBe('2 por mês')
        ->and($colunas['free']['valores']['api_tokens'])->toBeFalse()
        ->and($colunas['free']['valores']['frequencia'])->toBe('A cada 30 dias')
        ->and($colunas['free']['valores']['retencao'])->toBe('6 meses')
        ->and($colunas['free']['valores']['pdf_executivo'])->toBe('Com marca d’água');

    // Nenhum tier da vitrine é "ao custo" na escada 2026-10 — o excedente de cota é custo +
    // `margem_avulsa` (fixo ou percentual), não mais um selo. `is_ao_custo` é sempre `false`.
    expect($colunas['free']['is_ao_custo'])->toBeFalse()
        ->and($colunas['escritorio']['is_ao_custo'])->toBeFalse()
        ->and($colunas['corporativo']['is_ao_custo'])->toBeFalse();

    // OAB e cálculo ilimitados nos pagos — valores batem com a tabela de capabilities do §2.
    expect($colunas['essencial']['valores']['oabs'])->toBe('Ilimitado · 1 OAB')
        ->and($colunas['escritorio']['valores']['oabs'])->toBe('Ilimitado · 5 OABs')
        ->and($colunas['escritorio']['valores']['calculos'])->toBe('Ilimitados');

    // Retenção nula é SEM PRAZO, não ausente — o `??` errado aqui viraria "0 meses" na tela.
    // "Ilimitada" saiu por causa do CDC art. 37: "ilimitado" só junto de OAB nesta vitrine.
    expect($colunas['profissional']['valores']['retencao'])->toBe('Sem prazo')
        ->and($colunas['profissional']['valores']['frequencia'])->toBe('Diária')
        ->and($colunas['profissional']['valores']['bi'])->toBe('Completo');

    // Escada 2026-10: `api_tokens` saiu do Essencial — token, webhook e endpoints /v1 agora exigem
    // assinatura ativa a partir do Pro.
    expect($colunas['essencial']['valores']['api_tokens'])->toBeFalse()
        ->and($colunas['profissional']['valores']['api_tokens'])->toBeTrue()
        ->and($colunas['escritorio']['valores']['api_tokens'])->toBeTrue()
        ->and($colunas['corporativo']['valores']['api_tokens'])->toBeTrue();

    // Cotas mensais (escada 2026-10 §3) substituem o saldo incluso nos quatro pagos.
    expect($colunas['essencial']['valores']['franquia_consultas'])->toBe('10/mês')
        ->and($colunas['profissional']['valores']['franquia_consultas'])->toBe('20/mês')
        ->and($colunas['escritorio']['valores']['franquia_processos'])->toBe('60')
        ->and($colunas['corporativo']['valores']['franquia_processos'])->toBe('150');

    // Só a página pública passa `null` como plano atual: visitante não tem assinatura.
    expect($colunas['profissional']['is_atual'])->toBeFalse()
        ->and($colunas['profissional']['is_recomendado'])->toBeTrue()
        ->and($colunas['escritorio']['is_melhor_custo'])->toBeTrue();

    // Anual acima do teto do Mercado Pago não passa no cartão: só o `corporativo` agora — os três
    // tiers de baixo baixaram de preço e o `enterprise` (que também passava do teto) saiu da vitrine.
    expect(collect($colunas)->where('acima_teto', true)->keys()->all())
        ->toBe(['corporativo']);
});

/**
 * Escada 2026-10 (task-2 "planos no ar"): confere a tela de ponta a ponta para um assinante do
 * Gratuito. O grupo que guarda os assentos (`Acessos individuais inclusos`/`Acesso adicional`)
 * permanece rotulado `Equipe` — a página inteira (não só a matriz) já contém a palavra "Equipe"
 * de propósito, via o item "Equipe e acessos" do catálogo do Ctrl+K embutido no layout
 * (`resources/views/autenticado/layouts/app.blade.php`, `window.paletteRegistry`), que nada tem a
 * ver com o nome antigo do tier `escritorio`. A checagem que faz sentido aqui não é "nunca contém
 * Equipe" — é "não renderiza mais `escritorio` com o rótulo antigo", igual ao padrão já usado no
 * teste `>Corporativo</p>` acima para `enterprise`.
 */
it('autenticado no Gratuito: /app/planos mostra a nova matriz e nenhum plano chamado "Equipe"', function () {
    $html = actingAs(usuarioNoPlano('free'))
        ->get('/app/planos')
        ->assertOk()
        ->getContent();

    expect($html)
        ->toContain('Monitoramento por OAB')
        ->toContain('R$ 109')
        ->not->toContain('>Equipe</p>');
});

/**
 * Planos simples 2026-10: a tela vira 4 cards pagos (rótulo de público estilo Notion + até 5
 * linhas lidas de `MatrizPlanos::colunas()`) e a matriz completa fica recolhida atrás de "Comparar
 * todos os recursos" — continua no HTML inteira, porque é ela que os testes de matriz acima cobrem.
 * copy sedutora 2026-10 (task-8): o Gratuito saiu do cartão (segue existindo no sistema; quem está
 * nele lê a linha de status "Você está no Gratuito", não um card "Para experimentar").
 */
it('planos simples: 4 cards pagos com público, "Mais escolhido" no Pro e a matriz completa recolhida', function () {
    $html = actingAs(usuarioNoPlano('free'))->get('/app/planos')->assertOk()->getContent();

    foreach (['Para o advogado autônomo', 'Para o escritório pequeno',
        'Para escritórios em crescimento', 'Para operações grandes'] as $publico) {
        expect(substr_count($html, '>'.$publico.'<'))->toBe(1);
    }
    expect($html)->not->toContain('>Para experimentar<');

    expect(substr_count($html, 'Mais escolhido'))->toBe(1)
        ->and($html)->toMatch('/data-plano-card="profissional"[^>]*data-destaque/s');

    // Linhas do card derivadas das capabilities (nunca número à mão). copy sedutora 2026-10
    // (task-8): a frase canônica "Monitoramento de processos ilimitado pela sua OAB", sempre junto
    // da OAB.
    expect($html)->toContain('Monitoramento de processos ilimitado pela sua OAB · 3 OABs')
        ->toContain('Monitoramento de processos ilimitado pela sua OAB · 1 OAB<')
        ->toContain('20 certidões e 20 consultas por mês incluídas')
        ->toContain('+ 10 pesquisas de protesto e dívida ativa por mês')
        ->toContain('Passou da cota? 20% de desconto nas consultas')
        ->toContain('25 processos de terceiros')
        ->toContain('3 usuários')
        ->toContain('Usuários ilimitados')
        ->toContain('Reuniões ilimitadas com o nosso time')
        ->toContain('R$ 3,63 por dia');

    expect($html)->toContain('Todos os planos incluem: cálculos judiciais ilimitados, clearance em lote, PDF executivo e dossiê de CNPJ.');

    // Matriz completa presente, porém recolhida.
    expect($html)->toMatch('/data-planos-comparar-toggle[^>]*aria-expanded="false"/s')
        ->and($html)->toMatch('/id="planos-comparativo"[^>]*hidden/s')
        ->and($html)->toContain('Comparar todos os recursos');

    // Removido do topo.
    expect($html)->not->toContain('data-planos-chips')
        ->and($html)->toContain('Você está no Gratuito');
});
