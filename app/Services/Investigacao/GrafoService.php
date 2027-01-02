<?php

namespace App\Services\Investigacao;

use App\Models\BemEncontrado;
use App\Models\Cliente;
use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\IdentidadeDeclarada;
use App\Models\Investigacao;
use App\Models\Participante;
use App\Services\Consultas\ResultadoDetalhePresenter;
use App\Services\Investigacao\Cruzamento\EnderecoMaisProvavel;
use App\Services\Investigacao\Cruzamento\ExtratorAtomos;
use App\Services\Patrimonio\DonosDeVeiculo;
use App\Services\Patrimonio\OfertasPatrimonio;
use App\Services\Rfb\ContatoEstabelecimento;
use App\Services\Rfb\NomeCanonico;
use App\Services\Rfb\ParticipacaoSocietaria;
use App\Support\Bem;
use App\Support\Cnpj;
use App\Support\Cpf;
use App\Support\DataBr;
use App\Support\Documento;
use App\Support\HoraBr;
use App\Support\Investigacao\NomeCompativel;
use App\Support\Mapas\EnderecoTexto;
use App\Support\Mapas\PreviaLocalizacao;
use App\Support\NomeFonte;
use App\Support\Parentesco;
use App\Support\TelefoneBr;
use App\Support\Veiculo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Monta a rede de um CPF/CNPJ — nós e arestas — a partir do que a plataforma JÁ consultou.
 *
 * O canvas não abre um segundo executor comercial: ele desenha `bens_encontrados`, o QSA já salvo
 * em `consulta_resultados` e, quando o usuário aceita explicitamente uma hipótese mascarada, lê o
 * snapshot local da RFB. A ficha pública cacheada só completa a apresentação do CNPJ; não cria
 * consulta, participante ou aresta. Fontes pagas continuam passando pelo executor canônico.
 *
 * ## Regra de ouro
 *
 * 🔴 **Fato é derivado; layout e intenção são salvos.** O que `Investigacao::grafo` guarda é
 * posição, zoom, nó ocultado, nota, nó manual e os ids mascarados que o usuário escolheu ampliar.
 * Razão social, sócio, vínculo, imóvel e confiança são reconstruídos a cada abertura. Se o fato
 * fosse congelado no jsonb, a tela continuaria desenhando como vigente uma sociedade que a
 * competência seguinte da RFB já desfez — e ninguém veria o desmentido.
 *
 * ## As duas direções, e por que só uma delas é completa
 *
 * - **documento → empresas** (`participacao_societaria`, dump da RFB): funciona para CPF e CNPJ, e
 *   chega aqui já projetado como `Bem::TIPO_EMPRESA` com vínculo `socio`/`ex_socio`.
 * - **CNPJ → sócios** (QSA da minhareceita, R$ 0): funciona, mas 🔴 **o CPF do sócio PF vem
 *   mascarado na origem** (`***550179**`). Nó de sócio PF nasce `incompleto`: tem nome, máscara e
 *   faixa etária, e nenhuma fonte nossa aceita isso como entrada. Ele só vira consultável quando o
 *   CPF inteiro aparece, por três caminhos em ordem de força:
 *   1. **o usuário declarou** que aquele sócio é aquele CPF (`aplicarIdentificacoes()`, guardado na
 *      investigação e re-conferido contra a máscara a cada abertura);
 *   2. **o cadastro dele já tem** alguém com a mesma máscara E o mesmo nome canônico
 *      (`promoverMascarados()`, automático porque o par é inequívoco);
 *   2b. **o CPF inteiro já está desenhado no quadro**, com a mesma máscara, e a evidência fecha:
 *      é sócio da MESMA empresa pela base da RFB, ou o nome é a mesma pessoa abreviada
 *      (`promoverPeloQuadro()`, automático e desfazível por recusa — 2026-09-25);
 *   3. **a máscara bate com alguém conhecido, mas o resto não fecha** — aí ninguém promove nada:
 *      `sugerirIdentidades()` anexa a sugestão ao nó e a tela pergunta. Nome não é chave de
 *      identidade: a mesma pessoa é `LUCIA ELIZABETE DEVECCHI` na RFB e `Lucia` no cadastro do
 *      usuário, e exigir igualdade deixava o nó incompleto para sempre — inclusive quando o CPF
 *      inteiro já estava desenhado no próprio quadro, como a raiz da investigação.
 *
 * Sócio PJ não tem esse problema de identidade: a origem informa que ele é PJ e pode publicar o
 * CNPJ inteiro OU somente os 8 dígitos da raiz. No segundo caso `Cnpj::daRaiz()` recompõe a matriz
 * com ordem e dígitos verificadores — não é dedução por nome.
 *
 * Spec: docs/produtos/investigacao/README.md
 */
class GrafoService
{
    /**
     * Teto de nós por grafo. Não é estética: o canvas desenha um card DOM por nó, e um alvo com
     * centenas de participações (o perfil de laranja profissional; 372 medidas no dump) viraria
     * uma tela ilegível e um jsonb de layout de megabytes. O corte é declarado no retorno.
     */
    public const MAX_NOS = 300;

    /** Evita transformar uma abertura em dezenas de buscas locais escolhidas num clique em massa. */
    public const MAX_EXPANSOES_MASCARADAS = 20;

    /**
     * Profundidade da caminhada.
     *
     * 🔴 **Era 3, e o 3 cortava o que a conta já tinha PAGO.** A justificativa antiga ("nível 3 já
     * é sócio do sócio, além disso é ruído") tratava profundidade como controle de volume — mas
     * quem controla volume é `MAX_NOS`, e quem controla custo externo é `limiteEnriquecimento()`,
     * que é orçamento da caminhada INTEIRA e não cresce com o nível. O que o 3 fazia de fato era
     * emudecer nó desenhado: na investigação 20 um sócio nasceu no nível 4, o usuário comprou a
     * participação societária dele e a ficha de uma das empresas, e nada disso aparecia — o nó
     * existia no quadro mas nunca entrava na fila, então nem bem, nem ficha, nem QSA, nem card de
     * consulta eram lidos para ele.
     *
     * Medido em 2026-08-27 nas 11 investigações com documento: subir de 3 para 12 não mexe em 10
     * delas (a rede satura sozinha quando o acervo acaba) e leva a 20 de 102 para 123 nós, em
     * 308 ms. Nenhuma encosta em `MAX_NOS` — a profundidade nunca foi o limite real.
     */
    public const MAX_PROFUNDIDADE = 12;

    public const NO_RAIZ = 'raiz';

    public const NO_CONSULTAVEL = 'consultavel';

    /** Nó de pessoa física vindo do QSA: nome + máscara, sem CPF. Não consulta, não vira cadastro. */
    public const NO_INCOMPLETO = 'incompleto';

    public const NO_BEM = 'bem';

    /** Telefone, e-mail ou localização cadastral derivados da ficha do CNPJ. */
    public const NO_INFORMACAO = 'informacao';

    /** Consulta já paga deste alvo: o HUB colapsado e, quando aberto, um card por fonte. */
    public const NO_CONSULTA = 'consulta';

    /**
     * Pasta colapsada das folhas repetidas de um dono: `Telefones · 10`, `Imóveis · 18`.
     *
     * Ver `agruparFolhas()` para a regra — e para a exceção que a governa: valor com dois donos
     * nunca entra numa pasta.
     */
    public const NO_GRUPO = 'grupo';

    /**
     * A partir de quantas folhas iguais a pasta aparece.
     *
     * Duas ou três folhas não são bagunça: cabem no quadro, e escondê-las atrás de um clique
     * custaria mais do que resolve. O número é medido no fan-out real — as fichas investigativas em
     * produção trazem de 5 a 10 telefones e de 4 a 6 endereços por CPF.
     */
    public const MIN_PARA_AGRUPAR = 4;

    /**
     * Que vínculo é ATRIBUTO do dono, por família. O que não está aqui nunca é agrupado — é assim
     * que sociedade (`socio`), administração (`administrador`) e patrimônio não-imóvel ficam de
     * fora sem precisar de exceção escrita à mão.
     *
     * @var array<string, list<string>>
     */
    private const FAMILIAS_AGRUPAVEIS = [
        'telefone' => ['contato_telefonico', 'telefone_informado', 'telefone_investigativo', 'telefone_pesquisado'],
        'email' => ['email_cadastral', 'email_informado', 'email_investigativo', 'email_pesquisado'],
        'localizacao' => ['endereco_cadastral', 'endereco_informado', 'endereco_investigativo'],
        'parente' => ['mae_informada', 'pai_informado', 'parente_possivel'],
    ];

    /**
     * Título da pasta e o substantivo do contador, no singular e no plural.
     *
     * @var array<string, array{0: string, 1: string, 2: string}>
     */
    private const ROTULOS_GRUPO = [
        'telefone' => ['Telefones', 'número', 'números'],
        // ⚠️ "endereços" aqui seria ambíguo: no MESMO quadro existe a pasta `Endereços`, de
        // localização. Repetir a palavra do título é menos ruim do que fazer sete e-mails lerem
        // como sete ruas.
        'email' => ['E-mails', 'e-mail', 'e-mails'],
        'localizacao' => ['Endereços', 'local', 'locais'],
        'parente' => ['Pessoas ligadas', 'pessoa', 'pessoas'],
        'imovel' => ['Imóveis', 'matrícula', 'matrículas'],
    ];

    /** Cards por alvo quando o hub abre. O resto continua no drawer e no lote, que são a trilha. */
    public const MAX_CONSULTAS_POR_ALVO = 12;

    /** Documentos registrais desenhados por imóvel. Visualização e inteiro teor, sem hub. */
    public const MAX_DOCUMENTOS_POR_IMOVEL = 4;

    /** Execuções da MESMA fonte guardadas na ficha do card. Nenhuma delas vira card no quadro. */
    public const MAX_EXECUCOES_POR_FONTE = 12;

    /** Teto de linhas lidas de `consulta_resultados` por quadro. Leitura, nunca consulta nova. */
    private const MAX_RESULTADOS_LIDOS = 300;

    /**
     * Blocos que respondem óbito, do mais completo para o menos, com a ORIGEM que o nó cita.
     *
     * A ordem é a precedência de `sinalDeObito()`: as duas Direct Data devolvem a data do
     * falecimento, a Receita devolve só o ano. Fonte de óbito nova entra aqui — o carimbo do nó
     * não pode ter uma segunda lista de "quem responde isso".
     */
    private const BLOCOS_OBITO = [
        'obito' => 'base nacional de óbitos',
        'obito_parentescos' => 'base nacional de óbitos',
        'cadastro_pf' => 'Receita Federal',
    ];

    /**
     * Tetos do RESUMO que cada card de consulta carrega — o que a fonte respondeu, sem abrir o lote.
     *
     * 🔴 O resumo viaja no grafo derivado, que sobe INTEIRO a cada abertura do quadro. Um alvo
     * trabalhado tem dezenas de fontes, e algumas devolvem linha de 400 caracteres
     * (`participacao_societaria` concatena ficha, capital, CNAE e endereço numa string só). Sem
     * teto, o payload do canvas cresceria com o extrato de compras do cliente — que é exatamente o
     * que o quadro NÃO é. O resultado completo continua a um clique, no lote e no comprovante.
     */
    private const MAX_ITENS_RESUMO = 8;

    private const MAX_LISTAS_RESUMO = 4;

    private const MAX_LINHAS_POR_LISTA = 3;

    private const MAX_CHARS_LINHA_RESUMO = 180;

    /** O QSA de hoje publica esta sociedade: máscara e nome batem com a linha do dump. */
    /**
     * Relações que a rede desenha e que o vocabulário de BEM não cobre — contato, endereço,
     * proveniência de consulta e vínculo desenhado à mão. Sem elas, `Bem::rotuloVinculo()` caía no
     * fallback e a linha do telefone da empresa dizia "Vínculo não informado · pode ser dono,
     * ex-dono, credor" no drawer: texto de imóvel colado num número de telefone.
     *
     * @var array<string, array{rotulo: string, explicacao: string}>
     */
    private const RELACOES_FORA_DO_PATRIMONIO = [
        'contato_telefonico' => [
            'rotulo' => 'Contato telefônico',
            'explicacao' => 'Telefone publicado no cadastro da Receita para este CNPJ. O mesmo número '
                .'em duas empresas é o que liga uma à outra nesta tela, não é prova de sociedade.',
        ],
        'telefone_informado' => [
            'rotulo' => 'Telefone informado',
            'explicacao' => 'Telefone da ficha que você mantém deste alvo. Não veio de fonte oficial '
                .'e ninguém conferiu.',
        ],
        'email_cadastral' => [
            'rotulo' => 'E-mail cadastral',
            'explicacao' => 'E-mail publicado no cadastro da Receita para este CNPJ.',
        ],
        'email_informado' => [
            'rotulo' => 'E-mail informado',
            'explicacao' => 'E-mail da ficha que você mantém deste alvo. Não veio de fonte oficial.',
        ],
        'endereco_cadastral' => [
            'rotulo' => 'Endereço cadastral',
            'explicacao' => 'Endereço declarado à Receita como sede do estabelecimento. Endereço '
                .'declarado não é imóvel do alvo: pode ser locado, cedido ou de contabilidade.',
        ],
        'endereco_informado' => [
            'rotulo' => 'Endereço informado',
            'explicacao' => 'Endereço da ficha que você mantém deste alvo. Não veio de fonte oficial.',
        ],
        'possivel_mesma_pessoa' => [
            'rotulo' => 'Pode ser a mesma pessoa',
            'explicacao' => 'Duas origens escrevem nomes compatíveis para o que pode ser UMA pessoa '
                .', uma delas publica a forma abreviada. É hipótese: nada foi fundido, e só a sua '
                .'confirmação junta os dois nós.',
        ],
        'telefone_investigativo' => [
            'rotulo' => 'Telefone associado',
            'explicacao' => 'Telefone associado ao CPF por uma base agregada privada. É pista de contato, pode estar desatualizado e não prova titularidade da linha.',
        ],
        'email_investigativo' => [
            'rotulo' => 'E-mail associado',
            'explicacao' => 'E-mail associado ao CPF por uma base agregada privada. É pista de contato, não identidade comprovada.',
        ],
        'endereco_investigativo' => [
            'rotulo' => 'Endereço associado',
            'explicacao' => 'Endereço associado ao CPF por uma base agregada privada. Pode ser antigo e não prova propriedade nem residência atual.',
        ],
        'telefone_pesquisado' => [
            'rotulo' => 'Número pesquisado',
            'explicacao' => 'A busca reversa partiu deste número. Ele ENDEREÇOU a consulta, não é '
                .'afirmação de que a linha seja do alvo.',
        ],
        'email_pesquisado' => [
            'rotulo' => 'E-mail pesquisado',
            'explicacao' => 'A busca reversa partiu deste endereço. Ele ENDEREÇOU a consulta, não é '
                .'afirmação de que o e-mail seja do alvo.',
        ],
        'titular_da_linha' => [
            'rotulo' => 'Titular da linha',
            'explicacao' => 'Quem a base agregada aponta como titular do número. Sem fé pública, e a '
                .'origem não diz desde quando: número portado ou reaproveitado gera o mesmo registro.',
        ],
        'dono_pela_placa' => [
            'rotulo' => 'Dono pela placa',
            'explicacao' => 'O registro do veículo aponta esta pessoa como proprietária ou possuidora da '
                .'placa que abriu a investigação. Em leasing e alienação fiduciária os dois papéis '
                .'divergem, e a escolha entre eles foi feita na abertura.',
        ],
        'cadastro_no_email' => [
            'rotulo' => 'Cadastro ligado ao e-mail',
            'explicacao' => 'A base liga este cadastro ao endereço sem declarar COMO. Medição de '
                .'2026-08-27: um endereço pessoal conhecido devolveu quem não é o titular dele. '
                .'É o indício mais fraco do catálogo, orienta a diligência, não identifica.',
        ],
        'parente_possivel' => [
            'rotulo' => 'Possível parente',
            'explicacao' => 'Relação familiar sugerida por uma base agregada privada. É indício sujeito a conferência, não parentesco comprovado.',
        ],
        'mae_informada' => [
            'rotulo' => 'Mãe informada',
            'explicacao' => 'Filiação materna informada por uma base agregada privada. Deve ser conferida em documento oficial.',
        ],
        'pai_informado' => [
            'rotulo' => 'Pai informado',
            'explicacao' => 'Filiação paterna informada por uma base agregada privada. Deve ser conferida em documento oficial.',
        ],
        'consulta_realizada' => [
            'rotulo' => 'Consulta realizada',
            'explicacao' => 'Proveniência: este alvo foi consultado nesta fonte. Não é vínculo entre '
                .'entidades, por isso a linha é tracejada e não tem confiança.',
        ],
        'manual' => [
            'rotulo' => 'Vínculo manual',
            'explicacao' => 'Relação que você desenhou neste quadro. É anotação do caso, não fato de fonte.',
        ],
    ];

    private const QSA_CONFIRMA = 'confirma';

    /** O QSA de hoje NÃO publica esta sociedade, e publicou os outros sócios: desmentido. */
    private const QSA_DESMENTE = 'desmente';

    /** A empresa não devolveu QSA nesta abertura — sem resposta não há confirmação nem desmentido. */
    private const QSA_SEM_RESPOSTA = 'sem_resposta';

    /** Documento do alvo, só dígitos, a partir de qualquer coluna de cadastro. */
    private const SQL_DOC_PARTICIPANTE = "regexp_replace(coalesce(p.documento, ''), '\\D', '', 'g')";

    private const SQL_DOC_CLIENTE = "regexp_replace(coalesce(c.documento, ''), '\\D', '', 'g')";

    private const SQL_DOC_RESULTADO = 'coalesce(nullif('.self::SQL_DOC_PARTICIPANTE.", ''), ".self::SQL_DOC_CLIENTE.')';

    /** O quadro sendo desenhado agora, quando há um. Ver `derivarInvestigacao()`. */
    private ?int $investigacaoAtual = null;

    /**
     * Memo de `resultadosPorDocumento()`, por (conta + documentos do nível).
     *
     * @var array<string, array<string, list<array<string,mixed>>>>
     */
    private array $memoResultados = [];

    public function __construct(
        private AlvosDoCadastro $alvosDoCadastro,
        private DonosDeVeiculo $donosDeVeiculo,
        private OfertasPatrimonio $ofertas,
        private ParticipacaoSocietaria $participacoes,
        private FichaCadastralPublica $fichasPublicas,
        private ContatoEstabelecimento $contatosRfb,
        // 🔴 O MESMO presenter de `/app/consultas` e do drawer. Quem decide o que é um card de
        // consulta é ele: as chaves cruas de `resultado_dados` misturam fonte com sub-bloco do
        // pipeline cadastral (`qsa`, `cnaes`, `endereco`) e desenhariam no quadro consultas que
        // ninguém pediu — e um número de fontes que não bate com o da tela de consultas.
        private ResultadoDetalhePresenter $detalheConsultas,
        // Satélite + fachada do endereço cadastral. Custo é nosso e fica no tier gratuito do
        // Google; desligado por `mapas.ativo`, o nó de localização apenas não ganha imagem.
        private PreviaLocalizacao $previaLocalizacao,
        private ExtratorAtomos $extrator = new ExtratorAtomos,
    ) {}

    /**
     * A rede de um documento, já mesclada com o layout salvo (quando há investigação).
     *
     * @return array{
     *     raiz: string, nos: list<array<string,mixed>>, arestas: list<array<string,mixed>>,
     *     truncado: bool, viewport: array{x: float, y: float, zoom: float}
     * }
     */
    public function montar(int $userId, string $documentoRaiz, ?Investigacao $investigacao = null): array
    {
        $derivado = $this->derivar($userId, $documentoRaiz);

        return $this->mesclar($derivado, $investigacao);
    }

    /** Monta respeitando o tipo da raiz: documento completo ou identidade provisória mascarada. */
    public function montarInvestigacao(int $userId, Investigacao $investigacao): array
    {
        return $this->mesclar($this->derivarInvestigacao($userId, $investigacao), $investigacao);
    }

    /**
     * Deriva o fato sem layout. É também a porta usada pelo endpoint de identificação: o nó que o
     * usuário tenta promover precisa ser refeito da origem, nunca aceito do payload do navegador.
     *
     * @return array{raiz: string, nos: list<array<string,mixed>>, arestas: list<array<string,mixed>>, truncado: bool}
     */
    public function derivarInvestigacao(int $userId, Investigacao $investigacao): array
    {
        // Qual quadro está sendo desenhado, para a declaração de pessoa CITADA não atravessar
        // investigações — ver `declaracoesCitadas()`. Fica em propriedade, e não em parâmetro,
        // porque só o passo de identidade precisa dela e o caminho até lá tem seis assinaturas
        // que não têm o que fazer com uma investigação. `derivarLocalMascarado()` (que roda fora
        // de qualquer quadro) deixa em `null`, e aí só o fluxo do sócio mascarado se aplica.
        $this->investigacaoAtual = $investigacao->id;

        $chamadasPublicasRestantes = $this->limiteEnriquecimento();

        // 🔴 Alvo sem documento nenhum: não há de onde derivar rede. A diligência começou pelo nome,
        // e o quadro nasce com UMA raiz provisória — que não consulta, não cobra e não vira
        // cadastro — até o passo de identidade resolver quem é a pessoa/empresa. Sai antes de tudo
        // porque `derivarComOrcamento` receberia `null` como documento e cairia.
        if ($investigacao->alvoEhNome()) {
            return $this->derivarSomenteNome($investigacao);
        }

        // Mesma situação, semente diferente: o quadro começou por um e-mail, um telefone ou uma
        // placa, e o que existe é o identificador — não uma pessoa.
        if ($investigacao->alvoEhSemente()) {
            return $this->derivarSomenteSemente($investigacao);
        }

        $derivado = $investigacao->alvoEhCpfMascarado()
            ? $this->derivarCpfMascarado(
                $userId,
                $investigacao->alvo_documento,
                $investigacao->nomeDoAlvo(),
                false,
                $chamadasPublicasRestantes,
            )
            : $this->aplicarExpansoesMascaradas(
                $userId,
                $this->derivarComOrcamento(
                    $userId,
                    $investigacao->alvo_documento,
                    self::MAX_PROFUNDIDADE,
                    $chamadasPublicasRestantes,
                ),
                $investigacao->expansoesMascaradasConfirmadas(),
                $chamadasPublicasRestantes,
            );

        $derivado = $this->adicionarPontoDePartida($derivado, $investigacao);

        // As consultas entram DEPOIS da rede: elas se penduram no alvo já desenhado, e o orçamento
        // de nós que sobra é delas. A prévia da lista (`derivarLocal`) não passa por aqui de
        // propósito — quem ainda não abriu o quadro não precisa carregar a trilha de consultas.
        $derivado = $this->adicionarConsultas($userId, $derivado, $investigacao->expansoesConsultas());

        // O agrupamento é o ÚLTIMO passo, e por dois motivos. Ele mede GRAU: rodar antes das
        // consultas faria um alvo com hub aberto parecer folha. E ele decide o que fica solto a
        // partir do que o usuário já mexeu — card fixado à mão e card removido do quadro nunca são
        // recolhidos numa pasta, senão o gesto da pessoa seria desfeito por um número.
        return $this->agruparFolhas(
            $derivado,
            $investigacao->expansoesInformacoes(),
            [
                ...array_keys(array_filter(
                    $investigacao->layoutPorNo(),
                    fn ($salvo) => is_array($salvo) && (bool) ($salvo['fixado'] ?? false),
                )),
                ...$investigacao->nosRemovidos(),
                // O ponto de partida nunca some dentro de uma pasta `Telefones · 10`: ele é a
                // resposta a "como chegamos nesta pessoa", e é para isso que fica no quadro.
                ...array_filter([$this->idPontoDePartida($investigacao)]),
            ],
        );
    }

    /** Id do nó do identificador que abriu o caso, ou `null` quando não começou por um. */
    private function idPontoDePartida(Investigacao $investigacao): ?string
    {
        $tipo = $investigacao->tipoDaSemente();
        $semente = $investigacao->sementeDoAlvo();

        if ($tipo === null || $semente === null || $investigacao->alvoEhSemente()) {
            return null;
        }

        return match ($tipo) {
            // Mesmo id do carro que o patrimônio desenha: quando a placa já é bem do alvo, o
            // ponto de partida É aquele card, e não um segundo carro ao lado dele.
            Investigacao::ALVO_PLACA => $this->idBem(Bem::TIPO_VEICULO, $semente),
            // `idInformacao()` pela mesma razão: o número pesquisado converge com o mesmo número
            // vindo da ficha da Receita ou da investigativa.
            default => $this->idInformacao($tipo, $semente),
        };
    }

    /**
     * O identificador que ABRIU o caso continua no quadro depois de o dono ser descoberto.
     *
     * Sem isto a placa sumia no instante da promoção: o quadro passava a mostrar uma pessoa e sua
     * rede, e nada dizia por que ESTA pessoa — justamente a pergunta de quem lê o quadro depois.
     * A resolução é cobrada fora de `consulta_resultados` (ver `ResolverAlvoPorSemente`), então
     * nenhuma outra leitura desenharia o caminho.
     *
     * 🔴 **A linha sai do IDENTIFICADOR para a pessoa, nunca da pessoa para ele** — a mesma regra
     * do dono da placa e da busca reversa (§1.1 e §1.2 do doc). O que a origem afirmou foi "esta
     * placa/este número é desta pessoa", e é essa a direção que o quadro desenha.
     *
     * A força da linha é a da semente: placa é cadastro do Detran (`REGISTRO_OFICIAL`), telefone é
     * agregador privado (`INDICIO`), e-mail é associação sem método (`INDICIO` tracejado).
     *
     * ⚠️ Não é FATO guardado em jsonb: o nó sai de `alvo_semente`, a proveniência da própria linha
     * da investigação. O endereço da linha que a resolução devolve não é persistido. O carro da
     * placa é (2026-10-24, `VeiculoDaSemente`): vira bem do dono, e aí o ponto de partida é o card
     * do veículo, marcado abaixo pelo `idBem`.
     *
     * @param  array{raiz: string, nos: list<array<string,mixed>>, arestas: list<array<string,mixed>>, truncado: bool}  $derivado
     * @return array{raiz: string, nos: list<array<string,mixed>>, arestas: list<array<string,mixed>>, truncado: bool}
     */
    private function adicionarPontoDePartida(array $derivado, Investigacao $investigacao): array
    {
        $id = $this->idPontoDePartida($investigacao);
        $raiz = (string) ($derivado['raiz'] ?? '');
        // A caminhada por documento devolve a raiz em DÍGITOS; o nó dela é `pf_`/`pj_`.
        $raiz = $this->documentoValido($raiz) ? $this->idPessoa($raiz) : $raiz;

        if ($id === null || $raiz === '') {
            return $derivado;
        }

        $tipo = (string) $investigacao->tipoDaSemente();
        $semente = (string) $investigacao->sementeDoAlvo();
        $explicacao = match ($tipo) {
            Investigacao::ALVO_PLACA => 'A investigação começou por esta placa. O registro do veículo apontou esta pessoa como proprietária ou possuidora.',
            Investigacao::ALVO_TELEFONE => 'A investigação começou por este número. A base agregada apontou esta pessoa como titular da linha, sem data: número portado ou reaproveitado aponta o titular antigo.',
            default => 'A investigação começou por este e-mail. A base liga esta pessoa ao endereço sem declarar como; foi você quem a escolheu entre os resultados.',
        };

        $existe = false;

        foreach ($derivado['nos'] as $i => $no) {
            if (($no['id'] ?? null) === $id) {
                $existe = true;
                $derivado['nos'][$i]['ponto_de_partida'] = ['tipo' => $tipo, 'explicacao' => $explicacao];
            }
        }

        if (! $existe) {
            $placa = $tipo === Investigacao::ALVO_PLACA;

            $derivado['nos'][] = [
                'id' => $id,
                'estado' => self::NO_INFORMACAO,
                'nivel' => 1,
                'documento' => null,
                'mascara' => null,
                'tipo_pessoa' => null,
                'tipo_informacao' => $tipo,
                'rotulo' => match ($tipo) {
                    Investigacao::ALVO_PLACA => 'Placa',
                    Investigacao::ALVO_TELEFONE => 'Telefone',
                    default => 'E-mail',
                },
                'sub' => match ($tipo) {
                    Investigacao::ALVO_PLACA => $this->placaExibicao($semente) ?? $semente,
                    Investigacao::ALVO_TELEFONE => $this->telefoneFormatado($semente),
                    default => $semente,
                },
                'alvo' => null,
                'bem' => null,
                'ponto_de_partida' => ['tipo' => $tipo, 'explicacao' => $explicacao],
                'meta' => [
                    'confianca' => 'Ponto de partida da investigação',
                    'situacao_busca' => $placa
                        ? 'Consulte gravame, débitos e histórico do veículo no painel da pessoa'
                        : null,
                ],
            ];
        }

        [$vinculo, $confianca, $hipotese] = match ($tipo) {
            Investigacao::ALVO_PLACA => ['dono_pela_placa', Bem::CONFIANCA_REGISTRO_OFICIAL, false],
            Investigacao::ALVO_TELEFONE => ['titular_da_linha', Bem::CONFIANCA_INDICIO, false],
            default => ['cadastro_no_email', Bem::CONFIANCA_INDICIO, true],
        };

        $aresta = $this->aresta($id, $raiz, $vinculo, $confianca, 'investigacao', [
            'hipotese' => $hipotese,
            'fonte' => $this->resolverFonteDaSemente($tipo),
        ]);

        // Placa que já é bem do alvo já tem a linha alvo → carro; a do ponto de partida se soma a
        // ela e diz que foi por ali que se chegou. Id determinístico: rederivar não duplica.
        $ids = array_column($derivado['arestas'], 'id');

        if (! in_array($aresta['id'], $ids, true)) {
            $derivado['arestas'][] = $aresta;
        }

        return $derivado;
    }

    /** Chave do catálogo que respondeu a semente — só para o rótulo de fonte da linha. */
    private function resolverFonteDaSemente(string $tipo): string
    {
        return match ($tipo) {
            Investigacao::ALVO_PLACA => 'confirmacao_veicular',
            Investigacao::ALVO_TELEFONE => 'titular_telefone',
            default => 'titular_email',
        };
    }

    /**
     * Caminhada em largura a partir da raiz: cada nível pergunta ao banco o que já se sabe dos
     * documentos daquele nível, em UMA consulta por classe de dado (bem, QSA, cadastro, identidade).
     *
     * Em largura e em lote de propósito: a versão ingênua (recursão nó a nó) fazia 4 queries por
     * nó, e um grafo de 80 nós custava 320 idas ao banco para desenhar o que já estava salvo.
     *
     * @return array{raiz: string, nos: list<array<string,mixed>>, arestas: list<array<string,mixed>>, truncado: bool}
     */
    public function derivar(int $userId, string $documentoRaiz, int $maxProfundidade = self::MAX_PROFUNDIDADE): array
    {
        $chamadasPublicasRestantes = $this->limiteEnriquecimento();

        return $this->derivarComOrcamento(
            $userId,
            $documentoRaiz,
            $maxProfundidade,
            $chamadasPublicasRestantes,
        );
    }

    /**
     * A rede **sem uma única ida à rede**: mesma caminhada de `derivar()`, com orçamento zero de
     * chamadas públicas novas.
     *
     * Existe para a PRÉVIA da lista, que roda enquanto o usuário digita. `derivar()` gasta até
     * `rfb.enriquecimento_max` chamadas síncronas à Minha Receita para completar razão social e
     * contato; num campo de busca isso vira uma chamada externa por tecla, e o custo é latência
     * na tela de quem ainda nem decidiu abrir o quadro.
     *
     * Ficha JÁ cacheada continua sendo usada — `consultarMuitas()` só respeita o limite para
     * leitura NOVA. A prévia então mostra tudo o que o acervo e o cache já sabem, e nada mais.
     *
     * @return array{raiz: string, nos: list<array<string,mixed>>, arestas: list<array<string,mixed>>, truncado: bool}
     */
    public function derivarLocal(int $userId, string $documentoRaiz, int $maxProfundidade = 2): array
    {
        $semChamadasNovas = 0;

        return $this->derivarComOrcamento($userId, $documentoRaiz, $maxProfundidade, $semChamadasNovas);
    }

    /**
     * A prévia da identidade provisória (máscara + nome), também sem chamada externa nova.
     *
     * O caminho mascarado já é local por natureza — lê o snapshot da RFB, não a Minha Receita —,
     * mas o enriquecimento das empresas encontradas não é. Aqui ele fica desligado: quem quiser a
     * ficha de cada empresa abre o quadro, onde o orçamento existe.
     *
     * @return array{raiz: string, nos: list<array<string,mixed>>, arestas: list<array<string,mixed>>, truncado: bool}
     */
    public function derivarLocalMascarado(int $userId, string $mascara, string $nome): array
    {
        $semChamadasNovas = 0;

        return $this->derivarCpfMascarado($userId, $mascara, $nome, false, $semChamadasNovas);
    }

