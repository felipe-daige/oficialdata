<?php

use App\Models\MovimentacaoRotulo;
use App\Models\ProcessoMovimentacao;
use App\Services\Monitoramento\ClassificadorMovimentacao;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * O classificador é o coração da feature: 43% do corpus é ruído puro, e alertar em tudo faria o
 * advogado silenciar o canal — canal silenciado é prazo perdido.
 *
 * Spec: docs/produtos/monitoramento-processos/filtro-movimentacoes.md
 */
beforeEach(function () {
    $this->c = app(ClassificadorMovimentacao::class);
});

/** Todos os textos de movimentação das fixtures pagas de 2026-07-31. */
function corpusMovimentacoes(): array
{
    $textos = [];

    foreach (glob(base_path('tests/Fixtures/Consultas/tjsp_*.json')) as $arquivo) {
        $raw = json_decode(file_get_contents($arquivo), true);

        foreach ($raw['data'][0]['processos'] ?? [] as $processo) {
            foreach ($processo['ultimas_movimentacoes'] ?? [] as $mov) {
                $textos[] = $mov['movimento'];
            }
        }
    }

    return $textos;
}

test('classifica CRITICO o que gera prazo, decide ou encerra fase', function (string $texto) {
    expect($this->c->classificar($texto)['tier'])->toBe(ProcessoMovimentacao::TIER_CRITICO);
})->with([
    'Certidão de Publicação Expedida Relação: 0567/2026 Data da Publicação: 03/08/2026',
    'Remetido ao DJE Relação: 0567/2026 Teor do ato: Vistos.',
    'Indeferido o pedido Vistos. Cuida-se de embargos de declaração.',
    'Decisão de 2ª Instância - Recurso Provido - Juntada APELAÇÃO',
    'Extinto o Processo sem Resolução do Mérito por Ausência das Condições',
    'Arquivado Definitivamente PROCESSO EXTINTO (ART.925, CPC)',
    'Trânsito em Julgado às partes - com Baixa',
    'Decurso de Prazo Certifico e dou fé que, decorreu o prazo legal',
    'Ato Ordinatório - Intimação - Portal Juntada regularizada',
    'Proferido Despacho de Mero Expediente Oficie-se ao 11º Registro',
    'Processo Suspenso ou Sobrestado por Decisão Judicial',
    'Julgada Procedente a Ação Diante do exposto, JULGO PROCEDENTE',
    'Baixa Definitiva',
    'Mandado de Citação Expedido Mandado nº: 053.2026/124601-2',
    // AR negativo = citação NÃO cumprida; o prazo do autor para providenciar corre daí.
    'AR Negativo Juntado - Mudou-se Juntada de AR : AA826671901TJ',
]);

test('classifica RUIDO o administrativo interno', function (string $texto) {
    expect($this->c->classificar($texto)['tier'])->toBe(ProcessoMovimentacao::TIER_RUIDO);
})->with([
    'Redistribuído por Direcionamento (movimentação exclusiva do distribuidor)',
    'Remetidos os Autos para o Cartório Distribuidor Local para Redistribuição',
    'Suspensão do Prazo Prazo referente ao usuário foi alterado para 23/11/2032 devido à alteração da tabela de feriados',
    'Certidão de Não Consulta ao Teor da Informação - Contagem de Prazo do',
    'Autos no Prazo',
    'Certidão de Remessa da Intimação Para o Portal Eletrônico Expedida',
    'Tema 51 - IRDR - Serasa - Limpa - Nome - Dívida - Prescrita',
    'Mudança de Magistrado "Estadual vaga 7',
    'Remetidos os Autos para Outra Vara (mesmo Foro) (movimentação exclusiva',
]);

test('classifica RELEVANTE o que informa sem acordar', function (string $texto) {
    expect($this->c->classificar($texto)['tier'])->toBe(ProcessoMovimentacao::TIER_RELEVANTE);
})->with([
    'Conclusos para Decisão',
    'Conclusos para Despacho',
    'Petição Juntada Nº Protocolo: WMIA.25.70034774-1',
    'Arquivado Provisoriamente',
    'Certidão de Cartório Expedida',
    'Contrarrazões Juntada Nº Protocolo: WFN7.26.40002293-7',
    'Ofício Juntado',
    'Agravo de Instrumento - Acórdão e Demais Peças Juntados',
]);

