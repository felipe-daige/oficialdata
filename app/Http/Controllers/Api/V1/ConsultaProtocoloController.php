<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\SaldoTransacao;
use App\Services\Api\CatalogoApisProprias;
use App\Services\Api\EspecificacaoApiBase;
use App\Services\Consultas\FonteRegistry;
use App\Support\Api\ChavesDaFonte;
use App\Support\Api\EscoposApi;
use App\Support\Api\RespostaApi;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

/**
 * `GET /v1/consultas/{protocolo}` — o acompanhamento do `202`.
 *
 * §4.2 de docs/plataforma/api/padrao-de-implementacao.md: fonte que não cabe em chamada síncrona
 * devolve protocolo, e o cliente pergunta aqui. **Não cobra e não chama origem nenhuma** — lê a
 * linha que o motor já escreveu. Polling que reexecuta é polling que cobra duas vezes.
 *
 * 🔴 O escopo é CONFERIDO contra a fonte que o lote executou, e não derivado do que o cliente
 * mandou: o protocolo é um número na URL, e sem esta conferência um token com escopo de uma fonte
 * leria o resultado de outra. Conferir ≠ derivar — quem decide o que o token pode continua sendo
 * `abilities`.
 *
 * O polling é BARATO por desenho: o estado vem no envelope, não paginando o resultado inteiro.
 */
class ConsultaProtocoloController extends Controller
{
    /** Campos em que as fontes guardam o comprovante da origem. */
    private const CHAVES_COMPROVANTE = ['site_receipt', 'site_receipts', 'comprovante_url', 'comprovante'];

    /**
     * Nomes do envelope (§2). Nenhum deles pode chegar à raiz de `data[0]` vindo de uma fonte.
     *
     * 🔴 Não é hipótese: o campo `estado` de uma fonte já colidiu com o `estado` do transporte
     * e fez toda impressão bem-sucedida chegar marcada como falha (playbook §3.1). Com o
     * achatamento de `data[0]` a superfície de colisão passou a ser TODA chave da fonte, então
     * a colisão deixa de ser teórica e ganha guarda: bate, não achata.
     *
     * @var list<string>
     */
    private const RESERVADOS_ENVELOPE = ['code', 'code_message', 'header', 'data', 'data_count', 'site_receipts', 'errors'];

    public function __construct(
        private readonly CatalogoApisProprias $catalogo,
        private readonly EscoposApi $escopos,
        private readonly FonteRegistry $registry,
    ) {}