    /**
     * @return array{raiz: string, nos: list<array<string,mixed>>, arestas: list<array<string,mixed>>, truncado: bool}
     */
    private function derivarComOrcamento(
        int $userId,
        string $documentoRaiz,
        int $maxProfundidade,
        int &$chamadasPublicasRestantes,
    ): array {
        $raiz = $this->digitos($documentoRaiz);

        if (! $this->documentoValido($raiz)) {
            return ['raiz' => '', 'nos' => [], 'arestas' => [], 'truncado' => false];
        }

        /** @var array<string, array<string,mixed>> $nos */
        $nos = [];
        /** @var array<string, array<string,mixed>> $arestas */
        $arestas = [];
        $visitados = [];
        $fila = [$raiz];
        $quod = [];
        $truncado = false;
        /** @var array<string, true> $chavesResolvidas máscara|nome já perguntada à identidade */
        $chavesResolvidas = [];

        for ($nivel = 0; $nivel <= $maxProfundidade && $fila !== []; $nivel++) {
            $docs = array_values(array_diff(array_unique($fila), $visitados));
            $fila = [];

            if ($docs === []) {
                break;
            }

            $visitados = array_merge($visitados, $docs);

            $alvos = $this->alvosPorDocumento($userId, $docs);
            $bens = $this->bensPorDocumento($userId, $docs);
            $veiculosComoDono = $this->veiculosComoDonoPorDocumento($userId, $docs);
            // UMA query por nível: quem a base de veículos aponta como dono das placas deste
            // nível, já casado com o cadastro do usuário. Por bem, seriam dezenas.
            $donosVeiculo = $this->donosDeVeiculo->paraBens(
                $userId,
                collect($bens)->flatten(1)->merge(collect($veiculosComoDono)->flatten(1))->all(),
            );
            $cadastros = $this->cadastrosPorDocumento($userId, $docs);
            $cadastros = $this->comFichasPublicas($docs, $cadastros, $chamadasPublicasRestantes);
            $cadastros = $this->comContatosLocais($docs, $alvos, $cadastros);
            $obitos = $this->obitosPorDocumento($userId, $docs);
            $investigativas = $this->investigativasPorDocumento($userId, $docs);
            $resumosPf = $this->blocosPorDocumento($userId, $docs, ['cadastro_pf', 'renda_presumida', 'cadastro_quod']);
            $reversas = $this->buscasReversasPorDocumento($userId, $docs);
            // Uma query por nível: quais dos parentes citados nas fichas deste nível já são
            // cliente ou participante de quem está consultando.
            // Uma query por nível para TODOS os documentos que as fontes deste nível nomearam —
            // parente, titular de linha e candidato de e-mail. Separá-las em três consultas
            // triplicaria o custo para responder a mesma pergunta.
            $citadosNoCadastro = $this->alvosDoCadastro->porDocumento($userId, array_merge(
                collect($investigativas)
                    ->flatMap(fn ($ficha) => array_column((array) ($ficha['parentes'] ?? []), 'cpf'))
                    ->all(),
                collect($reversas)
                    ->flatten(1)
                    ->flatMap(fn ($b) => array_merge(
                        [$b['titular_telefone']['titular_documento'] ?? null],
                        array_column((array) ($b['titular_email']['candidatos'] ?? []), 'documento'),
                    ))
                    ->all(),
            ));

            foreach ($docs as $doc) {
                $id = $this->idPessoa($doc);
                $cadastro = $cadastros[$doc] ?? null;

                if (! isset($nos[$id]) && count($nos) >= self::MAX_NOS) {
                    $truncado = true;
                    break 2;
                }

                $nos[$id] ??= $this->comObito(
                    $this->noPessoa(
                        $doc,
                        $alvos[$doc] ?? null,
                        $cadastro['ficha'] ?? null,
                        $doc === $raiz ? self::NO_RAIZ : self::NO_CONSULTAVEL,
                        $nivel,
                    ),
                    $obitos[$doc] ?? null,
                );

                $nos[$id] = $this->comResumoPf($nos[$id], $resumosPf[$doc] ?? []);
                if (isset($resumosPf[$doc]['cadastro_quod'])) {
                    $quod[$id] = $resumosPf[$doc]['cadastro_quod'];
                }

                if (($reversas[$doc] ?? []) !== []) {
                    $this->adicionarBuscasReversas(
                        $nos,
                        $arestas,
                        $id,
                        $reversas[$doc],
                        $nivel + 1,
                        $truncado,
                        $citadosNoCadastro,
                        $doc,
                    );
                }

                if (is_array($investigativas[$doc] ?? null)) {
                    $this->adicionarInformacoesInvestigativas(
                        $nos,
                        $arestas,
                        $id,
                        $investigativas[$doc],
                        $nivel + 1,
                        $truncado,
                        $citadosNoCadastro,
                    );
                }

                // `0` é informação: a ficha foi consultada e publicou um QSA vazio. `null`
                // significa que ainda não existe resposta societária para este CNPJ. O canvas
                // precisa distinguir isso de "todos os sócios já estavam conectados".
                if (is_array($cadastro) && is_array($cadastro['qsa'] ?? null)) {
                    $nos[$id]['qsa_total'] = count($cadastro['qsa']);
                    $natureza = mb_strtolower((string) ($cadastro['ficha']['natureza_juridica'] ?? ''));
                    $nos[$id]['qsa_exterior'] = str_contains($natureza, 'exterior');
                }

                // A ficha não é uma lista de atributos escondida dentro do card da empresa:
                // telefone, e-mail e endereço são pontos da rede, como na referência do produto.
                // Eles continuam sendo fatos rederivados; o jsonb só pode guardar sua posição.
                $this->adicionarInformacoesCadastrais(
                    $nos,
                    $arestas,
                    $id,
                    (array) ($cadastro['ficha'] ?? []),
                    $nivel + 1,
                    $truncado,
                );

                // 1. O que já foi levantado NO NOME deste documento (bens + participações).
                foreach ($bens[$doc] ?? [] as $bem) {
                    if (count($nos) >= self::MAX_NOS) {
                        $truncado = true;
                        // `break 3` sai do `for` também. Com `break 2` a caminhada seguia para o
                        // próximo nível e o `noPessoa()` do topo do laço — que não consulta o teto —
                        // acrescentava um nível inteiro de nós ACIMA do limite declarado.
                        break 3;
                    }

                    [$noBem, $aresta] = $this->doBem($bem, $id, $nivel + 1, $doc);
                    $nos[$noBem['id']] ??= $noBem;
                    $arestas[$aresta['id']] ??= $aresta;

                    // Empresa localizada é documento consultável: entra na próxima rodada.
                    if ($noBem['documento'] !== null && $noBem['estado'] !== self::NO_BEM) {
                        $fila[] = $noBem['documento'];
                    }

                    // O dono de hoje da placa. Entra na fila como qualquer documento consultável:
                    // é gente de verdade, com bens e sociedades próprias — e quando ele já é
                    // cliente do usuário, é exatamente a ligação que o quadro existe para mostrar.
                    foreach ($this->donosDoVeiculo($donosVeiculo[$bem->id] ?? [], $noBem['id'], $nivel + 1) as [$noDono, $arestaDono]) {
                        if (! isset($nos[$noDono['id']]) && count($nos) >= self::MAX_NOS) {
                            $truncado = true;

                            break 4;
                        }

                        $nos[$noDono['id']] ??= $noDono;
                        $arestas[$arestaDono['id']] ??= $arestaDono;
                        $fila[] = $noDono['documento'];
                    }
                }

                // 1b. Placa consultada para OUTRO alvo em que este documento é o dono/possuidor.
                // Só o carro e a aresta carro → dono: a consulta não partiu dele, então nada sai
                // dele para o carro (mesma regra do telefone "como titular").
                foreach ($veiculosComoDono[$doc] ?? [] as $bem) {
                    [$noBem] = $this->doBem($bem, $id, $nivel + 1, $doc);

                    if (! isset($nos[$noBem['id']]) && count($nos) >= self::MAX_NOS) {
                        $truncado = true;

                        break 3;
                    }

                    $nos[$noBem['id']] ??= $noBem;

                    foreach ($this->donosDoVeiculo($donosVeiculo[$bem->id] ?? [], $noBem['id'], $nivel + 1) as [$noDono, $arestaDono]) {
                        if (! isset($nos[$noDono['id']]) && count($nos) >= self::MAX_NOS) {
                            $truncado = true;

                            break 4;
                        }

                        $nos[$noDono['id']] ??= $noDono;
                        $arestas[$arestaDono['id']] ??= $arestaDono;
                        $fila[] = $noDono['documento'];
                    }
                }

                // 2. Quem é sócio DESTE CNPJ (QSA — de graça, veio junto do cadastro).
                foreach ($cadastros[$doc]['qsa'] ?? [] as $socio) {
                    if (count($nos) >= self::MAX_NOS) {
                        $truncado = true;
                        // `break 3` sai do `for` também. Com `break 2` a caminhada seguia para o
                        // próximo nível e o `noPessoa()` do topo do laço — que não consulta o teto —
                        // acrescentava um nível inteiro de nós ACIMA do limite declarado.
                        break 3;
                    }

                    [$noSocio, $aresta] = $this->doSocio($socio, $id, $nivel + 1);

                    if ($noSocio === null) {
                        continue;
                    }

                    // O nó já existente vence o recém-criado: ele pode ter vindo do lado
                    // consultável (documento inteiro), e sobrescrevê-lo com a versão mascarada
                    // apagaria o CPF que o usuário já tem.
                    $nos[$noSocio['id']] ??= $noSocio;
                    $arestas[$aresta['id']] ??= $aresta;

                    if ($noSocio['documento'] !== null) {
                        $fila[] = $noSocio['documento'];
                    }
                }
            }

            // 3. Sócio mascarado que ganhou CPF AGORA volta para a fila.
            //
            // 🔴 A identidade era resolvida uma única vez, depois da caminhada inteira — e quem
            // nasce mascarado entra sem `documento`, então nunca foi enfileirado (passo 2). O nó
            // virava consultável no fim e MUDO: o patrimônio dele já estava em
            // `bens_encontrados`, mas ninguém mais leria. Era o caso do sócio identificado que
            // aparecia com 6 participações em `/app/bens` e uma só no canvas — a da empresa por
            // onde ele entrou. Resolver ao FIM DE CADA NÍVEL devolve o documento promovido à fila
            // enquanto ainda há profundidade para gastar.
            foreach ($this->resolverIdentidadesPendentes($userId, $nos, $arestas, $chavesResolvidas) as $promovido) {
                if (! in_array($promovido, $visitados, true)) {
                    $fila[] = $promovido;
                }
            }
        }

        // A saída por teto (`break`) pula a resolução do nível. Sem esta passada o sócio
        // identificado ficaria mascarado e suas arestas apontariam para um id que não existe mais.
        $this->resolverIdentidadesPendentes($userId, $nos, $arestas, $chavesResolvidas);
        $this->pendurarBensNaoCaminhados($userId, $nos, $arestas, $visitados, $truncado, $quod);
        // Contatos são folhas. Só ocupam o orçamento que sobrou depois de pessoas e bens.
        foreach ($quod as $dono => $bloco) {
            if (isset($nos[$dono])) {
                $this->adicionarContatosQuod($nos, $arestas, $dono, $bloco, $truncado);
            }
        }
        if ($quod !== []) {
            $this->resumirContatosQuod($nos, $arestas);
        }
        $arestas = $this->marcarEspolio($nos, $arestas);

        return [
            'raiz' => $raiz,
            'nos' => array_values($nos),
            'arestas' => array_values($arestas),
            'truncado' => $truncado,
        ];
    }

    /**
     * O patrimônio de quem está DESENHADO mas nunca foi caminhado.
     *
     * 🔴 **Profundidade limita descobrir gente nova; nunca limita um nó já no quadro mostrar o
     * que a conta já pagou.** O sócio que aparece no último nível (ou que ganha CPF na resolução
     * final, depois do laço) fica desenhado sem nunca entrar em `$docs` — e `bensPorDocumento()`
     * nunca é perguntado por ele. Medido na investigação 20: LUIS HENRIQUE TOBARU KANASHIRO nasce
     * no nível 4 a partir do QSA de uma empresa do nível 3, o usuário paga a participação
     * societária, as 8 empresas entram em `bens_encontrados` — e o canvas abre sem nenhuma delas,
     * mostrando só o card da consulta no hub. A consulta parecia ter acontecido e o patrimônio
     * não.
     *
     * O passe NÃO enfileira: as entidades encontradas entram como folhas e param aí. Ampliar a
     * rede a partir delas continua sendo gesto do usuário — o que muda é que o nó deixa de mentir
     * por omissão sobre o próprio acervo.
     *
     * Custo: UMA consulta ao banco, sem nenhuma ida à rede. `MAX_NOS` continua sendo o teto.
     *
     * @param  array<string, array<string,mixed>>  $nos
     * @param  array<string, array<string,mixed>>  $arestas
     * @param  list<string>  $visitados  documentos que a caminhada já expandiu
     */
    private function pendurarBensNaoCaminhados(
        int $userId,
        array &$nos,
        array &$arestas,
        array $visitados,
        bool &$truncado,
        array &$quod,
    ): void {
        /** @var array<string, string> $pendentes documento => id do nó */
        $pendentes = [];

        foreach ($nos as $id => $no) {
            $documento = (string) ($no['documento'] ?? '');

            if ($documento === '' || in_array($documento, $visitados, true)) {
                continue;
            }

            $pendentes[$documento] = (string) $id;
        }

        if ($pendentes === []) {
            return;
        }

        $bens = $this->bensPorDocumento($userId, array_keys($pendentes));
        $resumosPf = $this->blocosPorDocumento($userId, array_keys($pendentes), ['cadastro_pf', 'renda_presumida', 'cadastro_quod']);
        $donosVeiculo = $this->donosDeVeiculo->paraBens($userId, collect($bens)->flatten(1)->all());

        foreach ($pendentes as $documento => $id) {
            $nos[$id] = $this->comResumoPf($nos[$id], $resumosPf[$documento] ?? []);
            if (isset($resumosPf[$documento]['cadastro_quod'])) {
                $quod[$id] = $resumosPf[$documento]['cadastro_quod'];
            }
            $nivel = ((int) ($nos[$id]['nivel'] ?? 0)) + 1;

            foreach ($bens[$documento] ?? [] as $bem) {
                if (count($nos) >= self::MAX_NOS) {
                    $truncado = true;

                    return;
                }

                [$noBem, $aresta] = $this->doBem($bem, $id, $nivel, $documento);
                // O nó que já existe vence: a empresa pode ter chegado pelo lado consultável,
                // com ficha e QSA que a folha do bem não carrega.
                $nos[$noBem['id']] ??= $noBem;
                $arestas[$aresta['id']] ??= $aresta;

                // Aqui não há próxima rodada — a folha é o fim da caminhada —, então o dono entra
                // desenhado mas não enfileirado.
                foreach ($this->donosDoVeiculo($donosVeiculo[$bem->id] ?? [], $noBem['id'], $nivel) as [$noDono, $arestaDono]) {
                    if (! isset($nos[$noDono['id']]) && count($nos) >= self::MAX_NOS) {
                        $truncado = true;

                        return;
                    }

                    $nos[$noDono['id']] ??= $noDono;
                    $arestas[$arestaDono['id']] ??= $arestaDono;
                }
            }
        }
    }

    /**
     * Sociedade de pessoa morta é ESPÓLIO, e a aresta tem de dizer isso.
     *
     * Passe único no fim da caminhada, depois de `resolverIdentidades()`: é lá que o sócio
     * mascarado promovido reaponta suas arestas para o CPF inteiro, e é o CPF inteiro que sabe do
     * óbito. Marcar antes deixaria de fora justamente o caso que motivou o carimbo.
     *
     * A aresta continua existindo com a mesma confiança: a participação é real e vale penhora —
     * muda contra QUEM ela corre (o espólio, no inventário), não SE ela corre.
     *
     * @param  array<string, array<string,mixed>>  $nos
     * @param  array<string, array<string,mixed>>  $arestas
     * @return array<string, array<string,mixed>>
     */
    private function marcarEspolio(array $nos, array $arestas): array
    {
        $mortos = array_keys(array_filter(
            $nos,
            fn (array $no) => ! empty($no['falecido']),
        ));

        if ($mortos === []) {
            return $arestas;
        }

        foreach ($arestas as $id => $aresta) {
            if (! in_array($aresta['de'] ?? null, $mortos, true)
                || ! in_array($aresta['vinculo'] ?? null, [Bem::VINCULO_SOCIO, Bem::VINCULO_EX_SOCIO], true)) {
                continue;
            }

            $arestas[$id]['espolio'] = true;
            $arestas[$id]['rotulo'] = trim((string) ($aresta['rotulo'] ?? '')) !== ''
                ? $aresta['rotulo'].' · espólio'
                : 'Participação em espólio';
        }

        return $arestas;
    }

    /**
     * A rede que começa sem CPF completo: máscara + nome consultam o snapshot local da RFB.
     *
     * Não há chamada externa, cobrança ou cadastro. A raiz permanece `incompleto`, e cada aresta
     * sai como `INDICIO`; confirmar a hipótese na investigação não eleva essa confiança. Um CPF
     * completo conhecido pode ser sugerido e confirmado pelo fluxo normal de identidade.
     *
     * @return array{raiz: string, nos: list<array<string,mixed>>, arestas: list<array<string,mixed>>, truncado: bool}
     */
    /**
     * O quadro de uma diligência que ainda não tem documento: uma raiz e mais nada.
     *
     * Nada é consultado e nada é cobrado. A raiz carrega `raiz_provisoria` e `exige_confirmacao`
     * — os mesmos sinais do nó mascarado —, que é o que faz o drawer abrir pedindo identidade em
     * vez de oferecer fonte. Oferecer consulta aqui seria vender uma chamada sem alvo: o executor
     * canônico recusaria, depois do clique.
     *
     * @return array{raiz: string, nos: list<array<string,mixed>>, arestas: list<array<string,mixed>>, truncado: bool}
     */
    private function derivarSomenteNome(Investigacao $investigacao): array
    {
        $nome = trim($investigacao->nomeDoAlvo());

        if (NomeCanonico::normalizar($nome) === '') {
            return ['raiz' => '', 'nos' => [], 'arestas' => [], 'truncado' => false];
        }

        $raizId = $this->idNome($nome);
        $pj = $investigacao->alvoTipoPessoa() === 'PJ';

        return [
            'raiz' => $raizId,
            'nos' => [[
                'id' => $raizId,
                'estado' => self::NO_INCOMPLETO,
                'nivel' => 0,
                'documento' => null,
                'mascara' => null,
                'tipo_pessoa' => $pj ? 'PJ' : 'PF',
                'rotulo' => $nome,
                'sub' => $pj ? 'CNPJ desconhecido' : 'CPF desconhecido',
                'alvo' => null,
                'bem' => null,
                'raiz_provisoria' => true,
                'exige_confirmacao' => true,
                // Distingue do nó mascarado, que TEM seis dígitos publicados pela Receita. Aqui não
                // há dígito nenhum, e a tela precisa dizer isso em vez de prometer uma máscara.
                'so_nome' => true,
                'meta' => [
                    'confianca' => 'Sem identidade, só o nome informado',
                    'situacao_busca' => $pj
                        ? 'Descubra o CNPJ para montar a rede desta empresa'
                        : 'Descubra o CPF para montar a rede desta pessoa',
                ],
            ]],
            'arestas' => [],
            'truncado' => false,
        ];
    }

    /**
     * O quadro de uma diligência que ainda não tem documento: só o e-mail, o telefone ou a placa.
     *
     * Nada é consultado e nada é cobrado. A raiz carrega `raiz_provisoria` e `exige_confirmacao`,
     * os mesmos sinais do nó só-nome, que é o que faz o drawer abrir pedindo a resolução em vez de
     * oferecer fonte — oferecer consulta aqui seria vender chamada sem alvo.
     *
     * 🔴 **A raiz não é uma PESSOA, e o nó diz isso.** No só-nome existe alguém com nome e sem
     * CPF; aqui existe um identificador e ninguém. Desenhar um nó de pessoa rotulado com a placa
     * faria o quadro afirmar que o carro é gente — e, pior, o dono aparecer depois como se fosse
     * outra pessoa qualquer, e não a resposta àquela pergunta.
     *
     * @return array{raiz: string, nos: list<array<string,mixed>>, arestas: list<array<string,mixed>>, truncado: bool}
     */
    private function derivarSomenteSemente(Investigacao $investigacao): array
    {
        $semente = $investigacao->sementeDoAlvo();

        if ($semente === null) {
            return ['raiz' => '', 'nos' => [], 'arestas' => [], 'truncado' => false];
        }

        $raizId = $this->idSemente((string) $investigacao->alvo_tipo, $semente);
        $rotuloTipo = (string) $investigacao->rotuloDaSemente();

        return [
            'raiz' => $raizId,
            'nos' => [[
                'id' => $raizId,
                'estado' => self::NO_INCOMPLETO,
                'nivel' => 0,
                'documento' => null,
                'mascara' => null,
                'tipo_pessoa' => 'PF',
                'rotulo' => $semente,
                'sub' => $rotuloTipo.' sem titular conhecido',
                'alvo' => null,
                'bem' => null,
                'raiz_provisoria' => true,
                'exige_confirmacao' => true,
                'so_nome' => true,
                // O que distingue esta raiz da só-nome para a tela: aqui não há nome de gente
                // nenhum, e o passo seguinte é descobrir A QUEM o identificador pertence.
                'semente' => ['tipo' => $investigacao->alvo_tipo, 'valor' => $semente],
                'meta' => [
                    'confianca' => 'Sem identidade, só o '.mb_strtolower($rotuloTipo).' informado',
                    'situacao_busca' => $investigacao->alvo_tipo === Investigacao::ALVO_PLACA
                        ? 'Descubra de quem é o veículo para montar a rede'
                        : 'Descubra a quem pertence este '.mb_strtolower($rotuloTipo).' para montar a rede',
                ],
            ]],
            'arestas' => [],
            'truncado' => false,
        ];
    }

    private function derivarCpfMascarado(
        int $userId,
        string $mascara,
        string $nome,
        bool $enriquecerEmpresas,
        int &$chamadasPublicasRestantes,
    ): array {
        $mascara = ParticipacaoSocietaria::normalizarMascara($mascara);
        $nome = trim($nome);

        if ($mascara === null || NomeCanonico::normalizar($nome) === '') {
            return ['raiz' => '', 'nos' => [], 'arestas' => [], 'truncado' => false];
        }

        $resultado = $this->participacoes->buscarPorMascara($mascara, $nome);
        $raizId = $this->idMascarado($mascara, $nome);
        $competencia = $this->texto($resultado['competencia'] ?? null);
        $status = (string) ($resultado['status'] ?? 'base_indisponivel');

        /** @var array<string, array<string,mixed>> $nos */
        $nos = [
            $raizId => [
                'id' => $raizId,
                'estado' => self::NO_INCOMPLETO,
                'nivel' => 0,
                'documento' => null,
                'mascara' => $mascara,
                'tipo_pessoa' => 'PF',
                'rotulo' => $nome,
                'sub' => 'CPF '.$mascara,
                'alvo' => null,
                'bem' => null,
                // A raiz provisória nunca é promovida automaticamente, nem quando nome e máscara
                // batem com um cadastro: este foi justamente o fluxo em que o usuário pediu para
                // revisar e confirmar a dedução.
                'raiz_provisoria' => true,
                'exige_confirmacao' => true,
                'meta' => array_filter([
                    'confianca' => 'Indício: identidade ainda não comprovada',
                    'competencia' => $competencia ? 'RFB '.$this->data($competencia) : null,
                    'situacao_busca' => match ($status) {
                        'base_indisponivel' => 'Base societária temporariamente indisponível',
                        'nada_consta' => 'Nenhum vínculo encontrado para máscara + nome',
                        default => 'Vínculos derivados de máscara + nome',
                    },
                ], fn ($v) => $v !== null),
            ],
        ];
        /** @var array<string, array<string,mixed>> $arestas */
        $arestas = [];
        $truncado = false;
        $linhas = array_merge(
            array_map(fn (array $linha) => $linha + ['encerrada' => false], (array) ($resultado['ativas'] ?? [])),
            array_map(fn (array $linha) => $linha + ['encerrada' => true], (array) ($resultado['encerradas'] ?? [])),
        );

        $documentos = array_values(array_unique(array_filter(array_map(
            fn (array $linha) => $this->documentoValido((string) ($linha['cnpj'] ?? ''))
                ? $this->digitos((string) $linha['cnpj'])
                : null,
            $linhas,
        ))));
        $alvos = $this->alvosPorDocumento($userId, $documentos);
        $cadastros = $this->cadastrosPorDocumento($userId, $documentos);

        if ($enriquecerEmpresas) {
            $cadastros = $this->comFichasPublicas(
                $documentos,
                $cadastros,
                $chamadasPublicasRestantes,
            );
        }
        $cadastros = $this->comContatosLocais($documentos, $alvos, $cadastros);

        foreach ($linhas as $linha) {
            $cnpj = $this->digitos((string) ($linha['cnpj'] ?? ''));

            if (! $this->documentoValido($cnpj)) {
                continue;
            }

            if (count($nos) >= self::MAX_NOS) {
                $truncado = true;
                break;
            }

            // 🔴 A empresa que o dump aponta tem de SOBREVIVER ao QSA de hoje.
            //
            // A linha de `socios` é um retrato da competência (2026-07, e o arquivo sai com meses
            // de atraso). Desenhar sociedade sem conferir era publicar como vigente um vínculo que
            // a empresa já não publica — e, num quadro de busca de bens, sociedade fantasma é a
            // pior classe de erro: manda penhorar cota que não existe.
            $conferencia = $this->conferirSociedadeNoQsa(
                $cadastros[$cnpj]['qsa'] ?? null,
                $mascara,
                $nome,
            );

            // Participação encerrada não é conferida: ela EXISTE porque sumiu do QSA. Só a linha
            // ativa é confrontada, e só o desmentido explícito (QSA publicado, sócio ausente)
            // descarta. QSA indisponível continua desenhando — com o aviso na cara, porque
            // apagar por falta de resposta seria inventar um "não consta" que ninguém verificou.
            if (! ($linha['encerrada'] ?? false) && $conferencia === self::QSA_DESMENTE) {
                continue;
            }

            $no = $this->noPessoa(
                $cnpj,
                $alvos[$cnpj] ?? null,
                $cadastros[$cnpj]['ficha'] ?? null,
                self::NO_CONSULTAVEL,
                1,
            );
            if (is_array($cadastros[$cnpj]['qsa'] ?? null)) {
                $no['qsa_total'] = count($cadastros[$cnpj]['qsa']);
                $natureza = mb_strtolower((string) ($cadastros[$cnpj]['ficha']['natureza_juridica'] ?? ''));
                $no['qsa_exterior'] = str_contains($natureza, 'exterior');
            }
            // Esta empresa nasceu do casamento máscara + nome, não de um CPF completo. O chip e a
            // primeira linha da ficha precisam dizer isso antes dos atributos cadastrais — razão
            // social correta não transforma a identidade do sócio em fato confirmado.
            $no['hipotese'] = true;
            $no['meta'] = array_filter(array_merge([
                'confianca' => 'Indício: máscara + nome; CPF não confirmado',
            ], $no['meta'], [
                'qualificacao' => $this->texto($linha['qualificacao_descricao'] ?? null),
                'data_entrada' => $this->data($linha['data_entrada'] ?? null),
                'saida_detectada_em' => $this->data($linha['saida_detectada_em'] ?? null),
                'competencia' => $this->data($competencia),
                'conferencia_qsa' => ($linha['encerrada'] ?? false) ? null : match ($conferencia) {
                    self::QSA_CONFIRMA => 'Sociedade confirmada no QSA publicado hoje pela empresa',
                    self::QSA_DESMENTE => null,
                    default => '⚠️ Não conferida: a empresa não publicou QSA nesta abertura',
                },
            ]), fn ($v) => $v !== null && $v !== '');
            $nos[$no['id']] ??= $no;

            // A qualificação manda: o dump traz administrador e diretor na MESMA lista dos
            // sócios, e chamar os dois de sociedade escreve cota onde a Receita só publicou cargo.
            $papel = Bem::vinculoPorQualificacao($linha['qualificacao_descricao'] ?? null) ?? Bem::VINCULO_SOCIO;
            $vinculo = ($linha['encerrada'] ?? false) ? Bem::vinculoEncerrado($papel) : $papel;
            $aresta = $this->aresta(
                $raizId,
                $no['id'],
                $vinculo,
                Bem::CONFIANCA_INDICIO,
                'participacao_societaria',
                [
                    'desde' => $this->texto($linha['data_entrada'] ?? null),
                    'ate' => $this->texto($linha['saida_detectada_em'] ?? null),
                    'fonte' => 'participacao_societaria',
                    'rotulo_extra' => $this->texto($linha['qualificacao_descricao'] ?? null),
                ],
            );
            $arestas[$aresta['id']] = $aresta;

            $this->adicionarInformacoesCadastrais(
                $nos,
                $arestas,
                $no['id'],
                (array) ($cadastros[$cnpj]['ficha'] ?? []),
                2,
                $truncado,
            );
        }

        [$nos, $arestas] = $this->resolverIdentidades($userId, $nos, $arestas);

        return [
            'raiz' => $mascara,
            'nos' => array_values($nos),
            'arestas' => array_values($arestas),
            'truncado' => $truncado,
        ];
    }

    /**
     * A sociedade que o dump afirma ainda está publicada no QSA da empresa?
     *
     * As duas pontas são a MESMA evidência que a Receita torna pública sobre um sócio PF —
     * máscara + nome —, então isto não prova identidade nem promove nada; o que a conferência
     * mede é a VIGÊNCIA. `socios` é o retrato de uma competência fechada meses atrás; o QSA da
     * ficha é o de agora. Quando o QSA vem povoado e a pessoa não está nele, a linha do dump é
     * história, não patrimônio — e o canvas apaga a aresta em vez de desenhar sociedade extinta.
     *
     * QSA ausente ou vazio devolve `QSA_SEM_RESPOSTA`, nunca desmentido: empresário individual
     * legítimo, natureza de exterior e ficha que simplesmente não chegou têm todos QSA vazio, e
     * apagar um vínculo por falta de resposta é o mesmo defeito do falso "nada consta".
     *
     * @param  list<array<string,mixed>>|null  $qsa
     */
    private function conferirSociedadeNoQsa(?array $qsa, string $mascara, string $nome): string
    {
        if ($qsa === null || $qsa === []) {
            return self::QSA_SEM_RESPOSTA;
        }

        $nomeCanonico = NomeCanonico::normalizar($nome);

        foreach ($qsa as $socio) {
            $mascaraDoSocio = ParticipacaoSocietaria::normalizarMascara(
                (string) ($socio['cpf_cnpj'] ?? ''),
            );

            if ($mascaraDoSocio === $mascara
                && NomeCanonico::normalizar((string) ($socio['nome'] ?? '')) === $nomeCanonico) {
                return self::QSA_CONFIRMA;
            }
        }

        return self::QSA_DESMENTE;
    }

