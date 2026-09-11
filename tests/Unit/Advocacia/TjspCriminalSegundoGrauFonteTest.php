<?php

use App\Services\Consultas\Contracts\FonteEntregaEmail;
use App\Services\Consultas\Fontes\Advocacia\TjspCriminalSegundoGrauFonte;
use App\Support\EmailPedidoCertidao;

beforeEach(function () {
    config()->set('advocacia.fontes_publicas_liberadas', ['certidao_tjsp_criminal_2grau']);
    config()->set('advocacia.catchall_pedidos', true);
});

test('identidade: é a certidão criminal de 2º grau do TJSP, por requerimento em e-mail', function () {
    $f = new TjspCriminalSegundoGrauFonte;

    expect($f->chave())->toBe('certidao_tjsp_criminal_2grau')
        ->and($f->provider())->toBe('requerimento_email')
        ->and($f)->toBeInstanceOf(FonteEntregaEmail::class);
});

test('aceita PF e PJ — o TJSP publica um modelo de requerimento para cada', function () {
    // 🔴 Declarar mais estreito que a origem faz a fonte SUMIR da vitrine sem erro e sem log
    // (memory feedback-aceitapessoa-mais-estreito-que-a-origem). Os dois `.doc` foram medidos
    // em 2026-09-10: `Req-Certidao-Criminal-SegundaInstancia-PF.doc` e `-PJ.doc`, ambos HTTP 200.
    expect((new TjspCriminalSegundoGrauFonte)->aceitaPessoa())->toEqualCanonicalizing(['PF', 'PJ']);
});

test('custa o padrão da certidão de robô próprio e não gasta provedor', function () {
    // Origem R$ 0,00 ("sem custas") e nenhuma chamada paga: mesma conta da MPSP.
    expect((new TjspCriminalSegundoGrauFonte)->custoCreditos())->toBe(1.00);
});

test('params leva o endereço ÚNICO do pedido, sobre o catch-all', function () {
    $f = new TjspCriminalSegundoGrauFonte;

    $params = $f->params(['tipo_pessoa' => 'PJ', 'documento' => '63112970000107', 'razao_social' => 'ACME LTDA']);

    expect($params['cnpj'])->toBe('63112970000107')
        ->and($params['razao_social'])->toBe('ACME LTDA')
        ->and(EmailPedidoCertidao::ehSubEndereco($params['email_envio']))->toBeTrue();
});

test('o MESMO alvo recebe o MESMO endereço nas duas chamadas do ciclo', function () {
    // 🔴 `EmailPedidoCertidao::gerar()` sorteia a cada chamada. Sem memo por documento, o endereço
    // que vai IMPRESSO no requerimento seria diferente do que fica em `correlacao.email_envio` —
    // a certidão chegaria num endereço que o ingestor não conhece e o pedido expiraria estornando
    // o cliente. Mesma trava do `TjspDistribuicaoFonteBase::$emailPorDocumento`.
    $f = new TjspCriminalSegundoGrauFonte;
    $alvo = ['tipo_pessoa' => 'PJ', 'documento' => '63112970000107'];

    expect($f->params($alvo)['email_envio'])->toBe($f->params($alvo)['email_envio']);
});

test('correlacaoEmail devolve o endereço que foi impresso no requerimento', function () {
    $f = new TjspCriminalSegundoGrauFonte;
    $alvo = ['tipo_pessoa' => 'PJ', 'documento' => '63112970000107'];

    $impresso = $f->params($alvo)['email_envio'];

    // É por este campo que o `CertidaoEmailIngestor` casa o e-mail do DEPRO com o pedido
    // (`->where('correlacao->email_envio', $endereco)`).
    expect($f->correlacaoEmail($alvo, [])['email_envio'])->toBe($impresso)
        ->and($f->correlacaoEmail($alvo, [])['orgao'])->toBe('tjsp_depro_2g')
        ->and($f->correlacaoEmail($alvo, [])['documento'])->toBe('63112970000107');
});

test('correlacaoEmail prefere o eco do provider ao memo local', function () {
    // O memo é rede de segurança; a verdade é o que a etapa 1 devolveu.
    $f = new TjspCriminalSegundoGrauFonte;
    $alvo = ['tipo_pessoa' => 'PJ', 'documento' => '63112970000107'];
    $f->params($alvo);

    $bloco = ['email_envio' => 'certidoes-deadbeef@oficialdata.com.br'];

    expect($f->correlacaoEmail($alvo, $bloco)['email_envio'])->toBe('certidoes-deadbeef@oficialdata.com.br');
});

test('sem documento do alvo não há correlação — pedido que não volta não se cria', function () {
    expect((new TjspCriminalSegundoGrauFonte)->correlacaoEmail(['tipo_pessoa' => 'PJ'], []))->toBe([]);
});

test('o prazo tem folga sobre os 5 dias ÚTEIS que o TJSP promete', function () {
    // 🔴 O requerimento diz "5 dias, contados a partir do primeiro dia útil do recebimento".
    // 5 úteis atravessam pelo menos um fim de semana; gravar 5 CORRIDOS faria o pedido falhar e
    // estornar enquanto a certidão ainda estava sendo emitida. Mesma lição do prazo da CETESB.
    expect((new TjspCriminalSegundoGrauFonte)->prazoEmailDias())->toBeGreaterThanOrEqual(10);
});

test('a etapa 1 deixa o pedido EM EMISSÃO, nunca "concluído"', function () {
    $f = new TjspCriminalSegundoGrauFonte;

    $bloco = $f->normalizar(['data' => [['protocolo_interno' => 'RQ-X', 'email_envio' => 'certidoes-abc@x.com']]]);
    $dados = $bloco['certidao_tjsp_criminal_2grau'];

    // `status = Em andamento` é o GATE que faz o `ProcessarConsultaJob` (l. 1329) criar o pedido
    // de trilha e-mail; `status_consulta = EM_EMISSAO` é o que dá painel de acompanhamento ao card.
    expect($dados['status'])->toBe(\App\Support\CertidaoBadge::STATUS_EM_ANDAMENTO)
        ->and($dados['status_consulta'])->toBe('EM_EMISSAO')
        // O endereço do pedido volta no bloco para o job repassá-lo a `correlacaoEmail`.
        ->and($dados['email_envio'])->toBe('certidoes-abc@x.com');
});

test('a fonte só vende com a chave liberada', function () {
    config()->set('advocacia.fontes_publicas_liberadas', []);

    expect((new TjspCriminalSegundoGrauFonte)->pronta())->toBeFalse();
});

test('a fonte sabe onde ficam os modelos e para onde o requerimento vai', function () {
    // Constantes, não roteiro de operador: quem manda o e-mail é o `RequerimentoEmailProvider`.
    expect(TjspCriminalSegundoGrauFonte::PASTA_MODELOS)->toContain('CertidoesSegundaInstancia')
        ->and(TjspCriminalSegundoGrauFonte::CAIXA_DEPRO)->toBe('certidao2instancia@tjsp.jus.br');
});

test('tjsp.jus.br está na allowlist do inbox — sem isso a certidão cai em quarentena', function () {
    // 🔴 Regressão cara e SILENCIOSA: o `CertidaoEmailIngestor` quarentena todo remetente fora da
    // allowlist. Sem `tjsp.jus.br` a certidão do DEPRO nunca fecha o pedido, ele expira no prazo e
    // o cliente é estornado — exatamente o buraco que `config/advocacia.php:865` descreve para as
    // fontes de óbito.
    expect(config('consultas.inbox.remetentes_permitidos'))->toContain('tjsp.jus.br');
});
