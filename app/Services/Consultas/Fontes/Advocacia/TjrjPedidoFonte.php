<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Contracts\FonteDuasEtapas;
use App\Services\Consultas\Contracts\FonteEtapa2FalhaTransitoria;
use App\Services\Consultas\Fontes\Concerns\FalhaTransitoriaEtapa2;
use App\Services\Consultas\Fontes\FonteCertidaoInfoSimples;
use App\Support\CertidaoBadge;

/**
 * Certidão Cível do TJRJ — 2 ETAPAS (docs/verticais/advocacia/certidoes.md, contrato em
 * docs/provedores/infosimples/README.md):
 *   Etapa 1 `tribunal/tjrj/pedido-cert`: cadastra o pedido → devolve numero_requerimento[] (ARRAY).
 *   Etapa 2 `tribunal/tjrj/obter-certidao`: emite (até 8 dias úteis) → PDF + veredito.
 * O motor detecta `FonteDuasEtapas`, cria um `CertidaoPedido` (protocolo) e o sweep polla a etapa 2.
 *
 * RJ-only. `comarca`/`finalidade` exigem GRAFIA EXATA do site — vêm de config e são validadas por
 * smoke pago. Gated (validadaParaPublico) até o smoke confirmar params/grafia.
 */
class TjrjPedidoFonte extends FonteCertidaoInfoSimples implements FonteDuasEtapas, FonteEtapa2FalhaTransitoria
{
    use FalhaTransitoriaEtapa2;

    public function chave(): string
    {
        return 'certidao_tjrj';
    }

    public function slug(): string
    {
        return 'tribunal/tjrj/pedido-cert';
    }

    public function slugObter(array $alvo): string
    {
        return 'tribunal/tjrj/obter-certidao';
    }

    public function pronta(): bool
    {
        return parent::pronta() && $this->validadaParaPublico();
    }

    public function aceitaPessoa(): array
    {
        return ['PJ'];
    }

    public function custoCreditos(): float
    {
        return (float) config('consultas.fontes.certidao_tjrj', 1.00);
    }

    public function aplicavelPara(array $alvo): bool
    {
        return strtoupper(trim((string) ($alvo['uf'] ?? ''))) === 'RJ'
            && trim((string) ($alvo['razao_social'] ?? '')) !== ''
            && $this->comarca($alvo) !== ''
            && filled(config('advocacia.email_solicitante'));
    }

    public function motivoIndisponivel(array $alvo): string
    {
        if (strtoupper(trim((string) ($alvo['uf'] ?? ''))) !== 'RJ') {
            return 'Certidão do TJRJ só se aplica a empresas do Rio de Janeiro.';
        }
        if (trim((string) ($alvo['razao_social'] ?? '')) === '') {
            return 'TJRJ exige o nome/razão social do consultado — indisponível no cadastro deste CNPJ.';
        }

        return 'TJRJ exige a comarca da sede — não foi possível resolver a comarca deste município.';
    }

    public function params(array $alvo): array
    {
        // Etapa 1: nome + email (caixa de sistema) + tipo_certidao + comarca + finalidade + cnpj.
        $comarca = $this->comarca($alvo);

        return parent::params($alvo) + [
            'nome' => trim((string) ($alvo['razao_social'] ?? '')),
            'email' => (string) config('advocacia.email_solicitante'),
            'tipo_certidao' => (string) config('advocacia.tjrj.tipo_certidao', 'civel'),
            'comarca' => $comarca,
            'finalidade' => $this->finalidade($comarca),
        ];
    }

    /**
     * Finalidade da certidão. ⚠️ A lista de finalidades válidas é ESPECÍFICA por comarca+tipo — o
     * TJRJ recusa com 608 (billable) e devolve a lista da combinação. Ex. (smoke 2026-07-25):
     * Capital cível tem "Cadastro" mas NÃO "Outros (Acao Civel)"; Petrópolis é o inverso. Não há
     * string única pras duas — por isso o mapa por-comarca, com o global como último recurso.
     */
    private function finalidade(string $comarca): string
    {
        $mapa = (array) config('advocacia.tjrj.finalidade_por_comarca', []);

        return (string) ($mapa[$comarca] ?? config('advocacia.tjrj.finalidade', 'Cadastro'));
    }

