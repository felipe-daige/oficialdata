<?php

use App\Services\Consultas\Fontes\Advocacia\CeafFonte;
use App\Services\Consultas\PortalTransparencia\EndpointCgu;
use App\Services\Consultas\PortalTransparencia\PortalTransparenciaTradutor;
use App\Services\Consultas\Providers\PortalTransparenciaProvider;
use Illuminate\Support\Facades\Http;

/**
 * CEAF (Cadastro de Expulsões da Administração Federal) — 5ª fonte da família do Portal da
 * Transparência, que tinha ficado de fora da migração de 2026-09-04.
 *
 * 🔴 **Achado no recon (2026-09-04, sem CPF de terceiro nenhum):** a API mascara o CPF mesmo no
 * item POSITIVO (`pessoa.cpfFormatado` = `"***.435.151-**"`) — confirmado puxando a página pública
 * SEM filtro (`GET /ceaf?pagina=1`), nunca com CPF de uma pessoa específica. Isso quebra o guard
 * padrão da família (`itemBateComAlvo` comparando dígito a dígito): não dá pra conferir o CPF
 * INTEIRO, só o miolo (dígitos 4-9) que a máscara deixa visível. `cpfMascaradoBate()` no provider
 * faz esse match parcial — é a única verificação possível sem o CPF completo na origem.
 *
 * Fixture real: `tests/Fixtures/Consultas/portal-transparencia/ceaf-positivo.json` (1 item, dado
 * já público — nome + CPF mascarado + punição —, capturado do recon sem filtro).
 */
beforeEach(function () {
    config([
        'consultas.providers.portal_transparencia.base_url' => 'https://api.portaldatransparencia.gov.br/api-de-dados',
        'consultas.providers.portal_transparencia.api_key' => 'chave-de-teste',
        'consultas.providers.portal_transparencia.max_registros' => 2000,
        'consultas.fontes.ceaf' => 1.00,
        'consultas.ceaf_provider' => 'infosimples',
        'advocacia.fontes_publicas_liberadas' => [],
    ]);
});

it('EndpointCgu mapeia o slug do CEAF com o param cpfSancionado', function () {
    $e = EndpointCgu::deSlug('portal-transparencia/ceaf');

    expect($e)->not->toBeNull();
    expect($e->path())->toBe('ceaf');
    expect($e->paramAlvo())->toBe('cpfSancionado');
    expect($e->chaveFonte())->toBe('ceaf');
});

/** CPF sintético cujo "miolo" (dígitos 4-9) bate com a máscara da fixture: ***.435.151-**. */
function cpfQueBateNaMascaraCeaf(): string
{
    return '11143515122';
}

it('provider: item com CPF mascarado que bate no miolo vira Positiva', function () {
    $doc = cpfQueBateNaMascaraCeaf();
    $itens = json_decode(file_get_contents(base_path('tests/Fixtures/Consultas/portal-transparencia/ceaf-positivo.json')), true);

    // '*' (não só pagina=1): com 1 item só a página 2 repete a mesma coisa, e o guard de página
    // duplicada (mesma origem, mesmo hash) é o que encerra a varredura.
    Http::fake(['*' => Http::response($itens, 200)]);

    $r = (new PortalTransparenciaProvider)->consultar('portal-transparencia/ceaf', ['cpf' => $doc]);

    expect($r->status)->toBe('sucesso');
    expect($r->raw['data_count'])->toBe(1);
});

it('provider: CPF que NÃO bate no miolo → fatal 422, nunca Positiva', function () {
    $itens = json_decode(file_get_contents(base_path('tests/Fixtures/Consultas/portal-transparencia/ceaf-positivo.json')), true);

    Http::fake(['*' => Http::response($itens, 200)]);

    $r = (new PortalTransparenciaProvider)->consultar('portal-transparencia/ceaf', ['cpf' => '52998224725']);

    expect($r->status)->toBe('fatal');
    expect($r->httpCode)->toBe(422);
    expect($r->billable)->toBeFalse();
});

