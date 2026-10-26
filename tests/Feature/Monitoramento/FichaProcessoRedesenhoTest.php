<?php

use App\Models\Processo;
use App\Models\ProcessoMovimentacao;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

/**
 * Ficha do processo redesenhada em 2026-10-25: cabeçalho único (partes, resumo, selos), faixa de
 * prazo, trilha leve com teor aberto na linha e lateral em blocos.
 *
 * Spec: docs/produtos/monitoramento-processos/README.md (seção "Ficha redesenhada").
 */
beforeEach(function () {
    Http::preventStrayRequests();
    $this->user = User::factory()->create();
});

function fichaProcesso(User $user, array $attrs = []): Processo
{
    $numero = $attrs['numero_cnj'] ?? '00419136220068260224';

    return Processo::create(array_merge([
        'user_id' => $user->id,
        'numero_cnj' => $numero,
        'numero_formatado' => Processo::formatarNumero($numero),
        'tribunal' => Processo::tribunalDoNumero($numero),
        'primeira_vez_em' => now(),
        'monitorado' => false,
    ], $attrs));
}

function fichaMovimentacao(Processo $p, string $texto, string $data = '2026-07-31', array $attrs = []): ProcessoMovimentacao
{
    return ProcessoMovimentacao::create(array_merge([
        'processo_id' => $p->id,
        'data' => $data,
        'texto' => $texto,
        'hash' => ProcessoMovimentacao::hashDe($data, $texto.$p->id),
        'tier' => ProcessoMovimentacao::TIER_RELEVANTE,
        'detectada_em' => now(),
    ], $attrs));
}

test('o cabecalho traz os polos principais e o resumo do ultimo ato', function () {
    $processo = fichaProcesso($this->user, [
        'polos' => [
            'ativo' => 'Empresa Aurora - CNPJ: 02.1**.***/****-** (REQUERENTE), Ana Pereira - OAB MG12345 - CPF: 111.***.***-** (ADVOGADO)',
            'passivo' => 'Empresa Horizonte - CNPJ: 23.3**.***/****-** (REQUERIDO(A))',
        ],
    ]);
    fichaMovimentacao($processo, 'Conclusos para decisão', '2026-07-31');

    $html = $this->actingAs($this->user)->get("/app/processos/{$processo->id}")->assertOk()->getContent();

    // Os dois polos no cabeçalho, ANTES da trilha — antes só existiam numa sanfona da lateral.
    $cabecalho = substr($html, strpos($html, 'data-processo-partes'), 2500);
    expect($cabecalho)->toContain('Empresa Aurora')->toContain('Empresa Horizonte')
        ->and(strpos($html, 'data-processo-partes'))->toBeLessThan(strpos($html, 'id="linha-do-tempo"'));

    // Último ato: data no rótulo, texto do tribunal embaixo — antes as duas datas vinham grudadas.
    $andamento = substr($html, strpos($html, 'data-processo-ultimo-ato'), 900);
    expect($andamento)->toContain('Último andamento')->toContain('31/07/2026')->toContain('Conclusos para decisão')
        ->and($html)->not->toContain('Resumo montado com os dados publicados pelo tribunal.');
});

