<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\ConsultaLote;
use App\Services\Api\DocumentosApi;
use App\Services\Api\DocumentosPessoaApi;
use App\Services\Consultas\Cartorio\DocumentoSemRequerente;
use App\Services\Relatorios\ComposicaoEssencial;
use App\Support\Api\RespostaApi;
use App\Support\Reports\MarcaCliente;
use App\Support\Reports\MarcaPdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

/**
 * `/v1/orcamento/documento/{doc}` e `/v1/documentos`: documentos do ONR para parceiro isento.
 * Contrato em docs/plataforma/api/relatorios.md ("Documentos"). Fora do catálogo de APIs, como os relatórios.
 */
class DocumentosApiController extends Controller
{
    public function __construct(private DocumentosApi $documentos, private DocumentosPessoaApi $pessoa) {}

    public function orcar(Request $request, string $doc): JsonResponse
    {
        if (($negado = $this->porta($request)) !== null) {
            return $negado;
        }
        DocumentosPessoaApi::exigirCreditoCompleto($this->conta(), $doc);
        $dados = $this->validar($request, $doc, false);

        try {
            $orcamento = DocumentosPessoaApi::ehPessoa($doc)
                ? $this->pessoa->orcar($this->conta(), $doc, $dados) : $this->documentos->orcar($this->conta(), $doc, $dados);

            return RespostaApi::sucessoSemCobranca([$orcamento], $request);
        } catch (RuntimeException $e) {
            return RespostaApi::erroTransporte(422, 'Orçamento recusado.', [$e->getMessage()], $request);
        }
    }

    public function pedir(Request $request, string $doc): JsonResponse
    {
        if (($negado = $this->porta($request)) !== null) {
            return $negado;
        }
        DocumentosPessoaApi::exigirCreditoCompleto($this->conta(), $doc);
        $dados = $this->validar($request, $doc, true);
        $conta = $this->conta();
        if (isset($dados['marca']) && ! in_array((int) $conta->id, (array) config('api.relatorios.marca_ficha', []), true)) {
            return RespostaApi::erroTransporte(422, 'Marca não liberada.', ['Esta conta não pode pedir o documento com esta marca.'], $request);
        }
        // A marca da imobiliária vai dentro do laudo da Ficha, nunca sozinha.
        if (isset($dados['marca_cliente']) && ($dados['marca'] ?? null) !== MarcaPdf::FICHA) {
            return RespostaApi::erroTransporte(422, 'Marca não liberada.', ['A marca do cliente só vale junto da marca da Ficha.'], $request);
        }

        try {
            // Consulta de pessoa: sem cartório, `emolumento_max` é opcional e ignorado.
            $lote = DocumentosPessoaApi::ehPessoa($doc)
                ? $this->pessoa->pedir($conta, $doc, $dados, (string) $dados['referencia'], isset($dados['marca_cliente']) ? MarcaCliente::guardar((array) $dados['marca_cliente']) : null)
                : $this->documentos->pedir($conta, $doc, $dados, (string) $dados['referencia'], (float) $dados['emolumento_max']);
        } catch (RuntimeException $e) {
            return RespostaApi::erroTransporte(422, 'Pedido recusado.', [$e->getMessage()], $request);
        }

        return RespostaApi::json(202, RespostaApi::envelope(code: 202, codeMessage: 'Pedido aceito.', data: [$this->projetar($lote)],
            billable: false, price: 0.0, request: $request), $request);
    }

    /** Pesquisa prévia no Brasil inteiro: o preço sai na hora, como o da prévia de um estado. */
    public function orcarNacional(Request $request): JsonResponse
    {
        if (($negado = $this->porta($request)) !== null) {
            return $negado;
        }
        $dados = $this->validarNacional($request, false);

        try {
            return RespostaApi::sucessoSemCobranca([$this->documentos->orcarNacional($this->conta(), $dados)], $request);
        } catch (RuntimeException $e) {
            return RespostaApi::erroTransporte(422, 'Orçamento recusado.', [$e->getMessage()], $request);
        }
    }

    public function pedirNacional(Request $request): JsonResponse
    {
        if (($negado = $this->porta($request)) !== null) {
            return $negado;
        }
        $dados = $this->validarNacional($request, true);

        try {
            $lote = $this->documentos->pedirNacional($this->conta(), $dados, (string) $dados['referencia'], (float) $dados['emolumento_max']);
        } catch (RuntimeException $e) {
            return RespostaApi::erroTransporte(422, 'Pedido recusado.', [$e->getMessage()], $request);
        }

        return RespostaApi::json(202, RespostaApi::envelope(code: 202, codeMessage: 'Pedido aceito.', data: [$this->projetar($lote)],
            billable: false, price: 0.0, request: $request), $request);
    }

