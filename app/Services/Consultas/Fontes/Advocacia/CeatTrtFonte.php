<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Fontes\FonteCertidaoInfoSimples;

/**
 * CEAT — Certidão Eletrônica de Ações Trabalhistas do TRT da REGIÃO do alvo.
 * ≠ CNDT (TST): a CNDT atesta débitos; a CEAT lista AÇÕES em andamento na região.
 * Slug dinâmico `tribunal/trt{n}/ceat`, resolvido pela UF do alvo (o cadastro roda antes e
 * injeta UF e município autoritativos da RFB).
 *
 * SP é o ÚNICO estado com dois TRTs e por isso resolve por MUNICÍPIO, não por UF: a 2ª Região
 * cobre 46 municípios (Grande São Paulo + Ibiúna + Baixada Santista, menos Mongaguá, Itanhaém e
 * Peruíbe) e a 15ª Região cobre os outros 599 — todo o interior, incluindo Ribeirão Preto,
 * Campinas, Sorocaba e São José dos Campos. Mandar o CNPJ do interior pro TRT2 devolve uma
 * negativa FALSA (o tribunal não enxerga os processos da outra região), então sem município a
 * fonte fica INDISPONÍVEL em vez de chutar.
 */
class CeatTrtFonte extends FonteCertidaoInfoSimples
{
    /** UF → nº do TRT regional. SP fica de fora: resolve por município (ver SP_TRT2_MUNICIPIOS). */
    public const UF_TRT = [
        'RJ' => 1, 'MG' => 3, 'RS' => 4, 'BA' => 5, 'PE' => 6, 'CE' => 7,
        'PA' => 8, 'AP' => 8, 'PR' => 9, 'DF' => 10, 'TO' => 10, 'AM' => 11, 'RR' => 11,
        'SC' => 12, 'PB' => 13, 'RO' => 14, 'AC' => 14, 'MA' => 16, 'ES' => 17, 'GO' => 18,
        'AL' => 19, 'SE' => 20, 'RN' => 21, 'PI' => 22, 'MT' => 23, 'MS' => 24,
    ];

    /**
     * Os 46 municípios da jurisdição do TRT2 (forma canônica de `normalizarCidade`). Qualquer
     * outro município de SP é TRT15/Campinas. Fonte: jurisdição oficial do TRT-2 (Grande SP +
     * Ibiúna + Baixada Santista exceto Mongaguá/Itanhaém/Peruíbe).
     */
    public const SP_TRT2_MUNICIPIOS = [
        'aruja', 'barueri', 'bertioga', 'biritiba-mirim', 'caieiras', 'cajamar', 'carapicuiba',
        'cotia', 'cubatao', 'diadema', 'embu-das-artes', 'embu-guacu', 'ferraz-de-vasconcelos',
        'francisco-morato', 'franco-da-rocha', 'guararema', 'guaruja', 'guarulhos', 'ibiuna',
        'itapecerica-da-serra', 'itapevi', 'itaquaquecetuba', 'jandira', 'juquitiba', 'mairipora',
        'maua', 'mogi-das-cruzes', 'osasco', 'pirapora-do-bom-jesus', 'poa', 'praia-grande',
        'ribeirao-pires', 'rio-grande-da-serra', 'salesopolis', 'santa-isabel',
        'santana-de-parnaiba', 'santo-andre', 'santos', 'sao-bernardo-do-campo',
        'sao-caetano-do-sul', 'sao-lourenco-da-serra', 'sao-paulo', 'sao-vicente', 'suzano',
        'taboao-da-serra', 'vargem-grande-paulista',
    ];

