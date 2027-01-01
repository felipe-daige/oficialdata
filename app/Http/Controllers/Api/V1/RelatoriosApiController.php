<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\RelatorioPedido;
use App\Services\Api\AndamentosParceiro;
use App\Services\Api\RelatoriosApi;
use App\Services\Api\SaudeRelatoriosApi;
use App\Services\Consultas\Fontes\Advocacia\CndImovelMunicipalFonte;
use App\Services\Relatorios\ComposicaoBens;
use App\Services\Relatorios\ComposicaoEssencial;
use App\Services\Relatorios\ComposicaoImovel;
use App\Services\Relatorios\ExecutarFiadorLocacao;
use App\Support\Api\EscoposApi;
use App\Support\Api\RespostaApi;
use App\Support\Reports\MarcaCliente;
use App\Support\Reports\MarcaPdf;
use App\Support\Uf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

/**
 * `/v1/relatorios` e `/v1/orcamento/relatorio-*`: contrato em docs/plataforma/api/relatorios.md.
 *
 * Fora do catálogo de APIs de propósito: só conta listada em `api.relatorios.contas` entra, uma a uma.
 */
class RelatoriosApiController extends Controller
{
    public function __construct(private RelatoriosApi $relatorios, private EscoposApi $escopos) {}

    public function orcar(Request $request, string $tipo): JsonResponse
    {
        if (($negado = $this->porta($request)) !== null) {
            return $negado;
        }
        $dados = $this->validar($request, $tipo, false);
        // Fora do try: a recusa por conta é 403, e o catch de RuntimeException a viraria 422 sem motivo.
        if ($dados['credito_completo'] ?? false) {
            \App\Services\Relatorios\CreditoRelatorio::autorizar(null, (int) $this->conta()->id);
        }

        try {
            return RespostaApi::sucessoSemCobranca([$this->relatorios->orcar($this->conta(), $tipo, $dados)], $request);
        } catch (RuntimeException $e) {
            return RespostaApi::erroTransporte(422, 'Orçamento recusado.', [$e->getMessage()], $request);
        }
    }

    public function pedir(Request $request, string $tipo): JsonResponse
    {
        if (($negado = $this->porta($request)) !== null) {
            return $negado;
        }
        $dados = $this->validar($request, $tipo, true);
        if ($dados['credito_completo'] ?? false) {
            \App\Services\Relatorios\CreditoRelatorio::autorizar(null, (int) $this->conta()->id);
        }
        $marca = $dados['marca'] ?? null;
        if ($marca !== null && ! in_array((int) $this->conta()->id, (array) config('api.relatorios.marca_ficha', []), true)) {
            return RespostaApi::erroTransporte(422, 'Marca não liberada.', ['Esta conta não pode pedir o relatório com esta marca.'], $request);
        }
        // A marca da imobiliária vai dentro do PDF da Ficha, nunca sozinha.
        $marcaCliente = null;
        if (isset($dados['marca_cliente'])) {
            if ($marca !== MarcaPdf::FICHA) {
                return RespostaApi::erroTransporte(422, 'Marca não liberada.', ['A marca do cliente só vale junto da marca da Ficha.'], $request);
            }
            try {
                $marcaCliente = MarcaCliente::guardar((array) $dados['marca_cliente']);
            } catch (RuntimeException $e) {
                return RespostaApi::erroTransporte(422, 'Pedido recusado.', [$e->getMessage()], $request);
            }
        }

        try {
            $p = $this->relatorios->pedir($this->conta(), $tipo, $dados, (string) $dados['referencia'], $marca, isset($dados['emolumento_max']) ? (float) $dados['emolumento_max'] : null, $marcaCliente);
        } catch (RuntimeException $e) {
            return in_array($e->getMessage(), ['saldo_insuficiente', 'falha_debito'], true)
                ? RespostaApi::erroTransporte(402, 'Saldo insuficiente.', [], $request)
                : RespostaApi::erroTransporte(422, 'Pedido recusado.', [$e->getMessage()], $request);
        }
        $cobrou = $p->wasRecentlyCreated && ! $p->isento();

        return RespostaApi::json(202, RespostaApi::envelope(code: 202, codeMessage: 'Pedido aceito.', data: [self::projetar($p)],
            billable: $cobrou, price: $cobrou ? (float) $p->preco_cobrado : 0.0, request: $request), $request);
    }

