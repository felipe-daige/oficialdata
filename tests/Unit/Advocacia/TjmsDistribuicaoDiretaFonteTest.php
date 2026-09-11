<?php

use App\Services\Consultas\Fontes\Advocacia\TjmsCivelDiretaFonte;
use App\Services\Consultas\Fontes\Advocacia\TjmsPedidoFonte;

/**
 * TJMS pelo SAJ lido por nós — caminho de execução da `certidao_tjms`, que hoje está construída e
 * NÃO liberada. Contrato medido em 2026-09-11: mesmos endpoints do TJSP, chave de captcha própria,
 * modelo 91 = "WEB - Ação Cível" (o que a vendida vende).
 */
beforeEach(function () {
    config()->set('advocacia.email_solicitante', 'certidoes@oficialdata.com.br');
    config()->set('advocacia.catchall_pedidos', true);
    config()->set('consultas.providers.saj_certidoes.portais.tjms', 'https://esaj.tjms.jus.br');
    config()->set('consultas.providers.saj_certidoes.protocolo_direto', false);
    config()->set('services.capsolver.key', 'chave-teste');
    config()->set('advocacia.fontes_publicas_liberadas', []);
});

$pjMs = fn () => ['tipo_pessoa' => 'PJ', 'documento' => '63112970000107', 'cnpj' => '63112970000107', 'razao_social' => 'F. D. D. SERVICOS LTDA', 'uf' => 'MS', 'municipio' => 'DOURADOS'];

test('pede o modelo 91 do TJMS, pelos endereços do TJMS', function () use ($pjMs) {
    $fonte = new TjmsCivelDiretaFonte;

    expect($fonte->chave())->toBe('certidao_tjms_direta')
        ->and($fonte->params($pjMs())['modelo'])->toBe('91')
        ->and($fonte->slug())->toBe('saj-certidoes/tjms/pedido')
        ->and($fonte->slugObter([]))->toBe('saj-certidoes/tjms/obter');
});

test('preço é do PRODUTO: o mesmo da vendida, e nunca zero', function () {
    expect((new TjmsCivelDiretaFonte)->custoCreditos())
        ->toBeGreaterThan(0.0)
        ->toBe((new TjmsPedidoFonte)->custoCreditos());
});

/** A vendida é MS-only e PJ-only; o caminho não muda o produto, então o recorte é o mesmo. */
test('mantém o recorte da vendida: só MS e só PJ', function () use ($pjMs) {
    $fonte = new TjmsCivelDiretaFonte;
    $pjSp = ['tipo_pessoa' => 'PJ', 'documento' => '19131243000197', 'cnpj' => '19131243000197', 'razao_social' => 'ACME LTDA', 'uf' => 'SP'];
    $pfMs = ['tipo_pessoa' => 'PF', 'documento' => '11144477735', 'cpf' => '11144477735', 'nome' => 'FULANO', 'uf' => 'MS'];

    expect($fonte->aplicavelPara($pjMs()))->toBeTrue()
        ->and($fonte->aplicavelPara($pjSp))->toBeFalse()
        ->and($fonte->motivoIndisponivel($pjSp))->toContain('Mato Grosso do Sul')
        ->and($fonte->aplicavelPara($pfMs))->toBeFalse();
});

test('liberar liga a conferência; o protocolo continua na chave própria', function () {
    $fonte = new TjmsCivelDiretaFonte;
    expect($fonte->pronta())->toBeFalse();

    config()->set('advocacia.fontes_publicas_liberadas', ['certidao_tjms_direta']);
    expect($fonte->pronta())->toBeTrue()
        ->and($fonte->protocoloPronto())->toBeFalse();

    config()->set('consultas.providers.saj_certidoes.protocolo_direto', true);
    expect($fonte->protocoloPronto())->toBeTrue();
});

/** A frase do TJMS é "feitos cíveis" — lida no PDF da certidão 596652, em 2026-09-11. */
test('a natureza do TJMS confere pela frase do próprio PDF', function () {
    $fonte = new TjmsCivelDiretaFonte;
    $certidao = fn (string $registros) => [
        'certidao_codigo' => '596652', 'nada_consta' => true, 'registros' => $registros,
        'documento_certidao' => '63112970000107', 'documento_consultado' => '63112970000107',
        'validade_dias' => 30, 'emissao_data' => '11/09/2026',
    ];

    expect($fonte->mapearObter($certidao('feitos cíveis'))['bloco']['status'])->toBe('Negativa')
        ->and($fonte->mapearObter($certidao('feitos criminais'))['bloco']['status'])->toBe('INDETERMINADO');
});

/** O TJMS imprime "validade de 30 dias" — é o que alimenta o alerta de vencimento. */
test('a validade declarada pelo documento vira data de validade', function () {
    $bloco = (new TjmsCivelDiretaFonte)->mapearObter([
        'certidao_codigo' => '596652', 'nada_consta' => true, 'registros' => 'feitos cíveis',
        'emissao_data' => '11/09/2026', 'validade_dias' => 30,
    ])['bloco'];

    expect($bloco['data_validade'])->toBe('11/10/2026');
});

/**
 * 🔴 Tribunal cujo PDF ninguém abriu não tem padrão de natureza, e inventar um faria TODA certidão
 * dele voltar INDETERMINADO. O default da base tem de deixar passar.
 */
test('tribunal sem padrão medido não inventa divergência', function () {
    $fonte = new class extends App\Services\Consultas\Fontes\Advocacia\SajDistribuicaoDiretaFonteBase
    {
        public function chave(): string
        {
            return 'certidao_tjxx_direta';
        }

        protected function tribunal(): string
        {
            return 'tjxx';
        }

        protected function modelo(): string
        {
            return '1';
        }
    };

    expect($fonte->mapearObter([
        'certidao_codigo' => 'XX-1', 'nada_consta' => true, 'registros' => 'FRASE QUE NINGUEM MEDIU AINDA',
    ])['bloco']['status'])->toBe('Negativa');
});

/**
 * A tela de resultado do TJMS imprime "Prazo máximo para liberação da Certidão  dias." com o número em
 * BRANCO (protocolo 10678723, 2026-09-11). Prometer prazo ao cliente seria inventar SLA de terceiro.
 */
test('etapa 1 aceita no TJMS fala do TJMS e não promete prazo', function () {
    $bloco = (new TjmsCivelDiretaFonte)->normalizar(['data' => [[
        'numero_pedido' => '10678723', 'pedido_data' => '11/09/2026', 'email_envio' => 'certidoes-aa5ecd8d@oficialdata.com.br',
    ]]], 'sucesso')['certidao_tjms_direta'];

    expect($bloco['mensagem'])->toContain('TJMS')
        ->not->toContain('TJSP')
        ->not->toMatch('/\d+\s+dias/u')
        ->and($bloco['certidao_codigo'])->toBe('10678723');
});
