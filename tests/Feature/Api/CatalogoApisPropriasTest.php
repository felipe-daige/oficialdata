<?php

use App\Models\Cliente;
use App\Models\User;
use App\Services\Accounts\AccountService;
use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Api\CatalogoApisProprias;
use App\Services\Api\Contracts\EspecificacaoApi;
use App\Services\Api\EspecificacaoPesquisaPreviaBens;
use App\Services\Api\TokenApiService;
use App\Services\Consultas\FonteRegistry;
use App\Services\SaldoService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

/**
 * O catálogo de APIs próprias — as specs publicadas em /app/apis.
 *
 * 🔴 Treze delas são CARD, não endpoint. O catálogo é o roteador de `/v1/consultas/{slug}`, então
 * antes de `integravel()` existir, publicar um card ligava a cobrança junto. Estes testes guardam
 * exatamente essa separação — é a que impede uma linha de catálogo virar uma porta de dinheiro.
 */
it('publica specs coerentes: slug estável, fonte real e estado válido', function () {
    $specs = app(CatalogoApisProprias::class)->todas();
    $registry = app(FonteRegistry::class);
    $estados = [EspecificacaoApi::EM_CONSTRUCAO, EspecificacaoApi::BETA, EspecificacaoApi::DISPONIVEL];

    expect($specs)->not->toBeEmpty();

    foreach ($specs as $slug => $spec) {
        // Slug é URL da doc e sufixo do escopo do token: kebab-case, e estável para sempre.
        expect($slug)->toMatch('/^[a-z0-9]+(-[a-z0-9]+)*$/');
        expect($spec->slug())->toBe($slug);
        expect($spec->caminho())->toBe('/v1/consultas/'.$slug);
        expect($estados)->toContain($spec->estado());

        // Fonte inventada aqui viraria card vendendo consulta que o motor não sabe rodar.
        // Spec multi-fonte (busca nacional, 11/11/2026) não tem UMA fonte: cada uma das dela tem
        // de existir no registro, e a lista não pode vir vazia.
        if ($spec instanceof \App\Services\Api\Contracts\EspecificacaoMultiFonte) {
            expect($spec->chaveFonte())->toBeNull();
            $fontes = $spec->fontesPara('PJ', \App\Models\User::factory()->create()->id);
            expect($fontes)->not->toBeEmpty();
            foreach ($fontes as $chaveMulti) {
                expect($registry->get($chaveMulti))->not->toBeNull();
            }
        } elseif ($spec instanceof \App\Services\Api\EspecificacaoOnrEmBreve) {
            // "Em breve" na API (30/11/2026, pedido do Felipe): a porta TEM de estar fechada, inclusive para
            // admin. Ou a fonte não existe, ou é produto da TELA PRÓPRIA (certidões por tipo, pesquisa qualificada,
            // nacional, monitor, e-Protocolo; `FonteDaTelaPropria`): abrir a tela não pode abrir a API.
            $fonte = $registry->get((string) $spec->chaveFonte());
            expect($fonte === null || $fonte instanceof \App\Services\Consultas\Contracts\FonteDaTelaPropria)->toBeTrue($slug);
            $portoes = ['certidoes_tipo', 'qualificada', 'previa_nacional', 'monitor', 'eprotocolo'];
            config(collect($portoes)->flatMap(fn ($p) => ["consultas.registradores.$p.habilitado" => true, "consultas.registradores.$p.somente_admin" => false])->all());
            expect(app(CatalogoApisProprias::class)->roteavel($spec))->toBeFalse();
            config(collect($portoes)->flatMap(fn ($p) => ["consultas.registradores.$p.habilitado" => false, "consultas.registradores.$p.somente_admin" => true])->all());
        } else {
            expect($registry->get((string) $spec->chaveFonte()))->not->toBeNull();
        }

        // Texto obrigatório: card sem resumo e doc sem campo de resposta é card que promete no
        // vazio — a Fase 7 do playbook de novo, agora na página de integração.
        expect($spec->nome())->not->toBe('');
        expect($spec->resumo())->not->toBe('');
        expect($spec->descricao())->not->toBeEmpty();
        expect($spec->parametros())->not->toBeEmpty();
        expect($spec->camposResposta())->not->toBeEmpty();
        expect($spec->precos())->not->toBeEmpty();
    }
});

