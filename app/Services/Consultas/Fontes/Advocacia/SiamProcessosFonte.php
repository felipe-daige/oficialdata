<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Contracts\Fonte;
use App\Services\Consultas\Contracts\FonteSemComprovanteDaOrigem;

/**
 * SIAM/MG — processos ambientais de Minas Gerais (SEMAD, FEAM, IEF, IGAM), por CNPJ ou CPF.
 *
 * 🔴 **É fonte de DADO, não de veredito** — mesma taxonomia do `cetesb_licenciamento`. Ter processo
 * ambiental é o estado NORMAL de quem opera atividade regulada: é assim que se licencia, que se
 * pede outorga de água e que se protocola FOBI. Tratar como fonte de lista
 * (`Negativa = nada consta` / `Positiva = N ocorrências`) carimbaria de irregular exatamente quem
 * está em dia — o bug do `certidao_tcu` de 2026-07-29 com o sinal invertido. Por isso o contrato é
 * `status_consulta` e nenhum Positiva/Negativa é emitido.
 *
 * Também **não é certidão**: o SIAM não devolve documento com código de autenticidade, então a
 * fonte não alimenta `certidoes` nem os alertas de vencimento. A Certidão de Regularidade Florestal
 * do IEF é outro produto, com SLA em dias.
 *
 * ✅ **Aceita CPF nativamente** — ao contrário da CETESB, cujo formulário só tem campo de CNPJ. O
 * JavaScript do próprio SIAM valida CPF e CNPJ em ramos distintos, então PF aqui é entrada de
 * primeira classe, não tolerância.
 *
 * Cobertura: **só Minas Gerais.** O SIAM é o sistema ambiental do estado; empreendimento em outra
 * UF não está na base, e o ambiental FEDERAL (IBAMA, CAR) é outro conjunto de fontes. A consulta
 * roda mesmo com alvo de fora — a unidade em MG é justamente o que se quer descobrir.
 *
 * Contrato medido: `docs/provedores/semad-mg/siam-mg.md`. Origem gratuita — custo de provedor R$ 0.
 */
class SiamProcessosFonte implements Fonte, FonteSemComprovanteDaOrigem
{
    public function chave(): string
    {
        return 'siam_processos';
    }

    public function fornece(): array
    {
        return [$this->chave()];
    }

    public function provider(): string
    {
        return 'siam';
    }