    /**
     * Os mesmos 46 municípios do TRT2 com acento e caixa, para EXIBIR na vitrine e no status —
     * `SP_TRT2_MUNICIPIOS` continua sendo a forma canônica que decide o roteamento. Duas listas
     * porque a canônica não tem como voltar a "São Bernardo do Campo" a partir de
     * "sao-bernardo-do-campo". O teste `CeatTrtFonteCoberturaTest` trava as duas juntas:
     * `normalizarCidade` de cada nome daqui tem de reproduzir a lista canônica, na mesma ordem.
     */
    private const SP_TRT2_NOMES = [
        'Arujá', 'Barueri', 'Bertioga', 'Biritiba Mirim', 'Caieiras', 'Cajamar', 'Carapicuíba',
        'Cotia', 'Cubatão', 'Diadema', 'Embu das Artes', 'Embu-Guaçu', 'Ferraz de Vasconcelos',
        'Francisco Morato', 'Franco da Rocha', 'Guararema', 'Guarujá', 'Guarulhos', 'Ibiúna',
        'Itapecerica da Serra', 'Itapevi', 'Itaquaquecetuba', 'Jandira', 'Juquitiba', 'Mairiporã',
        'Mauá', 'Mogi das Cruzes', 'Osasco', 'Pirapora do Bom Jesus', 'Poá', 'Praia Grande',
        'Ribeirão Pires', 'Rio Grande da Serra', 'Salesópolis', 'Santa Isabel',
        'Santana de Parnaíba', 'Santo André', 'Santos', 'São Bernardo do Campo',
        'São Caetano do Sul', 'São Lourenço da Serra', 'São Paulo', 'São Vicente', 'Suzano',
        'Taboão da Serra', 'Vargem Grande Paulista',
    ];

    /** Nome por extenso da UF — a vitrine é procurada por "Bahia", não por "BA". */
    private const UF_NOME = [
        'AC' => 'Acre', 'AL' => 'Alagoas', 'AM' => 'Amazonas', 'AP' => 'Amapá', 'BA' => 'Bahia',
        'CE' => 'Ceará', 'DF' => 'Distrito Federal', 'ES' => 'Espírito Santo', 'GO' => 'Goiás',
        'MA' => 'Maranhão', 'MG' => 'Minas Gerais', 'MS' => 'Mato Grosso do Sul',
        'MT' => 'Mato Grosso', 'PA' => 'Pará', 'PB' => 'Paraíba', 'PE' => 'Pernambuco',
        'PI' => 'Piauí', 'PR' => 'Paraná', 'RJ' => 'Rio de Janeiro', 'RN' => 'Rio Grande do Norte',
        'RO' => 'Rondônia', 'RR' => 'Roraima', 'RS' => 'Rio Grande do Sul', 'SC' => 'Santa Catarina',
        'SE' => 'Sergipe', 'SP' => 'São Paulo', 'TO' => 'Tocantins',
    ];

    /** TRT cujo endpoint de CEAT foge do padrão `tribunal/trt{n}/ceat`. */
    private const SLUG_EXCECAO = [6 => 'tribunal/trt6/certidao'];

    /** TRT sem endpoint de CEAT na InfoSimples (o TRT22/PI só publica consulta processual). */
    private const SEM_CEAT = [22];

    /**
     * TRTs cujo CEAT aceita **UM SÓ** identificador entre `nome`, `cpf` e `cnpj`. Mandar `nome`
     * junto com o documento não devolve certidão: devolve `607` BILLABLE.
     *
     * 🔴 MEDIDO TRÊS VEZES, mesma frase exata da origem, R$ 0,24 cada:
     *   2026-08-18 13:00:45 · `tribunal/trt23/ceat` · CNPJ 01725820000103
     *   2026-08-31 19:46:27 · `tribunal/trt23/ceat` · CNPJ 31827187000125 (lote 478, cliente pagante)
     *   2026-09-10 13:34:38 · `tribunal/trt12/ceat` · CPF final 9943, Palhoça/SC (lote 622, idem)
     *   errors: ["Apenas um dos parâmetros deve ser informado: 'nome', 'cpf' ou 'cnpj'."]
     *   code_message: "Parâmetro(s) inválido(s).: cnpj, nome." (no TRT12, "cpf, nome.")
     *
     * Não é a CEAT que está quebrada — são ESTES TRTs. No mesmo período o TRT2 (2026-07-22,
     * 2026-08-20) e o TRT24 (2026-07-22) responderam `200` recebendo `cnpj` + `nome` juntos. Por
     * isso a exceção é uma LISTA MEDIDA e não uma mudança global: retirar `nome` de todo mundo
     * trocaria este `607` por um `606` nos TRTs que o exigem, e os dois são cobrados.
     *
     * ⚠️ **A exclusividade é do ENDPOINT, não do tipo de documento**: o TRT23 recusou `cnpj`+`nome`
     * e o TRT12 recusou `cpf`+`nome`. Não existe regra "PF nunca manda nome" — se existisse, o
     * TRT23 não teria recusado um alvo PJ. Por isso a entrada é por TRT, valendo para PF e PJ.
     *
     * Só entra TRT com a recusa observada no log de produção. Não inferir por parentesco.
     */
    private const TRT_IDENTIFICADOR_EXCLUSIVO = [12, 23];

