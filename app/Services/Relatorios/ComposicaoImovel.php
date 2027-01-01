<?php

namespace App\Services\Relatorios;

use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Cartorio\LeituraMatricula;
use App\Services\Consultas\Contracts\FonteProcessual;
use App\Services\Consultas\Dto\TjpaCertidaoConsultaV1;
use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\Fontes\Advocacia\CertidaoTjpaCivelFonte;
use App\Services\Consultas\Fontes\Advocacia\PdpjProcessosFonte;
use App\Services\Consultas\Fontes\Advocacia\TjscCivelEprocFonte;
use App\Support\Uf;
use Carbon\CarbonImmutable;

/**
 * Quais fontes o R2 roda (docs/produtos/relatorios/r2-compra-imovel.md §4.4 a §4.6). Nada de fonte
 * nova: vendedores pela composição do R1 Essencial, donos anteriores só processos e protesto,
 * prefeitura só São Paulo capital por SQL. Tudo cortado pelo que o catálogo diz estar no ar.
 */
class ComposicaoImovel
{
    /** @var list<string>|null */
    private ?array $disponiveis = null;

    /**
     * `compra` = R2 "Posso comprar?"; `anunciar` = "Pronto para anunciar", a versão leve: o dono leva
     * só processos e não há donos anteriores (Felipe, 01/12/2026).
     */
    // `regular` = "Meu imóvel está regular?" (Felipe, 22/12/2026): matrícula lida, IPTU e CIB, sem certidão de pessoa.
    public const MODOS_RURAIS = ['terra', 'arrendar', 'garantia'];

    public const MODOS_COM_PROPRIETARIOS = ['arrendar', 'garantia'];

    public const MODOS = ['compra', 'anunciar', 'escritura', 'vigia', 'regular', ...self::MODOS_RURAIS];

    public const MAPA_TERRA = 'mapa_propriedade';

    // Certidão do ITR pelo PRODUTO (25/12/2026): o `CaminhoDiretoResolver` usa o robô próprio quando liberado e vivo, a
    // revenda no resto. Pela chave do robô, com ele fechado, a pergunta dos papéis saía sempre sem resposta.
    public const CAFIR = 'nirf_imovel';

    public const CCIR = 'sncr_ccir';

    public const VINCULOS_RURAIS = 'vinculos_imovel_rural';

    public const CPR = 'cpr_cedulas';

    public const PROPRIETARIO_GARANTIA = ['sit_trabalho_escravo', 'ambiental_documento'];

    public const VENDEDOR_TERRA = ['ambiental_documento', 'ibama_debitos', 'sit_trabalho_escravo'];

    /** Kit da escritura: documentos do imóvel (o ônus só quando o catálogo o libera). */
    public const ESCRITURA_IMOVEL = ['registradores_certidao', 'registradores_certidao_onus'];

    public const MATRICULA = 'registradores_matricula';

    public const IPTU = 'cnd_imovel_municipal';

    /** Cadastro Imobiliário Brasileiro (CIB, 22/12/2026): cadastro da prefeitura pela Receita. */
    public const CIB = 'cib_imovel';

    public const PROTESTOS_VIGIA = 'protestos';

    /** Kit da escritura: o núcleo do vendedor além da certidão cível do TJ da UF. */
    public const ESCRITURA_VENDEDOR = ['certidao_trf', 'cndt', 'protestos'];

    public const ESCRITURA_VENDEDOR_PJ = 'cnd_federal';

    /** O que o kit pede de cada vendedor, além do CPF: é o que a cível do TJ pode exigir para acender a UF. */
    public const DADOS_VENDEDOR_KIT = ['nome', 'birthdate'];

    /**
     * O que o kit aceita a mais do vendedor CPF, porque a cível de alguns TJs exige (31/12/2026). Chave =
     * nome do campo no pedido, no alvo da consulta e em `advocacia.requisitos_pf`. Só é pedido na UF que exige.
     */
    public const DADOS_EXTRAS_KIT = [
        'nome_mae' => 'nome da mãe',
        'nome_pai' => 'nome do pai',
        'genero' => 'gênero',
        'rg' => 'RG',
        'cin_expedicao' => 'data de expedição da CIN',
        'orgao_expedidor' => 'órgão expedidor do RG',
        'uf_rg' => 'UF do RG',
        'nacionalidade' => 'nacionalidade (por exemplo, brasileira)',
        'estado_civil' => 'estado civil',
        'uf_nascimento' => 'UF de nascimento',
        'municipio' => 'cidade onde mora',
    ];

