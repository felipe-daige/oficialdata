<?php

use App\Services\Consultas\FonteRegistry;
use App\Support\RessalvaDeLeitura;

/**
 * A ressalva que muda a LEITURA de um resultado, e que por isso tem de sobreviver à compra.
 *
 * 🔴 O card não chega aos e-mails de entrega: eles recebem `chave` + `status`. Enquanto a ressalva
 * morava só no texto do chip, o e-mail dizia "Certidão Cível TJMG — Negativa" sobre um documento
 * que cobre uma das 298 comarcas do estado.
 */
it('lê as frases de leitura do próprio chip, na ordem do card', function () {
    expect(RessalvaDeLeitura::de('certidao_tjmg_civel'))
        ->toHaveCount(1)
        ->and(RessalvaDeLeitura::de('certidao_tjmg_civel')[0])->toContain('comarca pesquisada')
        // Duas metades, duas ressalvas.
        ->and(RessalvaDeLeitura::de('certidao_tjdft_especial'))->toHaveCount(2);
});

it('fonte sem ressalva de leitura devolve vazio, não inventa uma', function () {
    expect(RessalvaDeLeitura::de('cnd_federal'))->toBe([])
        ->and(RessalvaDeLeitura::de('chave_que_nao_existe'))->toBe([]);
});

it('🔴 sem documento entregue não há ressalva sobre o alcance dele', function (?string $status) {
    // INDISPONÍVEL não rodou, "Em andamento" ainda não saiu: explicar o alcance de uma certidão
    // que o cliente não tem é ruído.
    expect(RessalvaDeLeitura::paraDesfecho('certidao_tjmg_civel', $status))->toBe([]);
})->with([
    'indisponível' => 'INDISPONIVEL',
    'em andamento' => 'Em andamento',
    'sem status' => null,
    'vazio' => '',
]);

it('vale nos dois vereditos — uma positiva também é só daquela comarca', function (string $status) {
    expect(RessalvaDeLeitura::paraDesfecho('certidao_tjmg_civel', $status))->not->toBe([]);
})->with(['Negativa', 'Positiva', 'Positiva com efeitos de negativa', 'INDETERMINADO']);

it('🔴 a mesma palavra no rótulo não é a mesma ressalva — a frase é por FONTE', function () {
    // "Não é antecedente" no MPSP fala do Ministério Público; no TJSP, do atestado da SSP-SP.
    expect(RessalvaDeLeitura::de('certidao_mpsp_criminal')[0])->toContain('Ministério Público')
        ->and(RessalvaDeLeitura::de('certidao_tjsp_criminal'))->toContain(
            'Certidão do tribunal sobre ações distribuídas — não é o atestado de antecedentes da SSP-SP.'
        )
        // "Complementa a do SAJ" aparece numa cível e numa criminal.
        ->and(RessalvaDeLeitura::de('certidao_tjsp')[0])->toContain('cível')
        ->and(RessalvaDeLeitura::de('certidao_tjsp_criminal_eproc')[0])->toContain('criminal');
});

it('toda frase de leitura é curta e pertence a uma fonte registrada', function () {
    // Curta porque vai para um e-mail que o Gmail corta em ~102 KB, uma frase por fonte por alvo.
    $registradas = collect(app(FonteRegistry::class)->todas())->map->chave()->all();
    $total = 0;

    foreach ((array) config('advocacia.catalogo_fontes', []) as $chave => $meta) {
        foreach ((array) ($meta['especificidades'] ?? []) as $chip) {
            $frase = is_array($chip) ? trim((string) ($chip['leitura'] ?? '')) : '';

            if ($frase === '') {
                continue;
            }

            $total++;
            expect(mb_strlen($frase))->toBeLessThanOrEqual(140)
                ->and($registradas)->toContain($chave);
        }
    }

    expect($total)->toBeGreaterThanOrEqual(24);
});

it('🔴 todo complemento aponta para uma fonte REGISTRADA, e nunca para si mesma', function () {
    // O complemento é a fonte que cobre a lacuna que a ressalva nomeia. Chave errada no config
    // viraria um botão que leva a uma tela de seleção sem fonte marcada — pior que não ter botão.
    $registradas = collect(app(FonteRegistry::class)->todas())->map->chave()->all();
    $total = 0;

    foreach ((array) config('advocacia.catalogo_fontes', []) as $chave => $meta) {
        foreach ((array) ($meta['especificidades'] ?? []) as $chip) {
            $destino = is_array($chip) ? trim((string) ($chip['complemento'] ?? '')) : '';

            if ($destino === '') {
                continue;
            }

            $total++;
            expect($registradas)->toContain($destino)
                ->and($destino)->not->toBe($chave)
                // Complemento só existe onde há ressalva: é ela que explica o botão.
                ->and(trim((string) ($chip['leitura'] ?? '')))->not->toBe('');
        }
    }

    expect($total)->toBeGreaterThanOrEqual(10);
});

it('as famílias que a varredura de 2026-09-16 achou estão todas cobertas', function (string $chave) {
    expect(RessalvaDeLeitura::de($chave))->not->toBe([]);
})->with([
    'certidao_tjdft_civel', 'certidao_tjdft_falencia', 'certidao_tjdft_criminal', 'certidao_tjdft_especial',
    'certidao_tjmg_civel', 'certidao_tjmg_criminal',
    'certidao_tjsp_civel_2grau', 'certidao_tjsp_criminal_2grau',
    'certidao_tjsp', 'certidao_tjsp_criminal', 'certidao_tjsp_criminal_eproc',
    'certidao_mpsp_civel', 'certidao_mpsp_criminal',
    'certidao_tjrs_civel', 'certidao_tjrs_falencia',
    'certidao_tjal_civel', 'certidao_tjal_criminal', 'certidao_tjal_falencia',
]);
