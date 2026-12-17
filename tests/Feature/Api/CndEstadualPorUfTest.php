<?php

use App\Services\Api\CatalogoApisProprias;
use App\Services\Api\EspecificacaoCndEstadual;
use App\Services\Api\EspecificacaoCndEstadualMt;
use App\Services\Api\EspecificacaoCndEstadualPe;
use App\Services\Api\EspecificacaoCndEstadualPi;
use App\Services\Api\EspecificacaoCndEstadualPorUfBase;
use App\Services\Api\EspecificacaoCndEstadualRevendaPorUfBase;
use App\Services\Api\EspecificacaoCndEstadualSp;
use App\Support\Api\CamposDeAlvo;
use Illuminate\Http\Request;

// A suíte também roda sozinha no banco novo da worktree.
uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/*
 * A família de endpoints por UF da CND estadual (10/11/2026).
 *
 * O que estes testes guardam, em ordem de quanto custa errar:
 *
 * 1. a UF da ROTA vence a UF do CORPO — errar aqui executa e COBRA o estado errado;
 * 2. nenhuma spec por UF publica `uf` — publicar prometeria uma escolha que o servidor desfaz;
 * 3. a unificada segue CANÔNICA da chave — errar aqui manda material comercial, webhook e portal
 *    apontarem para uma UF qualquer;
 * 4. `integravel()` é DERIVADO do gate — errar aqui anuncia cobertura que não existe;
 * 5. slug repetido estoura — duas specs no mesmo slug apagam uma à outra em silêncio.
 */

/** As UFs que o ramo de API do `CaminhoDiretoResolver` mapeia: dezessete em 10/11/2026; RO em 09/12 e TO em 10/12/2026. */
const UFS_COM_CAMINHO_PROPRIO = ['MG', 'RS', 'AL', 'AM', 'AP', 'BA', 'CE', 'DF', 'GO', 'MA', 'MS', 'MT', 'PB', 'RR', 'SC', 'SE', 'SP', 'RO', 'TO', 'PI'];

/**
 * As dez sem caminho nosso, ABERTAS pela revenda em 10/11/2026 (decisão do Felipe).
 *
 * 🔴 Até aquele dia elas não tinham endpoint: o resolver devolvia `CndEstadualApiIndisponivelFonte`
 * e um endpoint só poderia responder `602`. A revenda é a seleção padrão do PE enquanto o gate
 * da Certidão de Regularidade Fiscal está fechado. O PR exige egresso residencial.
 */
// RO saiu em 09/12/2026 (SEFIN-RO, OCR pago) e TO em 10/12/2026 (SEFAZ-TO, token pago): robô próprio.
const UFS_REVENDA = ['AC', 'ES', 'PA', 'PR', 'PE', 'RJ', 'RN'];

/**
 * Das dez autorizadas, as SETE que a sondagem paga de 10/11/2026 aprovou — e que por isso estão em
 * `api.cnd_estadual_revenda_ufs` e em venda.
 *
 * 🔴 As outras três têm spec e NÃO têm endpoint: ES devolveu `615` (API do provedor pausada), PR
 * `609`, PI `609` na chamada de uma etapa. Autorização não é prova, e um endpoint aberto que
 * devolve `602` para sempre é vender a recusa.
 */
const UFS_REVENDA_EM_VENDA = ['AC', 'PA', 'PE', 'RJ', 'RN'];

/** As três autorizadas e reprovadas: card, sem endpoint. */
const UFS_REVENDA_REPROVADAS = ['ES', 'PR'];

/**
 * As UFs de caminho nosso efetivamente VENDIDAS: gate liberado em `advocacia.fontes_publicas_liberadas`.
 *
 * 🔴 GO, BA e MS entraram em 10/11/2026 (Felipe: *"o endpoint abre pra todas as apis"*, depois
 * *"smoke primeiro, abrir o que entregar"*), cada uma com ATO REAL antes do gate, no CNPJ da casa e
 * R$ 0 de origem: BA negativa 20265672231 em 2,68 s, GO negativa 77624428, MS negativa 210059/2026
 * (uma REEMISSÃO da vigente — `reemissao_vigente`, emissão 07/10 —, que é como o PNDFIS responde).
 * No mesmo smoke MA devolveu `retry` (portal não responde ao formulário) e PR `403` de reputação de
 * egresso DEPOIS de comprar o token do reCAPTCHA: seguem fechadas por MEDIÇÃO, não por decisão.
 */