    /** Exigência que a fonte faz pelo alvo e não declara em `advocacia.requisitos_pf`: o TJBA imprime o endereço. */
    private const EXIGIDOS_NO_KIT = [
        'certidao_tjba_civel' => ['municipio'],
        'certidao_tjsc_civel_1g' => ['municipio'],
        'certidao_tjsc_civel_2g' => ['municipio'],
    ];

    /** Estados civis aceitos no pedido do Kit. */
    public const ESTADOS_CIVIS_KIT = ['Solteiro', 'Casado', 'Separado judicialmente', 'Divorciado', 'Viúvo', 'União estável'];

    /** O que o mapa do kit mostra por estado, na ordem da pasta. Texto lido pelo cliente. */
    public const ROTULOS_ESCRITURA = [
        'inteiro_teor' => 'Certidão de inteiro teor da matrícula',
        'onus' => 'Certidão de ônus',
        'tj' => 'Certidão cível do Tribunal de Justiça',
        'trf' => 'Certidão da Justiça Federal',
        'cndt' => 'Certidão trabalhista (CNDT)',
        'protestos' => 'Consulta nacional de protestos',
        'iptu' => 'Certidão de IPTU, nas cidades atendidas',
        'pj' => 'Vendedor empresa',
    ];

    public function __construct(private ComposicaoEssencial $essencial, private CatalogoFontesAvulsas $catalogo) {}

    /**
     * Fontes de uma pessoa do pedido conforme o modo. Fonte única para execução, orçamento e
     * cobertura prometida: se divergirem, a cobertura cobra bloco que não foi consultado.
     *
     * @param  array<string, mixed>  $dados  só no kit: a pessoa como veio no pedido (`DADOS_EXTRAS_KIT`)
     * @return array<string, list<string>> UF => fontes
     */
    public function pessoa(string $modo, string $tipoPessoa, string $ufImovel, ?string $ufDomicilio = null, array $dados = []): array
    {
        if ($modo === 'escritura') {
            return $this->vendedorEscritura($tipoPessoa, $ufImovel, $ufDomicilio, $dados);
        }
        // Meu imóvel está regular?: o dono só é conferido com a matrícula, sem certidão.
        if ($modo === 'regular') {
            return [];
        }
        if ($modo === 'vigia') {
            return $this->vendedorVigia($tipoPessoa, $ufImovel);
        }
        if ($modo === 'garantia') {
            $fontes = $this->filtrar(self::PROPRIETARIO_GARANTIA, $tipoPessoa);
            if (app(FonteRegistry::class)->get(self::CPR) !== null) {
                $fontes[] = self::CPR;
            }

            return array_filter([strtoupper($ufImovel) => $fontes]);
        }
        if (! in_array($modo, ['anunciar', 'arrendar'], true)) {
            $mapa = $this->vendedor($tipoPessoa, $ufImovel, $ufDomicilio);
            if ($modo === 'terra') {
                $uf = strtoupper($ufImovel);
                $mapa[$uf] = array_values(array_unique([
                    ...($mapa[$uf] ?? []), ...$this->filtrar(self::VENDEDOR_TERRA, $tipoPessoa),
                ]));
            }

            return array_filter($mapa);
        }

        return array_filter([strtoupper($ufImovel) => $this->donoAnterior($tipoPessoa, $ufImovel)]);
    }

    /**
     * Vendedor = R1 Essencial com a UF do imóvel como UF judicial, mais a UF do domicílio quando
     * diferente (até 2 UFs, sem custo extra). Processos SEMPRE (como o R4): a pergunta do comprador
     * é "tem ação que alcança o imóvel", e certidão negativa de um tribunal não responde pelo outro.
     *
     * @return array<string, list<string>> UF => fontes
     */
    public function vendedor(string $tipoPessoa, string $ufImovel, ?string $ufDomicilio = null): array
    {
        $ufs = $this->essencial->normalizarUfs(array_filter([$ufImovel, $ufDomicilio]));
        $mapa = $this->essencial->principal($tipoPessoa, $ufImovel, $ufs);
        $ufBase = strtoupper($ufImovel);
        $mapa[$ufBase] = array_values(array_unique(array_merge(
            $mapa[$ufBase] ?? [],
            $this->filtrar((array) config("relatorios.imovel.vendedor_extras.{$tipoPessoa}", []), $tipoPessoa),
        )));
        foreach ($ufs as $uf) {
            $mapa[$uf] = array_values(array_unique(array_merge(
                $mapa[$uf] ?? [],
                $this->essencial->processosDaUf($uf, $tipoPessoa),
                $this->essencial->processosFederais($uf, $tipoPessoa),
            )));
        }

        return array_filter($mapa);
    }

