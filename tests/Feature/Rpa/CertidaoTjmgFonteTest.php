<?php

use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\Fontes\Advocacia\CertidaoTjmgCivelFonte;
use App\Services\Consultas\Fontes\Advocacia\CertidaoTjmgCriminalFonte;
use App\Services\Consultas\Providers\RpaTjmgProvider;
use App\Support\ComarcaTjmg;

/**
 * Fonte da certidão judicial do TJMG (RUPE), provada em produção em 2026-08-27.
 *
 * O que estes casos prendem — cada um veio de uma decisão que o pedido real ensinou:
 *
 *  1. **Comarca é obrigatória.** A certidão abrange "apenas a comarca pesquisada" (o PDF diz), e
 *     município que não é sede devolve `null` = "não sei qual". Sair na comarca errada entrega um
 *     documento inútil que o cliente pagou.
 *  2. **Nome é obrigatório e vai como está.** A origem pesquisa "o nome e o CPF/CNPJ exatamente
 *     como digitados"; nome errado devolve certidão de outra pessoa, e a culpa é nossa.
 *  3. **Protocolado ≠ liberado.** Enquanto não há PDF, o status é `Em andamento` — nunca Positiva,
 *     nunca Negativa. Documento que não saiu não acusa nem inocenta ninguém.
 *  4. **Sem PDF não vira linha em `certidoes`**, senão o alerta de vencimento contaria prazo de uma
 *     certidão que não existe.
 *  5. **A criminal é sensível, a cível não.**
 */
beforeEach(function () {
    config()->set('rpa.ativo', true);
    config()->set('rpa.token', 'token-de-teste');
    config()->set('advocacia.fontes_publicas_liberadas', ['certidao_tjmg_civel', 'certidao_tjmg_criminal']);
});

it('o provider carrega no contrato atual do motor', function () {
    expect(app(RpaTjmgProvider::class))
        ->toBeInstanceOf(App\Services\Consultas\Contracts\ConsultaProvider::class);
});

it('as duas fontes estao no registry e se anunciam pela propria chave', function () {
    $reg = app(FonteRegistry::class);

    foreach (['certidao_tjmg_civel', 'certidao_tjmg_criminal'] as $chave) {
        $fontes = $reg->fontesDe([$chave]);

        expect($fontes)->toHaveCount(1)
            ->and($fontes[0]->chave())->toBe($chave)
            // 🔴 `fornece()` vazio deixaria a fonte no catálogo (cobrando) e invisível ao motor —
            // foi o lote 339. Ver `PesquisaPreviaBensFonte::fornece`.
            ->and($fontes[0]->fornece())->toBe([$chave]);
    }
});

it('sem comarca resolvivel a fonte fica indisponivel, e o motivo diz por que', function () {
    $fonte = new CertidaoTjmgCivelFonte;

    // Município de MG que NÃO é sede de comarca: a resposta honesta é "não sei qual".
    $alvo = ['documento' => '11144477735', 'nome' => 'FULANO DE TAL', 'uf' => 'MG', 'municipio' => 'CARAPEBUS'];

    expect($fonte->aplicavelPara($alvo))->toBeFalse()
        ->and($fonte->motivoIndisponivel($alvo))->toContain('comarca');
});

it('a comarca escolhida vence a sugestao do municipio', function () {
    $fonte = new CertidaoTjmgCivelFonte;

    $params = $fonte->params([
        'documento' => '11144477735',
        'nome' => 'FULANO DE TAL',
        'uf' => 'MG',
        'municipio' => 'UBERLANDIA',
        'comarca_id' => ComarcaTjmg::porSlug('belo-horizonte')['id'],
    ]);

    expect($params['comarca_id'])->toBe(ComarcaTjmg::porSlug('belo-horizonte')['id'])
        ->and($params['comarca_nome'])->toBe('BELO HORIZONTE')
        ->and($params['natureza'])->toBe('CIVEL');
});

it('sem nome no cadastro nao consulta: a origem casa por nome exato', function () {
    $fonte = new CertidaoTjmgCivelFonte;
    $alvo = ['documento' => '11144477735', 'uf' => 'MG', 'municipio' => 'BELO HORIZONTE'];

    expect($fonte->aplicavelPara($alvo))->toBeFalse()
        ->and($fonte->motivoIndisponivel($alvo))->toContain('nome');
});