/*
 * A lista é LITERAL de propósito: `integravel()` liga a cobrança (o catálogo é o roteador de
 * `/v1/consultas/{slug}`), então abrir uma porta nova tem de ser uma edição consciente aqui, não
 * um efeito colateral de publicar um card. Quem acrescentar uma API e vier corrigir este teste
 * está fazendo exatamente o gesto que ele existe para tornar visível.
 *
 * As três do registro de imóveis abriram em 2026-08-31; o CAR imóvel, em 2026-10-20, quando saiu da
 * revenda; protestos em 2026-11-08; e em 2026-11-09 as quatro provadas por smoke: certidão cível do
 * TJMG, CND estadual unificada, processos do TJMG pelo eproc e devedores da PGFN.
 *
 * 🔴 **Em 2026-11-10 entraram três, e uma delas é a correção de um doc que mentia.**
 *
 * - **`cndt`**: o review de 16/10 registrava a decisão do Felipe de abrir, e `cndt.md` publicava
 *   "§API pública — ABERTA em 2026-10-16 (beta)" — mas o código seguia `somenteAdmin()`, então o
 *   integrador que lesse a página levava 404. Conferido agora, não herdado: `pronta()` true,
 *   provider `rpa_cndt` (faixa própria), `precoCobreCusto()` true, 14/14 emissões em 14 dias.
 * - **`cnd-estadual-mg` e `cnd-estadual-rs`**: os dois primeiros da família por UF
 *   ({@see \App\Services\Api\EspecificacaoCndEstadualPorUfBase}), e os únicos dos dezessete
 *   endpoints de caminho próprio cujo gate estava liberado naquele momento.
 *
 * 🔴 **Ainda em 10/11, mais ONZE — e as duas decisões são diferentes.**
 *
 * - **`cnd-estadual-mt`**: o gate do MT foi ABERTO depois de ato real (CND 0065762225, negativa,
 *   30,65 s, R$ 0 de origem), e ele só funcionou depois de um conserto no
 *   `SefazMtCndProvider`: a tela de espera passou a vir com `<meta refresh content="15">` sem
 *   `url=`, e a primeira tentativa do dia devolveu `retry` em 0,47 s **com o requerimento já
 *   aberto na origem** — ato feito, documento abandonado.
 * - **Sete das dez da revenda** (AC PA PE RJ RN RO TO): UFs SEM caminho nosso, abertas por decisão
 *   do Felipe pela REVENDA, na faixa de revenda (R$ 0,66 / R$ 0,39). É exceção explícita a duas
 *   regras desta casa, e elas seguem valendo para as **14** UFs cujo caminho nosso existe e está
 *   com o gate fechado: essas continuam fora desta lista, respondendo 404 ao cliente.
 *   🔴 As três que faltam das dez autorizadas — ES, PR, PI — foram REPROVADAS pela sondagem paga do
 *   mesmo dia e viraram card sem endpoint. Autorização não é prova: foi a medição que decidiu.
 *
 * 🔴 **Ainda em 2026-11-09, mais três — e duas delas eram as que este teste registrava como
 * FALHADAS no smoke.** O que mudou não foi a origem:
 *
 * - **TRF6** não estava "barrado pelo F5". O F5 existe, e é por isso que o portal pede navegador
 *   honesto; o que derrubava a consulta era a allowlist da nossa ponte
 *   (`docker/rpa/ferramentas/eproc-transporte-atendente.mjs`), sem `eproc1g.trf6.jus.br`. Corrigida,
 *   a fonte leu o `6024237-62.2025.4.06.3800` com 96 movimentações.
 * - **Criminal do TJMG** não repetiu o `615`: o ato saiu e o PDF veio como "CERTIDÃO CRIMINAL E DE
 *   EXECUÇÃO PENAL NEGATIVA" (solicitação 202611090036457575), que era justamente o título que
 *   faltava ver.
 * - **CND municipal direta** entrou com a cobertura que tem: Piumhi/MG, um município.
 *
 * As demais seguem card.
 */
