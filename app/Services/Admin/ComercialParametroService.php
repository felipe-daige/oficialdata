<?php

namespace App\Services\Admin;

use App\Services\PricingCatalogService;
use Illuminate\Support\Facades\DB;

/**
 * Camada de override dos parâmetros comerciais globais (CFO §6.1).
 *
 * A tabela `comercial_parametros` começa VAZIA → `valor()` cai no default hardcoded do registro
 * abaixo. Um admin que grava um override passa a vencer. **Garante zero mudança de preço em prod
 * até alguém editar.** Todos os valores são em reais (R$) — a unidade legada de "créditos" foi
 * removida do produto em 2026-07-14.
 */
class ComercialParametroService
{
    public const PREFIXO_FONTE_RESTRITA = 'fonte_restrita:';

    /**
     * Grupo dos parâmetros que compõem o preço de documento de cartório. A tela os separa do resto
     * porque não são valores soltos: os três entram na MESMA fórmula, e mexer num sem ver os outros
     * é como editar um preço com os olhos fechados.
     */
    public const GRUPO_CARTORIO = 'cartorio';

    /**
     * Parâmetros cujo CONTROLE mora em outra tela.
     *
     * Eles se registram aqui para ganhar cast, validação e — principalmente — para não caírem em
     * `orfaos()`, onde o admin poderia apagá-los achando que são lixo de uma feature morta. Mas não
     * aparecem em `/app/admin/comercial`: dois controles para o mesmo valor divergem, como já
     * aconteceu com a troca de visão e com o sino de alertas.
     */
    public const GRUPO_EXTERNO = 'externo';

    /**
     * Registro canônico do que é editável. `default` = valor atual (fallback). `tipo` = cast.
     *
     * `opcoes` (opcional) fecha o campo num select: quando só um punhado de valores faz sentido,
     * input livre é convite a digitar 0,37 e produzir preço que ninguém sabe explicar.
     * `grupo` (opcional) agrupa na tela.
     *
     * @var array<string, array{rotulo: string, tipo: string, default: int|float, dica?: string, opcoes?: array<string,string>, grupo?: string, unidade?: string}>
     */
    public const DEFAULTS = [
        // Verificação de celular obrigatória para TODOS (docs/plataforma/verificacao-celular.md).
        // Nasce desligada: só liga depois do piloto na conta do Felipe.
        'celular_obrigatorio' => [
            'rotulo' => 'Confirmação de Celular Obrigatória',
            'tipo' => 'int',
            'default' => 0,
            'opcoes' => ['0' => 'Desligada', '1' => 'Ligada para Todos'],
            'dica' => 'Ligada, todo usuário confirma o celular por código no WhatsApp antes de usar o sistema.',
        ],
        // Teto de gasto MENSAL, em R$, com a API de mapas do Google (prévia de endereço do canvas
        // de investigação). Editado em /app/admin/mapas, ao lado da curva de consumo que ele freia
        // — número de teto sem o gasto à vista é palpite. `0` = sem freio.
        'mapas_teto_mensal_reais' => [
            'rotulo' => 'Teto Mensal do Google Maps (R$)',
            'tipo' => 'float',
            'default' => 0.0,
            'grupo' => self::GRUPO_EXTERNO,
            'dica' => 'Atingido o teto, a prévia de endereço para de emitir imagem. 0 = sem limite.',
        ],

        'minimum_deposit' => [
            'rotulo' => 'Depósito Mínimo (R$)',
            'tipo' => 'float',
            'default' => PricingCatalogService::MINIMUM_DEPOSIT, // 100.00
            'dica' => 'Valor mínimo de recarga avulsa.',
        ],
        // Os preços por produto per-plano (preco_validacao/licitacao/compliance) foram REMOVIDOS na
        // migração escada→à la carte (2026-07-22): não há mais escada de planos, só consultas por
        // FONTE (fonte_precos, admin em /app/admin/fontes) e kits (consulta_kits). O preço de
        // exibição de plano legado cai no custo do PlanoCatalog.

        // ---- Fontes de repasse (emolumento de cartório) ----
        // Estas NÃO cabem em `fonte_precos`, que é preço FIXO por fonte. Aqui o custo é emolumento
        // fixado por lei estadual e varia por MUNICÍPIO — o preço final é calculado por cartório,
        // na hora.
        //
        // 🔴 A margem NÃO mora mais aqui desde 2026-08-21. Era fixa em reais (R$ 20, decisão do
        // sócio 2026-08-11) e virou percentual POR TIER de assinatura (`margem_onr_pct` na
        // capability do `SubscriptionPlan`, editável em `/app/admin/planos`) — ver
        // `App\Support\Consultas\MargemOnrResolver`. O que sobra aqui é só o que é global
        // qualquer que seja o comprador: o custo de API.
        // Custo de intermediação: as chamadas ao provedor que a emissão consome, e que NÃO são
        // emolumento. Medido em 2026-08-11 na visualização: R$ 0,28 (`matric/pedido`) + R$ 0,20
        // (`matric/download`). Sem repassar isto, a margem líquida ficava em R$ 19,52 quando o
        // admin configurou 20 — diferença pequena por venda e invisível no agregado.
        'custo_api_repasse_cartorio' => [
            'rotulo' => 'Custo de API por Documento',
            'tipo' => 'float',
            'grupo' => self::GRUPO_CARTORIO,
            'default' => 0.48,
            'dica' => 'Chamadas ao provedor por emissão (pedido 0,28 + download 0,20, medidos em '
                .'2026-08-11). Entram no preço para que a margem acima seja líquida. '
                .'Zere para absorvê-las na margem.',
        ],
    ];

