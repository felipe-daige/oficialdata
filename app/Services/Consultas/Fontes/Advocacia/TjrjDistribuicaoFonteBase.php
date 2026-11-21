<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Captcha\TwoCaptcha;
use App\Services\Consultas\Contracts\Fonte;
use App\Services\Consultas\Contracts\FonteCoberturaAlvo;
use App\Services\Consultas\Contracts\FonteDocumentoVigente;
use App\Services\Consultas\Contracts\FonteDuasEtapas;
use App\Services\Consultas\Contracts\FonteEtapa2Processando;
use App\Services\Consultas\Tjrj\ComarcaCje;
use App\Support\CertidaoBadge;
use App\Support\DataBr;
use App\Support\Documento;
use App\Support\EmailPedidoCertidao;
use Illuminate\Support\Facades\Log;

/**
 * Certidões de distribuição do TJRJ pelo CJE — robô próprio, sem revenda por baixo.
 *
 * Substitui o caminho da vendida `certidao_tjrj` (`tribunal/tjrj/pedido-cert`), que está fora do ar
 * desde 2026-08-01 — remedido em 2026-09-14: `605`, `billable:false`, nada protocolado. A origem é
 * **gratuita por determinação do CNJ** e não pede cadastro, então o ciclo custa o token do captcha
 * e mais nada.
 *
 * ## Duas etapas, e a segunda é de graça
 *
 * A etapa 1 protocola (hCaptcha, ato no tribunal) e devolve o **número do requerimento**; a etapa 2
 * busca a certidão por esse número, sem captcha e quantas vezes for preciso. É o mesmo desenho do
 * `SajDistribuicaoDiretaFonteBase` — e é por isso que esta fonte NÃO é `FonteEntregaEmail`, ao
 * contrário do que a pendência #29 supunha: o CJE também manda por e-mail, mas o e-mail é o
 * segundo fio, não o caminho. Medido em 2026-09-17: `/visualizar` e `/baixar` aceitam só o número.
 *
 * 🔴 **É POR COMARCA, e isso decide a aplicabilidade.** A ficha de reconhecimento dizia "estadual";
 * o formulário desmente. {@see ComarcaCje} resolve a comarca pela sede do alvo — e quando não
 * resolve, a fonte fica INDISPONÍVEL **sem cobrar**, com o motivo escrito ANTES do débito
 * (`FonteCoberturaAlvo`). Chutar a comarca vizinha protocolaria um ato no lugar errado e devolveria
 * um "nada consta" de onde o alvo nunca teve processo.
 *
 * ⚠️ **RJ-only, e é recorte da ORIGEM.** O TJRJ só pesquisa as comarcas dele; empresa de outro
 * estado não tem comarca fluminense de sede. Alvo de fora fica fora da venda com o motivo dito.
 *
 * PF depende de `advocacia.fontes_pf_liberadas`, além do escopo e dos gates de execução.
 * O CJE atende pessoa física — o formulário do requerido tem data de nascimento e filiação, com a
 * escotilha "Não é possível informar" que esta fonte já usa para PJ. O ramo PF nunca foi exercido
 * contra a origem no reconhecimento inicial; liberação configurada não prova homologação. O gate é
 * `advocacia.fontes_pf_liberadas`, como o
 * `pge_sp_divida_ativa` e a família SAJ. Está declarado em `foraDeCobertura()`, que o comprador lê.
 *
 * 🔴 **O requerente é o PRÓPRIO consultado.** O CJE limita **10 requerimentos por dia por
 * REQUERENTE** (escrito na home) e avisa que o dado do requerente **sai impresso na certidão**. Com
 * a nossa PJ no campo, o 11º pedido de qualquer cliente seria recusado — o teto valeria para a
 * plataforma inteira. Com o consultado, ele vale por alvo e nunca morde. É também o que a revenda
 * já fazia (`nome` + `cnpj` do alvo) e o que a direta do TJSP faz. O e-mail continua nosso, em
 * sub-endereço único por pedido ({@see EmailPedidoCertidao}), que é o segundo fio até o documento.
 *
 * 🔴 **Preço é do PRODUTO, não do caminho.** `custoCreditos()` lê a chave da fonte; gratuidade é
 * decisão comercial e mora no plano (`fontes_inclusas`). Declarar 0 aqui daria a certidão de graça
 * a todo mundo, o plano de entrada inclusive — a mesma regra da `cnd_federal_direta`.
 */