// Sem a quantidade no nome: a linha de base do CI guarda a falha PELO NOME, e cada API aberta o
// renomeava e virava "falha nova" (além de conflitar entre PRs). A contagem é a própria lista.
it('as APIs abertas são exatamente as provadas; gate fechado e sondagem reprovada, não', function () {
    // A cadeia dominial abre por flag (`CONSULTAS_REGISTRADORES_CADEIA_DOMINIAL_HABILITADO`), ligada
    // no `.env` de produção. O app-test a herdava dele e o CI não: o teste só passava aqui.
    config(['consultas.registradores.cadeia_dominial.habilitado' => true]);
    // Certidões por tipo do RI Digital: API aberta junto com a tela, abertas a todos em produção desde 05/12/2026.
    config(['consultas.registradores.certidoes_tipo.habilitado' => true, 'consultas.registradores.certidoes_tipo.somente_admin' => false,
        'consultas.registradores.certidoes_tipo.fechadas' => []]);
    // Pesquisa nacional: API aberta junto com a tela (05/12/2026).
    config(['consultas.registradores.previa_nacional.habilitado' => true, 'consultas.registradores.previa_nacional.somente_admin' => false]);
    // CND estadual AP (07/12/2026): o `pronta()` exige o endereço do atendente, que o `.env` de
    // produção tem e o CI não.
    config(['rpa.sefaz_ap.base_url' => 'http://rpa:3018']);
    // PB, DF e AM (08/12/2026): idem, atendentes 3019 no rpa e 3020/3021 no nó CJF.
    config(['rpa.sefaz_pb.base_url' => 'http://rpa:3019', 'rpa.sefaz_df.base_url' => 'http://rpa-cjf:3020',
        'rpa.sefaz_am.base_url' => 'http://rpa-cjf:3021']);
    // CE (09/12/2026): atendente 3023 no nó CJF.
    config(['rpa.sefaz_ce.base_url' => 'http://rpa-cjf:3023']);
    // SC (09/12/2026): atendente 3024 no nó CJF.
    config(['rpa.sefaz_sc.base_url' => 'http://rpa-cjf:3024']);
    // RR (09/12/2026): atendente 3025 no nó CJF.
    config(['rpa.sefaz_rr.base_url' => 'http://rpa-cjf:3025']);
    // SE (09/12/2026): atendente 3028 no nó CJF.
    config(['rpa.sefaz_se.base_url' => 'http://rpa-cjf:3028']);
    // AL (09/12/2026): atendente 3027 no nó CJF.
    config(['rpa.sefaz_al.base_url' => 'http://rpa-cjf:3027']);
    // Monitor registral: API aberta junto com a tela (06/12/2026).
    config(['consultas.registradores.monitor.habilitado' => true, 'consultas.registradores.monitor.somente_admin' => false]);
    // e-Protocolo: API aberta junto com a tela (07/12/2026).
    config(['consultas.registradores.eprotocolo.habilitado' => true, 'consultas.registradores.eprotocolo.somente_admin' => false]);
    // Pesquisa qualificada: API aberta junto com a tela (08/12/2026).
    config(['consultas.registradores.qualificada.habilitado' => true, 'consultas.registradores.qualificada.somente_admin' => false]);

    $integraveis = array_keys(array_filter(
        app(CatalogoApisProprias::class)->todas(),
        fn (EspecificacaoApi $s) => $s->integravel(),
    ));

    expect($integraveis)->toBe([
        'pesquisa-previa-bens',
        'visualizacao-matricula',
        'certidao-inteiro-teor',
        // Cadeia dominial (ONR), aberta em 24/11/2026 (PR #26) sem entrar nesta lista: o teste
        // falhava na main desde então. Conferido em 29/11/2026.
        'certidao-cadeia-dominial',
        // Pesquisa qualificada (08/12/2026): cotação dos cartórios no robô, pedido com a versão e a situação das respostas pelo GET.
        'pesquisa-qualificada',
        // Monitor registral (06/12/2026): cotação no robô, pedido com a versão e um GET do pedido até o fim.
        'monitor-registral',
        // e-Protocolo (07/12/2026): título em /v1/anexos, prenotação cotada no robô e a situação no cartório pelo GET do pedido.
        'protocolo-eletronico',
        // Pesquisa prévia nacional (05/12/2026): orçamento na hora, um lote da prévia por estado.
        'pesquisa-previa-nacional',
        // Abertas em 2026-11-09, cada uma com smoke pago autorizado no alvo próprio e desfecho
        // registrado no ledger do provedor. A CND estadual é a UNIFICADA (UF por parâmetro) e
        // atende MG e RS — a cobertura é derivada do resolver, não escrita.
        'certidao-tjmg-civel',
        // Criminal aberta depois do ato real de 09/11: o veredito desta família sai do TÍTULO do
        // PDF, e até aquele dia nenhum título criminal havia sido visto.
        'certidao-tjmg-criminal',
        // Aberta em 10/11: o doc dizia "aberta desde 16/10" e o código era `somenteAdmin()`.
        'cndt',
        // Cobertura de UM município (Piumhi/MG), derivada de `CndMunicipalDiretaFonte`: fora dela a
        // consulta é recusada na entrada, sem cobrar.
        'cnd-municipal-direta',
        // Certidão de IPTU: a geral abre quando alguma cidade está provada, e cada cidade provada
        // ganha o seu endpoint no fim da lista. Emissões pelo alvo do endpoint em 29/11/2026.
        'certidao-iptu',
        // A UNIFICADA: a UF é parâmetro, a cobertura é derivada do resolver (MG e RS).
        'cnd-estadual',
        // Caminho NOSSO, faixa própria R$ 0,33 / R$ 0,19. As outras 7 UFs de caminho próprio
        // existem, respondem 404 ao cliente e aparecem na asserção de `somenteAdmin()` abaixo.
        'cnd-estadual-mg',
        'cnd-estadual-rs',
        // Abaixo, as de caminho próprio abertas depois, na ordem do catálogo (alfabética por UF):
        // AP em 07/12/2026 (PDF próprio de 02/11, atendente de pé) e PB, DF e AM em 08/12/2026, sem a
        // trava dos dois CNPJs do piloto, todas por ordem do Felipe com a revenda sem saldo; volume
        // sustentado não medido. BA, GO e MS abriram na NOITE de 10/11/2026, cada uma com ato real
        // ANTES do gate, no CNPJ da casa e R$ 0 de origem: BA negativa 20265672231 (2,68 s), GO
        // negativa 77624428 e MS negativa 210059/2026 — esta última uma REEMISSÃO da vigente
        // (`reemissao_vigente`, emissão 07/10), que é como o PNDFIS responde. No mesmo smoke MA
        // devolveu `retry` e PR `403` de reputação de egresso DEPOIS de comprar o token: as duas seguem
        // fechadas por MEDIÇÃO, e é por isso que não estão nesta lista.
        'cnd-estadual-al',
        'cnd-estadual-am',
        'cnd-estadual-ap',
        'cnd-estadual-ba',
        'cnd-estadual-ce',
        'cnd-estadual-df',
        'cnd-estadual-go',
        'cnd-estadual-ma',
        'cnd-estadual-ms',
        'cnd-estadual-mt',
        'cnd-estadual-pb',
        'cnd-estadual-rr',
        'cnd-estadual-sc',
        'cnd-estadual-se',
        'cnd-estadual-sp',
        // 🔴 SETE das dez UFs sem caminho nosso, pela REVENDA e na faixa de revenda (R$ 0,66 /
        // R$ 0,39). O Felipe autorizou as DEZ em 10/11/2026; a sondagem paga do mesmo dia reprovou
        // três, e elas ficaram de fora — ES (`615`, API do provedor pausada), PR (`609`) e PI
        // (`609` na chamada de uma etapa). Quem decide é `api.cnd_estadual_revenda_ufs`, lida por
        // `EspecificacaoCndEstadualRevendaPorUfBase::integravel()`: as três têm CARD e não têm
        // endpoint, em vez de um endpoint que devolveria `602` para sempre.
        'cnd-estadual-ac',
        'cnd-estadual-pa',
        'cnd-estadual-pe',
        'cnd-estadual-rj',
        'cnd-estadual-rn',
        'cnd-estadual-ro',
        'cnd-estadual-to',
        // 23/11/2026: por nome, com resultado (Shell, 6 áreas) e sem, R$ 0 (DataGEO).
        'areas-contaminadas-sp',
        // 07/12/2026: AVCB pelo endereço do imóvel, provado R$ 0,01 (Alfredo Pujol 930 vigente; rua inexistente estorna).
        'avcb-imovel-sp',
        // 07/12/2026: situação fiscal do imóvel em Itapecerica, provada R$ 0 (IPTU em aberto; inscrição inválida).
        'situacao-fiscal-imovel',
        // Abertas em 21/11/2026 pela medição de produção (60 dias) + smoke R$ 0 no CNPJ da casa.
        'siam-processos-mg',
        'car-imovel',
        'car-demonstrativo',
        'processos-tjgo-primeiro-grau',
        'processos-tjgo-segundo-grau',
        // 23/11/2026, depois da correção do Colégio Recursal no 1º grau (as "indeterminadas" eram
        // isso): Petrobras com processo, CNPJ da casa vazio.
        'processos-tjsp-primeiro-grau',
        // 24/11/2026, depois da correção do número inexistente na porta do eproc (saía `retry`).
        'processos-tjsp-segundo-grau',
        // 01/12/2026: eproc do TJSP por CPF/CNPJ, consulta avançada pública. USP 42 (1º) e 1 (2º),
        // CNPJ da casa vazio, CPF em laço fechado (docs/provedores/tjsp/smokes.md).
        'processos-tjsp-eproc-primeiro-grau',
        'processos-tjsp-eproc-segundo-grau',
        // 21/11/2026: e-SAJ 1º grau TJAL/TJCE/TJAC, cada um provado COM processo (Petrobras/Vale)
        // e SEM (CNPJ da casa).
        'processos-tjal-primeiro-grau',
        'processos-tjce-primeiro-grau',
        'processos-tjac-primeiro-grau',
        // 23/11/2026: Bradesco com processo, CNPJ da casa vazio. Base parcial (acervo não migrado
        // para o Projudi) publicada em nota.
        'processos-tjam-primeiro-grau',
        'processos-tjmg-primeiro-grau',
        // Aberta em 09/11 depois de a ponte do Chrome honesto passar a aceitar o host do 1º grau.
        'processos-trf6-primeiro-grau',
        // Protestos abriram em 2026-11-08, a R$ 1,49 (sem data) e R$ 4,49 (com data).
        //
        // 🔴 A de RESUMO foi FECHADA em 2026-11-11: a Sollos tirou as consultas #39 (PF) e #40 (PJ)
        // do nosso contrato (`400 "Esta consulta está desativada."`, lote #1110 da API da LM), a
        // fonte está em manutenção e a porta devolveria `602` para sempre. Card fica, endpoint não
        // — a mesma escolha de ES/PR/PI na CND estadual. Reabrir é reativar as consultas na Sollos
        // (o `GET /consultas` gratuito diz quando voltarem) e devolver o `integravel()`.
        'protestos',
        // 21/11/2026: 27 consultas de 7 clientes em 60 dias, 100%, base local (R$ 0 de origem).
        'participacao-societaria',
        'devedores-pgfn',
        // Certidões por tipo do RI Digital (05/12/2026): orçamento é cotação R$ 0 no robô, o pedido confirma pela regra da
        // tela. Ordem do registro no catálogo. A de usucapião leva os documentos por `POST /v1/anexos` (05/12/2026).
        'certidao-onus-reais', 'certidao-vintenaria', 'certidao-transcricao', 'certidao-documento-arquivado', 'certidao-propriedade',
        'certidao-pacto-antenupcial', 'certidao-convencao-condominio', 'certidao-livro3-garantias', 'certidao-livro3-auxiliar',
        'certidao-agronegocio', 'certidao-por-quesitos', 'certidao-negativa-penhor', 'certidao-situacao-juridica', 'certidao-usucapiao',
        // Da TABELA (`config/api_tribunais.php`), depois das classes, na ordem das linhas. Cada uma
        // provada em 21/11/2026 com processo (empresa grande) e sem (CNPJ da casa).
        'processos-tjac-segundo-grau',
        'processos-tjal-segundo-grau',
        'processos-tjce-segundo-grau',
        // Reprova de 22/11/2026: Petrobras 1 (8.04) e CNPJ da casa vazio.
        'processos-tjam-segundo-grau',
        'processos-tjms-primeiro-grau',
        'processos-tjms-segundo-grau',
        'processos-tjac-eproc-primeiro-grau',
        'processos-tjac-eproc-segundo-grau',
        'processos-tjba-eproc-primeiro-grau',
        'processos-tjmg-segundo-grau',
        'processos-tjms-eproc-primeiro-grau',
        'processos-tjpr-primeiro-grau',
        'processos-tjpr-segundo-grau', // reprova 22/11: Estado do PR 85 (8.16)
        'processos-tjrj-primeiro-grau',
        'processos-tjrj-segundo-grau',
        'processos-tjsc-primeiro-grau',
        'processos-tjsc-segundo-grau',
        'processos-tjse-primeiro-grau',
        'processos-trf2-es-primeiro-grau',
        'processos-trf2-rj-primeiro-grau',
        'processos-trf2-segundo-grau',
        'processos-trf6-segundo-grau',
        'processos-tjdft-primeiro-grau',
        'processos-tjdft-segundo-grau',
        'processos-tjpe-primeiro-grau',
        'processos-tjpe-segundo-grau',
        'processos-tjma-primeiro-grau',
        'processos-tjma-segundo-grau',
        'processos-tjrn-primeiro-grau',
        'processos-tjrn-segundo-grau',
        'processos-tjpb-primeiro-grau',
        'processos-tjro-segundo-grau',
        'processos-tjap-segundo-grau', // reprova 22/11: vazio limpo na 3ª tentativa
        'processos-tjce-pje-primeiro-grau',
        'processos-trf3-primeiro-grau',
        'processos-trf3-segundo-grau',
        'processos-trf5-segundo-grau',
        'processos-trf1-primeiro-grau',
        'processos-trf1-segundo-grau',
        'processos-trf4-primeiro-grau',
        'processos-trf4-segundo-grau',
        'processos-tjmt-primeiro-grau',
        'processos-tjmt-segundo-grau',
        'processos-tjrr-primeiro-grau',
        // Certidões da TABELA (`api_tribunais.certidoes`), na ordem das linhas: PDF emitido no CNPJ da
        // casa (ou no CPF do dono, nas só PF) em 21-22/11/2026, negativa, com o documento impresso.
        'certidao-justica-federal-civel',
        'certidao-justica-federal-criminal',
        'certidao-justica-federal-eleitoral',
        'certidao-tjal-civel',
        'certidao-tjal-criminal',
        'certidao-tjal-falencia',
        'certidao-tjba-civel',
        'certidao-tjba-criminal',
        'certidao-tjba-falencia',
        'certidao-tjba-interdicao',
        'certidao-tjba-inventario',
        'certidao-tjba-juizado-civel',
        'certidao-tjba-juizado-criminal',
        'certidao-tjba-criminal-segundo-grau',
        'certidao-tjba-eleitoral-segundo-grau',
        'certidao-tjdft-civel',
        'certidao-tjdft-criminal',
        'certidao-tjdft-especial',
        'certidao-tjdft-falencia',
        'certidao-tjes-primeiro-grau',
        'certidao-tjes-civel-segundo-grau',
        'certidao-tjes-criminal-segundo-grau',
        'certidao-tjgo-civel-primeiro-grau-pf',
        'certidao-tjgo-criminal-primeiro-grau-pf',
        'certidao-tjgo-civel-segundo-grau-pf',
        'certidao-tjgo-civel-segundo-grau-pj',
        'certidao-tjgo-criminal-segundo-grau-pf',
        'certidao-tjgo-criminal-segundo-grau-pj',
        // Aberta em 24/11/2026 com a sessão gov.br liberada pelo Felipe (pedidos 156 e 157, PJ e PF).
        'certidao-tjms-civel',
        'certidao-tjms-crime-militar',
        'certidao-tjms-criminal',
        'certidao-tjms-falencia',
        'certidao-tjms-inventarios',
        'certidao-tjmt-civel',
        'certidao-tjmt-criminal',
        'certidao-tjmt-civel-segundo-grau',
        'certidao-tjmt-criminal-segundo-grau',
        'certidao-tjmt-eleitoral-segundo-grau',
        'certidao-tjrj-criminal',
        'certidao-tjrj-falencia',
        'certidao-tjrs-civel',
        'certidao-tjrs-criminal',
        'certidao-tjrs-execucao-fiscal',
        'certidao-tjrs-execucao-patrimonial',
        'certidao-tjrs-falencia',
        'certidao-tjrs-familia',
        'certidao-tjrs-folha-corrida',
        'certidao-tjrs-inelegibilidade-criminal',
        'certidao-tjrs-insolvencia',
        'certidao-tjrs-orfanologica',
        'certidao-tjsp-civel',
        'certidao-tjsp-criminal',
        'certidao-tjsp-falencias',
        'certidao-tjsp-inventarios',
        'certidao-trf3-civel',
        'certidao-trf3-criminal',
        'certidao-trf3-eleitoral',
        'certidao-trf6-civel',
        'certidao-trf6-criminal',
        'certidao-trf6-eleitoral',
        'certidao-iptu-alfenas',
        'certidao-iptu-araras',
        'certidao-iptu-araruama',
        'certidao-iptu-atibaia',
        'certidao-iptu-barbacena',
        'certidao-iptu-barra-bonita',
        'certidao-iptu-batatais',
        'certidao-iptu-belo-horizonte',
        'certidao-iptu-cachoeiras-de-macacu',
        'certidao-iptu-caieiras',
        'certidao-iptu-campinas',
        'certidao-iptu-claudio',
        'certidao-iptu-divinopolis',
        'certidao-iptu-ferraz-de-vasconcelos',
        'certidao-iptu-formiga',
        'certidao-iptu-ibirite',
        'certidao-iptu-igaracu-do-tiete',
        'certidao-iptu-itapeva',
        'certidao-iptu-itauna',
        'certidao-iptu-jacarei',
        'certidao-iptu-japeri',
        'certidao-iptu-jardinopolis',
        'certidao-iptu-lagoa-da-prata',
        'certidao-iptu-maua',
        'certidao-iptu-montes-claros',
        'certidao-iptu-nilopolis',
        'certidao-iptu-niteroi',
        'certidao-iptu-pinheiral',
        'certidao-iptu-porto-ferreira',
        'certidao-iptu-poa',
        'certidao-iptu-resende',
        'certidao-iptu-rio-de-janeiro',
        'certidao-iptu-santa-fe-do-sul',
        'certidao-iptu-santa-rita-do-passa-quatro',
        'certidao-iptu-santa-rosa-de-viterbo',
        'certidao-iptu-serrana',
        'certidao-iptu-socorro',
        'certidao-iptu-sorocaba',
        'certidao-iptu-sao-paulo',
        'certidao-iptu-varginha',
        'certidao-iptu-vila-velha',
        'certidao-iptu-vitoria',
    ]);
    // Teste interno (2026-10-16): rota existe, cliente toma 404 (`CatalogoApisProprias::abertaPara`).
    // 🔴 O exemplo de `somenteAdmin()` era a `cndt`, que abriu em 10/11/2026. Agora é uma UF da
    // família da CND estadual cujo gate está fechado: a rota existe para admin provar o ato, e o
    // cliente toma 404. SP era o exemplo até abrir em 08/12/2026, depois MA, que abriu em 09/12: o gate
    // do MA é fechado aqui mesmo, para o exemplo não depender do que está aberto.
    expect(app(CatalogoApisProprias::class)->porSlug('certidao-inteiro-teor')->somenteAdmin())->toBeFalse()
        ->and(app(CatalogoApisProprias::class)->porSlug('cndt')->somenteAdmin())->toBeFalse();
    config()->set('advocacia.fontes_publicas_liberadas', array_values(array_diff((array) config('advocacia.fontes_publicas_liberadas'), ['cnd_estadual_direta_ma'])));
    app()->forgetInstance(CatalogoApisProprias::class);
    expect(app(CatalogoApisProprias::class)->porSlug('cnd-estadual-ma')->somenteAdmin())->toBeTrue();
    expect(app(EspecificacaoPesquisaPreviaBens::class)->integravel())->toBeTrue();
});