    /**
     * Emolumentos de referência para a prévia do painel. Cotados ao vivo em 2026-08-11 na página
     * pública de taxas do RI Digital.
     *
     * Valores FIXOS de propósito: a prévia precisa ser instantânea e igual toda vez. Cotar ao vivo
     * custaria 15 requisições à origem a cada abertura da tela, e um cartório fora do ar deixaria o
     * painel sem prévia — muito preço para uma linha ilustrativa. O preço REAL cobrado do cliente
     * sempre sai da cotação do cartório dele (`PrecoDocumentoCartorio`), nunca daqui.
     *
     * A faixa é escolhida para mostrar o extremo: o Rio custa 5,3× Belo Horizonte.
     */
    public const EMOLUMENTOS_REFERENCIA = [
        'Belo Horizonte/MG' => 9.79,
        'São Paulo/SP' => 22.95,
        'Rio de Janeiro/RJ' => 52.18,
    ];

    /**
     * @var array<string, string>|null cache por request dos overrides persistidos
     *
     * Só vale porque o serviço é `scoped` no container (`AppServiceProvider`): antes, cada `app()`
     * devolvia instância nova e o cache nunca era reusado — abrir o canvas de uma investigação
     * grande custava 104 leituras desta tabela (medido em 2026-08-29).
     */
    private ?array $cache = null;

    /**
     * Valor efetivo do parâmetro: override do banco se existir, senão o default do registro.
     */
    public function valor(string $chave, mixed $default = null): mixed
    {
        $registro = self::DEFAULTS[$chave] ?? null;
        $fallback = $default ?? $registro['default'] ?? null;
        $tipo = $registro['tipo'] ?? 'string';

        $override = $this->overrides()[$chave] ?? null;

        if ($override === null) {
            return $fallback;
        }

        return $this->cast($override, $tipo);
    }

    /**
     * Grava (upsert) um override. Recusa chave fora do registro.
     */
    public function definir(string $chave, mixed $valor, ?int $userId): void
    {
        if (! array_key_exists($chave, self::DEFAULTS)) {
            throw new \InvalidArgumentException("Parâmetro comercial desconhecido: {$chave}");
        }

        $tipo = self::DEFAULTS[$chave]['tipo'];
        $normalizado = (string) $this->cast($valor, $tipo);

        DB::table('comercial_parametros')->updateOrInsert(
            ['chave' => $chave],
            ['valor' => $normalizado, 'updated_by' => $userId, 'updated_at' => now(), 'created_at' => now()],
        );

        // A instância é reusada pelo request inteiro (binding `scoped`): sem largar o cache aqui, o
        // painel que acabou de gravar recarregaria mostrando o valor antigo.
        $this->cache = null;
    }

    public function definicoesFontesRestritas(): array
    {
        $definicoes = [];
        foreach ($this->overrides() as $chave => $valor) {
            if (str_starts_with($chave, self::PREFIXO_FONTE_RESTRITA)) {
                $definicoes[substr($chave, strlen(self::PREFIXO_FONTE_RESTRITA))] = (string) $valor === '1';
            }
        }

        return $definicoes;
    }

    /** Retorna o estado anterior para a auditoria, ou null se a decisão não mudou. */
    public function definirFonteRestrita(string $chave, bool $restrita, int $admin): ?bool
    {
        return DB::transaction(fn () => $this->gravarFonteRestrita($chave, $restrita, $admin));
    }

    private function gravarFonteRestrita(string $chave, bool $restrita, int $admin): ?bool
    {
        $parametro = self::PREFIXO_FONTE_RESTRITA.$chave;
        DB::select('select pg_advisory_xact_lock(hashtextextended(?, 0))', [$parametro]);
        $valor = DB::table('comercial_parametros')->where('chave', $parametro)->value('valor');
        $antes = $valor === null ? \App\Support\FonteSensivel::restritaNoConfig($chave) : (string) $valor === '1';
        if ($antes === $restrita) {
            return null;
        }

        DB::table('comercial_parametros')->upsert([[
            'chave' => $parametro,
            'valor' => $restrita ? '1' : '0',
            'updated_by' => $admin,
            'created_at' => now(),
            'updated_at' => now(),
        ]], ['chave'], ['valor', 'updated_by', 'updated_at']);

        $this->cache = null;

        return $antes;
    }