    public function __invoke(Request $request, string $protocolo): JsonResponse
    {
        /** @var Account $conta */
        $conta = Auth::guard('sanctum')->user();
        $token = $conta->currentAccessToken();

        $lote = ConsultaLote::where('id', (int) $protocolo)
            ->where('user_id', (int) $conta->owner_user_id)
            ->first();

        if ($lote === null) {
            // 404 de ROTA (transporte). Protocolo de outra conta responde igual a protocolo
            // inexistente de propósito: distinguir os dois conta a quem procura que o número
            // existe em algum lugar.
            return RespostaApi::erroTransporte(404, 'Protocolo não encontrado.', [
                "Nenhuma consulta sua com o protocolo `{$protocolo}`.",
            ], $request);
        }

        // 🔴 Lote de API MULTI-FONTE (busca nacional, 11/11/2026) é lido pela MARCA, antes da dedução
        // por fonte: as fontes dele têm spec própria e seriam projetadas como a API de um tribunal.
        if (($multi = \App\Support\Api\ApiDoLote::multiFonte($lote)) !== null) {
            return $this->responderMultiFonte($request, $lote, $multi, $token);
        }

        [$slug, $chaveFonte] = $this->fonteDoLote($lote);

        if ($slug === null || $chaveFonte === null) {
            // Lote de fonte que não é vendida por API (ou lote da tela, com várias fontes). O
            // resultado dele se lê na tela, não aqui.
            return RespostaApi::erroTransporte(404, 'Protocolo não encontrado.', [
                'Este protocolo não é de uma consulta feita por API.',
            ], $request);
        }

        if (! $this->escopos->permite($token, $slug)) {
            return RespostaApi::erroTransporte(403, 'Escopo insuficiente.', [
                "Este token não tem o escopo `{$this->escopos->paraSlug($slug)}`, que é o da consulta deste protocolo.",
            ], $request);
        }

        // Cadeia dominial (BETA): antes da emissão o estado é do PEDIDO (orçamento, aprovação), não do lote.
        if ($chaveFonte === \App\Services\Consultas\Fontes\Advocacia\RegistradoresCadeiaDominialFonte::CHAVE) {
            $pedido = \App\Models\CertidaoPedido::where('consulta_lote_id', $lote->id)->where('tipo', $chaveFonte)->first();
            $previos = [...\App\Services\Consultas\Cartorio\OrcamentoCadeiaDominial::PREVIOS, \App\Services\Consultas\Cartorio\OrcamentoCadeiaDominial::CANCELADO];
            if ($pedido !== null && in_array($pedido->estado, $previos, true)) {
                $cancelado = $pedido->estado === \App\Services\Consultas\Cartorio\OrcamentoCadeiaDominial::CANCELADO;
                $aprovado = isset($pedido->correlacao['aprovado_em']) && ! $cancelado;

                return RespostaApi::json($cancelado ? 200 : 202, RespostaApi::envelope(
                    code: $cancelado ? 200 : 202,
                    codeMessage: $cancelado ? 'Pedido encerrado sem cobrança.' : 'Pedido em andamento.',
                    data: [\App\Http\Controllers\Api\V1\CadeiaDominialController::projetar($pedido)],
                    billable: $aprovado, price: $aprovado ? (float) ($pedido->alvo_contexto['preco']['total'] ?? 0) : 0.0,
                    request: $request,
                ), $request);
            }
        }

        $preco = (float) ($lote->creditos_cobrados ?? 0);

        // Ainda rodando: `202` também no acompanhamento. O cliente distingue "espere mais" de
        // "acabou" pelo status, sem ler o corpo.
        if (in_array($lote->status, [ConsultaLote::STATUS_PENDENTE, ConsultaLote::STATUS_PROCESSANDO], true)) {
            return RespostaApi::json(202, RespostaApi::envelope(
                code: 202,
                codeMessage: 'Consulta em execução.',
                data: [[
                    'protocolo' => (string) $lote->id,
                    'estado' => 'processando',
                    'iniciada_em' => $lote->created_at?->toIso8601String(),
                    'intervalo_consulta_segundos' => $this->catalogo->porSlug($slug)?->limites()['intervalo_consulta_segundos'] ?? 30,
                ]],
                // O saldo já caiu na aceitação: declarar `false` aqui e `true` no fim faria o
                // cliente somar a mesma consulta duas vezes.
                billable: true,
                price: $preco,
                request: $request,
            ), $request);
        }

        if ($lote->status === ConsultaLote::STATUS_ERRO) {
            // O lote morreu antes de rodar e o serviço já estornou — por isso `billable: false`.
            return RespostaApi::resultado6xx(601, 'A consulta falhou ao iniciar.', [
                (string) ($lote->error_message ?: 'Falha interna ao iniciar a consulta.'),
                'O valor foi devolvido ao seu saldo.',
            ], $request);
        }

        $resultado = ConsultaResultado::where('consulta_lote_id', $lote->id)->first();

        if ($resultado === null) {
            return RespostaApi::resultado6xx(601, 'Consulta encerrada sem resultado.', [
                'O lote fechou sem linha de resultado. Fale com o suporte citando o `request_id`.',
            ], $request);
        }

        // O preço é o LÍQUIDO do ledger: pedido ambíguo é estornado no fechamento e pode ser entregue
        // depois pela reconciliação (lote 975, 2026-10-16) — anunciar o bruto faturaria de novo, no
        // papel, um valor que já voltou ao saldo.
        $estorno = (float) SaldoTransacao::where('type', 'consulta_refund')
            ->where('source_type', ConsultaLote::class)
            ->where('source_id', $lote->id)
            ->sum('amount');

        return $this->responderConcluida($request, $resultado, $chaveFonte, max(0.0, round($preco - $estorno, 2)), (string) $lote->id, $estorno > 0);
    }