    /**
     * Kit da escritura, vendedor: certidões (não busca de processos) que o tabelião pede. UF do imóvel:
     * cível do TJ, Justiça Federal, CNDT e protestos (+ CND Federal se PJ). UF do domicílio, quando
     * diferente e acesa no mapa: a cível do TJ de lá, sem custo extra. A cível que exige mais do que nome
     * e nascimento só entra quando `$dados` traz o que ela pede.
     *
     * @param  array<string, mixed>  $dados
     * @return array<string, list<string>> UF => fontes
     */
    public function vendedorEscritura(string $tipoPessoa, string $ufImovel, ?string $ufDomicilio = null, array $dados = []): array
    {
        $ufImovel = strtoupper($ufImovel);
        $mapa = [$ufImovel => array_values(array_unique(array_merge(
            $this->civelEscritura($ufImovel, $tipoPessoa, $dados),
            $this->filtrar($this->nucleoVendedor($tipoPessoa), $tipoPessoa),
        )))];
        $ufDom = $ufDomicilio !== null ? strtoupper(trim($ufDomicilio)) : '';
        if ($ufDom !== '' && $ufDom !== $ufImovel && in_array($ufDom, ComposicaoEssencial::UFS, true) && $this->escrituraAcesa($ufDom, $tipoPessoa, $dados)) {
            $mapa[$ufDom] = $this->civelEscritura($ufDom, $tipoPessoa, $dados);
        }

        return array_filter($mapa);
    }

    /**
     * Vigia até a escritura, vendedor: só o que pode mudar entre o sinal e a escritura e alcançar o imóvel.
     * Processos por documento no TJ da UF do imóvel e na Justiça Federal da região, mais protestos.
     * Roda na base e em toda rodada semanal: cada fonte a mais multiplica o custo pelas rodadas.
     *
     * @return array<string, list<string>> UF => fontes
     */
    public function vendedorVigia(string $tipoPessoa, string $ufImovel): array
    {
        $uf = strtoupper($ufImovel);

        return array_filter([$uf => $this->filtrar(array_merge(
            $this->processosVigia($uf, $tipoPessoa),
            $this->processosVigia($uf, $tipoPessoa, federal: true),
            [self::PROTESTOS_VIGIA],
        ), $tipoPessoa)]);
    }

    /** O vigia sai nesta UF? Matrícula, ao menos um processo do TJ por documento e protestos. */
    public function vigiaAcesa(string $uf): bool
    {
        $uf = strtoupper($uf);

        return $this->filtrar([self::MATRICULA], 'PJ', aceitarQualquerTipo: true) !== []
            && $this->filtrar($this->processosVigia($uf, 'PF'), 'PF') !== []
            && $this->filtrar([self::PROTESTOS_VIGIA], 'PF') !== [];
    }

    /**
     * Processos do vigia na UF, do TJ ou (`$federal`) da Justiça Federal: o mapa compartilhado com R1 a R4 mais o
     * próprio do vigia (`relatorios.imovel.vigia.processos` e `trf_processos`). No próprio, fonte sem prova para o
     * tipo de pessoa fica fora, e o PDPJ entra só no grau que nenhuma fonte própria cobre (regra da busca nacional,
     * {@see \App\Services\Monitoramento\ComposicaoVarreduraJudicial}). O compartilhado segue como R1 a R4 o leem.
     *
     * @return list<string>
     */
    public function processosVigia(string $uf, string $tipoPessoa, bool $federal = false): array
    {
        $uf = strtoupper($uf);
        $compartilhado = $federal ? $this->essencial->processosFederais($uf, $tipoPessoa) : $this->essencial->processosDaUf($uf, $tipoPessoa);
        $proprio = $this->essencial->processosPorDocumento(array_values(array_filter(
            (array) config('relatorios.imovel.vigia.'.($federal ? 'trf_processos' : 'processos').'.'.$uf, []),
            fn (string $chave) => self::provadaPara($chave, $tipoPessoa),
        )), $tipoPessoa);
        $todas = array_values(array_unique(array_merge($compartilhado, $proprio)));

        // PDPJ do mapa próprio que é reserva: fora dos tribunais em que ele corre ao lado da fonte própria.
        $aoLado = array_map(fn (string $s) => PdpjProcessosFonte::TRIBUNAIS[$s][0] ?? '', (array) config('advocacia.pdpj_ao_lado_da_propria', []));
        $reservas = [];
        foreach ($proprio as $chave) {
            $fonte = $this->catalogo->fonteDe($chave);
            if ($fonte instanceof PdpjProcessosFonte && ! in_array($fonte->segmento(), $aoLado, true)) {
                $reservas[$chave] = $fonte;
            }
        }
        if ($reservas === []) {
            return $todas;
        }

        $grausProprios = [];
        foreach ($todas as $chave) {
            $fonte = $this->catalogo->fonteDe($chave);
            if ($fonte instanceof FonteProcessual && ! $fonte instanceof PdpjProcessosFonte) {
                foreach ($fonte->tribunaisAtendidos() as $segmento) {
                    $grausProprios[$segmento] = array_merge($grausProprios[$segmento] ?? [], array_map('intval', $fonte->grausAtendidos()));
                }
            }
        }

        return array_values(array_filter($todas, fn (string $chave) => ! isset($reservas[$chave])
            || array_diff($reservas[$chave]->grausAtendidos(), $grausProprios[$reservas[$chave]->segmento()] ?? []) !== []));
    }