    public function resetar(string $chave): void
    {
        DB::table('comercial_parametros')->where('chave', $chave)->delete();
        $this->cache = null;
    }

    /**
     * Tabela para o painel: por parâmetro, default, override (ou null) e valor efetivo.
     *
     * @return array<string, array{rotulo: string, tipo: string, dica: ?string, default: mixed, override: mixed, efetivo: mixed}>
     */
    public function efetivos(): array
    {
        $overrides = $this->overrides();
        $saida = [];

        foreach (self::DEFAULTS as $chave => $registro) {
            $temOverride = array_key_exists($chave, $overrides);

            $saida[$chave] = [
                'rotulo' => $registro['rotulo'],
                'tipo' => $registro['tipo'],
                'dica' => $registro['dica'] ?? null,
                'opcoes' => $registro['opcoes'] ?? null,
                'grupo' => $registro['grupo'] ?? null,
                'default' => $registro['default'],
                'override' => $temOverride ? $this->cast($overrides[$chave], $registro['tipo']) : null,
                'efetivo' => $this->valor($chave),
            ];
        }

        return $saida;
    }

    /**
     * Prévia do preço de documento de cartório com os valores em uso, UMA linha por (praça × tier de
     * assinatura) — a margem não é mais um número só desde que virou `margem_onr_pct` por plano.
     *
     * Existe porque custo de API só faz sentido visto JUNTO do efeito da margem: mexer num sem ver
     * o outro é editar preço no escuro. A tabela mostra a mesma fórmula que
     * `PrecoDocumentoCartorio` aplica, sobre emolumentos reais de referência.
     *
     * @return list<array{praca:string,plano:string,margem_pct:float,emolumento:float,total:float,margem_real:float}>
     */
    public function previaPrecoCartorio(): array
    {
        $preco = app(\App\Services\Consultas\Cartorio\PrecoDocumentoCartorio::class);
        $custoApi = (float) $this->valor('custo_api_repasse_cartorio');

        // `allActive()` cai no seeder em memória se a tabela ainda não foi populada — a prévia não
        // pode depender de seed rodado, senão o painel mostra 0 linhas num banco fresco.
        $planos = \App\Models\SubscriptionPlan::allActive();

        $linhas = [];

        foreach (self::EMOLUMENTOS_REFERENCIA as $praca => $emolumento) {
            foreach ($planos as $plano) {
                $detalhe = \App\Support\Consultas\PrecoOnr::detalhar('registradores_matricula', $emolumento, $custoApi, condicao: \App\Support\Consultas\PrecoOnr::paraPlano('registradores_matricula', $plano->codigo));
                $total = $detalhe['total'];

                $linhas[] = [
                    'praca' => $praca,
                    'plano' => $plano->nome,
                    'taxa_servico' => $detalhe['taxa_servico'],
                    'emolumento' => $emolumento,
                    'total' => $total,
                    // O que sobra DEPOIS do repasse e do custo de API — o número que importa.
                    'margem_real' => round($detalhe['taxa_servico'] + $detalhe['operacional'], 2),
                ];
            }
        }

        return $linhas;
    }

    /**
     * Overrides gravados cuja chave não existe mais no registro (`DEFAULTS`).
     *
     * Ficam invisíveis: `efetivos()` itera o registro, então uma chave removida do código continua
     * no banco sem aparecer em tela nem afetar nada — e ninguém sabe que está lá. A migração
     * escada→à la carte e a re-base para reais deixaram exatamente isso para trás.
     *
     * @return array<string, string>
     */
    public function orfaos(): array
    {
        return array_filter(array_diff_key($this->overrides(), self::DEFAULTS),
            fn (string $chave) => ! str_starts_with($chave, self::PREFIXO_FONTE_RESTRITA), ARRAY_FILTER_USE_KEY);
    }

    /** Remove um override órfão. Recusa chave que ainda existe (essa se reseta pelo caminho normal). */
    public function removerOrfao(string $chave): void
    {
        if (array_key_exists($chave, self::DEFAULTS) || str_starts_with($chave, self::PREFIXO_FONTE_RESTRITA)) {
            throw new \InvalidArgumentException("Parâmetro ativo não é órfão: {$chave}");
        }

        DB::table('comercial_parametros')->where('chave', $chave)->delete();
        $this->cache = null;
    }

    /** @return array<string, string> */
    private function overrides(): array
    {
        if ($this->cache === null) {
            $this->cache = DB::table('comercial_parametros')->pluck('valor', 'chave')->all();
        }

        return $this->cache;
    }

    private function cast(mixed $valor, string $tipo): mixed
    {
        return match ($tipo) {
            'int' => (int) $valor,
            'float' => round((float) $valor, 4),
            default => (string) $valor,
        };
    }
}
