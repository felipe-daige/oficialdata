<?php

namespace App\Services\Consultas\Dto;

/**
 * Registro TIPADO de uma sanção da CGU (Portal da Transparência), agnóstico à fonte de origem.
 * 🔴 O DTO é a verdade; `paraRegistro()` e `paraArrayV1()` são projeções. Campo não lido é `null`,
 * nunca `''` nem `0`. Uma instância = um apontamento de uma das 3 famílias:
 * `ceis_cnep` (CEIS + CNEP), `cepim`, `leniencia`.
 */
final class SancaoCguV1
{
    private function __construct(
        public readonly string $familia,
        public readonly ?string $documento = null,
        public readonly ?string $nomeInformado = null,
        public readonly ?string $cadastroReceita = null,
        public readonly ?string $tipo = null,
        public readonly ?string $orgao = null,
        public readonly ?string $uf = null,
        public readonly ?string $dataInicio = null,
        public readonly ?string $dataFim = null,
        public readonly ?string $processo = null,
        public readonly ?string $fundamentacaoLegal = null,
        public readonly ?string $valorMulta = null,
        public readonly ?string $transitoJulgado = null,
        public readonly ?string $motivo = null,
        public readonly ?string $orgaoSuperior = null,
        public readonly ?string $convenio = null,
        public readonly ?string $convenioObjeto = null,
        public readonly ?string $orgaoResponsavel = null,
        public readonly ?string $situacao = null,
        public readonly ?string $empresas = null,
    ) {}

    public static function deCeisCnep(array $item): self
    {
        $fund = array_values(array_filter(array_map(
            fn ($f) => self::texto($f['descricao'] ?? null),
            (array) ($item['fundamentacao'] ?? []),
        )));

        $doc = preg_replace('/\D/', '', (string) (
            $item['pessoa']['cnpjFormatado'] ?? $item['pessoa']['cpfFormatado'] ?? ''
        ));

        return new self(
            familia: 'ceis_cnep',
            documento: $doc !== '' ? $doc : null,
            nomeInformado: self::texto($item['sancionado']['nome'] ?? null),
            cadastroReceita: self::texto($item['pessoa']['razaoSocialReceita'] ?? null),
            tipo: self::texto($item['tipoSancao']['descricaoPortal'] ?? null),
            orgao: self::texto($item['orgaoSancionador']['nome'] ?? null),
            uf: self::texto($item['orgaoSancionador']['siglaUf'] ?? null),
            dataInicio: self::data($item['dataInicioSancao'] ?? null),
            dataFim: self::data($item['dataFimSancao'] ?? null),
            processo: self::texto($item['numeroProcesso'] ?? null),
            fundamentacaoLegal: $fund !== [] ? implode('; ', $fund) : null,
            valorMulta: self::texto($item['valorMulta'] ?? null), // só CNEP traz
            transitoJulgado: self::data($item['dataTransitadoJulgado'] ?? null),
            motivo: null,
            orgaoSuperior: null,
            convenio: null,
            convenioObjeto: null,
            orgaoResponsavel: null,
            situacao: null,
            empresas: null,
        );
    }

    public static function deCepim(array $item): self
    {
        $doc = preg_replace('/\D/', '', (string) ($item['pessoaJuridica']['cnpjFormatado'] ?? ''));

        return new self(
            familia: 'cepim',
            documento: $doc !== '' ? $doc : null,
            nomeInformado: self::texto($item['pessoaJuridica']['nome'] ?? null),
            cadastroReceita: self::texto($item['pessoaJuridica']['razaoSocialReceita'] ?? null),
            tipo: null,
            orgao: null,
            uf: null,
            dataInicio: null,
            dataFim: null,
            processo: null,
            fundamentacaoLegal: null,
            valorMulta: null,
            transitoJulgado: null,
            motivo: self::texto($item['motivo'] ?? null),
            orgaoSuperior: self::texto($item['orgaoSuperior']['nome'] ?? null),
            convenio: self::texto($item['convenio']['numero'] ?? null),
            convenioObjeto: self::texto($item['convenio']['objeto'] ?? null),
            orgaoResponsavel: null,
            situacao: null,
            empresas: null,
        );
    }