    /**
     * A consulta já paga vira NÓ, pendurada no alvo que ela responde.
     *
     * Até aqui a consulta realizada só existia dentro do drawer de Informações — uma lista atrás de
     * um clique, invisível para quem lê o quadro. O produto entrega a RELAÇÃO, e "este documento
     * foi consultado nesta fonte, nesta data" é relação como qualquer outra: é o que explica de
     * onde veio o resto do desenho.
     *
     * 🔴 **Um HUB colapsado por alvo, e cards só quando o usuário abre.** `MAX_NOS` é teto do
     * quadro INTEIRO e é compartilhado com as entidades: um alvo trabalhado tem dezenas de
     * consultas, e despejá-las soltas empurraria para fora da rede a empresa que ainda nem foi
     * desenhada. Abrir é decisão do usuário, guardada como INTENÇÃO no jsonb
     * (`expansoes_consultas`) — o conteúdo é rederivado a cada abertura, como manda a regra de ouro.
     *
     * ⚠️ Só nó de pessoa/empresa ganha hub. Bem, contato e nota não são alvo de consulta: quem
     * responde pela matrícula é o CPF/CNPJ que a pediu. Pendurar o documento registral no nó do
     * IMÓVEL é a F11.2, e depende de casar `_alvo_contexto.imovel_matricula` com o bem do quadro.
     *
     * @param  array{raiz: string, nos: list<array<string,mixed>>, arestas: list<array<string,mixed>>, truncado: bool}  $derivado
     * @param  list<string>  $expandidos  ids de hub que o usuário abriu
     * @return array{raiz: string, nos: list<array<string,mixed>>, arestas: list<array<string,mixed>>, truncado: bool}
     */
    public function adicionarConsultas(int $userId, array $derivado, array $expandidos): array
    {
        $nos = collect($derivado['nos'] ?? [])->keyBy('id')->all();
        $arestas = collect($derivado['arestas'] ?? [])->keyBy('id')->all();
        $truncado = (bool) ($derivado['truncado'] ?? false);

        $alvos = [];

        foreach ($nos as $no) {
            $doc = $this->digitos((string) ($no['documento'] ?? ''));

            if ($doc === '' || ! in_array($no['estado'] ?? '', [self::NO_RAIZ, self::NO_CONSULTAVEL], true)) {
                continue;
            }

            $alvos[$doc] ??= $no;
        }

        if ($alvos === []) {
            return $derivado;
        }

        $consultas = $this->consultasPorDocumento($userId, array_keys($alvos));
        // O grupo dizia "12 fontes" e não dizia o preço — que é o número que decide a PRÓXIMA
        // compra. Rateado por lote; ver `gastoPorDocumento()`.
        $gastos = $this->gastoPorDocumento($userId, array_keys($alvos));
        $abertos = array_flip($expandidos);
        $imoveis = $this->imoveisDoQuadro($nos);

        foreach ($consultas as $doc => $lista) {
            $alvo = $alvos[$doc] ?? null;

            if ($alvo === null || $lista === []) {
                continue;
            }

            $nivel = (int) ($alvo['nivel'] ?? 0) + 1;

            // 🔴 O nó DONO da consulta viaja com cada item. Sem ele o card e a linha do grupo
            // sabem qual fonte foi consultada e não sabem em quem — e "reconsultar" não teria a
            // quem voltar. O pai do card não serve: é o hub, ou o imóvel (§15), nunca o alvo.
            $lista = array_map(function (array $item) use ($alvo) {
                $item['alvo_id'] = (string) $alvo['id'];

                return $item;
            }, $lista);

            // 🔴 O documento registral responde pelo IMÓVEL, não pela pessoa que o pediu. Quando o
            // contexto do pedido endereça uma matrícula que já está desenhada, o card nasce
            // pendurado nela — e SAI do grupo da pessoa, senão a mesma consulta apareceria duas
            // vezes e o contador do hub mentiria.
            $doImovel = [];
            $doAlvo = [];

            foreach ($lista as $item) {
                $ancora = $this->imovelDaConsulta($imoveis, (array) $item['imovel']);

                if ($ancora !== null) {
                    $doImovel[$ancora] ??= [];
                    $doImovel[$ancora][] = $item;

                    continue;
                }

                $doAlvo[] = $item;
            }

            foreach ($doImovel as $idImovel => $documentos) {
                foreach (array_slice($documentos, 0, self::MAX_DOCUMENTOS_POR_IMOVEL) as $item) {
                    // Documento de imóvel não fica atrás de hub: são poucos por matrícula, e é
                    // exatamente o que se quer ver ao olhar o imóvel.
                    if (! $this->pendurarConsulta($nos, $arestas, $truncado, (string) $idImovel, $item, $nivel + 1)) {
                        break;
                    }
                }
            }

            if ($doAlvo === []) {
                continue;
            }

            $hubId = $this->idConsultasHub($doc);
            $aberto = isset($abertos[$hubId]);

            if (! isset($nos[$hubId]) && count($nos) >= self::MAX_NOS) {
                $truncado = true;

                continue;
            }

            $total = count($doAlvo);
            $mostrados = $aberto ? array_slice($doAlvo, 0, self::MAX_CONSULTAS_POR_ALVO) : [];

            // 🔴 "Valeu a pena?" respondido sem abrir nada. Ids ÚNICOS: o mesmo bem alcançado por
            // duas fontes é um bem só, e somar as listas inflaria o retorno da diligência.
            //
            // ⚠️ A lista sobe CRUA (só deduplicada), e quem conta é o cliente: os nós que o usuário
            // removeu do quadro só são filtrados no `montarInvestigacao`, DEPOIS daqui. É a mesma
            // regra do card (`blocoConsulta` filtra por `st.porId`) — contar o que não está na tela
            // seria prometer o que o quadro não mostra.
            $bensDoGrupo = [];

            foreach ($doAlvo as $item) {
                foreach ((array) ($item['produziu'] ?? []) as $idBem) {
                    $bensDoGrupo[(string) $idBem] = true;
                }
            }

            $nos[$hubId] = [
                'id' => $hubId,
                'estado' => self::NO_CONSULTA,
                'nivel' => $nivel,
                'documento' => null,
                'mascara' => null,
                'tipo_pessoa' => null,
                'rotulo' => 'Consultas',
                'sub' => $total.($total === 1 ? ' fonte consultada' : ' fontes consultadas'),
                'alvo' => null,
                'bem' => null,
                'meta' => [],
                'consulta' => [
                    'hub' => true,
                    'documento' => $doc,
                    'alvo_id' => (string) $alvo['id'],
                    'total' => $total,
                    'produziu' => array_keys($bensDoGrupo),
                    'mostrando' => count($mostrados),
                    'aberta' => $aberto,
                    'ultima_em' => $doAlvo[0]['consultado_em'] ?? null,
                    // Quantas ainda esperam documento da origem. O hub fechado precisa dizer isso:
                    // é a única pista de que há dinheiro parado em fila lá dentro.
                    'aguardando' => count(array_filter($doAlvo, fn (array $i) => $i['aguardando'])),
                    // 🔴 O gasto é do DOCUMENTO, não da lista deste grupo: cobre também a consulta
                    // que o quadro pendurou no imóvel (§15). O dinheiro saiu do alvo de qualquer
                    // jeito, e um total que ignorasse metade das compras não serviria para decidir
                    // a próxima.
                    'gasto' => $gastos[$doc] ?? null,
                    // 🔴 A LISTA INTEIRA, mesmo com o grupo fechado e mesmo além do teto de cards.
                    // É ela que faz o clique no grupo abrir uma ficha com tudo o que já foi
                    // consultado deste alvo, em vez de despejar um card por fonte na rede. O
                    // quadro mostra até MAX_CONSULTAS_POR_ALVO; a ficha nunca esconde nada.
                    'fontes' => array_map(fn (array $i) => [
                        'chave' => $i['chave'],
                        'titulo' => $i['titulo'],
                        'situacao' => $i['situacao'],
                        'situacao_cor' => $i['situacao_cor'],
                        'consultado_em' => $i['consultado_em'],
                        'repeticoes' => $i['repeticoes'],
                        'aguardando' => $i['aguardando'],
                        'lote_id' => $i['lote_id'],
                        'no_id' => $i['id'],
                        // A execução mais recente desta fonte: é a que a linha do grupo representa,
                        // e é dela que saem os atalhos de resultado e comprovante.
                        'resultado_id' => $i['execucoes'][0]['resultado_id'] ?? null,
                        'comprovante' => $i['execucoes'][0]['comprovante'] ?? false,
                        // O veredito que virou tem de aparecer na lista do grupo também: é ali
                        // que se lê o alvo inteiro de uma vez, e é ali que o achado se perde.
                        'mudou_veredito' => $i['mudou_veredito'],
                        'situacao_anterior' => $i['situacao_anterior'],
                        'dias' => $i['dias'],
                        'idade' => $i['idade'],
                        'velha' => $i['velha'],
                        // 🔴 A ficha do grupo é onde o alvo é lido INTEIRO, de uma vez. Sem a
                        // resposta de cada fonte aqui, ela continuava sendo uma lista de vereditos
                        // — e conferir o que cada consulta achou custava abrir doze lotes, um a um,
                        // em doze abas. Só a frase, não a tabela: o detalhe mora no card da fonte.
                        'resumo_linha' => $i['resumo']['linha'] ?? null,
                    ], $doAlvo),
                ],
            ];

            // Sem etiqueta na linha: o card já se chama "Consultas", e uma badge por consulta
            // cobriria a rede de texto repetido — o mesmo motivo pelo qual a qualificação do sócio
            // mora no card e não sobre a reta.
            $arestaHub = $this->aresta(
                (string) $alvo['id'],
                $hubId,
                'consulta_realizada',
                null,
                'consulta_resultados',
                ['proveniencia' => true, 'cor' => '#a5b4fc'],
            );
            $arestaHub['rotulo'] = null;
            $arestas[$arestaHub['id']] ??= $arestaHub;

            foreach ($mostrados as $item) {
                if (! $this->pendurarConsulta($nos, $arestas, $truncado, $hubId, $item, $nivel + 1)) {
                    break;
                }
            }
        }

        return [
            'raiz' => (string) ($derivado['raiz'] ?? ''),
            'nos' => array_values($nos),
            'arestas' => array_values($arestas),
            'truncado' => $truncado,
        ];
    }

    /**
     * As folhas repetidas de um mesmo dono viram UM card colapsado.
     *
     * ## O problema que isto resolve
     *
     * A Fonte Investigativa (`/cpf3`) devolve, de um CPF só, dezenas de telefones, e-mails e
     * endereços; a pesquisa prévia do ONR devolve dezoito matrículas. Cada valor virava um card
     * irmão do mesmo pai, e o quadro da investigação 4 saía com ~40 folhas num nível — o arranjo
     * abria subcolunas até o "ajustar à tela" cair para 32 %, e um telefone passava a ocupar a
     * mesma área visual da empresa que decide o caso.
     *
     * 🔴 **A rede desenha ENTIDADE; atributo é dossiê do dono.** Telefone, e-mail, endereço,
     * parente e apontamento de matrícula descrevem quem já está no quadro — não são um segundo
     * personagem da história.
     *
     * ## 🔴 A exceção, que é o produto inteiro
     *
     * **Valor com dois ou mais donos NUNCA entra em grupo.** O mesmo telefone na mãe e no filho, o
     * mesmo endereço em duas empresas, é exatamente o achado que justifica existir um canvas em vez
     * de uma lista — esconder isso dentro de uma pasta seria apagar a resposta. Por construção:
     * agrupa-se só o nó de GRAU 1, e compartilhar dono é ter grau 2.
     *
     * O mesmo grau protege o resto da tela de graça: sócio que já foi expandido, imóvel que já tem
     * documento registral pendurado e alvo com consultas abertas têm todos grau ≥ 2.
     *
     * ## O que é agrupável
     *
     * Por FAMÍLIA DE VÍNCULO, nunca por tipo de card (`familiaDaFolha`): sociedade, administração e
     * patrimônio não-imóvel ficam de fora por definição, e um sócio pendurado numa empresa só
     * jamais é confundido com um contato.
     *
     * Abrir é interruptor guardado como INTENÇÃO em `grafo.expansoes_informacoes` — o conteúdo é
     * rederivado a cada abertura, como manda a regra de ouro. Fechado, os itens não viajam como nó:
     * a lista inteira vai dentro do próprio grupo, que é o que o card mostra sem abrir nada.
     *
     * @param  array{raiz: string, nos: list<array<string,mixed>>, arestas: list<array<string,mixed>>, truncado: bool}  $derivado
     * @param  list<string>  $expandidos  ids de grupo que o usuário abriu
     * @param  list<string>  $preservados  ids que ficam soltos: o card que a pessoa fixou à mão e o que ela removeu do quadro
     * @return array{raiz: string, nos: list<array<string,mixed>>, arestas: list<array<string,mixed>>, truncado: bool}
     */
    public function agruparFolhas(array $derivado, array $expandidos, array $preservados = []): array
    {
        $nos = collect($derivado['nos'] ?? [])->keyBy('id')->all();
        $arestas = collect($derivado['arestas'] ?? [])->keyBy('id')->all();
        $raiz = (string) ($derivado['raiz'] ?? '');
        $abertos = array_flip($expandidos);
        $preservar = array_flip($preservados);

        // Antes de recolher folhas: cada telefone mantém o atalho também dentro da pasta.
        foreach ($nos as $id => &$no) {
            if (($no['tipo_informacao'] ?? null) !== 'telefone' || ($no['estado'] ?? null) !== self::NO_INFORMACAO) {
                continue;
            }

            $documento = $nos[$raiz]['documento'] ?? null;
            foreach ($arestas as $aresta) {
                $outro = ($aresta['de'] ?? null) === $id ? ($aresta['para'] ?? '')
                    : (($aresta['para'] ?? null) === $id ? ($aresta['de'] ?? '') : '');
                if (! empty($nos[$outro]['documento'])) {
                    $documento = $nos[$outro]['documento'];
                    break;
                }
            }

            $no['titularidade_url'] = TelefoneBr::linkTitularidade($no['sub'] ?? null, $documento);
        }
        unset($no);

        $grau = [];
        $unica = [];

        foreach ($arestas as $aresta) {
            foreach (['de', 'para'] as $ponta) {
                $id = (string) ($aresta[$ponta] ?? '');
                $grau[$id] = ($grau[$id] ?? 0) + 1;
                $unica[$id] = $aresta;
            }
        }

        $baldes = [];

        foreach ($nos as $id => $no) {
            $id = (string) $id;

            if ($id === $raiz || isset($preservar[$id]) || ($grau[$id] ?? 0) !== 1) {
                continue;
            }

            $aresta = $unica[$id];
            $dono = (string) ($aresta['de'] ?? '');

            // Só a folha PENDURADA em alguém: numa aresta `folha → dono` quem manda na leitura é
            // outra coisa, e reancorá-la inverteria o sentido do que a linha afirma.
            if ($dono === $id || ! isset($nos[$dono])) {
                continue;
            }

            $familia = $this->familiaDaFolha($no, $aresta, $nos);

            if ($familia !== null) {
                $baldes[$dono][$familia][] = ['no' => $no, 'aresta' => $aresta];
            }
        }

        foreach ($baldes as $dono => $familias) {
            foreach ($familias as $familia => $itens) {
                if (count($itens) < self::MIN_PARA_AGRUPAR) {
                    continue;
                }

                $this->pendurarGrupo($nos, $arestas, (string) $dono, (string) $familia, $itens, isset($abertos[$this->idGrupo((string) $dono, (string) $familia)]));
            }
        }

        return [
            'raiz' => $raiz,
            'nos' => array_values($nos),
            'arestas' => array_values($arestas),
            'truncado' => (bool) ($derivado['truncado'] ?? false),
        ];
    }

    /**
     * A qual pasta esta folha pertence — ou `null` quando ela não é atributo de ninguém.
     *
     * 🔴 Decide pelo VÍNCULO, não pelo card. Um sócio pendurado numa empresa só também é um nó de
     * pessoa de grau 1, e agrupá-lo esconderia a sociedade — que é o oposto do que a tela existe
     * para mostrar. Sociedade, administração e patrimônio não-imóvel não têm família aqui e por
     * isso nunca entram numa pasta.
     *
     * @param  array<string,mixed>  $no
     * @param  array<string,mixed>  $aresta
     * @param  array<string, array<string,mixed>>  $nos
     */
    private function familiaDaFolha(array $no, array $aresta, array $nos): ?string
    {
        // Imóvel é decidido pelo OBJETO: a pesquisa prévia do ONR grava vínculo INDETERMINADO de
        // propósito (não afirma o papel do alvo na matrícula), e ler o vínculo aqui jogaria as 18
        // matrículas em "Outros".
        if (str_starts_with((string) (($no['bem']['tipo'] ?? '')), 'imovel_')) {
            return 'imovel';
        }

        $vinculo = (string) ($aresta['vinculo'] ?? '');

        foreach (self::FAMILIAS_AGRUPAVEIS as $familia => $vinculos) {
            if (in_array($vinculo, $vinculos, true)) {
                return $familia;
            }
        }

        return null;
    }

    /**
     * Cria o card do grupo, reancora a linha do dono nele e recolhe (ou reata) os itens.
     *
     * @param  array<string, array<string,mixed>>  $nos
     * @param  array<string, array<string,mixed>>  $arestas
     * @param  list<array{no: array<string,mixed>, aresta: array<string,mixed>}>  $itens
     */
    private function pendurarGrupo(array &$nos, array &$arestas, string $dono, string $familia, array $itens, bool $aberto): void
    {
        $grupoId = $this->idGrupo($dono, $familia);
        [$titulo, $singular, $plural] = self::ROTULOS_GRUPO[$familia];
        $total = count($itens);

        // 🔴 A linha do grupo carrega a evidência MAIS FRACA da pasta. Um balde de telefones pode
        // misturar o número publicado na Receita (cadastro oficial) com o que a base agregada
        // associou (indício); pintar a linha de azul-registro faria uma pasta com um dado oficial
        // e nove pistas se apresentar inteira como cadastro. Nunca afirmar mais que o membro mais
        // fraco.
        $base = $itens[0]['aresta'];

        foreach ($itens as $item) {
            $forcaAtual = Bem::FORCA_CONFIANCA[$base['confianca'] ?? ''] ?? 0;
            $forcaItem = Bem::FORCA_CONFIANCA[$item['aresta']['confianca'] ?? ''] ?? 0;

            if ($forcaItem < $forcaAtual) {
                $base = $item['aresta'];
            }
        }

        $lista = [];

        foreach ($itens as $item) {
            $no = $item['no'];
            $ehInformacao = ($no['estado'] ?? null) === self::NO_INFORMACAO;

            $lista[] = array_filter([
                'id' => (string) $no['id'],
                // Card de informação guarda o VALOR em `sub` e o tipo em `rotulo` ("Telefone");
                // card de entidade é o contrário. A linha da lista mostra sempre o que identifica.
                'rotulo' => $ehInformacao
                    ? (string) ($no['sub'] ?? $no['rotulo'] ?? '')
                    : (string) ($no['rotulo'] ?? ''),
                'sub' => $ehInformacao
                    ? (isset($no['meta']['quod']) ? 'Quod · ' : '').implode(' · ', array_filter(array_map('strval', array_values((array) ($no['meta'] ?? [])))))
                    : $this->texto($no['sub'] ?? null),
                'relacao' => $this->texto($item['aresta']['qualificacao'] ?? null)
                    ?? $this->texto($item['aresta']['vinculo_rotulo'] ?? null),
                'estado' => (string) ($no['estado'] ?? ''),
                'tipo_informacao' => $this->texto($no['tipo_informacao'] ?? null),
                'titularidade_url' => $no['titularidade_url'] ?? null,
                'documento' => $this->texto($no['documento'] ?? null),
                // A miniatura viaja junto: o card fechado de "Endereços" mostra a fachada do
                // primeiro, e sem isso a pasta apagaria a única informação que se reconhece antes
                // de se ler.
                'previa' => $no['previa'] ?? null,
            ], fn ($valor) => $valor !== null && $valor !== '');
        }

        $nos[$grupoId] = [
            'id' => $grupoId,
            'estado' => self::NO_GRUPO,
            'nivel' => (int) ($nos[$dono]['nivel'] ?? 0) + 1,
            'documento' => null,
            'mascara' => null,
            'tipo_pessoa' => null,
            'tipo_informacao' => $familia,
            'rotulo' => $titulo,
            'sub' => $total.' '.($total === 1 ? $singular : $plural),
            'alvo' => null,
            'bem' => null,
            // 🔴 A pasta de endereços herda a miniatura do primeiro item. Endereço é a única
            // informação da ficha que se RECONHECE antes de se ler, e uma pasta que apagasse a
            // foto trocaria o ganho do §18 por uma linha de texto — o card fechado continua
            // mostrando um lugar, não só um contador. O `previa` no topo faz o carregamento
            // preguiçoso do §18.6 valer para a pasta sem uma segunda máquina.
            'previa' => $familia === 'localizacao'
                ? collect($itens)->pluck('no.previa')->first(fn ($previa) => is_array($previa))
                : null,
            'grupo' => [
                'familia' => $familia,
                'dono_id' => $dono,
                'total' => $total,
                'aberto' => $aberto,
                'itens' => $lista,
            ],
            'meta' => [],
        ];

        $arestaGrupo = $base;
        // A data de um membro não representa toda a pasta.
        if (collect($itens)->contains('aresta.origem', 'cadastro_quod')) {
            unset($arestaGrupo['visto_em'], $arestaGrupo['fontes']);
            $arestaGrupo['fonte'] = $arestaGrupo['fonte_rotulo'] = null;
            $arestaGrupo['explicacao'] = 'Confira a origem e a data em cada contato da pasta.';
        }
        $arestaGrupo['id'] = 'e_'.$dono.'__'.$grupoId.'__'.($base['vinculo'] ?? 'grupo');
        $arestaGrupo['para'] = $grupoId;
        // O rótulo escrito na linha some: o card já se chama "Telefones · 10", e repetir "Telefone
        // associado" no fio é ruído — mesma decisão do hub de consultas. `vinculo_rotulo` fica, e é
        // ele que o painel da linha continua lendo.
        $arestaGrupo['rotulo'] = null;
        $arestas[$arestaGrupo['id']] = $arestaGrupo;

        foreach ($itens as $item) {
            unset($arestas[$item['aresta']['id']]);

            if (! $aberto) {
                unset($nos[$item['no']['id']]);

                continue;
            }

            // Aberto, o item continua sendo o MESMO nó (com id, prévia e ações intactos) e só troca
            // de pai: a lista pendura no grupo, e o arranjo passa a tratá-la como sub-lista dele.
            $reancorada = $item['aresta'];
            $reancorada['de'] = $grupoId;
            $reancorada['id'] = 'e_'.$grupoId.'__'.$item['no']['id'].'__'.($reancorada['vinculo'] ?? 'grupo');
            $arestas[$reancorada['id']] = $reancorada;
        }
    }

    /**
     * Reexecuta as expansões locais que o usuário escolheu para sócios sem CPF completo.
     *
     * `investigacoes.grafo` guarda apenas o id do nó escolhido. Empresa, vínculo, competência e
     * confiança nunca são congelados: vêm de `buscarPorMascara()` novamente em cada abertura. Se o
     * QSA deixou de publicar aquele nó, o id salvo fica inerte em vez de ressuscitar fato antigo.
     *
     * @param  array{raiz: string, nos: list<array<string,mixed>>, arestas: list<array<string,mixed>>, truncado: bool}  $derivado
     * @param  list<string>  $expansoes
     * @return array{raiz: string, nos: list<array<string,mixed>>, arestas: list<array<string,mixed>>, truncado: bool}
     */
    private function aplicarExpansoesMascaradas(
        int $userId,
        array $derivado,
        array $expansoes,
        int &$chamadasPublicasRestantes,
    ): array {
        if ($expansoes === []) {
            return $derivado;
        }

        $nos = collect($derivado['nos'])->keyBy('id')->all();
        $arestas = collect($derivado['arestas'])->keyBy('id')->all();
        $truncado = (bool) $derivado['truncado'];

        foreach (array_slice($expansoes, 0, self::MAX_EXPANSOES_MASCARADAS) as $noId) {
            $alvo = $nos[$noId] ?? null;

            if (! is_array($alvo)
                || ($alvo['estado'] ?? null) !== self::NO_INCOMPLETO
                || ParticipacaoSocietaria::normalizarMascara((string) ($alvo['mascara'] ?? '')) === null
                || trim((string) ($alvo['rotulo'] ?? '')) === '') {
                continue;
            }

            $subgrafo = $this->derivarCpfMascarado(
                $userId,
                (string) $alvo['mascara'],
                (string) $alvo['rotulo'],
                true,
                $chamadasPublicasRestantes,
            );

            foreach ($subgrafo['nos'] as $novoNo) {
                if ($novoNo['id'] === $noId || isset($nos[$novoNo['id']])) {
                    continue;
                }

                if (count($nos) >= self::MAX_NOS) {
                    $truncado = true;
                    break 2;
                }

                $novoNo['nivel'] = ((int) ($alvo['nivel'] ?? 0)) + 1;
                $nos[$novoNo['id']] = $novoNo;
            }

            foreach ($subgrafo['arestas'] as $aresta) {
                if (isset($nos[$aresta['de']], $nos[$aresta['para']])) {
                    $existente = $arestas[$aresta['id']] ?? null;

                    // A expansão por máscara pode reencontrar a MESMA sociedade já publicada no
                    // QSA da empresa aberta. O id da aresta é igual nos dois caminhos; substituir
                    // sem comparar rebaixava REGISTRO_OFICIAL (azul) para INDICIO (cinza) só
                    // porque o usuário ampliou o nó. Mais informação nunca enfraquece evidência.
                    if (! is_array($existente)
                        || Bem::forca($aresta['confianca'] ?? null) > Bem::forca($existente['confianca'] ?? null)) {
                        $arestas[$aresta['id']] = $aresta;
                    }
                }
            }

            $truncado = $truncado || (bool) $subgrafo['truncado'];
        }

        return [
            'raiz' => $derivado['raiz'],
            'nos' => array_values($nos),
            'arestas' => array_values($arestas),
            'truncado' => $truncado,
        ];
    }

    /**
     * Resolve a identidade dos nós mascarados que ainda não foram perguntados, e devolve os
     * DOCUMENTOS que a resolução destravou — para a caminhada continuar por eles.
     *
     * O filtro por chave (`máscara|nome`, a mesma do casamento) existe porque isto passou a rodar
     * a cada nível: sem ele, um quadro com sócio mascarado repetiria 3 queries por nível
     * perguntando o que já respondeu. Chave nova — inclusive a de um homônimo com a MESMA máscara —
     * refaz a rodada, porque quem decide é o par, não a máscara sozinha.
     *
     * @param  array<string, array<string,mixed>>  $nos
     * @param  array<string, array<string,mixed>>  $arestas
     * @param  array<string, true>  $chavesResolvidas
     * @return list<string> documentos promovidos nesta rodada
     */
    private function resolverIdentidadesPendentes(int $userId, array &$nos, array &$arestas, array &$chavesResolvidas): array
    {
        $pendentes = [];

        foreach ($nos as $no) {
            if (($no['estado'] ?? null) !== self::NO_INCOMPLETO || ! ($no['mascara'] ?? null)) {
                continue;
            }

            $chave = $this->chaveMascarado($no);

            if (! isset($chavesResolvidas[$chave])) {
                $pendentes[$chave] = true;
            }
        }

        if ($pendentes === []) {
            return [];
        }

        $chavesResolvidas += $pendentes;

        [$nos, $arestas, $renomeados] = $this->resolverIdentidades($userId, $nos, $arestas);

        $documentos = [];

        foreach ($renomeados as $novoId) {
            $documento = $this->digitos((string) ($nos[$novoId]['documento'] ?? ''));

            if ($documento !== '') {
                $documentos[] = $documento;
            }
        }

        return array_values(array_unique($documentos));
    }

    /**
     * @param  array<string, array<string,mixed>>  $nos
     * @param  array<string, array<string,mixed>>  $arestas
     * @return array{0: array<string, array<string,mixed>>, 1: array<string, array<string,mixed>>, 2: array<string, string>}
     */
    private function resolverIdentidades(int $userId, array $nos, array $arestas): array
    {
        // Identidade do sócio mascarado, na ordem da força da evidência: o que o usuário declarou,
        // depois o que o cadastro dele já provava sozinho, e por último a pergunta na tela.
        $mascaras = $this->mascarasEmJogo($nos);
        $cadastro = $this->cadastrosPorMascara($userId, $mascaras);
        $declaracoes = $this->declaracoes($userId, $mascaras);

        [$nos, $declarados] = $this->aplicarIdentificacoes($nos, $declaracoes['confirmadas']);
        [$nos, $promovidos] = $this->promoverMascarados($nos, $cadastro);
        [$nos, $inferidos] = $this->promoverPeloQuadro($nos, $arestas, $declaracoes['recusadas']);
        $promovidos += $inferidos;
        $nos = $this->sugerirIdentidades($nos, $cadastro, $declaracoes['recusadas']);

        // Pessoa CITADA sem documento (parente, filiação) que é alguém já desenhado com CPF. Roda
        // depois das três acima de propósito: o alvo da fusão pode ser um nó que acabou de virar
        // consultável ali em cima.
        [$nos, $fundidos] = $this->fundirPessoasCitadas($userId, $this->investigacaoAtual, $nos);
        $arestas = $this->reapontarArestas($arestas, $declarados + $promovidos + $fundidos);

        // Depois de reapontar: a hipótese liga o que SOBROU separado, e uma aresta criada antes
        // apontaria para um nó que a fusão acabou de dissolver.
        [$nos, $arestas] = $this->sugerirPessoaJaNoQuadro($userId, $this->investigacaoAtual, $nos, $arestas);
        $renomeados = $declarados + $promovidos + $fundidos;

        return [$nos, $arestas, $renomeados];
    }

    /**
     * Aplica o layout salvo sobre o grafo derivado.
     *
     * 🔴 Só apresentação e anotações atravessam. Qualquer campo de fato vindo do jsonb é ignorado —
     * é a trava que impede um payload antigo (ou adulterado no POST) de reescrever razão social,
     * vínculo ou confiança na tela.
     *
     * @param  array{raiz: string, nos: list<array<string,mixed>>, arestas: list<array<string,mixed>>, truncado: bool}  $derivado
     * @return array{raiz: string, nos: list<array<string,mixed>>, arestas: list<array<string,mixed>>, truncado: bool, viewport: array{x: float, y: float, zoom: float, layout_version: int}, manuais: int, nos_removidos:list<string>, arestas_removidas:list<string>, nos_removidos_detalhes:list<array<string,mixed>>, arestas_removidas_detalhes:list<array<string,mixed>>}
     */
    public function mesclar(array $derivado, ?Investigacao $investigacao): array
    {
        $layout = $investigacao?->layoutPorNo() ?? [];
        $nosRemovidos = $investigacao?->nosRemovidos() ?? [];
        $arestasRemovidas = $investigacao?->arestasRemovidas() ?? [];
        $detalhesRemovidos = $this->detalhesRemovidos($derivado, $nosRemovidos, $arestasRemovidas);
        $nos = [];

        foreach ($derivado['nos'] as $no) {
            if (in_array((string) $no['id'], $nosRemovidos, true)) {
                continue;
            }

            $salvo = $layout[$no['id']] ?? [];

            $nos[] = $no + [
                'x' => isset($salvo['x']) ? (float) $salvo['x'] : null,
                'y' => isset($salvo['y']) ? (float) $salvo['y'] : null,
                // Posição fixada é preferência de apresentação: ao ampliar a rede, o arranjo
                // automático pode mover os demais nós, mas respeita o card que a pessoa colocou
                // deliberadamente num ponto do quadro.
                'fixado' => (bool) ($salvo['fixado'] ?? false),
                'oculto' => (bool) ($salvo['oculto'] ?? false),
                'nota' => $this->texto($salvo['nota'] ?? null),
            ];
        }

        // Nós manuais: nota, imagem, pessoa, imóvel ou objeto que o usuário desenhou à mão. Não têm origem em
        // fonte nenhuma, então são os ÚNICOS nós cujo conteúdo mora no jsonb — e por isso nascem
        // marcados `manual`, sem badge de confiança e sem botão de consulta.
        $manuais = 0;

        foreach ($layout as $id => $salvo) {
            if ((! str_starts_with((string) $id, 'man_') && ! str_starts_with((string) $id, 'img_'))
                || ! is_array($salvo)) {
                continue;
            }

            $tipoManual = ($salvo['tipo_manual'] ?? null) === 'imagem' ? 'imagem' : 'nota';
            $arquivoId = $tipoManual === 'imagem' ? $this->texto($salvo['arquivo_id'] ?? null) : null;

            if ($tipoManual === 'imagem' && $arquivoId === null) {
                continue;
            }

            $nos[] = [
                'id' => (string) $id,
                'estado' => 'manual',
                'nivel' => 1,
                'documento' => null,
                'mascara' => null,
                'tipo_pessoa' => null,
                'rotulo' => $this->texto($salvo['rotulo'] ?? null) ?? ($tipoManual === 'imagem' ? 'Imagem' : 'Anotação'),
                'sub' => $this->texto($salvo['sub'] ?? null),
                'alvo' => null,
                'bem' => null,
                'meta' => [],
                'x' => isset($salvo['x']) ? (float) $salvo['x'] : null,
                'y' => isset($salvo['y']) ? (float) $salvo['y'] : null,
                'fixado' => (bool) ($salvo['fixado'] ?? true),
                'oculto' => (bool) ($salvo['oculto'] ?? false),
                'nota' => $this->texto($salvo['nota'] ?? null),
                'tipo_manual' => $tipoManual,
                'arquivo_id' => $arquivoId,
                'imagem_url' => $arquivoId !== null ? route('app.arquivos.preview', ['arquivo' => $arquivoId]) : null,
            ];
            $manuais++;
        }

        $idsNos = array_fill_keys(array_column($nos, 'id'), true);
        $arestas = array_values(array_filter(
            (array) ($derivado['arestas'] ?? []),
            fn (array $aresta) => isset($idsNos[$aresta['de'] ?? ''], $idsNos[$aresta['para'] ?? ''])
                && ! in_array((string) ($aresta['id'] ?? ''), $arestasRemovidas, true),
        ));

        foreach ($investigacao?->arestasManuais() ?? [] as $aresta) {
            if (! isset($idsNos[$aresta['de']], $idsNos[$aresta['para']])) {
                continue;
            }

            $arestas[] = $aresta + [
                'vinculo' => 'manual',
                'cor' => '#64748b',
                'manual' => true,
            ];
        }

        // `array_merge` e não `+`: a união de arrays preserva a chave da ESQUERDA, então `$derivado`
        // devolveria os nós SEM layout — o canvas abriria sempre em posição calculada, e o arranjo
        // que o usuário salvou nunca apareceria.
        return array_merge($derivado, [
            'nos' => $nos,
            'arestas' => $arestas,
            'viewport' => $investigacao?->viewport() ?? ['x' => 0.0, 'y' => 0.0, 'zoom' => 1.0],
            'manuais' => $manuais,
            'nos_removidos' => $nosRemovidos,
            'arestas_removidas' => $arestasRemovidas,
            'nos_removidos_detalhes' => $detalhesRemovidos['nos'],
            'arestas_removidas_detalhes' => $detalhesRemovidos['arestas'],
        ]);
    }

