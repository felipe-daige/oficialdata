<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Contracts\FonteSemComprovanteDaOrigem;
use App\Services\Consultas\Fontes\FonteListaInfoSimples;
use App\Services\Pgfn\DevedoresPgfn;
use App\Support\Documento;
use Illuminate\Support\Facades\Cache;

/**
 * Lista de Devedores da PGFN — dívida ativa da União e FGTS.
 *
 * Contrato público: CPF ou CNPJ, sem parâmetro complementar. A fonte fica registrada mas
 * `pronta=false` até um payload real sanitizado validar shape, 612, custo e comprovantes.
 *
 * **Dois caminhos, trocados por env sem deploy** (`CONSULTAS_PGFN_DEVEDORES_PROVIDER`):
 * - `infosimples` (default): revenda ao vivo, R$ 0,30 de custo.
 * - `pgfn_dados_abertos`: base local dos dados abertos TRIMESTRAIS da PGFN, R$ 0 — retrato de até
 *   ~4 meses, e PF casada por CPF mascarado + nome. Mesmo envelope, mesma tela. Desenho em
 *   docs/plataforma/camada-consultas/fontes-sancao-caminho-proprio.md §8.
 */
class PgfnDevedoresFonte extends FonteListaInfoSimples implements FonteSemComprovanteDaOrigem
{
    public function chave(): string
    {
        return 'pgfn_devedores';
    }

    public function slug(): string
    {
        return 'receita-federal/pgfn/devedores';
    }

    public function provider(): string
    {
        return (string) config('consultas.pgfn_devedores_provider', 'infosimples');
    }

    public function pronta(): bool
    {
        if ($this->baseLocal()) {
            return $this->validadaParaPublico()
                && Cache::remember('pgfn:devedores:disponivel', 300, fn () => app(DevedoresPgfn::class)->disponivel());
        }

        return parent::pronta() && $this->validadaParaPublico();
    }

    /**
     * Nome e UF só vão ao provedor PRÓPRIO — a InfoSimples recebe exatamente o que sempre recebeu.
     * Na base local o nome é o que casa o CPF mascarado, e a UF desempata homônimo.
     */
    public function params(array $alvo): array
    {
        if (! $this->baseLocal()) {
            return parent::params($alvo);
        }

        return [
            'documento' => Documento::normalizar((string) ($alvo['documento'] ?? $alvo['cpf'] ?? $alvo['cnpj'] ?? '')) ?? '',
            'nome' => trim((string) ($alvo['nome'] ?? $alvo['razao_social'] ?? '')),
            'uf' => trim((string) ($alvo['uf'] ?? '')),
        ];
    }

    /** PF sem nome não roda na base local — e não cobra (ver `ParticipacaoSocietariaFonte`). */
    public function aplicavelPara(array $alvo): bool
    {
        if (! $this->baseLocal()) {
            return parent::aplicavelPara($alvo);
        }

        $documento = Documento::normalizar((string) ($alvo['documento'] ?? $alvo['cpf'] ?? $alvo['cnpj'] ?? '')) ?? '';

        return strlen($documento) === 14 || trim((string) ($alvo['nome'] ?? '')) !== '';
    }

    public function motivoIndisponivel(array $alvo): string
    {
        return $this->baseLocal()
            ? 'A consulta de dívida ativa por CPF exige o nome completo do alvo: a PGFN publica o CPF mascarado.'
            : parent::motivoIndisponivel($alvo);
    }

    /**
     * Comprovante NOSSO para a base local, que não tem documento da origem. Na revenda o
     * `site_receipt` da InfoSimples vem no bloco e o job nem chega a usar isto.
     */
    public function colunasComprovante(): array
    {
        return ['descricao' => 'Natureza da dívida', 'total' => 'Total (R$)'];
    }

    private function baseLocal(): bool
    {
        return $this->provider() === 'pgfn_dados_abertos';
    }

    public function aceitaPessoa(): array
    {
        return ['PF', 'PJ'];
    }

    public function custoCreditos(): float
    {
        return (float) config('consultas.fontes.pgfn_devedores', 1.00);
    }

    protected function chavesLista(): array
    {
        return ['naturezas_debitos'];
    }

    protected function camposResumo(): array
    {
        return ['descricao', 'total', 'debitos'];
    }

    protected function mapearSucesso(array $data): array
    {
        // Relação AUSENTE não é relação vazia — ver FonteListaInfoSimples::relacaoAusente().
        if (($ausente = $this->relacaoAusente($data, 'naturezas_debitos', ['total_divida', 'total_tributario', 'total_nao_tributario'])) !== null) {
            return $ausente;
        }

        $naturezas = is_array($data['naturezas_debitos'] ?? null) ? $data['naturezas_debitos'] : [];
        $temDivida = $naturezas !== [] || $this->valorPositivo($data['total_divida'] ?? null);

        return [
            'status' => $temDivida ? 'Positiva' : 'Negativa',
            'nada_consta' => ! $temDivida,
            'total_registros' => count($naturezas),
            'registros' => array_map(
                fn ($item) => array_intersect_key((array) $item, array_flip($this->camposResumo())),
                array_slice($naturezas, 0, $this->maxRegistros()),
            ),
            'total_divida' => $data['total_divida'] ?? null,
            'total_tributario' => $data['total_tributario'] ?? null,
            'total_nao_tributario' => $data['total_nao_tributario'] ?? null,
            'nome' => $data['nome'] ?? null,
            'nome_fantasia' => $data['nome_fantasia'] ?? null,
            'municipio' => $data['municipio'] ?? null,
            'uf' => $data['uf'] ?? null,
            // Só a base local traz: é o retrato trimestral, e a tela tem de dizer de quando é.
            'posicao' => $data['posicao'] ?? null,
            'origem' => $data['origem'] ?? null,
            'casamento' => $data['casamento'] ?? null,
            'nome_origem' => $data['nome_origem'] ?? null,
            'outras_inscricoes' => ($data['outras_inscricoes'] ?? []) ?: null,
            'mensagem' => ($temDivida
                ? 'Constam débitos inscritos na Dívida Ativa.'
                : 'Nada consta na Lista de Devedores da PGFN.')
                .$this->notaOutras(count((array) ($data['outras_inscricoes'] ?? [])))
                .(isset($data['posicao'])
                    ? " Dados abertos da PGFN, posição de {$data['posicao']} — pode não refletir pagamentos ou inscrições posteriores."
                    : ''),
        ];
    }

    private function notaOutras(int $n): string
    {
        if ($n === 0) {
            return '';
        }

        return $n === 1
            ? ' Há 1 inscrição parcelada, garantida ou suspensa, que não entra na Lista de Devedores.'
            : " Há {$n} inscrições parceladas, garantidas ou suspensas, que não entram na Lista de Devedores.";
    }

    private function valorPositivo(mixed $valor): bool
    {
        if (is_int($valor) || is_float($valor)) {
            return $valor > 0;
        }

        $texto = preg_replace('/[^0-9,.-]/', '', (string) $valor);
        if ($texto === '' || $texto === null) {
            return false;
        }

        if (str_contains($texto, ',')) {
            $texto = str_replace('.', '', $texto);
            $texto = str_replace(',', '.', $texto);
        }

        return is_numeric($texto) && (float) $texto > 0;
    }
}
