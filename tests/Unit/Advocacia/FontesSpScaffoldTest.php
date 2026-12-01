<?php

use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\Fontes\Advocacia\CadeProcessosFonte;
use App\Services\Consultas\Fontes\Advocacia\CarfProcessoFonte;
use App\Services\Consultas\Fontes\Advocacia\CnjSeeuProcessosFonte;
use App\Services\Consultas\Fontes\Advocacia\ComprotProcessoFonte;
use App\Services\Consultas\Fontes\Advocacia\CvmProcessoAdministrativoFonte;
use App\Services\Consultas\Fontes\Advocacia\IcijOffshoreLeaksFonte;
use App\Services\Consultas\Fontes\Advocacia\MpSpInqueritoCivilFonte;
use App\Services\Consultas\Fontes\Advocacia\MteCertidaoDebitosFonte;
use App\Services\Consultas\Fontes\Advocacia\OfacSancoesFonte;
use App\Services\Consultas\Fontes\Advocacia\OnuSancoesFonte;
use App\Services\Consultas\Fontes\Advocacia\PgeSpCndtFonte;
use App\Services\Consultas\Fontes\Advocacia\PgeSpDividaAtivaFonte;
use App\Services\Consultas\Fontes\Advocacia\PrefSpCadinFonte;
use App\Services\Consultas\Fontes\Advocacia\PrefSpDividaAtivaFonte;
use App\Services\Consultas\Fontes\Advocacia\PrefSpValorReferenciaFonte;
use App\Services\Consultas\Fontes\Advocacia\SitTrabalhoEscravoFonte;

beforeEach(function () {
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'test-token');
    config()->set('advocacia.fontes_publicas_liberadas', []);
});

dataset('fontes SP gated com classe', [
    [MteCertidaoDebitosFonte::class, 'mte_certidao_debitos', 'mte/certidao-debitos'],
    [SitTrabalhoEscravoFonte::class, 'sit_trabalho_escravo', 'sit/trabalho-escravo'],
    [PrefSpDividaAtivaFonte::class, 'pref_sp_divida_ativa', 'pref/sp/sao-paulo/divida-ativa'],
    [PrefSpCadinFonte::class, 'pref_sp_cadin', 'pref/sp/sao-paulo/cadin'],
    [MpSpInqueritoCivilFonte::class, 'mp_sp_inquerito_civil', 'mp/sp/inquerito-civil'],
    [PgeSpDividaAtivaFonte::class, 'pge_sp_divida_ativa', 'pge/sp/divida-ativa'],
    [PgeSpCndtFonte::class, 'pge_sp_cndt', 'pge/sp/cndt'],
    [CarfProcessoFonte::class, 'carf_processo', 'carf/processo'],
    [ComprotProcessoFonte::class, 'comprot_processo', 'comprot/processo'],
    [CadeProcessosFonte::class, 'cade_processos', 'cade/processos'],
    [CvmProcessoAdministrativoFonte::class, 'cvm_processo_administrativo', 'cvm/processo-administrativo'],
    [CnjSeeuProcessosFonte::class, 'cnj_seeu_processos', 'cnj/seeu/processos'],
    [OfacSancoesFonte::class, 'ofac_sancoes', 'ofac/sancoes'],
    [OnuSancoesFonte::class, 'onu_sancoes', 'onu/sancoes'],
    [IcijOffshoreLeaksFonte::class, 'icij_offshore_leaks', 'icij/offshore-leaks'],
    // Fonte de DADO (não veredito): mesmo contrato de gate — registrada, em manutenção,
    // não selecionável e não cobrável até a liberação explícita da chave.
    [PrefSpValorReferenciaFonte::class, 'pref_sp_valor_referencia', 'pref/sp/sao-paulo/valor-ref'],
]);

test('cada scaffold com classe fica registrado, em manutencao, nao selecionavel e nao cobravel', function (
    string $classe,
    string $chave,
    string $slug,
) {
    $fonte = new $classe;
    $registry = app(FonteRegistry::class);
    $catalogo = app(CatalogoFontesAvulsas::class);
    $itens = collect($catalogo->grupos())->flatMap(fn (array $grupo) => $grupo['fontes']);
    $item = $itens->firstWhere('chave', $chave);
    $selecionaveis = array_values(array_intersect([$chave], $catalogo->chavesDisponiveis()));

    expect($fonte->chave())->toBe($chave)
        ->and($fonte->slug())->toBe($slug)
        ->and($fonte->pronta())->toBeFalse()
        ->and($registry->get($chave))->toBeInstanceOf($classe)
        ->and($itens->where('chave', $chave))->toHaveCount(1)
        ->and($item)->not->toBeNull()
        ->and($item['em_manutencao'])->toBeTrue()
        ->and($item['selecionavel'])->toBeFalse()
        ->and($selecionaveis)->toBe([])
        ->and($catalogo->precoSelecao($selecionaveis))->toBe(0.0);
})->with('fontes SP gated com classe');

test('catalogo nao aceita fonte sem integracao escrita', function () {
    // As 36 entradas "só vitrine" (e-CAC, JUCESP, IPTU SP, cartórios) foram REMOVIDAS em
    // 2026-07-28: prometiam consulta que ninguém conseguia comprar. Este guard impede a
    // reintrodução — fonte entra no catálogo junto com a classe, nunca antes.
    //
    // Exceção pedida pelo Felipe em 30/11/2026: os dezenove produtos do ONR entram "Em breve".
    // A lista é LITERAL: chave nova sem classe continua reprovando, e chave que ganhar a classe sai daqui.
    $emBrevePedidas = [
        'registradores_pesquisa_qualificada', 'registradores_certidao_onus', 'registradores_certidao_vintenaria',
        'registradores_certidao_transcricao', 'registradores_documento_arquivado', 'registradores_monitor_registral',
        'registradores_eprotocolo', 'pesquisa_previa_nacional', 'cnib_indisponibilidade',
        'registradores_certidao_propriedade',
        'registradores_certidao_pacto',
        'registradores_certidao_condominio',
        'registradores_certidao_livro3_garantias',
        'registradores_certidao_livro3_auxiliar',
        'registradores_certidao_agronegocio',
        'registradores_certidao_quesitos',
        'registradores_certidao_negativa_penhor',
        'registradores_certidao_usucapiao',
        'registradores_certidao_situacao_juridica',
    ];
    $registry = app(FonteRegistry::class);
    $orfas = collect(app(CatalogoFontesAvulsas::class)->grupos())
        ->flatMap(fn (array $grupo) => $grupo['fontes'])
        ->pluck('chave')
        ->reject(fn (string $chave) => $registry->get($chave) !== null)
        ->values();

    expect($orfas->all())->toBe($emBrevePedidas);
});
