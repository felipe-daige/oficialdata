<?php

use App\Services\Consultas\Fontes\Advocacia\RegistradoresMatriculaFonte;

beforeEach(function () {
    config()->set('consultas.registradores.login', 'conta@oficialdata.com.br');
    config()->set('consultas.registradores.senha', 'segredo');
    config()->set('consultas.registradores.tipo_login', '');
    config()->set('consultas.registradores.finalidade_padrao', 2);

    $this->fonte = new RegistradoresMatriculaFonte;
});

function alvoImovelFonte(array $extra = []): array
{
    return array_merge([
        'tipo_pessoa' => 'PJ',
        'cnpj' => '11222333000181',
        'imovel_matricula' => '123456',
        'imovel_cartorio' => '1',
        'imovel_municipio' => 'São Paulo',
        'imovel_uf' => 'sp',
    ], $extra);
}

it('só se aplica quando o imóvel está completo', function () {
    $this->mock(\App\Services\Consultas\Cartorio\CotacaoRiDigital::class)
        ->shouldReceive('emolumento')->andReturn(23.08);

    expect($this->fonte->aplicavelPara(alvoImovelFonte()))->toBeTrue();

    foreach (['imovel_matricula', 'imovel_cartorio', 'imovel_municipio', 'imovel_uf'] as $campo) {
        expect($this->fonte->aplicavelPara(alvoImovelFonte([$campo => ''])))->toBeFalse();
    }
});

/**
 * O guard que separa "pedido caro" de "pedido às cegas": sem cotação o emolumento sairia do NOSSO
 * saldo por um valor que ninguém conferiu, e ato registral não estorna.
 */
it('não se aplica quando o cartório não pôde ser cotado, mesmo com todos os campos', function () {
    $mock = $this->mock(\App\Services\Consultas\Cartorio\CotacaoRiDigital::class);
    $mock->shouldReceive('emolumento')->andReturn(null);
    // Lista de municípios vazia = "não sei quais existem". Nesse estado a mensagem NÃO pode
    // acusar o município de inexistente — o portal é que está fora. Ver CobrancaSemCotacaoTest
    // para o caminho oposto, em que a lista existe e o município realmente não está nela.
    $mock->shouldReceive('municipios')->andReturn([]);

    expect($this->fonte->aplicavelPara(alvoImovelFonte()))->toBeFalse()
        ->and($this->fonte->motivoIndisponivel(alvoImovelFonte()))->toContain('tabela de emolumentos');
});

it('cobra emolumento cotado, execução e taxa vigente ao centavo', function () {
    $this->mock(\App\Services\Consultas\Cartorio\CotacaoRiDigital::class)
        ->shouldReceive('emolumento')->andReturn(23.08);

    config(['planos.onr.taxas.registradores_matricula' => 15,
        'planos.onr.descontos.free' => 0]);
    $this->mock(\App\Services\Admin\ComercialParametroService::class)
        ->shouldReceive('valor')->with('custo_api_repasse_cartorio', 0.48)->andReturn(0.48);

    // Contrato vigente de 09/10: sem usuário, taxa do Gratuito; 23,08 + 0,48 + 15 = 38,56.
    // Fixar os parâmetros evita herdar configuração/cache de outras sessões de teste.
    expect($this->fonte->precoPara(alvoImovelFonte()))->toBe(38.56);
});

it('não se aplica só por ter CNPJ — o alvo é o imóvel', function () {
    expect($this->fonte->aplicavelPara(['tipo_pessoa' => 'PJ', 'cnpj' => '11222333000181']))->toBeFalse();
});

it('manda cartório como inteiro puro', function () {
    // "01º RI" é o rótulo da tela; o contrato exige inteiro, e o rótulo daria 607 FATURADO.
    $params = $this->fonte->params(alvoImovelFonte(['imovel_cartorio' => '01º']));

    expect($params['cartorio'])->toBe('1');
});

