<?php

namespace App\Http\Controllers\Ficha;

use App\Http\Controllers\Controller;
use App\Models\FichaPedido;
use App\Rules\CpfValido;
use App\Rules\DocumentoValido;
use App\Rules\TelefoneBr;
use App\Services\Api\DocumentosPessoaApi;
use App\Services\Ficha\MarcaImobiliaria;
use App\Services\Ficha\Motor\MotorRelatorios;
use App\Services\Ficha\PdfComMarca;
use App\Services\Ficha\PedidoFichaService;
use App\Services\Relatorios\ComposicaoEssencial;
use App\Support\Documento;
use App\Support\Ficha\AreaFicha;
use App\Support\Ficha\DocumentosFicha;
use App\Support\Ficha\MarcaFicha;
use App\Support\Ficha\MatriculaCliente;
use App\Support\Ficha\OrigemFicha;
use App\Support\Ficha\PaginasPdf;
use App\Support\Ficha\PedidoTela;
use App\Support\Ficha\ProdutosFicha;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Compra sem login: quem tem o token do pedido vê o pedido. Quem entrou na área (assinante ou não)
 * pede sem repetir os dados, com o desconto do plano, e paga com crédito e saldo antes do Pix.
 */
class CompraFichaController extends Controller
{
    /** A declaração do Posso alugar?: a análise de crédito do inquilino só com a autorização dele (LGPD). */
    public const ACEITE_LOCACAO = 'O inquilino autorizou esta análise para fins de locação.';

    /** Consulta de dado pessoal: sem conta não se pede nem se vê. */
    private const SEM_CONTA = 'Entre na sua conta para continuar.';

    private const MENSAGENS_CAMPOS = [
        '*.nome.regex' => 'Escreva o nome com letras, não o número do documento.',
        '*.cartorio.regex' => 'Informe só o número do cartório, como 2.',
        '*.cartorio.not_regex' => 'Informe só o número do cartório, como 2.',
        '*.matricula.regex' => 'Informe o número da matrícula.',
        '*.nascimento.after_or_equal' => 'Confira a data de nascimento.',
        'vendedores.*.nome.regex' => 'Escreva o nome com letras, não o número do documento.',
        'vendedores.*.nascimento.after_or_equal' => 'Confira a data de nascimento.',
        'eprotocolo.*.*.nome.regex' => 'Escreva o nome com letras, não o número do documento.',
        'certidao.campos.nome.regex' => 'Escreva o nome com letras, não o número do documento.',
        'certidao.campos.matricula.regex' => 'Informe o número da matrícula.',
        'fiador.imovel.cartorio.regex' => 'Informe só o número do cartório, como 2.',
        'fiador.imovel.cartorio.not_regex' => 'Informe só o número do cartório, como 2.',
        'fiador.imovel.matricula.regex' => 'Informe o número da matrícula.',
        'certidao.campos.conjuge1_nome.regex' => 'Escreva o nome com letras, não o número do documento.',
        'certidao.campos.conjuge2_nome.regex' => 'Escreva o nome com letras, não o número do documento.',
        'certidao.campos.condominio.regex' => 'Escreva o nome com letras, não o número do documento.',
        'certidao.campos.safra.regex' => 'Informe a safra como 2025/2026.',
        'certidao.campos.data.date_format' => 'Confira a data.',
        'certidao.campos.data.before_or_equal' => 'Confira a data.',
        'certidao.campos.data_casamento.date_format' => 'Confira a data do casamento.',
        'certidao.campos.data_casamento.before_or_equal' => 'Confira a data do casamento.',
        'eprotocolo.data_titulo.date_format' => 'Confira a data do título.',
        'eprotocolo.data_titulo.before_or_equal' => 'Confira a data do título.',
        'eprotocolo.tabeliao.data_lavratura.date_format' => 'Confira a data da lavratura.',
        'eprotocolo.tabeliao.data_lavratura.before_or_equal' => 'Confira a data da lavratura.',
    ];

    public function __construct(private PedidoFichaService $pedidos, private MotorRelatorios $motor) {}

    public function formulario(Request $request, string $produto): Response
    {
        $this->exigirCompra();
        $item = $this->produto($produto);

        $bens = PedidoFichaService::PRODUTOS[$produto] === 'bens';
        $locacao = PedidoFichaService::PRODUTOS[$produto] === 'locacao';
        $escritura = PedidoFichaService::PRODUTOS[$produto] === 'escritura';
        $vigia = PedidoFichaService::PRODUTOS[$produto] === 'vigia';
        $opcoes = $this->motor->opcoes();
        $conta = $this->conta();
        // Estimativa do recibo antes da cotação: preço de vitrine, desconto do plano, crédito e saldo.
        $resumo = $conta ? app(\App\Services\Ficha\AssinaturaFicha::class)->resumo($conta) : null;
        $plano = $resumo && $resumo['ativa'] ? $resumo['plano'] : null;

        return $this->semCache(response()->view('ficha.pedir', [
            'daPessoa' => $produto === 'posso-comprar' ? \App\Support\Ficha\FichaDaPessoa::escolhida($conta, $request->query('pessoa')) : null,
            'bens' => $bens,
            'locacao' => $locacao,
            'escritura' => $escritura,
            // Kit: o mapa que o motor publica (por UF: acesa, o que vem e o que não vem agora).
            'mapaEscritura' => (array) ($opcoes['escritura_ufs'] ?? []),
            // Vigia: estados acesos (matrícula, processos do TJ e protestos) e a janela da data da escritura.
            'vigia' => $vigia,
            'mapaVigia' => (array) ($opcoes['vigia_ufs'] ?? []),
            'limitesVigia' => \App\Support\Relatorios\AgendaVigia::limites(),
            'preco' => \App\Support\Ficha\PrecosVitrine::todos()[$produto],
            'desconto' => (int) ($plano?->margemRelatorios()['valor'] ?? 0),
            'credito' => (float) ($resumo['credito'] ?? 0),
            'saldo' => (float) ($resumo['saldo'] ?? 0),
            'finalidadeMin' => (int) config('advocacia.sensivel.finalidade_min', 10),
            'titulo' => 'Pedir: '.$item['nome'].' | '.MarcaFicha::NOME,
            'descricao' => match (true) {
                $locacao => 'Informe o inquilino e, se houver, o fiador, veja o preço e pague no Pix.',
                $escritura => 'Escolha o estado, informe o imóvel e quem vende, veja o preço e pague no Pix.',
                $vigia => 'Informe o imóvel, quem vende e a data da escritura, veja o preço e pague no Pix.',
                default => 'Informe o imóvel e o vendedor, veja o preço e pague no Pix.',
            },
            'canonical' => MarcaFicha::url('/produtos/'.$produto),
            'privado' => true,
            'produto' => $item,
            'conta' => $conta,
            'rotuloPessoa' => $this->anuncia($produto) ? 'Quem é o dono' : 'Quem está vendendo',
            // Quem anuncia não compra: a declaração é de dono ou autorizado.
            'textoInteresse' => match (true) {
                $locacao => self::ACEITE_LOCACAO,
                $this->anuncia($produto) => 'Sou o dono ou tenho autorização para anunciar este imóvel, e vou usar o relatório só para isso.',
                $escritura => 'Tenho interesse real na compra deste imóvel e vou usar os documentos só para isso.',
                $vigia => 'Tenho interesse real na compra deste imóvel e vou usar o acompanhamento só para isso.',
                default => 'Tenho interesse real na compra deste imóvel e vou usar o relatório só para isso.',
            },
            'ufs' => ComposicaoEssencial::UFS,
            // Estado(s) que a vitrine já trouxe (`?uf=SP` ou `?ufs[]=SP`); fora da lista, nada vem marcado.
            'ufsEscolhidas' => array_values(array_intersect(ComposicaoEssencial::UFS, \Illuminate\Support\Arr::flatten([$request->query('uf'), $request->query('ufs')]))),
            'cidadesIptu' => $opcoes['cidades_iptu'],
        ]));
    }