    /** @return array<string, mixed> */
    private function validarNacional(Request $request, bool $pedido): array
    {
        $comum = $pedido ? ['referencia' => ['required', 'string', 'max:28', 'regex:/^[A-Za-z0-9._-]+$/'], 'emolumento_max' => ['required', 'numeric', 'min:0']] : [];

        return $request->validate($comum + [
            'documento' => ['required', 'string', 'max:20'],
            'nome' => ['nullable', 'string', 'max:200'],
            'finalidade' => ['required', 'string', 'max:2000'],
            'ufs' => ['required', 'array', 'min:1', 'max:27'],
            'ufs.*' => ['string', 'size:2'],
        ]);
    }

    public function acompanhar(Request $request, string $protocolo): JsonResponse
    {
        if (($negado = $this->porta($request)) !== null) {
            return $negado;
        }
        $lote = $this->documentos->doProtocolo($this->conta(), $protocolo);

        return $lote === null ? $this->naoEncontrado($request) : RespostaApi::sucessoSemCobranca([$this->projetar($lote)], $request);
    }

    /** O documento arquivado. Não cobra e não fala com a origem. Matrícula e certidão saem sem o requerente. */
    public function arquivo(Request $request, string $protocolo): Response
    {
        if (($negado = $this->porta($request)) !== null) {
            return $negado;
        }
        $lote = $this->documentos->doProtocolo($this->conta(), $protocolo);
        $s = $lote === null ? null : $this->documentos->situacao($lote);
        if ($s === null || $s['status'] !== 'pronto' || $s['arquivo'] === null) {
            return $this->naoEncontrado($request);
        }
        if (DocumentoSemRequerente::aceitaFonte((string) $s['fonte'])) {
            return app(DocumentoSemRequerente::class)->resposta(Storage::disk('local')->path($s['arquivo']), false, false);
        }
        $extensao = pathinfo($s['arquivo'], PATHINFO_EXTENSION) ?: 'pdf';

        return Storage::disk('local')->download($s['arquivo'], "documento-{$lote->id}.{$extensao}", ['Cache-Control' => 'private, no-store']);
    }

    /** "Já tenho a matrícula": lê o PDF que o parceiro enviou em `/v1/anexos`. O mesmo arquivo dá a mesma leitura. */
    public function pedirLeitura(Request $request, \App\Services\Api\LeituraDocumentoApi $leituras): JsonResponse
    {
        if (($negado = $this->porta($request)) !== null) {
            return $negado;
        }
        $dados = $request->validate(['anexo' => ['required', 'uuid'], 'referencia' => ['required', 'string', 'max:32', 'regex:/^[A-Za-z0-9._-]+$/']]);
        try {
            $leitura = $leituras->pedir($this->conta(), (string) $dados['anexo']);
        } catch (RuntimeException $e) {
            return RespostaApi::erroTransporte(422, 'Pedido recusado.', [$e->getMessage()], $request);
        }

        return RespostaApi::json(202, RespostaApi::envelope(code: 202, codeMessage: 'Pedido aceito.', data: [$leituras->situacao($leitura) + ['referencia' => $dados['referencia']]],
            billable: false, price: 0.0, request: $request), $request);
    }

    public function acompanharLeitura(Request $request, string $leitura, \App\Services\Api\LeituraDocumentoApi $leituras): JsonResponse
    {
        if (($negado = $this->porta($request)) !== null) {
            return $negado;
        }
        $linha = $leituras->daConta($this->conta(), (int) $leitura);

        return $linha === null ? $this->naoEncontrado($request) : RespostaApi::sucessoSemCobranca([$leituras->situacao($linha)], $request);
    }

    /** O PDF que o cliente enviou, como chegou. Não cobra. */
    public function arquivoLeitura(Request $request, string $leitura, \App\Services\Api\LeituraDocumentoApi $leituras): Response
    {
        if (($negado = $this->porta($request)) !== null) {
            return $negado;
        }
        $linha = $leituras->daConta($this->conta(), (int) $leitura);
        if ($linha === null || ! Storage::disk('local')->exists($linha->arquivo_path)) {
            return $this->naoEncontrado($request);
        }

        return Storage::disk('local')->download($linha->arquivo_path, "matricula-{$linha->id}.pdf", ['Cache-Control' => 'private, no-store']);
    }