    public function chave(): string
    {
        return 'ceat_trt';
    }

    public function slug(): string
    {
        return 'tribunal/trt{n}/ceat';
    }

    public function slugPara(array $alvo): string
    {
        $trt = $this->trtPara($alvo);

        if ($trt === null) {
            return $this->slug();
        }

        return self::SLUG_EXCECAO[$trt] ?? "tribunal/trt{$trt}/ceat";
    }

    /**
     * TRT competente para o alvo, ou null quando não dá para resolver com segurança (a fonte
     * então fica INDISPONÍVEL, sem chamada nem cobrança).
     */
    public function trtPara(array $alvo): ?int
    {
        $uf = strtoupper(trim((string) ($alvo['uf'] ?? '')));

        if ($uf === 'SP') {
            $cidade = static::normalizarCidade((string) ($alvo['municipio'] ?? ''));

            if ($cidade === '') {
                return null; // sem município não dá pra distinguir TRT2 de TRT15 — ver docblock
            }

            return in_array($cidade, self::SP_TRT2_MUNICIPIOS, true) ? 2 : 15;
        }

        $trt = self::UF_TRT[$uf] ?? null;

        if ($trt === null || in_array($trt, self::SEM_CEAT, true) || $this->indisponivel($trt)) {
            return null;
        }

        return $trt;
    }

