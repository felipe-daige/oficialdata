<?php

use App\Models\User;
use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Consultas\FonteRegistry;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * Toda fonte de órgão oficial tem a marca do órgão.
 *
 * 🔴 **O defeito é recorrente, e por isso vira teste.** Fonte nova entra no catálogo e ninguém
 * lembra de pôr a linha em `config('orgaos.por_fonte')`: o card sai com a placa de sigla no lugar do
 * brasão, e nada fica vermelho. Aconteceu com as criminais do TJSP (2026-09-10) e com 29 fontes de
 * uma vez em 2026-09-14 — achadas imprimindo o catálogo comercial, onde 33 de 143 apareciam sem
 * marca. É o mesmo desenho de `EsferaFonteTest`: a cobertura quebra o teste, não a tela.
 *
 * A marca mora num lugar só e é lida por quatro: a vitrine (`/app/consultas`), a investigação
 * (`InvestigacaoController` → `investigacao.js`), a página pública `/apis` e o PDF comercial.
 */
function semMarcaPermitidas(): array
{
    return [
        // Multi-origem: 27 SEFAZ e 5.570 prefeituras não têm brasão possível, e a marca da casa
        // daria a mesma arte a CND Estadual, CND Municipal e Análise Fiscal.
        'cnd_estadual',
        'cnd_municipal',
        // Certidão de IPTU do imóvel: sai de cada prefeitura (BH, Vila Velha, São Paulo...), o mesmo
        // caso da CND municipal: nenhum brasão serve para todas.
        'cnd_imovel_municipal',
        // Situação fiscal do imóvel (07/12/2026): mesma multi-origem da linha acima, uma prefeitura por cidade.
        'situacao_fiscal_imovel',
        // Agregador privado (Direct Data), não órgão. A marca de um DETRAN atribuiria ao órgão uma
        // consulta que não passa por ele.
        'historico_veicular',
        // Bureau de crédito (Sollos): base privada, sem órgão e sem brasão; a placa de sigla
        // (`orgaos.siglas`) separa PF de PJ.
        'credito_score_pf',
        'credito_score_pj',
        'cadastro_quod',
        'renda_presumida',
        // Cadastro Centralizado de Contribuintes: base das SEFAZ servida pela SVRS, sem marca
        // própria publicada (auditoria das logos, 28/11/2026).
        'ccc_ie',
    ];
}

it('dá a marca do órgão a toda fonte oficial do catálogo', function () {
    $registry = app(FonteRegistry::class);

    $semMarca = collect(app(CatalogoFontesAvulsas::class)->grupos())
        ->flatMap(fn (array $g) => $g['fontes'])
        // O bot do Telegram é base privada, não órgão — e não é divulgado.
        ->reject(fn (array $f) => $registry->get($f['chave'])?->provider() === 'skynet')
        // Registro de imóveis sai como "Registro de Imóveis", sem logo, na tela (12/11/2026); só a
        // API leva o símbolo do ONR (`RegistroImoveisApresentacao::marcaApi`).
        ->reject(fn (array $f) => \App\Support\RegistroImoveisApresentacao::fonte($f['chave']))
        ->filter(fn (array $f) => empty($f['orgao_logo']))
        ->pluck('chave')
        ->reject(fn (string $chave) => in_array($chave, semMarcaPermitidas(), true))
        ->values();

    expect($semMarca->all())->toBe(
        [],
        'Fonte de órgão oficial sem marca — falta a linha em config/orgaos.php `por_fonte`: '
            .$semMarca->implode(', ')
    );
});

it('não deixa exceção de marca apodrecer', function () {
    // Exceção que ganhou marca por outro caminho precisa SAIR da lista: senão ela vira licença
    // silenciosa para a próxima fonte da mesma família nascer sem brasão.
    $grupos = collect(app(CatalogoFontesAvulsas::class)->grupos())->flatMap(fn (array $g) => $g['fontes']);

    foreach (semMarcaPermitidas() as $chave) {
        $fonte = $grupos->firstWhere('chave', $chave);

        if ($fonte === null) {
            continue; // saiu do catálogo; a exceção fica inerte, não mente
        }

        expect($fonte['orgao_logo'])->toBeNull("{$chave} ganhou marca — tire da lista de exceções");
    }
});

it('mostra as marcas novas na vitrine de consultas', function () {
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'test-token');

    $html = $this->actingAs(User::factory()->create())->get('/app/consultas')->assertOk()->getContent();

    // Uma de cada marca criada em 2026-09-14. Olha o HTML SERVIDO, e não só o config: o que o
    // cliente vê é o que precisa estar certo.
    // TJAL com a marca oficial do tribunal desde 28/11/2026 (era o brasão do estado).
    foreach (['tjal-oficial', 'tjce', 'tjac', 'tjam', 'registro-civil'] as $arquivo) {
        expect($html)->toContain(\App\Support\LogoMiniatura::caminho("images/orgaos/{$arquivo}.png"));
    }
});
