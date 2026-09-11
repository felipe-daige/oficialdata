<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/**
 * JUCESP — CERTIDÃO SIMPLIFICADA (`junta-comercial/sp/simplifica`).
 *
 * É a peça que a due diligence pede pelo nome: documento da Junta atestando NIRE, tipo societário,
 * capital, sede, objeto, filiais e quadro societário na data da emissão, com código de
 * autenticidade conferível. Não confundir com a `jucesp_completa`, que é FICHA — dado de tela, sem
 * valor de certidão. As duas convivem porque o parecerista LÊ a ficha (que tem o histórico de
 * arquivamentos) e ANEXA a certidão.
 *
 * 🔴 **Fonte de DADO, não de veredito.** Certidão simplificada é descritiva: não existe "nada
 * consta" nem "positiva". Por isso segue em `FonteDadosInfoSimples` (via base), com
 * `status_consulta` — tratá-la como certidão de regularidade inventaria um veredito que o
 * documento não emite.
 *
 * ⚠️ **O shape é PLANO, ao contrário da ficha.** Medido no smoke pago de 2026-09-08
 * (`60872504000123`, Itaú Unibanco Holding, `200`, R$ 0,28, PDF entregue): a simplificada devolve
 * `capital_social`, `objeto`, `tipo`, `razao_social`, `inscricao_estadual` e `endereco_*` na RAIZ
 * de `data[0]`, enquanto a ficha aninha os mesmos dados sob `empresa`/`endereco`/`capital`/
 * `objeto_social`. Herdar o `mapearFicha()` da base foi a primeira tentativa e ela ENTREGAVA —
 * silenciosamente sem capital, sem objeto, sem filiais e sem o código de autenticidade, que é
 * justamente o que separa uma certidão de um print de tela.
 *
 * ⚠️ **`participantes[]` aqui traz `cargo` e `quantidade_cotas`**, que a allowlist da ficha não
 * conhece (lá os nomes são outros). Sem allowlist própria, o dado que responde "quem manda e com
 * quanto" era descartado numa consulta paga.
 */
class JucespSimplificadaFonte extends JucespFonteBase
{
    /**
     * Campos de participante DESTA origem. Allowlist, como na base — e pelo mesmo motivo: campo
     * novo que a Junta inventar fica de fora até alguém decidir que serve. `rg` entra porque a
     * certidão simplificada o publica e ele é o que desempata homônimo; o endereço RESIDENCIAL do
     * sócio fica reduzido a logradouro/município/UF, sem número nem complemento — a porta da casa
     * de terceiro não é o que a diligência precisa, e o PDF anexado tem o inteiro teor.
     */
    private const CAMPOS_SOCIO = ['nome', 'cpf', 'rg', 'cargo', 'quantidade_cotas'];

    /** Campos do endereço do participante que ficam (os demais são precisão desnecessária). */
    private const CAMPOS_ENDERECO_PARTICIPANTE = ['endereco', 'municipio', 'uf'];

    /** Campos de cada filial: identificam a unidade e onde ela fica. */
    private const CAMPOS_FILIAL = ['nire', 'cnpj', 'endereco', 'numero', 'bairro', 'municipio', 'uf', 'cep'];

    public function chave(): string
    {
        return 'jucesp_simplificada';
    }

    public function slug(): string
    {
        return 'junta-comercial/sp/simplifica';
    }

    /**
     * Mesma regra da ficha: a JUCESP só tem os atos de empresa arquivada em SP, e `612` é billable.
     * Sem este gate o cliente paga por um vazio que não diz nada sobre a empresa.
     */
    public function aplicavelPara(array $alvo): bool
    {
        return strtoupper(trim((string) ($alvo['uf'] ?? ''))) === 'SP';
    }

    public function motivoIndisponivel(array $alvo): string
    {
        $uf = strtoupper(trim((string) ($alvo['uf'] ?? '')));

        if ($uf === '') {
            return 'A certidão simplificada da JUCESP só existe para empresa registrada em São Paulo, e a '
                .'UF da sede não veio no cadastro deste CNPJ. Nada foi cobrado.';
        }

        return 'A JUCESP é a Junta Comercial de São Paulo e só emite certidão de empresa registrada em SP — '
            ."esta é de {$uf}. Nada foi cobrado. A certidão desta empresa sai na Junta de {$uf}.";
    }

    public function custoCreditos(): float
    {
        return (float) config('consultas.fontes.jucesp_simplificada', 1.50);
    }

    /**
     * Campos que só existem quando a CERTIDÃO saiu. Os da base não servem: `empresa`, `capital` e
     * `objeto_social` não existem neste shape, então `temFicha()` daria falso para uma certidão
     * perfeitamente emitida e a resposta cairia em `semFicha()` — INDETERMINADO numa consulta que
     * entregou o PDF.
     */
    protected function camposDeFicha(): array
    {
        return ['nire', 'razao_social', 'capital_social', 'objeto', 'participantes', 'autenticidade'];
    }

