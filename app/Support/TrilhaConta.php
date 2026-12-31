<?php

namespace App\Support;

use App\Models\AccountActivityLog;
use App\Models\Investigacao;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Vocabulário da trilha da conta — o que uma linha de `account_activity_logs` significa em
 * português, em que grupo ela cai e de que cor é o selo.
 *
 * Existe porque a trilha deixou de ser só "eventos de equipe" (convite, papel, remoção) e
 * passou a registrar também navegação, download, consumo e tentativa barrada. Sem um lugar
 * único para o de/para, cada view repetiria o `match` e as três telas divergiriam.
 *
 * ⚠️ O rótulo de uma PÁGINA não é resolvido aqui: quem nomeia destino é o catálogo do Ctrl+K,
 * via `App\Support\Breadcrumb` (mesma regra da topbar — CLAUDE.md proíbe uma segunda tabela
 * "caminho → nome"). O middleware resolve o nome na hora da gravação e guarda em `detalhes`,
 * porque o catálogo é GATEADO pelo usuário logado: resolver na leitura usaria o gate de quem
 * lê a trilha, não o de quem andou por ela.
 */
class TrilhaConta
{
    /** Página aberta (GET full-page ou navegação SPA). */
    public const PAGINA = 'pagina_vista';

    /** Resposta com `Content-Disposition: attachment` — PDF, XLSX, CSV, comprovante. */
    public const DOWNLOAD = 'arquivo_baixado';

    /** Escrita bem-sucedida (POST/PUT/PATCH/DELETE). */
    public const ACAO = 'acao_executada';

    /** 403 do `EnforceAccountAccess` — o membro tentou onde o papel dele não alcança. */
    public const NEGADO = 'acesso_negado';

    /** Débito no caixa da conta, com valor e origem. */
    public const CONSUMO = 'saldo_consumido';

    public const CONSULTA_CRIADA = 'consulta_criada';

    public const CASO_CRIADO = 'caso_criado';

    public const CASO_PESSOA_ENTROU = 'caso_pessoa_entrou';

    public const CASO_PESSOA_SAIU = 'caso_pessoa_saiu';

    public const CASO_ANOTACAO_CRIADA = 'caso_anotacao_criada';

    public const CASO_DOSSIE_PEDIDO = 'caso_dossie_pedido';

    public const CASO_ARQUIVADO = 'caso_arquivado';

    public const CASO_DESARQUIVADO = 'caso_desarquivado';

    public const CASO_RESPONSAVEL = 'caso_responsavel';

    public const CASO_VALOR_DIVIDA = 'caso_valor_divida';

    public const ACOES_DO_CASO = [
        self::CASO_CRIADO => 'Caso Criado',
        self::CASO_PESSOA_ENTROU => 'Entrou no Caso',
        self::CASO_PESSOA_SAIU => 'Saiu do Caso',
        self::CASO_ANOTACAO_CRIADA => 'Anotação Criada',
        self::CASO_DOSSIE_PEDIDO => 'Dossiê Pedido',
        self::CASO_ARQUIVADO => 'Caso Arquivado',
        self::CASO_DESARQUIVADO => 'Caso Desarquivado',
        self::CASO_RESPONSAVEL => 'Responsável Definido',
        self::CASO_VALOR_DIVIDA => 'Valor da Dívida Alterado',
    ];

    public static function registrarCaso(int $conta, int $casoId, string $acao, array $detalhes = []): void
    {
        self::registrarCasoEmLote($conta, $casoId, $acao, [$detalhes]);
    }

