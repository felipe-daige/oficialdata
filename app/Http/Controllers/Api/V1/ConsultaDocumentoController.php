<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Services\Api\CatalogoApisProprias;
use App\Services\Arquivos\ArquivoUsuarioService;
use App\Services\Consultas\Cartorio\MatriculaCopiaLeitura;
use App\Services\Consultas\ComprovanteArquivador;
use App\Support\Api\EscoposApi;
use App\Support\Api\RespostaApi;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * `GET /v1/consultas/{protocolo}/documento` — baixa o PDF que a consulta entregou.
 *
 * 🔴 **Existe porque a URL da origem MORRE.** O RI Digital devolve um link assinado com validade de
 * 7 dias (medido em 2026-08-11, pedido VM030132758). Entregar aquela URL como se fosse a nossa
 * transformaria todo documento pago em link morto na semana seguinte — e no caso da certidão de
 * inteiro teor, que custa ~R$ 77 de emolumento e **não tem rota de reconciliação**, o cliente
 * ficaria sem o documento e sem o dinheiro. O motor já arquiva os bytes na entrega
 * ({@see \App\Services\Consultas\CertidaoPedidoService::finalizar()}); esta rota é a porta deles.
 *
 * O gêmeo da área logada é o {@see \App\Http\Controllers\Dashboard\ConsultaComprovanteController},
 * e o que os separa é só a autenticação: lá `Auth::id()` no guard `web`, aqui o Bearer da conta.
 * Não dá para reusar aquele — ele checa a sessão do usuário, e um token de API não tem uma.
 *
 * 🔴 **Não cobra e não fala com a origem.** Baixar de novo o documento que já foi pago é leitura de
 * disco, e cobrar por isso seria cobrar duas vezes pelo mesmo emolumento.
 */
class ConsultaDocumentoController extends Controller
{
    public function __construct(
        private readonly CatalogoApisProprias $catalogo,
        private readonly EscoposApi $escopos,
        private readonly ArquivoUsuarioService $arquivos,
    ) {}