    /**
     * Acompanhamento da busca processual nacional: `202` enquanto a cadeia roda (com o progresso
     * barato, lido do banco), `200` com o `data[0]` de {@see \App\Services\Api\BuscaNacional\ProjecaoBuscaNacional}.
     * Não cobra e não fala com origem, como o resto deste controller.
     */
    private function responderMultiFonte(Request $request, ConsultaLote $lote, \App\Services\Api\Contracts\EspecificacaoApi $spec, $token): JsonResponse
    {
        if (! $this->escopos->permite($token, $spec->slug())) {
            return RespostaApi::erroTransporte(403, 'Escopo insuficiente.', [
                "Este token não tem o escopo `{$this->escopos->paraSlug($spec->slug())}`, que é o da consulta deste protocolo.",
            ], $request);
        }

        if ($spec instanceof \App\Services\Api\EspecificacaoKycEmpresa) {
            return $this->responderKyc($request, $lote, $spec);
        }

        $projecao = app(\App\Services\Api\BuscaNacional\ProjecaoBuscaNacional::class);
        $linhas = ConsultaResultado::where('consulta_lote_id', $lote->id)->get(['resultado_dados', 'consultado_em']);
        $dados = [];
        foreach ($linhas as $linha) {
            $dados += is_array($linha->resultado_dados) ? $linha->resultado_dados : [];
        }
        $cobrado = (float) ($lote->creditos_cobrados ?? 0);

        if (in_array($lote->status, [ConsultaLote::STATUS_PENDENTE, ConsultaLote::STATUS_PROCESSANDO], true)) {
            return RespostaApi::json(202, RespostaApi::envelope(
                code: 202,
                codeMessage: 'Busca em execução.',
                data: [[
                    'protocolo' => (string) $lote->id,
                    'estado' => 'processando',
                    'iniciada_em' => $lote->created_at?->toIso8601String(),
                    'intervalo_consulta_segundos' => $spec->limites()['intervalo_consulta_segundos'] ?? 60,
                    'tribunais_previstos' => count((array) ($lote->resultado_resumo['busca_nacional']['fontes'] ?? [])),
                    'tribunais_distintos' => $projecao->tribunaisDistintos((array) ($lote->resultado_resumo['busca_nacional']['fontes'] ?? [])),
                    'tribunais_concluidos' => $projecao->concluidos($lote, $dados),
                ]],
                // Coberta pela cota cobra R$ 0 e gasta 1 unidade: é cobrada, como o aceite disse.
                billable: $cobrado > 0 || ! empty($lote->resultado_resumo['busca_nacional']['cota_registro_id']),
                price: $cobrado,
                request: $request,
            ), $request);
        }

        if ($lote->status === ConsultaLote::STATUS_ERRO && $linhas->isEmpty()) {
            return RespostaApi::resultado6xx(601, 'A busca falhou ao iniciar.', [
                (string) ($lote->error_message ?: 'Falha interna ao iniciar a busca.'),
                'O valor foi devolvido ao seu saldo.',
            ], $request);
        }

        $estorno = (float) SaldoTransacao::where('type', 'consulta_refund')
            ->where('source_type', ConsultaLote::class)
            ->where('source_id', $lote->id)
            ->sum('amount');
        $preco = max(0.0, round($cobrado - $estorno, 2));
        // Coberta pela cota: R$ 0, mas a unidade foi gasta enquanto não voltou (amostra #1132).
        $cotaId = $lote->resultado_resumo['busca_nacional']['cota_registro_id'] ?? null;
        $cotaGasta = ! empty($cotaId) && \App\Models\FranquiaConsumoRegistro::whereKey($cotaId)->whereNull('estornado_em')->exists();

        return RespostaApi::json(200, RespostaApi::envelope(
            code: 200,
            codeMessage: 'OK',
            data: [$projecao->projetar($lote, $dados, $linhas->first()?->consultado_em)],
            billable: $preco > 0 || $cotaGasta,
            price: $preco,
            request: $request,
        ), $request);
    }

