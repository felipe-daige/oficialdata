<?php

use App\Http\Controllers\Api\V1\CartoriosController;
use App\Http\Controllers\Api\V1\ConsultaDocumentoController;
use App\Http\Controllers\Api\V1\ConsultaProtocoloController;
use App\Http\Controllers\Api\V1\ExecutarConsultaController;
use App\Http\Controllers\Api\V1\OrcamentoController;
use App\Http\Controllers\Api\V1\TokenIntrospecaoController;
use App\Services\Api\CatalogoApisProprias;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API pública — /v1
|--------------------------------------------------------------------------
|
| Contrato: docs/plataforma/api/padrao-de-implementacao.md
|
| 🔴 Este arquivo NÃO é o `routes/api.php`. Aquele está montado sob `/api` e guarda o health
| check e os dois webhooks do Mercado Pago — endereços que já existem e que um cliente externo
| não deve alcançar por engano. A API vendida mora em `/v1/...` na raiz, que é o caminho que a
| documentação publica (`EspecificacaoApi::caminho()`), e é registrado no `bootstrap/app.php`.
|
| Fase 1 (a porta) entrega só a autenticação. Os endpoints de consulta entram com o envelope e
| o dinheiro — e cada um leva `api.escopo:{slug}`, nunca só `api.token`.
*/

