<?php

use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Api\CatalogoApisProprias;
use App\Services\Api\EspecificacaoOnrEmBreve;
use App\Support\Onr\TabelaPublicaOnr;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

// Os portões vivem no `.env`, que o app-test herda da produção (lá estão abertos desde 05/12/2026): fechados aqui.
beforeEach(function () {
    config(['consultas.registradores.qualificada.habilitado' => false, 'consultas.registradores.previa_nacional.habilitado' => false,
        'consultas.registradores.monitor.habilitado' => false, 'consultas.registradores.eprotocolo.habilitado' => false,
        'consultas.registradores.certidoes_tipo.fechadas' => ['registradores_certidao_usucapiao']]);
});

function specsOnrEmBreve(): array
{
    return array_filter(app(CatalogoApisProprias::class)->todas(), fn ($s) => $s instanceof EspecificacaoOnrEmBreve);
}

it('os produtos do ONR ainda sem API são documentação, sem endpoint e sem preço', function () {
    $specs = specsOnrEmBreve();

    // Eram dezenove em 30/11/2026; as treze certidões por tipo ganharam API em 05/12/2026 (`EspecificacaoCertidaoRiTipo`).
    expect(array_keys($specs))->toBe([
        'pesquisa-qualificada', 'monitor-registral', 'protocolo-eletronico', 'pesquisa-previa-nacional', 'indisponibilidade-de-bens',
        'certidao-usucapiao',
    ]);

    foreach ($specs as $slug => $spec) {
        expect($spec->integravel())->toBeFalse()
            ->and(array_filter($spec->precos(), fn ($p) => $p !== null))->toBe([])
            ->and(json_encode([$spec->descricao(), $spec->notas(), $spec->resumo()], JSON_UNESCAPED_UNICODE))->not->toContain('—');
        $this->postJson('/v1/consultas/'.$slug, $spec->exemploRequisicao())->assertNotFound();
    }
});

it('o card da vitrine nasce em breve, não selecionável, com preço previsto só quando a taxa está decidida', function () {
    $porChave = collect(app(CatalogoFontesAvulsas::class)->grupos())->flatMap(fn ($g) => $g['fontes'])->keyBy('chave');

    foreach (specsOnrEmBreve() as $spec) {
        $card = $porChave[$spec->chaveFonte()] ?? null;
        // Preço previsto desde 02/12/2026 (Felipe): taxa decidida + menor emolumento medido.
        $previsto = \App\Support\Onr\PrecoPrevistoOnr::paraVitrine($spec->chaveFonte(), null);
        expect($card)->not->toBeNull($spec->chaveFonte())
            ->and($card['estado'])->toBe('em_breve')
            ->and($card['selecionavel'])->toBeFalse()
            ->and($card['preco_sob_consulta'])->toBe($previsto === null)
            ->and($card['preco_previsto'] ?? null)->toBe($previsto['texto'] ?? null);
    }
});

it('a tabela pública nunca publica zero como valor', function () {
    $certidoes = array_column(\App\Services\Api\EspecificacaoOnrCertidaoEmBreve::TIPOS, 'servico');
    foreach (['pesquisa_qualificada', 'monitor_registral', 'certidao_onus', 'certidao_vintenaria', 'certidao_transcricao', 'certidao_documento_arquivado', ...$certidoes] as $servico) {
        $texto = implode(' ', TabelaPublicaOnr::frases($servico));
        expect($texto)->toContain('R$ ')->not->toContain('R$ 0,00');
    }

    expect(TabelaPublicaOnr::frases('eprotocolo'))->toBeNull()
        ->and(implode(' ', TabelaPublicaOnr::frases('pesquisa_qualificada')))->toContain('SP R$ 7,62')->toContain('Sem valor publicado: MA');
});

it('a indisponibilidade não promete consultar terceiro nem pede certificado', function () {
    $spec = app(CatalogoApisProprias::class)->porSlug('indisponibilidade-de-bens');

    expect(implode(' ', $spec->descricao()))->toContain('não está disponível na origem')
        ->and(array_column($spec->parametros(), 'nome'))->toBe(['cpf_cnpj', 'relatorio_hash']);
});