it('normaliza a UF para maiúsculo', function () {
    expect($this->fonte->params(alvoImovelFonte())['uf'])->toBe('SP');
});

it('usa finalidade 2 por padrão — investigação sobre o imóvel', function () {
    expect($this->fonte->params(alvoImovelFonte())['finalidade'])->toBe('2');
});

it('nunca declara titularidade sozinha', function () {
    // `3` afirma ao cartório que o solicitante é titular de direito real. Nem config nem valor
    // inválido podem produzir essa declaração — só o alvo, explicitamente.
    config()->set('consultas.registradores.finalidade_padrao', 3);
    expect($this->fonte->params(alvoImovelFonte())['finalidade'])->toBe('2');

    expect($this->fonte->params(alvoImovelFonte(['imovel_finalidade' => 9]))['finalidade'])->toBe('2');

    expect($this->fonte->params(alvoImovelFonte(['imovel_finalidade' => 3]))['finalidade'])->toBe('3');
});

it('leva a credencial do portal na chamada', function () {
    $params = $this->fonte->params(alvoImovelFonte());

    expect($params['email'])->toBe('conta@oficialdata.com.br')
        ->and($params)->not->toHaveKey('tipo_login');
});

it('manda tipo_login quando configurado — o caso da conta PJ', function () {
    config()->set('consultas.registradores.tipo_login', 'corporativo');

    expect($this->fonte->params(alvoImovelFonte()))->toHaveKey('tipo_login', 'corporativo');
});

it('não fica pronta sem credencial do portal', function () {
    config()->set('consultas.registradores.login', '');

    expect($this->fonte->pronta())->toBeFalse();
});

it('exige protocolo para abrir a etapa 2', function () {
    expect($this->fonte->extrairCorrelacao(['numero_pedido' => 'PED-1']))->toBe(['numero_pedido' => 'PED-1']);

    // Sem protocolo não dá para saber se o emolumento foi pago — vazio faz o motor tratar como falha.
    expect($this->fonte->extrairCorrelacao([]))->toBe([]);
});

it('só considera pronta a etapa 2 com conteúdo', function () {
    expect($this->fonte->mapearObter([])['pronta'])->toBeFalse();
    expect($this->fonte->mapearObter(['conteudo' => 'MATRÍCULA 123...'])['pronta'])->toBeTrue();
});

/**
 * Medido no pedido real VM030132758 (2026-08-11): o `download` devolve só `informacoes_conta` +
 * `site_receipt`, e o PDF é imagem escaneada. Se a fonte não carregar essa URL como `comprovante`,
 * o cliente paga R$ 23,08 de emolumento e recebe card sem documento nenhum.
 */
it('entrega o PDF do site_receipt como comprovante — a forma real do download', function () {
    $resultado = $this->fonte->mapearObter([
        'numero_pedido' => 'VM030132758',
        'site_receipt' => 'https://exemplo.test/matricula.pdf',
        'informacoes_conta' => ['normalizado_creditos' => 1.92],
    ]);

    expect($resultado['pronta'])->toBeTrue()
        // TOPO do bloco, não dentro de `dados`: é onde o arquivador e o link do card procuram.
        ->and($resultado['bloco']['comprovante'])->toBe('https://exemplo.test/matricula.pdf')
        ->and($resultado['bloco']['identificadores']['numero_pedido'])->toBe('VM030132758');
});

/**
 * Guard do erro real cometido em 2026-08-11: `comprovante` foi escrito dentro de `dados`, onde
 * `CertidaoPedidoService::finalizar()` e `comprovanteUrl()` não olham. O pedido seria pago, o card
 * renderizaria, e o PDF sumiria junto com a URL assinada.
 */
