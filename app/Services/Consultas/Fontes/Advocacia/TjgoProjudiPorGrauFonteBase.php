<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Providers\ProjudiTjgoProvider;

/**
 * Pesquisa processual do TJGO de UM grau (Felipe, 01/12/2026: consultas sempre separadas em 1º e 2º
 * grau; no TJGO, abrindo todas as fichas). A relação não marca instância: cada página do grau lê uma
 * janela de `janela_por_grau` páginas da relação, abre a ficha de todas as linhas pela rota pública por
 * número e fica com as do grau (`ProjudiTjgoProvider::porGrau`). O processo com recurso aparece nos
 * dois graus: no TJGO ele corre nos autos de origem, com o mesmo número.
 *
 * A combinada (`TjgoProjudiProcessosFonte`) segue registrada ANTES destas: é a do monitoramento, da
 * vigilância, da carteira OAB, dos relatórios e da busca nacional, numa chamada só.
 */
abstract class TjgoProjudiPorGrauFonteBase extends TjgoProjudiProcessosFonte
{
    abstract protected function grau(): int;

    public function chave(): string
    {
        return 'tjgo_projudi_processos_'.str_replace('-', '_', $this->caderno());
    }

    public function slug(): string
    {
        return 'projudi_tjgo/tjgo/'.$this->caderno();
    }

    protected function caderno(): string
    {
        return $this->grau() === 2 ? 'segundo-grau' : 'primeiro-grau';
    }

    public function siglaCurta(): string
    {
        return 'TJGO-'.$this->grau();
    }

    public function grausAtendidos(): array
    {
        return [$this->grau()];
    }

    /** A carteira OAB lê a combinada; aqui entraria em dobro (`CarteiraTribunalOab::fontesDe`). */
    public function aceitaBuscaPorOab(): bool
    {
        return false;
    }

    public function motivoIndisponivel(array $alvo): string
    {
        return 'Informe o número do processo, CPF/CNPJ ou nome da parte.';
    }

    /** Sem ficha não há grau: com `abrir_fichas` desligado a consulta por grau não vende. */
    public function pronta(): bool
    {
        return (bool) config('consultas.providers.projudi_tjgo.abrir_fichas', false) && parent::pronta();
    }

    /** Itens da RELAÇÃO lidos por página: 15 × a janela. Os do grau são parte deles. */
    public function paginasPorChamada(): int
    {
        return 15 * ProjudiTjgoProvider::janelaPorGrau();
    }

    public function normalizar(array $raw, string $status = 'sucesso'): array
    {
        $bloco = parent::normalizar($raw, $status);
        $dados = $raw['data'][0] ?? [];

        if ($status !== 'sucesso' || ! isset($bloco[$this->chave()]['registros'], $dados['itens_lidos'])) {
            return $bloco;
        }

        $card = $bloco[$this->chave()];
        $quantos = count($card['registros']);
        $temMais = (int) ($dados['paginas'] ?? 1) > (int) ($dados['pagina_atual'] ?? 1);
        $semGrau = (int) ($dados['processos_sem_grau'] ?? 0);
        $restritos = (int) ($dados['resultados_restritos'] ?? 0);

        $card['mensagem'] = sprintf('%d processo(s) com tramitação no %dº grau entre os %s lidos na relação do tribunal.',
            $quantos, $this->grau(), number_format((int) $dados['itens_lidos'], 0, ',', '.'));
        if ($temMais) {
            $card['mensagem'] .= sprintf(' A relação tem %s páginas, dos dois graus juntos; as demais podem ser carregadas.',
                number_format((int) ($dados['paginas_origem'] ?? 1), 0, ',', '.'));
        }
        if ($semGrau > 0) {
            $card['processos_sem_grau'] = $semGrau;
            $card['mensagem'] .= " {$semGrau} processo(s) sem a ficha aberta pelo tribunal ficaram fora: sem ela não há como dizer o grau.";
        }
        if ($restritos > 0) {
            $card['mensagem'] .= " {$restritos} resultado(s) em segredo de justiça não puderam ser detalhados pela consulta pública.";
        }
        if ($quantos === 0) {
            $card['status'] = 'Indeterminado';
            $card['nada_consta'] = false;
        }

        $bloco[$this->chave()] = $card;

        return $bloco;
    }
}