    public function andamentos(Request $request, AndamentosParceiro $andamentos): JsonResponse
    {
        if ($erro = $this->porta($request)) {
            return $erro;
        }
        $listas = $request->validate([
            'relatorios' => ['sometimes', 'array', 'list', 'max:200'],
            'documentos' => ['sometimes', 'array', 'list', 'max:200'],
        ]);
        if (count($listas['relatorios'] ?? []) + count($listas['documentos'] ?? []) > 200) {
            throw \Illuminate\Validation\ValidationException::withMessages(['documentos' => 'Informe até 200 IDs no total.']);
        }
        $request->validate([
            'relatorios.*' => ['required', 'integer', 'min:1'],
            'documentos.*' => ['required', 'integer', 'min:1'],
        ]);

        return RespostaApi::sucessoSemCobranca([$andamentos->consultar($this->conta(), $listas['relatorios'] ?? [], $listas['documentos'] ?? [])], $request);
    }

    public function acompanhar(Request $request, string $protocolo): JsonResponse
    {
        $p = $this->porta($request) ?? $this->doProtocolo($protocolo);

        return match (true) {
            $p instanceof JsonResponse => $p,
            $p === null => $this->naoEncontrado($request),
            default => RespostaApi::sucessoSemCobranca([self::projetar($p)], $request),
        };
    }

    public function documento(Request $request, string $protocolo): Response
    {
        if (($negado = $this->porta($request)) !== null) {
            return $negado;
        }
        $p = $this->doProtocolo($protocolo);
        if ($p === null || ! $p->pronto() || ! Storage::disk('local')->exists((string) $p->arquivo_path)) {
            return $this->naoEncontrado($request);
        }

        return Storage::disk('local')->response($p->arquivo_path, "relatorio-{$p->id}.pdf", ['Content-Type' => 'application/pdf']);
    }

    /**
     * O relatório da Ficha já pronto, de novo, com a marca da imobiliária (16/12/2026). Não cobra e não refaz consulta: quem
     * cobra, ou não, é a Ficha. Só para a conta que pode pedir com a marca da Ficha.
     */
    public function comMarca(Request $request, string $protocolo, \App\Services\Relatorios\RelatorioComMarca $marcas): Response
    {
        if (($negado = $this->porta($request)) !== null) {
            return $negado;
        }
        if (! in_array((int) $this->conta()->id, (array) config('api.relatorios.marca_ficha', []), true)) {
            return RespostaApi::erroTransporte(422, 'Marca não liberada.', ['Esta conta não pode pedir o relatório com esta marca.'], $request);
        }
        $validador = \Illuminate\Support\Facades\Validator::make($request->all(), ['marca_cliente' => ['required', 'array']] + array_diff_key(MarcaCliente::REGRAS, ['marca_cliente' => true]));
        if ($validador->fails()) {
            return RespostaApi::erroTransporte(422, 'Marca inválida.', $validador->errors()->all(), $request);
        }
        $p = $this->doProtocolo($protocolo);
        if ($p === null) {
            return $this->naoEncontrado($request);
        }
        try {
            $caminho = $marcas->gerar($p, MarcaCliente::guardar((array) $request->input('marca_cliente')));
        } catch (RuntimeException $e) {
            return RespostaApi::erroTransporte(422, 'Marca inválida.', [$e->getMessage()], $request);
        }
        if ($caminho === null) {
            return RespostaApi::erroTransporte(409, 'Sem relatório para a marca.', ['Este pedido não tem o relatório da Ficha pronto.'], $request);
        }

        return Storage::disk('local')->download($caminho, "relatorio-{$p->id}-marca.pdf", ['Cache-Control' => 'private, no-store']);
    }

