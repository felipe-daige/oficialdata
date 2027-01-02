<?php

namespace App\Http\Controllers\Dashboard;

use App\Actions\Investigacao\GuardarRaizComoCliente;
use App\Http\Controllers\Concerns\RespondeAjax;
use App\Http\Controllers\Controller;
use App\Models\BemEncontrado;
use App\Models\Cliente;
use App\Models\ConsultaResultado;
use App\Models\DossiePedido;
use App\Models\IdentidadeDeclarada;
use App\Models\Investigacao;
use App\Models\Participante;
use App\Models\User;
use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Arquivos\ArquivoUsuarioService;
use App\Services\Assistente\CpfParcial;
use App\Services\Consultas\CotaNaInvestigacao;
use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\FranquiaCota;
use App\Services\Consultas\ResultadoDetalhePresenter;
use App\Services\Investigacao\BuscarCpfPorNome;
use App\Services\Investigacao\DescobrirIdentidadePorCpf;
use App\Services\Investigacao\DispararBuscaNacionalWeb;
use App\Services\Investigacao\DossieDoNo;
use App\Services\Investigacao\DossiePedidoService;
use App\Services\Investigacao\FichaCadastralPublica;
use App\Services\Investigacao\FontesInvestigacaoCompleta;
use App\Services\Investigacao\GrafoService;
use App\Services\Investigacao\ResolverAlvoPorSemente;
use App\Services\PrivCpfDataService;
use App\Services\Rfb\NomeCanonico;
use App\Services\Rfb\ParticipacaoSocietaria;
use App\Support\Bem;
use App\Support\BuscaBens;
use App\Support\Cnpj;
use App\Support\Consultas\FontesInclusasResolver;
use App\Support\Cpf;
use App\Support\DataBr;
use App\Support\DataInformada;
use App\Support\Documento;
use App\Support\HoraBr;
use App\Support\Mapas\PreviaLocalizacao;
use App\Support\Uf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Canvas de investigação: a rede societária e patrimonial de um CPF/CNPJ, navegável.
 *
 * O produto que as telas de hoje não entregam é a RELAÇÃO. `/app/consultas` responde por fonte,
 * `/app/bens` responde por bem, e a ligação entre um CPF, as empresas dele e os imóveis dessas
 * empresas só existia na cabeça de quem copiava documento de uma tela para outra. Aqui ela é o
 * objeto na tela.
 *
 * ⚠️ **Esta tela não cobra.** Como em `BuscaBensController`, a execução vai para o caminho único
 * (`ConsultaController::executarFontes`), que tem cotação, saldo, safeguard LGPD, throttle e
 * estorno. Um segundo caminho de cobrança é onde divergência de preço e estorno duplicado nascem.
 *
 * ⚠️ **Nada expande sozinho.** O grafo desenha o que já foi consultado; ampliar é clique do
 * usuário, com preço à vista. Fan-out automático num alvo com 372 participações societárias
 * (medido no dump da RFB) viraria centenas de reais num clique.
 *
 * Gate: `App\Support\BuscaBens::liberada()` — mesma janela fechada do produto de bens, de que este
 * canvas é a outra cara. Gate próprio só quando as datas de abertura divergirem; repetir `is_admin`
 * em consumidor novo é o que garante que um deles envelheça.
 *
 * Spec: docs/produtos/investigacao/README.md
 */
class InvestigacaoController extends Controller
{
    use RespondeAjax;

    private const AUTH_LAYOUT_VIEW = 'autenticado.layouts.app';

    /** Teto de investigações salvas por usuário. Lista é ferramenta de trabalho, não arquivo morto. */
    private const MAX_POR_USUARIO = 100;

    /**
     * Quantos alvos a lista de abertura mostra quando o campo está vazio.
     *
     * Uma carteira grande não cabe num dropdown, e rolar 800 linhas é pior do que digitar três
     * letras. O teto é declarado na tela junto com o total, nunca escondido.
     */
    private const MAX_FOLHEAR = 60;

    /**
     * Teto de fontes opcionais ligadas numa investigação.
     *
     * Não é limite técnico: é o ponto em que o painel do nó deixaria de ser uma decisão e viraria
     * a vitrine inteira rolando dentro de um drawer de 380px. Quem precisa das 94 continua tendo
     * `/app/consultas`, que é a tela feita para comprar em lote.
     */
    private const MAX_FONTES_CATALOGO = 40;

    /**
     * Quantos resultados o acompanhamento do drawer varre por documento.
     *
     * Não é paginação: é o teto que impede o tique do drawer de virar uma leitura do acervo inteiro
     * de um alvo consultado há meses. Documento em fila é sempre recente — a janela de devolução
     * automática fecha em dias.
     */
    private const MAX_PEDIDOS_LIDOS = 40;

    /**
     * As fontes FIXAS do painel do nó: ampliam a rede, enriquecem a identidade do CNPJ e fecham
     * o fluxo do imóvel com os dois documentos registrais.
     *
     * Elas são o piso, não o teto: desde 2026-08-24 o catálogo inteiro (~94 fontes) pode ser
     * ligado por caso pelo modal “ver catálogo” (`catalogo()`/`salvarCatalogo()`), e o que o
     * usuário escolher entra no mesmo painel, abaixo destas. Estas continuam sempre presentes e
     * não podem ser desligadas — por isso o catálogo as mostra marcadas e com o ícone de fixada.
     *
     * @var array<string, array{titulo: string, explica: string, tipos: list<string>, requisitos_acao?: list<string>, avaliar_aplicabilidade?: bool}>
     */
    /**
     * Requisitos que o PERFIL PF já sabe responder sozinho.
     *
     * `uf` fica de fora de propósito: em `requisitos_acao` ela é a UF da BUSCA (a Pesquisa Prévia
     * roda por estado, com emolumento próprio), não a UF da pessoa. Dar a UF do cadastro como
     * resposta protocolaria a pesquisa no estado errado — e emolumento pago não volta.
     */
    private const IDENTIDADE_PF_CONHECIVEL = [
        'nome', 'birthdate', 'nome_mae', 'nome_pai', 'uf_nascimento', 'titulo_eleitoral',
    ];

    /**
     * Fontes do catálogo que o modal “ver catálogo” do canvas NÃO lista, porque esta tela já vende
     * a mesma chamada por um caminho melhor.
     *
     * 🔴 `busca_cpf_por_nome` é o caso, e ele é instrutivo. A fonte existe no catálogo para ser
     * vendida em `/app/consultas`, onde não há nó nem máscara: o usuário digita um nome e recebe os
     * homônimos. Dentro do canvas a MESMA chamada já é oferecida — no nó mascarado como passo da
     * lupa, no nó de pessoa como ação do drawer — e passa por
     * {@see \App\Services\Investigacao\BuscarCpfPorNome}, que filtra os candidatos pelos dígitos
     * que a Receita publicou, confirma sozinho quando sobra um só e grava a identidade em
     * `identidades_declaradas`. Listar a fonte crua ao lado disso poria dois controles para o mesmo
     * clique na mesma tela — o mais barato dos dois em atenção e o pior dos dois em resultado, já
     * que o caminho do catálogo não identifica nó nenhum.
     *
     * Não é gate de venda: a fonte continua liberada, precificada e vendável na vitrine. É só esta
     * tela dizendo qual das duas portas é a dela.
     */
    private const CATALOGO_FORA_DO_CANVAS = ['busca_cpf_por_nome'];

    /*
     * 🔴 A ORDEM é a lista do drawer, de cima para baixo (2026-10-08), e segue a sequência em que se
     * investiga: QUEM É (ficha, contatos, cadastro de bureau) → COM QUEM SE LIGA (sociedades) →
     * REGISTRO DA EMPRESA (IE, Junta) → CRÉDITO E RENDA → PATRIMÔNIO (imóveis, rural, União,
     * veículos, valores a receber, marcas). A prévia de próximos passos pega as 4 primeiras que se
     * aplicam — crédito sai dela (`na_previa`), para não tomar o lugar do patrimônio.
     */
    private const EXPANSOES = [
        'cadastro' => [
            'titulo' => 'Ficha cadastral e QSA brasileiro',
            'explica' => 'Razão social, situação cadastral e, quando publicado pela RFB, o quadro societário brasileiro. A consulta usa a Minha Receita e é gratuita; entidades domiciliadas no exterior podem ter ficha ativa e QSA vazio.',
            'tipos' => ['PJ'],
        ],
        'cadastro_pf' => [
            'titulo' => 'Ficha da pessoa',
            'explica' => 'Nome, situação do CPF e data de nascimento na Receita. Não traz sociedades.',
            'tipos' => ['PF'],
        ],
        // 🔴 `obito` era FIXA aqui, e saiu em 2026-09-02 com a descontinuação das duas fontes
        // de óbito da Direct Data (base revendida, sem fé pública). A pergunta que ela respondia
        // — "este CPF morreu?" — continua importando no canvas: participação de pessoa morta é
        // espólio, e penhora vai contra o inventário, não contra ela.
        //
        // Quem responde hoje, e só em parte, é o `cadastro_pf` logo acima: a Receita devolve o
        // ANO do óbito (exigindo data de nascimento), não a data. A `certidao_obito` NÃO entra
        // como fixa porque custa emolumento de cartório (R$ 29,50 a R$ 234,56 conforme a UF) —
        // fonte fixa é a que se liga sem pensar, e essa não é.
        'investigativa_cpf' => [
            // ⚠️ Gêmeo do rótulo em `consultas.fonte_nome.investigativa_cpf` — mudou lá, muda aqui.
            // Duas telas com nomes diferentes para a MESMA fonte é o usuário achando que comprou
            // coisas distintas; foi por isso que o nome antigo ("Fonte Investigativa") saiu.
            'titulo' => 'Contatos, endereços e parentes pelo CPF',
            'explica' => 'Busca endereços, telefones, filiação, parentes e e-mails associados ao CPF. É fonte de descoberta sem fé pública.',
            'tipos' => ['PF'],
        ],
        // Bureau de crédito pela Sollos (2026-10-07): ao lado da ficha investigativa porque responde a
        // mesma pergunta (onde a pessoa ou empresa está), por base licenciada. Sensível como as de
        // crédito abaixo.
        'cadastro_quod' => [
            'titulo' => 'Cadastro no bureau Quod',
            'explica' => 'Nome, nascimento ou abertura, situação do documento, endereços e telefones, com a data em que a base '
                .'viu cada um. Informação de bureau de crédito, sem fé pública.',
            'tipos' => ['PF', 'PJ'],
            'avaliar_aplicabilidade' => true,
            'na_previa' => false,
        ],
        'participacao_societaria' => [
            'titulo' => 'Em que empresas é sócio',
            'explica' => 'Empresas em que o documento é ou foi sócio, com data de entrada. Vem do dump mensal da Receita, por isso é indício, não prova.',
            'tipos' => ['PF', 'PJ'],
        ],
        'sintegra' => [
            'titulo' => 'Inscrição Estadual (SINTEGRA)',
            'explica' => 'Consulta a inscrição estadual, a UF e a situação do contribuinte no cadastro do ICMS. O resultado passa a preencher a IE deste card.',
            'tipos' => ['PJ'],
            'avaliar_aplicabilidade' => true,
        ],
        'jucesp_completa' => [
            'titulo' => 'JUCESP: ficha completa e histórico',
            'explica' => 'Para empresas registradas em São Paulo: quadro societário atual e histórico dos atos arquivados na Junta Comercial.',
            'tipos' => ['PJ'],
            // O contrato da própria fonte conhece a cobertura SP-only. Fora dela, a oferta segue
            // visível para explicar a limitação, mas não ganha controle clicável.
            'avaliar_aplicabilidade' => true,
        ],
        // Bureau de crédito pela Sollos (2026-10-07). Sensíveis: o painel pede a finalidade antes de
        // cobrar (`sensivel` vem do catálogo) e a aplicabilidade sai do `aplicavelPara()` da
        // fonte — por isso `avaliar_aplicabilidade`. O `explica` diz o limite de cada uma ANTES do
        // clique: score é estimativa, Quod é cadastro de bureau, renda não cobre todo CPF.
        'credito_score_pf' => [
            'titulo' => 'Score e negativações (Boa Vista/SCPC)',
            'explica' => 'Score de crédito do CPF (estimativa da origem) e as negativações em bureau: credor, data e valor. '
                .'Informação de bureau de crédito, não substitui a consulta formal ao SPC/Serasa/Boa Vista.',
            'tipos' => ['PF'],
            'avaliar_aplicabilidade' => true,
            'na_previa' => false,
        ],
        'credito_score_pj' => [
            'titulo' => 'Score e negativações (Boa Vista/SCPC)',
            'explica' => 'Score de crédito do CNPJ (estimativa da origem) e as negativações em bureau: credor, data e valor. '
                .'Não traz protestos. Informação de bureau de crédito, não substitui a consulta formal ao SPC/Serasa/Boa Vista.',
            'tipos' => ['PJ'],
            'avaliar_aplicabilidade' => true,
            'na_previa' => false,
        ],
        'renda_presumida' => [
            'titulo' => 'Estimativa de renda e classe econômica',
            'explica' => 'Renda presumida, renda familiar, classe econômica e profissão (estimativa da origem, não comprova renda). '
                .'Nem todo CPF tem renda na base: quando não tem, volta sem informação e é cobrada.',
            'tipos' => ['PF'],
            'avaliar_aplicabilidade' => true,
            'na_previa' => false,
        ],
        // Patrimônio é à la carte também dentro do canvas. Agrupar estas fontes num pack escondia
        // qual base seria consultada e obrigava o usuário a comprar todas de uma vez.
        // Cada card preserva preço, gate, requisitos e cobrança da própria Fonte.
        'pesquisa_previa_bens' => [
            'titulo' => 'Imóveis em cartórios (ONR)',
            'explica' => 'Pesquisa Nacional de Bens: procura, em uma UF, matrículas em que o CPF/CNPJ aparece. O apontamento é indício de vínculo, não prova de propriedade.',
            'tipos' => ['PF', 'PJ'],
            // Cada UF é um pedido e tem emolumento próprio. O canvas não escolhe um estado em
            // silêncio: encaminha ao painel, que coleta a UF e mostra a cotação exata antes do POST.
            'requisitos_acao' => ['uf'],
        ],
        'registradores_matricula' => [
            'titulo' => 'Visualização da matrícula (ONR)',
            'explica' => 'PDF para simples consulta, com proprietário, ônus, penhoras e cadeia de atos. Exige matrícula, UF, município e número do cartório; não tem fé pública.',
            'tipos' => ['PF', 'PJ'],
        ],
        'registradores_certidao' => [
            'titulo' => 'Certidão de inteiro teor (ONR)',
            'explica' => 'Documento oficial assinado pelo cartório, com fé pública, para escritura, financiamento e processo. Exige matrícula, UF, município e número do cartório.',
            'tipos' => ['PF', 'PJ'],
        ],
        'sigef_parcelas' => [
            'titulo' => 'Parcelas rurais (INCRA/SIGEF)',
            'explica' => 'Parcelas rurais georreferenciadas e certificadas em nome do detentor. Certificação não prova titularidade no cartório.',
            'tipos' => ['PF', 'PJ'],
        ],
        'spu_dados_imoveis' => [
            'titulo' => 'Imóveis da União (SPU)',
            'explica' => 'Terrenos de marinha, ocupações e aforamentos vinculados ao documento. O vínculo com a SPU não prova propriedade.',
            'tipos' => ['PF', 'PJ'],
        ],
        // Único bem MÓVEL do drawer — todo o resto aqui é imóvel, marca, cota ou crédito. O
        // `explica` carrega as duas limitações da base inteira (sem data de aquisição, retrato
        // anual) porque é o texto que o usuário lê ANTES de clicar: descobrir depois de pagar que a
        // relação não separa dono atual de ex-dono é a promessa que o produto não cumpre.
        'historico_veicular' => [
            'titulo' => 'Veículos no nome (nacional)',
            'explica' => 'Veículos relacionados ao CPF/CNPJ no país inteiro, com placa, chassi e município. '
                .'A base é anual e não informa data de aquisição, aponta o vínculo, não prova propriedade atual.',
            'tipos' => ['PF', 'PJ'],
        ],
        'bcb_valores_receber' => [
            'titulo' => 'Valores a receber (Banco Central)',
            'explica' => 'Informa se existem valores a receber; não revela o saldo, a instituição nem conta bancária.',
            'tipos' => ['PF', 'PJ'],
        ],
        'inpi_marcas_titular' => [
            'titulo' => 'Marcas no INPI',
            'explica' => 'Marcas registradas ou em exame vinculadas ao titular. A primeira página é consultada e páginas adicionais são cobradas à parte.',
            'tipos' => ['PF', 'PJ'],
        ],
    ];

    public function __construct(
        private GrafoService $grafo,
        private CatalogoFontesAvulsas $catalogo,
        private FonteRegistry $fontes,
        private ResultadoDetalhePresenter $detalheConsultas,
        private ParticipacaoSocietaria $participacoes,
        private FichaCadastralPublica $fichasPublicas,
        private ArquivoUsuarioService $arquivos,
        private PrivCpfDataService $identidadesPf,
        private PreviaLocalizacao $previaLocalizacao,
        private DossieDoNo $dossie,
        private BuscarCpfPorNome $buscarCpfPorNome,
        private GuardarRaizComoCliente $guardarRaiz,
        private DescobrirIdentidadePorCpf $identidadePorCpf,
        private DossiePedidoService $dossiePedidos,
        private ResolverAlvoPorSemente $resolverSemente,
        private \App\Services\Investigacao\VeiculoDaSemente $veiculoDaSemente,
        private \App\Services\Investigacao\NovidadesDosCasos $novidades,
        private \App\Services\Investigacao\AcervoInvestigativo $acervo,
    ) {}

    /**
     * A tela do Dossiê do Caso: pedir (com ou sem leitura por IA), revisar o texto da IA e baixar.
     *
     * 🔴 Gate PRÓPRIO, além do gate do módulo: esta tela COBRA. `dossie_publico` decide quem vê;
     * admin sempre vê. A rota de download também recusa: esconder o botão e deixar a URL viva
     * seria gate de fachada.
     */
    public function dossieTela(int $id)
    {
        $caso = $this->casoDoDossie($id);
        $pedidos = DossiePedido::where(['user_id' => $caso->user_id, 'investigacao_id' => $caso->id])->latest('id')->limit(5)->get();

        return response()->view('autenticado.investigacao.dossie', [
            'caso' => $caso,
            'preco' => $this->dossiePedidos->precoPara(Auth::user()),
            'aberto' => $pedidos->first(fn (DossiePedido $p) => $p->aberto()),
            'prontos' => $pedidos->filter(fn (DossiePedido $p) => $p->pronto())->values(),
            'falhou' => $pedidos->first()?->status === DossiePedido::STATUS_ERRO ? $pedidos->first() : null,
        ])->header('Cache-Control', 'private, no-store');
    }

    /** Abre o pedido: cobra antes de despachar e nunca abre um segundo enquanto houver um aberto. */
    public function dossie(Request $request, int $id)
    {
        $caso = $this->casoDoDossie($id);
        $resultado = $this->dossiePedidos->abrir(Auth::user(), $caso, $request->boolean('leitura'));
        $voltar = redirect()->route('app.investigacao.dossie.tela', ['id' => $caso->id]);

        return $resultado['erro'] === 'sem_saldo'
            ? $voltar->with('error', 'Saldo insuficiente para gerar o dossiê.')
            : $voltar->with('success', 'Pedido recebido. Esta tela avisa quando o dossiê ficar pronto.');
    }

    /** Grava a revisão da leitura com IA (ou a dispensa) e devolve o pedido à fila. */
    public function dossieRevisar(Request $request, int $id, int $pedido)
    {
        $caso = $this->casoDoDossie($id);
        $registro = DossiePedido::where(['user_id' => $caso->user_id, 'investigacao_id' => $caso->id, 'status' => DossiePedido::STATUS_REVISAO])
            ->whereKey($pedido)->firstOrFail();
        $texto = $request->validate([
            'sintese' => ['array', 'max:5'], 'sintese.*.texto' => ['nullable', 'string', 'max:400'],
            'hipoteses' => ['array', 'max:3'], 'hipoteses.*.*' => ['nullable', 'string', 'max:400'],
            'passos' => ['array', 'max:4'], 'passos.*.*' => ['nullable', 'string', 'max:200'],
        ]);
        $estranhos = $this->dossiePedidos->revisar($registro, Auth::user(), $texto, $request->input('acao') === 'revisei');
        $voltar = redirect()->route('app.investigacao.dossie.tela', ['id' => $caso->id]);

        return $estranhos === []
            ? $voltar->with('success', 'Revisão gravada. O dossiê está sendo montado.')
            : $voltar->withInput()->withErrors(['revisao' => 'Estes números não estão no dossiê: '.implode(', ', $estranhos).'. Corrija ou apague a frase.']);
    }