    /** Documento avulso: mesma casca da nova ficha, com o imóvel ou a pessoa. O recibo começa na taxa + cartório estimado. */
    public function formularioDocumento(Request $request, string $documento): Response
    {
        $this->exigirCompra();
        $doc = DocumentosFicha::doProduto(DocumentosFicha::PREFIXO.$documento) ?? abort(404);
        abort_unless(DocumentosFicha::vende($doc), 404);
        $conta = $this->conta();
        if (($porta = $this->semConta($doc['produto'], '/app/certidoes/'.$documento.'/pedir')) !== null) {
            return $porta;
        }
        $resumo = $conta ? app(\App\Services\Ficha\AssinaturaFicha::class)->resumo($conta) : null;
        $plano = $resumo && $resumo['ativa'] ? $resumo['plano'] : null;
        $dono = $conta?->accountOwner();
        $ufInicial = in_array($request->query('uf'), ComposicaoEssencial::UFS, true) ? $request->query('uf') : '';

        $anterior = $request->has('repetir') ? $this->dadosAnteriores($request, DocumentosFicha::PREFIXO.$documento) : [];
        $pessoa = $anterior['pessoa'] ?? null;
        $origem = filled($pessoa['documento'] ?? null) && filled($pessoa['nome'] ?? null) ? [
            'pedido' => $request->query('repetir'),
            'nome' => $pessoa['nome'],
            'documento' => \App\Support\Ficha\FichaDaPessoa::mascarar($pessoa['documento']),
            'tipo' => strlen(\App\Support\Documento::normalizar($pessoa['documento'])) === 11 ? 'PF' : 'PJ',
            'nascimento' => $pessoa['nascimento'] ?? null,
        ] : null;

        return $this->semCache(response()->view('ficha.documento-pedir', [
            // Imóvel já conhecido (o cartão "Falta confirmar" da ficha da pessoa, a busca de imóveis): vem no endereço.
            'imovelAnterior' => $anterior['imovel'] ?? array_filter(array_map(fn ($v) => is_string($v) ? mb_substr(trim($v), 0, 100) : '',
                array_intersect_key($request->query(), array_flip(['municipio', 'cartorio', 'matricula'])))),
            'ufsAnteriores' => $anterior['ufs'] ?? [$ufInicial],
            'daPessoa' => $origem ?? (in_array($doc['campos'], ['consulta-pessoa', 'nacional', 'pessoa'], true) && $doc['slug'] !== DocumentosPessoaApi::NOME ? \App\Support\Ficha\FichaDaPessoa::escolhida($conta, $request->query('pessoa')) : null),
            'doc' => $doc,
            'estimativa' => \App\Support\Ficha\PrecosVitrine::documento($doc),
            'desconto' => (int) ($plano?->margemRelatorios()['valor'] ?? 0),
            'credito' => (float) ($resumo['credito'] ?? 0),
            'saldo' => (float) ($resumo['saldo'] ?? 0),
            'finalidadeMin' => (int) config('advocacia.sensivel.finalidade_min', 10),
            'titulo' => 'Pedir: '.$doc['nome'].' | '.MarcaFicha::NOME,
            'descricao' => 'Informe os dados, veja o preço e pague no Pix.',
            'canonical' => MarcaFicha::url('/documentos/'.$doc['slug']),
            'privado' => true,
            'conta' => $conta,
            // Conta sem CPF ou CNPJ: pede quem é o solicitante do documento.
            'pedeSolicitante' => $conta !== null && ! in_array($doc['campos'], ['pessoa', 'nacional', 'iptu', 'leitura', 'consulta-pessoa'], true) && ! ($dono?->cnpj ?: $dono?->cpf),
            // Certidão de IPTU: as cidades que a API atende, como no IPTU do Posso comprar?.
            'cidadesIptu' => $doc['campos'] === 'iptu' ? $this->motor->opcoes()['cidades_iptu'] : [],
            // Cadeia dominial: sem preço antes do pedido; o botão pede o orçamento ao cartório.
            'orcamento' => $doc['campos'] === 'cadeia',
            // Certidão por tipo: as formas de pedir e os campos de cada uma, e os estados com cartório no rol.
            'catalogo' => $doc['campos'] === 'certidao' ? collect($doc['tipos'])->mapWithKeys(fn ($chave) => [$chave => [
                'nome' => \App\Support\Onr\CertidoesRiTipo::produto($chave)['nome'],
                'pedidos' => collect(\App\Support\Onr\CertidoesRiTipo::pedidosDe($chave))->map(fn ($rotulo, $pp) => [
                    'rotulo' => $rotulo, 'campos' => \App\Support\Onr\CertidoesRiTipo::campos($chave, (string) $pp)])->all(),
            ]])->all() : [],
            'ufsCartorio' => match (true) {
                in_array($doc['campos'], ['certidao', 'qualificada'], true) => collect(array_keys(\App\Services\Consultas\Cartorio\CoberturaOnr::cartoriosDados()['ufs']))->sort()->values()->all(),
                // e-Protocolo: só os estados da versão do e-Protocolo que têm cartório no rol.
                $doc['campos'] === 'eprotocolo' => collect(array_keys(\App\Services\Consultas\Cartorio\CoberturaOnr::cartoriosDados()['ufs']))
                    ->intersect(\App\Services\Consultas\Cartorio\EProtocolo::UFS)->sort()->values()->all(),
                // Monitor: só os estados do mapa do monitor que têm cartório no rol.
                $doc['campos'] === 'monitor' => collect(array_keys(\App\Services\Consultas\Cartorio\CoberturaOnr::cartoriosDados()['ufs']))
                    ->intersect(\App\Services\Consultas\Cartorio\MonitorRegistral::UFS)->sort()->values()->all(),
                default => [],
            },
            'ufs' => ComposicaoEssencial::UFS,
            'ufInicial' => $ufInicial,
            // Monitor pedido a partir do Vigia: o imóvel já preenchido e o vigia a que ele se liga.
            'prefill' => array_map(fn ($v) => is_string($v) ? mb_substr(trim($v), 0, 100) : '',
                array_intersect_key($request->query(), array_flip(['municipio', 'cartorio', 'matricula', 'vigia']))),
        ]));
    }

    /** Cidades e cartórios do estado, do rol do ONR que já vem no código (`CoberturaOnr`). */
    public function cartorios(string $uf): JsonResponse
    {
        $this->exigirCompra();
        $uf = strtoupper($uf);
        $porMunicipio = \App\Services\Consultas\Cartorio\CoberturaOnr::cartoriosDaUf($uf);
        abort_if($porMunicipio === [], 404);
        $municipios = [];
        foreach (array_keys($porMunicipio) as $municipio) {
            $cartorios = [];
            foreach (\App\Services\Consultas\Cartorio\PesquisaQualificada::cartoriosDaCidade($uf, (string) $municipio) as $numero => $rotulo) {
                $cartorios[] = ['numero' => $numero, 'rotulo' => $rotulo];
            }
            if ($cartorios !== []) {
                $municipios[] = ['municipio' => (string) $municipio, 'cartorios' => $cartorios];
            }
        }

        return response()->json(['uf' => $uf, 'municipios' => $municipios])->setPublic()->setMaxAge(3600);
    }

    /** Cadeia dominial: pede o orçamento ao cartório (grátis) e leva à página do pedido. */
    public function orcamentoDocumento(Request $request): JsonResponse
    {
        $this->exigirCompra();
        $produto = DocumentosFicha::PREFIXO.'quem-foi-dono';
        $this->produto($produto);
        $conta = $this->conta();
        $dados = $this->validar($request, true, $produto, $conta === null);

        try {
            $pedido = $this->pedidos->pedirOrcamento($dados, $request->ip(), $request->userAgent(), $conta, OrigemFicha::doFormulario($request->input('origem_utm')));
        } catch (RuntimeException $e) {
            return response()->json(['erro' => $e->getMessage()], 422);
        }

        return response()->json(['url' => ($conta ? $pedido->naArea() : MarcaFicha::url('/pedidos/'.$pedido->token))]);
    }

    /** O "Aprovar e pagar" do orçamento da cadeia. Quem tem o link do pedido aprova; o dinheiro sai só no Pix ou no saldo. */
    public function aprovar(string $token): Response
    {
        $pedido = $this->achar($token);
        try {
            $this->pedidos->aprovar($pedido, $this->conta());
        } catch (RuntimeException $e) {
            return redirect(MarcaFicha::url('/pedidos/'.$token))->with('erro', $e->getMessage());
        }

        return redirect(MarcaFicha::url('/pedidos/'.$token));
    }