    /** KYC de empresa: `202` enquanto roda, `200` com veredito e blocos. Não cobra nem fala com origem. */
    private function responderKyc(Request $request, ConsultaLote $lote, \App\Services\Api\EspecificacaoKycEmpresa $spec): JsonResponse
    {
        $cobrado = (float) ($lote->creditos_cobrados ?? 0);

        if (in_array($lote->status, [ConsultaLote::STATUS_PENDENTE, ConsultaLote::STATUS_PROCESSANDO], true)) {
            return RespostaApi::json(202, RespostaApi::envelope(
                code: 202,
                codeMessage: 'KYC em execução.',
                data: [[
                    'protocolo' => (string) $lote->id,
                    'estado' => 'processando',
                    'iniciada_em' => $lote->created_at?->toIso8601String(),
                    'intervalo_consulta_segundos' => $spec->limites()['intervalo_consulta_segundos'],
                ]],
                billable: true,
                price: $cobrado,
                request: $request,
            ), $request);
        }

        $linha = ConsultaResultado::where('consulta_lote_id', $lote->id)->first();
        if ($lote->status === ConsultaLote::STATUS_ERRO && $linha === null) {
            return RespostaApi::resultado6xx(601, 'O KYC falhou ao iniciar.', [
                (string) ($lote->error_message ?: 'Falha interna ao iniciar o KYC.'),
                'O valor foi devolvido ao seu saldo.',
            ], $request);
        }

        $devolvido = round((float) SaldoTransacao::where('type', 'consulta_refund')
            ->where('source_type', ConsultaLote::class)
            ->where('source_id', $lote->id)
            ->sum('amount'), 2);
        $preco = max(0.0, round($cobrado - $devolvido, 2));
        $partes = (array) ($lote->resultado_resumo['kyc']['partes'] ?? []);
        $documento = (string) ($lote->participantes()->value('documento')
            ?? \App\Models\Cliente::whereKey($linha?->cliente_id)->value('documento'));

        return RespostaApi::json(200, RespostaApi::envelope(
            code: 200,
            codeMessage: 'OK',
            data: [[
                'protocolo' => (string) $lote->id,
                'documento' => $documento === '' ? null : '***'.substr($documento, -4),
                'consultado_em' => $linha?->consultado_em?->toIso8601String(),
                'partes' => $partes,
                'devolvido' => $devolvido,
            ] + $spec->projetarResposta((array) $linha?->resultado_dados, $partes)],
            billable: $preco > 0,
            price: $preco,
            request: $request,
        ), $request);
    }