abstract class TjrjDistribuicaoFonteBase implements Fonte, FonteCoberturaAlvo, FonteDocumentoVigente, FonteDuasEtapas, FonteEtapa2Processando
{
    /**
     * Competência no CJE, no ramo do INTERIOR: `CV` · `CR` · `AF` · `FC`.
     *
     * (`FE`, "Para Fim Especial", aparece no menu e NÃO é pedível: o seletor de finalidade volta
     * VAZIO nos dois ramos — medido em 2026-09-17.)
     */
    abstract protected function competencia(): string;

    /**
     * A mesma competência no ramo da CAPITAL, que normalmente é a do interior com o sufixo
     * `Capital`.
     *
     * 🔴 A fazendária foge do padrão, e errar é SILENCIOSO: lá `AFCapital` é a certidão de
     * **IMÓVEIS** e a de pessoa é `AFCapitalPessoa` — a escolha aparece numa tela a mais
     * (`/SelecionarTipo`, "Pessoa Física / Jurídica" × "Imóveis"). Postar `AFCapital` direto
     * atravessa o assistente até o Resumo sem reclamar, e entregaria a certidão errada.
     */
    protected function competenciaCapital(): string
    {
        return $this->competencia().'Capital';
    }

    /** Id da finalidade no `<select>` do ramo do INTERIOR — a lista muda com a competência. */
    abstract protected function finalidadeInterior(): string;

    /** Id da finalidade no ramo da CAPITAL, que tem lista própria (68 itens na cível, 3 na falência). */
    abstract protected function finalidadeCapital(): string;

    /** Como o card fala do que esta certidão pesquisa, em português. */
    abstract protected function objeto(): string;

    /** Regex da natureza que o PDF declara — confere que veio a certidão pedida. */
    abstract protected function natureza(): string;

    public function fornece(): array
    {
        return [$this->chave()];
    }

    public function provider(): string
    {
        return 'tjrj_certidoes';
    }

    public function slug(): string
    {
        return 'tjrj-certidoes/pedido';
    }

    public function slugPara(array $alvo): string
    {
        return $this->slug();
    }

    public function slugObter(array $alvo): string
    {
        return 'tjrj-certidoes/obter';
    }

    public function custoCreditos(): float
    {
        return (float) config('consultas.fontes.'.$this->chave(), 1.00);
    }

    /** Ver o ⚠️ de PF no docblock da classe: o ramo existe na origem e não foi exercido aqui. */
    public function aceitaPessoa(): array
    {
        return in_array($this->chave(), (array) config('advocacia.fontes_pf_liberadas', []), true)
            ? ['PF', 'PJ']
            : ['PJ'];
    }

    /**
     * Portal conhecido, caminho liberado e captcha configurado.
     *
     * O captcha entra em `pronta()` — e não só na etapa 1 — porque sem ele NENHUM requerimento é
     * protocolado: a fonte apareceria vendável para falhar em `retry` no job, depois de o cliente
     * ter escolhido. Fonte que não pode executar não se oferece.
     */
    public function pronta(): bool
    {
        return (string) config('consultas.providers.tjrj_certidoes.url', '') !== ''
            && in_array($this->chave(), (array) config('advocacia.fontes_publicas_liberadas', []), true)
            && app(TwoCaptcha::class)->configurado();
    }

    public function aplicavelPara(array $alvo): bool
    {
        return in_array($this->ehPf($alvo) ? 'PF' : 'PJ', $this->aceitaPessoa(), true)
            && $this->nomeDe($alvo) !== ''
            && ComarcaCje::de($alvo) !== null;
    }