const UFS_PROPRIAS_VENDIDAS = ['MG', 'RS', 'MT', 'GO', 'BA', 'MS', 'SP', 'AP', 'PB', 'DF', 'AM', 'CE', 'SC', 'RR', 'SE', 'MA', 'AL', 'RO', 'TO', 'PI'];

/** @return array<string, EspecificacaoCndEstadualPorUfBase> */
function familiaPorUf(): array
{
    return array_filter(
        app(CatalogoApisProprias::class)->todas(),
        fn ($spec) => $spec instanceof EspecificacaoCndEstadualPorUfBase,
    );
}

it('tem um endpoint para cada uma das 27 UFs', function () {
    $slugs = array_keys(familiaPorUf());

    expect($slugs)->toHaveCount(27);

    foreach (array_merge(UFS_COM_CAMINHO_PROPRIO, UFS_REVENDA) as $uf) {
        expect($slugs)->toContain('cnd-estadual-'.strtolower($uf));
    }
});

/**
 * As dez da revenda são de OUTRA base, e isso não é organização: é o texto ao cliente.
 *
 * A base de caminho próprio afirma *"emitida pela nossa própria credencial"* e *"quem entra no
 * portal é a NOSSA credencial"*. Nestas dez aquilo seria falso, então a base da revenda apaga as
 * duas frases — não troca por uma afirmação diferente, apaga a que não se pode sustentar. Um dia em
 * que alguém mova uma UF de revenda para a base de caminho próprio sem o caminho existir, este
 * teste cai.
 */
it('distingue as especificações de revenda e de execução própria', function () {
    foreach (familiaPorUf() as $slug => $spec) {
        $uf = $spec::UF;
        $texto = implode(' ', $spec->descricao()).' '.$spec->resumo();

        if (in_array($uf, UFS_REVENDA, true)) {
            expect($spec)->toBeInstanceOf(EspecificacaoCndEstadualRevendaPorUfBase::class, $slug)
                ->and($texto)->not->toContain('NOSSA credencial')
                ->and($texto)->not->toContain('nossa própria credencial');

            continue;
        }

        expect($spec)->not->toBeInstanceOf(EspecificacaoCndEstadualRevendaPorUfBase::class, $slug)
            ->and($texto)->toContain('credencial');
    }
});

/**
 * 🔴 O teste que mais vale da suíte desta frente.
 *
 * `/v1/consultas/cnd-estadual-sp` com `uf=MG` no corpo tem de executar **SP**. Se o payload
 * vencesse, o cliente pediria São Paulo, pagaria São Paulo e receberia Minas — e, pior, a
 * aplicabilidade e o preço seriam calculados sobre o alvo errado, de modo que nada a jusante
 * acusaria. É a mesma invariante de `canal` e `user_id` no `montarAlvo()`, e por isso o campo
 * fixado é aplicado DEPOIS do payload, não antes.
 */
it('a UF da rota vence a UF do corpo', function () {
    $alvo = CamposDeAlvo::daRequisicao(
        Request::create('/v1/consultas/cnd-estadual-sp', 'POST', ['cpf_cnpj' => '63112970000107', 'uf' => 'mg']),
        app(EspecificacaoCndEstadualSp::class),
    );

    expect($alvo['uf'])->toBe('SP');
});

it('fixa a UF quando o corpo não manda nenhuma, e a marca como escolha deliberada', function () {
    $alvo = CamposDeAlvo::daRequisicao(
        Request::create('/v1/consultas/cnd-estadual-mt', 'POST', ['cpf_cnpj' => '63112970000107']),
        app(EspecificacaoCndEstadualMt::class),
    );

    // Em `_escopo_escolhido` porque a UF da rota é decisão, não default: sem isso o cadastral da
    // Receita poderia reescrevê-la dentro do job, e o endpoint do MT executaria a UF da sede.
    expect($alvo['uf'])->toBe('MT')
        ->and($alvo['_escopo_escolhido'])->toContain('uf');
});