test('cabecalho escreve papel, nomes, advogados e onde tramita sem caixa alta nem repeticao', function () {
    $processo = fichaProcesso($this->user, [
        'numero_cnj' => '10006982220268130460',
        'classe' => 'EMBARGOS À EXECUÇÃO FISCAL',
        'assunto' => 'ICMS/ Imposto sobre Circulação de Mercadorias, Impostos, DIREITO TRIBUTÁRIO',
        'foro' => 'Ouro Fino',
        'vara' => 'Juízo da 1ª Vara Cível, Criminal e de Execuções Penais da Comarca de Ouro Fino',
        'juiz' => 'CESAR AUGUSTO DA CUNHA PINOTTI',
        'polos' => [
            'embargado' => 'ESTADO DE MINAS GERAIS Advogado: FABIO MURILO NAZAR AGE10606119',
            'embargante' => 'ANTONIO PORFIRIO DE FREITAS FILHO Advogado: GABRIEL MAGALHÃES BORGES PRATA SP229234'
                .' | TRANSLEG TRANSPORTES EXPRESSO LTDA Advogado: GABRIEL MAGALHÃES BORGES PRATA SP229234',
        ],
    ]);

    $html = $this->actingAs($this->user)->get("/app/processos/{$processo->id}")->assertOk()->getContent();
    $cabecalho = substr($html, strpos($html, 'aria-label="Cabeçalho do processo"'), 9000);

    expect($cabecalho)
        ->toContain('Embargos à Execução Fiscal')
        ->toContain('Direito Tributário › ICMS')
        ->toContain('Embargante')->toContain('Antonio Porfirio de Freitas Filho')->toContain('+ 1 outro')
        ->toContain('Embargado')->toContain('Estado de Minas Gerais')
        // O mesmo advogado nas duas partes do lado aparece uma vez, com a OAB separada.
        ->toContain('Gabriel Magalhães Borges Prata')->toContain('OAB/SP 229.234')
        ->toContain('Fabio Murilo Nazar')
        ->toContain('Ouro Fino · 1ª Vara Cível, Criminal e de Execuções Penais')
        ->toContain('Cesar Augusto da Cunha Pinotti')
        ->not->toContain('Comarca / foro:')
        ->not->toContain('ANTONIO PORFIRIO');

    expect(substr_count($cabecalho, 'Gabriel Magalhães Borges Prata'))->toBe(1);
});

test('no celular as acoes vao para a barra do rodape e o estado sobe para a linha do tribunal', function () {
    $processo = fichaProcesso($this->user, [
        'monitorado' => true,
        'ultima_verificacao_em' => '2026-10-26 07:01:00',
        'proxima_varredura_em' => '2026-10-28 07:00:00',
    ]);

    $html = $this->actingAs($this->user)->get("/app/processos/{$processo->id}")->assertOk()->getContent();

    // A mesma caixa de ações vira barra fixa no celular (CSS); o selo de estado tem uma cópia na
    // linha do tribunal, que só aparece lá, porque a barra não tem espaço para ele.
    $selos = substr($html, strpos($html, 'data-processo-localizacao'), 3000);
    expect($html)->toContain('data-processo-barra-acoes')
        ->and($selos)->toContain('data-estado-celular')->toContain('Monitorado');

    // Última e próxima verificação numa linha só, no celular.
    $linha = substr($html, strpos($html, 'data-processo-verificacao'), 300);
    expect($linha)->toContain('Verificado em 26/10/2026 07:01')->toContain('próxima em 28/10/2026');
});

test('a faixa de prazo encurta o teor no celular e mantem o aviso a vista', function () {
    $processo = fichaProcesso($this->user, ['monitorado' => true]);
    fichaMovimentacao($processo, 'Expedida/certificada a intimação eletrônica', '2026-07-31', [
        'prazo_inicio_em' => now('America/Sao_Paulo')->subDays(2)->toDateString(),
    ]);

    $faixa = substr(
        $html = $this->actingAs($this->user)->get("/app/processos/{$processo->id}")->assertOk()->getContent(),
        strpos($html, 'data-processo-prazo'),
        3000,
    );

    expect($faixa)->toContain('class="pf-prazo__teor"')->toContain('data-prazo-ver-mais')
        ->toContain('Confira a contagem no sistema do tribunal.');
});

test('conversar e criar tarefa tambem moram num atalho Equipe para o celular', function () {
    $this->seed(\Database\Seeders\SubscriptionPlanSeeder::class);
    [$dono] = contaComColaborador(['tarefas' => true, 'processos' => true]);
    $processo = fichaProcesso($dono);

    $html = $this->actingAs($dono)->get("/app/processos/{$processo->id}")->assertOk()->getContent();
    $atalho = substr($html, strpos($html, 'data-atalho-equipe'), 2500);

    // Barra do topo (desktop) e atalho (celular) levam às MESMAS ações; o CSS mostra uma de cada vez.
    expect($atalho)->toContain('Equipe')->toContain('Conversar com a equipe')->toContain('Criar tarefa')
        ->and(substr_count($html, 'Conversar com a equipe'))->toBe(2);
});