    /**
     * Entrega o pacote, ou só o PDF de dentro dele. O escopo é (usuário, caso, pedido), nunca um
     * caminho vindo do navegador.
     */
    public function dossieBaixar(Request $request, int $id, int $pedido)
    {
        $caso = $this->casoDoDossie($id);
        $registro = DossiePedido::where(['user_id' => $caso->user_id, 'investigacao_id' => $caso->id])->whereKey($pedido)->first();
        if ($registro === null || ! $registro->pronto() || ! Storage::disk('local')->exists($registro->arquivo_path)) {
            abort(404);
        }
        if ($request->query('formato') !== 'pdf') {
            return Storage::disk('local')->download($registro->arquivo_path, basename($registro->arquivo_path));
        }
        $zip = new \ZipArchive;
        abort_unless($zip->open(Storage::disk('local')->path($registro->arquivo_path)) === true, 404);
        $nome = collect(range(0, $zip->numFiles - 1))->map(fn ($i) => $zip->getNameIndex($i))->first(fn ($n) => ! str_contains($n, '/') && str_ends_with($n, '.pdf'));
        $pdf = $nome ? $zip->getFromName($nome) : false;
        $zip->close();
        abort_if($pdf === false, 404);

        return response($pdf, 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename="'.$nome.'"']);
    }

    private function casoDoDossie(int $id): Investigacao
    {
        abort_unless(BuscaBens::liberada() && BuscaBens::dossieLiberado(), 403, 'O dossiê ainda não está liberado.');

        return Investigacao::doUsuario(Auth::id())->whereKey($id)->firstOrFail();
    }

    public function index(Request $request)
    {
        if (! Auth::check()) {
            return $this->isAjaxRequest($request)
                ? response('Não autenticado', 401)
                : redirect()->route('login');
        }

        if (! BuscaBens::liberada()) {
            return $this->vitrineEmBreve($request);
        }

        $user = Auth::user();

        $identidades = IdentidadeDeclarada::doUsuario($user->id)
            ->where('decisao', IdentidadeDeclarada::CONFIRMADA)
            ->whereNotNull('investigacao_id')
            ->selectRaw('investigacao_id, count(*) as total')
            ->groupBy('investigacao_id')
            ->pluck('total', 'investigacao_id')
            ->all();

        $investigacoes = Investigacao::doUsuario($user->id)
            ->orderByDesc('updated_at')
            ->limit(self::MAX_POR_USUARIO)
            ->get();

        // O acervo de cada raiz, num ÚNICO agrupamento. É o que transforma a linha da lista de
        // "5 nós arranjados" (que conta LAYOUT) em "3 empresas · 8 bens" (que conta FATO): o jsonb
        // guarda posição, não matéria-prima, e uma investigação nunca aberta tem zero nós salvos
        // mesmo quando a rede por trás dela já tem dezenas.
        $acervo = $this->acervoPorDocumento(
            $user->id,
            $investigacoes->pluck('alvo_documento')->all(),
        );

        $view = 'autenticado.investigacao.index';
        $data = [
            'investigacoes' => $investigacoes
                ->map(function (Investigacao $i) use ($identidades, $acervo) {
                    $nos = (array) (($i->grafo ?? [])['nos'] ?? []);
                    $documento = Documento::normalizar((string) $i->alvo_documento) ?? '';
                    $conta = $acervo[$documento] ?? ['empresas' => 0, 'bens' => 0, 'consultas' => 0];

                    return [
                        'id' => $i->id,
                        'nome' => $i->nome,
                        'documento' => $this->grafo->documentoFormatado($i->alvo_documento),
                        // Cru, para o filtro casar "12345678000199" com "12.345.678/0001-99".
                        'documento_digitos' => $documento,
                        'mascarado' => $i->alvoEhCpfMascarado(),
                        // 🔴 Derivado do `alvo_tipo`, não do comprimento do documento: a diligência
                        // aberta só pelo nome não tem dígitos, e `strlen('') !== 11` rotulava a
                        // PESSOA como "Empresa" na lista.
                        'tipo_pessoa' => $i->alvoTipoPessoa(),
                        'nos' => count($nos),
                        // O que a exclusão apaga, contado. "O arranjo se perde" não prova nada;
                        // "3 anotações e 1 identidade confirmada" prova, e é o que faz a pessoa
                        // parar quando está na linha errada da lista.
                        'notas' => count(array_filter($nos, fn ($no) => is_array($no) && trim((string) ($no['nota'] ?? '')) !== '')),
                        'manuais' => count(array_filter($nos, fn ($no) => is_array($no)
                            && (str_starts_with((string) ($no['id'] ?? ''), 'man_')
                                || str_starts_with((string) ($no['id'] ?? ''), 'img_')))),
                        // A declaração é da CONTA e sobrevive à exclusão do quadro — aqui contam
                        // só as que NASCERAM neste, que é o que a pessoa reconhece como seu trabalho.
                        'identidades' => $identidades[$i->id] ?? 0,
                        'empresas' => $conta['empresas'],
                        'bens' => $conta['bens'],
                        'consultas' => $conta['consultas'],
                        'atualizada_em' => $i->updated_at,
                        'atualizada_em_iso' => $i->updated_at?->toIso8601String(),
                    ];
                })
                ->all(),
            // Alvos que a conta já tem e ainda não viraram quadro. Um campo de documento vazio
            // exige que o usuário saiba de cor o CPF que quer abrir; a lista curta transforma a
            // tela em ponto de partida em vez de formulário.
            'sugestoes' => $this->sugestoesIniciais($user->id, $investigacoes),
            // Estado da descoberta paga de identidade, para o formulário de abertura desenhar o
            // botão com o preço real e desabilitado quando a origem está fora. Mesmo gate do
            // endpoint — a tela nunca decide sozinha se a porta está aberta.
            'descobertaCpf' => $this->ofertaDescoberta('investigativa_cpf', $this->descobertaPorCpfLigada()),
            // ⚠️ Irmã da de cima, e NÃO a mesma: aquela parte do CPF (`/cpf3`), esta parte do nome
            // (`/nome`). Os dois preços vivem em chaves separadas em `config/telegram.php` e o
            // modal de abrir-pelo-nome cobra ESTE — anunciar o outro seria mostrar um número que
            // não é o que sai do saldo no clique seguinte.
            'buscaCpfPorNome' => $this->ofertaDescoberta('busca_cpf_por_nome', $this->buscaCpfPorNomeLigada()),
            // As três SEMENTES do campo de abertura, cada uma com o seu próprio gate e o seu
            // próprio preço — nenhum dos dois é dedutível dos outros dois, e o modal precisa dos
            // seis números para escrever o rótulo do botão sem mentir.
            'sementes' => $this->sementesParaATela(),
            'finalidadeMin' => (int) config('advocacia.sensivel.finalidade_min', 10),
            // Faixa "Novidades nos seus casos": cruzamento, documento entregue, pedido parado na
            // origem e achado que chegou depois da última alteração do quadro. Só leitura.
            'novidades' => $this->novidades->para($user->id, $investigacoes),
            // Campo de abertura já preenchido pela Clara (máscara + nome, `?preparo=<token>`). Só a
            // mesma conta lê o preparo; token vencido ou de outra conta abre a tela vazia, como sempre.
            'preparo' => CpfParcial::lerPreparo((string) $request->query('preparo', ''), $user->accountOwner()->id),
        ];

        if ($this->isAjaxRequest($request)) {
            return response(view($view, $data)->render())->header('Content-Type', 'text/html');
        }

        return view(self::AUTH_LAYOUT_VIEW, array_merge(['initialView' => $view], $data));
    }

    /**
     * Busca-viva do campo de abertura: quem, na CONTA, dá para abrir agora.
     *
     * O campo antigo era uma caixa de texto surda — só aceitava o documento digitado de cor. Numa
     * carteira com dezenas de clientes e investigados, quem sabe o nome e não o CPF ficava sem
     * caminho: ou saía da tela para copiar o número de `/app/clientes`, ou desistia. Aqui o nome
     * basta, e o resultado já vem com o tamanho do acervo, que é o que responde "vale abrir?".
     *
     * ⚠️ **Não consulta e não cobra.** Lê cadastro do próprio usuário e contagens do que ele já
     * pagou. Nenhuma origem externa é tocada — nem a gratuita: um campo que dispara rede a cada
     * tecla é latência garantida para quem ainda nem decidiu abrir o quadro.
     */
    public function buscar(Request $request): JsonResponse
    {
        if (! Auth::check()) {
            return response()->json(['success' => false, 'error' => 'Não autenticado.'], 401);
        }

        if (! BuscaBens::liberada()) {
            return response()->json(['success' => false, 'error' => 'Produto ainda não liberado.'], 403);
        }

        $user = Auth::user();
        $termo = trim((string) $request->query('q', ''));
        $termo = mb_substr($termo, 0, 120);
        $digitos = Documento::normalizar($termo) ?? '';
        $mascara = ParticipacaoSocietaria::normalizarMascara($termo);

        // Termo VAZIO não é erro: é o modo folhear. Abrir o campo tem de mostrar a carteira
        // inteira — quem não lembra o nome do cliente também não consegue digitá-lo, e uma caixa
        // que só responde a busca obriga a pessoa a sair da tela para descobrir o que existe.
        $folhear = $termo === '';

        // Uma letra sozinha não filtra nada numa carteira grande: devolveria a carteira inteira
        // cortada em 8 linhas arbitrárias, que é pior do que não responder. Vazio tem lista
        // própria (acima), com teto declarado.
        //
        // A máscara sai por outro motivo: a conta guarda CPF INTEIRO, então ela nunca casa com um
        // cadastro — mas os seis dígitos casariam por acidente com o miolo de outro CPF na busca
        // por documento, e a tela ofereceria a pessoa errada. O caminho da máscara é o campo de
        // nome civil, não esta lista.
        if ($mascara !== null || (! $folhear && mb_strlen($termo) < 2)) {
            return response()->json([
                'success' => true,
                'termo' => $termo,
                'modo' => 'busca',
                'mascara' => $mascara,
                'total' => null,
                'itens' => [],
            ]);
        }

        $itens = $this->candidatosDaConta($user->id, $termo, $digitos, $folhear ? self::MAX_FOLHEAR : 8);

        // O documento digitado por inteiro sempre abre, mesmo sem nada no acervo: é o caso de uso
        // que fundou a tela (colar um CNPJ que apareceu num processo). Só entra se ainda não veio
        // do cadastro — senão a mesma pessoa apareceria duas vezes.
        $jaListado = in_array($digitos, array_column($itens, 'documento_digitos'), true);

        if (! $jaListado && $this->grafo->documentoValido($digitos)) {
            $itens[] = [
                'documento_digitos' => $digitos,
                'documento_formatado' => $this->grafo->documentoFormatado($digitos),
                'nome' => null,
                'tipo_pessoa' => strlen($digitos) === 11 ? 'PF' : 'PJ',
                'origem' => 'digitado',
                'origem_rotulo' => 'Documento novo',
                'investigacao_id' => null,
                'empresas' => 0,
                'bens' => 0,
                'consultas' => 0,
                'local' => null,
            ];
        }

        return response()->json([
            'success' => true,
            'termo' => $termo,
            'modo' => $folhear ? 'todos' : 'busca',
            'mascara' => null,
            // Só no modo folhear, e só para a tela poder dizer "mostrando 60 de 214": sem o total,
            // uma lista truncada em 60 parece a carteira inteira e esconde o resto em silêncio.
            'total' => $folhear ? $this->totalDeAlvos($user->id) : null,
            'itens' => $itens,
        ]);
    }

    /**
     * A rede ANTES de abrir o quadro: o que já existe, contado e desenhado em miniatura.
     *
     * Sem isto, "Abrir canvas" é um salto no escuro — o usuário descobre que o quadro está vazio
     * depois de trocar de tela, e a tela de lista não tinha nada que o ajudasse a escolher entre
     * dois alvos. A prévia responde as duas perguntas na mesma tela: quanto já se sabe deste
     * documento, e o que custaria saber mais.
     *
     * ⚠️ **Zero custo e zero rede.** Usa `GrafoService::derivarLocal()`, que não gasta chamada
     * pública nova; fichas já cacheadas continuam valendo. Os preços vêm do mesmo catálogo de
     * `/app/consultas` — número escrito aqui e cobrado lá diverge no dia seguinte.
     */
    public function previa(Request $request): JsonResponse
    {
        if (! Auth::check()) {
            return response()->json(['success' => false, 'error' => 'Não autenticado.'], 401);
        }

        if (! BuscaBens::liberada()) {
            return response()->json(['success' => false, 'error' => 'Produto ainda não liberado.'], 403);
        }

        $user = Auth::user();
        $entrada = trim((string) $request->query('documento', ''));
        $nome = trim((string) $request->query('nome', ''));
        $mascara = ParticipacaoSocietaria::normalizarMascara($entrada);
        $documento = $mascara ?? (Documento::normalizar($entrada) ?? '');

        if ($mascara === null && ! $this->grafo->documentoValido($documento)) {
            return response()->json([
                'success' => false,
                'error' => $this->recusaDeDocumento($documento),
            ], 422);
        }

        $nomeCanonico = $mascara !== null ? NomeCanonico::normalizar($nome) : null;

        if ($mascara !== null && ($nomeCanonico === null || mb_strlen($nomeCanonico) < 5)) {
            return response()->json([
                'success' => false,
                'error' => 'Para pré-visualizar um CPF mascarado, informe o nome civil completo.',
            ], 422);
        }

        $derivado = $mascara !== null
            ? $this->grafo->derivarLocalMascarado($user->id, $mascara, $nome)
            : $this->grafo->derivarLocal($user->id, $documento);

        $tipoPessoa = $mascara !== null ? 'PF' : (strlen($documento) === 11 ? 'PF' : 'PJ');
        $existente = Investigacao::doUsuario($user->id)
            ->where('alvo_tipo', $mascara !== null ? Investigacao::ALVO_CPF_MASCARADO : Investigacao::ALVO_DOCUMENTO)
            ->where('alvo_documento', $documento)
            ->when($mascara !== null, fn ($q) => $q->where('alvo_nome_canonico', $nomeCanonico))
            ->orderByDesc('updated_at')
            ->first();

        $resumo = $this->resumirGrafo($derivado);
        $alvo = $mascara === null
            ? ($this->grafo->alvosPorDocumento($user->id, [$documento])[$documento] ?? null)
            : null;

        return response()->json([
            'success' => true,
            'documento' => $documento,
            'documento_formatado' => $mascara ?? $this->grafo->documentoFormatado($documento),
            'tipo_pessoa' => $tipoPessoa,
            'mascarado' => $mascara !== null,
            // `rotulo` cai no documento formatado quando ninguém sabe o nome. Devolver isso como
            // "nome" faria a prévia imprimir o mesmo número duas vezes, no título e embaixo dele.
            'nome' => $mascara !== null
                ? $nome
                : $this->nomeConhecido($resumo['raiz']['rotulo'] ?? null, $documento, $alvo['nome'] ?? null),
            // 🔴 A data que a conta JÁ SABE deste CPF, para o campo abrir preenchido em vez de
            // perguntar de novo.
            //
            // Sem isto o dado ficava invisível para a tela que o pede: o perfil durável guardava o
            // nascimento (digitado antes, ou colhido de uma consulta paga), e a abertura ainda
            // desenhava um `<input type="date"` vazio — o usuário redigitava o que nós tínhamos, ou
            // deixava em branco e topava com o pedido de novo no card da `Ficha da pessoa`.
            //
            // Máscara fica de fora: `***123456**` não é CPF: não há perfil a consultar, e o
            // documento que chegaria aqui são 6 dígitos publicados pela RFB.
            'nascimento' => $tipoPessoa === 'PF' && $mascara === null
                ? ($this->identidadesPf->identidadeConhecida($documento)['birthdate'] ?? null)
                : null,
            'situacao' => $resumo['raiz']['meta']['situacao_cadastral'] ?? null,
            'local' => $alvo === null ? null : (trim(implode(' · ', array_filter([
                $alvo['municipio'] ?? null,
                $alvo['uf'] ?? null,
            ]))) ?: null),
            'cadastro' => $alvo === null ? null : [
                'tipo' => $alvo['tipo'],
                'rotulo' => $alvo['tipo'] === BemEncontrado::ALVO_CLIENTE ? 'Cliente seu' : 'Investigado guardado',
            ],
            'investigacao_id' => $existente?->id,
            'investigacao_atualizada_em' => $existente?->updated_at?->toIso8601String(),
            'contagens' => $resumo['contagens'],
            'bens_por_tipo' => $resumo['bens_por_tipo'],
            'amostra' => $resumo['amostra'],
            'truncado' => (bool) ($derivado['truncado'] ?? false),
            // O que ainda cabe comprar a partir deste alvo. Um quadro vazio sem esta lista é um
            // beco: a tela diria "nada aqui" e calaria justamente o passo seguinte.
            'proximos_passos' => $this->passosDisponiveis($user->id, $tipoPessoa, $mascara !== null),
        ]);
    }

    /**
     * Classifica os nós derivados nas cinco classes que o canvas desenha e escolhe a amostra da
     * miniatura.
     *
     * A amostra existe para a miniatura PARECER com o quadro, não para resumi-lo: pega o mais
     * forte de cada classe em vez dos primeiros N nós, senão dezoito imóveis do mesmo alvo
     * ocupariam a figura inteira e a empresa ligada não apareceria.
     *
     * @param  array{raiz: string, nos: list<array<string,mixed>>, arestas: list<array<string,mixed>>}  $derivado
     * @return array{raiz: array<string,mixed>|null, contagens: array<string,int>, bens_por_tipo: list<array{rotulo:string,total:int}>, amostra: array{nos: list<array<string,mixed>>, arestas: list<array{de:string,para:string,rotulo:?string}>}}
     */
    private function resumirGrafo(array $derivado): array
    {
        $nos = (array) ($derivado['nos'] ?? []);
        $raiz = null;
        $classes = ['empresas' => [], 'pessoas' => [], 'hipoteses' => [], 'bens' => [], 'informacoes' => []];
        $bensPorTipo = [];

        foreach ($nos as $no) {
            if (! is_array($no)) {
                continue;
            }

            $estado = (string) ($no['estado'] ?? '');

            // A raiz de um alvo mascarado NÃO é `NO_RAIZ` — ela nasce `NO_INCOMPLETO` com
            // `raiz_provisoria`, porque nenhum CPF foi identificado. Sem esta segunda condição o
            // alvo caía na contagem de "sócios só com máscara" e a miniatura elegia raiz a
            // primeira empresa da amostra, invertendo a hierarquia inteira do desenho.
            if ($estado === GrafoService::NO_RAIZ || ! empty($no['raiz_provisoria'])) {
                $raiz = $no;

                continue;
            }

            if ($estado === GrafoService::NO_BEM) {
                $rotulo = (string) ($no['bem']['tipo_rotulo'] ?? 'Bem');
                $bensPorTipo[$rotulo] = ($bensPorTipo[$rotulo] ?? 0) + 1;
                $classes['bens'][] = $no;

                continue;
            }

            if ($estado === GrafoService::NO_INFORMACAO) {
                $classes['informacoes'][] = $no;

                continue;
            }

            if ($estado === GrafoService::NO_INCOMPLETO) {
                $classes['hipoteses'][] = $no;

                continue;
            }

            $classes[($no['tipo_pessoa'] ?? null) === 'PF' ? 'pessoas' : 'empresas'][] = $no;
        }

        arsort($bensPorTipo);

        // Rodízio entre as classes: cada volta tira um nó de cada uma que ainda tem. É o que
        // garante que a miniatura mostre a VARIEDADE da rede, e não dezoito irmãos iguais.
        $amostraNos = [];
        $ordem = ['empresas', 'pessoas', 'bens', 'hipoteses', 'informacoes'];
        $fatias = $classes;

        while (count($amostraNos) < 10) {
            $tirou = false;

            foreach ($ordem as $classe) {
                if ($fatias[$classe] === [] || count($amostraNos) >= 10) {
                    continue;
                }

                $amostraNos[] = array_shift($fatias[$classe]);
                $tirou = true;
            }

            if (! $tirou) {
                break;
            }
        }

        $idsAmostra = array_flip(array_column($amostraNos, 'id'));
        $idRaiz = (string) ($raiz['id'] ?? '');

        $arestas = [];
        foreach ((array) ($derivado['arestas'] ?? []) as $aresta) {
            if (! is_array($aresta)) {
                continue;
            }

            $de = (string) ($aresta['de'] ?? '');
            $para = (string) ($aresta['para'] ?? '');
            $conhecido = fn (string $id) => $id === $idRaiz || isset($idsAmostra[$id]);

            if (! $conhecido($de) || ! $conhecido($para)) {
                continue;
            }

            // `rotulo` já sai da aresta com a qualificação real quando existe ("Sócio-Administrador")
            // e cai no rótulo genérico do vínculo quando não — resolver de novo aqui divergiria.
            $arestas[] = [
                'de' => $de,
                'para' => $para,
                'rotulo' => trim((string) ($aresta['rotulo'] ?? '')) ?: null,
            ];
        }

        return [
            'raiz' => $raiz,
            'contagens' => [
                'total' => count($nos),
                'empresas' => count($classes['empresas']),
                'pessoas' => count($classes['pessoas']),
                'hipoteses' => count($classes['hipoteses']),
                'bens' => count($classes['bens']),
                'informacoes' => count($classes['informacoes']),
            ],
            'bens_por_tipo' => array_map(
                fn (string $rotulo, int $total) => ['rotulo' => $rotulo, 'total' => $total],
                array_keys($bensPorTipo),
                array_values($bensPorTipo),
            ),
            'amostra' => [
                'nos' => array_map(fn (array $no) => [
                    'id' => (string) $no['id'],
                    'rotulo' => (string) ($no['rotulo'] ?? ''),
                    'sub' => (string) ($no['sub'] ?? ''),
                    'classe' => $this->classeDoNo($no),
                ], array_merge($raiz === null ? [] : [$raiz], $amostraNos)),
                'arestas' => $arestas,
            ],
        ];
    }

    /**
     * Quantos documentos distintos a conta tem entre clientes e investigados.
     *
     * `union` já elimina duplicata, e a invariante do sistema é que um documento seja cliente OU
     * participante — mas os dois cadastros existem em tabelas separadas e um mesmo CNPJ pode ter
     * migrado de um para o outro. Contar as duas tabelas e somar inflaria o número na tela.
     */
    private function totalDeAlvos(int $userId): int
    {
        $doc = "regexp_replace(coalesce(documento, ''), '\\D', '', 'g')";

        $documentos = DB::table('clientes')
            ->selectRaw($doc.' as doc')
            ->where('user_id', $userId)
            ->union(
                DB::table('participantes')
                    ->selectRaw($doc.' as doc')
                    ->where('user_id', $userId),
            );

        return (int) DB::query()
            ->fromSub($documentos, 'alvos')
            ->whereRaw('length(alvos.doc) in (11, 14)')
            ->count();
    }

    /** O nome do alvo, ou `null` quando tudo o que existe é o próprio documento repetido. */
    private function nomeConhecido(?string $rotulo, string $documento, ?string $doCadastro): ?string
    {
        foreach ([$rotulo, $doCadastro] as $candidato) {
            $nome = trim((string) $candidato);

            if ($nome !== ''
                && $nome !== $documento
                && $nome !== $this->grafo->documentoFormatado($documento)) {
                return $nome;
            }
        }

        return null;
    }

    /** Classe visual do nó na miniatura — mesmo vocabulário dos estados do canvas. */
    private function classeDoNo(array $no): string
    {
        return match ((string) ($no['estado'] ?? '')) {
            GrafoService::NO_RAIZ => 'raiz',
            GrafoService::NO_BEM => 'bem',
            GrafoService::NO_INFORMACAO => 'informacao',
            GrafoService::NO_INCOMPLETO => 'hipotese',
            default => ($no['tipo_pessoa'] ?? null) === 'PF' ? 'pessoa' : 'empresa',
        };
    }

    /**
     * As três primeiras fontes que ampliariam ESTA rede, com o preço do catálogo.
     *
     * Recorte deliberado: a lista completa é a vitrine de `/app/consultas` e o drawer do canvas.
     * Repetir 80 fontes numa prévia transformaria a escolha "abrir ou não" num segundo checkout.
     *
     * @return list<array{chave:string, titulo:string, preco:float, preco_a_partir_de:bool, disponivel:bool}>
     */
    private function passosDisponiveis(int $userId, string $tipoPessoa, bool $mascarado): array
    {
        // O alvo mascarado tem DOIS caminhos, e a diferença entre eles é o que o usuário compra:
        // cruzar máscara + nome no dump não identifica ninguém (fica em indício, de graça), e
        // pesquisar o nome no bot devolve o CPF inteiro com a data de nascimento (pago).
        //
        // 🔴 Até 2026-08-26 só o primeiro era oferecido aqui, com o comentário "o alvo mascarado
        // tem UM caminho só". Era verdade quando foi escrito e deixou de ser na F7, que entregou a
        // busca por nome — mas ela só aparecia DENTRO do canvas (`blocoIdentificar`, no drawer do
        // nó). Quem parava na lupa via o alvo como beco sem saída e nunca descobria que o passo
        // seguinte existia, a um clique e R$ 1,00 de distância.
        if ($mascarado) {
            return [
                [
                    'chave' => 'participacao_societaria',
                    'titulo' => 'Empresas em que pode ser sócio',
                    'preco' => 0.0,
                    'preco_cheio' => 0.0,
                    'preco_a_partir_de' => false,
                    'incluso_no_plano' => false,
                    'disponivel' => $this->participacoes->disponivel(),
                ],
                [
                    'chave' => 'busca_cpf_por_nome',
                    'titulo' => 'Descobrir o CPF e a data de nascimento',
                    'preco_a_partir_de' => false,
                ] + $this->ofertaDescoberta('busca_cpf_por_nome', $this->buscaCpfPorNomeLigada(), $userId),
            ];
        }

        $catalogo = collect($this->catalogo->grupos($tipoPessoa, $userId))
            ->flatMap(fn (array $grupo) => $grupo['fontes'])
            ->keyBy('chave');

        $passos = [];

        foreach (self::EXPANSOES as $chave => $meta) {
            if (count($passos) >= 4 || ($meta['na_previa'] ?? true) === false
                || ! in_array($tipoPessoa, $meta['tipos'], true) || ! $catalogo->has($chave)) {
                continue;
            }

            $fonte = $catalogo->get($chave);

            $passos[] = [
                'chave' => $chave,
                'titulo' => $meta['titulo'],
                ...$this->ofertaDoCatalogo($fonte, (bool) $fonte['selecionavel']),
                'disponivel' => (bool) $fonte['selecionavel'],
            ];
        }

        return $passos;
    }

    /**
     * A busca de CPF por nome está ligada? Gate DUPLO, e cada metade responde por uma coisa: a
     * ponte precisa ter uma conta de usuário logada, e este caminho de busca precisa existir no
     * produto (`telegram.skynet.comandos.nome` nasce desligado, por decisão, não por ambiente).
     *
     * 🔴 Fonte única do gate. A prévia da lupa e o payload do canvas (`grafo()`) precisam
     * concordar sobre isso: a tela que ANUNCIA o passo e a tela que EXECUTA o passo divergindo é
     * exatamente a promessa que o produto não cumpre depois do clique.
     */
    private function buscaCpfPorNomeLigada(): bool
    {
        return (bool) config('telegram.ponte.ativa')
            && (bool) config('telegram.skynet.comandos.nome');
    }

    /** Irmão do gate acima, para o comando `/cpf3`: ponte de pé E caminho de busca ligado. */
    private function descobertaPorCpfLigada(): bool
    {
        return DescobrirIdentidadePorCpf::ligada();
    }

    /** Para uma ação individual, destacar o consumo em vez do preço avulso da fonte coberta. */
    private function ofertaDoCatalogo(array $fonte, bool $disponivel): array
    {
        if (($fonte['estado'] ?? null) === 'restrita') {
            return array_intersect_key($fonte, array_flip(['estado', 'pedir_acesso_url'])) + ['preco' => null];
        }

        $cota = $disponivel ? ($fonte['cota'] ?? $fonte['cota_cartorio'] ?? null) : null;
        $coberta = $cota !== null && ! $cota['cheia'] && ! $cota['cartorio'];

        return [
            'cap_gratuito' => $fonte['cap_gratuito'] ?? null,
            'cota' => $cota,
            'preco' => $coberta ? 0.0 : (float) $fonte['preco'],
            'preco_cheio' => (float) ($fonte['preco_cheio'] ?? $fonte['preco']),
            'preco_a_partir_de' => (bool) $fonte['preco_a_partir_de'],
            'incluso_no_plano' => (bool) ($fonte['incluso_no_plano'] ?? false),
        ];
    }

    private function ofertaDescoberta(string $chave, bool $disponivel, ?int $userId = null): array
    {
        if ($disponivel && \App\Support\FonteSensivel::restrita($chave)) {
            $grupos = $this->catalogo->gruposPorChave($userId ?? (int) Auth::id(), [$chave]);
            $fonte = collect($grupos)->pluck('fontes')->flatten(1)->first();

            return ['disponivel' => false] + array_intersect_key($fonte ?? [], array_flip(['estado', 'pedir_acesso_url', 'nome']));
        }

        return ['disponivel' => $disponivel] + $this->precoFonteParaTela($chave, $userId);
    }

    private function precoFonteParaTela(string $chave, ?int $userId = null): array
    {
        $dono = Auth::user()?->accountOwner();
        if ($userId !== null && $userId !== $dono?->id) {
            $dono = User::find($userId);
        }
        $preco = round($this->catalogo->precoDe($chave, [], $dono?->id), 2);
        $oferta = $dono ? app(CotaNaInvestigacao::class)->oferta($dono, $chave, $preco) : ['preco' => $preco, 'na_cota' => false, 'cota' => null];

        return $oferta + [
            'preco_cheio' => round($this->catalogo->precoDe($chave), 2),
            'incluso_no_plano' => $oferta['na_cota'] || ($preco <= 0
                && in_array($chave, FontesInclusasResolver::paraUsuario($dono?->id), true)),
        ];
    }

    /**
     * Quanto acervo cada documento tem, em UM agrupamento por classe de dado.
     *
     * Uma contagem por linha da lista era N+1 no `bens_encontrados` e no `consulta_resultados`;
     * com 100 investigações salvas isso é 200 idas ao banco para desenhar uma tabela.
     *
     * @param  list<string|null>  $documentos
     * @return array<string, array{empresas:int, bens:int, consultas:int}>
     */
    private function acervoPorDocumento(int $userId, array $documentos): array
    {
        $docs = array_values(array_unique(array_filter(array_map(
            fn ($doc) => Documento::normalizar((string) $doc) ?? '',
            $documentos,
        ), fn (string $doc) => $doc !== '')));

        if ($docs === []) {
            return [];
        }

        $mapa = [];

        // `filter (where ...)` é agregação condicional do Postgres: separa empresa de bem numa
        // varredura só. A projeção societária mora na MESMA tabela dos imóveis, e somá-las daria
        // "29 bens" para quem tem 8 imóveis e 21 sociedades.
        $bens = BemEncontrado::doUsuario($userId)
            ->whereIn('alvo_documento', $docs)
            ->selectRaw('alvo_documento')
            ->selectRaw('count(*) filter (where tipo = ?) as empresas', [Bem::TIPO_EMPRESA])
            ->selectRaw('count(*) filter (where tipo <> ?) as bens', [Bem::TIPO_EMPRESA])
            ->groupBy('alvo_documento')
            ->get();

        foreach ($bens as $linha) {
            $mapa[(string) $linha->alvo_documento] = [
                'empresas' => (int) $linha->empresas,
                'bens' => (int) $linha->bens,
                'consultas' => 0,
            ];
        }

        $placeholders = implode(',', array_fill(0, count($docs), '?'));
        $expressaoDoc = "coalesce(nullif(regexp_replace(coalesce(p.documento, ''), '\\D', '', 'g'), ''), "
            ."regexp_replace(coalesce(c.documento, ''), '\\D', '', 'g'))";

        $consultas = DB::table('consulta_resultados as cr')
            ->leftJoin('participantes as p', 'p.id', '=', 'cr.participante_id')
            ->leftJoin('clientes as c', 'c.id', '=', 'cr.cliente_id')
            ->selectRaw($expressaoDoc.' as documento, count(*) as total')
            ->where(fn ($q) => $q->where('p.user_id', $userId)->orWhere('c.user_id', $userId))
            ->whereRaw($expressaoDoc." in ({$placeholders})", $docs)
            ->groupBy(DB::raw($expressaoDoc))
            ->get();

        foreach ($consultas as $linha) {
            $doc = (string) $linha->documento;
            $mapa[$doc] ??= ['empresas' => 0, 'bens' => 0, 'consultas' => 0];
            $mapa[$doc]['consultas'] = (int) $linha->total;
        }

        return $mapa;
    }

    /**
     * Alvos da conta que ainda não viraram quadro, os de acervo mais gordo primeiro.
     *
     * A tela abria com um campo vazio: para usar, era preciso já saber de cor o documento. Isto é
     * a diferença entre um formulário e um ponto de partida — e o critério é o acervo porque
     * quadro só vale a pena onde já existe matéria-prima desenhável.
     *
     * @param  \Illuminate\Support\Collection<int, Investigacao>  $investigacoes
     * @return list<array<string,mixed>>
     */
    private function sugestoesIniciais(int $userId, $investigacoes): array
    {
        $jaAbertos = array_flip(array_filter($investigacoes
            ->map(fn (Investigacao $i) => Documento::normalizar((string) $i->alvo_documento) ?? '')
            ->all()));

        $documentos = BemEncontrado::doUsuario($userId)
            ->selectRaw('alvo_documento, count(*) as total')
            ->groupBy('alvo_documento')
            ->orderByDesc('total')
            ->limit(40)
            ->pluck('alvo_documento')
            ->map(fn ($doc) => Documento::normalizar((string) $doc) ?? '')
            ->filter(fn (string $doc) => $doc !== '' && ! isset($jaAbertos[$doc]))
            ->take(6)
            ->values()
            ->all();

        // Conta nova, sem nenhuma consulta ainda: o cadastro é a única matéria-prima que existe.
        // Sugerir o cliente mais recente é melhor do que não sugerir nada — abrir não cobra.
        if ($documentos === []) {
            $documentos = Cliente::where('user_id', $userId)
                ->whereNotNull('documento')
                ->orderByDesc('updated_at')
                ->limit(20)
                ->pluck('documento')
                ->map(fn ($doc) => Documento::normalizar((string) $doc) ?? '')
                ->filter(fn (string $doc) => in_array(strlen($doc), [11, 14], true) && ! isset($jaAbertos[$doc]))
                ->take(4)
                ->values()
                ->all();
        }

        if ($documentos === []) {
            return [];
        }

        $alvos = $this->grafo->alvosPorDocumento($userId, $documentos);
        $acervo = $this->acervoPorDocumento($userId, $documentos);

        return array_values(array_map(function (string $doc) use ($alvos, $acervo) {
            $conta = $acervo[$doc] ?? ['empresas' => 0, 'bens' => 0, 'consultas' => 0];

            return [
                'documento_digitos' => $doc,
                'documento_formatado' => $this->grafo->documentoFormatado($doc),
                'nome' => $alvos[$doc]['nome'] ?? null,
                'tipo_pessoa' => strlen($doc) === 11 ? 'PF' : 'PJ',
                'empresas' => $conta['empresas'],
                'bens' => $conta['bens'],
                'consultas' => $conta['consultas'],
            ];
        }, $documentos));
    }

    /**
     * Clientes, investigados e quadros já salvos que casam com o termo.
     *
     * Precedência ao deduplicar: investigação salva > cliente > investigado. É a ordem do que o
     * usuário reconhece — ver o mesmo CNPJ três vezes na lista, uma por tabela em que ele mora,
     * é ruído de implementação vazando para a tela.
     *
     * @return list<array<string,mixed>>
     */
    private function candidatosDaConta(int $userId, string $termo, string $digitos, int $limite): array
    {
        $curinga = '%'.str_replace(['%', '_'], ['\%', '\_'], $termo).'%';
        $porDocumento = strlen($digitos) >= 3 ? '%'.$digitos.'%' : null;
        $folhear = $termo === '';
        $itens = [];

        $casaDocumento = function ($query, string $coluna) use ($porDocumento) {
            if ($porDocumento === null) {
                return $query;
            }

            return $query->orWhereRaw("regexp_replace(coalesce({$coluna}, ''), '\\D', '', 'g') like ?", [$porDocumento]);
        };

        // Folhear não filtra: `ilike '%%'` casaria tudo, mas deixar a cláusula de lado é o que
        // permite ao Postgres usar o índice de `user_id` sozinho na carteira grande.
        $filtra = fn ($query, callable $condicao) => $folhear ? $query : $query->where($condicao);

        // Ordem de folhear é ALFABÉTICA: quem abre a lista para descobrir o que existe procura um
        // nome, não a última mexida. Na busca o critério continua sendo recência.
        $ordena = fn ($query, string $coluna) => $folhear
            ? $query->orderByRaw("lower(coalesce({$coluna}, '')) asc")
            : $query->orderByDesc('updated_at');

        foreach ($ordena(
            $filtra(
                Investigacao::doUsuario($userId),
                fn ($q) => $casaDocumento($q->where('nome', 'ilike', $curinga), 'alvo_documento'),
            ),
            'nome',
        )
            ->limit($limite)
            ->get() as $inv) {
            $doc = Documento::normalizar((string) $inv->alvo_documento) ?? '';

            // O atalho abre um DOCUMENTO. A diligência que ainda só tem nome não tem o que abrir —
            // entrar aqui geraria um atalho morto (`data-inv-atalho=""`) e ocuparia a chave vazia,
            // bloqueando as demais origens. Ela aparece na lista de quadros, logo abaixo.
            if ($doc === '') {
                continue;
            }

            $itens[$doc] ??= [
                'documento_digitos' => $doc,
                'documento_formatado' => $inv->alvoEhCpfMascarado()
                    ? (string) $inv->alvo_documento
                    : $this->grafo->documentoFormatado($inv->alvo_documento),
                'nome' => $inv->nome,
                'tipo_pessoa' => $inv->alvoEhCpfMascarado() || strlen($doc) === 11 ? 'PF' : 'PJ',
                'origem' => 'investigacao',
                'origem_rotulo' => 'Quadro já aberto',
                'investigacao_id' => $inv->id,
                'local' => null,
            ];
        }

        foreach ($ordena(
            $filtra(
                Cliente::where('user_id', $userId),
                fn ($q) => $casaDocumento(
                    $q->where('nome', 'ilike', $curinga)
                        ->orWhere('razao_social', 'ilike', $curinga)
                        ->orWhere('nome_fantasia', 'ilike', $curinga),
                    'clientes.documento',
                ),
            ),
            'clientes.razao_social',
        )
            ->limit($limite)
            ->get() as $cliente) {
            $doc = Documento::normalizar((string) $cliente->documento) ?? '';

            if ($doc === '' || isset($itens[$doc])) {
                continue;
            }

            $itens[$doc] = [
                'documento_digitos' => $doc,
                'documento_formatado' => $this->grafo->documentoFormatado($doc),
                'nome' => $cliente->nomeExibicao() ?: $doc,
                'tipo_pessoa' => strlen($doc) === 11 ? 'PF' : 'PJ',
                'origem' => 'cliente',
                'origem_rotulo' => 'Cliente seu',
                'investigacao_id' => null,
                'local' => trim(implode(' · ', array_filter([$cliente->municipio, $cliente->uf]))) ?: null,
            ];
        }

        foreach ($ordena(
            $filtra(
                Participante::where('user_id', $userId),
                fn ($q) => $casaDocumento(
                    $q->where('razao_social', 'ilike', $curinga)->orWhere('nome_fantasia', 'ilike', $curinga),
                    'participantes.documento',
                ),
            ),
            'participantes.razao_social',
        )
            ->limit($limite)
            ->get() as $participante) {
            $doc = Documento::normalizar((string) $participante->documento) ?? '';

            if ($doc === '' || isset($itens[$doc])) {
                continue;
            }

            $itens[$doc] = [
                'documento_digitos' => $doc,
                'documento_formatado' => $this->grafo->documentoFormatado($doc),
                'nome' => $participante->razao_social ?: $doc,
                'tipo_pessoa' => strlen($doc) === 11 ? 'PF' : 'PJ',
                'origem' => 'participante',
                'origem_rotulo' => 'Investigado guardado',
                'investigacao_id' => null,
                'local' => trim(implode(' · ', array_filter([$participante->municipio, $participante->uf]))) ?: null,
            ];
        }

        // Cada origem trouxe até `$limite` linhas; folhear precisa que as três se misturem por
        // NOME antes do corte, senão os 60 primeiros seriam sempre investigações e clientes e
        // nenhum investigado apareceria.
        if ($folhear) {
            uasort($itens, fn (array $a, array $b) => strcasecmp(
                (string) ($a['nome'] ?? ''),
                (string) ($b['nome'] ?? ''),
            ));
        }

        $itens = array_slice($itens, 0, $limite, true);
        $acervo = $this->acervoPorDocumento($userId, array_keys($itens));
        // Um documento pode casar pelo CADASTRO e ainda assim já ter quadro aberto sob outro
        // título — a investigação de `01540022838` chama-se "Lucia" e não casa com "devecchi".
        // Sem esta segunda passada a lista ofereceria "abrir" o que já está aberto.
        $quadros = Investigacao::doUsuario($userId)
            ->whereIn('alvo_documento', array_keys($itens))
            ->orderBy('updated_at')
            ->pluck('id', 'alvo_documento')
            ->all();

        return array_values(array_map(function (array $item) use ($acervo, $quadros) {
            $conta = $acervo[$item['documento_digitos']] ?? ['empresas' => 0, 'bens' => 0, 'consultas' => 0];
            $quadro = $item['investigacao_id'] ?? ($quadros[$item['documento_digitos']] ?? null);

            return array_merge($item, [
                'investigacao_id' => $quadro,
                'empresas' => $conta['empresas'],
                'bens' => $conta['bens'],
                'consultas' => $conta['consultas'],
            ]);
        }, $itens));
    }

    /**
     * Abre (ou reabre) o canvas de um documento ou de uma identidade provisória mascarada.
     *
     * CPF completo continua desenhando apenas o acervo da conta. CNPJ pode completar lacunas da
     * ficha pela leitura pública cacheada; máscara + nome lê o snapshot local da RFB, sem chamada
     * externa nem cadastro, e todas as relações nascem como `INDICIO`.
     */
    public function criar(Request $request)
    {
        if (! Auth::check()) {
            return response()->json(['success' => false, 'error' => 'Não autenticado.'], 401);
        }

        if (! BuscaBens::liberada()) {
            return response()->json(['success' => false, 'error' => 'Produto ainda não liberado.'], 403);
        }

        $minFinalidade = (int) config('advocacia.sensivel.finalidade_min', 10);

        // 🔴 O tipo é DECLARADO pela tela, não adivinhado aqui. "JOAO SILVA" digitado no campo pode
        // ser um nome ou um documento mal colado, e deduzir erraria justamente no caso que importa:
        // abrir uma diligência sem documento é decisão do usuário, não inferência do parser.
        $alvoTipoPedido = (string) $request->input('alvo_tipo', '');
        $porNome = in_array($alvoTipoPedido, [Investigacao::ALVO_NOME, Investigacao::ALVO_RAZAO_SOCIAL], true);

        if ($porNome) {
            return $this->criarPorNome($request, $alvoTipoPedido);
        }

        // Mesma regra do bloco acima, pelo mesmo motivo: a semente é DECLARADA pela tela. Um
        // texto com `@` é quase sempre um e-mail, mas "quase sempre" não é base para abrir uma
        // diligência que vai cobrar uma consulta contra ele.
        if (in_array($alvoTipoPedido, Investigacao::ALVOS_SEMENTE, true)) {
            return $this->criarPorSemente($request, $alvoTipoPedido);
        }

        $validated = $request->validate([
            'documento' => 'required|string|max:20',
            'nome' => 'nullable|string|max:200',
            // Opcional, mas recomendado: é exatamente o campo que `cadastro_pf` e a CND Federal
            // exigem depois. Informado aqui, o usuário não topa com "informe a data de nascimento"
            // na primeira fonte que tentar comprar.
            'nascimento' => 'nullable|date_format:Y-m-d|before:today|after:1900-01-01',
            // Finalidade LGPD da DILIGÊNCIA, declarada uma vez. Só o CPF exige — pessoa jurídica
            // não é titular de dado pessoal.
            'finalidade' => 'nullable|string|max:2000',
        ], [
            'nascimento.date_format' => 'Informe a data de nascimento no formato AAAA-MM-DD.',
            'nascimento.before' => 'A data de nascimento precisa estar no passado.',
        ]);

        $entrada = trim($validated['documento']);
        $mascara = ParticipacaoSocietaria::normalizarMascara($entrada);
        $nomeAlvo = trim((string) ($validated['nome'] ?? ''));
        $alvoTipo = $mascara !== null
            ? Investigacao::ALVO_CPF_MASCARADO
            : Investigacao::ALVO_DOCUMENTO;
        $documento = $mascara ?? (Documento::normalizar($entrada) ?? '');
        $nomeCanonico = $mascara !== null ? NomeCanonico::normalizar($nomeAlvo) : null;

        if (str_contains($entrada, '*') && $mascara === null) {
            return response()->json([
                'success' => false,
                'campo' => 'documento',
                'error' => 'Informe a máscara como ***123456**: exatamente os 6 dígitos publicados pela Receita.',
            ], 422);
        }

        if ($mascara !== null && ($nomeCanonico === null || mb_strlen($nomeCanonico) < 5)) {
            return response()->json([
                'success' => false,
                'campo' => 'nome',
                'error' => 'Para pesquisar um CPF mascarado, informe o nome civil completo do alvo.',
            ], 422);
        }

        if ($mascara === null && ! $this->grafo->documentoValido($documento)) {
            return response()->json([
                'success' => false,
                'campo' => 'documento',
                'error' => $this->recusaDeDocumento($documento),
            ], 422);
        }

        $user = Auth::user();

        // Reabrir o mesmo documento não cria uma segunda investigação: o layout que o usuário
        // arrumou é o trabalho dele, e duplicar silenciosamente o faria perder o canvas anterior
        // sem nenhum aviso na tela.
        $investigacao = Investigacao::doUsuario($user->id)
            ->where('alvo_tipo', $alvoTipo)
            ->where('alvo_documento', $documento)
            ->when(
                $mascara !== null,
                fn ($query) => $query->where('alvo_nome_canonico', $nomeCanonico),
            )
            ->orderByDesc('updated_at')
            ->first();

        // O dump local carrega somente `Socios*.zip`; a razão social oficial mora em
        // `Empresas*.zip`, que não é importado. Para CNPJ ainda sem nome no acervo, reaproveitamos
        // a leitura pública cacheada do Minha Receita. Ela não cria alvo, consulta ou cobrança.
        $alvo = $mascara === null
            ? ($this->grafo->alvosPorDocumento($user->id, [$documento])[$documento] ?? null)
            : null;
        $nomeAutomatico = null;
        $nomeDoAcervo = trim((string) ($alvo['nome'] ?? ''));
        $alvoClienteId = ($alvo['tipo'] ?? null) === 'cliente' ? (int) $alvo['id'] : null;

        if ($mascara === null
            && strlen($documento) === 14
            && $nomeAlvo === ''
            && $nomeDoAcervo === ''
            && ($investigacao === null || $this->nomeEhApenasDocumento($investigacao->nome, $documento))) {
            $nomeAutomatico = $this->nomeCnpjPublico($documento);
        }

        // Investigações antigas nascidas com o CNPJ como título ganham a razão oficial quando o
        // usuário as reabre. Nome realmente escolhido pelo usuário nunca é sobrescrito.
        if ($investigacao && ($nomeAutomatico !== null || (! $investigacao->alvo_cliente_id && $alvoClienteId))) {
            $investigacao->forceFill(array_filter([
                'nome' => $nomeAutomatico,
                'alvo_cliente_id' => $investigacao->alvo_cliente_id ?: $alvoClienteId,
            ], fn ($valor) => $valor !== null))->save();
        }

        // ── O alvo vira Cliente na abertura (2026-08-26) ────────────────────────────────────
        //
        // Antes, `criar()` só LIGAVA um cliente pré-existente: quem investigava um documento novo
        // abria o quadro e o alvo não existia em lugar nenhum da conta. Guardar era um clique a
        // mais, dentro do canvas, que quase ninguém dava — e sem a raiz guardada o `resolverAlvo`
        // recusa salvar qualquer relacionado ("Guarde primeiro o alvo principal"). O caso inteiro
        // ficava preso atrás de um passo invisível.
        //
        // 🔴 As duas exigências abaixo só valem para a investigação NOVA. Reabrir um quadro antigo
        // nunca passa a pedir nada: quem abriu antes da regra não pode ser barrado pela regra.
        $novaInvestigacao = $investigacao === null;
        $finalidadeInformada = trim((string) ($validated['finalidade'] ?? ''));

        // 🔴 A data de nascimento é guardada ANTES de qualquer recusa desta rota.
        //
        // `GuardarRaizComoCliente` também a guarda, e de propósito: ele é chamado por caminhos que
        // não passam por aqui (`definirAlvo`, promoção de raiz só-nome). Mas a recusa por
        // finalidade, logo abaixo, devolve 422 sem sequer chegar na action — e levava junto a data
        // que o usuário tinha acabado de digitar. Ele corrige a finalidade, reenvia, e a data ainda
        // está no campo; desiste e abre sem nome, e ela sumiu. O card da `Ficha da pessoa` pedia de
        // novo, no canvas, um dado que já tinha sido digitado uma tela atrás.
        //
        // Guardar não cadastra ninguém: `priv_cpf_cadastro` é perfil do CPF, e o CPF é o alvo que a
        // pessoa acabou de digitar. As guardas abaixo continuam valendo para o CADASTRO.
        if ($mascara === null && strlen($documento) === 11 && ($validated['nascimento'] ?? '') !== '') {
            $this->identidadesPf->lembrarIdentidade($documento, ['birthdate' => $validated['nascimento']]);
        }

        // ⚠️ ABRIR NÃO EXIGE CADASTRO (2026-08-28).
        //
        // Até aqui, CPF novo sem nome era recusado com 422: quem tinha só o documento — o caso mais
        // comum de quem recebe uma intimação — parava na porta. Mas abrir não consulta, não cobra e
        // não trata dado pessoal nenhum: o quadro só relê o acervo da conta e o snapshot público da
        // RFB. Cobrar cadastro ali era cobrar o preço (atrito no passo 1) por um benefício que só
        // aparece muito depois. O caminho "quadro aberto SEM cliente, com motivo declarado" já
        // existia e já rodava para o CNPJ sem razão social; agora o CPF usa o mesmo.
        //
        // Sem nome, `GuardarRaizComoCliente` recusa sozinho com `MOTIVO_NOME` e o canvas mostra o
        // alvo com cadastro pendente — o formulário "Guardar alvo principal" do painel do nó é o
        // mesmo de sempre, com nome e finalidade.
        //
        // 🔴 A finalidade continua barrando, mas só onde o CADASTRO vai de fato acontecer: nome
        // digitado é intenção declarada de guardar o alvo agora, e guardar PF é tratar dado
        // pessoal. Deixar passar aqui abriria o quadro e engoliria o cadastro em silêncio
        // (`MOTIVO_FINALIDADE`), que é pior que o 422: o usuário digitou o nome justamente para
        // cadastrar. Mascarado nunca vira cliente (a RFB publica 6 dígitos), e CPF que JÁ é cliente
        // ou participante desta conta não trata nada de novo — nenhum dos dois é barrado.
        if ($novaInvestigacao
            && $mascara === null
            && strlen($documento) === 11
            && $nomeAlvo !== ''
            && $alvo === null
            && mb_strlen($finalidadeInformada) < $minFinalidade) {
            return response()->json([
                'success' => false,
                'campo' => 'finalidade',
                'error' => "Descreva a finalidade desta investigação (mínimo de {$minFinalidade} caracteres). "
                    .'A lei exige finalidade declarada para guardar o alvo como cliente. '
                    .'Prefere abrir agora? Deixe o nome em branco, o quadro abre com o cadastro pendente.',
                'base_legal' => config('advocacia.sensivel.base_legal'),
            ], 422);
        }

        if ($novaInvestigacao) {
            if (Investigacao::doUsuario($user->id)->count() >= self::MAX_POR_USUARIO) {
                return response()->json([
                    'success' => false,
                    'error' => 'Limite de '.self::MAX_POR_USUARIO.' investigações salvas. Exclua uma para abrir outra.',
                ], 422);
            }

            $investigacao = Investigacao::create([
                'user_id' => $user->id,
                'alvo_cliente_id' => $alvoClienteId,
                'nome' => $mascara !== null
                    ? mb_substr($nomeAlvo, 0, 120)
                    : (mb_substr($nomeAlvo, 0, 120)
                        ?: ($nomeDoAcervo ?: ($nomeAutomatico ?? $this->grafo->documentoFormatado($documento)))),
                'alvo_tipo' => $alvoTipo,
                'alvo_documento' => $documento,
                'alvo_nome' => $mascara !== null ? $nomeAlvo : null,
                'alvo_nome_canonico' => $nomeCanonico,
                // Declaração não se sobrescreve (mesma regra do endpoint `/finalidade`): ela é
                // trilha, e trilha reescrita deixa de servir para o que existe.
                'finalidade_lgpd' => $finalidadeInformada !== '' ? $finalidadeInformada : null,
                'grafo' => null,
            ]);
        }

        $nomeRaiz = trim($nomeAlvo) ?: ($nomeDoAcervo ?: (string) $nomeAutomatico);
        $this->acervo->ligarAlvo($investigacao, $nomeRaiz, automatico: ! $novaInvestigacao);
        $guarda = $this->guardarRaiz->execute($user, $investigacao, $nomeRaiz, $validated['nascimento'] ?? null);

        return response()->json([
            'success' => true,
            'id' => $investigacao->id,
            'url' => '/app/investigacao/'.$investigacao->id,
            // O cadastro é consequência da abertura, nunca condição dela: motivo preenchido é
            // quadro aberto SEM cliente, e a tela precisa poder dizer por quê em vez de deixar o
            // usuário descobrir na primeira vez que tentar guardar um relacionado.
            'cliente' => $guarda['cliente'] === null ? null : [
                'id' => $guarda['cliente']->id,
                'nome' => $guarda['cliente']->nome,
                'criado' => $guarda['criado'],
            ],
            'cliente_motivo' => $guarda['motivo'],
        ]);
    }

    /**
     * Abre uma diligência que ainda não tem documento: só o nome da pessoa ou a razão social.
     *
     * É como o cliente costuma chegar — com a intimação, a inicial ou o nome dito no telefone. Até
     * aqui o campo de abertura exigia CPF, CNPJ ou máscara, e quem só tinha o nome parava ali: a
     * busca-viva só varre o acervo da própria conta, então alvo que ainda não é seu não existia.
     *
     * 🔴 **Nada é consultado, nada é cobrado e ninguém é cadastrado nesta rota.** O quadro nasce
     * com uma raiz provisória (`GrafoService::derivarSomenteNome`) e o passo que descobre o
     * documento é explícito, no canvas — pago para pessoa (bot), local para empresa (dump da RFB).
     */
    private function criarPorNome(Request $request, string $alvoTipo): JsonResponse
    {
        $user = Auth::user();
        $pj = $alvoTipo === Investigacao::ALVO_RAZAO_SOCIAL;
        $minFinalidade = (int) config('advocacia.sensivel.finalidade_min', 10);

        $validated = $request->validate([
            // Duas palavras, a mesma exigência do comando de nome do bot: com uma só, tanto a
            // busca paga quanto a varredura do dump devolvem meio país e queimam a chamada.
            'nome' => ['required', 'string', 'min:5', 'max:200', 'regex:/\S+\s+\S+/'],
            'finalidade' => 'nullable|string|max:2000',
        ], [
            'nome.required' => $pj
                ? 'Informe a razão social da empresa.'
                : 'Informe o nome completo da pessoa.',
            'nome.regex' => $pj
                ? 'Informe a razão social completa: pelo menos duas palavras.'
                : 'Informe o nome completo: pelo menos duas palavras.',
        ]);

        $nome = trim($validated['nome']);
        $nomeCanonico = NomeCanonico::normalizar($nome);
        $finalidade = trim((string) ($validated['finalidade'] ?? ''));

        if ($nomeCanonico === '') {
            return response()->json([
                'success' => false,
                'campo' => 'nome',
                'error' => 'Informe um nome que a origem consiga pesquisar.',
            ], 422);
        }

        // ⚠️ PESSOA exige finalidade JÁ NA ABERTURA, e aqui a régua é diferente da do CPF: lá ela
        // guarda o cadastro, aqui ela guarda a BUSCA. O único passo seguinte de um alvo só-nome de
        // pessoa é pesquisar dado pessoal a partir de dado pessoal, e a declaração é pré-requisito
        // dele (`buscarCpf` recusa sem ela). Deixar para depois só empurraria a mesma pergunta
        // para o primeiro clique dentro do quadro. Empresa não pede: PJ não é titular de dado
        // pessoal, e a busca dela é leitura de base pública local.
        if (! $pj && mb_strlen($finalidade) < $minFinalidade) {
            return response()->json([
                'success' => false,
                'campo' => 'finalidade',
                'error' => "Descreva a finalidade desta investigação (mínimo de {$minFinalidade} caracteres). "
                    .'A lei exige finalidade declarada para pesquisar uma pessoa pelo nome.',
                'base_legal' => config('advocacia.sensivel.base_legal'),
            ], 422);
        }

        // Reabrir o mesmo nome não cria um segundo quadro, pela mesma razão do documento: o layout
        // que o usuário arrumou é o trabalho dele. A chave é (tipo, nome canônico) — `MARIA SILVA`
        // pessoa e `MARIA SILVA LTDA` empresa são diligências diferentes.
        $investigacao = Investigacao::doUsuario($user->id)
            ->where('alvo_tipo', $alvoTipo)
            ->where('alvo_nome_canonico', $nomeCanonico)
            ->orderByDesc('updated_at')
            ->first();

        if (! $investigacao) {
            if (Investigacao::doUsuario($user->id)->count() >= self::MAX_POR_USUARIO) {
                return response()->json([
                    'success' => false,
                    'error' => 'Limite de '.self::MAX_POR_USUARIO.' investigações salvas. Exclua uma para abrir outra.',
                ], 422);
            }

            $investigacao = Investigacao::create([
                'user_id' => $user->id,
                'nome' => mb_substr($nome, 0, 120),
                'alvo_tipo' => $alvoTipo,
                // 🔴 NULO de propósito. A coluna virou nullable para este caso; preenchê-la com
                // string vazia faria o alvo passar por `alvoTemDocumento()` e o quadro tentaria
                // derivar uma rede a partir de nada.
                'alvo_documento' => null,
                'alvo_nome' => $nome,
                'alvo_nome_canonico' => $nomeCanonico,
                'finalidade_lgpd' => $finalidade !== '' ? $finalidade : null,
                'grafo' => null,
            ]);
        }

        return response()->json([
            'success' => true,
            'id' => $investigacao->id,
            'url' => '/app/investigacao/'.$investigacao->id,
            // Sem documento não há cadastro possível — e a tela diz isso em vez de deixar o
            // usuário descobrir no primeiro relacionado que tentar guardar.
            'cliente' => null,
            'cliente_motivo' => GuardarRaizComoCliente::MOTIVO_SO_NOME,
        ]);
    }

    /**
     * Abre uma diligência que começa por um E-MAIL, um TELEFONE ou uma PLACA.
     *
     * É a ponta solta do caso: o endereço no cabeçalho da petição, o número que ligou, a placa
     * anotada na portaria. Nenhum dos três leva a documento nenhum sozinho, e até aqui o campo de
     * abertura só aceitava CPF, CNPJ, máscara ou nome — quem tinha só isso parava na porta.
     *
     * 🔴 **Nada é consultado, nada é cobrado e ninguém é cadastrado nesta rota.** O quadro nasce
     * com uma raiz provisória e o passo pago é explícito, no `/alvo/resolver`. Abrir e resolver
     * acontecem no mesmo clique da tela, mas são duas rotas — é o que faz a busca falhar sem
     * desfazer a abertura.
     *
     * ⚠️ **Finalidade é exigida na abertura, nas TRÊS.** A régua é a do alvo só-nome de pessoa: o
     * único passo seguinte é pesquisar dado pessoal a partir de dado pessoal, e a declaração é
     * pré-requisito dele. Inclusive a placa — o que ela devolve é o CPF e o nome de quem é dono
     * do carro, que é dado pessoal por qualquer leitura.
     */
    private function criarPorSemente(Request $request, string $alvoTipo): JsonResponse
    {
        $user = Auth::user();
        $comando = $this->resolverSemente->comandoDe($alvoTipo);
        $minFinalidade = (int) config('advocacia.sensivel.finalidade_min', 10);

        $validated = $request->validate([
            'semente' => 'required|string|max:120',
            'finalidade' => 'nullable|string|max:2000',
        ]);

        // 🔴 Recusar aqui é de graça; recusar depois custa consulta do plano do bot. É a mesma
        // normalização que a fonte usa, no MESMO objeto — telefone vai sem parêntese, placa sem
        // hífen, e-mail em caixa baixa.
        $semente = $comando->normalizar((string) $validated['semente']);

        if ($semente === null) {
            return response()->json([
                'success' => false,
                'campo' => 'semente',
                'error' => $comando->rotulo().': '.$comando->exigencia(),
            ], 422);
        }

        $finalidade = trim((string) ($validated['finalidade'] ?? ''));

        if (mb_strlen($finalidade) < $minFinalidade) {
            return response()->json([
                'success' => false,
                'campo' => 'finalidade',
                'error' => "Descreva a finalidade desta investigação (mínimo de {$minFinalidade} caracteres). "
                    .'A lei exige finalidade declarada para descobrir a quem pertence '
                    .mb_strtolower($comando->rotulo()).'.',
                'base_legal' => config('advocacia.sensivel.base_legal'),
            ], 422);
        }

        // Reabrir a mesma semente não cria um segundo quadro: o layout arrumado é o trabalho do
        // usuário. A chave é (tipo, semente normalizada) — o mesmo e-mail e a mesma placa são
        // diligências diferentes, e a normalização é o que impede `ABC-1234` e `abc1234` de
        // abrirem dois quadros do mesmo carro.
        $investigacao = Investigacao::doUsuario($user->id)
            ->where('alvo_tipo', $alvoTipo)
            ->where('alvo_semente', $semente)
            ->orderByDesc('updated_at')
            ->first();

        if (! $investigacao) {
            if (Investigacao::doUsuario($user->id)->count() >= self::MAX_POR_USUARIO) {
                return response()->json([
                    'success' => false,
                    'error' => 'Limite de '.self::MAX_POR_USUARIO.' investigações salvas. Exclua uma para abrir outra.',
                ], 422);
            }

            $investigacao = Investigacao::create([
                'user_id' => $user->id,
                'nome' => mb_substr($comando->rotulo().' '.$this->sementeFormatada($alvoTipo, $semente), 0, 120),
                'alvo_tipo' => $alvoTipo,
                // NULO de propósito, como no alvo só-nome: preenchido com string vazia o alvo
                // passaria por `alvoTemDocumento()` e o quadro tentaria derivar rede a partir de
                // nada.
                'alvo_documento' => null,
                'alvo_nome' => null,
                'alvo_nome_canonico' => null,
                'alvo_semente' => $semente,
                'finalidade_lgpd' => $finalidade,
                'grafo' => null,
            ]);
        }

        return response()->json([
            'success' => true,
            'id' => $investigacao->id,
            'url' => '/app/investigacao/'.$investigacao->id,
            'semente' => $semente,
            'semente_formatada' => $this->sementeFormatada($alvoTipo, $semente),
            // Sem documento não há cadastro possível, e a tela diz isso em vez de deixar o
            // usuário descobrir no primeiro relacionado que tentar guardar.
            'cliente' => null,
            'cliente_motivo' => GuardarRaizComoCliente::MOTIVO_SO_NOME,
        ]);
    }

    /**
     * Descobre de QUEM é o e-mail, o telefone ou a placa que abriu a diligência.
     *
     * Irmã de `buscarAlvoPorNome`, com o mesmo payload (`candidatos` + `definido`) para a tela ser
     * uma só. A diferença que importa está no serviço, e é a força do indício de cada semente:
     * placa e telefone promovem o candidato único; **e-mail nunca promove**, porque a origem
     * devolve associação e não titularidade — medido em 2026-08-27, com um endereço pessoal
     * conhecido voltando a pessoa errada.
     *
     * 🔴 **Rota PAGA, e o preço vem do catálogo, não da tabela do bot.** `precoDe()` passa pela
     * escada de plano, pelo override do admin e pela inclusão no plano — que devolve R$ 0,00. A
     * resposta manda o número que SAIU do saldo; a tela escreve o rótulo com ele.
     */
    public function resolverAlvo(Request $request, int $id): JsonResponse
    {
        if (! Auth::check()) {
            return response()->json(['success' => false, 'error' => 'Não autenticado.'], 401);
        }

        if (! BuscaBens::liberada()) {
            return response()->json(['success' => false, 'error' => 'Produto ainda não liberado.'], 403);
        }

        $user = Auth::user();
        $investigacao = Investigacao::doUsuario($user->id)->whereKey($id)->first();

        if (! $investigacao) {
            return response()->json(['success' => false, 'error' => 'Investigação não encontrada.'], 404);
        }

        if (! $investigacao->alvoEhSemente()) {
            return response()->json([
                'success' => false,
                'error' => 'Esta investigação não começou por um e-mail, telefone ou placa.',
            ], 422);
        }

        $tipo = (string) $investigacao->alvo_tipo;

        // Dado pessoal a partir de dado pessoal: a declaração é pré-requisito, e a abertura já a
        // exige. Um quadro antigo sem ela (ou aberto por outro caminho) para aqui em vez de gastar.
        if ($investigacao->finalidadeDeclarada() === null) {
            return response()->json([
                'success' => false,
                'error' => 'Declare a finalidade desta investigação antes de buscar dados pessoais.',
            ], 422);
        }

        if (! $this->resolverSemente->ligada($tipo)) {
            return response()->json([
                'success' => false,
                'error' => 'Esta busca está temporariamente indisponível.',
            ], 503);
        }

        $validated = $request->validate([
            'idempotency_key' => 'required|string|min:16|max:80',
            'preco_confirmado' => 'nullable|numeric|min:0',
        ]);

        try {
            $resultado = $this->resolverSemente->executar(
                $user, $investigacao, $validated['idempotency_key'],
                precoConfirmado: $validated['preco_confirmado'] ?? null,
            );
        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            report($e);

            return response()->json(['success' => false, 'error' => $e->getMessage()], 503);
        }

        $candidatos = $resultado['candidatos'];

        // 🔴 Promoção automática só onde a origem NOMEIA um dono, e só quando ela nomeia um só.
        // Placa com proprietário diferente do possuidor (leasing, alienação fiduciária) cai aqui
        // com dois candidatos e a escolha volta para quem sabe do caso.
        $definido = null;
        $confirmar = count($candidatos) === 1
            ? $this->resolverSemente->motivoParaConfirmar($tipo, $candidatos[0])
            : null;

        if (count($candidatos) === 1 && $this->resolverSemente->promoveSozinha($tipo, $candidatos[0])) {
            $definido = $this->promoverAlvo(
                $user,
                $investigacao,
                (string) $candidatos[0]['documento'],
                $candidatos[0]['nome'] ?? null,
                $candidatos[0]['nascimento_iso'] ?? null,
            );
        }

        return response()->json([
            'success' => true,
            'preco' => $resultado['preco'],
            'oferta' => $this->precoFonteParaTela($this->resolverSemente->chaveFonteDe($tipo)),
            'status' => $candidatos === [] ? 'nada_consta' : 'encontrado',
            'total_origem' => $resultado['total_origem'],
            'candidatos' => $candidatos,
            // O que veio junto e não é candidato: endereço da linha, dados do veículo. A tela
            // mostra antes da escolha — é com isso que o usuário reconhece o caso dele.
            'contexto' => $resultado['contexto'],
            'definido' => $definido,
            // ⚠️ A ressalva do e-mail é do payload, não da tela: quem consome esta rota por outro
            // caminho (e o dossiê é um deles) precisa dela junto do dado, nunca ao lado.
            'aviso' => match (true) {
                $tipo === Investigacao::ALVO_EMAIL && $candidatos !== [] => 'A origem não declara COMO ligou o endereço a cada cadastro: endereço compartilhado, '
                    .'formulário preenchido por terceiro e dado antigo produzem o mesmo registro. '
                    .'Nenhum dos nomes é apontado como titular do e-mail, confira antes de adotar um como alvo.',
                $confirmar !== null => $confirmar,
                default => null,
            },
        ]);
    }

    /** O identificador como gente lê: telefone com DDD entre parênteses, placa com hífen. */
    /**
     * A recusa fala do NÚMERO que a pessoa digitou, não do catálogo do que a tela aceita.
     *
     * "Informe um CPF completo, um CPF mascarado ou um CNPJ válido" é verdadeiro e inútil para
     * quem colou onze dígitos: o defeito está no dígito verificador, e a frase genérica manda
     * reler a regra em vez de conferir o número. Foi o que sobrou depois que `669.996.722-08`
     * deixou de ser lido como telefone — a tela precisa dizer POR QUE aquele CPF não passou.
     */
    private function recusaDeDocumento(string $documento): string
    {
        $tamanho = strlen($documento);

        if ($tamanho === 11) {
            return 'CPF '.Cpf::formatar($documento).' inválido: os dígitos verificadores não conferem. '
                .'Confira os números, ou use a máscara ***123456** se você só tem os 6 dígitos publicados pela Receita.';
        }

        if ($tamanho === 14) {
            return 'CNPJ '.Cnpj::formatar($documento).' inválido: os dígitos verificadores não conferem. Confira os números.';
        }

        // Comprimento errado é o caso em que dizer QUANTOS dígitos chegaram resolve sozinho:
        // quase sempre falta ou sobra um do copiar-e-colar.
        $tem = $tamanho > 0
            ? ' Você digitou '.$tamanho.($tamanho === 1 ? ' dígito.' : ' dígitos.')
            : '';

        return 'Informe um CPF (11 dígitos), um CNPJ (14 dígitos) ou um CPF mascarado (***123456**).'.$tem;
    }

    private function sementeFormatada(string $alvoTipo, string $semente): string
    {
        if ($alvoTipo === Investigacao::ALVO_TELEFONE && preg_match('/^(\d{2})(\d{4,5})(\d{4})$/', $semente, $m)) {
            return "({$m[1]}) {$m[2]}-{$m[3]}";
        }

        if ($alvoTipo === Investigacao::ALVO_PLACA && preg_match('/^([A-Z]{3})(.{4})$/', $semente, $m)) {
            return "{$m[1]}-{$m[2]}";
        }

        return $semente;
    }

    /**
     * Gate e preço de cada semente, para o modal de abertura.
     *
     * 🔴 O preço sai do CATÁLOGO com o comprador em mãos, e não de `config('telegram.skynet.precos')`:
     * é o mesmo número que o `ResolverAlvoPorSemente` vai debitar, passando pela escada de plano e
     * pela inclusão no plano. Número exibido divergindo do cobrado é dívida — e uma fonte que
     * virou grátis mostraria R$ 1,00 na tela e não cobraria nada, que é a mesma divergência ao
     * contrário.
     *
     * @return array<string, array{disponivel: bool, preco: float, preco_cheio: float, incluso_no_plano: bool, rotulo: string}>
     */
    private function sementesParaATela(): array
    {
        $userId = Auth::id();
        $sementes = [];

        foreach (Investigacao::ALVOS_SEMENTE as $tipo) {
            $chave = $this->resolverSemente->chaveFonteDe($tipo);
            $sementes[$tipo] = $this->ofertaDescoberta($chave, $this->resolverSemente->ligada($tipo), $userId)
                + ['rotulo' => $this->resolverSemente->comandoDe($tipo)->rotulo()];
        }

        return $sementes;
    }

    /**
     * Procura o DOCUMENTO da raiz que nasceu só com o nome — e conclui quando não há o que perguntar.
     *
     * Dois caminhos, e eles não se parecem — é por isso que `alvo_tipo` distingue pessoa de
     * empresa desde a abertura:
     *
     * | Alvo | Origem | Custo | O que volta |
     * |---|---|---|---|
     * | pessoa (`nome`) | bot, `/nome` | catálogo por plano (R$ 0 no Corporativo) | CPF, nascimento e sexo de cada homônimo |
     * | empresa (`razao_social`) | dump local da RFB | **R$ 0** | CNPJ inteiro das empresas com aquela razão social |
     *
     * 🔴 **Resultado ÚNICO é promovido aqui mesmo** (2026-08-26), e a resposta volta com `definido`
     * preenchido — o mesmo payload de `definirAlvo`, sem segunda cobrança. Antes a lista de um item
     * só ainda exigia um clique de confirmação: uma pergunta sem alternativa, feita depois de a
     * busca já ter sido paga, que deixava o quadro parado a um passo do fim. Com dois ou mais
     * candidatos nada é decidido — aí a escolha é do usuário, em `definirAlvo`, e ela é real.
     *
     * ⚠️ A promoção anda em UM sentido só, como toda promoção de alvo: quem se arrepende abre
     * outra diligência, porque o quadro é montado em cima do documento.
     */
    public function buscarAlvoPorNome(Request $request, int $id): JsonResponse
    {
        if (! Auth::check()) {
            return response()->json(['success' => false, 'error' => 'Não autenticado.'], 401);
        }

        if (! BuscaBens::liberada()) {
            return response()->json(['success' => false, 'error' => 'Produto ainda não liberado.'], 403);
        }

        $user = Auth::user();
        $investigacao = Investigacao::doUsuario($user->id)->whereKey($id)->first();

        if (! $investigacao) {
            return response()->json(['success' => false, 'error' => 'Investigação não encontrada.'], 404);
        }

        if (! $investigacao->alvoEhNome()) {
            return response()->json([
                'success' => false,
                'error' => 'Esta investigação já tem um documento como alvo.',
            ], 422);
        }

        $nome = $investigacao->nomeDoAlvo();

        // ── Empresa: leitura da base local. Grátis, e por isso sem idempotência nem estorno.
        if ($investigacao->alvo_tipo === Investigacao::ALVO_RAZAO_SOCIAL) {
            $resultado = $this->participacoes->buscarEmpresasPorRazaoSocial($nome);

            $candidatos = array_map(fn (array $e) => [
                'documento' => $e['cnpj'],
                'documento_formatado' => $this->grafo->documentoFormatado($e['cnpj']),
                'nome' => $e['razao_social'],
            ], $resultado['empresas']);

            return response()->json([
                'success' => true,
                'tipo_pessoa' => 'PJ',
                'preco' => 0.0,
                'status' => $resultado['status'],
                'competencia' => $resultado['competencia'],
                'candidatos' => $candidatos,
                'definido' => count($candidatos) === 1
                    ? $this->promoverAlvo($user, $investigacao, $candidatos[0]['documento'], $candidatos[0]['nome'], null)
                    : null,
                // ⚠️ A cobertura é PARCIAL e a tela precisa dizer: o arquivo de sócios só conhece
                // a empresa que é SÓCIA de outra. Silenciar isso faria "nada consta" parecer
                // "esta empresa não existe".
                'aviso' => 'A base da Receita usada aqui lista apenas empresas que participam do '
                    .'quadro societário de outras. Empresa que não é sócia de ninguém não aparece, '
                    .'nesse caso, informe o CNPJ direto.',
            ]);
        }

        // ── Pessoa: consulta PAGA ao bot.
        if ($investigacao->finalidadeDeclarada() === null) {
            return response()->json([
                'success' => false,
                'error' => 'Declare a finalidade desta investigação antes de buscar dados pessoais.',
            ], 422);
        }

        if (! $this->buscaCpfPorNomeLigada()) {
            return response()->json([
                'success' => false,
                'error' => 'A busca de CPF por nome está temporariamente indisponível.',
            ], 503);
        }

        $validated = $request->validate([
            'idempotency_key' => 'required|string|min:16|max:80',
            'preco_confirmado' => 'nullable|numeric|min:0',
        ]);

        try {
            // 🔴 Máscara NULA: aqui não há dígito publicado para filtrar. O serviço é o mesmo do nó
            // mascarado de propósito — débito, estorno, trava e idempotência num caminho só.
            $resultado = $this->buscarCpfPorNome->executar(
                $user,
                $investigacao,
                $nome,
                null,
                $validated['idempotency_key'],
                precoConfirmado: $validated['preco_confirmado'] ?? null,
            );
        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            report($e);

            return response()->json(['success' => false, 'error' => $e->getMessage()], 503);
        }

        $candidatos = array_map(fn (array $c) => [
            'documento' => $c['cpf'],
            'documento_formatado' => $c['cpf_formatado'],
            'nome' => $c['nome'],
            // A origem devolve `d/m/Y`, que é o que a tela MOSTRA; `definirAlvo` valida
            // `Y-m-d`. Mandar as duas evita o front reparsear data pt-BR no navegador — que é
            // exatamente onde `new Date('10/04/1959')` leria abril como dia.
            'nascimento' => $c['nascimento'],
            'nascimento_iso' => DataBr::parse($c['nascimento'] ?? null)?->format('Y-m-d'),
            'sexo' => $c['sexo'],
        ], $resultado['candidatos']);

        return response()->json([
            'success' => true,
            'tipo_pessoa' => 'PF',
            'preco' => $resultado['preco'],
            'oferta' => $this->precoFonteParaTela('busca_cpf_por_nome'),
            'status' => $candidatos === [] ? 'nada_consta' : 'encontrado',
            'total_origem' => $resultado['total_origem'],
            'candidatos' => $candidatos,
            // 🔴 A data de nascimento vai junto DE PROPÓSITO: ela veio de graça na mesma resposta e
            // é o campo que a `cadastro_pf` e a CND Federal exigem depois. Promover sem ela faria o
            // usuário pagar a busca, ganhar o CPF e ainda assim topar com "informe o nascimento" na
            // fonte seguinte — com o dado na mão, uma tela atrás.
            'definido' => count($candidatos) === 1
                ? $this->promoverAlvo(
                    $user,
                    $investigacao,
                    $candidatos[0]['documento'],
                    $candidatos[0]['nome'],
                    $candidatos[0]['nascimento_iso'],
                )
                : null,
        ]);
    }

    /**
     * Promove a raiz só-nome ao documento escolhido: a investigação passa a ser uma diligência
     * comum, e o alvo vira Cliente pelo MESMO escritor da abertura.
     *
     * 🔴 Só anda em UM sentido. Investigação que já tem documento não é reapontada por aqui — o
     * quadro inteiro (layout, notas, vínculos manuais, consultas pagas) foi montado em cima
     * daquele alvo, e trocá-lo por baixo transformaria o trabalho salvo em legenda de outra
     * pessoa. Alvo diferente é investigação diferente.
     */
    public function definirAlvo(Request $request, int $id): JsonResponse
    {
        if (! Auth::check()) {
            return response()->json(['success' => false, 'error' => 'Não autenticado.'], 401);
        }

        if (! BuscaBens::liberada()) {
            return response()->json(['success' => false, 'error' => 'Produto ainda não liberado.'], 403);
        }

        $user = Auth::user();
        $investigacao = Investigacao::doUsuario($user->id)->whereKey($id)->first();

        if (! $investigacao) {
            return response()->json(['success' => false, 'error' => 'Investigação não encontrada.'], 404);
        }

        if (! $investigacao->alvoEhNome() && ! $investigacao->alvoEhSemente()) {
            return response()->json([
                'success' => false,
                'error' => 'Esta investigação já tem um documento como alvo.',
            ], 422);
        }

        $validated = $request->validate([
            'documento' => 'required|string|max:20',
            'nome' => 'nullable|string|max:200',
            'nascimento' => 'nullable|date_format:Y-m-d|before:today|after:1900-01-01',
        ]);

        $documento = Documento::normalizar($validated['documento']) ?? '';

        if (! $this->grafo->documentoValido($documento)) {
            return response()->json(['success' => false, 'error' => 'Documento inválido.'], 422);
        }

        // 🔴 A semente NÃO tem tipo de pessoa a casar, e essa é a diferença dela para o alvo
        // só-nome. Um e-mail, um telefone e uma placa pertencem a empresa com a mesma
        // naturalidade que a pessoa — a origem devolve os dois na mesma chave (`CPF/CNPJ`), e o
        // fixture da placa traz uma revenda no `DOC. FATURADO`. Exigir CPF aqui recusaria o
        // caminhão que está no nome da transportadora, que é metade da busca patrimonial.
        if ($investigacao->alvoEhSemente()) {
            return response()->json(['success' => true] + $this->promoverAlvo(
                $user,
                $investigacao,
                $documento,
                $validated['nome'] ?? null,
                $validated['nascimento'] ?? null,
            ));
        }

        // O tipo do documento precisa casar com o do alvo: uma raiz de PESSOA que virasse CNPJ
        // deixaria o título, a finalidade e o quadro inteiro falando de outra coisa.
        $esperaCnpj = $investigacao->alvo_tipo === Investigacao::ALVO_RAZAO_SOCIAL;

        if ($esperaCnpj !== (strlen($documento) === 14)) {
            return response()->json([
                'success' => false,
                'error' => $esperaCnpj
                    ? 'Esta investigação procura uma empresa: informe um CNPJ.'
                    : 'Esta investigação procura uma pessoa: informe um CPF.',
            ], 422);
        }

        return response()->json(['success' => true] + $this->promoverAlvo(
            $user,
            $investigacao,
            $documento,
            $validated['nome'] ?? null,
            $validated['nascimento'] ?? null,
        ));
    }

    /**
     * Escreve a promoção da raiz só-nome ao documento. Um caminho só, dois chamadores.
     *
     * `definirAlvo` chega aqui depois de validar o que o usuário escolheu; `buscarAlvoPorNome`
     * chega quando a origem devolveu um candidato só e não há escolha a fazer. Duplicar este
     * bloco faria a promoção automática divergir da manual justamente no que ela tem de delicado
     * — o `alvo_nome_canonico` que precisa ser zerado e o cadastro do alvo como Cliente.
     *
     * 🔴 Quem chama é responsável por validar o documento e o tipo dele. Este método escreve.
     *
     * @return array<string, mixed> o mesmo payload que a rota `/alvo/definir` devolve
     */
    private function promoverAlvo(
        User $user,
        Investigacao $investigacao,
        string $documento,
        ?string $nome,
        ?string $nascimento,
    ): array {
        // 🔴 A queda para o título do quadro vale para o alvo só-nome, onde o título É o nome
        // pesquisado. Numa semente ele é `Placa OOU-3291` — cair nele batizaria o Cliente com a
        // placa do carro e mandaria isso para a CND Federal como nome civil.
        $nome = trim((string) $nome) ?: ($investigacao->alvoEhSemente() ? '' : $investigacao->nomeDoAlvo());
        $eraSemente = $investigacao->alvoEhSemente();

        $investigacao->forceFill([
            'alvo_tipo' => Investigacao::ALVO_DOCUMENTO,
            'alvo_documento' => $documento,
            'alvo_nome' => $nome,
            // `alvo_nome_canonico` só tem sentido enquanto o nome é a chave da linha. Com documento
            // no lugar, mantê-lo faria uma segunda abertura pelo mesmo nome reencontrar ESTA
            // investigação e o usuário voltaria a um quadro que já não é o dele.
            'alvo_nome_canonico' => null,
            // O título passa a ser a pessoa; a semente continua na coluna dela, que é o registro
            // de PROVENIÊNCIA — como se chegou até este documento. Manter `Placa OOU-3291` como
            // título deixaria a lista de investigações falando de carro onde já há gente.
            'nome' => $eraSemente && $nome !== ''
                ? mb_substr($nome, 0, 120)
                : $investigacao->nome,
        ])->save();

        $this->acervo->ligarAlvo($investigacao, $nome);
        $guarda = $this->guardarRaiz->execute($user, $investigacao, $nome, $nascimento);

        // O carro que a placa revelou entra no acervo do dono escolhido — sem isto a busca paga
        // achava a pessoa e `/app/bens` não sabia do carro nem dela (investigação #99). Falha aqui
        // não desfaz a promoção: o alvo já está gravado e o quadro segue de pé.
        if ($eraSemente && $investigacao->tipoDaSemente() === Investigacao::ALVO_PLACA) {
            try {
                $this->veiculoDaSemente->registrar($user, $investigacao);
            } catch (\Throwable $e) {
                report($e);
            }
        }

        return [
            'documento' => $documento,
            'documento_formatado' => $this->grafo->documentoFormatado($documento),
            'nome' => $nome,
            'no_id_novo' => $this->grafo->idPessoa($documento),
            'cliente' => $guarda['cliente'] === null ? null : [
                'id' => $guarda['cliente']->id,
                'nome' => $guarda['cliente']->nome,
                'criado' => $guarda['criado'],
            ],
            'cliente_motivo' => $guarda['motivo'],
        ];
    }

    /**
     * Descobre o nome e a data de nascimento de um CPF, na ABERTURA — antes de o quadro existir.
     *
     * 🔴 Este é o único endpoint de investigação que cobra sem ter alvo. A razão está no serviço:
     * o executor canônico cobra contra um `Cliente`/`Participante` já cadastrado, e aqui é
     * justamente o nome que falta para cadastrar. Criar o cadastro anônimo primeiro é o que a
     * abertura passou a recusar.
     *
     * A resposta PREENCHE o formulário; nada é guardado até o usuário confirmar a abertura.
     */
    public function identidadePorCpf(Request $request): JsonResponse
    {
        if (! Auth::check()) {
            return response()->json(['success' => false, 'error' => 'Não autenticado.'], 401);
        }

        if (! DescobrirIdentidadePorCpf::aberta()) {
            return response()->json(['success' => false, 'error' => 'Produto ainda não liberado.'], 403);
        }

        if (! $this->descobertaPorCpfLigada()) {
            return response()->json([
                'success' => false,
                'error' => 'A descoberta de identidade por CPF está temporariamente indisponível.',
            ], 503);
        }

        $min = (int) config('advocacia.sensivel.finalidade_min', 10);

        $validated = $request->validate([
            'documento' => 'required|string|max:20',
            // A mesma exigência do `/finalidade`: buscar dado de gente a partir de dado de gente
            // exige declarar para quê, e isso fica registrado. Aqui ela ainda não tem investigação
            // onde morar, então vai junto no pedido e é a MESMA que o POST de abertura grava.
            'finalidade' => 'required|string|min:'.$min.'|max:2000',
            'idempotency_key' => 'required|string|min:16|max:80',
            'preco_confirmado' => 'nullable|numeric|min:0',
        ], [
            'finalidade.required' => 'Descreva a finalidade desta investigação antes de buscar dados pessoais.',
            'finalidade.min' => "A finalidade precisa de pelo menos {$min} caracteres.",
        ]);

        if (! Cpf::valido($validated['documento'])) {
            return response()->json([
                'success' => false,
                'error' => 'A descoberta de identidade parte de um CPF inteiro e válido.',
            ], 422);
        }

        try {
            $resultado = $this->identidadePorCpf->executar(
                Auth::user(),
                $validated['documento'],
                trim($validated['finalidade']),
                $validated['idempotency_key'],
                precoConfirmado: $validated['preco_confirmado'] ?? null,
            );
        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            report($e);

            return response()->json(['success' => false, 'error' => $e->getMessage()], 503);
        }

        return response()->json(['success' => true, 'oferta' => $this->precoFonteParaTela('investigativa_cpf')] + $resultado);
    }

    public function show(Request $request, int $id)
    {
        if (! Auth::check()) {
            return $this->isAjaxRequest($request)
                ? response('Não autenticado', 401)
                : redirect()->route('login');
        }

        if (! BuscaBens::liberada()) {
            return $this->vitrineEmBreve($request);
        }

        $investigacao = Investigacao::doUsuario(Auth::id())->find($id);

        if (! $investigacao) {
            abort(404);
        }

        $view = 'autenticado.investigacao.canvas';
        $data = [
            'investigacao' => [
                'id' => $investigacao->id,
                'nome' => $investigacao->nome,
                'documento' => $investigacao->alvo_documento,
                'documento_formatado' => $this->grafo->documentoFormatado($investigacao->alvo_documento),
                'mascarado' => $investigacao->alvoEhCpfMascarado(),
                'alvo_nome' => $investigacao->nomeDoAlvo(),
                'hipotese_confirmada_em' => $investigacao->alvo_confirmado_em,
            ],
            'legenda' => $this->legenda(),
        ];

        if ($this->isAjaxRequest($request)) {
            return response(view($view, $data)->render())->header('Content-Type', 'text/html');
        }

        return view(self::AUTH_LAYOUT_VIEW, array_merge(['initialView' => $view], $data));
    }

    /** O grafo em JSON: fato derivado do banco + layout salvo. É o que o canvas consome. */
    public function grafo(Request $request, int $id): JsonResponse
    {
        if (! Auth::check()) {
            return response()->json(['success' => false, 'error' => 'Não autenticado.'], 401);
        }

        if (! BuscaBens::liberada()) {
            return response()->json(['success' => false, 'error' => 'Produto ainda não liberado.'], 403);
        }

        $investigacao = Investigacao::doUsuario(Auth::id())->find($id);

        if (! $investigacao) {
            return response()->json(['success' => false, 'error' => 'Investigação não encontrada.'], 404);
        }

        $userId = (int) Auth::id();
        $grafo = $this->grafo->montarInvestigacao($userId, $investigacao);
        $resumo = app(\App\Services\Investigacao\ResumoDoCaso::class)->contar($grafo['nos'] ?? []);
        $acervo = $this->acervoPorDocumento($userId, $resumo['documentos']);
        unset($resumo['documentos']);
        $resumo['consultas'] = array_sum(array_column($acervo, 'consultas'));
        $resumo['parcial'] = (bool) ($grafo['truncado'] ?? false);
        $novidades = $this->novidades->para($userId, collect([$investigacao]));
        $resumo['novidades'] = array_values(array_filter($novidades['itens'],
            fn (array $item) => in_array($item['tipo'], ['cruzamento', 'entregue', 'origem'], true)));

        return response()->json([
            'success' => true,
            'nome' => $investigacao->nome,
            'resumo_caso' => $resumo,
            'finalidade_declarada' => $investigacao->finalidadeDeclarada(),
            'busca_cpf' => $this->ofertaDescoberta('busca_cpf_por_nome', $this->buscaCpfPorNomeLigada()),
            // A irmã INVERSA da de cima, e o painel precisa das duas: o nó mascarado compra nome
            // -> CPF (`/nome`), o nó aberto só com o documento compra CPF -> nome (`/cpf3`). Gates
            // e preços são independentes — deduzir um do outro escreveria no botão um número que
            // não é o que sai do saldo.
            'descoberta_cpf' => $this->ofertaDescoberta('investigativa_cpf', $this->descobertaPorCpfLigada()),
            // Gate e preço da semente que abriu ESTE quadro (`null` quando não foi semente). Vai
            // no payload do grafo pelo mesmo motivo do `busca_cpf`: o painel da raiz provisória
            // escreve o rótulo do botão com o número que vai sair do saldo, e o número muda por
            // plano — pode inclusive ser R$ 0,00 quando a fonte estiver inclusa.
            'semente' => $investigacao->alvoEhSemente() ? ([
                'tipo' => $investigacao->alvo_tipo,
                'rotulo' => $investigacao->rotuloDaSemente(),
                'valor' => $investigacao->sementeDoAlvo(),
                'promove_sozinha' => $this->resolverSemente->promoveSozinha((string) $investigacao->alvo_tipo),
            ] + $this->ofertaDescoberta(
                $this->resolverSemente->chaveFonteDe((string) $investigacao->alvo_tipo),
                $this->resolverSemente->ligada((string) $investigacao->alvo_tipo),
            )) : null,
        ] + $grafo);
    }

    /**
     * Pesquisa o nome completo de um nó mascarado e devolve somente candidatos cujo nome e
     * máscara batem exatamente. Usa o preço do plano; confirmar um deles continua no endpoint canônico
     * `/identificar` e não gera segunda cobrança.
     */
    public function buscarCpf(Request $request, int $id): JsonResponse
    {
        if (! Auth::check()) {
            return response()->json(['success' => false, 'error' => 'Não autenticado.'], 401);
        }

        if (! BuscaBens::liberada()) {
            return response()->json(['success' => false, 'error' => 'Produto ainda não liberado.'], 403);
        }

        $user = Auth::user();
        $investigacao = Investigacao::doUsuario($user->id)->whereKey($id)->first();

        if (! $investigacao) {
            return response()->json(['success' => false, 'error' => 'Investigação não encontrada.'], 404);
        }

        if ($investigacao->finalidadeDeclarada() === null) {
            return response()->json([
                'success' => false,
                'error' => 'Declare a finalidade desta investigação antes de buscar dados pessoais.',
            ], 422);
        }

        $validated = $request->validate([
            'no_id' => 'required|string|max:80',
            'idempotency_key' => 'required|string|min:16|max:80',
            'preco_confirmado' => 'nullable|numeric|min:0',
        ]);

        // O navegador só aponta o nó. Nome e máscara são rederivados da origem para impedir uma
        // busca paga por texto arbitrário através deste endpoint.
        $derivado = $this->grafo->derivarInvestigacao($user->id, $investigacao);
        $no = collect($derivado['nos'] ?? [])
            ->first(fn (array $candidato) => ($candidato['id'] ?? null) === $validated['no_id']);

        if (! is_array($no)
            || ($no['estado'] ?? null) !== GrafoService::NO_INCOMPLETO
            || ParticipacaoSocietaria::normalizarMascara((string) ($no['mascara'] ?? '')) === null
            || NomeCanonico::normalizar((string) ($no['rotulo'] ?? '')) === '') {
            return response()->json([
                'success' => false,
                'error' => 'Este nó mascarado não está disponível nesta investigação.',
            ], 422);
        }

        try {
            $resultado = $this->buscarCpfPorNome->executar(
                $user,
                $investigacao,
                (string) $no['rotulo'],
                (string) $no['mascara'],
                $validated['idempotency_key'],
                precoConfirmado: $validated['preco_confirmado'] ?? null,
            );
        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            report($e);

            return response()->json([
                'success' => false,
                'error' => $e->getMessage(),
            ], 503);
        }

        return response()->json(['success' => true, 'oferta' => $this->precoFonteParaTela('busca_cpf_por_nome')] + $resultado);
    }

    /**
     * Descobre o NOME (e a data de nascimento) de um CPF que JÁ está no quadro.
     *
     * 🔴 **Simétrico do `buscarCpf`, e o inverso dele.** Lá o quadro tem o nome e falta o
     * documento (`/nome`); aqui o quadro tem o CPF inteiro e falta o nome (`/cpf3`). São duas
     * fontes pagas diferentes, com preço próprio em `config/telegram.php` — oferecer uma no lugar
     * da outra é vender a chamada que não responde à pergunta da tela.
     *
     * Por que o canvas precisa disto: uma diligência aberta só com o CPF (o caso de quem recebe
     * uma intimação) nasce com o alvo rotulado pelo próprio documento. O formulário de guardar
     * pede "Nome da pessoa" — justamente o dado que falta —, e a única saída era abandonar o
     * quadro, voltar à abertura e usar o botão de lá. Agora o passo mora onde a pergunta aparece.
     *
     * 🔴 **O navegador só aponta o nó.** O CPF é rederivado da origem (mesma trava do `buscarCpf`):
     * sem isso este endpoint viraria uma busca paga por documento arbitrário.
     *
     * Não cadastra ninguém. Devolve os campos para a tela preencher; guardar como Cliente continua
     * sendo o clique explícito do formulário ao lado. O título da investigação é atualizado quando
     * ainda era o documento — nome escolhido pelo usuário nunca é sobrescrito.
     */
    public function descobrirNome(Request $request, int $id): JsonResponse
    {
        if (! Auth::check()) {
            return response()->json(['success' => false, 'error' => 'Não autenticado.'], 401);
        }

        if (! BuscaBens::liberada()) {
            return response()->json(['success' => false, 'error' => 'Produto ainda não liberado.'], 403);
        }

        if (! $this->descobertaPorCpfLigada()) {
            return response()->json([
                'success' => false,
                'error' => 'A descoberta de identidade por CPF está temporariamente indisponível.',
            ], 503);
        }

        $user = Auth::user();
        $investigacao = Investigacao::doUsuario($user->id)->whereKey($id)->first();

        if (! $investigacao) {
            return response()->json(['success' => false, 'error' => 'Investigação não encontrada.'], 404);
        }

        // Mesma exigência do `buscarCpf`: buscar dado de gente a partir de dado de gente exige
        // finalidade declarada, e ela vale para a diligência inteira (declarada uma vez).
        if ($investigacao->finalidadeDeclarada() === null) {
            return response()->json([
                'success' => false,
                'error' => 'Declare a finalidade desta investigação antes de buscar dados pessoais.',
            ], 422);
        }

        $validated = $request->validate([
            'no_id' => 'required|string|max:80',
            'idempotency_key' => 'required|string|min:16|max:80',
            'preco_confirmado' => 'nullable|numeric|min:0',
        ]);

        $derivado = $this->grafo->derivarInvestigacao($user->id, $investigacao);
        $no = collect($derivado['nos'] ?? [])
            ->first(fn (array $candidato) => ($candidato['id'] ?? null) === $validated['no_id']);

        $documento = is_array($no)
            ? (Documento::normalizar((string) ($no['documento'] ?? '')) ?? '')
            : '';

        if (! is_array($no)
            || ($no['tipo_pessoa'] ?? null) !== 'PF'
            || strlen($documento) !== 11
            || ! Cpf::valido($documento)) {
            return response()->json([
                'success' => false,
                'error' => 'A descoberta parte de um nó com CPF inteiro e válido neste quadro.',
            ], 422);
        }

        // Nó que já tem nome não tem o que comprar. A trava é do SERVIDOR porque o preço é real:
        // a tela esconde o botão, mas quem decide se a chamada acontece é quem cobra por ela.
        $rotulo = trim((string) ($no['rotulo'] ?? ''));

        // Nome solto ("Gabriel") não é nome de ninguém: descobrir o completo é compra legítima.
        if ($rotulo !== ''
            && ! $this->nomeEhApenasDocumento($rotulo, $documento)
            && \App\Services\Consultas\NomeOficialNaFicha::completo($rotulo)) {
            return response()->json([
                'success' => false,
                'error' => 'Este nó já tem nome: '.$rotulo.'.',
            ], 422);
        }

        try {
            $resultado = $this->identidadePorCpf->executar(
                $user,
                $documento,
                (string) $investigacao->finalidadeDeclarada(),
                $validated['idempotency_key'],
                precoConfirmado: $validated['preco_confirmado'] ?? null,
            );
        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            report($e);

            return response()->json(['success' => false, 'error' => $e->getMessage()], 503);
        }

        // O título da lista deixa de ser o CPF quando o alvo principal ganha nome. Só o
        // placeholder automático é trocado — título escrito pelo usuário é trabalho dele.
        $nomeInvestigacao = null;
        $nomeDescoberto = trim((string) ($resultado['nome'] ?? ''));

        $tituloAtual = trim((string) $investigacao->nome);

        if ($nomeDescoberto !== ''
            && $documento === (Documento::normalizar((string) $investigacao->alvo_documento) ?? '')
            && ($this->nomeEhApenasDocumento($tituloAtual, $documento)
                // Título que era o nome abreviado do alvo também é placeholder, não trabalho do usuário.
                || (! \App\Services\Consultas\NomeOficialNaFicha::completo($tituloAtual)
                    && \App\Services\Consultas\NomeOficialNaFicha::parecido($tituloAtual, $nomeDescoberto)))) {
            $investigacao->forceFill(['nome' => mb_substr($nomeDescoberto, 0, 120)])->save();
            $nomeInvestigacao = $investigacao->nome;
        }

        return response()->json([
            'success' => true,
            'no_id' => $validated['no_id'],
            'nome_investigacao' => $nomeInvestigacao,
            'oferta' => $this->precoFonteParaTela('investigativa_cpf'),
        ] + $resultado);
    }

    /**
     * O que dá para fazer a partir de um nó — com o preço à vista e o estado real de cada fonte.
     *
     * 🔴 **Este endpoint não cobra e não escreve nada.** Ele responde "quanto custa e o que falta";
     * quem executa é o painel à la carte pelo POST de sempre (`executarFontes`), chamado pelo
     * próprio canvas. Preço, desconto de plano, pausa por breaker e motivo de manutenção saem do
     * `CatalogoFontesAvulsas` — número escrito na tela diverge do cobrado no dia seguinte.
     */
    /**
     * O que a fonte ainda precisa perguntar DEPOIS de olhar o perfil PF da conta.
     *
     * Só campos de identidade são descontados (`IDENTIDADE_PF_CONHECIVEL`). Requisito de alvo —
     * UF da busca, ano, matrícula, SQL — continua faltando por definição: ele é parâmetro do
     * pedido, muda a cada execução e nenhum cadastro responde por ele.
     *
     * @param  list<string>  $requisitos
     * @param  array<string,string>  $identidade
     * @return list<string>
     */
    private function requisitosFaltantes(array $requisitos, array $identidade): array
    {
        return array_values(array_filter(
            $requisitos,
            fn (string $campo) => ! in_array($campo, self::IDENTIDADE_PF_CONHECIVEL, true)
                || trim((string) ($identidade[$campo] ?? '')) === '',
        ));
    }

    /**
     * Pedidos deste documento que estão PAGOS e ainda em fila na origem (documento assíncrono).
     *
     * 🔴 **Não consulta nada e não cobra.** Lê o que já foi comprado (`consulta_resultados`) e
     * devolve o MESMO payload de acompanhamento que o card de `/app/consultas` usa — montado pelo
     * `ResultadoDetalhePresenter`, com o relógio de expediente e a janela de devolução do servidor.
     * Uma segunda implementação da regra de prazo aqui divergiria da tela de consultas no pior
     * lugar: a promessa de quando o documento chega.
     *
     * Por que o canvas precisa disto: a certidão de inteiro teor sai do drawer como qualquer outra
     * fonte, mas o documento só existe horas depois. Sem este endpoint o nó voltava ao estado
     * "nada aconteceu" logo após o pagamento — e espera cega é o que faz o cliente pedir de novo e
     * pagar um segundo emolumento não estornável.
     */
    public function pedidos(Request $request, int $id): JsonResponse
    {
        if (! Auth::check()) {
            return response()->json(['success' => false, 'error' => 'Não autenticado.'], 401);
        }

        if (! BuscaBens::liberada()) {
            return response()->json(['success' => false, 'error' => 'Produto ainda não liberado.'], 403);
        }

        $user = Auth::user();

        if (! Investigacao::doUsuario($user->id)->whereKey($id)->exists()) {
            return response()->json(['success' => false, 'error' => 'Investigação não encontrada.'], 404);
        }

        $documento = preg_replace('/[^0-9]/', '', (string) $request->query('documento', '')) ?? '';

        if (! $this->grafo->documentoValido($documento)) {
            return response()->json(['success' => false, 'error' => 'Documento inválido.'], 422);
        }

        $normalizado = fn (string $coluna) => Documento::sqlChave($coluna);

        $clienteIds = Cliente::where('user_id', $user->id)
            ->whereRaw($normalizado('documento').' = ?', [$documento])
            ->pluck('id')->all();
        $participanteIds = Participante::where('user_id', $user->id)
            ->whereRaw($normalizado('documento').' = ?', [$documento])
            ->pluck('id')->all();

        if ($clienteIds === [] && $participanteIds === []) {
            return response()->json(['success' => true, 'documento' => $documento, 'pedidos' => []]);
        }

        // Teto de leitura: um alvo consultado por meses não vira uma varredura do acervo inteiro a
        // cada tique do drawer. Documento em fila é sempre recente — a janela de devolução fecha em
        // dias, não em meses.
        $resultados = ConsultaResultado::query()
            ->where(function ($q) use ($clienteIds, $participanteIds) {
                if ($clienteIds !== []) {
                    $q->orWhereIn('cliente_id', $clienteIds);
                }
                if ($participanteIds !== []) {
                    $q->orWhereIn('participante_id', $participanteIds);
                }
            })
            ->orderByDesc('consultado_em')
            ->orderByDesc('id')
            ->limit(self::MAX_PEDIDOS_LIDOS)
            ->get();

        $pedidos = [];

        foreach ($resultados as $resultado) {
            // Filtro barato antes do presenter: `temDocumentoEmEmissao` é uma varredura do jsonb já
            // carregado, enquanto `blocos()` monta o card inteiro da consulta.
            if (! $resultado->temDocumentoEmEmissao()) {
                continue;
            }

            foreach ($this->detalheConsultas->blocos($resultado) as $bloco) {
                if (($bloco['status_consulta'] ?? null) !== 'EM_EMISSAO') {
                    continue;
                }

                $pedidos[] = [
                    // Identidade estável do pedido para o drawer: some da lista = documento chegou.
                    'id' => $resultado->id.':'.($bloco['chave'] ?? ''),
                    'chave' => $bloco['chave'] ?? null,
                    'titulo' => $bloco['titulo'] ?? 'Documento em emissão',
                    'resultado_id' => $resultado->id,
                    'lote_id' => $resultado->consulta_lote_id,
                    'url' => $resultado->consulta_lote_id
                        ? '/app/consulta/lote/'.$resultado->consulta_lote_id
                        : null,
                    // Pode ser `null`: a fonte assíncrona que ainda não declara expediente entrega
                    // o card sem contador. O drawer desenha o aviso mesmo assim — dizer "aguarde"
                    // sem relógio é pior que nada, mas melhor que não dizer nada.
                    'acompanhamento' => $bloco['acompanhamento'] ?? null,
                ];
            }
        }

        return response()->json([
            'success' => true,
            'documento' => $documento,
            // Relógio do SERVIDOR: o contador do drawer conta contra ele, não contra o do visitante.
            // Máquina com a data adiantada veria todos os marcos no passado e declararia entregue um
            // documento que ainda está em fila.
            'agora' => now()->toIso8601String(),
            'pedidos' => $pedidos,
        ]);
    }

    /**
     * Plano da "Investigação completa" (Raio-X) do alvo: as bases que o blast vai disparar + o custo
     * total estimado, para o modal confirmar ANTES do POST de execução. Leitura pura — não consulta
     * origem externa e não debita. A execução (e a cobrança) continua no executor canônico
     * `app.consulta.nova.fontes.executar`, chamado pelo canvas com a lista de chaves daqui.
     *
     * `exige_finalidade` avisa o front a coletar a finalidade LGPD antes de habilitar "Confirmar"
     * quando o conjunto tem fonte sensível e o quadro ainda não a declarou.
     */
    public function completa(Request $request, int $id): JsonResponse
    {
        if (! Auth::check()) {
            return response()->json(['success' => false, 'error' => 'Não autenticado.'], 401);
        }

        if (! BuscaBens::liberada()) {
            return response()->json(['success' => false, 'error' => 'Produto ainda não liberado.'], 403);
        }

        $user = Auth::user();

        $investigacao = Investigacao::doUsuario($user->id)->whereKey($id)->first();

        if (! $investigacao) {
            return response()->json(['success' => false, 'error' => 'Investigação não encontrada.'], 404);
        }

        $tipoPessoa = $investigacao->alvoTipoPessoa();
        $documento = (string) $investigacao->alvo_documento;

        $resolvedor = app(FontesInvestigacaoCompleta::class);
        $dono = $user->accountOwner();
        $ofertas = $resolvedor->para($dono, $tipoPessoa, comRestritas: true);
        $fontes = array_filter($ofertas, fn ($f) => ($f['estado'] ?? null) !== 'restrita');
        $opcionais = $resolvedor->opcionais($dono, $tipoPessoa, comRestritas: true);
        if ($busca = $resolvedor->ofertaBuscaNacional($dono)) {
            array_unshift($opcionais, $busca);
        }
        // A mesma última unidade não pode zerar duas fontes do Raio-X.
        $celulas = collect($fontes)->filter(fn ($f) => $f['preco'] > 0 && isset($f['cota']) && ! $f['cota']['cartorio'])
            ->map(fn ($f) => ['alvo' => 'raio-x', 'fonte' => $f['chave']])->values()->all();
        $cobertas = $celulas === [] ? [] : app(FranquiaCota::class)->alocar($user->accountOwner(), $celulas);
        $total = round(collect($fontes)->sum(fn ($f) => ($cobertas['raio-x|'.$f['chave']] ?? false) ? 0 : $f['preco']), 2);
        $temSensivel = collect($fontes)->contains(static fn (array $f): bool => (bool) $f['sensivel']);
        $finalidade = $investigacao->finalidadeDeclarada();

        return response()->json([
            'success' => true,
            'alvo' => [
                'documento_formatado' => $documento !== '' ? $this->grafo->documentoFormatado($documento) : null,
                'tipo_pessoa' => $tipoPessoa,
                'nome' => $investigacao->alvo_nome,
            ],
            'fontes' => $ofertas,
            'fontes_opcionais' => $opcionais,
            'total_estimado' => $total,
            'exige_finalidade' => $temSensivel && $finalidade === null,
            'finalidade_declarada' => $finalidade !== null,
        ]);
    }

    /**
     * Dispara a Busca Processual Nacional sobre o alvo do nó, presa à investigação. Gated (admin/
     * user 1) no ATOR — a tela esconde o item, mas é AQUI que o acesso é de fato recusado. Reusa o
     * motor único via {@see DispararBuscaNacionalWeb}; o lote nasce preso ao quadro (`investigacao_id`).
     */
    public function buscaNacional(Request $request, int $id): JsonResponse
    {
        if (! Auth::check()) {
            return response()->json(['success' => false, 'error' => 'Não autenticado.'], 401);
        }

        if (! BuscaBens::liberada()) {
            return response()->json(['success' => false, 'error' => 'Produto ainda não liberado.'], 403);
        }

        $user = Auth::user();

        if (! $user->podeBuscaNacional()) {
            return response()->json(['success' => false, 'error' => 'Busca processual nacional indisponível para esta conta.'], 403);
        }

        $investigacao = Investigacao::doUsuario($user->id)->whereKey($id)->first();
        if (! $investigacao) {
            return response()->json(['success' => false, 'error' => 'Investigação não encontrada.'], 404);
        }

        $documento = (string) $investigacao->alvo_documento;
        $tipoPessoa = $investigacao->alvoTipoPessoa();
        $finalidade = $request->filled('finalidade')
            ? trim((string) $request->input('finalidade'))
            : $investigacao->finalidadeDeclarada();

        // O alvo é resolvido para o participante DO NÓ (busca por documento), e o drawer lê os
        // resultados por `participante_id` — então o lote aparece no nó sem carimbo extra. Não existe
        // `consulta_lotes.investigacao_id` (a coluna vive em `consulta_resultados`, que o job grava).
        $valor = $request->validate(['total_confirmado' => 'nullable|numeric|min:0']);
        $request->attributes->set('consulta_total_confirmado', $valor['total_confirmado'] ?? null);
        $lote = app(DispararBuscaNacionalWeb::class)->disparar(
            $user, $request, $documento, $tipoPessoa, null, $finalidade, 'investigacao',
        );

        return response()->json(['success' => true, 'lote_id' => $lote->id]);
    }

    public function acoes(Request $request, int $id): JsonResponse
    {
        if (! Auth::check()) {
            return response()->json(['success' => false, 'error' => 'Não autenticado.'], 401);
        }

        if (! BuscaBens::liberada()) {
            return response()->json(['success' => false, 'error' => 'Produto ainda não liberado.'], 403);
        }

        $user = Auth::user();

        $investigacao = Investigacao::doUsuario($user->id)->whereKey($id)->first();

        if (! $investigacao) {
            return response()->json(['success' => false, 'error' => 'Investigação não encontrada.'], 404);
        }

        $noId = trim((string) $request->query('no_id', ''));

        if ($noId !== '') {
            $derivado = $this->grafo->derivarInvestigacao($user->id, $investigacao);
            $no = collect($derivado['nos'] ?? [])
                ->first(fn (array $candidato) => ($candidato['id'] ?? null) === $noId);

            if (! is_array($no)
                || ($no['estado'] ?? null) !== GrafoService::NO_INCOMPLETO
                || ! empty($no['raiz_provisoria'])
                || ParticipacaoSocietaria::normalizarMascara((string) ($no['mascara'] ?? '')) === null
                || trim((string) ($no['rotulo'] ?? '')) === '') {
                return response()->json([
                    'success' => false,
                    'error' => 'Este nó mascarado não está disponível nesta investigação.',
                ], 422);
            }

            $disponivel = $this->participacoes->disponivel();
            $jaExpandida = in_array($noId, $investigacao->expansoesMascaradasConfirmadas(), true);
            $resultado = $disponivel
                ? $this->participacoes->buscarPorMascara((string) $no['mascara'], (string) $no['rotulo'])
                : ['competencia' => null, 'ativas' => [], 'encerradas' => []];
            $totalAtivas = count((array) ($resultado['ativas'] ?? []));
            $totalEncerradas = count((array) ($resultado['encerradas'] ?? []));

            return response()->json([
                'success' => true,
                'documento' => null,
                'documento_formatado' => $no['mascara'],
                'tipo_pessoa' => 'PF',
                // Objeto propositalmente não persistente: evita cair no formulário "Guardar este
                // documento", que exigiria inventar os cinco dígitos que a RFB não publicou.
                'alvo' => [
                    'tipo' => 'cpf_mascarado',
                    'id' => $noId,
                    'nome' => $no['rotulo'],
                    'mascara' => $no['mascara'],
                ],
                'provisorio' => true,
                'guardavel' => false,
                'exige_finalidade' => false,
                'finalidade_declarada' => $investigacao->finalidadeDeclarada(),
                'expansoes' => [[
                    'tipo' => 'local_provisoria',
                    'chaves' => ['participacao_societaria'],
                    'titulo' => 'Empresas em que pode ser sócio',
                    'explica' => 'Cruza a máscara publicada pela Receita com o nome deste nó. Os vínculos encontrados continuam marcados como indício e não identificam o CPF completo.',
                    // Mesma marca local do card equivalente em `/app/consultas`. Mesmo sendo uma
                    // leitura do dump interno, a origem institucional continua sendo a RFB.
                    'orgao_nome' => config('orgaos.marcas.receita_federal.nome'),
                    'orgao_logo' => config('orgaos.marcas.receita_federal.logo'),
                    'orgao_logo_fundo' => config('orgaos.marcas.receita_federal.logo_fundo'),
                    'preco' => 0.0,
                    'preco_cheio' => 0.0,
                    'preco_a_partir_de' => false,
                    'incluso_no_plano' => false,
                    'disponivel' => $disponivel,
                    'motivo' => $disponivel ? null : 'Base societária da Receita temporariamente indisponível.',
                    'sensivel' => false,
                    'requisitos_pf' => [],
                    'requisitos_acao' => [],
                    'requisitos_faltantes' => [],
                    'confirma_identidade' => false,
                    'execucao_local' => true,
                    'ja_expandida' => $jaExpandida,
                    'confirmacao_hipotese' => [
                        'nome' => $no['rotulo'],
                        'mascara' => $no['mascara'],
                        'competencia' => $resultado['competencia'] ?? null,
                        'total_empresas' => $totalAtivas + $totalEncerradas,
                        'total_ativas' => $totalAtivas,
                        'total_encerradas' => $totalEncerradas,
                        'criterio' => 'Mesmo nome completo e os seis dígitos visíveis do CPF',
                        'confianca' => 'INDÍCIO',
                    ],
                    'botao' => $jaExpandida ? 'Revisar e atualizar hipótese' : 'Revisar e adicionar como hipótese',
                ]],
            ]);
        }

        $documento = Documento::normalizar((string) $request->query('documento', '')) ?? '';

        if (! $this->grafo->documentoValido($documento)) {
            return response()->json(['success' => false, 'error' => 'Documento inválido.'], 422);
        }

        $tipoPessoa = strlen($documento) === 11 ? 'PF' : 'PJ';
        // O que o perfil PF desta conta já sabe da pessoa. Serve para NÃO empurrar ao painel uma
        // fonte cujo único requisito já está preenchido — era o caso do `cadastro_pf` depois que
        // a data de nascimento foi informada uma vez.
        $identidadePf = $tipoPessoa === 'PF'
            ? $this->identidadesPf->identidadeConhecida($documento)
            : [];
        $alvo = $this->grafo->alvosPorDocumento($user->id, [$documento])[$documento] ?? null;
        $documentoRaiz = Documento::normalizar((string) $investigacao->alvo_documento) ?? '';
        $ehAlvoPrincipal = ! $investigacao->alvoEhCpfMascarado() && $documento === $documentoRaiz;
        $clienteRaiz = $this->clienteRaiz($investigacao, $user->id);
        $participantePrincipal = $ehAlvoPrincipal
            && ($alvo['tipo'] ?? null) === BemEncontrado::ALVO_PARTICIPANTE;
        // Catálogo achatado por chave: preço, estado e motivo vêm de UMA fonte só.
        $catalogo = collect($this->catalogo->grupos($tipoPessoa, $user->id))
            ->flatMap(fn (array $grupo) => $grupo['fontes'])
            ->keyBy('chave');

        $precisaNomePublico = $tipoPessoa === 'PJ' && ($alvo === null || $participantePrincipal);
        // A ficha pública vale para TODO PJ, não só para quem precisa de razão social ou de UF de
        // sede: dela sai também a data de abertura, que o BCB Valores a Receber exige de PJ. A
        // origem é gratuita e cacheada por 12 h, e o canvas já a leu ao derivar a rede — deixá-la
        // condicionada a `sintegra`/`jucesp` só produzia um beco sem saída em quem tirasse as duas
        // do catálogo do caso.
        $fichaPublica = $tipoPessoa === 'PJ' ? $this->dadosCnpjPublicos($documento) : [];
        $nomeSugerido = $precisaNomePublico
            ? $this->razaoSocialPublica($fichaPublica)
            : null;
        // A UF publicada pela RFB vence a UF digitada no cadastro local: é a mesma precedência
        // aplicada pelo job depois que a fonte cadastral gratuita roda. Assim a prévia não vende
        // uma consulta para um estado e executa em outro. O fallback local é identificado na UI.
        $ufPublicaBruta = data_get($fichaPublica, 'endereco.uf');
        $ufPublica = Uf::normalizar(is_string($ufPublicaBruta) ? $ufPublicaBruta : null);
        $ufLocal = Uf::normalizar(is_string($alvo['uf'] ?? null) ? $alvo['uf'] : null);
        $ufContexto = Uf::valida($ufPublica) ? $ufPublica : (Uf::valida($ufLocal) ? $ufLocal : '');
        $ufOrigem = Uf::valida($ufPublica)
            ? 'Receita Federal via Minha Receita'
            : (Uf::valida($ufLocal) ? 'cadastro local' : null);
        $naturezaJuridica = trim((string) ($fichaPublica['natureza_juridica'] ?? ''));
        $domiciliadaExterior = str_contains(mb_strtolower($naturezaJuridica), 'exterior');
        $contextoFonte = [
            'tipo_pessoa' => $tipoPessoa,
            'documento' => $documento,
            'cnpj' => $tipoPessoa === 'PJ' ? $documento : null,
            'uf' => $ufContexto,
            'municipio' => trim((string) (data_get($fichaPublica, 'endereco.municipio') ?: ($alvo['municipio'] ?? ''))),
            'natureza_juridica' => $naturezaJuridica,
            'domiciliada_exterior' => $domiciliadaExterior,
        ];

        // 🔴 A identidade PF que a conta JÁ tem entra no contexto de aplicabilidade. Sem ela,
        // `CndFederalFonte::aplicavelPara()` não via `birthdate`, marcava a fonte indisponível e o
        // painel imprimia "exige a data de nascimento" para um CPF cuja data já estava guardada —
        // beco sem saída sobre um dado que nós mesmos conhecíamos.
        //
        // `uf` fica de fora pelo mesmo motivo de `IDENTIDADE_PF_CONHECIVEL`: em requisito de ação
        // ela é a UF da BUSCA, não a da pessoa.
        $contextoFonte += array_intersect_key($identidadePf, array_flip(self::IDENTIDADE_PF_CONHECIVEL));

        // 🔴 Abertura da PJ: dado PÚBLICO da RFB, não pergunta para o usuário.
        //
        // `BcbValoresReceberFonte::aplicavelPara()` exige a data de abertura quando o alvo é PJ.
        // O cadastro local costuma não tê-la (só a consulta cadastral paga a grava), então a fonte
        // caía em INDISPONÍVEL — e, pior, o painel exibia o requisito de PF (`birthdate`) e pedia
        // "data de nascimento" de um CNPJ. A minhareceita já publica a abertura de graça e o
        // canvas já leu a ficha: o dado entra no contexto e VIAJA para a execução em
        // `parametros_automaticos`, sem virar campo de formulário.
        $aberturaPublica = $this->dataIsoPublica($fichaPublica['data_inicio_atividade'] ?? null);
        $parametrosAutomaticos = $tipoPessoa === 'PJ' && $aberturaPublica !== null
            ? ['data_inicio_atividade' => $aberturaPublica]
            : [];

        if ($aberturaPublica !== null) {
            $contextoFonte['data_inicio_atividade'] = $aberturaPublica;
            $contextoFonte['data_abertura_empresa'] = $aberturaPublica;
        }

        // O que este documento JÁ consultou nesta conta. Decide o rótulo do botão: fonte entregue
        // vira "Consultar novamente", com a data da última e — quando ela é paga — o aviso de que
        // repetir cobra de novo.
        $jaConsultadas = $this->fontesJaConsultadas($user->id, $documento);

        // Painel do nó = fixas curadas + o que este caso ligou no catálogo. A ordem é essa de
        // propósito: no topo continuam as fontes que fazem a rede crescer, e as opcionais entram
        // embaixo, na ordem do catálogo — ninguém perde a ficha cadastral de vista.
        $planejadas = [];

        foreach (self::EXPANSOES as $chave => $meta) {
            if (! in_array($tipoPessoa, $meta['tipos'], true) || ! $catalogo->has($chave)) {
                continue;
            }

            $planejadas[$chave] = $meta + ['fixa' => true];
        }

        foreach ($investigacao->fontesEscolhidas() as $chave) {
            // `$catalogo` já veio filtrado pelo tipo de pessoa: fonte só de PJ escolhida no caso
            // simplesmente não aparece no nó PF, sem precisar de uma segunda lista por tipo.
            if (isset($planejadas[$chave]) || ! $catalogo->has($chave)) {
                continue;
            }

            $escolhida = $catalogo->get($chave);

            $planejadas[$chave] = [
                // Sem texto paralelo no canvas: nome e descrição são os MESMOS de `/app/consultas`.
                'titulo' => (string) $escolhida['nome'],
                'explica' => (string) ($escolhida['descricao'] ?? ''),
                'tipos' => [$tipoPessoa],
                // Quem sabe se a fonte se aplica a este alvo (UF da sede, natureza jurídica) é o
                // contrato dela, não uma allowlist escrita aqui — fonte opcional sempre pergunta.
                'avaliar_aplicabilidade' => true,
                'fixa' => false,
            ];
        }

        $expansoes = [];

        foreach ($planejadas as $chave => $meta) {
            $fonte = $catalogo->get($chave);

            $contrato = ($meta['avaliar_aplicabilidade'] ?? false) === true
                ? $this->fontes->get($chave)
                : null;

            // 🔴 `requisitos_pf` é de PESSOA FÍSICA — só entra quando o alvo é PF.
            //
            // O catálogo devolve o mapa cru de `advocacia.requisitos_pf` sem olhar o tipo do alvo,
            // e aqui ele era somado para todo mundo: o card do BCB Valores a Receber e o da CND
            // Federal pediam "data de nascimento" de um CNPJ. `/app/consultas` sempre fez o
            // recorte (`consulta-fontes.js`: `if (alvo.tipoPessoa === 'PF')`) — o canvas não fazia.
            //
            // Requisito da AÇÃO e requisito do ALVO valem para PF e PJ. São separados de
            // `requisitos_pf` porque a UF da Pesquisa Prévia é parâmetro comercial da busca, não
            // dado pessoal de uma PF. Calculado ANTES da aplicabilidade: o que o painel ainda vai
            // perguntar decide se a fonte está indisponível ou apenas incompleta.
            $requisitosPf = $tipoPessoa === 'PF' ? array_values((array) $fonte['requisitos_pf']) : [];
            // 🔴 Documento de identidade (RG × CIN) — OU exclusivo que `requisitos_pf`, sendo uma
            // lista E, não expressa (mesmo motivo do `AplicabilidadeMatriz::requisitos_pf_alternativos`
            // em `/app/consultas`). Achatado aqui de propósito: `requisitosFaltantes()` não conhece
            // RG/CIN pelo perfil durável nenhuma das duas vezes (não estão em
            // `IDENTIDADE_PF_CONHECIVEL`), então as duas sempre voltam como "falta perguntar" —
            // exatamente o que abre a fase 2 pedindo o campo, em vez do painel travar mudo com
            // "TJSP exige RG (ou CIN)" sem nenhum lugar para digitar.
            $gruposDocumento = $tipoPessoa === 'PF' ? (array) ($fonte['requisitos_pf_alternativos'] ?? []) : [];
            $camposDocumento = array_values(array_unique(array_merge([], ...$gruposDocumento)));
            $requisitosAcao = array_values(array_unique(array_merge(
                $requisitosPf,
                $camposDocumento,
                (array) ($fonte['requisitos_alvo'] ?? []),
                (array) ($meta['requisitos_acao'] ?? []),
            )));
            $requisitosFaltantes = $this->requisitosFaltantes($requisitosAcao, $identidadePf);

            $aplicavelAoAlvo = $contrato === null || $contrato->aplicavelPara($contextoFonte);
            // 🔴 Falta de dado que o PAINEL colhe não é indisponibilidade. `aplicavelPara()` de
            // `CndFederalFonte` e `BcbValoresReceberFonte` reprova o alvo só porque o nascimento
            // ainda não foi informado — e o painel imprimia o motivo como beco sem saída, sem
            // botão e sem campo, enquanto `/app/consultas` pergunta e segue. Aqui a fonte é
            // reavaliada com os requisitos de identidade PF supostos preenchidos: se ela passa,
            // continua ofertada e o formulário (fase 2, ou o campo de nascimento no próprio card)
            // colhe o que falta antes de executar.
            //
            // ⚠️ O preenchimento é HIPOTÉTICO e morre aqui: serve para decidir a oferta, nunca
            // viaja para a execução. Quem cobra continua recebendo o valor digitado pelo usuário,
            // e `aplicavelPara()` roda de novo no job com o dado de verdade.
            $suprivelPeloPainel = false;

            if (! $aplicavelAoAlvo && $contrato !== null && $requisitosFaltantes !== []) {
                $hipotetico = $contextoFonte;

                foreach ($requisitosFaltantes as $campo) {
                    // 🔴 Além de `IDENTIDADE_PF_CONHECIVEL` (o que o perfil durável PODE saber),
                    // todo `requisitos_pf` da FONTE entra aqui — é fato da pessoa, nunca do pedido
                    // (isso é `requisitos_alvo`/`meta.requisitos_acao`, de fora desta lista). Sem
                    // isto, `genero` (exigido por TODA a família TJSP/TJAL/antecedentes_sp, e nunca
                    // conhecível pelo perfil) barrava a oferta mesmo depois do RG/CIN entrarem em
                    // `$camposDocumento` — a certidão nunca saía de INDISPONÍVEL no canvas, porque
                    // o "hipotético" testava um alvo que ainda reprovava por outro campo.
                    if (! in_array($campo, self::IDENTIDADE_PF_CONHECIVEL, true)
                        && ! in_array($campo, $requisitosPf, true)
                        && ! in_array($campo, $camposDocumento, true)) {
                        continue;
                    }

                    // Valor tem que SOBREVIVER à validação de forma da fonte (não só à checagem de
                    // vazio), senão o teste hipotético reprova pelo motivo errado — medido: `genero`
                    // só aceita M/F/MASCULINO/FEMININO; `cin_expedicao`/`rg_expedicao` são
                    // parseados como DATA antes do "preenchido?" (`AntecedentesSpFonte::cinCompleta`
                    // fazia `dataIso('a informar') === null`); e `nacionalidade`/`estado_civil` do
                    // TJAL viram CÓDIGO por tabela antes do envio (`codigoNacionalidade()`,
                    // `codigoEstadoCivil()`) — texto solto não bate em linha nenhuma da tabela e
                    // `faltandoPf()` continuava vendo "0 de 8 estados civis reconhecidos".
                    $hipotetico[$campo] = match ($campo) {
                        'birthdate' => '1970-01-01',
                        'genero' => 'MASCULINO',
                        'cin_expedicao', 'rg_expedicao' => '2020-01-01',
                        'nacionalidade' => 'Brasileira',
                        'estado_civil' => 'Solteiro',
                        default => 'a informar',
                    };
                }

                $suprivelPeloPainel = $hipotetico !== $contextoFonte
                    && $contrato->aplicavelPara($hipotetico);
            }

            $aplicavelAoAlvo = $aplicavelAoAlvo || $suprivelPeloPainel;
            $selecionavel = (bool) $fonte['selecionavel'] && $aplicavelAoAlvo;
            $motivo = ! $fonte['selecionavel']
                ? $fonte['motivo_manutencao']
                : ($aplicavelAoAlvo ? null : $contrato?->motivoIndisponivel($contextoFonte));
            $contextoTerritorial = in_array($chave, ['sintegra', 'jucesp_completa'], true)
                ? ($domiciliadaExterior
                    ? 'Entidade domiciliada no exterior · Receita Federal via Minha Receita'
                    : ($ufContexto !== ''
                        ? "UF da sede: {$ufContexto} · {$ufOrigem}"
                        : 'UF da sede não identificada'))
                : null;

            $coberturas = collect((array) ($fonte['especificidades'] ?? []))
                ->filter(fn ($item) => is_array($item) && trim((string) ($item['modal'] ?? '')) !== '')
                ->map(fn (array $item) => [
                    'modal' => (string) $item['modal'],
                    'rotulo' => (string) ($item['rotulo'] ?? 'Ver cobertura'),
                    'texto' => (string) ($item['texto'] ?? ''),
                ])
                ->values()
                ->all();

            $expansoes[] = [
                'tipo' => 'fonte',
                'chaves' => [$chave],
                'titulo' => $meta['titulo'],
                'explica' => $meta['explica'],
                // O drawer não mantém um catálogo visual paralelo: consome a mesma marca local
                // já resolvida por `CatalogoFontesAvulsas` para a vitrine de Consultas.
                'orgao_nome' => $fonte['orgao_nome'] ?? null,
                'orgao_logo' => $fonte['orgao_logo'] ?? null,
                'orgao_logo_fundo' => $fonte['orgao_logo_fundo'] ?? null,
                'contexto_territorial' => $contextoTerritorial,
                // Cobertura declarada pelo MESMO catálogo de `/app/consultas`. O canvas só
                // transporta o contrato; os painéis pesquisáveis continuam sendo os partials
                // canônicos, sem copiar município, UF, preço ou data de medição para o JS.
                'coberturas' => $coberturas,
                ...$this->ofertaDoCatalogo($fonte, (bool) $selecionavel),
                'disponivel' => $selecionavel,
                'motivo' => $motivo,
                'sensivel' => (bool) $fonte['sensivel'],
                // Já entregue para este documento nesta conta. O painel troca o rótulo do botão
                // para "Consultar novamente" e mostra a data — repetir uma fonte paga cobra de
                // novo, e a tela não pode esconder isso atrás de um botão com cara de primeira vez.
                'ja_consultada' => isset($jaConsultadas[$chave]) || ($chave === 'cadastro' && $fichaPublica !== []),
                'consultada_em' => $jaConsultadas[$chave] ?? null,
                // 🔴 O caso em que o dado JÁ ESTÁ NA TELA sem nenhum lote: a rede do canvas é
                // derivada da MESMA origem gratuita do `cadastro` (minhareceita), então razão
                // social e QSA aparecem no quadro antes de qualquer consulta registrada. O botão
                // dizia "Consultar sem custo" para algo que o usuário estava vendo — sem esta
                // marca a tela não tem como explicar o que a consulta acrescenta (o registro na
                // conta, com comprovante).
                'ja_no_quadro' => $chave === 'cadastro'
                    && $fichaPublica !== []
                    && ! isset($jaConsultadas[$chave]),
                // Parâmetros que a TELA preenche sozinha, sem perguntar: fato público do alvo
                // (hoje a abertura da PJ, exigida pelo BCB Valores a Receber) que o cadastro local
                // ainda não tem. Viajam no `dados_pf` do POST canônico, com o mesmo validador.
                'parametros_automaticos' => $parametrosAutomaticos,
                'requisitos_pf' => $requisitosPf,
                'requisitos_acao' => $requisitosAcao,
                // O que AINDA falta depois do perfil PF. O painel continua sendo o formulário
                // completo; o canvas só deixa de mandar para lá quem já não tem o que preencher.
                'requisitos_faltantes' => $requisitosFaltantes,
                // Grupos do documento de identidade (RG × CIN) — os campos já viajam achatados em
                // `requisitos_faltantes` (é o que abre a fase 2), isto aqui é só para a fase 2
                // conseguir dizer "um OU outro" em vez de pedir os dois como se fossem obrigatórios
                // juntos. Ver a mesma estrutura em `CatalogoFontesAvulsas`/`consulta-fontes.js`.
                'requisitos_pf_alternativos' => $gruposDocumento,
                // O dump da RFB só expõe seis dígitos do CPF do sócio. Antes de cobrar uma PF,
                // o canvas confirma que nome e CPF do cadastro pertencem à mesma pessoa e envia
                // o nome conferido no `dados_pf` do caminho canônico de execução.
                'confirma_identidade' => $tipoPessoa === 'PF' && $chave === 'participacao_societaria',
                // Fixa = sempre no painel, não desligável no catálogo. Opcional = escolhida neste
                // caso e removível pelo mesmo modal.
                'fixa' => (bool) ($meta['fixa'] ?? false),
                // 🔴 Dado sensível (LGPD art. 11) exige finalidade declarada, e o campo mora no
                // painel: executar daqui só devolveria o 422 de `executarFontes` pedindo a
                // declaração. A oferta continua visível e vira caminho para `/app/consultas`.
                'exige_finalidade_sensivel' => (bool) $fonte['sensivel'],
            ];
        }

        return response()->json([
            'success' => true,
            'documento' => $documento,
            'documento_formatado' => $this->grafo->documentoFormatado($documento),
            'tipo_pessoa' => $tipoPessoa,
            'alvo' => $alvo,
            // A razão oficial elimina a digitação no formulário "Guardar". Se a origem estiver
            // indisponível ou não encontrar o CNPJ, `null` mantém o campo manual como fallback.
            'nome_sugerido' => $nomeSugerido,
            'nome_origem' => $nomeSugerido !== null ? 'Receita Federal via Minha Receita' : null,
            // A raiz é a entidade gerida (Cliente); os demais nós são entidades observadas
            // (Participantes investigados) no contexto dela. O servidor rederiva esta decisão.
            'cadastro_destino' => $ehAlvoPrincipal ? 'cliente' : 'participante',
            'cliente_raiz' => $clienteRaiz ? [
                'id' => $clienteRaiz->id,
                'nome' => $clienteRaiz->nomeExibicao() ?: $investigacao->nome,
            ] : null,
            'requer_cliente_raiz' => ! $ehAlvoPrincipal && $clienteRaiz === null,
            'expansoes' => $expansoes,
            // O canvas não pergunta o modal genérico. A posição no grafo já responde: raiz vira
            // Cliente por clique explícito; relacionado vira Participante investigado desse Cliente.
            // Uma raiz antiga pode já estar em Participantes. Ela continua guardável para que o
            // clique explícito a promova a Cliente pelo mesmo mecanismo transacional de identidade.
            'guardavel' => $alvo === null || $participantePrincipal,
            // PF exige finalidade LGPD — declarada UMA vez para a diligência inteira e herdada
            // por cada pessoa guardada a partir dela.
            'exige_finalidade' => ! $alvo && $tipoPessoa === 'PF' && $investigacao->finalidadeDeclarada() === null,
            'finalidade_declarada' => $investigacao->finalidadeDeclarada(),
        ]);
    }

    /**
     * O catálogo inteiro, como ele já é vendido, para escolher o que aparece no painel do nó.
     *
     * 🔴 **Leitura pura: não cobra, não executa e não escreve nada.** Preço, estado, motivo de
     * manutenção e marca do órgão saem do MESMO `CatalogoFontesAvulsas` de `/app/consultas` —
     * o canvas não mantém uma vitrine paralela, senão a tela promete um número e o dia seguinte
     * cobra outro.
     *
     * As fontes de `EXPANSOES` voltam marcadas com `fixa: true`: já estão no painel, o modal as
     * mostra selecionadas com o ícone de fixada e não deixa desmarcá-las.
     */
    public function catalogo(Request $request, int $id): JsonResponse
    {
        if (! Auth::check()) {
            return response()->json(['success' => false, 'error' => 'Não autenticado.'], 401);
        }

        if (! BuscaBens::liberada()) {
            return response()->json(['success' => false, 'error' => 'Produto ainda não liberado.'], 403);
        }

        $user = Auth::user();
        $investigacao = Investigacao::doUsuario($user->id)->whereKey($id)->first();

        if (! $investigacao) {
            return response()->json(['success' => false, 'error' => 'Investigação não encontrada.'], 404);
        }

        // O nó de onde o modal foi aberto decide o filtro: catálogo de PF não é o de PJ, e mostrar
        // o que não roda naquele documento é oferecer o que a tela recusaria a executar depois.
        $documento = Documento::normalizar((string) $request->query('documento', '')) ?? '';
        $tipoPessoa = strlen($documento) === 11 ? 'PF' : (strlen($documento) === 14 ? 'PJ' : null);

        if ($tipoPessoa === null) {
            $tipoPessoa = strtoupper(trim((string) $request->query('tipo_pessoa', 'PJ'))) === 'PF' ? 'PF' : 'PJ';
        }

        $escolhidas = $investigacao->fontesEscolhidas();
        $fixas = array_keys(array_filter(
            self::EXPANSOES,
            fn (array $meta) => in_array($tipoPessoa, $meta['tipos'], true),
        ));

        $grupos = [];

        foreach ($this->catalogo->grupos($tipoPessoa, $user->id) as $chaveGrupo => $grupo) {
            $fontes = [];

            foreach ($grupo['fontes'] as $fonte) {
                $chave = (string) $fonte['chave'];

                if (in_array($chave, self::CATALOGO_FORA_DO_CANVAS, true)) {
                    continue;
                }

                $restrita = $fonte['estado'] === 'restrita';
                $fixa = ! $restrita && in_array($chave, $fixas, true);

                $fontes[] = [
                    'chave' => $chave,
                    'nome' => (string) $fonte['nome'],
                    'descricao' => (string) ($fonte['descricao'] ?? ''),
                    ...$this->ofertaDoCatalogo($fonte, (bool) $fonte['selecionavel']),
                    'orgao_nome' => $fonte['orgao_nome'] ?? null,
                    'orgao_logo' => $fonte['orgao_logo'] ?? null,
                    'orgao_logo_fundo' => $fonte['orgao_logo_fundo'] ?? null,
                    'esfera_label' => (string) ($fonte['esfera_label'] ?? ''),
                    'disponivel' => (bool) $fonte['selecionavel'],
                    'estado_label' => (string) ($fonte['estado_label'] ?? ''),
                    'motivo' => $fonte['motivo_manutencao'] ?? null,
                    'sensivel' => (bool) $fonte['sensivel'],
                    // Fixa vem sempre marcada e sem checkbox editável: é o piso do painel.
                    'fixa' => $fixa,
                    'selecionada' => ! $restrita && ($fixa || in_array($chave, $escolhidas, true)),
                ];
            }

            if ($fontes !== []) {
                $grupos[] = [
                    'chave' => (string) $chaveGrupo,
                    'label' => (string) $grupo['label'],
                    'fontes' => $fontes,
                ];
            }
        }

        return response()->json([
            'success' => true,
            'tipo_pessoa' => $tipoPessoa,
            'documento' => $documento !== '' ? $documento : null,
            'limite' => self::MAX_FONTES_CATALOGO,
            'escolhidas' => $escolhidas,
            'grupos' => $grupos,
        ]);
    }

    /**
     * Guarda quais fontes opcionais este caso mostra no painel do nó.
     *
     * 🔴 Escolher fonte **não consulta e não cobra**: só liga o card no drawer. Quem cobra segue
     * sendo `ConsultaController::executarFontes`, no clique explícito do botão de cada card.
     *
     * Chave fixa mandada pelo navegador é descartada em silêncio (ela já está no painel por
     * definição), e chave que não existe no catálogo é recusada — o jsonb não guarda nome de
     * fonte inventado.
     */
    public function salvarCatalogo(Request $request, int $id): JsonResponse
    {
        if (! Auth::check()) {
            return response()->json(['success' => false, 'error' => 'Não autenticado.'], 401);
        }

        if (! BuscaBens::liberada()) {
            return response()->json(['success' => false, 'error' => 'Produto ainda não liberado.'], 403);
        }

        $user = Auth::user();
        $investigacao = Investigacao::doUsuario($user->id)->whereKey($id)->first();

        if (! $investigacao) {
            return response()->json(['success' => false, 'error' => 'Investigação não encontrada.'], 404);
        }

        $validated = $request->validate([
            'chaves' => 'present|array|max:200',
            'chaves.*' => 'string|max:60',
        ]);

        // Catálogo dos DOIS tipos de pessoa: a escolha vale para a diligência, e o modal aberto
        // num nó PF não pode apagar a fonte de PJ que o caso já usava em outro nó.
        $doCatalogo = collect($this->catalogo->grupos(null, $user->id))
            ->flatMap(fn (array $grupo) => $grupo['fontes'])
            ->where('estado', '!=', 'restrita')
            ->pluck('chave')
            ->all();

        $recusadas = [];
        $chaves = [];

        foreach ($validated['chaves'] as $bruta) {
            $chave = trim((string) $bruta);

            if (isset(self::EXPANSOES[$chave])) {
                continue;
            }

            if (! in_array($chave, $doCatalogo, true)) {
                $recusadas[] = $chave;

                continue;
            }

            if (! in_array($chave, $chaves, true)) {
                $chaves[] = $chave;
            }
        }

        if ($recusadas !== []) {
            return response()->json([
                'success' => false,
                'error' => 'Fonte fora do catálogo: '.implode(', ', array_slice($recusadas, 0, 5)).'.',
            ], 422);
        }

        if (count($chaves) > self::MAX_FONTES_CATALOGO) {
            return response()->json([
                'success' => false,
                'error' => 'Máximo de '.self::MAX_FONTES_CATALOGO.' fontes adicionais por investigação. '
                    .'Para comprar em lote, use o painel de consultas.',
            ], 422);
        }

        $grafo = (array) ($investigacao->grafo ?? []);
        $grafo['catalogo_fontes'] = $chaves;
        $investigacao->forceFill(['grafo' => $grafo])->save();

        return response()->json([
            'success' => true,
            'chaves' => $chaves,
            'total' => count($chaves),
        ]);
    }

    /**
     * Registra que um nó mascarado deve ser ampliado pelo snapshot local da RFB.
     *
     * Não cria participante, não deduz CPF e não congela empresas no jsonb. Só o id determinístico
     * do nó fica salvo; o `GrafoService` refaz máscara + nome na base vigente em cada abertura.
     */
    public function expandirMascarado(Request $request, int $id): JsonResponse
    {
        if (! Auth::check()) {
            return response()->json(['success' => false, 'error' => 'Não autenticado.'], 401);
        }

        if (! BuscaBens::liberada()) {
            return response()->json(['success' => false, 'error' => 'Produto ainda não liberado.'], 403);
        }

        $investigacao = Investigacao::doUsuario(Auth::id())->find($id);

        if (! $investigacao) {
            return response()->json(['success' => false, 'error' => 'Investigação não encontrada.'], 404);
        }

        $validated = $request->validate([
            'no_id' => ['required', 'string', 'regex:/^masc_[a-f0-9]{16}$/'],
            // O servidor não aceita mais uma expansão silenciosa. O usuário precisa reconhecer
            // explicitamente que máscara + nome não revelam o CPF completo nem provam identidade.
            'hipotese_confirmada' => ['required', 'accepted'],
        ]);
        $noId = $validated['no_id'];
        $derivado = $this->grafo->derivarInvestigacao((int) Auth::id(), $investigacao);
        $no = collect($derivado['nos'] ?? [])
            ->first(fn (array $candidato) => ($candidato['id'] ?? null) === $noId);

        if (! is_array($no)
            || ($no['estado'] ?? null) !== GrafoService::NO_INCOMPLETO
            || ! empty($no['raiz_provisoria'])
            || ParticipacaoSocietaria::normalizarMascara((string) ($no['mascara'] ?? '')) === null
            || trim((string) ($no['rotulo'] ?? '')) === '') {
            return response()->json([
                'success' => false,
                'error' => 'Este nó mascarado não está disponível nesta investigação.',
            ], 422);
        }

        if (! $this->participacoes->disponivel()) {
            return response()->json([
                'success' => false,
                'error' => 'Base societária da Receita temporariamente indisponível.',
            ], 503);
        }

        $expansoes = $investigacao->expansoesMascaradas();
        $confirmadas = $investigacao->expansoesMascaradasConfirmadas();
        $jaSelecionada = in_array($noId, $expansoes, true);
        $jaExpandida = in_array($noId, $confirmadas, true);

        if (! $jaSelecionada && count($expansoes) >= GrafoService::MAX_EXPANSOES_MASCARADAS) {
            return response()->json([
                'success' => false,
                'error' => 'Limite de expansões mascaradas atingido nesta investigação.',
            ], 422);
        }

        if (! $jaExpandida) {
            $grafo = (array) ($investigacao->grafo ?? []);
            $grafo['expansoes_mascaradas'] = $jaSelecionada ? $expansoes : [...$expansoes, $noId];
            $grafo['expansoes_mascaradas_confirmadas'] = [...$confirmadas, $noId];
            $investigacao->forceFill(['grafo' => $grafo])->save();
        }

        return response()->json([
            'success' => true,
            'ja_expandida' => $jaExpandida,
        ]);
    }

    /**
     * Abre ou fecha o hub de consultas de um alvo.
     *
     * 🔴 **Não consulta e não cobra.** O hub só troca de estado; o que aparece dentro dele é
     * releitura de `consulta_resultados`, que a conta já pagou. Escrita mínima no jsonb: o id do
     * hub, que é INTENÇÃO de exibição — fonte, data e status nunca são congelados
     * (`Investigacao::expansoesConsultas()`).
     *
     * O id é conferido contra o grafo DERIVADO, não aceito do payload: hub que não existe nesta
     * investigação não vira chave salva.
     */
    public function expandirConsultas(Request $request, int $id): JsonResponse
    {
        if (! Auth::check()) {
            return response()->json(['success' => false, 'error' => 'Não autenticado.'], 401);
        }

        if (! BuscaBens::liberada()) {
            return response()->json(['success' => false, 'error' => 'Produto ainda não liberado.'], 403);
        }

        $investigacao = Investigacao::doUsuario(Auth::id())->find($id);

        if (! $investigacao) {
            return response()->json(['success' => false, 'error' => 'Investigação não encontrada.'], 404);
        }

        $validated = $request->validate([
            'no_id' => ['required', 'string', 'regex:/^cons_[a-f0-9]{14}$/'],
        ]);
        $noId = $validated['no_id'];

        $derivado = $this->grafo->derivarInvestigacao((int) Auth::id(), $investigacao);
        $existe = collect($derivado['nos'] ?? [])->contains(
            fn (array $no) => ($no['id'] ?? null) === $noId
                && ($no['estado'] ?? null) === GrafoService::NO_CONSULTA
                && ! empty($no['consulta']['hub']),
        );

        if (! $existe) {
            return response()->json([
                'success' => false,
                'error' => 'Este grupo de consultas não existe nesta investigação.',
            ], 422);
        }

        $expansoes = $investigacao->expansoesConsultas();
        $aberta = in_array($noId, $expansoes, true);

        $grafo = (array) ($investigacao->grafo ?? []);
        $grafo['expansoes_consultas'] = $aberta
            ? array_values(array_diff($expansoes, [$noId]))
            : [...$expansoes, $noId];
        $investigacao->forceFill(['grafo' => $grafo])->save();

        return response()->json(['success' => true, 'aberta' => ! $aberta]);
    }

    /**
     * Abre ou fecha uma pasta de folhas do quadro (`Telefones · 10`, `Imóveis · 18`).
     *
     * 🔴 **Não consulta e não cobra.** É o mesmo interruptor do hub de consultas: o conteúdo da
     * pasta é rederivado de `bens_encontrados` e das fichas já pagas a cada abertura, e o jsonb
     * guarda só o id — que é INTENÇÃO (`Investigacao::expansoesInformacoes()`).
     *
     * O id é conferido contra o grafo DERIVADO. Pasta que não existe nesta investigação não vira
     * chave salva, e um id inventado no payload não abre nada.
     */
    public function expandirInformacoes(Request $request, int $id): JsonResponse
    {
        if (! Auth::check()) {
            return response()->json(['success' => false, 'error' => 'Não autenticado.'], 401);
        }

        if (! BuscaBens::liberada()) {
            return response()->json(['success' => false, 'error' => 'Produto ainda não liberado.'], 403);
        }

        $investigacao = Investigacao::doUsuario(Auth::id())->find($id);

        if (! $investigacao) {
            return response()->json(['success' => false, 'error' => 'Investigação não encontrada.'], 404);
        }

        $validated = $request->validate([
            'no_id' => ['required', 'string', 'regex:/^grp_[a-f0-9]{14}$/'],
        ]);
        $noId = $validated['no_id'];

        $derivado = $this->grafo->derivarInvestigacao((int) Auth::id(), $investigacao);
        $existe = collect($derivado['nos'] ?? [])->contains(
            fn (array $no) => ($no['id'] ?? null) === $noId && ($no['estado'] ?? null) === GrafoService::NO_GRUPO,
        );

        if (! $existe) {
            return response()->json([
                'success' => false,
                'error' => 'Este grupo não existe nesta investigação.',
            ], 422);
        }

        $expansoes = $investigacao->expansoesInformacoes();
        $aberta = in_array($noId, $expansoes, true);

        $grafo = (array) ($investigacao->grafo ?? []);
        $grafo['expansoes_informacoes'] = $aberta
            ? array_values(array_diff($expansoes, [$noId]))
            : [...$expansoes, $noId];
        $investigacao->forceFill(['grafo' => $grafo])->save();

        return response()->json(['success' => true, 'aberta' => ! $aberta]);
    }

    /**
     * Dossiê daquele documento. Relações, consultas, bens e processos vêm do acervo do usuário;
     * para CNPJ, a ficha aberta da RFB é complementada pela Minha Receita com cache de 12 h.
     * Nenhuma das duas leituras atualiza cadastro, cria alvo ou gera cobrança.
     */
    /**
     * Satélite e fachada do endereço de um nó de localização.
     *
     * O `$token` é a chave de cache de um endereço que o servidor LEU da ficha ao montar o grafo —
     * o navegador não escolhe o que geocodificar. Token expirado devolve 404 e a tela recarrega o
     * grafo para ganhar um novo, em vez de insistir num endereço que ninguém mais reconhece.
     */
    public function previaLocalizacao(Request $request, int $id, string $token): JsonResponse
    {
        if (! Auth::check()) {
            return response()->json(['success' => false, 'error' => 'Não autenticado.'], 401);
        }

        if (! BuscaBens::liberada()) {
            return response()->json(['success' => false, 'error' => 'Produto ainda não liberado.'], 403);
        }

        if (! Investigacao::doUsuario(Auth::id())->whereKey($id)->exists()) {
            return response()->json(['success' => false, 'error' => 'Investigação não encontrada.'], 404);
        }

        $previa = $this->previaLocalizacao->resolverPorToken($token);

        if ($previa === null) {
            return response()->json(['success' => false, 'error' => 'Prévia indisponível.'], 404);
        }

        return response()->json(['success' => true, 'previa' => $previa]);
    }

    /**
     * O dossiê do nó: tudo que o acervo da conta sabe sobre um documento — e as CORRELAÇÕES que só
     * aparecem quando esses registros são postos lado a lado.
     *
     * Leitura autenticada e limitada: nunca devolve o json bruto de uma fonte, nunca alcança o
     * acervo de outra conta e nunca dispara chamada paga. A única leitura fora do acervo é a ficha
     * cadastral pública de CNPJ, normalizada e servida do cache gratuito de 12h.
     *
     * A montagem inteira mora em `App\Services\Investigacao\DossieDoNo` — o controller responde
     * por autenticação, gate e validação do documento.
     */
    public function informacoes(Request $request, int $id): JsonResponse
    {
        if (! Auth::check()) {
            return response()->json(['success' => false, 'error' => 'Não autenticado.'], 401);
        }

        if (! BuscaBens::liberada()) {
            return response()->json(['success' => false, 'error' => 'Produto ainda não liberado.'], 403);
        }

        $user = Auth::user();

        if (! Investigacao::doUsuario($user->id)->whereKey($id)->exists()) {
            return response()->json(['success' => false, 'error' => 'Investigação não encontrada.'], 404);
        }

        $documento = preg_replace('/[^0-9]/', '', (string) $request->query('documento', '')) ?? '';

        if (! $this->grafo->documentoValido($documento)) {
            return response()->json(['success' => false, 'error' => 'Documento inválido.'], 422);
        }

        return response()->json(['success' => true] + $this->dossie->paraDocumento($user->id, $documento));
    }

    /**
     * Edita a ficha (Cliente/Participante) de um documento do quadro — só os campos enviados.
     * Regra e motivo de não reusar os `PUT` do cadastro: `EditarFichaDoNo`.
     */
    public function editarFicha(Request $request, int $id, \App\Actions\Investigacao\EditarFichaDoNo $editar): JsonResponse
    {
        if (! Auth::check()) {
            return response()->json(['success' => false, 'error' => 'Não autenticado.'], 401);
        }

        if (! BuscaBens::liberada()) {
            return response()->json(['success' => false, 'error' => 'Produto ainda não liberado.'], 403);
        }

        $user = Auth::user();

        if (! Investigacao::doUsuario($user->id)->whereKey($id)->exists()) {
            return response()->json(['success' => false, 'error' => 'Investigação não encontrada.'], 404);
        }

        $validated = $request->validate([
            'documento' => 'required|string|max:20',
            'nome' => 'nullable|string|max:255',
            'nome_fantasia' => 'nullable|string|max:255',
            'telefone' => ['nullable', 'string', 'max:20', new \App\Rules\TelefoneBr],
            'email' => 'nullable|email|max:255',
            'cep' => ['nullable', 'string', 'regex:/^\d{5}-?\d{3}$/'],
            'endereco' => 'nullable|string|max:255',
            'numero' => 'nullable|string|max:20',
            'complemento' => 'nullable|string|max:100',
            'bairro' => 'nullable|string|max:100',
            'municipio' => 'nullable|string|max:100',
            'uf' => ['nullable', 'string', \App\Support\Uf::regra()],
            'birthdate' => ['nullable', 'string', \App\Support\DataInformada::regra('Data de nascimento')],
            'nome_mae' => 'nullable|string|max:200',
            'uf_nascimento' => ['nullable', 'string', \App\Support\Uf::regra()],
            'uf_nascimento_origem' => ['sometimes', 'required', \Illuminate\Validation\Rule::in(['manual', 'endereco_confirmado'])],
        ]);

        $documento = preg_replace('/[^0-9]/', '', (string) $validated['documento']) ?? '';

        if (! $this->grafo->documentoValido($documento)) {
            return response()->json(['success' => false, 'error' => 'Documento inválido.'], 422);
        }

        unset($validated['documento']);
        $resultado = $editar->execute($user->id, $documento, $validated);

        return response()->json(['success' => true] + $resultado);
    }

    /**
     * Declara a finalidade LGPD da diligência — uma vez, para a investigação inteira.
     *
     * A base legal existe por diligência, não por documento: quem investiga uma rede tem UM motivo,
     * e repetir a pergunta a cada CPF encontrado transforma a declaração em ruído digitado no
     * automático. Cada pessoa guardada a partir do quadro herda este texto em
     * `participantes.origem_ref.lgpd`, gravado pelo caminho canônico (`resolverAlvo`).
     *
     * ⚠️ **Não escreve cadastro nenhum** e **não sobrescreve** declaração anterior: a finalidade é
     * trilha, e trilha reescrita deixa de servir para o que existe. Trocar o motivo de uma
     * diligência já declarada é abrir outra.
     */
    public function finalidade(Request $request, int $id): JsonResponse
    {
        if (! Auth::check()) {
            return response()->json(['success' => false, 'error' => 'Não autenticado.'], 401);
        }

        if (! BuscaBens::liberada()) {
            return response()->json(['success' => false, 'error' => 'Produto ainda não liberado.'], 403);
        }

        $user = Auth::user();
        $investigacao = Investigacao::doUsuario($user->id)->whereKey($id)->first();

        if (! $investigacao) {
            return response()->json(['success' => false, 'error' => 'Investigação não encontrada.'], 404);
        }

        if ($ja = $investigacao->finalidadeDeclarada()) {
            return response()->json(['success' => true, 'finalidade' => $ja, 'ja_declarada' => true]);
        }

        $min = (int) config('advocacia.sensivel.finalidade_min', 10);

        $validated = $request->validate(
            ['finalidade' => 'required|string|min:'.$min.'|max:2000'],
            ['finalidade.required' => 'Descreva a finalidade desta investigação.',
                'finalidade.min' => "A finalidade precisa de pelo menos {$min} caracteres."]
        );

        $investigacao->finalidade_lgpd = trim($validated['finalidade']);
        $investigacao->save();

        return response()->json([
            'success' => true,
            'finalidade' => $investigacao->finalidadeDeclarada(),
            'base_legal' => config('advocacia.sensivel.base_legal'),
        ]);
    }

    /**
     * Registra que o usuário aceitou máscara + nome como hipótese de trabalho neste quadro.
     *
     * Não identifica CPF, não altera a confiança das arestas e não cria `Participante`. É uma
     * decisão auditável da investigação; a fonte continua sendo o snapshot mensal da RFB e o
     * vínculo continua `INDICIO` mesmo depois deste clique.
     */
    public function confirmarHipotese(Request $request, int $id): JsonResponse
    {
        if (! Auth::check()) {
            return response()->json(['success' => false, 'error' => 'Não autenticado.'], 401);
        }

        if (! BuscaBens::liberada()) {
            return response()->json(['success' => false, 'error' => 'Produto ainda não liberado.'], 403);
        }

        $investigacao = Investigacao::doUsuario((int) Auth::id())->find($id);

        if (! $investigacao) {
            return response()->json(['success' => false, 'error' => 'Investigação não encontrada.'], 404);
        }

        if (! $investigacao->alvoEhCpfMascarado()) {
            return response()->json([
                'success' => false,
                'error' => 'Esta investigação já começou por um CPF ou CNPJ completo.',
            ], 422);
        }

        $investigacao->alvo_confirmado_em ??= now();
        $investigacao->save();

        return response()->json([
            'success' => true,
            'confirmada_em' => $investigacao->alvo_confirmado_em?->format('d/m/Y H:i'),
        ]);
    }

    /**
     * A identidade de um sócio que a Receita publica mascarado: conferir, confirmar, recusar, desfazer.
     *
     * ⚠️ **Não cadastra ninguém.** Escrever no cadastro continua sendo trabalho do
     * `ConsultaController::resolverAlvo`, que é onde vivem a associação obrigatória e o safeguard
     * de LGPD; duplicar aquele guard aqui seria criar um segundo portão de dado pessoal para
     * envelhecer sozinho. O que este endpoint grava é só a DECLARAÇÃO — "este `***400228**` é
     * aquele CPF" — dentro da investigação, e sempre conferida contra a máscara da origem.
     *
     * 🔴 A máscara é a trava em todas as ações que gravam: CPF que não bate com o que a Receita
     * publicou para aquele nó é recusado com o motivo escrito. Um payload forjado não gruda CPF
     * nenhum, porque `GrafoService::aplicarIdentificacoes()` refaz a mesma conferência na leitura.
     *
     * Ações:
     * - `conferir` (padrão): só valida e devolve o nome da origem. Não escreve.
     * - `confirmar`: grava a identidade. O nó vira consultável na próxima derivação.
     * - `recusar`: guarda que aquele candidato NÃO é a pessoa, para a sugestão não voltar sempre.
     * - `desfazer`: apaga a identidade declarada e o nó volta a ser incompleto.
     */

    /**
     * "Esta pessoa citada é aquele CPF que já está no quadro" — a resposta do usuário à sugestão
     * de {@see GrafoService::sugerirPessoaJaNoQuadro()}.
     *
     * 🔴 Não consulta origem e não cobra: é declaração, não descoberta. O que ela resolve é o
     * quadro afirmar duas pessoas onde há uma — a mãe que o agregador nomeia por extenso e a sócia
     * que a Receita publica abreviada. Confirmada, as duas relações passam a viver no mesmo nó.
     *
     * O nó e a sugestão são REDERIVADOS aqui: aceitar o par vindo do navegador deixaria qualquer
     * nome ser colado em qualquer CPF por este endpoint.
     */
    public function mesmaPessoa(Request $request, int $id): JsonResponse
    {
        if (! Auth::check()) {
            return response()->json(['success' => false, 'error' => 'Não autenticado.'], 401);
        }

        if (! BuscaBens::liberada()) {
            return response()->json(['success' => false, 'error' => 'Produto ainda não liberado.'], 403);
        }

        $user = Auth::user();
        $investigacao = Investigacao::doUsuario($user->id)->find($id);

        if (! $investigacao) {
            return response()->json(['success' => false, 'error' => 'Investigação não encontrada.'], 404);
        }

        $validated = $request->validate([
            'no_id' => 'required|string|max:80',
            'documento' => 'required|string|max:20',
            'acao' => 'nullable|in:confirmar,recusar',
        ]);

        $documento = Documento::normalizar((string) $validated['documento']) ?? '';

        if (! Cpf::valido($documento)) {
            return response()->json(['success' => false, 'error' => 'CPF inválido.'], 422);
        }

        $derivado = $this->grafo->derivarInvestigacao($user->id, $investigacao);
        $no = collect($derivado['nos'] ?? [])
            ->first(fn (array $candidato) => ($candidato['id'] ?? null) === $validated['no_id']);

        // Só vale para o nó que a própria derivação sugeriu, e só para o CPF que ela sugeriu: é o
        // que impede este endpoint de virar "cole este nome neste CPF". O `is_array` vem ANTES de
        // ler a sugestão: com `no_id` desconhecido, `$no` é null e indexá-lo emite warning.
        $sugerido = is_array($no)
            ? collect($no['sugestoes_pessoa'] ?? [])
                ->first(fn (array $s) => ($s['documento'] ?? null) === $documento
                    && trim((string) ($s['nome_citado'] ?? '')) !== '')
            : null;

        if ($sugerido === null) {
            return response()->json([
                'success' => false,
                'error' => 'Este nó não tem essa sugestão de identidade.',
            ], 422);
        }

        // 🔴 O nome declarado é o da CITAÇÃO, nunca o do card onde se clicou. A pergunta aparece
        // nos dois nós, e do lado da pessoa com CPF `$no['rotulo']` é o nome dela — usá-lo aqui
        // gravaria a identidade sob a chave errada, e a fusão simplesmente não aconteceria ao
        // reabrir o quadro. Quem sabe qual dos dois é a citação é a própria derivação.
        $chave = [
            'user_id' => $user->id,
            // 🔴 Sentinela, NUNCA a máscara do CPF escolhido. Derivá-la do próprio CPF fazia a
            // reconferência da rederivação bater sempre (tautologia) e jogava esta linha no mesmo
            // balde do sócio mascarado: confirmar uma sócia passava a fundir qualquer citação
            // homônima em silêncio, em qualquer quadro. Aqui a prova é o nome e o clique — não há
            // dígito publicado para conferir, e fingir que há é pior que admitir.
            'mascara' => IdentidadeDeclarada::CITADA,
            'nome_canonico' => NomeCanonico::normalizar((string) $sugerido['nome_citado']),
        ];

        if (($validated['acao'] ?? 'confirmar') === 'recusar') {
            IdentidadeDeclarada::updateOrCreate(
                $chave + ['documento' => $documento],
                ['decisao' => IdentidadeDeclarada::RECUSADA, 'investigacao_id' => $investigacao->id],
            );

            return response()->json(['success' => true, 'acao' => 'recusar', 'no_id' => $validated['no_id']]);
        }

        IdentidadeDeclarada::where($chave)->delete();
        IdentidadeDeclarada::create($chave + [
            'documento' => $documento,
            'decisao' => IdentidadeDeclarada::CONFIRMADA,
            'investigacao_id' => $investigacao->id,
        ]);

        return response()->json([
            'success' => true,
            'acao' => 'confirmar',
            'no_id' => $validated['no_id'],
            'no_id_novo' => $this->grafo->idPessoa($documento),
            'documento_formatado' => $this->grafo->documentoFormatado($documento),
        ]);
    }

    public function identificar(Request $request, int $id): JsonResponse
    {
        if (! Auth::check()) {
            return response()->json(['success' => false, 'error' => 'Não autenticado.'], 401);
        }

        if (! BuscaBens::liberada()) {
            return response()->json(['success' => false, 'error' => 'Produto ainda não liberado.'], 403);
        }

        $user = Auth::user();
        $investigacao = Investigacao::doUsuario($user->id)->find($id);

        if (! $investigacao) {
            return response()->json(['success' => false, 'error' => 'Investigação não encontrada.'], 404);
        }

        $validated = $request->validate([
            'no_id' => 'required|string|max:80',
            'documento' => 'required_unless:acao,desfazer|nullable|string|max:20',
            'acao' => 'nullable|in:conferir,confirmar,recusar,desfazer',
        ]);

        $acao = $validated['acao'] ?? 'conferir';
        $noId = $validated['no_id'];

        // Desfazer não olha o nó: ele já foi promovido, então o `masc_…` não existe mais no grafo.
        // Quem identifica a declaração é a chave (máscara, nome canônico), reconstruída do id.
        if ($acao === 'desfazer') {
            $apagadas = IdentidadeDeclarada::doUsuario($user->id)
                ->where('decisao', IdentidadeDeclarada::CONFIRMADA)
                ->get(['id', 'mascara', 'nome_canonico'])
                ->filter(fn (IdentidadeDeclarada $i) => $this->grafo->idMascarado($i->mascara, $i->nome_canonico) === $noId);

            if ($apagadas->isEmpty()) {
                return response()->json(['success' => false, 'error' => 'Não há identidade confirmada neste nó.'], 422);
            }

            IdentidadeDeclarada::whereIn('id', $apagadas->pluck('id'))->delete();

            return response()->json(['success' => true, 'acao' => 'desfazer', 'no_id' => $noId]);
        }

        $documento = Documento::normalizar((string) ($validated['documento'] ?? '')) ?? '';

        // Um `CPF inválido.` seco cobria dois defeitos diferentes — número incompleto e número
        // impossível — e quem digitou o CPF certo com um dígito trocado lia a recusa como bug da
        // tela. O motivo agora vem escrito, e é o mesmo que o campo já diz antes do POST.
        if (strlen($documento) !== 11) {
            return response()->json([
                'success' => false,
                'error' => 'CPF incompleto: são 11 dígitos, vieram '.strlen($documento).'.',
            ], 422);
        }

        if (! Cpf::valido($documento)) {
            return response()->json([
                'success' => false,
                'error' => 'CPF inválido: os dígitos verificadores de '.Cpf::formatar($documento)
                    .' não fecham. Confira o final do número.',
            ], 422);
        }

        // O nó é re-derivado, nunca lido do payload: o nome e a máscara têm de vir da origem.
        $grafo = $this->grafo->derivarInvestigacao($user->id, $investigacao);
        $no = collect($grafo['nos'])->firstWhere('id', $noId);

        // Sócio que o quadro identificou SOZINHO (`GrafoService::promoverPeloQuadro`) já não existe
        // como `masc_…`: virou o nó do CPF. A única resposta que cabe é "não é ela", e a máscara e
        // o nome dela vêm da identificação re-derivada — nunca do payload.
        if (! $no && $acao === 'recusar') {
            $inferido = collect($grafo['nos'])->first(
                fn (array $n) => ($n['identificacao']['no_id'] ?? null) === $noId
                    && ($n['identificacao']['origem'] ?? null) === 'automatica'
                    && ($n['identificacao']['documento'] ?? null) === $documento,
            );

            if ($inferido) {
                $no = [
                    'estado' => GrafoService::NO_INCOMPLETO,
                    'mascara' => $inferido['identificacao']['mascara'],
                    'rotulo' => $inferido['identificacao']['nome'],
                ];
            }
        }

        if (! $no || $no['estado'] !== GrafoService::NO_INCOMPLETO) {
            return response()->json([
                'success' => false,
                'error' => 'Este nó não está esperando um CPF.',
            ], 422);
        }

        if (ParticipacaoSocietaria::mascara($documento) !== $no['mascara']) {
            return response()->json([
                'success' => false,
                'error' => 'Este CPF não bate com a máscara publicada pela Receita para '
                    .$no['rotulo'].' ('.$no['mascara'].'). Confira os dígitos do meio.',
            ], 422);
        }

        $chave = [
            'user_id' => $user->id,
            'mascara' => (string) $no['mascara'],
            'nome_canonico' => NomeCanonico::normalizar((string) $no['rotulo']),
        ];

        if ($acao === 'recusar') {
            IdentidadeDeclarada::updateOrCreate(
                $chave + ['documento' => $documento],
                ['decisao' => IdentidadeDeclarada::RECUSADA, 'investigacao_id' => $investigacao->id],
            );

            return response()->json(['success' => true, 'acao' => 'recusar', 'no_id' => $noId]);
        }

        $resposta = [
            'success' => true,
            'acao' => $acao,
            'no_id' => $noId,
            'documento' => $documento,
            'documento_formatado' => $this->grafo->documentoFormatado($documento),
            // 🔴 O nome devolvido é o da ORIGEM, e é ele que o cadastro tem de receber quando o
            // documento ainda não estiver na base: é assim que ele fica pesquisável pelo nome que
            // a Receita publica, e não por um apelido digitado à mão.
            'nome' => $no['rotulo'],
            'nome_canonico' => NomeCanonico::normalizar((string) $no['rotulo']),
        ];

        if ($acao === 'confirmar') {
            // Uma pessoa por (máscara, nome): confirmar um CPF apaga a declaração anterior daquele
            // par — inclusive a recusa, porque quem confirma acabou de dizer que é ela.
            IdentidadeDeclarada::where($chave)->delete();
            IdentidadeDeclarada::create($chave + [
                'documento' => $documento,
                'decisao' => IdentidadeDeclarada::CONFIRMADA,
                'investigacao_id' => $investigacao->id,
            ]);

            $resposta['no_id_novo'] = $this->grafo->idPessoa($documento);
        }

        return response()->json($resposta);
    }

    /**
     * Salva LAYOUT. Nunca fato.
     *
     * 🔴 A validação é a trava do modelo: o POST só consegue escrever apresentação e anotações do
     * usuário (nota, imagem, vínculo manual e remoção do quadro). Aceitar o payload inteiro do
     * canvas deixaria o cliente gravar razão social ou vínculo oficial no jsonb, e a próxima
     * abertura leria como verdade um texto que o usuário escreveu — num canvas usado para decidir
     * penhora.
     */
    public function salvar(Request $request, int $id): JsonResponse
    {
        if (! Auth::check()) {
            return response()->json(['success' => false, 'error' => 'Não autenticado.'], 401);
        }

        if (! BuscaBens::liberada()) {
            return response()->json(['success' => false, 'error' => 'Produto ainda não liberado.'], 403);
        }

        $investigacao = Investigacao::doUsuario(Auth::id())->find($id);

        if (! $investigacao) {
            return response()->json(['success' => false, 'error' => 'Investigação não encontrada.'], 404);
        }

        $validated = $request->validate([
            'nome' => 'nullable|string|max:120',
            'viewport.x' => 'nullable|numeric|between:-1000000,1000000',
            'viewport.y' => 'nullable|numeric|between:-1000000,1000000',
            'viewport.zoom' => 'nullable|numeric|between:0.25,2.5',
            'viewport.layout_version' => 'nullable|integer|between:1,100',
            'nos' => 'nullable|array|max:'.GrafoService::MAX_NOS,
            'nos.*.id' => 'required|string|max:80',
            'nos.*.x' => 'nullable|numeric|between:-1000000,1000000',
            'nos.*.y' => 'nullable|numeric|between:-1000000,1000000',
            'nos.*.fixado' => 'nullable|boolean',
            'nos.*.oculto' => 'nullable|boolean',
            'nos.*.nota' => 'nullable|string|max:2000',
            // Só o nó manual (`man_…`/`img_…`) carrega conteúdo próprio.
            'nos.*.rotulo' => 'nullable|string|max:120',
            'nos.*.sub' => 'nullable|string|max:120',
            'nos.*.tipo_manual' => 'nullable|string|in:nota,imagem',
            'nos.*.arquivo_id' => 'nullable|string|max:500|regex:/^[A-Za-z0-9_-]+$/',
            'nos_removidos' => 'nullable|array|max:'.GrafoService::MAX_NOS,
            'nos_removidos.*' => 'required|string|max:80',
            'arestas_manuais' => 'nullable|array|max:900',
            'arestas_manuais.*.id' => ['required', 'string', 'max:80', 'regex:/^lnk_[A-Za-z0-9_-]+$/'],
            'arestas_manuais.*.de' => 'required|string|max:80',
            'arestas_manuais.*.para' => 'required|string|max:80',
            'arestas_manuais.*.rotulo' => 'nullable|string|max:120',
            'arestas_removidas' => 'nullable|array|max:900',
            'arestas_removidas.*' => 'required|string|max:80',
        ]);

        $nos = [];

        foreach ($validated['nos'] ?? [] as $no) {
            $manual = str_starts_with($no['id'], 'man_') || str_starts_with($no['id'], 'img_');
            $tipoManual = $manual && (($no['tipo_manual'] ?? null) === 'imagem' || str_starts_with($no['id'], 'img_'))
                ? 'imagem'
                : 'nota';

            if ($tipoManual === 'imagem' && empty($no['arquivo_id'])) {
                continue;
            }

            $nos[] = array_filter([
                'id' => $no['id'],
                'x' => isset($no['x']) ? round((float) $no['x'], 2) : null,
                'y' => isset($no['y']) ? round((float) $no['y'], 2) : null,
                'fixado' => ! empty($no['fixado']) ? true : null,
                'oculto' => ! empty($no['oculto']) ? true : null,
                'nota' => $this->limpo($no['nota'] ?? null),
                'rotulo' => $manual ? $this->limpo($no['rotulo'] ?? null) : null,
                'sub' => $manual ? $this->limpo($no['sub'] ?? null) : null,
                'tipo_manual' => $manual ? $tipoManual : null,
                'arquivo_id' => $tipoManual === 'imagem' ? $no['arquivo_id'] : null,
            ], fn ($v) => $v !== null);
        }

        $idsDosNos = array_fill_keys(array_column($nos, 'id'), true);
        $arestasManuais = [];
        $idsArestas = [];

        foreach ($validated['arestas_manuais'] ?? [] as $aresta) {
            if ($aresta['de'] === $aresta['para']
                || ! isset($idsDosNos[$aresta['de']], $idsDosNos[$aresta['para']])
                || isset($idsArestas[$aresta['id']])) {
                continue;
            }

            $idsArestas[$aresta['id']] = true;
            $arestasManuais[] = [
                'id' => $aresta['id'],
                'de' => $aresta['de'],
                'para' => $aresta['para'],
                'rotulo' => $this->limpo($aresta['rotulo'] ?? null) ?? 'Vínculo manual',
            ];
        }

        $grafoSalvo = [
            'viewport' => [
                'x' => round((float) ($validated['viewport']['x'] ?? 0), 2),
                'y' => round((float) ($validated['viewport']['y'] ?? 0), 2),
                'zoom' => round((float) ($validated['viewport']['zoom'] ?? 1), 4),
                'layout_version' => (int) ($validated['viewport']['layout_version'] ?? 1),
            ],
            'nos' => $nos,
        ];

        if (($removidos = array_values(array_unique($validated['nos_removidos'] ?? []))) !== []) {
            $grafoSalvo['nos_removidos'] = $removidos;
        }

        if ($arestasManuais !== []) {
            $grafoSalvo['arestas_manuais'] = $arestasManuais;
        }

        if (($arestasRemovidas = array_values(array_unique($validated['arestas_removidas'] ?? []))) !== []) {
            $grafoSalvo['arestas_removidas'] = $arestasRemovidas;
        }

        // Esta chave é gerida exclusivamente pelo servidor. O autosave troca o layout inteiro,
        // portanto precisa carregá-la adiante sem aceitar que o navegador a invente ou apague.
        if (($expansoes = $investigacao->expansoesMascaradas()) !== []) {
            $grafoSalvo['expansoes_mascaradas'] = $expansoes;
        }

        if (($confirmadas = $investigacao->expansoesMascaradasConfirmadas()) !== []) {
            $grafoSalvo['expansoes_mascaradas_confirmadas'] = $confirmadas;
        }

        // Mesma regra dos mascarados: quem abre e fecha o hub de consultas é o `expandirConsultas`.
        // O autosave do layout roda a cada arraste e fecharia o grupo que o usuário acabou de abrir.
        if (($consultasAbertas = $investigacao->expansoesConsultas()) !== []) {
            $grafoSalvo['expansoes_consultas'] = $consultasAbertas;
        }

        // Idem para as pastas de folhas (`Telefones · 10`). O autosave dispara no arraste seguinte
        // ao clique de abrir, e sem carregar a chave adiante a pasta se fecharia sozinha.
        if (($informacoesAbertas = $investigacao->expansoesInformacoes()) !== []) {
            $grafoSalvo['expansoes_informacoes'] = $informacoesAbertas;
        }

        // Mesma regra: as fontes ligadas no catálogo são escritas só pelo `salvarCatalogo`. O
        // autosave do layout roda a cada arraste e apagaria a escolha do caso sem nunca dizer.
        if (($fontesEscolhidas = $investigacao->fontesEscolhidas()) !== []) {
            $grafoSalvo['catalogo_fontes'] = $fontesEscolhidas;
        }

        $investigacao->fill([
            'nome' => trim((string) ($validated['nome'] ?? '')) ?: $investigacao->nome,
            'grafo' => $grafoSalvo,
        ])->save();

        return response()->json(['success' => true, 'salvo_em' => $investigacao->updated_at?->toIso8601String()]);
    }

    /** Envia uma evidência visual para o armazenamento privado da conta e devolve seu preview. */
    public function imagem(Request $request, int $id): JsonResponse
    {
        if (! Auth::check()) {
            return response()->json(['success' => false, 'error' => 'Não autenticado.'], 401);
        }

        if (! BuscaBens::liberada()) {
            return response()->json(['success' => false, 'error' => 'Produto ainda não liberado.'], 403);
        }

        $user = Auth::user();
        $investigacao = Investigacao::doUsuario($user->id)->find($id);

        if (! $investigacao) {
            return response()->json(['success' => false, 'error' => 'Investigação não encontrada.'], 404);
        }

        $validated = $request->validate([
            'imagem' => ['required', 'file', 'max:10240', 'mimes:jpg,jpeg,png'],
        ], [
            'imagem.required' => 'Selecione uma imagem.',
            'imagem.max' => 'A imagem pode ter no máximo 10 MB.',
            'imagem.mimes' => 'Use uma imagem JPG ou PNG.',
        ]);

        $arquivo = $validated['imagem'];
        $path = $this->arquivos->armazenar($user, [$arquivo])[0];
        $arquivoId = $this->arquivos->identificador($path);

        return response()->json([
            'success' => true,
            'arquivo_id' => $arquivoId,
            // O nome vira o rótulo do nó e `salvar()` limita rótulos a 120 caracteres. Sem o
            // mesmo teto aqui, o upload termina com sucesso mas o autosave seguinte devolve 422,
            // deixando um arquivo válido na central e nenhum card persistido no quadro.
            'nome' => mb_substr($arquivo->getClientOriginalName(), 0, 120),
            'url' => route('app.arquivos.preview', ['arquivo' => $arquivoId]),
        ]);
    }

    public function excluir(Request $request, int $id): JsonResponse
    {
        if (! Auth::check()) {
            return response()->json(['success' => false, 'error' => 'Não autenticado.'], 401);
        }

        $investigacao = Investigacao::doUsuario(Auth::id())->find($id);

        if (! $investigacao) {
            return response()->json(['success' => false, 'error' => 'Investigação não encontrada.'], 404);
        }

        $investigacao->delete();

        return response()->json(['success' => true]);
    }

    /**
     * Legenda da tela. Vem do vocabulário canônico (`App\Support\Bem`), não de texto na blade:
     * confiança e vínculo são o que separa "imóvel de Fulano" de "documento aparece na matrícula",
     * e uma segunda tabela de rótulos divergiria da primeira.
     *
     * @return array<string, mixed>
     */
    private function legenda(): array
    {
        $confiancas = [
            Bem::CONFIANCA_CONFIRMADO,
            Bem::CONFIANCA_REGISTRO_OFICIAL,
            Bem::CONFIANCA_INDICIO,
            Bem::CONFIANCA_DECLARADO,
        ];

        return [
            'confiancas' => array_map(fn (string $c) => [
                'chave' => $c,
                'rotulo' => Bem::rotuloConfianca($c),
                'explicacao' => Bem::explicacaoConfianca($c),
                'cor' => Bem::corConfianca($c),
            ], $confiancas),
            'estados' => [
                [
                    'chave' => GrafoService::NO_INCOMPLETO,
                    'rotulo' => 'Sócio sem CPF publicado',
                    'explicacao' => 'A Receita publica o CPF do sócio mascarado (***123456**). '
                        .'O nó existe porque a sociedade é fato, mas não é consultável e não vira '
                        .'cadastro enquanto o CPF inteiro não aparecer.',
                ],
            ],
        ];
    }

    /** Razão oficial gratuita; `null` mantém a digitação manual como fallback operacional. */
    private function nomeCnpjPublico(string $documento): ?string
    {
        return $this->razaoSocialPublica($this->dadosCnpjPublicos($documento));
    }

    /** @return array<string,mixed> */
    /** Data pública da RFB em `Y-m-d`, ou `null` quando a origem não publicou nada usável. */
    private function dataIsoPublica(mixed $valor): ?string
    {
        return is_string($valor) || is_int($valor)
            ? DataInformada::normalizar((string) $valor)
            : null;
    }

    /**
     * Fontes que este documento JÁ consultou nesta conta — chave da fonte => data da última.
     *
     * 🔴 Existe para o painel parar de vender de novo, com a mesma cara de "nunca feito", o que a
     * conta já pagou. Sem isto o botão dizia "Consultar" para sempre: o lote #376, #377 e #378 são
     * o MESMO CNPJ com as MESMAS oito fontes pagas em 55 minutos, porque nada na tela dizia que a
     * primeira já tinha entregue.
     *
     * Leitura de banco, custo zero. A lista de fontes sai de `consulta_lotes.fontes_selecionadas`
     * (o que foi PEDIDO) e não das chaves de `resultado_dados`, que misturam fonte com sub-bloco do
     * pipeline cadastral (`qsa`, `endereco`) e nem sequer têm entrada para o `cadastro` — ele grava
     * na raiz. Só lote com resultado em `sucesso` conta: consulta que falhou e foi estornada não
     * pode virar "já consultada".
     *
     * @return array<string, string> chave da fonte => `d/m/Y` da última consulta
     */
    private function fontesJaConsultadas(int $userId, string $documento): array
    {
        $normalizado = Documento::sqlChave('documento').' = ?';

        $clienteIds = Cliente::where('user_id', $userId)
            ->whereRaw($normalizado, [$documento])->pluck('id')->all();
        $participanteIds = Participante::where('user_id', $userId)
            ->whereRaw($normalizado, [$documento])->pluck('id')->all();

        if ($clienteIds === [] && $participanteIds === []) {
            return [];
        }

        $linhas = DB::table('consulta_resultados as cr')
            ->join('consulta_lotes as cl', 'cl.id', '=', 'cr.consulta_lote_id')
            ->where('cl.user_id', $userId)
            ->where('cr.status', ConsultaResultado::STATUS_SUCESSO)
            ->where(function ($alvos) use ($clienteIds, $participanteIds) {
                if ($clienteIds !== []) {
                    $alvos->orWhereIn('cr.cliente_id', $clienteIds);
                }
                if ($participanteIds !== []) {
                    $alvos->orWhereIn('cr.participante_id', $participanteIds);
                }
            })
            ->orderByDesc('cr.consultado_em')
            ->orderByDesc('cr.id')
            ->limit(self::MAX_PEDIDOS_LIDOS)
            ->get(['cl.fontes_selecionadas', 'cr.consultado_em']);

        $ultima = [];

        foreach ($linhas as $linha) {
            $fontes = is_string($linha->fontes_selecionadas)
                ? (json_decode($linha->fontes_selecionadas, true) ?: [])
                : (array) $linha->fontes_selecionadas;
            // A data exibida passa por `HoraBr`: o Laravel grava em UTC e um lote fechado depois
            // das 21h sairia datado de amanhã na tela de quem está em São Paulo.
            $quando = HoraBr::de($linha->consultado_em, 'd/m/Y');

            if ($quando === null) {
                continue;
            }

            foreach ($fontes as $chave) {
                // A varredura vem em ordem decrescente: a PRIMEIRA vez que uma chave aparece já é
                // a consulta mais recente dela.
                if (is_string($chave) && $chave !== '' && ! isset($ultima[$chave])) {
                    $ultima[$chave] = $quando;
                }
            }
        }

        return $ultima;
    }

    private function dadosCnpjPublicos(string $documento): array
    {
        $resposta = $this->fichasPublicas->consultar($documento);

        return ($resposta['status'] ?? null) === 'sucesso' && is_array($resposta['dados'] ?? null)
            ? $resposta['dados']
            : [];
    }

    /** @param array<string,mixed> $dados */
    private function razaoSocialPublica(array $dados): ?string
    {
        $razaoSocial = trim((string) ($dados['razao_social'] ?? ''));

        return $razaoSocial !== '' ? mb_substr($razaoSocial, 0, 120) : null;
    }

    /** Distingue o placeholder automático de um título realmente escolhido pelo usuário. */
    private function nomeEhApenasDocumento(string $nome, string $documento): bool
    {
        return in_array(trim($nome), [
            $documento,
            $this->grafo->documentoFormatado($documento),
        ], true);
    }

    /** Resolve a raiz dentro da conta; nunca confia numa FK sem conferir o `user_id`. */
    private function clienteRaiz(Investigacao $investigacao, int $userId): ?Cliente
    {
        if ($investigacao->alvo_cliente_id) {
            $cliente = Cliente::where('user_id', $userId)
                ->whereKey($investigacao->alvo_cliente_id)
                ->first();

            if ($cliente) {
                return $cliente;
            }
        }

        if ($investigacao->alvoEhCpfMascarado()) {
            return null;
        }

        $documento = Documento::normalizar((string) $investigacao->alvo_documento) ?? '';

        return Cliente::where('user_id', $userId)->where('documento', $documento)->first();
    }

    private function limpo(mixed $valor): ?string
    {
        $texto = trim((string) ($valor ?? ''));

        return $texto === '' ? null : $texto;
    }

    private function vitrineEmBreve(Request $request)
    {
        $view = 'autenticado.investigacao.em-breve';

        if ($this->isAjaxRequest($request)) {
            return response(view($view)->render())->header('Content-Type', 'text/html');
        }

        return view(self::AUTH_LAYOUT_VIEW, ['initialView' => $view]);
    }
}
