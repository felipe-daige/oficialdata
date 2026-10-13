<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Captcha\CapSolver;
use App\Services\Consultas\Contracts\FonteCertidaoDireta;
use App\Services\Consultas\Contracts\FonteDocumentoVigente;
use App\Services\Consultas\Contracts\FonteEtapa2Processando;
use App\Support\CertidaoBadge;
use App\Support\DataBr;
use App\Support\Documento;
use App\Support\EmailPedidoCertidao;
use Illuminate\Support\Facades\Log;

/**
 * Certidões de distribuição pelo SAJ lido POR NÓS — caminho de execução das vendidas que hoje saem
 * pela revenda (pendência #21). Serve qualquer tribunal que rode o SAJ: TJSP e TJMS estão medidos
 * e usam os MESMOS endpoints, com chave de captcha própria e códigos de modelo próprios.
 *
 * O cliente compra `certidao_tjsp_falencias`; quem troca a instância é o `CaminhoDiretoResolver`,
 * e o par volta a ser UM card pelo `CAMINHOS_DIRETOS` do presenter. Mesmo desenho da
 * `cnd_federal_direta`.
 *
 * ## Dois gates, porque as duas etapas não estão igualmente provadas
 *
 * - **Conferência (etapa 2)** — `pronta()`, liberada em `advocacia.fontes_publicas_liberadas`. É
 *   leitura idempotente de pedido que já existe: baixou 5 certidões reais por HTTP em 2026-09-11,
 *   inclusive pedidos protocolados pela REVENDA, com md5 idêntico ao que ela entregava. Ligada, o
 *   motor confere por aqui todo pedido da família, venha o protocolo de onde vier.
 * - **Protocolo (etapa 1)** — `protocoloPronto()`, que exige ainda
 *   `consultas.providers.saj_certidoes.protocolo_direto`. Cada envio é ato jurídico em nome do
 *   consultado, e o token de captcha de produção sai do CapSolver, que o tribunal ainda não viu:
 *   até o primeiro smoke com PDF aberto, o protocolo continua na vendida.
 *
 * ## PF: o que o TRIBUNAL exige, modelo a modelo
 *
 * `consultarCamposPorModeloSelecionado.do?cdModelo=N` publica a obrigatoriedade por modelo, de
 * graça e sem captcha — é a fonte de `camposPfDoModelo()`, e por isso este caminho NÃO herda as
 * exigências da revenda (o `606` de "gênero em toda PF" é validação DELA; o tribunal só o exige
 * nos modelos criminais). Cada filha declara o seu mapa, e ele governa as duas pontas: o que
 * torna a fonte aplicável e o que vai no corpo do pedido.
 *
 * 🔴 **Campo que o modelo não declara NUNCA é enviado**, mesmo que o cadastro o tenha. Medido em
 * 2026-09-11 no `validarDataNascimento.do` (grátis): mandar `dtNascimento` nos modelos 58, 54 e
 * 52 faz o tribunal recusar com `500` — *"Nascidos antes de 01/01/1968 só poderão solicitar
 * Certidão diretamente no Fórum."* — para todo alvo nascido antes de 1968. Os modelos criminais
 * (6, 94), que DECLARAM o campo, aceitam qualquer data. A revenda manda filiação e nascimento
 * "quando existem, em qualquer modelo"; aqui isso derrubaria a certidão cível de metade dos alvos.
 *
 * 🔴 **RG preenchido com o CPF não é processado** — está escrito na orientação da própria tela.
 * Quem só tem CIN vai com a expressão literal `DECLARA NÃO POSSUIR RG`, que é a via que o
 * tribunal publica; o número do CPF nunca entra nesse campo.
 *
 * ⚠️ **PF nasce atrás de `advocacia.fontes_pf_liberadas`**, como toda fonte cujo ramo PF existe no
 * código e nunca foi exercido contra a origem (mesmo gate do `pge_sp_divida_ativa`): sem a chave
 * da direta na lista, `aceitaPessoa()` devolve só PJ e o CPF continua saindo pela vendida.
 * A conferência não tem essa limitação: número, data e CPF bastam, medido no pedido 99947821.
 *
 * 🔴 **Preço é do PRODUTO.** `custoCreditos()` lê a MESMA env da vendida. Zero aqui daria a certidão
 * de graça a todo plano, o de entrada inclusive. Gratuidade é decisão comercial e mora no plano.
 */