Route::prefix('v1')
    ->middleware(['api.log', 'api.token', 'throttle:api'])
    ->name('api.v1.')
    ->group(function () {

        /*
        | Introspecção do próprio token: quem sou eu, o que posso e até quando.
        |
        | Existe porque integrar às cegas é caro: sem ele, a primeira prova de que o token e o
        | escopo estão certos seria uma consulta PAGA — e um token com escopo errado só
        | apareceria como 403 no meio da produção do cliente. É a mesma função do `GET /user`
        | do GitHub. Não cobra, não chama origem nenhuma.
        */
        Route::get('/token', TokenIntrospecaoController::class)->name('token');

        /*
        | Localizador de serventias: "quais RIs existem aqui e o que envio para endereçar um?".
        |
        | Existe porque o pedido de cartório exige ordinal, município DA SERVENTIA e grafia exata, e
        | emolumento de endereço errado não volta. Lê só a tabela já carregada: NÃO cobra e não fala
        | com origem nenhuma, como o `/token`.
        |
        | Sem `api.escopo` e sem `api.idempotencia`, e não por descuido: não executa consulta, então
        | não há fonte para escopar nem retry que debite duas vezes. Basta estar autenticado.
        */
        Route::get('/cartorios', CartoriosController::class)->name('cartorios');

        /*
        | Orçamento — §3.1. Preço e disponibilidade do alvo REAL, sem executar e sem cobrar.
        |
        | É obrigatório, não conveniência: o emolumento da Pesquisa Prévia varia 16x entre UFs
        | (SP R$ 7,62 x RJ R$ 122,39). Sem orçar, o cliente só descobre o custo na fatura.
        |
        | 🔴 Uma ROTA POR FONTE, gerada a partir do catálogo — e não `/v1/orcamento` com o slug
        | no corpo. O slug precisa estar na rota para que `api.escopo:{slug}` seja estático:
        | escopo derivado do que o cliente manda é escopo que o cliente escolhe. O custo desta
        | escolha é que API nova exige `php artisan route:cache` no deploy, como qualquer rota.
        */
        // 🔴 `integravel()`, não `todas()`. O catálogo publica CARD e ENDPOINT pela mesma lista, e
        // boa parte das specs existe só para documentar uma API que ainda não abriu — em 10/11/2026
        // são **48 specs, 33 roteáveis** (18 abertas + 15 de admin) e **15 cards sem porta**. Gerar
        // rota para um card criaria uma porta que cobra por engano — a de consulta debita de verdade.
        // O controller repete a checagem: rota cacheada por `route:cache` sobrevive a um deploy que
        // mude o estado da spec, e a segunda tranca é o que impede a janela.
        // `roteavel()`: as abertas e as em teste só para admin (2026-10-16) — estas precisam da
        // rota; quem barra o cliente é `abertaPara()`, no controller.
        $catalogoRotas = app(CatalogoApisProprias::class);
        // 🔴 Spec MULTI-FONTE (busca processual nacional, 11/11/2026) fica fora deste laço: as rotas
        // genéricas executam UMA fonte. Ela tem controllers próprios, registrados logo abaixo.
        $integraveis = array_keys(array_filter(
            $catalogoRotas->todas(),
            fn ($spec) => $catalogoRotas->roteavel($spec)
                && ! $spec instanceof \App\Services\Api\Contracts\EspecificacaoMultiFonte
                && ! $spec instanceof \App\Services\Api\Contracts\EspecificacaoRotaPropria,
        ));

        $buscaNacional = $catalogoRotas->porSlug(\App\Services\Api\EspecificacaoBuscaProcessualNacional::SLUG);
        if ($buscaNacional !== null && $catalogoRotas->roteavel($buscaNacional)) {
            $slugBusca = $buscaNacional->slug();
            Route::post("/orcamento/{$slugBusca}", \App\Http\Controllers\Api\V1\OrcamentoBuscaProcessualNacionalController::class)
                ->middleware("api.escopo:{$slugBusca}")
                ->name("orcamento.{$slugBusca}");
            Route::post("/consultas/{$slugBusca}", \App\Http\Controllers\Api\V1\BuscaProcessualNacionalController::class)
                ->middleware(["api.escopo:{$slugBusca}", 'api.idempotencia'])
                ->name("consultas.{$slugBusca}");
        }

        $kyc = $catalogoRotas->porSlug(\App\Services\Api\EspecificacaoKycEmpresa::SLUG);
        if ($kyc !== null && $catalogoRotas->roteavel($kyc)) {
            $slugKyc = $kyc->slug();
            Route::post("/orcamento/{$slugKyc}", [\App\Http\Controllers\Api\V1\KycEmpresaController::class, 'orcamento'])
                ->middleware("api.escopo:{$slugKyc}")
                ->name("orcamento.{$slugKyc}");
            Route::post("/consultas/{$slugKyc}", \App\Http\Controllers\Api\V1\KycEmpresaController::class)
                ->middleware(["api.escopo:{$slugKyc}", 'api.idempotencia'])
                ->name("consultas.{$slugKyc}");
        }

        // Cadeia dominial (BETA): pedido grátis, orçamento do cartório e aprovação. Controllers próprios.
        $cadeia = $catalogoRotas->porSlug(\App\Services\Api\EspecificacaoRegistradoresCadeiaDominial::SLUG);
        if ($cadeia !== null && $catalogoRotas->roteavel($cadeia)) {
            $slugCadeia = $cadeia->slug();
            Route::post("/orcamento/{$slugCadeia}", [\App\Http\Controllers\Api\V1\CadeiaDominialController::class, 'orcar'])
                ->middleware("api.escopo:{$slugCadeia}")->name("orcamento.{$slugCadeia}");
            Route::post("/consultas/{$slugCadeia}", [\App\Http\Controllers\Api\V1\CadeiaDominialController::class, 'pedir'])
                ->middleware("api.escopo:{$slugCadeia}")->name("consultas.{$slugCadeia}");
            Route::post('/consultas/{protocolo}/aprovar', [\App\Http\Controllers\Api\V1\CadeiaDominialController::class, 'aprovar'])
                ->where('protocolo', '[0-9]+')->middleware("api.escopo:{$slugCadeia}")->name('consultas.cadeia.aprovar');
            Route::post('/consultas/{protocolo}/cancelar', [\App\Http\Controllers\Api\V1\CadeiaDominialController::class, 'cancelar'])
                ->where('protocolo', '[0-9]+')->middleware("api.escopo:{$slugCadeia}")->name('consultas.cadeia.cancelar');
        }

        // Pesquisa Prévia NACIONAL (05/12/2026): orçamento na hora, pedido com a versão e acompanhamento do pedido.
        $nacional = $catalogoRotas->porSlug(\App\Http\Controllers\Api\V1\PesquisaNacionalApiController::SLUG);
        if ($nacional !== null && $catalogoRotas->roteavel($nacional)) {
            $slugNac = $nacional->slug();
            $ctrlNac = \App\Http\Controllers\Api\V1\PesquisaNacionalApiController::class;
            Route::post("/orcamento/{$slugNac}", [$ctrlNac, 'orcar'])->middleware("api.escopo:{$slugNac}")->name("orcamento.{$slugNac}");
            Route::post("/consultas/{$slugNac}", [$ctrlNac, 'pedir'])
                ->middleware(["api.escopo:{$slugNac}", 'api.idempotencia'])->name("consultas.{$slugNac}");
            Route::get("/consultas/{$slugNac}/{id}", [$ctrlNac, 'ver'])
                ->where('id', '[0-9]+')->middleware("api.escopo:{$slugNac}")->name("consultas.{$slugNac}.ver");
        }

        // Monitor Registral (06/12/2026): cotação no robô (R$ 0), pedido com a versão e um GET do pedido até o fim.
        $monitor = $catalogoRotas->porSlug(\App\Http\Controllers\Api\V1\MonitorRegistralApiController::SLUG);
        if ($monitor !== null && $catalogoRotas->roteavel($monitor)) {
            $slugMr = $monitor->slug();
            $ctrlMr = \App\Http\Controllers\Api\V1\MonitorRegistralApiController::class;
            Route::post("/orcamento/{$slugMr}", [$ctrlMr, 'orcar'])->middleware("api.escopo:{$slugMr}")->name("orcamento.{$slugMr}");
            Route::post("/consultas/{$slugMr}", [$ctrlMr, 'pedir'])->middleware("api.escopo:{$slugMr}")->name("consultas.{$slugMr}");
            Route::get("/consultas/{$slugMr}/{id}", [$ctrlMr, 'ver'])
                ->where('id', '[0-9]+')->middleware("api.escopo:{$slugMr}")->name("consultas.{$slugMr}.ver");
        }

        // Certidões por tipo do RI Digital (05/12/2026): cotação no robô (R$ 0), leitura da cotação e pedido com a versão.
        $certidoesTipo = array_filter($catalogoRotas->todas(),
            fn ($spec) => $spec instanceof \App\Services\Api\EspecificacaoCertidaoRiTipo && $catalogoRotas->roteavel($spec));
        foreach ($certidoesTipo as $slugCert => $specCert) {
            Route::post("/orcamento/{$slugCert}", [\App\Http\Controllers\Api\V1\CertidoesRiTipoApiController::class, 'cotar'])
                ->defaults('slug', $slugCert)->middleware("api.escopo:{$slugCert}")->name("orcamento.{$slugCert}");
            Route::post("/consultas/{$slugCert}", [\App\Http\Controllers\Api\V1\CertidoesRiTipoApiController::class, 'pedir'])
                ->defaults('slug', $slugCert)->middleware("api.escopo:{$slugCert}")->name("consultas.{$slugCert}");
        }
        if ($certidoesTipo !== []) {
            // O escopo é o da certidão da cotação, conferido no controller.
            Route::get('/orcamento/cotacoes/{id}', [\App\Http\Controllers\Api\V1\CertidoesRiTipoApiController::class, 'cotacao'])
                ->where('id', '[0-9]+')->name('orcamento.certidoes-tipo.cotacao');
        }
        // Pesquisa qualificada (08/12/2026): cotação dos cartórios no robô (R$ 0), pedido com a versão e um GET até as respostas.
        $qualif = $catalogoRotas->porSlug(\App\Http\Controllers\Api\V1\PesquisaQualificadaApiController::SLUG);
        if ($qualif !== null && $catalogoRotas->roteavel($qualif)) {
            $slugQ = $qualif->slug();
            $ctrlQ = \App\Http\Controllers\Api\V1\PesquisaQualificadaApiController::class;
            Route::post("/orcamento/{$slugQ}", [$ctrlQ, 'orcar'])->middleware("api.escopo:{$slugQ}")->name("orcamento.{$slugQ}");
            Route::post("/consultas/{$slugQ}", [$ctrlQ, 'pedir'])->middleware("api.escopo:{$slugQ}")->name("consultas.{$slugQ}");
            Route::get("/consultas/{$slugQ}/{id}", [$ctrlQ, 'ver'])
                ->where('id', '[0-9]+')->middleware("api.escopo:{$slugQ}")->name("consultas.{$slugQ}.ver");
        }
        // e-Protocolo (07/12/2026): título em `POST /v1/anexos`, cotação no robô (R$ 0), pedido com a versão e um GET até o fim.
        $eprot = $catalogoRotas->porSlug(\App\Http\Controllers\Api\V1\EProtocoloApiController::SLUG);
        $eprotAberto = $eprot !== null && $catalogoRotas->roteavel($eprot);
        if ($eprotAberto) {
            $slugEp = $eprot->slug();
            $ctrlEp = \App\Http\Controllers\Api\V1\EProtocoloApiController::class;
            Route::post("/orcamento/{$slugEp}", [$ctrlEp, 'orcar'])->middleware("api.escopo:{$slugEp}")->name("orcamento.{$slugEp}");
            Route::post("/consultas/{$slugEp}", [$ctrlEp, 'pedir'])->middleware("api.escopo:{$slugEp}")->name("consultas.{$slugEp}");
            Route::get("/consultas/{$slugEp}/{id}", [$ctrlEp, 'ver'])
                ->where('id', '[0-9]+')->middleware("api.escopo:{$slugEp}")->name("consultas.{$slugEp}.ver");
        }
        if (isset($certidoesTipo[\App\Http\Controllers\Api\V1\AnexosApiController::SLUG]) || $eprotAberto) {
            // Documentos da usucapião e título do e-Protocolo: sobem antes da cotação e voltam um código (R$ 0). O escopo é
            // conferido no controller (vale o de qualquer API aberta que recebe documento).
            Route::post('/anexos', [\App\Http\Controllers\Api\V1\AnexosApiController::class, 'guardar'])->name('anexos');
        }

        foreach ($integraveis as $slugApi) {
            Route::post("/orcamento/{$slugApi}", OrcamentoController::class)
                ->middleware("api.escopo:{$slugApi}")
                ->defaults('slug', $slugApi)
                ->name("orcamento.{$slugApi}");

            /*
            | O endpoint que COBRA. Mesma regra do orçamento (uma rota por fonte, slug estático),
            | mais `api.idempotencia`: aqui o retry do cliente vale dinheiro, e o retry do cliente
            | nós não controlamos.
            |
            | Responde `202` com protocolo — a consulta roda na fila. Segurar a conexão até a
            | origem responder é o que deixa pedido órfão PAGO quando o PHP-FPM desiste.
            */
            Route::post("/consultas/{$slugApi}", ExecutarConsultaController::class)
                ->middleware(["api.escopo:{$slugApi}", 'api.idempotencia'])
                ->defaults('slug', $slugApi)
                ->name("consultas.{$slugApi}");
        }

        /*
        | Acompanhamento do `202` (§4.2). NÃO cobra e não fala com origem nenhuma: lê a linha que o
        | motor já escreveu. Polling que reexecuta é polling que cobra duas vezes.
        |
        | 🔴 Sem `api.escopo` na rota, e não por descuido: o escopo aqui depende da FONTE que aquele
        | protocolo executou, que só se sabe lendo o lote. O controller confere — conferir contra o
        | dado do servidor é diferente de derivar do que o cliente mandou.
        |
        | O parâmetro é numérico para não capturar `/v1/consultas/{slug}` do POST por engano.
        */
        Route::get('/consultas/{protocolo}', ConsultaProtocoloController::class)
            ->where('protocolo', '[0-9]+')
            ->name('consultas.protocolo');

        /*
        | O PDF que a consulta entregou. NÃO cobra e não fala com origem: lê o arquivo que o motor
        | já baixou.
        |
        | 🔴 Existe porque a URL da origem EXPIRA em ~7 dias. Sem esta rota, o único link que o
        | cliente teria seria o do cartório, e todo documento pago viraria link morto na semana
        | seguinte — na certidão de inteiro teor isso é ~R$ 77 de emolumento sem rota de
        | reconciliação para recuperar.
        |
        | Sem `api.escopo` pelo mesmo motivo do acompanhamento: o escopo depende da FONTE que o
        | protocolo executou, que só se sabe lendo o lote. O controller confere.
        */
        Route::get('/consultas/{protocolo}/documento', ConsultaDocumentoController::class)
            ->where('protocolo', '[0-9]+')
            ->name('consultas.documento');

        /*
        | Leitura da matrícula por IA (docs/plataforma/api/leitura-matricula.md). O POST COBRA
        | (R$ 2,90 / R$ 1,90 Integrador) sobre o PDF já entregue e arquivado; o GET acompanha e não
        | cobra. Nenhum dos dois fala com o cartório.
        |
        | Sem `api.escopo` (o controller confere a fonte do lote, como no documento) e sem
        | `api.idempotencia`: a guarda é de ESTADO — uma leitura por documento por conta — e o
        | segundo POST devolve a mesma leitura a R$ 0.
        */
        Route::post('/consultas/{protocolo}/leitura', [\App\Http\Controllers\Api\V1\LeituraMatriculaApiController::class, 'pedir'])
            ->where('protocolo', '[0-9]+')
            ->name('consultas.leitura.pedir');
        Route::get('/consultas/{protocolo}/leitura', [\App\Http\Controllers\Api\V1\LeituraMatriculaApiController::class, 'acompanhar'])
            ->where('protocolo', '[0-9]+')
            ->name('consultas.leitura');

        /*
        | Relatórios prontos (docs/plataforma/api/relatorios.md), só para as contas de
        | `api.relatorios.contas`. Sem `api.escopo`: não são do catálogo, e o controller exige conta
        | listada e token de todas as APIs. A idempotência é a `referencia` do parceiro, gravada no pedido.
        */
        Route::controller(\App\Http\Controllers\Api\V1\RelatoriosApiController::class)->name('relatorios.')->group(function () {
            Route::post('/orcamento/relatorio-{tipo}', 'orcar')->where('tipo', 'imovel|bens|inquilino')->name('orcar');
            Route::post('/andamentos', 'andamentos')->name('andamentos');
            Route::get('/relatorios/opcoes', 'opcoes')->name('opcoes');
            Route::get('/relatorios/saude', 'saude')->name('saude');
            Route::post('/relatorios/relatorio-{tipo}', 'pedir')->where('tipo', 'imovel|bens|inquilino')->name('pedir');
            Route::get('/relatorios/{protocolo}', 'acompanhar')->where('protocolo', '[0-9]+')->name('acompanhar');
            Route::get('/relatorios/{protocolo}/documento', 'documento')->where('protocolo', '[0-9]+')->name('documento');
            // O relatório da Ficha de novo, com a marca da imobiliária (16/12/2026). Não cobra.
            Route::post('/relatorios/{protocolo}/marca', 'comMarca')->where('protocolo', '[0-9]+')->name('marca');
        });
        // Foto da matrícula pelo WhatsApp (31/12/2026): a Ficha baixa o arquivo e responde. Só a conta dela.
        Route::controller(\App\Http\Controllers\Api\V1\LeituraWhatsappApiController::class)->name('leitura-whatsapp.')->group(function () {
            Route::get('/leitura-whatsapp/{mensagem}/midia', 'midia')->where('mensagem', '[0-9]+')->name('midia');
            Route::post('/leitura-whatsapp/{mensagem}/resposta', 'responder')->where('mensagem', '[0-9]+')->name('responder');
        });
        // Documentos do ONR avulsos, só para parceiro isento (mesmo doc, seção "Documentos").
        Route::controller(\App\Http\Controllers\Api\V1\DocumentosApiController::class)->name('documentos.')->group(function () {
            // Certidão de IPTU (07/12/2026): prefeitura, não cartório; preço fechado em `api.relatorios.preco_certidao_iptu`.
            // e-Protocolo (09/12/2026): o título sobe em /v1/anexos; prenotação cotada no robô e a situação no cartório.
            Route::post('/orcamento/documento/protocolo-eletronico', 'cotarEProtocolo')->name('eprotocolo.cotar');
            Route::post('/documentos/protocolo-eletronico', 'pedirEProtocolo')->name('eprotocolo.pedir');
            // Monitor registral (09/12/2026): cotação no robô, como as certidões, e acompanhamento sem arquivo.
            Route::post('/orcamento/documento/monitor-registral', 'cotarMonitor')->name('monitor.cotar');
            Route::post('/documentos/monitor-registral', 'pedirMonitor')->name('monitor.pedir');
            // Pesquisa prévia no Brasil inteiro (09/12/2026): um protocolo, um lote de prévia por estado.
            Route::post('/orcamento/documento/pesquisa-nacional', 'orcarNacional')->name('nacional.orcar');
            Route::post('/documentos/pesquisa-nacional', 'pedirNacional')->name('nacional.pedir');
            // Consultas avulsas de pessoa (11/12/2026): trabalhista, cível do TJ, Justiça Federal, protestos, débitos federais e processos.
            $docs = 'pesquisa-previa|matricula|inteiro-teor|certidao-iptu|cib|mapa-propriedade|ccir|'.implode('|', [...\App\Services\Api\DocumentosPessoaApi::DOCS, \App\Services\Api\DocumentosPessoaApi::CREDITO_COMPLETO]);
            Route::post('/orcamento/documento/{doc}', 'orcar')->where('doc', $docs)->name('orcar');
            Route::post('/documentos/{doc}', 'pedir')->where('doc', $docs)->name('pedir');
            // Certidões por tipo do RI Digital (F2): cotação assíncrona no robô, depois o pedido.
            $tipos = implode('|', \App\Services\Consultas\Cartorio\CertidaoRiTipoPedido::tipos());
            Route::post('/orcamento/certidao/{chave}', 'cotarCertidao')->where('chave', $tipos)->name('certidao.cotar');
            Route::get('/orcamento/certidao/cotacoes/{id}', 'cotacaoCertidao')->where('id', '[0-9]+')->name('certidao.cotacao');
            Route::post('/documentos/certidao/{chave}', 'pedirCertidao')->where('chave', $tipos)->name('certidao.pedir');
            // Pesquisa qualificada (F4): cotação dos cartórios no robô, lida pela mesma rota de cotações, depois o pedido.
            // `/orcamento/{slug}` é do catálogo público da API (o card da qualificada lá é "em breve"): fora dele.
            Route::post('/orcamento/documento/pesquisa-qualificada', 'cotarQualificada')->name('qualificada.cotar');
            Route::post('/documentos/pesquisa-qualificada', 'pedirQualificada')->name('qualificada.pedir');
            // Cadeia dominial (F3): orçamento do cartório e aprovação.
            Route::post('/documentos/cadeia', 'pedirCadeia')->name('cadeia.pedir');
            // "Já tenho a matrícula" (15/12/2026): o PDF que o cliente enviou em /v1/anexos, lido pela IA. Sem cartório.
            Route::post('/documentos/leitura-matricula', 'pedirLeitura')->name('leitura.pedir');
            Route::get('/documentos/leitura-matricula/{leitura}', 'acompanharLeitura')->where('leitura', '[0-9]+')->name('leitura.acompanhar');
            Route::get('/documentos/leitura-matricula/{leitura}/arquivo', 'arquivoLeitura')->where('leitura', '[0-9]+')->name('leitura.arquivo');
            Route::post('/documentos/{protocolo}/aprovar', 'aprovar')->where('protocolo', '[0-9]+')->name('cadeia.aprovar');
            Route::get('/documentos/{protocolo}', 'acompanhar')->where('protocolo', '[0-9]+')->name('acompanhar');
            Route::get('/documentos/{protocolo}/arquivo', 'arquivo')->where('protocolo', '[0-9]+')->name('arquivo');
            // O laudo da Ficha de novo, com a marca da imobiliária (16/12/2026). Não cobra.
            Route::post('/documentos/{protocolo}/marca', 'comMarca')->where('protocolo', '[0-9]+')->name('marca');
        });
    });