    /** A busca nacional tem prova desta fonte para o tipo de pessoa? Sem registro de prova, decide o catálogo. */
    private static function provadaPara(string $chave, string $tipoPessoa): bool
    {
        $prova = config("varredura_judicial.fontes.{$chave}");

        return ! is_array($prova) || in_array(strtoupper($tipoPessoa), (array) ($prova['pessoas'] ?? []), true);
    }

    /**
     * Toda chave do mapa próprio do vigia, para quem classifica fonte por grupo e UF (`LeitorResultados::grupoDe`,
     * `TrilhaRelatorio`): ali elas são processos, como as do mapa compartilhado.
     *
     * @return list<string>
     */
    public static function chavesProcessosVigia(): array
    {
        $chaves = [];
        foreach (['processos', 'trf_processos'] as $mapa) {
            foreach ((array) config("relatorios.imovel.vigia.{$mapa}", []) as $lista) {
                array_push($chaves, ...array_map('strval', (array) $lista));
            }
        }

        return array_values(array_unique($chaves));
    }

    /** @return array<string, array{acesa: bool}> */
    public function mapaVigia(): array
    {
        $saida = [];
        foreach (ComposicaoEssencial::UFS as $uf) {
            $saida[$uf] = ['acesa' => $this->vigiaAcesa($uf)];
        }

        return $saida;
    }

    /** @return list<string> documentos do imóvel no kit, já cortados pelo catálogo */
    public function imovelEscritura(): array
    {
        $fontes = $this->filtrar(self::ESCRITURA_IMOVEL, 'PJ', aceitarQualquerTipo: true);

        // O ônus só entra com a chave ligada (`relatorios.imovel.escritura.onus`).
        return config('relatorios.imovel.escritura.onus') ? $fontes : array_values(array_diff($fontes, ['registradores_certidao_onus']));
    }

    /**
     * O kit sai completo nesta UF? Inteiro teor, ao menos uma cível do TJ, Justiça Federal, CNDT e
     * protestos (+ CND Federal para vendedor PJ). É o que acende o estado no mapa. Sem `$dados`, a
     * pergunta é "sai só com nome, CPF e nascimento?".
     *
     * @param  array<string, mixed>  $dados
     */
    public function escrituraAcesa(string $uf, string $tipoPessoa = 'PF', array $dados = []): bool
    {
        $uf = strtoupper($uf);
        if (! in_array('registradores_certidao', $this->imovelEscritura(), true)
            || $this->civelEscritura($uf, $tipoPessoa, $dados) === []) {
            return false;
        }
        $exigidas = $this->nucleoVendedor($tipoPessoa);

        return count($this->filtrar($exigidas, $tipoPessoa)) === count($exigidas);
    }

    /**
     * O que a UF pede do vendedor CPF além de nome e nascimento. Vazio na UF que já acende sem isso e na
     * que não acende de jeito nenhum. `obrigatorios` é E; `alternativos` são grupos em que basta um (RG ou CIN).
     *
     * @return array{obrigatorios: list<string>, alternativos: list<list<string>>}
     */
    public function dadosExigidosEscritura(string $uf): array
    {
        $vazio = ['obrigatorios' => [], 'alternativos' => []];
        $todos = self::dadosCompletosKit();
        if ($this->escrituraAcesa($uf) || ! $this->escrituraAcesa($uf, 'PF', $todos)) {
            return $vazio;
        }
        $obrigatorios = $alternativos = [];
        foreach ($this->civelEscritura($uf, 'PF', $todos) as $chave) {
            [$exigidos, $grupos] = self::requisitosPf($chave);
            array_push($obrigatorios, ...$exigidos);
            array_push($alternativos, ...$grupos);
        }

        return [
            // Na ordem de `DADOS_EXTRAS_KIT`, que é a da tela.
            'obrigatorios' => array_values(array_intersect(array_keys(self::DADOS_EXTRAS_KIT), $obrigatorios)),
            'alternativos' => array_values(array_unique($alternativos, SORT_REGULAR)),
        ];
    }

