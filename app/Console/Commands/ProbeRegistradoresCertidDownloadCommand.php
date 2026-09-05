<?php

namespace App\Console\Commands;

use App\Services\Consultas\Providers\InfoSimplesProvider;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * Etapa 2 da certidão: `registradores/certid/download` e `registradores/certid/recibo`.
 * Contrato em `docs/provedores/infosimples/registradores-certid.md` (autoridade).
 *
 * **Não gasta emolumento.** Ele já saiu no `certid/pedido`; baixar é só a chamada da InfoSimples
 * (~R$ 0,28). Por isso é seguro repetir — ao contrário do `pedido`, que protocola ato registral.
 *
 * Existe para responder três coisas que nenhum smoke viu ainda:
 *
 * 1. **A forma do PENDENTE.** A certidão sai em 4 h úteis; ninguém sabe o que o `download`
 *    devolve enquanto ela não fica pronta. O produto precisa disso para decidir quando repetir —
 *    hoje o `prazoInicialMinutos` da certidão seria chute.
 * 2. **A forma do PRONTO:** onde vem o PDF, se é URL ou base64, e o que prova fé pública e validade.
 * 3. **`--sem-pedido`:** o painel marca `numero_pedido` como condicional (`**`) e o slug raspa
 *    `CertidaoDigital/lstPedidos.aspx`, que é a tela de LISTA. Se responder sem o filtro, é o
 *    `certid/lista` que não existe no catálogo — a peça que falta para a idempotência, já que
 *    `matric/lista` (medido em 2026-08-12) não cobre `certid/*`.
 *
 *   php artisan consulta:probe-registradores-certid-download --numero-pedido=P26080439871D
 *   php artisan consulta:probe-registradores-certid-download --recibo --numero-pedido=...
 *   php artisan consulta:probe-registradores-certid-download --sem-pedido
 */
class ProbeRegistradoresCertidDownloadCommand extends Command
{
    protected $signature = 'consulta:probe-registradores-certid-download'
        .' {--numero-pedido= : protocolo devolvido pelo certid/pedido (ex.: P26080439871D)}'
        .' {--recibo : chama certid/recibo em vez de certid/download}'
        .' {--sem-pedido : OMITE numero_pedido de propósito, para testar se vira lista}'
        .' {--salvar= : caminho do JSON}'
        .' {--nao-salvar : não grava o raw em disco}'
        .' {--force : pula a confirmação}';

    protected $description = 'Etapa 2 da certidão: baixa documento/recibo de um pedido já pago (não gasta emolumento)';

    public function handle(InfoSimplesProvider $provider): int
    {
        $login = trim((string) config('consultas.registradores.login', ''));
        $senha = (string) config('consultas.registradores.senha', '');

        if ($login === '' || $senha === '') {
            $this->error('Sem credencial do RI Digital em config/consultas.php '
                .'(registradores.login/senha → CONSULTAS_REGISTRADORES_LOGIN/_SENHA no .env).');

            return self::FAILURE;
        }

        $numeroPedido = trim((string) $this->option('numero-pedido'));
        $semPedido = (bool) $this->option('sem-pedido');

        if ($numeroPedido === '' && ! $semPedido) {
            $this->error('Informe --numero-pedido (sai no `data[0].numero_pedido` do certid/pedido), '
                .'ou --sem-pedido para testar de propósito a chamada sem filtro.');

            return self::FAILURE;
        }

        $slug = $this->option('recibo')
            ? 'registradores/certid/recibo'
            : 'registradores/certid/download';

        $params = ['email' => $login, 'senha' => $senha];

        if (! $semPedido) {
            $params['numero_pedido'] = $numeroPedido;
        }

        $tipoLogin = trim((string) config('consultas.registradores.tipo_login', ''));
        if ($tipoLogin !== '') {
            $params['tipo_login'] = $tipoLogin;
        }

        $this->warn('⚠️  1 chamada PAGA (~R$ 0,28) à InfoSimples. NÃO gasta emolumento — o ato '
            .'registral já foi protocolado e pago no `certid/pedido`.');
        $this->line('slug: '.$slug.' | numero_pedido: '.($semPedido ? '(OMITIDO de propósito)' : $numeroPedido));

        if (! $this->option('force') && ! $this->confirm('Rodar?', true)) {
            return self::SUCCESS;
        }

        $r = $provider->consultar($slug, $params);
        $raw = $r->raw;
        $code = (int) ($raw['code'] ?? 0);

        $this->newLine();
        $this->line('status: '.$r->status.' | code: '.$code
            .' | billable: '.var_export($raw['header']['billable'] ?? null, true)
            .' | price: '.($raw['header']['price'] ?? '?')
            .' | elapsed_ms: '.($raw['header']['elapsed_time_in_milliseconds'] ?? '?'));
        $this->line('code_message: '.($raw['code_message'] ?? ''));
        $this->line('errors: '.json_encode($raw['errors'] ?? [], JSON_UNESCAPED_UNICODE));

        $caminho = $this->salvar($raw, $slug);
        if ($caminho !== null) {
            $this->line('raw salvo em: '.$caminho.' (sem credencial)');
        }

        $this->descreverData((array) ($raw['data'] ?? []));
        $this->veredito($raw, $code, $semPedido);

        return self::SUCCESS;
    }

