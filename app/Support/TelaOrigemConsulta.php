<?php

namespace App\Support;

use App\Models\ConsultaLote;
use Illuminate\Http\Request;

/**
 * De ONDE saiu o pedido de consulta: a tela (Consultas, Investigação, Processos...), a API ou o
 * ciclo automático do monitoramento. Mora em `consulta_lotes.origem`.
 *
 * Existe porque o mesmo `POST /app/consulta/nova/fontes/executar` é chamado pelo painel à la carte,
 * pelo canvas da investigação, pela busca paga de processos e pelos modais de ficha — e a trilha
 * (do usuário e do admin) só dizia "Manual". O suporte não conseguia responder "de onde veio este
 * pedido de R$ 40?" sem abrir o log.
 *
 * 🔴 A tela vem do `Referer` (o app manda `strict-origin-when-cross-origin`, então a mesma origem
 * recebe o caminho completo — inclusive depois de `pushState` do SPA). É dado INFORMATIVO: nada de
 * preço, gate ou cobrança lê daqui. O único valor com efeito é `api`, e esse nunca vem do Referer
 * — é o `modo` do executor.
 *
 * Código curto (a coluna é `varchar(20)`), rótulo resolvido na LEITURA: renomear a tela no menu não
 * reescreve histórico.
 */
final class TelaOrigemConsulta
{
    public const API = ConsultaLote::ORIGEM_API;

    public const MONITORAMENTO_AUTO = 'monitoramento_auto';

    /** Lote disparado pela renovação automática de certidão (modo `vencimento`). Gate das supressões de aviso. */
    public const RENOVACAO_CERTIDAO = 'renovacao_certidao';

    public const CLEARANCE = 'clearance';

    public const SUPORTE = 'suporte';

    public const OUTRA = 'outra';

    /** Rota da tela chamada por programa (sem Referer e com user-agent de cliente HTTP). */
    public const SCRIPT = 'script';

    /**
     * Clientes HTTP que se declaram no user-agent. Lista fechada de propósito: navegador que esconde
     * o Referer continua sem origem, em vez de virar "script" por dedução.
     */
    private const CLIENTE_HTTP = '/^(node|undici|axios|node-fetch|got|curl|wget|python|aiohttp|httpx|go-http-client|okhttp|java|postmanruntime|insomnia|guzzlehttp)\b/i';

    /** Primeiro segmento depois de `/app/` → código. Só telas que criam lote. */
    private const POR_SEGMENTO = [
        'consulta' => 'consultas',
        'consultas' => 'consultas',
        'investigacao' => 'investigacao',
        'processos' => 'processos',
        'bens' => 'patrimonio',
        'monitoramento' => 'monitoramento_cnpj',
        'vigilancia' => 'vigilancia',
        'clearance' => self::CLEARANCE,
        'cliente' => 'cadastros',
        'clientes' => 'cadastros',
        'participante' => 'cadastros',
        'participantes' => 'cadastros',
        'novo-cliente' => 'cadastros',
        'novo-participante' => 'cadastros',
        'minha-empresa' => 'cadastros',
        'dashboard' => 'dashboard',
        // Pedido confirmado no cartão do chat (`CestaConsulta`): mesma execução da tela, outra porta.
        'assistente' => 'assistente',
    ];

    private const ROTULOS = [
        self::API => 'API',
        'consultas' => 'Consultas',
        // Legado: a busca nacional da tela gravou `consulta` (singular, fora de `POR_SEGMENTO`) até
        // 23/11/2026, e o histórico exibia o código cru. Os disparos passaram a gravar `consultas`.
        'consulta' => 'Consultas',
        'investigacao' => 'Investigação',
        'processos' => 'Processos',
        'patrimonio' => 'Patrimônio',
        'monitoramento_cnpj' => 'Monitoramento de CNPJ',
        'vigilancia' => 'Vigilância de partes',
        self::CLEARANCE => 'Clearance',
        self::SUPORTE => 'Suporte',
        'cadastros' => 'Cadastros',
        'dashboard' => 'Dashboard',
        'assistente' => 'Clara · IA',
        self::MONITORAMENTO_AUTO => 'Monitoramento automático',
        self::RENOVACAO_CERTIDAO => 'Renovação de certidão',
        self::OUTRA => 'Outra tela',
        self::SCRIPT => 'Fora da tela (script)',
    ];

    /** Código da tela que fez a requisição, ou null quando não há Referer da própria origem. */
    public static function daRequisicao(Request $request): ?string
    {
        $referer = (string) $request->headers->get('referer', '');
        if ($referer === '') {
            return preg_match(self::CLIENTE_HTTP, trim((string) $request->userAgent())) === 1 ? self::SCRIPT : null;
        }

        $host = parse_url($referer, PHP_URL_HOST);
        if (is_string($host) && strcasecmp($host, $request->getHost()) !== 0) {
            return null;
        }

        return self::deCaminho((string) parse_url($referer, PHP_URL_PATH));
    }

    public static function deCaminho(string $caminho): ?string
    {
        $segmentos = array_values(array_filter(explode('/', $caminho), fn ($s) => $s !== ''));
        if (($segmentos[0] ?? null) !== 'app') {
            return null;
        }

        return self::POR_SEGMENTO[$segmentos[1] ?? ''] ?? self::OUTRA;
    }

    /**
     * Rótulo para a trilha. Lote anterior à gravação da tela (origem nula) ainda é reconhecível
     * pelo que o próprio lote carrega; o resto devolve null e quem exibe decide o texto.
     *
     * @param  array{monitoramento?: bool, modo?: ?string, tier?: ?string}  $sinais
     */
    public static function rotulo(?string $origem, array $sinais = []): ?string
    {
        if ($origem !== null && $origem !== '') {
            return self::ROTULOS[$origem] ?? $origem;
        }

        return match (true) {
            (bool) ($sinais['monitoramento'] ?? false) => self::ROTULOS[self::MONITORAMENTO_AUTO],
            ($sinais['modo'] ?? null) === 'expansao_paginas' => 'Páginas extras',
            ($sinais['modo'] ?? null) === 'emissao_ficha_jucesp' => 'Ficha JUCESP',
            ($sinais['tier'] ?? null) !== null => self::ROTULOS[self::CLEARANCE],
            default => null,
        };
    }
}