test('prefixos vizinhos de sentido OPOSTO não colapsam', function () {
    // A armadilha central do filtro: `LIKE '%suspens%'` silenciaria uma suspensão determinada
    // pelo juízo junto com a manutenção da tabela de feriados.
    expect($this->c->classificar('Suspensão do Prazo Prazo referente ao usuário')['tier'])
        ->toBe(ProcessoMovimentacao::TIER_RUIDO)
        ->and($this->c->classificar('Processo Suspenso ou Sobrestado por Decisão Judicial')['tier'])
        ->toBe(ProcessoMovimentacao::TIER_CRITICO)
        // Arquivamento: definitivo encerra, provisório não.
        ->and($this->c->classificar('Arquivado Definitivamente')['tier'])
        ->toBe(ProcessoMovimentacao::TIER_CRITICO)
        ->and($this->c->classificar('Arquivado Provisoriamente')['tier'])
        ->toBe(ProcessoMovimentacao::TIER_RELEVANTE);
});

test('rotulo inedito NOTIFICA e cai na fila de triagem — nunca fica cego', function () {
    // 64 dos 109 rótulos do corpus aparecem UMA vez, e é onde moram os críticos. Whitelist
    // derrubaria essa cauda em silêncio; o default tem de ser notificar.
    $r = $this->c->classificar('Homologada a Autocomposição Rito Inédito de Outro Tribunal');

    expect($r['tier'])->toBe(ProcessoMovimentacao::TIER_RELEVANTE);

    $linha = MovimentacaoRotulo::firstWhere('rotulo', $r['rotulo']);
    expect($linha)->not->toBeNull()
        ->and($linha->origem)->toBe('desconhecido')
        ->and($linha->visto_count)->toBe(1);

    // Visto de novo: conta, não duplica.
    $this->c->classificar('Homologada a Autocomposição Rito Inédito de Outro Tribunal');
    expect($linha->fresh()->visto_count)->toBe(2)
        ->and(MovimentacaoRotulo::count())->toBe(1);
});

test('override do admin vence o seed em PHP, sem deploy', function () {
    expect($this->c->classificar('Conclusos para Decisão')['tier'])
        ->toBe(ProcessoMovimentacao::TIER_RELEVANTE);

    MovimentacaoRotulo::create([
        'rotulo' => $this->c->rotulo('Conclusos para Decisão'),
        'tier' => ProcessoMovimentacao::TIER_CRITICO,
        'origem' => 'triagem',
    ]);

    // O cache é invalidado no save do model — sem isso o admin acharia o botão quebrado.
    expect($this->c->classificar('Conclusos para Decisão')['tier'])
        ->toBe(ProcessoMovimentacao::TIER_CRITICO);
});

test('extrai a data de publicacao FUTURA — avisa antes do prazo correr', function () {
    $r = $this->c->classificar(
        'Certidão de Publicação Expedida Relação: 0567/2026 Data da Publicação: 03/08/2026',
        '2026-07-31',
    );

    // 03/08 lido por Carbon::parse viraria 8 de MARÇO e o "prazo começa em" apareceria no
    // passado. DataBr::parse é o que segura isso.
    expect($r['prazo_inicio_em'])->toBe('2026-08-03')
        ->and($r['relacao'])->toBe('0567/2026');
});

// ── Decurso da leitura no portal eletrônico ─────────────────────────────────────

test('certidao de nao leitura inicia prazo na data da propria movimentacao', function () {
    // Intimação eletrônica não passa pelo DJE: o prazo começa por decurso do decêndio da leitura
    // (Lei 11.419/2006, art. 5º, §3º), e o e-SAJ expede a certidão no dia em que ele se esgota.
    // Não há data futura anunciada — o termo é a data da movimentação.
    $r = $this->c->classificar(
        'Certidão de Não Consulta ao Teor da Informação - Contagem de Prazo do Ato - Expedida '
        .'Certidão de Não Leitura - INTIMAÇÃO - Contagem de Prazo do Ato',
        '2026-08-01',
    );

    expect($r['prazo_inicio_em'])->toBe('2026-08-01');
});

test('a certidao de nao leitura vira CRITICO mesmo com o rotulo listado em RUIDO', function () {
    // O prefixo `certidao de nao consulta ao teor da informacao` está em RUÍDO. Ficar ruído seria
    // iniciar prazo em silêncio: apareceria na agenda e nunca notificaria. "CRÍTICO — gera prazo"
    // é a definição do tier, e a invariante vale acima da lista.
    $r = $this->c->classificar(
        'Certidão de Não Consulta ao Teor da Informação - Contagem de Prazo do Ato - Expedida '
        .'Certidão de Não Leitura - INTIMAÇÃO - Contagem de Prazo do Ato',
        '2026-08-01',
    );

    expect($r['tier'])->toBe(ProcessoMovimentacao::TIER_CRITICO);
});