    public function motivoIndisponivel(array $alvo): string
    {
        if ($this->ehPf($alvo) && ! in_array('PF', $this->aceitaPessoa(), true)) {
            return 'A certidão do TJRJ para pessoa física não está liberada nesta conta.';
        }

        if ($this->nomeDe($alvo) === '') {
            return 'O CJE exige o nome/razão social do consultado — indisponível no cadastro deste documento.';
        }

        return $this->foraDoMapa($alvo);
    }

    /**
     * O que o comprador precisa saber ANTES de pagar: esta certidão cobre UMA comarca, e a do alvo
     * precisa ser resolvível.
     *
     * Devolve `null` quando ainda não dá para saber (município desconhecido no preview) — "não sei"
     * nunca vira aviso, pelo contrato do `FonteCoberturaAlvo`.
     */
    public function foraDeCobertura(array $alvo): ?string
    {
        if ($this->ehPf($alvo) && ! in_array('PF', $this->aceitaPessoa(), true)) {
            return $this->motivoIndisponivel($alvo);
        }

        $uf = strtoupper(trim((string) ($alvo['uf'] ?? '')));
        $municipio = trim((string) ($alvo['municipio'] ?? ''));

        // 🔴 Para CPF, "não sei" é "sei que não". O "não sei" do contrato existe porque o job ainda
        // enriquece o alvo — e para CNPJ enriquece mesmo: o cadastral grátis da Receita traz o
        // município da sede antes da certidão rodar. Para pessoa física não existe esse passo, e
        // 98% dos CPFs do cadastro não têm município (medido em 2026-09-17): calar aqui deixava o
        // cliente escolher, esperar e receber INDISPONÍVEL. O aviso diz onde resolver.
        if ($this->ehPf($alvo) && ($uf === '' || $municipio === '')) {
            return 'O TJRJ emite a certidão por COMARCA, e não sabemos o domicílio desta pessoa. '
                .'Informe a UF (RJ) e o município em "Onde consultar" para a certidão ser pedida.';
        }

        if ($uf === '' || ($uf === 'RJ' && $municipio === '')) {
            return null;
        }

        return ComarcaCje::de($alvo) === null ? $this->foraDoMapa($alvo) : null;
    }

    /**
     * Por que o alvo está fora do mapa de comarcas — falando de SEDE para empresa e de DOMICÍLIO
     * para pessoa, porque é isso que o endereço do cadastro significa em cada caso.
     */
    private function foraDoMapa(array $alvo): string
    {
        $pf = $this->ehPf($alvo);
        $municipio = trim((string) ($alvo['municipio'] ?? ''));

        if (strtoupper(trim((string) ($alvo['uf'] ?? ''))) !== 'RJ' && ! ($pf && trim((string) ($alvo['uf'] ?? '')) === '')) {
            return $pf
                ? 'A certidão do TJRJ cobre as comarcas do Rio de Janeiro — o cadastro desta pessoa não tem domicílio no estado.'
                : 'A certidão do TJRJ cobre as comarcas do Rio de Janeiro — esta empresa tem sede em outro estado.';
        }

        if ($municipio === '') {
            return 'O TJRJ emite a certidão por COMARCA, e o cadastro '.($pf ? 'desta pessoa' : 'desta empresa')
                .' não tem o município '.($pf ? 'do domicílio' : 'da sede').'. A consulta não é feita e nada é cobrado.'
                .($pf ? ' Informe o município em "Onde consultar" para pedir a certidão.' : '');
        }

        return 'O TJRJ emite a certidão por COMARCA, e o município '.($pf ? 'do domicílio desta pessoa' : 'da sede desta empresa')
            .' ('.$municipio.') não foi reconhecido em nenhuma das comarcas do tribunal. A consulta não é feita e nada é cobrado.';
    }