it('a unificada continua lendo a UF do corpo', function () {
    $alvo = CamposDeAlvo::daRequisicao(
        Request::create('/v1/consultas/cnd-estadual', 'POST', ['cpf_cnpj' => '63112970000107', 'uf' => 'rs']),
        app(EspecificacaoCndEstadual::class),
    );

    expect($alvo['uf'])->toBe('RS');
});

it('nenhuma spec por UF publica `uf` como parâmetro', function () {
    foreach (familiaPorUf() as $slug => $spec) {
        $nomes = collect($spec->parametros())->pluck('nome');

        // ⚠️ `toContain()` do Pest trata um 2º argumento como OUTRO needle, nunca como mensagem —
        // numa negativa isso faria a asserção passar de graça. O contexto vai no `expect()` do laço.
        expect($nomes->all())->not->toContain('uf')
            ->and($nomes->all())->toContain('cpf_cnpj');
    }
});

/**
 * Sete lugares vão de chave de fonte para UMA spec. Com dezessete irmãs na mesma chave, o laço
 * `$mapa[$chave] = $spec` entregava a última — e a peça comercial, o PDF do catálogo, a vitrine, o
 * portal de chamadas, o consumo, o webhook e o acompanhamento de protocolo passariam a apontar para
 * a UF que calhasse de ficar no fim da lista.
 */
it('a canônica da chave `cnd_estadual` é a unificada, não uma UF', function () {
    $catalogo = app(CatalogoApisProprias::class);

    expect($catalogo->canonicaDe('cnd_estadual')->slug())->toBe('cnd-estadual')
        ->and($catalogo->slugsCanonicos()['cnd_estadual'])->toBe('cnd-estadual');

    foreach (familiaPorUf() as $spec) {
        expect($spec->canonicaDaFonte())->toBeFalse()
            ->and($spec->chaveFonte())->toBe('cnd_estadual');
    }

    expect(app(EspecificacaoCndEstadual::class)->canonicaDaFonte())->toBeTrue();
});

/** Confere a lista de UFs abertas e a visibilidade das rotas de manutenção. */
it('abre as UFs vendidas, incluindo o caminho próprio do PI', function () {
    // Endereços de teste para as fontes que dependem de atendente.
    config(['rpa.sefaz_ap.base_url' => 'http://rpa:3018', 'rpa.sefaz_pb.base_url' => 'http://rpa:3019',
        'rpa.sefaz_df.base_url' => 'http://rpa-cjf:3020', 'rpa.sefaz_am.base_url' => 'http://rpa-cjf:3021',
        'rpa.sefaz_ce.base_url' => 'http://rpa-cjf:3023', 'rpa.sefaz_sc.base_url' => 'http://rpa-cjf:3024',
        'rpa.sefaz_rr.base_url' => 'http://rpa-cjf:3025', 'rpa.sefaz_se.base_url' => 'http://rpa-cjf:3028',
        'rpa.sefaz_al.base_url' => 'http://rpa-cjf:3027', 'rpa.sefaz_pi.base_url' => 'http://rpa-pi.test:3032']);
    $catalogo = app(CatalogoApisProprias::class);
    $abertas = [];
    $admin = [];

    foreach (familiaPorUf() as $slug => $spec) {
        if ($spec->integravel()) {
            $abertas[] = $spec::UF;
            expect($spec->somenteAdmin())->toBeFalse($slug);

            continue;
        }

        // 🔴 Fechada por SONDAGEM REPROVADA não é a mesma coisa que fechada por GATE, e o teste
        // separa as duas: a de gate tem caminho nosso e ganha rota de admin para provar o ato; a
        // reprovada não tem caminho nenhum e fica como card, sem rota. Tratá-las juntas deixaria
        // passar o caso ruim — endpoint aberto devolvendo `602` para sempre.
        if (in_array($spec::UF, UFS_REVENDA_REPROVADAS, true)) {
            continue;
        }

        $admin[] = $spec::UF;
        // Gate fechado não apaga a rota: ela existe para a conta de admin provar o ato.
        expect($spec->somenteAdmin())->toBeTrue($slug)
            ->and($catalogo->roteavel($spec))->toBeTrue($slug)
            ->and($catalogo->abertaPara($spec, null))->toBeFalse($slug);
    }

    sort($abertas);
    $esperadas = array_merge(UFS_PROPRIAS_VENDIDAS, UFS_REVENDA_EM_VENDA);
    sort($esperadas);

    expect($abertas)->toBe($esperadas)
        ->and($admin)->toBe([]);

    foreach (UFS_REVENDA_REPROVADAS as $uf) {
        $spec = $catalogo->porSlug('cnd-estadual-'.strtolower($uf));

        expect($spec)->not->toBeNull($uf)
            ->and($spec->integravel())->toBeFalse($uf)
            ->and($catalogo->roteavel($spec))->toBeFalse($uf);
    }
});