    protected function mapearSucesso(array $data): array
    {
        return [
            'status' => CertidaoBadge::STATUS_EM_ANDAMENTO,
            'certidao_codigo' => null,
            'mensagem' => 'Certidão solicitada ao TJRJ. A emissão pode levar até 8 dias úteis; '
                .'você será avisado quando a certidão estiver disponível.',
        ];
    }

    public function extrairCorrelacao(array $data): array
    {
        // `numero_requerimento` vem como ARRAY (doc) — a etapa 2 aceita um valor; pega o 1º.
        $req = $data['numero_requerimento'] ?? null;
        $numero = is_array($req) ? trim((string) ($req[0] ?? '')) : trim((string) $req);

        return $numero === '' ? [] : ['numero_requerimento' => $numero];
    }

    /**
     * O obter do TJRJ devolve erro_participante com "Pré Análise" enquanto o requerimento ainda não
     * foi emitido (aceito, em processamento). É transitório — reconferir depois emite —, então NÃO
     * pode virar falha terminal. Detecta a assinatura; o CertidaoPedidoService reagenda em vez de
     * falhar (smoke real 2026-07-25, pedido 2026.6660712.642-1).
     */
    public function etapa2AindaProcessando(array $raw): bool
    {
        $erros = implode(' ', array_map('strval', (array) ($raw['errors'] ?? [])));

        return (bool) preg_match('/pr[éeè]\s*-?\s*an[áa]lise/iu', $erros);
    }

    public function paramsObter(array $alvo, array $correlacao): array
    {
        return [
            'cnpj' => preg_replace('/[^0-9]/', '', (string) ($alvo['cnpj'] ?? '')),
            'numero_requerimento' => (string) ($correlacao['numero_requerimento'] ?? ''),
        ];
    }

    public function mapearObter(array $data): array
    {
        // Enquanto não emitiu, não há numero_certidao/site_receipt.
        $emitiu = filled($data['numero_certidao'] ?? null)
            || array_key_exists('conseguiu_emitir_certidao_negativa', $data);
        if (! $emitiu) {
            return ['pronta' => false, 'bloco' => []];
        }

        $negativa = (bool) ($data['conseguiu_emitir_certidao_negativa'] ?? true);

        return [
            'pronta' => true,
            'bloco' => [
                'status' => $negativa ? 'Negativa' : 'Positiva',
                'nada_consta' => $negativa,
                'certidao_codigo' => $data['numero_certidao'] ?? null,
                'emissao_data' => $data['data_emissao'] ?? null,
                'data_validade' => $data['data_validade'] ?? null,
                'comprovante' => $data['site_receipt'] ?? null,
                'mensagem' => $data['situacao'] ?? null,
            ],
        ];
    }

    public function prazoInicialMinutos(): int
    {
        return (int) config('advocacia.tjrj.prazo_inicial_min', 360);
    }

    public function intervaloVerificacaoMinutos(int $tentativa): int
    {
        $escala = (array) config('advocacia.tjrj.intervalos_min', [360, 720, 1440, 2880]);
        $idx = max(0, min($tentativa - 1, count($escala) - 1));

        return (int) ($escala[$idx] ?? 2880);
    }

    public function maxVerificacoes(): int
    {
        return (int) config('advocacia.tjrj.max_verificacoes', 6);
    }

    /** Comarca na GRAFIA EXATA do site (Title case + override; "Capital" p/ a capital). RJ-only. */
    private function comarca(array $alvo): string
    {
        $municipio = trim((string) ($alvo['municipio'] ?? ''));
        if ($municipio === '') {
            return '';
        }

        $mapa = (array) config('advocacia.tjrj.comarca_por_municipio', []);
        foreach ($mapa as $mun => $comarca) {
            if (mb_strtoupper($mun) === mb_strtoupper($municipio)) {
                return (string) $comarca;
            }
        }

        return mb_convert_case($municipio, MB_CASE_TITLE, 'UTF-8');
    }
}