    /** 1 acordo = 1 registro. `$doc` é o alvo, só dígitos — usado para achar a razão social dele. */
    public static function deLeniencia(array $acordo, string $doc): self
    {
        $sancoes = (array) ($acordo['sancoes'] ?? []);
        $empresas = array_values(array_filter(array_map(
            fn ($s) => self::texto($s['razaoSocial'] ?? null),
            $sancoes,
        )));
        $doAlvo = null;
        foreach ($sancoes as $s) {
            if (preg_replace('/\D/', '', (string) ($s['cnpj'] ?? '')) === $doc) {
                $doAlvo = self::texto($s['razaoSocial'] ?? null);
                break;
            }
        }

        return new self(
            familia: 'leniencia',
            documento: $doc,
            nomeInformado: $doAlvo,
            cadastroReceita: $doAlvo,
            tipo: null,
            orgao: null,
            uf: null,
            dataInicio: self::data($acordo['dataInicioAcordo'] ?? null),
            dataFim: self::data($acordo['dataFimAcordo'] ?? null),
            processo: null,
            fundamentacaoLegal: null,
            valorMulta: null,
            transitoJulgado: null,
            motivo: null,
            orgaoSuperior: null,
            convenio: null,
            convenioObjeto: null,
            orgaoResponsavel: self::texto($acordo['orgaoResponsavel'] ?? null),
            situacao: self::texto($acordo['situacaoAcordo'] ?? null),
            empresas: $empresas !== [] ? implode('; ', $empresas) : null,
        );
    }

    /**
     * Item que entra no `data[]` do envelope. CEIS/CNEP mantêm o shape aninhado
     * InfoSimples-compatível (o `data_get` com ponto do `camposResumo()` existente continua
     * funcionando). Chaves de valor `null` são omitidas.
     *
     * @return array<string,mixed>
     */
    public function paraRegistro(): array
    {
        return match ($this->familia) {
            'ceis_cnep' => array_filter([
                'nome_informado' => $this->nomeInformado,
                'cadastro_receita' => $this->cadastroReceita,
                'sancao' => array_filter([
                    'tipo' => $this->tipo,
                    'inicio_data' => $this->dataInicio,
                    'fim_data' => $this->dataFim,
                    'processo' => $this->processo,
                    'fundamentacao_legal' => $this->fundamentacaoLegal,
                    'transito_julgado_data' => $this->transitoJulgado,
                    'valor_multa' => $this->valorMulta,
                ], fn ($v) => $v !== null),
                'orgao_sancionador' => array_filter([
                    'nome' => $this->orgao,
                    'uf' => $this->uf,
                ], fn ($v) => $v !== null),
            ], fn ($v) => $v !== null && $v !== []),

            'cepim' => array_filter([
                'nome_informado' => $this->nomeInformado,
                'motivo' => $this->motivo,
                'orgao_superior' => $this->orgaoSuperior,
                'convenio' => $this->convenio,
                'convenio_objeto' => $this->convenioObjeto,
            ], fn ($v) => $v !== null),

            'leniencia' => array_filter([
                'orgao_responsavel' => $this->orgaoResponsavel,
                'situacao' => $this->situacao,
                'data_inicio' => $this->dataInicio,
                'data_termino' => $this->dataFim,
                'empresas' => $this->empresas,
            ], fn ($v) => $v !== null),

            'ceaf' => array_filter([
                'nome_informado' => $this->nomeInformado,
                'tipo' => $this->tipo,
                'orgao' => $this->orgao,
                'data_publicacao' => $this->dataInicio,
                'processo' => $this->processo,
                'fundamentacao_legal' => $this->fundamentacaoLegal,
            ], fn ($v) => $v !== null),

            default => throw new \LogicException("SancaoCguV1: família desconhecida: {$this->familia}"),
        };
    }

