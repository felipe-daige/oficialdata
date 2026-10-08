<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Contracts\Fonte;
use App\Services\Consultas\Contracts\FonteSemComprovanteDaOrigem;

/**
 * Licenciamento ambiental da CETESB (estado de São Paulo), por CNPJ ou CPF.
 *
 * 🔴 **É fonte de DADO, não de veredito.** Ter licenciamento na CETESB é o estado NORMAL de quem
 * opera atividade regulada — a ausência é que pode ser o problema. Tratar como fonte de lista
 * (`Negativa = nada consta` / `Positiva = N ocorrências`) acusaria de irregularidade justamente
 * a empresa em dia, que é o erro do `certidao_tcu` de 2026-07-29 com o sinal invertido. Por isso
 * o contrato é `status_consulta`, como no `pref_sp_ccm`, e nenhum Positiva/Negativa é emitido.
 *
 * Também **não é certidão**: a CETESB não devolve documento com código de autenticidade por esta
 * tela, então a fonte não alimenta `certidoes` nem os alertas de vencimento. O que ela entrega é o
 * espelho da consulta pública — as unidades cadastradas do documento e as solicitações de cada uma.
 *
 * Cobertura: **só o estado de São Paulo.** A CETESB é o órgão ambiental paulista; unidade em outra
 * UF simplesmente não está na base, e o ambiental FEDERAL (IBAMA, CAR) é outro conjunto de fontes.
 * A consulta é feita mesmo assim quando o alvo é de fora — a empresa pode ter filial em SP, e é
 * justamente esse o caso que se quer descobrir.
 *
 * Contrato medido: `docs/provedores/cetesb/cetesb.md`. Origem gratuita — custo de provedor R$ 0.
 */
class CetesbLicenciamentoFonte implements Fonte, FonteSemComprovanteDaOrigem
{
    public function chave(): string
    {
        return 'cetesb_licenciamento';
    }

    public function fornece(): array
    {
        return [$this->chave()];
    }

    public function provider(): string
    {
        return 'cetesb';
    }

    public function slug(): string
    {
        return 'cetesb/licenciamento';
    }

    public function slugPara(array $alvo): string
    {
        return $this->slug();
    }

    public function params(array $alvo): array
    {
        return [
            'documento' => preg_replace(
                '/\D/',
                '',
                (string) ($alvo['documento'] ?? $alvo['cnpj'] ?? $alvo['cpf'] ?? ''),
            ),
        ];
    }

    /**
     * 🔴 **PF NÃO EXISTE NESTA ORIGEM — medido no HTML do formulário em 2026-08-24, custo R$ 0.**
     * `processo_consulta.asp` oferece 5 campos de busca: `sd` (nº da solicitação), **`cgc`, rotulado
     * CNPJ e com `maxlength="14"`**, `razao` (razão social), `endereco` e `cep`. **Não há campo de
     * CPF.** O `cgc` engole 11 dígitos porque 11 < 14, não porque aceite pessoa física — e por isso
     * o CPF real testado voltou `200` com ZERO unidades: entrou num índice de CNPJ e não casou.
     *
     * Isso encerra a pendência antiga ("achar um CPF real com processo"): não há CPF que resolva,
     * porque não existe entrada por CPF. `aceitaPessoa()` fica em PJ e o gate
     * `cetesb_licenciamento_pf` só faria sentido se a CETESB publicasse uma busca por pessoa física.
     *
     * 💡 Não explorado: o campo `razao` permite **busca por nome**, caminho que não usamos hoje.
     */
    public function aceitaPessoa(): array
    {
        return in_array('cetesb_licenciamento_pf', (array) config('advocacia.fontes_pf_liberadas', []), true)
            ? ['PF', 'PJ']
            : ['PJ'];
    }

    /**
     * A CETESB não emite documento por esta tela — o comprovante é nosso, com estas colunas.
     *
     * @return array<string, string>
     */
    public function colunasComprovante(): array
    {
        return [
            'unidade' => 'Unidade',
            'municipio' => 'Município',
            'endereco' => 'Endereço',
            'atividade' => 'Atividade',
            'cadastro_cetesb' => 'Cadastro CETESB',
            'sd' => 'SD',
            'data' => 'Data da SD',
            'processo' => 'Processo',
            'objeto' => 'Objeto',
            'documento' => 'Documento',
            'situacao' => 'Situação',
            'desde' => 'Desde',
        ];
    }

    public function custoCreditos(): float
    {
        return (float) config('consultas.fontes.cetesb_licenciamento', 1.00);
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
        return $this->params($alvo)['documento'] !== '';
    }

    public function motivoIndisponivel(array $alvo): string
    {
        return 'A consulta da CETESB precisa do CNPJ ou CPF do consultado.';
    }