    /**
     * O que o parceiro precisa para montar o formulário dele: cidades com IPTU, preço por estado, o
     * mapa do kit da escritura (por UF: acesa, o que vem e o que não vem agora) e o das consultas de pessoa.
     */
    public function opcoes(Request $request, ComposicaoBens $bens, ComposicaoImovel $imovel, \App\Services\Api\DocumentosPessoaApi $pessoa): JsonResponse
    {
        return $this->porta($request) ?? RespostaApi::sucessoSemCobranca([[
            'cidades_iptu' => CndImovelMunicipalFonte::opcoesPrefeitura(),
            'precos_por_uf' => $bens->precosPorUf($this->conta()->owner),
            'escritura_ufs' => $imovel->mapaEscritura(),
            'vigia_ufs' => $imovel->mapaVigia(),
            // Consultas avulsas de pessoa: preço por estado e tipo (PF/PJ); null onde não vende. Se o mapa falhar, sai vazio
            // (a Ficha mostra "em breve"): as opções de IPTU, kit e vigia não podem cair junto.
            'consultas_pessoa' => rescue(fn () => $pessoa->mapa($this->conta()->owner), [], report: true),
            'consultas_pessoa_tribunais' => rescue(fn () => $pessoa->tribunaisNacional(), [], report: true),
        ]], $request);
    }

    public function saude(Request $request, SaudeRelatoriosApi $saude): JsonResponse
    {
        if (($negado = $this->porta($request)) !== null) {
            return $negado;
        }

        $dados = $saude->ler();
        // Snapshot único com data como objeto, conforme o contrato da rota de saúde.
        $envelope = RespostaApi::envelope(200, 'OK', [$dados], request: $request);
        $envelope['data'] = $dados;

        return RespostaApi::json(200, $envelope, $request, ['Cache-Control' => 'private, no-store']);
    }

    /** @return array<string, mixed> */
    private static function projetar(RelatorioPedido $p): array
    {
        return [
            'protocolo' => (string) $p->id,
            'referencia' => data_get($p->composicao, 'referencia_parceiro'),
            'espera' => isset($p->composicao['espera_teto']) ? 'cartorio' : null,
            'status' => AndamentosParceiro::statusRelatorio($p),
            'etapa' => $p->etapa,
            // Aberto: cada consulta com o estado dela, para o parceiro mostrar ao vivo. Problema aqui não derruba o acompanhamento.
            'andamento' => rescue(fn () => app(\App\Services\Api\AndamentoApi::class)->relatorio($p), null, report: true),
            'motivo' => $p->erro,
            'preco' => round((float) $p->preco_cobrado, 2),
            // Quanto do preço voltou; na conta isenta, quanto voltaria. É a base da devolução do parceiro.
            'devolvido' => $p->devolvido(),
            // A parte do devolvido que é cartório: volta inteira ao cliente do parceiro, sem a proporção do desconto.
            'devolvido_cartorio' => $p->devolvidoCartorio(),
            'em_conferencia' => $p->estornado_em === null && data_get($p->composicao, 'estorno_reconciliacao') !== null,
            // R4 entregue com a matrícula do fiador em conferência; depois, se ela chegou tarde (fica no pedido daqui).
            'fiador_em_conferencia' => data_get($p->composicao, 'fiador.estado') === ExecutarFiadorLocacao::ESTADO_CONFERENCIA
                && data_get($p->composicao, 'fiador.reconciliado_em') === null,
            'fiador_documento_tardio' => data_get($p->composicao, 'fiador.reconciliacao') === 'documento_entregue',
            'documento_url' => $p->pronto() ? "/v1/relatorios/{$p->id}/documento" : null,
            // Vigia até a escritura: a agenda e os avisos em todo status (o vigia fica `vigiando` por semanas).
            'vigia' => data_get($p->composicao, 'opcoes.modo') === 'vigia' ? self::vigia($p) : null,
            'documento_expira_em' => data_get($p->composicao, 'retencao.expira_em'),
            // O que o PDF concluiu, para o parceiro mostrar sem abrir o PDF. Os motivos podem citar
            // pelo nome as pessoas que o próprio parceiro informou.
            // R4: o parecer do inquilino, o do fiador e a sugestão de garantia que junta os dois.
            'resultado' => $p->pronto() ? array_filter([
                'semaforo' => $p->semaforo,
                'rotulo' => $p->tipo === 'inquilino' ? data_get($p->achados, 'parecer.rotulo') : null,
                'gatilhos' => self::gatilhos(data_get($p->achados, $p->tipo === 'inquilino' ? 'parecer.gatilhos' : 'semaforo.gatilhos', [])),
                'fiador' => $p->tipo === 'inquilino' && data_get($p->achados, 'fiador') !== null ? [
                    'cor' => data_get($p->achados, 'fiador.cor'),
                    'rotulo' => data_get($p->achados, 'fiador.rotulo'),
                    'gatilhos' => self::gatilhos(data_get($p->achados, 'fiador.gatilhos', [])),
                ] + array_filter([
                    // Cônjuge, outros donos e processos dos ônus (14/12/2026); relatório antigo não traz as chaves.
                    'pessoas' => \App\Services\Relatorios\LeitorResultados::comTema(data_get($p->achados, 'fiador.pessoas')),
                    'processos_onus' => data_get($p->achados, 'fiador.processos_onus'),
                ], fn ($v) => $v !== null) : null,
                'garantia' => $p->tipo === 'inquilino' ? data_get($p->achados, 'garantia') : null,
                'termometro' => data_get($p->achados, 'termometro'),
                // 16/12/2026, para as telas do parceiro; relatório montado antes não traz as chaves.
                'laudo' => self::compra($p) ? data_get($p->achados, 'laudo') : null,
                'conta' => $p->tipo === 'inquilino' ? data_get($p->achados, 'conta') : null,
                'bens' => $p->tipo === 'bens' ? data_get($p->achados, 'bens') : null,
                'fontes' => $p->tipo === 'bens' ? data_get($p->achados, 'fontes') : null,
                'iptu_negativa' => data_get($p->achados, 'iptu_negativa'),
                // CIB × matrícula (22/12/2026): o cadastro da prefeitura e cada conferência com onde ir e o que levar.
                'cib' => data_get($p->achados, 'cib'),
                'conferencia_cib' => data_get($p->achados, 'conferencia_cib'),
                // Kit da escritura: o checklist da capa. O caminho do arquivo no disco nunca sai daqui.
                'documentos' => data_get($p->composicao, 'opcoes.modo') === 'escritura'
                    ? array_values(array_map(fn ($d) => array_diff_key((array) $d, ['path' => true]), (array) data_get($p->achados, 'documentos', []))) : null,
                // Posso comprar?: quem foi consultado (e quem ficou de fora, com o motivo) e o processo de cada
                // ônus judicial. Sem lote nem caminho de arquivo: `achados` já sai assim da montagem.
                // Relatório montado antes de 14/12/2026 não tem as chaves: elas ficam fora da resposta.
                // Posso alugar? (15/12/2026): o inquilino e o fiador, no mesmo formato.
                'pessoas' => self::compra($p) || $p->tipo === 'inquilino' ? \App\Services\Relatorios\LeitorResultados::comTema(data_get($p->achados, 'pessoas')) : null,
                'processos_onus' => self::compra($p) ? data_get($p->achados, 'processos_onus') : null,
                'credito' => data_get($p->achados, 'credito'),
                'paginas' => $p->paginas,
            ], fn ($v) => $v !== null) + (array) data_get($p->achados, 'terra', []) : null,
        ];
    }