    /** @param  list<array<string, mixed>>  $registros */
    public static function registrarCasoEmLote(int $conta, int $casoId, string $acao, array $registros, bool $automatico = false): void
    {
        if ($registros === [] || ! app()->bound(AccountContext::class)) {
            return;
        }
        $contexto = app(AccountContext::class);
        if ((int) $contexto->account()->owner_user_id !== $conta) {
            return;
        }
        try {
            DB::transaction(function () use ($contexto, $casoId, $acao, $registros, $automatico) {
                $evento = [
                    'account_id' => $contexto->account()->id,
                    'actor_user_id' => $automatico ? null : $contexto->actor()->id,
                    'acao' => $acao,
                    'subject_type' => Investigacao::class,
                    'subject_id' => $casoId,
                    'created_at' => now(),
                ];
                $pessoa = in_array($acao, [self::CASO_PESSOA_ENTROU, self::CASO_PESSOA_SAIU], true);
                AccountActivityLog::query()->insert(array_map(function (array $detalhes) use ($evento, $acao, $pessoa, $automatico) {
                    $dados = $pessoa
                        ? array_intersect_key($detalhes, array_flip(['pessoa_id', 'papel']))
                        : $detalhes + ['titulo' => self::ACOES_DO_CASO[$acao]];
                    if ($automatico) {
                        $dados['automatico'] = true;
                    }

                    return $evento + ['detalhes' => json_encode($dados, JSON_THROW_ON_ERROR)];
                }, $registros));
            });
        } catch (Throwable $e) {
            report($e);
        }
    }

    /**
     * Alguém ativou um monitoramento (processo, parte, OAB, certidão). Existe para a trilha admin
     * dizer QUEM — a requisição do membro roda como dono, então a linha guarda só o dono.
     */
    public const MONITORAMENTO_ATIVADO = 'monitoramento_ativado';

    /** Entrada no caixa: recarga, bônus, ajuste manual e ESTORNO de fonte que falhou. */
    public const CREDITO = 'saldo_creditado';

    /** Débito recusado porque a cota do membro acabou (o caixa tinha dinheiro). */
    public const COTA_ESTOUROU = 'cota_esgotada';

    /** Dono/administrador mexeu no teto de gasto de alguém. */
    public const COTA_DEFINIDA = 'cota_definida';

    public const GRUPO_NAVEGACAO = 'navegacao';

    public const GRUPO_ARQUIVOS = 'arquivos';

    public const GRUPO_DADOS = 'dados';

    public const GRUPO_CONSUMO = 'consumo';

    public const GRUPO_EQUIPE = 'equipe';

    /**
     * Filtros da tela, na ordem em que aparecem. `null` no primeiro é "tudo".
     *
     * @return array<string, array{label: string, hex: string}>
     */
    public const GRUPOS = [
        self::GRUPO_NAVEGACAO => ['label' => 'Páginas', 'hex' => '#1e4679'],
        self::GRUPO_ARQUIVOS => ['label' => 'Downloads', 'hex' => '#0f766e'],
        self::GRUPO_CONSUMO => ['label' => 'Consumo', 'hex' => '#b45309'],
        self::GRUPO_DADOS => ['label' => 'Alterações', 'hex' => '#6d28d9'],
        self::GRUPO_EQUIPE => ['label' => 'Equipe', 'hex' => '#374151'],
    ];