    /**
     * O laudo da Ficha de um pedido de pessoa já entregue, de novo, com a marca da imobiliária (16/12/2026). Não cobra: quem
     * cobra, ou não, é a Ficha. Só para a conta que pode pedir com a marca da Ficha.
     */
    public function comMarca(Request $request, string $protocolo): Response
    {
        if (($negado = $this->porta($request)) !== null) {
            return $negado;
        }
        $conta = $this->conta();
        if (! in_array((int) $conta->id, (array) config('api.relatorios.marca_ficha', []), true)) {
            return RespostaApi::erroTransporte(422, 'Marca não liberada.', ['Esta conta não pode pedir o documento com esta marca.'], $request);
        }
        $validador = \Illuminate\Support\Facades\Validator::make($request->all(), ['marca_cliente' => ['required', 'array']] + array_diff_key(MarcaCliente::REGRAS, ['marca_cliente' => true]));
        if ($validador->fails()) {
            return RespostaApi::erroTransporte(422, 'Marca inválida.', $validador->errors()->all(), $request);
        }
        $lote = $this->documentos->doProtocolo($conta, $protocolo);
        if ($lote === null || ! DocumentosPessoaApi::ehPessoa((string) data_get($lote->resultado_resumo, 'documento_parceiro.doc'))) {
            return $this->naoEncontrado($request);
        }
        try {
            $caminho = $this->pessoa->comMarca($lote, MarcaCliente::guardar((array) $request->input('marca_cliente')));
        } catch (RuntimeException $e) {
            return RespostaApi::erroTransporte(422, 'Marca inválida.', [$e->getMessage()], $request);
        }
        if ($caminho === null) {
            return RespostaApi::erroTransporte(409, 'Sem laudo para a marca.', ['Este pedido não tem o laudo da Ficha pronto.'], $request);
        }

        return Storage::disk('local')->download($caminho, "documento-{$lote->id}-marca.pdf", ['Cache-Control' => 'private, no-store']);
    }

    private function naoEncontrado(Request $request): JsonResponse
    {
        return RespostaApi::erroTransporte(404, 'Protocolo ou documento não encontrado.', [], $request);
    }

    public function pedirCadeia(Request $request): JsonResponse
    {
        if (($negado = $this->porta($request)) !== null) {
            return $negado;
        }
        $dados = $request->validate([
            'referencia' => ['required', 'string', 'max:32', 'regex:/^[A-Za-z0-9._-]+$/'],
            'imovel.matricula' => ['required', 'string', 'max:30'],
            'imovel.cartorio' => ['required', 'string', 'max:10'],
            'imovel.municipio' => ['required', 'string', 'max:100'],
            'imovel.uf' => ['required', Rule::in(ComposicaoEssencial::UFS)],
            'finalidade' => ['nullable', Rule::in(['1', '2', '3'])],
            'solicitante.documento' => ['required', 'string', 'max:20'],
            'solicitante.nome' => ['required', 'string', 'min:3', 'max:200'],
        ]);

        try {
            $lote = $this->documentos->pedirCadeia($this->conta(), $dados, (string) $dados['referencia']);
        } catch (RuntimeException $e) {
            return RespostaApi::erroTransporte(422, 'Pedido recusado.', [$e->getMessage()], $request);
        }

        return RespostaApi::json(202, RespostaApi::envelope(code: 202, codeMessage: 'Pedido aceito.', data: [$this->projetar($lote)],
            billable: false, price: 0.0, request: $request), $request);
    }

    public function aprovar(Request $request, string $protocolo): JsonResponse
    {
        if (($negado = $this->porta($request)) !== null) {
            return $negado;
        }
        $dados = $request->validate(['versao' => ['required', 'string', 'max:64'], 'emolumento_max' => ['required', 'numeric', 'min:0']]);
        $lote = $this->documentos->doProtocolo($this->conta(), $protocolo);
        if ($lote === null) {
            return $this->naoEncontrado($request);
        }

        try {
            $lote = $this->documentos->aprovar($this->conta(), $lote, (string) $dados['versao'], (float) $dados['emolumento_max']);
        } catch (RuntimeException $e) {
            return RespostaApi::erroTransporte(422, 'Aprovação recusada.', [$e->getMessage()], $request);
        }

        return RespostaApi::json(202, RespostaApi::envelope(code: 202, codeMessage: 'Aprovação aceita.', data: [$this->projetar($lote)],
            billable: false, price: 0.0, request: $request), $request);
    }

    public function cotarCertidao(Request $request, string $chave): JsonResponse
    {
        if (($negado = $this->porta($request)) !== null) {
            return $negado;
        }
        $dados = $this->validarCertidao($request, false);

        try {
            $p = $this->documentos->cotarCertidao($this->conta(), $chave, $dados);
        } catch (RuntimeException $e) {
            return RespostaApi::erroTransporte(422, 'Cotação recusada.', [$e->getMessage()], $request);
        }

        return RespostaApi::json(202, RespostaApi::envelope(code: 202, codeMessage: 'Cotação aberta.', data: [['cotacao' => $p->id, 'status' => 'cotando']],
            billable: false, price: 0.0, request: $request), $request);
    }