    public function params(array $alvo): array
    {
        $comarca = ComarcaCje::de($alvo);

        return [
            'competencia' => $this->competencia(),
            'competencia_capital' => $this->competenciaCapital(),
            'ramo' => $comarca?->ramo,
            'comarca' => $comarca?->comarca,
            'comarca_id' => $comarca?->id,
            // 🔴 Quem decide a lista é a COMARCA, não o ramo: Niterói e Campos entram pela porta
            // própria e usam as finalidades do INTERIOR (ver `ComarcaCje::usaFinalidadeDaCapital()`).
            'finalidade' => $comarca?->usaFinalidadeDaCapital()
                ? $this->finalidadeCapital()
                : $this->finalidadeInterior(),
            // ⚠️ Texto simples: a origem recusou "art. 69 II Lei 14.133/2021" (volta à tela sem
            // recado) e aceitou a palavra sozinha. Medido em 2026-09-17.
            'complemento' => (string) config('advocacia.tjrj.complemento_finalidade', 'Auditoria'),
            'tipo_pessoa' => $this->ehPf($alvo) ? 'PF' : 'PJ',
            'documento' => $this->documentoDe($alvo),
            'nome' => $this->nomeDe($alvo),
            'email' => EmailPedidoCertidao::gerar(),
        ] + ($this->ehPf($alvo) ? $this->identificacaoPf($alvo) : []);
    }

    /**
     * Nascimento e filiação da PF, só quando o cadastro os tem.
     *
     * Medido em 2026-09-17 nos dois ramos: o CJE aceita pessoa física só com nome e CPF, marcando
     * "Não é possível informar" nos outros campos. Eles vão quando existem porque a própria tela
     * avisa que *"para uma busca precisa, os dados informados precisam ser completos e exatos"* — e
     * a busca é POR SEMELHANÇA, então dado a mais é homônimo a menos. Nunca se inventa: campo
     * ausente segue como "não informado", que é a via que o tribunal oferece.
     *
     * @return array<string, string>
     */
    private function identificacaoPf(array $alvo): array
    {
        $nascimento = DataBr::parse(trim((string) ($alvo['birthdate'] ?? $alvo['data_nascimento'] ?? '')));

        return array_filter([
            'data_nascimento' => $nascimento?->format('d/m/Y') ?? '',
            'nome_mae' => trim((string) ($alvo['nome_mae'] ?? '')),
            'nome_pai' => trim((string) ($alvo['nome_pai'] ?? '')),
        ], fn (string $valor) => $valor !== '');
    }

    /** Etapa 1 aceita: requerimento protocolado, certidão ainda não emitida. */
    public function normalizar(array $raw, string $status = 'sucesso'): array
    {
        if ($status === 'sucesso') {
            $dados = (array) ($raw['data'][0] ?? []);

            return $this->bloco([
                'status' => CertidaoBadge::STATUS_EM_ANDAMENTO,
                'certidao_codigo' => $this->texto($dados['numero_requerimento'] ?? null) ?: null,
                'emissao_data' => null,
                'data_validade' => null,
                'mensagem' => 'Certidão solicitada ao TJRJ, que declara emitir em até 8 dias. '
                    .'Você será avisado quando a certidão estiver disponível.',
            ]);
        }

        if ($status === 'nao_aplicavel') {
            return $this->bloco([
                'status' => 'INDISPONIVEL',
                'mensagem' => $raw['_motivo'] ?? 'Certidão não solicitada ao TJRJ.',
            ]);
        }

        // retry/fatal: a mensagem do erro vai para a trilha de erro do job.
        return [];
    }

    public function extrairCorrelacao(array $data): array
    {
        $numero = $this->texto($data['numero_requerimento'] ?? null);

        if ($numero === '') {
            return [];
        }

        $correlacao = ['numero_requerimento' => $numero];
        $email = strtolower($this->texto($data['email_envio'] ?? null));

        return $email !== '' ? $correlacao + ['email_envio' => $email] : $correlacao;
    }

    public function paramsObter(array $alvo, array $correlacao): array
    {
        return [
            'numero_requerimento' => (string) ($correlacao['numero_requerimento'] ?? ''),
            'documento' => $this->documentoDe($alvo),
        ];
    }