    private function responderConcluida(Request $request, ConsultaResultado $resultado, string $chaveFonte, float $preco, string $protocolo, bool $estornado = false): JsonResponse
    {
        $dados = is_array($resultado->resultado_dados) ? $resultado->resultado_dados : [];
        $erro = null;
        $bloco = [];

        // Vendida primeiro, depois a do caminho próprio ({@see ChavesDaFonte}): o robô próprio
        // grava sob a chave DELA, e ler só a vendida transformava pedido protocolado em "nada
        // consta" faturado (lotes 944/945).
        $fornecidasVendida = array_values((array) ($this->registry->get($chaveFonte)?->fornece() ?? []));
        foreach (ChavesDaFonte::de($chaveFonte) as $chaveExecutada) {
            // Só as chaves que ESTA fonte declara fornecer: o lote pode ter o cadastro grátis junto,
            // e devolver o payload inteiro entregaria dado que o cliente não pediu nem pagou.
            $fornecidas = array_values((array) ($this->registry->get($chaveExecutada)?->fornece() ?? []));
            // O cliente lê a chave VENDIDA no payload: a direta é detalhe de execução, não contrato.
            $renomear = $chaveExecutada !== $chaveFonte && count($fornecidas) === count($fornecidasVendida)
                ? array_combine($fornecidas, $fornecidasVendida)
                : [];

            foreach ($fornecidas as $chave) {
                if (array_key_exists($chave, $dados)) {
                    $bloco[$renomear[$chave] ?? $chave] = $dados[$chave];
                }
            }

            $erro = $dados['_fontes_erro'][$chaveExecutada] ?? null;

            if ($bloco !== [] || is_array($erro)) {
                break;
            }
        }

        if (is_array($erro)) {
            $codigo = (int) ($erro['codigo'] ?? 0);

            // 🔴 O contrato publica só 6xx. Robô próprio grava `0` (não há código de origem) e o
            // `0` chegava cru ao integrador (lote 974, 2026-10-16) — vira o código da CLASSE.
            if ($codigo < 600 || $codigo > 699) {
                $codigo = ($erro['status'] ?? null) === 'retry' ? 615 : 601;
            }

            // 🔴 `billable` sai do que a ORIGEM cobrou, e o estorno de falha estornável já rodou no
            // fechamento do lote. Códigos que não estornam (`erro_participante`: 608, 619, 620)
            // seguem faturados — a origem respondeu, recusando.
            // As três classes em que a origem RESPONDEU e o fechamento não estorna, lidas do mesmo
            // mapa do motor. O 611 (`indeterminado`) ficava de fora e saía `billable: false,
            // price: 0` sem devolução nenhuma (teste em `ProtocoloCaminhoDiretoApiTest`, 21/11/2026).
            $faturado = in_array($codigo, array_merge(
                (array) config('consultas.codigos.erro_participante', [608, 619, 620]),
                (array) config('consultas.codigos.nao_encontrado', [612]),
                (array) config('consultas.codigos.indeterminado', [611]),
            ), true);

            // O saldo caiu no `202`; sem dizer que voltou, `price: 0` sozinho foi lido como cobrança.
            // Só afirma o estorno que o ledger registrou.
            $estornado = $estornado && ! $faturado;

            return RespostaApi::resultado6xx(
                $codigo,
                (string) ($erro['mensagem'] ?? $resultado->error_message ?? 'A consulta não pôde ser concluída.'),
                array_values(array_filter([
                    (string) ($erro['mensagem'] ?? ''),
                    isset($erro['origem']) ? 'Origem: '.$erro['origem'].'.' : null,
                    $estornado ? 'O valor debitado na aceitação já foi devolvido ao seu saldo.' : null,
                ])),
                $request,
                billable: $faturado,
                price: $faturado ? $preco : 0.0,
            );
        }

        if ($bloco === []) {
            // Sem erro registrado e sem bloco: a fonte não achou nada. `612` é "nada consta", e
            // ele É faturado — procurar e não achar é trabalho feito.
            return RespostaApi::resultado6xx(612, 'Nada consta para o alvo consultado.', [
                'A consulta rodou e a origem não devolveu ocorrência para este documento.',
            ], $request, billable: true, price: $preco);
        }

        $payload = $this->payloadDoResultado($bloco, $chaveFonte, $protocolo);
        $estadoDaFonte = strtoupper(trim((string) ($payload[$chaveFonte]['status_consulta'] ?? $payload['status_consulta'] ?? '')));

        // `ENVIANDO` (certidões por tipo, 05/12/2026): pago e a caminho do cartório, ainda sem protocolo. Em andamento,
        // como a emissão: sem isto o bloco saía `200` de concluído, sem documento.
        if (in_array($estadoDaFonte, ['EM_EMISSAO', 'ENVIANDO'], true)) {
            return $this->responderEmEmissao($request, $payload, $preco, $protocolo, $chaveFonte, $estornado, $estadoDaFonte === 'ENVIANDO');
        }

        if ($estadoDaFonte === 'INDISPONIVEL') {
            return $this->responderIndisponivel($request, $payload);
        }

        if ($chaveFonte === 'registradores_certidao') {
            $pedido = \App\Models\CertidaoPedido::where('consulta_lote_id', $resultado->consulta_lote_id)
                ->where('tipo', 'registradores_certidao')->first(['correlacao']);
            $medicao = $pedido?->correlacao['medicao_entrega'] ?? null;
            if (is_array($medicao) && isset($medicao['pdf_validado_em'])) {
                $payload['medicao_entrega'] = $medicao;
            }
        }

        return RespostaApi::json(200, RespostaApi::envelope(
            code: 200,
            codeMessage: 'OK',
            data: [$payload],
            billable: ! $estornado || $preco > 0,
            price: $preco,
            siteReceipts: $this->comprovantes($payload),
            request: $request,
        ), $request);
    }