/**
 * A frase do `cpf_cnpj` sai de `aceitaPessoa()` da fonte, não da subclasse.
 *
 * Dez das dezessete UFs são SÓ CNPJ na origem (AL, AM, AP, CE, DF, PB, RR, SC, SE, SP). Prometer
 * CPF nelas faria o integrador montar o pedido, receber `602` e descobrir pela recusa.
 */
/**
 * A frase do `cpf_cnpj` não pode CONTRADIZER a fonte — e a asserção é essa, não uma lista fixa.
 *
 * 🔴 A primeira versão deste teste trazia à mão as dez UFs "só CNPJ", e passava só em produção: o
 * suporte a PF da revenda é gateado por `advocacia.fontes_pf_liberadas`, que vem de env e o
 * `app-test` não tem, então nove UFs de revenda respondem PJ-only ali e PF+PJ em produção. Uma
 * lista fixa transformava diferença de AMBIENTE em falha, e o reparo óbvio — relaxar a lista —
 * apagaria o que importa. O que importa é a derivação: a página diz o que a fonte aceita, qualquer
 * que seja o ambiente. Prometer CPF numa UF que só atende PJ faz o integrador montar o pedido,
 * receber `602` e descobrir pela recusa.
 */
it('a frase do cpf_cnpj concorda com o aceitaPessoa da fonte, em qualquer ambiente', function () {
    $vistas = 0;

    foreach (familiaPorUf() as $slug => $spec) {
        $metodo = new ReflectionMethod($spec, 'fonteDaUf');
        $metodo->setAccessible(true);
        $fonte = $metodo->invoke($spec);

        // Sem fonte resolvida a base assume os dois, que é o texto mais permissivo — e aí não há
        // contradição a conferir (a origem é que recusa, de graça).
        if ($fonte === null) {
            continue;
        }

        $descricao = (string) collect($spec->parametros())->firstWhere('nome', 'cpf_cnpj')['descricao'];
        $aceitaPf = in_array('PF', $fonte->aceitaPessoa(), true);
        $vistas++;

        if ($aceitaPf) {
            expect($descricao)->toContain('CPF (11')->and($descricao)->toContain('CNPJ (14');
        } else {
            expect($descricao)->toContain('SOMENTE')->and($descricao)->not->toContain('CPF (11');
        }
    }

    // O laço tem de ter olhado UF de verdade: zero fontes resolvidas tornaria o teste vazio.
    expect($vistas)->toBeGreaterThan(10);
});

/** Contrato de resposta único: quem integra a unificada e uma irmã lê o MESMO JSON. */
it('as irmãs publicam o mesmo contrato de resposta da unificada', function () {
    $unificada = app(EspecificacaoCndEstadual::class)->camposResposta();

    foreach (familiaPorUf() as $slug => $spec) {
        expect($spec->camposResposta())->toBe($unificada, "`{$slug}` divergiu do contrato da unificada");
    }
});

