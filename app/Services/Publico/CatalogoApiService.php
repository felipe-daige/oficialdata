<?php

namespace App\Services\Publico;

use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Consultas\Contracts\Fonte;
use App\Services\Consultas\Contracts\FonteBloqueioReembolsavel;
use App\Services\Consultas\Contracts\FonteCodigoNoPdf;
use App\Services\Consultas\Contracts\FonteComDiagnostico;
use App\Services\Consultas\Contracts\FonteDuasEtapas;
use App\Services\Consultas\Contracts\FonteEntregaEmail;
use App\Services\Consultas\Contracts\FonteEntregaEmHorasUteis;
use App\Services\Consultas\Contracts\FonteEsperaCurta;
use App\Services\Consultas\Contracts\FonteNaoIdempotente;
use App\Services\Consultas\Contracts\FontePaginada;
use App\Services\Consultas\Contracts\FontePrecoDinamico;
use App\Services\Consultas\Contracts\FonteProvedorComFila;
use App\Services\Consultas\Contracts\FonteVendaBloqueada;
use App\Services\Consultas\FonteRegistry;
use App\Support\EscopoConsulta;
use App\Support\EsferaFonte;

/**
 * Catálogo público das consultas, apresentado como CONTRATO DE INTEGRAÇÃO (`/apis`).
 *
 * 🔴 **Não é uma segunda vitrine.** Tudo o que decide "existe / está disponível / quanto custa"
 * vem de {@see CatalogoFontesAvulsas::grupos()}, que é o mesmo gate que a venda usa. Duplicar a
 * regra aqui reproduziria o defeito da Fase 7 do playbook de RPA: o chip da vitrine anunciava
 * 3.567 cartórios contando por um critério, e `precoPara()` recusava a venda por outro — 212
 * cartórios anunciados e impesquisáveis.
 *
 * O que ESTE serviço acrescenta é só o que a página de integração precisa e a vitrine não usa:
 * site oficial do órgão, de onde o dado vem (própria × revendida), o comportamento declarado pelos
 * marcadores de borda, os parâmetros de entrada e o catálogo de códigos de retorno.
 *
 * Spec do que uma fonte deve declarar para ser vendável por API:
 * `docs/plataforma/rpa/contrato-fonte-comercial.md`.
 */
class CatalogoApiService
{
    /**
     * Estado de INTEGRAÇÃO, que é diferente do estado de VENDA.
     *
     * 🔴 Hoje nenhuma fonte é integrável: `routes/api.php` tem 3 rotas (health + 2 webhooks do
     * Mercado Pago) e nenhuma de consulta. Anunciar "disponível por API" seria vender porta que
     * não existe — exatamente o que a Fase 7 do playbook proíbe. Enquanto a API não sobe, uma
     * fonte vendável hoje pela tela é `previsto`, e a página diz isso na cara.
     */
    public const API_PREVISTO = 'previsto';

    public const API_INDISPONIVEL = 'indisponivel';