it('protocolado e ainda nao liberado e EM ANDAMENTO, jamais um veredito', function () {
    $bloco = (new CertidaoTjmgCivelFonte)->normalizar([
        'status_consulta' => 'sucesso',
        'numero_solicitacao' => '202608270035507109',
        'liberada' => false,
    ])['certidao_tjmg_civel'];

    expect($bloco['status'])->toBe(App\Support\CertidaoBadge::STATUS_EM_ANDAMENTO)
        ->and($bloco['numero_solicitacao'])->toBe('202608270035507109')
        ->and($bloco)->not->toHaveKey('nada_consta');
});

it('certidao liberada vira Negativa pelo TITULO do documento, com validade e codigo', function () {
    // Texto como a tela de andamento e o PDF entregam (medido 2026-08-27).
    $bloco = (new CertidaoTjmgCivelFonte)->normalizar([
        'status_consulta' => 'sucesso',
        'numero_solicitacao' => '202608270035507109',
        'liberada' => true,
        'valida_ate' => '25/11/2026',
        'liberada_em' => '27/08/26',
        'texto' => 'CERTIDÃO CÍVEL NEGATIVA Código de Autenticação: 2608-2720-4321-0534-5707',
        'documento' => [
            'baixado' => true,
            'caminho' => '/dados/app/rpa/tjmg/certidao.pdf',
            'caminhoRelativo' => 'rpa/tjmg/certidao.pdf',
        ],
    ])['certidao_tjmg_civel'];

    expect($bloco['status'])->toBe('Negativa')
        ->and($bloco['nada_consta'])->toBeTrue()
        ->and($bloco['data_validade'])->toBe('2026-11-25')
        ->and($bloco['emissao_data'])->toBe('2026-08-27')
        ->and($bloco['certidao_codigo'])->toBe('2608-2720-4321-0534-5707')
        // 🔴 Este caso ANTES exigia o absoluto do contêiner (`/dados/app/rpa/…`) — e era o bug:
        // o volume é compartilhado, o caminho não, e aquele endereço não abre em tela nenhuma
        // (medido no lote 432, 2026-08-28). O bloco entrega o RELATIVO; quem escreve o
        // `arquivo_path` é o job, depois de adotar o arquivo para `comprovantes/{user}/`.
        ->and($bloco['arquivo_rpa'])->toBe('rpa/tjmg/certidao.pdf')
        ->and($bloco['arquivo_path'])->toBeNull();
});

it('🔴 o resultado NOMEIA a comarca, e a ressalva de alcance vem da RessalvaDeLeitura', function () {
    // O card avisa "MG · por comarca" com peso 4, mas `advocacia.catalogo_fontes.especificidades`
    // é lido só pela vitrine e pela tela de seleção: o `ResultadoDetalhePresenter` não o enxerga e
    // o e-mail de entrega leva apenas `chave` + `status`. Enquanto a mensagem era `null`, o
    // desfecho entregue era a palavra "Negativa" sozinha — lida como "não tem processo em Minas
    // Gerais" quando significa "nada consta em 1 das 298 comarcas, entre os processos ATIVOS".
    // ⚠️ `resolver()` devolve o REGISTRO (`['id','nome','slug']`), não o id — passar o array aqui
    // fazia `(int) $array` virar 1 e a mensagem nomear "ABRE CAMPO". O teste só não mentiu porque
    // a asserção abaixo compara com o NOME ESPERADO, não com o próprio campo do bloco.
    $comarca = ComarcaTjmg::resolver('Belo Horizonte', 'MG');

    $bloco = (new CertidaoTjmgCivelFonte)->normalizar([
        'status_consulta' => 'sucesso',
        'numero_solicitacao' => '202608270035507109',
        'liberada' => true,
        'comarca_id' => $comarca['id'],
        'texto' => 'CERTIDAO CIVEL NEGATIVA nada consta',
        'documento' => [
            'baixado' => true,
            'caminhoRelativo' => 'rpa/tjmg/certidao.pdf',
            'titulo' => 'CERTIDAO CIVEL NEGATIVA',
            'texto' => 'NADA CONSTA',
        ],
    ])['certidao_tjmg_civel'];

    expect($bloco['comarca'])->toBe('BELO HORIZONTE')
        // 🔴 NOMEIA a comarca CERTA: sem o nome o cliente não sabe o que ficou de fora, e com o
        // nome errado é pior ainda. Comparar com o literal esperado, nunca com `$bloco['comarca']`.
        ->and($bloco['mensagem'])->toContain('BELO HORIZONTE')
        // A ressalva NÃO é repetida na mensagem — o card a mostrava duas vezes (2026-09-16).
        ->and($bloco['mensagem'])->not->toContain('POR COMARCA');

    // Ela chega à tela, ao PDF e aos e-mails por aqui, nos dois vereditos:
    $leitura = implode(' ', App\Support\RessalvaDeLeitura::paraDesfecho('certidao_tjmg_civel', $bloco['status']));
    expect($leitura)->toContain('comarca pesquisada')
        // 🔴 Provimento 355/2018: só feitos em andamento, então não é histórico.
        ->and($leitura)->toContain('processos ativos');
});