    protected function mapearSucesso(array $data): array
    {
        $participantes = $this->participantesDaCertidao($data);
        $filiais = $this->filiais($data);

        return [
            'identificadores' => array_filter([
                'nome' => $data['razao_social'] ?? ($data['nome'] ?? null),
                'nire' => $data['nire'] ?? null,
                'cnpj' => $data['normalizado_cnpj'] ?? ($data['cnpj'] ?? null),
                'inscricao_estadual' => $data['inscricao_estadual'] ?? null,
            ], fn ($v) => $v !== null && $v !== ''),
            'dados' => array_filter([
                'tipo_societario' => $data['tipo'] ?? null,
                'objeto_social' => $data['objeto'] ?? null,
                'capital_social' => $data['normalizado_capital_social'] ?? ($data['capital_social'] ?? null),
                'data_constituicao' => $data['normalizado_constituicao_data'] ?? ($data['constituicao_data'] ?? null),
                'inicio_atividades' => $data['normalizado_inicio_atividade_data'] ?? ($data['inicio_atividade_data'] ?? null),
                'endereco' => $this->enderecoSede($data),
                'total_participantes' => $participantes === [] ? null : count($participantes),
                'total_filiais' => $filiais === [] ? null : count($filiais),
            ], fn ($v) => $v !== null && $v !== '' && $v !== []),
            'participantes' => $participantes,
            'filiais' => $filiais,
            'documentos' => array_filter([
                // Só reporta a flag quando a origem REALMENTE a manda — ausência não é resposta.
                // Mesma regra do `ficha_emitida` da base.
                'certidao_emitida' => array_key_exists('certidao_emitida', $data)
                    ? (bool) $data['certidao_emitida']
                    : null,
                // 🔴 A PROCEDÊNCIA. Sem estes dois, o código de conferência do PDF repete entre
                // consultas e o parecer perde a única forma de provar que aquela certidão é
                // daquela data. Ver [[feedback-procedencia-de-origem-api]].
                'autenticidade' => $data['autenticidade'] ?? null,
                'autenticidade_datahora' => $data['normalizado_autenticidade_datahora']
                    ?? ($data['autenticidade_datahora'] ?? null),
                'aviso' => $data['certidao_aviso'] ?? null,
            ], fn ($v) => $v !== null && $v !== ''),
        ];
    }

    /** Endereço da SEDE, que nesta origem vem esparramado em `endereco_*` na raiz. */
    private function enderecoSede(array $data): array
    {
        return array_filter([
            'logradouro' => $data['endereco_logradouro'] ?? null,
            'numero' => $data['endereco_numero'] ?? null,
            'complemento' => $data['endereco_complemento'] ?? null,
            'bairro' => $data['endereco_bairro'] ?? null,
            'municipio' => $data['endereco_municipio'] ?? null,
            'uf' => $data['endereco_uf'] ?? null,
            'cep' => $data['normalizado_endereco_cep'] ?? ($data['endereco_cep'] ?? null),
        ], fn ($v) => $v !== null && $v !== '');
    }

    /**
     * Sócios e administradores, pela allowlist desta origem.
     *
     * @return list<array<string,mixed>>
     */
    private function participantesDaCertidao(array $data): array
    {
        $brutos = is_array($data['participantes'] ?? null) ? $data['participantes'] : [];

        $pessoas = [];
        foreach ($brutos as $bruto) {
            if (! is_array($bruto)) {
                continue;
            }

            $pessoa = array_filter(
                array_intersect_key($bruto, array_flip(self::CAMPOS_SOCIO)),
                fn ($v) => $v !== null && $v !== '' && $v !== [],
            );

            $endereco = array_filter(
                array_intersect_key($bruto, array_flip(self::CAMPOS_ENDERECO_PARTICIPANTE)),
                fn ($v) => $v !== null && $v !== '',
            );
            if ($endereco !== []) {
                $pessoa['endereco'] = implode(' — ', $endereco);
            }

            if ($pessoa !== []) {
                $pessoas[] = $pessoa;
            }
        }

        return $pessoas;
    }

    /**
     * Filiais registradas na Junta. Entram porque a certidão simplificada é uma das poucas fontes
     * que declara a REDE da empresa com NIRE e CNPJ de cada unidade — dado que a ficha não tem e
     * que decide se o "nada consta" de uma certidão municipal cobre o grupo ou só a matriz.
     *
     * @return list<array<string,mixed>>
     */
    private function filiais(array $data): array
    {
        $brutos = is_array($data['filiais'] ?? null) ? $data['filiais'] : [];

        $filiais = [];
        foreach ($brutos as $bruto) {
            if (! is_array($bruto)) {
                continue;
            }

            $filial = array_filter(
                array_intersect_key($bruto, array_flip(self::CAMPOS_FILIAL)),
                fn ($v) => $v !== null && $v !== '',
            );

            if ($filial !== []) {
                $filiais[] = $filial;
            }
        }

        return $filiais;
    }
}