    /**
     * Cobertura da CEAT por TRT — fonte ÚNICA da vitrine (`/app/consultas`) e do `/app/status`,
     * a mesma que `trtPara()` usa para decidir se a consulta roda. Três estados, porque as duas
     * ausências têm remédios diferentes: `sem_ceat` é permanente (o tribunal não publica o
     * serviço, resta a CNDT) e `fora_do_ar` volta sozinho quando a origem restabelece.
     *
     * SP aparece em DUAS linhas (TRT2 e TRT15) porque a competência lá é por município, não por
     * UF — é justamente a pergunta que o usuário erra sozinho.
     *
     * @return array<int, array{rotulo: string, estado: string, coberta: bool, nota: string,
     *                          aviso: string, ufs: list<array{sigla: string, nome: string}>,
     *                          municipios: list<string>}>
     */
    public static function coberturaPorTrt(): array
    {
        $ufsPorTrt = [];
        foreach (self::UF_TRT as $sigla => $trt) {
            $ufsPorTrt[$trt][] = ['sigla' => $sigla, 'nome' => self::UF_NOME[$sigla] ?? $sigla];
        }

        // SP fica fora de UF_TRT (resolve por município) e por isso entra à mão, nos dois TRTs.
        $ufsPorTrt[2] = [['sigla' => 'SP', 'nome' => self::UF_NOME['SP']]];
        $ufsPorTrt[15] = [['sigla' => 'SP', 'nome' => self::UF_NOME['SP']]];
        ksort($ufsPorTrt);

        // Jurisdição (permanente) fica separada do aviso de estado (temporário): quando o TRT2
        // cai, o usuário continua precisando saber QUAIS municípios eram dele.
        $jurisdicao = [
            2 => 'Grande São Paulo, Ibiúna e Baixada Santista — 46 municípios, sem Mongaguá, '
                .'Itanhaém e Peruíbe.',
            15 => 'Todo o resto do estado: interior, Vale do Paraíba e litoral norte — Campinas, '
                .'Ribeirão Preto, Sorocaba, São José dos Campos, Bauru, Piracicaba, Jundiaí, Taubaté.',
        ];

        $foraDoAr = static::trtsForaDoAr();
        $cobertura = [];

        foreach ($ufsPorTrt as $trt => $ufs) {
            $estado = match (true) {
                in_array($trt, self::SEM_CEAT, true) => 'sem_ceat',
                in_array($trt, $foraDoAr, true) => 'fora_do_ar',
                default => 'disponivel',
            };

            $cobertura[$trt] = [
                'rotulo' => 'TRT'.$trt,
                'estado' => $estado,
                'coberta' => $estado === 'disponivel',
                'nota' => $jurisdicao[$trt] ?? '',
                // Vocabulário do /app/status, onde este painel também aparece: o usuário lê
                // "indisponível no momento", nunca "fora do ar" nem "degradado" (StatusPaginaTest).
                'aviso' => match ($estado) {
                    'sem_ceat' => 'Este tribunal não emite CEAT — nunca publicou o serviço, só a '
                        .'consulta processual. Para débito trabalhista, a CNDT cobre o país inteiro.',
                    'fora_do_ar' => 'A origem não está respondendo agora: a consulta fica '
                        .'indisponível e não é cobrada. Volta sozinha quando o tribunal restabelecer.',
                    default => '',
                },
                'ufs' => $ufs,
                'municipios' => $trt === 2 ? self::SP_TRT2_NOMES : [],
            ];
        }

        return $cobertura;
    }

    /**
     * Contagem por UF do que `coberturaPorTrt()` devolve — cabeçalho do painel e linha do status.
     * SP conta como ATENDIDA enquanto um dos seus dois TRTs estiver de pé: o estado não some do
     * mapa, só o pedaço dele. O recorte por município continua visível no painel.
     *
     * @return array{ufs: int, disponiveis: int, fora_do_ar: int, sem_ceat: int, trts_fora_do_ar: list<int>}
     */
    public static function resumoCobertura(): array
    {
        $estadoPorUf = [];
        $trtsForaDoAr = [];

        foreach (static::coberturaPorTrt() as $trt => $dados) {
            if ($dados['estado'] === 'fora_do_ar') {
                $trtsForaDoAr[] = $trt;
            }

            foreach ($dados['ufs'] as $uf) {
                $atual = $estadoPorUf[$uf['sigla']] ?? null;
                $estadoPorUf[$uf['sigla']] = $atual === 'disponivel' ? 'disponivel' : $dados['estado'];
            }
        }

        $contagem = array_count_values($estadoPorUf);

        return [
            'ufs' => count($estadoPorUf),
            'disponiveis' => $contagem['disponivel'] ?? 0,
            'fora_do_ar' => $contagem['fora_do_ar'] ?? 0,
            'sem_ceat' => $contagem['sem_ceat'] ?? 0,
            'trts_fora_do_ar' => $trtsForaDoAr,
        ];
    }

    public function aplicavelPara(array $alvo): bool
    {
        // Três pré-condições, todas billable-safe (INDISPONÍVEL sem cobrar em vez de 606 pago):
        //  1. TRT resolvido pela UF (e, em SP, pelo município) e com endpoint de CEAT.
        //  2. `nome`/razão social — obrigatório no formulário (smoke lote 260: 606 sem ele).
        //  3. `cpf_solicitante` resolvido — TRT24 (MS) e outros exigem (lote 261: 606 "CPF do
        //     solicitante é obrigatório"). Sem CPF do dono da conta, não firar 606 billable.
        //
        // O nome segue exigido MESMO nos TRTs de TRT_IDENTIFICADOR_EXCLUSIVO, que não o recebem.
        // É conservadorismo deliberado, não descuido: dispensá-lo lá abriria uma chamada PAGA num
        // alvo sem razão social, condição que nunca foi medida em nenhum TRT. Alvo PJ sai do
        // cadastro da RFB sempre com razão social, então na prática esta perna não recusa ninguém.
        return $this->trtPara($alvo) !== null
            && static::nomeDoAlvo($alvo) !== ''
            && $this->cpfSolicitante($alvo) !== '';
    }