/**
 * 🔴 **`finalidade` saiu da API inteira em 2026-11-09** (decisão do Felipe), e este teste é o
 * inverso exato do que existia aqui: antes ele exigia o campo em toda fonte sensível, agora proíbe
 * o campo em qualquer spec.
 *
 * A asserção é sobre TODAS as specs, não só as sensíveis, porque o campo também era publicado
 * pelas comuns (era o gate do cadastro de PF nova). Publicar de novo em uma só já reabre o
 * contrato pela metade: a doc prometeria uma declaração que o `ExecutarConsultaController` não lê
 * mais, e o cliente mandaria um campo que o `validate()` descarta em silêncio.
 */
it('nenhuma spec publica `finalidade` — o campo saiu da API', function () {
    $sensiveis = app(CatalogoFontesAvulsas::class)->chavesSensiveis();
    $sensiveisVistas = 0;

    foreach (app(CatalogoApisProprias::class)->todas() as $slug => $spec) {
        if (in_array((string) $spec->chaveFonte(), $sensiveis, true)) {
            $sensiveisVistas++;
        }

        $nomes = collect($spec->parametros())->pluck('nome');

        expect($nomes->contains('finalidade'))->toBeFalse(
            "`{$slug}` publica `finalidade`, que não existe mais nesta API",
        );
    }

    // O laço passou por fonte sensível — que é justamente onde o campo era obrigatório e de onde a
    // tentação de recolocá-lo vai vir.
    expect($sensiveisVistas)->toBeGreaterThan(0);
});