    public function __invoke(Request $request, string $protocolo): StreamedResponse|BinaryFileResponse|JsonResponse
    {
        /** @var Account $conta */
        $conta = Auth::guard('sanctum')->user();
        $token = $conta->currentAccessToken();

        $lote = ConsultaLote::where('id', (int) $protocolo)
            ->where('user_id', (int) $conta->owner_user_id)
            ->first();

        if ($lote === null) {
            // Protocolo de outra conta responde igual a protocolo inexistente: distinguir os dois
            // conta a quem procura que o número existe em algum lugar.
            return RespostaApi::erroTransporte(404, 'Protocolo não encontrado.', [
                "Nenhuma consulta sua com o protocolo `{$protocolo}`.",
            ], $request);
        }

        // Busca processual nacional (multi-fonte): não entrega documento. Sem este desvio a dedução
        // por fonte acharia um tribunal com spec própria e procuraria o comprovante dele.
        if (\App\Support\Api\ApiDoLote::multiFonte($lote) !== null) {
            return RespostaApi::erroTransporte(404, 'Esta consulta não entrega documento.', [
                'A busca processual nacional devolve o resultado em `GET /v1/consultas/{protocolo}`; não há arquivo a baixar.',
            ], $request);
        }

        [$slug, $chaveFonte] = $this->fonteDoLote($lote);

        if ($slug === null || $chaveFonte === null) {
            return RespostaApi::erroTransporte(404, 'Protocolo não encontrado.', [
                'Este protocolo não é de uma consulta feita por API.',
            ], $request);
        }

        // Mesmo desenho do acompanhamento: o escopo é CONFERIDO contra a fonte que o lote executou,
        // e não derivado do que o cliente mandou. Sem isto um token com escopo de uma fonte baixaria
        // o documento de outra.
        if (! $this->escopos->permite($token, $slug)) {
            return RespostaApi::erroTransporte(403, 'Escopo insuficiente.', [
                "Este token não tem o escopo `{$this->escopos->paraSlug($slug)}`, que é o da consulta deste protocolo.",
            ], $request);
        }

        $request->validate([MatriculaCopiaLeitura::PARAMETRO => ['sometimes', 'in:0,1,true,false']]);
        $copiaLeitura = $request->boolean(MatriculaCopiaLeitura::PARAMETRO);
        if ($copiaLeitura && ! MatriculaCopiaLeitura::aceitaFonte($chaveFonte)) {
            return RespostaApi::erroTransporte(422, 'Opção disponível somente para visualização de matrícula.', [], $request);
        }

        $resultado = ConsultaResultado::where('consulta_lote_id', $lote->id)->first();
        // Vendida primeiro (entrega final da etapa 2), depois a do caminho próprio, que guarda o
        // aviso de emissão da etapa 1 — ver {@see \App\Support\Api\ChavesDaFonte}.
        $bloco = [];
        foreach (\App\Support\Api\ChavesDaFonte::de($chaveFonte) as $chaveExecutada) {
            $bloco = (array) data_get($resultado?->resultado_dados, $chaveExecutada, []);
            if ($bloco !== []) {
                break;
            }
        }

        if ($bloco === []) {
            return RespostaApi::resultado6xx(602, 'Documento ainda não disponível.', [
                'Esta consulta ainda não entregou documento. Acompanhe em `GET /v1/consultas/'.$lote->id.'`.',
            ], $request);
        }

        $emEmissao = strtoupper(trim((string) ($bloco['status_consulta'] ?? ''))) === 'EM_EMISSAO';

        // 🔴 Em emissão o documento vendido ainda não existe, POR DEFINIÇÃO — qualquer arquivo no
        // bloco é provisório (print do portal no lote #774, recibo do cartório no pedido #85). O
        // acompanhamento já não publica `documento_url` neste estado; servir arquivo aqui seria
        // entregar pela porta dos fundos o papel que a porta da frente segura.
        if ($emEmissao) {
            // 🔴 `202`, e não o `602` "a consulta concluiu, mas não há documento arquivado nem link
            // vivo" do fim deste método. Aquela frase é FALSA aqui: a certidão de inteiro teor
            // fecha o lote em `EM_EMISSAO` e o cartório entrega horas depois — nada concluiu, nada
            // se perdeu, e mandar o integrador ao suporte por causa de uma espera normal queima o
            // suporte e a confiança na entrega.
            return RespostaApi::json(202, RespostaApi::envelope(
                code: 202,
                codeMessage: 'Documento em emissão pela origem.',
                data: [array_filter([
                    'protocolo' => (string) $lote->id,
                    'estado' => 'em_emissao',
                    'numero_pedido' => (string) data_get($bloco, 'identificadores.numero_pedido', ''),
                    'previsao_entrega_em' => (string) ($bloco['previsao_entrega_em'] ?? ''),
                    'consultar_em' => '/'.config('api.versao', 'v1').'/consultas/'.$lote->id,
                    'intervalo_consulta_segundos' => $this->catalogo->porSlug($slug)?->limites()['intervalo_consulta_segundos'] ?? 30,
                ], fn ($valor) => $valor !== ''),
                ],
                // O saldo caiu na aceitação da consulta. Baixar o documento nunca cobra, mas o
                // `price` da consulta continua sendo o que foi debitado — ver o `202` do
                // acompanhamento.
                billable: true,
                price: (float) ($lote->creditos_cobrados ?? 0),
                request: $request,
            ), $request);
        }

        // Apagado pelo cliente na central de arquivos: nem o local (que não existe mais) nem o da
        // origem. Ver `ComprovanteArquivador` e a lápide de exclusão.
        if (! empty($bloco['comprovante_excluido_em'])) {
            return RespostaApi::resultado6xx(602, 'Documento excluído.', [
                'Este documento foi excluído da sua central de arquivos e não pode ser recuperado.',
            ], $request);
        }

        $request->validate(['formato' => ['sometimes', 'in:original,pdf']]);
        $am = $chaveFonte === 'cnd_estadual' && in_array($bloco['uf'] ?? '', ['AM', 'CE'], true)
            && ($bloco['documento_formato_original'] ?? '') === 'html';
        if ($request->has('formato') && ! $am) {
            return RespostaApi::erroTransporte(422, 'Este formato não está disponível para o protocolo.', [], $request);
        }
        if ($am && $request->input('formato') === 'original') {
            $original = $bloco['documento_original_arquivo'] ?? null;
            if (! $this->pathDaConta($original, (int) $conta->owner_user_id)
                || ! str_ends_with($original, '.html') || ! Storage::disk('local')->exists($original)) {
                return RespostaApi::resultado6xx(602, 'Original ainda não disponível.', [], $request);
            }

            return Storage::disk('local')->download($original, 'cnd-'.strtolower($bloco['uf'])."-{$lote->id}-original.html", [
                'Content-Type' => ($bloco['uf'] ?? '') === 'CE' ? 'text/html; charset=UTF-8' : 'text/html; charset=ISO-8859-1', 'Cache-Control' => 'private, no-store',
                'X-Content-Type-Options' => 'nosniff', 'Content-Security-Policy' => "sandbox; default-src 'none'",
                'X-Documento-Versao' => 'original-html',
            ]);
        }

        $path = $bloco['comprovante_arquivo'] ?? null;

        if ($this->pathDaConta($path, (int) $conta->owner_user_id) && Storage::disk('local')->exists($path)) {
            $extensao = pathinfo($path, PATHINFO_EXTENSION) ?: 'pdf';
            $nome = ComprovanteArquivador::rotuloDePath($path) ?? "documento-{$slug}-{$lote->id}";

            if (\App\Services\Consultas\Cartorio\DocumentoSemRequerente::aceitaFonte($chaveFonte)) {
                try {
                    return app(\App\Services\Consultas\Cartorio\DocumentoSemRequerente::class)
                        ->resposta(Storage::disk('local')->path($path), $copiaLeitura, $request->boolean('preview'));
                } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
                    // O serviço é o mesmo da tela e recusa com `abort()`: sem isto o integrador recebia
                    // o erro padrão do framework (`message`), fora do envelope da API (`code_message`).
                    return RespostaApi::erroTransporte($e->getStatusCode(), $e->getMessage(), [], $request);
                }
            }

            if ($copiaLeitura) {
                $copia = app(MatriculaCopiaLeitura::class)->gerar(Storage::disk('local')->path($path));
                if ($copia === null) {
                    return RespostaApi::erroTransporte(422, MatriculaCopiaLeitura::ERRO, [], $request);
                }

                return response()->download($copia, "{$nome}-copia-leitura.pdf", [
                    'Content-Type' => 'application/pdf', 'Cache-Control' => 'private, no-store',
                    'X-Documento-Versao' => 'copia-leitura', 'X-Content-Type-Options' => 'nosniff',
                ])->deleteFileAfterSend(true);
            }

            // `preview=1` devolve inline (o visualizador de PDF do iOS exige o `Range` que o
            // `previewResponse` monta); o padrão é anexo, que é o que um integrador espera.
            if ($request->boolean('preview')) {
                $preview = $this->arquivos->previewResponse($path, "{$nome}.{$extensao}", $extensao);
                if ($preview !== null) {
                    return $preview;
                }
            }

            return Storage::disk('local')->download($path, "{$nome}.{$extensao}", $am ? [
                'Content-Type' => 'application/pdf', 'Cache-Control' => 'private, no-store',
                'X-Content-Type-Options' => 'nosniff', 'X-Documento-Versao' => 'impressao-derivada',
            ] : []);
        }

