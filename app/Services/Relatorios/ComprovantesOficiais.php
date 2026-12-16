<?php

namespace App\Services\Relatorios;

use App\Models\ConsultaResultado;
use App\Services\Consultas\Cartorio\DocumentoSemRequerente;
use App\Support\Reports\AnexosPdf;

/**
 * Os documentos que os próprios órgãos emitiram nas consultas de um relatório, para irem no fim do PDF da Ficha (Felipe,
 * 16/12/2026: "dentro do PDF do nosso relatório SEMPRE tenha o comprovante oficial no final").
 *
 * Só entra documento da origem. A página que nós montamos com a resposta (`comprovante_sintetico`) não é comprovante do órgão
 * e fica de fora: muitos tribunais e as listas públicas respondem na tela e não emitem nada. Matrícula e certidão do cartório
 * têm caminho próprio (sem o requerente), e a certidão de IPTU já é anexada pelo relatório do imóvel.
 */
class ComprovantesOficiais
{
    private const ORDEM = ['fiscal', 'trabalhista', 'judicial_federal', 'tj_civel', 'tj_criminal', 'tj_falencia', 'processos', 'divida', 'protesto', 'sancao'];

    /** No relatório, só fonte de grupo oficial: base privada e birô de crédito (grupo `outros`) não são órgão. */
    private const DO_RELATORIO = ['cadastro_pf'];

    public function __construct(private LeitorResultados $leitor) {}

    /**
     * Por pessoa, na ordem em que foram consultadas; em cada uma, primeiro o que achou alguma coisa.
     *
     * @param  list<int>  $lotes
     * @return list<array{caminho: string, paginas: int, chave: string}>
     */
    public function dosLotes(array $lotes, int $userId): array
    {
        if ($lotes === [] || ! AnexosPdf::disponivel()) {
            return [];
        }
        $pessoas = [];
        $achados = [];
        foreach (ConsultaResultado::whereIn('consulta_lote_id', $lotes)->orderBy('id')->get() as $r) {
            $pessoa = $r->cliente_id.'|'.$r->participante_id;
            $pessoas[$pessoa] ??= count($pessoas);
            $dados = (array) $r->resultado_dados;
            $chaves = array_values(array_filter(array_map('strval', array_keys($dados)),
                fn (string $c) => in_array($c, self::DO_RELATORIO, true) || in_array($this->leitor->grupoDe($c), self::ORDEM, true)));
            foreach ($this->dosDados($dados, $chaves, $userId) as $a) {
                $achados[$a['caminho']] ??= $a + ['pessoa' => $pessoas[$pessoa]];
            }
        }
        // `usort` é estável: dentro da pessoa vale a ordem de `dosDados`.
        $lista = array_values($achados);
        usort($lista, fn ($a, $b) => $a['pessoa'] <=> $b['pessoa']);

        return array_map(fn ($a) => array_diff_key($a, ['pessoa' => true]), $lista);
    }

    /**
     * @param  array<string, mixed>  $dados  `resultado_dados` de uma pessoa
     * @param  list<string>  $chaves
     * @return list<array{caminho: string, paginas: int, chave: string}>
     */
    public function dosDados(array $dados, array $chaves, int $userId): array
    {
        $lista = [];
        foreach ($chaves as $i => $chave) {
            if (DocumentoSemRequerente::aceitaFonte($chave)) {
                continue;
            }
            $caminho = AnexosPdf::caminho($this->leitor->comprovante($dados, $chave), $userId);
            if ($caminho === null || (string) file_get_contents($caminho, false, null, 0, 5) !== '%PDF-') {
                continue;
            }
            $posicao = array_search($this->leitor->grupoDe($chave), self::ORDEM, true);
            $lista[] = ['caminho' => $caminho, 'paginas' => max(1, (int) AnexosPdf::paginas($caminho)), 'chave' => $chave,
                'ordem' => [$this->leitor->situacao($dados, $chave) === LeitorResultados::POSITIVA ? 0 : 1, $posicao === false ? count(self::ORDEM) : $posicao, $i]];
        }
        usort($lista, fn ($a, $b) => $a['ordem'] <=> $b['ordem']);

        return array_map(fn ($a) => array_diff_key($a, ['ordem' => true]), $lista);
    }
}
