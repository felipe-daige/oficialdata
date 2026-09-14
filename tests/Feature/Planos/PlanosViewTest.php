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
it('renderiza os 6 tiers ativos com preços, saldo e assentos aprovados', function () {
    $user = User::factory()->create();
    actingAs($user);

    $html = get('/app/planos')->assertOk()->getContent();

    // Nomes dos tiers — rebatizados em 2026-08-18 (o `codigo` ficou: `escritorio` exibe
    // Equipe, `corporativo` exibe Escritório, `enterprise` exibe Corporativo).
    foreach (['Gratuito', 'Essencial', 'Pro', 'Equipe', 'Escritório', 'Corporativo'] as $nome) {
        expect($html)->toContain('>'.$nome.'</p>');
    }

    // Preço no cabeçalho da coluna: "R$&nbsp;" e o número dentro do span que o seletor de ciclo troca.
    expect($html)->toContain('R$&nbsp;');
    foreach (['99', '299', '799', '1.200', '3.000'] as $preco) {
        expect($html)->toContain('data-preco-mensal="'.$preco.'"');
    }

    // Saldo incluso: rótulo uma vez, valores nas células.
    expect($html)->toContain('Saldo incluso por mês');
    // Escada de saldo de 2026-09-14 (D17): desceu em toda a escada.
    foreach ([20, 50, 100, 200, 400] as $saldo) {
        expect($html)->toContain(\App\Support\Dinheiro::brl($saldo));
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

    // Os três anuais de cima — R$ 7.990, R$ 12.000 e R$ 30.000 (codigos `escritorio`,
    // `corporativo` e `enterprise`) — passam do teto de cobrança automática do Mercado Pago
    // (R$ 4.000): o cartão recusaria no fim do fluxo.
    $html = get('/app/planos')->assertOk()->getContent();

    expect(substr_count($html, 'Anual pelo'))->toBe(3)
        // O caminho é o WhatsApp do atendimento — canal COMERCIAL, com o plano já escrito na
        // mensagem. Fechar assinatura não é suporte técnico.
        //
        // Casa a MENSAGEM, não só o número: o mesmo canal comercial aparece uma 4ª vez na página,
        // no modal do tour guiado que vive no layout autenticado.
        ->and(substr_count($html, config('support.comercial_whatsapp_url').'?text='.rawurlencode('Olá! Quero assinar o plano ')))->toBe(3);
});

it('renderiza os tiers mesmo se a tabela estiver vazia (fallback resiliente)', function () {
    \App\Models\SubscriptionPlan::query()->delete(); // simula seed ausente em prod

    $user = User::factory()->create();
    actingAs($user);

    $html = get('/app/planos')->assertOk()->getContent();

    foreach (['Essencial', 'Pro', 'Equipe', 'Escritório', 'Corporativo'] as $nome) {
        expect($html)->toContain('>'.$nome.'</p>');
    }
    // Saldo do Essencial na escada de 2026-09-14 (D17).
    expect($html)->toContain(\App\Support\Dinheiro::brl(20));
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
    foreach (['R$ 1,00', 'R$ 0,80', 'R$ 0,60'] as $preco) {
        expect(substr_count($html, $preco))->toBeGreaterThanOrEqual(2); // aparece nas 2 linhas novas
    }

    // O Corporativo saiu das DUAS linhas: desde 2026-09-02 ele paga AO CUSTO, e as duas células
    // dizem a faixa do repasse em vez de um preço fixo que a fatura não pratica. R$ 0,40 sumiu da
    // matriz junto — era o número dele nas duas.
    expect($html)->toContain('Ao custo')
        ->and(substr_count($html, 'Ao custo'))->toBeGreaterThanOrEqual(2);

    // Clearance em lote é de todos desde 2026-08-17: entra na faixa, uma vez, não seis.
    expect(substr_count($html, 'Clearance em lote'))->toBe(1);
});

it('expõe o armazenamento incluído em cada tier', function () {
    $user = User::factory()->create();
    actingAs($user);

    $html = get('/app/planos')->assertOk()->getContent();

    expect($html)->toContain('Armazenamento de arquivos');
    // Cascata de 2026-09-14 (D2, D9): cada tier herdou o armazenamento do de cima, e o topo foi a 1 TB.
    foreach (['250 MB', '20 GB', '60 GB', '150 GB', '500 GB', '1 TB'] as $quota) {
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

it('explicita tokens e integração por API nos cinco cards pagos', function () {
    $html = get('/precos')->assertOk()->getContent();

    expect($html)->toContain('Tokens, webhook e integração por API estão disponíveis do Essencial em diante.')
        // O comparativo cobre também o Gratuito com travessão; nos cards, o bullet positivo só
        // aparece nos cinco tiers cuja capability `api_tokens` está ligada.
        ->and(substr_count($html, '<span>Tokens, webhook e integração por API</span>'))->toBe(5);
});

it('deriva os valores da matriz das capabilities do plano', function () {
    $colunas = MatrizPlanos::colunas(\App\Models\SubscriptionPlan::allActive());

    expect($colunas)->toHaveKeys(['free', 'essencial', 'profissional', 'escritorio', 'corporativo', 'enterprise']);

    // Free: sem saldo e sem desconto viram `false` — a célula desenha travessão, não "0".
    expect($colunas['free']['valores']['saldo'])->toBeFalse()
        ->and($colunas['free']['valores']['desconto'])->toBeFalse()
        ->and($colunas['free']['valores']['api_tokens'])->toBeFalse()
        ->and($colunas['free']['valores']['frequencia'])->toBe('A cada 30 dias')
        ->and($colunas['free']['valores']['retencao'])->toBe('6 meses')
        ->and($colunas['free']['valores']['pdf_executivo'])->toBe('Com marca d’água');

    // Preço FIXO por plano (2026-08-22): substitui desconto_pct nestas 2 categorias, nunca `false`.
    expect($colunas['free']['valores']['preco_avulsa'])->toBe('R$ 1,00')
        ->and($colunas['free']['valores']['preco_varredura'])->toBe('R$ 1,00')
        ->and($colunas['escritorio']['valores']['preco_avulsa'])->toBe('R$ 0,80')
        ->and($colunas['corporativo']['valores']['preco_varredura'])->toBe('R$ 0,60')
        // O topo não tem UM preço: as duas linhas dele viraram a faixa do repasse medido.
        ->and($colunas['enterprise']['valores']['preco_avulsa'])->toStartWith('Ao custo')
        ->and($colunas['enterprise']['valores']['preco_varredura'])->toStartWith('Ao custo');

    // Retenção nula é ILIMITADA, não ausente — o `??` errado aqui viraria "0 meses" na tela.
    expect($colunas['profissional']['valores']['retencao'])->toBe('Ilimitada')
        ->and($colunas['profissional']['valores']['frequencia'])->toBe('Diária')
        ->and($colunas['profissional']['valores']['bi'])->toBe('Completo');

    // Token, webhook e endpoints /v1 exigem assinatura ativa a partir do Essencial.
    expect($colunas['essencial']['valores']['api_tokens'])->toBeTrue()
        ->and($colunas['profissional']['valores']['api_tokens'])->toBeTrue()
        ->and($colunas['escritorio']['valores']['api_tokens'])->toBeTrue()
        ->and($colunas['corporativo']['valores']['api_tokens'])->toBeTrue()
        ->and($colunas['enterprise']['valores']['api_tokens'])->toBeTrue();

    // Só a página pública passa `null` como plano atual: visitante não tem assinatura.
    expect($colunas['profissional']['is_atual'])->toBeFalse()
        ->and($colunas['profissional']['is_recomendado'])->toBeTrue()
        ->and($colunas['escritorio']['is_melhor_custo'])->toBeTrue();

    // Anual acima do teto do Mercado Pago não passa no cartão: os três tiers de cima.
    expect(collect($colunas)->where('acima_teto', true)->keys()->all())
        ->toBe(['escritorio', 'corporativo', 'enterprise']);
});