    public function cotarDocumento(Request $request, string $documento): JsonResponse
    {
        return $this->cotar($request, DocumentosFicha::PREFIXO.$documento);
    }

    public function pagarDocumento(Request $request, string $documento): JsonResponse
    {
        return $this->pagar($request, DocumentosFicha::PREFIXO.$documento);
    }

    public function cotar(Request $request, string $produto): JsonResponse
    {
        $this->exigirCompra();
        $this->produto($produto);
        if ($this->faltaLogin($produto)) {
            return response()->json(['erro' => self::SEM_CONTA], 403);
        }
        $conta = $this->conta();
        $dados = $this->validar($request, false, $produto);
        // Cada cotação nova consulta o RI Digital pelo mesmo IP de saída dos clientes pagantes.
        if (! RateLimiter::attempt('ficha-cotar-global', (int) config('app.ficha_teto_cotacoes_minuto', 60), fn () => true, 60)) {
            return response()->json(['erro' => 'Muitas consultas agora. Tente de novo em um minuto.'], 429);
        }

        try {
            $preco = $this->pedidos->cotar($dados, $produto, $conta);
        } catch (RuntimeException $e) {
            return response()->json(['erro' => $e->getMessage()], 422);
        }
        // Certidão por tipo: o robô cota o cartório; a tela pergunta de novo no endereço da cotação.
        if ($preco['cotando'] ?? false) {
            $slug = DocumentosFicha::doProduto($produto)['slug'];

            return response()->json(['cotando' => true, 'cotacao' => $preco['cotacao'], 'url' => MarcaFicha::url("/documentos/{$slug}/cotacao/{$preco['cotacao']}")]);
        }

        return $this->respostaPreco($preco, $conta);
    }

    /** e-Protocolo: o título em PDF sobe pela API de anexos da OficialData e volta o código que a cotação usa. Não cobra. */
    public function tituloEProtocolo(Request $request): JsonResponse
    {
        $this->exigirCompra();
        $request->validate(['arquivo' => 'required|file|mimes:pdf|max:'.(\App\Support\Onr\AnexosOnr::LIMITE_ARQUIVO_MB * 1024)],
            ['arquivo.required' => 'Escolha o título em PDF.', 'arquivo.mimes' => 'O título precisa ser um PDF.',
                'arquivo.max' => 'O PDF pode ter até '.\App\Support\Onr\AnexosOnr::LIMITE_ARQUIVO_MB.' MB.']);
        try {
            $titulo = app(\App\Services\Ficha\Motor\MotorApi::class)->anexo($request->file('arquivo'));
        } catch (RuntimeException $e) {
            return response()->json(['erro' => $e->getMessage()], 422);
        }

        return response()->json(['titulo' => $titulo, 'nome' => $request->file('arquivo')->getClientOriginalName()]);
    }

    /** "Já tenho a matrícula": o PDF sobe pela API de anexos da OficialData e volta o código. Não cobra. */
    public function arquivoLeitura(Request $request): JsonResponse
    {
        $this->exigirCompra();
        $request->validate(['arquivo' => 'required|file|mimes:pdf|max:'.(\App\Support\Onr\AnexosOnr::LIMITE_ARQUIVO_MB * 1024)],
            ['arquivo.required' => 'Escolha a matrícula em PDF.', 'arquivo.mimes' => 'A matrícula precisa ser um PDF.',
                'arquivo.max' => 'O PDF pode ter até '.\App\Support\Onr\AnexosOnr::LIMITE_ARQUIVO_MB.' MB.']);
        try {
            $anexo = app(\App\Services\Ficha\Motor\MotorApi::class)->anexo($request->file('arquivo'));
        } catch (RuntimeException $e) {
            return response()->json(['erro' => $e->getMessage()], 422);
        }

        return response()->json(['anexo' => $anexo, 'nome' => $request->file('arquivo')->getClientOriginalName()]);
    }

    /** A cotação da certidão por tipo: o preço, quando o robô terminou; senão `cotando`. Não cobra. */
    public function cotacaoDocumento(string $documento, string $id): JsonResponse
    {
        $this->exigirCompra();
        $produto = DocumentosFicha::PREFIXO.$documento;
        abort_unless(in_array(DocumentosFicha::doProduto($produto)['campos'] ?? null, ['certidao', 'qualificada', 'monitor', 'eprotocolo'], true), 404);
        $conta = $this->conta();
        try {
            $preco = $this->pedidos->cotacao($produto, (int) $id, $conta);
        } catch (RuntimeException $e) {
            return response()->json(['erro' => $e->getMessage()], 422);
        }

        if ($preco['cotando'] ?? false) {
            return response()->json(['cotando' => true]);
        }
        $resposta = $this->respostaPreco($preco, $conta);

        return $resposta->setData($resposta->getData(true) + ['cotacao' => (int) $id]);
    }

    /** @param  array<string, mixed>  $preco */
    private function respostaPreco(array $preco, ?\App\Models\User $conta): JsonResponse
    {
        $pix = (float) ($preco['pix'] ?? $preco['total']);
        $minimo = (float) \App\Services\PricingCatalogService::MINIMO_PRIMEIRA_CONSULTA;

        return response()->json(['nosso' => $this->brl($preco['nosso']), 'cartorio' => $this->brl($preco['emolumento']), 'total' => $this->brl($preco['total']),
            // Pix abaixo do mínimo do Asaas sai no mínimo; a diferença fica no saldo da conta.
            'pix' => $pix > 0 ? $this->brl(max($pix, $minimo)) : null,
            'minimo' => $pix > 0 && $pix < $minimo,
            // Logado: o que o crédito do plano e o saldo pagam.
            'da_conta' => $conta !== null && $preco['total'] - $pix > 0.004 ? $this->brl($preco['total'] - $pix) : null]);
    }

    public function pagar(Request $request, string $produto): JsonResponse
    {
        $this->exigirCompra();
        $this->produto($produto);
        if ($this->faltaLogin($produto)) {
            return response()->json(['erro' => self::SEM_CONTA], 403);
        }
        $conta = $this->conta();
        $dados = $this->validar($request, true, $produto, $conta === null);

        try {
            $pedido = $this->pedidos->criar($dados, $request->ip(), $request->userAgent(), $produto, $conta, OrigemFicha::doFormulario($request->input('origem_utm')));
        } catch (RuntimeException $e) {
            return response()->json(['erro' => $e->getMessage()], 422);
        }

        return response()->json(['url' => ($conta ? $pedido->naArea() : MarcaFicha::url('/pedidos/'.$pedido->token))]);
    }

    public function reconsultar(Request $request, string $codigo): JsonResponse
    {
        $this->exigirCompra();
        $original = $this->daConta($codigo);
        abort_unless($original->produto === 'documento-processos' && $original->status === FichaPedido::PRONTO && $original->devolvido > 0, 404);
        if ($novo = $original->reconsulta()) {
            return response()->json(['url' => $novo->naArea()]);
        }
        $this->produto($original->produto);
        $dados = ['pessoa' => $original->dados['pessoa'] ?? []];
        $conta = $this->conta();
        $confirmacao = $request->validate(['confirmacao' => ['sometimes', 'string', 'size:64']])['confirmacao'] ?? null;
        try {
            if ($confirmacao === null) {
                $preco = $this->pedidos->cotar($dados, $original->produto, $conta, $original);
                $resposta = $this->respostaPreco($preco, $conta)->getData(true);

                return response()->json($resposta + ['confirmacao' => PedidoFichaService::confirmacao($original, $preco)]);
            }
            $request->validate(['aceite_termos' => 'accepted']);
            $novo = $this->pedidos->criar($dados, $request->ip(), $request->userAgent(), $original->produto, $conta,
                original: $original, confirmacao: $confirmacao);

            return response()->json(['url' => $novo->naArea()]);
        } catch (RuntimeException $e) {
            return response()->json(['erro' => $e->getMessage()], 422);
        }
    }