    /** @var array<string, array{label: string, grupo: string}> */
    private const ACOES = [
        self::PAGINA => ['label' => 'Abriu', 'grupo' => self::GRUPO_NAVEGACAO],
        self::NEGADO => ['label' => 'Acesso negado', 'grupo' => self::GRUPO_NAVEGACAO],
        self::DOWNLOAD => ['label' => 'Baixou', 'grupo' => self::GRUPO_ARQUIVOS],
        self::ACAO => ['label' => 'Executou', 'grupo' => self::GRUPO_DADOS],
        self::CONSUMO => ['label' => 'Consumiu', 'grupo' => self::GRUPO_CONSUMO],
        self::CONSULTA_CRIADA => ['label' => 'Criou consulta', 'grupo' => self::GRUPO_CONSUMO],
        self::MONITORAMENTO_ATIVADO => ['label' => 'Ativou monitoramento', 'grupo' => self::GRUPO_CONSUMO],
        self::CREDITO => ['label' => 'Entrou no caixa', 'grupo' => self::GRUPO_CONSUMO],
        self::COTA_ESTOUROU => ['label' => 'Cota esgotada', 'grupo' => self::GRUPO_CONSUMO],
        self::COTA_DEFINIDA => ['label' => 'Cota alterada', 'grupo' => self::GRUPO_EQUIPE],
        'convite_criado' => ['label' => 'Convidou', 'grupo' => self::GRUPO_EQUIPE],
        'convite_revogado' => ['label' => 'Revogou convite', 'grupo' => self::GRUPO_EQUIPE],
        'convite_aceito' => ['label' => 'Entrou na conta', 'grupo' => self::GRUPO_EQUIPE],
        'membro_atualizado' => ['label' => 'Alterou acesso', 'grupo' => self::GRUPO_EQUIPE],
        'membro_removido' => ['label' => 'Removeu acesso', 'grupo' => self::GRUPO_EQUIPE],
        'membro_anonimizado_lgpd' => ['label' => 'Saiu por exclusão LGPD', 'grupo' => self::GRUPO_EQUIPE],
        'exclusao_conta_solicitada' => ['label' => 'Pediu exclusão da conta', 'grupo' => self::GRUPO_EQUIPE],
        // Credencial da API pública. Cai em EQUIPE porque é acesso à conta — a mesma família de
        // convite e papel —, e não em "alterações": quem audita quer ver emissão de token ao lado
        // de quem entrou e quem saiu.
        'api_token_emitido' => ['label' => 'Emitiu token de API', 'grupo' => self::GRUPO_EQUIPE],
        'api_token_revogado' => ['label' => 'Revogou token de API', 'grupo' => self::GRUPO_EQUIPE],
        // Ver de novo (docs/plataforma/api/tela-tokens.md): quem viu e quando, nunca o que viu.
        'api_token_visualizado' => ['label' => 'Viu token de API', 'grupo' => self::GRUPO_EQUIPE],
        'api_webhook_segredo_visualizado' => ['label' => 'Viu segredo do webhook', 'grupo' => self::GRUPO_EQUIPE],
    ];

    /**
     * Origem do débito em português. As chaves são os `type` de `credit_transactions`
     * (fonte: `SaldoService`), e o fallback humaniza qualquer `type` novo sem quebrar a tela.
     */
    private const CONSUMO_LABELS = [
        'consulta_lote' => 'Consulta de CNPJ/CPF',
        'consulta_retry' => 'Reconsulta de fonte',
        'relatorio' => 'Relatório de pessoa ou empresa',
        'clearance_lote' => 'Clearance de documentos',
        'monitoramento_assinatura' => 'Monitoramento de CNPJ',
        'monitoramento_processo' => 'Monitoramento processual',
        'vigilancia_parte' => 'Vigilância da parte',
        'busca_processual_abatida' => 'Busca processual',
        'sped_importacao' => 'Importação SPED',
    ];

    public static function grupo(string $acao): string
    {
        return self::ACOES[$acao]['grupo'] ?? self::GRUPO_DADOS;
    }

    /**
     * Ações de um grupo, para o filtro casar o índice `(account_id, acao, created_at)` em vez
     * de trazer tudo e classificar em PHP.
     *
     * @return list<string>
     */
    public static function acoesDoGrupo(string $grupo): array
    {
        return array_keys(array_filter(self::ACOES, fn (array $meta) => $meta['grupo'] === $grupo));
    }

    /**
     * Ações que NÃO são do grupo. Serve ao único grupo catch-all: `dados` recebe também toda
     * ação futura ainda não mapeada, então filtrá-lo por lista positiva esconderia justamente
     * o evento novo — que é o que alguém foi procurar na trilha.
     *
     * @return list<string>
     */
    public static function acoesForaDoGrupo(string $grupo): array
    {
        return array_keys(array_filter(self::ACOES, fn (array $meta) => $meta['grupo'] !== $grupo));
    }