    /**
     * O documento foi pedido, pago e ainda não chegou — `202`, nunca `200`.
     *
     * 🔴 **É o buraco que este método fecha.** A certidão de inteiro teor SEMPRE fecha o lote em
     * `EM_EMISSAO` (o cartório leva ~4 h ÚTEIS), e a visualização cai aqui em timeout e no pedido
     * represado. Enquanto o acompanhamento olhava só o status do LOTE, esse estado saía como `200`
     * de sucesso, com o bloco sem documento nenhum: o cliente que para de fazer polling no primeiro
     * `200` — que é o que a nossa própria doc manda fazer — nunca receberia a certidão que pagou, e
     * a certidão é a fonte que NÃO tem rota de reconciliação (`matric/lista` não cobre `certid/*`).
     *
     * `billable: true` porque o saldo caiu na aceitação, como no `202` do endpoint que cobra —
     * declarar `false` aqui e `true` no fim faria o cliente somar a mesma consulta duas vezes.
     *
     * @param  array<string, mixed>  $payload
     */
    private function responderEmEmissao(Request $request, array $payload, float $preco, string $protocolo, string $chaveFonte, bool $estornado = false, bool $enviando = false): JsonResponse
    {
        $previsao = $this->texto($payload, 'previsao_entrega_em');
        // A spec CANÔNICA da chave, nunca a primeira do catálogo: dezessete endpoints por UF
        // dividem `cnd_estadual` desde 10/11/2026, e `first()` dependia da ORDEM da lista.
        $spec = $this->catalogo->canonicaDe($chaveFonte);
        $intervalo = $spec?->limites()['intervalo_consulta_segundos'] ?? $this->esperaAte($previsao);

        return RespostaApi::json(202, RespostaApi::envelope(
            code: 202,
            codeMessage: $enviando ? 'Pedido sendo enviado à origem.' : 'Documento em emissão pela origem.',
            data: [array_filter([
                'protocolo' => $protocolo,
                'estado' => $enviando ? 'enviando' : 'em_emissao',
                'status_consulta' => $enviando ? 'ENVIANDO' : 'EM_EMISSAO',
                // O protocolo NA ORIGEM, que é outro número e é o que o cartório pede no balcão.
                'numero_pedido' => $this->texto($payload, 'identificadores.numero_pedido'),
                'previsao_entrega_em' => $previsao,
                'mensagem' => $this->texto($payload, 'mensagem'),
                'intervalo_consulta_segundos' => $intervalo,
            ], fn ($valor) => $valor !== null && $valor !== ''),
            ],
            billable: ! $estornado || $preco > 0,
            price: $preco,
            request: $request,
        ), $request);
    }