    private static function compra(RelatorioPedido $p): bool
    {
        // Posso comprar?, Pronto para anunciar e Kit da escritura (14/12/2026) devolvem quem a matrícula mostra;
        // o vigia tem bloco próprio (`vigia`).
        return $p->tipo === 'imovel' && in_array((string) data_get($p->composicao, 'opcoes.modo', 'compra'), ['compra', 'anunciar', 'escritura', 'regular', ...ComposicaoImovel::MODOS_RURAIS], true);
    }

    /** O vigia sem a base nem os vistos (que guardam número de processo por vendedor): só agenda, rodadas e avisos. */
    private static function vigia(RelatorioPedido $p): array
    {
        $v = (array) data_get($p->composicao, 'vigia', []);

        return [
            'escritura_em' => $v['escritura_em'] ?? data_get($p->composicao, 'opcoes.escritura_em'),
            'vespera_em' => $v['vespera_em'] ?? null,
            'proxima_rodada' => $v['proxima_rodada'] ?? null,
            'matricula_vespera' => (bool) data_get($p->composicao, 'opcoes.matricula_vespera', false),
            'matricula_vespera_situacao' => data_get($v, 'matricula.situacao'),
            'encerrado_em' => $v['encerrado_em'] ?? null,
            'rodadas' => array_map(fn (array $r) => ['data' => $r['data'] ?? null, 'situacao' => $r['situacao'] ?? null,
                'nao_conferidas' => array_values((array) ($r['nao_conferidas'] ?? []))], array_values((array) ($v['rodadas'] ?? []))),
            'alertas' => array_map(fn (array $a) => ['id' => $a['id'] ?? null, 'tipo' => $a['tipo'] ?? null, 'vendedor' => $a['vendedor'] ?? null,
                'texto' => $a['texto'] ?? null, 'data' => $a['data'] ?? null], array_values((array) ($v['alertas'] ?? []))),
        ];
    }