    public function cotacaoCertidao(Request $request, string $id): JsonResponse
    {
        if (($negado = $this->porta($request)) !== null) {
            return $negado;
        }
        $c = $this->documentos->cotacao($this->conta(), (int) $id);

        return $c === null ? $this->naoEncontrado($request) : RespostaApi::sucessoSemCobranca([$c], $request);
    }

    public function pedirCertidao(Request $request, string $chave): JsonResponse
    {
        if (($negado = $this->porta($request)) !== null) {
            return $negado;
        }
        $dados = $this->validarCertidao($request, true);

        try {
            $r = $this->documentos->pedirCertidao($this->conta(), $chave, $dados, (string) $dados['referencia'], (float) $dados['emolumento_max'],
                isset($dados['cotacao']) ? (int) $dados['cotacao'] : null);
        } catch (RuntimeException $e) {
            return RespostaApi::erroTransporte(422, 'Pedido recusado.', [$e->getMessage()], $request);
        }
        // Ainda cotando: sem protocolo. O parceiro repete o mesmo pedido (mesma referência) até ele sair.
        $data = $r['lote'] !== null ? $this->projetar($r['lote']) : ['protocolo' => null, 'referencia' => $dados['referencia'], 'status' => 'cotando'];

        return RespostaApi::json(202, RespostaApi::envelope(code: 202, codeMessage: 'Pedido aceito.', data: [$data], billable: false, price: 0.0, request: $request), $request);
    }

    /** Pesquisa qualificada (F4): abre a cotação dos cartórios, R$ 0. */
    public function cotarMonitor(Request $request): JsonResponse
    {
        if (($negado = $this->porta($request)) !== null) {
            return $negado;
        }
        $dados = $this->validarMonitor($request, false);

        try {
            $p = $this->documentos->cotarMonitor($this->conta(), $dados);
        } catch (RuntimeException $e) {
            return RespostaApi::erroTransporte(422, 'Cotação recusada.', [$e->getMessage()], $request);
        }

        return RespostaApi::json(202, RespostaApi::envelope(code: 202, codeMessage: 'Cotação aberta.', data: [['cotacao' => $p->id, 'status' => 'cotando']],
            billable: false, price: 0.0, request: $request), $request);
    }

    public function pedirMonitor(Request $request): JsonResponse
    {
        if (($negado = $this->porta($request)) !== null) {
            return $negado;
        }
        $dados = $this->validarMonitor($request, true);

        try {
            $r = $this->documentos->pedirMonitor($this->conta(), $dados, (string) $dados['referencia'], (float) $dados['emolumento_max'],
                isset($dados['cotacao']) ? (int) $dados['cotacao'] : null);
        } catch (RuntimeException $e) {
            return RespostaApi::erroTransporte(422, 'Pedido recusado.', [$e->getMessage()], $request);
        }
        $data = $r['lote'] !== null ? $this->projetar($r['lote']) : ['protocolo' => null, 'referencia' => $dados['referencia'], 'status' => 'cotando'];

        return RespostaApi::json(202, RespostaApi::envelope(code: 202, codeMessage: 'Pedido aceito.', data: [$data], billable: false, price: 0.0, request: $request), $request);
    }

    /** @return array<string, mixed> */
    private function validarMonitor(Request $request, bool $pedido): array
    {
        $comum = $pedido ? ['referencia' => ['required', 'string', 'max:32', 'regex:/^[A-Za-z0-9._-]+$/'], 'emolumento_max' => ['required', 'numeric', 'min:0'],
            'cotacao' => ['nullable', 'integer', 'min:1']] : [];

        return $request->validate($comum + [
            'uf' => ['required', 'string', 'size:2'],
            'municipio' => ['required', 'string', 'max:100'],
            'cartorio' => ['required', 'integer', 'min:1'],
            'matricula' => ['required', 'string', 'max:20'],
            'solicitante' => ['nullable', 'array'],
            'solicitante.documento' => ['nullable', 'string', 'max:20'],
            'solicitante.nome' => ['nullable', 'string', 'max:200'],
        ]);
    }

    public function cotarEProtocolo(Request $request): JsonResponse
    {
        if (($negado = $this->porta($request)) !== null) {
            return $negado;
        }
        $dados = $this->validarEProtocolo($request, false);

        try {
            $p = $this->documentos->cotarEProtocolo($this->conta(), $dados);
        } catch (RuntimeException $e) {
            return RespostaApi::erroTransporte(422, 'Cotação recusada.', [$e->getMessage()], $request);
        }

        return RespostaApi::json(202, RespostaApi::envelope(code: 202, codeMessage: 'Cotação aberta.', data: [['cotacao' => $p->id, 'status' => 'cotando']],
            billable: false, price: 0.0, request: $request), $request);
    }