test('sem o modulo de tarefas nao ha atalho Equipe', function () {
    $this->seed(\Database\Seeders\SubscriptionPlanSeeder::class);
    [$dono, $colaborador] = contaComColaborador(['processos' => true]);
    $processo = fichaProcesso($dono);

    $this->actingAs($colaborador)->get("/app/processos/{$processo->id}")
        ->assertOk()
        ->assertDontSee('data-atalho-equipe', false);
});

test('sem polos nem atos o cabecalho nao inventa partes nem andamento', function () {
    $processo = fichaProcesso($this->user);

    $this->actingAs($this->user)->get("/app/processos/{$processo->id}")
        ->assertOk()
        ->assertDontSee('data-processo-partes', false)
        ->assertDontSee('data-processo-ultimo-ato', false);
});

test('a faixa de prazo mostra o inicio da contagem com o vocabulario do acervo', function () {
    $processo = fichaProcesso($this->user, ['monitorado' => true]);
    $inicio = now('America/Sao_Paulo')->addDays(5)->toDateString();
    fichaMovimentacao($processo, 'Certidão de Publicação Expedida', '2026-07-31', ['prazo_inicio_em' => $inicio]);

    $this->actingAs($this->user)->get("/app/processos/{$processo->id}")
        ->assertOk()
        ->assertSee('data-processo-prazo', false)
        ->assertSee('Prazo começa a correr em '.\Illuminate\Support\Carbon::parse($inicio)->format('d/m/Y').' (em 5 dias)')
        // Não calculamos vencimento: a faixa remete ao tribunal e à agenda de prazos.
        ->assertSee('Confira a contagem no sistema do tribunal.')
        ->assertSee('Agenda de prazos');
});

test('prazo que comecou ha poucos dias aparece como correndo', function () {
    $processo = fichaProcesso($this->user, ['monitorado' => true]);
    $inicio = now('America/Sao_Paulo')->subDays(2)->toDateString();
    fichaMovimentacao($processo, 'Certidão de Publicação Expedida', '2026-07-31', ['prazo_inicio_em' => $inicio]);

    $this->actingAs($this->user)->get("/app/processos/{$processo->id}")
        ->assertOk()
        ->assertSee('Prazo correndo desde '.\Illuminate\Support\Carbon::parse($inicio)->format('d/m/Y').' (há 2 dias)');
});

test('prazo fora da janela da agenda nao vira faixa', function () {
    $processo = fichaProcesso($this->user, ['monitorado' => true]);
    // Mesma janela da agenda de prazos: 14 dias para trás. Um prazo de um mês atrás já não é "em aberto".
    fichaMovimentacao($processo, 'Certidão de Publicação Expedida', '2026-07-31', [
        'prazo_inicio_em' => now('America/Sao_Paulo')->subDays(30)->toDateString(),
    ]);

    $this->actingAs($this->user)->get("/app/processos/{$processo->id}")
        ->assertOk()
        ->assertDontSee('data-processo-prazo', false);
});

