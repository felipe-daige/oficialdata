<?php

use App\Services\Consultas\Cartorio\CotacaoRiDigital;
use App\Services\Consultas\Fontes\Advocacia\RegistradoresCertidaoFonte;

beforeEach(function () {
    config()->set('consultas.registradores.login', 'conta@oficialdata.com.br');
    config()->set('consultas.registradores.senha', 'segredo');
    config()->set('consultas.registradores.tipo_login', '');

    $this->fonte = new RegistradoresCertidaoFonte;
});

function alvoImovelCertidao(array $extra = []): array
{
    return array_merge([
        'tipo_pessoa' => 'PJ',
        'cnpj' => '11222333000181',
        'imovel_matricula' => '10000',
        'imovel_cartorio' => '1',
        'imovel_municipio' => 'Taquaritinga',
        'imovel_uf' => 'sp',
    ], $extra);
}

// ------------------------------------------------------------------ parâmetros

it('manda tipo_certidao na grafia SEM ACENTO que a API aceita', function () {
    $params = $this->fonte->params(alvoImovelCertidao());

    // Medido no `608` de 2026-08-12: a API enumera "Matricula - Inteiro Teor". Mandar a grafia
    // acentuada do portal ("Matrícula") é 608 FATURADO.
    expect($params['tipo_certidao'])->toBe('Matricula - Inteiro Teor')
        ->and($params['tipo_certidao'])->not->toContain('í');
});

it('NÃO manda finalidade — o parâmetro não existe no certid/pedido', function () {
    // O irmão `matric/pedido` exige finalidade 1/2/3. Aqui mandar por analogia é `606` faturado.
    $params = $this->fonte->params(alvoImovelCertidao(['imovel_finalidade' => 2]));

    expect($params)->not->toHaveKey('finalidade');
});

it('normaliza cartório e UF como o contrato exige', function () {
    $params = $this->fonte->params(alvoImovelCertidao([
        'imovel_cartorio' => '01º',
        'imovel_uf' => 'sp',
        'imovel_municipio' => '  Taquaritinga  ',
    ]));

    // "01º" viraria `607` faturado; o contrato quer o inteiro.
    expect($params['cartorio'])->toBe('1')
        ->and($params['uf'])->toBe('SP')
        ->and($params['municipio'])->toBe('Taquaritinga')
        ->and($params['matricula'])->toBe('10000');
});

// ------------------------------------------------- a regra mais cara: 612 Em Aberto

it('reconhece "Em Aberto" como PENDENTE, não como ausente', function () {
    // 🔴 Durante as ~4h de fila o `certid/download` responde 612, que o motor classifica como
    // `nao_encontrado` — TERMINAL. Sem isto o pedido é encerrado como falha e o cliente estornado,
    // com o emolumento de R$ 76,98 já gasto e não devolvido pelo cartório.
    $raw = ['code' => 612, 'errors' => ["O pedido ainda está com o status 'Em Aberto'."]];

    expect($this->fonte->etapa2AindaProcessando($raw))->toBeTrue();
});

it('não confunde ausência real com pendência', function () {
    expect($this->fonte->etapa2AindaProcessando(['code' => 612, 'errors' => ['Pedido não localizado.']]))->toBeFalse()
        ->and($this->fonte->etapa2AindaProcessando([]))->toBeFalse();
});

it('a fonte declara o contrato que o motor consulta antes de desistir', function () {
    // Se este `instanceof` sair, o CertidaoPedidoService volta a chamar falhar() no 612.
    expect($this->fonte)->toBeInstanceOf(\App\Services\Consultas\Contracts\FonteEtapa2Processando::class);
});

// ------------------------------------------------------------------ etapa 2

it('só considera pronta quando veio o PDF, que é o site_receipt', function () {
    // Medido: o `200` traz só `informacoes_conta` + `site_receipt`. Não existe campo de documento —
    // procurar chave de conteúdo acha null e o card nasce vazio (bug do lote #301 na irmã).
    $pronta = $this->fonte->mapearObter([
        'numero_pedido' => 'P26080439871D',
        'site_receipt' => 'https://storage/certidao.pdf',
    ]);

    expect($pronta['pronta'])->toBeTrue()
        ->and($pronta['bloco']['comprovante'])->toBe('https://storage/certidao.pdf')
        ->and($pronta['bloco']['identificadores']['numero_pedido'])->toBe('P26080439871D');
});