/**
 * O que sobrou do contrato de entrada depois que `finalidade` saiu (2026-11-09): toda API aberta
 * endereça o alvo por documento, e documento pode ser CPF.
 *
 * 🔴 A versão anterior deste teste exigia `finalidade` em toda API roteável, escrita depois do 422
 * de cliente real de 2026-10-29 (conta 101, `pesquisa-previa-bens`): o payload estava certo em tudo
 * o que a tabela de parâmetros publicava, e o campo que faltava existia só dentro de `notas()`. A
 * lição continua valendo e é por isso que `cpf_cnpj` segue asserido aqui — **nota não é contrato**,
 * o OpenAPI é gerado de `parametros()`. O que mudou é que o campo exigido deixou de existir.
 */
it('toda API aberta a cliente documenta `cpf_cnpj`, que é como o alvo é endereçado', function () {
    $catalogo = app(CatalogoApisProprias::class);
    $vistas = 0;

    foreach ($catalogo->todas() as $slug => $spec) {
        if (! $catalogo->roteavel($spec)) {
            continue;
        }

        $nomes = collect($spec->parametros())->pluck('nome');

        expect($nomes)->toContain('cpf_cnpj');

        $vistas++;
    }

    expect($vistas)->toBeGreaterThan(0);
});

/**
 * Um slug que está publicado como CARD e não tem endpoint — nem aberto, nem de admin.
 *
 * Derivado de `roteavel()`, que é a própria regra que decide se a rota nasce. Escrever o slug à mão
 * fazia o teste quebrar a cada API aberta (duas vezes em 09/11/2026), e o reparo óbvio — trocar por
 * outro slug — é o que desgasta a asserção até ela não guardar mais nada.
 */