    /**
     * Reconstitui a apresentação das lápides sem congelar fato no jsonb.
     *
     * O canvas precisa permitir restaurar uma remoção depois de reabrir a investigação. Guardar
     * razão social e relações junto da lápide violaria a regra central do produto, então os
     * rótulos abaixo são refeitos da derivação vigente. Uma lápide cuja origem não está mais na
     * base continua listada, mas marcada como indisponível; restaurá-la apenas retira a decisão
     * local e o elemento volta quando a fonte voltar a entregá-lo.
     *
     * @param  array{nos?:list<array<string,mixed>>, arestas?:list<array<string,mixed>>}  $derivado
     * @param  list<string>  $nosRemovidos
     * @param  list<string>  $arestasRemovidas
     * @return array{nos:list<array<string,mixed>>, arestas:list<array<string,mixed>>}
     */
    private function detalhesRemovidos(array $derivado, array $nosRemovidos, array $arestasRemovidas): array
    {
        $nosPorId = [];

        foreach ((array) ($derivado['nos'] ?? []) as $no) {
            if (is_array($no) && isset($no['id']) && is_string($no['id'])) {
                $nosPorId[$no['id']] = $no;
            }
        }

        $arestasPorId = [];
        $relacoesPorNo = [];

        foreach ((array) ($derivado['arestas'] ?? []) as $aresta) {
            if (! is_array($aresta) || ! isset($aresta['id'], $aresta['de'], $aresta['para'])) {
                continue;
            }

            $id = (string) $aresta['id'];
            $de = (string) $aresta['de'];
            $para = (string) $aresta['para'];
            $arestasPorId[$id] = $aresta;

            foreach ([[$de, $para], [$para, $de]] as [$noId, $outroId]) {
                $relacoesPorNo[$noId][] = [
                    'no_id' => $outroId,
                    'rotulo' => $this->texto($nosPorId[$outroId]['rotulo'] ?? null) ?? 'Elemento relacionado',
                    'vinculo' => $this->texto($aresta['rotulo'] ?? null) ?? 'Vínculo',
                    'origem' => $this->texto($aresta['origem'] ?? $aresta['fonte'] ?? null),
                ];
            }
        }

        $nos = array_map(function (string $id) use ($nosPorId, $relacoesPorNo): array {
            $no = $nosPorId[$id] ?? null;

            return [
                'id' => $id,
                'rotulo' => $this->texto($no['rotulo'] ?? null) ?? 'Elemento não disponível na fonte atual',
                'sub' => $this->texto($no['sub'] ?? null),
                'disponivel' => $no !== null,
                'relacoes' => array_values($relacoesPorNo[$id] ?? []),
            ];
        }, $nosRemovidos);

        $arestas = array_map(function (string $id) use ($arestasPorId, $nosPorId): array {
            $aresta = $arestasPorId[$id] ?? null;
            $de = is_array($aresta) ? (string) ($aresta['de'] ?? '') : '';
            $para = is_array($aresta) ? (string) ($aresta['para'] ?? '') : '';

            return [
                'id' => $id,
                'rotulo' => $this->texto($aresta['rotulo'] ?? null) ?? 'Relação não disponível na fonte atual',
                'de' => $de,
                'para' => $para,
                'de_rotulo' => $this->texto($nosPorId[$de]['rotulo'] ?? null),
                'para_rotulo' => $this->texto($nosPorId[$para]['rotulo'] ?? null),
                'disponivel' => $aresta !== null,
            ];
        }, $arestasRemovidas);

        return ['nos' => $nos, 'arestas' => $arestas];
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Identidade dos nós — determinística, porque é ela que casa layout com fato
    // ─────────────────────────────────────────────────────────────────────────

    public function idPessoa(string $documento): string
    {
        $doc = $this->digitos($documento);

        return (strlen($doc) === 11 ? 'pf_' : 'pj_').$doc;
    }

    /** Nó de sócio sem CPF: a identidade é máscara + nome, que é tudo o que a origem publicou. */
    public function idMascarado(string $mascara, string $nome): string
    {
        return 'masc_'.substr(sha1($mascara.'|'.NomeCanonico::normalizar($nome)), 0, 16);
    }

    /**
     * Raiz de uma diligência que começou SÓ pelo nome.
     *
     * A identidade é o nome canônico e mais nada — é literalmente tudo o que se sabe. Determinístico
     * pelo mesmo motivo dos outros ids: é ele que casa o layout salvo com o fato rederivado, e um id
     * que mudasse a cada abertura jogaria fora a posição que o usuário arrumou.
     */
    public function idNome(string $nome): string
    {
        return 'nom_'.substr(sha1(NomeCanonico::normalizar($nome)), 0, 16);
    }

    /** Raiz de uma diligência aberta por identificador. Determinística: tipo + valor normalizado. */
    public function idSemente(string $tipo, string $valor): string
    {
        return 'sem_'.substr(sha1($tipo.'|'.mb_strtolower($valor)), 0, 16);
    }

    public function idBem(string $tipo, string $identificador): string
    {
        return 'bem_'.$tipo.'_'.substr(sha1($identificador), 0, 12);
    }

    /** Hub de consultas de um alvo. Um por documento — é o que o usuário abre e fecha. */
    public function idConsultasHub(string $documento): string
    {
        return 'cons_'.substr(sha1($this->digitos($documento)), 0, 14);
    }

    /** Card de UMA fonte consultada. O par (resultado, fonte) é o que a tela mostra. */
    public function idConsulta(int $resultadoId, string $chave): string
    {
        return 'cnsr_'.substr(sha1($resultadoId.'|'.$chave), 0, 14);
    }

    /**
     * Pasta de folhas de um dono. Determinístico: o mesmo par (dono, família) devolve sempre o
     * mesmo id, e é ele que `expansoes_informacoes` guarda como intenção de abertura.
     */
    public function idGrupo(string $donoId, string $familia): string
    {
        return 'grp_'.substr(sha1($donoId.'|'.$familia), 0, 14);
    }

    public function idInformacao(string $tipo, string $valor): string
    {
        // 🔴 Telefone é chaveado pela forma CANÔNICA, não pelos dígitos crus. Base agregada guarda
        // o mesmo celular antes e depois do nono dígito, e chavear por dígito cru fazia
        // `(67) 98162-5058` e `(67) 8162-5058` virarem dois nós no canvas — com operadoras
        // diferentes para um aparelho só. Medido na investigação 4 em 2026-08-26.
        // 🔴 Endereço, pelo mesmo motivo. A RFB escreve `RUA PONTA PORA, 615, JARDIM AMERICA —
        // DOURADOS/MS — 79824130` e a ficha investigativa escreve `R PONTA PORA, 615 -  - JD
        // AMERICA, DOURADOS-MS 79824130`: o mesmo lugar, dois cards no quadro, e só um deles com
        // a foto da fachada. `EnderecoTexto::canonico()` devolve a mesma chave para os dois; o que
        // não parseia cai no texto cru e continua se comportando como sempre.
        $identificador = match ($tipo) {
            'telefone' => TelefoneBr::canonico($valor),
            'localizacao' => EnderecoTexto::canonico($valor) ?? mb_strtolower(trim($valor)),
            default => mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', $valor))),
        };

        return 'info_'.$tipo.'_'.substr(sha1($identificador), 0, 14);
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Construção de nó e aresta
    // ─────────────────────────────────────────────────────────────────────────

    /**
     * @param  array{tipo: string, id: int, nome: string}|null  $alvo
     * @param  array<string,mixed>|null  $ficha
     * @return array<string,mixed>
     */
    /**
     * Carimba o óbito no nó da PF. Sem resposta da fonte, o nó sai como sempre saiu — o canvas
     * nunca afirma "viva" por falta de consulta, só marca quando alguma fonte disse que morreu.
     *
     * @param  array<string,mixed>  $no
     * @param  array{falecido: bool, ano: ?int, data: ?string, origem: string}|null  $obito
     * @return array<string,mixed>
     */
    private function comObito(array $no, ?array $obito): array
    {
        if ($obito === null || ! $obito['falecido']) {
            return $no;
        }

        // A data completa vence o ano no texto, mas o SELO do nó continua sendo o ano: é o que
        // cabe no card sem empurrar o rótulo da pessoa para fora.
        $quando = $obito['data'] ?? ($obito['ano'] !== null ? (string) $obito['ano'] : null);

        $no['falecido'] = true;
        $no['obito_ano'] = $obito['ano'];
        $no['obito_data'] = $obito['data'];
        $no['meta'] = array_merge([
            'obito' => $quando !== null
                ? 'Falecimento em '.$quando.' ('.$obito['origem'].'): as participações compõem espólio'
                : 'Óbito registrado ('.$obito['origem'].'): as participações compõem espólio',
        ], (array) ($no['meta'] ?? []));

        return $no;
    }

    /** Resumos das últimas respostas já pagas, independentes por fonte; nunca do layout salvo. */
    private function comResumoPf(array $no, array $blocos): array
    {
        if (($no['tipo_pessoa'] ?? null) !== 'PF') {
            return $no;
        }

        $cpf = (array) ($blocos['cadastro_pf'] ?? []);
        $situacao = match (mb_strtoupper(trim((string) ($cpf['situacao_cadastral'] ?? $cpf['status'] ?? '')))) {
            'REGULAR' => 'Regular',
            'IRREGULAR' => 'Irregular',
            'CANCELADA', 'CANCELADO' => 'Cancelado',
            'SUSPENSA', 'SUSPENSO' => 'Suspenso',
            'PENDENTE DE REGULARIZAÇÃO', 'PENDENTE DE REGULARIZACAO' => 'Pendente de regularização',
            'NULA', 'NULO' => 'Nulo',
            'TITULAR FALECIDO' => 'Titular falecido',
            default => null,
        };

        if ($situacao !== null) {
            $no['meta']['situacao_cpf'] = $situacao;
            $no['cpf_origem'] = 'Receita Federal';
            if ($situacao === 'Cancelado') {
                $no['cpf_observacao'] = 'CPF cancelado não indica, por si só, falecimento do titular.';
            }
        }

        $renda = (array) ($blocos['renda_presumida'] ?? []);
        if (in_array($renda['status'] ?? null, ['Positiva', 'Negativa'], true)) {
            $no['meta']['renda_presumida'] = $this->texto($renda['renda_presumida'] ?? null) ?? 'Sem informação';
            foreach (['renda_familiar', 'classe_economica', 'fonte_renda'] as $chave) {
                if (($valor = $this->texto($renda[$chave] ?? null)) !== null) {
                    $no['meta'][$chave] = $valor;
                }
            }
            $no['renda_observacao'] = 'Renda estimada por bureau de crédito, sem comprovação de renda.';
        }

        return $no;
    }

    private function noPessoa(string $documento, ?array $alvo, ?array $ficha, string $estado, int $nivel): array
    {
        $pf = strlen($documento) === 11;
        $rotulo = $alvo['nome'] ?? null;

        if (($rotulo === null || $rotulo === '') && is_array($ficha)) {
            $rotulo = $this->texto($ficha['razao_social'] ?? $ficha['nome'] ?? null);
        }

        return [
            'id' => $this->idPessoa($documento),
            'estado' => $estado,
            'nivel' => $nivel,
            'documento' => $documento,
            'mascara' => null,
            'tipo_pessoa' => $pf ? 'PF' : 'PJ',
            'rotulo' => $rotulo ?: $this->documentoFormatado($documento),
            'sub' => $this->documentoFormatado($documento),
            'alvo' => $alvo ? ['tipo' => $alvo['tipo'], 'id' => $alvo['id']] : null,
            'bem' => null,
            'meta' => array_filter([
                'situacao_cadastral' => $this->texto($ficha['situacao_cadastral'] ?? null),
                'nome_fantasia' => $this->texto($ficha['nome_fantasia'] ?? null),
                'natureza_juridica' => $this->texto($ficha['natureza_juridica'] ?? null),
                'porte' => $this->texto($ficha['porte'] ?? null),
                'capital_social' => $this->capitalSocial($ficha['capital_social'] ?? null),
                'data_inicio_atividade' => $this->data($ficha['data_inicio_atividade'] ?? null),
                'cnae_principal' => $this->texto($ficha['cnae_principal'] ?? null),
                'inscricao_estadual' => $this->texto($ficha['inscricao_estadual'] ?? null),
                'situacao_inscricao_estadual' => $this->texto($ficha['situacao_inscricao_estadual'] ?? null),
                'uf_inscricao_estadual' => $this->texto($ficha['uf_inscricao_estadual'] ?? null),
            ], fn ($v) => $v !== null),
        ];
    }

    /**
     * Projeta os contatos da ficha como nós próprios. O id depende do valor, não do CNPJ: se duas
     * empresas publicam o mesmo telefone, e-mail ou endereço, o canvas mostra UM ponto ligado às
     * duas — justamente a correlação que um card achatado esconderia.
     *
     * @param  array<string, array<string,mixed>>  $nos
     * @param  array<string, array<string,mixed>>  $arestas
     * @param  array<string,mixed>  $ficha
     */
    private function adicionarInformacoesCadastrais(
        array &$nos,
        array &$arestas,
        string $empresaId,
        array $ficha,
        int $nivel,
        bool &$truncado,
    ): void {
        $itens = [];
        $camposLocais = array_flip((array) ($ficha['_locais'] ?? []));

        $telefones = [];
        foreach (['telefone_1', 'telefone_2'] as $campo) {
            $telefone = $this->texto($ficha[$campo] ?? null);

            if ($telefone === null) {
                continue;
            }

            $chave = TelefoneBr::canonico($telefone) ?: $telefone;
            $telefones[$chave] ??= ['valor' => $telefone, 'campo' => $campo];
        }

        foreach ($telefones as $telefone) {
            $local = isset($camposLocais[$telefone['campo']]);
            $itens[] = [
                'tipo' => 'telefone',
                'rotulo' => 'Telefone',
                'valor' => $this->telefoneFormatado($telefone['valor']),
                'vinculo' => $local ? 'telefone_informado' : 'contato_telefonico',
                'relacao' => $local ? 'Telefone informado' : 'Contato telefônico',
                'local' => $local,
                'campo' => $telefone['campo'],
            ];
        }

        if ($email = $this->texto($ficha['email'] ?? null)) {
            $local = isset($camposLocais['email']);
            $itens[] = [
                'tipo' => 'email',
                'rotulo' => 'E-mail',
                'valor' => mb_strtolower($email),
                'vinculo' => $local ? 'email_informado' : 'email_cadastral',
                'relacao' => $local ? 'E-mail informado' : 'E-mail cadastral',
                'local' => $local,
                'campo' => 'email',
            ];
        }

        if ($endereco = $this->texto($ficha['endereco'] ?? null)) {
            $local = isset($camposLocais['endereco']);
            $itens[] = [
                'tipo' => 'localizacao',
                'rotulo' => 'Localização',
                'valor' => $endereco,
                'vinculo' => $local ? 'endereco_informado' : 'endereco_cadastral',
                'relacao' => $local ? 'Endereço informado' : 'Endereço cadastral',
                'local' => $local,
                'campo' => 'endereco',
                // Satélite do lote + fachada. `preparar()` NÃO vai à rede: devolve a prévia
                // pronta quando já está em cache e, quando não está, só o token que a tela troca
                // pela imagem ao abrir o nó. Geocodificar as vinte empresas de uma rede antes do
                // primeiro pixel pagaria por prévias que ninguém olha.
                'previa' => is_array($ficha['endereco_partes'] ?? null)
                    ? $this->previaLocalizacao->preparar($ficha['endereco_partes'])
                    : null,
            ];
        }

        foreach ($itens as $item) {
            $id = $this->idInformacao($item['tipo'], $item['valor']);

            if (! isset($nos[$id]) && count($nos) >= self::MAX_NOS) {
                $truncado = true;

                continue;
            }

            $nos[$id] ??= [
                'id' => $id,
                'estado' => self::NO_INFORMACAO,
                'nivel' => $nivel,
                'documento' => null,
                'mascara' => null,
                'tipo_pessoa' => null,
                'tipo_informacao' => $item['tipo'],
                'rotulo' => $item['rotulo'],
                'sub' => $item['valor'],
                'alvo' => null,
                'bem' => null,
                'previa' => $item['previa'] ?? null,
                'meta' => [],
            ];

            // Duas empresas no mesmo endereço compartilham o nó (o `??=` acima). Quando a
            // primeira passagem não trouxe prévia e a segunda trouxe, o nó fica com a melhor das
            // duas em vez de congelar o vazio da que chegou antes.
            if (($nos[$id]['previa'] ?? null) === null && ($item['previa'] ?? null) !== null) {
                $nos[$id]['previa'] = $item['previa'];
            }

            $aresta = $this->aresta(
                $empresaId,
                $id,
                $item['vinculo'],
                $item['local'] ? Bem::CONFIANCA_DECLARADO : Bem::CONFIANCA_REGISTRO_OFICIAL,
                $item['local'] ? 'cadastro_local' : 'cadastro',
                [
                    'fonte' => $item['local'] ? 'cadastro_local' : 'cadastro',
                    'rotulo_extra' => $item['relacao'],
                ],
            );
            // Só diz de quando é o cadastro. Não vira `visto_em`, que faria o contato parecer recente.
            if (! $item['local']) {
                $aresta += array_filter([
                    'base_em' => $ficha['_bases'][$item['campo']] ?? null,
                    'consultado_em' => $this->data($ficha['_consultas'][$item['campo']] ?? null),
                ]);
            }
            $arestas[$aresta['id']] ??= $aresta;
        }
    }

    /**
     * Projeta no quadro somente o bloco `/cpf3` JÁ persistido em `consulta_resultados`.
     * Vizinhos nunca chegam aqui: o parser os descarta antes da persistência.
     *
     * @param  array<string, array<string,mixed>>  $nos
     * @param  array<string, array<string,mixed>>  $arestas
     * @param  array<string,mixed>  $ficha
     */
    private function adicionarInformacoesInvestigativas(
        array &$nos,
        array &$arestas,
        string $pessoaId,
        array $ficha,
        int $nivel,
        bool &$truncado,
        array $parentesNoCadastro = [],
    ): void {
        $meta = array_filter([
            'nascimento' => $this->texto($ficha['nascimento'] ?? null),
            'idade' => isset($ficha['idade']) ? (string) $ficha['idade'] : null,
            'sexo' => $this->texto($ficha['sexo'] ?? null),
            'estado_civil' => $this->texto($ficha['estado_civil'] ?? null),
            'profissao' => $this->texto($ficha['profissao'] ?? null),
        ], fn ($valor) => $valor !== null && $valor !== '');

        $nos[$pessoaId]['meta'] = array_merge((array) ($nos[$pessoaId]['meta'] ?? []), $meta);

        $itens = [];
        foreach ((array) ($ficha['telefones'] ?? []) as $telefone) {
            $numero = $this->texto($telefone['numero'] ?? null);
            if ($numero !== null) {
                $itens[] = [
                    'tipo' => 'telefone',
                    'rotulo' => 'Telefone',
                    'valor' => $this->telefoneFormatado($numero),
                    'vinculo' => 'telefone_investigativo',
                    'meta' => array_filter([
                        'tipo' => $this->texto($telefone['tipo'] ?? null),
                        'operadora' => $this->texto($telefone['operadora'] ?? null),
                    ]),
                ];
            }
        }

        foreach ((array) ($ficha['emails'] ?? []) as $email) {
            if ($valor = $this->texto($email)) {
                $itens[] = ['tipo' => 'email', 'rotulo' => 'E-mail', 'valor' => mb_strtolower($valor),
                    'vinculo' => 'email_investigativo', 'meta' => []];
            }
        }

        foreach ((array) ($ficha['enderecos'] ?? []) as $endereco) {
            if (! $valor = $this->texto($endereco)) {
                continue;
            }

            // 🔴 A ficha investigativa entrega o endereço em UMA linha; a prévia de mapa precisa
            // das PARTES. Enquanto isso não era desmontado, o nó nascia sem token e nunca pedia
            // imagem nenhuma — no mesmo quadro, o "Endereço cadastral" da RFB mostrava a fachada e
            // os seis endereços da ficha mostravam texto. Linha fora do formato devolve `null` e o
            // nó volta a ser exatamente o que era.
            $partes = EnderecoTexto::partes($valor);

            $itens[] = [
                'tipo' => 'localizacao',
                'rotulo' => 'Localização',
                'valor' => $partes !== null ? EnderecoTexto::formatar($partes) : $valor,
                'vinculo' => 'endereco_investigativo',
                'meta' => [],
                'previa' => $partes !== null ? $this->previaLocalizacao->preparar($partes) : null,
            ];
        }

        foreach ($itens as $item) {
            $id = $this->idInformacao($item['tipo'], $item['valor']);

            if (! $this->adicionarNoContato($nos, $id, $item, $nivel, $truncado)) {
                continue;
            }

            $aresta = $this->aresta(
                $pessoaId,
                $id,
                $item['vinculo'],
                Bem::CONFIANCA_INDICIO,
                'investigativa_cpf',
                ['fonte' => 'investigativa_cpf'],
            );
            $aresta['apoios_contato']['investigativa_cpf'] = $ficha['_prova_contato'] ?? [];
            $arestas[$aresta['id']] ??= $aresta;
        }

        $parentes = [];
        foreach ([['nome' => $ficha['mae'] ?? null, 'parentesco' => 'Mãe', 'vinculo' => 'mae_informada'],
            ['nome' => $ficha['pai'] ?? null, 'parentesco' => 'Pai', 'vinculo' => 'pai_informado']] as $filiacao) {
            if ($this->texto($filiacao['nome']) !== null) {
                $parentes[] = $filiacao + ['cpf' => null];
            }
        }
        foreach ((array) ($ficha['parentes'] ?? []) as $parente) {
            $parentes[] = [
                'nome' => $parente['nome'] ?? null,
                'cpf' => $parente['cpf'] ?? null,
                'parentesco' => $parente['parentesco'] ?? 'Possível parente',
                'vinculo' => 'parente_possivel',
            ];
        }

        $vistos = [];
        foreach ($parentes as $parente) {
            $nome = $this->texto($parente['nome'] ?? null);
            if ($nome === null) {
                continue;
            }

            $cpf = $this->digitos((string) ($parente['cpf'] ?? ''));
            $chave = NomeCanonico::normalizar($nome).'|'.$cpf;
            if (isset($vistos[$chave])) {
                continue;
            }
            $vistos[$chave] = true;

            if (Cpf::valido($cpf)) {
                $id = $this->idPessoa($cpf);
                if (! isset($nos[$id]) && count($nos) >= self::MAX_NOS) {
                    $truncado = true;

                    continue;
                }
                // 🔴 O parente que JÁ é cliente ou participante do usuário entra com `alvo`
                // preenchido: é o que faz o card dizer de quem se trata e abrir a ficha dele. Sem
                // isto o quadro desenhava o CPF do próprio cliente de quem consulta como se fosse
                // um desconhecido — o dado estava no banco e a tela calava.
                $doCadastro = $parentesNoCadastro[$cpf] ?? null;
                $nos[$id] ??= $this->noPessoa(
                    $cpf,
                    $doCadastro ? ['tipo' => $doCadastro['tipo'], 'id' => $doCadastro['id'], 'nome' => $doCadastro['nome']] : null,
                    ['nome' => $nome],
                    self::NO_CONSULTAVEL,
                    $nivel,
                );
                // Sem cadastro, o rótulo é o nome que a base devolveu. Com cadastro, o nome que o
                // usuário deu vence — é como ele chama a pessoa.
                $nos[$id]['rotulo'] = $doCadastro['nome'] ?? $nome;
            } else {
                // 🔴 O id carrega a ORIGEM, não só o nome. Chaveado só pelo nome, o pai de um alvo
                // e o pai homônimo de outro viravam UM nó — e o quadro afirmava que os dois alvos
                // são irmãos. Nome não é chave de identidade (é a regra da casa), e aqui ele era
                // usado como chave justamente onde não há documento nenhum para desempatar.
                //
                // O preço é o oposto: a MESMA pessoa citada por dois alvos passa a ser dois cards.
                // É o lado certo de errar — deixar de mostrar uma ligação é omissão, mostrar uma
                // que não existe é afirmação falsa. Quando um dos dois ganha CPF, a sugestão de
                // `sugerirPessoaJaNoQuadro()` reata o que puder ser reatado, como pergunta.
                $id = $this->idInformacao('pessoa_relacionada', $nome.'|'.$pessoaId);
                if (! isset($nos[$id]) && count($nos) >= self::MAX_NOS) {
                    $truncado = true;

                    continue;
                }
                $nos[$id] ??= [
                    'id' => $id,
                    'estado' => self::NO_INFORMACAO,
                    'nivel' => $nivel,
                    'documento' => null,
                    'mascara' => null,
                    'tipo_pessoa' => null,
                    'tipo_informacao' => 'pessoa_relacionada',
                    'rotulo' => $nome,
                    // `Parentesco::rotulo` e não o texto cru: a origem manda `MAE`/`IRMA(O)`, e o
                    // card ficava gritando ao lado do `Mãe` que a filiação logo acima escreve.
                    'sub' => Parentesco::rotulo($this->texto($parente['parentesco'] ?? null)) ?? 'Possível parente',
                    'alvo' => null,
                    'bem' => null,
                    // Sem CPF, o card só sabia o nome e o grau, e o inspetor mostrava apenas
                    // "Mãe". Diz de QUEM e de ONDE, para a linha valer sozinha (inclusive no
                    // dossiê).
                    'meta' => array_filter([
                        'parente_de' => $this->texto($nos[$pessoaId]['rotulo'] ?? null),
                        'origem_parente' => ($parente['vinculo'] ?? null) === 'parente_possivel'
                            ? 'Possível parente citado pela ficha investigativa (indício, sem CPF)'
                            : 'Filiação informada no cadastro da pessoa (sem CPF)',
                    ]),
                ];
            }

            if ($id === $pessoaId) {
                continue;
            }

            $aresta = $this->aresta(
                $pessoaId,
                $id,
                (string) ($parente['vinculo'] ?? 'parente_possivel'),
                Bem::CONFIANCA_INDICIO,
                'investigativa_cpf',
                [
                    'fonte' => 'investigativa_cpf',
                    'rotulo_extra' => Parentesco::rotulo($this->texto($parente['parentesco'] ?? null)),
                ],
            );
            $arestas[$aresta['id']] ??= $aresta;
        }
    }

    // O card é compartilhado entre titulares. Só exibir nele a data quando não há ambiguidade.
    private function resumirContatosQuod(array &$nos, array $arestas): void
    {
        $donos = $datas = [];
        foreach ($arestas as $aresta) {
            $id = $aresta['para'];
            if (! in_array($nos[$id]['tipo_informacao'] ?? null, ['telefone', 'localizacao'], true)) {
                continue;
            }
            $donos[$id][$aresta['de']] = true;
            if (($aresta['origem'] ?? null) === 'cadastro_quod') {
                $datas[$id] = $aresta['visto_em'];
            }
        }
        foreach ($datas as $id => $data) {
            $resumo = count($donos[$id]) > 1 ? 'Ver vínculos' : ($data ? 'Visto em '.$data : 'Sem data');
            $nos[$id]['meta'] = ['quod' => $resumo] + ($nos[$id]['meta'] ?? []);
        }
    }

    private function adicionarNoContato(array &$nos, string $id, array $item, int $nivel, bool &$truncado): bool
    {
        if (! isset($nos[$id]) && count($nos) >= self::MAX_NOS) {
            $truncado = true;

            return false;
        }

        $nos[$id] ??= [
            'id' => $id,
            'estado' => self::NO_INFORMACAO,
            'nivel' => $nivel,
            'documento' => null,
            'mascara' => null,
            'tipo_pessoa' => null,
            'tipo_informacao' => $item['tipo'],
            'rotulo' => $item['rotulo'],
            'sub' => $item['valor'],
            'alvo' => null,
            'bem' => null,
            'previa' => $item['previa'] ?? null,
            'meta' => $item['meta'],
        ];

        // Mesma regra do caminho cadastral: dois donos no mesmo endereço compartilham o nó, e
        // a passagem que trouxe prévia vence a que veio vazia.
        if (($nos[$id]['previa'] ?? null) === null && ($item['previa'] ?? null) !== null) {
            $nos[$id]['previa'] = $item['previa'];
        }

        return true;
    }

    private function adicionarContatosQuod(array &$nos, array &$arestas, string $dono, array $bloco, bool &$truncado): void
    {
        if (($bloco['status'] ?? null) !== 'Positiva' || ! empty($bloco['nada_consta'])) {
            return;
        }

        $itens = [];
        foreach ($this->extrator->extrair('cadastro_quod', $bloco) as $atomo) {
            $partes = null;
            if ($atomo->tipo === 'telefone') {
                if (! in_array(strlen(TelefoneBr::canonico($atomo->valor)), [10, 11], true)) {
                    continue;
                }
                $tipo = 'telefone';
                $valor = $this->telefoneFormatado($atomo->valor);
            } elseif ($atomo->tipo === 'endereco') {
                $tipo = 'localizacao';
                $valor = $atomo->valor;
                $campos = EnderecoMaisProvavel::campos(mb_strtoupper($valor));
                if (! empty($campos['cidade']) && preg_match('/^\d/', $campos['numero'] ?? '')) {
                    $partes = $campos;
                    $partes['municipio'] = $campos['cidade'];
                    $valor = EnderecoTexto::formatar($partes);
                }
            } else {
                continue;
            }

            $id = $this->idInformacao($tipo, $valor);
            // Sem rua numerada e cidade, o texto só vale para este titular. Um CEP não liga pessoas.
            if ($tipo === 'localizacao' && $partes === null) {
                $id = $this->idInformacao('localizacao', $dono.'|'.$id);
            }
            // A chave histórica do mapa identifica o prédio. Não atribuir uma unidade a outra.
            if ($partes !== null) {
                $existente = EnderecoTexto::partes($nos[$id]['sub'] ?? '');
                $unidade = mb_strtoupper(trim($partes['complemento'] ?? ''));
                $anterior = mb_strtoupper(trim($existente['complemento'] ?? ''));
                if ($unidade !== $anterior || ! ctype_digit($partes['numero'])) {
                    $id = $this->idInformacao('localizacao', $id.'|'.$partes['numero'].'|'.$unidade);
                }
            }
            $data = $atomo->dados['visto_em'] ?? '';
            if (! isset($itens[$id]) || $data > $itens[$id]['data']) {
                $itens[$id] = compact('tipo', 'valor', 'data', 'partes');
            }
        }

        uasort($itens, fn ($a, $b) => $b['data'] <=> $a['data']);
        foreach ($itens as $id => $item) {
            $telefone = $item['tipo'] === 'telefone';
            $item['rotulo'] = $telefone ? 'Telefone' : 'Localização';
            $item['meta'] = [];
            if (! $this->adicionarNoContato($nos, $id, $item, $nos[$dono]['nivel'] + 1, $truncado)) {
                continue;
            }
            if ($item['partes'] !== null) {
                $nos[$id]['previa'] ??= $this->previaLocalizacao->preparar($item['partes']);
            }

            $vinculo = $telefone ? 'telefone_investigativo' : 'endereco_investigativo';
            $aresta = $this->aresta($dono, $id, $vinculo, Bem::CONFIANCA_INDICIO, 'cadastro_quod', ['fonte' => 'cadastro_quod']);
            $anterior = $arestas[$aresta['id']] ?? null;
            $aresta['fontes'] = $anterior ? [$anterior['fonte'], 'cadastro_quod'] : ['cadastro_quod'];
            $aresta['fonte_rotulo'] = $anterior ? 'Fonte privada + Quod' : 'Quod';
            $aresta['visto_em'] = $this->data($item['data']);
            $aresta['apoios_contato'] = $anterior['apoios_contato'] ?? [];
            $aresta['apoios_contato']['cadastro_quod'] = array_filter(['data' => $aresta['visto_em']])
                + ($bloco['_prova_contato'] ?? []);
            $aresta['explicacao'] = $telefone
                ? 'O telefone aparece associado ao documento. A associação não comprova titularidade da linha.'
                : 'O endereço aparece associado ao documento. A associação não comprova residência atual nem propriedade.';
            if ($aresta['visto_em']) {
                $aresta['explicacao'] .= ' A Quod viu este contato em '.$aresta['visto_em'].'.';
            }
            $arestas[$aresta['id']] = $aresta;
        }
    }

    /** Última ficha investigativa persistida por documento. */
    private function investigativasPorDocumento(int $userId, array $docs): array
    {
        $mapa = [];

        foreach ($this->blocosPorDocumento($userId, $docs, ['investigativa_cpf']) as $doc => $blocos) {
            $bloco = $blocos['investigativa_cpf'] ?? null;

            // 🔴 Só ficha POSITIVA vira nó. "Nada consta" é resposta concluída da origem, e
            // desenhá-la encheria o quadro de cards vazios que parecem dado.
            if (is_array($bloco) && strcasecmp((string) ($bloco['status'] ?? ''), 'Positiva') === 0) {
                $mapa[$doc] = $bloco;
            }
        }

        return $mapa;
    }

    /**
     * As buscas REVERSAS já pagas para estes documentos: quem a base diz ser o titular do telefone
     * e quais cadastros ela liga a um e-mail.
     *
     * @param  list<string>  $docs
     * @return array<string, array{titular_telefone?: array<string,mixed>, titular_email?: array<string,mixed>}>
     */
    private function buscasReversasPorDocumento(int $userId, array $docs): array
    {
        if ($docs === []) {
            return [];
        }

        $mapa = [];

        foreach ($this->resultadosPorDocumento($userId, $docs) as $doc => $resultados) {
            foreach ($resultados as $dados) {
                $bloco = array_intersect_key(
                    $dados,
                    array_flip(['titular_telefone', 'titular_email', '_alvo_contexto']),
                );

                // `_alvo_contexto` sozinho é todo resultado da plataforma: só interessa quando
                // acompanha uma das duas buscas, porque é dele que sai o endereço consultado.
                if (! isset($bloco['titular_telefone']) && ! isset($bloco['titular_email'])) {
                    continue;
                }

                $mapa[$doc][] = $bloco;
            }
        }

        // Pacote D (2026-10-06): também as buscas em que o documento foi APONTADO como titular do
        // telefone — feitas para outro alvo. Sem isto o canvas do titular nunca mostrava o número.
        // O bloco vai marcado `_como_titular`: no desenho não há proveniência saindo dele.
        // docs/produtos/consulta-cnpj/titular-automatico.md
        $placeholders = implode(',', array_fill(0, count($docs), '?'));
        $comoTitular = DB::table('consulta_resultados as cr')
            ->leftJoin('participantes as p', 'p.id', '=', 'cr.participante_id')
            ->leftJoin('clientes as c', 'c.id', '=', 'cr.cliente_id')
            ->where(fn ($q) => $q->where('p.user_id', $userId)->orWhere('c.user_id', $userId))
            ->where('cr.status', ConsultaResultado::STATUS_SUCESSO)
            ->whereRaw("regexp_replace(cr.resultado_dados->'titular_telefone'->>'titular_documento', '[^0-9]', '', 'g') in ({$placeholders})", $docs)
            ->orderByDesc('cr.consultado_em')
            ->limit(self::MAX_RESULTADOS_LIDOS)
            ->pluck('cr.id');

        foreach (ConsultaResultado::whereIn('id', $comoTitular)->get() as $r) {
            $dados = (array) $r->resultado_dados;
            $titular = $this->digitos((string) ($dados['titular_telefone']['titular_documento'] ?? ''));

            // Busca feita PARA o próprio titular já entrou pelo caminho de cima.
            if ($titular === '' || ! in_array($titular, $docs, true) || $this->digitos((string) ($r->alvo_documento ?? '')) === $titular) {
                continue;
            }

            $mapa[$titular][] = array_intersect_key($dados, array_flip(['titular_telefone', '_alvo_contexto'])) + ['_como_titular' => true];
        }

        return $mapa;
    }

    /**
     * Os resultados de consulta destes documentos, do mais recente ao mais antigo.
     *
     * 🔴 **Devolve TODOS, e é essa a diferença para {@see self::blocosPorDocumento()}.** Fonte
     * cuja pergunta é o DOCUMENTO (ficha investigativa) tem uma resposta por alvo, e a mais nova
     * substitui a anterior. Busca reversa não: a pergunta dela é um CONTATO, e o mesmo alvo compra
     * uma por número. Medido em 2026-09-04 — o cliente 512 tinha três buscas de telefone pagas,
     * com três números e três titulares diferentes, e um leitor que ficasse na mais recente
     * desenharia UMA e engoliria duas consultas pagas sem dizer nada.
     *
     * @param  list<string>  $docs
     * @return array<string, list<array<string,mixed>>>
     */
    private function resultadosPorDocumento(int $userId, array $docs): array
    {
        if ($docs === []) {
            return [];
        }

        // ⚠️ Memo por (conta + documentos do nível). Dois leitores pedem a MESMA varredura no mesmo
        // nível da caminhada — a ficha investigativa e as buscas reversas —, e sem isto o canvas
        // pagava a consulta duas vezes para responder a mesma pergunta. Vive na instância, que o
        // container resolve por request: não há risco de servir o nível de outra derivação.
        $memo = $userId.'|'.implode(',', $docs);

        if (isset($this->memoResultados[$memo])) {
            return $this->memoResultados[$memo];
        }

        $placeholders = implode(',', array_fill(0, count($docs), '?'));
        $linhas = DB::table('consulta_resultados as cr')
            ->leftJoin('participantes as p', 'p.id', '=', 'cr.participante_id')
            ->leftJoin('clientes as c', 'c.id', '=', 'cr.cliente_id')
            ->selectRaw(self::SQL_DOC_RESULTADO.' as documento')
            ->addSelect('cr.id')
            ->where(fn ($q) => $q->where('p.user_id', $userId)->orWhere('c.user_id', $userId))
            ->whereRaw(self::SQL_DOC_RESULTADO." in ({$placeholders})", $docs)
            ->where('cr.status', ConsultaResultado::STATUS_SUCESSO)
            ->orderByDesc('cr.consultado_em')
            ->orderByDesc('cr.id')
            ->limit(self::MAX_RESULTADOS_LIDOS)
            ->get();

        if ($linhas->isEmpty()) {
            return $this->memoResultados[$memo] = [];
        }

        $resultados = ConsultaResultado::whereIn('id', $linhas->pluck('id')->all())->get()->keyBy('id');
        $mapa = [];

        foreach ($linhas as $linha) {
            $dados = (array) ($resultados->get($linha->id)?->resultado_dados ?? []);

            if ($dados !== []) {
                $r = $resultados->get($linha->id);
                $mapa[(string) $linha->documento][] = $dados + ['_prova_contato' => [
                    'lote' => $r->consulta_lote_id, 'data' => HoraBr::de($r->consultado_em ?? $r->created_at, 'd/m/Y'),
                ]];
            }
        }

        return $this->memoResultados[$memo] = $mapa;
    }

    /**
     * O bloco mais RECENTE de cada chave pedida, por documento, numa consulta só.
     *
     * 🔴 Uma query para N chaves. Cada leitor com a sua própria varredura de `consulta_resultados`
     * multiplicaria por N o custo do nível da caminhada — e o canvas roda com orçamento declarado
     * (~16 queries num CNPJ com 2 sócios, medido em 2026-08-25).
     *
     * ⚠️ Por CHAVE, não por resultado. O lote que trouxe a ficha investigativa pode não ser o que
     * trouxe a busca por telefone: parar no primeiro resultado do documento faria a segunda sumir
     * do quadro só porque foi comprada antes.
     *
     * @param  list<string>  $docs
     * @param  list<string>  $chaves
     * @return array<string, array<string, array<string,mixed>>>
     */
    private function blocosPorDocumento(int $userId, array $docs, array $chaves): array
    {
        if ($chaves === []) {
            return [];
        }

        $mapa = [];

        foreach ($this->resultadosPorDocumento($userId, $docs) as $doc => $resultados) {
            foreach ($resultados as $dados) {
                foreach ($chaves as $chave) {
                    if (isset($mapa[$doc][$chave])) {
                        continue;
                    }

                    $bloco = $dados[$chave] ?? null;

                    if (is_array($bloco) && $bloco !== []) {
                        $mapa[$doc][$chave] = in_array($chave, ['investigativa_cpf', 'cadastro_quod'], true)
                            ? $bloco + ['_prova_contato' => $dados['_prova_contato']] : $bloco;
                    }
                }
            }
        }

        return $mapa;
    }

    /** Delega à peça canônica: formatar sobre o canônico exibe o número antigo na forma de hoje. */
    private function telefoneFormatado(string $telefone): string
    {
        return TelefoneBr::formatar($telefone);
    }

    /** "RAZÃO SOCIAL · Sócio-Administrador" volta a ser só a razão social. */
    private function semQualificacao(?string $rotulo, ?string $qualificacao): ?string
    {
        if ($rotulo === null || $qualificacao === null || $qualificacao === '') {
            return $rotulo;
        }

        $sufixo = ' · '.$qualificacao;

        return str_ends_with($rotulo, $sufixo)
            ? (trim(substr($rotulo, 0, -strlen($sufixo))) ?: $rotulo)
            : $rotulo;
    }

    /**
     * O vínculo que a linha do bem afirma. Só participação societária é recalculada: o agregador
     * de bens grava `socio` para toda linha do QSA, inclusive a de quem apenas administra.
     * Imóvel, marca e crédito continuam com o vínculo que a fonte devolveu.
     */
    private function vinculoDoBem(BemEncontrado $bem): ?string
    {
        if ($bem->tipo !== Bem::TIPO_EMPRESA) {
            return $bem->vinculo;
        }

        $papel = Bem::vinculoPorQualificacao($bem->detalhes['qualificacao_descricao'] ?? null);

        if ($papel === null) {
            return $bem->vinculo;
        }

        return in_array($bem->vinculo, [Bem::VINCULO_EX_SOCIO, Bem::VINCULO_EX_ADMINISTRADOR], true)
            ? Bem::vinculoEncerrado($papel)
            : $papel;
    }

    /**
     * As buscas REVERSAS no quadro: o titular do telefone e os cadastros ligados a um e-mail.
     *
     * 🔴 **A pessoa pende do CONTATO, nunca do alvo.** Esta é a armadilha inteira desta fonte: a
     * `titular_telefone` foi cobrada na ficha do alvo, mas ela não afirma que a linha é dele — ela
     * responde "quem a base diz ser o titular DESTE número". Ligar alvo → titular desenharia uma
     * relação pessoal que nenhuma origem declarou, e num quadro que decide penhora isso não é um
     * detalhe de layout. A aresta do alvo com o número é de PROVENIÊNCIA: "a consulta partiu daqui".
     *
     * 🔴 **O e-mail sai TRACEJADO (`hipotese`), o telefone não.** É a mesma assimetria que
     * `ResolverAlvoPorSemente::promoveSozinha()` já escreve: o telefone tem um registro que nomeia
     * UMA pessoa, com endereço; o e-mail tem associação sem método declarado, e o smoke de
     * 2026-08-27 devolveu, para um endereço pessoal conhecido, alguém que NÃO é o titular. Linha
     * cheia entre dois nós lê como fato — e aqui a pergunta é justamente essa.
     *
     * ⚠️ Confiança `INDICIO` nos dois. A origem é agregador privado sem fé pública; `REGISTRO_OFICIAL`
     * é do dado que nasce em cadastro de órgão, como o do Detran na placa.
     *
     * O nó do contato usa `idInformacao()`, então CONVERGE com o mesmo número/endereço vindo da
     * ficha da Receita ou da investigativa — que é onde o quadro passa a mostrar que duas coisas
     * eram a mesma.
     *
     * ⚠️ Recebe uma LISTA: uma entrada por consulta, porque o mesmo alvo compra uma busca por
     * contato. Ver `resultadosPorDocumento()`.
     *
     * @param  list<array<string,mixed>>  $buscas  saída de `buscasReversasPorDocumento()`
     * @param  array<string, array<string,mixed>>  $noCadastro  documento => alvo do cadastro
     */
    private function adicionarBuscasReversas(
        array &$nos,
        array &$arestas,
        string $pessoaId,
        array $buscas,
        int $nivel,
        bool &$truncado,
        array $noCadastro,
        string $documentoDoAlvo,
    ): void {
        foreach ($buscas as $blocos) {
            $this->umaBuscaReversa($nos, $arestas, $pessoaId, $blocos, $nivel, $truncado, $noCadastro, $documentoDoAlvo);

            if ($truncado && count($nos) >= self::MAX_NOS) {
                return;
            }
        }
    }

    /**
     * UMA busca reversa — um número, ou um endereço — com as pessoas que ela nomeou.
     *
     * @param  array<string,mixed>  $blocos
     * @param  array<string, array<string,mixed>>  $noCadastro
     */
    private function umaBuscaReversa(
        array &$nos,
        array &$arestas,
        string $pessoaId,
        array $blocos,
        int $nivel,
        bool &$truncado,
        array $noCadastro,
        string $documentoDoAlvo,
    ): void {
        $contexto = (array) ($blocos['_alvo_contexto'] ?? []);
        // Canvas do TITULAR: a consulta partiu de outro alvo. Liga número → titular, sem proveniência.
        $comoTitular = ($blocos['_como_titular'] ?? false) === true;

        $fontes = [
            [
                'bloco' => (array) ($blocos['titular_telefone'] ?? []),
                'tipo' => 'telefone',
                'rotulo' => 'Telefone',
                // O número que a fonte diz ter consultado vence o do contexto: é o que ela de fato
                // perguntou. O contexto é o fallback de quem gravou sem repetir o argumento.
                'valor' => $this->texto(($blocos['titular_telefone']['telefone'] ?? null) ?: ($contexto['telefone'] ?? null)),
                'vinculoContato' => 'telefone_pesquisado',
                'vinculoPessoa' => 'titular_da_linha',
                'hipotese' => false,
                'pessoas' => array_filter([
                    isset($blocos['titular_telefone'])
                        ? [
                            'documento' => $blocos['titular_telefone']['titular_documento'] ?? null,
                            'nome' => $blocos['titular_telefone']['titular_nome'] ?? null,
                        ]
                        : null,
                ]),
            ],
            [
                'bloco' => (array) ($blocos['titular_email'] ?? []),
                'tipo' => 'email',
                'rotulo' => 'E-mail',
                // 🔴 O bloco do e-mail NÃO carrega o endereço consultado (só a lista de
                // candidatos). O argumento fica em `_alvo_contexto`, que é o requisito declarado
                // desta fonte (`advocacia.requisitos_alvo.titular_email = ['email']`). Sem ele não
                // há âncora, e a fonte simplesmente não desenha — inventar um endereço para
                // pendurar as pessoas seria pior que não desenhar.
                'valor' => $this->texto($contexto['email'] ?? null),
                'vinculoContato' => 'email_pesquisado',
                'vinculoPessoa' => 'cadastro_no_email',
                'hipotese' => true,
                'pessoas' => array_map(
                    fn ($c) => ['documento' => $c['documento'] ?? null, 'nome' => $c['nome'] ?? null],
                    (array) ($blocos['titular_email']['candidatos'] ?? []),
                ),
            ],
        ];

        foreach ($fontes as $fonte) {
            if ($fonte['bloco'] === [] || $fonte['valor'] === null || $fonte['pessoas'] === []) {
                continue;
            }

            $idContato = $this->idInformacao($fonte['tipo'], $fonte['valor']);

            if (! isset($nos[$idContato]) && count($nos) >= self::MAX_NOS) {
                $truncado = true;

                return;
            }

            $nos[$idContato] ??= [
                'id' => $idContato,
                'estado' => self::NO_INFORMACAO,
                'nivel' => $nivel,
                'documento' => null,
                'mascara' => null,
                'tipo_pessoa' => null,
                'tipo_informacao' => $fonte['tipo'],
                'rotulo' => $fonte['rotulo'],
                'sub' => $fonte['tipo'] === 'telefone'
                    ? $this->telefoneFormatado($fonte['valor'])
                    : $fonte['valor'],
                'alvo' => null,
                'bem' => null,
                'meta' => [],
            ];

            if (! $comoTitular) {
                $daOrigem = $this->aresta(
                    $pessoaId,
                    $idContato,
                    $fonte['vinculoContato'],
                    null,
                    'consulta_resultados',
                    ['proveniencia' => true, 'cor' => '#a5b4fc'],
                );
                $arestas[$daOrigem['id']] ??= $daOrigem;
            }

            foreach ($fonte['pessoas'] as $pessoa) {
                $doc = $this->digitos((string) ($pessoa['documento'] ?? ''));

                // O próprio alvo não vira um segundo nó: ele já é a raiz de onde a consulta saiu.
                if (! $this->documentoValido($doc)) {
                    continue;
                }
                if ($doc === $documentoDoAlvo) {
                    // No canvas do titular, a raiz É o titular: liga o número a ela.
                    if ($comoTitular) {
                        $aresta = $this->aresta(
                            $idContato,
                            $pessoaId,
                            $fonte['vinculoPessoa'],
                            Bem::CONFIANCA_INDICIO,
                            'consulta_resultados',
                            ['hipotese' => $fonte['hipotese'], 'fonte' => 'titular_telefone'],
                        );
                        $arestas[$aresta['id']] ??= $aresta;
                    }

                    continue;
                }

                $idPessoa = $this->idPessoa($doc);

                if (! isset($nos[$idPessoa]) && count($nos) >= self::MAX_NOS) {
                    $truncado = true;

                    return;
                }

                $cadastro = $noCadastro[$doc] ?? null;
                $no = $this->noPessoa(
                    $doc,
                    $cadastro ? ['tipo' => $cadastro['tipo'], 'id' => $cadastro['id'], 'nome' => $cadastro['nome']] : null,
                    null,
                    self::NO_CONSULTAVEL,
                    $nivel,
                );

                // Sem cadastro, o rótulo é o nome que a base devolveu — nunca deduzido.
                if ($cadastro === null && $this->texto($pessoa['nome'] ?? null) !== null) {
                    $no['rotulo'] = (string) $pessoa['nome'];
                }

                $nos[$idPessoa] ??= $no;

                $aresta = $this->aresta(
                    $idContato,
                    $idPessoa,
                    $fonte['vinculoPessoa'],
                    Bem::CONFIANCA_INDICIO,
                    'consulta_resultados',
                    ['hipotese' => $fonte['hipotese'], 'fonte' => $fonte['tipo'] === 'telefone' ? 'titular_telefone' : 'titular_email'],
                );
                $arestas[$aresta['id']] ??= $aresta;
            }
        }
    }

    /**
     * O dono de HOJE da placa, quando não é o próprio alvo, vira nó de pessoa.
     *
     * 🔴 **A aresta sai do CARRO, não do alvo.** Ligar alvo → dono direto afirmaria uma relação
     * pessoal entre os dois que nenhuma fonte declarou; o que o cadastro de veículos diz é "esta
     * placa é desta pessoa", e o carro é justamente o que os liga. Quem lê o quadro precisa ver
     * por onde a ligação passa — é o que separa uma linha de investigação de um palpite.
     *
     * ⚠️ Nenhuma query aqui: `$donos` chega pronto, em lote, de {@see DonosDeVeiculo::paraBens()}.
     *
     * @param  list<array<string,mixed>>  $donos
     * @return list<array{0: array<string,mixed>, 1: array<string,mixed>}>
     */
    private function donosDoVeiculo(array $donos, string $idBem, int $nivel): array
    {
        $saida = [];

        foreach ($donos as $dono) {
            $documento = (string) ($dono['documento'] ?? '');

            // Dono que É o alvo já está desenhado — é a raiz de onde o carro pende.
            if (($dono['eh_o_alvo'] ?? false) || ! $this->documentoValido($documento)) {
                continue;
            }

            $alvo = $dono['alvo'] ?? null;
            $no = $this->noPessoa(
                $documento,
                $alvo ? ['tipo' => $alvo['tipo'], 'id' => $alvo['id'], 'nome' => $alvo['nome']] : null,
                null,
                self::NO_CONSULTAVEL,
                $nivel,
            );

            // Sem cadastro, o rótulo é o nome que a BASE devolveu — melhor que o documento cru, e
            // nunca um nome deduzido. `noPessoa()` só conhece cadastro e ficha pública.
            if ($alvo === null && ($dono['nome'] ?? null) !== null) {
                $no['rotulo'] = (string) $dono['nome'];
            }

            // Possuidor não é dono: quem está com o carro sem o registro é DETENTOR, e a escada de
            // vínculos já separa os dois. Achatar em `proprietario` afirmaria propriedade que o
            // próprio campo da origem nega.
            $vinculo = ($dono['papel'] ?? null) === DonosDeVeiculo::PAPEL_PROPRIETARIO
                ? Bem::VINCULO_PROPRIETARIO
                : Bem::VINCULO_DETENTOR;

            $saida[] = [$no, $this->aresta(
                $idBem,
                $no['id'],
                $vinculo,
                Bem::CONFIANCA_REGISTRO_OFICIAL,
                'bem',
                ['fonte' => 'confirmacao_veicular'],
            )];
        }

        return $saida;
    }

    /**
     * Um bem vira nó; a empresa vira nó de PESSOA (é consultável, tem QSA, tem bens próprios).
     *
     * @return array{0: array<string,mixed>, 1: array<string,mixed>}
     */
    private function doBem(BemEncontrado $bem, string $idOrigem, int $nivel, string $documentoAlvo): array
    {
        $identificador = (string) ($bem->identificador ?? '');

        if ($bem->tipo === Bem::TIPO_EMPRESA && strlen($this->digitos($identificador)) === 14) {
            $cnpj = $this->digitos($identificador);

            $no = [
                'id' => $this->idPessoa($cnpj),
                'estado' => self::NO_CONSULTAVEL,
                'nivel' => $nivel,
                'documento' => $cnpj,
                'mascara' => null,
                'tipo_pessoa' => 'PJ',
                // 🔴 O agregador grava a descrição como "RAZÃO SOCIAL · Sócio-Administrador", e a
                // etiqueta da linha JÁ diz o cargo. Com os dois, o card da empresa lia como se a
                // EMPRESA fosse a sócia-administradora — o cargo é de quem está do outro lado.
                'rotulo' => $this->semQualificacao(
                    $this->texto($bem->descricao),
                    $this->texto($bem->detalhes['qualificacao_descricao'] ?? null),
                ) ?? $this->documentoFormatado($cnpj),
                'sub' => $this->documentoFormatado($cnpj),
                'alvo' => null,
                'bem' => null,
                'meta' => array_filter([
                    'qualificacao' => $this->texto($bem->detalhes['qualificacao_descricao'] ?? null),
                    'situacao_cadastral' => $this->texto($bem->detalhes['situacao_cadastral'] ?? null),
                    'capital_social' => $bem->detalhes['capital_social'] ?? null,
                    'data_entrada' => $this->data($bem->detalhes['data_entrada'] ?? null),
                    'competencia' => $this->data($bem->detalhes['competencia'] ?? null),
                ], fn ($v) => $v !== null && $v !== ''),
            ];
        } else {
            $detalhesBem = (array) ($bem->detalhes ?? []);
            // 🔴 O recorte é "imóvel COM matrícula", não "imóvel urbano". Ler o tipo antigo
            // deixaria o achado do ONR (`imovel_matriculado`, 2026-08-29) sem o título
            // "Matrícula 11216" e sem o cartório no subtítulo — o card do imóvel voltaria a ser
            // "Imóvel com matrícula · 062661/11216", que é o identificador interno com cara de
            // código de erro.
            $ehImovelMatriculado = in_array($bem->tipo, Bem::TIPOS_IMOVEL_COM_MATRICULA, true);
            $matriculaRegistral = $ehImovelMatriculado
                ? $this->texto($detalhesBem['matricula'] ?? null)
                : null;
            $cartorioRegistral = $ehImovelMatriculado
                ? $this->texto($detalhesBem['cartorio'] ?? null)
                : null;
            // 🔴 O veículo se reconhece pela PLACA como o imóvel pela matrícula. Com a placa
            // enterrada no subtítulo (`Veículo · OOU3291`) e o título ocupado por `VW/GOL · 2019`,
            // o card do carro lia igual ao do imóvel no quadro — mesma família verde, mesmo
            // ícone, mesma linha de "Onde". A placa é também o que encadeia a próxima consulta
            // (confirmação por placa, gravame, débito, FIPE); ela é a identidade, não o adjetivo.
            $placaVeiculo = $bem->tipo === Bem::TIPO_VEICULO
                ? $this->placaExibicao($this->texto($detalhesBem['placa'] ?? null) ?? $identificador)
                : null;

            $no = [
                'id' => $this->idBem($bem->tipo, $identificador !== '' ? $identificador : ($bem->descricao ?? $bem->fonte)),
                'estado' => self::NO_BEM,
                'nivel' => $nivel,
                'documento' => null,
                'mascara' => null,
                'tipo_pessoa' => null,
                'rotulo' => match (true) {
                    $matriculaRegistral !== null => 'Matrícula '.$matriculaRegistral,
                    // A placa vira o TÍTULO; a descrição (`VW/GOL · 2019`) desce para o subtítulo.
                    $placaVeiculo !== null => $placaVeiculo,
                    default => $this->texto($bem->descricao) ?? Bem::rotuloTipo($bem->tipo),
                },
                'sub' => match (true) {
                    $cartorioRegistral !== null => $cartorioRegistral,
                    $placaVeiculo !== null => $this->texto($bem->descricao) ?? Bem::rotuloTipo($bem->tipo),
                    default => trim(Bem::rotuloTipo($bem->tipo).($identificador !== '' ? ' · '.$identificador : '')),
                },
                'alvo' => null,
                'bem' => [
                    'tipo' => $bem->tipo,
                    'tipo_rotulo' => Bem::rotuloTipo($bem->tipo),
                    'identificador' => $identificador,
                    // Só quando o identificador É placa: sem ela o card não desenha o selo, e
                    // desenhar um selo com chassi dentro afirmaria placa que a fonte não deu.
                    'placa' => $placaVeiculo,
                    'vinculo' => $bem->vinculo,
                    'vinculo_rotulo' => Bem::rotuloVinculo($bem->vinculo),
                    'confianca' => $bem->confianca,
                    'confianca_rotulo' => Bem::rotuloConfianca($bem->confianca),
                    'confianca_cor' => Bem::corConfianca($bem->confianca),
                    'medida' => Bem::medidaFormatada($bem->medida_tipo, $bem->medida_valor),
                    // Zona e domínio do imóvel, RESOLVIDOS pelo model — declaração do usuário vence
                    // inferência de base, e a origem viaja junto. Ler `detalhes.zona` cru aqui
                    // duplicaria essa precedência no canvas, e as duas telas diriam coisas
                    // diferentes sobre o mesmo imóvel. Ausente é o estado normal de quem veio do
                    // ONR: o registro não publica zona, e o card diz isso em vez de chutar urbano.
                    'classificacao' => $bem->aceitaClassificacao() ? $bem->classificacao() : null,
                    'classificacao_url' => $bem->aceitaClassificacao()
                        ? route('app.bens.classificar', ['bemId' => $bem->id])
                        : null,
                    'uf' => $bem->uf,
                    'municipio' => $bem->municipio,
                    'fonte' => $bem->fonte,
                    'fonte_rotulo' => NomeFonte::de($bem->fonte),
                    // 🔴 Legível na LEITURA, não só na ingestão: todo veículo consultado antes
                    // do dicionário está no banco com o enum cru (`ALIENACAO_FIDUCIARIA_FILE_VEICULOS`
                    // veio assim de um resultado real), e reescrever o jsonb apagaria o que a
                    // origem respondeu. Fora do veículo o array volta intocado.
                    'detalhes' => $bem->tipo === Bem::TIPO_VEICULO
                        ? Veiculo::detalhesLegiveis($detalhesBem)
                        : $detalhesBem,
                    // 🔴 Quem PAGA a consulta em linha deste bem. O POST canônico de execução é
                    // por FICHA (`participante_ids`/`cliente_ids`), não por documento — sem isto o
                    // botão do drawer não teria a quem debitar, e a oferta que executa sem sair do
                    // canvas ficaria sem destino. O nó do bem não é um alvo (`alvo` segue `null`,
                    // e é o que impede o fluxo de "guardar pessoa" de encostar aqui); esta chave
                    // diz apenas de quem ele foi encontrado.
                    'alvo_consulta' => $bem->participante_id
                        ? ['tipo' => 'participante', 'id' => (int) $bem->participante_id]
                        : ($bem->cliente_id ? ['tipo' => 'cliente', 'id' => (int) $bem->cliente_id] : null),
                    // Próximo passo vendável DESTE bem, com a URL já preenchida (matrícula,
                    // cartório, município, UF). Vem do mesmo serviço que o dossiê de bens usa —
                    // prefill divergente entre as duas telas protocola no cartório errado, e
                    // emolumento não estorna.
                    'ofertas' => $this->ofertas->paraBem($bem, $documentoAlvo),
                ],
                'meta' => [],
            ];
        }

        return [$no, $this->aresta($idOrigem, $no['id'], $this->vinculoDoBem($bem), $bem->confianca, 'bem', [
            'desde' => $this->texto($bem->detalhes['data_entrada'] ?? null),
            'ate' => $this->texto($bem->detalhes['saida_detectada_em'] ?? null),
            'fonte' => $bem->fonte,
            // Participação societária traz a posição real no quadro da empresa
            // (ex.: Sócio-Administrador). O vínculo genérico continua no campo `vinculo`,
            // mas a aresta mostra a qualificação que a origem efetivamente devolveu.
            'rotulo_extra' => $bem->tipo === Bem::TIPO_EMPRESA
                ? $this->texto($bem->detalhes['qualificacao_descricao'] ?? null)
                : null,
        ])];
    }

    /**
     * Sócio do QSA. PJ vem com CNPJ inteiro; PF vem mascarado e nasce `incompleto`.
     *
     * @param  array<string,mixed>  $socio
     * @return array{0: array<string,mixed>|null, 1: array<string,mixed>}|array{0: null, 1: array{}}
     */
    private function doSocio(array $socio, string $idEmpresa, int $nivel): array
    {
        $no = $this->noSocioPublicado($socio, $nivel);
        if ($no === null) {
            return [null, []];
        }

        // No QSA publicado, "Administrador" e "Diretor" não são sócios.
        $qualificacao = $no['meta']['qualificacao'] ?? null;
        $papel = Bem::vinculoPorQualificacao($qualificacao) ?? Bem::VINCULO_SOCIO;

        return [$no, $this->aresta($no['id'], $idEmpresa, $papel, Bem::CONFIANCA_REGISTRO_OFICIAL, 'qsa', [
            'desde' => $this->texto($socio['data_entrada'] ?? null),
            'ate' => null,
            'fonte' => 'cadastro',
            'rotulo_extra' => $qualificacao,
        ])];
    }

    /** Identidade publicada no QSA local. */
    private function noSocioPublicado(array $socio, int $nivel = 1): ?array
    {
        $nome = $this->texto($socio['nome'] ?? null);
        $documento = Documento::normalizar((string) ($socio['cpf_cnpj'] ?? ''));
        $mascarado = str_contains((string) ($socio['cpf_cnpj'] ?? ''), '*');
        $qualificacao = $this->texto($socio['qualificacao'] ?? null);

        // Nos dados de sócios da RFB, uma PJ pode vir somente com o `cnpj_basico` (8 dígitos).
        // A matriz é sempre ordem 0001 e os DVs são calculáveis; o helper canônico já existe para
        // exatamente esse contrato. Sem isso, MERCADOLIBRE, INC. (`05528233`) caía no ramo de PF
        // incompleta e aparecia como "CPF 05528233" apesar de a origem declarar `tipo = PJ`.
        if (($socio['tipo'] ?? null) === 'PJ' && ! $mascarado && strlen($documento) === 8) {
            $documento = Cnpj::daRaiz($documento);
        }

        if ($nome === null && $documento === '') {
            return null;
        }

        // Sócio PJ: CNPJ inteiro, nó consultável como qualquer outro.
        if (! $mascarado && strlen($documento) === 14) {
            $no = [
                'id' => $this->idPessoa($documento),
                'estado' => self::NO_CONSULTAVEL,
                'nivel' => $nivel,
                'documento' => $documento,
                'mascara' => null,
                'tipo_pessoa' => 'PJ',
                'rotulo' => $nome ?: $this->documentoFormatado($documento),
                'sub' => $this->documentoFormatado($documento),
                'alvo' => null,
                'bem' => null,
                'meta' => array_filter(['qualificacao' => $qualificacao], fn ($v) => $v !== null),
            ];
        } else {
            // 🔴 Aqui mora a restrição do produto: a Receita publica `***550179**`. O nó existe (a
            // sociedade é fato), mas não é consultável e NUNCA vira cadastro — mesma regra do CNPJ
            // mascarado do clearance.
            $mascara = $this->texto($socio['cpf_cnpj'] ?? null);

            if ($nome === null) {
                return null;
            }

            $no = [
                'id' => $this->idMascarado((string) $mascara, $nome),
                'estado' => self::NO_INCOMPLETO,
                'nivel' => $nivel,
                'documento' => null,
                'mascara' => $mascara,
                'tipo_pessoa' => ($socio['tipo'] ?? null) === 'PJ' ? 'PJ' : 'PF',
                'rotulo' => $nome,
                'sub' => $mascara ? 'CPF '.$mascara : 'Documento não publicado',
                'alvo' => null,
                'bem' => null,
                'meta' => array_filter([
                    'qualificacao' => $qualificacao,
                    'estrangeiro' => ($socio['tipo'] ?? null) === 'estrangeiro' ? 'Sócio estrangeiro' : null,
                ], fn ($v) => $v !== null),
            ];
        }

        return $no;
    }

    /**
     * O texto que vai NA linha. Três decisões, todas por causa do que se lia na tela:
     *
     * 1. **Participação encerrada não mostra o cargo.** A qualificação descreve o posto que
     *    ACABOU; com ela na etiqueta, uma sociedade extinta aparecia escrita "Sócio-Administrador"
     *    igual a uma viva, e só o tracejado separava as duas. O cargo continua no drawer.
     * 2. **Apontamento não é "vínculo não informado".** A Pesquisa Prévia do ONR devolve
     *    apontamento — o documento aparece no indicador do cartório —, e dezenove linhas repetindo
     *    "Vínculo não informado" cobriam o quadro de um aviso que ninguém mais lia.
     * 3. Fora isso vale a qualificação publicada, que é mais específica que o vínculo genérico.
     */
    private function rotuloDaLinha(string $vinculo, string $vinculoRotulo, ?string $qualificacao, string $origem): string
    {
        if (in_array($vinculo, [Bem::VINCULO_EX_SOCIO, Bem::VINCULO_EX_ADMINISTRADOR, Bem::VINCULO_EX_PROPRIETARIO], true)) {
            return $vinculoRotulo;
        }

        if ($vinculo === Bem::VINCULO_INDETERMINADO && $origem === 'bem') {
            return 'Apontamento';
        }

        return $qualificacao ?: $vinculoRotulo;
    }

    /**
     * @param  array<string,mixed>  $extra
     * @return array<string,mixed>
     */
    private function aresta(string $de, string $para, ?string $vinculo, ?string $confianca, string $origem, array $extra = []): array
    {
        $vinculo = $vinculo ?: Bem::VINCULO_INDETERMINADO;
        $foraDoPatrimonio = self::RELACOES_FORA_DO_PATRIMONIO[$vinculo] ?? null;
        // Aresta de PROVENIÊNCIA ("foi consultado aqui") não é vínculo entre entidades e não
        // carrega confiança: pintá-la com a cor do INDICIO faria a linha vermelha da sociedade
        // não conferida se perder no meio de dezenas de linhas de consulta — e o drawer passaria a
        // carimbar "Indício" numa linha que não afirma nada sobre o alvo.
        $proveniencia = (bool) ($extra['proveniencia'] ?? false);
        $confianca = $proveniencia ? null : ($confianca ?: Bem::CONFIANCA_INDICIO);
        $qualificacao = $this->texto($extra['rotulo_extra'] ?? null);
        $vinculoRotulo = $foraDoPatrimonio['rotulo'] ?? Bem::rotuloVinculo($vinculo);

        return [
            'id' => 'e_'.$de.'__'.$para.'__'.$vinculo,
            'de' => $de,
            'para' => $para,
            'vinculo' => $vinculo,
            'vinculo_rotulo' => $vinculoRotulo,
            // O que a linha AFIRMA, em uma frase. O quadro é lido por quem vai decidir se penhora,
            // e "Sócio-Administrador" sozinho não diz se a fonte confirmou cota ou só cargo.
            'explicacao' => $foraDoPatrimonio['explicacao'] ?? Bem::explicacaoVinculo($vinculo),
            'qualificacao' => $qualificacao,
            'rotulo' => $this->rotuloDaLinha($vinculo, $vinculoRotulo, $qualificacao, $origem),
            'confianca' => $confianca,
            'confianca_rotulo' => $confianca !== null ? Bem::rotuloConfianca($confianca) : null,
            'confianca_explicacao' => $confianca !== null ? Bem::explicacaoConfianca($confianca) : null,
            'proveniencia' => $proveniencia,
            'cor' => $extra['cor'] ?? Bem::corConfianca($confianca),
            'origem' => $origem,
            'desde' => $this->data($extra['desde'] ?? null),
            'ate' => $this->data($extra['ate'] ?? null),
            'fonte' => $extra['fonte'] ?? null,
            'fonte_rotulo' => NomeFonte::de($extra['fonte'] ?? null),
            // Linha que liga o que TALVEZ seja um só. O canvas a desenha tracejada e apagada:
            // linha cheia entre dois nós leria como fato, e aqui a pergunta é justamente essa.
            'hipotese' => (bool) ($extra['hipotese'] ?? false),
        ];
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Leitura do banco — uma consulta por classe de dado, por nível
    // ─────────────────────────────────────────────────────────────────────────

    /**
     * Participantes e clientes do usuário com estes documentos.
     *
     * @param  list<string>  $docs
     * @return array<string, array{tipo: string, id: int, nome: string, empresa_propria: bool, uf: ?string, municipio: ?string, contatos_locais: array<string,mixed>}>
     */
    public function alvosPorDocumento(int $userId, array $docs): array
    {
        $mapa = [];

        // 🔴 Quem responde "este documento é gente minha?" é UMA peça só, e não é esta classe:
        // a mesma pergunta é feita no dossiê de bens e no detalhe da consulta, e três `where`
        // paralelos teriam três chances de discordar sobre a mesma pessoa. Aqui só se decora o
        // que o casador devolveu com o que é específico do canvas — o contato local.
        foreach ($this->alvosDoCadastro->porDocumento($userId, $docs) as $doc => $alvo) {
            $mapa[$doc] = [
                'tipo' => $alvo['tipo'],
                'id' => $alvo['id'],
                'nome' => $alvo['nome'],
                'empresa_propria' => $alvo['empresa_propria'],
                'uf' => $this->texto($alvo['modelo']->uf),
                'municipio' => $this->texto($alvo['modelo']->municipio),
                'contatos_locais' => $this->contatosLocais(
                    $alvo['modelo'],
                    $alvo['tipo'] === BemEncontrado::ALVO_CLIENTE,
                ),
            ];
        }

        return $mapa;
    }

    /**
     * Dados da ficha mantida pelo usuário. Contato local é fallback útil, mas não vira “registro
     * oficial”: quem desenha a aresta recebe também `_locais` e usa confiança DECLARADO. A IE local
     * aparece no card sem situação; somente um SINTEGRA já persistido pode fornecer status.
     */
    private function contatosLocais(Cliente|Participante $alvo, bool $possuiEmail): array
    {
        $ficha = $this->fichasPublicas->paraGrafo([
            'telefone_1' => $alvo->telefone,
            'email' => $possuiEmail ? $alvo->email : null,
            'endereco' => [
                'logradouro' => $alvo->endereco,
                'numero' => $alvo->numero,
                'complemento' => $alvo->complemento,
                'bairro' => $alvo->bairro,
                'municipio' => $alvo->municipio,
                'uf' => $alvo->uf,
                'cep' => $alvo->cep,
            ],
        ]);

        return array_filter([
            'telefone_1' => $ficha['telefone_1'] ?? null,
            'email' => $ficha['email'] ?? null,
            'endereco' => $ficha['endereco'] ?? null,
            'inscricao_estadual' => $this->texto($alvo->inscricao_estadual ?? null),
        ], fn ($valor) => $valor !== null && $valor !== '');
    }

    /**
     * @param  list<string>  $docs
     * @return array<string, \Illuminate\Support\Collection<int, BemEncontrado>>
     */
    /**
     * Veículos consultados para OUTRO alvo em que a base aponta um destes documentos como
     * proprietário ou possuidor. Sem isto a placa só aparecia no canvas de quem pagou a busca,
     * nunca no do dono — o mesmo buraco que o telefone "como titular" fechou no pacote D.
     *
     * Medido em 2026-10-08: 19 veículos no banco todo; seq scan, sem índice.
     *
     * @param  list<string>  $docs
     * @return array<string, list<BemEncontrado>>
     */
    private function veiculosComoDonoPorDocumento(int $userId, array $docs): array
    {
        if ($docs === []) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($docs), '?'));
        $sqlDoc = fn (string $campo) => "regexp_replace(coalesce(detalhes->>'{$campo}', ''), '[^0-9]', '', 'g') in ({$placeholders})";

        $bens = BemEncontrado::doUsuario($userId)
            ->where('tipo', Bem::TIPO_VEICULO)
            ->whereNotIn('alvo_documento', $docs)
            ->where(fn ($q) => $q->whereRaw($sqlDoc('proprietario_documento'), $docs)
                ->orWhereRaw($sqlDoc('possuidor_documento'), $docs))
            ->orderByDesc('consultado_em')
            ->get();

        $mapa = [];
        foreach ($bens as $bem) {
            $detalhes = (array) ($bem->detalhes ?? []);
            $donos = array_unique(array_filter([
                $this->digitos((string) ($detalhes['proprietario_documento'] ?? '')),
                $this->digitos((string) ($detalhes['possuidor_documento'] ?? '')),
            ]));

            foreach ($donos as $doc) {
                if (in_array($doc, $docs, true)) {
                    $mapa[$doc][] = $bem;
                }
            }
        }

        return $mapa;
    }

    private function bensPorDocumento(int $userId, array $docs): array
    {
        if ($docs === []) {
            return [];
        }

        return BemEncontrado::doUsuario($userId)
            ->whereIn('alvo_documento', $docs)
            ->orderByDesc('consultado_em')
            ->get()
            ->groupBy('alvo_documento')
            ->all();
    }

    /**
     * Última ficha cadastral e último SINTEGRA de cada documento: razão social, situação, endereço,
     * QSA, inscrição estadual e situação da IE. As duas fontes podem estar em lotes diferentes.
     *
     * ⚠️ **A `CadastroFonte` não grava um bloco `cadastro`.** Diferente das outras fontes, que
     * aninham o resultado sob a própria chave (`participacao_societaria`, `spu_dados_imoveis`…),
     * ela declara em `fornece()` uma LISTA de atributos e o fechamento do lote os espalha na RAIZ
     * de `resultado_dados` — `qsa`, `razao_social`, `situacao_cadastral`, `endereco` são chaves de
     * primeiro nível. Procurar por `resultado_dados->'cadastro'` devolve zero linhas em toda a base
     * (medido: 0 de 21 fichas), e o canvas abriria sem nenhum sócio, calado.
     *
     * @param  list<string>  $docs
     * @return array<string, array{ficha: array<string,mixed>, qsa: list<array<string,mixed>>|null}>
     */
    /**
     * Óbito JÁ consultado desta conta, lido de `consulta_resultados` — leitura local, custo zero.
     *
     * Óbito não sai do dump da RFB nem do QSA: nenhuma das duas bases publica se o sócio morreu.
     * Respondem TRÊS fontes do catálogo, e o canvas lê as três porque o painel do nó vende as
     * três: `obito` (Direct Data, fixa no painel — devolve a DATA), `obito_parentescos` (a irmã
     * cara, que responde a mesma pergunta somada aos parentes) e `cadastro_pf` (Receita, que
     * grava `falecido` e só o ANO). Aqui o canvas só reaproveita o que a conta pagou uma vez —
     * não dispara consulta.
     *
     * Vale para o quadro inteiro porque muda o ALVO: participação de pessoa morta é espólio, e
     * penhora vai contra o inventário/herdeiros, não contra ela.
     *
     * @param  list<string>  $docs
     * @return array<string, array{falecido: bool, ano: ?int, data: ?string, origem: string}>
     */
    private function obitosPorDocumento(int $userId, array $docs): array
    {
        $cpfs = array_values(array_filter($docs, fn (string $doc) => strlen($doc) === 11));

        if ($cpfs === []) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($cpfs), '?'));
        // `jsonb_exists_any`, e não o operador `?|`: dentro de `whereRaw` o `?` do operador seria
        // consumido como placeholder de binding e a query quebraria com os CPFs abaixo.
        $blocos = "array['".implode("','", array_keys(self::BLOCOS_OBITO))."']";