    public function pedido(string $token): Response
    {
        // Pedido que só abre com a conta: quem não entrou vai entrar e volta nele; outra conta não vê.
        $pedido = $this->buscar($token);
        if (DocumentosFicha::exigeLogin((string) $pedido->produto) && $this->conta() === null) {
            return $this->irEntrar('/app/pedido/'.$pedido->codigo());
        }
        $pedido = $this->achar($token);
        // Quem é da conta do pedido tem um endereço só, curto, do Pix ao resultado.
        $conta = $this->conta();
        if ($conta !== null && $pedido->user_id === $conta->accountOwner()->id) {
            // O aviso de erro ao aprovar o orçamento atravessa o desvio.
            session()->reflash();

            return $this->semCache(redirect()->to($pedido->naArea()));
        }

        return $this->telaDoPedido($pedido, $conta, false);
    }

    /** O pedido na área: o mesmo endereço enquanto paga, enquanto roda e depois de pronto. De outra conta, 404. */
    public function pedidoDaConta(string $codigo): Response
    {
        $conta = $this->conta();
        if ($conta === null) {
            // De volta a este pedido depois de entrar: é o endereço do aviso por e-mail.
            return $this->irEntrar('/app/pedido/'.$codigo);
        }
        $pedido = FichaPedido::with(['pagamento', 'relatorio', 'autor'])->where('user_id', $conta->accountOwner()->id)->doCodigo($codigo)->firstOrFail();

        return $this->telaDoPedido($pedido, $conta, true);
    }

    public function cliente(Request $request, string $codigo): Response
    {
        $autor = $this->conta();
        abort_unless($autor, 401);
        $pedido = FichaPedido::where('user_id', $autor->accountOwner()->id)->doCodigo($codigo)->firstOrFail();
        abort_unless(MatriculaCliente::disponivel($pedido), 404);
        $desligar = $request->isMethod('delete');
        $entrada = $desligar ? [] : $request->validate([
            'nome' => ['required', 'string', 'max:80'],
            'whatsapp' => ['required', 'string', new \App\Rules\TelefoneBr],
        ]);
        $pedido->alterarDados(function (array $dados) use ($autor, $entrada, $desligar) {
            if ($desligar) {
                unset($dados['cliente']);
            } else {
                $numero = preg_replace('/\D/', '', $entrada['whatsapp']);
                $dados['cliente'] = [
                    'token' => $dados['cliente']['token'] ?? Str::random(40),
                    'nome' => trim($entrada['nome']),
                    'whatsapp' => strlen($numero) > 11 ? substr($numero, 2) : $numero,
                    'criado_em' => $dados['cliente']['criado_em'] ?? now()->toIso8601String(),
                    'autor_user_id' => $dados['cliente']['autor_user_id'] ?? $autor->id,
                ];
            }

            return $dados;
        });

        return $this->semCache(response()->json(['url' => MatriculaCliente::url($pedido)]));
    }

    public function verCliente(string $token): Response
    {
        $pedido = FichaPedido::where('dados->cliente->token', $token)->firstOrFail();
        abort_unless(MatriculaCliente::disponivel($pedido), 404);

        return $this->semCache(response()->view('ficha.cliente', MatriculaCliente::pagina($pedido))->header('X-Robots-Tag', 'noindex, nofollow'));
    }

    private function telaDoPedido(FichaPedido $pedido, ?\App\Models\User $conta, bool $daConta): Response
    {
        $c = app(AreaFicha::class)->cartao($pedido, $daConta ? $conta : null);
        if ($daConta && $c['modo'] === 'documento' && $c['estado'] === 'pronto') {
            $c['pedirDeNovo'] .= (str_contains($c['pedirDeNovo'], '?') ? '&' : '?').'repetir='.$pedido->codigo();
        }
        $tela = app(PedidoTela::class)->de($pedido, $c + ['daConta' => $daConta]);
        // O visor de páginas (16/12/2026) e "Gerar com a minha marca", que é da conta (cobra dela e usa a marca dela).
        $paginas = $c['estado'] === 'pronto' && ($c['pdf'] ?? null) ? PaginasPdf::de($pedido) : [];
        $marca = $daConta && $conta !== null ? app(PdfComMarca::class)->estado($pedido, $conta) : null;
        $identificacoes = ($tela['nome'] ?? null) !== 'resultado-matricula' && $daConta && $c['estado'] === 'pronto'
            ? \App\Support\Ficha\FichaDaPessoa::identificacoes($pedido) : [];
        if ($tela !== null) {
            $tela['dados']['marcaPdf'] = $marca !== null && $marca['pode'] ? ['gratis' => $marca['gratis'], 'preco' => $marca['preco'], 'pronto' => $marca['pronto']] : false;
            if ($daConta && $conta && $tela['nome'] === 'resultado-matricula' && MatriculaCliente::disponivel($pedido)) {
                $cliente = $pedido->dados['cliente'] ?? [];
                $tela['compartilhar'] = [
                    'acao' => $pedido->naArea().'/cliente',
                    'url' => MatriculaCliente::url($pedido),
                    'nome' => $cliente['nome'] ?? app(MarcaImobiliaria::class)->da($conta)['nome'] ?? $conta->name,
                    'whatsapp' => $cliente['whatsapp'] ?? $conta->telefone,
                ];
            }
            $tela['dados']['comVisor'] = $paginas !== [];
        }

        return $this->semCache(response()->view('ficha.pedido', [
            'titulo' => ($c['titulo'] ?: 'Pedido '.$pedido->id).' | '.MarcaFicha::NOME, 'descricao' => 'Acompanhe o seu pedido.', 'canonical' => MarcaFicha::url('/'), 'privado' => true,
            'c' => $c,
            'tela' => $tela,
            'identificacoes' => $identificacoes,
            'paginas' => $paginas,
            'marcaPdf' => $marca !== null && $marca['pode'] ? $marca : null,
            'logado' => $conta !== null,
            'daConta' => $daConta,
        ]));
    }

    /**
     * O andamento para a tela aberta. `status` diferente do que a página tem = ela recarrega no mesmo endereço. Quando o
     * resultado chega com a tela de processamento aberta, `tela` traz o fim dela (`final`), e ela mostra a chegada antes
     * de trocar.
     */
    public function andamento(string $token, PedidoFichaService $servico): JsonResponse
    {
        $pedido = $this->achar($token);
        $vivo = $servico->andamento($pedido);
        $pedido = $this->achar($token);
        $c = app(AreaFicha::class)->cartao($pedido);
        $tela = app(PedidoTela::class);
        $chegou = $c['estado'] === 'pronto';

        return $this->semCache(response()->json([
            'status' => self::statusDaTela($c),
            'final' => $chegou,
            // Sem andamento novo a tela fica com o que já tem.
            'tela' => $chegou ? $tela->chegada($pedido, $c) : ($vivo !== null ? ($tela->de($pedido, $c, $vivo)['dados'] ?? null) : null),
        ]));
    }

    /** O que a página compara: o estado do pedido e se a leitura inclusa ainda está em andamento. */
    public static function statusDaTela(array $c): string
    {
        return $c['estado'].(data_get($c, 'leitura.estado') === 'lendo' ? ':lendo' : '');
    }

    /** Marca ou desmarca um item do "antes de assinar". Fica no pedido, para toda a equipe ver. */
    public function feito(Request $request, string $token): JsonResponse
    {
        $dados = $request->validate(['item' => 'required|integer|min:0|max:99', 'feito' => 'required|boolean']);
        $pedido = $this->achar($token);
        abort_unless($pedido->status === FichaPedido::PRONTO, 404);

        $feitos = array_values(array_diff(array_map('intval', (array) data_get($pedido->dados, 'feitos', [])), [(int) $dados['item']]));
        if ($dados['feito']) {
            $feitos[] = (int) $dados['item'];
            sort($feitos);
        }
        $pedido->alterarDados(fn (array $atual) => array_replace($atual, ['feitos' => $feitos]));

        return $this->semCache(response()->json(['feitos' => $feitos]));
    }

    public function situacao(string $token): Response
    {
        return $this->semCache(response()->json(['status' => $this->achar($token)->status]));
    }

    public function documento(string $token): Response
    {
        $pedido = $this->achar($token);
        $caminho = (string) $pedido->pdf();
        abort_unless($pedido->status === FichaPedido::PRONTO && $caminho !== '' && Storage::disk('local')->exists($caminho), 404);

        return $this->semCache(Storage::disk('local')->response($caminho, $pedido->nomeArquivo(), ['Content-Type' => 'application/pdf'],
            // `?ver=1`: o PDF aberto dentro da página do pedido.
            request()->boolean('ver') ? 'inline' : 'attachment'));
    }