    /**
     * O que falta desta pessoa para o kit na UF, em português. Vazio = pode pedir.
     *
     * @param  array<string, mixed>  $dados
     * @return list<string>
     */
    public function dadosFaltandoEscritura(string $uf, array $dados): array
    {
        $exige = $this->dadosExigidosEscritura($uf);
        $falta = [];
        // O nascimento é opcional na API; nestas UFs, a cível que o usa não sai sem ele.
        if (($exige['obrigatorios'] !== [] || $exige['alternativos'] !== []) && blank($dados['nascimento'] ?? null)
            && collect($this->civelEscritura($uf, 'PF', self::dadosCompletosKit()))->contains(fn (string $c) => in_array('birthdate', self::requisitosPf($c)[0], true))) {
            $falta[] = 'data de nascimento';
        }
        foreach ($exige['obrigatorios'] as $campo) {
            if (blank($dados[$campo] ?? null)) {
                $falta[] = self::DADOS_EXTRAS_KIT[$campo];
            } elseif ($campo === 'uf_nascimento' && ! Uf::valida($dados[$campo])) {
                $falta[] = 'UF de nascimento válida';
            }
        }
        if (strtoupper($uf) === 'PA' && in_array('nacionalidade', $exige['obrigatorios'], true)
            && filled($dados['nacionalidade'] ?? null)
            && ! TjpaCertidaoConsultaV1::brasileira($dados['nacionalidade'])) {
            $falta[] = 'nacionalidade brasileira (única aceita pelo TJPA)';
        }
        if ($exige['alternativos'] !== [] && ! collect($exige['alternativos'])->contains(
            fn (array $grupo) => collect($grupo)->every(fn (string $campo) => filled($dados[$campo] ?? null)))) {
            $falta[] = implode(' ou ', array_map(
                fn (array $grupo) => implode(' e ', array_map(fn (string $campo) => self::DADOS_EXTRAS_KIT[$campo] ?? $campo, $grupo)),
                $exige['alternativos']));
        }

        return $falta;
    }

    /**
     * O mapa do kit: por UF, se acende e o que vem ou não vem agora. Lido da mesma composição que
     * orça e executa, então o mapa nunca promete documento que o pedido não roda.
     *
     * `acesa` continua dizendo "sai com nome, CPF e nascimento": quem integra e não conhece os campos novos
     * não vende a UF que os exige. `acesa_com_dados` acende também com o que `pede` lista.
     *
     * @return array<string, array{acesa: bool, acesa_com_dados: bool, pede: array{obrigatorios: list<string>, alternativos: list<list<string>>}, vem: list<string>, nao_vem_agora: list<string>}>
     */
    public function mapaEscritura(): array
    {
        $todos = self::dadosCompletosKit();
        $imovel = $this->imovelEscritura();
        $federais = $this->filtrar(self::ESCRITURA_VENDEDOR, 'PF');
        $ufsIptu = [];
        if ($this->filtrar([self::IPTU], 'PJ', aceitarQualquerTipo: true) !== []) {
            foreach (\App\Services\Consultas\Fontes\Advocacia\CndImovelMunicipalFonte::opcoesPrefeitura() as $opcao) {
                $ufsIptu[] = strtoupper((string) config('consultas.cnd_imovel_municipal.municipios.'.($opcao['valor'] ?? '').'.uf', ''));
            }
        }
        $saida = [];
        foreach (ComposicaoEssencial::UFS as $uf) {
            $tem = [
                'inteiro_teor' => in_array('registradores_certidao', $imovel, true),
                'onus' => in_array('registradores_certidao_onus', $imovel, true),
                'tj' => $this->civelEscritura($uf, 'PF', $todos) !== [],
                'trf' => in_array('certidao_trf', $federais, true),
                'cndt' => in_array('cndt', $federais, true),
                'protestos' => in_array('protestos', $federais, true),
                'iptu' => in_array($uf, $ufsIptu, true),
                'pj' => $this->escrituraAcesa($uf, 'PJ'),
            ];
            $saida[$uf] = [
                'acesa' => $this->escrituraAcesa($uf, 'PF'),
                'acesa_com_dados' => $this->escrituraAcesa($uf, 'PF', $todos),
                'pede' => $this->dadosExigidosEscritura($uf),
                ...($uf === 'SC' && $tem['tj'] ? [
                    'prazo_certidao_dias_uteis' => 5,
                    'pede_uf_vendedor' => true,
                    'pede_pj' => ['uf', 'municipio', 'outros_dados_endereco'],
                ] : []),
                'vem' => array_values(array_intersect_key(self::ROTULOS_ESCRITURA, array_filter($tem))),
                'nao_vem_agora' => array_values(array_intersect_key(self::ROTULOS_ESCRITURA, array_filter($tem, fn (bool $v) => ! $v))),
            ];
        }

        return $saida;
    }

