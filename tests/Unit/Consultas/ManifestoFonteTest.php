<?php

use App\Services\Consultas\Dto\CndtConsultaV1;
use App\Services\Consultas\Dto\CndtResultadoV1;
use App\Services\Consultas\Manifesto\ManifestoCodigo;
use App\Services\Consultas\Manifesto\ManifestoFonte;

/**
 * `ManifestoFonte` — a declaração única de onde saem doc, OpenAPI, catálogo da vitrine, tabela de
 * erros e SLA (`docs/plataforma/rpa/contrato-fonte-comercial.md`). Piloto: a fonte `cndt` (F4).
 *
 * O que se prende: a serialização (`paraArray()`) não perde campo e desce nos códigos aninhados —
 * é ela que qualquer gerador de doc vai consumir.
 */
it('ManifestoCodigo carrega a regra de dinheiro junto do código', function () {
    $codigo = new ManifestoCodigo(
        codigo: 200,
        classe: 'sucesso',
        significado: 'certidão emitida',
        estorna: false,
        retenta: false,
    );

    expect($codigo->paraArray())->toBe([
        'codigo' => 200,
        'classe' => 'sucesso',
        'significado' => 'certidão emitida',
        'estorna' => false,
        'retenta' => false,
    ]);
});

it('ManifestoFonte::paraArray() serializa tudo — inclusive os códigos aninhados', function () {
    $manifesto = new ManifestoFonte(
        chave: 'cndt',
        versao: 'v1',
        nomePublico: 'Certidão Negativa de Débitos Trabalhistas (CNDT)',
        orgao: 'Tribunal Superior do Trabalho — CSJT',
        descricao: 'Emite a CNDT em nome de um CPF/CNPJ direto do portal do TST.',
        jurisdicao: ['BR'],
        entradaDto: CndtConsultaV1::class,
        saidaDto: CndtResultadoV1::class,
        codigos: [
            new ManifestoCodigo(200, 'sucesso', 'certidão emitida', false, false),
            new ManifestoCodigo(613, 'retry', 'captcha não resolvido no teto de tentativas', true, true),
        ],
        marcadores: ['retry-bounded: reemissão é grátis na origem; cada tentativa custa 1 solve', 'síncrona (~13 s p50)'],
        latenciaP50Segundos: 13,
        latenciaP95Segundos: null,
        exemplo: 'assets-privados/referencias/cndt/cndt-v1-exemplo.json',
    );

    expect($manifesto->paraArray())->toBe([
        'chave' => 'cndt',
        'versao' => 'v1',
        'nome_publico' => 'Certidão Negativa de Débitos Trabalhistas (CNDT)',
        'orgao' => 'Tribunal Superior do Trabalho — CSJT',
        'descricao' => 'Emite a CNDT em nome de um CPF/CNPJ direto do portal do TST.',
        'jurisdicao' => ['BR'],
        'entrada_dto' => CndtConsultaV1::class,
        'saida_dto' => CndtResultadoV1::class,
        'codigos' => [
            ['codigo' => 200, 'classe' => 'sucesso', 'significado' => 'certidão emitida', 'estorna' => false, 'retenta' => false],
            ['codigo' => 613, 'classe' => 'retry', 'significado' => 'captcha não resolvido no teto de tentativas', 'estorna' => true, 'retenta' => true],
        ],
        'marcadores' => ['retry-bounded: reemissão é grátis na origem; cada tentativa custa 1 solve', 'síncrona (~13 s p50)'],
        'latencia_p50_segundos' => 13,
        'latencia_p95_segundos' => null,
        'exemplo' => 'assets-privados/referencias/cndt/cndt-v1-exemplo.json',
    ]);
});