    /** Uma página do PDF do pedido, em imagem, para o visor da tela (16/12/2026). Quem tem o link do pedido tem o PDF. */
    public function pagina(string $token, int $n): Response
    {
        $pedido = $this->achar($token);
        abort_unless($pedido->status === FichaPedido::PRONTO, 404);
        $png = PaginasPdf::imagem($pedido, $n) ?? abort(404);
        $resposta = Storage::disk('local')->response($png, 'pagina-'.$n.'.png', ['Content-Type' => 'image/png']);
        $resposta->headers->set('Cache-Control', 'private, max-age=86400');
        $resposta->headers->set('Referrer-Policy', 'no-referrer');

        return $resposta;
    }

    /** "Gerar com a minha marca": gera (ou devolve) o PDF com a marca da imobiliária e cobra quando é o caso. */
    public function gerarMarca(string $codigo, PdfComMarca $marcas): JsonResponse
    {
        $pedido = $this->daConta($codigo);
        try {
            $marcas->gerar($pedido);
        } catch (RuntimeException $e) {
            return $this->semCache(response()->json(match ($e->getMessage()) {
                PdfComMarca::SALDO => ['erro' => 'O saldo da conta não cobre os '.AreaFicha::brl(PdfComMarca::preco()).'. Adicione saldo ou assine um plano, em que o PDF com a sua marca sai grátis.',
                    'acao' => ['rotulo' => 'Adicionar saldo', 'url' => MarcaFicha::url('/app/plano')]],
                PdfComMarca::SEM_MARCA => ['erro' => 'Salve a sua marca antes de gerar.', 'acao' => null],
                default => ['erro' => 'Não conseguimos gerar agora. Nada foi cobrado. Tente de novo em alguns minutos.', 'acao' => null],
            }, 422));
        }

        return $this->semCache(response()->json(['url' => $pedido->naArea().'/marca.pdf']));
    }

    /** O PDF com a marca da imobiliária, aberto (ou baixado com `?baixar=1`). */
    public function marcaPdf(string $codigo, PdfComMarca $marcas): Response
    {
        $pedido = $this->daConta($codigo);
        $caminho = $marcas->pronto($pedido) ?? abort(404);
        $nome = preg_replace('/\.pdf$/i', '', $pedido->nomeArquivo()).'-com-a-sua-marca.pdf';

        return $this->semCache(Storage::disk('local')->response($caminho, $nome, ['Content-Type' => 'application/pdf'], request()->boolean('baixar') ? 'attachment' : 'inline'));
    }

    private function dadosAnteriores(Request $request, string $produto): array
    {
        $codigo = $request->input('repetir');
        abort_unless(is_string($codigo) && strlen($codigo) === FichaPedido::CODIGO && ctype_alnum($codigo), 404);
        $pedido = $this->daConta($codigo);
        abort_unless($pedido->produto === $produto && $pedido->status === FichaPedido::PRONTO, 404);

        return $pedido->dados ?? [];
    }

    private function daConta(string $codigo): FichaPedido
    {
        $conta = $this->conta() ?? abort(404);

        return FichaPedido::where('user_id', $conta->accountOwner()->id)->doCodigo($codigo)->firstOrFail();
    }

    /** @return array<string, mixed> o produto ou documento, se ele se vende pela Ficha; senão 404 */
    private function produto(string $slug): array
    {
        abort_unless(PedidoFichaService::modoDe($slug) !== null, 404);
        $produto = ProdutosFicha::buscar($slug);
        // Relatório com portão fechado (Posso alugar?): nem formulário, nem cotação, nem Pix.
        abort_if($produto !== null && ! $produto['disponivel'], 404);

        $doc = $produto === null ? DocumentosFicha::doProduto($slug) : null;
        // Consulta de pessoa sem preço nas opções: não cota nem gera Pix.
        abort_if($doc !== null && ! DocumentosFicha::vende($doc), 404);

        return $produto ?? $doc ?? abort(404);
    }

    /**
     * Kit: como no R2, a data de nascimento do vendedor pessoa física vem no pedido (o motor para e
     * pergunta quando a Receita não a confirma, e quem pediu sem login não tem onde responder).
     *
     * @return array<string, mixed>
     */
    private function nascimentoDosVendedores(Request $request, array $nascimento): array
    {
        $regras = [];
        foreach (array_keys((array) $request->input('vendedores', [])) as $i) {
            $documento = $request->input("vendedores.{$i}.documento");
            if (is_string($documento) && Documento::ehCpf($documento)) {
                $regras["vendedores.{$i}.nascimento"] = ['required', ...$nascimento];
            }
        }

        return $regras;
    }

    private function anuncia(string $produto): bool
    {
        return PedidoFichaService::modoDe($produto) === 'anunciar';
    }

    /** Quem entrou pela área da Ficha; conta da OficialData logada no mesmo navegador não conta. */
    /**
     * A pessoa escolhida na página dela (`da_pessoa[pessoa|vendedor]`): o servidor põe o nome e o documento guardados;
     * o nascimento só se o formulário não trouxe. Pessoa de outra conta, ou sem login, é recusada.
     */
    private function aplicarPessoa(Request $request): void
    {
        foreach (array_intersect_key((array) $request->input('da_pessoa', []), ['pessoa' => 1, 'vendedor' => 1]) as $campo => $id) {
            $p = \App\Support\Ficha\FichaDaPessoa::daConta($this->conta(), $id);
            if ($p === null || blank($p->nome)) {
                throw \Illuminate\Validation\ValidationException::withMessages(['da_pessoa' => 'Essa pessoa não está na sua conta. Preencha os dados de novo.']);
            }
            $dados = array_merge((array) $request->input($campo, []), ['nome' => $p->nome, 'documento' => $p->documento]);
            if (blank($dados['nascimento'] ?? null) && $p->nascimento !== null) {
                $dados['nascimento'] = $p->nascimento->format('Y-m-d');
            }
            $request->merge([$campo => $dados]);
        }
    }

    private function conta(): ?\App\Models\User
    {
        $user = \Illuminate\Support\Facades\Auth::user();

        return app(\App\Services\Ficha\LoginFicha::class)->podeEntrar($user) ? $user : null;
    }

    private function exigirCompra(): void
    {
        abort_unless((bool) config('app.ficha_compra'), 404);
    }

    private function buscar(string $token): FichaPedido
    {
        return FichaPedido::with(['pagamento', 'relatorio'])->where('token', $token)->firstOrFail();
    }

    /** Quem tem o link vê o pedido, menos o de dado pessoal de bureau, que só abre para a conta dele. */
    private function achar(string $token): FichaPedido
    {
        $pedido = $this->buscar($token);
        abort_if(DocumentosFicha::exigeLogin((string) $pedido->produto) && $pedido->user_id !== $this->conta()?->accountOwner()->id, 404);

        return $pedido;
    }

    private function faltaLogin(string $produto): bool
    {
        return DocumentosFicha::exigeLogin($produto) && $this->conta()?->email_verified_at === null;
    }

    /** A tela que falta para pedir o que exige conta: entrar, ou confirmar o e-mail. Nulo quando não falta nada. */
    private function semConta(string $produto, string $destino): ?Response
    {
        if (! $this->faltaLogin($produto)) {
            return null;
        }

        return $this->conta() === null ? $this->irEntrar($destino)
            : redirect()->to(MarcaFicha::url('/app/senha'))->with('status', 'Confirme o seu e-mail para pedir esta consulta. Enviamos o link por aqui.');
    }

    /** Vai à tela de entrar e volta a `$destino` (caminho nosso, nunca o que veio na URL) depois do login. */
    private function irEntrar(string $destino): Response
    {
        session()->put(AreaFichaController::DESTINO, $destino);

        return $this->semCache(redirect()->to(MarcaFicha::url('/entrar'))->with('status', self::SEM_CONTA));
    }

    /** O token é a chave do pedido: não fica em cache nem segue no Referer dos links do rodapé. */
    private function semCache(Response $resposta): Response
    {
        $resposta->headers->set('Cache-Control', 'no-store, private');
        $resposta->headers->set('Referrer-Policy', 'no-referrer');

        return $resposta;
    }