/**
 * O catálogo é indexado por slug E é o roteador de `/v1/consultas/{slug}`: duas specs no mesmo slug
 * fariam uma apagar a outra em silêncio, e o endpoint responderia pela errada, com outro contrato.
 *
 * A asserção é sobre a CONTAGEM, não sobre o mapa: `todas()` já é um array por slug, então olhar as
 * chaves dele nunca acusaria colisão — ela se esconde na diferença entre quantas classes estão
 * registradas e quantas sobraram no mapa. Com dezessete slugs que diferem por duas letras
 * (`cnd-estadual-sc` × `cnd-estadual-se`), um erro de digitação é uma possibilidade real; o
 * `LogicException` de `CatalogoApisProprias::todas()` é a tranca, e isto é o alarme.
 */
it('não há slug repetido no catálogo', function () {
    $registradas = (new ReflectionClass(CatalogoApisProprias::class))
        ->getConstant('ESPECIFICACOES');

    // Desde 21/11/2026 o catálogo também gera specs das linhas de `config/api_tribunais.php`.
    expect(app(CatalogoApisProprias::class)->todas())
        ->toHaveCount(count($registradas) + count((array) config('api_tribunais.processos')) + count((array) config('api_tribunais.certidoes'))
            // Desde 28/11/2026, um endpoint de certidão de IPTU por cidade aberta no mapa.
            + count(\App\Services\Consultas\Fontes\Advocacia\CndImovelMunicipalFonte::opcoesPrefeitura())
            // Desde 05/12/2026, as certidões por tipo do RI Digital com API, uma por linha da tabela da classe.
            + count(\App\Services\Api\EspecificacaoCertidaoRiTipo::TIPOS));
});

/**
 * 🔴 **O preço é por UF, e o teste existe porque errar aqui vende abaixo do custo.**
 *
 * A `cnd_estadual` é UMA chave com DOIS custos: em MG/RS/MT roda caminho nosso (R$ 0 de origem) e
 * nas dez autorizadas sai pela revenda (R$ 0,28 declarados por chamada). Antes de 10/11/2026 a
 * chave estava em `api.faixa_propria_chaves`, um atalho que respondia faixa própria ANTES de olhar o
 * provider — e que, no dia em que a revenda passou a rodar, cobraria R$ 0,19 do assinante por uma
 * chamada de R$ 0,28. Agora a faixa pergunta ao resolver qual fonte roda no alvo.
 */
it('preço é por UF: faixa própria no caminho nosso, faixa de revenda nas dez', function () {
    config(['rpa.sefaz_pi.base_url' => 'http://rpa-pi.test:3032', 'rpa.sefaz_pe.base_url' => 'http://rpa-pe.test:3033']);
    // PE saiu da revenda em 17/12/2026: com o gate da Regularidade Fiscal aberto, roda o caminho nosso.
    $pePropria = (new \App\Services\Consultas\Fontes\Advocacia\CndEstadualDiretaPeFonte)->pronta();
    expect($pePropria)->toBeTrue();
    foreach (familiaPorUf() as $slug => $spec) {
        if (! $spec->integravel()) {
            // Spec sem endpoint não publica preço (`EspecificacaoApiBase::precos()`): a página
            // escreve "Preço a definir" em vez de anunciar número de porta fechada.
            expect($spec->precos()[$spec::UF])->toBeNull($slug);

            continue;
        }

        $esperado = in_array($spec::UF, UFS_REVENDA, true) && ! ($spec::UF === 'PE' && $pePropria)
            ? (float) config('api.preco_revenda_avulsa')
            : (float) config('api.faixa_propria_avulsa');

        expect($spec->precos()[$spec::UF])->toBe($esperado, $slug);
    }
});

/** O custo da revenda é real: a faixa dela tem de cobri-lo, senão a venda perde dinheiro. */
it('a faixa de revenda cobre o custo declarado da chave', function () {
    expect((float) config('api.preco_revenda_avulsa'))
        ->toBeGreaterThan((float) config('advocacia.custo_provedor.cnd_estadual'))
        ->and((float) config('api.preco_revenda'))
        ->toBeGreaterThan((float) config('advocacia.custo_provedor.cnd_estadual'));
});