    /**
     * 🔴 Só "nada consta" lido no PDF, na natureza pedida e em nome do documento pedido, é veredito
     * NEGATIVO. Qualquer outra leitura entrega o documento como INDETERMINADO, com o PDF anexo.
     *
     * E **nunca** se afirma "Positiva" por ausência de frase: enquanto nenhuma certidão positiva
     * deste tribunal tiver sido aberta, `nada_consta === false` é leitura POSITIVA explícita do
     * texto (o extrator só devolve `false` quando casa frase de ocorrência), e `null` — que é o que
     * um PDF ilegível produz — cai no indeterminado. É a lição do `certidao_tcu` e do
     * [[feedback-flag-nada-consta-mente]].
     */
    public function mapearObter(array $data): array
    {
        $numero = $this->texto($data['numero_requerimento'] ?? null);
        $nadaConsta = $data['nada_consta'] ?? null;
        $temPdf = $this->texto($data['comprovante_bytes_base64'] ?? null) !== '';

        if (! $temPdf && ! is_bool($nadaConsta)) {
            return ['pronta' => false, 'bloco' => []];
        }

        $divergencia = $this->divergencia($data);

        if ($divergencia !== null) {
            Log::error('tjrj: certidão entregue não confere com o pedido', [
                'fonte' => $this->chave(), 'requerimento' => $numero, 'motivo' => $divergencia,
            ]);
        }

        $negativa = $divergencia === null && $nadaConsta === true;
        $positiva = $divergencia === null && $nadaConsta === false;

        return [
            'pronta' => true,
            'bloco' => [
                'status' => match (true) {
                    $negativa => 'Negativa',
                    $positiva => 'Positiva',
                    default => 'INDETERMINADO',
                },
                'nada_consta' => $negativa ? true : ($positiva ? false : null),
                'certidao_codigo' => $this->texto($data['certidao_codigo'] ?? null) ?: ($numero ?: null),
                'emissao_data' => $data['emissao_data'] ?? null,
                'data_validade' => $this->validadeDe($data),
                'comprovante' => null,
                'comprovante_bytes_base64' => $data['comprovante_bytes_base64'] ?? null,
                'mensagem' => $divergencia ?? $this->mensagem($negativa, $positiva, $data),
            ],
        ];
    }

    /**
     * A etapa 2 ainda não tem o que entregar — o requerimento existe e a certidão não saiu.
     *
     * O CJE responde *"A sua busca não encontrou resultados"* nos DOIS casos: número inexistente e
     * requerimento ainda em processamento. Indistinguíveis por construção, então vale a leitura que
     * não joga fora um documento pago: reconferir. Quem encerra é `maxVerificacoes()`, e conferir é
     * gratuito aqui — ao contrário da revenda, em que cada `obter` era uma chamada paga.
     */
    public function etapa2AindaProcessando(array $raw): bool
    {
        return array_filter((array) ($raw['errors'] ?? [])) !== [];
    }

    /**
     * 🟢 Medido em 2026-09-17: a certidão do requerimento `2026.6932155.102-1` já estava pronta
     * MINUTOS depois do protocolo, e não nos 8 dias que o portal declara. A primeira conferência é
     * cedo porque conferir aqui é gratuito — o custo de perguntar antes da hora é zero, e o de
     * perguntar tarde é o cliente esperando por um documento que já existe.
     */
    public function prazoInicialMinutos(): int
    {
        return (int) config('advocacia.tjrj_direta.prazo_inicial_min', 10);
    }

    public function intervaloVerificacaoMinutos(int $tentativa): int
    {
        $escala = (array) config('advocacia.tjrj_direta.intervalos_min', [30, 120, 360, 720, 1440]);
        $idx = max(0, min($tentativa - 1, count($escala) - 1));

        return (int) ($escala[$idx] ?? 1440);
    }

    /**
     * O portal declara "até 8 dias" para emitir. O teto cobre essa janela com folga porque a
     * conferência é GRATUITA — o limite existe para o pedido não ficar em aberto para sempre, não
     * para poupar chamada paga.
     */
    public function maxVerificacoes(): int
    {
        return (int) config('advocacia.tjrj_direta.max_verificacoes', 12);
    }

    public function documentoComVigencia(): bool
    {
        return true;
    }

    public function blocoCertidao(array $bloco): array
    {
        return $bloco;
    }