    /**
     * Marcadores de borda traduzidos em CLÁUSULA DE CONTRATO — o que o integrador precisa saber
     * antes de escrever a primeira linha, não depois de o primeiro pedido se comportar diferente
     * do esperado.
     *
     * Cada um destes nasceu de um incidente com valor em reais (ver o docblock de cada interface
     * em `app/Services/Consultas/Contracts/`). A doc da InfoSimples não publica nenhum deles.
     *
     * @var array<class-string, array{rotulo: string, texto: string, nivel: string}>
     */
    private const COMPORTAMENTO = [
        FonteEsperaCurta::class => [
            'rotulo' => 'Resposta em minutos',
            'nivel' => 'atencao',
            'texto' => 'Aceita o pedido na hora e responde em minutos de relógio. A integração recebe um protocolo e acompanha até o resultado fechar.',
        ],
        FonteEntregaEmHorasUteis::class => [
            'rotulo' => 'Prazo em horas úteis',
            'nivel' => 'atencao',
            'texto' => 'O prazo é contado em hora ÚTIL de expediente do órgão, não em hora de relógio. Pedido feito às 18h de sexta não avança no fim de semana.',
        ],
        FonteEntregaEmail::class => [
            'rotulo' => 'Entrega por e-mail',
            'nivel' => 'atencao',
            'texto' => 'A segunda etapa chega por e-mail na nossa caixa de sistema e é conciliada com o pedido. Não existe endpoint de polling nesta origem.',
        ],
        FonteDuasEtapas::class => [
            'rotulo' => 'Duas etapas',
            'nivel' => 'atencao',
            'texto' => 'A primeira etapa protocola o pedido e devolve o número; a segunda obtém o documento depois, em dias úteis.',
        ],
        FonteNaoIdempotente::class => [
            'rotulo' => 'Repetir cobra de novo',
            'nivel' => 'critico',
            'texto' => 'Um pedido novo pode protocolar um ato e debitar emolumento. O ato já praticado não estorna. Cada POST sem identificador opcional inicia uma consulta nova. Acompanhe o protocolo por GET; se a resposta se perder, confira o histórico antes de reenviar.',
        ],
        FontePrecoDinamico::class => [
            'rotulo' => 'Preço varia por alvo',
            'nivel' => 'critico',
            'texto' => 'O preço depende do alvo (emolumento fixado por lei estadual e variável por município). O valor anunciado é o piso: orce antes de chamar.',
        ],
        FonteVendaBloqueada::class => [
            'rotulo' => 'Recusa antes de cobrar',
            'nivel' => 'info',
            'texto' => 'Quando a origem recusaria o pedido — por exemplo, um pedido anterior da mesma matrícula ainda vigente —, a resposta vem antes de qualquer cobrança, dizendo quando libera.',
        ],
        FonteBloqueioReembolsavel::class => [
            'rotulo' => 'Bloqueio estornado',
            'nivel' => 'info',
            'texto' => 'Se a origem bloquear sem entregar nada, o valor é estornado, mesmo quando o provedor fatura a chamada.',
        ],
        FonteProvedorComFila::class => [
            'rotulo' => 'Saldo na origem',
            'nivel' => 'info',
            'texto' => 'O custo sai de um saldo pré-pago nosso na origem. Sem caixa, o pedido fica represado e avisado — nunca falha como se o problema fosse seu.',
        ],
        FontePaginada::class => [
            'rotulo' => 'Resposta paginada',
            'nivel' => 'info',
            'texto' => 'A origem devolve em páginas. A primeira vem sempre; as demais são pedidas sob demanda e cada uma é uma chamada cobrada.',
        ],
        FonteCodigoNoPdf::class => [
            'rotulo' => 'Código de autenticidade',
            'nivel' => 'info',
            'texto' => 'O documento entregue carrega um código que prova sua autenticidade, e ele volta no corpo da resposta — não só dentro do PDF.',
        ],
        FonteComDiagnostico::class => [
            'rotulo' => 'Códigos reinterpretados',
            'nivel' => 'info',
            'texto' => 'Esta fonte reinterpreta pelo menos um código de retorno: o mesmo número significa coisas diferentes em origens diferentes.',
        ],
    ];

    public function __construct(
        private readonly CatalogoFontesAvulsas $catalogo,
        private readonly FonteRegistry $registry,
    ) {}

    /**
     * Catálogo agrupado e enriquecido. `$tipoPessoa` filtra por PF/PJ como na vitrine.
     *
     * @return array<string, array{label: string, fontes: list<array<string, mixed>>}>
     */
    public function grupos(?string $tipoPessoa = null): array
    {
        $out = [];
        foreach ($this->catalogo->grupos($tipoPessoa) as $chaveGrupo => $grupo) {
            $fontes = [];
            foreach ($grupo['fontes'] as $fonte) {
                if (! EsferaFonte::publicavel($fonte['chave'])) {
                    continue;
                }
                $fontes[] = $this->enriquecer($fonte, $chaveGrupo, (string) $grupo['label']);
            }
            if ($fontes === []) {
                continue;
            }
            $out[$chaveGrupo] = ['label' => $grupo['label'], 'fontes' => $fontes];
        }

        return $out;
    }

    /** Lista plana, para busca e para a contagem do topo. @return list<array<string, mixed>> */
    public function todas(?string $tipoPessoa = null): array
    {
        $out = [];
        foreach ($this->grupos($tipoPessoa) as $grupo) {
            foreach ($grupo['fontes'] as $fonte) {
                $out[] = $fonte;
            }
        }

        return $out;
    }