abstract class SajDistribuicaoDiretaFonteBase implements FonteCertidaoDireta, FonteDocumentoVigente, FonteEtapa2Processando
{
    /**
     * A expressão que o TJSP manda escrever no campo RG de quem só tem a CIN — publicada na
     * orientação de `abrirCadastro.do`, palavra por palavra.
     */
    private const SEM_RG = 'DECLARA NÃO POSSUIR RG';

    /** Os dois gêneros que o rádio `entity.flGenero` oferece. */
    private const GENEROS = ['M' => 'M', 'MASCULINO' => 'M', 'F' => 'F', 'FEMININO' => 'F'];

    /** @var array<string, string> e-mail gerado em `params()`, por documento — ver a vendida */
    private array $emailPorDocumento = [];

    /** Sigla do tribunal no portal e no slug (`tjsp`, `tjms`). */
    abstract protected function tribunal(): string;

    /** Código do modelo NO TRIBUNAL, lido do `<select>` de `abrirCadastro.do` (não é o da revenda). */
    abstract protected function modelo(): string;

    /**
     * Início dos registros que ESTA certidão pesquisa, como o PDF escreve. É o que confere que o
     * tribunal devolveu a natureza pedida — a vendida não tinha como.
     *
     * `null` enquanto nenhum PDF daquele tribunal foi aberto: inventar a frase faria TODA certidão
     * dele voltar INDETERMINADO. A conferência de natureza entra quando o primeiro PDF real chegar.
     */
    protected function natureza(): ?string
    {
        return null;
    }

    public function fornece(): array
    {
        return [$this->chave()];
    }

    public function provider(): string
    {
        return 'saj_certidoes';
    }

    public function slug(): string
    {
        return 'saj-certidoes/'.$this->tribunal().'/pedido';
    }

    public function slugPara(array $alvo): string
    {
        return $this->slug();
    }

    public function slugObter(array $alvo): string
    {
        return 'saj-certidoes/'.$this->tribunal().'/obter';
    }

    /**
     * ⚠️ Default R$ 1,00 desde 2026-09-18: é o preço ÚNICO de toda certidão de tribunal. Era 2.00,
     * e um default silencioso cobrava o dobro da vitrine em quem não tivesse linha em
     * `consultas.fontes` — foi o que aconteceu com as três do TJAL.
     */
    public function custoCreditos(): float
    {
        return (float) config('consultas.fontes.'.$this->chave(), 1.00);
    }

    /**
     * O que ESTE modelo aceita, cruzado com o que já foi exercido contra a origem.
     *
     * PJ sai direto porque foi provado (pedidos 100280308 no TJSP e 10678723 no TJMS). PF depende
     * de o modelo aceitá-la E de a chave estar em `advocacia.fontes_pf_liberadas` — o mesmo gate do
     * `pge_sp_divida_ativa`, que existe para não vender um ramo apenas teórico. Modelo que só
     * existe para PF (o 54, inventários) devolve lista VAZIA enquanto o gate não abre, e aí o
     * `CaminhoDiretoResolver` deixa o pedido com a vendida.
     */
    public function aceitaPessoa(): array
    {
        $tipos = $this->modeloAceitaPj() ? ['PJ'] : [];

        if ($this->modeloAceitaPf() && in_array($this->chave(), (array) config('advocacia.fontes_pf_liberadas', []), true)) {
            array_unshift($tipos, 'PF');
        }

        return $tipos;
    }

    /**
     * Campos que ESTE modelo declara para PF, na grafia do NOSSO alvo => se são obrigatórios.
     *
     * Lido de `consultarCamposPorModeloSelecionado.do?cdModelo=N`, que o tribunal publica de graça.
     * Governa as duas pontas: o que falta barra a fonte (sem cobrar), e o que não está aqui nunca
     * é enviado — ver o `500` do nascimento nos modelos não-criminais, no docblock da classe.
     *
     * @return array<string, bool>
     */
    protected function camposPfDoModelo(): array
    {
        return [];
    }

    /** O modelo existe para PF? Todos os do TJSP existem; o TJMS vendido é PJ-only por recorte. */
    protected function modeloAceitaPf(): bool
    {
        return false;
    }

    /** O modelo existe para PJ? O 54 (inventários) é o único medido como PF-only. */
    protected function modeloAceitaPj(): bool
    {
        return true;
    }