test('o override do admin ainda vence a invariante do prazo', function () {
    $texto = 'Certidão de Não Consulta ao Teor da Informação - Contagem de Prazo do Ato - Expedida '
        .'Certidão de Não Leitura - INTIMAÇÃO - Contagem de Prazo do Ato';

    MovimentacaoRotulo::create([
        'rotulo' => $this->c->rotulo($texto),
        'tier' => ProcessoMovimentacao::TIER_RUIDO,
        'origem' => 'triagem',
    ]);

    // Silenciar continua sendo prerrogativa do admin — a promoção automática não pode sequestrar
    // a única alavanca de correção sem deploy. O prazo, porém, permanece extraído.
    $r = $this->c->classificar($texto, '2026-08-01');

    expect($r['tier'])->toBe(ProcessoMovimentacao::TIER_RUIDO)
        ->and($r['prazo_inicio_em'])->toBe('2026-08-01');
});

test('remessa ao portal e decurso de prazo NAO iniciam prazo', function () {
    // A remessa apenas ABRE o decêndio (14 no corpus); o decurso significa que o prazo TERMINOU.
    // Qualquer um dos dois virando compromisso encheria a agenda de data errada.
    $remessa = $this->c->classificar(
        'Certidão de Remessa da Intimação Para o Portal Eletrônico Expedida Certidão - '
        .'Remessa da Intimação para o Portal Eletrônico',
        '2026-07-24',
    );
    $decurso = $this->c->classificar(
        'Decurso de Prazo Certidão - Decurso de Prazo - Execução Fiscal Eletrônica',
        '2026-04-27',
    );

    expect($remessa['prazo_inicio_em'])->toBeNull()
        ->and($decurso['prazo_inicio_em'])->toBeNull();
});

test('sem a data da movimentacao o decurso nao inventa termo', function () {
    $r = $this->c->classificar('Certidão de Não Leitura - INTIMAÇÃO - Contagem de Prazo do Ato');

    expect($r['prazo_inicio_em'])->toBeNull();
});

test('havendo publicacao no texto, ela vence o decurso', function () {
    // Precedência espelhada em AgendaPrazos::origem(). A publicação é a data anunciada e futura.
    $r = $this->c->classificar(
        'Certidão de Publicação Expedida Relação: 0567/2026 Data da Publicação: 03/08/2026 '
        .'Contagem de Prazo do Ato',
        '2026-07-31',
    );

    expect($r['prazo_inicio_em'])->toBe('2026-08-03');
});

test('par DJE + Certidao de Publicacao compartilha a chave de agrupamento', function () {
    // Mesmo ato, dois registros. Agrupar pela `Relação:` evita alertar duas vezes.
    $dje = $this->c->classificar('Remetido ao DJE Relação: 0567/2026 Teor do ato: Vistos.');
    $cert = $this->c->classificar('Certidão de Publicação Expedida Relação: 0567/2026 Data da Publicação: 03/08/2026');

    expect($dje['relacao'])->toBe($cert['relacao'])
        ->and($dje['relacao'])->toBe('0567/2026');
});

test('o rotulo colapsa o detalhe variavel do mesmo ato', function () {
    // 735 textos viram 109 rótulos porque o detalhe (protocolo, relação, teor) é cortado.
    $a = $this->c->rotulo('Petição Juntada Nº Protocolo: WMIA.25.70034774-1 Tipo da Petição: Petições');
    $b = $this->c->rotulo('Petição Juntada Nº Protocolo: WJMJ.26.40998691-2 Tipo da Petição: Outra');

    expect($a)->toBe($b)->toBe('peticao juntada');
});