    /** Uma fonte pela chave, ou null quando ela não está publicada. @return array<string, mixed>|null */
    public function fonte(string $chave): ?array
    {
        foreach ($this->todas() as $fonte) {
            if ($fonte['chave'] === $chave || ($fonte['slug_publico'] ?? null) === $chave) {
                return $fonte;
            }
        }

        return null;
    }

    /**
     * Contagens do topo da página.
     *
     * 🔴 **Derivam da mesma lista que a página renderiza**, nunca de uma contagem paralela. A
     * manchete que conta por um critério e o gate que vende por outro é o defeito da Fase 7.
     *
     * @return array{total: int, disponiveis: int, orgaos: int, integraveis: int}
     */
    public function resumo(?string $tipoPessoa = null): array
    {
        $fontes = $this->todas($tipoPessoa);
        $orgaos = [];
        $disponiveis = 0;
        $integraveis = 0;

        foreach ($fontes as $fonte) {
            if (filled($fonte['orgao_nome'])) {
                $orgaos[$fonte['orgao_nome']] = true;
            }
            if ($fonte['estado'] === 'disponivel') {
                $disponiveis++;
            }
            if ($fonte['api_estado'] !== self::API_INDISPONIVEL) {
                $integraveis++;
            }
        }

        return [
            'total' => count($fontes),
            'disponiveis' => $disponiveis,
            'orgaos' => count($orgaos),
            'integraveis' => $integraveis,
        ];
    }

    /**
     * Catálogo de códigos de retorno, com a REGRA DE DINHEIRO junto — que é o que falta na doc de
     * quem só publica a lista. Deriva de `config('consultas.codigos')`, o mesmo mapa que o motor
     * usa para classificar em produção.
     *
     * @return list<array{classe: string, codigos: list<int>, significa: string, estorna: string, retenta: string}>
     */
    public function codigos(): array
    {
        $mapa = (array) config('consultas.codigos', []);
        $descricao = [
            'sucesso' => ['A origem respondeu e entregou.', '—', '—'],
            'nao_encontrado' => ['A origem respondeu: nada consta para este alvo.', 'Não', 'Não'],
            'indeterminado' => ['A origem não conseguiu emitir pela internet. Não é irregularidade.', 'Não', 'Não'],
            'erro_participante' => ['A origem recusou os DADOS do pedido.', 'Não', 'Sim'],
            'retry' => ['Instabilidade momentânea da origem ou do transporte.', 'Sim', 'Sim'],
            'fatal' => ['Defeito de integração — nosso, não seu.', 'Sim', 'Não'],
        ];

        $out = [];
        foreach ($descricao as $classe => [$significa, $estorna, $retenta]) {
            $codigos = array_values(array_map('intval', (array) ($mapa[$classe] ?? [])));
            if ($codigos === []) {
                continue;
            }
            sort($codigos);
            $out[] = [
                'classe' => $classe,
                'codigos' => $codigos,
                'significa' => $significa,
                'estorna' => $estorna,
                'retenta' => $retenta,
            ];
        }

        return $out;
    }

    /** Códigos que não se curam sozinhos: abrem o breaker e viram falha conclusiva na hora. @return list<int> */
    public function codigosPermanentes(): array
    {
        return array_values(array_map('intval', (array) config('consultas.saude.codigos_permanentes', [])));
    }