        $linhas = DB::table('consulta_resultados as cr')
            ->leftJoin('participantes as p', 'p.id', '=', 'cr.participante_id')
            ->leftJoin('clientes as c', 'c.id', '=', 'cr.cliente_id')
            ->selectRaw(self::SQL_DOC_RESULTADO.' as documento')
            ->addSelect('cr.resultado_dados')
            ->where(fn ($q) => $q->where('p.user_id', $userId)->orWhere('c.user_id', $userId))
            ->whereRaw("jsonb_exists_any(cr.resultado_dados, {$blocos})")
            ->whereRaw(self::SQL_DOC_RESULTADO." in ({$placeholders})", $cpfs)
            ->orderByDesc('cr.consultado_em')
            ->orderByDesc('cr.id')
            ->get();

        $mapa = [];

        foreach ($linhas as $linha) {
            $doc = (string) $linha->documento;

            // A consulta mais recente vence: o `orderByDesc` acima já entrega nessa ordem, e a
            // primeira leitura de cada CPF é a que fica.
            if (isset($mapa[$doc])) {
                continue;
            }

            $dados = is_string($linha->resultado_dados)
                ? (json_decode($linha->resultado_dados, true) ?: [])
                : (array) $linha->resultado_dados;

            if (($sinal = $this->sinalDeObito($dados)) !== null) {
                $mapa[$doc] = $sinal;
            }
        }