function cardSemEndpoint(): string
{
    $catalogo = app(CatalogoApisProprias::class);

    foreach ($catalogo->todas() as $slug => $spec) {
        if (! $catalogo->roteavel($spec)) {
            return (string) $slug;
        }
    }

    throw new RuntimeException(
        'Nenhuma spec publicada como card: toda spec do catálogo tem endpoint. Se isso passou a ser '
        .'verdade de propósito, estes dois testes perderam o objeto e precisam ser repensados, não '
        .'remendados.'
    );
}

it('token novo (todas as APIs) não abre card sem endpoint: a rota não existe', function () {
    [$conta, $owner] = contaComSaldo();

    // Desde 2026-10-16 o token não escolhe API (`consultas:todas`), então a defesa de card sem
    // endpoint é só a ROTA — e ela não é gerada para o card.
    //
    // 🔴 **O card do exemplo é DERIVADO, não escrito.** Era `certidao-tjmg-civel`, que abriu em
    // 2026-11-09; virou `cnd-municipal-direta`, que abriu no MESMO DIA, horas depois. Um slug fixo
    // aqui transforma "abri uma API" em "quebrei um teste de segurança", e o reparo apressado é
    // trocar o slug — perdendo de vista que o que se guarda é a ROTA não existir para card.
    $slugCard = cardSemEndpoint();
    $texto = app(TokenApiService::class)->emitir($conta, $owner, 'ERP')['texto'];

    $this->postJson("/v1/consultas/{$slugCard}", ['cpf_cnpj' => '11222333000181'], [
        'Authorization' => "Bearer {$texto}",
        'Idempotency-Key' => (string) Str::uuid(),
    ])->assertStatus(404);
    expect(App\Models\ConsultaLote::where('user_id', $owner->id)->count())->toBe(0);
});