    public function pedirEProtocolo(Request $request): JsonResponse
    {
        if (($negado = $this->porta($request)) !== null) {
            return $negado;
        }
        $dados = $this->validarEProtocolo($request, true);

        try {
            $r = $this->documentos->pedirEProtocolo($this->conta(), $dados, (string) $dados['referencia'], (float) $dados['emolumento_max'],
                isset($dados['cotacao']) ? (int) $dados['cotacao'] : null);
        } catch (RuntimeException $e) {
            return RespostaApi::erroTransporte(422, 'Pedido recusado.', [$e->getMessage()], $request);
        }
        $data = $r['lote'] !== null ? $this->projetar($r['lote']) : ['protocolo' => null, 'referencia' => $dados['referencia'], 'status' => 'cotando'];

        return RespostaApi::json(202, RespostaApi::envelope(code: 202, codeMessage: 'Pedido aceito.', data: [$data], billable: false, price: 0.0, request: $request), $request);
    }

    /** @return array<string, mixed> */
    private function validarEProtocolo(Request $request, bool $pedido): array
    {
        $comum = $pedido ? ['referencia' => ['required', 'string', 'max:32', 'regex:/^[A-Za-z0-9._-]+$/'], 'emolumento_max' => ['required', 'numeric', 'min:0'],
            'cotacao' => ['nullable', 'integer', 'min:1']] : [];

        return $request->validate($comum + [
            'uf' => ['required', 'string', 'size:2'],
            'municipio' => ['required', 'string', 'max:120'],
            'cartorio' => ['required', 'integer', 'min:1'],
            'servico' => ['required', 'string', 'max:2'],
            'tipo_documento' => ['required', 'string', 'max:3'],
            'data_titulo' => ['required', 'string', 'max:10'],
            'livro' => ['nullable', 'string', 'max:20'],
            'folhas' => ['nullable', 'string', 'max:20'],
            'titulo' => ['required', 'uuid'],
            'outorgantes' => ['nullable', 'array', 'max:20'],
            'outorgantes.*.documento' => ['required', 'string', 'max:20'],
            'outorgantes.*.nome' => ['required', 'string', 'max:150'],
            'outorgados' => ['nullable', 'array', 'max:20'],
            'outorgados.*.documento' => ['required', 'string', 'max:20'],
            'outorgados.*.nome' => ['required', 'string', 'max:150'],
            'tabeliao' => ['nullable', 'array'],
            'tabeliao.*' => ['nullable', 'string', 'max:100'],
            'solicitante' => ['nullable', 'array'],
            'solicitante.documento' => ['nullable', 'string', 'max:20'],
            'solicitante.nome' => ['nullable', 'string', 'max:200'],
        ]);
    }

    public function cotarQualificada(Request $request): JsonResponse
    {
        if (($negado = $this->porta($request)) !== null) {
            return $negado;
        }
        $dados = $this->validarQualificada($request, false);

        try {
            $p = $this->documentos->cotarQualificada($this->conta(), $dados);
        } catch (RuntimeException $e) {
            return RespostaApi::erroTransporte(422, 'Cotação recusada.', [$e->getMessage()], $request);
        }

        return RespostaApi::json(202, RespostaApi::envelope(code: 202, codeMessage: 'Cotação aberta.', data: [['cotacao' => $p->id, 'status' => 'cotando']],
            billable: false, price: 0.0, request: $request), $request);
    }

    public function pedirQualificada(Request $request): JsonResponse
    {
        if (($negado = $this->porta($request)) !== null) {
            return $negado;
        }
        $dados = $this->validarQualificada($request, true);

        try {
            $r = $this->documentos->pedirQualificada($this->conta(), $dados, (string) $dados['referencia'], (float) $dados['emolumento_max'],
                isset($dados['cotacao']) ? (int) $dados['cotacao'] : null);
        } catch (RuntimeException $e) {
            return RespostaApi::erroTransporte(422, 'Pedido recusado.', [$e->getMessage()], $request);
        }
        // Ainda cotando: sem protocolo. O parceiro repete o mesmo pedido (mesma referência) até ele sair.
        $data = $r['lote'] !== null ? $this->projetar($r['lote']) : ['protocolo' => null, 'referencia' => $dados['referencia'], 'status' => 'cotando'];

        return RespostaApi::json(202, RespostaApi::envelope(code: 202, codeMessage: 'Pedido aceito.', data: [$data], billable: false, price: 0.0, request: $request), $request);
    }