it('resposta sem documento não é pronta', function () {
    $r = $this->fonte->mapearObter(['informacoes_conta' => ['creditos' => 'R$ 76,86']]);

    expect($r['pronta'])->toBeFalse()->and($r['bloco'])->toBe([]);
});

it('sem numero_pedido a correlação vem vazia — pedido cego é irrecuperável', function () {
    // Não existe `certid/lista`: perder o protocolo é perder R$ 76,98 sem rota de resgate na API.
    expect($this->fonte->extrairCorrelacao(['informacoes_conta' => []]))->toBe([])
        ->and($this->fonte->extrairCorrelacao(['numero_pedido' => 'P26080439871D']))
        ->toBe(['numero_pedido' => 'P26080439871D']);
});

it('confere em minuto ÚTIL, denso o bastante para achar a certidão logo e barato o bastante para caber na margem', function () {
    // Era 240 min de RELÓGIO: a certidão podia estar pronta há horas e ninguém olhava. Como o
    // relógio agora para fora do expediente (`FonteEntregaEmHorasUteis`), conferir de 30 em 30
    // ficou barato — o teto de gasto é `maxVerificacoes()` × R$ 0,20 e nenhuma dessas chamadas
    // cai com o cartório fechado.
    expect($this->fonte)->toBeInstanceOf(\App\Services\Consultas\Contracts\FonteEntregaEmHorasUteis::class);

    // Denso, mas nunca "de minuto em minuto" como a irmã síncrona: cada conferência é PAGA,
    // inclusive o `612` de fila.
    expect($this->fonte->prazoInicialMinutos())->toBeGreaterThanOrEqual(15)
        ->and($this->fonte->prazoInicialMinutos())->toBeLessThanOrEqual(60);

    // E o pior caso continua cabendo na margem da venda (~R$ 20).
    expect($this->fonte->maxVerificacoes() * 0.20)->toBeLessThan(10.0);
});

// ------------------------------------------------------------------ validador ONR

it('extrai o código do validador da camada de texto do PDF', function () {
    // Único dado estruturado que sai do documento sem OCR — e é a prova de fé pública.
    $texto = 'Valide este documento clicando no link a seguir: '
        .'https://assinador-web.onr.org.br/docs/JEYHQ-AM7UC-JC75G-9VYYL';

    expect($this->fonte->codigoValidador($texto))->toBe('JEYHQ-AM7UC-JC75G-9VYYL');
});

it('devolve null quando o PDF não traz validador', function () {
    expect($this->fonte->codigoValidador('SOLICITADO POR: FULANO'))->toBeNull();
});

// ------------------------------------------------------------------ dinheiro

it('não vende sem cotação — ato registral não estorna', function () {
    $this->mock(CotacaoRiDigital::class)
        ->shouldReceive('emolumento')->andReturn(null)
        ->shouldReceive('prazoTexto')->andReturn(null)
        ->shouldReceive('municipios')->andReturn([]);

    expect($this->fonte->precoPara(alvoImovelCertidao()))->toBeNull()
        ->and($this->fonte->aplicavelPara(alvoImovelCertidao()))->toBeFalse();
});

it('coteja o preço pelo serviço CERTIDÃO e pelo tipo inteiro teor', function () {
    // Se cotar com o serviço da visualização, vende certidão a preço de visualização e a diferença
    // sai do nosso bolso. Se cotar sem o tipo, pega o primeiro R$ da tabela de 49 linhas — que pode
    // ser de outro tipo, ou existir enquanto o inteiro teor está INATIVO naquele cartório.
    $this->mock(CotacaoRiDigital::class)
        ->shouldReceive('emolumento')
        ->withArgs(fn ($uf, $mun, $cart, $servico, $tipo = null) => $servico === CotacaoRiDigital::SERVICO_CERTIDAO
            && $tipo === RegistradoresCertidaoFonte::TIPO_INTEIRO_TEOR)
        ->once()
        ->andReturn(76.98)
        // O prazo é cotado pelo MESMO serviço e pelo MESMO tipo: cotar o prazo de outra linha
        // prometeria 5 dias num documento de 4 h, ou o contrário.
        ->shouldReceive('prazoTexto')
        ->withArgs(fn ($uf, $mun, $cart, $servico, $tipo = null) => $servico === CotacaoRiDigital::SERVICO_CERTIDAO
            && $tipo === RegistradoresCertidaoFonte::TIPO_INTEIRO_TEOR)
        ->andReturn('4 HORA(S) ÚTIL(EIS)');

    expect($this->fonte->precoPara(alvoImovelCertidao()))->toBeGreaterThan(76.98);
});