    public static function ehCatchAll(string $grupo): bool
    {
        return $grupo === self::GRUPO_DADOS;
    }

    public static function hex(string $acao): string
    {
        return self::GRUPOS[self::grupo($acao)]['hex'] ?? '#6b7280';
    }

    /** Verbo curto do selo ("Abriu", "Baixou", "Consumiu"). */
    public static function verbo(string $acao): string
    {
        return self::ACOES[$acao]['label'] ?? self::ACOES_DO_CASO[$acao] ?? ucfirst(str_replace('_', ' ', $acao));
    }

    /** Rótulo de um `type` do ledger, para a linha de consumo. */
    public static function origemDoConsumo(?string $type): string
    {
        if ($type === null || $type === '') {
            return 'Consumo da conta';
        }

        return self::CONSUMO_LABELS[$type] ?? ucfirst(str_replace('_', ' ', $type));
    }

    /**
     * O objeto da linha: a página, o arquivo, a rota, o que foi consumido. Sempre uma frase
     * curta — o verbo já é o selo ao lado, então aqui NÃO se repete "Abriu a página".
     */
    public static function objeto(AccountActivityLog $log): string
    {
        $d = is_array($log->detalhes) ? $log->detalhes : [];

        return match ($log->acao) {
            self::PAGINA, self::NEGADO => (string) ($d['titulo'] ?? $d['caminho'] ?? 'Página'),
            self::DOWNLOAD => (string) ($d['arquivo'] ?? $d['titulo'] ?? 'Arquivo'),
            self::CONSUMO, self::CREDITO => (string) ($d['descricao'] ?? self::origemDoConsumo($d['tipo'] ?? null)),
            self::COTA_ESTOUROU => 'Bloqueado: '.self::origemDoConsumo($d['tipo'] ?? null),
            self::COTA_DEFINIDA => self::frasesDaCota($d),
            self::ACAO => (string) ($d['titulo'] ?? $d['rota'] ?? $d['caminho'] ?? 'Ação'),
            'convite_criado', 'convite_revogado' => (string) ($d['email'] ?? '-'),
            'membro_atualizado' => 'Papel: '.($d['papel'] ?? '-'),
            default => (string) ($d['email'] ?? $d['titulo'] ?? '-'),
        };
    }

    /** Valor em R$ da linha, quando ela mexe em dinheiro. */
    public static function valor(AccountActivityLog $log): ?float
    {
        $d = is_array($log->detalhes) ? $log->detalhes : [];

        return isset($d['valor']) ? (float) $d['valor'] : null;
    }

    /** Caminho clicável da linha — só quando a trilha aponta para uma tela que existe. */
    public static function href(AccountActivityLog $log): ?string
    {
        $d = is_array($log->detalhes) ? $log->detalhes : [];
        $caminho = $d['caminho'] ?? null;

        if (! is_string($caminho) || ! str_starts_with($caminho, '/app/')) {
            return null;
        }

        // Só PÁGINA vira link. Os outros três não são destino navegável:
        // - download devolve binário (o SPA injetaria o arquivo no #app — ver
        //   feedback-spa-datalink-download);
        // - 403 é a porta que não abriu;
        // - AÇÃO é o caminho de um POST/PATCH/DELETE, e abri-lo em GET responde 405. Linha de
        //   trilha que leva a um erro é pior do que linha sem link.
        return $log->acao === self::PAGINA ? $caminho : null;
    }

    /** @param array<string, mixed> $d */
    private static function frasesDaCota(array $d): string
    {
        $novo = $d['cota'] ?? null;
        $alvo = $d['membro'] ?? 'membro';

        if ($novo === null) {
            return $alvo.' · sem teto de gasto';
        }

        return $alvo.' · teto R$ '.number_format((float) $novo, 2, ',', '.');
    }
}