    /** Conferência por aqui: portal conhecido e caminho liberado. */
    public function pronta(): bool
    {
        return (string) config('consultas.providers.saj_certidoes.portais.'.$this->tribunal(), '') !== ''
            && in_array($this->chave(), (array) config('advocacia.fontes_publicas_liberadas', []), true);
    }

    /**
     * O PEDIDO está configurado para sair por aqui? Só config, sem rede nem solver: quem pergunta é
     * `CustoFonte`, de dentro do laço do catálogo. Ligado, a fonte de ciclo não tem mais chamada
     * paga na revenda (o protocolo saiu dela em 2026-09-11).
     */
    public function protocoloDiretoConfigurado(): bool
    {
        return (bool) config('consultas.providers.saj_certidoes.protocolo_direto', false)
            && filled(config('advocacia.email_solicitante'));
    }

    /** Protocolo por aqui: tudo o que a conferência exige, mais a chave própria e o captcha. */
    public function protocoloPronto(): bool
    {
        return $this->pronta()
            && (bool) config('consultas.providers.saj_certidoes.protocolo_direto', false)
            && filled(config('advocacia.email_solicitante'))
            && app(CapSolver::class)->configurado();
    }

    public function aplicavelPara(array $alvo): bool
    {
        return filled(config('advocacia.email_solicitante'))
            && $this->dentroDoEscopoDeUf($alvo)
            && in_array($this->ehPf($alvo) ? 'PF' : 'PJ', $this->aceitaPessoa(), true)
            && $this->nomeDe($alvo) !== ''
            && ($this->ehPf($alvo) ? $this->faltandoPf($alvo) === [] : true);
    }

    /**
     * O alvo é de um estado que este tribunal distribui?
     *
     * 🔴 Lê o CATÁLOGO (`uf_escopo` + `uf_escopo_bloqueia`), nunca um `if` por fonte. Até
     * 2026-09-18 as quatro do SAJ direto (TJAL × 3, TJMS) declaravam o bloqueio na vitrine e
     * nenhuma o exercia: a tela prometia "não roda para eles, e não é cobrada" e a consulta saía
     * assim mesmo — chamada billable por uma certidão que não cobre o alvo, porque o tribunal só
     * distribui no próprio estado. A JUCESP tinha o gate escrito à mão, e foi a única a cumprir.
     *
     * ⚠️ **UF ausente também recusa.** Sem saber o estado não há como prometer cobertura, e
     * chutar erra justamente no caso caro: o pedido de 2 etapas cobra antes de o erro aparecer.
     * Quem não declara `uf_escopo_bloqueia` segue sem gate — o escopo vira só aviso na tela.
     */
    protected function dentroDoEscopoDeUf(array $alvo): bool
    {
        $meta = (array) config('advocacia.catalogo_fontes.'.$this->chave(), []);

        if (empty($meta['uf_escopo_bloqueia'])) {
            return true;
        }

        return in_array(strtoupper(trim((string) ($alvo['uf'] ?? ''))), (array) ($meta['uf_escopo'] ?? []), true);
    }

    /**
     * O que falta ao alvo PF, em português, para o tribunal aceitar o pedido.
     *
     * A lista sai do que o MODELO declara obrigatório — não do que a revenda exige. É por isso que
     * a cível direta protocola PF sem gênero, enquanto a vendida recusaria: o `606` de gênero é
     * validação da revenda, e o tribunal só o pede nos modelos criminais.
     *
     * @return list<string>
     */
    protected function faltandoPf(array $alvo): array
    {
        $rotulos = [
            'rg' => 'o RG (ou a expedição da CIN)',
            'genero' => 'o gênero',
            'nome_mae' => 'o nome da mãe',
            'nome_pai' => 'o nome do pai',
            'birthdate' => 'a data de nascimento',
        ];

        $faltando = [];

        foreach ($this->camposPfDoModelo() as $campo => $obrigatorio) {
            if ($obrigatorio && $this->valorPf($campo, $alvo) === '') {
                $faltando[] = $rotulos[$campo] ?? $campo;
            }
        }

        return $faltando;
    }