    /**
     * TRT cuja origem está FORA DO AR agora (config `consultas.ceat.trts_indisponiveis`, CSV no
     * env). Diferente de `SEM_CEAT`, que é ausência permanente de endpoint: aqui o serviço existe
     * e volta. Enquanto listado, o alvo daquela UF fica INDISPONÍVEL **sem cobrar** em vez de
     * queimar uma chamada que a origem vai recusar.
     */
    private function indisponivel(int $trt): bool
    {
        return in_array($trt, static::trtsForaDoAr(), true);
    }

    /**
     * TRTs fora do ar na origem AGORA, do config. Estático porque a vitrine e o status precisam da
     * mesma lista sem instanciar a fonte — e ler a config em um lugar só evita o painel prometer
     * uma UF que `aplicavelPara()` já recusa.
     *
     * @return list<int>
     */
    private static function trtsForaDoAr(): array
    {
        return array_values(array_map('intval', (array) config('consultas.ceat.trts_indisponiveis', [])));
    }

    /** UFs roteadas para um TRT hoje indisponível — usado só na mensagem ao usuário. */
    private function trtDaUf(string $uf): ?int
    {
        return $uf === 'SP' ? null : (self::UF_TRT[$uf] ?? null);
    }

    public function motivoIndisponivel(array $alvo): string
    {
        $uf = strtoupper(trim((string) ($alvo['uf'] ?? '')));

        $trtUf = $this->trtDaUf($uf);
        if ($trtUf !== null && $this->indisponivel($trtUf)) {
            return "O TRT{$trtUf} ({$uf}) está temporariamente fora do ar no provedor e não emite a "
                .'CEAT agora. Nada foi cobrado — tente novamente mais tarde ou use a CNDT, que cobre '
                .'débitos trabalhistas em todo o país.';
        }

        if ($this->trtPara($alvo) === null) {
            if ($uf === 'SP') {
                return 'CEAT em SP depende do município da sede para separar TRT2 (Grande São Paulo e '
                    .'Baixada Santista) de TRT15 (interior) — município indisponível no cadastro deste CNPJ.';
            }

            if ((self::UF_TRT[$uf] ?? null) === 22) {
                return 'O TRT22 (PI) não emite CEAT pelo provedor — use a CNDT para débitos trabalhistas.';
            }

            return 'CEAT exige a UF da sede para resolver o TRT regional — UF indisponível no cadastro deste CNPJ.';
        }

        if (trim((string) ($alvo['razao_social'] ?? '')) === '') {
            return 'CEAT exige o nome/razão social do consultado — indisponível no cadastro deste CNPJ.';
        }

        return 'CEAT exige o CPF do solicitante — cadastre o CPF do responsável no seu perfil para emitir esta certidão.';
    }