        // Fallback para o link da origem enquanto ele viver. Não é o caminho normal: quando o
        // arquivamento funciona, o arquivo local existe desde a entrega. Vale para o documento
        // que estourou o teto de bytes do arquivador, e é melhor que 404 nos 7 dias em que a URL
        // ainda responde.
        $origem = $bloco['comprovante'] ?? null;
        if (\App\Services\Consultas\Cartorio\DocumentoSemRequerente::aceitaFonte($chaveFonte)) {
            return RespostaApi::erroTransporte(422, 'O documento precisa estar arquivado para entrega sem identificação do requerente.', [], $request);
        }

        if ($copiaLeitura) {
            return RespostaApi::erroTransporte(422, 'A cópia de leitura exige o PDF original arquivado na plataforma.', [], $request);
        }

        if (is_string($origem) && filter_var($origem, FILTER_VALIDATE_URL)) {
            return RespostaApi::json(200, RespostaApi::envelope(
                code: 200,
                codeMessage: 'Documento disponível apenas na origem.',
                data: [[
                    'documento_url_origem' => $origem,
                    'aviso' => 'Este documento não pôde ser arquivado por nós e só existe no link da origem, '
                        .'que expira em cerca de 7 dias. Baixe agora e guarde.',
                ]],
                billable: false,
                price: 0.0,
                siteReceipts: [$origem],
                request: $request,
            ), $request);
        }

        return RespostaApi::resultado6xx(602, 'Documento indisponível.', [
            'A consulta concluiu, mas não há documento arquivado nem link vivo na origem.',
            'Fale com o suporte citando o `request_id` e o protocolo.',
        ], $request);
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
     * O path tem de ser do DONO da conta, não de quem quer que esteja no token.
     *
     * O prefixo é `comprovantes/{user_id}/` e o `..` é barrado: o valor vem de um jsonb, e jsonb
     * é dado, não caminho confiável.
     */
    private function pathDaConta(mixed $path, int $userId): bool
    {
        return is_string($path)
            && str_starts_with($path, "comprovantes/{$userId}/")
            && ! str_contains($path, '..');
    }
}
