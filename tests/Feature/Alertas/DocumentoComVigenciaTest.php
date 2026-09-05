<?php

use App\Services\Consultas\FonteRegistry;

/**
 * Gate do registro canônico `certidoes` (`ProcessarConsultaJob`).
 *
 * Era `instanceof FonteCertidaoInfoSimples`, e errava nas duas pontas: incluía as fontes de LISTA
 * (que herdam daquela classe só pelo shape textual do badge) e excluía a licença sanitária, que é
 * documento com prazo. Em produção `tjsp_primeiro_grau` — pesquisa processual, status "Positiva" —
 * estava em `certidoes`; só não virou alerta de vencimento porque `valida_ate` ficou nulo.
 */
it('pesquisa processual e listas de apontamento NAO entram no registro de certidoes', function () {
    $registry = app(FonteRegistry::class);
    $listas = [];

    foreach ($registry->todas() as $chave => $fonte) {
        if ($fonte instanceof \App\Services\Consultas\Fontes\FonteListaInfoSimples) {
            $listas[$chave] = $fonte->documentoComVigencia();
        }
    }

    // Relação de apontamentos não tem prazo e ninguém a "renova".
    expect($listas)->not->toBeEmpty()
        ->and(array_keys(array_filter($listas)))->toBe([]);
});

it('certidao emitida continua entrando no registro', function () {
    $registry = app(FonteRegistry::class);

    foreach (['cnd_federal', 'cndt', 'crf_fgts'] as $chave) {
        $fonte = $registry->todas()[$chave] ?? null;
        expect($fonte)->not->toBeNull("fonte {$chave} sumiu do registry")
            ->and($fonte->documentoComVigencia())->toBeTrue("{$chave} deixou de registrar certidão");
    }
});

it('licenca sanitaria entra no registro e traduz o vencimento da origem', function () {
    $fonte = app(FonteRegistry::class)->todas()['sivisa_sp'] ?? null;

    expect($fonte)->not->toBeNull()
        ->and($fonte->documentoComVigencia())->toBeTrue();

    $bloco = $fonte->blocoCertidao([
        'identificadores' => ['numero_licenca' => '354560501-472-000113-1-2'],
        'dados' => ['situacao_licenca' => 'DEFERIDO', 'vencimento' => '31/12/2026'],
        'comprovante_arquivo' => 'comprovantes/9/sivisa.pdf',
        'licenca_vencida' => false,
    ]);

    expect($bloco['status'])->toBe('DEFERIDO')
        ->and($bloco['data_validade'])->toBe('31/12/2026')
        ->and($bloco['certidao_codigo'])->toBe('354560501-472-000113-1-2')
        ->and($bloco['comprovante_arquivo'])->toBe('comprovantes/9/sivisa.pdf')
        // `status` NÃO pode vazar para o bloco exibido: fonte de DADO não emite veredito, e um
        // `status` no topo faria o presenter pintar badge de certidão.
        ->and($fonte->normalizar(['code' => 200, 'data' => [[]]], 'sucesso'))->not->toHaveKey('status');
});

it('licenca sem situacao nao vira registro', function () {
    $fonte = app(FonteRegistry::class)->todas()['sivisa_sp'];

    expect($fonte->blocoCertidao(['dados' => ['vencimento' => '31/12/2026']]))->toBe([]);
});

/**
 * 🔴 Licença NÃO vigente não é documento em mãos, e por isso não entra em `certidoes`.
 *
 * O `CertidaoRegistro` só recusa o vocabulário DELE (INDISPONIVEL/NAO_ENCONTRADA/INDETERMINADO/
 * EM ANDAMENTO) e o detector de vencimento só exclui 'Positiva' — nenhum dos dois conhece o
 * vocabulário do SIVISA. Sem a whitelist da fonte, uma licença CANCELADA virava registro e o
 * alerta pedia "Renove antes do vencimento" para um documento que não existe mais.
 */
it('licenca que nao esta vigente nao vira registro (nem alerta de renovacao)', function () {
    $fonte = app(FonteRegistry::class)->todas()['sivisa_sp'];

    $bloco = fn (string $situacao) => $fonte->blocoCertidao([
        'identificadores' => ['numero_licenca' => '354560501-472-000113-1-2'],
        'dados' => ['situacao_licenca' => $situacao, 'vencimento' => '31/12/2026'],
    ]);

    expect($bloco('CANCELADA'))->toBe([])
        ->and($bloco('INDEFERIDO'))->toBe([])
        // Valor que o contrato da origem nunca mostrou também fica de fora: whitelist, não
        // blocklist — inventar o enum da origem é o que a regra do projeto proíbe.
        ->and($bloco('SITUACAO QUE NINGUEM VIU AINDA'))->toBe([])
        // E a vigente continua passando, insensível a caixa e espaço.
        ->and($bloco('  deferido ')['status'])->toBe('deferido');
});