    public function normalizar(array $raw, string $status = 'sucesso'): array
    {
        if ($status === 'sucesso') {
            return $this->bloco([
                'status_consulta' => 'SUCESSO',
                'total_unidades' => (int) ($raw['total_unidades'] ?? 0),
                'registros' => $this->registros($raw),
                'total_solicitacoes' => $this->totalSolicitacoes($raw),
                'fichas_omitidas' => $this->contar($raw, 'ficha_omitida'),
                'fichas_indisponiveis' => $this->contar($raw, 'ficha_indisponivel'),
                'mensagem' => $this->resumo($raw),
                'consultado_em' => now()->toIso8601String(),
            ]);
        }

        if ($status === 'nao_encontrado') {
            return $this->bloco([
                'status_consulta' => 'NAO_ENCONTRADO',
                'total_unidades' => 0,
                'registros' => [],
                'total_solicitacoes' => 0,
                // Texto deliberadamente descritivo: NÃO afirma regularidade. Não constar no
                // licenciamento pode significar atividade não sujeita a licença — ou o contrário.
                'mensagem' => 'Nenhuma unidade deste documento consta no licenciamento da CETESB. '
                    .'A consulta cobre apenas o estado de São Paulo e não atesta regularidade ambiental.',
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
     * Achata unidade × solicitação numa TABELA — uma linha por solicitação de licença.
     *
     * A origem é hierárquica (unidade → solicitações), mas o card do resultado renderiza por
     * `blocoConsultaPublica`, que lê `registros[]` plano e rotula coluna a coluna. Emitir o
     * aninhamento faria o presenter cair no `default` (`blocoCertidao`) e DESCARTAR tudo — o card
     * sairia com badge e nenhuma linha, que é exatamente o bug de 2026-07-29 das fontes de lista.
     *
     * 🔴 Unidade SEM solicitação também vira linha. Ela está cadastrada na CETESB, e some do card
     * se a linha depender de existir processo — o cadastro é justamente parte do que se consulta.
     *
     * ⚠️ Coluna nova aqui exige rótulo em `ResultadoDetalhePresenter::blocoConsultaPublica` —
     * chave sem rótulo é descartada silenciosamente.
     *
     * @return list<array<string, string>>
     */
    private function registros(array $raw): array
    {
        $linhas = [];

        foreach ((array) ($raw['unidades'] ?? []) as $unidade) {
            $cadastro = (array) ($unidade['cadastro'] ?? []);

            $base = array_filter([
                'unidade' => $cadastro['razao_social'] ?? $unidade['razao_social'] ?? null,
                'municipio' => $cadastro['municipio'] ?? $unidade['municipio'] ?? null,
                'endereco' => $this->endereco($cadastro, $unidade),
                'atividade' => $cadastro['atividade'] ?? null,
                'cadastro_cetesb' => $cadastro['cadastro_cetesb'] ?? null,
            ], fn ($v) => $v !== null && $v !== '');

            $solicitacoes = (array) ($unidade['solicitacoes'] ?? []);

            if ($solicitacoes === []) {
                // Diz POR QUE não há processo listado: nenhum, ou a ficha não foi aberta. Sem esta
                // distinção "vazio" mentiria nas unidades cortadas pelo teto de `max_unidades`.
                $linhas[] = $base + ['situacao' => match (true) {
                    ! empty($unidade['ficha_omitida']) => 'Detalhamento não aberto (limite da consulta)',
                    ! empty($unidade['ficha_indisponivel']) => 'Detalhamento indisponível na origem',
                    default => 'Sem solicitação registrada',
                }];

                continue;
            }

            foreach ($solicitacoes as $solicitacao) {
                $linhas[] = $base + array_filter([
                    'sd' => $solicitacao['sd'] ?? null,
                    'data' => $solicitacao['sd_data'] ?? null,
                    'processo' => $solicitacao['processo'] ?? null,
                    'objeto' => $solicitacao['objeto'] ?? null,
                    'documento' => $solicitacao['documento'] ?? null,
                    'situacao' => $solicitacao['situacao'] ?? null,
                    'desde' => $solicitacao['desde'] ?? null,
                ], fn ($v) => $v !== null && $v !== '');
            }
        }

        return $linhas;
    }

    /** Logradouro, número e bairro numa coluna só — três colunas quase vazias piorariam a tabela. */
    private function endereco(array $cadastro, array $unidade): ?string
    {
        $partes = array_filter([
            trim(($cadastro['logradouro'] ?? $unidade['logradouro'] ?? '').' '.($cadastro['numero'] ?? '')),
            $cadastro['bairro'] ?? null,
            $cadastro['cep'] ?? null,
        ], fn ($v) => is_string($v) && trim($v) !== '');

        return $partes === [] ? null : implode(' · ', $partes);
    }

    private function totalSolicitacoes(array $raw): int
    {
        return array_sum(array_map(
            fn (array $u) => count((array) ($u['solicitacoes'] ?? [])),
            (array) ($raw['unidades'] ?? []),
        ));
    }

    private function contar(array $raw, string $marcador): int
    {
        return count(array_filter(
            (array) ($raw['unidades'] ?? []),
            fn (array $u) => ! empty($u[$marcador]),
        ));
    }

    private function resumo(array $raw): string
    {
        $unidades = (int) ($raw['total_unidades'] ?? 0);
        $solicitacoes = $this->totalSolicitacoes($raw);

        $texto = $unidades === 1
            ? '1 unidade cadastrada na CETESB'
            : "{$unidades} unidades cadastradas na CETESB";

        $texto .= $solicitacoes === 1
            ? ', com 1 solicitação de licenciamento.'
            : ", com {$solicitacoes} solicitações de licenciamento.";

        $omitidas = $this->contar($raw, 'ficha_omitida');
        if ($omitidas > 0) {
            $texto .= " O detalhamento de {$omitidas} unidade(s) não foi aberto por limite da consulta.";
        }

        return $texto;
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