    private function descreverData(array $data): void
    {
        if ($data === []) {
            $this->newLine();
            $this->line('data: [] — nada devolvido.');

            return;
        }

        $this->newLine();
        $this->line('=== data['.count($data).'], forma do item 0 ===');

        foreach ((array) $data[0] as $chave => $valor) {
            $this->line(sprintf('   %-26s %s', $chave.':', $this->descrever($valor)));
        }
    }

    /**
     * O que se procura aqui não é o dado, é o ESTADO: pronto, pendente, ou lista. Cada um manda
     * numa decisão diferente do produto (arquivar, reagendar, reconciliar).
     */
    private function veredito(array $raw, int $code, bool $semPedido): void
    {
        $this->newLine();

        if ($semPedido) {
            $this->line($code === 200
                ? '🔴 ACHADO: `certid/download` respondeu SEM `numero_pedido`. Se o `data` traz vários '
                    .'pedidos, este é o `certid/lista` que falta no catálogo — a peça da idempotência.'
                : '⏸️  Sem `numero_pedido` a chamada não anda (code '.$code.'). O param é obrigatório '
                    .'na prática, apesar do `**` do painel: não existe rota de listagem para certidão.');

            return;
        }

        // 🔴 "em aberto" é a grafia REAL do portal, medida em 2026-08-12 no pedido `P26080439871D`,
        // e vem com `612` — que o classificador chama de `nao_encontrado`, um estado TERMINAL.
        // Sem esta leitura, o produto encerraria como "não achou" um documento que está a caminho e
        // cujo emolumento (R$ 76,98) já foi gasto e não volta.
        // ⚠️ Casar por substring solta dá falso positivo: `process` casa com o `code_message` de
        // SUCESSO ("A requisição foi processada com sucesso"), e o veredito anunciava PENDENTE em
        // cima de um documento pronto. As pistas têm que ser as do ESTADO DO PEDIDO, e checadas
        // só no `errors`, não no envelope inteiro.
        $erros = mb_strtolower(json_encode($raw['errors'] ?? [], JSON_UNESCAPED_UNICODE) ?: '');

        foreach (["status 'em aberto'", 'em aberto', 'aguardando', 'em andamento', 'em processamento',
            'não está pronto', 'nao esta pronto'] as $pista) {
            if (str_contains($erros, $pista)) {
                $this->line("⏳ PENDENTE — «{$pista}». Forma que o produto precisa para repetir depois.");

                return;
            }
        }

        if ($code === 200) {
            // 🔴 Medido em 2026-08-12: no `200` o `data[0]` traz SÓ `informacoes_conta` +
            // `site_receipt`. Não existe campo de documento — o `site_receipt` É a certidão (PDF).
            // Quem procurar uma chave de conteúdo acha `null` e conclui "veio vazio", que foi
            // exatamente o bug do card da matrícula.
            $url = (string) (((array) ($raw['data'][0] ?? []))['site_receipt'] ?? '');

            $this->line('✅ `200` — documento PRONTO.');
            $this->line($url !== ''
                ? '   O PDF é o próprio `site_receipt` (não há campo de conteúdo): '.mb_substr($url, 0, 60).'…'
                : '   ⚠️ Sem `site_receipt` — inspecionar o raw, a forma mudou.');
            $this->line('🔴 A URL expira em ~7 dias: arquivar os BYTES na hora '
                .'(`ComprovanteArquivador`), nunca o link — o documento tem fé pública e o cliente '
                .'tem direito real ao arquivo.');

            return;
        }

        $this->line('⚠️  code '.$code.' — ler o raw salvo. Se for "pedido não encontrado", pode ser '
            .'que a certidão ainda não apareça na lista do portal, o que já é informação de estado.');
    }

    private function descrever(mixed $valor): string
    {
        if (is_array($valor)) {
            return 'array('.count($valor).') '.mb_substr(json_encode($valor, JSON_UNESCAPED_UNICODE) ?: '', 0, 80);
        }

        $texto = (string) $valor;

        return strlen($texto) > 70
            ? 'string('.strlen($texto).') "'.mb_substr($texto, 0, 70).'…"'
            : 'string("'.$texto.'")';
    }

    private function salvar(array $raw, string $slug): ?string
    {
        if ($this->option('nao-salvar')) {
            return null;
        }

        // A InfoSimples DEVOLVE os parâmetros enviados em `header.parameters`, inclusive `email` e
        // `senha_md5` — o arquivo é feito para ser colado em doc, então a credencial sai antes.
        unset($raw['_params'], $raw['params']);

        foreach (['email', 'senha', 'senha_md5', 'tipo_login_md5', 'pkcs12_cert', 'pkcs12_pass'] as $campo) {
            if (isset($raw['header']['parameters'][$campo])) {
                $raw['header']['parameters'][$campo] = '[removido]';
            }
        }

        $caminho = trim((string) $this->option('salvar'))
            ?: 'probes/'.str_replace('/', '-', $slug).'-'.now()->format('Ymd-His').'.json';

        Storage::disk('local')->put($caminho, json_encode(
            $raw,
            JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,
        ) ?: '{}');

        return Storage::disk('local')->path($caminho);
    }
}