        return $mapa;
    }

    /**
     * O óbito dentro de UM resultado, na ordem de qualidade da resposta.
     *
     * `obito` vem primeiro porque entrega a DATA (art. 1.784 CC: é ela que fixa a abertura da
     * sucessão e o termo dos prazos); `cadastro_pf` fica por último porque só tem o ano. Lote que
     * comprou mais de uma some numa leitura só, sem virar dois carimbos concorrentes no mesmo nó.
     *
     * 🔴 **Ausência de resposta não é "estava vivo".** Consulta indisponível, alvo não encontrado
     * ou veredito indeterminado devolvem o campo NULO, e o bloco é ignorado — quem cai aqui é
     * lido do resultado anterior, não carimbado como vivo pela fonte que não respondeu.
     *
     * @param  array<string,mixed>  $dados
     * @return array{falecido: bool, ano: ?int, data: ?string, origem: string}|null
     */
    private function sinalDeObito(array $dados): ?array
    {
        foreach (self::BLOCOS_OBITO as $chave => $origem) {
            $bloco = (array) ($dados[$chave] ?? []);
            // `cadastro_pf` responde em `falecido`; as duas fontes de óbito, em `consta_obito`.
            $bruto = $bloco['falecido'] ?? $bloco['consta_obito'] ?? null;

            if ($bruto === null) {
                continue;
            }

            $falecido = filter_var($bruto, FILTER_VALIDATE_BOOL);
            $data = $falecido ? $this->texto($bloco['data_obito'] ?? null) : null;
            $ano = (int) ($bloco['ano_obito'] ?? 0);

            // A data completa também dá o ano quando a fonte não manda os dois campos.
            if ($ano <= 0 && $data !== null && preg_match('/(\d{4})/', $data, $m) === 1) {
                $ano = (int) $m[1];
            }

            return [
                'falecido' => $falecido,
                'ano' => $ano > 0 ? $ano : null,
                'data' => $data,
                'origem' => $origem,
            ];
        }

        return null;
    }

    /**
     * As consultas já pagas de cada documento do quadro, uma linha por FONTE.
     *
     * 🔴 **Releitura, não consulta.** Sai de `consulta_resultados`, que a conta já pagou: o canvas
     * não dispara fonte, não cota emolumento e não cobra nada por desenhar isto.
     *
     * Dedupe por fonte, a mais recente vence. Reconsultar a mesma certidão três vezes é a mesma
     * pergunta feita de novo, não três pontos diferentes da rede — o contador vira `repeticoes` e
     * a trilha cronológica completa (com retry) continua no drawer e na tela do lote.
     *
     * Bloco `INDISPONIVEL` fica de fora: a fonte não rodou e não foi cobrada naquele alvo, então
     * desenhá-la afirmaria uma consulta que não existiu.
     *
     * @param  list<string>  $docs
     * @return array<string, list<array<string,mixed>>>
     */
    /**
     * Desenha um card de consulta pendurado em `$paiId`. Devolve `false` quando o teto de nós
     * estourou — quem chamou para de tentar em vez de furar o orçamento do quadro.
     *
     * @param  array<string, array<string,mixed>>  $nos
     * @param  array<string, array<string,mixed>>  $arestas
     * @param  array<string,mixed>  $item
     */
    private function pendurarConsulta(
        array &$nos,
        array &$arestas,
        bool &$truncado,
        string $paiId,
        array $item,
        int $nivel,
    ): bool {
        if (! isset($nos[$item['id']]) && count($nos) >= self::MAX_NOS) {
            $truncado = true;

            return false;
        }

        // Só os nós que ESTE quadro desenhou: a consulta pode ter trazido bem que o usuário
        // removeu do quadro, e acender um id que não existe não acende nada.
        $produziu = array_values(array_filter(
            (array) ($item['produziu'] ?? []),
            fn (string $id) => isset($nos[$id]),
        ));

        $nos[$item['id']] = [
            'id' => $item['id'],
            'estado' => self::NO_CONSULTA,
            'nivel' => $nivel,
            'documento' => null,
            'mascara' => null,
            'tipo_pessoa' => null,
            'rotulo' => $item['titulo'],
            'sub' => $item['aguardando'] && $item['previsao'] !== null
                ? 'Previsão '.$item['previsao']
                : $item['consultado_em'],
            'alvo' => null,
            'bem' => null,
            'meta' => [],
            'consulta' => [
                'hub' => false,
                'chave' => $item['chave'],
                'alvo_id' => $item['alvo_id'] ?? null,
                'situacao' => $item['situacao'],
                'situacao_cor' => $item['situacao_cor'],
                'lote_id' => $item['lote_id'],
                'consultado_em' => $item['consultado_em'],
                'repeticoes' => $item['repeticoes'],
                // 🔴 O veredito virou entre a execução anterior e esta. É o achado do caso: quinze
                // "Nada consta" e um "Consta" leem idênticos sem esta marca.
                'mudou_veredito' => $item['mudou_veredito'],
                'situacao_anterior' => $item['situacao_anterior'],
                // ⚠️ `velha` é PISO DE ATENÇÃO, não vencimento: ver `pisoIdadeConsulta()`.
                'dias' => $item['dias'],
                'idade' => $item['idade'],
                'velha' => $item['velha'],
                // Cada execução desta MESMA fonte, da mais nova para a mais velha. Fica na ficha:
                // repetir a fonte não pode repetir o card.
                'execucoes' => $item['execucoes'],
                'aguardando' => $item['aguardando'],
                'previsao' => $item['previsao'],
                'protocolo' => $item['protocolo'],
                'expediente' => $item['expediente'],
                'progresso' => $item['progresso'],
                'produziu' => $produziu,
                // 🔴 O que a fonte RESPONDEU. É o que separa um card que diz "Consta" de um card
                // que diz o que consta — e é o que dispensa abrir `/app/consulta/lote/{id}` em
                // outra aba para conferir cada consulta, uma por uma.
                'resumo' => $item['resumo'] ?? null,
            ],
        ];

        $aresta = $this->aresta(
            $paiId,
            (string) $item['id'],
            'consulta_realizada',
            null,
            'consulta_resultados',
            ['proveniencia' => true, 'cor' => '#a5b4fc'],
        );
        $aresta['rotulo'] = null;
        $arestas[$aresta['id']] ??= $aresta;

        return true;
    }

    /**
     * Índice dos imóveis JÁ desenhados, por matrícula só de dígitos.
     *
     * @param  array<string, array<string,mixed>>  $nos
     * @return array<string, list<array<string,mixed>>>
     */
    private function imoveisDoQuadro(array $nos): array
    {
        $imoveis = [];

        foreach ($nos as $no) {
            if (($no['estado'] ?? '') !== self::NO_BEM) {
                continue;
            }

            $bem = (array) ($no['bem'] ?? []);

            if (! str_starts_with((string) ($bem['tipo'] ?? ''), 'imovel_')) {
                continue;
            }

            $detalhes = (array) ($bem['detalhes'] ?? []);
            $matricula = $this->digitos((string) ($detalhes['matricula'] ?? $bem['identificador'] ?? ''));

            if ($matricula === '') {
                continue;
            }

            $imoveis[$matricula][] = [
                'id' => (string) $no['id'],
                'cartorio' => $this->digitos((string) ($detalhes['cartorio'] ?? '')),
                'uf' => strtoupper((string) ($bem['uf'] ?? '')),
            ];
        }

        return $imoveis;
    }

    /**
     * O imóvel do quadro que ESTA consulta endereça, ou `null`.
     *
     * ⚠️ **Matrícula sozinha não basta.** O número se repete entre serventias — "matrícula 12.345"
     * existe em quase todo cartório do país. Pendurar o inteiro teor no imóvel errado colaria um
     * documento de São Paulo num terreno de Minas dentro do quadro que embasa uma penhora. Por
     * isso, quando o bem publica cartório ou UF, a consulta só ancora se eles baterem; quando não
     * publica nenhum dos dois, a consulta fica com a pessoa, que é o vínculo que temos certeza.
     *
     * @param  array<string, list<array<string,mixed>>>  $imoveis
     * @param  array<string,mixed>  $contexto
     */
    private function imovelDaConsulta(array $imoveis, array $contexto): ?string
    {
        $matricula = $this->digitos((string) ($contexto['matricula'] ?? ''));

        if ($matricula === '' || ! isset($imoveis[$matricula])) {
            return null;
        }

        $cartorio = $this->digitos((string) ($contexto['cartorio'] ?? ''));
        $uf = strtoupper((string) ($contexto['uf'] ?? ''));

        foreach ($imoveis[$matricula] as $candidato) {
            if ($candidato['cartorio'] !== '' && $cartorio !== '') {
                if ($candidato['cartorio'] === $cartorio) {
                    return $candidato['id'];
                }

                continue;
            }

            if ($candidato['uf'] !== '' && $uf !== '' && $candidato['uf'] === $uf) {
                return $candidato['id'];
            }
        }

        return null;
    }

    private function consultasPorDocumento(int $userId, array $docs): array
    {
        if ($docs === []) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($docs), '?'));

        // Passe 1 — QUEM é de quem. Só ids e datas: o jsonb pesado fica para o passe 2, que já
        // sabe quais linhas interessam.
        $linhas = DB::table('consulta_resultados as cr')
            ->leftJoin('participantes as p', 'p.id', '=', 'cr.participante_id')
            ->leftJoin('clientes as c', 'c.id', '=', 'cr.cliente_id')
            ->selectRaw(self::SQL_DOC_RESULTADO.' as documento')
            ->addSelect('cr.id', 'cr.consulta_lote_id', 'cr.consultado_em')
            ->where(fn ($q) => $q->where('p.user_id', $userId)->orWhere('c.user_id', $userId))
            ->whereRaw(self::SQL_DOC_RESULTADO." in ({$placeholders})", $docs)
            ->orderByDesc('cr.consultado_em')
            ->orderByDesc('cr.id')
            ->limit(self::MAX_RESULTADOS_LIDOS)
            ->get();

        if ($linhas->isEmpty()) {
            return [];
        }

        $documentoPorResultado = $linhas->pluck('documento', 'id')->all();
        $resultados = ConsultaResultado::whereIn('id', array_keys($documentoPorResultado))
            ->get()
            ->keyBy('id');

        $produzidos = $this->bensPorLoteEFonte(
            $userId,
            $linhas->pluck('consulta_lote_id')->filter()->unique()->values()->all(),
        );

        $mapa = [];

        foreach ($linhas as $linha) {
            $resultado = $resultados->get($linha->id);

            if (! $resultado instanceof ConsultaResultado) {
                continue;
            }

            $doc = (string) $linha->documento;
            $quando = $this->data(substr((string) $linha->consultado_em, 0, 10));
            // A data sozinha não diz se está velha: "12/01/2026" é lido sem esforço nenhum como
            // recente. A IDADE é calculada aqui, no servidor — `consultado_em` chega ao cliente
            // como texto pt-BR, e o navegador não tem como contar dias em cima disso.
            $dias = $this->diasDesde((string) $linha->consultado_em);
            $dadosResultado = is_array($resultado->resultado_dados) ? $resultado->resultado_dados : [];
            $contexto = (array) ($dadosResultado['_alvo_contexto'] ?? []);

            // `$esperadas` vazio de propósito: sem ele o presenter inventaria card de fonte NUNCA
            // consultada, e o quadro desenharia consulta que não aconteceu.
            foreach ($this->detalheConsultas->blocos($resultado) as $bloco) {
                $chave = $this->texto($bloco['chave'] ?? null);

                if ($chave === null) {
                    continue;
                }

                $mapa[$doc] ??= [];

                $badge = is_array($bloco['badge'] ?? null) ? $bloco['badge'] : [];
                $acompanhamento = is_array($bloco['acompanhamento'] ?? null) ? $bloco['acompanhamento'] : [];
                // O bloco do presenter não publica `status_consulta` — ele vira rótulo de badge, e
                // "Em emissão", "Autorizar" e "Não concluiu" compartilham o mesmo âmbar. A espera
                // real é lida do dado bruto, e o painel de acompanhamento (quando a fonte o tem)
                // confirma. Sem os dois, um pedido pago em fila viraria card cinza de "terminou".
                $bruto = (array) ($dadosResultado[$chave] ?? []);
                $emEmissao = strtoupper((string) ($this->texto($bruto['status_consulta'] ?? null) ?? '')) === 'EM_EMISSAO';
                // 🔴 Documento assíncrono: o lote fecha com SUCESSO e o PDF só existe horas
                // depois. Sem este estado no card, o nó volta a parecer "nada aconteceu" logo
                // após o pagamento — e espera cega é o que faz o cliente pedir de novo e pagar
                // um segundo emolumento não estornável.
                $aguardando = $acompanhamento !== [] || $emEmissao;
                // Nem todo bloco publica badge — só o card completo de `/app/consultas` a monta.
                // Sem ela, "Em emissão" (e o âmbar que a fita usa para o mesmo estado) é a
                // única legenda honesta: dizer "Consultado" sobre um pedido em fila é dizer
                // que acabou.
                $situacao = $this->texto($badge['label'] ?? null)
                    ?? ($emEmissao ? 'Em emissão' : 'Consultado');

                // A execução — a unidade que MUDA de uma consulta da mesma fonte para a seguinte.
                // `aguardando` viaja nela (e não só no card) porque é ele que separa
                // "Em emissão" virando "Consta" (a mesma consulta terminando) de um veredito
                // que realmente virou. Ver `marcarMudancaDeVeredito()`.
                $execucao = [
                    'consultado_em' => $quando,
                    'lote_id' => (int) $linha->consulta_lote_id,
                    'situacao' => $situacao,
                    // O `resultado_id` é o que endereça o comprovante DAQUELA execução —
                    // o `lote_id` sozinho abre a página e deixa o usuário procurar.
                    'resultado_id' => (int) $linha->id,
                    'comprovante' => $this->temComprovante($bruto),
                    'aguardando' => $aguardando,
                    'dias' => $dias,
                    'idade' => $dias === null ? null : $this->idadeRotulo($dias),
                    'velha' => $dias !== null && $dias >= $this->pisoIdadeConsulta(),
                ];

                // O `orderByDesc` acima entrega da mais nova para a mais velha: a primeira leitura
                // de cada fonte é a que fica, e as seguintes só somam ao contador.
                if (isset($mapa[$doc][$chave])) {
                    $mapa[$doc][$chave]['repeticoes']++;

                    // 🔴 A execução repetida NÃO vira card no quadro — vira linha na ficha.
                    // Quinze consultas da mesma fonte são quinze linhas de histórico, não quinze
                    // cards: o card é a FONTE, e o que muda entre as execuções (data, veredito,
                    // lote) só interessa a quem abre a ficha. Antes disto o contador dizia "15" e
                    // não havia como chegar a nenhuma das 14 anteriores.
                    if (count($mapa[$doc][$chave]['execucoes']) < self::MAX_EXECUCOES_POR_FONTE) {
                        $mapa[$doc][$chave]['execucoes'][] = $execucao;
                    }

                    continue;
                }

                $cor = (string) ($badge['hex'] ?? '');

                $mapa[$doc][$chave] = [
                    'id' => $this->idConsulta((int) $linha->id, $chave),
                    'chave' => $chave,
                    'titulo' => $this->texto($bloco['titulo'] ?? null)
                        ?? NomeFonte::de($chave)
                        ?? $chave,
                    'situacao' => $situacao,
                    'situacao_cor' => preg_match('/^#[0-9a-f]{6}$/i', $cor) === 1
                        ? $cor
                        : ($emEmissao ? '#b45309' : '#1e4679'),
                    'lote_id' => (int) $linha->consulta_lote_id,
                    'consultado_em' => $quando,
                    'repeticoes' => 1,
                    // A mais nova abre a lista; as anteriores entram pelo ramo de cima.
                    'execucoes' => [$execucao],
                    'aguardando' => $aguardando,
                    // A idade do CARD é a da execução mais nova: é ela que o card mostra.
                    'dias' => $execucao['dias'],
                    'idade' => $execucao['idade'],
                    'velha' => $execucao['velha'],
                    'previsao' => $this->texto($acompanhamento['previsao_label'] ?? null),
                    'protocolo' => $this->texto($acompanhamento['protocolo'] ?? null),
                    'expediente' => $this->texto($acompanhamento['expediente_label'] ?? null),
                    'progresso' => isset($acompanhamento['progresso'])
                        ? max(0, min(100, (int) $acompanhamento['progresso']))
                        : null,
                    // Endereçamento do BEM, quando a consulta foi feita sobre um imóvel. É o que
                    // permite pendurar a matrícula no nó do imóvel, e não na pessoa que a pediu.
                    'imovel' => array_filter([
                        'matricula' => $this->texto($contexto['imovel_matricula'] ?? null),
                        'cartorio' => $this->texto($contexto['imovel_cartorio'] ?? null),
                        'uf' => $this->texto($contexto['imovel_uf'] ?? null),
                        'municipio' => $this->texto($contexto['imovel_municipio'] ?? null),
                    ], fn ($v) => $v !== null),
                    // O que ESTA consulta trouxe para o quadro. Sai de `bens_encontrados`, que
                    // guarda o lote e a fonte de cada bem projetado.
                    'produziu' => $produzidos[((int) $linha->consulta_lote_id).'|'.$chave] ?? [],
                    // 🔴 O que a fonte RESPONDEU, no próprio card. O quadro dizia só "Consta" /
                    // "Nada consta" e a data: para saber QUANTOS protestos, QUAIS veículos ou até
                    // quando vale a certidão, era preciso abrir `/app/consulta/lote/{id}` em outra
                    // aba — uma vez por card, toda vez. O resumo é releitura do MESMO bloco do
                    // presenter que já monta a situação acima: nenhuma query nova, nenhuma origem
                    // chamada, nenhuma cobrança.
                    'resumo' => $this->resumoDoBloco($bloco),
                ];
            }
        }

        // 🔴 A comparação é FEITA NO FIM, nunca dentro do loop: `execucoes` cresce linha a linha,
        // e no meio do laço a "execução anterior" ainda não foi lida.
        return array_map(
            fn (array $porChave) => array_values(array_map(
                fn (array $fonte) => $this->marcarMudancaDeVeredito($fonte),
                $porChave,
            )),
            $mapa,
        );
    }

    /**
     * O que a fonte respondeu, encolhido para caber no card — a prévia que dispensa abrir o lote.
     *
     * 🔴 **Releitura, nunca reinterpretação.** Tudo sai do bloco que o `ResultadoDetalhePresenter`
     * já montou para `/app/consultas`: a frase da origem (`mensagem`), os pares rotulados
     * (`itens`) e as relações (`listas`). O canvas não pode ter um segundo vocabulário para o
     * mesmo resultado — "Consta" aqui e "Positiva" lá foi o defeito que a fita de `certidoes()`
     * existe para não repetir.
     *
     * `linha` é o que o CARD mostra, em uma frase. A `mensagem` vem primeiro porque é a frase da
     * própria origem ("Constam 4 título(s) protestado(s)", "17 matrículas em 59 cartórios"); as
     * fontes cadastrais não têm nenhuma (`cadastro_pf`, `investigativa_cpf`), e aí os dois
     * primeiros itens que NÃO são identidade fazem o papel dela (`itemDeIdentidade()`) — "Nome" e
     * "Situação da busca" só repetiam o rótulo do nó. Sem esse fallback o card mais rico do quadro
     * seria justamente o que fica mudo.
     *
     * @param  array<string, mixed>  $bloco
     * @return array{linha: string|null, mensagem: string|null, itens: list<array{label: string, valor: string}>, listas: list<array{titulo: string, total: int, linhas: list<string>}>}
     */
    private function resumoDoBloco(array $bloco): array
    {
        $mensagem = $this->texto($bloco['mensagem'] ?? null);

        $itens = [];

        foreach ((array) ($bloco['itens'] ?? []) as $item) {
            if (count($itens) >= self::MAX_ITENS_RESUMO) {
                break;
            }

            $label = $this->texto(is_array($item) ? ($item['label'] ?? null) : null);
            $valor = $this->texto(is_array($item) ? ($item['valor'] ?? null) : null);

            // Item sem valor é o placeholder que o presenter usa para manter a ordem da ficha
            // completa. No card ele viraria "Validade: —" ocupando a linha que o achado precisa.
            if ($label === null || $valor === null) {
                continue;
            }

            $itens[] = ['label' => $label, 'valor' => $this->encurtar($valor)];
        }

        $listas = [];

        foreach ((array) ($bloco['listas'] ?? []) as $lista) {
            if (count($listas) >= self::MAX_LISTAS_RESUMO) {
                break;
            }

            if (! is_array($lista)) {
                continue;
            }

            $titulo = $this->texto($lista['titulo'] ?? null);
            $linhas = array_values(array_filter(
                array_map(fn ($linha) => $this->texto($linha), (array) ($lista['linhas'] ?? [])),
                fn (?string $linha) => $linha !== null,
            ));

            if ($titulo === null || $linhas === []) {
                continue;
            }

            $listas[] = [
                'titulo' => $titulo,
                // O total é o da lista INTEIRA, não o das linhas que couberam: "3 de 17" é
                // informação; "3" sozinho seria uma afirmação errada sobre o tamanho do achado.
                'total' => count($linhas),
                'linhas' => array_map(
                    fn (string $linha) => $this->encurtar($linha),
                    array_slice($linhas, 0, self::MAX_LINHAS_POR_LISTA),
                ),
            ];
        }

        $linha = $mensagem;

        if ($linha === null && $itens !== []) {
            // Sem frase da origem (fontes cadastrais): os dois primeiros itens que NÃO são
            // identidade. "Situação da busca: Positiva" e o nome — que já é o rótulo do nó —
            // enchiam a linha sem dizer nada. Sobrando só identidade, usa o que tem.
            $uteis = array_values(array_filter(
                $itens,
                fn (array $item) => ! $this->itemDeIdentidade($item['label']),
            ));

            if ($uteis === []) {
                $uteis = $itens;
            }

            $linha = implode(' · ', array_map(
                fn (array $item) => $item['label'].': '.$item['valor'],
                array_slice($uteis, 0, 2),
            ));
        }

        return [
            'linha' => $linha === null ? null : $this->encurtar($linha),
            'mensagem' => $mensagem,
            'itens' => $itens,
            'listas' => $listas,
        ];
    }

    /**
     * Rótulo de item que só REPETE quem o nó já é — nome, documento, nascimento, o "achamos".
     * Some da linha do card; continua inteiro na ficha do drawer.
     */
    private function itemDeIdentidade(string $rotulo): bool
    {
        return preg_match(
            '/^(nome( civil| social)?|cpf|cnpj|documento|nascimento|data de nascimento|'
            .'situação da busca|consulta( realizada( em)?)?|código de controle|inscrição no cpf|'
            .'data das informações)$/iu',
            trim($rotulo),
        ) === 1;
    }

    /**
     * Corta a linha longa no limite do card, com reticências.
     *
     * `mb_strimwidth` e não `substr`: a linha vem com acento e com `·`, e cortar por BYTE parte o
     * caractere no meio e devolve lixo ao JSON.
     */
    private function encurtar(string $texto): string
    {
        return mb_strimwidth($texto, 0, self::MAX_CHARS_LINHA_RESUMO, '…');
    }

    /**
     * Dias inteiros entre a data da consulta e hoje. `null` quando a data não é legível.
     */
    private function diasDesde(?string $timestamp): ?int
    {
        $data = substr(trim((string) $timestamp), 0, 10);

        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $data) !== 1) {
            return null;
        }

        try {
            $quando = Carbon::createFromFormat('Y-m-d', $data)->startOfDay();
        } catch (\Throwable) {
            return null;
        }

        return max(0, (int) $quando->diffInDays(Carbon::now()->startOfDay()));
    }

    /**
     * ⚠️ PISO DE ATENÇÃO, não validade legal.
     *
     * O sistema NÃO tem regra de validade por fonte (está no backlog): certidão federal, matrícula
     * e antecedente têm prazos próprios e diferentes, e nenhum deles é este número. Um piso único e
     * configurável (`consultas.idade_alerta_dias`) só diz "confira se ainda serve" — dizer "venceu"
     * seria afirmar validade de documento que ninguém mediu.
     */
    private function pisoIdadeConsulta(): int
    {
        return max(1, (int) config('consultas.idade_alerta_dias', 180));
    }

    /**
     * "hoje", "há 12 dias", "há 7 meses" — a leitura que a data em pt-BR não entrega.
     */
    private function idadeRotulo(int $dias): string
    {
        if ($dias <= 0) {
            return 'hoje';
        }

        if ($dias === 1) {
            return 'ontem';
        }

        if ($dias < 30) {
            return "há {$dias} dias";
        }

        if ($dias < 365) {
            $meses = max(1, (int) round($dias / 30));

            return $meses === 1 ? 'há 1 mês' : "há {$meses} meses";
        }

        $anos = max(1, (int) floor($dias / 365));

        return $anos === 1 ? 'há 1 ano' : "há {$anos} anos";
    }

    /**
     * O mesmo rateio, para UM documento — o dossiê do nó também precisa dizer quanto já custou.
     *
     * Reaproveita `gastoPorDocumento()` de propósito: a conta do hub de consultas e a da ficha do
     * nó não podem divergir sobre o mesmo alvo, e uma segunda implementação seria exatamente onde
     * a divergência nasceria.
     *
     * @return array{reais: float, rotulo: string, lotes: int, rateado: bool}|null
     */
    /**
     * TODA consulta que sustenta o dossiê deste documento — uma linha por execução.
     *
     * 🔴 **Sem teto, de propósito.** `DossieDoNo::consultas()` corta nas 8 últimas porque desenha
     * um drawer; folha de proveniência com corte não é proveniência, é amostra.
     *
     * ⚠️ O custo continua sendo **rateio do lote**, pelo motivo escrito em `gastoPorDocumento()`:
     * não existe custo por fonte no banco. `rateado` é o que autoriza a folha a escrever "aprox.".
     *
     * @return list<array<string,mixed>>
     */
    public function provenienciaDoDocumento(int $userId, string $documento): array
    {
        $documento = Documento::normalizar($documento) ?? '';

        if ($documento === '') {
            return [];
        }

        $linhas = DB::table('consulta_resultados as cr')
            ->leftJoin('participantes as p', 'p.id', '=', 'cr.participante_id')
            ->leftJoin('clientes as c', 'c.id', '=', 'cr.cliente_id')
            ->leftJoin('consulta_lotes as l', 'l.id', '=', 'cr.consulta_lote_id')
            ->where(fn ($q) => $q->where('p.user_id', $userId)->orWhere('c.user_id', $userId))
            ->whereRaw(self::SQL_DOC_RESULTADO.' = ?', [$documento])
            ->orderByDesc('cr.consultado_em')
            ->get([
                'cr.id', 'cr.status', 'cr.consultado_em', 'cr.error_message',
                'cr.consulta_lote_id', 'cr.resultado_dados', 'l.fontes_selecionadas',
                'l.creditos_cobrados', 'l.total_participantes',
            ]);

        return $linhas->map(function ($linha) {
            $fontes = json_decode((string) ($linha->fontes_selecionadas ?? '[]'), true);
            $fontes = is_array($fontes) ? array_values(array_filter($fontes, 'is_string')) : [];
            $participantes = max(1, (int) ($linha->total_participantes ?? 1));

            return [
                'protocolo' => 'L'.$linha->consulta_lote_id.'-R'.$linha->id,
                'lote' => (int) $linha->consulta_lote_id,
                'consultado_em' => $linha->consultado_em,
                'status' => (string) $linha->status,
                'erro' => $linha->error_message,
                'fontes' => array_map(fn (string $chave) => NomeFonte::de($chave) ?? $chave, $fontes),
                'custo' => round(((float) ($linha->creditos_cobrados ?? 0)) / $participantes, 2),
                'rateado' => $participantes > 1,
                // O comprovante ARQUIVADO de cada fonte deste pedido — é o que vira anexo do
                // Caderno C. Sem ele, a folha de proveniência afirma que a consulta aconteceu e
                // não tem como mostrar.
                'comprovantes' => $this->comprovantesDoResultado($linha->resultado_dados),
            ];
        })->all();
    }

    /**
     * A folha de proveniência da CONTA, numa janela de datas.
     *
     * Mesma peça de `provenienciaDoDocumento()`, outro recorte: ali a pergunta é "o que sustenta
     * esta ficha", aqui é "o que esta conta executou no período" — a prestação de contas que o
     * escritório mostra ao cliente. Por isso cada linha carrega também o ALVO: sem ele, uma lista
     * de trinta execuções não diz sobre quem cada uma foi.
     *
     * @return list<array<string,mixed>>
     */
    public function provenienciaDaConta(int $userId, \DateTimeInterface $de, \DateTimeInterface $ate): array
    {
        $linhas = DB::table('consulta_resultados as cr')
            ->leftJoin('participantes as p', 'p.id', '=', 'cr.participante_id')
            ->leftJoin('clientes as c', 'c.id', '=', 'cr.cliente_id')
            ->leftJoin('consulta_lotes as l', 'l.id', '=', 'cr.consulta_lote_id')
            ->where(fn ($q) => $q->where('p.user_id', $userId)->orWhere('c.user_id', $userId))
            ->whereBetween('cr.consultado_em', [$de, $ate])
            ->orderByDesc('cr.consultado_em')
            ->selectRaw(self::SQL_DOC_RESULTADO.' as alvo_documento')
            ->addSelect([
                'cr.id', 'cr.status', 'cr.consultado_em', 'cr.error_message', 'cr.consulta_lote_id',
                'l.fontes_selecionadas', 'l.creditos_cobrados', 'l.total_participantes',
                DB::raw("coalesce(nullif(p.razao_social, ''), c.razao_social, c.nome) as alvo_nome"),
            ])
            ->get();

        return $linhas->map(function ($linha) {
            $fontes = json_decode((string) ($linha->fontes_selecionadas ?? '[]'), true);
            $fontes = is_array($fontes) ? array_values(array_filter($fontes, 'is_string')) : [];
            $participantes = max(1, (int) ($linha->total_participantes ?? 1));

            return [
                'protocolo' => 'L'.$linha->consulta_lote_id.'-R'.$linha->id,
                'consultado_em' => $linha->consultado_em,
                'alvo' => trim((string) ($linha->alvo_nome ?? '').' '.$this->documentoFormatado((string) $linha->alvo_documento)),
                'status' => (string) $linha->status,
                'erro' => $linha->error_message,
                'fontes' => array_map(fn (string $chave) => NomeFonte::de($chave) ?? $chave, $fontes),
                'custo' => round(((float) ($linha->creditos_cobrados ?? 0)) / $participantes, 2),
                'rateado' => $participantes > 1,
            ];
        })->all();
    }

    /**
     * Os comprovantes arquivados dentro de um `resultado_dados`, um por fonte que entregou.
     *
     * O ponteiro mora no bloco da fonte (`comprovante_arquivo`), gravado por
     * `ComprovanteArquivador` no disco `local`, sob `comprovantes/{user}/…`.
     *
     * @param  mixed  $resultadoDados
     * @return list<array{fonte:string,path:string}>
     */
    private function comprovantesDoResultado($resultadoDados): array
    {
        $dados = is_string($resultadoDados) ? json_decode($resultadoDados, true) : $resultadoDados;

        if (! is_array($dados)) {
            return [];
        }

        $comprovantes = [];

        foreach ($dados as $chave => $bloco) {
            $path = is_array($bloco) ? ($bloco['comprovante_arquivo'] ?? null) : null;

            if (is_string($path) && $path !== '' && ! str_contains($path, '..')
                && \App\Support\Reports\AnexosPdf::daOrigem($bloco)) {
                $comprovantes[] = ['fonte' => NomeFonte::de((string) $chave) ?? (string) $chave, 'path' => $path];
            }
        }

        return $comprovantes;
    }

    public function gastoDoDocumento(int $userId, string $documento): ?array
    {
        $documento = Documento::normalizar($documento) ?? '';

        if ($documento === '') {
            return null;
        }

        return $this->gastoPorDocumento($userId, [$documento])[$documento] ?? null;
    }

    /**
     * Quanto já foi gasto em consultas sobre cada documento, em REAIS.
     *
     * 🔴 **É RATEIO, não custo exato — e o sistema não tem como fazer melhor.** O custo mora só em
     * `consulta_lotes.creditos_cobrados`: não existe coluna de custo por `consulta_resultado` nem
     * por fonte. Um lote pode cobrir vários participantes, então atribuir o valor inteiro a um
     * alvo super-contaria. O lote é dividido por `total_participantes`, como já faz a ficha do
     * participante (`ParticipanteController`), e `rateado` avisa quando algum lote foi dividido —
     * a tela precisa dizer "aprox." em vez de fingir precisão que o dado não tem.
     *
     * Estorno entra na conta: `creditos_cobrados` é o débito da ABERTURA e não sabe de devolução
     * (o mesmo erro que fez o lote #354 anunciar R$ 43,00 de uma consulta devolvida). O desconto é
     * feito em UMA consulta agregada ao ledger, e não com `custoLiquido()` lote a lote — um alvo
     * trabalhado tem dezenas.
     *
     * ⚠️ Sem `MAX_RESULTADOS_LIDOS` de propósito: o teto corta CARDS, não dinheiro. Um total que
     * parasse no tricentésimo resultado seria menor que o real, e número de dinheiro que mente
     * para baixo é pior do que número nenhum.
     *
     * @param  list<string>  $docs
     * @return array<string, array{reais: float, rotulo: string, lotes: int, rateado: bool}>
     */
    private function gastoPorDocumento(int $userId, array $docs): array
    {
        if ($docs === []) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($docs), '?'));

        $pares = DB::table('consulta_resultados as cr')
            ->leftJoin('participantes as p', 'p.id', '=', 'cr.participante_id')
            ->leftJoin('clientes as c', 'c.id', '=', 'cr.cliente_id')
            ->selectRaw(self::SQL_DOC_RESULTADO.' as documento')
            ->addSelect('cr.consulta_lote_id')
            ->where(fn ($q) => $q->where('p.user_id', $userId)->orWhere('c.user_id', $userId))
            ->whereRaw(self::SQL_DOC_RESULTADO." in ({$placeholders})", $docs)
            ->whereNotNull('cr.consulta_lote_id')
            // Um par (documento, lote) conta UMA vez. As fontes de um pedido moram todas no mesmo
            // `resultado_dados`, então o normal é uma linha por lote; o par se repete quando o
            // mesmo documento entra no lote como participante E como cliente. Sem o distinct esse
            // lote seria cobrado duas vezes.
            ->distinct()
            ->get();

        if ($pares->isEmpty()) {
            return [];
        }

        $ids = $pares->pluck('consulta_lote_id')->unique()->values()->all();

        $lotes = DB::table('consulta_lotes')
            ->whereIn('id', $ids)
            ->where('user_id', $userId)
            ->get(['id', 'creditos_cobrados', 'total_participantes'])
            ->keyBy('id');

        $estornos = DB::table('credit_transactions')
            ->where('source_type', ConsultaLote::class)
            ->whereIn('source_id', $ids)
            ->where('type', 'consulta_refund')
            ->groupBy('source_id')
            ->selectRaw('source_id, sum(amount) as total')
            ->pluck('total', 'source_id');

        $gasto = [];

        foreach ($pares as $par) {
            $lote = $lotes->get($par->consulta_lote_id);

            if ($lote === null) {
                continue;
            }

            $doc = (string) $par->documento;
            $participantes = max(1, (int) $lote->total_participantes);
            $liquido = max(0.0, (float) $lote->creditos_cobrados - (float) ($estornos[$lote->id] ?? 0));

            $gasto[$doc] ??= ['reais' => 0.0, 'lotes' => 0, 'rateado' => false];
            $gasto[$doc]['reais'] += $liquido / $participantes;
            $gasto[$doc]['lotes']++;
            $gasto[$doc]['rateado'] = $gasto[$doc]['rateado'] || $participantes > 1;
        }

        // O rótulo sai daqui pronto: o canvas não tem formatador de moeda, e inventar um no
        // cliente é como o mesmo valor passa a ler diferente do de `/app/consultas`.
        return array_map(fn (array $g) => [
            'reais' => round($g['reais'], 2),
            'rotulo' => 'R$ '.number_format(round($g['reais'], 2), 2, ',', '.'),
            'lotes' => $g['lotes'],
            'rateado' => $g['rateado'],
        ], $gasto);
    }

    /**
     * O veredito MUDOU entre uma execução e a anterior?
     *
     * 🔴 É o único motivo real para ter reconsultado, e é o achado do caso. Quinze "Nada consta" e
     * um "Consta" leem igual num extrato de datas: sem esta marca, o dia em que a certidão virou
     * fica escondido no meio do próprio histórico.
     *
     * ⚠️ Estado de espera NÃO conta como veredito. "Em emissão" virando "Consta" é a MESMA consulta
     * terminando, e o contrário ("Consta" virando "Em emissão") é uma execução nova ainda em fila —
     * nenhuma das duas é notícia. Por isso o par é ignorado quando qualquer um dos lados está
     * `aguardando`.
     *
     * @param  array<string,mixed>  $fonte
     * @return array<string,mixed>
     */
    private function marcarMudancaDeVeredito(array $fonte): array
    {
        $execucoes = $fonte['execucoes'];

        foreach ($execucoes as $indice => $execucao) {
            // A lista vem da mais nova para a mais velha: a "anterior" é a de baixo.
            $anterior = $execucoes[$indice + 1] ?? null;

            $mudou = $anterior !== null
                && ! $anterior['aguardando']
                && ! $execucao['aguardando']
                && $anterior['situacao'] !== $execucao['situacao'];

            $execucoes[$indice]['mudou_veredito'] = $mudou;
            $execucoes[$indice]['situacao_anterior'] = $mudou ? $anterior['situacao'] : null;
        }

        $fonte['execucoes'] = $execucoes;
        // O card mostra a execução mais nova: a marca dele é a marca dela.
        $fonte['mudou_veredito'] = $execucoes[0]['mudou_veredito'] ?? false;
        $fonte['situacao_anterior'] = $execucoes[0]['situacao_anterior'] ?? null;

        return $fonte;
    }

    /**
     * Esta execução tem comprovante alcançável?
     *
     * Duas portas, a mesma do `ConsultaComprovanteController`: o arquivo local arquivado
     * (`comprovante_arquivo`) e, quando ele não existe, a URL da origem. Sem uma das duas o link
     * levaria a um 404 — e o comprovante ausente é justamente o que o usuário precisa saber ANTES
     * de clicar, não depois.
     *
     * @param  array<string,mixed>  $bloco
     */
    private function temComprovante(array $bloco): bool
    {
        if (is_string($bloco['comprovante_arquivo'] ?? null) && $bloco['comprovante_arquivo'] !== '') {
            return true;
        }

        return is_string($bloco['comprovante'] ?? null)
            && filter_var($bloco['comprovante'], FILTER_VALIDATE_URL) !== false;
    }

    /**
     * Os nós de BEM que cada par (lote, fonte) trouxe para o quadro.
     *
     * É o que faz o card de consulta responder "o que isto me deu?" sem que o navegador precise
     * comparar o quadro antes e depois — comparação que só funciona na aba que executou e se perde
     * no primeiro recarregamento.
     *
     * @param  list<int>  $lotes
     * @return array<string, list<string>>
     */
    private function bensPorLoteEFonte(int $userId, array $lotes): array
    {
        if ($lotes === []) {
            return [];
        }

        $linhas = BemEncontrado::doUsuario($userId)
            ->whereIn('consulta_lote_id', $lotes)
            ->get(['tipo', 'identificador', 'descricao', 'fonte', 'consulta_lote_id']);

        $mapa = [];

        foreach ($linhas as $bem) {
            $fonte = trim((string) $bem->fonte);

            if ($fonte === '') {
                continue;
            }

            $identificador = (string) ($bem->identificador ?? '');
            // Mesma regra de id do `doBem()`: empresa vira nó de PESSOA (é consultável), o resto
            // vira nó de bem. Repetir a regra aqui é o preço de não carregar o bem inteiro.
            $id = $bem->tipo === Bem::TIPO_EMPRESA && strlen($this->digitos($identificador)) === 14
                ? $this->idPessoa($this->digitos($identificador))
                : $this->idBem($bem->tipo, $identificador !== '' ? $identificador : ($bem->descricao ?? $bem->fonte));

            $chave = ((int) $bem->consulta_lote_id).'|'.$fonte;
            $mapa[$chave] ??= [];

            if (! in_array($id, $mapa[$chave], true)) {
                $mapa[$chave][] = $id;
            }
        }

        return $mapa;
    }

    private const CAMPOS_CONTATO = ['telefone_1', 'telefone_2', 'email', 'endereco'];

    private function cadastrosPorDocumento(int $userId, array $docs): array
    {
        if ($docs === []) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($docs), '?'));

        $linhas = DB::table('consulta_resultados as cr')
            ->leftJoin('participantes as p', 'p.id', '=', 'cr.participante_id')
            ->leftJoin('clientes as c', 'c.id', '=', 'cr.cliente_id')
            ->selectRaw(self::SQL_DOC_RESULTADO.' as documento')
            ->addSelect('cr.resultado_dados', 'cr.consultado_em', 'cr.id')
            ->where(fn ($q) => $q->where('p.user_id', $userId)->orWhere('c.user_id', $userId))
            // 🔴 Parênteses obrigatórios: `whereRaw` entra no SQL sem eles, e o AND da conta e do
            // documento pesa mais que estes OR. Até 2026-10-26 a condição virava "(conta E razão
            // social) OU qsa OU (sintegra E documento)": a varredura trazia todo resultado com QSA
            // de TODAS as contas (337 linhas, 146 alheias, ~120 ms por chamada) e o cadastro pago
            // por outra conta para o mesmo CNPJ podia entrar neste quadro.
            ->whereRaw("(jsonb_exists(cr.resultado_dados, 'razao_social') or jsonb_exists(cr.resultado_dados, 'qsa') or jsonb_exists(cr.resultado_dados, 'sintegra'))")
            ->whereRaw(self::SQL_DOC_RESULTADO." in ({$placeholders})", $docs)
            ->orderByDesc('cr.consultado_em')
            ->orderByDesc('cr.id')
            ->get();

        $mapa = [];
        $cadastrosLidos = [];
        $sintegrasLidos = [];

        foreach ($linhas as $linha) {
            $doc = (string) $linha->documento;

            $dados = is_string($linha->resultado_dados)
                ? (json_decode($linha->resultado_dados, true) ?: [])
                : (array) $linha->resultado_dados;

            $mapa[$doc] ??= ['ficha' => [], 'qsa' => null];
            $temCadastro = array_key_exists('razao_social', $dados) || array_key_exists('qsa', $dados);
            $temSintegra = is_array($dados['sintegra'] ?? null);

            // 🔴 QSA vazio no snapshot mais novo NÃO apaga o QSA publicado num snapshot anterior.
            //
            // Investigação 4 (2026-09-25): a CND Federal de 04/09 rodou o cadastro de base num
            // worker que ainda recortava o "bloco enriquecido" da Análise Fiscal, e gravou
            // `qsa: []` para a DEVECCHI & CAMPOS. Esta leitura pega o mais recente — e o quadro
            // perdeu as duas sócias de uma vez: a Lenita sumiu, e com ela o cruzamento
            // mãe-sócia que o usuário tinha confirmado. Sociedade limitada não fica sem sócio;
            // lista vazia depois de lista cheia é snapshot mutilado, não saída de sócio. Sócio que
            // SAIU de verdade some quando a origem publica um QSA não vazio sem ele — esse caminho
            // continua valendo, porque só o `[]` é tratado como lacuna.
            if ($temCadastro
                && isset($cadastrosLidos[$doc])
                && $mapa[$doc]['qsa'] === []
                && is_array($dados['qsa'] ?? null)) {
                $anterior = array_values(array_filter((array) $dados['qsa'], fn ($s) => is_array($s)));

                if ($anterior !== []) {
                    $mapa[$doc]['qsa'] = $anterior;
                }
            }

            if ($temCadastro && ! isset($cadastrosLidos[$doc])) {
                $fichaCadastro = $this->fichasPublicas->paraGrafo($dados);

                foreach (['inscricao_estadual', 'situacao_inscricao_estadual', 'uf_inscricao_estadual'] as $campo) {
                    if (($fichaCadastro[$campo] ?? null) === null || ($fichaCadastro[$campo] ?? null) === '') {
                        $fichaCadastro[$campo] = $mapa[$doc]['ficha'][$campo] ?? null;
                    }
                }

                $fichaCadastro['_consultas'] = array_fill_keys(self::CAMPOS_CONTATO, $linha->consultado_em);
                $mapa[$doc]['ficha'] = $fichaCadastro;
                $mapa[$doc]['qsa'] = array_key_exists('qsa', $dados)
                    ? array_values(array_filter(
                        (array) $dados['qsa'],
                        fn ($s) => is_array($s),
                    ))
                    : null;
                $cadastrosLidos[$doc] = true;
            }

            if ($temSintegra && ! isset($sintegrasLidos[$doc])) {
                $fichaSintegra = $this->fichasPublicas->paraGrafo(['sintegra' => $dados['sintegra']]);

                foreach (['inscricao_estadual', 'situacao_inscricao_estadual', 'uf_inscricao_estadual'] as $campo) {
                    if (($fichaSintegra[$campo] ?? null) !== null && ($fichaSintegra[$campo] ?? null) !== '') {
                        $mapa[$doc]['ficha'][$campo] = $fichaSintegra[$campo];
                    }
                }

                $sintegrasLidos[$doc] = true;
            }
        }

        return $mapa;
    }

    /**
     * Completa CNPJs sem ficha ou com lacunas de contato. A leitura pública tem cache compartilhado
     * de 12 h e um orçamento único por montagem; falhar nela mantém o vínculo societário visível,
     * mas explicitamente magro, em vez de esconder um fato do snapshot.
     *
     * @param  list<string>  $documentos
     * @param  array<string, array{ficha: array<string,mixed>, qsa: list<array<string,mixed>>|null}>  $cadastros
     * @return array<string, array{ficha: array<string,mixed>, qsa: list<array<string,mixed>>|null}>
     */
    private function comFichasPublicas(
        array $documentos,
        array $cadastros,
        int &$chamadasPublicasRestantes,
    ): array {
        $pendentes = array_values(array_filter(
            $documentos,
            function (string $cnpj) use ($cadastros): bool {
                if (! Cnpj::valido($cnpj)) {
                    return false;
                }

                $ficha = (array) ($cadastros[$cnpj]['ficha'] ?? []);

                // QSA `[]` também é lacuna: é o que um snapshot mutilado deixa (ver
                // `cadastrosPorDocumento()`), e a ficha pública desfaz a dúvida de graça.
                return empty($ficha['razao_social'])
                    || (empty($ficha['telefone_1']) && empty($ficha['telefone_2']))
                    || empty($ficha['email'])
                    || empty($ficha['endereco'])
                    || ($cadastros[$cnpj]['qsa'] ?? null) === [];
            },
        ));
        // O orçamento vai INTEIRO para o lote, que o decrementa pelo que gastar de fato. Contar
        // aqui quantas fichas faltam no cache custava um `Cache::has` por CNPJ — no cache
        // `database`, uma linha lida por empresa a cada nível da caminhada, para chegar ao mesmo
        // número que a leitura em bloco já descobre de graça.
        foreach ($this->fichasPublicas->respostasDeMuitas($pendentes, $chamadasPublicasRestantes) as $cnpj => $resposta) {
            $dados = $resposta['dados'] ?? null;
            if (($resposta['status'] ?? null) !== 'sucesso' || ! is_array($dados)) {
                continue;
            }
            $existente = (array) ($cadastros[$cnpj]['ficha'] ?? []);
            $publica = $this->fichasPublicas->paraGrafo($dados);

            // Consulta já persistida continua sendo o snapshot principal. A leitura pública só
            // preenche lacunas — especialmente o e-mail descartado pelo normalizador histórico.
            foreach ($publica as $campo => $valor) {
                if (($existente[$campo] ?? null) === null || ($existente[$campo] ?? null) === '') {
                    $existente[$campo] = $valor;
                    if (in_array($campo, self::CAMPOS_CONTATO, true)) {
                        $existente['_consultas'][$campo] = $resposta['consultado_em'] ?? null;
                    }
                }
            }

            $qsaPublico = array_key_exists('qsa', $dados)
                ? array_values(array_filter((array) $dados['qsa'], fn ($socio) => is_array($socio)))
                : null;
            $qsaLocal = $cadastros[$cnpj]['qsa'] ?? null;

            $cadastros[$cnpj] = [
                'ficha' => $existente,
                // O local vence, menos quando é `[]` e a origem publica sócios: aí o local é o
                // snapshot mutilado, não a empresa sem sócio.
                'qsa' => is_array($qsaLocal) && ($qsaLocal !== [] || ! $qsaPublico)
                    ? $qsaLocal
                    : $qsaPublico,
            ];
        }

        // O dump oficial é o último fallback: snapshots já persistidos e a API mais recente
        // vencem; a projeção mensal de Estabelecimentos preenche apenas contatos ainda vazios.
        // Uma consulta em lote por nível evita transformar o grafo em N+1 contra o banco `rfb`.
        $contatosDaBase = $this->contatosRfb->buscarMuitos($documentos);
        $competencia = $contatosDaBase !== [] ? $this->contatosRfb->competencia() : null;
        foreach ($contatosDaBase as $cnpj => $contatos) {
            $existente = (array) ($cadastros[$cnpj]['ficha'] ?? []);
            $naBase = array_filter([TelefoneBr::canonico((string) ($contatos['telefone_1'] ?? '')),
                TelefoneBr::canonico((string) ($contatos['telefone_2'] ?? '')), mb_strtolower(trim((string) ($contatos['email'] ?? '')))]);

            foreach (['telefone_1', 'telefone_2', 'email'] as $campo) {
                if ((($existente[$campo] ?? null) === null || ($existente[$campo] ?? null) === '')
                    && filled($contatos[$campo] ?? null)) {
                    $existente[$campo] = $contatos[$campo];
                }
                // O contato que outra consulta trouxe também ganha o mês da base, desde que conste nela.
                $valor = (string) ($existente[$campo] ?? '');
                if (in_array($campo === 'email' ? mb_strtolower(trim($valor)) : TelefoneBr::canonico($valor), $naBase, true)) {
                    $existente['_bases'][$campo] = $competencia;
                }
            }

            $cadastros[$cnpj] = [
                'ficha' => $existente,
                'qsa' => is_array($cadastros[$cnpj]['qsa'] ?? null)
                    ? $cadastros[$cnpj]['qsa']
                    : null,
            ];
        }

        return $cadastros;
    }

    /**
     * Usa telefone/e-mail/endereço do cadastro da conta somente onde a fonte oficial continuou
     * vazia. `_locais` impede que a aresta venda esse fallback como dado da Receita.
     *
     * @param  list<string>  $documentos
     * @param  array<string, array<string,mixed>>  $alvos
     * @param  array<string, array{ficha: array<string,mixed>, qsa: list<array<string,mixed>>|null}>  $cadastros
     * @return array<string, array{ficha: array<string,mixed>, qsa: list<array<string,mixed>>|null}>
     */
    private function comContatosLocais(array $documentos, array $alvos, array $cadastros): array
    {
        foreach ($documentos as $documento) {
            $locais = (array) ($alvos[$documento]['contatos_locais'] ?? []);

            if ($locais === []) {
                continue;
            }

            $cadastros[$documento] ??= ['ficha' => [], 'qsa' => null];
            $ficha = (array) ($cadastros[$documento]['ficha'] ?? []);
            $camposLocais = (array) ($ficha['_locais'] ?? []);

            foreach ($locais as $campo => $valor) {
                if (($ficha[$campo] ?? null) !== null && ($ficha[$campo] ?? null) !== '') {
                    continue;
                }

                $ficha[$campo] = $valor;
                $camposLocais[] = $campo;
            }

            if ($camposLocais !== []) {
                $ficha['_locais'] = array_values(array_unique($camposLocais));
            }

            $cadastros[$documento]['ficha'] = $ficha;
        }

        return $cadastros;
    }

    private function limiteEnriquecimento(): int
    {
        return max(0, (int) config('rfb.enriquecimento_max', 8));
    }

    private function capitalSocial(mixed $capital): ?string
    {
        if ($capital === null || $capital === '') {
            return null;
        }

        return is_numeric($capital)
            ? 'R$ '.number_format((float) $capital, 2, ',', '.')
            : $this->texto($capital);
    }

    /**
     * As máscaras que estão em jogo no quadro — as dos nós incompletos.
     *
     * @param  array<string, array<string,mixed>>  $nos
     * @return list<string>
     */
    private function mascarasEmJogo(array $nos): array
    {
        $mascaras = [];

        foreach ($nos as $no) {
            if ($no['estado'] === self::NO_INCOMPLETO && $no['mascara']) {
                $mascaras[] = (string) $no['mascara'];
            }
        }

        return array_values(array_unique($mascaras));
    }

    /**
     * As declarações do usuário para as máscaras deste quadro.
     *
     * Vêm de `identidades_declaradas` — da CONTA, não da investigação. Identificar a mesma sócia de
     * novo a cada quadro (e perder a resposta ao excluir um deles) era trabalho repetido sobre um
     * dado que não muda: quem é aquela pessoa não depende de qual diligência está aberta.
     *
     * @param  list<string>  $mascaras
     * @return array{confirmadas: array<string, string>, recusadas: array<string, list<string>>}
     */
    private function declaracoes(int $userId, array $mascaras): array
    {
        $mascaras = array_values(array_unique(array_filter($mascaras)));

        if ($mascaras === []) {
            return ['confirmadas' => [], 'recusadas' => []];
        }

        $confirmadas = [];
        $recusadas = [];

        $linhas = IdentidadeDeclarada::doUsuario($userId)
            ->whereIn('mascara', $mascaras)
            ->orderBy('id')
            ->get(['mascara', 'nome_canonico', 'documento', 'decisao']);

        foreach ($linhas as $linha) {
            $chave = $linha->mascara.'|'.$linha->nome_canonico;

            if ($linha->decisao === IdentidadeDeclarada::RECUSADA) {
                $recusadas[$chave][] = $linha->documento;

                continue;
            }

            $confirmadas[$chave] = $linha->documento;
        }

        return ['confirmadas' => $confirmadas, 'recusadas' => $recusadas];
    }

    /** A chave de casamento de um nó mascarado: máscara + nome canônico, como a origem publica. */
    private function chaveMascarado(array $no): string
    {
        return $no['mascara'].'|'.NomeCanonico::normalizar((string) $no['rotulo']);
    }

    /**
     * Aplica a identidade que o USUÁRIO declarou para um nó mascarado.
     *
     * É o caminho mais forte dos três, porque é o único em que alguém olhou para os dois lados e
     * afirmou.
     *
     * 🔴 **A trava que impede a declaração de virar fonte de fato:** ela só é aplicada enquanto a
     * máscara do CPF declarado continuar batendo com a que a origem publica para aquele nó — e a
     * chave da declaração é a própria máscara, então CPF que não bate simplesmente não é
     * encontrado. Origem que trocou de sócio faz a linha virar inerte, não verdade velha desenhada
     * como atual.
     *
     * @param  array<string, array<string,mixed>>  $nos
     * @param  array<string, string>  $confirmadas  `máscara|nome canônico` => documento
     * @return array{0: array<string, array<string,mixed>>, 1: array<string, string>}
     */
    private function aplicarIdentificacoes(array $nos, array $confirmadas): array
    {
        if ($confirmadas === []) {
            return [$nos, []];
        }

        $renomeados = [];

        foreach ($nos as $noId => $no) {
            if ($no['estado'] !== self::NO_INCOMPLETO || ! $no['mascara']) {
                continue;
            }

            $documento = $confirmadas[$this->chaveMascarado($no)] ?? null;

            if ($documento === null || ParticipacaoSocietaria::mascara($documento) !== $no['mascara']) {
                continue;
            }

            $novoId = $this->idPessoa($documento);
            $identificacao = [
                'no_id' => (string) $noId,
                'documento' => $documento,
                'origem' => 'confirmada',
            ];

            if (isset($nos[$novoId])) {
                // A pessoa também está desenhada pelo lado consultável (é o caso da raiz da
                // investigação reaparecendo no QSA da própria empresa). Fica o nó completo, e o
                // nome que a Receita publica entra como observação — os dois costumam divergir.
                $nos[$novoId]['identificacao'] = $identificacao;
                $nos[$novoId]['meta']['identificado'] = 'Identidade confirmada por você';
                $nos[$novoId] = $this->adotarNomeMaisCompleto($nos[$novoId], (string) $no['rotulo'], true);
            } else {
                $nos[$novoId] = $no;
                $nos[$novoId]['id'] = $novoId;
                $nos[$novoId]['documento'] = $documento;
                $nos[$novoId]['estado'] = self::NO_CONSULTAVEL;
                $nos[$novoId]['sub'] = $this->documentoFormatado($documento);
                $nos[$novoId]['meta']['identificado'] = 'Identidade confirmada por você';
                $nos[$novoId]['identificacao'] = $identificacao;
            }

            $renomeados[$noId] = $novoId;
            unset($nos[$noId]);
        }

        return [$nos, $renomeados];
    }

    /**
     * Sócio mascarado que o usuário JÁ tem no cadastro COM O MESMO NOME vira nó consultável sozinho.
     *
     * O casamento é o mesmo do dump da RFB — máscara idêntica **e** nome canônico idêntico — e é
     * por isso que ele pode rodar sem perguntar nada: quem já cadastrou aquele CPF é o próprio
     * usuário, e o par (máscara, nome) só é ambíguo entre homônimos do mesmo dono de conta.
     *
     * ⚠️ Colisão degrada para "não identificado": dois cadastros com o mesmo nome e a mesma máscara
     * deixam o nó incompleto em vez de escolher um. Chutar aqui apontaria a pessoa errada num
     * canvas de execução.
     *
     * ⚠️ Nome diferente NÃO é ausência de candidato — é `sugerirIdentidades()`, que pergunta.
     *
     * @param  array<string, array<string,mixed>>  $nos
     * @param  array<string, list<array{documento: string, nome: string, origem: string}>>  $cadastro
     * @return array{0: array<string, array<string,mixed>>, 1: array<string, string>}
     */
    private function promoverMascarados(array $nos, array $cadastro): array
    {
        $mascarados = array_filter($nos, fn ($n) => $n['estado'] === self::NO_INCOMPLETO && $n['mascara']);

        if ($mascarados === []) {
            return [$nos, []];
        }

        $renomeados = [];

        foreach ($mascarados as $id => $no) {
            if (($no['exige_confirmacao'] ?? false) === true) {
                continue;
            }

            $alvo = NomeCanonico::normalizar((string) $no['rotulo']);
            $iguais = [];

            foreach ($cadastro[$no['mascara']] ?? [] as $candidato) {
                if (NomeCanonico::normalizar($candidato['nome']) === $alvo) {
                    $iguais[$candidato['documento']] = true;
                }
            }

            if (count($iguais) !== 1) {
                continue;
            }

            $documento = (string) array_key_first($iguais);
            $novoId = $this->idPessoa($documento);

            // O nó promovido já pode existir (a pessoa também apareceu pelo lado consultável).
            // Nesse caso o mascarado só desaparece — quem fica é o completo.
            if (! isset($nos[$novoId])) {
                $nos[$novoId] = $no;
                $nos[$novoId]['id'] = $novoId;
                $nos[$novoId]['documento'] = $documento;
                $nos[$novoId]['estado'] = self::NO_CONSULTAVEL;
                $nos[$novoId]['sub'] = $this->documentoFormatado($documento);
                $nos[$novoId]['meta']['identificado_no_cadastro'] = 'Identificado no seu cadastro';
            }

            $renomeados[$id] = $novoId;
            unset($nos[$id]);
        }

        return [$nos, $renomeados];
    }

    /**
     * Sócio mascarado cujo CPF inteiro JÁ ESTÁ DESENHADO no quadro vira aquele nó sem perguntar —
     * quando a evidência fecha sozinha.
     *
     * A máscara esconde 5 dígitos (2 deles verificadores): sozinha, vale ~1 em 1.000. O que a
     * torna prova é o que vem junto, e são duas combinações:
     *
     * 1. **Máscara + a mesma sociedade.** A base da RFB já diz que o CPF do quadro é sócio desta
     *    empresa, e o QSA da empresa publica um sócio com a máscara desse CPF. É o caso da
     *    investigação 4: a raiz (Lucia) reaparecendo no QSA da DEVECCHI & CAMPOS como `LUCIA
     *    ELIZABETE DEVECCHI`. Exige também o mesmo primeiro nome e a mesma marca geracional — pai e
     *    filho sócios da mesma empresa com máscaras iguais é improvável, mas não impossível.
     * 2. **Máscara + nome compatível** ({@see NomeCompativel::abreviacao()}): a Lenita que o
     *    agregador trouxe COM CPF como mãe da investigada e a `LENITA DE CAMPOS` do QSA.
     *
     * O candidato tem de ser ÚNICO e tem de estar no QUADRO. Candidato só do cadastro do usuário
     * não entra aqui: fora da rede, sobra máscara + nome, e isso continua sendo pergunta
     * ({@see sugerirIdentidades()}).
     *
     * Não grava nada: a inferência é refeita a cada abertura, como todo fato do quadro. Recusa
     * guardada vence ("não é ela" uma vez basta), e o nó sai marcado `origem: automatica` para a
     * tela oferecer o desfazer.
     *
     * @param  array<string, array<string,mixed>>  $nos
     * @param  array<string, array<string,mixed>>  $arestas
     * @param  array<string, list<string>>  $recusadas  `máscara|nome canônico` => documentos descartados
     * @return array{0: array<string, array<string,mixed>>, 1: array<string, string>}
     */
    private function promoverPeloQuadro(array $nos, array $arestas, array $recusadas): array
    {
        $mascarados = array_filter(
            $nos,
            fn ($n) => $n['estado'] === self::NO_INCOMPLETO
                && $n['mascara']
                && ($n['tipo_pessoa'] ?? null) !== 'PJ'
                && ($n['exige_confirmacao'] ?? false) !== true,
        );

        if ($mascarados === []) {
            return [$nos, []];
        }

        $doQuadro = [];

        foreach ($nos as $id => $outro) {
            $documento = $outro['documento'] ?? null;

            if (! is_string($documento) || strlen($documento) !== 11 || $this->texto($outro['rotulo'] ?? null) === null) {
                continue;
            }

            $mascara = ParticipacaoSocietaria::mascara($documento);

            if ($mascara !== null) {
                $doQuadro[$mascara][$documento] = (string) $id;
            }
        }

        // Quem é ligado a quem por vínculo SOCIETÁRIO, nos dois sentidos. A caminhada desenha
        // pessoa → empresa (dump da RFB) e sócio → empresa (QSA); o sentido não importa aqui.
        $societarios = [
            Bem::VINCULO_SOCIO, Bem::VINCULO_EX_SOCIO,
            Bem::VINCULO_ADMINISTRADOR, Bem::VINCULO_EX_ADMINISTRADOR,
        ];
        $empresasDe = [];

        foreach ($arestas as $aresta) {
            if (! in_array($aresta['vinculo'] ?? null, $societarios, true)) {
                continue;
            }

            $empresasDe[(string) $aresta['de']][(string) $aresta['para']] = true;
            $empresasDe[(string) $aresta['para']][(string) $aresta['de']] = true;
        }

        $renomeados = [];

        foreach ($mascarados as $id => $no) {
            $candidatos = $doQuadro[$no['mascara']] ?? [];

            foreach ($recusadas[$this->chaveMascarado($no)] ?? [] as $recusado) {
                unset($candidatos[$recusado]);
            }

            if (count($candidatos) !== 1) {
                continue;
            }

            $documento = (string) array_key_first($candidatos);
            $alvoId = (string) reset($candidatos);

            if (! isset($nos[$alvoId]) || isset($nos[$alvoId]['identificacao'])) {
                continue;
            }

            $nomeMascarado = (string) $no['rotulo'];
            $nomeQuadro = (string) $nos[$alvoId]['rotulo'];

            $mesmaSociedade = array_intersect_key($empresasDe[(string) $id] ?? [], $empresasDe[$alvoId] ?? []) !== []
                && NomeCompativel::maisCompleto($nomeMascarado, $nomeQuadro) !== null;
            $nomeCompativel = NomeCanonico::normalizar($nomeMascarado) === NomeCanonico::normalizar($nomeQuadro)
                || NomeCompativel::abreviacao($nomeMascarado, $nomeQuadro);

            if (! $mesmaSociedade && ! $nomeCompativel) {
                continue;
            }

            $motivo = $mesmaSociedade
                ? 'O CPF parcial que a Receita publica no quadro societário bate com este CPF, e a base da Receita já o aponta como sócio da mesma empresa.'
                : 'O CPF parcial que a Receita publica bate com este CPF, e os nomes são a mesma pessoa escrita de formas diferentes.';

            $nos[$alvoId]['identificacao'] = [
                'no_id' => (string) $id,
                'documento' => $documento,
                'origem' => 'automatica',
                'mascara' => (string) $no['mascara'],
                'nome' => $nomeMascarado,
                'motivo' => $motivo,
            ];
            $nos[$alvoId]['meta']['identificado'] = 'Identificado automaticamente pelo CPF parcial';
            $nos[$alvoId] = $this->adotarNomeMaisCompleto($nos[$alvoId], $nomeMascarado, true);

            $renomeados[(string) $id] = $alvoId;
            unset($nos[$id]);
        }

        return [$nos, $renomeados];
    }

    /**
     * Duas grafias da MESMA pessoa, já identificada: o card mostra a mais completa e guarda a
     * outra como "também aparece como". Nunca decide identidade — só nome exibido.
     *
     * `nome_origem` ("Nome na Receita") só é escrito quando o outro nome É o da Receita — o QSA.
     * O agregador também escreve nomes, e rotulá-los como Receita era afirmar procedência falsa.
     * Some quando coincide com o nome exibido: repetir o título do card não informa nada.
     *
     * @param  array<string,mixed>  $no
     * @return array<string,mixed>
     */
    private function adotarNomeMaisCompleto(array $no, string $outroNome, bool $daReceita): array
    {
        $atual = (string) ($no['rotulo'] ?? '');

        if (NomeCanonico::normalizar($atual) === NomeCanonico::normalizar($outroNome)) {
            return $no;
        }

        if ($daReceita) {
            $no['meta']['nome_origem'] ??= $outroNome;
        }

        $maisCompleto = NomeCompativel::maisCompleto($atual, $outroNome);

        if ($maisCompleto !== null && NomeCanonico::normalizar($maisCompleto) !== NomeCanonico::normalizar($atual)) {
            $no['rotulo'] = $maisCompleto;
            $no['meta']['tambem_aparece_como'] = $atual;
        } else {
            $no['meta']['tambem_aparece_como'] ??= $outroNome;
        }

        if (NomeCanonico::normalizar((string) ($no['meta']['nome_origem'] ?? '')) === NomeCanonico::normalizar((string) $no['rotulo'])) {
            unset($no['meta']['nome_origem']);
        }

        return $no;
    }

    /**
     * Nomes canônicos de um conjunto de nós, sem repetição.
     *
     * @param  array<string, array<string,mixed>>  $nos
     * @return list<string>
     */
    private function nomesCanonicos(array $nos): array
    {
        $nomes = [];

        foreach ($nos as $no) {
            $nomes[NomeCanonico::normalizar((string) ($no['rotulo'] ?? ''))] = true;
        }

        return array_values(array_filter(array_keys($nomes)));
    }

    /**
     * Quem já está ligado a quem por PARENTESCO, nos dois sentidos.
     *
     * A linha de filiação é a evidência mais forte de que dois nós são pessoas DIFERENTES, e era a
     * única que a sugestão de "mesma pessoa" não olhava. `FAMILIAS_AGRUPAVEIS['parente']` já é a
     * lista canônica desses vínculos — não vale escrever uma segunda à mão.
     *
     * @param  array<string, array<string,mixed>>  $arestas
     * @return array<string, array<string, true>>
     */
    private function parentescoJaDesenhado(array $arestas): array
    {
        $mapa = [];

        foreach ($arestas as $aresta) {
            if (! in_array($aresta['vinculo'] ?? null, self::FAMILIAS_AGRUPAVEIS['parente'], true)) {
                continue;
            }

            $de = (string) $aresta['de'];
            $para = (string) $aresta['para'];

            $mapa[$de][$para] = true;
            $mapa[$para][$de] = true;
        }

        return $mapa;
    }

    /**
     * O que o usuário declarou sobre PESSOAS CITADAS — as que aparecem só pelo nome.
     *
     * Chaveado por nome canônico, não por máscara: aqui não existe máscara. É por isso que estas
     * linhas carregam o sentinela {@see IdentidadeDeclarada::CITADA} no lugar dela, e é por isso
     * que este método filtra por ele. Sem o filtro, uma declaração feita sobre um sócio mascarado
     * (onde a máscara é evidência publicada pela Receita) fundiria qualquer citação homônima em
     * silêncio, e a declaração feita aqui promoveria sócio mascarado que ninguém conferiu — dois
     * fluxos com força de prova MUITO diferente, no mesmo balde.
     *
     * 🔴 **Nome com mais de um CPF confirmado não funde nada.** Duas declarações para o mesmo nome
     * (duas pessoas homônimas, cada uma reconhecida no seu quadro) deixariam a fusão escolher a
     * última linha gravada — decidir no escuro entre duas, que é exatamente o que
     * `sugerirPessoaJaNoQuadro()` se recusa a fazer na hora de perguntar.
     *
     * 🔴 **E não atravessa investigações.** A declaração do sócio mascarado vale na conta inteira
     * porque a máscara publicada viaja com ela: em qualquer quadro, ou os seis dígitos batem ou a
     * linha fica inerte. Aqui o que sustenta a resposta é o NOME, que não é chave — deixá-la valer
     * em todo quadro faria "esta mãe é aquele CPF", dita uma vez, fundir um homônimo do outro lado
     * do acervo sem ninguém perguntar. Quadro sem id (a prévia de `derivarLocalMascarado()`) não
     * lê declaração de citada nenhuma.
     *
     * @param  list<string>  $nomes
     * @return array{confirmadas: array<string, string>, recusadas: array<string, list<string>>}
     */
    private function declaracoesCitadas(int $userId, ?int $investigacaoId, array $nomes): array
    {
        if ($nomes === [] || $investigacaoId === null) {
            return ['confirmadas' => [], 'recusadas' => []];
        }

        $candidatas = [];
        $recusadas = [];

        $linhas = IdentidadeDeclarada::doUsuario($userId)
            ->where('mascara', IdentidadeDeclarada::CITADA)
            ->where('investigacao_id', $investigacaoId)
            ->whereIn('nome_canonico', $nomes)
            ->orderBy('id')
            ->get(['nome_canonico', 'documento', 'decisao']);

        foreach ($linhas as $linha) {
            if ($linha->decisao === IdentidadeDeclarada::RECUSADA) {
                $recusadas[$linha->nome_canonico][] = (string) $linha->documento;

                continue;
            }

            $candidatas[$linha->nome_canonico][(string) $linha->documento] = true;
        }

        $confirmadas = [];

        foreach ($candidatas as $nome => $documentos) {
            if (count($documentos) === 1) {
                $confirmadas[$nome] = (string) array_key_first($documentos);
            }
        }

        return ['confirmadas' => $confirmadas, 'recusadas' => $recusadas];
    }

    /**
     * Aplica a fusão que o USUÁRIO declarou entre uma pessoa citada sem documento e um CPF.
     *
     * É o desfecho de {@see sugerirPessoaJaNoQuadro()}: a mãe que o agregador nomeia por extenso e
     * a sócia que a Receita publica abreviada viram UM nó, e ele carrega as duas relações — mãe da
     * investigada E sócia da empresa. Sem isto o quadro afirma duas mulheres onde há uma, com o
     * parentesco pendurado num nó e a sociedade no outro.
     *
     * 🔴 **Só roda sobre declaração explícita.** Nada aqui deduz identidade: `NomeCompativel`
     * decide o que vale PERGUNTAR, e a resposta do usuário é o que vale aplicar.
     *
     * 🔴 **Aqui a prova é o nome e o clique — não há máscara.** A do sócio mascarado é evidência da
     * origem, e por isso `aplicarIdentificacoes()` a reconfere a cada abertura; numa citação não há
     * dígito nenhum publicado, e a versão anterior gravava `mascara(CPF escolhido)` — uma
     * reconferência que batia sempre, por construção. O sentinela de
     * {@see declaracoesCitadas()} diz a verdade sobre o que sustenta a linha.
     *
     * @param  array<string, array<string,mixed>>  $nos
     * @return array{0: array<string, array<string,mixed>>, 1: array<string, string>}
     */
    private function fundirPessoasCitadas(int $userId, ?int $investigacaoId, array $nos): array
    {
        $citadas = array_filter(
            $nos,
            fn (array $n) => ($n['tipo_informacao'] ?? null) === 'pessoa_relacionada'
                && ($n['documento'] ?? null) === null
                && $this->texto($n['rotulo'] ?? null) !== null,
        );

        if ($citadas === []) {
            return [$nos, []];
        }

        $confirmadas = $this->declaracoesCitadas($userId, $investigacaoId, $this->nomesCanonicos($citadas))['confirmadas'];

        if ($confirmadas === []) {
            return [$nos, []];
        }

        $renomeados = [];

        foreach ($citadas as $noId => $citada) {
            $documento = $confirmadas[NomeCanonico::normalizar((string) $citada['rotulo'])] ?? null;

            if ($documento === null) {
                continue;
            }

            $novoId = $this->idPessoa($documento);

            if (isset($nos[$novoId])) {
                // O caso comum: a pessoa já está no quadro pelo lado consultável. Fica o nó
                // completo, e o nome por extenso do agregador entra como observação — as duas
                // origens escrevem o mesmo nome de formas diferentes, e a mais longa costuma ser a
                // que o investigador reconhece.
                // A fusão é declarada pelo `identificado`; o outro nome vai em "também aparece
                // como" — `mesma_pessoa` repetia a mesma frase numa segunda linha do painel.
                $nos[$novoId] = $this->adotarNomeMaisCompleto($nos[$novoId], (string) $citada['rotulo'], false);
            } else {
                // Declarada antes, num quadro em que a pessoa aparecia — e agora ela não está
                // desenhada. A citação vira nó consultável em vez de continuar beco sem saída.
                $nos[$novoId] = $citada;
                $nos[$novoId]['id'] = $novoId;
                $nos[$novoId]['documento'] = $documento;
                $nos[$novoId]['tipo_pessoa'] = 'PF';
                $nos[$novoId]['tipo_informacao'] = null;
                $nos[$novoId]['estado'] = self::NO_CONSULTAVEL;
                $nos[$novoId]['sub'] = $this->documentoFormatado($documento);
                $nos[$novoId]['meta']['identificado'] = 'Identidade confirmada por você';
            }

            $renomeados[(string) $noId] = $novoId;
            unset($nos[$noId]);
        }

        return [$nos, $renomeados];
    }

    /**
     * Pessoa citada SEM documento que já está desenhada no quadro com CPF — a mesma pessoa entrando
     * duas vezes por caminhos diferentes.
     *
     * 🔴 O caso que criou isto (investigação 4, 2026-08-26): a Receita publica a sócia como
     * `LENITA DE CAMPOS` e o agregador devolve a mãe como `LENITA ATANAZIO DE CAMPOS`. Uma mulher,
     * dois nós — e o da mãe era beco sem saída, porque parente sem CPF não se consulta. O
     * investigador lê duas pessoas onde há uma, e as relações dela ficam partidas: a maternidade
     * pendurada num nó, a sociedade no outro.
     *
     * 🔴 **Sugere, nunca funde.** `JOSE DA SILVA` e `JOSE DA SILVA JUNIOR` são pai e filho, e
     * juntá-los inventaria um grafo de relações falso — pior do que dois nós separados, que é o
     * problema honesto. {@see NomeCompativel} recusa o par geracional, mas o veredito continua
     * sendo do usuário: a tela pergunta, e um clique resolve.
     *
     * Ambiguidade não vira palpite: casando com duas pessoas do quadro, nenhuma é sugerida — dizer
     * "pode ser uma destas duas" sobre a mãe de alguém não ajuda ninguém a decidir.
     *
     * 🔴 **Parentesco desenhado é resposta, não par candidato.** Citação pendurada na própria
     * pessoa por linha de filiação sai da lista antes de qualquer comparação de nome: pai e filho
     * homônimos (o normal no Brasil, sem `JUNIOR` nenhum) casavam em {@see NomeCompativel} e a
     * fusão desenhava a pessoa como pai de si mesma.
     *
     * Recusa é guardada: dizer "não é ela" uma vez não pode fazer a mesma pergunta voltar a cada
     * abertura do quadro — {@see declaracoesCitadas()}.
     *
     * A hipótese também vira LINHA no grafo, não só texto no painel: sem ela os dois nós ficam em
     * cantos distantes da tela, e a pergunta só existe para quem abrir o card certo. Tracejada e
     * apagada de propósito — ela liga o que talvez seja um, e linha cheia leria como fato.
     *
     * @param  array<string, array<string,mixed>>  $nos
     * @param  array<string, array<string,mixed>>  $arestas
     * @return array{0: array<string, array<string,mixed>>, 1: array<string, array<string,mixed>>}
     */
    private function sugerirPessoaJaNoQuadro(int $userId, ?int $investigacaoId, array $nos, array $arestas): array
    {
        $citadas = array_filter(
            $nos,
            fn (array $n) => ($n['tipo_informacao'] ?? null) === 'pessoa_relacionada'
                && ($n['documento'] ?? null) === null,
        );

        if ($citadas === []) {
            return [$nos, $arestas];
        }

        $comCpf = array_filter(
            $nos,
            fn (array $n) => is_string($n['documento'] ?? null)
                && strlen($n['documento']) === 11
                && $this->texto($n['rotulo'] ?? null) !== null,
        );

        $recusadas = $this->declaracoesCitadas($userId, $investigacaoId, $this->nomesCanonicos($citadas))['recusadas'];
        $parentesco = $this->parentescoJaDesenhado($arestas);

        // Levanta os pares ANTES de escrever qualquer coisa: o espelho do lado da pessoa só pode
        // existir quando UMA citação aponta para ela. Escrevendo dentro do laço, duas citações
        // compatíveis com a mesma pessoa sobrescreviam o espelho uma da outra em silêncio, e o
        // card dela passava a oferecer a confirmação da última processada — que é escolher no
        // escuro entre duas, exatamente o que a regra proíbe.
        $pares = [];
        $citacoesPorPessoa = [];

        foreach ($citadas as $id => $citada) {
            $nome = (string) $citada['rotulo'];
            $descartados = $recusadas[NomeCanonico::normalizar($nome)] ?? [];
            $candidatos = [];

            foreach ($comCpf as $pessoa) {
                $documento = (string) $pessoa['documento'];

                // 🔴 Parente de alguém NÃO é esse alguém. Se a citação já chega no quadro pendurada
                // na própria pessoa por uma linha de filiação/parentesco, a resposta da pergunta já
                // existe e é "não": o agregador acabou de dizer que são duas gerações. Sem esta
                // trava, pai e filho de nome IDÊNTICO — que é o normal no Brasil, sem JUNIOR
                // nenhum — casavam em `NomeCompativel`, o card da pessoa oferecia fundir-se com o
                // próprio pai, e a fusão deixava a aresta `pai_informado` saindo e chegando no
                // mesmo nó: a pessoa desenhada como pai de si mesma.
                if (isset($parentesco[(string) $id][(string) $pessoa['id']])) {
                    continue;
                }

                // "Não é ela", dito uma vez, não pode fazer a mesma pergunta voltar a cada abertura
                // do quadro. Mesma regra do nó mascarado, que já guardava a recusa.
                if (in_array($documento, $descartados, true)) {
                    continue;
                }

                if (NomeCompativel::abreviacao($nome, (string) $pessoa['rotulo'])) {
                    $candidatos[$documento] = [
                        'documento' => $documento,
                        'documento_formatado' => $this->documentoFormatado($documento),
                        'nome' => (string) $pessoa['rotulo'],
                        'no_id' => (string) $pessoa['id'],
                        'origem' => 'quadro',
                    ];
                }
            }

            if (count($candidatos) !== 1) {
                continue;
            }

            $pares[(string) $id] = reset($candidatos);
            $citacoesPorPessoa[(string) reset($candidatos)['no_id']][] = (string) $id;
        }

        foreach ($pares as $id => $candidato) {
            $citada = $citadas[$id];
            $nome = (string) $citada['rotulo'];

            $motivo = NomeCompativel::explicar($nome, $candidato['nome']);
            $alvoId = (string) $candidato['no_id'];

            // 🔴 A pergunta vale nos DOIS cards, porque a hipótese é simétrica: quem abre o nó da
            // pessoa com CPF precisa ver que existe uma citação sem documento apontando para ela,
            // e poder responder dali. Marcando só o lado citado, a linha tracejada chegava num
            // card que não falava dela — e metade dos cliques possíveis não existia.
            //
            // Os dois lados declaram a MESMA coisa (`nome_citado` = `documento`); é isso que
            // permite ao endpoint tratar as duas direções com um caminho só.
            $nos[$id]['sugestoes_pessoa'] = [[
                'documento' => $candidato['documento'],
                'documento_formatado' => $candidato['documento_formatado'],
                'nome' => $candidato['nome'],
                'sub' => $candidato['documento_formatado'],
                'nome_citado' => $nome,
                'no_id' => $alvoId,
            ]];
            $nos[$id]['meta']['sugestao_mesma_pessoa'] = 'Pode ser '.$candidato['nome']
                .' ('.$candidato['documento_formatado'].'), que já está neste quadro';
            $nos[$id]['meta']['sugestao_motivo'] = $motivo;
            $nos[$id]['pede_acao'] = 'mesma_pessoa';

            // Só espelha quando a pessoa é apontada por UMA citação. Com duas, a pergunta do lado
            // dela não tem resposta única — e cada citação continua perguntando do seu próprio
            // card, onde ela É única.
            if (isset($nos[$alvoId]) && count($citacoesPorPessoa[$alvoId] ?? []) === 1) {
                // Do lado da pessoa com CPF, o "outro" é a citação — que não tem documento. O que
                // a identifica para quem lê é a RELAÇÃO ("Mãe"), não um número que ela não tem.
                $nos[$alvoId]['sugestoes_pessoa'] = [[
                    'documento' => $candidato['documento'],
                    'documento_formatado' => $candidato['documento_formatado'],
                    'nome' => $nome,
                    'sub' => $this->texto($citada['sub'] ?? null) ?? 'citada sem CPF',
                    'nome_citado' => $nome,
                    'no_id' => (string) $id,
                ]];
                $nos[$alvoId]['meta']['sugestao_mesma_pessoa'] = 'Pode ser a mesma pessoa citada como '.$nome;
                $nos[$alvoId]['meta']['sugestao_motivo'] = $motivo;
                $nos[$alvoId]['pede_acao'] = 'mesma_pessoa';
            }

            $hipotese = $this->aresta(
                (string) $id,
                (string) $candidato['no_id'],
                'possivel_mesma_pessoa',
                Bem::CONFIANCA_INDICIO,
                'nome_compativel',
                ['hipotese' => true],
            );
            $arestas[$hipotese['id']] ??= $hipotese;
        }

        return [$nos, $arestas];
    }

    /**
     * Máscara bate, nome não: o canvas PERGUNTA em vez de escolher — e em vez de calar.
     *
     * 🔴 Este é o caso que deixava a rede errada em silêncio. A máscara esconde 3 dígitos e o DV,
     * então ela sozinha vale ~1 em 1.000 — evidência forte demais para ignorar, fraca demais para
     * um quadro que decide penhora. O nó continua `incompleto` (não consulta, não vira cadastro) e
     * carrega `sugestoes`; quem promove é o usuário, num clique.
     *
     * Os candidatos vêm de dois lugares, e o do próprio quadro vem primeiro: o CPF inteiro que já
     * está desenhado ali — quase sempre a raiz da investigação, reaparecendo no QSA da empresa em
     * que ela é sócia — é o candidato mais óbvio da tela e era justamente o que ninguém oferecia.
     *
     * Recusa é guardada: dizer "não é ela" uma vez não pode fazer a mesma pergunta voltar a cada
     * abertura do quadro.
     *
     * @param  array<string, array<string,mixed>>  $nos
     * @param  array<string, list<array{documento: string, nome: string, origem: string}>>  $cadastro
     * @param  array<string, list<string>>  $recusadas  `máscara|nome canônico` => documentos descartados
     * @return array<string, array<string,mixed>>
     */
    private function sugerirIdentidades(array $nos, array $cadastro, array $recusadas): array
    {
        $mascarados = array_filter(
            $nos,
            fn ($n) => $n['estado'] === self::NO_INCOMPLETO && $n['mascara'] && $n['tipo_pessoa'] !== 'PJ',
        );

        if ($mascarados === []) {
            return $nos;
        }

        $doQuadro = [];

        foreach ($nos as $outro) {
            $documento = $outro['documento'] ?? null;

            if (! is_string($documento) || strlen($documento) !== 11) {
                continue;
            }

            $mascara = ParticipacaoSocietaria::mascara($documento);

            if ($mascara === null) {
                continue;
            }

            $doQuadro[$mascara][$documento] = [
                'documento' => $documento,
                'documento_formatado' => $this->documentoFormatado($documento),
                'nome' => (string) $outro['rotulo'],
                'origem' => $outro['estado'] === self::NO_RAIZ ? 'raiz' : 'quadro',
            ];
        }

        foreach ($mascarados as $id => $no) {
            $candidatos = $doQuadro[$no['mascara']] ?? [];

            foreach ($cadastro[$no['mascara']] ?? [] as $candidato) {
                $candidatos[$candidato['documento']] ??= [
                    'documento' => $candidato['documento'],
                    'documento_formatado' => $this->documentoFormatado($candidato['documento']),
                    'nome' => $candidato['nome'],
                    'origem' => 'cadastro',
                ];
            }

            foreach ($recusadas[$this->chaveMascarado($no)] ?? [] as $recusado) {
                unset($candidatos[$recusado]);
            }

            if ($candidatos === []) {
                continue;
            }

            $sugestoes = array_slice(array_values($candidatos), 0, 3);
            $nos[$id]['sugestoes'] = $sugestoes;
            // Idem ao nó de pessoa citada: o card pulsa até alguém responder. Sem isso a pergunta
            // só existe para quem por acaso abrir aquele card, e o nó fica incompleto para sempre.
            $nos[$id]['pede_acao'] = 'identidade';
            $nos[$id]['meta']['sugestao_identidade'] = count($sugestoes) === 1
                ? 'Pode ser '.$sugestoes[0]['nome']
                : count($sugestoes).' pessoas conhecidas com este CPF parcial';
        }

        return $nos;
    }

    /**
     * Cadastros do usuário cuja máscara de CPF está na lista, agrupados PELA MÁSCARA.
     *
     * Agrupar por máscara (e não por `máscara|nome`) é o que permite as duas leituras com uma
     * consulta só: `promoverMascarados()` exige o nome idêntico, `sugerirIdentidades()` mostra
     * todo mundo que compartilha a máscara e deixa o usuário decidir.
     *
     * @param  list<string>  $mascaras
     * @return array<string, list<array{documento: string, nome: string, origem: string}>>
     */
    private function cadastrosPorMascara(int $userId, array $mascaras): array
    {
        $mascaras = array_values(array_unique(array_filter($mascaras)));

        if ($mascaras === []) {
            return [];
        }

        $por = [];
        $vistos = [];
        $placeholders = implode(',', array_fill(0, count($mascaras), '?'));

        // A máscara é calculada NO BANCO para o filtro: carregar o cadastro inteiro para peneirar
        // em PHP faria uma conta de 6 dígitos sobre milhares de linhas a cada abertura do canvas.
        $mascaraSql = "('***' || substr(regexp_replace(coalesce(documento, ''), '\\D', '', 'g'), 4, 6) || '**')";

        foreach ([
            [Participante::class, ['documento', 'razao_social'], 'razao_social', 'participante'],
            [Cliente::class, ['documento', 'razao_social', 'nome', 'nome_fantasia', 'tipo_pessoa'], 'razao_social', 'cliente'],
        ] as [$classe, $colunas, $preferida, $origem]) {
            $registros = $classe::query()
                ->where('user_id', $userId)
                ->whereRaw("length(regexp_replace(coalesce(documento, ''), '\\D', '', 'g')) = 11")
                ->whereRaw("{$mascaraSql} in ({$placeholders})", $mascaras)
                ->limit(2000)
                ->get($colunas);

            foreach ($registros as $registro) {
                $doc = $this->digitos((string) $registro->documento);
                $mascara = ParticipacaoSocietaria::mascara($doc);
                $nome = $registro instanceof Cliente
                    ? $registro->nomeExibicao()
                    : (string) ($registro->{$preferida} ?: ($registro->nome ?? ''));

                if ($mascara === null || $nome === '' || isset($vistos[$mascara.'|'.$doc])) {
                    continue;
                }

                $vistos[$mascara.'|'.$doc] = true;
                $por[$mascara][] = ['documento' => $doc, 'nome' => $nome, 'origem' => $origem];
            }
        }

        return $por;
    }

    /**
     * Depois de promover um nó mascarado, as arestas dele apontam para um id que não existe mais.
     *
     * 🔴 Sem isto o sócio identificado aparece SOLTO no canvas: o nó completo é desenhado, mas a
     * linha que o liga à empresa continua apontando para o `masc_…` que sumiu, e o canvas descarta
     * a aresta órfã. A sociedade — que é o fato inteiro do produto — desaparece da tela justamente
     * no caso em que se sabe MAIS sobre a pessoa.
     *
     * A reescrita pode gerar duplicata (dois caminhos chegando à mesma empresa); a chave do array
     * resolve, e por isso o id da aresta é recalculado em vez de reaproveitado.
     *
     * @param  array<string, array<string,mixed>>  $arestas
     * @param  array<string, string>  $renomeados
     * @return array<string, array<string,mixed>>
     */
    private function reapontarArestas(array $arestas, array $renomeados): array
    {
        if ($renomeados === []) {
            return $arestas;
        }

        $saida = [];

        foreach ($arestas as $aresta) {
            $aresta['de'] = $renomeados[$aresta['de']] ?? $aresta['de'];
            $aresta['para'] = $renomeados[$aresta['para']] ?? $aresta['para'];

            // Fusão que junta as duas pontas de uma linha deixaria um laço no próprio nó — "Pai
            // informado" saindo e chegando na mesma pessoa. A criação já se protege disso (o
            // parente com o CPF do próprio alvo é pulado); aqui é o mesmo cuidado depois que os
            // ids mudaram de dono.
            if ($aresta['de'] === $aresta['para']) {
                continue;
            }

            $aresta['id'] = 'e_'.$aresta['de'].'__'.$aresta['para'].'__'.$aresta['vinculo'];

            $saida[$aresta['id']] = $aresta;
        }

        return $saida;
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Utilidades
    // ─────────────────────────────────────────────────────────────────────────

    /** @param list<string> $docs */
    private function inDocumentos(string $coluna, array $docs): string
    {
        $placeholders = implode(',', array_fill(0, count($docs), '?'));

        return "regexp_replace(coalesce({$coluna}, ''), '\\D', '', 'g') in ({$placeholders})";
    }

    public function documentoValido(string $documento): bool
    {
        $doc = $this->digitos($documento);

        return (strlen($doc) === 11 && Cpf::valido($doc)) || (strlen($doc) === 14 && Cnpj::valido($doc));
    }

    /**
     * 🔴 Aceita NULO porque o alvo pode legitimamente não ter documento.
     *
     * A diligência aberta só pelo nome guarda `alvo_documento` nulo até a identidade ser resolvida
     * (ver `Investigacao::ALVO_NOME`). Exigir `string` aqui derrubou `/app/investigacao/{id}` em
     * 500 no dia em que a abertura por nome entrou: o quadro já sabia desenhar a raiz provisória,
     * mas o cabeçalho que a mostra formatava o documento inexistente.
     *
     * Sem dígitos não há documento, e "nenhum documento" formata-se como string VAZIA — nunca como
     * um CNPJ de zeros, que é o que `Cnpj::formatar('')` devolveria. Quem exibe decide o que dizer
     * no lugar do vazio.
     */
    public function documentoFormatado(?string $documento): string
    {
        if ($documento !== null && ($mascara = ParticipacaoSocietaria::normalizarMascara($documento))) {
            return $mascara;
        }

        $doc = $this->digitos($documento);

        if ($doc === '') {
            return '';
        }

        return strlen($doc) === 11 ? Cpf::formatar($doc) : Cnpj::formatar($doc);
    }

    private function digitos(?string $valor): string
    {
        return preg_replace('/\D/', '', (string) $valor) ?? '';
    }

    /**
     * A origem publica ISO (`2022-03-16`); a rede mostra `16/03/2022`. Sem isto o canvas exibia a
     * data crua em "desde", na ficha do sócio e no início de atividade da empresa.
     */
    private function data(mixed $valor): ?string
    {
        return DataBr::formatar($this->texto($valor));
    }

    /**
     * A placa em forma de LEITURA (`OOU-3291`), ou `null` quando o identificador do bem não é
     * placa nenhuma.
     *
     * O banco guarda a forma canônica sem hífen (`PatrimonioService::placaCanonica()`) porque ela
     * é a CHAVE que casa a descoberta com a confirmação — e chave não se formata. O hífen é do
     * padrão antigo e só existe para quem lê: `OOU3291` na tela lê como código de sistema.
     * Mercosul (`ABC1D23`) nunca teve hífen e sai como está. Chassi (17 caracteres) cai fora
     * daqui de propósito: quando a origem omite a placa, o identificador é o chassi, e desenhá-lo
     * dentro de uma placa seria inventar a placa que a fonte não devolveu.
     */
    private function placaExibicao(?string $placa): ?string
    {
        $bruto = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) $placa) ?? '');

        if (preg_match('/^[A-Z]{3}[0-9]{4}$/', $bruto) === 1) {
            return substr($bruto, 0, 3).'-'.substr($bruto, 3);
        }

        return preg_match('/^[A-Z]{3}[0-9][A-Z][0-9]{2}$/', $bruto) === 1 ? $bruto : null;
    }

    private function texto(mixed $valor): ?string
    {
        if (! is_string($valor) && ! is_numeric($valor)) {
            return null;
        }

        $texto = trim((string) $valor);

        return $texto === '' ? null : $texto;
    }
}
