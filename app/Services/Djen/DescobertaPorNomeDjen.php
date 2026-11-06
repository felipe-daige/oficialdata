<?php

namespace App\Services\Djen;

use App\Models\Cliente;
use App\Models\Participante;
use App\Support\Documento;

/**
 * Descoberta de processo pelo **nome da parte**, no DJEN — sem login, sem custo, nacional.
 *
 * 🔴 **O que isto é e o que NÃO é.** O DJEN indexa publicação, não acervo: o que volta são os
 * processos em que a parte foi intimada desde que o diário eletrônico existe. É a única descoberta
 * possível sem sessão em tribunal que fechou a consulta pública (o ES é o caso: `ConsultaPublica`
 * devolve `300` para o PDPJ, com login gov.br).
 *
 * 🔴 **Nome não é documento, e a origem não aceita documento** — medido em 2026-11-05:
 * `numeroDocumento` e `cpfCnpjParte` são IGNORADOS pela API (voltam o total sem filtro, o que
 * pareceria "10 mil publicações deste CPF"). Só `nomeParte` filtra. Logo, homônimo ENTRA, e esta
 * classe nunca afirma que o processo é do alvo: devolve `confianca`.
 *
 * `confianca`:
 * - `documento_confere` — o nome do destinatário bate com um cadastro NOSSO que tem o mesmo
 *   documento do alvo (identidade reforçada pelo que já sabíamos);
 * - `nome_exato` — destinatário idêntico ao nome pedido, sem outro cadastro com nome igual;
 * - `homonimo_possivel` — nome igual existe em mais de um documento no nosso cadastro, ou o
 *   destinatário só contém o nome pedido. Exige conferência humana antes de virar carteira.
 */
class DescobertaPorNomeDjen
{
    public const MAX_PAGINAS = 6;

    public function __construct(private DjenClient $djen) {}

    /**
     * @param  string|null  $documento  do alvo, quando conhecido — só para reforçar identidade
     * @return array{total:int, paginas:int, indisponivel:bool, processos:list<array<string,mixed>>}
     */
    public function buscar(string $nome, ?string $tribunal = null, ?string $documento = null, int $dias = 365): array
    {
        $nome = trim(preg_replace('/\s+/', ' ', $nome));
        $inicio = now()->subDays(max(1, $dias))->toDateString();
        $fim = now()->toDateString();

        $porProcesso = [];
        $total = 0;
        $paginas = 0;

        for ($pagina = 1; $pagina <= self::MAX_PAGINAS; $pagina++) {
            $r = $this->djen->porNomeParte($nome, $tribunal, $pagina, $inicio, $fim);

            if ($r === null) {
                return ['total' => $total, 'paginas' => $paginas, 'indisponivel' => true,
                    'processos' => array_values($porProcesso)];
            }

            $paginas++;
            $total = $r['count'];
            $lote = (array) $r['items'];

            foreach ($lote as $it) {
                $this->acumular($porProcesso, $it, $nome, $documento);
            }

            if (count($lote) < DjenClient::POR_PAGINA) {
                break;
            }
        }

        // Mais recente primeiro: é o que interessa a quem procura processo ativo.
        usort($porProcesso, fn ($a, $b) => strcmp((string) $b['ultima_publicacao'], (string) $a['ultima_publicacao']));

        return ['total' => $total, 'paginas' => $paginas, 'indisponivel' => false,
            'processos' => array_values($porProcesso)];
    }

    private function acumular(array &$porProcesso, array $it, string $nome, ?string $documento): void
    {
        $numero = preg_replace('/\D/', '', (string) ($it['numero_processo'] ?? ''));

        if (strlen($numero) !== 20 || ($it['status'] ?? 'P') === 'C') {
            return;
        }

        $destinatarios = collect($it['destinatarios'] ?? [])->pluck('nome')->filter()->map(
            fn ($n) => trim(preg_replace('/\s+/', ' ', (string) $n))
        )->unique()->values()->all();

        $data = (string) ($it['data_disponibilizacao'] ?? '');
        $atual = $porProcesso[$numero] ?? null;

        $porProcesso[$numero] = [
            'numero_cnj' => $numero,
            'tribunal' => $it['siglaTribunal'] ?? ($atual['tribunal'] ?? null),
            'classe' => $it['nomeClasse'] ?? ($atual['classe'] ?? null),
            'orgao' => $it['nomeOrgao'] ?? ($atual['orgao'] ?? null),
            'publicacoes' => ($atual['publicacoes'] ?? 0) + 1,
            'primeira_publicacao' => min(array_filter([$atual['primeira_publicacao'] ?? null, $data])),
            'ultima_publicacao' => max((string) ($atual['ultima_publicacao'] ?? ''), $data),
            'destinatarios' => array_values(array_unique(array_merge($atual['destinatarios'] ?? [], $destinatarios))),
            'confianca' => $this->confianca($destinatarios, $nome, $documento, $atual['confianca'] ?? null),
        ];
    }

    /** A melhor confiança já vista neste processo — uma publicação boa não é apagada por outra fraca. */
    private function confianca(array $destinatarios, string $nome, ?string $documento, ?string $anterior): string
    {
        $ordem = ['homonimo_possivel' => 0, 'nome_exato' => 1, 'documento_confere' => 2];
        $atual = $this->confiancaDe($destinatarios, $nome, $documento);

        return $anterior !== null && ($ordem[$anterior] ?? 0) > $ordem[$atual] ? $anterior : $atual;
    }

    private function confiancaDe(array $destinatarios, string $nome, ?string $documento): string
    {
        $alvo = $this->chave($nome);
        $exato = collect($destinatarios)->contains(fn ($d) => $this->chave($d) === $alvo);

        if (! $exato) {
            return 'homonimo_possivel';
        }

        $doc = Documento::normalizar((string) $documento);

        if ($doc !== '') {
            // Nome igual em mais de um documento do NOSSO cadastro = homônimo conhecido, e o
            // cadastro é a única prova de identidade que temos aqui.
            $documentos = $this->documentosComNome($nome);

            if (count($documentos) > 1) {
                return 'homonimo_possivel';
            }

            if (in_array($doc, $documentos, true)) {
                return 'documento_confere';
            }
        }

        return 'nome_exato';
    }

    /** @return list<string> documentos distintos que o nosso cadastro tem para este nome */
    private function documentosComNome(string $nome): array
    {
        $chave = $this->chave($nome);

        // ⚠️ `participantes` não tem coluna `nome` (só `razao_social`/`nome_fantasia`); `clientes`
        // tem as duas. Escrever a mesma query para os dois estourava em "column nome does not exist".
        $deParticipantes = Participante::query()
            ->whereRaw('upper(unaccent(coalesce(razao_social, nome_fantasia, \'\'))) = ?', [$chave])
            ->pluck('documento');

        $deClientes = Cliente::query()
            ->whereRaw('upper(unaccent(coalesce(razao_social, nome, \'\'))) = ?', [$chave])
            ->pluck('documento');

        return $deParticipantes->concat($deClientes)
            ->map(fn ($d) => Documento::normalizar((string) $d))
            ->filter()->unique()->values()->all();
    }

    private function chave(string $nome): string
    {
        $limpo = preg_replace('/\s+/', ' ', trim($nome));

        return mb_strtoupper(iconv('UTF-8', 'ASCII//TRANSLIT', $limpo) ?: $limpo);
    }
}