    /** Projeção canônica e estável — `exemplo` do manifesto e projeção da API. */
    public function paraArrayV1(): array
    {
        return [
            'versao' => 'v1',
            'familia' => $this->familia,
            'documento' => $this->documento,
            'nome_informado' => $this->nomeInformado,
            'cadastro_receita' => $this->cadastroReceita,
            'tipo' => $this->tipo,
            'orgao' => $this->orgao,
            'uf' => $this->uf,
            'data_inicio' => $this->dataInicio,
            'data_fim' => $this->dataFim,
            'processo' => $this->processo,
            'fundamentacao_legal' => $this->fundamentacaoLegal,
            'valor_multa' => $this->valorMulta,
            'transito_julgado' => $this->transitoJulgado,
            'motivo' => $this->motivo,
            'orgao_superior' => $this->orgaoSuperior,
            'convenio' => $this->convenio,
            'convenio_objeto' => $this->convenioObjeto,
            'orgao_responsavel' => $this->orgaoResponsavel,
            'situacao' => $this->situacao,
            'empresas' => $this->empresas,
        ];
    }

    /**
     * `punicao`/`pessoa` carregam o mesmo CPF (mascarado); `pessoa.nome` é o mais estável dos
     * dois quando `punicao.nomePunido` faltar. `documento` fica sempre `null`: a origem nunca
     * devolve o CPF inteiro (LGPD), então não há dígito nenhum pra reconstruir aqui — o match
     * contra o alvo já aconteceu no provider, por miolo mascarado.
     */
    public static function deCeaf(array $item): self
    {
        $punicao = (array) ($item['punicao'] ?? []);
        $pessoa = (array) ($item['pessoa'] ?? []);
        $fund = array_values(array_filter(array_map(
            fn ($f) => self::texto($f['descricao'] ?? null),
            (array) ($item['fundamentacao'] ?? []),
        )));

        return new self(
            familia: 'ceaf',
            documento: null,
            nomeInformado: self::texto($punicao['nomePunido'] ?? null) ?? self::texto($pessoa['nome'] ?? null),
            // Nome da pessoa NÃO é mascarado (só o CPF é) — é o dado público que sustenta a
            // transparência da expulsão. Alimenta `nome` no nível do envelope, mesmo papel que
            // `cadastroReceita` cumpre nas outras famílias (identificar o alvo no card).
            cadastroReceita: self::texto($pessoa['nome'] ?? null) ?? self::texto($punicao['nomePunido'] ?? null),
            tipo: self::texto($item['tipoPunicao']['descricao'] ?? null),
            orgao: self::texto($item['orgaoLotacao']['nome'] ?? null),
            uf: null,
            dataInicio: self::data($item['dataPublicacao'] ?? null),
            dataFim: null,
            processo: self::texto($punicao['processo'] ?? null),
            fundamentacaoLegal: $fund !== [] ? implode('; ', $fund) : null,
            valorMulta: null,
            transitoJulgado: null,
            motivo: null,
            orgaoSuperior: null,
            convenio: null,
            convenioObjeto: null,
            orgaoResponsavel: null,
            situacao: null,
            empresas: null,
        );
    }

    /** `dd/mm/yyyy` → `yyyy-mm-dd`; ausência (`"Sem informação"` case-insensitive, `""`, `"**"`) → null. */
    private static function data(mixed $bruto): ?string
    {
        $t = self::texto($bruto);
        if ($t === null) {
            return null;
        }
        if (preg_match('#^(\d{2})/(\d{2})/(\d{4})$#', $t, $m)) {
            return "{$m[3]}-{$m[2]}-{$m[1]}";
        }

        return null;
    }

    /** Trim + colapsa ausência textual da CGU em null. */
    private static function texto(mixed $bruto): ?string
    {
        $t = trim((string) $bruto);
        if ($t === '' || $t === '**' || mb_strtolower($t) === 'sem informação') {
            return null;
        }

        return $t;
    }
}