    /**
     * @param  array<string, mixed>  $fonte
     * @return array<string, mixed>
     */
    private function enriquecer(array $fonte, string $chaveGrupo, string $labelGrupo): array
    {
        $chave = (string) $fonte['chave'];
        $fonte['slug_publico'] = \App\Support\RegistroImoveisApresentacao::slug($chave);
        $classe = $this->registry->get($chave);

        $fonte['grupo'] = $chaveGrupo;
        $fonte['grupo_label'] = $labelGrupo;
        // `/apis` mostra o símbolo do ONR no Registro de Imóveis, como a referência da API
        // (12/11/2026). A vitrine logada segue com a marca sem logo de `CatalogoFontesAvulsas`.
        if (\App\Support\RegistroImoveisApresentacao::fonte($chave)) {
            $fonte['orgao_logo'] = \App\Support\RegistroImoveisApresentacao::marcaApi()['logo'];
        }
        $fonte['orgao_site'] = $this->siteOrgao($chave);
        $fonte['origem'] = $this->origem($classe);
        $fonte['comportamento'] = $this->comportamento($classe);
        $fonte['parametros'] = $this->parametros($chave, $fonte);
        $fonte['api_estado'] = $classe === null || ! $classe->pronta()
            ? self::API_INDISPONIVEL
            : self::API_PREVISTO;

        return $fonte;
    }

    private function siteOrgao(string $chave): ?string
    {
        if (\App\Support\RegistroImoveisApresentacao::fonte($chave)) {
            return null;
        }

        $chaveMarca = config("orgaos.por_fonte.{$chave}");
        if (! is_string($chaveMarca)) {
            return null;
        }

        $site = config("orgaos.marcas.{$chaveMarca}.site");

        return is_string($site) && $site !== '' ? $site : null;
    }

    /**
     * De onde o dado vem. Fonte sem classe ainda não tem procedência definida — devolve null e a
     * página omite, em vez de chutar.
     *
     * 🔴 **A tabela de rótulos saiu daqui em 10/11/2026.** Ela vive em
     * {@see \App\Support\ProcedenciaFonte}, porque o catálogo do portal (`api_docs.index`)
     * passou a mostrar o mesmo selo e uma segunda lista divergiria no primeiro provider novo —
     * com a página de uma fonte dizendo "parceiro de integração" e o cartão da MESMA fonte no
     * portal dizendo "integração própria".
     *
     * @return array{chave: string, label: string, externo: bool, selo: ?string, aviso: ?string}|null
     */
    private function origem(?Fonte $classe): ?array
    {
        if ($classe === null) {
            return null;
        }

        // Sem `canal`: esta página é a vitrine da TELA, e o caminho liberado na tela não é
        // necessariamente o da API (a `cnd_estadual` de MG sai por SEFAZ nossa pela API e por
        // revenda pela tela). Sem `uf` também: o cartão é um só para todas as UFs, então vale o
        // pior caminho — a mesma regra que `FaixaPrecoApi` usa para precificar sem alvo.
        return \App\Support\ProcedenciaFonte::deInstancia($classe);
    }

    /**
     * Cláusulas de comportamento desta fonte, lidas dos marcadores que a classe implementa.
     *
     * 🔴 Lê por `instanceof`, nunca por lista paralela: fonte nova que implemente um marcador
     * aparece documentada sem ninguém lembrar de declará-la em lugar nenhum.
     *
     * @return list<array{rotulo: string, texto: string, nivel: string}>
     */
    private function comportamento(?Fonte $classe): array
    {
        if ($classe === null) {
            return [];
        }

        $out = [];
        foreach (self::COMPORTAMENTO as $contrato => $clausula) {
            if ($classe instanceof $contrato) {
                $out[] = $clausula;
            }
        }

        // `critico` primeiro: o que muda a decisão de integrar não pode ficar embaixo do que é
        // só informativo.
        $ordem = ['critico' => 0, 'atencao' => 1, 'info' => 2];
        usort($out, fn ($a, $b) => ($ordem[$a['nivel']] ?? 9) <=> ($ordem[$b['nivel']] ?? 9));

        return $out;
    }