    /**
     * O que o card diz, por veredito.
     *
     * A COMARCA e o PERÍODO entram na frase porque são o recorte do documento, e o cliente lê o
     * card antes do PDF: "nada consta" sem dizer ONDE e DESDE QUANDO é a metade que engana. Os dois
     * saem do próprio documento (`Comarca da Capital`, `14/09/2006 a 14/09/2026`), nunca do pedido.
     */
    private function mensagem(bool $negativa, bool $positiva, array $data): string
    {
        // "Comarca DA Capital" é como o tribunal a chama; as do interior levam "de". Sem isto o
        // card dizia "na Comarca de Capital".
        $comarca = $this->texto($data['comarca'] ?? null);
        $onde = match (true) {
            $comarca === '' => ' na comarca pesquisada',
            (bool) preg_match('/^(capital)$/iu', $comarca) => ' na Comarca da Capital',
            (bool) preg_match('/^d[aeo]s?\s/iu', $comarca) => ' na Comarca '.$comarca,
            default => ' na Comarca de '.$comarca,
        };
        $periodo = $this->texto($data['periodo'] ?? null);
        $quando = $periodo !== '' ? ", no período de {$periodo}" : '';

        if ($negativa) {
            return 'O TJRJ certificou que NADA CONSTA de distribuição de '.$this->objeto()
                .' contra a parte'.$onde.$quando.'.';
        }

        if ($positiva) {
            return 'O TJRJ certificou que CONSTA distribuição de '.$this->objeto().' contra a parte'
                .$onde.$quando.'. Os feitos estão no documento anexo.';
        }

        return 'O TJRJ entregou a certidão, mas o texto não pôde ser lido com segurança. O resultado '
            .'é indeterminado — leia o documento anexo, que traz o teor completo.';
    }

    /**
     * A validade que a ORIGEM publica na tela de conferência; na falta dela, emissão + os 90 dias
     * que o documento declara.
     *
     * A ordem importa: a data do tribunal é o que o cliente vê se conferir no portal, e recalcular
     * por cima dela criaria duas verdades para o mesmo documento.
     */
    private function validadeDe(array $data): ?string
    {
        $daOrigem = $this->texto($data['data_validade'] ?? null);

        if ($daOrigem !== '') {
            return $daOrigem;
        }

        $dias = $data['validade_dias'] ?? null;
        $emissao = DataBr::parse($this->texto($data['emissao_data'] ?? null));

        return is_numeric($dias) && $emissao !== null
            ? $emissao->addDays((int) $dias)->format('d/m/Y')
            : null;
    }

    /** O que desautoriza ler o documento como veredito deste produto, ou null quando confere. */
    private function divergencia(array $data): ?string
    {
        $natureza = $this->texto($data['natureza'] ?? null);

        // Natureza ilegível NÃO acusa divergência — seria trocar um erro por outro. O documento
        // segue como INDETERMINADO pelo caminho normal, porque `nada_consta` também não terá sido
        // lido num PDF que não se conseguiu ler.
        if ($natureza !== '' && preg_match($this->natureza(), $natureza) !== 1) {
            return 'O TJRJ devolveu uma certidão de outra natureza ('.$natureza.'). Ela não vale como '
                .'a certidão pedida, e por isso não é apresentada como resultado.';
        }

        $naCertidao = $this->texto($data['documento_certidao'] ?? null);
        $consultado = $this->texto($data['documento_consultado'] ?? null);

        return $naCertidao !== '' && $consultado !== '' && $naCertidao !== $consultado
            ? 'O TJRJ devolveu uma certidão em nome de outro documento. Ela não é apresentada como resultado.'
            : null;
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
        return Documento::normalizar((string) ($alvo['documento'] ?? $alvo['cnpj'] ?? $alvo['cpf'] ?? ''));
    }

    private function nomeDe(array $alvo): string
    {
        return trim((string) ($this->ehPf($alvo) ? ($alvo['nome'] ?? '') : ($alvo['razao_social'] ?? '')));
    }

    private function texto(mixed $valor): string
    {
        return is_scalar($valor) ? trim((string) $valor) : '';
    }

    /** @return array<string, mixed> */
    private function bloco(array $dados): array
    {
        return [$this->chave() => $dados, 'consultas_realizadas' => [$this->chave()]];
    }
}