test('o corpus real inteiro classifica sem explodir e com a distribuicao medida', function () {
    $textos = corpusMovimentacoes();
    $contagem = [];

    foreach ($textos as $texto) {
        $r = $this->c->classificar($texto);
        expect($r['tier'])->toBeIn([
            ProcessoMovimentacao::TIER_CRITICO,
            ProcessoMovimentacao::TIER_RELEVANTE,
            ProcessoMovimentacao::TIER_RUIDO,
        ]);
        $contagem[$r['tier']] = ($contagem[$r['tier']] ?? 0) + 1;
    }

    expect(count($textos))->toBeGreaterThan(700);

    // Guarda contra regressão de calibragem: se um padrão novo engolir demais, o ruído dispara
    // e o produto vira spam; se sumir, o e-mail imediato vira metralhadora.
    $ruido = $contagem[ProcessoMovimentacao::TIER_RUIDO] / count($textos);
    $critico = $contagem[ProcessoMovimentacao::TIER_CRITICO] / count($textos);

    expect($ruido)->toBeGreaterThan(0.30)->toBeLessThan(0.55)
        ->and($critico)->toBeGreaterThan(0.20)->toBeLessThan(0.50);

    // Cauda longa: rótulos inéditos existem, mas não podem ser a maioria — se forem, o seed
    // não representa mais o vocabulário da fonte.
    expect(MovimentacaoRotulo::count())->toBeLessThan(25);
});

test('rotulo inedito que INICIA PRAZO ainda cai na fila de triagem', function () {
    // A invariante do prazo devolve CRÍTICO cedo. Se ela retornasse antes do registro, o rótulo
    // inédito que gera prazo — o pior candidato possível a ficar de fora — nunca apareceria para
    // o admin, e o override que o classificador promete como escape hatch seria inaplicável a um
    // rótulo que ninguém consegue descobrir. Tribunal novo traz vocabulário novo.
    $r = $this->c->classificar('Certidão Ineditíssima do TJRJ - Contagem de Prazo do Ato', '2026-08-01');

    expect($r['tier'])->toBe(ProcessoMovimentacao::TIER_CRITICO)
        ->and(MovimentacaoRotulo::where('rotulo', $r['rotulo'])->exists())->toBeTrue();
});

test('rotulo JA conhecido nao polui a fila de triagem', function () {
    // A certidão de não leitura tem prefixo em RUÍDO: é conhecida, só foi promovida pela
    // invariante. Registrá-la faria a fila crescer com o que já está classificado.
    $this->c->classificar(
        'Certidão de Não Consulta ao Teor da Informação - Contagem de Prazo do Ato - Expedida '
        .'Certidão de Não Leitura - INTIMAÇÃO - Contagem de Prazo do Ato',
        '2026-08-01',
    );

    expect(MovimentacaoRotulo::count())->toBe(0);
});

test('o rotulo colapsa a cauda variavel do TJSP e nao carrega dado pessoal', function () {
    // Textos reais de produção (2026-08). Antes o rótulo levava a cauda inteira: cada movimentação
    // virava um rótulo inédito, a fila de triagem nunca convergia (17 rótulos, 17 distintos) e
    // CPF/RG/matrícula de terceiro iam parar na tabela e na tela do operador.
    $casos = [
        'Homologado o Cálculo Homologo o cálculo retro, em relação ao sentenciado FULANO DE TAL, '
            .'CPF: 632.116.109-87, MTR: 141022-4, RG: 24033416' => 'homologado o calculo',
        'Remetidos os Autos para Local Externo Tipo de local de destino: Digitalização Empresa '
            .'Terceirizada Especificação do local de destino: Digitalização' => 'remetidos os autos para local externo',
        'Classe Retificada Corrigida a classe de Tutela Cautelar Antecedente para Tutela '
            .'Antecipada Antecedente.' => 'classe retificada',
        'Distribuído Livremente (por sorteio) (movimentação exclusiva do distribuidor)' => 'distribuido livremente (por sorteio)',
    ];

    foreach ($casos as $texto => $esperado) {
        expect($this->c->rotulo($texto))->toBe($esperado);
    }
});

test('duas movimentacoes do mesmo tipo com detalhes diferentes viram UM rotulo', function () {
    // É a razão de existir da fila: classificar uma linha tem de classificar todas as ocorrências
    // daquele tipo de ato. Rótulo que não colapsa transforma a triagem em lista de ocorrências.
    $a = $this->c->rotulo('Remetidos os Autos para Local Externo Tipo de local de destino: Cartório');
    $b = $this->c->rotulo('Remetidos os Autos para Local Externo Tipo de local de destino: Digitalização');

    expect($a)->toBe($b);
});