it('token ANTIGO de card sem endpoint continua sem abrir porta nenhuma', function () {
    [$conta, $owner] = contaComSaldo();

    // Token emitido ANTES da regra nova continua válido — revogar credencial de cliente por causa
    // de uma regra nova quebraria integração alheia sem aviso. Por isso a defesa da ROTA precisa
    // continuar de pé: é ela que segura este caso. Criado por `createToken()` para simular o que
    // já está no banco, sem passar pela validação de hoje.
    $slugCard = cardSemEndpoint();
    $texto = $conta->createToken('Legado', ["consultas:{$slugCard}"])->plainTextToken;

    $this->postJson("/v1/consultas/{$slugCard}", ['cpf_cnpj' => '11222333000181'], [
        'Authorization' => "Bearer {$texto}",
        'Idempotency-Key' => (string) Str::uuid(),
    ])
        // 404 do ROTEADOR: a rota nem existe. É isso que separa "card publicado" de "consulta
        // vendida", e não some porque a emissão ficou mais rígida.
        ->assertStatus(404);

    // O que este teste realmente guarda: ZERO lote. Card publicado não pode ter criado pedido,
    // porque pedido criado é dinheiro em movimento.
    expect(App\Models\ConsultaLote::count())->toBe(0);
});

it('não registra rota de orçamento nem de consulta para os cards', function () {
    $rotas = collect(Route::getRoutes()->getRoutes())->map(fn ($r) => $r->uri())->all();

    foreach (app(CatalogoApisProprias::class)->todas() as $slug => $spec) {
        // `roteavel()`: abertas + as de teste interno só para admin (2026-10-16).
        $roteavel = app(CatalogoApisProprias::class)->roteavel($spec);
        $tem = in_array("v1/consultas/{$slug}", $rotas, true);
        expect($tem)->toBe($roteavel, "rota de `{$slug}` não bate com roteavel()");
        expect(in_array("v1/orcamento/{$slug}", $rotas, true))->toBe($roteavel);
    }
});

/**
 * 🔴 **O inverso do que este teste afirmava até 2026-11-09.** Ele guardava o `422` que recusava
 * fonte sensível sem `finalidade` declarada — o controle que, desde 2026-08-28, substituiu o escopo
 * não-emissível e sustentava a venda das investigativas por API. O campo foi retirado da API por
 * decisão do Felipe, então o que precisa de guarda agora é o oposto: a chamada SEM declaração de
 * propósito tem de passar, senão o cliente leva um 422 por um campo que a doc não publica mais.
 *
 * O controle que sobra para fonte sensível é de ACESSO, não de propósito: a liberação por conta
 * (`advocacia.fontes_liberacao_por_conta` + `FonteSensivel::liberadaPara`, `403` antes de qualquer
 * efeito), coberta em `FonteSensivelLiberacaoApiTest`. Aqui a lista fica vazia de propósito, para
 * medir só o que esta mudança tirou.
 */
it('fonte sensível roda sem finalidade: o gate de propósito não existe mais', function () {
    config()->set('advocacia.fontes_sensiveis', ['pesquisa_previa_bens' => true]);
    config()->set('advocacia.fontes_liberacao_por_conta', []);
    config()->set('rpa.ativo', true);
    config()->set('rpa.token', 'token-de-teste');
    Bus::fake();

    [$conta, $owner] = contaComSaldo();
    $texto = app(TokenApiService::class)
        ->emitir($conta, $owner, 'ERP', ['consultas:pesquisa-previa-bens'])['texto'];

    // PJ de propósito: o antigo gate do cadastro de PF nova era outra regra, e usá-la aqui mediria
    // a coisa errada.
    $r = $this->postJson('/v1/consultas/pesquisa-previa-bens', [
        'cpf_cnpj' => '11222333000181',
        'uf' => 'SP',
    ], ['Authorization' => "Bearer {$texto}", 'Idempotency-Key' => (string) Str::uuid()]);

    $r->assertStatus(202);
    expect(App\Models\ConsultaLote::count())->toBe(1);

    // Nenhuma recusa pode mais citar o campo — nem aqui, nem em qualquer outra regra que venha a
    // falar de LGPD na entrada.
    expect(collect((array) $r->json('errors'))
        ->filter(fn ($e) => str_contains(mb_strtolower((string) $e), 'finalidade'))
        ->all())->toBe([]);
});

it('renderiza o marketplace e a doc de TODAS as specs', function () {
    [, $owner] = contaComSaldo();
    $this->actingAs($owner);

    // O índice: 14 cards, e o do card em construção não pode sumir por causa do filtro de estado.
    $indice = $this->get('/app/apis');
    $indice->assertOk();

    foreach (app(CatalogoApisProprias::class)->todas() as $slug => $spec) {
        $indice->assertSee($spec->nome(), false);

        // 🔴 A doc é gerada da spec, então cada spec nova é uma página que NUNCA foi renderizada.
        // A view lê `cobertura()` por `method_exists` e faz `min()` sobre os preços — uma spec sem
        // cobertura ou com preço nulo quebra ali, e o erro só apareceria com o cliente na tela.
        $this->get("/app/apis/{$slug}")
            ->assertOk()
            ->assertSee($spec->nome(), false);
    }
});

