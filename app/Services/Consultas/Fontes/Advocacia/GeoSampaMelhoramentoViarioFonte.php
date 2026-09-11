<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Contracts\Fonte;
use App\Services\Consultas\Contracts\FonteSemComprovanteDaOrigem;

/**
 * Leis de melhoramento viário vigentes que incidem sobre um imóvel do município de São Paulo.
 *
 * É a pergunta que a "Certidão de Melhoramento Viário" da Prefeitura responde — *o imóvel é
 * atingido por plano de melhoramento viário aprovado por lei?* — respondida pela camada
 * `geoconvias_lei_melhoramento_vigente` do WFS aberto do GeoSampa (3.594 leis, contrato medido em
 * 2026-09-08, custo de provedor R$ 0).
 *
 * 🔴 **Isto NÃO é a certidão, e o texto nunca pode sugerir que é.** A Prefeitura publica a camada
 * como dado aberto e emite a certidão no balcão; só a segunda tem fé pública. O que se afirma aqui
 * é "incide / não incide, segundo a base cartográfica do Município" — nunca "negativa", nunca
 * "certidão". Chamar de certidão um casamento espacial é a mesma classe de erro do `certidao_tcu`
 * (2026-07-29), com a diferença de que aqui o estrago seria num parecer de escritura.
 *
 * 🔴 **Fonte de DADO: sem veredito.** `status_consulta`, jamais Positiva/Negativa. Uma lei de
 * melhoramento incidente não é irregularidade do proprietário — é uma restrição do imóvel, e
 * pintá-la de vermelho no dossiê acusaria de pendência quem não tem nenhuma.
 *
 * 🔴 **Cobertura: município de São Paulo, e só.** O alvo entra pelo SQL (o "Código de
 * Contribuinte" do IPTU paulistano); imóvel de qualquer outra cidade não tem SQL e a fonte fica
 * INDISPONÍVEL — nunca devolve zero, que aqui seria um "nada consta" falso sobre desapropriação
 * viária.
 *
 * O alvo do lote continua sendo o CPF/CNPJ do consulente — o imóvel entra como requisito de alvo
 * (`advocacia.requisitos_alvo.geosampa_melhoramento_viario = ['sql']`), mesmo padrão do
 * {@see PrefSpValorReferenciaFonte}.
 */
class GeoSampaMelhoramentoViarioFonte implements Fonte, FonteSemComprovanteDaOrigem
{
    public function chave(): string
    {
        return 'geosampa_melhoramento_viario';
    }

    public function fornece(): array
    {
        return [$this->chave()];
    }

    public function provider(): string
    {
        return 'geosampa';
    }

    public function slug(): string
    {
        return 'geosampa/melhoramento-viario';
    }

    public function slugPara(array $alvo): string
    {
        return $this->slug();
    }

    /**
     * SQL do imóvel: 11 dígitos, sem máscara. Mesma normalização do
     * {@see PrefSpValorReferenciaFonte} — o número é o mesmo, e duas grafias do mesmo identificador
     * dariam duas identidades ao mesmo imóvel.
     */
    public function params(array $alvo): array
    {
        $sql = preg_replace('/\D/', '', (string) ($alvo['sql'] ?? '')) ?? '';

        return strlen($sql) === 11 ? ['sql' => $sql] : [];
    }

    /**
     * O documento do alvo só identifica QUEM consulta; o imóvel é identificado pelo SQL — então
     * PF e PJ entram pela mesma porta.
     */
    public function aceitaPessoa(): array
    {
        return ['PF', 'PJ'];
    }

    /**
     * O GeoSampa não emite documento por esta via — o comprovante é nosso, com estas colunas.
     *
     * ⚠️ Coluna nova aqui exige rótulo em `ResultadoDetalhePresenter::blocoConsultaPublica`:
     * chave sem rótulo é descartada em silêncio.
     *
     * @return array<string, string>
     */
    public function colunasComprovante(): array
    {
        return [
            'norma' => 'Norma',
            'tipo' => 'Tipo de melhoramento',
            'classe' => 'Classe',
            'folha' => 'Folha',
            'complemento' => 'Complemento',
            'atualizado_em' => 'Atualizado em',
        ];
    }