test('o rotulo nunca passa do teto e sempre corta em palavra inteira', function () {
    $rotulo = $this->c->rotulo(
        'Ato Ordinatório - Intimação - DJE ante a certidão de página 299, manifeste-se a parte '
        .'autora sobre o prosseguimento do feito no prazo legal'
    );

    expect(mb_strlen($rotulo))->toBeLessThanOrEqual(80)
        ->and($rotulo)->toBe(rtrim($rotulo))
        // Corte em palavra inteira: cortar no meio da palavra faria duas movimentações do mesmo
        // tipo pararem em pontos diferentes e gerarem chaves distintas.
        ->and(str_ends_with($rotulo, ' '))->toBeFalse();
});

/**
 * ──────────────────────────────────────────────────────────────────────────────
 * O prazo DECLARADO pelo eproc — 2026-09-14.
 *
 * `lacunas-cobertura.md` §1 registra o defeito mais grave do produto: a detecção de prazo só
 * funcionava no vocabulário do e-SAJ, então nos demais tribunais a agenda ficava VAZIA — o produto
 * avisava que o processo andou, mas não que começou a correr prazo.
 *
 * No eproc não é preciso inferir: o evento da intimação eletrônica ESCREVE a data inicial. Os
 * textos abaixo são reais, colhidos no TJMG (`1000088-72.2024.8.13.0024` e
 * `2000028-23.2025.8.13.0000`) no mesmo dia.
 */
test('le a data inicial que o eproc declara no proprio evento', function () {
    $r = $this->c->classificar(
        'Expedida/certificada a intimação eletrônica Refer. ao Evento 62 (EMBARGADO - MUNICIPIO DE '
        .'BELO HORIZONTE) Prazo: 10 dias Status:ABERTO Data inicial da contagem do prazo: '
        .'09/09/2026 00:00:00 Data final: 22/09/2026 23:59:59'
    );

    // 🔴 `DataBr::parse`, não `Carbon::parse`: dd/mm/aaaa lido como m/d/Y poria 09/09 em outro mês
    // — e num campo que vira compromisso na agenda do advogado.
    expect($r['prazo_inicio_em'])->toBe('2026-09-09')
        // Invariante do tier: movimentação da qual saiu prazo é crítica por construção.
        ->and($r['tier'])->toBe(\App\Models\ProcessoMovimentacao::TIER_CRITICO);
});

test('FERIADO que altera prazo NAO vira inicio de prazo, mesmo carregando data', function () {
    // 🔴 A armadilha desta origem: o texto tem "prazo" e tem data, e a data é de um FERIADO. Quem
    // pegasse "a primeira data perto da palavra prazo" poria 14/08 na agenda como começo de prazo.
    $r = $this->c->classificar(
        'Juntada de certidão - alteração do prazo - Motivo: FERIADO JUSTIÇA ESTADUAL em 14/08/2025'
    );

    expect($r['prazo_inicio_em'])->toBeNull();
});

test('prazo DECORRIDO nao inicia prazo nenhum', function () {
    // Mesma regra que o `Decurso de Prazo` já tinha no e-SAJ: aqui o prazo TERMINOU.
    $r = $this->c->classificar('Decorrido prazo - Refer. aos Eventos: 99, 100, 101, 102 e 114');

    expect($r['prazo_inicio_em'])->toBeNull();
});

test('a data declarada vale mesmo com o prazo ja fechado', function () {
    // `prazo_inicio_em` é quando o prazo COMEÇOU — fato do passado. Quem decide o que ainda
    // importa é a `AgendaPrazos`, que filtra por janela de data.
    $r = $this->c->classificar(
        'Expedida/certificada a intimação eletrônica - Audiência Refer. ao Evento 66 (MINISTÉRIO '
        .'PÚBLICO) Prazo: 10 dias Status:FECHADO Data inicial da contagem do prazo: 28/08/2025 '
        .'00:00:00 Data final: 10/09/2025 23:59:59'
    );

    expect($r['prazo_inicio_em'])->toBe('2025-08-28');
});

test('o e-SAJ continua mandando quando as duas formas aparecem', function () {
    // `Data da Publicação` é FUTURA em relação à movimentação e é a que inicia o prazo no e-SAJ —
    // por isso ela é consultada primeiro, e a ordem tem de ficar travada.
    $r = $this->c->classificar(
        'Remetido ao DJE Relação: 0084/2026 Data da Publicação: 25/02/2026 '
        .'Data inicial da contagem do prazo: 01/01/2026 00:00:00'
    );

    expect($r['prazo_inicio_em'])->toBe('2026-02-25');
});