    private function brl(float $valor): string
    {
        return 'R$ '.number_format($valor, 2, ',', '.');
    }

    /** @return array<string, mixed> */
    private function validar(Request $request, bool $pagar, string $produto, bool $visitante = true): array
    {
        $this->aplicarPessoa($request);
        if ($request->has('repetir')) {
            $pessoa = $this->dadosAnteriores($request, $produto)['pessoa'] ?? [];
            abort_unless(filled($pessoa['documento'] ?? null), 404);
            $request->merge(['pessoa' => array_replace((array) $request->input('pessoa'), [
                'nome' => $pessoa['nome'], 'documento' => $pessoa['documento'],
            ])]);
        }
        $hoje = now('America/Sao_Paulo')->toDateString();
        $nascimento = ['date_format:Y-m-d', "before:{$hoje}", 'after_or_equal:1900-01-01'];
        $comprador = $pagar && $visitante ? [
            'comprador.nome' => 'required|string|min:3|max:120|regex:/\pL/u',
            'comprador.email' => 'required|email:rfc|max:190',
            'comprador.documento' => ['bail', 'required', 'string', 'max:20', new DocumentoValido],
            'comprador.telefone' => ['nullable', 'string', 'max:20', new TelefoneBr],
        ] : [];
        $comum = $comprador + ($pagar ? ['aceite_termos' => 'accepted'] : []);
        $mensagens = ['required' => 'Preencha todos os campos obrigatórios.', 'comprador.email.email' => 'Confira o seu e-mail.',
            'aceite_termos.accepted' => 'Aceite os termos de uso para continuar.'];
        if (($doc = DocumentosFicha::doProduto($produto)) !== null && $doc['campos'] === 'certidao') {
            return $request->validate([
                'certidao.chave' => ['nullable', 'string', 'max:60'],
                'certidao.uf' => ['required', Rule::in(ComposicaoEssencial::UFS)],
                'certidao.municipio' => 'required|string|max:100',
                'certidao.cartorio' => 'required|integer|min:1',
                'certidao.pedido_por' => 'required|string|max:4',
                'certidao.campos' => 'nullable|array',
                'certidao.campos.*' => 'nullable|string|max:300',
                'certidao.campos.documento' => ['bail', 'nullable', 'string', new DocumentoValido],
                'certidao.campos.conjuge1_cpf' => ['bail', 'nullable', 'string', new CpfValido],
                'certidao.campos.conjuge2_cpf' => ['bail', 'nullable', 'string', new CpfValido],
                'certidao.campos.nome' => 'nullable|string|regex:/\pL/u',
                'certidao.campos.conjuge1_nome' => 'nullable|string|regex:/\pL/u',
                'certidao.campos.conjuge2_nome' => 'nullable|string|regex:/\pL/u',
                'certidao.campos.condominio' => 'nullable|string|regex:/\pL/u',
                'certidao.campos.matricula' => 'nullable|string|max:20|regex:/[1-9]/',
                'certidao.campos.safra' => ['nullable', 'string', 'regex:/^\d{4}\/\d{4}$/D'],
                'certidao.campos.data' => "nullable|date_format:Y-m-d|before_or_equal:{$hoje}",
                'certidao.campos.data_casamento' => "nullable|date_format:Y-m-d|before_or_equal:{$hoje}",
                'certidao.finalidade' => ['nullable', Rule::in(['1', '2', '3', '4', '5'])],
                // A cotação que o cliente viu: o pedido usa o preço dela.
                'cotacao' => [$pagar ? 'required' : 'nullable', 'integer', 'min:1'],
                'solicitante.documento' => ['bail', 'nullable', 'string', 'max:20', new DocumentoValido],
                'solicitante.nome' => 'nullable|string|max:200|regex:/\pL/u',
            ] + $comum, $mensagens + ['certidao.uf.in' => 'Escolha o estado do cartório.', 'cotacao.required' => 'Veja o valor exato antes de pedir.'] + self::MENSAGENS_CAMPOS);
        }
        if ($doc !== null && $doc['campos'] === 'eprotocolo') {
            return $request->validate([
                'eprotocolo.uf' => ['required', Rule::in(\App\Services\Consultas\Cartorio\EProtocolo::UFS)],
                'eprotocolo.municipio' => 'required|string|max:120',
                'eprotocolo.cartorio' => 'required|integer|min:1',
                'eprotocolo.servico' => ['required', Rule::in(array_keys(\App\Services\Consultas\Cartorio\EProtocolo::SERVICOS))],
                'eprotocolo.tipo_documento' => ['required', Rule::in(array_keys(\App\Services\Consultas\Cartorio\EProtocolo::TIPOS_DOC))],
                'eprotocolo.data_titulo' => "required|date_format:Y-m-d|before_or_equal:{$hoje}",
                'eprotocolo.livro' => 'nullable|string|max:20',
                'eprotocolo.folhas' => 'nullable|string|max:20',
                'eprotocolo.titulo' => 'required|uuid',
                'eprotocolo.outorgantes' => 'nullable|array|max:20',
                'eprotocolo.outorgantes.*.nome' => 'nullable|string|max:150|regex:/\pL/u',
                'eprotocolo.outorgantes.*.documento' => ['bail', 'nullable', 'string', 'max:20', new DocumentoValido],
                'eprotocolo.outorgados' => 'nullable|array|max:20',
                'eprotocolo.outorgados.*.nome' => 'nullable|string|max:150|regex:/\pL/u',
                'eprotocolo.outorgados.*.documento' => ['bail', 'nullable', 'string', 'max:20', new DocumentoValido],
                'eprotocolo.tabeliao' => 'nullable|array',
                'eprotocolo.tabeliao.*' => 'nullable|string|max:100',
                'eprotocolo.tabeliao.data_lavratura' => "nullable|date_format:Y-m-d|before_or_equal:{$hoje}",
                'cotacao' => [$pagar ? 'required' : 'nullable', 'integer', 'min:1'],
                'solicitante.documento' => ['bail', 'nullable', 'string', 'max:20', new DocumentoValido],
                'solicitante.nome' => 'nullable|string|max:200|regex:/\pL/u',
            ] + $comum, $mensagens + ['eprotocolo.uf.in' => 'O protocolo eletrônico atende só os estados da lista.',
                'eprotocolo.titulo.required' => 'Envie o título em PDF.', 'cotacao.required' => 'Veja o valor exato antes de pedir.'] + self::MENSAGENS_CAMPOS);
        }
        if ($doc !== null && $doc['campos'] === 'monitor') {
            return $request->validate([
                'monitor.uf' => ['required', Rule::in(\App\Services\Consultas\Cartorio\MonitorRegistral::UFS)],
                'monitor.municipio' => 'required|string|max:100',
                'monitor.cartorio' => 'required|integer|min:1',
                'monitor.matricula' => 'required|string|max:20|regex:/[1-9]/',
                // O vigia de onde o monitor foi pedido (o código do pedido dele).
                'vigia' => 'nullable|string|max:64',
                // A cotação que o cliente viu: o pedido usa o preço dela.
                'cotacao' => [$pagar ? 'required' : 'nullable', 'integer', 'min:1'],
                'solicitante.documento' => ['bail', 'nullable', 'string', 'max:20', new DocumentoValido],
                'solicitante.nome' => 'nullable|string|max:200|regex:/\pL/u',
            ] + $comum, $mensagens + ['monitor.uf.in' => 'O monitor atende só os estados da lista.', 'cotacao.required' => 'Veja o valor exato antes de pedir.'] + self::MENSAGENS_CAMPOS);
        }
        if ($doc !== null && $doc['campos'] === 'consulta-pessoa') {
            $min = (int) config('advocacia.sensivel.finalidade_min', 10);

            $porNome = $doc['slug'] === DocumentosPessoaApi::NOME;

            return $request->validate((DocumentosFicha::exigeLogin($produto) ? ['pessoa.finalidade' => "required|string|min:{$min}|max:500"] : []) + ($porNome ? [
                // Só o nome entra, e com sobrenome: um nome só traria gente demais.
                'pessoa.nome' => ['bail', 'required', 'string', 'min:3', 'max:200', function (string $a, mixed $v, \Closure $falhar) {
                    if (\App\Support\Telegram\ComandoSkynet::Nome->normalizar((string) $v) === null) {
                        $falhar('Escreva o nome completo, com sobrenome e só letras.');
                    }
                }],
            ] : []) + [
                'pessoa.documento' => $porNome ? 'prohibited' : ['bail', 'required', 'string', 'max:20', new DocumentoValido, function (string $a, mixed $v, \Closure $falhar) use ($doc) {
                    if (DocumentosPessoaApi::exigeLiberacao($doc['slug']) && strlen(\App\Support\Documento::normalizar((string) $v)) !== 11) {
                        $falhar('Esta consulta é só para CPF.');
                    }
                }],
                'pessoa.nome' => 'required|string|min:3|max:200|regex:/\pL/u',
                'pessoa.nascimento' => ['nullable', ...$nascimento],
                // A Ficha não exige uma UF nas consultas nacionais.
                'uf' => DocumentosPessoaApi::semEstado($doc['slug']) ? ['nullable'] : ['required', Rule::in(DocumentosFicha::ufsPessoa($doc['slug']))],
            ] + $comum, $mensagens + ['uf.required' => 'Escolha o estado.', 'uf.in' => 'Esta consulta não atende esse estado.',
                'pessoa.finalidade.required' => 'Escreva o motivo da consulta.', 'pessoa.finalidade.min' => "Conte em pelo menos {$min} letras o motivo da consulta.",
                'pessoa.nascimento.date_format' => 'Confira a data de nascimento.', 'pessoa.nascimento.before' => 'Confira a data de nascimento.'] + self::MENSAGENS_CAMPOS);
        }
        if ($doc !== null && $doc['campos'] === 'leitura') {
            return $request->validate([
                'leitura.anexo' => 'required|uuid',
                'leitura.nome' => 'nullable|string|max:150',
            ] + $comum, $mensagens + ['leitura.anexo.required' => 'Envie a matrícula em PDF.', 'leitura.anexo.uuid' => 'Envie a matrícula em PDF de novo.'] + self::MENSAGENS_CAMPOS);
        }
        if ($doc !== null && $doc['campos'] === 'iptu') {
            return $request->validate([
                'iptu.prefeitura' => ['required', Rule::in(array_column($this->motor->opcoes()['cidades_iptu'], 'valor'))],
                'iptu.inscricao' => 'required|string|max:40',
                'proprietario.documento' => ['bail', 'required', 'string', 'max:20', new DocumentoValido],
                'proprietario.nome' => 'nullable|string|max:200|regex:/\pL/u',
            ] + $comum, $mensagens + ['iptu.prefeitura.in' => 'Escolha a cidade do imóvel na lista.'] + self::MENSAGENS_CAMPOS);
        }
        if ($doc !== null && $doc['campos'] === 'qualificada') {
            $min = (int) config('advocacia.sensivel.finalidade_min', 10);

            return $request->validate([
                'pessoa.documento' => ['bail', 'required', 'string', 'max:20', new DocumentoValido],
                'pessoa.nome' => 'required|string|min:3|max:200|regex:/\pL/u',
                'pessoa.finalidade' => "required|string|min:{$min}|max:500",
                'uf' => ['required', Rule::in(ComposicaoEssencial::UFS)],
                'qualificada.municipio' => 'required|string|max:100',
                'qualificada.cartorios' => 'required|array|min:1|max:30',
                'qualificada.cartorios.*' => 'integer|min:1',
                // A cotação que o cliente viu: o pedido usa o preço dela.
                'cotacao' => [$pagar ? 'required' : 'nullable', 'integer', 'min:1'],
            ] + $comum, $mensagens + ['uf.required' => 'Escolha o estado.', 'qualificada.cartorios.required' => 'Escolha ao menos um cartório.',
                'qualificada.cartorios.max' => 'Escolha até 30 cartórios.', 'pessoa.finalidade.min' => "Conte em pelo menos {$min} letras para que é a pesquisa.",
                'cotacao.required' => 'Veja o valor exato antes de pedir.'] + self::MENSAGENS_CAMPOS);
        }
        if ($doc !== null) {
            $min = (int) config('advocacia.sensivel.finalidade_min', 10);

            return $request->validate(($doc['campos'] === 'nacional' ? [
                'pessoa.documento' => ['bail', 'required', 'string', 'max:20', new DocumentoValido],
                'pessoa.nome' => 'required|string|min:3|max:200|regex:/\pL/u',
                'pessoa.finalidade' => "required|string|min:{$min}|max:500",
                'ufs' => 'required|array|min:1|max:27',
                'ufs.*' => [Rule::in(ComposicaoEssencial::UFS)],
            ] : ($doc['campos'] === 'pessoa' ? [
                'pessoa.documento' => ['bail', 'required', 'string', 'max:20', new DocumentoValido],
                'pessoa.nome' => 'required|string|min:3|max:200|regex:/\pL/u',
                'pessoa.finalidade' => "required|string|min:{$min}|max:500",
                'uf' => ['required', Rule::in(ComposicaoEssencial::UFS)],
            ] : [
                'imovel.matricula' => 'required|string|max:30|regex:/[1-9]/',
                'imovel.cartorio' => 'required|string|regex:/^\d{1,3}$/D|not_regex:/^0+$/D',
                'imovel.municipio' => 'required|string|max:100',
                'imovel.uf' => ['required', Rule::in(ComposicaoEssencial::UFS)],
                'solicitante.documento' => ['bail', 'nullable', 'string', 'max:20', new DocumentoValido],
                'solicitante.nome' => 'nullable|string|max:200|regex:/\pL/u',
            ])) + $comum, $mensagens + [
                'uf.required' => 'Escolha o estado.',
                'ufs.required' => 'Marque pelo menos um estado.',
                'ufs.*.in' => 'Marque estados da lista.',
                'imovel.uf.in' => 'Escolha o estado do imóvel.',
                'pessoa.finalidade.min' => "Conte em pelo menos {$min} letras para que você vai usar a pesquisa.",
            ] + self::MENSAGENS_CAMPOS);
        }
        if (PedidoFichaService::PRODUTOS[$produto] === 'locacao') {
            // Fiador opcional: com o CPF ou CNPJ dele, o resto do fiador passa a ser obrigatório.
            $comFiador = 'required_with:fiador.documento';
            // Aluguel escrito como no Brasil ("2.500,00") vira número; "2500.50" fica como veio.
            $aluguel = trim((string) $request->input('aluguel', ''));
            if (preg_match('/^\d{1,3}(\.\d{3})+(,\d{1,2})?$|^\d+,\d{1,2}$/', $aluguel)) {
                $request->merge(['aluguel' => str_replace(['.', ','], ['', '.'], $aluguel)]);
            }

            return $request->validate([
                'pessoa.documento' => ['bail', 'required', 'string', 'max:20', new DocumentoValido],
                'pessoa.nome' => 'required|string|min:3|max:200|regex:/\pL/u',
                'uf' => ['required', Rule::in(ComposicaoEssencial::UFS)],
                'aluguel' => 'required|numeric|min:100|max:1000000',
                // Qualquer campo do fiador preenchido exige o documento: sem ele, o pedido sairia sem o fiador.
                'fiador.documento' => ['bail', 'nullable', 'required_with:fiador.nome,fiador.nascimento,fiador.imovel.matricula,fiador.imovel.cartorio,fiador.imovel.municipio,fiador.imovel.uf', 'string', 'max:20', new DocumentoValido],
                'fiador.nome' => ['nullable', $comFiador, 'string', 'min:3', 'max:200', 'regex:/\pL/u'],
                'fiador.nascimento' => ['nullable', ...$nascimento],
                'fiador.imovel.matricula' => ['nullable', $comFiador, 'string', 'max:30', 'regex:/[1-9]/'],
                'fiador.imovel.cartorio' => ['nullable', $comFiador, 'string', 'regex:/^\d{1,3}$/D', 'not_regex:/^0+$/D'],
                'fiador.imovel.municipio' => "nullable|{$comFiador}|string|max:100",
                'fiador.imovel.uf' => ['nullable', $comFiador, Rule::in(ComposicaoEssencial::UFS)],
            ] + $comum + ($pagar ? ['aceite_interesse' => 'accepted'] : []), [
                'required' => 'Preencha todos os campos obrigatórios.',
                'required_with' => 'Com fiador, informe o nome dele e a matrícula do imóvel.',
                'fiador.documento.required_with' => 'Informe o CPF ou CNPJ do fiador, ou deixe os campos dele em branco.',
                'uf.in' => 'Escolha o estado do imóvel alugado.',
                'aluguel.numeric' => 'Informe o aluguel só com números.',
                'aluguel.min' => 'Informe o aluguel mensal em reais, por exemplo 2.500.',
                'aluguel.max' => 'Confira o aluguel: o valor passou de R$ 1.000.000.',
                'fiador.imovel.uf.in' => 'Escolha o estado do imóvel do fiador.',
                'comprador.email.email' => 'Confira o seu e-mail.',
                'aceite_termos.accepted' => 'Aceite os termos de uso para continuar.',
                'aceite_interesse.accepted' => 'Confirme que o inquilino autorizou a análise.',
            ] + self::MENSAGENS_CAMPOS);
        }
        if (PedidoFichaService::PRODUTOS[$produto] === 'escritura') {
            // Estado aceso = o mapa que o motor publica (`escritura_ufs`); o resto o motor recusa de novo.
            $acesas = array_keys(array_filter((array) $this->motor->opcoes()['escritura_ufs'], fn ($u) => (bool) ($u['acesa'] ?? false)));

            return $request->validate([
                'imovel.matricula' => 'required|string|max:30|regex:/[1-9]/',
                'imovel.cartorio' => 'required|string|regex:/^\d{1,3}$/D|not_regex:/^0+$/D',
                'imovel.municipio' => 'required|string|max:100',
                'imovel.uf' => ['required', Rule::in($acesas)],
                'iptu_prefeitura' => ['nullable', 'string', 'max:60', 'required_with:iptu_inscricao', Rule::in(array_column($this->motor->opcoes()['cidades_iptu'], 'valor'))],
                'iptu_inscricao' => 'nullable|string|max:40|required_with:iptu_prefeitura',
                'vendedores' => 'required|array|min:1|max:4',
                'vendedores.*.documento' => ['bail', 'required', 'string', 'max:20', new DocumentoValido],
                'vendedores.*.nome' => 'required|string|min:3|max:200|regex:/\pL/u',
                'vendedores.*.nascimento' => ['nullable', ...$nascimento],
                'vendedores.*.uf' => ['nullable', Rule::in(ComposicaoEssencial::UFS)],
            ] + $this->nascimentoDosVendedores($request, $nascimento) + $comum + ($pagar ? ['aceite_interesse' => 'accepted'] : []), [
                'vendedores.*.nascimento.required' => 'Informe a data de nascimento de cada vendedor.',
                'required' => 'Preencha todos os campos obrigatórios.',
                'imovel.uf.in' => 'Escolha um estado aceso no mapa.',
                'vendedores.max' => 'No máximo 4 vendedores por kit.',
                'vendedores.*.uf.in' => 'Escolha o estado onde o vendedor mora.',
                'required_with' => 'Para o IPTU, informe a cidade e a inscrição do carnê.',
                'comprador.email.email' => 'Confira o seu e-mail.',
                'aceite_termos.accepted' => 'Aceite os termos de uso para continuar.',
                'aceite_interesse.accepted' => 'Confirme o interesse na compra deste imóvel.',
            ] + self::MENSAGENS_CAMPOS);
        }
        if (PedidoFichaService::PRODUTOS[$produto] === 'vigia') {
            // Estado aceso = o mapa que o motor publica (`vigia_ufs`); a janela da data o motor confere de novo.
            $acesas = array_keys(array_filter((array) $this->motor->opcoes()['vigia_ufs'], fn ($u) => (bool) ($u['acesa'] ?? false)));

            return $request->validate([
                'imovel.matricula' => 'required|string|max:30|regex:/[1-9]/',
                'imovel.cartorio' => 'required|string|regex:/^\d{1,3}$/D|not_regex:/^0+$/D',
                'imovel.municipio' => 'required|string|max:100',
                'imovel.uf' => ['required', Rule::in($acesas)],
                'vendedores' => 'required|array|min:1|max:4',
                'vendedores.*.documento' => ['bail', 'required', 'string', 'max:20', new DocumentoValido],
                'vendedores.*.nome' => 'required|string|min:3|max:200|regex:/\pL/u',
                'escritura_em' => 'required|date_format:Y-m-d',
                'aviso.telefone' => ['nullable', 'string', 'max:20', new TelefoneBr],
            ] + $comum + ($pagar ? ['aceite_interesse' => 'accepted'] : []), [
                'required' => 'Preencha todos os campos obrigatórios.',
                'imovel.uf.in' => 'Escolha um estado aceso no mapa.',
                'vendedores.max' => 'No máximo 4 vendedores por vigia.',
                'escritura_em.required' => 'Informe a data da escritura.',
                'escritura_em.date_format' => 'Informe a data da escritura.',
                'comprador.email.email' => 'Confira o seu e-mail.',
                'aceite_termos.accepted' => 'Aceite os termos de uso para continuar.',
                'aceite_interesse.accepted' => 'Confirme o interesse na compra deste imóvel.',
            ] + self::MENSAGENS_CAMPOS);
        }
        if (PedidoFichaService::PRODUTOS[$produto] === 'bens') {
            $min = (int) config('advocacia.sensivel.finalidade_min', 10);

            return $request->validate([
                'pessoa.documento' => ['bail', 'required', 'string', 'max:20', new DocumentoValido],
                'pessoa.nome' => 'required|string|min:3|max:200|regex:/\pL/u',
                'pessoa.finalidade' => "required|string|min:{$min}|max:500",
                'ufs' => 'required|array|min:1|max:27',
                'ufs.*' => ['required', Rule::in(ComposicaoEssencial::UFS)],
            ] + $comum, [
                'required' => 'Preencha todos os campos obrigatórios.',
                'ufs.required' => 'Escolha pelo menos um estado.',
                'pessoa.finalidade.min' => "Conte em pelo menos {$min} letras para que você vai usar a busca.",
                'comprador.email.email' => 'Confira o seu e-mail.',
                'aceite_termos.accepted' => 'Aceite os termos de uso para continuar.',
            ] + self::MENSAGENS_CAMPOS);
        }

        return $request->validate([
            'imovel.matricula' => 'required|string|max:30|regex:/[1-9]/',
            'imovel.cartorio' => 'required|string|regex:/^\d{1,3}$/D|not_regex:/^0+$/D',
            'imovel.municipio' => 'required|string|max:100',
            'imovel.uf' => ['required', Rule::in(ComposicaoEssencial::UFS)],
            'iptu_prefeitura' => ['nullable', 'string', 'max:60', 'required_with:iptu_inscricao', Rule::in(array_column($this->motor->opcoes()['cidades_iptu'], 'valor'))],
            'iptu_inscricao' => 'nullable|string|max:40|required_with:iptu_prefeitura',
            'vendedor.documento' => ['bail', 'required', 'string', 'max:20', new DocumentoValido],
            'vendedor.nome' => 'required|string|min:3|max:200|regex:/\pL/u',
            // O R2 para e pede a data quando a Receita não a confirma, e o comprador sem login não tem
            // onde responder: para pessoa física ela vem no pedido.
            'vendedor.nascimento' => ['nullable', ...$nascimento,
                Rule::requiredIf(fn () => is_string($documento = $request->input('vendedor.documento')) && Documento::ehCpf($documento))],
        ] + $comum + ($pagar ? ['aceite_interesse' => 'accepted'] : []), [
            'required' => 'Preencha todos os campos obrigatórios.',
            'comprador.email.email' => 'Confira o seu e-mail.',
            'imovel.uf.in' => 'Escolha o estado do imóvel.',
            'vendedor.nascimento.required' => 'Informe a data de nascimento do '.($this->anuncia($produto) ? 'dono' : 'vendedor').'.',
            'required_with' => 'Para o IPTU, informe a cidade e a inscrição do carnê.',
            'aceite_termos.accepted' => 'Aceite os termos de uso para continuar.',
            'aceite_interesse.accepted' => $this->anuncia($produto)
                ? 'Confirme que você é o dono ou tem autorização para anunciar este imóvel.'
                : 'Confirme o interesse na compra deste imóvel.',
        ] + self::MENSAGENS_CAMPOS);
    }
}