    public function custoCreditos(): float
    {
        return (float) config('consultas.fontes.geosampa_melhoramento_viario', 1.00);
    }

    public function pronta(): bool
    {
        return in_array(
            $this->chave(),
            (array) config('advocacia.fontes_publicas_liberadas', []),
            true,
        );
    }

    public function aplicavelPara(array $alvo): bool
    {
        return $this->params($alvo) !== [];
    }

    public function motivoIndisponivel(array $alvo): string
    {
        return 'A consulta de melhoramento viário cobre apenas o município de São Paulo e é feita '
            .'pelo SQL do imóvel (o Código de Contribuinte do IPTU, 11 dígitos). Informe o SQL para '
            .'consultar este imóvel.';
    }

    public function normalizar(array $raw, string $status = 'sucesso'): array
    {
        if ($status === 'sucesso') {
            $registros = $this->registros($raw);

            return $this->bloco($this->identificacao($raw) + [
                'status_consulta' => 'SUCESSO',
                'incide' => true,
                'total_registros' => (int) ($raw['total_incidencias'] ?? count($registros)),
                'total_incidencias' => (int) ($raw['total_incidencias'] ?? count($registros)),
                'incidencias_omitidas' => (int) ($raw['incidencias_omitidas'] ?? 0),
                'registros' => $registros,
                'precisao' => $raw['precisao'] ?? 'exata',
                'mensagem' => $this->resumo($registros, (string) ($raw['precisao'] ?? 'exata')),
                'consultado_em' => now()->toIso8601String(),
            ]);
        }

        if ($status === 'nao_encontrado') {
            return $this->bloco($this->identificacao($raw) + [
                'status_consulta' => 'NAO_ENCONTRADO',
                'incide' => false,
                'total_registros' => 0,
                'total_incidencias' => 0,
                'registros' => [],
                // Texto deliberadamente descritivo: afirma o que a BASE diz, não regularidade. Não
                // usa "certidão" nem "negativa" — a camada não tem fé pública, e o comprador que
                // precisa do documento tem de continuar sabendo que precisa dele.
                'mensagem' => 'Não incide lei de melhoramento viário vigente sobre o lote, segundo a '
                    .'base cartográfica do Município de São Paulo. A consulta é do dado municipal e '
                    .'não substitui a Certidão de Melhoramento Viário emitida pela Prefeitura.',
                'consultado_em' => now()->toIso8601String(),
            ]);
        }

        if ($status === 'nao_aplicavel') {
            return $this->bloco([
                'status_consulta' => 'INDISPONIVEL',
                'mensagem' => $raw['_motivo'] ?? $this->motivoIndisponivel([]),
            ]);
        }

        // retry/fatal/erro_participante ficam na trilha `_fontes_erro` do job.
        return [];
    }

    /**
     * O imóvel sobre o qual a consulta fala. Sem isto o comprovante seria uma tabela de leis sem
     * dizer de que lote se trata.
     *
     * @return array<string, mixed>
     */
    private function identificacao(array $raw): array
    {
        return array_filter([
            'sql' => $raw['sql'] ?? null,
            'sql_formatado' => $raw['sql_formatado'] ?? null,
            'logradouro' => $raw['logradouro'] ?? null,
            'numero' => $raw['numero'] ?? null,
            'area_terreno' => $raw['area_terreno'] ?? null,
            'area_construida' => $raw['area_construida'] ?? null,
        ], fn ($v) => $v !== null && $v !== '');
    }