    /**
     * Certidões cíveis do TJ da UF que saem com o que se sabe do vendedor: nome, CPF, nascimento e o que
     * `$dados` trouxer. A do TJSP, por exemplo, exige gênero e RG ou CIN: sem esses campos no pedido a
     * origem recusa, e a recusa é cobrada. Por isso fica fora até virem. Soma as cíveis só do Kit (`relatorios.imovel.escritura.civel`), que não mexem em R1, R3 e R4.
     *
     * @param  array<string, mixed>  $dados
     * @return list<string>
     */
    private function civelEscritura(string $uf, string $tipoPessoa, array $dados = []): array
    {
        $uf = strtoupper($uf);
        if ($uf === 'SC' && ! TjscCivelEprocFonte::liberada()) {
            return [];
        }

        $civel = array_values(array_unique(array_merge(
            $this->essencial->certidoesTj($uf, $tipoPessoa)['civel'] ?? [],
            $this->filtrar((array) config("relatorios.imovel.escritura.civel.{$uf}", []), $tipoPessoa),
        )));
        if ($uf === 'SC' && array_diff(TjscCivelEprocFonte::CHAVES, $civel) !== []) {
            return [];
        }
        if ($tipoPessoa !== 'PF') {
            return $civel;
        }

        // O PA também pode entrar como domicílio opcional em um pedido de outra UF.
        if (in_array(CertidaoTjpaCivelFonte::CHAVE, $civel, true)
            && (! TjpaCertidaoConsultaV1::brasileira($dados['nacionalidade'] ?? null) || ! Uf::valida($dados['uf_nascimento'] ?? null))) {
            $civel = array_diff($civel, [CertidaoTjpaCivelFonte::CHAVE]);
        }

        $campos = ['nome', ...(filled($dados['nascimento'] ?? null) ? ['birthdate'] : []),
            ...array_keys(array_filter(array_intersect_key($dados, self::DADOS_EXTRAS_KIT), 'filled'))];

        return array_values(array_filter($civel, fn (string $chave) => self::saiComNomeENascimento($chave) || self::saiCom($chave, $campos)));
    }

    /**
     * A fonte emite para CPF só com o nome e a data de nascimento (`DADOS_VENDEDOR_KIT`)? É o que a Ficha
     * pergunta em toda consulta de pessoa: as avulsas (`DocumentosPessoaApi`) só pedem a fonte assim.
     */
    public static function saiComNomeENascimento(string $chave): bool
    {
        return self::saiCom($chave, self::DADOS_VENDEDOR_KIT);
    }

    /** @return array<string, string> valores fictícios apenas para simular a cobertura no mapa e no catálogo */
    public static function dadosCompletosKit(): array
    {
        return ['nacionalidade' => 'Brasileira', 'uf_nascimento' => 'MG']
            + array_fill_keys(['nascimento', ...array_keys(self::DADOS_EXTRAS_KIT)], '1');
    }

    /** @param  list<string>  $campos  o que se tem da pessoa */
    private static function saiCom(string $chave, array $campos): bool
    {
        [$exigidos, $grupos] = self::requisitosPf($chave);

        return array_diff($exigidos, $campos) === []
            && ($grupos === [] || collect($grupos)->contains(fn (array $g) => array_diff($g, $campos) === []));
    }

    /** @return array{0: list<string>, 1: list<list<string>>} campos exigidos (E) e grupos em que basta um (OU) */
    private static function requisitosPf(string $chave): array
    {
        return [
            array_merge((array) config("advocacia.requisitos_alvo.{$chave}", []), (array) config("advocacia.requisitos_pf.{$chave}", []), self::EXIGIDOS_NO_KIT[$chave] ?? []),
            array_map(fn ($g) => (array) $g, array_values((array) config("advocacia.requisitos_pf_alternativos.{$chave}", []))),
        ];
    }

    private function nucleoVendedor(string $tipoPessoa): array
    {
        return array_merge(self::ESCRITURA_VENDEDOR, $tipoPessoa === 'PJ' ? [self::ESCRITURA_VENDEDOR_PJ] : []);
    }

    /**
     * Dono anterior: só processos (TJ da UF do imóvel + TRF) e protestos com datas. O objetivo é
     * achar ação que já existia na data da transmissão. O resumo (sem datas) saiu em 13/12/2026
     * (Felipe): a Sollos o desligou em 11/11 e a referência de preço já paga a consulta com datas.
     *
     * @return list<string>
     */
    public function donoAnterior(string $tipoPessoa, string $ufImovel): array
    {
        return $this->filtrar(array_merge(
            $this->essencial->processosDaUf($ufImovel, $tipoPessoa),
            $this->essencial->processosFederais($ufImovel, $tipoPessoa),
            ['protestos'],
        ), $tipoPessoa);
    }