/** @return array{0: App\Models\Account, 1: User} */
function contaComSaldo(float $saldo = 200.0): array
{
    $owner = User::factory()->create(['empresa' => 'Conta API catálogo']);
    assinarPlanoTeste($owner);
    $conta = app(AccountService::class)->ensureForOwner($owner)->account;
    liberarApiTeste($owner);
    $conta->refresh();

    // Empresa própria nasce por middleware do grupo `web`, que não roda em rota de API.
    Cliente::create([
        'user_id' => $owner->id,
        'tipo_pessoa' => 'PJ',
        'documento' => '11222333000181',
        'nome' => 'Conta API catálogo',
        'razao_social' => 'Conta API catálogo',
        'is_empresa_propria' => true,
        'ativo' => true,
    ]);

    app(SaldoService::class)->add($owner, $saldo, type: 'purchase', description: 'Teste');

    return [$conta, $owner];
}

it('as cinco abertas em 21/11 respondem 401 sem token, nao 404', function () {
    foreach ([
        'participacao-societaria', 'siam-processos-mg', 'processos-tjal-primeiro-grau',
        'processos-tjce-primeiro-grau', 'processos-tjac-primeiro-grau',
    ] as $slug) {
        $this->postJson("/v1/consultas/{$slug}", [])->assertStatus(401);
    }
});

it('tjsp 1o grau, tjam 1o grau e areas contaminadas abriram em 23/11; tjsp 2o grau em 24/11', function () {
    foreach (['processos-tjsp-primeiro-grau', 'processos-tjam-primeiro-grau', 'areas-contaminadas-sp', 'processos-tjsp-segundo-grau'] as $slug) {
        $this->postJson("/v1/consultas/{$slug}", [])->assertStatus(401);
    }
});

it('linhas da tabela abertas em 22/11 respondem 401 e as reprovadas na prova seguem 404', function () {
    foreach ([
        'processos-tjrj-primeiro-grau', 'processos-tjdft-primeiro-grau', 'processos-trf1-primeiro-grau', 'processos-trf1-segundo-grau',
        'processos-trf2-rj-primeiro-grau', 'processos-tjrr-primeiro-grau',
        'processos-tjam-segundo-grau', 'processos-tjpr-segundo-grau', 'processos-tjap-segundo-grau',
    ] as $slug) {
        $this->postJson("/v1/consultas/{$slug}", [])->assertStatus(401);
    }
    foreach ([
        'processos-tjms-eproc-segundo-grau', 'processos-tjto-primeiro-grau', 'processos-tjto-segundo-grau',
        'processos-tjba-pje-primeiro-grau', 'processos-tjba-pje-segundo-grau',
    ] as $slug) {
        $this->postJson("/v1/consultas/{$slug}", [])->assertStatus(404);
    }
});

it('o trf2 avisa que a busca casa o cnpj exato do cadastro', function () {
    foreach (['processos-trf2-es-primeiro-grau', 'processos-trf2-rj-primeiro-grau', 'processos-trf2-segundo-grau'] as $slug) {
        expect(collect(app(CatalogoApisProprias::class)->porSlug($slug)->notas())->pluck('titulo')->all())
            ->toContain('A busca casa o CNPJ exato do cadastro', 'O prazo vem escrito no evento');
    }
});

it('tjrn, tjpb e trf3 avisam a trava de uma busca a cada 90 segundos', function () {
    foreach ([
        'processos-tjrn-primeiro-grau', 'processos-tjrn-segundo-grau', 'processos-tjpb-primeiro-grau',
        'processos-trf3-primeiro-grau', 'processos-trf3-segundo-grau',
    ] as $slug) {
        expect(collect(app(CatalogoApisProprias::class)->porSlug($slug)->notas())->pluck('titulo')->all())
            ->toContain('Uma busca a cada 90 segundos', 'Não é certidão');
    }
});

it('as duas apis de 1º grau do tjce apontam uma para a outra', function () {
    // O processo novo nasce no PJe (`3…`) e o e-SAJ não o vê; o antigo não migrado fica só no
    // e-SAJ (docs/provedores/tjce/README.md, 24/10/2026). Cobrir o tribunal exige as duas.
    $catalogo = app(CatalogoApisProprias::class);

    foreach ([
        'processos-tjce-primeiro-grau' => 'processos-tjce-pje-primeiro-grau',
        'processos-tjce-pje-primeiro-grau' => 'processos-tjce-primeiro-grau',
    ] as $slug => $outra) {
        $nota = collect($catalogo->porSlug($slug)->notas())->firstWhere('titulo', 'O 1º grau do Ceará tem dois sistemas');

        expect($nota)->not->toBeNull($slug)
            ->and(implode(' ', $nota['paragrafos']))->toContain("`{$outra}`");
    }
});

it('o tjto depende de login gov.br e fica fechado pela regra da sessão', function () {
    // `TjtoTransporte::disponivel()` lê o batimento do atendente logado no gov.br (Chrome `:96`):
    // a sessão cai e a API venderia `retry`. Foi o que a prova de 21/11/2026 mediu.
    $tjto = collect(config('api_tribunais.processos'))->where('tribunal', 'tjto');

    expect($tjto)->toHaveCount(2)
        ->and($tjto->pluck('sessao')->unique()->all())->toBe(['govbr']);
});