    /**
     * O pedido morreu na origem e o valor já voltou — `615`, e `billable: false`.
     *
     * É o terminal de falha que `CertidaoPedidoService::marcarBlocoComoFalho()` escreve quando o
     * sweep desiste; o estorno roda junto, em `estornar()`. Antes disto o bloco saía como `200` de
     * sucesso, anunciando um documento que não existe e nunca vai existir.
     *
     * `615` ("origem oficial fora do ar") é do catálogo e é da classe `retry`, que estorna — que é
     * exatamente o que aconteceu. A `mensagem` do bloco já diz em português que o valor voltou.
     *
     * @param  array<string, mixed>  $payload
     */
    private function responderIndisponivel(Request $request, array $payload): JsonResponse
    {
        $mensagem = $this->texto($payload, 'mensagem')
            ?: 'O pedido não foi concluído pela origem e o valor voltou integralmente para o seu saldo.';

        return RespostaApi::resultado6xx(615, 'A origem não concluiu a emissão.', array_values(array_filter([
            $mensagem,
            $this->texto($payload, 'identificadores.numero_pedido') !== null
                ? 'Protocolo na origem: '.$this->texto($payload, 'identificadores.numero_pedido').'.'
                : null,
            'Nada foi cobrado por esta consulta.',
        ])), $request, billable: false, price: 0.0);
    }

    /**
     * O que vai em `data[0]`: os campos da fonte, na RAIZ, com o ponteiro do arquivo trocado pela
     * URL estável.
     *
     * Duas coisas de contrato acontecem aqui.
     *
     * **1. O bloco é achatado.** As 16 `EspecificacaoApi` publicam `camposResposta()` na raiz de
     * `data[0]` (`status_consulta`, `identificadores.numero_pedido`, `imoveis[]`), e o envelope
     * promete compatibilidade campo a campo com a InfoSimples, que também não aninha. Enquanto a
     * resposta vinha como `data[0].registradores_matricula.status_consulta`, TODO integrador que
     * escreveu o cliente pela doc lia `null` em cada campo — e a chave interna da fonte, que não é
     * contrato de ninguém, vazava como se fosse.
     *
     * 🔴 **Não achata quando não dá:** fonte que `fornece()` mais de uma chave, ou cujo bloco tem
     * chave com nome de envelope, fica aninhada e vai para o log. Envelope corrompido é pior que
     * campo no lugar errado, e a colisão de `estado` já custou uma release.
     *
     * **2. `comprovante_arquivo` sai e `documento_url` entra.** O primeiro é o path do disco
     * (`comprovantes/{user_id}/…`): não serve ao cliente e revela o id interno do dono. O segundo
     * aponta para `/v1/consultas/{protocolo}/documento`, que autentica com o mesmo Bearer e lê o
     * arquivo que arquivamos — a URL do cartório expira em ~7 dias (medido em 2026-08-11) e
     * continua em `site_receipts[]` para auditoria, mas ela não pode ser a entrega.
     * `arquivo_path` e `arquivo_rpa` (CNDT, 2026-10-16) são o mesmo tipo de ponteiro e saem junto.
     *
     * **3. A spec projeta o próprio contrato** ({@see EspecificacaoApiBase::projetarResposta()}):
     * a CNDT grava o bloco da tela e publica o v1 do DTO.
     *
     * @param  array<string, mixed>  $bloco
     * @return array<string, mixed>
     */
    private function payloadDoResultado(array $bloco, string $chaveFonte, string $protocolo): array
    {
        $dados = (array) ($bloco[$chaveFonte] ?? []);

        if ($dados === []) {
            return $bloco;
        }

        $temArquivo = ! empty($dados['comprovante_arquivo']) || ! empty($dados['comprovante']);
        unset($dados['comprovante_arquivo'], $dados['comprovante_consulta_arquivo'], $dados['arquivo_path'], $dados['arquivo_rpa']);

        if (is_string($dados['mensagem'] ?? null)) {
            $dados['mensagem'] = \App\Support\MensagemPublica::neutralizar($dados['mensagem']);
        }

        // Só entra quando há o que baixar: bloco sem comprovante nenhum não ganha um link que
        // responderia 602, porque link que não abre é pior que campo ausente.
        if ($temArquivo && empty($dados['comprovante_excluido_em'])) {
            $dados['documento_url'] = url("/v1/consultas/{$protocolo}/documento");
            if (in_array($dados['uf'] ?? '', ['AM', 'CE'], true) && ! empty($dados['documento_original_arquivo'])) {
                $dados['documento_original_url'] = $dados['documento_url'].'?formato=original';
            }
        }
        unset($dados['documento_original_arquivo']);

        // Idem: a canônica da chave. As irmãs por UF projetam o MESMO bloco da unificada
        // (delegam a ela), então escolher a canônica não muda contrato nenhum — só para de
        // depender de qual spec aparece primeiro em `CatalogoApisProprias::ESPECIFICACOES`.
        $spec = $this->catalogo->canonicaDe($chaveFonte);
        if ($spec instanceof EspecificacaoApiBase) {
            $dados = $spec->projetarResposta($dados);
        }

        $bloco[$chaveFonte] = $dados;

        $colisoes = array_intersect(array_keys($dados), self::RESERVADOS_ENVELOPE);

        if (count($bloco) > 1 || $colisoes !== []) {
            Log::warning('API pública · resposta mantida aninhada', [
                'fonte' => $chaveFonte,
                'protocolo' => $protocolo,
                'chaves_da_fonte' => count($bloco),
                'colisoes' => array_values($colisoes),
            ]);

            return $bloco;
        }

        return $dados;
    }