    public function motivoIndisponivel(array $alvo): string
    {
        $sigla = strtoupper($this->tribunal());

        if (! $this->dentroDoEscopoDeUf($alvo)) {
            $ufs = implode('/', (array) config('advocacia.catalogo_fontes.'.$this->chave().'.uf_escopo', []));
            $uf = strtoupper(trim((string) ($alvo['uf'] ?? '')));

            return $uf === ''
                ? "O {$sigla} só distribui processo em {$ufs}, e a UF da sede não veio no cadastro deste alvo. Nada foi cobrado."
                : "O {$sigla} só distribui processo em {$ufs}, e este alvo é de {$uf} — a certidão não cobriria os processos dele. Nada foi cobrado.";
        }

        if (! $this->ehPf($alvo)) {
            return $this->modeloAceitaPj()
                ? "O {$sigla} exige a razão social do consultado — indisponível no cadastro deste CNPJ."
                : "Esta certidão do {$sigla} só existe para pessoa física.";
        }

        if (! $this->modeloAceitaPf()) {
            return "Esta certidão do {$sigla} só existe para pessoa jurídica.";
        }

        if (! in_array('PF', $this->aceitaPessoa(), true)) {
            return "O pedido direto ao {$sigla} ainda não foi provado para pessoa física.";
        }

        if ($this->nomeDe($alvo) === '') {
            return "O {$sigla} exige o nome completo do consultado — indisponível no cadastro deste CPF.";
        }

        return "Para certidão de pessoa física o {$sigla} exige ".implode(' e ', $this->faltandoPf($alvo))
            .' do consultado — complete o cadastro deste CPF.';
    }

    public function params(array $alvo): array
    {
        $params = [
            'modelo' => $this->modelo(),
            'tipo_pessoa' => $this->ehPf($alvo) ? 'PF' : 'PJ',
            'documento' => $this->documentoDe($alvo),
            'nome' => $this->nomeDe($alvo),
            'email' => $this->emailDoPedido($alvo),
        ];

        if (! $this->ehPf($alvo)) {
            return $params;
        }

        // 🔴 Só o que o MODELO declara, e só quando temos o valor. Campo fora do mapa não vai nem
        // quando o cadastro o tem: é o que impede o `500` do nascimento na cível/falências.
        foreach (array_keys($this->camposPfDoModelo()) as $campo) {
            $valor = $this->valorPf($campo, $alvo);

            if ($valor !== '') {
                $params[$campo] = $valor;
            }
        }

        return $params;
    }

    /** Valor de um campo de PF na grafia que o pedido usa; '' quando o cadastro não o tem. */
    private function valorPf(string $campo, array $alvo): string
    {
        return match ($campo) {
            'rg' => $this->identidade($alvo),
            'genero' => $this->genero($alvo),
            'birthdate' => $this->dataIso(trim((string) ($alvo['birthdate'] ?? ''))),
            'estado_civil' => $this->codigoEstadoCivil($alvo),
            'nacionalidade_codigo' => $this->codigoNacionalidade($alvo),
            default => trim((string) ($alvo[$campo] ?? '')),
        };
    }

    /**
     * Estado civil no CÓDIGO do portal, traduzido do rótulo que o cadastro guarda.
     *
     * 🔴 A tabela é POR TRIBUNAL e não dá para compartilhar: no TJAL "Divorciado" é `5` e no TJSP
     * é `5` também, mas o TJSP tem 11 opções (com dois "Solteiro", `1` e `8`) onde o TJAL tem 8, e
     * `8` no TJAL é "União Estável". Mandar o código do vizinho declararia outro estado civil da
     * pessoa no pedido.
     *
     * Rótulo que não está na tabela devolve '' — e aí `aplicavelPara()` recusa o alvo dizendo que
     * falta o campo, em vez de protocolar um dado errado sobre alguém.
     */
    protected function codigoEstadoCivil(array $alvo): string
    {
        $rotulo = trim((string) ($alvo['estado_civil'] ?? ''));

        if ($rotulo === '') {
            return '';
        }

        $ascii = @iconv('UTF-8', 'ASCII//TRANSLIT', $rotulo);
        $chave = mb_strtolower(trim($ascii !== false ? $ascii : $rotulo));

        return (string) ($this->codigosEstadoCivil()[$chave] ?? '');
    }