    public function slug(): string
    {
        return 'siam/processos';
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
     * PF e PJ, sem gate de env: o formulário da origem valida CPF num ramo próprio
     * (`validaCPF`) e o custo de errar é R$ 0 — não há chamada paga a proteger aqui.
     */
    public function aceitaPessoa(): array
    {
        return ['PF', 'PJ'];
    }

    /**
     * O SIAM não emite documento — responde uma tela. O comprovante é nosso, com estas colunas.
     *
     * @return array<string, string>
     */
    public function colunasComprovante(): array
    {
        return [
            'processo' => 'Processo técnico',
            'papel' => 'Papel do consultado',
            'empreendedor' => 'Empreendedor',
            'empreendimento' => 'Empreendimento',
            'municipio' => 'Município',
            'processos_vinculados' => 'Processos vinculados',
            'situacao' => 'Situação',
        ];
    }

    public function custoCreditos(): float
    {
        return (float) config('consultas.fontes.siam_processos', 1.00);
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
        return 'A consulta do SIAM/MG precisa do CNPJ ou CPF do consultado.';
    }

    public function normalizar(array $raw, string $status = 'sucesso'): array
    {
        if ($status === 'sucesso') {
            $registros = $this->registros($raw);

            return $this->bloco([
                'status_consulta' => 'SUCESSO',
                'total_empreendedores' => (int) ($raw['total_empreendedores'] ?? 0),
                'total_processos' => count($registros),
                'registros' => $registros,
                'mensagem' => $this->resumo($raw, $registros),
                'consultado_em' => now()->toIso8601String(),
            ]);
        }

        if ($status === 'nao_encontrado') {
            return $this->bloco([
                'status_consulta' => 'NAO_ENCONTRADO',
                'total_empreendedores' => 0,
                'total_processos' => 0,
                'registros' => [],
                // Texto deliberadamente descritivo: NÃO afirma regularidade. Não constar no SIAM
                // pode significar atividade não sujeita a licenciamento — ou o contrário.
                'mensagem' => 'Nenhum processo ambiental deste documento consta no SIAM/MG. '
                    .'A consulta cobre apenas Minas Gerais e não atesta regularidade ambiental.'
                    .$this->notaDescartados($raw),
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
     * Achata os dois papéis numa TABELA — uma linha por processo técnico.
     *
     * A origem é hierárquica (empreendedor → processos) e ainda vem por dois caminhos distintos,
     * mas o card renderiza por `blocoConsultaPublica`, que lê `registros[]` PLANO e rotula coluna a
     * coluna. Emitir o aninhamento faria o presenter cair no `default` (`blocoCertidao`) e
     * DESCARTAR a relação inteira — card com badge e nenhuma linha.
     *
     * 🔴 O mesmo processo aparece nos dois caminhos quando o alvo é empreendedor E empreendimento
     * de si mesmo (medido na VALE). Duplicar a linha faria o card contar o mesmo processo duas
     * vezes; some-se num papel só, e o leitor perde a informação de que ele responde nos dois
     * papéis. Por isso a linha é única e a coluna `papel` acumula.
     *
     * ⚠️ Coluna nova aqui exige rótulo em `ResultadoDetalhePresenter::blocoConsultaPublica` —
     * chave sem rótulo é descartada silenciosamente.
     *
     * @return list<array<string, string>>
     */
    private function registros(array $raw): array
    {
        $linhas = [];

        foreach ((array) ($raw['empreendedores'] ?? []) as $empreendedor) {
            // `papeis` é lista INTERNA: vira a coluna `papel` no fim, em `comPapel()`, depois que
            // a junção dos dois caminhos somou os papéis do mesmo processo.
            $base = ['papeis' => ['Empreendedor']] + array_filter([
                'empreendedor' => $empreendedor['nome'] ?? null,
                'municipio' => $empreendedor['municipio'] ?? null,
            ], fn ($v) => $v !== null && $v !== '');

            $processos = (array) ($empreendedor['processos'] ?? []);

            if ($processos === []) {
                // Diz POR QUE não há processo listado: nenhum, ou a etapa 2 não foi aberta. Sem
                // esta distinção "vazio" mentiria nos cadastros cortados pelo teto.
                $linhas[] = $base + ['situacao' => match (true) {
                    ! empty($empreendedor['processos_omitidos']) => 'Detalhamento não aberto (limite da consulta)',
                    ! empty($empreendedor['processos_indisponiveis']) => 'Detalhamento indisponível na origem',
                    default => 'Cadastro sem processo listado',
                }];

                continue;
            }

            foreach ($processos as $processo) {
                $linhas[] = $this->linha($base, $processo);
            }
        }

        foreach ((array) ($raw['processos_como_empreendimento'] ?? []) as $processo) {
            $linhas[] = $this->linha(['papeis' => ['Empreendimento']], $processo);
        }

        return $this->unir($linhas);
    }

    /**
     * @param  array<string, mixed>  $base
     * @param  array<string, mixed>  $processo
     * @return array<string, mixed>
     */
    private function linha(array $base, array $processo): array
    {
        return $base + array_filter([
            'processo' => $processo['processo'] ?? null,
            'empreendedor' => $processo['empreendedor'] ?? null,
            'empreendimento' => $processo['empreendimento'] ?? null,
            // Quantos processos correm sob aquele processo técnico — o SIAM chama a coluna de
            // "Total de Processos" e ela é a medida de movimentação do empreendimento.
            'processos_vinculados' => ($processo['total_processos'] ?? '') !== '' ? (string) $processo['total_processos'] : null,
        ], fn ($v) => $v !== null && $v !== '');
    }

    /**
     * Junta as linhas do mesmo (processo, empreendimento) vindas dos dois caminhos, acumulando o
     * papel. Linha de cadastro SEM número de processo não tem chave de junção e nunca se funde.
     *
     * @param  list<array<string, mixed>>  $linhas
     * @return list<array<string, string>>
     */
    private function unir(array $linhas): array
    {
        $juntadas = [];
        $soltas = [];

        foreach ($linhas as $linha) {
            $processo = (string) ($linha['processo'] ?? '');

            if ($processo === '') {
                $soltas[] = $this->comPapel($linha);

                continue;
            }

            $chave = $processo.'|'.($linha['empreendimento'] ?? '');

            if (! isset($juntadas[$chave])) {
                $juntadas[$chave] = $linha;

                continue;
            }

            // O que já estava vence no conteúdo — veio da etapa 2, que traz o município do
            // cadastro do empreendedor, ausente na tela do empreendimento. O `+` só completa
            // o que falta. Do papel, os dois lados importam.
            $papeis = array_merge((array) $juntadas[$chave]['papeis'], (array) $linha['papeis']);
            $juntadas[$chave] = $juntadas[$chave] + $linha;
            $juntadas[$chave]['papeis'] = $papeis;
        }

        return array_merge(array_map(fn (array $l) => $this->comPapel($l), array_values($juntadas)), $soltas);
    }

    /**
     * Troca a lista interna de papéis pela coluna que o card mostra. Só existem dois papéis, então
     * a frase é fechada — montá-la por concatenação daria "Empreendimento e empreendedor" conforme
     * a ordem de chegada, e a mesma informação escrita de dois jeitos parece dado diferente.
     *
     * @param  array<string, mixed>  $linha
     * @return array<string, string>
     */
    private function comPapel(array $linha): array
    {
        $papeis = array_values(array_unique((array) ($linha['papeis'] ?? [])));
        unset($linha['papeis']);

        return ['papel' => count($papeis) > 1 ? 'Empreendedor e empreendimento' : ($papeis[0] ?? '')] + $linha;
    }

    private function resumo(array $raw, array $registros): string
    {
        $empreendedores = (int) ($raw['total_empreendedores'] ?? 0);
        $processos = count(array_filter($registros, fn (array $l) => ($l['processo'] ?? '') !== ''));

        $texto = $processos === 1
            ? '1 processo ambiental no SIAM/MG'
            : "{$processos} processos ambientais no SIAM/MG";

        $texto .= $empreendedores === 1
            ? ', em 1 cadastro de empreendedor.'
            : ", em {$empreendedores} cadastros de empreendedor.";

        if (! empty($raw['caminho_empreendedor_indisponivel'])) {
            $texto .= ' A busca por empreendedor não respondeu — a relação pode estar incompleta.';
        }

        if (! empty($raw['caminho_empreendimento_indisponivel'])) {
            $texto .= ' A busca por empreendimento não respondeu — a relação pode estar incompleta.';
        }

        return $texto.$this->notaDescartados($raw);
    }

    /**
     * O SIAM casa documento por SUBSTRING. Quando o filtro exato descarta cadastro homônimo, o
     * resultado conta — sem isso, "achei 0" e "achei só de terceiro" ficariam indistinguíveis para
     * quem depois vê o mesmo nome no portal e acha que a consulta falhou.
     */
    private function notaDescartados(array $raw): string
    {
        $descartados = (int) ($raw['descartados_por_documento'] ?? 0);

        return $descartados > 0
            ? " {$descartados} cadastro(s) de documento apenas parecido foram descartados: a busca da origem casa por trecho do número."
            : '';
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