    /** @return array<string, mixed> */
    private function validarQualificada(Request $request, bool $pedido): array
    {
        $comum = $pedido ? ['referencia' => ['required', 'string', 'max:32', 'regex:/^[A-Za-z0-9._-]+$/'], 'emolumento_max' => ['required', 'numeric', 'min:0'],
            'cotacao' => ['nullable', 'integer', 'min:1']] : [];

        return $request->validate($comum + [
            'documento' => ['required', 'string', 'max:20'],
            'nome' => ['nullable', 'string', 'max:200'],
            'uf' => ['required', Rule::in(ComposicaoEssencial::UFS)],
            'municipio' => ['required', 'string', 'max:100'],
            'cartorios' => ['required', 'array', 'min:1', 'max:30'],
            'cartorios.*' => ['integer', 'min:1'],
        ]);
    }

    /** @return array<string, mixed> */
    private function validarCertidao(Request $request, bool $pedido): array
    {
        $comum = $pedido ? ['referencia' => ['required', 'string', 'max:32', 'regex:/^[A-Za-z0-9._-]+$/'], 'emolumento_max' => ['required', 'numeric', 'min:0'],
            'cotacao' => ['nullable', 'integer', 'min:1']] : [];

        return $request->validate($comum + [
            'uf' => ['required', Rule::in(ComposicaoEssencial::UFS)],
            'municipio' => ['required', 'string', 'max:100'],
            'cartorio' => ['required', 'integer', 'min:1'],
            'pedido_por' => ['required', 'string', 'max:4'],
            'campos' => ['present', 'array'],
            'campos.*' => ['nullable', 'string', 'max:300'],
            'finalidade' => ['nullable', Rule::in(['1', '2', '3', '4', '5'])],
            'solicitante.documento' => ['nullable', 'string', 'max:20'],
            'solicitante.nome' => ['nullable', 'string', 'max:200'],
        ]);
    }

    /** @return array<string, mixed> */
    private function projetar(ConsultaLote $lote): array
    {
        $s = $this->documentos->situacao($lote);
        $credito = data_get($lote->resultado_resumo, 'documento_parceiro.doc') === DocumentosPessoaApi::CREDITO_COMPLETO
            ? ($s['resultado']['credito'] ?? null) : null;

        return [
            'protocolo' => (string) $lote->id,
            'referencia' => data_get($lote->resultado_resumo, 'documento_parceiro.referencia'),
            'espera' => isset($lote->resultado_resumo['espera_teto']) ? 'cartorio' : null,
            'status' => $s['status'],
            'motivo' => $s['motivo'],
            // Sem débito do lado de cá: é quanto o parceiro devolve ao cliente dele.
            'devolvido' => $s['devolvido'],
            // A parte do devolvido que é cartório (volta inteira, sem a proporção do desconto do plano); nula quando não se separa.
            'devolvido_cartorio' => $s['devolvido_cartorio'] ?? null,
            'preco' => $s['preco'],
            'em_conferencia' => $s['em_conferencia'],
            'prazo' => $s['prazo'],
            // Aberto: cada tribunal, cada estado ou o caminho no cartório, para o parceiro mostrar ao vivo.
            'andamento' => $s['status'] === 'processando' ? rescue(fn () => app(\App\Services\Api\AndamentoApi::class)->documento($lote), null, report: true) : null,
            'documento_url' => $s['status'] === 'pronto' ? "/v1/documentos/{$lote->id}/arquivo" : null,
            // Cadeia dominial orçada: o valor que o cliente do parceiro aprova.
            'orcamento' => $s['orcamento'] ?? null,
            // Monitor registral: o protocolo, o período e, no fim, o motivo (`ocorrencia` ou `prazo`).
            'monitor' => $s['monitor'] ?? null,
            // e-Protocolo: o protocolo no cartório e a situação (`andamento`, `exigencia`, `pagamento`, `devolvido`, `registrado`, `cancelado`).
            'protocolo_cartorio' => $s['protocolo'] ?? null,
            // Matrícula e inteiro teor pedidos com `leitura: true`: `lendo`, `concluida` (com os dados) ou `indisponivel`.
            'leitura' => $s['leitura'] ?? null,
            // Consulta avulsa de pessoa pronta: a pessoa e o resultado de cada fonte, com o tema (15/12/2026).
            // `tribunais`: onde procuramos e o que cada um respondeu.
            'resultado' => isset($s['resultado']['pessoas']) ? array_filter(['pessoas' => \App\Services\Relatorios\LeitorResultados::comTema($s['resultado']['pessoas']),
                // Localizar pessoa: o resultado em campos, sem tribunal nenhum.
                'endereco' => $s['resultado']['endereco'] ?? null, 'candidatos' => $s['resultado']['candidatos'] ?? null,
                'empresas' => $s['resultado']['empresas'] ?? null,
                'credito' => $credito,
                'tribunais' => $credito !== null || isset($s['resultado']['empresas']) || isset($s['resultado']['endereco']) || isset($s['resultado']['candidatos']) ? null : rescue(fn () => app(\App\Services\Api\AndamentoApi::class)->tribunais($lote), null, report: true)], fn ($v) => $v !== null)
                // Pesquisa prévia: o que apareceu. Certidão de IPTU: se consta débito. CIB: o cadastro do imóvel. Mapa: o resumo por tema.
                : ($s['status'] === 'pronto' ? rescue(fn () => app(\App\Services\Api\AndamentoApi::class)->resultado($lote), null, report: true) : null),
        ];
    }