    /**
     * Prefeitura: só São Paulo capital com SQL. Fonte fora do ar some sem quebrar.
     *
     * @return list<string>
     */
    public function prefeitura(string $ufImovel, ?string $municipio, ?string $sql): array
    {
        if (strtoupper($ufImovel) !== 'SP' || ! self::ehSaoPauloCapital($municipio) || strlen(preg_replace('/\D/', '', (string) $sql) ?? '') !== 11) {
            return [];
        }

        return $this->filtrar((array) config('relatorios.imovel.prefeitura_sp', []), 'PJ', aceitarQualquerTipo: true);
    }

    /**
     * Certidão de IPTU do imóvel quando o pedido escolheu cidade e inscrição (`opcoes.iptu`). Fonte
     * fora do ar some sem quebrar, como as da prefeitura de SP.
     *
     * @return list<string>
     */
    public function iptu(array $opcoes): array
    {
        if (empty($opcoes['iptu']['prefeitura']) || trim((string) ($opcoes['iptu']['inscricao'] ?? '')) === '') {
            return [];
        }

        return $this->filtrar([self::IPTU], 'PJ', aceitarQualquerTipo: true);
    }

    /**
     * CIB quando o pedido trouxe o código ou a inscrição (`opcoes.cib`). Fonte fora do ar some sem quebrar.
     *
     * @return list<string>
     */
    public function cib(array $opcoes): array
    {
        $cib = (array) ($opcoes['cib'] ?? []);
        if (trim((string) ($cib['cib'] ?? '')) === '' && trim((string) ($cib['inscricao'] ?? '')) === '') {
            return [];
        }

        return $this->filtrar([self::CIB], 'PJ', aceitarQualquerTipo: true);
    }

    /** O alvo do `cib_imovel`: o código, ou a cidade, a UF e a inscrição (`CibImovelFonte::params`). */
    public static function alvoCib(array $cib): array
    {
        $codigo = trim((string) ($cib['cib'] ?? ''));

        return $codigo !== '' ? ['cib' => $codigo]
            : ['imovel_municipio' => (string) ($cib['municipio'] ?? ''), 'imovel_uf' => (string) ($cib['uf'] ?? ''), 'inscricao_imobiliaria' => (string) ($cib['inscricao'] ?? '')];
    }

    /** Um alvo por cadastro rural. A matriz do lote aplica as travas de cada fonte. */
    public function alvosTerra(array $opcoes, string $tipoPessoa): array
    {
        $modo = $opcoes['modo'] ?? null;
        if (! in_array($modo, self::MODOS_RURAIS, true)) {
            return [];
        }

        $alvos = [self::MAPA_TERRA => ['fontes' => [self::MAPA_TERRA], 'campos' => ['car' => $opcoes['car']]]];
        if ($modo === 'arrendar' && app(FonteRegistry::class)->get(self::VINCULOS_RURAIS) !== null) {
            $alvos[self::VINCULOS_RURAIS] = ['fontes' => [self::VINCULOS_RURAIS], 'campos' => ['car' => $opcoes['car']]];
        }
        if ($modo === 'terra' && ! empty($opcoes['nirf'])) {
            $alvos[self::CAFIR] = ['fontes' => [self::CAFIR], 'campos' => ['nirf' => $opcoes['nirf']]];
        }
        if (! empty($opcoes['ccir'])) {
            // Para CNPJ, o lote enriquece o alvo com a natureza jurídica do cadastro da Receita.
            $fontes = $tipoPessoa === 'PJ' ? ['cadastro', self::CCIR] : [self::CCIR];
            $alvos[self::CCIR] = ['fontes' => $fontes, 'campos' => $opcoes['ccir']];
        }

        return $alvos;
    }

    public static function ehSaoPauloCapital(?string $municipio): bool
    {
        return \Illuminate\Support\Str::slug((string) $municipio) === 'sao-paulo';
    }