    /**
     * Uma linha por lei incidente. Tabela PLANA: o presenter renderiza por `blocoConsultaPublica`,
     * que lê `registros[]` e rotula coluna a coluna — payload aninhado cairia no `blocoCertidao` e
     * a relação inteira seria descartada.
     *
     * @return list<array<string, string>>
     */
    private function registros(array $raw): array
    {
        $linhas = [];

        foreach ((array) ($raw['incidencias'] ?? []) as $lei) {
            if (! is_array($lei)) {
                continue;
            }

            $linhas[] = array_filter([
                'norma' => $this->norma($lei),
                'tipo' => $this->texto($lei['tx_descricao_tipo_melhoramento'] ?? null),
                'classe' => $this->texto($lei['tp_classe_lei_melhoramento'] ?? null),
                'folha' => $this->texto($lei['nr_folha_lei_vigente'] ?? null),
                'complemento' => $this->texto($lei['dc_complemento_lei_melhoramento'] ?? null),
                'atualizado_em' => $this->data($lei['dt_carga'] ?? null),
            ], fn ($v) => $v !== null && $v !== '');
        }

        return $linhas;
    }

    /**
     * `DECRETO LEI 105/1941`. Tipo, número e ano vêm em colunas separadas e nenhum deles sozinho
     * identifica a norma — o número 105 se repete entre tipos e entre anos.
     */
    private function norma(array $lei): ?string
    {
        $tipo = $this->texto($lei['tx_dc_tipo_norma'] ?? null);
        $numero = $this->texto($lei['cd_numero_lei_vigente'] ?? null);
        $ano = $this->texto($lei['an_lei_melhoramento_vigente'] ?? null);

        if ($numero === null) {
            return $tipo;
        }

        $identificacao = $ano === null ? $numero : $numero.'/'.$ano;

        return $tipo === null ? $identificacao : $tipo.' '.$identificacao;
    }

    private function texto(mixed $valor): ?string
    {
        if ($valor === null || is_array($valor)) {
            return null;
        }

        $limpo = trim((string) $valor);

        return $limpo === '' ? null : $limpo;
    }

    /** `2026-05-26Z` (a grafia do GeoServer) → `26/05/2026`. */
    private function data(mixed $valor): ?string
    {
        $bruto = $this->texto($valor);

        if ($bruto === null) {
            return null;
        }

        return preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $bruto, $m) === 1
            ? "{$m[3]}/{$m[2]}/{$m[1]}"
            : $bruto;
    }

    /**
     * @param  list<array<string, string>>  $registros
     */
    private function resumo(array $registros, string $precisao = 'exata'): string
    {
        $total = count($registros);

        // 🔴 Lote grande demais para o filtro exato: a verificação usou a ENVOLTÓRIA do lote, que é
        // maior que ele. O que se pode afirmar então é "pode incidir", nunca "incide" — a
        // envoltória só erra para MAIS, e o texto tem de errar junto, para o mesmo lado.
        if ($precisao === 'aproximada') {
            $plural = $total === 1 ? 'lei de melhoramento viário vigente pode incidir' : 'leis de melhoramento viário vigentes podem incidir';

            return "{$total} {$plural} sobre o lote. ⚠️ Verificação APROXIMADA: o lote é grande "
                .'demais para o filtro exato, então foi usada a área envoltória — a incidência real '
                .'precisa ser confirmada na Certidão de Melhoramento Viário da Prefeitura.';
        }

        $plural = $total === 1 ? 'lei de melhoramento viário vigente incide' : 'leis de melhoramento viário vigentes incidem';

        return "{$total} {$plural} sobre o lote, segundo a base cartográfica do Município de São "
            .'Paulo. A consulta é do dado municipal e não substitui a Certidão de Melhoramento '
            .'Viário emitida pela Prefeitura.';
    }

    /** @return array<string, mixed> */
    private function bloco(array $dados): array
    {
        return [
            $this->chave() => array_filter($dados, fn ($v) => $v !== null),
            'consultas_realizadas' => [$this->chave()],
        ];
    }
}