    private function porta(Request $request): ?JsonResponse
    {
        return $this->documentos->podeUsar($this->conta())
            ? null : RespostaApi::erroTransporte(403, 'Documentos não liberados.', ['Esta conta não tem acesso aos documentos pela API.'], $request);
    }

    private function conta(): Account
    {
        return Auth::guard('sanctum')->user();
    }

    /** @return array<string, mixed> */
    private function validar(Request $request, string $doc, bool $pedido): array
    {
        $comum = $pedido ? ['referencia' => ['required', 'string', 'max:32', 'regex:/^[A-Za-z0-9._-]+$/'], 'emolumento_max' => ['required', 'numeric', 'min:0']] : [];
        if (DocumentosPessoaApi::ehPessoa($doc)) {
            // Consultas avulsas de pessoa (11/12/2026): o nascimento é pedido só quando a fonte do CPF exige (o orçamento diz).
            if ($doc === DocumentosPessoaApi::NACIONAL) {
                $comum += [
                    'reconsultar' => ['required_with:fontes', 'string', 'max:80'],
                    'fontes' => ['sometimes', 'array', 'min:1', 'max:500'],
                    'fontes.*' => ['string', 'distinct', 'max:160'],
                ];
            }
            // Sem cartório: `emolumento_max` é opcional; `preco_cotado` é o total do orçamento que o parceiro cobrou.
            // `marca: ficha`: o PDF do lote sai com a marca da Ficha do Imóvel e o número do pedido dela.
            if ($pedido) {
                $comum = [
                    'emolumento_max' => ['nullable', 'numeric', 'min:0'],
                    'preco_cotado' => ['nullable', 'numeric', 'min:0', 'max:10000'],
                    'marca' => ['sometimes', Rule::in([MarcaPdf::FICHA])],
                ] + MarcaCliente::REGRAS + $comum;
            }

            return $request->validate($comum + [
                // CPF pelo nome: só o nome entra.
                'documento' => [$doc === DocumentosPessoaApi::NOME ? 'prohibited' : 'required', 'string', 'max:20'],
                'nome' => ['required', 'string', 'min:3', 'max:200'],
                // A PGFN pode usar uma UF opcional para desempatar homônimos.
                'uf' => [DocumentosPessoaApi::semEstado($doc) ? 'nullable' : 'required', Rule::in(ComposicaoEssencial::UFS)],
                'nascimento' => ['nullable', 'date_format:Y-m-d', 'before:today'],
            ] + (DocumentosPessoaApi::exigeMotivo($doc) ? [
                // Dado pessoal: o motivo de quem pede vai gravado no lote.
                'finalidade' => [$pedido ? 'required' : 'nullable', 'string', 'min:'.(int) config('advocacia.sensivel.finalidade_min', 10), 'max:500'],
            ] : []));
        }
        if ($doc === 'cib') {
            // O CIB sozinho basta; sem ele, cidade, UF e inscrição do IPTU. Quem pede entra no pedido, como na matrícula.
            $dados = $request->validate($comum + [
                'imovel' => ['nullable', 'array'],
                'imovel.cib' => ['nullable', 'string', 'max:12'],
                'imovel.municipio' => ['nullable', 'string', 'max:80'],
                'imovel.uf' => ['nullable', Rule::in(ComposicaoEssencial::UFS)],
                'imovel.inscricao' => ['nullable', 'string', 'max:40'],
                'solicitante.documento' => ['nullable', 'string', 'max:20'],
                'solicitante.nome' => ['nullable', 'string', 'max:200'],
            ]);
            $cib = strlen((string) preg_replace('/[^0-9A-Za-z]/', '', (string) data_get($dados, 'imovel.cib', ''))) === 8;
            $iptu = filled(data_get($dados, 'imovel.municipio')) && filled(data_get($dados, 'imovel.uf')) && filled(data_get($dados, 'imovel.inscricao'));
            if (! $cib && ! $iptu) {
                throw \Illuminate\Validation\ValidationException::withMessages(['imovel' => 'Informe o CIB ou a cidade, a UF e a inscrição do IPTU.']);
            }

            return $dados;
        }
        if ($doc === 'mapa-propriedade') {
            // Só o CAR; quem pede é opcional, como no CIB (sem ele, a pessoa da conta).
            $dados = $request->validate($comum + [
                'imovel.car' => ['required', 'string', 'max:80'],
                'solicitante.documento' => ['nullable', 'string', 'max:20'],
                'solicitante.nome' => ['nullable', 'string', 'max:200'],
            ]);
            if (\App\Services\Consultas\Providers\SicarWfsProvider::normalizarCar((string) data_get($dados, 'imovel.car')) === null) {
                throw \Illuminate\Validation\ValidationException::withMessages(['imovel.car' => 'Confira o número do CAR: UF, código do município e o código do imóvel, como BA-2917359-1E24...']);
            }

            return $dados;
        }
        if ($doc === 'quanto-vale') {
            return $request->validate($comum + [
                'imovel.cep' => ['required', 'string', 'regex:/^\d{5}-?\d{3}$/'],
                'imovel.numero' => ['required', 'string', 'max:10', 'regex:/\d/'],
                'imovel.area' => ['required', 'numeric', 'min:15', 'max:2000'],
                'solicitante.documento' => ['nullable', 'string', 'max:20'],
                'solicitante.nome' => ['nullable', 'string', 'max:200'],
            ], ['imovel.cep.regex' => 'Confira o CEP: são 8 números.', 'imovel.area.min' => 'Confira a área do apartamento, em metros quadrados.']);
        }
        if ($doc === 'ccir') {
            // Código do imóvel no SNCR (13 dígitos), UF e município da sede, e o titular declarante, que o Incra confere.
            // A natureza jurídica do titular PJ é opcional: sem ela, sai do cadastro público da Receita.
            $dados = $request->validate($comum + [
                'imovel.codigo' => ['required', 'string', 'max:20'],
                'imovel.uf' => ['required', Rule::in(ComposicaoEssencial::UFS)],
                'imovel.municipio' => ['required', 'string', 'min:2', 'max:80'],
                'titular.documento' => ['required', 'string', 'max:20'],
                'titular.nome' => ['nullable', 'string', 'max:200'],
                'titular.natureza' => ['nullable', 'string', 'max:120'],
            ]);
            if (strlen((string) preg_replace('/\D/', '', (string) data_get($dados, 'imovel.codigo'))) !== 13) {
                throw \Illuminate\Validation\ValidationException::withMessages(['imovel.codigo' => 'Confira o código do imóvel no Incra: 13 números, como 908.070.000.175-6.']);
            }

            return $dados;
        }
        if ($doc === 'certidao-iptu') {
            // A cidade é uma da lista de `/v1/relatorios/opcoes` (`cidades_iptu`); o proprietário vai junto porque
            // algumas prefeituras só acham o imóvel pelo par inscrição + CPF ou CNPJ do dono.
            return $request->validate($comum + [
                'imovel.prefeitura' => ['required', Rule::in(array_column(\App\Services\Consultas\Fontes\Advocacia\CndImovelMunicipalFonte::opcoesPrefeitura(), 'valor'))],
                'imovel.inscricao' => ['required', 'string', 'max:40'],
                'proprietario.documento' => ['required', 'string', 'max:20'],
                'proprietario.nome' => ['nullable', 'string', 'max:200'],
            ]);
        }

        return $request->validate($comum + ($doc === 'pesquisa-previa' ? [
            'documento' => ['required', 'string', 'max:20'],
            'nome' => ['required', 'string', 'min:3', 'max:200'],
            'uf' => ['required', Rule::in(ComposicaoEssencial::UFS)],
            'finalidade' => ['required', 'string', 'min:'.(int) config('advocacia.sensivel.finalidade_min', 10), 'max:500'],
        ] : [
            'imovel.matricula' => ['required', 'string', 'max:30'],
            'imovel.cartorio' => ['required', 'string', 'max:10'],
            'imovel.municipio' => ['required', 'string', 'max:100'],
            'imovel.uf' => ['required', Rule::in(ComposicaoEssencial::UFS)],
            // Quem pede só entra no pedido: o orçamento é do imóvel, e o parceiro cota antes de saber quem paga.
            'solicitante.documento' => [$pedido ? 'required' : 'nullable', 'string', 'max:20'],
            'solicitante.nome' => [$pedido ? 'required' : 'nullable', 'string', 'min:3', 'max:200'],
            // Leitura por IA inclusa (15/12/2026): o PDF sai na hora e `leitura` chega depois, no mesmo GET.
            'leitura' => ['sometimes', 'boolean'],
        ]));
    }
}