    /**
     * Valor de texto do payload, achatado ou não — o achatamento é condicional, e quem lê não
     * precisa saber em qual dos dois formatos caiu.
     *
     * @param  array<string, mixed>  $payload
     */
    private function texto(array $payload, string $caminho): ?string
    {
        foreach ([$caminho, ...array_map(fn ($chave) => "{$chave}.{$caminho}", array_keys($payload))] as $tentativa) {
            $valor = data_get($payload, $tentativa);

            if (is_string($valor) && trim($valor) !== '') {
                return trim($valor);
            }
        }

        return null;
    }

    /**
     * Fallback de espera para fontes sem intervalo explícito na especificação.
     *
     * A recomendação própria da fonte tem precedência (ONR: 10 s, inclusive em emissão).
     * Sem essa recomendação, a certidão leva ~4 h ÚTEIS, e mandar o cliente
     * voltar em meio minuto é pedir 480 chamadas para um documento só. Sai da previsão de entrega
     * que a fonte já calculou (em horas úteis do cartório), com piso de 5 min — previsão vencida
     * não vira polling em rajada — e teto de 1 h, para o cliente não sumir depois que ela vence.
     */
    private function esperaAte(?string $previsaoIso): int
    {
        $piso = 300;
        $teto = 3600;

        if ($previsaoIso === null) {
            return $piso;
        }

        try {
            $segundos = (int) round(now()->diffInSeconds(\Illuminate\Support\Carbon::parse($previsaoIso), false));
        } catch (\Throwable) {
            return $piso;
        }

        return max($piso, min($teto, $segundos));
    }

    /**
     * Slug da API e chave da fonte deste lote. Lote da API tem UMA fonte — a da rota que o criou.
     *
     * @return array{0: ?string, 1: ?string}
     */
    private function fonteDoLote(ConsultaLote $lote): array
    {
        $fontes = (array) ($lote->fontes_selecionadas ?? []);

        foreach ($this->catalogo->todas() as $slug => $spec) {
            $chave = $spec->chaveFonte();
            if ($chave !== null && in_array($chave, $fontes, true)) {
                return [$slug, $chave];
            }
        }

        return [null, null];
    }

    /**
     * Comprovante da origem nos DOIS desfechos (achado e nada consta) — é o que sustenta laudo.
     *
     * @param  array<string, mixed>  $bloco
     * @return list<string>
     */
    private function comprovantes(array $bloco): array
    {
        $urls = [];

        array_walk_recursive($bloco, function ($valor, $chave) use (&$urls) {
            if (in_array((string) $chave, self::CHAVES_COMPROVANTE, true) && is_string($valor) && $valor !== '') {
                $urls[] = $valor;
            }
        });

        return array_values(array_unique($urls));
    }
}