/**
 * A autorização de revenda é LISTA, e tirar uma UF dela devolve o `602` sem cobrar — sem deploy.
 *
 * É a saída de emergência desta frente: se o provedor degradar numa UF, basta tirá-la de
 * `api.cnd_estadual_revenda_ufs`. O teste prova que o resolver respeita a lista, e não apenas a
 * ausência de caminho próprio.
 */
it('UF fora da lista de revenda volta a recusar de graça', function () {
    config()->set('api.cnd_estadual_revenda_ufs', ['ES']);

    $resolver = app(\App\Services\Consultas\CaminhoDiretoResolver::class);

    foreach (['AC' => true, 'ES' => false] as $uf => $deveRecusar) {
        $efetiva = $resolver->efetiva(new \App\Services\Consultas\Fontes\CndEstadualFonte, [
            'uf' => $uf,
            'canal' => \App\Support\Consultas\MargemOnrResolver::CANAL_API,
            'documento' => '63112970000107',
        ]);

        expect($efetiva instanceof \App\Services\Consultas\Fontes\CndEstadualApiIndisponivelFonte)
            ->toBe($deveRecusar, $uf);
    }
});

it('oferece a CND do PI pela base própria para PF e PJ e fixa a UF da rota', function () {
    config(['rpa.sefaz_pi.base_url' => 'http://rpa-pi.test:3032']);

    $spec = app(EspecificacaoCndEstadualPi::class);
    $alvo = CamposDeAlvo::daRequisicao(
        Request::create('/v1/consultas/cnd-estadual-pi', 'POST', ['cpf_cnpj' => '63112970000107', 'uf' => 'ro']),
        $spec,
    );
    $fonte = app(\App\Services\Consultas\CaminhoDiretoResolver::class)
        ->efetiva(new \App\Services\Consultas\Fontes\CndEstadualFonte, $alvo + ['canal' => 'api']);

    expect($alvo['uf'])->toBe('PI')
        ->and($spec->integravel())->toBeTrue()
        ->and($spec->somenteAdmin())->toBeFalse()
        ->and($fonte->provider())->toBe('sefaz_pi_certidao')
        ->and($fonte->pronta())->toBeTrue()
        ->and($fonte->aceitaPessoa())->toBe(['PF', 'PJ'])
        ->and(config('api.provedores_proprios'))->toContain('sefaz_pi_certidao');
});

it('mantém o contrato PE de revenda com o gate fechado e troca para a Regularidade Fiscal ao abrir', function () {
    config(['rpa.sefaz_pe.base_url' => 'http://rpa-pe.test:3033']);
    $liberadas = (array) config('advocacia.fontes_publicas_liberadas');
    expect($liberadas)->toContain('cnd_estadual_direta_pe');
    config(['advocacia.fontes_publicas_liberadas' => array_values(array_diff($liberadas, ['cnd_estadual_direta_pe']))]);
    $spec = app(EspecificacaoCndEstadualPe::class);
    $alvo = ['uf' => 'PE', 'canal' => 'api', 'documento' => '63112970000107'];
    $resolver = app(\App\Services\Consultas\CaminhoDiretoResolver::class);
    $fonte = new \App\Services\Consultas\Fontes\CndEstadualFonte;

    expect($spec->integravel())->toBeTrue()
        ->and($spec->resumo())->toContain('débitos estaduais')
        ->and($resolver->efetiva($fonte, $alvo)->provider())->toBe('infosimples');

    config(['advocacia.fontes_publicas_liberadas' => ['cnd_estadual_direta_pe']]);
    expect($spec->resumo())->toContain('Certidão de Regularidade Fiscal')
        ->and($resolver->efetiva($fonte, $alvo)->provider())->toBe('sefaz_pe_regularidade')
        ->and(config('api.provedores_proprios'))->toContain('sefaz_pe_regularidade');
});