    /**
     * Parâmetros de entrada da fonte, no formato da doc: nome, obrigatoriedade e o que é.
     *
     * @param  array<string, mixed>  $fonte
     * @return list<array{nome: string, obrigatorio: bool, descricao: string}>
     */
    private function parametros(string $chave, array $fonte): array
    {
        $tipos = (array) ($fonte['tipos_pessoa'] ?: $fonte['tipos_pessoa_planejados']);
        $aceitaPf = in_array('PF', $tipos, true);
        $aceitaPj = in_array('PJ', $tipos, true);

        $out = [];
        if ($aceitaPf && $aceitaPj) {
            $out[] = ['nome' => 'cpf_cnpj', 'obrigatorio' => true, 'descricao' => 'CPF (11 dígitos) ou CNPJ (14 dígitos) do alvo.'];
        } elseif ($aceitaPf) {
            $out[] = ['nome' => 'cpf', 'obrigatorio' => true, 'descricao' => 'CPF do alvo, 11 dígitos.'];
        } elseif ($aceitaPj) {
            $out[] = ['nome' => 'cnpj', 'obrigatorio' => true, 'descricao' => 'CNPJ do alvo, 14 dígitos.'];
        }

        foreach (EscopoConsulta::campos($chave) as $campo) {
            // `match` e não if/else: com dois campos o ternário já era frágil, e um terceiro
            // (a comarca) caía calado no ramo do município — o catálogo publicaria o parâmetro
            // errado, que é contrato com cliente de API.
            $out[] = match ($campo) {
                EscopoConsulta::CAMPO_UF => ['nome' => 'uf', 'obrigatorio' => true, 'descricao' => 'Sigla da UF onde consultar. A cobertura varia por estado.'],
                EscopoConsulta::CAMPO_MUNICIPIO => ['nome' => 'municipio', 'obrigatorio' => true, 'descricao' => 'Município onde consultar. A cobertura varia por cidade.'],
                EscopoConsulta::CAMPO_COMARCA => ['nome' => 'comarca', 'obrigatorio' => true, 'descricao' => 'Comarca do TJMG onde a certidão é emitida — são 298, e a certidão vale só para a comarca pedida.'],
                default => ['nome' => $campo, 'obrigatorio' => true, 'descricao' => 'Escopo territorial exigido por esta origem.'],
            };
        }

        foreach ((array) config("advocacia.requisitos_alvo.{$chave}", []) as $extra) {
            $out[] = [
                'nome' => (string) $extra,
                'obrigatorio' => true,
                'descricao' => self::DESCRICAO_PARAMETRO[(string) $extra] ?? 'Identificador exigido por esta origem.',
            ];
        }

        foreach ((array) config("advocacia.requisitos_pf.{$chave}", []) as $extra) {
            $out[] = [
                'nome' => (string) $extra,
                'obrigatorio' => false,
                'descricao' => (self::DESCRICAO_PARAMETRO[(string) $extra] ?? 'Dado adicional do alvo.').' Exigido quando o alvo é pessoa física.',
            ];
        }

        return $out;
    }

    /**
     * Textos dos parâmetros que não são CPF/CNPJ — os 19 nomes distintos que hoje aparecem em
     * `advocacia.requisitos_alvo` e `advocacia.requisitos_pf`. Chave ausente cai no genérico, e é
     * assim que um parâmetro novo entra sem quebrar a página: aparece documentado de forma vaga
     * até alguém escrever a frase.
     */
    private const DESCRICAO_PARAMETRO = [
        'ano' => 'Ano-base da consulta.',
        'birthdate' => 'Data de nascimento do alvo.',
        'car' => 'Número de inscrição do imóvel no Cadastro Ambiental Rural (CAR).',
        'cib' => 'Código do Imóvel na base CAFIR da Receita Federal (CIB).',
        'codigo_imovel' => 'Código do imóvel na base da origem.',
        'genero' => 'Gênero do alvo, quando a origem o exige para desambiguar homônimos.',
        'imovel_cartorio' => 'Cartório de registro de imóveis onde a matrícula está registrada.',
        'imovel_matricula' => 'Número da matrícula do imóvel.',
        'imovel_municipio' => 'Município do imóvel.',
        'imovel_uf' => 'UF do imóvel.',
        'municipio_sede' => 'Município da sede do alvo.',
        'nirf' => 'Número do Imóvel na Receita Federal (NIRF).',
        'nome' => 'Nome completo do alvo, como consta no documento.',
        'nome_mae' => 'Nome completo da mãe do alvo.',
        'nome_pai' => 'Nome completo do pai do alvo.',
        'sql' => 'Número do SQL do imóvel na Prefeitura de São Paulo (11 dígitos).',
        'uf' => 'Sigla da UF onde consultar.',
        'uf_nascimento' => 'UF de nascimento do alvo.',
        'uf_sede' => 'UF da sede do alvo.',
    ];
}
