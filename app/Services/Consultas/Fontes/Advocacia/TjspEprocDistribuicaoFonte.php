<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Contracts\FonteReconheceNumero;

/**
 * TJSP — processos NOVOS do eproc, achados pelo NOME da parte no índice da Lista de Distribuição.
 *
 * Pesquisa documental depende de homologação por acesso/grau. A lista do dia traz partes por
 * nome. Esta fonte lê o NOSSO índice (`eproc_distribuicoes`), coletado todo dia — custo zero por
 * consulta. Cobre o que foi distribuído desde o início da coleta.
 *
 * `FonteReconheceNumero` com sistema `eproc` e NENHUM número reconhecido: o roteador nunca a escolhe
 * para ler um processo por número (quem lê é a porta eproc do e-SAJ), e a vigilância a enxerga como o
 * OUTRO acervo do TJSP. Doc: docs/produtos/monitoramento-processos/eproc-distribuicao-tjsp.md
 */
class TjspEprocDistribuicaoFonte extends EsajProcessosFonteBase implements FonteReconheceNumero
{
    public function chave(): string
    {
        return 'tjsp_eproc_distribuicao';
    }

    public function provider(): string
    {
        return 'eproc_distribuicao';
    }

    public function slug(): string
    {
        return 'indice/tjsp';
    }

    protected function tribunal(): string
    {
        return 'tjsp';
    }

    protected function caderno(): string
    {
        return 'primeiro-grau';
    }

    protected function estadoPorExtenso(): string
    {
        return 'de São Paulo';
    }

    public function siglaCurta(): string
    {
        return 'TJSP';
    }

    public function tribunaisAtendidos(): array
    {
        return ['8.26'];
    }

    public function grausAtendidos(): array
    {
        return [1, 2];
    }

    public function sistema(): string
    {
        return 'eproc';
    }

    public function reconheceNumero(string $numeroCnj, ?string $sistema = null): bool
    {
        return false;
    }

    public function aceitaNumeroProcesso(): bool
    {
        return false;
    }

    public function custoCreditos(): float
    {
        return 0.0;
    }

    public function params(array $alvo): array
    {
        $nome = trim((string) ($alvo['nome'] ?? $alvo['razao_social'] ?? $alvo['alvo_nome'] ?? ''));

        return parent::params($alvo) + array_filter([
            'alvo_nome' => $nome, 'grau' => $alvo['grau'] ?? null,
            'cursor' => $alvo['cursor'] ?? null, 'limite' => $alvo['limite'] ?? null,
        ], fn ($v) => $v !== null && $v !== '');
    }

    public function pronta(): bool
    {
        return (bool) config('consultas.providers.eproc_distribuicao.habilitado', false)
            && in_array($this->chave(), (array) config('advocacia.fontes_publicas_liberadas', []), true);
    }

    /** O índice cobre os dois graus: o grau é o da LINHA da lista, não o primeiro que a fonte atende. */
    public function dadosProcessoDe(array $registro): array
    {
        $dados = parent::dadosProcessoDe($registro);

        if (in_array((int) ($registro['grau'] ?? 0), [1, 2], true)) {
            $dados['grau'] = (int) $registro['grau'];
        }

        return $dados;
    }

    public function tetoDaRelacao(): ?int
    {
        return null;
    }

    protected function chavesExtras(): array
    {
        return array_merge(parent::chavesExtras(), ['correspondencia', 'descoberta_execucao_id']);
    }

    /** O aviso que vai junto: achado pelo nome, só processos novos. */
    public function normalizar(array $raw, string $status = 'sucesso'): array
    {
        $bloco = parent::normalizar($raw, $status);

        if (! isset($bloco[$this->chave()])) {
            return $bloco;
        }

        $desde = $raw['data'][0]['indice_desde'] ?? null;
        $aviso = 'Processos do eproc do TJSP achados pelo NOME da parte na lista pública de distribuição'
            .($desde ? ' (distribuídos desde '.date('d/m/Y', strtotime((string) $desde)).')' : '')
            .'. A lista não traz CPF/CNPJ: confira homônimos.';
        $atual = trim((string) ($bloco[$this->chave()]['mensagem'] ?? ''));
        $bloco[$this->chave()]['mensagem'] = trim($atual.' '.$aviso);
        $bloco[$this->chave()]['indice_truncado'] = (bool) ($raw['data'][0]['truncado'] ?? false);
        $bloco[$this->chave()]['proximo_cursor'] = $raw['data'][0]['proximo_cursor'] ?? null;
        $bloco[$this->chave()]['continuidade_historica_comprovada'] = false;
        $bloco[$this->chave()]['mensagem'] .= ' A primeira data disponível não comprova continuidade entre os dias coletados.'
            .(($raw['data'][0]['truncado'] ?? false) ? ' Há mais candidatos; a busca exige continuação pelo cursor.' : '');

        return $bloco;
    }
}