    public function params(array $alvo): array
    {
        // Doc oficial (docs/provedores/infosimples/README.md + doc pública InfoSimples
        // trt24/ceat): `nome` (razão social do consultado) + `cnpj` + `cpf_solicitante` (CPF de
        // quem PEDE a certidão — o DONO DA CONTA, não o alvo). TRT24 exige `cpf_solicitante` (606
        // sem); TRTs que não o exigem simplesmente o ignoram. O resultado confiável pro CNPJ é
        // processos_encontrados_cpf_cnpj (busca nominal pega homônimo).
        // O `parent::params()` já pôs o identificador — `cpf` em PF, `cnpj` em PJ —, que é
        // justamente o param que os TRTs de TRT_IDENTIFICADOR_EXCLUSIVO querem SOZINHO.
        $params = parent::params($alvo);

        // `nome` é obrigatório na maioria dos TRTs e PROIBIDO junto do documento nos da lista, que
        // devolvem `607` billable em vez de certidão — as duas medições estão na constante.
        if (! in_array($this->trtPara($alvo), self::TRT_IDENTIFICADOR_EXCLUSIVO, true)) {
            // Em alvo PF o cadastro guarda `nome`, não `razao_social` — sem o fallback o param
            // obrigatório sairia vazio e o TRT devolveria 606 (billable).
            $params['nome'] = static::nomeDoAlvo($alvo);
        }

        $params['cpf_solicitante'] = $this->cpfSolicitante($alvo);

        return $params;
    }

    /**
     * CPF do solicitante (só dígitos) = SEMPRE o do dono da conta, injetado no alvo pelo job a
     * partir de `users.cpf`. Sem fallback de config de sistema: um CPF de sistema como requerente
     * ligaria a fonte pra QUALQUER usuário sem CPF e emitiria a certidão no tribunal em nome de um
     * terceiro (PII). Sem CPF do dono → fonte fica INDISPONÍVEL (aplicavelPara=false), não cobra.
     */
    private function cpfSolicitante(array $alvo): string
    {
        return \App\Support\Cpf::digitos((string) ($alvo['cpf_solicitante'] ?? ''));
    }

    /**
     * O CEAT aceita `cpf` em todos os TRTs cujo contrato foi colado (TRT1, 10, 11, 12 — painel,
     * 2026-08-22). A venda para PF segue o gate de env das demais certidões.
     */
    public function aceitaPessoa(): array
    {
        return $this->tiposPessoaComPfValidado();
    }

    /**
     * Nome do consultado — param obrigatório do TRT, e a PRECEDÊNCIA muda com o tipo de pessoa:
     *
     * - **PJ:** `razao_social`, que o `ProcessarConsultaJob` sobrescreve com a razão oficial da
     *   RFB depois da consulta cadastral. É a grafia que o tribunal indexa.
     * - **PF:** `nome`, que é o nome OFICIAL resolvido no preflight do alvo (`razao_social` num
     *   alvo PF é só o rótulo do cadastro, digitado pelo usuário). A busca do CEAT casa por
     *   grafia exata: mandar o apelido do cadastro no lugar do nome oficial devolve certidão de
     *   outra pessoa ou nada consta falso.
     *
     * Cada ramo cai no outro campo se o preferido estiver vazio — melhor um nome do que 606.
     * Mesma convenção de `AntecedentesPfFonte`/`AntecedentesSpFonte`, que são PF-only.
     */
    private static function nomeDoAlvo(array $alvo): string
    {
        $razaoSocial = trim((string) ($alvo['razao_social'] ?? ''));
        $nome = trim((string) ($alvo['nome'] ?? ''));

        return strtoupper((string) ($alvo['tipo_pessoa'] ?? 'PJ')) === 'PF'
            ? ($nome ?: $razaoSocial)
            : ($razaoSocial ?: $nome);
    }

    public function custoCreditos(): float
    {
        return (float) config('consultas.fontes.ceat_trt', 1.00);
    }