    /** @return list<array{cor: ?string, texto: string}> */
    private static function gatilhos(mixed $gatilhos): array
    {
        return array_values(array_map(fn ($g) => ['cor' => $g['cor'] ?? null, 'texto' => (string) ($g['texto'] ?? '')], (array) $gatilhos));
    }

    private function porta(Request $request): ?JsonResponse
    {
        $conta = $this->conta();
        $token = $conta->currentAccessToken();

        return $conta->owner !== null && in_array((int) $conta->id, (array) config('api.relatorios.contas', []), true)
            && $token !== null && $token->can($this->escopos->todas())
            ? null : RespostaApi::erroTransporte(403, 'Relatórios não liberados.', ['Esta conta não tem acesso aos relatórios pela API.'], $request);
    }

    private function conta(): Account
    {
        return Auth::guard('sanctum')->user();
    }

    /** Só pedido aberto por esta API: a conta parceira também pode ter relatório feito na tela. */
    private function doProtocolo(string $protocolo): ?RelatorioPedido
    {
        return RelatorioPedido::whereKey((int) $protocolo)->where('user_id', (int) $this->conta()->owner_user_id)
            ->whereNotNull('composicao->referencia_parceiro')->first();
    }

    private function naoEncontrado(Request $request): JsonResponse
    {
        return RespostaApi::erroTransporte(404, 'Protocolo ou documento não encontrado.', [], $request);
    }