test('trilha longa recolhe o excedente atras de Mostrar mais', function () {
    $processo = fichaProcesso($this->user);
    foreach (range(1, 20) as $i) {
        fichaMovimentacao($processo, "Juntada de documento número {$i}", '2026-07-'.str_pad((string) $i, 2, '0', STR_PAD_LEFT));
    }

    $html = $this->actingAs($this->user)->get("/app/processos/{$processo->id}")->assertOk()->getContent();

    $eventos = preg_match_all('/<li[^>]*\bdata-evento\b/', $html);
    $excedentes = preg_match_all('/<li[^>]*\bdata-evento\b[^>]*\bdata-excedente\b/', $html);
    // A trava (processo sem monitoramento) nunca recolhe e não ocupa vaga no recorte.
    $travas = preg_match_all('/<li[^>]*\bdata-evento\b[^>]*\bdata-trava\b/', $html);

    // Os primeiros 15 eventos aparecem; o resto nasce escondido e o botão diz quantos são.
    expect($eventos - $travas)->toBeGreaterThan(15)
        ->and($excedentes)->toBe($eventos - $travas - 15)
        ->and($html)->toContain('Mostrar mais '.($eventos - $travas - 15).' evento')
        ->and(preg_match_all('/<li[^>]*\bdata-trava\b[^>]*\bdata-excedente\b/', $html))->toBe(0);
});

test('trilha curta nao recolhe nada', function () {
    $processo = fichaProcesso($this->user);
    fichaMovimentacao($processo, 'Conclusos para decisão');

    $html = $this->actingAs($this->user)->get("/app/processos/{$processo->id}")->assertOk()->getContent();

    expect(preg_match_all('/<li[^>]*\bdata-excedente\b/', $html))->toBe(0)
        ->and(preg_match_all('/<div[^>]*\bdata-linha-mais\b/', $html))->toBe(0);
});

test('teor longo abre na propria linha com copiar e abrir no tribunal', function () {
    $processo = fichaProcesso($this->user);
    fichaMovimentacao($processo, 'Remetido ao DJE Relação: 0246/2026 Teor do ato: Vistos. '.str_repeat('lorem ipsum ', 40));

    $this->actingAs($this->user)->get("/app/processos/{$processo->id}")
        ->assertOk()
        ->assertSee('data-teor-texto', false)
        ->assertSee('Ler o teor completo')
        ->assertSee('Copiar teor')
        ->assertSee('copiarTextoProcesso', false);
});

test('parar de monitorar mora no bloco Monitoramento da lateral', function () {
    $processo = fichaProcesso($this->user, ['monitorado' => true, 'monitorado_desde' => now()]);

    $html = $this->actingAs($this->user)->get("/app/processos/{$processo->id}")->assertOk()->getContent();

    expect($html)->toContain('id="ficha-monitoramento"')
        ->and(strpos($html, 'data-desmonitorar'))->toBeGreaterThan(strpos($html, 'id="ficha-monitoramento"'));
});

test('o bloco de publicacoes do TJGO aparece uma vez so', function () {
    // O include estava duplicado na view: processo do TJGO desenhava a mesma seção duas vezes.
    $processo = fichaProcesso($this->user, ['numero_cnj' => '70858581220118090051', 'grau' => 2]);

    $html = $this->actingAs($this->user)->get("/app/processos/{$processo->id}")->assertOk()->getContent();

    expect(preg_match_all('/<section[^>]*\bdata-tjgo-publicacoes\b/', $html))->toBe(1);
});

test('no automatico a opcao diz a frequencia em vigor', function () {
    // O automático afrouxa quando o processo para; "Automático" sozinho não dizia o ritmo de hoje.
    $processo = fichaProcesso($this->user, ['monitorado' => true, 'frequencia_dias' => 7, 'frequencia_escolhida' => null]);

    $html = $this->actingAs($this->user)->get("/app/processos/{$processo->id}")->assertOk()->getContent();

    expect(preg_match('/<option value=""[^>]*>\s*Automático \(semanal\)\s*<\/option>/', $html))->toBe(1);
});

test('frequencia fixada pelo cliente deixa o Automatico sem parenteses', function () {
    $processo = fichaProcesso($this->user, ['monitorado' => true, 'frequencia_dias' => 3, 'frequencia_escolhida' => 3]);

    $html = $this->actingAs($this->user)->get("/app/processos/{$processo->id}")->assertOk()->getContent();

    expect(preg_match('/<option value=""[^>]*>\s*Automático\s*<\/option>/', $html))->toBe(1)
        ->and($html)->toContain('Verificando a cada 3');
});