    /** Nacionalidade no código do portal, pela mesma razão e com o mesmo cuidado do estado civil. */
    protected function codigoNacionalidade(array $alvo): string
    {
        $rotulo = trim((string) ($alvo['nacionalidade'] ?? ''));

        if ($rotulo === '') {
            return '';
        }

        $ascii = @iconv('UTF-8', 'ASCII//TRANSLIT', $rotulo);
        $chave = mb_strtolower(trim($ascii !== false ? $ascii : $rotulo));

        return (string) ($this->codigosNacionalidade()[$chave] ?? '');
    }

    /** Rótulo (sem acento, minúsculo) => código do portal. Vazio quando o tribunal não pede. */
    protected function codigosNacionalidade(): array
    {
        return [];
    }

    /** Rótulo (sem acento, minúsculo) => código do portal. Vazio quando o tribunal não pede. */
    protected function codigosEstadoCivil(): array
    {
        return [];
    }

    /**
     * O que vai no campo RG da tela. Um ramo só, na ordem do cadastro.
     *
     * 🔴 A orientação da própria tela diz: *"Não serão processadas as análises de pedidos que
     * tiverem o campo RG preenchido com o número do CPF."* Quem só tem CIN vai com a expressão
     * literal que o tribunal publica — derivar o número do CPF aqui jogaria o pedido fora depois
     * de protocolado, que é o pior desfecho possível (ato feito, certidão nenhuma).
     *
     * ⚠️ O cadastro guarda o RG em DOIS campos (`rg` e `rg_digito`, ambos só dígitos — ver
     * `ConsultaController`), porque é assim que o atestado da SSP-SP os pede. A tela do TJSP tem UM
     * campo de texto de 25 posições (`formato="25"`), então os dois são recompostos aqui, com o
     * hífen que separa número e dígito na grafia usual do documento.
     */
    private function identidade(array $alvo): string
    {
        $numero = $this->digitos($alvo['rg'] ?? '');
        $digito = $this->digitos($alvo['rg_digito'] ?? '');

        if ($numero !== '') {
            return mb_substr($digito !== '' ? "{$numero}-{$digito}" : $numero, 0, 25);
        }

        return trim((string) ($alvo['cin_expedicao'] ?? '')) !== '' ? self::SEM_RG : '';
    }

    private function digitos(mixed $valor): string
    {
        return (string) preg_replace('/\D/', '', (string) $valor);
    }

    /** Gênero na grafia da origem (`M`/`F`); '' quando o cadastro não diz — nunca chuta. */
    private function genero(array $alvo): string
    {
        $bruto = trim((string) ($alvo['genero'] ?? ''));

        if ($bruto === '') {
            return '';
        }

        $ascii = @iconv('UTF-8', 'ASCII//TRANSLIT', $bruto);

        return self::GENEROS[mb_strtoupper(trim($ascii !== false ? $ascii : $bruto))] ?? '';
    }

    public function normalizar(array $raw, string $status = 'sucesso'): array
    {
        if ($status === 'sucesso') {
            $dados = (array) ($raw['data'][0] ?? []);

            return $this->bloco([
                'status' => CertidaoBadge::STATUS_EM_ANDAMENTO,
                'certidao_codigo' => $this->texto($dados['numero_pedido'] ?? null) ?: null,
                'emissao_data' => null,
                'data_validade' => null,
                // O prazo é o que a tela de resultado DESTE tribunal imprime — ver `prazoDeclaradoDias()`.
                'mensagem' => $this->mensagemPedidoAceito(),
            ]);
        }

        if ($status === 'nao_aplicavel') {
            return $this->bloco([
                'status' => 'INDISPONIVEL',
                'mensagem' => $raw['_motivo'] ?? 'Certidão não solicitada ao TJSP.',
            ]);
        }

        // retry/fatal: a mensagem do erro vai para a trilha de erro do job.
        return [];
    }

    public function extrairCorrelacao(array $data): array
    {
        $numero = $this->texto($data['numero_pedido'] ?? null);
        $dataPedido = $this->dataIso($this->texto($data['pedido_data'] ?? null));

        if ($numero === '' || $dataPedido === '') {
            return [];
        }

        $correlacao = ['numero_pedido' => $numero, 'pedido_data' => $dataPedido];
        $email = strtolower($this->texto($data['email_envio'] ?? null));

        return $email !== '' ? $correlacao + ['email_envio' => $email] : $correlacao;
    }