it('a ressalva acompanha a POSITIVA tambem, nao so a negativa', function () {
    // Uma positiva também é só daquela comarca — e só dos processos ativos.
    $bloco = (new CertidaoTjmgCivelFonte)->normalizar([
        'status_consulta' => 'sucesso',
        'numero_solicitacao' => '202608270035507109',
        'liberada' => true,
        'comarca_id' => ComarcaTjmg::resolver('Uberlândia', 'MG')['id'],
        'texto' => 'CERTIDAO CIVEL POSITIVA consta',
        'documento' => [
            'baixado' => true,
            'caminhoRelativo' => 'rpa/tjmg/certidao.pdf',
            'titulo' => 'CERTIDAO CIVEL POSITIVA',
            'texto' => 'CONSTA',
        ],
    ])['certidao_tjmg_civel'];

    expect($bloco['comarca'])->toBe('UBERLÂNDIA')
        ->and($bloco['mensagem'])->toContain('UBERLÂNDIA')
        ->and(App\Support\RessalvaDeLeitura::paraDesfecho('certidao_tjmg_civel', $bloco['status']))->not->toBe([]);
});

it('texto ilegivel nunca vira Negativa por omissao', function () {
    $bloco = (new CertidaoTjmgCivelFonte)->normalizar([
        'status_consulta' => 'sucesso',
        'numero_solicitacao' => '202608270035507109',
        'liberada' => true,
        'texto' => 'Sair',
        'documento' => ['baixado' => true, 'caminho' => '/x.pdf'],
    ])['certidao_tjmg_civel'];

    expect($bloco['status'])->toBe('Indeterminada')
        ->and($bloco['nada_consta'])->toBeFalse();
});

it('so registra em certidoes o que tem PDF', function () {
    $fonte = new CertidaoTjmgCivelFonte;

    expect($fonte->documentoComVigencia())->toBeTrue()
        // Sem arquivo não há documento vigente — senão o alerta contaria prazo de uma certidão
        // que não existe.
        ->and($fonte->blocoCertidao(['status' => 'Em andamento']))->toBe([])
        ->and($fonte->blocoCertidao(['status' => 'Negativa', 'arquivo_path' => '/x.pdf']))
        ->toHaveKey('comprovante_arquivo', '/x.pdf');
});

it('a criminal e fonte sensivel, a civel nao', function () {
    $sensiveis = (array) config('advocacia.fontes_sensiveis', []);

    expect($sensiveis)->toHaveKey(CertidaoTjmgCriminalFonte::CHAVE)
        ->and($sensiveis[CertidaoTjmgCriminalFonte::CHAVE])->toBeTrue()
        ->and($sensiveis)->not->toHaveKey(CertidaoTjmgCivelFonte::CHAVE);
});

it('nao e retestada sozinha: repetir abriria um segundo pedido no tribunal', function () {
    $fonte = new CertidaoTjmgCivelFonte;

    expect($fonte)->toBeInstanceOf(App\Services\Consultas\Contracts\FonteNaoIdempotente::class)
        ->and($fonte->motivoSemReteste())->toContain('segundo pedido');
});