    /**
     * §4.5: transmissões dos últimos N anos, mais recentes primeiro, no máximo M pessoas com CPF/CNPJ
     * de DV válido. Quem saiu sem documento legível volta em `sem_documento` para o PDF listar como
     * "não verificado" — nunca se consulta por nome.
     *
     * @param  array<string,mixed>  $leitura
     * @param  list<string>  $excluir  documentos que já são vendedores do pedido
     * @return array{consultar: list<array{documento: string, nome: string, tipo_pessoa: string, data: string, ato: string}>, sem_documento: list<array{nome: string, data: ?string, ato: string}>}
     */
    public function donosAnteriores(array $leitura, array $excluir = [], ?CarbonImmutable $hoje = null): array
    {
        $hoje ??= CarbonImmutable::now();
        $limite = $hoje->subYears(max(1, (int) config('relatorios.imovel.donos_anteriores_anos', 5)));
        $max = max(0, (int) config('relatorios.imovel.donos_anteriores_max', 2));

        $cadeia = array_values(array_filter((array) ($leitura['cadeia'] ?? []), function ($t) use ($limite) {
            $data = LeituraMatricula::data($t['data'] ?? null);

            return $data !== null && $data->greaterThanOrEqualTo($limite);
        }));
        usort($cadeia, fn ($a, $b) => LeituraMatricula::data($b['data'])?->timestamp <=> LeituraMatricula::data($a['data'])?->timestamp);

        $consultar = [];
        $semDocumento = [];
        $vistos = array_fill_keys($excluir, true);

        foreach ($cadeia as $t) {
            foreach ((array) ($t['transmitentes'] ?? []) as $p) {
                $doc = preg_replace('/\D/', '', (string) ($p['documento'] ?? '')) ?? '';
                if ($doc !== '' && LeituraMatricula::documentoValido($doc)) {
                    if (isset($vistos[$doc]) || count($consultar) >= $max) {
                        continue;
                    }
                    $vistos[$doc] = true;
                    $consultar[] = ['documento' => $doc, 'nome' => (string) ($p['nome'] ?? ''), 'tipo_pessoa' => strlen($doc) === 11 ? 'PF' : 'PJ',
                        'data' => (string) $t['data'], 'ato' => (string) $t['ato']];
                } elseif (trim((string) ($p['nome'] ?? '')) !== '') {
                    $semDocumento[] = ['nome' => (string) $p['nome'], 'data' => $t['data'] ?? null, 'ato' => (string) $t['ato']];
                }
            }
        }

        return ['consultar' => $consultar, 'sem_documento' => $semDocumento];
    }

    /**
     * Pior caso, para o custo estimado do orçamento.
     *
     * @param  list<array{tipo_pessoa: string}>  $vendedores
     * @return list<string> uma entrada por fonte executada (repetida por pessoa)
     */
    public function todasDoPedido(array $vendedores, string $ufImovel, bool $comPrefeitura, string $modo = 'compra'): array
    {
        $todas = [];
        foreach ($vendedores as $v) {
            $todas = array_merge($todas, ...array_values($this->pessoa($modo, $v['tipo_pessoa'], $ufImovel, $v['uf'] ?? null, $v) ?: [[]]));
        }
        // Posso comprar?: co-dono e cônjuge que a matrícula mostrar, no pior caso, até o teto somado aos
        // vendedores digitados (`relatorios.imovel.pessoas_matricula_max`).
        if (in_array($modo, ['compra', 'anunciar'], true)) {
            $vagas = max(0, (int) config('relatorios.imovel.pessoas_matricula_max', 3) - (count($vendedores) - 1));
            for ($i = 0; $i < $vagas; $i++) {
                $todas = array_merge($todas, ...array_values($this->pessoa($modo, 'PF', $ufImovel) ?: [[]]));
            }
        }
        // Kit (14/12/2026): os achados têm o teto cheio (o digitado a mais é cobrado à parte), com o pacote do Kit.
        if ($modo === 'escritura') {
            for ($i = 0; $i < max(0, (int) config('relatorios.imovel.pessoas_matricula_max', 3)); $i++) {
                $todas = array_merge($todas, ...array_values($this->pessoa('escritura', 'PF', $ufImovel) ?: [[]]));
            }
        }
        // Pronto para anunciar e Kit da escritura não consultam donos anteriores.
        $max = in_array($modo, ['anunciar', 'escritura', 'regular', ...self::MODOS_COM_PROPRIETARIOS], true) ? 0 : (int) config('relatorios.imovel.donos_anteriores_max', 2);
        for ($i = 0; $i < $max; $i++) {
            $todas = array_merge($todas, $this->donoAnterior('PF', $ufImovel));
        }
        if ($comPrefeitura) {
            $todas = array_merge($todas, $this->filtrar((array) config('relatorios.imovel.prefeitura_sp', []), 'PJ', true));
        }
        if ($modo === 'regular') {
            $todas = array_merge($todas, $this->filtrar([self::CIB, self::IPTU], 'PJ', true));
        }

        return $todas;
    }

    /**
     * @param  list<string>  $chaves
     * @return list<string>
     */
    private function filtrar(array $chaves, string $tipoPessoa, bool $aceitarQualquerTipo = false): array
    {
        $this->disponiveis ??= $this->catalogo->chavesDisponiveis();

        return array_values(array_filter(array_unique($chaves), fn (string $c) => in_array($c, $this->disponiveis, true)
            && ($aceitarQualquerTipo || $this->catalogo->aceitaTipo($c, $tipoPessoa))));
    }
}