    public function paramsObter(array $alvo, array $correlacao): array
    {
        $documento = $this->documentoDe($alvo);

        return [Documento::ehCpf($documento) ? 'cpf' : 'cnpj' => $documento]
            + [
                'numero_pedido' => (string) ($correlacao['numero_pedido'] ?? ''),
                'pedido_data' => $this->dataIso((string) ($correlacao['pedido_data'] ?? '')),
            ];
    }

    /**
     * 🔴 Só "NADA CONSTAR" da natureza pedida, em nome do documento pedido, é veredito. Qualquer
     * outra leitura entrega o PDF como INDETERMINADO — nunca "Positiva", porque nenhuma certidão
     * positiva do SAJ foi vista, e nunca o veredito de uma certidão que não é a comprada.
     */
    public function mapearObter(array $data): array
    {
        $codigo = $this->texto($data['certidao_codigo'] ?? null);
        $nadaConsta = $data['nada_consta'] ?? null;

        if ($codigo === '' && ! is_bool($nadaConsta)) {
            return ['pronta' => false, 'bloco' => []];
        }

        $divergencia = $this->divergencia($data);

        if ($divergencia !== null) {
            Log::error('saj: certidão entregue não confere com o pedido', [
                'fonte' => $this->chave(), 'certidao' => $codigo, 'motivo' => $divergencia,
            ]);
        }

        $negativa = $divergencia === null && $nadaConsta === true;
        $registros = $this->texto($data['registros'] ?? null);
        $dataBase = $this->texto($data['data_base'] ?? null);

        return [
            'pronta' => true,
            'bloco' => [
                'status' => $negativa ? 'Negativa' : 'INDETERMINADO',
                'nada_consta' => $negativa,
                'certidao_codigo' => $codigo !== '' ? $codigo : null,
                'emissao_data' => $data['emissao_data'] ?? null,
                // Só a validade que o DOCUMENTO declara (o TJMS imprime 30 dias; o TJSP, nenhuma).
                'data_validade' => $this->validadeDe($data),
                'comprovante' => null,
                'comprovante_bytes_base64' => $data['comprovante_bytes_base64'] ?? null,
                'mensagem' => $divergencia
                    ?? ($negativa
                        ? trim('Pesquisou: '.$registros.($dataBase !== '' ? ", com dados do tribunal até {$dataBase}." : '.'))
                        : 'O TJSP emitiu a certidão, mas o texto não traz "NADA CONSTAR". O resultado '
                          .'é indeterminado — leia o documento anexo, que pode listar feitos.'),
            ],
        ];
    }

    /**
     * O SAJ distingue os dois recados: *"Certidão em processamento, tente novamente mais tarde."*
     * enquanto não libera (pedido 100280308, 2026-09-11) e *"Pedido não encontrado…"* com número ou
     * data errados. Os dois viram nova conferência porque conferir é GRATUITO e o motor só grava
     * número e data lidos da própria tela do tribunal; o teto de `maxVerificacoes()` encerra.
     */
    public function etapa2AindaProcessando(array $raw): bool
    {
        return array_filter((array) ($raw['errors'] ?? [])) !== [];
    }

    public function prazoInicialMinutos(): int
    {
        return (int) config($this->configBackoff().'.prazo_inicial_min', 30);
    }

    public function intervaloVerificacaoMinutos(int $tentativa): int
    {
        $escala = (array) config($this->configBackoff().'.intervalos_min', [30, 60, 240, 720, 1440]);
        $idx = max(0, min($tentativa - 1, count($escala) - 1));

        return (int) ($escala[$idx] ?? 1440);
    }

    public function maxVerificacoes(): int
    {
        return (int) config($this->configBackoff().'.max_verificacoes', 10);
    }

    /**
     * O prazo que a tela de resultado do tribunal IMPRIME, ou `null` quando ela não declara.
     *
     * Nunca inventar: o TJMS imprime "Prazo máximo para liberação da Certidão  dias." com o número em
     * branco (protocolo 10678723, 2026-09-11), e prometer prazo ali seria SLA de terceiro inventado.
     */
    protected function prazoDeclaradoDias(): ?int
    {
        return null;
    }

    private function mensagemPedidoAceito(): string
    {
        $sigla = strtoupper($this->tribunal());
        $prazo = $this->prazoDeclaradoDias();

        return $prazo !== null
            ? "Certidão solicitada ao {$sigla}, que declara liberar em até {$prazo} dias. "
                .'Você será avisado quando a certidão estiver disponível.'
            : "Certidão solicitada ao {$sigla}. O tribunal não informa prazo de emissão; "
                .'você será avisado quando a certidão estiver disponível.';
    }