    /**
     * A CEAT NÃO tem contrato único: o shape muda com o TRT, e ler só um deles devolve bloco vazio
     * sobre um `200`.
     *
     * 🔴 MEDIDO em 2026-09-03, CNPJ 31827187000125 no TRT23, depois que o fix do `607` deixou a
     * chamada passar: a origem devolveu `200` com ONZE ações trabalhistas em três varas, e o bloco
     * saiu `status: null`, `total_processos: null`, `processos_cnpj: []`. Falso vazio sobre alvo
     * positivo — numa fonte de due diligence é o pior desfecho que existe.
     *
     * Não foi regressão: o ramo POSITIVO da CEAT nunca tinha rodado. A única CEAT bem-sucedida da
     * base até então (res#1238, TRT2, 2026-08-20) era `nada_consta: true` com zero processos, e o
     * mapeamento de negativa passava por cima da diferença sem levantar suspeita.
     *
     *   família TRT2            │ família PJe (TRT23)
     *   ────────────────────────┼──────────────────────────
     *   numero_certidao         │ codigo_verificacao
     *   normalizado_expedicao…  │ horario_emissao
     *   processos_encontrados…  │ grupos_processos[]{vara,processos[]}
     *   total_processos         │ (ausente — conta-se a lista)
     *   conseguiu_emitir_cert…  │ (ausente — só `nada_consta`)
     *
     * `nada_consta` é o único campo de veredito comum aos dois, e por isso vira o fallback de
     * status: sem ele o PJe não tem como dizer Positiva/Negativa.
     */
    protected function mapearSucesso(array $data): array
    {
        // Família TRT2 (doc detalhada): conseguiu_emitir_certidao_negativa/nada_consta,
        // numero_certidao, normalizado_expedicao_datahora ("d/m/Y H:i:s"), total_processos e
        // processos_encontrados_cpf_cnpj. A busca nominal pega homônimos — o dado confiável
        // pro CNPJ é processos_encontrados_cpf_cnpj.
        $expedicao = trim((string) (
            $data['normalizado_expedicao_datahora'] ?? $data['horario_emissao'] ?? ''
        ));
        $doCnpj = is_array($data['processos_encontrados_cpf_cnpj'] ?? null)
            ? $data['processos_encontrados_cpf_cnpj']
            : [];

        $porVara = $this->processosPorVara($data);
        $numerosPje = array_merge(...array_values(array_map(
            fn (array $g) => $g['processos'],
            $porVara,
        ) ?: [[]]));

        $numeros = (array) ($doCnpj['lista_processos'] ?? []) ?: $numerosPje;
        $quantidade = $doCnpj['quantidade'] ?? ($porVara === [] ? null : count($numerosPje));

        return [
            // `nada_consta` como fallback: no PJe é o ÚNICO campo de veredito que chega.
            'status' => $this->statusCertidao($data) ?? match ($data['nada_consta'] ?? null) {
                true => 'Negativa',
                false => 'Positiva',
                default => null,
            },
            'certidao_codigo' => $data['numero_certidao'] ?? $data['codigo_verificacao'] ?? null,
            'emissao_data' => preg_match('#(\d{2}/\d{2}/\d{4})#', $expedicao, $m) ? $m[1] : null,
            'data_validade' => $data['validade_data'] ?? null,
            'nada_consta' => $data['nada_consta'] ?? null,
            'total_processos' => $data['total_processos'] ?? ($porVara === [] ? null : count($numerosPje)),
            'processos_cnpj_quantidade' => $quantidade,
            'processos_cnpj' => array_slice($numeros, 0, 20),
            // A VARA é metade da informação num positivo: diz onde o processo corre, e o advogado
            // não tem como descobrir isso a partir do número sozinho. Só existe no shape PJe.
            'processos_por_vara' => $porVara,
            'mensagem' => $data['mensagem'] ?? null,
        ];
    }

    /**
     * `grupos_processos` do shape PJe, saneado: só grupos com número de processo de verdade.
     *
     * @return list<array{vara: string, processos: list<string>}>
     */
    private function processosPorVara(array $data): array
    {
        $grupos = [];

        foreach ((array) ($data['grupos_processos'] ?? []) as $grupo) {
            if (! is_array($grupo)) {
                continue;
            }

            $processos = array_values(array_filter(array_map(
                fn ($p) => trim((string) $p),
                (array) ($grupo['processos'] ?? []),
            ), fn (string $p) => $p !== ''));

            if ($processos === []) {
                continue;
            }

            $grupos[] = ['vara' => trim((string) ($grupo['vara'] ?? '')), 'processos' => $processos];
        }

        return $grupos;
    }
}