it('provider: nada consta na página 1 → nao_encontrado', function () {
    Http::fake(['*' => Http::response([], 200)]);

    $r = (new PortalTransparenciaProvider)->consultar('portal-transparencia/ceaf', ['cpf' => cpfQueBateNaMascaraCeaf()]);

    expect($r->status)->toBe('nao_encontrado');
    expect($r->billable)->toBeFalse();
});

it('provider: CNPJ (14 díg) no CEAF → fatal 422 (base é PF-only)', function () {
    $r = (new PortalTransparenciaProvider)->consultar('portal-transparencia/ceaf', ['cnpj' => '26427482000154']);

    expect($r->status)->toBe('fatal');
});

it('usa o param cpfSancionado, nunca codigoSancionado nem cnpjSancionado', function () {
    Http::fake(['*' => Http::response([], 200)]);
    (new PortalTransparenciaProvider)->consultar('portal-transparencia/ceaf', ['cpf' => cpfQueBateNaMascaraCeaf()]);

    Http::assertSent(fn ($req) => str_contains($req->url(), 'cpfSancionado='.cpfQueBateNaMascaraCeaf())
        && ! str_contains($req->url(), 'codigoSancionado')
        && ! str_contains($req->url(), 'cnpjSancionado'));
});

it('tradutor: fixture real do CEAF vira registro com nome/tipo/órgão/processo', function () {
    $itens = json_decode(file_get_contents(base_path('tests/Fixtures/Consultas/portal-transparencia/ceaf-positivo.json')), true);
    $env = (new PortalTransparenciaTradutor)->paraEnvelope('portal-transparencia/ceaf', $itens, cpfQueBateNaMascaraCeaf());

    expect($env['data_count'])->toBe(1);
    $reg = $env['data'][0];
    expect($reg['nome_informado'])->toBe('MARIA DE FATIMA PEREIRA');
    expect($reg['tipo'])->toBe('Demissão');
    expect($reg['orgao'])->toBe('MINISTÉRIO DA JUSTIÇA E SEGURANÇA PÚBLICA');
    expect($reg['processo'])->toBe('08620.153919/2015-02');
    expect($reg['fundamentacao_legal'])->toContain('ABANDONO DE CARGO');
});

it('CeafFonte: provider() segue o flip', function () {
    expect((new CeafFonte)->provider())->toBe('infosimples');
    config(['consultas.ceaf_provider' => 'portal_transparencia']);
    expect((new CeafFonte)->provider())->toBe('portal_transparencia');
});

it('CeafFonte: pronta() no ramo nativo exige chave E validadaParaPublico (fonte inteiramente nova)', function () {
    config(['consultas.ceaf_provider' => 'portal_transparencia']);

    expect((new CeafFonte)->pronta())->toBeFalse(); // sem fontes_publicas_liberadas

    config(['advocacia.fontes_publicas_liberadas' => ['ceaf']]);
    expect((new CeafFonte)->pronta())->toBeTrue();

    config(['consultas.providers.portal_transparencia.api_key' => '']);
    expect((new CeafFonte)->pronta())->toBeFalse(); // sem chave
});

it('seam: fixture real do CEAF → tradutor → CeafFonte::normalizar produz Positiva com o registro', function () {
    config(['consultas.ceaf_provider' => 'portal_transparencia']);
    $itens = json_decode(file_get_contents(base_path('tests/Fixtures/Consultas/portal-transparencia/ceaf-positivo.json')), true);
    $env = (new PortalTransparenciaTradutor)->paraEnvelope('portal-transparencia/ceaf', $itens, cpfQueBateNaMascaraCeaf());

    $bloco = (new CeafFonte)->normalizar($env, 'sucesso')['ceaf'];

    expect($bloco['status'])->toBe('Positiva');
    expect($bloco['total_registros'])->toBe(1);
});