    /** @return array<string, mixed> */
    private function validar(Request $request, string $tipo, bool $pedido): array
    {
        $comum = $pedido ? ['referencia' => ['required', 'string', 'max:80', 'regex:/^[A-Za-z0-9._-]+$/'], 'marca' => ['sometimes', Rule::in([MarcaPdf::FICHA])],
            'emolumento_max' => ['sometimes', 'numeric', 'min:0']] + MarcaCliente::REGRAS : [];

        if ($tipo === 'inquilino') {
            return $request->validate($comum + [
                'documento' => ['required', 'string', 'max:20'],
                'nome' => ['nullable', 'string', 'max:200'],
                'uf' => ['required', Rule::in(ComposicaoEssencial::UFS)],
                'credito_completo' => ['sometimes', 'boolean'],
                'aluguel' => ['required', 'numeric', 'min:1', 'max:1000000'],
                'aceite' => $pedido ? ['accepted'] : ['sometimes'],
                'finalidade' => ['nullable', 'string', 'min:'.(int) config('advocacia.sensivel.finalidade_min', 10), 'max:500'],
                'fiador' => ['nullable', 'array'],
                'fiador.documento' => ['nullable', 'string', 'max:20'],
                'fiador.nome' => ['required_with:fiador.documento', 'nullable', 'string', 'min:3', 'max:200'],
                'fiador.nascimento' => ['nullable', 'date_format:Y-m-d', 'before:today'],
                'fiador.imovel.matricula' => ['required_with:fiador.documento', 'nullable', 'string', 'max:40'],
                'fiador.imovel.cartorio' => ['required_with:fiador.documento', 'nullable', 'string', 'max:10'],
                'fiador.imovel.municipio' => ['required_with:fiador.documento', 'nullable', 'string', 'max:120'],
                'fiador.imovel.uf' => ['required_with:fiador.documento', 'nullable', Rule::in(ComposicaoEssencial::UFS)],
            ]);
        }

        $proprietarios = $tipo === 'imovel' && in_array($request->input('modo'), ComposicaoImovel::MODOS_COM_PROPRIETARIOS, true);
        $pessoas = $proprietarios ? 'proprietarios' : 'vendedores';
        [$codigo, $uf, $municipio] = $proprietarios
            ? ['codigo', 'uf', 'municipio']
            : ['codigo_imovel', 'uf_sede', 'municipio_sede'];

        return $request->validate($comum + ($tipo === 'bens' ? [
            'documento' => ['required', 'string', 'max:20'],
            'nome' => ['required', 'string', 'min:3', 'max:200'],
            'finalidade' => ['required', 'string', 'min:'.(int) config('advocacia.sensivel.finalidade_min', 10), 'max:500'],
            'ufs' => ['required', 'array', 'min:1', 'max:27'],
            'ufs.*' => ['required', Rule::in(ComposicaoEssencial::UFS)],
        ] : [
            'credito_completo' => ['sometimes', 'boolean'],
            'modo' => ['required', Rule::in(ComposicaoImovel::MODOS)],
            'imovel.matricula' => ['required', 'string', 'max:30'],
            'imovel.cartorio' => ['required', 'string', 'max:10'],
            'imovel.municipio' => ['required', 'string', 'max:100'],
            'imovel.uf' => ['required', Rule::in(ComposicaoEssencial::UFS)],
            $pessoas => ['required', 'array', 'min:1', 'max:4'],
            $pessoas.'.*.documento' => ['required', 'string', 'max:20'],
            $pessoas.'.*.nome' => ['required', 'string', 'min:3', 'max:200'],
            $pessoas.'.*.nascimento' => ['nullable', 'date_format:Y-m-d', 'before:today'],
            // Kit da escritura: UF do domicílio, quando difere da do imóvel (certidão cível do TJ de lá).
            $pessoas.'.*.uf' => ['nullable', Rule::in(ComposicaoEssencial::UFS)],
            'car' => [$proprietarios ? 'required' : 'nullable', 'string', 'max:60'],
            'nirf' => ['nullable', 'string', 'size:8'],
            'ccir' => ['nullable', "array:{$codigo},{$uf},{$municipio}"],
            'ccir.'.$codigo => ['required_with:ccir', 'string', 'max:30'],
            'ccir.'.$uf => ['required_with:ccir', Rule::in(ComposicaoEssencial::UFS)],
            'ccir.'.$municipio => ['required_with:ccir', 'string', 'max:100'],
            'iptu_prefeitura' => ['nullable', 'string', 'max:60'],
            'iptu_inscricao' => ['nullable', 'string', 'max:40'],
            // CIB do imóvel (22/12/2026): o código, ou a inscrição na cidade da matrícula (sem ela, vale a do IPTU).
            // Obrigatório no `regular` ("Meu imóvel está regular?"), conferido no domínio.
            'cib' => ['nullable', 'string', 'max:12'],
            'cib_inscricao' => ['nullable', 'string', 'max:40'],
            // Vigia até a escritura: a data (AAAA-MM-DD, janela conferida no domínio) e o celular do aviso.
            'escritura_em' => ['required_if:modo,vigia', 'nullable', 'date_format:Y-m-d'],
            'aviso' => ['nullable', 'array'],
            'aviso.telefone' => ['nullable', 'string', 'max:20'],
        ] + ($request->input('modo') !== 'escritura' ? [] : [
            // Kit da escritura: o que o TJ de algumas UFs exige do CPF (`escritura_ufs[UF].pede`); a falta é conferida no domínio.
            'vendedores.*.nome_mae' => ['nullable', 'string', 'min:3', 'max:200'],
            'vendedores.*.nome_pai' => ['nullable', 'string', 'min:3', 'max:200'],
            'vendedores.*.outros_dados_endereco' => ['nullable', 'string', 'max:290'],
            'vendedores.*.genero' => ['nullable', Rule::in(['M', 'F'])],
            'vendedores.*.rg' => ['nullable', 'string', 'max:20'],
            'vendedores.*.cin_expedicao' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'vendedores.*.orgao_expedidor' => ['nullable', 'string', 'max:20'],
            'vendedores.*.uf_rg' => ['nullable', Rule::in(ComposicaoEssencial::UFS)],
            'vendedores.*.nacionalidade' => ['nullable', 'string', 'max:60'],
            'vendedores.*.estado_civil' => ['nullable', Rule::in(ComposicaoImovel::ESTADOS_CIVIS_KIT)],
            'vendedores.*.uf_nascimento' => ['nullable', 'string', Uf::regra('UF de nascimento')],
            'vendedores.*.municipio' => ['nullable', 'string', 'max:100'],
        ])));
    }
}
