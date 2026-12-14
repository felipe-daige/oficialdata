<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Providers\TjmtConsultaProcessualProvider;

/**
 * Pesquisa processual do TJMT de UM grau (Felipe, 01/12/2026: consultas sempre separadas em 1º e 2º
 * grau, cada uma cobrada). A origem não filtra grau: cada página lê uma janela de
 * `janela_por_grau` páginas da Consulta Processual e fica com os itens do grau
 * (`TjmtConsultaProcessualProvider`). A combinada (`TjmtProcessosFonte`) segue registrada ANTES
 * destas e é a que o roteador entrega ao monitoramento, à vigilância e à carteira OAB: uma
 * chamada só, os dois graus.
 */
abstract class TjmtProcessosPorGrauFonteBase extends TjmtProcessosFonte
{
    abstract protected function grau(): int;

    public function chave(): string
    {
        return 'tjmt_processos_'.str_replace('-', '_', $this->caderno());
    }

    public function slug(): string
    {
        return 'tjmt/consulta-processual/'.$this->caderno();
    }

    protected function caderno(): string
    {
        return $this->grau() === 2 ? 'segundo-grau' : 'primeiro-grau';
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
        return 'A consulta ao TJMT precisa do número do processo ou do CPF/CNPJ da parte.';
    }

    /** Itens da ORIGEM lidos por página: 60 × a janela. Os do grau são parte deles. */
    public function paginasPorChamada(): int
    {
        return TjmtConsultaProcessualProvider::POR_PAGINA * TjmtConsultaProcessualProvider::janelaPorGrau();
    }

    public function paginaMaximaConsultavel(): ?int
    {
        return (int) ceil(max(1, (int) config('consultas.providers.tjmt_consulta.paginas_maximas', 166))
            / TjmtConsultaProcessualProvider::janelaPorGrau());
    }

    /**
     * O total que a origem declara é o dos DOIS graus. Com mais páginas, o card diz quantos do grau
     * vieram entre os itens lidos e o total dos dois graus, nunca "N processos" como se fosse o
     * acervo do grau; janela sem o grau com relação a seguir não é nada consta.
     */
    public function normalizar(array $raw, string $status = 'sucesso'): array
    {
        $bloco = parent::normalizar($raw, $status);
        $dados = $raw['data'][0] ?? [];

        if ($status !== 'sucesso' || ! isset($bloco[$this->chave()]['registros'], $dados['total_origem'])) {
            return $bloco;
        }

        $card = $bloco[$this->chave()];

        if ((int) ($dados['paginas'] ?? 1) <= (int) ($dados['pagina_atual'] ?? 1)) {
            return $bloco;
        }

        $quantos = count($card['registros']);
        $card['mensagem'] = sprintf(
            '%d processo(s) do %dº grau entre os %s mais recentes lidos nesta página. O TJMT declara %s processos para esta consulta somando os dois graus; as próximas páginas podem ser carregadas.',
            $quantos,
            $this->grau(),
            number_format((int) ($dados['itens_lidos'] ?? 0), 0, ',', '.'),
            number_format((int) $dados['total_origem'], 0, ',', '.'),
        );

        if (($restritos = (int) ($card['resultados_restritos'] ?? 0)) > 0) {
            $card['mensagem'] .= " {$restritos} processo(s) em segredo de justiça nesta página não podem ser detalhados pela consulta pública.";
        }

        if ($quantos === 0 && (int) ($card['resultados_restritos'] ?? 0) === 0) {
            $card['status'] = 'Indeterminado';
            $card['nada_consta'] = false;
        }

        $bloco[$this->chave()] = $card;

        return $bloco;
    }
}
