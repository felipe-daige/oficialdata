<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Contracts\FonteDuasEtapas;
use App\Services\Consultas\Contracts\FonteEtapa2FalhaTransitoria;
use App\Services\Consultas\Contracts\FonteEtapa2Processando;
use App\Services\Consultas\Fontes\CndEstadualFonte;
use App\Services\Consultas\Fontes\Concerns\FalhaTransitoriaEtapa2;
use App\Support\CertidaoBadge;

/**
 * CND estadual do PIAUÍ pela InfoSimples, em DUAS etapas (contrato colado do painel em 19/10/2026):
 *   etapa 1 `sefaz/pi/certidao-debitos` (`cnpj`|`cpf`) só SOLICITA — "a emissão não é em tempo
 *   real", de segundos a várias horas;
 *   etapa 2 `sefaz/pi/visualizar-cert` (`cnpj`|`cpf` + `tipo_certidao` = `cnd`|`cnda`) consulta a
 *   solicitação e devolve a certidão quando pronta (R$ 0,24 + R$ 0,04 adicional por chamada).
 *
 * 🔴 **Existe por causa do lote 1015 (18/10/2026):** a genérica rodava só a etapa 1, o cliente
 * pagava e o card ficava sem veredito para sempre ("Operação realizada com sucesso").
 *
 * Mesma chave `cnd_estadual`, mesmo desenho da `CndEstadualDiretaRsFonte`: não entra no registry
 * nem em `CaminhoDiretoResolver::CAMINHOS_DIRETOS`; o resolver a devolve para alvo do PI. O pedido
 * de 2 etapas é gravado com `tipo = cnd_estadual` e a UF na correlação — é por ela que o
 * `CertidaoPedidoService` acha esta classe na conferência.
 *
 * A revenda em duas etapas continua disponível na web enquanto o gate do caminho próprio
 * pelo portal público do SIAT estiver fechado. Ver `docs/provedores/sefaz-pi/README.md`.
 */
class CndEstadualPiFonte extends CndEstadualFonte implements FonteDuasEtapas, FonteEtapa2FalhaTransitoria, FonteEtapa2Processando
{
    use FalhaTransitoriaEtapa2;

    public const UF = 'PI';

    /** Token de liberação em `advocacia.fontes_publicas_liberadas`; não é chave registrada. */
    public const GATE = 'cnd_estadual_pi_duas_etapas';

    /** CND (débitos). `cnda` é a da dívida ativa, outro documento. */
    private const TIPO_CERTIDAO = 'cnd';

    public function pronta(): bool
    {
        return parent::pronta()
            && in_array(self::GATE, (array) config('advocacia.fontes_publicas_liberadas', []), true);
    }

    public function aplicavelPara(array $alvo): bool
    {
        return strtoupper(trim((string) ($alvo['uf'] ?? ''))) === self::UF && parent::aplicavelPara($alvo);
    }

    /**
     * Etapa 1 aceita: pedido SOLICITADO, sem documento. O comprovante sintetizado da InfoSimples
     * ("Operação realizada com sucesso") fica de fora — não é certidão e confundia o cliente.
     */
    public function normalizar(array $raw, string $status = 'sucesso'): array
    {
        if ($status !== 'sucesso') {
            return parent::normalizar($raw, $status);
        }

        return $this->bloco([
            'status' => CertidaoBadge::STATUS_EM_ANDAMENTO,
            'uf' => self::UF,
            'mensagem' => 'Certidão solicitada à SEFAZ-PI. A emissão não é imediata (pode levar algumas horas); '
                .'você será avisado quando ela estiver disponível.',
        ]);
    }

    /**
     * A etapa 1 não devolve protocolo: a SEFAZ-PI liga a solicitação ao DOCUMENTO. A correlação
     * guarda o que a conferência precisa e o que o `CertidaoPedidoService` usa para achar esta
     * classe (a UF), já que o pedido é gravado sob a chave genérica.
     */
    public function extrairCorrelacao(array $data): array
    {
        return ['uf' => self::UF, 'tipo_certidao' => self::TIPO_CERTIDAO];
    }

    public function slugObter(array $alvo): string
    {
        return 'sefaz/pi/visualizar-cert';
    }

    public function paramsObter(array $alvo, array $correlacao): array
    {
        $documento = preg_replace('/\D/', '', (string) ($alvo['documento'] ?? $alvo['cnpj'] ?? $alvo['cpf'] ?? '')) ?? '';

        return [strlen($documento) === 11 ? 'cpf' : 'cnpj' => $documento]
            + ['tipo_certidao' => (string) ($correlacao['tipo_certidao'] ?? self::TIPO_CERTIDAO)];
    }

    /**
     * `conseguiu_emitir_certidao_negativa: true` → Negativa com código, autenticação e validade.
     * `false` → pronta, INDETERMINADO com a mensagem da origem: não se acusa débito sem documento
     * que o afirme. Sem nenhum campo, ou com mensagem de solicitação em andamento → espera.
     */
    public function mapearObter(array $data): array
    {
        $negativa = $data['conseguiu_emitir_certidao_negativa'] ?? null;
        $mensagem = trim((string) ($data['mensagem'] ?? ''));

        if (! is_bool($negativa) || ($negativa === false && $this->ehProcessamento($mensagem))) {
            return ['pronta' => false, 'bloco' => []];
        }

        if ($negativa === false) {
            return ['pronta' => true, 'bloco' => array_filter([
                'status' => 'INDETERMINADO',
                'uf' => self::UF,
                'mensagem' => 'A SEFAZ-PI não emitiu a certidão negativa'.($mensagem !== '' ? ": {$mensagem}" : '.'),
                'comprovante' => $data['site_receipt'] ?? null,
            ], fn ($v) => $v !== null && $v !== '')];
        }

        return ['pronta' => true, 'bloco' => array_filter([
            'status' => 'Negativa',
            'uf' => self::UF,
            'certidao_codigo' => $data['certidao_codigo'] ?? null,
            'autenticacao' => $data['autenticidade'] ?? null,
            'emissao_data' => $data['emissao_data'] ?? null,
            'data_validade' => $data['validade_data'] ?? null,
            'mensagem' => 'Certidão negativa de débitos da SEFAZ-PI.',
            'comprovante' => $data['site_receipt'] ?? null,
        ], fn ($v) => $v !== null && $v !== '')];
    }

    /** Erro da etapa 2 que diz "ainda processando" — reagenda em vez de falhar o pedido pago. */
    public function etapa2AindaProcessando(array $raw): bool
    {
        return $this->ehProcessamento(implode(' ', array_map('strval', (array) ($raw['errors'] ?? []))));
    }

    public function prazoInicialMinutos(): int
    {
        return 10;
    }

    /** Cada conferência é paga (R$ 0,28): 10 min, 30 min, 1 h, 2 h, depois a cada 6 h. */
    public function intervaloVerificacaoMinutos(int $tentativa): int
    {
        return [1 => 30, 2 => 60, 3 => 120][$tentativa] ?? 360;
    }

    public function maxVerificacoes(): int
    {
        return 8;
    }

    private function ehProcessamento(string $texto): bool
    {
        return preg_match('/process(a|ando|amento)|aguard|em\s+an[áa]lise|solicita[çc][ãa]o\s+(em|pendente)|ainda\s+n[ãa]o/iu', $texto) === 1;
    }
}