it('estorna a recusa que não descontou crédito do portal', function () {
    $bloco = $this->fonte->blocoDedupReembolsavel(['errors' => [
        'O tipo de certidão não está disponível no site do Registradores.',
        'Não ocorreu nenhum desconto de créditos da sua conta do Registradores/ONR nesta operação.',
    ]]);

    // `bloco()` aninha sob a chave da fonte. 🔴 `status_consulta`, não `status`: esta é fonte de
    // DADO e é essa a chave que o ResultadoDetalhePresenter lê — com a errada o card do estorno
    // renderiza SEM NENHUM ITEM e a análise do lote o joga em "sem fontes de regularidade".
    expect($bloco)->not->toBeNull()
        ->and($bloco['registradores_certidao']['status_consulta'])->toBe('INDISPONIVEL')
        ->and($bloco['consultas_realizadas'])->toBe(['registradores_certidao']);
});

it('sem-saldo vai para a fila de crédito, não para o estorno', function () {
    // A resposta traz as duas frases juntas; quem casar primeiro decide o destino do pedido.
    // Estornar aqui mataria um pedido correto que ainda vai acontecer quando o admin depositar.
    $bloco = $this->fonte->blocoDedupReembolsavel(['errors' => [
        'Não há saldo suficiente para completar essa operação.',
        'Não ocorreu nenhum desconto de créditos da sua conta do Registradores/ONR nesta operação.',
    ]]);

    expect($bloco)->toBeNull();
});

// ------------------------------------------------------------------ bloqueio

it('usa chave de bloqueio própria — visualização vigente não barra a certidão', function () {
    // Medido em 2026-08-12: a certidão foi protocolada com DUAS visualizações vigentes da mesma
    // matrícula. São módulos separados no portal; compartilhar a chave recusaria venda legítima.
    expect($this->fonte->chave())->toBe('registradores_certidao')
        ->and($this->fonte->chave())->not->toBe('registradores_matricula');
});

// ------------------------------------------------- o que o cliente vê ENQUANTO espera

it('a etapa 1 NÃO diz que a certidão está pronta', function () {
    // 🔴 O `certid/pedido` responde 200 em 8 s, mas a certidão só existe ~4 h depois. A base
    // (`FonteDadosInfoSimples`) carimbaria SUCESSO + comprovante — e o cliente veria "Consulta
    // concluída" com um botão que baixa o RECIBO DO PEDIDO achando que é a certidão.
    $bloco = $this->fonte->normalizar([
        'code' => 200,
        'header' => ['requested_at' => '2026-08-12T05:16:00-03:00'],
        'data' => [[
            'numero_pedido' => 'P26080439871D',
            'informacoes_conta' => ['creditos' => 'R$ 76,86'],
            'site_receipt' => 'https://storage/recibo-do-pedido.pdf',
        ]],
    ], 'sucesso')['registradores_certidao'];

    expect($bloco['status_consulta'])->toBe('EM_EMISSAO')
        ->and($bloco['status_consulta'])->not->toBe('SUCESSO')
        // Sem botão de download: o site_receipt desta etapa não é o documento.
        ->and($bloco)->not->toHaveKey('comprovante')
        ->and($bloco['identificadores']['numero_pedido'])->toBe('P26080439871D');
});