it('não esconde o comprovante dentro de dados — arquivador e card leem o topo', function () {
    $bloco = $this->fonte->mapearObter([
        'numero_pedido' => 'VM030132758',
        'site_receipt' => 'https://exemplo.test/matricula.pdf',
    ])['bloco'];

    expect($bloco)->toHaveKey('comprovante')
        ->and($bloco['dados'] ?? [])->not->toHaveKey('comprovante');
});

it('não considera pronta a etapa 2 que só traz informacoes_conta', function () {
    expect($this->fonte->mapearObter(['informacoes_conta' => ['normalizado_creditos' => 1.92]])['pronta'])
        ->toBeFalse();
});

/**
 * O aviso de fé pública é a informação mais cara de errar deste produto: quem leva a visualização
 * ao tabelião ou ao banco descobre no balcão que ela não vale. Ele MUDOU DE LUGAR em 2026-08-12 —
 * saiu da `mensagem` (itálico cinza no rodapé do card) para a nota didática do presenter, o bloco
 * azul. O teste segue o aviso, e não o campo: o que não pode é ele sumir da tela.
 */
it('avisa no resultado que a visualização não tem fé pública', function () {
    $bloco = $this->fonte->mapearObter(['conteudo' => 'MATRÍCULA 123...'])['bloco'];

    $card = app(\App\Services\Consultas\ResultadoDetalhePresenter::class)->blocos(
        new \App\Models\ConsultaResultado([
            'resultado_dados' => [
                'consultas_realizadas' => ['registradores_matricula'],
                'registradores_matricula' => $bloco,
            ],
            'status' => 'sucesso',
        ]),
    )[0];

    expect($card['nota'])->toContain('NÃO tem fé pública')
        ->and($card['nota'])->toContain('certidão de inteiro teor');
});

/**
 * O arquivo é a ENTREGA do pedido, não o recibo de uma consulta — o rótulo do botão diz isso.
 *
 * O verbo é VER, não "baixar": o clique abre o visualizador (modal no desktop, aba nativa no
 * celular). Prometer download e abrir uma prévia era o botão mentindo sobre si mesmo. O download
 * continua a um toque, no "Baixar" que `comprovante_entrega` liga ao lado.
 */
it('chama o arquivo de matrícula, não de comprovante', function () {
    $card = app(\App\Services\Consultas\ResultadoDetalhePresenter::class)->blocos(
        new \App\Models\ConsultaResultado([
            'resultado_dados' => [
                'consultas_realizadas' => ['registradores_matricula'],
                'registradores_matricula' => $this->fonte->mapearObter([
                    'site_receipt' => 'https://exemplo.test/matricula.pdf',
                ])['bloco'],
            ],
            'status' => 'sucesso',
        ]),
    )[0];

    expect($card['comprovante_rotulo'])->toBe('Ver matrícula (PDF)')
        ->and($card['comprovante_entrega'])->toBeTrue();
});

/**
 * Lote #774 (2026-09-25): o `matric/pedido` respondeu `200` com o protocolo, e a base carimbou
 * SUCESSO + `comprovante` com o `site_receipt` — que nesta etapa é um print da tela do portal. O
 * card disse "concluído" e o botão abriu esse print no lugar da matrícula até a etapa 2 chegar.
 */
it('a etapa 1 NÃO diz que a matrícula está pronta nem oferece o recibo do pedido', function () {
    $bloco = $this->fonte->normalizar([
        'code' => 200,
        'header' => ['requested_at' => '2026-09-25T16:06:44-03:00'],
        'data' => [[
            'numero_pedido' => 'VM030996113',
            'informacoes_conta' => ['creditos' => 'R$ 51,30'],
            'site_receipt' => 'https://storage/print-do-portal.html',
        ]],
    ], 'sucesso')['registradores_matricula'];

    expect($bloco['status_consulta'])->toBe('EM_EMISSAO')
        ->and($bloco)->not->toHaveKey('comprovante')
        ->and($bloco['identificadores']['numero_pedido'])->toBe('VM030996113')
        ->and($bloco['mensagem'])->toContain('VM030996113');
});