    /** Bloco de config do ritmo de conferência DESTE tribunal. */
    protected function configBackoff(): string
    {
        return 'advocacia.'.$this->tribunal().'_distribuicao_direta';
    }

    public function documentoComVigencia(): bool
    {
        return true;
    }

    public function blocoCertidao(array $bloco): array
    {
        return $bloco;
    }

    /** Emissão + os dias que o documento declara, ou null quando ele não declara validade. */
    private function validadeDe(array $data): ?string
    {
        $dias = $data['validade_dias'] ?? null;
        $emissao = DataBr::parse($this->texto($data['emissao_data'] ?? null));

        return is_numeric($dias) && $emissao !== null
            ? $emissao->addDays((int) $dias)->format('d/m/Y')
            : null;
    }

    /** O que desautoriza ler o PDF como veredito deste produto, ou null quando confere. */
    private function divergencia(array $data): ?string
    {
        $registros = $this->texto($data['registros'] ?? null);
        // 🔴 Duas frases dizem a natureza, e cada tribunal usa uma. O TJSP/TJMS a escrevem no
        // cabeçalho dos registros pesquisados; o TJAL escreve "feitos do Estado de Alagoas" nos
        // TRÊS modelos e só separa cível de criminal em "a pesquisa acima refere-se a …".
        // Conferir só a primeira deixaria passar receber criminal tendo pedido cível.
        $refereSe = $this->texto($data['refere_se'] ?? null);
        $natureza = $this->natureza();
        $declaradas = array_values(array_filter([$registros, $refereSe], fn ($f) => $f !== ''));

        // Natureza ilegível NÃO acusa divergência: seria trocar um erro por outro. Tribunal sem
        // padrão medido também não — ver `natureza()`.
        if ($natureza !== null
            && $declaradas !== []
            && ! array_filter($declaradas, fn ($f) => preg_match($natureza, $f) === 1)) {
            $sigla = strtoupper($this->tribunal());

            return "O {$sigla} devolveu uma certidão de outra natureza (".implode(' · ', $declaradas).'). '
                .'Ela não vale como a certidão pedida, e por isso não é apresentada como resultado.';
        }

        $naCertidao = $this->texto($data['documento_certidao'] ?? null);
        $consultado = $this->texto($data['documento_consultado'] ?? null);

        if ($naCertidao !== '' && $consultado !== '' && $naCertidao !== $consultado) {
            return 'O TJSP devolveu uma certidão em nome de outro documento. Ela não é apresentada como resultado.';
        }

        return null;
    }

    /** @return array<string, mixed> */
    private function bloco(array $dados): array
    {
        return [$this->chave() => $dados, 'consultas_realizadas' => [$this->chave()]];
    }

    private function emailDoPedido(array $alvo): string
    {
        return $this->emailPorDocumento[$this->documentoDe($alvo)] = EmailPedidoCertidao::gerar();
    }

    /** O DOCUMENTO manda quando existe — o alvo da etapa 2 pode chegar sem `tipo_pessoa` confiável. */
    private function ehPf(array $alvo): bool
    {
        $documento = $this->documentoDe($alvo);

        return $documento !== ''
            ? Documento::ehCpf($documento)
            : strtoupper((string) ($alvo['tipo_pessoa'] ?? 'PJ')) === 'PF';
    }

    private function documentoDe(array $alvo): string
    {
        return Documento::normalizar((string) ($alvo['documento'] ?? $alvo['cpf'] ?? $alvo['cnpj'] ?? ''));
    }

    private function nomeDe(array $alvo): string
    {
        return trim((string) ($this->ehPf($alvo) ? ($alvo['nome'] ?? '') : ($alvo['razao_social'] ?? '')));
    }

    /** `d/m/Y` vira ISO; ISO passa direto. `Carbon::parse` leria `10/09/2026` como m/d/Y. */
    private function dataIso(string $data): string
    {
        $data = trim($data);

        if ($data === '' || preg_match('/^\d{4}-\d{2}-\d{2}$/', $data)) {
            return $data;
        }

        return DataBr::parse($data)?->format('Y-m-d') ?? '';
    }

    private function texto(mixed $valor): string
    {
        return is_scalar($valor) ? trim((string) $valor) : '';
    }
}