it('a mensagem de espera diz o prazo, o aviso por e-mail e o estorno', function () {
    $bloco = $this->fonte->normalizar([
        'code' => 200, 'header' => [],
        'data' => [['numero_pedido' => 'P26080439871D']],
    ], 'sucesso')['registradores_certidao'];

    // O cliente precisa saber três coisas para não repetir o pedido (que o cartório recusa) nem
    // achar que perdeu o dinheiro.
    expect($bloco['mensagem'])->toContain('P26080439871D')
        // "ÚTEIS" em caixa alta de propósito: é a palavra que explica por que um pedido das 18h não
        // chega às 22h. O cliente que lê "4 horas" e espera 4 horas de relógio conclui que quebrou.
        ->and($bloco['mensagem'])->toContain('4 horas ÚTEIS')
        ->and($bloco['mensagem'])->toContain('e-mail')
        ->and($bloco['mensagem'])->toContain('volta integralmente para o seu saldo');

    // E a promessa vira DATA, congelada no protocolo.
    expect($bloco['previsao_entrega_em'] ?? null)->not->toBeNull()
        ->and($bloco['mensagem'])->toContain('previsão de entrega');
});

it('erro na etapa 1 continua caindo no tratamento da base', function () {
    $bloco = $this->fonte->normalizar([
        'code' => 612, 'header' => [], 'errors' => ['nada'], 'data' => [],
    ], 'nao_encontrado')['registradores_certidao'];

    expect($bloco['status_consulta'])->toBe('NAO_ENCONTRADO');
});

it('a janela de conferências cobre a promessa da origem com folga', function () {
    // Esgotar a janela antes da emissão estorna o cliente e queima R$ 76,98 de emolumento NOSSO,
    // que o cartório não devolve — com o documento chegando depois, sem ninguém buscar.
    //
    // O fim de semana deixou de ditar o tamanho: ele não consome mais conferência nenhuma, porque
    // o relógio só anda no expediente. O que a janela precisa cobrir agora é a PROMESSA da origem.
    $minutos = $this->fonte->prazoInicialMinutos();

    for ($t = 1; $t < $this->fonte->maxVerificacoes(); $t++) {
        $minutos += $this->fonte->intervaloVerificacaoMinutos($t);
    }

    expect($minutos)->toBeGreaterThanOrEqual($this->fonte->prazoEntregaMinutos() * 3);
});

it('sexta às 18h só é conferida na segunda — nenhuma chamada paga com o cartório fechado', function () {
    // O caso concreto do lote 303, um dia depois: sete conferências entre 22h36 e 07h36.
    $prox = \App\Services\Consultas\Cartorio\ExpedienteCartorio::de($this->fonte->expediente())
        ->somarMinutosUteis(
            \Carbon\CarbonImmutable::parse('2026-08-14 18:00', 'America/Sao_Paulo'),
            $this->fonte->prazoInicialMinutos(),
        );

    expect($prox->setTimezone('America/Sao_Paulo')->format('D d/m'))->toBe('Mon 17/08');
});

it('etapa 1 SEM protocolo não vira sucesso silencioso', function () {
    // 🔴 Achado do review de dfb1ab7e. Se a origem responder 200 sem `numero_pedido`:
    //   - `extrairCorrelacao()` devolve [], `CertidaoPedidoService::criar()` devolve null...
    //   - ...e o ProcessarConsultaJob DESCARTAVA esse null.
    // O resultado ficava `sucesso`: cliente cobrado, nenhuma etapa 2 agendada, nenhum estorno, e o
    // card exibindo o `site_receipt` do PEDIDO como se fosse a certidão. Agora o job reclassifica
    // para `fatal` (estornável) quando a correlação vem vazia.
    $semProtocolo = ['informacoes_conta' => ['creditos' => 'R$ 76,86'], 'site_receipt' => 'https://x/recibo.pdf'];

    expect($this->fonte->extrairCorrelacao($semProtocolo))->toBe([]);

    // E o bloco da etapa 1 não pode afirmar entrega nem oferecer download.
    $bloco = $this->fonte->normalizar([
        'code' => 200, 'header' => [], 'data' => [$semProtocolo],
    ], 'sucesso')['registradores_certidao'];

    expect($bloco['status_consulta'] ?? null)->not->toBe('SUCESSO')
        ->and($bloco)->not->toHaveKey('comprovante');
});
